<?php
session_start();
require("../config/db.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $conn->real_escape_string($_POST['token'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($token === '' || $pass === '') {
        $_SESSION['error'] = "Invalid request.";
        header("Location: login.php");
        exit;
    }

    $sql = "SELECT id FROM users WHERE token = '$token' LIMIT 1";
    $res = $conn->query($sql);

    if ($res && $res->num_rows === 1) {
        $user = $res->fetch_assoc();
        $hashed = password_hash($pass, PASSWORD_DEFAULT);

        $conn->query("UPDATE users SET password = '$hashed', token = NULL WHERE id = " . (int)$user['id']);

        $_SESSION['success'] = "Password updated. Please login.";
        header("Location: login.php");
        exit;
    } else {
        $_SESSION['error'] = "Invalid or expired token.";
        header("Location: login.php");
        exit;
    }
} else {
    header("Location: login.php");
    exit;
}
?>
