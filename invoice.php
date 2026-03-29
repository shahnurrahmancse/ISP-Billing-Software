<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

if (!isset($_GET['id']) || !isset($_GET['year'])) {
    echo "Invalid request!";
    exit();
}

$userid = (int) $_GET['id'];
$selectedYear = (string) $_GET['year'];
$selectedMonth = isset($_GET['month']) ? trim((string) $_GET['month']) : '';

$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$stmtUser = $conn->prepare("SELECT fullname, username FROM users WHERE userid = ?");
$stmtUser->bind_param("i", $userid);
$stmtUser->execute();
$resultUser = $stmtUser->get_result();

if ($resultUser->num_rows === 0) {
    echo "User not found!";
    exit();
}

$user = $resultUser->fetch_assoc();
$stmtUser->close();

$months = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December"
];

$sqlPayments = "
    SELECT payment_month, payment_date, amount, admin_status
    FROM payments
    WHERE user_id = ? AND payment_year = ?
";

if ($selectedMonth !== '') {
    $sqlPayments .= " AND payment_month = ? ";
}

$sqlPayments .= " ORDER BY STR_TO_DATE(payment_date, '%Y-%m-%d') ASC";
$stmtPayments = $conn->prepare($sqlPayments);

if ($selectedMonth !== '') {
    $stmtPayments->bind_param("iss", $userid, $selectedYear, $selectedMonth);
} else {
    $stmtPayments->bind_param("is", $userid, $selectedYear);
}

$stmtPayments->execute();
$resultPayments = $stmtPayments->get_result();

$payments = [];
$totalAmount = 0;
while ($row = $resultPayments->fetch_assoc()) {
    $payments[$row['payment_month']] = $row;
    $totalAmount += (float) $row['amount'];
}
$stmtPayments->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Invoice - <?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?></title>
<style>
  @page {
    size: A4;
    margin: 20mm;
  }
  body {
    font-family: Arial, sans-serif;
    max-width: 800px;
    margin: auto;
    padding: 20px;
    color: #333;
  }
  header {
    text-align: center;
    margin-bottom: 30px;
  }
  header h1.company-name {
    font-size: 36px;
    margin: 0;
    font-weight: 700;
    letter-spacing: 3px;
  }
  header p.company-address {
    margin: 5px 0 15px 0;
    font-size: 14px;
    color: #555;
  }
  header h2.invoice-title {
    margin: 10px 0 25px 0;
    font-weight: 600;
    font-size: 26px;
    text-transform: uppercase;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 30px;
  }
  th, td {
    border: 1px solid #bbb;
    padding: 10px 12px;
    text-align: left;
  }
  th {
    background-color: #f0f0f0;
  }
  .status-paid {
    color: green;
    font-weight: bold;
  }
  .status-pending {
    color: orange;
    font-weight: bold;
  }
  .status-rejected {
    color: red;
    font-weight: bold;
  }
  .total-row td {
    font-weight: bold;
    font-size: 18px;
    border-top: 2px solid #333;
  }
  .signature-section {
    margin-top: 36px;
    display: flex;
    justify-content: flex-end;
  }
  .signature-card {
    width: 240px;
    text-align: center;
  }
  .signature-card img {
    max-width: 180px;
    max-height: 70px;
    object-fit: contain;
    display: block;
    margin: 0 auto 8px;
  }
  .signature-line {
    border-top: 1px solid #333;
    padding-top: 8px;
    font-weight: bold;
  }
  .print-button {
    display: block;
    width: 160px;
    margin: 24px auto 40px;
    padding: 12px 20px;
    background-color: #007bff;
    color: white;
    text-align: center;
    text-decoration: none;
    border-radius: 25px;
    font-size: 16px;
    cursor: pointer;
    border: none;
  }
  .print-button:hover {
    background-color: #0056b3;
  }
  @media print {
    .print-button {
      display: none;
    }
  }
</style>
<script>
  function printInvoice() {
    window.print();
  }
</script>
</head>
<body>

<header>
  <h1 class="company-name">SR COMMUNICATION</h1>
  <p class="company-address">Faguardiar, Bagatipara, Natore</p>
  <h2 class="invoice-title"><?= $selectedMonth !== '' ? 'Monthly Invoice' : 'Invoice' ?></h2>
  <div><strong>User:</strong> <?= htmlspecialchars($user['fullname'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?>)</div>
  <div><strong>Year:</strong> <?= htmlspecialchars($selectedYear, ENT_QUOTES, 'UTF-8') ?></div>
  <?php if ($selectedMonth !== ''): ?>
    <div><strong>Month:</strong> <?= htmlspecialchars($selectedMonth, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
</header>

<table>
  <thead>
    <tr>
      <th>Month</th>
      <th>Payment Date</th>
      <th>Amount (Tk)</th>
      <th>Status</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($months as $month): ?>
      <?php if ($selectedMonth !== '' && $month !== $selectedMonth) continue; ?>
      <tr>
        <td><?= htmlspecialchars($month, ENT_QUOTES, 'UTF-8') ?></td>
        <?php if (isset($payments[$month])): ?>
          <?php
          $pay = $payments[$month];
          $status = strtolower((string) $pay['admin_status']);
          $statusText = '';
          $statusClass = '';

          if (in_array($status, ['approved', 'accepted', 'paid'], true)) {
              $statusText = 'Paid';
              $statusClass = 'status-paid';
          } elseif ($status === 'pending') {
              $statusText = 'Pending';
              $statusClass = 'status-pending';
          } elseif ($status === 'rejected') {
              $statusText = 'Rejected';
              $statusClass = 'status-rejected';
          } else {
              $statusText = ucfirst($status);
          }
          ?>
          <td><?= htmlspecialchars($pay['payment_date'], ENT_QUOTES, 'UTF-8') ?></td>
          <td><?= number_format((float) $pay['amount'], 2) ?></td>
          <td class="<?= $statusClass ?>"><?= htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') ?></td>
        <?php else: ?>
          <td colspan="3" style="color:#888; font-style:italic;">No Payment</td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <tr class="total-row">
      <td colspan="2">Total Paid</td>
      <td>Tk <?= number_format($totalAmount, 2) ?></td>
      <td></td>
    </tr>
  </tbody>
</table>

<div class="signature-section">
  <div class="signature-card">
    <img src="image/sr_signature.png" alt="Authority Signature">
    <div class="signature-line">Authority Signature</div>
  </div>
</div>

<button class="print-button" onclick="printInvoice()">Print Invoice</button>

</body>
</html>
