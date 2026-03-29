<?php
$statusType = '';
$statusTitle = '';
$statusMessage = '';
$redirectToLogin = false;
$defaultSqlFile = 'database/backup_2026-03-19_21-25-34.sql';
$recommendedFile = is_file(__DIR__ . '/' . $defaultSqlFile) ? basename($defaultSqlFile) : 'No bundled SQL file detected';
$serverInput = 'localhost';
$usernameInput = 'root';
$passwordInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $serverInput = trim($_POST['servername'] ?? 'localhost');
    $usernameInput = trim($_POST['username'] ?? 'root');
    $passwordInput = $_POST['password'] ?? '';

    if (!isset($_FILES['sql_file']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
        $statusType = 'error';
        $statusTitle = 'Upload failed';
        $statusMessage = 'Please select a valid SQL file before starting the installation.';
    } elseif ($serverInput === '' || $usernameInput === '') {
        $statusType = 'error';
        $statusTitle = 'Missing database credentials';
        $statusMessage = 'Server name and username are required to connect to MySQL.';
    } else {
        $sqlFile = $_FILES['sql_file']['tmp_name'];

        $conn = new mysqli($serverInput, $usernameInput, $passwordInput);

        if ($conn->connect_error) {
            $statusType = 'error';
            $statusTitle = 'Connection failed';
            $statusMessage = 'MySQL connection could not be established: ' . $conn->connect_error;
        } else {
            $sqlCommands = file_get_contents($sqlFile);

            if ($sqlCommands === false || trim($sqlCommands) === '') {
                $statusType = 'error';
                $statusTitle = 'File read error';
                $statusMessage = 'The uploaded file could not be read or it is empty.';
            } else {
                $conn->query("SET FOREIGN_KEY_CHECKS = 0");

                if ($conn->multi_query($sqlCommands)) {
                    while ($conn->more_results() && $conn->next_result()) {
                    }

                    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
                    $statusType = 'success';
                    $statusTitle = 'Database installed successfully';
                    $statusMessage = 'Setup completed. You will be redirected to the login page in a moment.';
                    $redirectToLogin = true;
                } else {
                    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
                    $statusType = 'error';
                    $statusTitle = 'SQL import error';
                    $statusMessage = 'MySQL returned an error while importing the SQL file: ' . $conn->error;
                }
            }

            $conn->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="logo.png" type="image/x-icon">
    <title>SQL Upload Installer</title>
    <?php if ($redirectToLogin): ?>
        <meta http-equiv="refresh" content="2;url=login.php">
    <?php endif; ?>
    <style>
        :root {
            --bg: #eef5ff;
            --bg-deep: #d9e7ff;
            --card: rgba(255, 255, 255, 0.95);
            --text: #152235;
            --muted: #62748e;
            --primary: #1557b0;
            --primary-dark: #0e3f87;
            --success: #1f8f57;
            --success-soft: rgba(31, 143, 87, 0.1);
            --danger: #cb3b4f;
            --danger-soft: rgba(203, 59, 79, 0.1);
            --border: rgba(21, 87, 176, 0.12);
            --shadow: 0 30px 70px rgba(16, 39, 76, 0.18);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: "Segoe UI", sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top left, rgba(21, 87, 176, 0.16), transparent 26%),
                radial-gradient(circle at bottom right, rgba(14, 63, 135, 0.11), transparent 24%),
                linear-gradient(180deg, #f8fbff 0%, var(--bg) 58%, var(--bg-deep) 100%);
            display: grid;
            place-items: center;
            padding: 24px;
        }

        .shell {
            width: min(1120px, 100%);
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 28px;
            box-shadow: var(--shadow);
            overflow: hidden;
            backdrop-filter: blur(14px);
        }

        .info-panel {
            padding: 54px 50px;
            background:
                linear-gradient(155deg, rgba(14, 63, 135, 0.98), rgba(21, 87, 176, 0.9)),
                #1557b0;
            color: #fff;
            position: relative;
            overflow: hidden;
        }

        .info-panel::before,
        .info-panel::after {
            content: "";
            position: absolute;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
        }

        .info-panel::before {
            width: 220px;
            height: 220px;
            top: -80px;
            right: -60px;
        }

        .info-panel::after {
            width: 180px;
            height: 180px;
            bottom: -70px;
            left: -30px;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 30px;
            position: relative;
            z-index: 1;
        }

        .brand img {
            width: 58px;
            height: 58px;
            border-radius: 16px;
            object-fit: cover;
            background: rgba(255, 255, 255, 0.18);
            padding: 6px;
        }

        .brand span {
            font-size: 14px;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            opacity: 0.8;
        }

        .info-panel h1 {
            font-size: clamp(2rem, 4vw, 3.2rem);
            line-height: 1.08;
            margin-bottom: 18px;
            position: relative;
            z-index: 1;
        }

        .info-panel p {
            max-width: 520px;
            line-height: 1.75;
            color: rgba(255, 255, 255, 0.86);
            position: relative;
            z-index: 1;
        }

        .checklist {
            list-style: none;
            display: grid;
            gap: 14px;
            margin-top: 34px;
            position: relative;
            z-index: 1;
        }

        .checklist li {
            display: flex;
            gap: 12px;
            align-items: center;
            color: rgba(255, 255, 255, 0.92);
        }

        .checklist li::before {
            content: "";
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #9ed0ff;
            box-shadow: 0 0 0 6px rgba(158, 208, 255, 0.16);
            flex: 0 0 auto;
        }

        .form-panel {
            padding: 54px 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.94), #ffffff);
        }

        .card {
            width: 100%;
            max-width: 390px;
        }

        .eyebrow {
            display: inline-block;
            margin-bottom: 14px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(21, 87, 176, 0.08);
            color: var(--primary-dark);
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.04em;
        }

        .card h2 {
            font-size: 1.85rem;
            margin-bottom: 12px;
        }

        .card > p {
            color: var(--muted);
            line-height: 1.72;
            margin-bottom: 24px;
        }

        .status {
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 18px;
            border: 1px solid transparent;
        }

        .status strong {
            display: block;
            margin-bottom: 4px;
            font-size: 0.96rem;
        }

        .status p {
            color: inherit;
            line-height: 1.6;
            font-size: 0.93rem;
        }

        .status.success {
            background: var(--success-soft);
            border-color: rgba(31, 143, 87, 0.16);
            color: var(--success);
        }

        .status.error {
            background: var(--danger-soft);
            border-color: rgba(203, 59, 79, 0.16);
            color: var(--danger);
        }

        .upload-box {
            padding: 18px;
            border-radius: 20px;
            background: #f7faff;
            border: 1px solid rgba(21, 87, 176, 0.08);
            margin-bottom: 18px;
        }

        .upload-box label {
            display: block;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .upload-box input[type="file"] {
            width: 100%;
            padding: 12px;
            border: 1px dashed rgba(21, 87, 176, 0.28);
            border-radius: 14px;
            background: #fff;
            color: var(--text);
        }

        .field-grid {
            display: grid;
            gap: 14px;
            margin-bottom: 18px;
        }

        .field label {
            display: block;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .field input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid rgba(21, 87, 176, 0.16);
            border-radius: 14px;
            background: #fff;
            color: var(--text);
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .field input:focus,
        .upload-box input[type="file"]:focus {
            border-color: rgba(21, 87, 176, 0.42);
            box-shadow: 0 0 0 4px rgba(21, 87, 176, 0.08);
        }

        .hint {
            margin-top: 10px;
            color: var(--muted);
            font-size: 0.9rem;
            line-height: 1.6;
        }

        .meta {
            display: grid;
            gap: 12px;
            margin-bottom: 24px;
        }

        .meta-item {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            padding: 14px 16px;
            border-radius: 18px;
            background: #f7faff;
            border: 1px solid rgba(21, 87, 176, 0.08);
        }

        .meta-item strong {
            display: block;
            margin-bottom: 4px;
            font-size: 0.95rem;
        }

        .meta-item span {
            color: var(--muted);
            line-height: 1.58;
            font-size: 0.91rem;
            word-break: break-word;
        }

        .icon {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: linear-gradient(180deg, var(--primary), var(--primary-dark));
            color: #fff;
            display: grid;
            place-items: center;
            font-weight: 700;
            flex: 0 0 auto;
        }

        .actions {
            display: grid;
            gap: 12px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 15px 20px;
            border: 0;
            border-radius: 16px;
            text-decoration: none;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
        }

        .btn-primary {
            background: linear-gradient(180deg, #1b67cc, var(--primary-dark));
            color: #fff;
            box-shadow: 0 18px 34px rgba(21, 87, 176, 0.22);
        }

        .btn-secondary {
            background: rgba(21, 87, 176, 0.08);
            color: var(--primary-dark);
        }

        .btn:hover {
            transform: translateY(-2px);
        }

        .footer-note {
            margin-top: 14px;
            text-align: center;
            color: var(--muted);
            font-size: 0.9rem;
        }

        @media (max-width: 900px) {
            .shell {
                grid-template-columns: 1fr;
            }

            .info-panel,
            .form-panel {
                padding: 34px 24px;
            }
        }
    </style>
</head>
<body>
    <main class="shell">
        <section class="info-panel">
            <div class="brand">
                <img src="logo.png" alt="System Logo">
                <div>
                    <span>TestDB Installer</span>
                </div>
            </div>

            <h1>Import your SQL file and complete the database setup.</h1>
            <p>
                Use the installer below to upload the database dump. Once the import finishes successfully,
                the system will redirect you to the login page automatically.
            </p>

            <ul class="checklist">
                <li>Accepts SQL dump files for first-time installation</li>
                <li>Runs all queries in sequence using MySQL multi-query import</li>
                <li>Returns clear status feedback after upload and installation</li>
            </ul>
        </section>

        <section class="form-panel">
            <div class="card">
                <span class="eyebrow">Installer Module</span>
                <h2>Upload SQL File</h2>
                <p>
                    Select your `.sql` backup file and start the installation. Keep the browser open until the import is completed.
                </p>

                <?php if ($statusType !== ''): ?>
                    <div class="status <?php echo htmlspecialchars($statusType, ENT_QUOTES, 'UTF-8'); ?>">
                        <strong><?php echo htmlspecialchars($statusTitle, ENT_QUOTES, 'UTF-8'); ?></strong>
                        <p><?php echo htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                <?php endif; ?>

                <div class="meta">
                    <div class="meta-item">
                        <div class="icon">1</div>
                        <div>
                            <strong>Recommended file</strong>
                            <span><?php echo htmlspecialchars($recommendedFile, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="icon">2</div>
                        <div>
                            <strong>Before you start</strong>
                            <span>Confirm that Apache and MySQL are running in XAMPP before importing the SQL file.</span>
                        </div>
                    </div>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <div class="field-grid">
                        <div class="field">
                            <label for="servername">Server Name</label>
                            <input
                                id="servername"
                                type="text"
                                name="servername"
                                value="<?php echo htmlspecialchars($serverInput, ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="localhost"
                                required
                            >
                        </div>

                        <div class="field">
                            <label for="username">Username</label>
                            <input
                                id="username"
                                type="text"
                                name="username"
                                value="<?php echo htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="root"
                                required
                            >
                        </div>

                        <div class="field">
                            <label for="password">Password</label>
                            <input
                                id="password"
                                type="password"
                                name="password"
                                value="<?php echo htmlspecialchars($passwordInput, ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="Enter MySQL password if needed"
                            >
                        </div>
                    </div>

                    <div class="upload-box">
                        <label for="sql_file">Choose SQL File</label>
                        <input id="sql_file" type="file" name="sql_file" accept=".sql" required>
                        <p class="hint">Only `.sql` files are supported for this installer.</p>
                    </div>

                    <div class="actions">
                        <button class="btn btn-primary" type="submit">Upload and Install</button>
                        <a class="btn btn-secondary" href="index.php">Back to Installer Home</a>
                    </div>
                </form>

                <p class="footer-note">A successful import will redirect to `login.php` after 2 seconds.</p>
            </div>
        </section>
    </main>
</body>
</html>
