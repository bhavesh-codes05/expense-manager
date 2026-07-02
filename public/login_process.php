<?php
session_start();
require("../config/db.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $email = $conn->real_escape_string($email);
    $sql = "SELECT * FROM users WHERE email = '$email' LIMIT 1";
    $res = $conn->query($sql);

    if ($res && $res->num_rows === 1) {
        $user = $res->fetch_assoc();
        if (!$user['is_verified']) {
            $_SESSION['error'] = "Please verify your email before logging in.";
            header("Location: login.php");
            exit;
        }

        if (password_verify($pass, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'] ?? 'user';
            
            // Redirect based on role
            if (isset($user['role']) && $user['role'] === 'admin') {
                header("Location: ../admin/dashboard.php");
            } else {
                header("Location: dashboard.php");
            }
            exit;
        } else {
            $_SESSION['error'] = "Invalid credentials.";
            header("Location: login.php");
            exit;
        }
    } else {
        $_SESSION['error'] = "User not found.";
        header("Location: login.php");
        exit;
    }
} else {
    header("Location: login.php");
    exit;
}
?>
