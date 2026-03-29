<?php
// get_pons.php
$conn = new mysqli("localhost", "root", "", "testdb");
$olt_id = $_GET['olt_id'] ?? 0;

$result = $conn->query("SELECT pon_id, pon_no FROM pon_no WHERE olt_id = '$olt_id' AND status = 'Active'");
$pons = [];
while($row = $result->fetch_assoc()) {
    $pons[] = $row;
}
header('Content-Type: application/json');
echo json_encode($pons);
?>