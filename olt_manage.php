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

/* ---- Admin Info ---- */
$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$admin = $stmtAdmin->get_result()->fetch_assoc();

/* ---- Handle Form Submission (Add OLT) ---- */
$message = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_olt'])) {
    $olt_name = $conn->real_escape_string($_POST['olt_name']);
    $status = $conn->real_escape_string($_POST['status']);
    
    $insertSql = "INSERT INTO olt_table (olt_name, status, created_at) VALUES ('$olt_name', '$status', NOW())";
    if ($conn->query($insertSql)) {
        $message = "OLT Added Successfully!";
    } else {
        $message = "Error: " . $conn->error;
    }
}

/* ---- Fetch All OLTs ---- */
$olt_sql = "SELECT * FROM olt_table ORDER BY olt_id DESC";
$olt_result = $conn->query($olt_sql);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Manage OLT</title>
<style>
body { font-family: 'Segoe UI', sans-serif; background-color: #eef2f5; margin: 0; }
.navbar { background-color: #2c3e50; color: white; padding: 14px 30px; display: flex; justify-content: space-between; align-items: center; position: relative; }
.navbar .title { font-size: 20px; font-weight: bold; }
.nav-right { display: flex; align-items: center; gap: 20px; }
.drawer-btn { font-size: 24px; cursor: pointer; margin-right: 10px; }
.app-drawer { height: 100%; width: 0; position: fixed; top: 0; left: 0; background-color: #34495e; padding-top: 60px; transition: 0.3s; overflow-x: hidden; z-index: 200; }
.app-drawer a { padding: 14px 25px; text-decoration: none; display: block; color: white; font-size: 17px; border-bottom: 1px solid rgba(255,255,255,0.1); }
.drawer-close { position: absolute; top: 10px; right: 20px; font-size: 30px; cursor: pointer; color: white; }
.container { padding: 20px; max-width: 1100px; margin: auto; } 
.card { background: white; padding: 20px; border-radius: 8px; margin-top: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
.form-group { margin-bottom: 15px; }
.form-control { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; }
.btn-submit { background-color: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; font-size: 16px; }
.btn-submit:hover { background-color: #0056b3; }
table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 14px; }
th, td { padding: 12px; border: 1px solid #ddd; text-align: left; }
th { background-color: #f8f9fa; }
.status-badge { padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 12px; }
.status-active { background-color: #d4edda; color: #155724; }
.status-inactive { background-color: #f8d7da; color: #721c24; }
.btn-manage { background-color: #6f42c1; color: white; padding: 6px 12px; text-decoration: none; border-radius: 4px; font-size: 12px; }
.btn-edit { background-color: #ffc107; color: black; padding: 6px 12px; text-decoration: none; border-radius: 4px; font-size: 12px; }
.alert { padding: 10px; background-color: #d4edda; color: #155724; border-radius: 5px; margin-bottom: 20px; }
</style>
</head>
<body>

<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
    <div class="title">OLT Management</div>
  </div>
  <div class="nav-right">
    <div class="profile"><span style="opacity:.85;">Admin</span> <strong><?= htmlspecialchars($admin['admin_name']) ?></strong></div>
    <form action="admin_logout.php" method="POST"><button style="padding: 6px 14px; background-color: #dc3545; border: none; color: white; border-radius: 5px; cursor: pointer;">Logout</button></form>
  </div>
</div>

<div class="container">
  <div class="card">
    <h3>ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â°ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¸ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã¢â‚¬Å“ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¡ Add New OLT</h3>
    <?php if ($message): ?> <div class="alert"><?= $message ?></div> <?php endif; ?>
    <form method="POST">
      <div class="form-group">
        <label>OLT Name:</label>
        <input type="text" name="olt_name" class="form-control" placeholder="e.g. BD Com OLT - 1" required>
      </div>
      <div class="form-group">
        <label>Status:</label>
        <select name="status" class="form-control">
          <option value="Active">Active</option>
          <option value="Inactive">Inactive</option>
        </select>
      </div>
      <button type="submit" name="add_olt" class="btn-submit">Add OLT</button>
    </form>
  </div>

  <div class="card">
    <h3>ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â°ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¸ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã¢â‚¬Å“ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€šÃ‚Â¹ OLT List</h3>
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>OLT Name</th>
          <th>Status</th>
          <th>Created At</th>
          <th>PON Manage</th> <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($olt_result->num_rows > 0): ?>
          <?php while ($row = $olt_result->fetch_assoc()): ?>
          <tr>
            <td><?= $row['olt_id'] ?></td>
            <td><?= htmlspecialchars($row['olt_name']) ?></td>
            <td>
              <span class="status-badge <?= $row['status'] == 'Active' ? 'status-active' : 'status-inactive' ?>">
                <?= $row['status'] ?>
              </span>
            </td>
            <td><?= $row['created_at'] ?></td>
            <td>
              <a href="pon_manage.php?olt_id=<?= $row['olt_id'] ?>" class="btn-manage">Manage PON</a>
            </td>
            <td>
              <a href="edit_olt.php?id=<?= $row['olt_id'] ?>" class="btn-edit">Edit</a>
            </td>
          </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="6" style="text-align:center;">No OLT found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function openDrawer() { document.getElementById("appDrawer").style.width = "250px"; }
function closeDrawer() { document.getElementById("appDrawer").style.width = "0"; }
</script>

</body>
</html>