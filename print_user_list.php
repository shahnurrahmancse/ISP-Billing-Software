<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "testdb");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$availableColumns = [
    'username' => ['label' => 'Username', 'sql' => 'u.username'],
    'fullname' => ['label' => 'Full Name', 'sql' => 'u.fullname'],
    'location' => ['label' => 'Location', 'sql' => 'u.location'],
    'phone_number' => ['label' => 'Phone', 'sql' => 'u.phone_number'],
    'olt_name' => ['label' => 'OLT', 'sql' => 'o.olt_name'],
    'pon_no' => ['label' => 'PON', 'sql' => 'p.pon_no'],
    'comments' => ['label' => 'Comments', 'sql' => 'NULL'],
];

$selectedColumns = $_GET['columns'] ?? ['username', 'fullname', 'location', 'phone_number', 'olt_name', 'pon_no'];
$selectedColumns = array_values(array_filter($selectedColumns, function ($column) use ($availableColumns) {
    return isset($availableColumns[$column]);
}));

if (empty($selectedColumns)) {
    $selectedColumns = ['username', 'fullname'];
}

$searchTerm = trim($_GET['search'] ?? '');
$filterLocation = trim($_GET['location'] ?? '');
$filterOlt = trim($_GET['olt_id'] ?? '');
$filterPon = trim($_GET['pon_id'] ?? '');

$searchSQL = " WHERE 1=1 ";

if ($searchTerm !== '') {
    $search = '%' . $conn->real_escape_string($searchTerm) . '%';
    $searchSQL .= " AND (u.username LIKE '$search' OR u.fullname LIKE '$search' OR u.phone_number LIKE '$search' OR u.location LIKE '$search' OR u.address LIKE '$search')";
}

if ($filterLocation !== '') {
    $safeLocation = $conn->real_escape_string($filterLocation);
    $searchSQL .= " AND u.location = '$safeLocation'";
}

if ($filterOlt !== '') {
    $safeOlt = $conn->real_escape_string($filterOlt);
    $searchSQL .= " AND u.olt_id = '$safeOlt'";
}

if ($filterPon !== '') {
    $safePon = $conn->real_escape_string($filterPon);
    $searchSQL .= " AND u.pon_id = '$safePon'";
}

$selectFields = ["u.userid"];
foreach ($selectedColumns as $column) {
    $selectFields[] = $availableColumns[$column]['sql'] . " AS `$column`";
}

$sql = "SELECT " . implode(', ', $selectFields) . "
        FROM users u
        LEFT JOIN olt_table o ON u.olt_id = o.olt_id
        LEFT JOIN pon_no p ON u.pon_id = p.pon_id
        $searchSQL
        ORDER BY u.username ASC";

$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Print User List</title>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<style>
body { font-family: Arial, sans-serif; margin: 0; padding: 25px; background: #f4f6f9; color: #222; }
.page { max-width: 1100px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 10px; box-shadow: 0 4px 18px rgba(0,0,0,0.08); }
.toolbar { margin-bottom: 18px; text-align: center; }
.toolbar button { padding: 10px 16px; border: none; border-radius: 6px; background: #2c3e50; color: #fff; cursor: pointer; margin: 0 6px; }
.toolbar button:hover { background: #1f2d3a; }
h1, p { text-align: center; margin: 0; }
p.meta { margin-top: 8px; margin-bottom: 20px; color: #555; }
table { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 14px; }
th, td { border: 1px solid #cfd8dc; padding: 10px; text-align: left; }
th { background: #2c3e50; color: #fff; }
tr:nth-child(even) { background: #f8fafc; }
.empty { text-align: center; font-weight: bold; color: #c0392b; margin-top: 30px; }
@media print {
    body { padding: 0; background: #fff; }
    .page { box-shadow: none; border-radius: 0; max-width: 100%; padding: 10px; }
    .toolbar { display: none; }
}
</style>
</head>
<body>
<div class="page">
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print / Save PDF</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    <h1>SR Communication</h1>
    <p class="meta" style="margin-top: 6px; margin-bottom: 6px; font-weight: bold; color: #2c3e50;">User List</p>
    <p class="meta">Generated on <?= date('d M Y, h:i A') ?></p>

    <?php if ($result && $result->num_rows > 0): ?>
        <table>
            <tr>
                <th>SL</th>
                <?php foreach ($selectedColumns as $column): ?>
                    <th><?= htmlspecialchars($availableColumns[$column]['label']) ?></th>
                <?php endforeach; ?>
            </tr>
            <?php $serial = 1; ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= $serial++ ?></td>
                    <?php foreach ($selectedColumns as $column): ?>
                        <td><?= $column === 'comments' ? '' : htmlspecialchars($row[$column] ?? 'N/A') ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php else: ?>
        <div class="empty">No users found for the selected filter.</div>
    <?php endif; ?>
</div>

<script>
window.onload = function () {
    window.print();
};
</script>
</body>
</html>
