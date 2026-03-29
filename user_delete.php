<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("Invalid User ID.");
}

$userid = (int)$_GET['id'];

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// আপনি চাইলে এখানে ইউজার ডিলেট করার আগে কনফার্মেশন বা লগিক যোগ করতে পারেন

$sql = "DELETE FROM users WHERE userid = $userid";

if ($conn->query($sql) === TRUE) {
    header("Location: view_user.php?msg=User+deleted+successfully");
    exit();
} else {
    echo "Error deleting record: " . $conn->error;
}

$conn->close();
?>
