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

$stmtIncome = $conn->prepare("
    SELECT SUM(amount) AS total_income
    FROM payments
    WHERE payment_month = ? AND payment_year = ?
");
$monthText = $monthName;
$stmtIncome->bind_param("si", $monthText, $selectedYear);
$stmtIncome->execute();
$totalIncome = (float) ($stmtIncome->get_result()->fetch_assoc()['total_income'] ?? 0);
$stmtIncome->close();

$stmtExpense = $conn->prepare("
    SELECT SUM(price * quantity) AS total_expense
    FROM expenses
    WHERE MONTH(expense_date) = ? AND YEAR(expense_date) = ?
");
$stmtExpense->bind_param("ii", $selectedMonth, $selectedYear);
$stmtExpense->execute();
$totalExpense = (float) ($stmtExpense->get_result()->fetch_assoc()['total_expense'] ?? 0);
$stmtExpense->close();

$profit = $totalIncome - $totalExpense;
$isProfit = $profit >= 0;
$marginPercent = $totalIncome > 0 ? (($profit / $totalIncome) * 100) : 0;
$expenseRatio = $totalIncome > 0 ? (($totalExpense / $totalIncome) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profit Report Monthly</title>
  <style>
    :root {
      --bg: #edf3fa;
      --panel: rgba(255, 255, 255, 0.96);
      --panel-soft: #f7faff;
      --text: #10233d;
      --muted: #607694;
      --primary: #1560d7;
      --primary-deep: #0f4ba8;
      --success: #1d9d66;
      --success-deep: #147a4d;
      --danger: #df5a64;
      --danger-deep: #ba2b38;
      --warning: #f4a629;
      --warning-deep: #d77b00;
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
        linear-gradient(145deg, #14365f, #0e2745);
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
        linear-gradient(145deg, <?= $isProfit ? "'#1d9d66, #147a4d'" : "'#f4a629, #d77b00'" ?>);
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
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 20px;
    }

    .summary-income {
      background: linear-gradient(145deg, rgba(29, 157, 102, 0.12), rgba(29, 157, 102, 0.03));
    }

    .summary-expense {
      background: linear-gradient(145deg, rgba(223, 90, 100, 0.12), rgba(223, 90, 100, 0.03));
    }

    .summary-margin {
      background: linear-gradient(145deg, rgba(21, 96, 215, 0.12), rgba(21, 96, 215, 0.03));
    }

    .summary-ratio {
      background: linear-gradient(145deg, rgba(244, 166, 41, 0.12), rgba(244, 166, 41, 0.03));
    }

    .panel {
      padding: 24px;
    }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      margin-bottom: 18px;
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

    .breakdown-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 18px;
    }

    .break-card {
      padding: 20px;
      border-radius: 22px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
    }

    .break-card h4 {
      margin: 0 0 8px;
      font-size: 18px;
    }

    .break-amount {
      font-size: 30px;
      font-weight: 800;
      line-height: 1.1;
      margin-bottom: 8px;
    }

    .break-note {
      color: var(--muted);
      font-size: 13px;
      line-height: 1.6;
    }

    .meter {
      margin-top: 14px;
      width: 100%;
      height: 12px;
      border-radius: 999px;
      background: #eaf0f7;
      overflow: hidden;
    }

    .meter-bar {
      height: 100%;
      border-radius: 999px;
      background: linear-gradient(135deg, var(--primary), #5aa1ff);
    }

    .insight-list {
      display: grid;
      gap: 14px;
    }

    .insight-item {
      display: flex;
      justify-content: space-between;
      gap: 16px;
      padding: 14px 15px;
      border-radius: 18px;
      border: 1px solid var(--border);
      background: var(--panel-soft);
    }

    .insight-item span {
      color: var(--muted);
      font-size: 13px;
    }

    .insight-item strong {
      text-align: right;
      font-size: 15px;
    }

    @media (max-width: 980px) {
      .hero,
      .stats-grid,
      .breakdown-grid {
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
      .filter-form {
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
        <div class="title">Profit Report (Monthly)</div>
        <span>Monthly income, expense and net performance summary</span>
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
        <span class="eyebrow">Profit Intelligence</span>
        <h1><?= h($monthName) ?> <?= h((string) $selectedYear) ?> profit summary</h1>
        <p>Track this month’s financial performance with income, expense, net profit or loss, and quick margin insight in one clearer management view.</p>
        <div class="hero-meta">
          <div class="meta-chip">
            <span>Selected Period</span>
            <strong><?= h($monthName) ?> <?= h((string) $selectedYear) ?></strong>
          </div>
          <div class="meta-chip">
            <span>Financial Result</span>
            <strong><?= $isProfit ? 'Net Profit' : 'Net Loss' ?></strong>
          </div>
          <div class="meta-chip">
            <span>Profit Margin</span>
            <strong><?= number_format($marginPercent, 2) ?>%</strong>
          </div>
        </div>
      </div>
      <div class="hero-side">
        <div class="stat-card summary-main">
          <div class="stat-label"><?= $isProfit ? 'Net Profit' : 'Net Loss' ?></div>
          <div class="stat-value">Tk <?= number_format(abs($profit), 2) ?></div>
          <div class="stat-note">Final monthly result after subtracting all recorded expenses from total income.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Profit Margin</div>
          <div class="stat-value"><?= number_format($marginPercent, 2) ?>%</div>
          <div class="stat-note">Percentage of income retained after operating expenses in the selected month.</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Expense Ratio</div>
          <div class="stat-value"><?= number_format($expenseRatio, 2) ?>%</div>
          <div class="stat-note">How much of total income has been consumed by reported expenses this month.</div>
        </div>
      </div>
    </section>

    <div class="toolbar">
      <div class="toolbar-copy">
        <h2>Monthly Profit Overview</h2>
        <p>Filter by month and year to compare income and expenses, then review the net financial outcome for that period.</p>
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
      <div class="stat-card summary-income">
        <div class="stat-label">Total Income</div>
        <div class="stat-value">Tk <?= number_format($totalIncome, 2) ?></div>
        <div class="stat-note">All payment income recorded for <?= h($monthName) ?> <?= h((string) $selectedYear) ?>.</div>
      </div>
      <div class="stat-card summary-expense">
        <div class="stat-label">Total Expenses</div>
        <div class="stat-value">Tk <?= number_format($totalExpense, 2) ?></div>
        <div class="stat-note">Combined expense amount from the monthly expense ledger.</div>
      </div>
      <div class="stat-card summary-margin">
        <div class="stat-label">Margin Rate</div>
        <div class="stat-value"><?= number_format($marginPercent, 2) ?>%</div>
        <div class="stat-note">Net result expressed as a percentage of total income.</div>
      </div>
      <div class="stat-card summary-ratio">
        <div class="stat-label">Expense Pressure</div>
        <div class="stat-value"><?= number_format($expenseRatio, 2) ?>%</div>
        <div class="stat-note">Expense share compared to income inside the selected period.</div>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head">
        <div>
          <h3>Income vs Expense Breakdown</h3>
          <p>Direct financial comparison of the two major monthly values that drive profit or loss.</p>
        </div>
        <span class="chip"><?= $isProfit ? 'Positive month' : 'Attention needed' ?></span>
      </div>

      <div class="breakdown-grid">
        <div class="break-card">
          <h4>Total Income</h4>
          <div class="break-amount">Tk <?= number_format($totalIncome, 2) ?></div>
          <div class="break-note">Collected from all payment records matching the selected payment month and year.</div>
          <div class="meter">
            <div class="meter-bar" style="width: 100%; background: linear-gradient(135deg, var(--success), var(--success-deep));"></div>
          </div>
        </div>

        <div class="break-card">
          <h4>Total Expenses</h4>
          <div class="break-amount">Tk <?= number_format($totalExpense, 2) ?></div>
          <div class="break-note">Calculated from expense item quantity multiplied by unit price inside the month.</div>
          <div class="meter">
            <div class="meter-bar" style="width: <?= min(100, max(4, $expenseRatio)) ?>%; background: linear-gradient(135deg, var(--danger), var(--danger-deep));"></div>
          </div>
        </div>
      </div>
    </section>

    <section class="panel" style="margin-top: 20px;">
      <div class="panel-head">
        <div>
          <h3>Profit Insights</h3>
          <p>Quick reading points to understand the current financial state without scanning raw numbers.</p>
        </div>
        <span class="chip">Finance snapshot</span>
      </div>

      <div class="insight-list">
        <div class="insight-item">
          <span>Net Result</span>
          <strong><?= $isProfit ? 'Profit of Tk ' . number_format(abs($profit), 2) : 'Loss of Tk ' . number_format(abs($profit), 2) ?></strong>
        </div>
        <div class="insight-item">
          <span>Profitability Status</span>
          <strong><?= $isProfit ? 'Running above expense line' : 'Expenses exceeded income' ?></strong>
        </div>
        <div class="insight-item">
          <span>Month and Year</span>
          <strong><?= h($monthName) ?> <?= h((string) $selectedYear) ?></strong>
        </div>
        <div class="insight-item">
          <span>Expense to Income Ratio</span>
          <strong><?= number_format($expenseRatio, 2) ?>%</strong>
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
