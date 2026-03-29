<?php
session_start();

if (!isset($_SESSION['userid'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();
$userid = (int) $_SESSION['userid'];

$months = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
];
$currentYear = (int) date('Y');
$years = [];
for ($y = 2023; $y <= $currentYear; $y++) {
    $years[] = $y;
}

$month = (string) ($_GET['month'] ?? date('F'));
$year = (string) ($_GET['year'] ?? date('Y'));

$userStmt = $conn->prepare("SELECT * FROM users WHERE userid = ?");
$userStmt->bind_param("i", $userid);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();
$userStmt->close();

$package = null;
if ($user && !empty($user['package_id'])) {
    $pkgStmt = $conn->prepare("SELECT * FROM package WHERE package_id = ?");
    $pkgStmt->bind_param("i", $user['package_id']);
    $pkgStmt->execute();
    $pkgResult = $pkgStmt->get_result();
    if ($pkgResult->num_rows > 0) {
        $package = $pkgResult->fetch_assoc();
    }
    $pkgStmt->close();
}

$paymentStmt = $conn->prepare("SELECT * FROM payments WHERE user_id = ? AND payment_month = ? AND payment_year = ? LIMIT 1");
$paymentStmt->bind_param("iss", $userid, $month, $year);
$paymentStmt->execute();
$paymentResult = $paymentStmt->get_result();
$payment = $paymentResult->fetch_assoc();
$paymentStmt->close();

$conn->close();

$autoPrint = isset($_GET['print']) && $_GET['print'] === '1';

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$billStatus = strtolower((string) ($payment['admin_status'] ?? 'unpaid'));
$isPaid = in_array($billStatus, ['paid', 'accepted'], true);
$statusLabel = $payment['admin_status'] ?? 'Unpaid';
$packageName = $package['package_name'] ?? ($user['package_name'] ?? 'N/A');
$amount = (float) ($payment['amount'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Print Bill - <?= h($month . ' ' . $year) ?></title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<style>
  :root {
    --bg: #edf3ff;
    --panel: #ffffff;
    --text: #162033;
    --muted: #66758c;
    --primary: #153b68;
    --primary-soft: #2d79cf;
    --border: rgba(19, 57, 99, 0.10);
    --success: #1d9c62;
    --danger: #df5a64;
    --shadow: 0 24px 60px rgba(15, 36, 64, 0.12);
  }

  * {
    box-sizing: border-box;
  }

  body {
    margin: 0;
    font-family: "Segoe UI", sans-serif;
    background:
      radial-gradient(circle at top left, rgba(45, 121, 207, 0.14), transparent 18%),
      linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
    color: var(--text);
    padding: 24px;
  }

  .toolbar {
    max-width: 980px;
    margin: 0 auto 18px;
    background: rgba(255, 255, 255, 0.92);
    border: 1px solid var(--border);
    border-radius: 22px;
    box-shadow: var(--shadow);
    padding: 18px;
  }

  .toolbar-row {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    justify-content: space-between;
    align-items: center;
  }

  .toolbar-copy strong {
    display: block;
    font-size: 18px;
    margin-bottom: 4px;
  }

  .toolbar-copy span {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.6;
  }

  .toolbar-form {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
  }

  select,
  .btn {
    height: 44px;
    border-radius: 14px;
    border: 1px solid var(--border);
    padding: 0 14px;
    font: inherit;
  }

  select {
    background: #fff;
    color: var(--text);
  }

  .btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: linear-gradient(135deg, var(--primary-soft), var(--primary));
    color: #fff;
    text-decoration: none;
    cursor: pointer;
    border: 0;
    font-weight: 700;
  }

  .btn.secondary {
    background: rgba(21, 59, 104, 0.08);
    color: var(--primary);
    border: 1px solid rgba(21, 59, 104, 0.14);
  }

  .invoice {
    max-width: 980px;
    margin: 0 auto;
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 28px;
    box-shadow: var(--shadow);
    overflow: hidden;
    position: relative;
  }

  .invoice::after {
    content: "";
    position: absolute;
    top: 38px;
    right: -48px;
    width: 190px;
    height: 190px;
    border-radius: 50%;
    background: rgba(45, 121, 207, 0.08);
  }

  .invoice-header {
    padding: 34px 34px 24px;
    background: linear-gradient(135deg, rgba(21, 59, 104, 0.96), rgba(45, 121, 207, 0.90));
    color: #fff;
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 20px;
    align-items: start;
    position: relative;
  }

  .brand-kicker {
    display: inline-flex;
    padding: 8px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    font-size: 12px;
    letter-spacing: 0.4px;
  }

  .invoice-header h1 {
    margin: 14px 0 8px;
    font-size: 34px;
    line-height: 1.05;
  }

  .invoice-header p {
    margin: 0;
    color: rgba(255, 255, 255, 0.82);
    line-height: 1.7;
  }

  .brand-logo {
    width: 98px;
    height: 98px;
    object-fit: contain;
    padding: 10px;
    border-radius: 20px;
    background: rgba(255, 255, 255, 0.12);
  }

  .invoice-body {
    padding: 28px 34px 34px;
  }

  .top-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
  }

  .summary-card {
    padding: 16px 18px;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: #f8fbff;
  }

  .summary-card span {
    display: block;
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 6px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
  }

  .summary-card strong {
    font-size: 18px;
    line-height: 1.3;
  }

  .status-pill {
    display: inline-flex;
    align-items: center;
    padding: 8px 12px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 700;
  }

  .status-paid {
    background: rgba(29, 156, 98, 0.14);
    color: var(--success);
  }

  .status-unpaid {
    background: rgba(223, 90, 100, 0.14);
    color: var(--danger);
  }

  .bill-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
  }

  .info-panel {
    border: 1px solid var(--border);
    border-radius: 22px;
    padding: 22px;
    background: #fff;
  }

  .info-panel h2 {
    margin: 0 0 16px;
    font-size: 20px;
    color: var(--primary);
  }

  .detail-list {
    display: grid;
    gap: 12px;
  }

  .detail-row {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 14px;
    border-radius: 16px;
    background: #f8fbff;
    border: 1px solid rgba(19, 57, 99, 0.06);
  }

  .detail-row span {
    color: var(--muted);
    font-size: 13px;
  }

  .detail-row strong {
    text-align: right;
    font-size: 14px;
    word-break: break-word;
  }

  .amount-card {
    margin-top: 20px;
    padding: 18px 20px;
    border-radius: 22px;
    background: linear-gradient(135deg, rgba(21, 59, 104, 0.08), rgba(45, 121, 207, 0.12));
    border: 1px solid rgba(21, 59, 104, 0.10);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
  }

  .amount-card span {
    color: var(--muted);
    font-size: 13px;
  }

  .amount-card strong {
    font-size: 32px;
    color: var(--primary);
    line-height: 1;
  }

  .invoice-footer {
    margin-top: 24px;
    padding-top: 16px;
    border-top: 1px dashed rgba(19, 57, 99, 0.18);
    display: flex;
    justify-content: space-between;
    gap: 16px;
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
  }

  .empty-state {
    max-width: 860px;
    margin: 30px auto 0;
    padding: 26px;
    border-radius: 22px;
    background: #fff;
    border: 1px solid rgba(223, 90, 100, 0.16);
    box-shadow: var(--shadow);
    text-align: center;
  }

  .empty-state strong {
    display: block;
    color: var(--danger);
    margin-bottom: 8px;
    font-size: 18px;
  }

  @media print {
    @page {
      size: A4;
      margin: 5mm;
    }

    body {
      padding: 0;
      background: #fff;
      color: #000;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
      font-size: 11px;
    }

    .toolbar {
      display: none;
    }

    .invoice {
      max-width: 100%;
      width: 100%;
      border: 1px solid #d7dce5;
      box-shadow: none;
      border-radius: 0;
      break-inside: avoid;
    }

    .invoice::after {
      display: none;
    }

    .invoice-header {
      background: #fff;
      color: #000;
      grid-template-columns: 1fr auto;
      gap: 14px;
      padding: 9px 10px 7px;
      border-bottom: 1px solid #d7dce5;
    }

    .brand-kicker {
      display: none;
    }

    .invoice-header h1 {
      margin: 0 0 6px;
      font-size: 18px;
      color: #153b68;
    }

    .invoice-header p {
      color: #333;
      font-size: 9px;
      line-height: 1.25;
    }

    .brand-logo {
      width: 44px;
      height: 44px;
      padding: 3px;
      border-radius: 6px;
      background: transparent;
      border: 1px solid #d7dce5;
    }

    .invoice-body {
      padding: 7px 8px 8px;
    }

    .top-summary {
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 4px;
      margin-bottom: 5px;
    }

    .summary-card,
    .info-panel,
    .detail-row,
    .amount-card {
      background: #fff;
      box-shadow: none;
    }

    .summary-card {
      padding: 5px 6px;
      border-radius: 6px;
      break-inside: avoid;
    }

    .summary-card span {
      font-size: 7.5px;
      color: #666;
      margin-bottom: 2px;
    }

    .summary-card strong {
      font-size: 9.5px;
      color: #000;
    }

    .status-pill {
      padding: 1px 5px;
      font-size: 8px;
      border: 1px solid currentColor;
      background: transparent;
    }

    .bill-grid {
      grid-template-columns: 1fr 1fr;
      gap: 5px;
    }

    .info-panel {
      border-radius: 6px;
      padding: 6px 7px;
      break-inside: avoid;
    }

    .info-panel h2 {
      margin-bottom: 4px;
      font-size: 10px;
      color: #153b68;
    }

    .detail-list {
      gap: 2px;
    }

    .detail-row {
      padding: 3px 5px;
      border-radius: 4px;
      border-color: #e4e8ef;
      break-inside: avoid;
    }

    .detail-row span,
    .detail-row strong {
      font-size: 8.5px;
      color: #000;
      line-height: 1.2;
    }

    .print-optional {
      display: none !important;
    }

    .amount-card {
      margin-top: 5px;
      padding: 5px 7px;
      border-radius: 6px;
      border-color: #d7dce5;
      break-inside: avoid;
    }

    .amount-card span {
      font-size: 7.5px;
      color: #555;
    }

    .amount-card strong {
      font-size: 12px;
      color: #153b68;
    }

    .invoice-footer {
      margin-top: 4px;
      padding-top: 4px;
      display: block;
      font-size: 7.5px;
      color: #555;
      line-height: 1.15;
    }

    .invoice-footer > div:first-child {
      display: none;
    }
  }

  @media (max-width: 820px) {
    body {
      padding: 14px;
    }

    .invoice-header,
    .bill-grid,
    .top-summary {
      grid-template-columns: 1fr;
    }

    .invoice-header,
    .invoice-body {
      padding: 22px;
    }

    .invoice-footer,
    .detail-row,
    .amount-card,
    .toolbar-row {
      flex-direction: column;
      align-items: flex-start;
    }

    .toolbar-form {
      width: 100%;
    }

    .toolbar-form select,
    .toolbar-form .btn,
    .toolbar-form a {
      width: 100%;
    }

    .brand-logo {
      width: 82px;
      height: 82px;
    }
  }
</style>
</head>
<body>

<div class="toolbar">
  <div class="toolbar-row">
    <div class="toolbar-copy">
      <strong>Generate Printable Bill</strong>
      <span>Select a billing month and year, then open the polished printable bill view for your saved payment record.</span>
    </div>
    <form method="GET" class="toolbar-form">
      <select name="month" required>
        <?php foreach ($months as $m): ?>
          <option value="<?= h($m) ?>" <?= $month === $m ? 'selected' : '' ?>><?= h($m) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="year" required>
        <?php foreach ($years as $y): ?>
          <option value="<?= h($y) ?>" <?= (string) $y === $year ? 'selected' : '' ?>><?= h($y) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn">Generate Bill</button>
      <a href="dashboard.php" class="btn secondary">Back</a>
    </form>
  </div>
</div>

<?php if ($user && $payment): ?>
  <div class="toolbar" style="padding-top:14px;padding-bottom:14px;">
    <div class="toolbar-row">
      <div class="toolbar-copy">
        <strong>Bill Ready</strong>
        <span>This bill reflects the saved payment information for <?= h($month . ' ' . $year) ?>.</span>
      </div>
      <button type="button" class="btn" onclick="openBillPdf()">Print Bill</button>
    </div>
  </div>

  <section class="invoice">
    <div class="invoice-header">
      <div>
        <span class="brand-kicker">Subscriber Bill Copy</span>
        <h1>SR Communication</h1>
        <p>Bagatipara, Natore<br>Professional customer billing statement for <?= h($month . ' ' . $year) ?></p>
      </div>
      <img src="logo.png" alt="Company Logo" class="brand-logo">
    </div>

    <div class="invoice-body">
      <div class="top-summary">
        <div class="summary-card">
          <span>Bill Month</span>
          <strong><?= h($month) ?></strong>
        </div>
        <div class="summary-card">
          <span>Bill Year</span>
          <strong><?= h($year) ?></strong>
        </div>
        <div class="summary-card">
          <span>Status</span>
          <strong><span class="status-pill <?= $isPaid ? 'status-paid' : 'status-unpaid' ?>"><?= h($statusLabel) ?></span></strong>
        </div>
        <div class="summary-card">
          <span>Payment Date</span>
          <strong><?= h($payment['payment_date'] ?? 'N/A') ?></strong>
        </div>
      </div>

      <div class="bill-grid">
        <div class="info-panel">
          <h2>Subscriber Details</h2>
          <div class="detail-list">
            <div class="detail-row">
              <span>Full Name</span>
              <strong><?= h($user['fullname'] ?? 'N/A') ?></strong>
            </div>
            <div class="detail-row">
              <span>Username</span>
              <strong><?= h($user['username'] ?? 'N/A') ?></strong>
            </div>
            <div class="detail-row print-optional">
              <span>Location</span>
              <strong><?= h($user['location'] ?? 'N/A') ?></strong>
            </div>
            <div class="detail-row">
              <span>Billing Date</span>
              <strong><?= h($user['billing_date'] ?? 'N/A') ?></strong>
            </div>
            <div class="detail-row print-optional">
              <span>Connection Date</span>
              <strong><?= h($user['connection_date'] ?? 'N/A') ?></strong>
            </div>
          </div>
        </div>

        <div class="info-panel">
          <h2>Billing Details</h2>
          <div class="detail-list">
            <div class="detail-row">
              <span>Package Name</span>
              <strong><?= h($packageName) ?></strong>
            </div>
            <div class="detail-row">
              <span>Payment Method</span>
              <strong><?= h($payment['payment_method'] ?? 'N/A') ?></strong>
            </div>
            <div class="detail-row print-optional">
              <span>Transaction ID</span>
              <strong><?= h($payment['transaction_id'] ?? 'N/A') ?></strong>
            </div>
            <div class="detail-row">
              <span>Admin Status</span>
              <strong><?= h($payment['admin_status'] ?? 'Unpaid') ?></strong>
            </div>
            <div class="detail-row">
              <span>Reference Period</span>
              <strong><?= h($month . ' ' . $year) ?></strong>
            </div>
          </div>

          <div class="amount-card">
            <div>
              <span>Total Paid Amount</span>
              <div class="mini-note"></div>
            </div>
            <strong>Tk <?= number_format($amount, 2) ?></strong>
          </div>
        </div>
      </div>

      <div class="invoice-footer">
        <div>Thank you for your payment. Keep this bill as your official payment record.</div>
        <div>Generated on <?= h(date('d M Y')) ?> | SR Communication &copy; <?= h(date('Y')) ?></div>
      </div>
    </div>
  </section>
<?php else: ?>
  <div class="empty-state">
    <strong>No payment found</strong>
    <span>No bill record is available for <?= h($month . ' ' . $year) ?>. Choose another month or year from the form above.</span>
  </div>
<?php endif; ?>

<?php if ($user && $payment && $autoPrint): ?>
<script>
  window.addEventListener('load', function () {
    openBillPdf();
  });
</script>
<?php endif; ?>

<?php if ($user && $payment): ?>
<script>
  const billPdfData = {
    companyName: 'SR Communication',
    companyAddress: 'Bagatipara, Natore',
    fullname: <?= json_encode((string) ($user['fullname'] ?? 'N/A')) ?>,
    username: <?= json_encode((string) ($user['username'] ?? 'N/A')) ?>,
    month: <?= json_encode($month) ?>,
    year: <?= json_encode($year) ?>,
    location: <?= json_encode((string) ($user['location'] ?? 'N/A')) ?>,
    billingDate: <?= json_encode((string) ($user['billing_date'] ?? 'N/A')) ?>,
    connectionDate: <?= json_encode((string) ($user['connection_date'] ?? 'N/A')) ?>,
    paymentDate: <?= json_encode((string) ($payment['payment_date'] ?? 'N/A')) ?>,
    paymentMethod: <?= json_encode((string) ($payment['payment_method'] ?? 'N/A')) ?>,
    packageName: <?= json_encode((string) $packageName) ?>,
    status: <?= json_encode((string) $statusLabel) ?>,
    amount: <?= json_encode(number_format($amount, 2)) ?>
  };

  function openBillPdf() {
    if (!window.jspdf || !window.jspdf.jsPDF) {
      alert('PDF library failed to load.');
      return;
    }

    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({
      orientation: 'p',
      unit: 'mm',
      format: 'a4'
    });

    const left = 14;
    const pageWidth = 210;
    const contentWidth = 182;
    let y = 12;
    const statusPaid = ['paid', 'accepted'].includes(String(billPdfData.status).toLowerCase());

    doc.setFillColor(18, 52, 86);
    doc.roundedRect(left, y, contentWidth, 34, 5, 5, 'F');
    doc.setTextColor(255, 255, 255);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(21);
    doc.text(billPdfData.companyName, left + 6, y + 11);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9.5);
    doc.text(billPdfData.companyAddress, left + 6, y + 17);
    doc.text('Subscriber Billing Statement', left + 6, y + 23);

    doc.setDrawColor(255, 255, 255);
    doc.setLineWidth(0.4);
    doc.roundedRect(145, y + 6, 45, 18, 3, 3);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(10);
    doc.text('Billing Period', 167.5, y + 12, { align: 'center' });
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(11);
    doc.text(billPdfData.month + ' ' + billPdfData.year, 167.5, y + 19, { align: 'center' });

    y += 42;
    doc.setFillColor(247, 250, 255);
    doc.roundedRect(left, y, 88, 24, 4, 4, 'F');
    doc.roundedRect(108, y, 88, 24, 4, 4, 'F');
    doc.setTextColor(102, 117, 140);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.text('SUBSCRIBER', left + 5, y + 6);
    doc.text('PAYMENT STATUS', 113, y + 6);

    doc.setTextColor(22, 32, 51);
    doc.setFontSize(14);
    doc.text(String(billPdfData.fullname), left + 5, y + 14);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9.5);
    doc.text('Username: ' + String(billPdfData.username), left + 5, y + 20);

    doc.setFont('helvetica', 'bold');
    doc.setTextColor(statusPaid ? 29 : 200, statusPaid ? 156 : 68, statusPaid ? 98 : 68);
    doc.setFontSize(15);
    doc.text(String(billPdfData.status), 113, y + 14);
    doc.setFont('helvetica', 'normal');
    doc.setTextColor(22, 32, 51);
    doc.setFontSize(9.5);
    doc.text('Paid Amount: Tk ' + String(billPdfData.amount), 113, y + 20);

    y += 32;
    doc.setTextColor(22, 32, 51);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(14);
    doc.text('Bill Details', left, y);

    y += 6;
    doc.setDrawColor(214, 222, 235);
    doc.setFillColor(255, 255, 255);

    const rows = [
      ['Full Name', billPdfData.fullname],
      ['Username', billPdfData.username],
      ['Month', billPdfData.month],
      ['Year', billPdfData.year],
      ['Location', billPdfData.location],
      ['Billing Date', billPdfData.billingDate],
      ['Connection Date', billPdfData.connectionDate],
      ['Payment Date', billPdfData.paymentDate],
      ['Payment Method', billPdfData.paymentMethod],
      ['Package', billPdfData.packageName],
      ['Bill Status', billPdfData.status],
      ['Amount', 'Tk ' + billPdfData.amount]
    ];

    rows.forEach(function (row, index) {
      const top = y + (index * 10.5);
      doc.roundedRect(left, top, 182, 8.5, 2, 2);
      doc.setFont('helvetica', 'bold');
      doc.setTextColor(91, 105, 125);
      doc.setFontSize(8.5);
      doc.text(row[0], left + 4, top + 5.4);
      doc.setFont('helvetica', 'normal');
      doc.setTextColor(22, 32, 51);
      doc.text(String(row[1]), left + 60, top + 5.4);
    });

    const footerY = y + (rows.length * 10.5) + 10;
    doc.setFillColor(244, 248, 255);
    doc.roundedRect(left, footerY - 2, 182, 18, 3, 3, 'F');
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(10);
    doc.setTextColor(21, 59, 104);
    doc.text('Important Note', left + 5, footerY + 4);
    doc.setFont('helvetica', 'italic');
    doc.setFontSize(8.5);
    doc.setTextColor(102, 117, 140);
    doc.text('This PDF is the generated copy of your saved monthly bill. Keep it for your account records.', left + 5, footerY + 9);
    doc.text('Generated on <?= h(date('d M Y')) ?>', left + 5, footerY + 14);

    doc.setDrawColor(214, 222, 235);
    doc.line(left, 282, pageWidth - left, 282);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);
    doc.setTextColor(124, 138, 158);
    doc.text('SR Communication | Subscriber Bill PDF', left, 287);
    doc.text('Page 1 of 1', pageWidth - left, 287, { align: 'right' });

    const blobUrl = doc.output('bloburl');
    window.open(blobUrl, '_blank');
  }
</script>
<?php endif; ?>

</body>
</html>
