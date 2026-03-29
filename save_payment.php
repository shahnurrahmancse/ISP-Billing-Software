<?php
$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$user_id = (int) ($_POST['user_id'] ?? 0);
$month = trim((string) ($_POST['month'] ?? ''));
$year = (int) ($_POST['year'] ?? 0);
$amount = (float) ($_POST['amount'] ?? 0);
$method = trim((string) ($_POST['method'] ?? ''));
$trx = trim((string) ($_POST['trx'] ?? ''));
$note = trim((string) ($_POST['note'] ?? ''));
$date = trim((string) ($_POST['payment_date'] ?? ''));

$stmt = $conn->prepare("
    INSERT INTO payments
    (user_id, payment_date, payment_method, payment_month, transaction_id, payment_year, amount, payment_note)
    VALUES
    (?, ?, ?, ?, ?, ?, ?, ?)
");
$stmt->bind_param("issssids", $user_id, $date, $method, $month, $trx, $year, $amount, $note);
$stmt->execute();
$stmt->close();

header("Location: monthly_pay.php?year=" . $year);
exit();
?>
