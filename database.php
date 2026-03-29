<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$adminId = (int) $_SESSION['admin_id'];
$admin = [
    'admin_name' => 'Administrator',
    'email' => 'admin@testdb.local',
];

$adminStmt = $conn->prepare("SELECT admin_name, email FROM admins WHERE admin_id = ?");
if ($adminStmt) {
    $adminStmt->bind_param("i", $adminId);
    $adminStmt->execute();
    $adminResult = $adminStmt->get_result();
    if ($adminResult && $adminResult->num_rows > 0) {
        $admin = $adminResult->fetch_assoc();
    }
    $adminStmt->close();
}

if (isset($_GET['export'])) {
    $filename = "backup_" . date("Y-m-d_H-i-s") . ".sql";

    header("Content-Type: application/octet-stream");
    header("Content-Disposition: attachment; filename=$filename");

    $sqlScript = "";
    $tables = [];
    $result = $conn->query("SHOW TABLES");

    while ($result && $row = $result->fetch_array()) {
        $tables[] = $row[0];
    }

    foreach ($tables as $table) {
        $createResult = $conn->query("SHOW CREATE TABLE `$table`");
        $createRow = $createResult ? $createResult->fetch_assoc() : null;
        if ($createRow && isset($createRow['Create Table'])) {
            $sqlScript .= "\n\n" . $createRow['Create Table'] . ";\n\n";
        }

        $dataResult = $conn->query("SELECT * FROM `$table`");
        while ($dataResult && $dataRow = $dataResult->fetch_assoc()) {
            $escapedValues = array_map(
                static fn($value) => $value === null ? "NULL" : "'" . $conn->real_escape_string((string) $value) . "'",
                array_values($dataRow)
            );

            $sqlScript .= "INSERT INTO `$table` VALUES(" . implode(",", $escapedValues) . ");\n";
        }

        $sqlScript .= "\n\n";
    }

    echo $sqlScript;
    exit();
}

$alert = [
    'type' => '',
    'message' => '',
];

if (isset($_POST['import'])) {
    if (!empty($_FILES['sql_file']['tmp_name'])) {
        $sql = file_get_contents($_FILES['sql_file']['tmp_name']);

        if ($conn->multi_query($sql)) {
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->more_results() && $conn->next_result());

            $alert['type'] = 'success';
            $alert['message'] = 'Database imported successfully.';
        } else {
            $alert['type'] = 'error';
            $alert['message'] = 'Import failed: ' . $conn->error;
        }
    } else {
        $alert['type'] = 'error';
        $alert['message'] = 'Please choose a SQL file before importing.';
    }
}

$tables = [];
$totalRows = 0;
$tablesResult = $conn->query("SHOW TABLES");

while ($tablesResult && $row = $tablesResult->fetch_row()) {
    $table = $row[0];
    $countResult = $conn->query("SELECT COUNT(*) AS total FROM `$table`");
    $countRow = $countResult ? $countResult->fetch_assoc() : ['total' => 0];
    $rows = (int) ($countRow['total'] ?? 0);

    $tables[] = [
        'name' => $table,
        'rows' => $rows,
    ];

    $totalRows += $rows;
}

$tableCount = count($tables);
$updatedAt = date("d M Y, h:i A");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <title>Database Manager</title>
  <style>
    :root {
      --bg: #edf4ff;
      --surface: rgba(255, 255, 255, 0.94);
      --surface-strong: #ffffff;
      --surface-soft: #f5f9ff;
      --primary: #163b65;
      --primary-strong: #0d2844;
      --primary-soft: #e9f1fb;
      --accent: #1f8f55;
      --accent-soft: #e8f8ef;
      --warning: #d97706;
      --warning-soft: #fff1df;
      --danger: #c24141;
      --danger-soft: #fdeceb;
      --info: #2563eb;
      --text: #172033;
      --muted: #64748b;
      --border: rgba(22, 59, 101, 0.10);
      --shadow: 0 24px 60px rgba(15, 34, 58, 0.12);
      --radius-xl: 28px;
      --radius-lg: 22px;
      --radius-md: 16px;
      --radius-sm: 12px;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(37, 99, 235, 0.14), transparent 26%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
    }

    a {
      color: inherit;
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 40;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 16px 24px;
      color: #fff;
      background: linear-gradient(135deg, var(--primary-strong), var(--primary));
      box-shadow: 0 16px 36px rgba(13, 40, 68, 0.24);
    }

    .nav-group {
      display: flex;
      align-items: center;
      gap: 14px;
      min-width: 0;
      flex-wrap: wrap;
    }

    .icon-btn {
      width: 44px;
      height: 44px;
      border: 0;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      background: rgba(255, 255, 255, 0.14);
      cursor: pointer;
      font-size: 22px;
      transition: transform 0.2s ease, background 0.2s ease;
    }

    .icon-btn:hover {
      transform: translateY(-1px);
      background: rgba(255, 255, 255, 0.22);
    }

    .brand {
      min-width: 0;
    }

    .brand-title {
      margin: 0;
      font-size: 22px;
      font-weight: 700;
      letter-spacing: 0.2px;
    }

    .brand-subtitle {
      margin: 2px 0 0;
      font-size: 13px;
      color: rgba(255, 255, 255, 0.76);
    }

    .nav-chip {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 10px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
      font-size: 13px;
      white-space: nowrap;
    }

    .app-drawer {
      position: fixed;
      inset: 0 auto 0 0;
      width: 0;
      overflow-x: hidden;
      background: linear-gradient(180deg, #102b49 0%, #1b4978 100%);
      box-shadow: 16px 0 40px rgba(16, 43, 73, 0.25);
      transition: width 0.25s ease;
      z-index: 200;
    }

    .drawer-shell {
      width: 320px;
      max-width: min(320px, 92vw);
      height: 100%;
      padding: 16px 14px 18px;
      color: #fff;
    }

    .drawer-top {
      display: flex;
      justify-content: flex-end;
      align-items: center;
      margin-bottom: 10px;
      padding: 2px 4px 12px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    .drawer-close {
      width: 40px;
      height: 40px;
      border: 0;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.14);
      color: #fff;
      font-size: 24px;
      cursor: pointer;
    }

    .drawer-links {
      display: grid;
      gap: 8px;
      height: calc(100% - 58px);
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
      color: rgba(255, 255, 255, 0.92);
      border: 1px solid transparent;
      background: rgba(255, 255, 255, 0.04);
      transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease;
    }

    .app-drawer a:hover {
      transform: translateX(3px);
      background: rgba(255, 255, 255, 0.10);
      border-color: rgba(255, 255, 255, 0.08);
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
      flex: 1;
      font-size: 14px;
      font-weight: 600;
    }

    .page {
      max-width: 1280px;
      margin: 0 auto;
      padding: 28px 20px 40px;
      width: 100%;
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 1.6fr) minmax(300px, 1fr);
      gap: 22px;
      margin-bottom: 22px;
    }

    .hero-card,
    .panel,
    .stat-card {
      border: 1px solid var(--border);
      border-radius: var(--radius-xl);
      box-shadow: var(--shadow);
      overflow: hidden;
    }

    .hero-card {
      position: relative;
      padding: 30px;
      color: #fff;
      background:
        radial-gradient(circle at top right, rgba(255, 255, 255, 0.16), transparent 30%),
        linear-gradient(135deg, rgba(22, 59, 101, 0.98), rgba(36, 95, 161, 0.94));
    }

    .hero-card::after {
      content: "";
      position: absolute;
      right: -60px;
      bottom: -70px;
      width: 220px;
      height: 220px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.08);
    }

    .eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 14px;
      padding: 8px 14px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      font-size: 13px;
      letter-spacing: 0.2px;
    }

    .hero-card h1 {
      margin: 0 0 10px;
      font-size: 34px;
      line-height: 1.18;
    }

    .hero-card p {
      max-width: 640px;
      margin: 0 0 22px;
      color: rgba(255, 255, 255, 0.82);
      line-height: 1.65;
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      position: relative;
      z-index: 1;
      align-items: stretch;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 12px 18px;
      border: 0;
      border-radius: 14px;
      font-size: 14px;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
      transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
    }

    .hero-actions .btn,
    .tips-list .btn {
      min-height: 46px;
    }

    .btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 12px 20px rgba(15, 34, 58, 0.12);
    }

    .btn-primary {
      color: #fff;
      background: linear-gradient(135deg, #1f8f55, #167246);
    }

    .btn-light {
      color: var(--primary);
      background: #fff;
    }

    .btn-danger-soft {
      color: var(--danger);
      background: var(--danger-soft);
    }

    .btn-warning-soft {
      color: var(--warning);
      background: var(--warning-soft);
    }

    .btn-info-soft {
      color: var(--info);
      background: #e8f0ff;
    }

    .btn-muted {
      color: #fff;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.12);
    }

    .side-stack {
      display: grid;
      gap: 18px;
    }

    .panel,
    .stat-card {
      background: var(--surface);
      backdrop-filter: blur(14px);
    }

    .panel {
      padding: 24px;
    }

    .panel h3,
    .panel h2 {
      margin: 0 0 10px;
    }

    .panel p {
      margin: 0;
      color: var(--muted);
      line-height: 1.6;
    }

    .upload-form {
      display: grid;
      gap: 12px;
      margin-top: 18px;
    }

    .file-input {
      width: 100%;
      padding: 14px;
      border: 1px solid rgba(22, 59, 101, 0.14);
      border-radius: 14px;
      background: var(--surface-strong);
      color: var(--text);
      min-width: 0;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 22px;
    }

    .stat-card {
      padding: 22px;
    }

    .stat-label {
      margin: 0 0 8px;
      color: var(--muted);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
    }

    .stat-value {
      margin: 0;
      font-size: 30px;
      font-weight: 700;
    }

    .stat-note {
      margin-top: 10px;
      color: var(--muted);
      font-size: 14px;
    }

    .main-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.9fr) minmax(280px, 0.9fr);
      gap: 22px;
      align-items: start;
    }

    .table-panel {
      padding: 0;
    }

    .panel-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
      padding: 22px 24px 12px;
    }

    .panel-head p {
      margin-top: 6px;
      font-size: 14px;
    }

    .badge {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: var(--primary-soft);
      color: var(--primary);
      font-size: 13px;
      font-weight: 700;
    }

    .alert {
      margin: 0 24px 18px;
      padding: 14px 16px;
      border-radius: 14px;
      font-weight: 600;
    }

    .alert.success {
      color: var(--accent);
      background: var(--accent-soft);
    }

    .alert.error {
      color: var(--danger);
      background: var(--danger-soft);
    }

    .table-wrap {
      width: 100%;
      overflow-x: auto;
      padding: 0 24px 24px;
    }

    table {
      width: 100%;
      min-width: 720px;
      border-collapse: collapse;
    }

    th,
    td {
      padding: 16px 12px;
      text-align: left;
      border-bottom: 1px solid rgba(22, 59, 101, 0.08);
    }

    th {
      color: var(--muted);
      font-size: 13px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.6px;
    }

    tbody tr:hover {
      background: rgba(37, 99, 235, 0.04);
    }

    .table-name {
      font-weight: 700;
      color: var(--primary);
    }

    .row-count {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: var(--surface-soft);
      color: var(--text);
      font-weight: 600;
    }

    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }

    .action-link {
      padding: 9px 12px;
      border-radius: 12px;
      font-size: 13px;
      font-weight: 700;
      text-decoration: none;
      text-align: center;
    }

    .empty-state {
      padding: 28px 24px 30px;
      color: var(--muted);
    }

    .tips-list {
      display: grid;
      gap: 12px;
      margin-top: 16px;
    }

    .tip {
      padding: 14px 16px;
      border-radius: 14px;
      background: var(--surface-soft);
      color: var(--text);
      line-height: 1.6;
    }

    .tip strong {
      color: var(--primary);
    }

    @media (max-width: 1100px) {
      .hero,
      .main-grid {
        grid-template-columns: 1fr;
      }

      .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 920px) {
      .navbar {
        padding: 14px 18px;
        align-items: flex-start;
      }

      .nav-group:last-child {
        justify-content: flex-end;
      }

      .hero {
        grid-template-columns: 1fr;
      }

      .hero-card h1 {
        font-size: 30px;
      }

      .panel,
      .stat-card {
        padding-left: 20px;
        padding-right: 20px;
      }
    }

    @media (max-width: 780px) {
      .navbar {
        padding: 14px 16px;
        flex-direction: column;
        align-items: stretch;
      }

      .brand-title {
        font-size: 18px;
      }

      .brand-subtitle,
      .nav-chip {
        display: none;
      }

      .page {
        padding: 18px 14px 34px;
      }

      .nav-group {
        width: 100%;
        justify-content: space-between;
      }

      .nav-group:last-child {
        justify-content: space-between;
      }

      .btn-muted {
        flex: 1 1 auto;
      }

      .hero-card,
      .panel,
      .stat-card {
        border-radius: 22px;
      }

      .hero-card {
        padding: 24px;
      }

      .hero-card h1 {
        font-size: 28px;
      }

      .stats-grid {
        grid-template-columns: 1fr;
      }

      .panel-head {
        flex-direction: column;
        align-items: flex-start;
      }

      .hero-actions .btn,
      .tips-list .btn {
        width: 100%;
      }

      .table-wrap {
        padding: 0 16px 16px;
      }
    }

    @media (max-width: 640px) {
      .app-drawer {
        max-width: min(92vw, 320px);
      }

      .hero-card,
      .panel,
      .stat-card {
        border-radius: 18px;
      }

      .hero-card {
        padding: 20px;
      }

      .hero-card h1 {
        font-size: 24px;
      }

      .hero-card p,
      .panel p,
      .tip {
        font-size: 14px;
      }

      .panel {
        padding: 18px;
      }

      .stat-card {
        padding: 18px;
      }

      .stat-value {
        font-size: 24px;
      }

      .panel-head {
        padding: 18px 18px 8px;
      }

      .alert {
        margin: 0 18px 16px;
      }

      table,
      thead,
      tbody,
      th,
      td,
      tr {
        display: block;
      }

      table {
        min-width: 0;
      }

      thead {
        display: none;
      }

      tbody {
        display: grid;
        gap: 14px;
      }

      tbody tr {
        padding: 16px;
        border-radius: 16px;
        background: var(--surface-soft);
        border: 1px solid rgba(22, 59, 101, 0.08);
      }

      td {
        padding: 0;
        border-bottom: 0;
      }

      td + td {
        margin-top: 12px;
      }

      td::before {
        content: attr(data-label);
        display: block;
        margin-bottom: 6px;
        color: var(--muted);
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
      }

      td.actions-cell::before {
        margin-bottom: 10px;
      }

      .actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .action-link {
        width: 100%;
      }
    }

    @media (max-width: 420px) {
      .page {
        padding: 14px 10px 28px;
      }

      .icon-btn {
        width: 40px;
        height: 40px;
      }

      .brand-title {
        font-size: 17px;
      }

      .eyebrow {
        font-size: 12px;
        padding: 7px 12px;
      }

      .actions {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/Adminappdrawer.php'; ?>

  <nav class="navbar">
    <div class="nav-group">
      <button type="button" class="icon-btn" onclick="openDrawer()" aria-label="Open navigation drawer">&#9776;</button>
      <div class="brand">
        <h1 class="brand-title">Database Manager</h1>
        <p class="brand-subtitle">Backup, import and monitor your tables from one polished workspace.</p>
      </div>
    </div>

    <div class="nav-group">
      <span class="nav-chip">Admin: <?= htmlspecialchars($admin['admin_name']) ?></span>
      <span class="nav-chip">Updated: <?= htmlspecialchars($updatedAt) ?></span>
      <a href="admin_dashboard.php" class="btn btn-muted">Back to Dashboard</a>
      <form action="admin_logout.php" method="POST" style="margin:0;">
        <button type="submit" class="btn btn-danger-soft">Logout</button>
      </form>
    </div>
  </nav>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">System Health Snapshot</span>
        <h1>Keep your database organized, recoverable and easy to manage.</h1>
        <p>
          Export a fresh backup in one click, import SQL files when needed, and review all tables with their current row count before taking action.
        </p>
        <div class="hero-actions">
          <a class="btn btn-primary" href="database.php?export=1">Download Backup</a>
          <a class="btn btn-light" href="#importPanel">Import SQL File</a>
        </div>
      </div>

      <div class="side-stack">
        <section class="panel" id="importPanel">
          <h3>Import Database</h3>
          <p>Upload a valid `.sql` file to restore or update your database structure and data.</p>
          <form method="POST" enctype="multipart/form-data" class="upload-form">
            <input type="file" name="sql_file" class="file-input" accept=".sql" required>
            <button type="submit" name="import" class="btn btn-primary">Import SQL</button>
          </form>
        </section>

        <section class="panel">
          <h3>Admin Session</h3>
          <p><?= htmlspecialchars($admin['admin_name']) ?> is signed in and managing database operations from this panel.</p>
        </section>
      </div>
    </section>

    <section class="stats-grid">
      <article class="stat-card">
        <p class="stat-label">Total Tables</p>
        <p class="stat-value"><?= htmlspecialchars((string) $tableCount) ?></p>
        <div class="stat-note">All visible tables inside `testdb`.</div>
      </article>

      <article class="stat-card">
        <p class="stat-label">Total Rows</p>
        <p class="stat-value"><?= htmlspecialchars((string) $totalRows) ?></p>
        <div class="stat-note">Combined record count across all tables.</div>
      </article>

      <article class="stat-card">
        <p class="stat-label">Backup Status</p>
        <p class="stat-value">Ready</p>
        <div class="stat-note">You can generate a fresh SQL backup anytime.</div>
      </article>
    </section>

    <section class="main-grid">
      <section class="panel table-panel">
        <div class="panel-head">
          <div>
            <h2>Database Tables</h2>
            <p>Review table structure, browse records or run maintenance actions carefully.</p>
          </div>
          <span class="badge"><?= htmlspecialchars((string) $tableCount) ?> tables</span>
        </div>

        <?php if ($alert['message'] !== ''): ?>
          <div class="alert <?= htmlspecialchars($alert['type']) ?>">
            <?= htmlspecialchars($alert['message']) ?>
          </div>
        <?php endif; ?>

        <?php if ($tableCount > 0): ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Table Name</th>
                  <th>Rows</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($tables as $table): ?>
                  <tr>
                    <td class="table-name" data-label="Table Name"><?= htmlspecialchars($table['name']) ?></td>
                    <td data-label="Rows"><span class="row-count"><?= htmlspecialchars((string) $table['rows']) ?> rows</span></td>
                    <td class="actions-cell" data-label="Actions">
                      <div class="actions">
                        <a class="action-link btn-info-soft" href="db_structure.php?table=<?= urlencode($table['name']) ?>">Structure</a>
                        <a class="action-link btn-primary" href="db_view.php?table=<?= urlencode($table['name']) ?>">View</a>
                        <a class="action-link btn-warning-soft" href="db_action.php?action=truncate&amp;table=<?= urlencode($table['name']) ?>" onclick="return confirm('Truncate this table? All rows will be removed.')">Truncate</a>
                        <a class="action-link btn-danger-soft" href="db_action.php?action=delete&amp;table=<?= urlencode($table['name']) ?>" onclick="return confirm('Delete this table permanently?')">Delete</a>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <div class="empty-state">No tables were found in this database.</div>
        <?php endif; ?>
      </section>

      <aside class="side-stack">
        <section class="panel">
          <h3>Safety Notes</h3>
          <div class="tips-list">
            <div class="tip"><strong>Backup first:</strong> Download a fresh SQL export before truncate or delete actions.</div>
            <div class="tip"><strong>Import carefully:</strong> Large SQL files may include destructive queries, so verify the source.</div>
            <div class="tip"><strong>View before action:</strong> Open table structure or records to avoid accidental data loss.</div>
          </div>
        </section>

        <section class="panel">
          <h3>Quick Shortcuts</h3>
          <div class="tips-list">
            <a class="btn btn-light" href="db_structure.php?table=admins">Open Admin Table</a>
            <a class="btn btn-light" href="db_view.php?table=users">Browse Users</a>
            <a class="btn btn-light" href="financial_management.php">Go to Finance</a>
          </div>
        </section>
      </aside>
    </section>
  </main>

  <script>
    function openDrawer() {
      const drawer = document.getElementById('appDrawer');
      if (drawer) {
        drawer.style.width = '250px';
      }
    }

    function closeDrawer() {
      const drawer = document.getElementById('appDrawer');
      if (drawer) {
        drawer.style.width = '0';
      }
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        closeDrawer();
      }
    });

    document.addEventListener('click', function (event) {
      const drawer = document.getElementById('appDrawer');
      if (!drawer) {
        return;
      }

      const isOpen = drawer.style.width && drawer.style.width !== '0' && drawer.style.width !== '0px';
      if (!isOpen) {
        return;
      }

      if (!event.target.closest('#appDrawer') && !event.target.closest('.icon-btn')) {
        closeDrawer();
      }
    });
  </script>
</body>
</html>
