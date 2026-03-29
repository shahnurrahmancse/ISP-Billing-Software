<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();

$conn->query(
    "CREATE TABLE IF NOT EXISTS system_mail_config (
        id INT AUTO_INCREMENT PRIMARY KEY,
        smtp_host VARCHAR(190) NOT NULL,
        smtp_port INT NOT NULL DEFAULT 587,
        smtp_username VARCHAR(190) DEFAULT NULL,
        smtp_password VARCHAR(255) DEFAULT NULL,
        smtp_encryption VARCHAR(20) NOT NULL DEFAULT 'tls',
        from_name VARCHAR(190) DEFAULT NULL,
        from_email VARCHAR(190) DEFAULT NULL,
        reply_to_email VARCHAR(190) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        updated_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

$adminId = (int) $_SESSION['admin_id'];
$adminName = (string) ($_SESSION['admin_name'] ?? 'Administrator');
$adminEmail = '';
$currentMonth = date('F');
$currentYear = date('Y');
$successMessage = '';
$errorMessage = '';
$config = [
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_username' => '',
    'smtp_password' => '',
    'smtp_encryption' => 'tls',
    'from_name' => 'SR Communication',
    'from_email' => '',
    'reply_to_email' => '',
    'is_active' => '1',
];

$existing = $conn->query("SELECT * FROM system_mail_config ORDER BY id DESC LIMIT 1");
$existingConfig = $existing ? $existing->fetch_assoc() : null;
if ($existingConfig) {
    $config = [
        'smtp_host' => (string) ($existingConfig['smtp_host'] ?? ''),
        'smtp_port' => (string) ($existingConfig['smtp_port'] ?? '587'),
        'smtp_username' => (string) ($existingConfig['smtp_username'] ?? ''),
        'smtp_password' => (string) ($existingConfig['smtp_password'] ?? ''),
        'smtp_encryption' => (string) ($existingConfig['smtp_encryption'] ?? 'tls'),
        'from_name' => (string) ($existingConfig['from_name'] ?? 'SR Communication'),
        'from_email' => (string) ($existingConfig['from_email'] ?? ''),
        'reply_to_email' => (string) ($existingConfig['reply_to_email'] ?? ''),
        'is_active' => (string) ((int) ($existingConfig['is_active'] ?? 1)),
    ];
}

$adminStmt = $conn->prepare("SELECT email FROM admins WHERE admin_id = ? LIMIT 1");
$adminStmt->bind_param("i", $adminId);
$adminStmt->execute();
$adminRow = $adminStmt->get_result()->fetch_assoc() ?: null;
$adminStmt->close();

if ($adminRow) {
    $adminEmail = (string) ($adminRow['email'] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $config['smtp_host'] = trim((string) ($_POST['smtp_host'] ?? ''));
    $config['smtp_port'] = trim((string) ($_POST['smtp_port'] ?? '587'));
    $config['smtp_username'] = trim((string) ($_POST['smtp_username'] ?? ''));
    $config['smtp_password'] = trim((string) ($_POST['smtp_password'] ?? ''));
    $config['smtp_encryption'] = trim((string) ($_POST['smtp_encryption'] ?? 'tls'));
    $config['from_name'] = trim((string) ($_POST['from_name'] ?? 'SR Communication'));
    $config['from_email'] = trim((string) ($_POST['from_email'] ?? ''));
    $config['reply_to_email'] = trim((string) ($_POST['reply_to_email'] ?? ''));
    $config['is_active'] = isset($_POST['is_active']) ? '1' : '0';

    if ($config['smtp_host'] === '' || $config['from_email'] === '') {
        $errorMessage = 'SMTP host and sender email are required.';
    } elseif (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please enter a valid sender email address.';
    } elseif ($config['reply_to_email'] !== '' && !filter_var($config['reply_to_email'], FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please enter a valid reply-to email address.';
    } elseif (!in_array($config['smtp_encryption'], ['tls', 'ssl', 'none'], true)) {
        $errorMessage = 'Please choose a valid encryption type.';
    } else {
        $port = max(1, (int) $config['smtp_port']);
        if ($existingConfig) {
            $stmt = $conn->prepare(
                "UPDATE system_mail_config
                 SET smtp_host = ?, smtp_port = ?, smtp_username = ?, smtp_password = ?, smtp_encryption = ?,
                     from_name = ?, from_email = ?, reply_to_email = ?, is_active = ?, updated_by = ?
                 WHERE id = ?"
            );
            $configId = (int) $existingConfig['id'];
            $active = (int) $config['is_active'];
            $stmt->bind_param(
                "sisssssssii",
                $config['smtp_host'],
                $port,
                $config['smtp_username'],
                $config['smtp_password'],
                $config['smtp_encryption'],
                $config['from_name'],
                $config['from_email'],
                $config['reply_to_email'],
                $active,
                $adminId,
                $configId
            );
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO system_mail_config
                 (smtp_host, smtp_port, smtp_username, smtp_password, smtp_encryption, from_name, from_email, reply_to_email, is_active, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $active = (int) $config['is_active'];
            $stmt->bind_param(
                "sissssssii",
                $config['smtp_host'],
                $port,
                $config['smtp_username'],
                $config['smtp_password'],
                $config['smtp_encryption'],
                $config['from_name'],
                $config['from_email'],
                $config['reply_to_email'],
                $active,
                $adminId
            );
        }

        if ($stmt->execute()) {
            $successMessage = 'Email server configuration saved successfully.';
            $result = $conn->query("SELECT * FROM system_mail_config ORDER BY id DESC LIMIT 1");
            $existingConfig = $result ? $result->fetch_assoc() : null;
        } else {
            $errorMessage = 'Configuration could not be saved right now.';
        }
        $stmt->close();
    }
}

$conn->close();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Email Server Configuration</title>
  <style>
    :root {
      --bg: #eef4ff;
      --surface: rgba(255, 255, 255, 0.96);
      --surface-soft: #f8fbff;
      --primary: #123b69;
      --primary-soft: #2e77c8;
      --text: #172234;
      --muted: #64748b;
      --border: rgba(18, 59, 105, 0.12);
      --success: #128251;
      --danger: #d64545;
      --shadow: 0 24px 60px rgba(17, 37, 63, 0.12);
    }

    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at top left, rgba(46, 119, 200, 0.18), transparent 24%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
    }

    .app-drawer {
      height: 100%; width: 0; position: fixed; z-index: 1200; top: 0; left: 0; overflow-x: hidden; transition: 0.3s;
      background: linear-gradient(180deg, #0f2744, #123b69 55%, #1d5ea2);
      box-shadow: 10px 0 30px rgba(4, 21, 43, 0.24);
    }
    .drawer-shell { height: 100%; display: flex; flex-direction: column; }
    .drawer-top { padding: 12px 14px 0; display: flex; justify-content: flex-end; }
    .drawer-close { border: 0; background: transparent; color: #fff; font-size: 28px; cursor: pointer; width: 42px; height: 42px; border-radius: 50%; }
    .drawer-links { padding: 6px 12px 18px; overflow-y: auto; }
    .app-drawer a { display: flex; align-items: center; gap: 12px; text-decoration: none; color: rgba(255,255,255,0.86); padding: 12px 14px; border-radius: 16px; margin-bottom: 8px; }
    .drawer-icon { width: 36px; height: 36px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.10); color: #fff; font-size: 16px; }
    .drawer-label { font-size: 14px; }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 50;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 18px;
      padding: 16px 28px;
      color: #fff;
      background: linear-gradient(135deg, #0f2744, #123b69);
      box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
    }

    .nav-left,
    .nav-right {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .drawer-btn {
      width: 46px;
      height: 46px;
      border: 0;
      border-radius: 14px;
      cursor: pointer;
      background: rgba(255,255,255,0.14);
      color: #fff;
      font-size: 22px;
    }

    .title-group {
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .title {
      font-size: 22px;
      font-weight: 700;
      letter-spacing: 0.3px;
    }

    .title-group span {
      font-size: 12px;
      color: rgba(255,255,255,0.76);
    }

    .profile {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255,255,255,0.10);
    }

    .profile-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex: 0 0 38px;
      background: rgba(255,255,255,0.16);
      font-size: 14px;
      font-weight: 700;
      color: #fff;
      text-transform: uppercase;
      line-height: 1;
      transform: translateY(-1px);
    }

    .profile-info {
      display: flex;
      flex-direction: column;
      justify-content: center;
      gap: 2px;
    }

    .profile strong {
      display: block;
      font-size: 14px;
      color: #fff;
    }

    .profile span {
      display: block;
      font-size: 11px;
      color: rgba(255,255,255,0.72);
    }

    .nav-pill {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255,255,255,0.12);
      font-size: 13px;
      font-weight: 700;
      color: #fff;
      white-space: nowrap;
    }

    .logout-btn {
      padding: 10px 16px;
      border: 0;
      border-radius: 999px;
      background: #ff6b5b;
      color: #fff;
      cursor: pointer;
      font-weight: 700;
      font-size: 14px;
    }

    .page { width: min(1180px, calc(100% - 32px)); margin: 0 auto; padding: 22px 0 44px; }

    .layout { display: grid; grid-template-columns: 1.1fr 0.9fr; gap: 20px; }
    .panel {
      background: var(--surface); border: 1px solid var(--border); border-radius: 28px; box-shadow: var(--shadow); padding: 24px;
    }
    .panel h2 { margin: 0 0 10px; color: var(--primary); font-size: 26px; }
    .panel p { margin: 0 0 18px; color: var(--muted); line-height: 1.8; font-size: 14px; }
    .status {
      margin-bottom: 18px; padding: 14px 16px; border-radius: 16px; font-size: 14px; font-weight: 600;
    }
    .status.success { background: rgba(18,130,81,0.10); color: var(--success); border: 1px solid rgba(18,130,81,0.18); }
    .status.error { background: rgba(214,69,69,0.10); color: var(--danger); border: 1px solid rgba(214,69,69,0.18); }
    .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .field { margin-bottom: 16px; }
    .field.full { grid-column: 1 / -1; }
    .field label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 700; }
    .field input, .field select {
      width: 100%; padding: 14px 15px; border-radius: 14px; border: 1px solid var(--border); background: #f9fbff;
      font-size: 15px; outline: none;
    }
    .hint { margin-top: 6px; color: var(--muted); font-size: 12px; line-height: 1.6; }
    .toggle-row {
      display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-radius: 16px;
      background: var(--surface-soft); border: 1px solid rgba(18, 59, 105, 0.08); margin-bottom: 18px;
    }
    .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px; }
    .btn {
      border: 0; border-radius: 14px; padding: 14px 18px; font-size: 15px; font-weight: 700; cursor: pointer; text-decoration: none;
      display: inline-flex; align-items: center; justify-content: center;
    }
    .btn-primary { background: linear-gradient(135deg, var(--primary-soft), var(--primary)); color: #fff; min-width: 200px; }
    .btn-secondary { background: #eef5ff; color: var(--primary); border: 1px solid rgba(18, 59, 105, 0.12); min-width: 160px; }
    .note-box {
      margin-top: 16px; padding: 16px 18px; border-radius: 18px; background: #f5f9ff;
      border: 1px dashed rgba(18, 59, 105, 0.18); color: var(--muted); font-size: 13px; line-height: 1.8;
    }
    .summary-list { display: grid; gap: 12px; }
    .summary-item {
      padding: 16px 18px; border-radius: 18px; background: var(--surface-soft); border: 1px solid rgba(18,59,105,0.08);
    }
    .summary-label { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 6px; }
    .summary-value { color: var(--primary); font-size: 18px; font-weight: 700; word-break: break-word; }

    @media (max-width: 980px) {
      .layout, .grid { grid-template-columns: 1fr; }
      .page { width: min(100% - 20px, 1180px); padding-top: 20px; }
    }

    @media (max-width: 720px) {
      .navbar {
        padding: 14px 16px;
        flex-wrap: wrap;
        gap: 12px;
      }

      .nav-right {
        width: 100%;
        justify-content: space-between;
        flex-wrap: wrap;
      }

      .title {
        font-size: 20px;
      }
    }
  </style>
</head>
<body>
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div class="nav-left">
    <button type="button" class="drawer-btn" onclick="openDrawer()" aria-label="Open navigation">&#9776;</button>
    <div class="title-group">
      <div class="title">Email Server Config</div>
      <span>Control center for SMTP, OTP and outgoing mail setup</span>
    </div>
  </div>

  <div class="nav-right">
    <div class="profile">
      <span class="profile-avatar"><?= h(substr($adminName, 0, 1)) ?></span>
      <div class="profile-info">
        <strong><?= h($adminName) ?></strong>
        <span><?= h($adminEmail !== '' ? $adminEmail : 'Admin Account') ?></span>
      </div>
    </div>
    <div class="nav-pill"><?= h($currentMonth . ' ' . $currentYear) ?></div>
    <form action="admin_logout.php" method="POST">
      <button type="submit" class="logout-btn">Logout</button>
    </form>
  </div>
</div>

<div class="page">
  <section class="layout">
    <div class="panel">
      <h2>SMTP Settings</h2>
      <p>Configure the outgoing mail server here so the system can use one central mail profile for password reset or notification features.</p>

      <?php if ($successMessage !== ''): ?>
        <div class="status success"><?= h($successMessage) ?></div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="status error"><?= h($errorMessage) ?></div>
      <?php endif; ?>

      <form method="POST" action="email_server_config.php">
        <div class="grid">
          <div class="field">
            <label for="smtp_host">SMTP Host</label>
            <input type="text" id="smtp_host" name="smtp_host" value="<?= h($config['smtp_host']) ?>" placeholder="smtp.gmail.com" required>
          </div>

          <div class="field">
            <label for="smtp_port">SMTP Port</label>
            <input type="number" id="smtp_port" name="smtp_port" value="<?= h($config['smtp_port']) ?>" placeholder="587" required>
          </div>

          <div class="field">
            <label for="smtp_username">SMTP Username</label>
            <input type="text" id="smtp_username" name="smtp_username" value="<?= h($config['smtp_username']) ?>" placeholder="your-email@example.com">
          </div>

          <div class="field">
            <label for="smtp_password">SMTP Password / App Password</label>
            <input type="text" id="smtp_password" name="smtp_password" value="<?= h($config['smtp_password']) ?>" placeholder="Enter password or app password">
          </div>

          <div class="field">
            <label for="smtp_encryption">Encryption</label>
            <select id="smtp_encryption" name="smtp_encryption">
              <option value="tls" <?= $config['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>TLS</option>
              <option value="ssl" <?= $config['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL</option>
              <option value="none" <?= $config['smtp_encryption'] === 'none' ? 'selected' : '' ?>>None</option>
            </select>
          </div>

          <div class="field">
            <label for="from_name">From Name</label>
            <input type="text" id="from_name" name="from_name" value="<?= h($config['from_name']) ?>" placeholder="SR Communication">
          </div>

          <div class="field">
            <label for="from_email">From Email</label>
            <input type="email" id="from_email" name="from_email" value="<?= h($config['from_email']) ?>" placeholder="noreply@example.com" required>
          </div>

          <div class="field">
            <label for="reply_to_email">Reply-To Email</label>
            <input type="email" id="reply_to_email" name="reply_to_email" value="<?= h($config['reply_to_email']) ?>" placeholder="support@example.com">
          </div>

          <div class="field full">
            <div class="toggle-row">
              <input type="checkbox" id="is_active" name="is_active" value="1" <?= $config['is_active'] === '1' ? 'checked' : '' ?>>
              <label for="is_active" style="margin: 0; font-weight: 700;">Enable this email configuration</label>
            </div>
          </div>
        </div>

        <div class="actions">
          <button type="submit" class="btn btn-primary">Save Email Configuration</button>
          <a href="admin_settings.php" class="btn btn-secondary">Back to Settings</a>
        </div>
      </form>

      <div class="note-box">
        This page stores the SMTP profile centrally. The current OTP page can be upgraded next to use these saved SMTP values instead of local PHP `mail()`.
      </div>
    </div>

    <div class="panel">
      <h2>Current Snapshot</h2>
      <p>This panel helps you quickly confirm which values are currently saved in the system.</p>

      <div class="summary-list">
        <div class="summary-item">
          <div class="summary-label">SMTP Host</div>
          <div class="summary-value"><?= h($config['smtp_host'] !== '' ? $config['smtp_host'] : 'Not Set') ?></div>
        </div>
        <div class="summary-item">
          <div class="summary-label">Port / Encryption</div>
          <div class="summary-value"><?= h(($config['smtp_port'] !== '' ? $config['smtp_port'] : 'Not Set') . ' / ' . strtoupper($config['smtp_encryption'])) ?></div>
        </div>
        <div class="summary-item">
          <div class="summary-label">Sender Identity</div>
          <div class="summary-value"><?= h(($config['from_name'] !== '' ? $config['from_name'] : 'Not Set') . ' <' . ($config['from_email'] !== '' ? $config['from_email'] : 'no-email') . '>') ?></div>
        </div>
        <div class="summary-item">
          <div class="summary-label">Configuration Status</div>
          <div class="summary-value"><?= $config['is_active'] === '1' ? 'Active' : 'Inactive' ?></div>
        </div>
      </div>
    </div>
  </section>
</div>

<script>
function openDrawer() {
  document.getElementById("appDrawer").style.width = "250px";
}

function closeDrawer() {
  document.getElementById("appDrawer").style.width = "0";
}

window.addEventListener("click", function(event) {
  var drawer = document.getElementById("appDrawer");
  if (!drawer) {
    return;
  }
  if (drawer.style.width !== "0px" && drawer.style.width !== "0" && !event.target.closest("#appDrawer") && !event.target.closest(".drawer-btn")) {
    closeDrawer();
  }
});

window.addEventListener("keydown", function(event) {
  if (event.key === "Escape") {
    closeDrawer();
  }
});
</script>
</body>
</html>
