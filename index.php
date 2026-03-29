<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

try {
    $pdo = new PDO("mysql:host=$servername", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->prepare("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?");
    $stmt->execute([$dbname]);

    if ($stmt->rowCount() > 0) {
        header("Location: login.php");
        exit();
    }
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="logo.png" type="image/x-icon">
    <title>Install System</title>
    <style>
        :root {
            --bg: #eef5ff;
            --bg-deep: #dce9ff;
            --card: rgba(255, 255, 255, 0.94);
            --text: #142033;
            --muted: #607089;
            --primary: #1557b0;
            --primary-dark: #0d3f86;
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
                radial-gradient(circle at bottom right, rgba(13, 63, 134, 0.12), transparent 22%),
                linear-gradient(180deg, #f8fbff 0%, var(--bg) 62%, var(--bg-deep) 100%);
            display: grid;
            place-items: center;
            padding: 24px;
        }

        .shell {
            width: min(1080px, 100%);
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 28px;
            box-shadow: var(--shadow);
            overflow: hidden;
            backdrop-filter: blur(14px);
        }

        .hero {
            padding: 56px 52px;
            background:
                linear-gradient(155deg, rgba(13, 63, 134, 0.98), rgba(21, 87, 176, 0.9)),
                #1557b0;
            color: #fff;
            position: relative;
            overflow: hidden;
        }

        .hero::before,
        .hero::after {
            content: "";
            position: absolute;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.10);
        }

        .hero::before {
            width: 240px;
            height: 240px;
            top: -90px;
            right: -70px;
        }

        .hero::after {
            width: 180px;
            height: 180px;
            bottom: -60px;
            left: -50px;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 32px;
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
            opacity: 0.78;
        }

        .hero h1 {
            font-size: clamp(2rem, 4vw, 3.4rem);
            line-height: 1.08;
            margin-bottom: 18px;
            position: relative;
            z-index: 1;
        }

        .hero p {
            max-width: 520px;
            font-size: 1.02rem;
            line-height: 1.75;
            color: rgba(255, 255, 255, 0.86);
            position: relative;
            z-index: 1;
        }

        .hero-points {
            list-style: none;
            display: grid;
            gap: 14px;
            margin-top: 34px;
            position: relative;
            z-index: 1;
        }

        .hero-points li {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.98rem;
            color: rgba(255, 255, 255, 0.92);
        }

        .hero-points li::before {
            content: "";
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #9ed0ff;
            box-shadow: 0 0 0 6px rgba(158, 208, 255, 0.16);
            flex: 0 0 auto;
        }

        .panel {
            padding: 56px 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.92), #ffffff);
        }

        .install-card {
            width: 100%;
            max-width: 360px;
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

        .install-card h2 {
            font-size: 1.9rem;
            margin-bottom: 12px;
        }

        .install-card p {
            color: var(--muted);
            line-height: 1.75;
            margin-bottom: 28px;
        }

        .steps {
            display: grid;
            gap: 14px;
            margin-bottom: 30px;
        }

        .step {
            display: flex;
            gap: 14px;
            align-items: flex-start;
            padding: 14px 16px;
            border-radius: 18px;
            background: #f7faff;
            border: 1px solid rgba(21, 87, 176, 0.08);
        }

        .step-number {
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

        .step strong {
            display: block;
            margin-bottom: 4px;
            font-size: 0.97rem;
        }

        .step span {
            color: var(--muted);
            font-size: 0.92rem;
            line-height: 1.6;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 15px 20px;
            border-radius: 16px;
            background: linear-gradient(180deg, #1b67cc, var(--primary-dark));
            color: #fff;
            text-decoration: none;
            font-size: 1rem;
            font-weight: 700;
            box-shadow: 0 18px 34px rgba(21, 87, 176, 0.22);
            transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 22px 40px rgba(21, 87, 176, 0.28);
        }

        .helper {
            margin-top: 14px;
            text-align: center;
            color: var(--muted);
            font-size: 0.9rem;
        }

        @media (max-width: 860px) {
            .shell {
                grid-template-columns: 1fr;
            }

            .hero,
            .panel {
                padding: 34px 24px;
            }
        }
    </style>
</head>
<body>
    <main class="shell">
        <section class="hero">
            <div class="brand">
                <img src="logo.png" alt="System Logo">
                <div>
                    <span>TestDB Setup</span>
                </div>
            </div>

            <h1>Prepare your system before the first login.</h1>
            <p>
                The application is ready, but the main database has not been installed yet.
                Complete the initial setup once, then you will be redirected to the login page automatically.
            </p>

            <ul class="hero-points">
                <li>Fast one-time installer for a fresh deployment</li>
                <li>Creates the required database structure for the application</li>
                <li>Keeps the entry flow simple for admin and user login</li>
            </ul>
        </section>

        <section class="panel">
            <div class="install-card">
                <span class="eyebrow">Database Required</span>
                <h2>Installer Ready</h2>
                <p>
                    No active database was detected. Start the installation process to import the SQL file and finish the base configuration.
                </p>

                <div class="steps">
                    <div class="step">
                        <div class="step-number">1</div>
                        <div>
                            <strong>Launch Installer</strong>
                            <span>Open the setup module and begin the import process.</span>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-number">2</div>
                        <div>
                            <strong>Import Database</strong>
                            <span>Upload the required SQL file and create the initial schema.</span>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-number">3</div>
                        <div>
                            <strong>Continue to Login</strong>
                            <span>After setup, the system will route you to the login page.</span>
                        </div>
                    </div>
                </div>

                <a class="btn" href="upload_sql.php">Start Installation</a>
                <p class="helper">Make sure your MySQL service is running before continuing.</p>
            </div>
        </section>
    </main>
</body>
</html>
