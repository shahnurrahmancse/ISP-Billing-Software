<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$package_id = $_GET['id'] ?? null;

if (!$package_id) {
    echo "Invalid Package ID.";
    exit();
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $package_name      = $conn->real_escape_string($_POST['package_name']);
    $int_limit         = (int)$_POST['int_limit'];
    $fna_limit         = (int)$_POST['fna_limit'];
    $ggc_limit         = (int)$_POST['ggc_limit'];
    $cdn_limit         = (int)$_POST['cdn_limit'];
    $bdix_limit        = (int)$_POST['bdix_limit'];
    $package_price     = floatval($_POST['package_price']);
    $package_validation= (int)$_POST['package_validation'];

    $sql = "UPDATE package SET 
                package_name = ?, 
                int_limit = ?, 
                fna_limit = ?, 
                ggc_limit = ?, 
                cdn_limit = ?, 
                bdix_limit = ?, 
                package_price = ?, 
                package_validation = ? 
            WHERE package_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("siiiiidii", $package_name, $int_limit, $fna_limit, $ggc_limit, $cdn_limit, $bdix_limit, $package_price, $package_validation, $package_id);

    if ($stmt->execute()) {
        $message = "Package updated successfully!";
    } else {
        $message = "Error: " . $stmt->error;
    }
    $stmt->close();
}

// Fetch package info
$sql = "SELECT * FROM package WHERE package_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $package_id);
$stmt->execute();
$result = $stmt->get_result();
$package = $result->fetch_assoc();

if (!$package) {
    echo "Package not found.";
    exit();
}

$conn->close();

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="shortcut icon" href="logo.png" type="image/x-icon">
  <meta charset="UTF-8" />
  <title>Edit Package</title>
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
      --danger: #df5a64;
      --border: rgba(20, 55, 97, 0.1);
      --shadow: 0 24px 60px rgba(18, 42, 72, 0.14);
    }

    * {
      box-sizing: border-box;
    }

    body {
      font-family: "Segoe UI", Arial, sans-serif;
      background:
        radial-gradient(circle at top left, rgba(21, 96, 215, 0.12), transparent 28%),
        linear-gradient(180deg, #f8fbff 0%, var(--bg) 100%);
      color: var(--text);
      margin: 0;
      padding: 0;
    }

    .navbar {
      position: sticky;
      top: 0;
      z-index: 40;
      background: linear-gradient(135deg, #102b49, #1b4978);
      color: white;
      padding: 16px 24px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 18px;
      box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
    }

    .nav-title {
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .nav-title strong {
      font-size: 22px;
    }

    .nav-title span {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.78);
    }

    .nav-links {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .navbar a {
      color: white;
      text-decoration: none;
      font-weight: bold;
      padding: 10px 14px;
      border-radius: 12px;
      background: rgba(255, 255, 255, 0.12);
    }

    .navbar a:hover {
      background: rgba(255, 255, 255, 0.2);
    }

    .page {
      width: min(1120px, calc(100% - 28px));
      margin: 24px auto 36px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.15fr 0.85fr;
      gap: 20px;
      margin-bottom: 20px;
    }

    .hero-card,
    .summary-card,
    .container {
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
        linear-gradient(145deg, var(--primary), var(--primary-deep));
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

    .summary-card {
      padding: 22px;
    }

    .summary-label {
      font-size: 13px;
      color: var(--muted);
      margin-bottom: 8px;
    }

    .summary-value {
      font-size: 28px;
      font-weight: 800;
      line-height: 1.12;
    }

    .summary-note {
      margin-top: 8px;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.6;
    }

    .container {
      padding: 26px;
    }

    h2 {
      margin: 0 0 8px;
      color: var(--text);
      font-size: 26px;
    }

    .form-intro {
      margin: 0 0 24px;
      color: var(--muted);
      line-height: 1.65;
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
    }

    .field-group.full {
      grid-column: 1 / -1;
    }

    label {
      display: block;
      margin-bottom: 8px;
      font-weight: 700;
      color: var(--muted);
      font-size: 13px;
    }

    input[type="text"],
    input[type="number"] {
      width: 100%;
      padding: 13px 14px;
      border: 1px solid var(--border);
      border-radius: 16px;
      font-size: 14px;
      background: #fff;
      color: var(--text);
      box-shadow: inset 0 1px 2px rgba(18, 42, 72, 0.03);
    }

    .helper {
      margin-top: 7px;
      color: var(--muted);
      font-size: 12px;
      line-height: 1.5;
    }

    .actions {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      margin-top: 24px;
    }

    button {
      padding: 13px 18px;
      font-size: 15px;
      background: linear-gradient(135deg, var(--primary), var(--primary-deep));
      border: none;
      border-radius: 14px;
      color: white;
      font-weight: 700;
      cursor: pointer;
    }

    button:hover {
      opacity: 0.95;
    }

    .secondary-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 13px 18px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: #eef4fb;
      color: var(--text);
      text-decoration: none;
      font-weight: 700;
    }

    .message {
      margin-bottom: 20px;
      padding: 12px;
      border-radius: 14px;
      text-align: center;
      font-weight: 700;
      color: #155724;
      background-color: #d4edda;
      border: 1px solid #c3e6cb;
    }

    @media (max-width: 960px) {
      .hero {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 760px) {
      .navbar {
        padding: 14px 16px;
        flex-direction: column;
        align-items: flex-start;
      }

      .page {
        width: min(100%, calc(100% - 18px));
      }

      .hero-meta,
      .form-grid {
        grid-template-columns: 1fr;
      }

      .nav-links,
      .actions {
        width: 100%;
      }

      .nav-links a,
      button,
      .secondary-link {
        width: 100%;
        text-align: center;
      }
    }
  </style>
</head>
<body>

  <div class="navbar">
    <div class="nav-title">
      <strong>Package Management</strong>
      <span>Refine package limits, price and validation settings</span>
    </div>
    <div class="nav-links">
      <a href="admin_dashboard.php">Dashboard</a>
      <a href="package_list.php">Package List</a>
      <a href="admin_logout.php">Logout</a>
    </div>
  </div>

  <main class="page">
    <section class="hero">
      <div class="hero-card">
        <span class="eyebrow">Package Editor</span>
        <h1>Edit <?= h((string) $package['package_name']) ?></h1>
        <p>Update bandwidth limits, price and validation period from one cleaner workspace so package changes stay accurate and easy to review.</p>
        <div class="hero-meta">
          <div class="meta-chip">
            <span>Package ID</span>
            <strong>#<?= (int) $package['package_id'] ?></strong>
          </div>
          <div class="meta-chip">
            <span>Package Price</span>
            <strong>BDT <?= number_format((float) $package['package_price'], 2) ?></strong>
          </div>
          <div class="meta-chip">
            <span>Validation</span>
            <strong><?= (int) $package['package_validation'] ?> days</strong>
          </div>
        </div>
      </div>
      <div class="hero-side">
        <div class="summary-card">
          <div class="summary-label">INT + FNA Total</div>
          <div class="summary-value"><?= number_format((int) $package['int_limit'] + (int) $package['fna_limit']) ?> Mbps</div>
          <div class="summary-note">Combined core traffic allocation from INT and FNA limits.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">CDN + BDIX Total</div>
          <div class="summary-value"><?= number_format((int) $package['cdn_limit'] + (int) $package['bdix_limit']) ?> Mbps</div>
          <div class="summary-note">Local delivery and exchange limit sum for faster content access.</div>
        </div>
        <div class="summary-card">
          <div class="summary-label">GGC Limit</div>
          <div class="summary-value"><?= number_format((int) $package['ggc_limit']) ?> Mbps</div>
          <div class="summary-note">Google cache allocation currently assigned to this package.</div>
        </div>
      </div>
    </section>

    <section class="container">
      <h2>Edit Package</h2>
      <p class="form-intro">We’re keeping the update flow the same, but the form is now much easier to scan and edit without missing any package limits.</p>

      <?php if ($message): ?>
        <div class="message"><?= h($message) ?></div>
      <?php endif; ?>

      <form action="" method="POST">
        <div class="form-grid">
          <div class="field-group full">
            <label for="package_name">Package Name</label>
            <input type="text" id="package_name" name="package_name" required value="<?= h((string) $package['package_name']) ?>" />
            <div class="helper">Use a clear, customer-facing name that matches your package list naming convention.</div>
          </div>

          <div class="field-group">
            <label for="int_limit">INT Limit</label>
            <input type="number" id="int_limit" name="int_limit" min="0" required value="<?= h((string) $package['int_limit']) ?>" />
          </div>

          <div class="field-group">
            <label for="fna_limit">FNA Limit</label>
            <input type="number" id="fna_limit" name="fna_limit" min="0" required value="<?= h((string) $package['fna_limit']) ?>" />
          </div>

          <div class="field-group">
            <label for="ggc_limit">GGC Limit</label>
            <input type="number" id="ggc_limit" name="ggc_limit" min="0" required value="<?= h((string) $package['ggc_limit']) ?>" />
          </div>

          <div class="field-group">
            <label for="cdn_limit">CDN Limit</label>
            <input type="number" id="cdn_limit" name="cdn_limit" min="0" required value="<?= h((string) $package['cdn_limit']) ?>" />
          </div>

          <div class="field-group">
            <label for="bdix_limit">BDIX Limit</label>
            <input type="number" id="bdix_limit" name="bdix_limit" min="0" required value="<?= h((string) $package['bdix_limit']) ?>" />
          </div>

          <div class="field-group">
            <label for="package_price">Package Price (BDT)</label>
            <input type="number" step="0.01" min="0" id="package_price" name="package_price" required value="<?= h((string) $package['package_price']) ?>" />
          </div>

          <div class="field-group">
            <label for="package_validation">Package Validation (days)</label>
            <input type="number" min="1" id="package_validation" name="package_validation" required value="<?= h((string) $package['package_validation']) ?>" />
          </div>
        </div>

        <div class="actions">
          <button type="submit">Update Package</button>
          <a href="package_list.php" class="secondary-link">Back to Package List</a>
        </div>
      </form>
    </section>
  </main>

</body>
</html>
