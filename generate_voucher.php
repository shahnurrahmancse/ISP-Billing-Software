<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = $_SESSION['admin_id'];

/* DB Connection */
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/* ---- Admin Info ---- */
$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$adminResult = $stmtAdmin->get_result();
$admin = $adminResult->fetch_assoc();

/* ---- Voucher Config ---- */
$vouchers_per_page = 6; // 6 vouchers per A4
$voucherCount = filter_input(INPUT_GET, 'count', FILTER_VALIDATE_INT);
$bookNo = isset($_GET['book_no']) ? trim((string) $_GET['book_no']) : '';
$requestedBatchId = isset($_GET['batch_id']) ? trim((string) $_GET['batch_id']) : '';
$isReprintRequest = $requestedBatchId !== '';
$isGenerationRequest = isset($_GET['count']) || (isset($_GET['book_no']) && !$isReprintRequest);

if (!$voucherCount || $voucherCount < 1) {
    $voucherCount = 6;
}

if ($voucherCount > 300) {
    $voucherCount = 300;
}

date_default_timezone_set('Asia/Dhaka'); 
$totalPages = (int) ceil($voucherCount / $vouchers_per_page);
$currentTimestamp = date('Y-m-d H:i:s');
$generatedVouchers = [];
$latestBatchId = '';

$conn->query(
    "CREATE TABLE IF NOT EXISTS voucher_print_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        batch_id VARCHAR(80) NOT NULL,
        voucher_sn VARCHAR(80) NOT NULL,
        book_no VARCHAR(120) DEFAULT NULL,
        qr_payload VARCHAR(255) NOT NULL,
        generated_by INT NOT NULL,
        generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_batch_id (batch_id),
        INDEX idx_generated_at (generated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

if ($isReprintRequest) {
    $reprintStmt = $conn->prepare(
        "SELECT voucher_sn, book_no, qr_payload, batch_id
         FROM voucher_print_logs
         WHERE batch_id = ?
         ORDER BY id ASC"
    );
    $reprintStmt->bind_param("s", $requestedBatchId);
    $reprintStmt->execute();
    $reprintResult = $reprintStmt->get_result();

    while ($row = $reprintResult->fetch_assoc()) {
        $generatedVouchers[] = [
            'sn' => $row['voucher_sn'],
            'book_no' => $row['book_no'],
            'qr_payload' => $row['qr_payload'],
        ];
        if ($bookNo === '' && !empty($row['book_no'])) {
            $bookNo = $row['book_no'];
        }
    }

    $reprintStmt->close();

    if (!empty($generatedVouchers)) {
        $latestBatchId = $requestedBatchId;
        $voucherCount = count($generatedVouchers);
        $totalPages = (int) ceil($voucherCount / $vouchers_per_page);
    }
} elseif ($isGenerationRequest) {
    $latestBatchId = 'BATCH-' . date('YmdHis') . '-' . $adminId;
    $insertVoucher = $conn->prepare(
        "INSERT INTO voucher_print_logs (batch_id, voucher_sn, book_no, qr_payload, generated_by, generated_at)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    for ($serial = 1; $serial <= $voucherCount; $serial++) {
        $SN = $serial
            . date('His')
            . date('d')
            . date('m')
            . date('y');
        $qrPayload = 'SR Communication|BATCH:' . $latestBatchId . '|BOOK:' . ($bookNo !== '' ? $bookNo : 'N/A') . '|SN:' . $SN;
        $generatedVouchers[] = [
            'sn' => $SN,
            'book_no' => $bookNo,
            'qr_payload' => $qrPayload,
        ];
        $insertVoucher->bind_param("ssssis", $latestBatchId, $SN, $bookNo, $qrPayload, $adminId, $currentTimestamp);
        $insertVoucher->execute();
    }

    $insertVoucher->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Voucher Print</title>
<style>
:root {
  --primary: #163b65;
  --primary-deep: #0e2b4a;
  --surface: rgba(255,255,255,0.97);
  --border: rgba(22, 59, 101, 0.10);
  --shadow: 0 18px 42px rgba(15, 23, 42, 0.10);
}
body {
  font-family: 'Segoe UI', sans-serif;
  background:
    radial-gradient(circle at top left, rgba(22, 59, 101, 0.16), transparent 26%),
    linear-gradient(180deg, #f7faff 0%, #edf3ff 100%);
  margin: 0;
  padding: 0;
  color: #172133;
}

/* NAVBAR */
.navbar {
  color: white;
  padding: 16px 28px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  background: linear-gradient(135deg, var(--primary-deep), var(--primary));
  box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
}
.navbar .title { font-size: 22px; font-weight: 700; letter-spacing: 0.3px; }
.nav-right { display: flex; align-items: center; gap: 20px; }
.profile { font-weight: bold; display: flex; align-items: center; gap: 8px; }
.btn-logout { padding: 10px 16px; background-color: #dc3545; border: none; color: white; border-radius: 999px; cursor: pointer; font-weight: 700; }

/* Drawer */
.app-drawer { height: 100%; width: 0; position: fixed; top: 0; left: 0; background-color: #34495e; padding-top: 60px; transition: 0.3s; overflow-x: hidden; z-index: 200; }
.app-drawer a { padding: 14px 25px; text-decoration: none; display: block; color: white; font-size: 17px; border-bottom: 1px solid rgba(255,255,255,0.1); }
.drawer-close { position: absolute; top: 10px; right: 20px; font-size: 30px; cursor: pointer; color: white; }
.drawer-btn { width: 42px; height: 42px; display:flex; align-items:center; justify-content:center; border-radius:50%; background:rgba(255,255,255,0.14); font-size: 24px; cursor: pointer; }

/* Voucher page */
.page-shell {
  max-width: 1400px;
  margin: 0 auto;
  padding: 24px 18px 36px;
}
.hero-card {
  background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
  color: #fff;
  border-radius: 24px;
  padding: 26px 28px;
  box-shadow: var(--shadow);
  margin-bottom: 22px;
}
.eyebrow {
  display: inline-block;
  padding: 7px 12px;
  border-radius: 999px;
  background: rgba(255,255,255,0.14);
  font-size: 13px;
  margin-bottom: 12px;
}
.hero-card h1 { margin: 0 0 10px; font-size: 30px; }
.hero-card p { margin: 0; line-height: 1.7; color: rgba(255,255,255,0.86); }
.hero-meta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 18px; }
.hero-pill {
  background: rgba(255,255,255,0.14);
  border-radius: 14px;
  padding: 10px 14px;
  min-width: 140px;
}
.hero-pill span { display: block; font-size: 12px; opacity: 0.78; margin-bottom: 4px; }
.hero-pill strong { font-size: 15px; }
.toolbar-card {
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  border-radius: 20px;
  padding: 16px 18px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  flex-wrap: wrap;
  margin-bottom: 22px;
}
.toolbar-note { color: #64748b; font-size: 14px; }
.toolbar-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.toolbar-actions form {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.toolbar-actions input {
  width: 110px;
  padding: 11px 12px;
  border: 1px solid #d7e1ee;
  border-radius: 12px;
  font: inherit;
}
.toolbar-actions input.book-input {
  width: 140px;
}
.history-link-card {
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  border-radius: 20px;
  padding: 18px;
  margin-bottom: 22px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  flex-wrap: wrap;
}
.history-link-card h3 {
  margin: 0 0 6px;
  font-size: 20px;
  color: #173154;
}
.history-link-card p {
  margin: 0;
  color: #64748b;
  font-size: 14px;
}
.btn-secondary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 11px 18px;
  background: rgba(22, 59, 101, 0.08);
  color: #163b65;
  border: 1px solid rgba(22, 59, 101, 0.14);
  border-radius: 12px;
  text-decoration: none;
  font-size: 14px;
  font-weight: 700;
}
.print-sheet {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 24px;
  box-shadow: var(--shadow);
  padding: 10px;
}
.page { width: 210mm; height: 297mm; padding: 8mm; box-sizing: border-box; page-break-after: always; display: flex; flex-direction: column; gap: 2.5mm; background: #fff; border-radius: 18px; }
.voucher-border { border: 2.6px dashed #1f456f; border-radius: 12px; padding: 4px; display: flex; justify-content: space-between; gap: 3.5%; position: relative; height: calc((297mm - 16mm - 5*2.5mm)/6 - 1.5mm); background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%); box-shadow: inset 0 0 0 1px rgba(31, 69, 111, 0.12); }
.column { width: 48%; display: flex; flex-direction: column; gap: 2px; }
.office-copy .voucher-body {
  padding-left: 34px;
}
.voucher-copy-title { text-align: center; font-weight: 700; font-size: 11px; margin-bottom: 2px; color: #36557d; }
.voucher { width: 100%; display: flex; flex-direction: column; height: 100%; position: relative; overflow: hidden; }
.voucher-header { font-weight: bold; font-size: 14px; border-bottom: 1.6px solid #1f456f; padding-bottom: 1px; position: relative; }
.voucher-header span.sr-title { display: block; text-align: center; }
.voucher-header span.sn { position: absolute; top: 0; right: 0; font-size:10px; }
.voucher-header p.location { font-size: 11px; margin: 0; text-align: center; color: #5e738d; }
.voucher-body { margin-top: 2px; font-size: 11px; line-height: 1.1; flex: 1; padding-bottom: 14px; }
.voucher-body p { margin: 4px 0; }
.voucher-body p:last-child { margin-bottom: 0; }
.voucher-qr {
  position: absolute;
  right: 4px;
  top: 52px;
  display: flex;
  justify-content: flex-end;
}
.voucher-qr img {
  width: 34px;
  height: 34px;
  display: block;
}
.voucher-footer { position: absolute; left: 0; right: 14px; bottom: 7px; display: flex; justify-content: flex-end; font-size: 10px; border-top: 1.6px solid #1f456f; padding-top: 1px; }
.cutter-line { position: absolute; top: 0; bottom: 0; left: 50%; border-left: 2.4px dashed #5d7390; pointer-events: none; }
.watermark { position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 50px; color: rgba(0,0,0,0.05); font-weight: bold; pointer-events: none; user-select: none; }

.btn-print-page { padding: 11px 18px; background: linear-gradient(135deg, #2e86de, #1b5fa7); color:#fff; border:none; border-radius:12px; cursor:pointer; font-size:14px; font-weight:700; box-shadow: 0 10px 18px rgba(46, 134, 222, 0.20); }

/* Print styles */
@media print {
    @page { size: A4; margin: 0; }
    body { margin: 0; padding: 0; }
    .page {
      width: 210mm;
      height: 297mm;
      padding: 6mm;
      gap: 2mm;
      border-radius: 0;
      page-break-after: always;
    }
    .voucher-border { page-break-inside: avoid; }
    .navbar, .page-shell { display: none; }
    .print-sheet { box-shadow: none; border: none; padding: 0; border-radius: 0; }
    .voucher-border {
      height: calc((297mm - 12mm - 5*2mm)/6 - 1.5mm);
      padding: 4px;
      border-width: 2.4px;
    }
}

@media (max-width: 900px) {
  .toolbar-card { flex-direction: column; align-items: flex-start; }
}
</style>
</head>
<body>

<!-- Drawer -->
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<!-- Navbar -->
<div class="navbar">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">Voucher Print</div>
  </div>
  <div class="nav-right">
    <div class="profile"><span style="opacity:.85;">Admin</span> <strong><?= htmlspecialchars($admin['admin_name']) ?></strong></div>
    <form action="admin_logout.php" method="POST">
      <button type="submit" class="btn-logout">Logout</button>
    </form>
  </div>
</div>
<div class="page-shell">
  <div class="hero-card">
    <span class="eyebrow">Voucher Sheet</span>
    <h1>Printable customer and office copy vouchers in one clean layout.</h1>
    <p>Review the final sheet, then print a full A4 page with paired office and customer copies. The print view hides the admin chrome automatically.</p>
    <div class="hero-meta">
      <div class="hero-pill">
        <span>Per Page</span>
        <strong><?= (int) $vouchers_per_page ?> vouchers</strong>
      </div>
      <div class="hero-pill">
        <span>Total Requested</span>
        <strong><?= (int) $voucherCount ?> vouchers</strong>
      </div>
      <div class="hero-pill">
        <span>Mode</span>
        <strong><?= $isReprintRequest ? 'Reprint Batch' : 'New Generate' ?></strong>
      </div>
      <div class="hero-pill">
        <span>Book No</span>
        <strong><?= $bookNo !== '' ? htmlspecialchars($bookNo) : 'Not set' ?></strong>
      </div>
      <div class="hero-pill">
        <span>Timezone</span>
        <strong>Asia/Dhaka</strong>
      </div>
      <div class="hero-pill">
        <span>Prepared By</span>
        <strong><?= htmlspecialchars($admin['admin_name']) ?></strong>
      </div>
    </div>
  </div>
  <div class="toolbar-card">
    <div class="toolbar-note">Use the print button to generate the final A4 voucher sheet without the navbar and admin controls.</div>
    <div class="toolbar-actions">
      <form method="GET">
        <input type="number" name="count" min="1" max="300" value="<?= (int) $voucherCount ?>" placeholder="Voucher count">
        <input type="text" name="book_no" class="book-input" value="<?= htmlspecialchars($bookNo) ?>" placeholder="Book No">
        <?php if ($isReprintRequest): ?>
          <input type="hidden" name="batch_id" value="<?= htmlspecialchars($requestedBatchId) ?>">
        <?php endif; ?>
        <button type="submit" class="btn-print-page"><?= $isReprintRequest ? 'Reload Batch' : 'Generate Sheet' ?></button>
      </form>
      <button type="button" class="btn-print-page" onclick="window.print()">Print Vouchers</button>
    </div>
  </div>
  <div class="history-link-card">
    <div>
      <h3>Stored Voucher History</h3>
      <p>Database-এ save হওয়া সব generated voucher আলাদা page-এ দেখুন।</p>
    </div>
    <a class="btn-secondary" href="voucher_history.php">Open Voucher History</a>
  </div>
</div>

<div class="print-sheet">
<?php for ($pageIndex = 0; $pageIndex < $totalPages; $pageIndex++): ?>
<div class="page">
<?php
for($i=0; $i<$vouchers_per_page; $i++):
    $serial = ($pageIndex * $vouchers_per_page) + $i + 1;
    if ($serial > $voucherCount) {
        break;
    }
    $voucherData = $generatedVouchers[$serial - 1] ?? null;
    if ($voucherData) {
        $SN = $voucherData['sn'];
        $bookNoForVoucher = $voucherData['book_no'];
        $qrPayload = $voucherData['qr_payload'];
    } else {
        $previewBatchId = $latestBatchId !== '' ? $latestBatchId : 'BATCH-PREVIEW';
        $previewBookNo = $bookNo !== '' ? $bookNo : 'N/A';
        $SN = $serial
              . date('His')
              . date('d')
              . date('m')
              . date('y');
        $bookNoForVoucher = $bookNo;
        $qrPayload = 'SR Communication|BATCH:' . $previewBatchId . '|BOOK:' . $previewBookNo . '|SN:' . $SN;
    }
    $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . rawurlencode($qrPayload);
?>
    <div class="voucher-border">
        <div class="watermark">SR COMMUNICATION</div>
        <div class="cutter-line"></div>

        <!-- OFFICE COPY -->
        <div class="column office-copy">
            <div class="voucher-copy-title">OFFICE COPY</div>
            <div class="voucher">
                <div class="voucher-header">
                    <span class="sr-title">SR Communication</span>
                    <span class="sn">SN: <?= $SN ?></span>
                    <p class="location">Faguardiar, Bagatipara, Natore</p>
                </div>
                <div class="voucher-body">
                    <p>Name: ____________________________</p>
                    <p>Month: ___________________________</p>
                    <p>Amount: __________________________</p>
                    <p>Book No: <?= $bookNoForVoucher !== '' ? htmlspecialchars($bookNoForVoucher) : '____________________' ?></p>
                    <div class="voucher-qr">
                        <img src="<?= htmlspecialchars($qrUrl) ?>" alt="QR Code">
                    </div>
                </div>
                <div class="voucher-footer">
                    <span>Signature: ____________</span>
                </div>
            </div>
        </div>

        <!-- CUSTOMER COPY -->
        <div class="column">
            <div class="voucher-copy-title">CUSTOMER COPY</div>
            <div class="voucher">
                <div class="voucher-header">
                    <span class="sr-title">SR Communication</span>
                    <span class="sn">SN: <?= $SN ?></span>
                    <p class="location">Faguardiar, Bagatipara, Natore</p>
                </div>
                <div class="voucher-body">
                    <p>Name: ____________________________</p>
                    <p>Month: ___________________________</p>
                    <p>Amount: __________________________</p>
                    <p>Book No: <?= $bookNoForVoucher !== '' ? htmlspecialchars($bookNoForVoucher) : '____________________' ?></p>
                    <div class="voucher-qr">
                        <img src="<?= htmlspecialchars($qrUrl) ?>" alt="QR Code">
                    </div>
                </div>
                <div class="voucher-footer">
                    <span>Signature: ____________</span>
                </div>
            </div>
        </div>
    </div>
<?php endfor; ?>
</div>
<?php endfor; ?>

<script>
function openDrawer() { document.getElementById("appDrawer").style.width = "250px"; }
function closeDrawer() { document.getElementById("appDrawer").style.width = "0"; }
</script>

</div>
</body>
</html>

