<?php
require("../config/db.php");
session_start();

if (isset($_GET['token'])) {
    $token = $conn->real_escape_string($_GET['token']);

    $sql = "UPDATE users SET is_verified = 1, token = NULL WHERE token = '$token'";
    if ($conn->query($sql) && $conn->affected_rows > 0) {
        echo "Account successfully verified. You can now <a href='login.php'>Login</a>";
    } else {
        echo "Invalid or expired token.";
    }
} else {
    echo "No token provided.";
}
?>
