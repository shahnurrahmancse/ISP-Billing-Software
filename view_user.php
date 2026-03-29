<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = $_SESSION['admin_id'];

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();

function buildUserFilterSql($conn, $searchTerm, $filterLocation, $filterOlt, $filterPon) {
    $searchSQL = " WHERE 1=1 ";

    if (!empty($searchTerm)) {
        $search = '%' . $conn->real_escape_string($searchTerm) . '%';
        $searchSQL .= " AND (u.username LIKE '$search' OR u.fullname LIKE '$search' OR u.phone_number LIKE '$search' OR u.location LIKE '$search')";
    }

    if (!empty($filterLocation)) {
        $safeLocation = $conn->real_escape_string($filterLocation);
        $searchSQL .= " AND u.location = '$safeLocation'";
    }

    if (!empty($filterOlt)) {
        $safeOlt = $conn->real_escape_string($filterOlt);
        $searchSQL .= " AND u.olt_id = '$safeOlt'";
    }

    if (!empty($filterPon)) {
        $safePon = $conn->real_escape_string($filterPon);
        $searchSQL .= " AND u.pon_id = '$safePon'";
    }

    return $searchSQL;
}

function renderUserRows($result, $startSerial, $emptyMessage) {
    if ($result && $result->num_rows > 0) {
        $serial = $startSerial;
        while ($row = $result->fetch_assoc()) {
            ?>
            <tr class="user-row">
              <td><?= $serial++ ?></td>
              <td><?= htmlspecialchars($row['username']) ?></td>
              <td><?= htmlspecialchars($row['fullname']) ?></td>
              <td><?= htmlspecialchars($row['phone_number']) ?></td>
              <td><?= htmlspecialchars($row['location']) ?></td>
              <td><?= htmlspecialchars($row['olt_name'] ?? 'N/A') ?></td>
              <td><?= htmlspecialchars($row['pon_no'] ?? 'N/A') ?></td>
              <td><?= htmlspecialchars($row['pon_id'] ?? 'N/A') ?></td>
              <td class="view-payment">
                <div class="flex-btn">
                  <a class="action-btn btn-view" href="view_payment.php?id=<?= $row['userid'] ?>">View</a>
                  <a class="action-btn btn-edit" href="edit_payment.php?id=<?= $row['userid'] ?>">Edit</a>
                  <a class="action-btn btn-add" href="add_payment.php?id=<?= $row['userid'] ?>">Add</a>
                </div>
              </td>
              <td class="actions">
                <div class="flex-btn">
                  <a class="action-btn btn-view" href="user_view.php?id=<?= $row['userid'] ?>">View</a>
                  <a class="action-btn btn-edit" href="user_edit.php?id=<?= $row['userid'] ?>">Edit</a>
                  <button class="action-btn btn-delete" onclick="confirmDelete(<?= $row['userid'] ?>)">Delete</button>
                </div>
              </td>
            </tr>
            <?php
        }
        return;
    }
    ?>
    <tr>
      <td colspan="10" class="empty-state"><?= htmlspecialchars($emptyMessage) ?></td>
    </tr>
    <?php
}

/* ---- Admin Info ---- */
$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$adminResult = $stmtAdmin->get_result();
$admin = $adminResult->fetch_assoc();

/* ---- Notifications ---- */
$notif_sql = "
    SELECT p.payment_id, p.payment_month, p.payment_year, u.fullname
    FROM payments p
    JOIN users u ON p.user_id = u.userid
    WHERE p.admin_status = 'Pending'
    ORDER BY p.payment_date DESC
";
$notif_result = $conn->query($notif_sql);
$pending_count = $notif_result->num_rows;

/* ---- All Locations & OLTs ---- */
$locationQuery = $conn->query("SELECT DISTINCT location FROM users ORDER BY location ASC");
$locations = [];
while ($loc = $locationQuery->fetch_assoc()) {
    if (!empty($loc['location'])) { $locations[] = $loc['location']; }
}

$locationSummary = [];
$locationSummaryQuery = $conn->query("
    SELECT location, COUNT(*) AS total
    FROM users
    WHERE location IS NOT NULL AND TRIM(location) <> ''
    GROUP BY location
    ORDER BY total DESC, location ASC
    LIMIT 6
");
while ($locationSummaryQuery && $summaryRow = $locationSummaryQuery->fetch_assoc()) {
    $locationSummary[] = $summaryRow;
}

$locationChartColors = ['#1f7ae0', '#20a36c', '#f39c12', '#7d5dd6', '#e85d75', '#00a8c6'];
$locationChartTotal = 0;
foreach ($locationSummary as $item) {
    $locationChartTotal += (int) $item['total'];
}

$locationChartSegments = [];
$locationChartLegend = [];
$locationChartAngle = 0;

foreach ($locationSummary as $index => $item) {
    $count = (int) $item['total'];
    if ($locationChartTotal <= 0 || $count <= 0) {
        continue;
    }

    $color = $locationChartColors[$index % count($locationChartColors)];
    $anglePortion = ($count / $locationChartTotal) * 360;
    $nextAngle = $locationChartAngle + $anglePortion;
    $locationChartSegments[] = sprintf('%s %.2fdeg %.2fdeg', $color, $locationChartAngle, $nextAngle);
    $locationChartLegend[] = [
        'color' => $color,
        'location' => $item['location'],
        'total' => $count,
    ];
    $locationChartAngle = $nextAngle;
}

$locationChartStyle = !empty($locationChartSegments)
    ? 'background: conic-gradient(' . implode(', ', $locationChartSegments) . ');'
    : 'background: #dfe7f3;';

$oltQuery = $conn->query("SELECT * FROM olt_table ORDER BY olt_name ASC");
$olts = [];
while ($o = $oltQuery->fetch_assoc()) { $olts[] = $o; }

/* ---- Search Filter ---- */
$searchTerm = $_GET['search'] ?? '';
$searchKeywords = array_values(array_filter(preg_split('/\s+/', trim($searchTerm ?? ''))));
$filterLocation = $_GET['location'] ?? '';
$filterOlt = $_GET['olt_id'] ?? '';
$filterPon = $_GET['pon_id'] ?? '';

$searchSQL = buildUserFilterSql($conn, $searchTerm, $filterLocation, $filterOlt, $filterPon);

if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1') {
    $ajaxSql = "SELECT u.userid, u.username, u.fullname, u.phone_number, u.location,
                       o.olt_name, p.pon_no, u.pon_id
                FROM users u
                LEFT JOIN olt_table o ON u.olt_id = o.olt_id
                LEFT JOIN pon_no p ON u.pon_id = p.pon_id
                $searchSQL
                ORDER BY u.username ASC";
    $ajaxResult = $conn->query($ajaxSql);

    header('Content-Type: text/html; charset=UTF-8');
    renderUserRows($ajaxResult, 1, 'No users found for this search.');
    exit();
}

/* ---- Pagination ---- */
$limit = 13;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max($page, 1);
$offset = ($page - 1) * $limit;

$countResult = $conn->query("SELECT COUNT(*) AS total FROM users u $searchSQL");
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalRows / $limit);

/* ---- Fetch Users ---- */
$sql = "SELECT u.userid, u.username, u.fullname, u.phone_number, u.location, 
                o.olt_name, p.pon_no, u.pon_id 
        FROM users u
        LEFT JOIN olt_table o ON u.olt_id = o.olt_id
        LEFT JOIN pon_no p ON u.pon_id = p.pon_id
        $searchSQL 
        ORDER BY u.username ASC 
        LIMIT $limit OFFSET $offset";
$result = $conn->query($sql);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>View Users</title>
<style>
:root {
  --bg: #eef4ff;
  --surface: rgba(255, 255, 255, 0.96);
  --surface-soft: #f7faff;
  --primary: #163b65;
  --text: #172133;
  --muted: #64748b;
  --border: rgba(22, 59, 101, 0.10);
  --shadow: 0 20px 50px rgba(17, 37, 63, 0.12);
}
* { box-sizing: border-box; }
body {
  font-family: 'Segoe UI', sans-serif;
  margin: 0;
  color: var(--text);
  background:
    radial-gradient(circle at top left, rgba(22, 59, 101, 0.18), transparent 26%),
    linear-gradient(180deg, #f7faff 0%, var(--bg) 100%);
}
.navbar {
  color: white;
  padding: 16px 28px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  position: relative;
  background: linear-gradient(135deg, #0e2b4a, #163b65);
  box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
}
.navbar .title { font-size: 22px; font-weight: 700; letter-spacing: 0.3px; }
.nav-left, .nav-right { display: flex; align-items: center; gap: 16px; }
.app-drawer {
  position: fixed;
  inset: 0 auto 0 0;
  width: 0;
  overflow-x: hidden;
  background: linear-gradient(180deg, #102b49 0%, #1b4978 100%);
  box-shadow: 16px 0 40px rgba(16, 43, 73, 0.25);
  transition: width 0.25s ease;
  z-index: 200;
  padding-top: 74px;
}
.app-drawer a {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 15px 24px;
  text-decoration: none;
  color: rgba(255, 255, 255, 0.92);
  font-size: 16px;
  border-bottom: 1px solid rgba(255,255,255,0.08);
  transition: background 0.2s ease, padding-left 0.2s ease;
}
.app-drawer a:hover,
.app-drawer a.active {
  background: rgba(255, 255, 255, 0.10);
  padding-left: 30px;
}
.drawer-icon {
  width: 26px;
  height: 26px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: 0 0 26px;
  background: rgba(255, 255, 255, 0.12);
  font-size: 14px;
  font-weight: 700;
}
.drawer-label { flex: 1; }
.drawer-close {
  position: absolute;
  top: 18px;
  right: 18px;
  width: 42px;
  height: 42px;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.14);
  color: white;
  font-size: 24px;
  cursor: pointer;
}
.notification { position: relative; }
.drawer-btn, .notification-toggle {
  width: 42px;
  height: 42px;
  border: 0;
  border-radius: 50%;
  color: #fff;
  background: rgba(255, 255, 255, 0.14);
  cursor: pointer;
  font-size: 20px;
  transition: transform 0.2s ease, background 0.2s ease;
}
.drawer-btn:hover, .notification-toggle:hover { transform: translateY(-1px); background: rgba(255, 255, 255, 0.22); }
.notification .badge {
  position: absolute;
  top: -4px;
  right: -4px;
  min-width: 20px;
  height: 20px;
  background-color: #ff5e6c;
  color: white;
  font-size: 11px;
  padding: 0 5px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.dropdown {
  position: absolute;
  top: 54px;
  right: 0;
  background-color: white;
  color: black;
  width: min(340px, 90vw);
  max-height: 340px;
  overflow-y: auto;
  border-radius: 18px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.16);
  display: none;
  z-index: 100;
  padding: 8px;
}
.dropdown.show { display: block; }
.dropdown a { display: block; padding: 12px; color: #333; text-decoration: none; border-radius: 12px; }
.dropdown a:hover { background: var(--surface-soft); }
.profile { font-weight: bold; display: flex; align-items: center; gap: 8px; }
.logout-btn { padding: 10px 16px; background-color: #dc3545; border: none; color: white; border-radius: 999px; cursor: pointer; font-weight: 700; }
.container { padding: 24px; max-width: 1440px; margin: auto; }
.hero-strip {
  display: grid;
  grid-template-columns: minmax(0, 1.7fr) repeat(3, minmax(0, 1fr));
  gap: 18px;
  margin-top: 22px;
}
.hero-card, .stat-card, .card {
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  border-radius: 24px;
}
.hero-card {
  padding: 26px 28px;
  background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
  color: #fff;
}
.eyebrow {
  display: inline-block;
  background: rgba(255,255,255,0.14);
  padding: 7px 12px;
  border-radius: 999px;
  font-size: 13px;
  margin-bottom: 12px;
}
.hero-card h2 { margin: 0 0 10px; font-size: 30px; }
.hero-card p { margin: 0; color: rgba(255,255,255,0.86); line-height: 1.7; }
.hero-meta { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 18px; }
.hero-pill {
  background: rgba(255,255,255,0.14);
  border-radius: 14px;
  padding: 10px 14px;
  min-width: 130px;
}
.hero-pill span { display: block; font-size: 12px; opacity: 0.76; margin-bottom: 3px; }
.hero-pill strong { font-size: 15px; }
.stat-card { padding: 22px; }
.stat-label { margin: 0 0 8px; color: var(--muted); font-size: 13px; text-transform: uppercase; letter-spacing: 0.7px; }
.stat-value { margin: 0; font-size: 32px; font-weight: 800; }
.stat-note { margin-top: 10px; font-size: 13px; color: var(--muted); line-height: 1.5; }
.keyword-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 14px;
}
.keyword-chip {
  display: inline-flex;
  align-items: center;
  padding: 7px 11px;
  border-radius: 999px;
  background: #e8f0fb;
  color: #1b4f85;
  font-size: 12px;
  font-weight: 700;
  gap: 8px;
}
.keyword-remove {
  width: 18px;
  height: 18px;
  border: none;
  border-radius: 50%;
  background: #c8daf4;
  color: #1b4f85;
  font-size: 12px;
  line-height: 1;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.location-graph {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-top: 18px;
}
.location-donut {
  width: 118px;
  height: 118px;
  position: relative;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 14px 28px rgba(0,0,0,0.12);
  flex-shrink: 0;
}
.location-donut::after {
  content: "";
  width: 60px;
  height: 60px;
  border-radius: 50%;
  background: #fff;
  box-shadow: inset 0 0 0 1px rgba(22, 59, 101, 0.08);
}
.location-donut-center {
  position: absolute;
  text-align: center;
}
.location-donut-center strong {
  display: block;
  font-size: 20px;
  line-height: 1.1;
}
.location-donut-center span {
  font-size: 11px;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: 0.5px;
}
.location-legend {
  display: grid;
  gap: 8px;
  width: 100%;
}
.location-legend-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  font-size: 12px;
  color: var(--text);
}
.location-legend-name {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}
.location-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  flex-shrink: 0;
}
.location-legend-name span {
  color: var(--muted);
  word-break: break-word;
}
.card { padding: 24px; margin-top: 22px; }
.card-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 18px;
}
.card-top h2 { margin: 0 0 6px; font-size: 28px; }
.card-top p { margin: 0; color: var(--muted); }
.search-form {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
.search-form input, .search-form select, .search-form button {
  min-height: 46px;
  border-radius: 14px;
  border: 1px solid #d8e2ef;
  font-size: 14px;
}
.search-form input, .search-form select {
  padding: 10px 14px;
  background: #fff;
  color: var(--text);
}
.search-form .wide { grid-column: span 2; }
.action-row {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 16px;
}
.btn-filter, .btn-user-print, .btn-bill, .btn-voucher, .btn-olt, .btn-monthly-pay {
  padding: 11px 16px;
  border-radius: 14px;
  border: none;
  cursor: pointer;
  font-size: 14px;
  font-weight: 700;
  color: #fff;
  transition: transform 0.18s ease, box-shadow 0.18s ease;
  box-shadow: 0 10px 18px rgba(0,0,0,0.10);
}
.btn-filter:hover, .btn-user-print:hover, .btn-bill:hover, .btn-voucher:hover, .btn-olt:hover, .btn-monthly-pay:hover { transform: translateY(-2px); }
.btn-filter { background: linear-gradient(135deg, #2e86de, #1b5fa7); }
.btn-user-print { background: linear-gradient(135deg, #2097ae, #146a7b); }
.btn-bill { background: linear-gradient(135deg, #39b86f, #24884d); }
.btn-voucher { background: linear-gradient(135deg, #ffad42, #ea7a00); }
.btn-olt { background: linear-gradient(135deg, #7d5dd6, #563caa); }
.btn-monthly-pay { background: linear-gradient(135deg, #09bfd6, #008ea4); }
.column-panel {
  display: none;
  margin: 6px 0 18px;
  padding: 18px;
  border: 1px solid #d9e2ec;
  border-radius: 18px;
  background: var(--surface-soft);
}
.column-panel.show { display: block; }
.column-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin: 15px 0; }
.column-option { display: flex; align-items: center; gap: 8px; background: #fff; border: 1px solid #d9e2ec; border-radius: 10px; padding: 10px 12px; }
.panel-actions { display: flex; flex-wrap: wrap; gap: 10px; }
.panel-actions button { padding: 10px 16px; border: none; border-radius: 12px; color: #fff; cursor: pointer; font-weight: 700; }
.btn-generate { background: #198754; }
.btn-cancel { background: #6c757d; }
.table-wrap {
  overflow-x: auto;
  border: 1px solid #e5edf7;
  border-radius: 18px;
}
table { width: 100%; border-collapse: collapse; font-size: 14px; min-width: 1180px; background: #fff; }
th, td { padding: 13px 12px; border-bottom: 1px solid #e9eef5; text-align: left; }
th:nth-child(6), td:nth-child(6) { min-width: 150px; white-space: nowrap; }
th:nth-child(7), td:nth-child(7) { white-space: nowrap; }
th { background: #f5f8fd; color: #42536a; font-size: 13px; text-transform: uppercase; letter-spacing: 0.6px; }
tr:hover td { background: #fbfdff; }
td.view-payment, td.actions { min-width: 220px; }
.flex-btn { display: flex; gap: 6px; flex-wrap: nowrap; }
.action-btn { padding: 8px 10px; font-size: 12px; border-radius: 10px; text-decoration: none; color: #fff; font-weight: 700; border: none; cursor: pointer; white-space: nowrap; }
.btn-view { background:#17a2b8; }
.btn-edit { background:#ffc107; color:#000; }
.btn-add { background:#28a745; }
.btn-delete { background:#dc3545; }
.empty-state { text-align: center; padding: 26px 16px; color: var(--muted); font-weight: 600; }
.pagination { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 20px; }
.pagination a { min-width: 42px; padding: 10px 12px; text-align: center; background: #dfeafb; color: #1c3f67; border-radius: 10px; text-decoration: none; font-weight: 700; }
.pagination .active { background: #163b65; color: #fff; }
@media (max-width: 1100px) {
  .hero-strip { grid-template-columns: 1fr 1fr; }
  .search-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .search-form .wide { grid-column: span 2; }
}
@media (max-width: 720px) {
  .navbar { padding: 14px 16px; flex-wrap: wrap; gap: 10px; }
  .nav-right { width: 100%; justify-content: space-between; }
  .container { padding: 16px; }
  .hero-strip { grid-template-columns: 1fr; }
  .card, .hero-card, .stat-card { border-radius: 18px; }
  .search-form { grid-template-columns: 1fr; }
  .search-form .wide { grid-column: span 1; }
  .dropdown { right: 0; width: min(320px, calc(100vw - 30px)); }
  .card-top { flex-direction: column; }
}
</style>
</head>
<body>
<?php include __DIR__ . '/Adminappdrawer.php'; ?>
<div class="navbar">
  <div class="nav-left">
    <button type="button" class="drawer-btn" onclick="openDrawer()">&#9776;</button>
    <div class="title">All Users</div>
  </div>
  <div class="nav-right">
    <div class="notification">
      <button type="button" class="notification-toggle" onclick="toggleDropdown()">&#128276;</button>
      <?php if ($pending_count > 0): ?>
        <span class="badge"><?= $pending_count ?></span>
      <?php endif; ?>
      <div class="dropdown" id="notifDropdown">
        <?php if ($pending_count > 0): ?>
          <?php while ($n = $notif_result->fetch_assoc()): ?>
            <a href="payment_action.php">Payment pending: <?= htmlspecialchars($n['fullname']) ?>, <?= htmlspecialchars($n['payment_month']) ?> <?= htmlspecialchars($n['payment_year']) ?></a>
          <?php endwhile; ?>
        <?php else: ?>
          <a href="#">No new notifications</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="profile">
      <span>Admin</span>
      <strong><?= htmlspecialchars($admin['admin_name']) ?></strong>
    </div>
    <form action="admin_logout.php" method="POST">
      <button type="submit" class="logout-btn">Logout</button>
    </form>
  </div>
</div>
<div class="container">
  <div class="hero-strip">
    <div class="hero-card">
      <span class="eyebrow">User Directory</span>
      <h2>Manage all users from one clean control panel.</h2>
      <p>Search by name, filter by location or OLT/PON, print filtered lists, open bills, and jump straight into payment or profile actions without leaving this page.</p>
      <div class="hero-meta">
        <div class="hero-pill">
          <span>Total Records</span>
          <strong><?= number_format((int) $totalRows) ?></strong>
        </div>
        <div class="hero-pill">
          <span>Current Page</span>
          <strong><?= (int) $page ?> / <?= max((int) $totalPages, 1) ?></strong>
        </div>
        <div class="hero-pill">
          <span>Pending Requests</span>
          <strong><?= number_format((int) $pending_count) ?></strong>
        </div>
      </div>
    </div>
    <div class="stat-card">
      <p class="stat-label">Location Filter</p>
      <p class="stat-value"><?= $filterLocation !== '' ? htmlspecialchars($filterLocation) : 'All' ?></p>
      <div class="stat-note">Showing all users or only the selected location.</div>
      <?php if (!empty($locationChartLegend)): ?>
      <div class="location-graph">
        <div class="location-donut" style="<?= htmlspecialchars($locationChartStyle) ?>">
          <div class="location-donut-center">
            <strong><?= (int) $locationChartTotal ?></strong>
            <span>Users</span>
          </div>
        </div>
        <div class="location-legend">
          <?php foreach ($locationChartLegend as $item): ?>
          <div class="location-legend-item">
            <div class="location-legend-name">
              <span class="location-dot" style="background: <?= htmlspecialchars($item['color']) ?>;"></span>
              <span><?= htmlspecialchars($item['location']) ?></span>
            </div>
            <strong><?= (int) $item['total'] ?></strong>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <div class="stat-card">
      <p class="stat-label">OLT Filter</p>
      <p class="stat-value"><?= $filterOlt !== '' ? htmlspecialchars((string) $filterOlt) : 'All' ?></p>
      <div class="stat-note">Quick segment for OLT-based user operations.</div>
    </div>
    <div class="stat-card">
      <p class="stat-label">Search Term</p>
      <p class="stat-value"><?= $searchTerm !== '' ? htmlspecialchars($searchTerm) : 'None' ?></p>
      <div class="stat-note">Keyword search on username, full name, phone and location.</div>
      <?php if (!empty($searchKeywords)): ?>
      <div class="keyword-chips">
        <?php foreach ($searchKeywords as $keyword): ?>
          <span class="keyword-chip">
            <span><?= htmlspecialchars($keyword) ?></span>
            <button type="button" class="keyword-remove" onclick="removeKeyword('<?= htmlspecialchars($keyword, ENT_QUOTES) ?>')">&times;</button>
          </span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-top">
      <div>
        <h2>&#128101; All Users</h2>
        <p>Filter, print and manage every registered user from this polished overview.</p>
      </div>
    </div>
    <form method="GET" class="search-form" id="userFilterForm">
      <input type="text" class="wide" name="search" id="liveSearchInput" placeholder="Search by username, name, phone or location" value="<?= htmlspecialchars($searchTerm) ?>">
      <select name="location">
        <option value="">All Locations</option>
        <?php foreach ($locations as $loc): ?>
          <option value="<?= $loc ?>" <?= ($filterLocation == $loc) ? "selected" : "" ?>><?= $loc ?></option>
        <?php endforeach; ?>
      </select>
      <select name="olt_id" id="filter_olt" onchange="fetchFilterPons(this.value)">
        <option value="">All OLTs</option>
        <?php foreach ($olts as $o): ?>
          <option value="<?= $o['olt_id'] ?>" <?= ($filterOlt == $o['olt_id']) ? "selected" : "" ?>><?= $o['olt_name'] ?></option>
        <?php endforeach; ?>
      </select>
      <select name="pon_id" id="filter_pon">
        <option value="">All PONs</option>
        <?php 
        if (!empty($filterOlt)) {
            $ponQ = $conn->query("SELECT * FROM pon_no WHERE olt_id = '$filterOlt'");
            while ($p = $ponQ->fetch_assoc()) {
                $sel = ($filterPon == $p['pon_id']) ? "selected" : "";
                echo "<option value='" . $p['pon_id'] . "' $sel>" . $p['pon_no'] . "</option>";
            }
        }
        ?>
      </select>
    </form>
    <div class="action-row">
      <button type="submit" form="userFilterForm" class="btn-filter">View</button>
      <button type="button" class="btn-user-print" onclick="toggleColumnPanel()">Print User List</button>
      <button type="button" class="btn-bill" onclick="window.open('print_month_bill.php','_blank')">Print Month Bill</button>
      <button type="button" class="btn-voucher" onclick="window.open('generate_voucher.php','_blank')">Generate Voucher Card</button>
      <button type="button" class="btn-olt" onclick="window.open('olt_manage.php','_blank')">Open OLT</button>
      <button type="button" class="btn-monthly-pay" onclick="window.open('monthly_pay.php','_blank')">Monthly Pay</button>
    </div>
    <div id="columnPanel" class="column-panel">
      <form method="GET" action="print_user_list.php" target="_blank" onsubmit="return validatePrintColumns()">
        <input type="hidden" name="search" value="<?= htmlspecialchars($searchTerm) ?>">
        <input type="hidden" name="location" value="<?= htmlspecialchars($filterLocation) ?>">
        <input type="hidden" name="olt_id" value="<?= htmlspecialchars($filterOlt) ?>">
        <input type="hidden" name="pon_id" value="<?= htmlspecialchars($filterPon) ?>">
        <strong>Select columns for PDF/Print</strong>
        <div class="column-grid">
          <label class="column-option"><input type="checkbox" name="columns[]" value="username" checked> Username</label>
          <label class="column-option"><input type="checkbox" name="columns[]" value="fullname" checked> Full Name</label>
          <label class="column-option"><input type="checkbox" name="columns[]" value="location" checked> Location</label>
          <label class="column-option"><input type="checkbox" name="columns[]" value="phone_number" checked> Phone</label>
          <label class="column-option"><input type="checkbox" name="columns[]" value="olt_name" checked> OLT</label>
          <label class="column-option"><input type="checkbox" name="columns[]" value="pon_no" checked> PON</label>
          <label class="column-option"><input type="checkbox" name="columns[]" value="comments"> Comments</label>
        </div>
        <div class="panel-actions">
          <button type="submit" class="btn-generate">Generate PDF View</button>
          <button type="button" class="btn-cancel" onclick="toggleColumnPanel(false)">Cancel</button>
        </div>
      </form>
    </div>
    <div class="table-wrap">
      <table id="userTable">
        <tr>
          <th>Serial</th>
          <th>Username</th>
          <th>Full Name</th>
          <th>Phone</th>
          <th>Location</th>
          <th>OLT Name</th>
          <th>PON No</th>
          <th>PON ID</th>
          <th>View Payment</th>
          <th>Actions</th>
        </tr>
      <tbody id="userTableBody">
        <?php renderUserRows($result, $offset + 1, 'No users found for the current filters.'); ?>
      </tbody>
    </table>
    </div>
    <div class="pagination" id="userPagination">
      <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a class="<?= ($i == $page) ? 'active' : '' ?>" href="?page=<?= $i ?>&search=<?= urlencode($searchTerm) ?>&location=<?= urlencode($filterLocation) ?>&olt_id=<?= $filterOlt ?>&pon_id=<?= $filterPon ?>">
          <?= $i ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
</div>
<script>
function openDrawer() { document.getElementById("appDrawer").style.width = "250px"; }
function closeDrawer() { document.getElementById("appDrawer").style.width = "0"; }
function toggleDropdown() { document.getElementById("notifDropdown").classList.toggle("show"); }
function toggleColumnPanel(forceState) {
  const panel = document.getElementById("columnPanel");
  if (typeof forceState === "boolean") {
    panel.classList.toggle("show", forceState);
    return;
  }
  panel.classList.toggle("show");
}
function validatePrintColumns() {
  const checked = document.querySelectorAll('#columnPanel input[name="columns[]"]:checked');
  if (!checked.length) {
    alert("Please select at least one column.");
    return false;
  }
  return true;
}
function removeKeyword(keyword) {
  const form = document.getElementById('userFilterForm');
  const searchInput = form.querySelector('input[name=\"search\"]');
  const currentKeywords = searchInput.value.trim().split(/\\s+/).filter(Boolean);
  const nextKeywords = currentKeywords.filter(item => item.toLowerCase() !== keyword.toLowerCase());
  searchInput.value = nextKeywords.join(' ');
  runLiveUserSearch();
}
window.onclick = function(event) {
  if (!event.target.closest('.notification')) {
    document.getElementById('notifDropdown').classList.remove('show');
  }
}
function confirmDelete(id) {
  if (confirm("Are you sure?")) {
    window.location.href = "user_delete.php?id=" + id;
  }
}

// AJAX function to load PONs based on OLT selection for Filter
function fetchFilterPons(oltId) {
    const ponSelect = document.getElementById('filter_pon');
    ponSelect.innerHTML = '<option value="">Loading...</option>';
    
    if (oltId === "") {
        ponSelect.innerHTML = '<option value="">All PONs</option>';
        return;
    }

    fetch('get_pons.php?olt_id=' + oltId)
        .then(response => response.json())
        .then(data => {
            ponSelect.innerHTML = '<option value="">All PONs</option>';
            data.forEach(pon => {
                const option = document.createElement('option');
                option.value = pon.pon_id;
                option.textContent = pon.pon_no;
                ponSelect.appendChild(option);
            });
        })
        .catch(error => {
            console.error('Error fetching PONs:', error);
            ponSelect.innerHTML = '<option value="">Error</option>';
        });
}

const userFilterForm = document.getElementById('userFilterForm');
const userSearchInput = document.getElementById('liveSearchInput');
const userTableBody = document.getElementById('userTableBody');
const userPagination = document.getElementById('userPagination');
const initialTableMarkup = userTableBody ? userTableBody.innerHTML : '';
let userSearchRequest;
let userSearchDebounce;

function runLiveUserSearch() {
  if (!userSearchInput || !userTableBody) {
    return;
  }

  const keyword = userSearchInput.value.trim();
  if (userSearchRequest) {
    userSearchRequest.abort();
  }

  if (keyword === '') {
    userTableBody.innerHTML = initialTableMarkup;
    if (userPagination) {
      userPagination.style.display = '';
    }
    return;
  }

  const params = new URLSearchParams({
    ajax_search: '1',
    search: keyword,
    location: '<?= htmlspecialchars($filterLocation, ENT_QUOTES) ?>',
    olt_id: '<?= htmlspecialchars((string) $filterOlt, ENT_QUOTES) ?>',
    pon_id: '<?= htmlspecialchars((string) $filterPon, ENT_QUOTES) ?>'
  });

  userSearchRequest = new AbortController();

  fetch('view_user.php?' + params.toString(), { signal: userSearchRequest.signal })
    .then(function (response) {
      return response.text();
    })
    .then(function (html) {
      userTableBody.innerHTML = html;
      if (userPagination) {
        userPagination.style.display = 'none';
      }
    })
    .catch(function (error) {
      if (error.name !== 'AbortError') {
        console.error('Error searching users:', error);
      }
    });
}

if (userSearchInput) {
  userSearchInput.addEventListener('input', function () {
    clearTimeout(userSearchDebounce);
    userSearchDebounce = setTimeout(runLiveUserSearch, 300);
  });
  userSearchInput.addEventListener('keydown', function (event) {
    if (event.key === 'Enter') {
      event.preventDefault();
    }
  });
  if (userSearchInput.value.trim() !== '') {
    runLiveUserSearch();
  }
}
</script>
</body>
</html>
