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

/* ---- Get OLT Data ---- */
$olt_id = $_GET['id'] ?? 0;
$olt_id = (int)$olt_id;

$sql = "SELECT * FROM olt_table WHERE olt_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $olt_id);
$stmt->execute();
$olt = $stmt->get_result()->fetch_assoc();

if (!$olt) {
    die("OLT not found!");
}

/* ---- Handle Update ---- */
$message = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_olt'])) {
    $olt_name = $conn->real_escape_string($_POST['olt_name']);
    $status = $conn->real_escape_string($_POST['status']);
    
    $updateSql = "UPDATE olt_table SET olt_name = '$olt_name', status = '$status' WHERE olt_id = $olt_id";
    if ($conn->query($updateSql)) {
        header("Location: olt_manage.php?msg=updated");
        exit();
    } else {
        $message = "Error updating: " . $conn->error;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Edit OLT</title>
<style>
body { font-family: 'Segoe UI', sans-serif; background-color: #eef2f5; margin: 0; }
.navbar { background-color: #2c3e50; color: white; padding: 14px 30px; display: flex; justify-content: space-between; align-items: center; }
.navbar .title { font-size: 20px; font-weight: bold; }
.container { padding: 20px; max-width: 600px; margin: auto; } 
.card { background: white; padding: 25px; border-radius: 8px; margin-top: 40px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
.form-group { margin-bottom: 20px; }
.form-control { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; }
.btn-update { background-color: #007bff; color: white; padding: 12px 25px; border: none; border-radius: 6px; cursor: pointer; font-size: 16px; width: 100%; }
.btn-cancel { display: block; text-align: center; margin-top: 15px; color: #666; text-decoration: none; }
.alert { padding: 10px; background-color: #f8d7da; color: #721c24; border-radius: 5px; margin-bottom: 20px; }
</style>
</head>
<body>

<div class="navbar">
  <div class="title">Edit OLT Information</div>
  <div style="font-weight: bold;">👤 <?= htmlspecialchars($admin['admin_name']) ?></div>
</div>

<div class="container">
  <div class="card">
    <h3 style="margin-top:0;">🛠️ Update OLT Details</h3>
    <?php if ($message): ?> <div class="alert"><?= $message ?></div> <?php endif; ?>
    
    <form method="POST">
      <div class="form-group">
        <label>OLT Name:</label>
        <input type="text" name="olt_name" class="form-control" value="<?= htmlspecialchars($olt['olt_name']) ?>" required>
      </div>
      
      <div class="form-group">
        <label>Status:</label>
        <select name="status" class="form-control">
          <option value="Active" <?= ($olt['status'] == 'Active') ? 'selected' : '' ?>>Active</option>
          <option value="Inactive" <?= ($olt['status'] == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
        </select>
      </div>
      
      <button type="submit" name="update_olt" class="btn-update">Update OLT</button>
      <a href="olt_manage.php" class="btn-cancel">Cancel & Go Back</a>
    </form>
  </div>
</div>

</body>
</html>