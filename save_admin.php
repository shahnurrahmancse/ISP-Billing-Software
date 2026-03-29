<?php
// ডাটাবেজ কানেকশন সেটআপ
$servername = "localhost";
$username = "root";         // আপনার DB ইউজারনেম
$password = "";             // আপনার DB পাসওয়ার্ড
$dbname = "testdb";

// POST ডেটা নেওয়া
$admin_id = $_POST['admin_id'] ?? '';
$admin_name = $_POST['admin_name'] ?? '';
$admin_username = $_POST['admin_username'] ?? '';
$admin_password = $_POST['admin_password'] ?? '';
$email = $_POST['email'] ?? '';
$phone = $_POST['phone'] ?? '';
$address = $_POST['address'] ?? '';
$admin_category = $_POST['admin_category'] ?? '';

// পাসওয়ার্ড হ্যাশ করা
$hashed_password = password_hash($admin_password, PASSWORD_DEFAULT);

// MySQLi কানেকশন
$conn = new mysqli($servername, $username, $password, $dbname);

// কানেকশন চেক
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// SQL Injection প্রতিরোধে Prepared Statement ব্যবহার
$stmt = $conn->prepare("INSERT INTO admins (admin_id, admin_name, admin_username, admin_password, email, phone, address, admin_category, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
$stmt->bind_param("ssssssss", $admin_id, $admin_name, $admin_username, $hashed_password, $email, $phone, $address, $admin_category);

if ($stmt->execute()) {
    echo "New admin added successfully.";
} else {
    echo "Error: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>
