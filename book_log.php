<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$adminId = $_SESSION['admin_id'];

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$adminResult = $stmtAdmin->get_result();
$admin = $adminResult->fetch_assoc();
$stmtAdmin->close();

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

$search = isset($_GET['search']) ? trim((string) $_GET['search']) : '';
$bookLogs = [];
$types = '';
$params = [];

$sql = "
    SELECT
        vpl.book_no,
        COUNT(*) AS total_vouchers,
        MIN(vpl.generated_at) AS first_generated_at,
        MAX(vpl.generated_at) AS last_generated_at,
        SUBSTRING_INDEX(GROUP_CONCAT(vpl.batch_id ORDER BY vpl.id DESC), ',', 1) AS latest_batch_id
    FROM voucher_print_logs vpl
    WHERE vpl.book_no IS NOT NULL AND vpl.book_no <> ''
";

if ($search !== '') {
    $sql .= " AND vpl.book_no LIKE ?";
    $types .= 's';
    $params[] = '%' . $search . '%';
}

$sql .= "
    GROUP BY vpl.book_no
    ORDER BY last_generated_at DESC
    LIMIT 200
";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $bookLogs[] = $row;
}
$stmt->close();

$totalBooks = count($bookLogs);
$totalPrintedVouchers = 0;
foreach ($bookLogs as $bookLog) {
    $totalPrintedVouchers += (int) $bookLog['total_vouchers'];
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Book Log</title>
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
.app-drawer { height: 100%; width: 0; position: fixed; top: 0; left: 0; background-color: #34495e; padding-top: 60px; transition: 0.3s; overflow-x: hidden; z-index: 200; }
.app-drawer a { padding: 14px 25px; text-decoration: none; display: block; color: white; font-size: 17px; border-bottom: 1px solid rgba(255,255,255,0.1); }
.drawer-close { position: absolute; top: 10px; right: 20px; font-size: 30px; cursor: pointer; color: white; }
.drawer-btn { width: 42px; height: 42px; display:flex; align-items:center; justify-content:center; border-radius:50%; background:rgba(255,255,255,0.14); font-size: 24px; cursor: pointer; }
.page-shell { max-width: 1400px; margin: 0 auto; padding: 24px 18px 36px; }
.hero-card {
  background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
  color: #fff;
  border-radius: 24px;
  padding: 26px 28px;
  box-shadow: var(--shadow);
  margin-bottom: 22px;
}
.eyebrow { display: inline-block; padding: 7px 12px; border-radius: 999px; background: rgba(255,255,255,0.14); font-size: 13px; margin-bottom: 12px; }
.hero-card h1 { margin: 0 0 10px; font-size: 30px; }
.hero-card p { margin: 0; line-height: 1.7; color: rgba(255,255,255,0.86); }
.hero-meta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 18px; }
.hero-pill { background: rgba(255,255,255,0.14); border-radius: 14px; padding: 10px 14px; min-width: 150px; }
.hero-pill span { display: block; font-size: 12px; opacity: 0.78; margin-bottom: 4px; }
.hero-pill strong { font-size: 15px; }
.filter-card, .table-card {
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  border-radius: 20px;
  padding: 18px;
  margin-bottom: 22px;
}
.filter-form { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
.filter-form input { min-width: 220px; padding: 11px 12px; border: 1px solid #d7e1ee; border-radius: 12px; font: inherit; }
.btn-primary, .btn-secondary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 11px 18px;
  border-radius: 12px;
  text-decoration: none;
  font-size: 14px;
  font-weight: 700;
  border: none;
  cursor: pointer;
}
.btn-primary { background: linear-gradient(135deg, #2e86de, #1b5fa7); color: #fff; box-shadow: 0 10px 18px rgba(46, 134, 222, 0.20); }
.btn-secondary { background: rgba(22, 59, 101, 0.08); color: #163b65; border: 1px solid rgba(22, 59, 101, 0.14); }
.table-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
.table-head h3 { margin: 0; font-size: 20px; color: #173154; }
.table-head p { margin: 4px 0 0; color: #64748b; font-size: 14px; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; min-width: 860px; }
th, td { padding: 12px 14px; text-align: left; border-bottom: 1px solid rgba(22, 59, 101, 0.10); font-size: 14px; }
th { color: #163b65; background: rgba(22, 59, 101, 0.05); }
td { color: #334155; }
.empty-state { margin: 0; color: #64748b; font-size: 14px; }
.action-links {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.btn-inline {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 8px 12px;
  border-radius: 10px;
  text-decoration: none;
  font-size: 13px;
  font-weight: 700;
  background: rgba(22, 59, 101, 0.08);
  color: #163b65;
  border: 1px solid rgba(22, 59, 101, 0.14);
}
@media (max-width: 900px) {
  .filter-form { flex-direction: column; align-items: stretch; }
}
</style>
</head>
<body>
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">Book Log</div>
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
    <span class="eyebrow">Printed Book Register</span>
    <h1>আগে কোন কোন book দিয়ে voucher print হয়েছে সেটা এখান থেকে দেখুন।</h1>
    <p>প্রতিটি Book No অনুযায়ী মোট কয়টা voucher print হয়েছে, প্রথম কবে print হয়েছে, শেষ কবে print হয়েছে আর latest batch কোনটা ছিল সেটা দেখা যাবে।</p>
    <div class="hero-meta">
      <div class="hero-pill">
        <span>Total Books</span>
        <strong><?= $totalBooks ?> books</strong>
      </div>
      <div class="hero-pill">
        <span>Total Printed Vouchers</span>
        <strong><?= $totalPrintedVouchers ?> vouchers</strong>
      </div>
      <div class="hero-pill">
        <span>Prepared By</span>
        <strong><?= htmlspecialchars($admin['admin_name']) ?></strong>
      </div>
    </div>
  </div>

  <div class="filter-card">
    <form method="GET" class="filter-form">
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search by Book No">
      <button type="submit" class="btn-primary">Search Book</button>
      <a href="book_log.php" class="btn-secondary">Reset</a>
      <a href="voucher_history.php" class="btn-secondary">Back To Voucher History</a>
    </form>
  </div>

  <div class="table-card">
    <div class="table-head">
      <div>
        <h3>Printed Book List</h3>`r`n        <p>যে book name/number আগে ব্যবহার হয়েছে সেগুলো এখানে grouped অবস্থায় দেখানো হচ্ছে।</p>
      </div>
    </div>
    <?php if (!empty($bookLogs)): ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Book No</th>
              <th>Total Printed Vouchers</th>
              <th>First Print Time</th>
              <th>Last Print Time</th>
              <th>Latest Batch</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookLogs as $bookLog): ?>
              <tr>
                <td><?= htmlspecialchars($bookLog['book_no']) ?></td>
                <td><?= (int) $bookLog['total_vouchers'] ?></td>
                <td><?= htmlspecialchars($bookLog['first_generated_at']) ?></td>
                <td><?= htmlspecialchars($bookLog['last_generated_at']) ?></td>
                <td><?= htmlspecialchars($bookLog['latest_batch_id']) ?></td>
                <td>
                  <div class="action-links">
                    <a class="btn-inline" href="generate_voucher.php?batch_id=<?= urlencode($bookLog['latest_batch_id']) ?>&book_no=<?= urlencode($bookLog['book_no']) ?>">Print Book</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="empty-state">এখনও কোনো printed book log পাওয়া যায়নি। Book No দিয়ে voucher generate করলে এখানে list দেখা যাবে।</p>
    <?php endif; ?>
  </div>
</div>

<script>
function openDrawer() { document.getElementById("appDrawer").style.width = "250px"; }
function closeDrawer() { document.getElementById("appDrawer").style.width = "0"; }
</script>
</body>
</html>

