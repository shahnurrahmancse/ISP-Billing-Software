<?php
session_start();
if (!isset($_SESSION['admin_id'])) { header("Location: admin_login.php"); exit(); }

$adminId = $_SESSION['admin_id'];
$servername = "localhost"; $username = "root"; $password = ""; $dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

$pon_id = (int)($_GET['id'] ?? 0);

/* ---- Fetch Admin Info ---- */
$admin = $conn->query("SELECT admin_name FROM admins WHERE admin_id = $adminId")->fetch_assoc();

/* ---- Handle Update ---- */
$message = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_pon'])) {
    $olt_id = $conn->real_escape_string($_POST['olt_id']);
    $pon_no = $conn->real_escape_string($_POST['pon_no']);
    $status = $conn->real_escape_string($_POST['status']);
    
    $updateSql = "UPDATE pon_no SET olt_id = '$olt_id', pon_no = '$pon_no', status = '$status' WHERE pon_id = $pon_id";
    if ($conn->query($updateSql)) { header("Location: pon_manage.php?msg=updated"); exit(); } 
    else { $message = "Error: " . $conn->error; }
}

/* ---- Fetch Current PON Data ---- */
$pon = $conn->query("SELECT * FROM pon_no WHERE pon_id = $pon_id")->fetch_assoc();
if (!$pon) { die("PON not found!"); }

/* ---- Fetch All OLTs for Dropdown ---- */
$olts = $conn->query("SELECT olt_id, olt_name FROM olt_table WHERE status = 'Active'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Edit PON</title>
<style>
body { font-family: 'Segoe UI', sans-serif; background-color: #eef2f5; margin: 0; }
.navbar { background-color: #2c3e50; color: white; padding: 14px 30px; display: flex; justify-content: space-between; align-items: center; }
.container { padding: 20px; max-width: 600px; margin: auto; } 
.card { background: white; padding: 25px; border-radius: 8px; margin-top: 40px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
.form-group { margin-bottom: 20px; }
.form-control { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; }
.btn-update { background-color: #007bff; color: white; padding: 12px 25px; border: none; border-radius: 6px; cursor: pointer; font-size: 16px; width: 100%; }
</style>
</head>
<body>
<div class="navbar">
  <div style="font-size: 20px; font-weight: bold;">Edit PON</div>
  <div style="font-weight: bold;">👤 <?= htmlspecialchars($admin['admin_name']) ?></div>
</div>
<div class="container">
  <div class="card">
    <h3 style="margin-top:0;">🛠️ Update PON Information</h3>
    <form method="POST">
      <div class="form-group">
        <label>Select OLT:</label>
        <select name="olt_id" class="form-control" required>
          <?php while($olt = $olts->fetch_assoc()): ?>
            <option value="<?= $olt['olt_id'] ?>" <?= ($olt['olt_id'] == $pon['olt_id']) ? 'selected' : '' ?>><?= htmlspecialchars($olt['olt_name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="form-group">
        <label>PON Name/Number:</label>
        <input type="text" name="pon_no" class="form-control" value="<?= htmlspecialchars($pon['pon_no']) ?>" required>
      </div>
      <div class="form-group">
        <label>Status:</label>
        <select name="status" class="form-control">
          <option value="Active" <?= ($pon['status'] == 'Active') ? 'selected' : '' ?>>Active</option>
          <option value="Inactive" <?= ($pon['status'] == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
        </select>
      </div>
      <button type="submit" name="update_pon" class="btn-update">Update PON</button>
      <a href="pon_manage.php" style="display:block; text-align:center; margin-top:15px; color:#666; text-decoration:none;">Cancel</a>
    </form>
  </div>
</div>
</body>
</html>