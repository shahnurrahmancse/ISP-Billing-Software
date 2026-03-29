<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = (int) $_SESSION['admin_id'];
$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function monthName(int $monthNumber): string
{
    return date("F", mktime(0, 0, 0, $monthNumber, 10));
}

$stmt = $conn->prepare("SELECT admin_name FROM admins WHERE admin_id = ?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc() ?: ['admin_name' => 'Admin'];
$stmt->close();

$notifSql = "
  SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
  FROM payments p
  JOIN users u ON p.user_id = u.userid
  WHERE p.admin_status = 'Pending'
  ORDER BY p.payment_date DESC
";
$notifResult = $conn->query($notifSql);
$pendingCount = $notifResult ? $notifResult->num_rows : 0;

$yearSql = "SELECT DISTINCT YEAR(expense_date) AS year FROM expenses WHERE product_name LIKE '%Bandwidth%' ORDER BY year DESC";
$yearResult = $conn->query($yearSql);

$selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : null;
if (!$selectedYear && $yearResult && $yearResult->num_rows > 0) {
    $yearResult->data_seek(0);
    $selectedYear = (int) ($yearResult->fetch_assoc()['year'] ?? date('Y'));
}
if (!$selectedYear) {
    $selectedYear = (int) date('Y');
}

$totalYearCost = 0.0;
$totalSql = "SELECT SUM(quantity * price) AS total_costing FROM expenses WHERE product_name LIKE '%Bandwidth%' AND YEAR(expense_date) = ?";
$totalStmt = $conn->prepare($totalSql);
$totalStmt->bind_param("i", $selectedYear);
$totalStmt->execute();
$totalResult = $totalStmt->get_result()->fetch_assoc();
$totalYearCost = (float) ($totalResult['total_costing'] ?? 0);
$totalStmt->close();

$monthSql = "
    SELECT MONTH(expense_date) AS month, SUM(quantity * price) AS total_costing
    FROM expenses
    WHERE product_name LIKE '%Bandwidth%' AND YEAR(expense_date) = ?
    GROUP BY MONTH(expense_date)
    ORDER BY MONTH(expense_date)
";
$monthStmt = $conn->prepare($monthSql);
$monthStmt->bind_param("i", $selectedYear);
$monthStmt->execute();
$monthResult = $monthStmt->get_result();

$monthRows = [];
$peakMonthCost = 0.0;
$recordCount = 0;

while ($row = $monthResult->fetch_assoc()) {
    $monthNum = (int) $row['month'];
    $monthTotal = (float) $row['total_costing'];

    $detailSql = "
        SELECT expense_id, product_name, quantity, price, shop_name, company_name, expense_date, status
        FROM expenses
        WHERE product_name LIKE '%Bandwidth%' AND YEAR(expense_date) = ? AND MONTH(expense_date) = ?
        ORDER BY expense_date ASC
    ";
    $detailStmt = $conn->prepare($detailSql);
    $detailStmt->bind_param("ii", $selectedYear, $monthNum);
    $detailStmt->execute();
    $detailResult = $detailStmt->get_result();

    $details = [];
    while ($detail = $detailResult->fetch_assoc()) {
        $detail['total_price'] = (float) $detail['quantity'] * (float) $detail['price'];
        $details[] = $detail;
    }
    $detailStmt->close();

    $recordCount += count($details);
    $peakMonthCost = max($peakMonthCost, $monthTotal);

    $monthRows[] = [
        'month_num' => $monthNum,
        'month_name' => monthName($monthNum),
        'total_costing' => $monthTotal,
        'details' => $details,
    ];
}
$monthStmt->close();

$averageMonthlyCost = count($monthRows) > 0 ? ($totalYearCost / count($monthRows)) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bandwidth Costing - Monthly Report</title>
  <style>
    :root {
      --bg: #edf3fa;
      --panel: rgba(255, 255, 255, 0.96);
      --panel-soft: #f7faff;
      --text: #10233d;
      --muted: #607694;
      --primary: #1560d7;
      --primary-deep: #0f4ba8;
      --accent: #17a2b8;
      --accent-deep: #0f7e90;
      --warning: #f4a629;
      --warning-deep: #d77b00;
      --danger: #df5a64;
      --danger-deep: #ba2b38;
      --border: rgba(20, 55, 97, 0.1);
      --shadow: 0 24px 60px rgba(18, 42, 72, 0.14);
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: "Segoe UI", sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(21, 96, 215, 0.12), transparent 28%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 110;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 18px;
      padding: 16px 28px;
      color: #fff;
      background: linear-gradient(135deg, #102b49, #1b4978);
      box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
    }

    .nav-left,
    .nav-right {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .title-group {
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .title {
      font-size: 22px;
      font-weight: 700;
    }

    .title-group span {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.78);
      letter-spacing: 0.02em;
    }

    .drawer-btn,
    .notification-toggle {
      width: 44px;
      height: 44px;
      border-radius: 50%;
      border: 0;
      color: #fff;
      background: rgba(255, 255, 255, 0.14);
      cursor: pointer;
      display: grid;
      place-items: center;
      font-size: 18px;
    }

    .notification { position: relative; cursor: pointer; }

    .badge {
      position: absolute;
      top: -4px;
      right: -4px;
      padding: 3px 7px;
      border-radius: 999px;
      background: var(--danger);
      color: #fff;
      font-size: 11px;
      font-weight: 700;
    }

    .dropdown {
      position: absolute;
      top: 58px;
      right: 0;
      width: 320px;
      max-height: 320px;
      overflow-y: auto;
      display: none;
      background: #fff;
      border: 1px solid var(--border);
      border-radius: 18px;
      box-shadow: var(--shadow);
      z-index: 120;
    }

    .dropdown.show { display: block; }

    .dropdown a,
    .dropdown .empty {
      display: block;
      padding: 12px 14px;
      border-bottom: 1px solid rgba(20, 55, 97, 0.08);
      text-decoration: none;
      color: #28476d;
      font-size: 14px;
      line-height: 1.5;
    }

    .dropdown a:last-child,
    .dropdown .empty:last-child { border-bottom: 0; }

    .profile {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .profile span {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.72);
    }

    .profile strong {
      font-size: 15px;
      color: #fff;
    }

    .app-drawer {
      position: fixed;
      top: 0;
      left: 0;
      width: 0;
      height: 100%;
      overflow: hidden;
      z-index: 220;
      background: linear-gradient(180deg, #102b49 0%, #1b4978 100%);
      box-shadow: 16px 0 40px rgba(16, 43, 73, 0.25);
      transition: width 0.28s ease;
    }

    .drawer-shell {
      width: 320px;
      max-width: calc(100vw - 22px);
      height: 100%;
      padding: 16px 14px 18px;
      background: transparent;
      color: #fff;
    }

    .drawer-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 14px;
      padding: 10px 8px 18px;
    }

    .drawer-brand {
      display: grid;
      gap: 5px;
    }

    .drawer-kicker {
      display: inline-flex;
      width: fit-content;
      padding: 7px 10px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
      color: rgba(255, 255, 255, 0.86);
      font-size: 12px;
      font-weight: 700;
    }

    .drawer-brand strong {
      font-size: 22px;
      line-height: 1.1;
    }

    .drawer-brand small {
      color: rgba(255, 255, 255, 0.72);
      line-height: 1.6;
      font-size: 13px;
    }

    .drawer-close {
      width: 42px;
      height: 42px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.14);
      color: #fff;
      font-size: 24px;
      cursor: pointer;
      display: grid;
      place-items: center;
    }

    .drawer-links {
      display: grid;
      gap: 8px;
      height: calc(100% - 112px);
      overflow-y: auto;
      padding: 6px 4px 10px;
    }

    .app-drawer a {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 13px 14px;
      border-radius: 18px;
      text-decoration: none;
      color: rgba(255, 255, 255, 0.9);
      border: 1px solid transparent;
      background: rgba(255, 255, 255, 0.04);
      transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease;
    }

    .app-drawer a:hover {
      transform: translateX(3px);
      background: rgba(255, 255, 255, 0.08);
      border-color: rgba(255, 255, 255, 0.08);
    }

    .app-drawer a.active {
      background: linear-gradient(135deg, rgba(21, 96, 215, 0.9), rgba(11, 67, 150, 0.94));
      border-color: rgba(255, 255, 255, 0.12);
      box-shadow: 0 14px 24px rgba(6, 21, 42, 0.2);
    }

    .drawer-icon {
      width: 36px;
      height: 36px;
      flex: 0 0 36px;
      display: grid;
      place-items: center;
      border-radius: 12px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 17px;
    }

    .drawer-label {
      font-size: 14px;
      font-weight: 600;
    }

    .page {
      width: min(1180px, calc(100% - 28px));
      margin: 24px auto 36px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.15fr 0.85fr;
      gap: 20px;
      margin-bottom: 20px;
    }

    .hero-card,
    .stat-card,
    .panel,
    .toolbar-card,
    .month-details {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 28px;
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 28px;
      color: #fff;
      background:
        radial-gradient(circle at top right, rgba(255, 255, 255, 0.1), transparent 30%),
        linear-gradient(145deg, var(--accent), var(--accent-deep));
    }

    .eyebrow {
      display: inline-flex;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
      font-weight: 700;
    }

    .hero-card h1 {
      margin: 18px 0 10px;
      font-size: clamp(28px, 4vw, 42px);
      line-height: 1.08;
    }

    .hero-card p {
      margin: 0;
      max-width: 620px;
      color: rgba(255, 255, 255, 0.84);
      line-height: 1.7;
    }

    .hero-meta {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
      margin-top: 22px;
    }

    .meta-chip {
      padding: 14px 15px;
      border-radius: 18px;
      background: rgba(255, 255, 255, 0.12);
      border: 1px solid rgba(255, 255, 255, 0.14);
    }

    .meta-chip span {
      display: block;
      margin-bottom: 6px;
      font-size: 12px;
      color: rgba(255, 255, 255, 0.74);
    }

    .meta-chip strong {
      font-size: 15px;
    }

    .hero-side {
      display: grid;
      gap: 16px;
    }

    .stat-card {
      padding: 22px;
    }

    .summary-main {
      color: #fff;
      background:
        radial-gradient(circle at top right, rgba(255, 255, 255, 0.08), transparent 30%),
        linear-gradient(145deg, #102f57, #0e2340);
    }

    .stat-label {
      margin-bottom: 8px;
      font-size: 13px;
      color: var(--muted);
    }

    .summary-main .stat-label,
    .summary-main .stat-note {
      color: rgba(255, 255, 255, 0.74);
    }

    .stat-value {
      font-size: 30px;
      font-weight: 800;
      line-height: 1.1;
    }

    .stat-note {
      margin-top: 8px;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.6;
    }

    .toolbar {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 18px;
      flex-wrap: wrap;
      margin-bottom: 20px;
    }

    .toolbar-card {
      padding: 18px;
      display: flex;
      align-items: center;
      gap: 14px;
      flex-wrap: wrap;
    }

    .toolbar-copy h2 {
      margin: 0;
      font-size: 24px;
    }

    .toolbar-copy p {
      margin: 8px 0 0;
      color: var(--muted);
      line-height: 1.65;
    }

    .toolbar-form {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .toolbar-form select,
    .toolbar-form a {
      padding: 12px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: #fff;
      color: var(--text);
      text-decoration: none;
      font: inherit;
    }

    .toolbar-form select {
      min-width: 130px;
    }

    .add-btn {
      background: linear-gradient(135deg, var(--primary), var(--primary-deep)) !important;
      border-color: transparent !important;
      color: #fff !important;
      font-weight: 700;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 20px;
    }

    .months-list {
      display: grid;
      gap: 16px;
    }

    .month-card {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      padding: 18px 20px;
      border-radius: 22px;
      color: #fff;
      background: linear-gradient(135deg, var(--primary), var(--primary-deep));
      cursor: pointer;
      box-shadow: 0 18px 34px rgba(21, 96, 215, 0.18);
    }

    .month-card strong {
      display: block;
      font-size: 20px;
    }

    .month-card small {
      display: block;
      margin-top: 4px;
      color: rgba(255, 255, 255, 0.8);
      font-size: 13px;
    }

    .month-cost {
      text-align: right;
      font-size: 18px;
      font-weight: 800;
      white-space: nowrap;
    }

    .month-details {
      display: none;
      padding: 18px;
      margin-top: -2px;
    }

    .month-details.open {
      display: block;
    }

    .table-wrap {
      overflow: auto;
      border: 1px solid var(--border);
      border-radius: 18px;
      background: #fff;
    }

    table {
      width: 100%;
      border-collapse: collapse;
    }

    th, td {
      padding: 12px 14px;
      border-bottom: 1px solid rgba(20, 55, 97, 0.08);
      text-align: left;
      font-size: 14px;
    }

    th {
      background: #f5f9ff;
      color: #28476d;
      font-weight: 700;
      white-space: nowrap;
    }

    tbody tr:hover {
      background: #fafcff;
    }

    .amount {
      font-weight: 700;
      color: #183b66;
      white-space: nowrap;
    }

    .status-pill {
      display: inline-flex;
      align-items: center;
      padding: 6px 10px;
      border-radius: 999px;
      background: rgba(23, 162, 184, 0.12);
      color: var(--accent-deep);
      font-size: 12px;
      font-weight: 700;
    }

    .action-group {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }

    .action-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 7px 10px;
      border-radius: 10px;
      text-decoration: none;
      font-size: 12px;
      font-weight: 700;
      white-space: nowrap;
    }

    .action-link.edit {
      background: rgba(244, 166, 41, 0.15);
      color: #8b5900;
    }

    .action-link.delete {
      background: rgba(223, 90, 100, 0.14);
      color: #b12c39;
    }

    .empty-state {
      padding: 26px 18px;
      text-align: center;
      color: var(--muted);
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 24px;
      box-shadow: var(--shadow);
    }

    @media (max-width: 980px) {
      .hero,
      .stats-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 760px) {
      .navbar {
        padding: 14px 16px;
        flex-wrap: wrap;
      }

      .nav-left {
        flex: 1 1 auto;
      }

      .nav-right {
        width: 100%;
        justify-content: space-between;
      }

      .page {
        width: min(100%, calc(100% - 18px));
      }

      .hero-meta {
        grid-template-columns: 1fr;
      }

      .toolbar-card {
        width: 100%;
      }

      .toolbar-form {
        width: 100%;
      }

      .toolbar-form select,
      .toolbar-form a {
        width: 100%;
      }

      .drawer-shell {
        width: min(320px, calc(100vw - 18px));
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <div class="navbar">
    <div class="nav-left">
      <button type="button" class="drawer-btn" onclick="openDrawer()">☰</button>
      <div class="title-group">
        <div class="title">Bandwidth Costing</div>
        <span>Yearly bandwidth spending and monthly costing breakdown</span>
      </div>
    </div>
    <div class="nav-right">
      <div class="notification" onclick="toggleDropdown()">
        <button type="button" class="notification-toggle">🔔</button>
        <?php if ($pendingCount > 0): ?>
          <span class="badge"><?= $pendingCount ?></span>
        <?php endif; ?>
        <div class="dropdown" id="notifDropdown">
          <?php if ($pendingCount > 0 && $notifResult): ?>
            <?php while ($notice = $notifResult->fetch_assoc()): ?>
              <a href="payment_action.php">Payment pending: <?= h($notice['fullname']) ?> - <?= h($notice['payment_month']) ?> <?= h($notice['payment_year']) ?></a>
            <?php endwhile; ?>
          <?php else: ?>
            <div class="empty">No new notifications</div>
          <?php endif; ?>
        </div>
      </div>
      <div class="profile">
        <span>Admin</span>
        <strong><?= h($admin['admin_name']) ?></strong>
      </div>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Bandwidth Analytics</span>
        <h1><?= h((string) $selectedYear) ?> bandwidth costing report</h1>
        <p>Track yearly bandwidth spending, inspect month-by-month totals, and review each cost entry with edit and delete access from one cleaner admin view.</p>
        <div class="hero-meta">
          <div class="meta-chip">
            <span>Selected Year</span>
            <strong><?= h((string) $selectedYear) ?></strong>
          </div>
          <div class="meta-chip">
            <span>Months with Records</span>
            <strong><?= number_format(count($monthRows)) ?></strong>
          </div>
          <div class="meta-chip">
            <span>Peak Month Cost</span>
            <strong>Tk <?= number_format($peakMonthCost, 2) ?></strong>
          </div>
        </div>
      </div>
      <div class="hero-side">
        <div class="stat-card summary-main">
          <div class="stat-label">Total Yearly Cost</div>
          <div class="stat-value">Tk <?= number_format($totalYearCost, 2) ?></div>
          <div class="stat-note">Combined bandwidth expense for the selected year based on all matching costing entries.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Average Per Active Month</div>
          <div class="stat-value">Tk <?= number_format($averageMonthlyCost, 2) ?></div>
          <div class="stat-note">Average monthly spend considering only months that contain recorded bandwidth costs.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Total Costing Rows</div>
          <div class="stat-value"><?= number_format($recordCount) ?></div>
          <div class="stat-note">Number of individual bandwidth-related expense rows available in this report.</div>
        </div>
      </div>
    </section>

    <div class="toolbar">
      <div class="toolbar-copy">
        <h2>Bandwidth Costing Breakdown</h2>
        <p>Select a year, add new costing entries, and expand each month to review bandwidth purchase details.</p>
      </div>
      <div class="toolbar-card">
        <form method="GET" class="toolbar-form">
          <select name="year" onchange="this.form.submit()">
            <?php if ($yearResult && $yearResult->num_rows > 0): ?>
              <?php $yearResult->data_seek(0); ?>
              <?php while ($row = $yearResult->fetch_assoc()): ?>
                <option value="<?= (int) $row['year'] ?>" <?= (int) $row['year'] === $selectedYear ? 'selected' : '' ?>><?= (int) $row['year'] ?></option>
              <?php endwhile; ?>
            <?php else: ?>
              <option value="<?= $selectedYear ?>"><?= $selectedYear ?></option>
            <?php endif; ?>
          </select>
          <a href="add_costing.php" class="add-btn">Add New Bandwidth Costing</a>
        </form>
      </div>
    </div>

    <section class="stats-grid">
      <div class="stat-card">
        <div class="stat-label">Selected Year</div>
        <div class="stat-value"><?= h((string) $selectedYear) ?></div>
        <div class="stat-note">Current reporting year for bandwidth cost analytics and costing detail review.</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Highest Month</div>
        <div class="stat-value">Tk <?= number_format($peakMonthCost, 2) ?></div>
        <div class="stat-note">Most expensive month based on total recorded bandwidth costing.</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Recorded Months</div>
        <div class="stat-value"><?= number_format(count($monthRows)) ?></div>
        <div class="stat-note">How many months in the selected year contain at least one bandwidth record.</div>
      </div>
    </section>

    <?php if (!empty($monthRows)): ?>
      <section class="months-list">
        <?php foreach ($monthRows as $index => $monthRow): ?>
          <?php $detailsId = 'details_' . $monthRow['month_num']; ?>
          <div>
            <div class="month-card" onclick="toggleDetails('<?= h($detailsId) ?>')">
              <div>
                <strong><?= h($monthRow['month_name']) ?></strong>
                <small><?= count($monthRow['details']) ?> record(s) found</small>
              </div>
              <div class="month-cost">Tk <?= number_format($monthRow['total_costing'], 2) ?></div>
            </div>

            <div class="month-details<?= $index === 0 ? ' open' : '' ?>" id="<?= h($detailsId) ?>">
              <div class="table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Product Name</th>
                      <th>Quantity</th>
                      <th>Unit Price</th>
                      <th>Total Price</th>
                      <th>Shop Name</th>
                      <th>Company</th>
                      <th>Expense Date</th>
                      <th>Status</th>
                      <th>Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!empty($monthRow['details'])): ?>
                      <?php foreach ($monthRow['details'] as $detail): ?>
                        <tr>
                          <td><?= h((string) $detail['product_name']) ?></td>
                          <td><?= number_format((float) $detail['quantity'], 0) ?></td>
                          <td class="amount">Tk <?= number_format((float) $detail['price'], 2) ?></td>
                          <td class="amount">Tk <?= number_format((float) $detail['total_price'], 2) ?></td>
                          <td><?= h((string) ($detail['shop_name'] ?? 'N/A')) ?></td>
                          <td><?= h((string) ($detail['company_name'] ?? 'N/A')) ?></td>
                          <td><?= h((string) $detail['expense_date']) ?></td>
                          <td><span class="status-pill"><?= h((string) ($detail['status'] ?? 'N/A')) ?></span></td>
                          <td>
                            <div class="action-group">
                              <a href="edit_costing.php?id=<?= (int) $detail['expense_id'] ?>" class="action-link edit">Edit</a>
                              <a href="delete_costing.php?id=<?= (int) $detail['expense_id'] ?>" class="action-link delete" onclick="return confirm('Are you sure?')">Delete</a>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="9" style="text-align:center; color: var(--muted);">No records found for this month.</td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </section>
    <?php else: ?>
      <div class="empty-state">
        No bandwidth costing records found for <?= h((string) $selectedYear) ?>.
      </div>
    <?php endif; ?>
  </main>

  <script>
    function toggleDetails(id) {
      const element = document.getElementById(id);
      if (!element) {
        return;
      }
      element.classList.toggle("open");
    }

    function openDrawer() {
      document.getElementById("appDrawer").style.width = "250px";
    }

    function closeDrawer() {
      document.getElementById("appDrawer").style.width = "0";
    }

    function toggleDropdown() {
      document.getElementById("notifDropdown").classList.toggle("show");
    }

    window.onclick = function(event) {
      if (!event.target.closest(".notification")) {
        const dropdown = document.getElementById("notifDropdown");
        if (dropdown) {
          dropdown.classList.remove("show");
        }
      }
    };
  </script>
</body>
</html>
