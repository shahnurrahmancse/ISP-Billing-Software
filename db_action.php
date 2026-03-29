<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

if (isset($_GET['delete_table'])) {
    $table = $_GET['delete_table'];

    // Prevent SQL Injection
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        die("Invalid table name.");
    }

    // Safe delete (foreign-key friendly)
    $conn->query("DELETE FROM `$table`");
    $conn->query("ALTER TABLE `$table` AUTO_INCREMENT = 1");

    header("Location: database.php?msg=deleted");
    exit();
}
?>
