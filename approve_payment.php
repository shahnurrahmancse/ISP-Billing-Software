<?php
session_start();

// এডমিন লগইন চেক
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// ডাটাবেজ কানেকশন
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// POST থেকে payment_id নেয়া
if (isset($_POST['payment_id'])) {
    $payment_id = $_POST['payment_id'];

    // পেমেন্ট স্ট্যাটাস আপডেট করা
    $sql = "UPDATE payments SET admin_status = 'Approved' WHERE payment_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        $_SESSION['message'] = "Payment approved successfully.";
    } else {
        $_SESSION['message'] = "Failed to approve payment or already approved.";
    }

    $stmt->close();
} else {
    $_SESSION['message'] = "Invalid request.";
}

$conn->close();
header("Location: admin_dashboard.php");
exit();
