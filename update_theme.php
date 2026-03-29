<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['userid'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['theme'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

$allowedThemes = ['dark', 'light'];
$theme = $_POST['theme'];

if (!in_array($theme, $allowedThemes)) {
    echo json_encode(['success' => false, 'message' => 'Invalid theme value']);
    exit();
}

$userid = $_SESSION['userid'];

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

$sql = "UPDATE users SET theme = ? WHERE userid = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $theme, $userid);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Theme updated']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update theme']);
}

$stmt->close();
$conn->close();
