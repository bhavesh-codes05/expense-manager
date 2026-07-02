<?php
session_start();
require("../config/db.php");
require("../config/mail.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($name === '' || $email === '' || $pass === '') {
        $_SESSION['error'] = "All fields are required.";
        header("Location: register.php");
        exit;
    }

    $email = $conn->real_escape_string($email);

    // check if email already exists
    $check = $conn->query("SELECT id FROM users WHERE email = '$email' LIMIT 1");
    if ($check && $check->num_rows > 0) {
        $_SESSION['error'] = "Email already registered.";
        header("Location: register.php");
        exit;
    }

    $hashed = password_hash($pass, PASSWORD_DEFAULT);
    $token  = bin2hex(random_bytes(16));

    $stmt = $conn->prepare("INSERT INTO users(name,email,password,is_verified,token) VALUES(?,?,?,?,?)");
    if ($stmt === false) {
        $_SESSION['error'] = "Database error. Please try again.";
        header("Location: register.php");
        exit;
    }
    $verified = 0;
    $stmt->bind_param("sssis", $name, $email, $hashed, $verified, $token);

    if ($stmt->execute()) {
        $verifyLink = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/verify.php?token=$token";

        $subject = "Verify your Expense Manager account";
        $message = "Hi $name,<br><br>Please click the link below to verify your account:<br>"
                 . "<a href='$verifyLink'>$verifyLink</a><br><br>Thanks.";

        sendMail($email, $subject, $message);

        echo "Registration successful. Please check your email for the verification link.";
    } else {
        $_SESSION['error'] = "Something went wrong. Try again.";
        header("Location: register.php");
        exit;
    }
} else {
    header("Location: register.php");
    exit;
}
?>
