<?php
// Database connection
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "expense_manager";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
