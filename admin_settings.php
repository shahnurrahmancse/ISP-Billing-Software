<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once __DIR__ . '/db_connect.php';

$conn = getDbConnection();
$adminId = (int) $_SESSION['admin_id'];
$adminName = (string) ($_SESSION['admin_name'] ?? 'Administrator');
$adminEmail = '';
$currentMonth = date('F');
$currentYear = date('Y');

$stmt = $conn->prepare("SELECT email FROM admins WHERE admin_id = ? LIMIT 1");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc() ?: null;
$stmt->close();

if ($row) {
    $adminEmail = (string) ($row['email'] ?? '');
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
  <title>Admin Settings</title>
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
      --shadow: 0 24px 60px rgba(17, 37, 63, 0.12);
      --radius-lg: 28px;
      --radius-md: 22px;
      --radius-sm: 16px;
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
      height: 100%;
      width: 0;
      position: fixed;
      z-index: 1200;
      top: 0;
      left: 0;
      overflow-x: hidden;
      transition: 0.3s;
      background: linear-gradient(180deg, #0f2744, #123b69 55%, #1d5ea2);
      box-shadow: 10px 0 30px rgba(4, 21, 43, 0.24);
    }

    .drawer-shell { height: 100%; display: flex; flex-direction: column; }
    .drawer-top { padding: 12px 14px 0; display: flex; justify-content: flex-end; }
    .drawer-close {
      border: 0; background: transparent; color: #fff; font-size: 28px; cursor: pointer;
      width: 42px; height: 42px; border-radius: 50%;
    }
    .drawer-links { padding: 6px 12px 18px; overflow-y: auto; }
    .app-drawer a {
      display: flex; align-items: center; gap: 12px; text-decoration: none; color: rgba(255,255,255,0.86);
      padding: 12px 14px; border-radius: 16px; margin-bottom: 8px;
    }
    .drawer-icon {
      width: 36px; height: 36px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center;
      background: rgba(255,255,255,0.10); color: #fff; font-size: 16px;
    }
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
      background: rgba(255, 255, 255, 0.14);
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
      color: rgba(255, 255, 255, 0.76);
    }

    .profile {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.10);
    }

    .profile-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex: 0 0 38px;
      background: rgba(255, 255, 255, 0.16);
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
      color: rgba(255, 255, 255, 0.72);
    }

    .nav-pill {
      display: inline-flex;
      align-items: center;
      padding: 8px 12px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.12);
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

    .page {
      width: min(1180px, calc(100% - 32px));
      margin: 0 auto;
      padding: 22px 0 44px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.2fr 0.8fr;
      gap: 20px;
      margin-bottom: 22px;
    }

    .hero-card, .panel {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow);
    }

    .hero-card {
      padding: 26px;
      background:
        radial-gradient(circle at top right, rgba(46, 119, 200, 0.12), transparent 28%),
        linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
    }

    .eyebrow {
      display: inline-flex;
      padding: 8px 14px;
      border-radius: 999px;
      background: #eef5ff;
      color: var(--primary);
      font-size: 13px;
      font-weight: 700;
    }

    .hero-card h2 {
      margin: 16px 0 12px;
      font-size: 34px;
      color: var(--primary);
    }

    .hero-card p {
      margin: 0;
      color: var(--muted);
      line-height: 1.8;
      font-size: 14px;
      max-width: 680px;
    }

    .hero-meta {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
      margin-top: 20px;
    }

    .meta-card {
      padding: 18px;
      border-radius: var(--radius-md);
      background: var(--surface-soft);
      border: 1px solid rgba(18, 59, 105, 0.08);
    }

    .meta-label {
      color: var(--muted);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      margin-bottom: 6px;
    }

    .meta-value {
      color: var(--primary);
      font-size: 18px;
      font-weight: 700;
    }

    .grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 20px;
    }

    .panel { padding: 24px; }
    .panel h3 { margin: 0 0 8px; color: var(--primary); font-size: 22px; }
    .panel p { margin: 0 0 18px; color: var(--muted); line-height: 1.8; font-size: 14px; }

    .action-card {
      display: block;
      text-decoration: none;
      color: inherit;
      padding: 20px;
      border-radius: 22px;
      border: 1px solid rgba(18, 59, 105, 0.10);
      background: linear-gradient(180deg, #fff, #f8fbff);
      transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }

    .action-card:hover {
      transform: translateY(-2px);
      border-color: rgba(46, 119, 200, 0.24);
      box-shadow: 0 18px 36px rgba(17, 37, 63, 0.10);
    }

    .action-title {
      display: flex; justify-content: space-between; align-items: center; gap: 12px;
      color: var(--primary); font-size: 18px; font-weight: 700; margin-bottom: 10px;
    }

    .action-copy { color: var(--muted); font-size: 14px; line-height: 1.8; }
    .muted-box {
      margin-top: 16px;
      padding: 16px 18px;
      border-radius: 18px;
      background: #f5f9ff;
      border: 1px dashed rgba(18, 59, 105, 0.18);
      color: var(--muted);
      font-size: 13px;
      line-height: 1.8;
    }

    @media (max-width: 900px) {
      .hero, .grid { grid-template-columns: 1fr; }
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
      <div class="title">Admin Settings</div>
      <span>Control center for account tools and email configuration</span>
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
  <section class="hero">
    <div class="hero-card">
      <span class="eyebrow">Control Center</span>
      <h2>Settings now have a dedicated admin home.</h2>
      <p>From here you can jump straight to admin profile controls and email server configuration. This keeps dashboard quick actions cleaner while still giving you one clear place for system-level setup.</p>

      <div class="hero-meta">
        <div class="meta-card">
          <div class="meta-label">Admin Name</div>
          <div class="meta-value"><?= h($adminName) ?></div>
        </div>
        <div class="meta-card">
          <div class="meta-label">Admin Email</div>
          <div class="meta-value"><?= h($adminEmail !== '' ? $adminEmail : 'Not Set') ?></div>
        </div>
      </div>
    </div>

    <div class="panel">
      <h3>What you can manage</h3>
      <p>Use this page as the entry point for account settings and outgoing email setup used by features like OTP or notifications.</p>
      <div class="muted-box">
        If you plan to send OTP or notification emails from this local server, the next important step is to complete Email Server configuration with SMTP details.
      </div>
    </div>
  </section>

  <section class="grid">
    <a href="admin_profile.php" class="action-card">
      <div class="action-title">
        <span>Admin Profile Settings</span>
        <span>&#8250;</span>
      </div>
      <div class="action-copy">
        Update admin name, email, and profile-related account settings from the existing admin profile page.
      </div>
    </a>

    <a href="email_server_config.php" class="action-card">
      <div class="action-title">
        <span>Email Server Configuration</span>
        <span>&#8250;</span>
      </div>
      <div class="action-copy">
        Save SMTP host, port, username, password, sender name, and sender email for outgoing email features.
      </div>
    </a>
  </section>
</div>

<script>
function openDrawer() {
  var drawer = document.getElementById("appDrawer");
  if (!drawer) {
    return;
  }
  drawer.style.width = "250px";
}

function closeDrawer() {
  var drawer = document.getElementById("appDrawer");
  if (!drawer) {
    return;
  }
  drawer.style.width = "0";
}

window.addEventListener("click", function(event) {
  var drawer = document.getElementById("appDrawer");
  if (!drawer) {
    return;
  }
  var isOpen = drawer.classList.contains("is-open") || (drawer.style.width !== "" && drawer.style.width !== "0" && drawer.style.width !== "0px");
  if (isOpen && !event.target.closest("#appDrawer") && !event.target.closest(".drawer-btn")) {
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
