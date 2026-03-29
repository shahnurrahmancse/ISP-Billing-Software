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

/* ---- রিসিভ OLT ID (ফিল্টার করার জন্য) ---- */
$selected_olt_id = isset($_GET['olt_id']) ? intval($_GET['olt_id']) : null;

/* ---- Admin Info ---- */
$sqlAdmin = "SELECT admin_name FROM admins WHERE admin_id = ?";
$stmtAdmin = $conn->prepare($sqlAdmin);
$stmtAdmin->bind_param("i", $adminId);
$stmtAdmin->execute();
$admin = $stmtAdmin->get_result()->fetch_assoc();

/* ---- Handle Form Submission (Add PON) ---- */
$message = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_pon'])) {
    $olt_id = $conn->real_escape_string($_POST['olt_id']);
    $pon_no = $conn->real_escape_string($_POST['pon_no']);
    $status = $conn->real_escape_string($_POST['status']);
    
    $insertSql = "INSERT INTO pon_no (olt_id, pon_no, status, created_at) VALUES ('$olt_id', '$pon_no', '$status', NOW())";
    if ($conn->query($insertSql)) {
        $message = "PON Added Successfully!";
    } else {
        $message = "Error: " . $conn->error;
    }
}

/* ---- Fetch All Active OLTs (Dropdown এর জন্য) ---- */
$olts_list = $conn->query("SELECT olt_id, olt_name FROM olt_table WHERE status = 'Active'");

/* ---- Fetch PONs (ফিল্টারিং লজিক) ---- */
$pon_sql = "
    SELECT p.*, o.olt_name, 
    (SELECT COUNT(*) FROM users u WHERE u.pon_id = p.pon_id) as total_users,
    (SELECT COUNT(*) FROM users u WHERE u.pon_id = p.pon_id AND u.status = 'Active') as active_users
    FROM pon_no p
    JOIN olt_table o ON p.olt_id = o.olt_id ";

if ($selected_olt_id) {
    $pon_sql .= " WHERE p.olt_id = $selected_olt_id ";
}

$pon_sql .= " ORDER BY p.pon_id DESC";
$pon_result = $conn->query($pon_sql);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>Manage PON</title>
<style>
body { font-family: 'Segoe UI', sans-serif; background-color: #eef2f5; margin: 0; }
.navbar { background-color: #2c3e50; color: white; padding: 14px 30px; display: flex; justify-content: space-between; align-items: center; }
.navbar .title { font-size: 20px; font-weight: bold; }
.container { padding: 20px; max-width: 1000px; margin: auto; } 
.card { background: white; padding: 20px; border-radius: 8px; margin-top: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
.form-group { margin-bottom: 15px; }
.form-control { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; }
.btn-submit { background-color: #28a745; color: white; padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; }

/* Table Header styling with Select */
.table-header-flex { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.select-filter { padding: 8px; border-radius: 5px; border: 1px solid #007bff; background: #fff; cursor: pointer; font-weight: bold; color: #007bff; }

table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
th, td { padding: 12px; border: 1px solid #ddd; text-align: left; }
th { background-color: #f8f9fa; }
.user-count { background: #e3f2fd; color: #0d47a1; padding: 4px 8px; border-radius: 4px; font-weight: bold; }
.active-count { background: #e8f5e9; color: #2e7d32; padding: 4px 8px; border-radius: 4px; font-weight: bold; }
.btn-view { background-color: #17a2b8; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; }
tfoot td { background-color: #f9f9f9; font-weight: bold; border-top: 2px solid #ccc; }
</style>
</head>
<body>

<div class="navbar">
  <div class="title">PON Management</div>
  <div class="profile">👤 <?= htmlspecialchars($admin['admin_name']) ?></div>
</div>

<div class="container">

  <div class="card">
    <h3>🔌 Add New PON</h3>
    <?php if ($message): ?> <div style="color: green; margin-bottom: 10px;"><?= $message ?></div> <?php endif; ?>
    <form method="POST">
      <div class="form-group">
        <label>Select OLT:</label>
        <select name="olt_id" class="form-control" required>
          <option value="">-- Select OLT --</option>
          <?php 
          $olts_list->data_seek(0);
          while($olt = $olts_list->fetch_assoc()): ?>
            <option value="<?= $olt['olt_id'] ?>" <?= ($selected_olt_id == $olt['olt_id']) ? 'selected' : '' ?>><?= $olt['olt_name'] ?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="form-group">
        <label>PON Name:</label>
        <input type="text" name="pon_no" class="form-control" required>
      </div>
      <button type="submit" name="add_pon" class="btn-submit">Add PON</button>
    </form>
  </div>

  <div class="card">
    <div class="table-header-flex">
        <h3>📋 PON List & User Stats</h3>
        
        <div>
            <label style="font-weight: bold;">Filter by OLT: </label>
            <select class="select-filter" onchange="location = this.value;">
                <option value="pon_manage.php">All OLTs</option>
                <?php 
                $olts_list->data_seek(0);
                while($olt = $olts_list->fetch_assoc()): ?>
                    <option value="pon_manage.php?olt_id=<?= $olt['olt_id'] ?>" <?= ($selected_olt_id == $olt['olt_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($olt['olt_name']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>OLT Name</th>
          <th>PON No</th>
          <th>Total Users</th>
          <th>Active Users</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php 
        $grand_total_active = 0; 
        if ($pon_result->num_rows > 0): ?>
          <?php while ($row = $pon_result->fetch_assoc()): 
            $grand_total_active += $row['active_users'];
          ?>
          <tr>
            <td><?= htmlspecialchars($row['olt_name']) ?></td>
            <td><?= htmlspecialchars($row['pon_no']) ?></td>
            <td><span class="user-count"><?= $row['total_users'] ?> Users</span></td>
            <td><span class="active-count"><?= $row['active_users'] ?> Active</span></td>
            <td>
               <a class="btn-view" href="pon_view.php?id=<?= $row['pon_id']; ?>">View Users</a>
            </td>
          </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="5" style="text-align:center;">No PON found.</td></tr>
        <?php endif; ?>
      </tbody>
      
      <tfoot>
        <tr>
          <td colspan="3" style="text-align: right;">Pon Active Users এর যোগফল:</td>
          <td>
            <span class="active-count" style="background-color: #27ae60; color: white;">
                <?= $grand_total_active ?> Active
            </span>
          </td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

</body>
</html>