<?php

require("../../config/db.php");

// Add role column if not exists (check first)
$check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
if ($check_column->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD role ENUM('user','admin') DEFAULT 'user'");
}

// Create admin user
$admin_email = 'admin@expensemanager.com';
$admin_password = 'admin123'; // Change this password
$hashed_password = password_hash($admin_password, PASSWORD_DEFAULT);

// Check if admin exists
$stmt_check = $conn->prepare("SELECT id FROM users WHERE email = ?");
if ($stmt_check === false) {
    die("Database error: " . $conn->error);
}
$stmt_check->bind_param("s", $admin_email);
if (!$stmt_check->execute()) {
    die("Database error: " . $stmt_check->error);
}
$result = $stmt_check->get_result();

if ($result->num_rows > 0) {
    // Update existing user to admin
    $stmt_update = $conn->prepare("UPDATE users SET role = 'admin', password = ? WHERE email = ?");
    if ($stmt_update !== false) {
        $stmt_update->bind_param("ss", $hashed_password, $admin_email);
        if ($stmt_update->execute()) {
            echo "Admin user updated successfully!<br>";
            echo "Email: $admin_email<br>";
            echo "Password: $admin_password<br>";
        } else {
            echo "Error updating admin: " . $stmt_update->error . "<br>";
        }
        $stmt_update->close();
    } else {
        echo "Database error preparing update: " . $conn->error . "<br>";
    }
} else {
    // Insert new admin user
    $admin_name = 'Admin User';
    $is_verified = 1;
    $stmt_insert = $conn->prepare("INSERT INTO users (name, email, password, is_verified, role) VALUES (?, ?, ?, ?, 'admin')");
    if ($stmt_insert !== false) {
        $stmt_insert->bind_param("sssi", $admin_name, $admin_email, $hashed_password, $is_verified);
        if ($stmt_insert->execute()) {
            echo "Admin user created successfully!<br>";
            echo "Email: $admin_email<br>";
            echo "Password: $admin_password<br>";
        } else {
            echo "Error creating admin: " . $stmt_insert->error . "<br>";
        }
        $stmt_insert->close();
    } else {
        echo "Database error preparing insert: " . $conn->error . "<br>";
    }
}

$stmt_check->close();
echo "<br><a href='../public/login.php'>Go to Login</a>";
?>

