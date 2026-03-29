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

if (!isset($_GET['id']) || empty($_GET['id'])) {
    die("Error: PON ID পাওয়া যায়নি।");
}

$pon_id = (int)$_GET['id'];

/* ---- Status Update Logic ---- */
if (isset($_POST['update_status'])) {
    $u_id = (int)$_POST['user_id'];
    $u_status = $conn->real_escape_string($_POST['new_status']);
    $conn->query("UPDATE users SET status = '$u_status' WHERE userid = $u_id");
    $success = "Status updated successfully!";
}

/* ---- Fetch PON & OLT Info ---- */
$pon_sql = "SELECT p.*, o.olt_name FROM pon_no p JOIN olt_table o ON p.olt_id = o.olt_id WHERE p.pon_id = $pon_id";
$pon_result = $conn->query($pon_sql);
$pon_info = $pon_result->fetch_assoc();

/* ---- Fetch Users with Status ---- */
$user_sql = "SELECT userid, username, fullname, phone_number, status, package_name FROM users WHERE pon_id = $pon_id ORDER BY username ASC";
$users = $conn->query($user_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<title>PON View - Status Management</title>
<style>
    body { font-family: 'Segoe UI', sans-serif; background-color: #f4f7f6; margin: 0; }
    .navbar { background-color: #2c3e50; color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; }
    .container { padding: 20px; max-width: 1200px; margin: auto; }
    .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
    table { width: 100%; border-collapse: collapse; margin-top: 15px; }
    th, td { padding: 12px; border: 1px solid #ddd; text-align: left; }
    th { background-color: #f8f9fa; }
    
    /* Status Styling */
    .status-active { color: #fff; background: #28a745; padding: 3px 8px; border-radius: 4px; font-size: 12px; }
    .status-inactive { color: #fff; background: #dc3545; padding: 3px 8px; border-radius: 4px; font-size: 12px; }
    
    .btn-edit-status { background: #ffc107; border: none; padding: 5px 10px; cursor: pointer; border-radius: 4px; font-size: 12px; font-weight: bold; }
    
    /* Simple Modal CSS */
    #statusModal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
    .modal-content { background: white; width: 300px; margin: 15% auto; padding: 20px; border-radius: 8px; text-align: center; }
</style>
</head>
<body>

<div id="statusModal">
    <div class="modal-content">
        <h3>Edit Status</h3>
        <form method="POST">
            <input type="hidden" name="user_id" id="modal_user_id">
            <select name="new_status" style="width: 100%; padding: 10px; margin-bottom: 15px;">
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
            <button type="submit" name="update_status" style="background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer;">Update</button>
            <button type="button" onclick="closeModal()" style="background: #ccc; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer;">Cancel</button>
        </form>
    </div>
</div>

<div class="navbar">
    <div style="font-size: 20px; font-weight: bold;">User Status Management</div>
    <a href="pon_manage.php" style="color: white; text-decoration: none;">← Back</a>
</div>

<div class="container">
    <div class="card">
        <h3>PON: <?= htmlspecialchars($pon_info['pon_no']) ?> (OLT: <?= htmlspecialchars($pon_info['olt_name']) ?>)</h3>
        
        <?php if(isset($success)) echo "<p style='color: green;'>$success</p>"; ?>

        <table>
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Full Name</th>
                    <th>Package</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($users->num_rows > 0): ?>
                    <?php while ($row = $users->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['username']) ?></td>
                        <td><?= htmlspecialchars($row['fullname']) ?></td>
                        <td><?= htmlspecialchars($row['package_name']) ?></td>
                        <td>
                            <span class="<?= ($row['status'] == 'Active') ? 'status-active' : 'status-inactive' ?>">
                                <?= htmlspecialchars($row['status'] ?: 'Inactive') ?>
                            </span>
                        </td>
                        <td>
                            <button class="btn-edit-status" onclick="openModal(<?= $row['userid'] ?>)">Edit Status</button>
                            <a href="user_view.php?id=<?= $row['userid'] ?>" style="margin-left:10px; font-size:12px; color: #007bff;">Profile</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5" style="text-align:center;">No users found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    function openModal(userId) {
        document.getElementById('modal_user_id').value = userId;
        document.getElementById('statusModal').style.display = 'block';
    }
    function closeModal() {
        document.getElementById('statusModal').style.display = 'none';
    }
    // Close modal if user clicks outside of it
    window.onclick = function(event) {
        if (event.target == document.getElementById('statusModal')) {
            closeModal();
        }
    }
</script>

</body>
</html>