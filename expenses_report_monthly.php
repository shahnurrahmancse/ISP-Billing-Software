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

$selectedMonth = (int) ($_GET['month'] ?? date("m"));
$selectedYear = (int) ($_GET['year'] ?? date("Y"));
$monthName = date("F", mktime(0, 0, 0, $selectedMonth, 1));

$stmtTotal = $conn->prepare("
    SELECT SUM(price * quantity) AS total_expense
    FROM expenses
    WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?
");
$stmtTotal->bind_param("ii", $selectedMonth, $selectedYear);
$stmtTotal->execute();
$totalExpense = (float) ($stmtTotal->get_result()->fetch_assoc()['total_expense'] ?? 0);
$stmtTotal->close();

$stmtList = $conn->prepare("
    SELECT expense_date, product_name, shop_name, quantity, price
    FROM expenses
    WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?
    ORDER BY expense_date ASC
");
$stmtList->bind_param("ii", $selectedMonth, $selectedYear);
$stmtList->execute();
$listResult = $stmtList->get_result();

$rows = [];
$maxAmount = 0;
while ($row = $listResult->fetch_assoc()) {
    $total = (float) $row['price'] * (float) $row['quantity'];
    $row['total'] = $total;
    $rows[] = $row;
    if ($total > $maxAmount) {
        $maxAmount = $total;
    }
}
$stmtList->close();

$expenseCount = count($rows);
$averageExpense = $expenseCount > 0 ? ($totalExpense / $expenseCount) : 0;
$peakExpense = $maxAmount;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Monthly Expense Report</title>
  <style>
    :root {
      --bg: #edf3fa;
      --panel: rgba(255, 255, 255, 0.96);
      --panel-soft: #f7faff;
      --text: #10233d;
      --muted: #607694;
      --primary: #1560d7;
      --primary-deep: #0f4ba8;
      --danger: #df5a64;
      --danger-deep: #ba2b38;
      --border: rgba(20, 55, 97, 0.1);
      --shadow: 0 24px 60px rgba(18, 42, 72, 0.14);
    }

    * {
      box-sizing: border-box;
    }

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

    .title {
      font-size: 22px;
      font-weight: 700;
    }

    .title-group {
      display: flex;
      flex-direction: column;
      gap: 3px;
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
      box-shadow: none;
    }

    .notification {
      position: relative;
      cursor: pointer;
    }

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

    .dropdown.show {
      display: block;
    }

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
    .dropdown .empty:last-child {
      border-bottom: 0;
    }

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

    .nav-pill {
      display: inline-flex;
      align-items: center;
      padding: 9px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.12);
      color: #fff;
      font-size: 12px;
      font-weight: 700;
    }

    .logout-btn {
      padding: 10px 16px;
      border: 0;
      border-radius: 12px;
      background: #dc3545;
      color: #fff;
      font-weight: 700;
      cursor: pointer;
      box-shadow: 0 12px 20px rgba(220, 53, 69, 0.18);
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
    .filter-form {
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
        linear-gradient(145deg, var(--danger), var(--danger-deep));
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

    .summary-total {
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

    .summary-total .stat-label,
    .summary-total .stat-note {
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
      align-items: flex-end;
      gap: 16px;
      flex-wrap: wrap;
      margin-bottom: 18px;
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

    .filter-form {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
      padding: 14px;
      border-radius: 20px;
    }

    .filter-form select,
    .filter-form button {
      padding: 12px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      font: inherit;
      background: #fff;
      color: var(--text);
    }

    .primary-btn {
      background: linear-gradient(135deg, var(--primary), var(--primary-deep)) !important;
      border-color: transparent !important;
      color: #fff !important;
      font-weight: 700;
      cursor: pointer;
    }

    .secondary-btn {
      background: #eef4fb !important;
      font-weight: 700;
      cursor: pointer;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 20px;
    }

    .report-grid {
      display: grid;
      grid-template-columns: 1.1fr 0.9fr;
      gap: 20px;
    }

    .panel {
      padding: 24px;
    }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      margin-bottom: 16px;
    }

    .panel-head h3 {
      margin: 0;
      font-size: 22px;
    }

    .panel-head p {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 14px;
    }

    .chip {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: #eef4fb;
      color: var(--primary);
      font-size: 12px;
      font-weight: 700;
      white-space: nowrap;
    }

    .table-wrap {
      overflow: auto;
      border: 1px solid var(--border);
      border-radius: 20px;
      background: #fff;
    }

    table {
      width: 100%;
      border-collapse: collapse;
    }

    th,
    td {
      padding: 14px 16px;
      text-align: left;
      border-bottom: 1px solid rgba(20, 55, 97, 0.08);
    }

    th {
      position: sticky;
      top: 0;
      background: #f5f9ff;
      color: #28476d;
      font-size: 13px;
      font-weight: 700;
    }

    tbody tr:hover {
      background: #fafcff;
    }

    .amount {
      font-weight: 700;
      color: #183b66;
    }

    .empty-row {
      padding: 26px 16px;
      text-align: center;
      color: var(--muted);
    }

    .chart-list {
      display: grid;
      gap: 14px;
    }

    .chart-row {
      display: grid;
      gap: 8px;
    }

    .chart-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }

    .chart-label {
      font-size: 14px;
      font-weight: 700;
    }

    .chart-sub {
      margin-top: 2px;
      font-size: 12px;
      color: var(--muted);
    }

    .chart-value {
      font-size: 13px;
      font-weight: 800;
      color: #183b66;
      white-space: nowrap;
    }

    .chart-track {
      width: 100%;
      height: 12px;
      border-radius: 999px;
      background: #edf3fa;
      overflow: hidden;
    }

    .chart-bar {
      height: 100%;
      border-radius: 999px;
      background: linear-gradient(135deg, var(--danger), #ff8764);
    }

    @media (max-width: 980px) {
      .hero,
      .report-grid,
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

      .filter-form {
        width: 100%;
      }

      .drawer-shell {
        width: min(320px, calc(100vw - 18px));
      }
    }

    @media print {
      .navbar,
      .filter-form,
      .toolbar-copy p,
      .chip {
        display: none !important;
      }

      body {
        background: #fff;
      }

      .page {
        width: 100%;
        margin: 0;
      }

      .hero-card,
      .stat-card,
      .panel {
        box-shadow: none;
        border: 1px solid #d9e2ef;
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
        <div class="title">Expenses Report (Monthly)</div>
        <span>Monthly finance tracking and spending analytics</span>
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
              <a href="payment_action.php">Payment pending: <?= h($notice['fullname']) ?>, <?= h($notice['payment_month']) ?> <?= h($notice['payment_year']) ?></a>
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
      <div class="nav-pill"><?= h($monthName) ?> <?= h((string) $selectedYear) ?></div>
      <form action="admin_logout.php" method="POST">
        <button class="logout-btn">Logout</button>
      </form>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Expense Analytics</span>
        <h1><?= h($monthName) ?> <?= h((string) $selectedYear) ?> expense report</h1>
        <p>Review monthly purchase activity, compare line totals, and print a cleaner report for finance tracking while keeping the existing reporting logic unchanged.</p>
        <div class="hero-meta">
          <div class="meta-chip">
            <span>Selected Period</span>
            <strong><?= h($monthName) ?> <?= h((string) $selectedYear) ?></strong>
          </div>
          <div class="meta-chip">
            <span>Entries Found</span>
            <strong><?= number_format($expenseCount) ?></strong>
          </div>
          <div class="meta-chip">
            <span>Peak Expense</span>
            <strong>Tk <?= number_format($peakExpense, 2) ?></strong>
          </div>
        </div>
      </div>
      <div class="hero-side">
        <div class="stat-card summary-total">
          <div class="stat-label">Total Expenses</div>
          <div class="stat-value">Tk <?= number_format($totalExpense, 2) ?></div>
          <div class="stat-note">Combined amount for all expense rows inside the selected month.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Average Per Entry</div>
          <div class="stat-value">Tk <?= number_format($averageExpense, 2) ?></div>
          <div class="stat-note">Average line total based on the currently filtered entries.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Pending Notifications</div>
          <div class="stat-value"><?= number_format($pendingCount) ?></div>
          <div class="stat-note">Payment requests waiting for admin review from the billing side.</div>
        </div>
      </div>
    </section>

    <div class="toolbar">
      <div class="toolbar-copy">
        <h2>Monthly Expense Report</h2>
        <p>Filter by month and year to inspect purchase records, shop activity and monthly finance totals.</p>
      </div>
      <form method="GET" class="filter-form">
        <select name="month">
          <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= $selectedMonth === $m ? 'selected' : '' ?>><?= h(date("F", mktime(0, 0, 0, $m, 1))) ?></option>
          <?php endfor; ?>
        </select>
        <select name="year">
          <?php for ($y = date("Y") - 5; $y <= date("Y") + 1; $y++): ?>
            <option value="<?= $y ?>" <?= $selectedYear === $y ? 'selected' : '' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
        <button type="submit" class="primary-btn">View Report</button>
        <button type="button" class="secondary-btn" onclick="window.print()">Print</button>
      </form>
    </div>

    <section class="stats-grid">
      <div class="stat-card">
        <div class="stat-label">Total Expense Rows</div>
        <div class="stat-value"><?= number_format($expenseCount) ?></div>
        <div class="stat-note">Individual shopping or supply entries included in this report.</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Highest Single Line</div>
        <div class="stat-value">Tk <?= number_format($peakExpense, 2) ?></div>
        <div class="stat-note">Largest product total across the currently selected list.</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Reporting Month</div>
        <div class="stat-value"><?= h($monthName) ?></div>
        <div class="stat-note">Current finance window being visualized on this report page.</div>
      </div>
    </section>

    <section class="report-grid">
      <div class="panel">
        <div class="panel-head">
          <div>
            <h3>Expense Details</h3>
            <p>Detailed list of products, shops, quantities and total line amounts.</p>
          </div>
          <span class="chip"><?= number_format($expenseCount) ?> items</span>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Date</th>
                <th>Product</th>
                <th>Shop</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($expenseCount > 0): ?>
                <?php foreach ($rows as $row): ?>
                  <tr>
                    <td><?= h(date("d M Y", strtotime($row['expense_date']))) ?></td>
                    <td><?= h((string) $row['product_name']) ?></td>
                    <td><?= h((string) $row['shop_name']) ?></td>
                    <td><?= number_format((float) $row['quantity'], 0) ?></td>
                    <td class="amount">Tk <?= number_format((float) $row['price'], 2) ?></td>
                    <td class="amount">Tk <?= number_format((float) $row['total'], 2) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="6" class="empty-row">No expenses found for <?= h($monthName) ?> <?= h((string) $selectedYear) ?>.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head">
          <div>
            <h3>Expense Chart</h3>
            <p>Visual comparison of line totals to quickly spot larger expenses.</p>
          </div>
          <span class="chip">Relative scale</span>
        </div>
        <div class="chart-list">
          <?php if ($expenseCount > 0): ?>
            <?php foreach ($rows as $row): ?>
              <?php $width = $maxAmount > 0 ? (($row['total'] / $maxAmount) * 100) : 0; ?>
              <div class="chart-row">
                <div class="chart-top">
                  <div>
                    <div class="chart-label"><?= h((string) $row['product_name']) ?></div>
                    <div class="chart-sub"><?= h((string) $row['shop_name']) ?> • <?= h(date("d M", strtotime($row['expense_date']))) ?></div>
                  </div>
                  <div class="chart-value">Tk <?= number_format((float) $row['total'], 0) ?></div>
                </div>
                <div class="chart-track">
                  <div class="chart-bar" style="width: <?= max(6, $width) ?>%"></div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty-row">No expense chart data is available for this month.</div>
          <?php endif; ?>
        </div>
      </div>
    </section>
  </main>

  <script>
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
        document.getElementById("notifDropdown").classList.remove("show");
      }
    };
  </script>
</body>
</html>
