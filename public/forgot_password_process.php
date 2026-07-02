<?php
session_start();
require("../config/db.php");
require("../config/mail.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $email = $conn->real_escape_string($email);

    $sql = "SELECT * FROM users WHERE email = '$email' LIMIT 1";
    $res = $conn->query($sql);

    if ($res && $res->num_rows === 1) {
        $user  = $res->fetch_assoc();
        $token = bin2hex(random_bytes(16));

        $conn->query("UPDATE users SET token = '$token' WHERE id = " . (int)$user['id']);

        $resetLink = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/reset_password.php?token=$token";

        $subject = "Reset your Expense Manager password";
        $message = "Hi " . $user['name'] . ",<br><br>Click the link below to reset your password:<br>"
                 . "<a href='$resetLink'>$resetLink</a><br><br>If you didn't request this, ignore this email.";

        sendMail($email, $subject, $message);

        $_SESSION['success'] = "Password reset link sent to your email.";
        header("Location: forgot_password.php");
        exit;
    } else {
        $_SESSION['error'] = "Email not found.";
        header("Location: forgot_password.php");
        exit;
    }
} else {
    header("Location: forgot_password.php");
    exit;
}
?>
