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

$adminId = (int) $_SESSION['admin_id'];
$adminName = (string) ($_SESSION['admin_name'] ?? 'Admin');
$adminCategoryLabel = '';

$adminInfoStmt = $conn->prepare("SELECT admin_name, COALESCE(NULLIF(TRIM(admin_category), ''), 'No Category') AS admin_category FROM admins WHERE admin_id = ? LIMIT 1");
$adminInfoStmt->bind_param("i", $adminId);
$adminInfoStmt->execute();
$adminInfoResult = $adminInfoStmt->get_result();
if ($adminRow = $adminInfoResult->fetch_assoc()) {
    $adminName = $adminRow['admin_name'];
    $adminCategoryLabel = $adminRow['admin_category'];
}
$adminInfoStmt->close();

$conn->query("
    CREATE TABLE IF NOT EXISTS employee_salaries (
        salary_id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        salary_month CHAR(7) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        note VARCHAR(255) DEFAULT NULL,
        paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_employee_salary_month (admin_id, salary_month)
    )
");

$conn->query("
    CREATE TABLE IF NOT EXISTS employee_salary_settings (
        setting_id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        monthly_salary DECIMAL(10,2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_salary_setting_admin (admin_id)
    )
");

$conn->query("
    CREATE TABLE IF NOT EXISTS employee_salary_payments (
        payment_id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        salary_month CHAR(7) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        note VARCHAR(255) DEFAULT NULL,
        paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_salary_month (salary_month),
        KEY idx_salary_admin (admin_id)
    )
");

function respond_json($data): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data);
    exit();
}

function respond_text(string $text): void
{
    header('Content-Type: text/plain; charset=UTF-8');
    echo $text;
    exit();
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function input(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function get_category_id_column(mysqli $conn): ?string
{
    static $column = null;
    static $loaded = false;

    if ($loaded) {
        return $column;
    }

    $loaded = true;
    $result = $conn->query("SHOW COLUMNS FROM categories");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (in_array($row['Field'], ['id', 'category_id'], true)) {
                $column = $row['Field'];
                break;
            }
        }
    }

    return $column;
}

function ensure_table_column(mysqli $conn, string $table, string $column, string $definition): void
{
    $tableEscaped = $conn->real_escape_string($table);
    $columnEscaped = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$tableEscaped}` LIKE '{$columnEscaped}'");

    if ($result && $result->num_rows === 0) {
        $conn->query("ALTER TABLE `{$tableEscaped}` ADD COLUMN `{$column}` {$definition}");
    }
}

function save_salary_document(array $file, int $adminId, string $salaryMonth): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Failed to upload salary document');
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];

    if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
        throw new RuntimeException('Salary document must be JPG, PNG, PDF, DOC, or DOCX');
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'salary_documents';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Unable to create salary document folder');
    }

    $safeMonth = str_replace('-', '_', $salaryMonth);
    $fileName = 'salary_' . $adminId . '_' . $safeMonth . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $fullPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        throw new RuntimeException('Failed to save salary document');
    }

    return 'uploads/salary_documents/' . $fileName;
}

function remove_salary_document(?string $documentPath): void
{
    if (!$documentPath) {
        return;
    }

    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $documentPath);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

ensure_table_column($conn, 'employee_salary_payments', 'document_path', "VARCHAR(255) DEFAULT NULL AFTER `note`");
ensure_table_column($conn, 'employee_salary_payments', 'payment_source', "VARCHAR(100) DEFAULT 'Hand Cash' AFTER `document_path`");
ensure_table_column($conn, 'employee_salary_payments', 'payment_type', "VARCHAR(20) DEFAULT 'salary' AFTER `payment_source`");

/* =========================
   CATEGORIES HANDLING
========================= */

if (isset($_GET['fetch_categories'])) {
    $categoryIdColumn = get_category_id_column($conn);
    $selectId = $categoryIdColumn ? $categoryIdColumn . " AS category_row_id, " : "";
    $cats = $conn->query("SELECT {$selectId}category_name FROM categories ORDER BY category_name ASC");
    $arr = [];

    while ($cats && ($row = $cats->fetch_assoc())) {
        $arr[] = [
            'id' => isset($row['category_row_id']) ? (string) $row['category_row_id'] : '',
            'category_name' => $row['category_name'],
        ];
    }

    respond_json($arr);
}

if (isset($_POST['add_category'])) {
    $catName = input('category_name');

    if ($catName === '') {
        respond_text('error: category required');
    }

    $stmt = $conn->prepare("INSERT IGNORE INTO categories (category_name) VALUES (?)");
    $stmt->bind_param("s", $catName);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected > 0) {
        respond_text('success');
    }

    respond_text('error: category already exists');
}

if (isset($_POST['edit_category'])) {
    $categoryIdColumn = get_category_id_column($conn);
    $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $oldCategory = input('old_category');
    $newCategory = input('new_category');

    if (($oldCategory === '' && !$categoryId) || $newCategory === '') {
        respond_text('error: category required');
    }

    $conn->begin_transaction();

    try {
        if ($categoryIdColumn && $categoryId) {
            $stmt = $conn->prepare("SELECT category_name FROM categories WHERE {$categoryIdColumn} = ? LIMIT 1");
            $stmt->bind_param("i", $categoryId);
            $stmt->execute();
            $result = $stmt->get_result();
            $categoryRow = $result->fetch_assoc();
            $stmt->close();

            if (!$categoryRow) {
                throw new RuntimeException('Category not found');
            }

            $oldCategory = $categoryRow['category_name'];

            $stmt = $conn->prepare("UPDATE categories SET category_name=? WHERE {$categoryIdColumn}=?");
            $stmt->bind_param("si", $newCategory, $categoryId);
            $stmt->execute();
            $updatedCategories = $stmt->affected_rows;
            $stmt->close();
        } else {
            $stmt = $conn->prepare("UPDATE categories SET category_name=? WHERE category_name=?");
            $stmt->bind_param("ss", $newCategory, $oldCategory);
            $stmt->execute();
            $updatedCategories = $stmt->affected_rows;
            $stmt->close();
        }

        if ($updatedCategories < 1 && strcasecmp($oldCategory, $newCategory) !== 0) {
            throw new RuntimeException('Category update failed');
        }

        $stmt = $conn->prepare("UPDATE admins SET admin_category=? WHERE admin_category=?");
        $stmt->bind_param("ss", $newCategory, $oldCategory);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        respond_text('success');
    } catch (Throwable $e) {
        $conn->rollback();
        respond_text('error: failed to edit category');
    }
}

if (isset($_POST['delete_category'])) {
    $categoryIdColumn = get_category_id_column($conn);
    $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $categoryName = input('category_name');

    if ($categoryName === '' && !$categoryId) {
        respond_text('error: category required');
    }

    $conn->begin_transaction();

    try {
        if ($categoryIdColumn && $categoryId) {
            $stmt = $conn->prepare("SELECT category_name FROM categories WHERE {$categoryIdColumn} = ? LIMIT 1");
            $stmt->bind_param("i", $categoryId);
            $stmt->execute();
            $result = $stmt->get_result();
            $categoryRow = $result->fetch_assoc();
            $stmt->close();

            if (!$categoryRow) {
                throw new RuntimeException('Category not found');
            }

            $categoryName = $categoryRow['category_name'];

            $stmt = $conn->prepare("DELETE FROM categories WHERE {$categoryIdColumn} = ?");
            $stmt->bind_param("i", $categoryId);
            $stmt->execute();
            $deletedRows = $stmt->affected_rows;
            $stmt->close();
        } else {
            $stmt = $conn->prepare("DELETE FROM categories WHERE category_name = ?");
            $stmt->bind_param("s", $categoryName);
            $stmt->execute();
            $deletedRows = $stmt->affected_rows;
            $stmt->close();
        }

        if ($deletedRows < 1) {
            throw new RuntimeException('Category delete failed');
        }

        $blankCategory = '';
        $stmt = $conn->prepare("UPDATE admins SET admin_category = ? WHERE admin_category = ?");
        $stmt->bind_param("ss", $blankCategory, $categoryName);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        respond_text('success');
    } catch (Throwable $e) {
        $conn->rollback();
        respond_text('error: failed to delete category');
    }
}

/* =========================
   SALARY HANDLING
========================= */

if (isset($_GET['fetch_salary_employees'])) {
    $salaryMonth = trim((string) ($_GET['salary_month'] ?? date('Y-m')));

    if (!preg_match('/^\d{4}-\d{2}$/', $salaryMonth)) {
        $salaryMonth = date('Y-m');
    }

    $salaryEmployees = [];
    $stmt = $conn->prepare("
        SELECT
            a.admin_id,
            a.admin_name,
            COALESCE(NULLIF(TRIM(a.admin_category), ''), 'No Category') AS admin_category,
            COALESCE(ss.monthly_salary, 0) AS monthly_salary,
            COALESCE(SUM(CASE WHEN sp.payment_type = 'advance' THEN sp.amount ELSE 0 END), 0) AS advance_paid,
            COALESCE(SUM(CASE WHEN sp.payment_type = 'salary' OR sp.payment_type IS NULL OR sp.payment_type = '' THEN sp.amount ELSE 0 END), 0) AS paid_amount
        FROM admins a
        LEFT JOIN employee_salary_settings ss ON ss.admin_id = a.admin_id
        LEFT JOIN employee_salary_payments sp ON sp.admin_id = a.admin_id AND sp.salary_month = ?
        GROUP BY a.admin_id, a.admin_name, a.admin_category, ss.monthly_salary
        ORDER BY a.admin_name ASC
    ");
    $stmt->bind_param("s", $salaryMonth);
    $stmt->execute();
    $salaryResult = $stmt->get_result();

    while ($salaryResult && ($row = $salaryResult->fetch_assoc())) {
        $monthlySalary = (float) $row['monthly_salary'];
        $paidAmount = (float) $row['paid_amount'];
        $advancePaid = (float) $row['advance_paid'];
        $salaryEmployees[] = $row;
        $salaryEmployees[count($salaryEmployees) - 1]['monthly_salary'] = number_format($monthlySalary, 2, '.', '');
        $salaryEmployees[count($salaryEmployees) - 1]['paid_amount'] = number_format($paidAmount, 2, '.', '');
        $salaryEmployees[count($salaryEmployees) - 1]['advance_paid'] = number_format($advancePaid, 2, '.', '');
        $salaryEmployees[count($salaryEmployees) - 1]['total_received'] = number_format($paidAmount + $advancePaid, 2, '.', '');
        $salaryEmployees[count($salaryEmployees) - 1]['due_amount'] = number_format(max($monthlySalary - $paidAmount, 0), 2, '.', '');
        $salaryEmployees[count($salaryEmployees) - 1]['overpaid_amount'] = number_format(max($paidAmount - $monthlySalary, 0), 2, '.', '');
    }

    $stmt->close();
    respond_json($salaryEmployees);
}

if (isset($_GET['fetch_salary_history'])) {
    $salaryMonth = trim((string) ($_GET['salary_month'] ?? date('Y-m')));
    $adminId = filter_input(INPUT_GET, 'admin_id', FILTER_VALIDATE_INT);

    if (!$adminId || !preg_match('/^\d{4}-\d{2}$/', $salaryMonth)) {
        respond_json(['error' => 'invalid salary history request']);
    }

    $history = [];
    $stmt = $conn->prepare("
        SELECT payment_id, amount, note, paid_at, document_path, payment_source, payment_type
        FROM employee_salary_payments
        WHERE admin_id = ? AND salary_month = ?
        ORDER BY paid_at ASC, payment_id ASC
    ");
    $stmt->bind_param("is", $adminId, $salaryMonth);
    $stmt->execute();
    $historyResult = $stmt->get_result();

    while ($historyResult && ($row = $historyResult->fetch_assoc())) {
        $history[] = [
            'payment_id' => (int) $row['payment_id'],
            'amount' => number_format((float) $row['amount'], 2, '.', ''),
            'note' => (string) ($row['note'] ?? ''),
            'paid_at' => (string) $row['paid_at'],
            'document_path' => (string) ($row['document_path'] ?? ''),
            'payment_source' => (string) ($row['payment_source'] ?? 'Hand Cash'),
            'payment_type' => (string) ($row['payment_type'] ?? 'salary'),
        ];
    }

    $stmt->close();
    respond_json($history);
}

if (isset($_GET['fetch_single_salary_view'])) {
    $salaryMonth = trim((string) ($_GET['salary_month'] ?? date('Y-m')));
    $viewAdminId = filter_input(INPUT_GET, 'admin_id', FILTER_VALIDATE_INT);

    if (!$viewAdminId || !preg_match('/^\d{4}-\d{2}$/', $salaryMonth)) {
        respond_json(['error' => 'invalid salary view request']);
    }

    $stmt = $conn->prepare("
        SELECT
            a.admin_id,
            a.admin_name,
            COALESCE(NULLIF(TRIM(a.admin_category), ''), 'No Category') AS admin_category,
            COALESCE(ss.monthly_salary, 0) AS monthly_salary,
            COALESCE(SUM(CASE WHEN sp.payment_type = 'advance' THEN sp.amount ELSE 0 END), 0) AS advance_paid,
            COALESCE(SUM(CASE WHEN sp.payment_type = 'salary' OR sp.payment_type IS NULL OR sp.payment_type = '' THEN sp.amount ELSE 0 END), 0) AS salary_paid
        FROM admins a
        LEFT JOIN employee_salary_settings ss ON ss.admin_id = a.admin_id
        LEFT JOIN employee_salary_payments sp ON sp.admin_id = a.admin_id AND sp.salary_month = ?
        WHERE a.admin_id = ?
        GROUP BY a.admin_id, a.admin_name, a.admin_category, ss.monthly_salary
        LIMIT 1
    ");
    $stmt->bind_param("si", $salaryMonth, $viewAdminId);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$summary) {
        respond_json(['error' => 'employee not found']);
    }

    $salaryPaid = (float) $summary['salary_paid'];
    $advancePaid = (float) $summary['advance_paid'];
    $monthlySalary = (float) $summary['monthly_salary'];

    $history = [];
    $stmt = $conn->prepare("
        SELECT payment_id, amount, note, paid_at, document_path, payment_source, payment_type
        FROM employee_salary_payments
        WHERE admin_id = ? AND salary_month = ?
        ORDER BY paid_at ASC, payment_id ASC
    ");
    $stmt->bind_param("is", $viewAdminId, $salaryMonth);
    $stmt->execute();
    $historyResult = $stmt->get_result();

    while ($historyResult && ($row = $historyResult->fetch_assoc())) {
        $history[] = [
            'payment_id' => (int) $row['payment_id'],
            'amount' => number_format((float) $row['amount'], 2, '.', ''),
            'note' => (string) ($row['note'] ?? ''),
            'paid_at' => (string) $row['paid_at'],
            'document_path' => (string) ($row['document_path'] ?? ''),
            'payment_source' => (string) ($row['payment_source'] ?? 'Hand Cash'),
            'payment_type' => (string) ($row['payment_type'] ?? 'salary'),
        ];
    }
    $stmt->close();

    respond_json([
        'summary' => [
            'admin_id' => (int) $summary['admin_id'],
            'admin_name' => $summary['admin_name'],
            'admin_category' => $summary['admin_category'],
            'monthly_salary' => number_format($monthlySalary, 2, '.', ''),
            'salary_paid' => number_format($salaryPaid, 2, '.', ''),
            'advance_paid' => number_format($advancePaid, 2, '.', ''),
            'total_received' => number_format($salaryPaid + $advancePaid, 2, '.', ''),
            'due_amount' => number_format(max($monthlySalary - $salaryPaid, 0), 2, '.', ''),
            'overpaid_amount' => number_format(max($salaryPaid - $monthlySalary, 0), 2, '.', ''),
        ],
        'history' => $history,
    ]);
}

if (isset($_GET['get_salary_payment'])) {
    $paymentId = filter_input(INPUT_GET, 'payment_id', FILTER_VALIDATE_INT);

    if (!$paymentId) {
        respond_json(['error' => 'invalid payment id']);
    }

    $stmt = $conn->prepare("
        SELECT payment_id, admin_id, salary_month, amount, note, paid_at, document_path, payment_source, payment_type
        FROM employee_salary_payments
        WHERE payment_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $paymentId);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) {
        respond_json(['error' => 'payment not found']);
    }

    respond_json($payment);
}

if (isset($_GET['salary_statement'])) {
    $salaryMonth = trim((string) ($_GET['salary_month'] ?? date('Y-m')));
    $statementAdminId = filter_input(INPUT_GET, 'admin_id', FILTER_VALIDATE_INT);

    if (!$statementAdminId || !preg_match('/^\d{4}-\d{2}$/', $salaryMonth)) {
        die('Invalid salary statement request.');
    }

    $statementAdminStmt = $conn->prepare("
        SELECT
            a.admin_name,
            a.phone,
            a.email,
            COALESCE(NULLIF(TRIM(a.admin_category), ''), 'No Category') AS admin_category,
            COALESCE(ss.monthly_salary, 0) AS monthly_salary
        FROM admins a
        LEFT JOIN employee_salary_settings ss ON ss.admin_id = a.admin_id
        WHERE a.admin_id = ?
        LIMIT 1
    ");
    $statementAdminStmt->bind_param("i", $statementAdminId);
    $statementAdminStmt->execute();
    $statementAdmin = $statementAdminStmt->get_result()->fetch_assoc();
    $statementAdminStmt->close();

    if (!$statementAdmin) {
        die('Employee not found.');
    }

    $statementRows = [];
    $statementStmt = $conn->prepare("
        SELECT amount, note, paid_at, document_path, payment_source, payment_type
        FROM employee_salary_payments
        WHERE admin_id = ? AND salary_month = ?
        ORDER BY paid_at ASC, payment_id ASC
    ");
    $statementStmt->bind_param("is", $statementAdminId, $salaryMonth);
    $statementStmt->execute();
    $statementResult = $statementStmt->get_result();

    $salaryTotal = 0.0;
    $advanceTotal = 0.0;
    while ($row = $statementResult->fetch_assoc()) {
        $statementRows[] = $row;
        if (($row['payment_type'] ?? 'salary') === 'advance') {
            $advanceTotal += (float) $row['amount'];
        } else {
            $salaryTotal += (float) $row['amount'];
        }
    }
    $statementStmt->close();

    $monthlySalary = (float) $statementAdmin['monthly_salary'];
    $salaryDue = max($monthlySalary - $salaryTotal, 0);
    $salaryOverpaid = max($salaryTotal - $monthlySalary, 0);
    $grandTotal = $salaryTotal + $advanceTotal;
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Statement - <?= h($statementAdmin['admin_name']) ?></title>
    <style>
    body { font-family: Arial, sans-serif; background: #eef2f7; margin: 0; padding: 24px; color: #111827; }
    .statement { max-width: 1100px; margin: 0 auto; background: #fff; border: 1px solid #d1d5db; border-radius: 18px; padding: 34px; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.12); }
    .print-bar { display: flex; gap: 10px; justify-content: flex-end; margin-bottom: 18px; }
    .print-btn { padding: 10px 14px; border: none; background: #2563eb; color: #fff; border-radius: 8px; cursor: pointer; font-weight: bold; }
    .print-btn.secondary { background: #475569; }
    .company-header { text-align: center; border-bottom: 3px solid #1e293b; padding-bottom: 18px; margin-bottom: 22px; }
    .company-header h1 { margin: 0; font-size: 34px; letter-spacing: 0.5px; color: #0f172a; }
    .company-header .company-sub { margin-top: 8px; font-size: 15px; color: #334155; line-height: 1.7; }
    .statement-title { text-align: center; margin: 20px 0 18px; }
    .statement-title h2 { margin: 0; font-size: 24px; color: #0f172a; }
    .statement-title .month-label { margin-top: 6px; font-size: 16px; color: #475569; font-weight: bold; }
    .meta-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 18px; margin-bottom: 22px; padding: 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; }
    .meta-item { font-size: 15px; }
    .meta-item strong { color: #0f172a; }
    .summary-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 24px; }
    .summary-card { border-radius: 14px; padding: 14px 16px; border: 1px solid #dbe4ee; background: #fff; }
    .summary-card .label { font-size: 11px; color: #475569; margin-bottom: 6px; font-weight: bold; text-transform: uppercase; white-space: nowrap; }
    .summary-card .value { font-size: 20px; font-weight: bold; color: #0f172a; white-space: nowrap; }
    .summary-card.salary { background: #eff6ff; }
    .summary-card.paid { background: #ecfdf5; }
    .summary-card.advance { background: #fffbeb; }
    .summary-card.total { background: #f5f3ff; }
    .summary-card.due { background: #fef2f2; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #cbd5e1; padding: 11px 12px; text-align: left; font-size: 14px; }
    th { background: #1e293b; color: #fff; font-size: 13px; text-transform: uppercase; letter-spacing: 0.4px; }
    tbody tr:nth-child(even) { background: #f8fafc; }
    .text-right { text-align: right; }
    .footer-note { margin-top: 56px; display: flex; justify-content: space-between; gap: 20px; align-items: end; min-height: 140px; }
    .footer-note .prepared { font-size: 14px; color: #475569; }
    .signature-box { min-width: 220px; text-align: center; }
    .signature-line { border-top: 1px solid #334155; margin-top: 72px; padding-top: 8px; font-size: 14px; color: #334155; }
    @media print {
        .print-bar { display: none; }
        body { background: #fff; padding: 0; }
        .statement { box-shadow: none; border-radius: 0; border: none; padding: 18px; }
    }
    </style>
    </head>
    <body>
    <div class="statement">
        <div class="print-bar">
            <button class="print-btn secondary" type="button" onclick="window.close()">Close</button>
            <button class="print-btn" type="button" onclick="window.print()">Print / Save PDF</button>
        </div>

        <div class="company-header">
            <h1>SR Communication</h1>
            <div class="company-sub">
                Bagatipara, Natore.<br>
                Email: srcommunicationbdsr@gmail.com
            </div>
        </div>

        <div class="statement-title">
            <h2>Employee Salary Statement</h2>
            <div class="month-label">Month: <?= h(date('F-Y', strtotime($salaryMonth . '-01'))) ?></div>
        </div>

        <div class="meta-grid">
            <div class="meta-item"><strong>Employe Name:</strong> <?= h($statementAdmin['admin_name']) ?></div>
            <div class="meta-item"><strong>Category:</strong> <?= h($statementAdmin['admin_category']) ?></div>
            <div class="meta-item"><strong>Phone:</strong> <?= h($statementAdmin['phone']) ?></div>
            <div class="meta-item"><strong>Email:</strong> <?= h($statementAdmin['email']) ?></div>
        </div>

        <div class="summary-grid">
            <div class="summary-card paid">
                <div class="label">Salary Taken</div>
                <div class="value"><?= number_format($salaryTotal, 2) ?> TK</div>
            </div>
            <div class="summary-card advance">
                <div class="label">Advance Taken</div>
                <div class="value"><?= number_format($advanceTotal, 2) ?> TK</div>
            </div>
            <div class="summary-card total">
                <div class="label">Total Received</div>
                <div class="value"><?= number_format($grandTotal, 2) ?> TK</div>
            </div>
            <div class="summary-card due">
                <div class="label"><?= $salaryOverpaid > 0 ? 'Overpaid' : 'Salary Due' ?></div>
                <div class="value"><?= number_format($salaryOverpaid > 0 ? $salaryOverpaid : $salaryDue, 2) ?> TK</div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Source</th>
                    <th>Note</th>
                    <th class="text-right">Amount (TK)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($statementRows) === 0): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;">No salary records found for this month.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($statementRows as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= h(date('Y-m-d', strtotime((string) $row['paid_at']))) ?></td>
                            <td><?= h(ucfirst((string) ($row['payment_type'] ?? 'salary'))) ?></td>
                            <td><?= h($row['payment_source'] ?? 'Hand Cash') ?></td>
                            <td><?= h($row['note']) ?></td>
                            <td class="text-right"><?= number_format((float) $row['amount'], 2) ?> TK</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="footer-note">
            <div class="prepared">
                Prepared By: <?= h($adminName) ?><br>
                Generated At: <?= h(date('Y-m-d H:i:s')) ?>
            </div>
            <div class="signature-box">
                <div class="signature-line">Authorized Signature</div>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit();
}

if (isset($_POST['edit_salary_payment'])) {
    $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
    $paymentAmount = trim((string) ($_POST['amount'] ?? ''));
    $paymentNote = input('note');
    $paymentSource = input('payment_source');
    $paymentType = input('payment_type');
    $paidAtDate = trim((string) ($_POST['paid_at_date'] ?? ''));

    if (!$paymentId) {
        respond_text('error: invalid payment id');
    }

    if ($paymentAmount === '' || !is_numeric($paymentAmount) || (float) $paymentAmount < 0) {
        respond_text('error: valid amount required');
    }

    if (!in_array($paymentType, ['salary', 'advance'], true)) {
        respond_text('error: invalid payment type');
    }

    if ($paymentSource === '') {
        $paymentSource = 'Hand Cash';
    }

    if ($paidAtDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidAtDate)) {
        respond_text('error: valid payment date required');
    }

    $stmt = $conn->prepare("
        SELECT admin_id, salary_month, document_path
        FROM employee_salary_payments
        WHERE payment_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $paymentId);
    $stmt->execute();
    $existingPayment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existingPayment) {
        respond_text('error: payment not found');
    }

    $newDocumentPath = $existingPayment['document_path'];
    if (isset($_FILES['edit_salary_document'])) {
        $fileError = $_FILES['edit_salary_document']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($fileError !== UPLOAD_ERR_NO_FILE) {
            $newDocumentPath = save_salary_document($_FILES['edit_salary_document'], (int) $existingPayment['admin_id'], (string) $existingPayment['salary_month']);
            if (!empty($existingPayment['document_path'])) {
                remove_salary_document($existingPayment['document_path']);
            }
        }
    }

    $formattedAmount = (float) number_format((float) $paymentAmount, 2, '.', '');
    $paidAtDateTime = $paidAtDate . ' 00:00:00';

    $stmt = $conn->prepare("
        UPDATE employee_salary_payments
        SET amount = ?, note = ?, document_path = ?, payment_source = ?, payment_type = ?, paid_at = ?
        WHERE payment_id = ?
    ");
    $stmt->bind_param("dsssssi", $formattedAmount, $paymentNote, $newDocumentPath, $paymentSource, $paymentType, $paidAtDateTime, $paymentId);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        respond_text('success');
    }

    respond_text('error: failed to update payment');
}

if (isset($_POST['delete_salary_payment'])) {
    $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);

    if (!$paymentId) {
        respond_text('error: invalid payment id');
    }

    $stmt = $conn->prepare("
        SELECT document_path
        FROM employee_salary_payments
        WHERE payment_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $paymentId);
    $stmt->execute();
    $existingPayment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existingPayment) {
        respond_text('error: payment not found');
    }

    $stmt = $conn->prepare("DELETE FROM employee_salary_payments WHERE payment_id = ?");
    $stmt->bind_param("i", $paymentId);
    $ok = $stmt->execute();
    $deletedRows = $stmt->affected_rows;
    $stmt->close();

    if ($ok && $deletedRows > 0) {
        if (!empty($existingPayment['document_path'])) {
            remove_salary_document($existingPayment['document_path']);
        }
        respond_text('success');
    }

    respond_text('error: failed to delete payment');
}

if (isset($_POST['pay_all_salaries'])) {
    $salaryMonth = trim((string) ($_POST['salary_month'] ?? ''));
    $salaryNote = input('salary_note');
    $salaryPaymentDate = trim((string) ($_POST['salary_payment_date'] ?? date('Y-m-d')));
    $salaryBases = $_POST['monthly_salary'] ?? [];
    $salaryAmounts = $_POST['salary_amount'] ?? [];
    $salarySources = $_POST['payment_source'] ?? [];
    $salaryTypes = $_POST['payment_type'] ?? [];

    if (!preg_match('/^\d{4}-\d{2}$/', $salaryMonth)) {
        respond_text('error: valid salary month required');
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $salaryPaymentDate)) {
        respond_text('error: valid payment date required');
    }

    if (!is_array($salaryAmounts) || !is_array($salaryBases)) {
        respond_text('error: no salary data found');
    }

    $conn->begin_transaction();

    try {
        $didWork = false;
        $checkStmt = $conn->prepare("SELECT admin_id FROM admins WHERE admin_id = ? LIMIT 1");
        $settingStmt = $conn->prepare("
            INSERT INTO employee_salary_settings (admin_id, monthly_salary)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE monthly_salary = VALUES(monthly_salary)
        ");
        $paymentStmt = $conn->prepare("
            INSERT INTO employee_salary_payments (admin_id, salary_month, amount, note, document_path, payment_source, payment_type, paid_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($salaryBases as $adminId => $baseAmount) {
            $adminId = (int) $adminId;
            $baseAmount = trim((string) $baseAmount);
            $amount = trim((string) ($salaryAmounts[$adminId] ?? ''));
            $paymentSource = trim((string) ($salarySources[$adminId] ?? 'Hand Cash'));
            $paymentType = trim((string) ($salaryTypes[$adminId] ?? 'salary'));

            if ($adminId < 1) {
                continue;
            }

            $checkStmt->bind_param("i", $adminId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();

            if ($checkResult->num_rows === 0) {
                throw new RuntimeException('Invalid employee selected');
            }

            if ($baseAmount !== '') {
                if (!is_numeric($baseAmount) || (float) $baseAmount < 0) {
                    throw new RuntimeException('Please enter valid monthly salary amounts');
                }

                $monthlySalaryValue = (float) number_format((float) $baseAmount, 2, '.', '');
                $settingStmt->bind_param("id", $adminId, $monthlySalaryValue);
                $settingStmt->execute();
                $didWork = true;
            }

            if ($amount === '') {
                continue;
            }

            if (!is_numeric($amount) || (float) $amount < 0) {
                throw new RuntimeException('Please enter valid pay now amounts');
            }

            if (!in_array($paymentType, ['salary', 'advance'], true)) {
                throw new RuntimeException('Invalid payment type selected');
            }

            if ($paymentSource === '') {
                $paymentSource = 'Hand Cash';
            }

            if ((float) $amount > 0) {
                $paymentAmount = (float) number_format((float) $amount, 2, '.', '');
                $documentPath = null;
                if (isset($_FILES['salary_document']['name'][$adminId])) {
                    $fileInfo = [
                        'name' => $_FILES['salary_document']['name'][$adminId] ?? '',
                        'type' => $_FILES['salary_document']['type'][$adminId] ?? '',
                        'tmp_name' => $_FILES['salary_document']['tmp_name'][$adminId] ?? '',
                        'error' => $_FILES['salary_document']['error'][$adminId] ?? UPLOAD_ERR_NO_FILE,
                        'size' => $_FILES['salary_document']['size'][$adminId] ?? 0,
                    ];
                    $documentPath = save_salary_document($fileInfo, $adminId, $salaryMonth);
                }

                $paymentDateTime = $salaryPaymentDate . ' 00:00:00';
                $paymentStmt->bind_param("isdsssss", $adminId, $salaryMonth, $paymentAmount, $salaryNote, $documentPath, $paymentSource, $paymentType, $paymentDateTime);
                $paymentStmt->execute();
                $didWork = true;
            }
        }

        if (!$didWork) {
            throw new RuntimeException('Please enter monthly salary or pay now amount');
        }

        $checkStmt->close();
        $settingStmt->close();
        $paymentStmt->close();
        $conn->commit();
        respond_text('success');
    } catch (Throwable $e) {
        if (isset($checkStmt) && $checkStmt instanceof mysqli_stmt) {
            $checkStmt->close();
        }
        if (isset($settingStmt) && $settingStmt instanceof mysqli_stmt) {
            $settingStmt->close();
        }
        if (isset($paymentStmt) && $paymentStmt instanceof mysqli_stmt) {
            $paymentStmt->close();
        }

        $conn->rollback();
        respond_text('error: ' . $e->getMessage());
    }
}

/* =========================
   EMPLOYEE HANDLING
========================= */

function employee_exists(mysqli $conn, string $email, string $username, ?int $excludeId = null): bool
{
    if ($excludeId !== null) {
        $stmt = $conn->prepare("SELECT admin_id FROM admins WHERE (email = ? OR admin_username = ?) AND admin_id != ? LIMIT 1");
        $stmt->bind_param("ssi", $email, $username, $excludeId);
    } else {
        $stmt = $conn->prepare("SELECT admin_id FROM admins WHERE email = ? OR admin_username = ? LIMIT 1");
        $stmt->bind_param("ss", $email, $username);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();

    return $exists;
}

if (isset($_POST['add_employee'])) {
    $adminName = input('admin_name');
    $email = input('email');
    $phone = input('phone');
    $address = input('address');
    $adminCategory = input('admin_category');
    $adminUsername = input('admin_username');
    $plainPassword = (string) ($_POST['admin_password'] ?? '');

    if ($adminName === '' || $email === '' || $phone === '' || $address === '' || $adminCategory === '' || $adminUsername === '') {
        respond_text('error: all fields are required');
    }

    if (trim($plainPassword) === '') {
        respond_text('error: password required');
    }

    if (employee_exists($conn, $email, $adminUsername)) {
        respond_text('error: email or username already exists');
    }

    $adminPassword = password_hash($plainPassword, PASSWORD_DEFAULT);

    $stmt = $conn->prepare("INSERT INTO admins (admin_name, email, phone, address, admin_category, admin_username, admin_password, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("sssssss", $adminName, $email, $phone, $address, $adminCategory, $adminUsername, $adminPassword);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        respond_text('success');
    }

    respond_text('error: failed to add employee');
}

if (isset($_POST['edit_employee'])) {
    $id = filter_input(INPUT_POST, 'admin_id', FILTER_VALIDATE_INT);
    $adminName = input('admin_name');
    $email = input('email');
    $phone = input('phone');
    $address = input('address');
    $adminCategory = input('admin_category');
    $adminUsername = input('admin_username');
    $plainPassword = (string) ($_POST['admin_password'] ?? '');

    if (!$id) {
        respond_text('error: invalid employee id');
    }

    if ($adminName === '' || $email === '' || $phone === '' || $address === '' || $adminCategory === '' || $adminUsername === '') {
        respond_text('error: all fields are required');
    }

    if (employee_exists($conn, $email, $adminUsername, $id)) {
        respond_text('error: email or username already exists');
    }

    if (trim($plainPassword) !== '') {
        $adminPassword = password_hash($plainPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE admins SET admin_name=?, email=?, phone=?, address=?, admin_category=?, admin_username=?, admin_password=? WHERE admin_id=?");
        $stmt->bind_param("sssssssi", $adminName, $email, $phone, $address, $adminCategory, $adminUsername, $adminPassword, $id);
    } else {
        $stmt = $conn->prepare("UPDATE admins SET admin_name=?, email=?, phone=?, address=?, admin_category=?, admin_username=? WHERE admin_id=?");
        $stmt->bind_param("ssssssi", $adminName, $email, $phone, $address, $adminCategory, $adminUsername, $id);
    }

    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        respond_text('success');
    }

    respond_text('error: failed to update employee');
}

if (isset($_POST['delete_employee'])) {
    $id = filter_input(INPUT_POST, 'admin_id', FILTER_VALIDATE_INT);

    if (!$id) {
        respond_text('error: invalid employee id');
    }

    $stmt = $conn->prepare("DELETE FROM admins WHERE admin_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    $stmt->close();

    if ($deleted > 0) {
        respond_text('success');
    }

    respond_text('error: employee not found');
}

if (isset($_GET['get_id'])) {
    $id = filter_input(INPUT_GET, 'get_id', FILTER_VALIDATE_INT);

    if (!$id) {
        respond_json(['error' => 'invalid employee id']);
    }

    $stmt = $conn->prepare("SELECT * FROM admins WHERE admin_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employeeData = $result->fetch_assoc() ?: [];
    $stmt->close();

    respond_json($employeeData);
}

$search = trim((string) ($_GET['search'] ?? ''));
$order = (string) ($_GET['order'] ?? 'created_at');
$sort = strtoupper((string) ($_GET['sort'] ?? 'DESC'));

$allowedOrder = ['admin_id', 'admin_name', 'email', 'created_at'];
if (!in_array($order, $allowedOrder, true)) {
    $order = 'created_at';
}

if (!in_array($sort, ['ASC', 'DESC'], true)) {
    $sort = 'DESC';
}

$searchLike = '%' . $search . '%';
$stmt = $conn->prepare("SELECT *, TRIM(COALESCE(admin_category, '')) AS display_category FROM admins WHERE admin_name LIKE ? OR email LIKE ? OR admin_category LIKE ? ORDER BY {$order} {$sort}");
$stmt->bind_param("sss", $searchLike, $searchLike, $searchLike);
$stmt->execute();
$result = $stmt->get_result();

if (isset($_GET['ajax'])) {
    header('Content-Type: text/html; charset=UTF-8');

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            echo '<tr>
                <td>' . h($row['admin_id']) . '</td>
                <td>' . h($row['admin_name']) . '</td>
                <td>' . h($row['email']) . '</td>
                <td>' . h($row['phone']) . '</td>
                <td>' . h($row['address']) . '</td>
                <td><span class="badge bg-primary">' . h($row['display_category'] !== '' ? $row['display_category'] : 'No Category') . '</span></td>
                <td>' . h($row['admin_username']) . '</td>
                <td>' . h($row['created_at']) . '</td>
                <td>
                    <button class="btn btn-sm btn-info salary-view-btn" data-id="' . h($row['admin_id']) . '" data-name="' . h($row['admin_name']) . '">Salary</button>
                    <button class="btn btn-sm btn-warning edit-btn" data-id="' . h($row['admin_id']) . '">Edit</button>
                    <button class="btn btn-sm btn-danger delete-btn" data-id="' . h($row['admin_id']) . '">Delete</button>
                </td>
            </tr>';
        }
    } else {
        echo '<tr><td colspan="9" class="text-center">No Employees Found</td></tr>';
    }

    $stmt->close();
    exit();
}

$stmt->close();

$overviewStats = [
    'total_employees' => 0,
    'total_categories' => 0,
    'salary_entries_this_month' => 0,
];

$statsResult = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM admins) AS total_employees,
        (SELECT COUNT(*) FROM categories) AS total_categories,
        (SELECT COUNT(*) FROM employee_salary_payments WHERE salary_month = '" . $conn->real_escape_string(date('Y-m')) . "') AS salary_entries_this_month
");

if ($statsResult && ($statsRow = $statsResult->fetch_assoc())) {
    $overviewStats['total_employees'] = (int) ($statsRow['total_employees'] ?? 0);
    $overviewStats['total_categories'] = (int) ($statsRow['total_categories'] ?? 0);
    $overviewStats['salary_entries_this_month'] = (int) ($statsRow['salary_entries_this_month'] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<link rel="shortcut icon" href="logo.png" type="image/x-icon">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Employee Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<style>
:root {
    --bg: #eef4ff;
    --surface: rgba(255, 255, 255, 0.96);
    --surface-soft: #f7faff;
    --primary: #163b65;
    --primary-strong: #0e2b4a;
    --text: #172133;
    --muted: #64748b;
    --border: rgba(22, 59, 101, 0.10);
    --shadow: 0 20px 50px rgba(17, 37, 63, 0.12);
    --radius-lg: 24px;
    --radius-md: 18px;
}

body {
    font-family: 'Segoe UI', sans-serif;
    margin: 0;
    color: var(--text);
    background:
        radial-gradient(circle at top left, rgba(22, 59, 101, 0.18), transparent 26%),
        linear-gradient(180deg, #f7faff 0%, var(--bg) 100%);
}

.navbar {
    color: white;
    padding: 16px 28px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 150;
    background: linear-gradient(135deg, #0e2b4a, #163b65);
    box-shadow: 0 12px 30px rgba(14, 43, 74, 0.18);
}

.nav-left,
.nav-right {
    display: flex;
    align-items: center;
    gap: 16px;
}

.title {
    font-size: 22px;
    font-weight: 700;
    letter-spacing: 0.3px;
}

.drawer-btn,
.drawer-close {
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: 50%;
    color: #fff;
    background: rgba(255, 255, 255, 0.14);
    cursor: pointer;
    font-size: 20px;
    transition: transform 0.2s ease, background 0.2s ease;
}

.drawer-btn:hover,
.drawer-close:hover {
    transform: translateY(-1px);
    background: rgba(255, 255, 255, 0.22);
}

.app-drawer {
    position: fixed;
    inset: 0 auto 0 0;
    width: 0;
    overflow-x: hidden;
    background: linear-gradient(180deg, #102b49 0%, #1b4978 100%);
    box-shadow: 16px 0 40px rgba(16, 43, 73, 0.25);
    transition: width 0.25s ease;
    z-index: 200;
    padding-top: 74px;
}

.app-drawer a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px 24px;
    color: rgba(255, 255, 255, 0.92);
    text-decoration: none;
    font-size: 16px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    transition: background 0.2s ease, padding-left 0.2s ease;
}

.app-drawer a:hover,
.app-drawer a.active {
    background: rgba(255, 255, 255, 0.10);
    padding-left: 30px;
}

.drawer-close {
    position: absolute;
    top: 18px;
    right: 18px;
    font-size: 24px;
}

.drawer-icon {
    width: 26px;
    height: 26px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 26px;
    background: rgba(255, 255, 255, 0.12);
    font-size: 14px;
    font-weight: 700;
}

.drawer-label { flex: 1; }

.profile-chip {
    background: rgba(255, 255, 255, 0.12);
    border-radius: 999px;
    padding: 8px 12px;
    font-size: 14px;
    white-space: nowrap;
    font-weight: 600;
}

.page-shell {
    max-width: 1280px;
    margin: 0 auto;
    padding: 28px 20px 40px;
}

.hero {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.hero-card,
.stat-card,
.content-card {
    background: var(--surface);
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    border-radius: var(--radius-lg);
}

.hero-card {
    padding: 28px;
    color: #fff;
    background: linear-gradient(135deg, rgba(22,59,101,0.98), rgba(30,88,144,0.92));
}

.eyebrow {
    display: inline-block;
    background: rgba(255,255,255,0.14);
    padding: 7px 12px;
    border-radius: 999px;
    font-size: 13px;
    margin-bottom: 12px;
}

.hero-card h1 {
    margin: 0 0 10px;
    font-size: 30px;
}

.hero-card p {
    margin: 0;
    color: rgba(255,255,255,0.86);
    line-height: 1.7;
    max-width: 680px;
}

.hero-meta {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 18px;
}

.hero-pill {
    background: rgba(255,255,255,0.14);
    border-radius: 14px;
    padding: 10px 14px;
    min-width: 140px;
}

.hero-pill span {
    display: block;
    font-size: 12px;
    opacity: 0.76;
    margin-bottom: 3px;
}

.hero-pill strong { font-size: 15px; }

.stat-card {
    padding: 22px;
}

.stat-label {
    margin: 0 0 8px;
    color: var(--muted);
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.7px;
}

.stat-value {
    margin: 0;
    font-size: 32px;
    font-weight: 800;
}

.stat-note {
    margin-top: 10px;
    font-size: 13px;
    color: var(--muted);
    line-height: 1.5;
}

.content-card {
    padding: 24px;
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
    flex-wrap: wrap;
}

.panel-header h2 {
    margin: 0;
    font-size: 24px;
}

.panel-subtitle {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 14px;
    line-height: 1.6;
}

.toolbar {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.glass-input,
.glass-select {
    border-radius: 14px;
    border: 1px solid #d4deeb;
    padding: 12px 14px;
}

.glass-card {
    border: 1px solid #e5edf7;
    border-radius: var(--radius-md);
    box-shadow: none;
}

.glass-card .card-header {
    background: #f5f8fd;
    border-bottom: 1px solid #e5edf7;
    border-radius: var(--radius-md) var(--radius-md) 0 0;
    font-weight: 700;
    color: var(--primary-strong);
}

.table-shell {
    overflow-x: auto;
    border: 1px solid #e5edf7;
    border-radius: var(--radius-md);
}

.table {
    margin-bottom: 0;
}

.table thead th {
    background: #f5f8fd;
    color: #42536a;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    white-space: nowrap;
}

.table tbody td {
    vertical-align: middle;
}

.salary-modal-dialog {
    max-width: 1500px;
}

.salary-table th,
.salary-table td {
    white-space: nowrap;
    vertical-align: middle;
}

.salary-amount-input {
    min-width: 140px;
}

.salary-select {
    min-width: 130px;
}

.salary-file-input {
    min-width: 180px;
}

@media (max-width: 768px) {
    .navbar {
        padding: 14px 16px;
        flex-wrap: wrap;
        gap: 10px;
    }

    .title {
        font-size: 18px;
    }

    .profile-chip {
        display: none;
    }

    .nav-right {
        width: 100%;
        justify-content: space-between;
    }

    .hero {
        grid-template-columns: 1fr;
    }

    .content-card {
        padding: 16px;
    }
}
</style>
</head>
<body>
<?php include __DIR__ . '/Adminappdrawer.php'; ?>

<div class="navbar">
    <div class="nav-left">
        <span class="drawer-btn" onclick="openDrawer()">&#9776;</span>
        <div class="title">Employee Management</div>
    </div>
    <div class="nav-right">
        <div class="profile-chip">Admin | <?= h($adminName) ?><?= $adminCategoryLabel !== '' ? ' | ' . h($adminCategoryLabel) : '' ?></div>
        <form action="admin_logout.php" method="POST" class="m-0">
            <button type="submit" class="btn btn-danger btn-sm">Logout</button>
        </form>
    </div>
</div>

<div class="page-shell">
<section class="hero">
    <div class="hero-card">
        <span class="eyebrow">Team Operations</span>
        <h1>Employee Management Workspace</h1>
        <p>Manage employees, categories, and salary records from one cleaner admin workspace while keeping the existing management flow unchanged.</p>
        <div class="hero-meta">
            <div class="hero-pill">
                <span>Signed In</span>
                <strong><?= h($adminName) ?></strong>
            </div>
            <div class="hero-pill">
                <span>Role</span>
                <strong><?= h($adminCategoryLabel !== '' ? $adminCategoryLabel : 'No Category') ?></strong>
            </div>
        </div>
    </div>

    <div class="stat-card">
        <p class="stat-label">Total Employees</p>
        <p class="stat-value"><?= $overviewStats['total_employees'] ?></p>
        <div class="stat-note">All employee accounts currently listed inside the system.</div>
    </div>

    <div class="stat-card">
        <p class="stat-label">Categories</p>
        <p class="stat-value"><?= $overviewStats['total_categories'] ?></p>
        <div class="stat-note">Employee category groups available for assignment and management.</div>
    </div>

    <div class="stat-card">
        <p class="stat-label">This Month Salary Entries</p>
        <p class="stat-value"><?= $overviewStats['salary_entries_this_month'] ?></p>
        <div class="stat-note">Recorded salary and advance entries for <?= h(date('F Y')) ?>.</div>
    </div>
</section>

<div class="content-card">
<div class="container px-0">
    <div class="panel-header">
        <div>
            <h2>Employee Directory</h2>
            <p class="panel-subtitle">Search employees, manage categories, edit accounts, and launch salary actions from one central panel.</p>
        </div>
        <a href="admin_dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
    </div>

    <div class="mb-3">
        <input type="text" id="search" class="form-control glass-input" placeholder="Search by name, email, or category">
    </div>

    <div class="toolbar">
        <button class="btn btn-info" id="manage-category-btn">Add/Edit Category</button>
        <button class="btn btn-outline-primary" id="view-category-btn">Category List</button>
        <button class="btn btn-success" id="pay-salary-btn">Pay Employee Salary</button>
    </div>

    <div class="card glass-card mb-4">
        <div class="card-header" id="form-header">Add Employee</div>
        <div class="card-body">
            <form id="employee-form">
                <input type="hidden" name="admin_id" id="admin_id">
                <div class="row g-3">
                    <div class="col-md-6"><input type="text" name="admin_name" id="admin_name" class="form-control glass-input" placeholder="Full Name" required></div>
                    <div class="col-md-6"><input type="email" name="email" id="email" class="form-control glass-input" placeholder="Email" required></div>
                    <div class="col-md-6"><input type="text" name="phone" id="phone" class="form-control glass-input" placeholder="Phone" required></div>
                    <div class="col-md-6"><input type="text" name="address" id="address" class="form-control glass-input" placeholder="Address" required></div>

                    <div class="col-md-6">
                        <select name="admin_category" id="admin_category" class="form-control glass-select" required>
                            <option value="">Select Category</option>
                        </select>
                    </div>

                    <div class="col-md-6"><input type="text" name="admin_username" id="admin_username" class="form-control glass-input" placeholder="Username" required></div>
                    <div class="col-md-6"><input type="password" name="admin_password" id="admin_password" class="form-control glass-input" placeholder="Password" required></div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-success" id="submit-btn">Add Employee</button>
                        <button type="button" class="btn btn-secondary" id="cancel-btn" style="display:none;">Cancel</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="table-shell">
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th><a href="#" class="sort text-decoration-none" data-order="admin_id">ID</a></th>
                    <th><a href="#" class="sort text-decoration-none" data-order="admin_name">Name</a></th>
                    <th><a href="#" class="sort text-decoration-none" data-order="email">Email</a></th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Employee Category</th>
                    <th>Username</th>
                    <th><a href="#" class="sort text-decoration-none" data-order="created_at">Created At</a></th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="employee-table"></tbody>
        </table>
    </div>
</div>
</div>
</div>
</div>

<div class="modal fade" id="categoryModal" tabindex="-1" aria-labelledby="categoryModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="category-form">
        <div class="modal-header">
          <h5 class="modal-title" id="categoryModalLabel">Manage Categories</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <div class="mb-3" id="category-input-wrap">
                <input type="text" id="new-category" class="form-control" placeholder="Enter new category" required>
            </div>
            <ul id="category-list" class="list-group"></ul>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-primary" id="category-submit-btn">Add Category</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryModal" tabindex="-1" aria-labelledby="salaryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl salary-modal-dialog">
    <div class="modal-content">
      <form id="salary-form" enctype="multipart/form-data">
        <div class="modal-header">
          <h5 class="modal-title" id="salaryModalLabel">Pay Employee Salary</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label for="salary_month" class="form-label">Salary Month</label>
                    <input type="month" id="salary_month" name="salary_month" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <label for="salary_payment_date" class="form-label">Payment Date</label>
                    <input type="date" id="salary_payment_date" name="salary_payment_date" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label for="salary_note" class="form-label">Note</label>
                    <input type="text" id="salary_note" name="salary_note" class="form-control" placeholder="Optional note">
                </div>
            </div>
            <div class="alert alert-info py-2">
                Use `Type` to choose `Salary` or `Advance`, pick the payment `Source`, and enter the `Pay Now` amount only for the employees you want to record for this month.
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle salary-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Category</th>
                            <th>Monthly Salary</th>
                            <th>Salary Paid</th>
                            <th>Advance</th>
                            <th>Total</th>
                            <th>Due</th>
                            <th>Type</th>
                            <th>Source</th>
                            <th>Pay Now</th>
                            <th>Document</th>
                            <th>History</th>
                            <th>Statement</th>
                        </tr>
                    </thead>
                    <tbody id="salary-employee-list">
                        <tr><td colspan="13" class="text-center text-muted">Loading employees...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Save All Salaries</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="salaryEditModal" tabindex="-1" aria-labelledby="salaryEditModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="salary-edit-form" enctype="multipart/form-data">
        <div class="modal-header">
          <h5 class="modal-title" id="salaryEditModalLabel">Edit Salary Entry</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" name="payment_id" id="edit_payment_id">
            <div class="mb-3">
                <label for="edit_amount" class="form-label">Amount</label>
                <input type="number" min="0" step="0.01" class="form-control" name="amount" id="edit_amount" required>
            </div>
            <div class="mb-3">
                <label for="edit_payment_type" class="form-label">Type</label>
                <select class="form-select" name="payment_type" id="edit_payment_type">
                    <option value="salary">Salary</option>
                    <option value="advance">Advance</option>
                </select>
            </div>
            <div class="mb-3">
                <label for="edit_payment_source" class="form-label">Source</label>
                <select class="form-select" name="payment_source" id="edit_payment_source">
                    <option value="Hand Cash">Hand Cash</option>
                    <option value="Bkash">Bkash</option>
                    <option value="User Bill">User Bill</option>
                    <option value="Nagad">Nagad</option>
                    <option value="Rocket">Rocket</option>
                    <option value="Bank">Bank</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            <div class="mb-3">
                <label for="edit_paid_at_date" class="form-label">Payment Date</label>
                <input type="date" class="form-control" name="paid_at_date" id="edit_paid_at_date" required>
            </div>
            <div class="mb-3">
                <label for="edit_note" class="form-label">Note</label>
                <textarea class="form-control" name="note" id="edit_note" rows="3"></textarea>
            </div>
            <div class="mb-3">
                <label for="edit_salary_document" class="form-label">Replace Document</label>
                <input type="file" class="form-control" name="edit_salary_document" id="edit_salary_document" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx">
                <div class="form-text" id="current_document_text">Current file: No file</div>
            </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-primary">Update Entry</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="singleSalaryViewModal" tabindex="-1" aria-labelledby="singleSalaryViewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="singleSalaryViewModalLabel">Employee Salary View</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="single_salary_month" class="form-label">Salary Month</label>
                <input type="month" id="single_salary_month" class="form-control">
            </div>
            <div class="col-md-8 d-flex align-items-end gap-2">
                <button type="button" class="btn btn-primary" id="single-salary-load-btn">Load</button>
                <button type="button" class="btn btn-outline-secondary" id="single-salary-statement-btn">Statement</button>
            </div>
        </div>

        <div id="single-salary-summary" class="row g-3 mb-3"></div>

        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Source</th>
                        <th>Note</th>
                        <th>Document</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody id="single-salary-history-table">
                    <tr><td colspan="7" class="text-center text-muted">No employee selected</td></tr>
                </tbody>
            </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
let currentOrder = 'created_at';
let currentSort = 'DESC';
let pendingCategoryValue = '';
let currentHistoryAdminId = null;
let currentHistoryAdminName = '';
let currentSingleSalaryAdminId = null;
let currentSingleSalaryAdminName = '';

function setCategoryModalMode(mode) {
    const isManageMode = mode === 'manage';
    $('#categoryModalLabel').text(isManageMode ? 'Manage Categories' : 'Category List');
    $('#category-input-wrap').toggle(isManageMode);
    $('#category-submit-btn').toggle(isManageMode);
}

function loadEmployees(search = '') {
    $.get('employee_management.php', { ajax: 1, search: search, order: currentOrder, sort: currentSort }, function(data) {
        $('#employee-table').html(data);
    });
}

function loadSalaryEmployees() {
    const salaryMonth = $('#salary_month').val() || new Date().toISOString().slice(0, 7);
    $('#salary-employee-list').html('<tr><td colspan="13" class="text-center text-muted">Loading employees...</td></tr>');
    $.getJSON('employee_management.php', { fetch_salary_employees: 1, salary_month: salaryMonth }, function(employees) {
        $('#salary-employee-list').empty();

        if (!Array.isArray(employees) || employees.length === 0) {
            $('#salary-employee-list').html('<tr><td colspan="13" class="text-center text-muted">No employees found</td></tr>');
            return;
        }

        employees.forEach(employee => {
            let dueHtml = employee.overpaid_amount && parseFloat(employee.overpaid_amount) > 0
                ? '<span class="badge bg-danger">Overpaid ' + employee.overpaid_amount + '</span>'
                : '<span class="badge bg-warning text-dark">' + employee.due_amount + '</span>';

            $('#salary-employee-list').append(
                '<tr>' +
                    '<td>' + employee.admin_name + '</td>' +
                    '<td>' + employee.admin_category + '</td>' +
                    '<td><input type="number" min="0" step="0.01" class="form-control monthly-salary-input" name="monthly_salary[' + employee.admin_id + ']" value="' + employee.monthly_salary + '" placeholder="Monthly salary"></td>' +
                    '<td><span class="badge bg-success">' + employee.paid_amount + '</span></td>' +
                    '<td><span class="badge bg-info text-dark">' + employee.advance_paid + '</span></td>' +
                    '<td><span class="badge bg-primary">' + employee.total_received + '</span></td>' +
                    '<td>' + dueHtml + '</td>' +
                    '<td><select class="form-select salary-select" name="payment_type[' + employee.admin_id + ']"><option value="salary">Salary</option><option value="advance">Advance</option></select></td>' +
                    '<td><select class="form-select salary-select" name="payment_source[' + employee.admin_id + ']"><option value="Hand Cash">Hand Cash</option><option value="Bkash">Bkash</option><option value="User Bill">User Bill</option><option value="Nagad">Nagad</option><option value="Rocket">Rocket</option><option value="Bank">Bank</option><option value="Other">Other</option></select></td>' +
                    '<td><input type="number" min="0" step="0.01" class="form-control salary-amount-input" name="salary_amount[' + employee.admin_id + ']" placeholder="Enter amount"></td>' +
                    '<td><input type="file" class="form-control salary-file-input" name="salary_document[' + employee.admin_id + ']" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx"></td>' +
                    '<td><button type="button" class="btn btn-outline-secondary btn-sm salary-history-btn" data-id="' + employee.admin_id + '" data-name="' + employee.admin_name + '">History</button></td>' +
                    '<td><button type="button" class="btn btn-outline-primary btn-sm salary-statement-btn" data-id="' + employee.admin_id + '" data-name="' + employee.admin_name + '">Statement</button></td>' +
                '</tr>'
            );
        });
    }).fail(function() {
        $('#salary-employee-list').html('<tr><td colspan="13" class="text-center text-danger">Failed to load employees</td></tr>');
    });
}

function openSalaryHistory(adminId, adminName) {
    const salaryMonth = $('#salary_month').val() || new Date().toISOString().slice(0, 7);
    currentHistoryAdminId = adminId;
    currentHistoryAdminName = adminName;

    $.getJSON('employee_management.php', { fetch_salary_history: 1, admin_id: adminId, salary_month: salaryMonth }, function(history) {
        if (history.error) {
            Swal.fire('Error', history.error, 'error');
            return;
        }

        let historyHtml = '<div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>#</th><th>Type</th><th>Source</th><th>Amount</th><th>Date</th><th>Note</th><th>Document</th><th>Edit</th><th>Delete</th></tr></thead><tbody>';

        if (!Array.isArray(history) || history.length === 0) {
            historyHtml += '<tr><td colspan="9" class="text-center text-muted">No salary history found for this month</td></tr>';
        } else {
            history.forEach((row, index) => {
                let documentLink = row.document_path
                    ? '<a href="' + row.document_path + '" target="_blank">View</a>'
                    : '<span class="text-muted">No file</span>';

                historyHtml += '<tr>' +
                    '<td>' + (index + 1) + '</td>' +
                    '<td>' + (row.payment_type || 'salary') + '</td>' +
                    '<td>' + (row.payment_source || 'Hand Cash') + '</td>' +
                    '<td>' + row.amount + '</td>' +
                    '<td>' + row.paid_at + '</td>' +
                    '<td>' + (row.note || '') + '</td>' +
                    '<td>' + documentLink + '</td>' +
                    '<td><button type="button" class="btn btn-sm btn-warning edit-salary-entry-btn" data-payment-id="' + row.payment_id + '">Edit</button></td>' +
                    '<td><button type="button" class="btn btn-sm btn-danger delete-salary-entry-btn" data-payment-id="' + row.payment_id + '">Delete</button></td>' +
                '</tr>';
            });
        }

        historyHtml += '</tbody></table></div>';

        Swal.fire({
            title: adminName + ' Salary History (' + salaryMonth + ')',
            html: historyHtml,
            width: 980,
            confirmButtonText: 'Close'
        });
    }).fail(function() {
        Swal.fire('Error', 'Failed to load salary history', 'error');
    });
}

function loadSingleSalaryView() {
    if (!currentSingleSalaryAdminId) {
        return;
    }

    const salaryMonth = $('#single_salary_month').val() || new Date().toISOString().slice(0, 7);
    $('#single-salary-summary').html('');
    $('#single-salary-history-table').html('<tr><td colspan="7" class="text-center text-muted">Loading salary data...</td></tr>');

    $.getJSON('employee_management.php', { fetch_single_salary_view: 1, admin_id: currentSingleSalaryAdminId, salary_month: salaryMonth }, function(data) {
        if (data.error) {
            Swal.fire('Error', data.error, 'error');
            return;
        }

        const summary = data.summary || {};
        let dueHtml = parseFloat(summary.overpaid_amount || '0') > 0
            ? '<div class="col-md-3"><div class="alert alert-danger mb-0"><strong>Overpaid</strong><br>' + summary.overpaid_amount + ' TK</div></div>'
            : '<div class="col-md-3"><div class="alert alert-warning mb-0"><strong>Due</strong><br>' + summary.due_amount + ' TK</div></div>';

        $('#single-salary-summary').html(
            '<div class="col-md-3"><div class="alert alert-primary mb-0"><strong>Employee</strong><br>' + (summary.admin_name || '') + '</div></div>' +
            '<div class="col-md-2"><div class="alert alert-info mb-0"><strong>Monthly</strong><br>' + (summary.monthly_salary || '0.00') + ' TK</div></div>' +
            '<div class="col-md-2"><div class="alert alert-success mb-0"><strong>Salary Paid</strong><br>' + (summary.salary_paid || '0.00') + ' TK</div></div>' +
            '<div class="col-md-2"><div class="alert alert-secondary mb-0"><strong>Advance</strong><br>' + (summary.advance_paid || '0.00') + ' TK</div></div>' +
            '<div class="col-md-2"><div class="alert alert-dark mb-0"><strong>Total</strong><br>' + (summary.total_received || '0.00') + ' TK</div></div>' +
            dueHtml
        );

        let historyRows = '';
        const history = data.history || [];
        if (!Array.isArray(history) || history.length === 0) {
            historyRows = '<tr><td colspan="7" class="text-center text-muted">No salary records found for this month</td></tr>';
        } else {
            history.forEach((row, index) => {
                const documentLink = row.document_path
                    ? '<a href="' + row.document_path + '" target="_blank">View</a>'
                    : '<span class="text-muted">No file</span>';

                historyRows += '<tr>' +
                    '<td>' + (index + 1) + '</td>' +
                    '<td>' + row.paid_at + '</td>' +
                    '<td>' + (row.payment_type || 'salary') + '</td>' +
                    '<td>' + (row.payment_source || 'Hand Cash') + '</td>' +
                    '<td>' + (row.note || '') + '</td>' +
                    '<td>' + documentLink + '</td>' +
                    '<td>' + row.amount + ' TK</td>' +
                '</tr>';
            });
        }

        $('#single-salary-history-table').html(historyRows);
    }).fail(function() {
        $('#single-salary-history-table').html('<tr><td colspan="7" class="text-center text-danger">Failed to load salary data</td></tr>');
    });
}

loadEmployees();
loadCategoriesDB();

function loadCategoriesDB() {
    $.getJSON('employee_management.php', { fetch_categories: 1 }, function(categories) {
        $('#category-list').empty();
        $('#admin_category').empty().append('<option value="">Select Category</option>');
        if (!Array.isArray(categories) || categories.length === 0) {
            $('#category-list').append('<li class="list-group-item text-muted">No categories found</li>');
            return;
        }

        categories.forEach(cat => {
            let categoryId = cat.id || '';
            let categoryName = cat.category_name || '';
            $('#category-list').append(
                '<li class="list-group-item d-flex justify-content-between align-items-center gap-2" data-id="' + categoryId + '" data-name="' + categoryName + '">' +
                '<span class="me-auto">' + categoryName + '</span>' +
                '<div class="d-flex gap-2">' +
                '<button type="button" class="btn btn-sm btn-warning edit-cat-btn">Edit</button>' +
                '<button type="button" class="btn btn-sm btn-danger delete-cat-btn">Delete</button>' +
                '</div>' +
                '</li>'
            );
            $('#admin_category').append('<option value="' + categoryName + '">' + categoryName + '</option>');
        });

        if (pendingCategoryValue) {
            $('#admin_category').val(pendingCategoryValue);
        }
    }).fail(function() {
        $('#category-list').empty().append('<li class="list-group-item text-danger">Failed to load categories</li>');
    });
}

$('#search').on('input', function() {
    loadEmployees($(this).val());
});

$(document).on('click', '.sort', function(e) {
    e.preventDefault();
    const order = $(this).data('order');
    currentSort = (currentOrder === order && currentSort === 'DESC') ? 'ASC' : 'DESC';
    currentOrder = order;
    loadEmployees($('#search').val());
});

$('#employee-form').on('submit', function(e) {
    e.preventDefault();
    let formData = $(this).serialize();
    let isAdd = $('#submit-btn').text().includes('Add');
    let action = isAdd ? 'add_employee' : 'edit_employee';

    if (isAdd && !$('#admin_password').val().trim()) {
        Swal.fire('Error', 'Password is required for new employee', 'error');
        return;
    }

    $.post('employee_management.php', formData + '&' + action + '=1', function(res) {
        if (res === 'success') {
            Swal.fire('Success', 'Employee saved successfully', 'success');
            $('#employee-form')[0].reset();
            pendingCategoryValue = '';
            $('#submit-btn').text('Add Employee');
            $('#form-header').text('Add Employee');
            $('#admin_password').attr('required', true);
            $('#cancel-btn').hide();
            loadCategoriesDB();
            loadEmployees($('#search').val());
        } else {
            Swal.fire('Error', res, 'error');
        }
    });
});

$(document).on('click', '.edit-btn', function() {
    const id = $(this).data('id');
    $.getJSON('employee_management.php', { get_id: id }, function(data) {
        if (data.error) {
            Swal.fire('Error', data.error, 'error');
            return;
        }

        $('#admin_id').val(data.admin_id);
        $('#admin_name').val(data.admin_name);
        $('#email').val(data.email);
        $('#phone').val(data.phone);
        $('#address').val(data.address);
        pendingCategoryValue = (data.admin_category || '').trim();
        loadCategoriesDB();
        $('#admin_username').val(data.admin_username);
        $('#admin_password').val('').removeAttr('required');
        $('#submit-btn').text('Update Employee');
        $('#form-header').text('Edit Employee');
        $('#cancel-btn').show();
    });
});

$('#cancel-btn').on('click', function() {
    $('#employee-form')[0].reset();
    pendingCategoryValue = '';
    $('#submit-btn').text('Add Employee');
    $('#form-header').text('Add Employee');
    $('#admin_password').attr('required', true);
    $('#cancel-btn').hide();
    loadCategoriesDB();
});

$(document).on('click', '.delete-btn', function() {
    const id = $(this).data('id');
    Swal.fire({
        title: 'Are you sure?',
        text: 'This action cannot be undone!',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it!'
    }).then((result) => {
        if (result.isConfirmed) {
            $.post('employee_management.php', { delete_employee: 1, admin_id: id }, function(res) {
                if (res === 'success') {
                    Swal.fire('Deleted!', 'Employee has been deleted.', 'success');
                    loadEmployees($('#search').val());
                } else {
                    Swal.fire('Error', res, 'error');
                }
            });
        }
    });
});

$('#manage-category-btn').on('click', function() {
    loadCategoriesDB();
    setCategoryModalMode('manage');
    $('#new-category').prop('required', true);
    $('#categoryModal').modal('show');
});

$('#view-category-btn').on('click', function() {
    loadCategoriesDB();
    setCategoryModalMode('view');
    $('#new-category').prop('required', false);
    $('#categoryModal').modal('show');
});

$('#pay-salary-btn').on('click', function() {
    $('#salary_month').val(new Date().toISOString().slice(0, 7));
    $('#salary_payment_date').val(new Date().toISOString().slice(0, 10));
    $('#salary_note').val('');
    loadSalaryEmployees();
    $('#salaryModal').modal('show');
});

$('#salary_month').on('change', function() {
    loadSalaryEmployees();
});

$('#salary-form').on('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    formData.append('pay_all_salaries', '1');

    $.ajax({
        url: 'employee_management.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(res) {
            if (res === 'success') {
                Swal.fire('Success', 'Salary information saved successfully', 'success');
                loadSalaryEmployees();
            } else {
                Swal.fire('Error', res, 'error');
            }
        },
        error: function() {
            Swal.fire('Error', 'Failed to save salary information', 'error');
        }
    });
});

$(document).on('click', '.salary-history-btn', function() {
    openSalaryHistory($(this).data('id'), $(this).data('name'));
});

$(document).on('click', '.salary-statement-btn', function() {
    const adminId = $(this).data('id');
    const salaryMonth = $('#salary_month').val() || new Date().toISOString().slice(0, 7);
    window.open('employee_management.php?salary_statement=1&admin_id=' + encodeURIComponent(adminId) + '&salary_month=' + encodeURIComponent(salaryMonth), '_blank');
});

$(document).on('click', '.salary-view-btn', function() {
    currentSingleSalaryAdminId = $(this).data('id');
    currentSingleSalaryAdminName = $(this).data('name');
    $('#singleSalaryViewModalLabel').text(currentSingleSalaryAdminName + ' Salary View');
    $('#single_salary_month').val(new Date().toISOString().slice(0, 7));
    $('#singleSalaryViewModal').modal('show');
    loadSingleSalaryView();
});

$('#single-salary-load-btn').on('click', function() {
    loadSingleSalaryView();
});

$('#single_salary_month').on('change', function() {
    loadSingleSalaryView();
});

$('#single-salary-statement-btn').on('click', function() {
    if (!currentSingleSalaryAdminId) {
        return;
    }

    const salaryMonth = $('#single_salary_month').val() || new Date().toISOString().slice(0, 7);
    window.open('employee_management.php?salary_statement=1&admin_id=' + encodeURIComponent(currentSingleSalaryAdminId) + '&salary_month=' + encodeURIComponent(salaryMonth), '_blank');
});

$(document).on('click', '.edit-salary-entry-btn', function() {
    const paymentId = $(this).data('payment-id');

    $.getJSON('employee_management.php', { get_salary_payment: 1, payment_id: paymentId }, function(data) {
        if (data.error) {
            Swal.fire('Error', data.error, 'error');
            return;
        }

        $('#edit_payment_id').val(data.payment_id);
        $('#edit_amount').val(data.amount);
        $('#edit_payment_type').val(data.payment_type || 'salary');
        $('#edit_payment_source').val(data.payment_source || 'Hand Cash');
        $('#edit_paid_at_date').val((data.paid_at || '').substring(0, 10));
        $('#edit_note').val(data.note || '');
        $('#edit_salary_document').val('');
        $('#current_document_text').text(data.document_path ? ('Current file: ' + data.document_path) : 'Current file: No file');
        $('#salaryEditModal').modal('show');
    }).fail(function() {
        Swal.fire('Error', 'Failed to load salary entry', 'error');
    });
});

$('#salary-edit-form').on('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('edit_salary_payment', '1');

    $.ajax({
        url: 'employee_management.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(res) {
            if (res === 'success') {
                $('#salaryEditModal').modal('hide');
                Swal.fire('Success', 'Salary entry updated successfully', 'success');
                loadSalaryEmployees();
                if (currentHistoryAdminId && currentHistoryAdminName) {
                    openSalaryHistory(currentHistoryAdminId, currentHistoryAdminName);
                }
            } else {
                Swal.fire('Error', res, 'error');
            }
        },
        error: function() {
            Swal.fire('Error', 'Failed to update salary entry', 'error');
        }
    });
});

$(document).on('click', '.delete-salary-entry-btn', function() {
    const paymentId = $(this).data('payment-id');

    Swal.fire({
        title: 'Delete salary entry?',
        text: 'This will remove the selected salary record permanently.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it'
    }).then((result) => {
        if (!result.isConfirmed) {
            return;
        }

        $.post('employee_management.php', { delete_salary_payment: 1, payment_id: paymentId }, function(res) {
            if (res === 'success') {
                Swal.fire('Deleted', 'Salary entry deleted successfully', 'success');
                loadSalaryEmployees();
                if (currentHistoryAdminId && currentHistoryAdminName) {
                    openSalaryHistory(currentHistoryAdminId, currentHistoryAdminName);
                }
            } else {
                Swal.fire('Error', res, 'error');
            }
        });
    });
});

$('#category-form').on('submit', function(e) {
    e.preventDefault();
    let newCat = $('#new-category').val().trim();
    if (newCat) {
        $.post('employee_management.php', { add_category: 1, category_name: newCat }, function(res) {
            if (res === 'success') {
                $('#new-category').val('');
                loadCategoriesDB();
            } else {
                loadCategoriesDB();
                Swal.fire('Info', res, 'info');
            }
        });
    }
});

$(document).on('click', '.edit-cat-btn', function() {
    let listItem = $(this).closest('li');
    let categoryId = listItem.data('id');
    let oldCat = listItem.data('name');
    Swal.fire({
        title: 'Edit Category',
        input: 'text',
        inputValue: oldCat,
        showCancelButton: true
    }).then((result) => {
        if (result.isConfirmed) {
            let newCat = (result.value || '').trim();
            if (newCat) {
                $.post('employee_management.php', { edit_category: 1, category_id: categoryId || '', old_category: oldCat, new_category: newCat }, function(res) {
                    if (res === 'success') {
                        loadCategoriesDB();
                        loadEmployees($('#search').val());
                    } else {
                        Swal.fire('Error', res, 'error');
                    }
                });
            }
        }
    });
});

$(document).on('click', '.delete-cat-btn', function() {
    let listItem = $(this).closest('li');
    let categoryId = listItem.data('id');
    let categoryName = listItem.data('name');

    Swal.fire({
        title: 'Delete Category?',
        text: 'This will remove the category and clear it from employees using it.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it'
    }).then((result) => {
        if (!result.isConfirmed) {
            return;
        }

        $.post('employee_management.php', { delete_category: 1, category_id: categoryId || '', category_name: categoryName }, function(res) {
            if (res === 'success') {
                loadCategoriesDB();
                loadEmployees($('#search').val());
                Swal.fire('Deleted', 'Category deleted successfully', 'success');
            } else {
                Swal.fire('Error', res, 'error');
            }
        });
    });
});

function openDrawer() {
    document.getElementById('appDrawer').style.width = '250px';
}

function closeDrawer() {
    document.getElementById('appDrawer').style.width = '0';
}

window.addEventListener('click', function(event) {
    const drawer = document.getElementById('appDrawer');
    if (!drawer) {
        return;
    }

    if (!event.target.closest('#appDrawer') && !event.target.closest('.drawer-btn')) {
        drawer.style.width = '0';
    }
});
</script>
</body>
</html>
