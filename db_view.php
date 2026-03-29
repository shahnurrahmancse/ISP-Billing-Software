<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

if (!isset($_GET['table']) || trim((string) $_GET['table']) === '') {
    http_response_code(400);
    die("No table selected.");
}

$table = trim((string) $_GET['table']);
if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
    http_response_code(400);
    die("Invalid table name.");
}

$query = $conn->query("SELECT * FROM `$table`");
if (!$query) {
    http_response_code(500);
    die("Failed to load table data.");
}

$fields = $query->fetch_fields();
$rows = [];
while ($row = $query->fetch_assoc()) {
    $rows[] = $row;
}

$rowCount = count($rows);
$columnCount = count($fields);
$updatedAt = date("d M Y, h:i A");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="logo.png" type="image/x-icon">
    <title>View Table - <?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        :root {
            --bg: #edf4ff;
            --surface: rgba(255, 255, 255, 0.95);
            --surface-soft: #f5f9ff;
            --surface-strong: #ffffff;
            --primary: #163b65;
            --primary-strong: #0d2844;
            --primary-soft: #e9f1fb;
            --accent: #1f8f55;
            --accent-soft: #e8f8ef;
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

        .topbar {
            position: sticky;
            top: 0;
            z-index: 30;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 24px;
            color: #fff;
            background: linear-gradient(135deg, var(--primary-strong), var(--primary));
            box-shadow: 0 16px 36px rgba(13, 40, 68, 0.24);
        }

        .brand {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .brand strong {
            font-size: 22px;
            font-weight: 700;
        }

        .brand span {
            font-size: 13px;
            color: rgba(255, 255, 255, 0.78);
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            border-radius: 999px;
            text-decoration: none;
            color: #fff;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.14);
            font-weight: 700;
            transition: transform 0.18s ease, background 0.18s ease;
        }

        .back-btn:hover {
            transform: translateY(-1px);
            background: rgba(255, 255, 255, 0.18);
        }

        .page {
            width: min(1280px, calc(100% - 28px));
            margin: 26px auto 34px;
        }

        .hero,
        .table-panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow);
        }

        .hero {
            padding: 28px;
            margin-bottom: 22px;
            background:
                linear-gradient(135deg, rgba(22, 59, 101, 0.98), rgba(37, 99, 235, 0.92)),
                var(--primary);
            color: #fff;
            overflow: hidden;
            position: relative;
        }

        .hero::after {
            content: "";
            position: absolute;
            right: -72px;
            top: -82px;
            width: 230px;
            height: 230px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.10);
        }

        .hero-kicker {
            display: inline-flex;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            font-size: 13px;
            letter-spacing: 0.3px;
        }

        .hero h1 {
            margin: 16px 0 10px;
            font-size: clamp(28px, 4vw, 42px);
            line-height: 1.08;
        }

        .hero p {
            margin: 0;
            max-width: 720px;
            color: rgba(255, 255, 255, 0.84);
            line-height: 1.75;
        }

        .hero-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-top: 24px;
            position: relative;
            z-index: 1;
        }

        .hero-stat {
            padding: 18px;
            border-radius: var(--radius-md);
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.12);
        }

        .hero-stat span {
            display: block;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: rgba(255, 255, 255, 0.72);
            margin-bottom: 8px;
        }

        .hero-stat strong {
            display: block;
            font-size: 28px;
            font-weight: 800;
        }

        .table-panel {
            padding: 24px;
        }

        .panel-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 18px;
        }

        .panel-head h2 {
            margin: 0;
            font-size: 24px;
        }

        .panel-head p {
            margin: 6px 0 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.65;
        }

        .meta-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 14px;
            border-radius: 999px;
            background: var(--primary-soft);
            color: var(--primary);
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .table-wrap {
            overflow: auto;
            border-radius: var(--radius-lg);
            border: 1px solid var(--border);
            background: var(--surface-strong);
        }

        table {
            width: 100%;
            min-width: 760px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            vertical-align: top;
            font-size: 14px;
        }

        th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: linear-gradient(180deg, #1e5fa2, #163b65);
            color: #fff;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        tbody tr:nth-child(even) {
            background: #fbfdff;
        }

        tbody tr:hover {
            background: #f2f7ff;
        }

        td {
            color: var(--text);
            line-height: 1.6;
            word-break: break-word;
        }

        .cell-null {
            display: inline-flex;
            padding: 5px 10px;
            border-radius: 999px;
            background: #eef2f7;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .empty-state {
            padding: 52px 24px;
            text-align: center;
            background: linear-gradient(180deg, #fbfdff, #f3f8ff);
            color: var(--muted);
        }

        .empty-state strong {
            display: block;
            margin-bottom: 8px;
            font-size: 20px;
            color: var(--text);
        }

        @media (max-width: 900px) {
            .hero-stats {
                grid-template-columns: 1fr;
            }

            .panel-head {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        @media (max-width: 640px) {
            .topbar {
                padding: 14px 16px;
                flex-wrap: wrap;
            }

            .page {
                width: min(100% - 16px, 1280px);
                margin-top: 18px;
            }

            .hero,
            .table-panel {
                border-radius: 20px;
                padding: 18px;
            }

            .brand strong {
                font-size: 20px;
            }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="brand">
            <strong>Database Viewer</strong>
            <span>Live table preview for the selected database record set</span>
        </div>
        <a href="database.php" class="back-btn">Back to Database</a>
    </header>

    <main class="page">
        <section class="hero">
            <span class="hero-kicker">Table Preview</span>
            <h1><?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?></h1>
            <p>
                Review the live contents of this table in a cleaner workspace with better spacing,
                sticky headers, and a quick summary of structure and row count.
            </p>

            <div class="hero-stats">
                <div class="hero-stat">
                    <span>Total Rows</span>
                    <strong><?= number_format($rowCount) ?></strong>
                </div>
                <div class="hero-stat">
                    <span>Total Columns</span>
                    <strong><?= number_format($columnCount) ?></strong>
                </div>
                <div class="hero-stat">
                    <span>Viewed At</span>
                    <strong style="font-size:20px;"><?= htmlspecialchars($updatedAt, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </section>

        <section class="table-panel">
            <div class="panel-head">
                <div>
                    <h2>Table Records</h2>
                    <p>
                        All available records from <strong><?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?></strong>
                        are displayed below with horizontal scrolling support for larger schemas.
                    </p>
                </div>
                <div class="meta-badge"><?= number_format($rowCount) ?> row<?= $rowCount === 1 ? '' : 's' ?></div>
            </div>

            <?php if ($rowCount > 0): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <?php foreach ($fields as $field): ?>
                                    <th><?= htmlspecialchars($field->name, ENT_QUOTES, 'UTF-8') ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <?php foreach ($row as $value): ?>
                                        <td>
                                            <?php if ($value === null || $value === ''): ?>
                                                <span class="cell-null"><?= $value === null ? 'NULL' : 'Empty' ?></span>
                                            <?php else: ?>
                                                <?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <strong>No Records Found</strong>
                    This table exists, but it does not contain any rows right now.
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
