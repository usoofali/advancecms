<?php
session_start();
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $rawPassword = trim($_POST['password'] ?? '');
    $password = strtoupper($rawPassword);

    $stmt = $pdo->prepare("SELECT * FROM users WHERE UPPER(TRIM(username)) = UPPER(?) AND role = 'admin'");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $stored = $user ? trim((string) $user['password']) : '';
    if ($user && ($password === strtoupper($stored) || $rawPassword === $stored)) {
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['fullname'] = $user['fullname'];
        $_SESSION['role'] = 'admin';

        header('Location: admin_dashboard.php');
        exit();
    } else {
        $error = 'Invalid administrative credentials.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="asset/logo.jpg">
    <title>Admin Portal - Access Control</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap/css/bootstrap.min.css">
    <style>
        :root {
            --primary-color: #4f46e5;
            --primary-hover: #4338ca;
            --surface-glass: rgba(255, 255, 255, 0.94);
            --text-main: #0f172a;
            --text-muted: #64748b;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-image: linear-gradient(135deg, rgba(15, 23, 42, 0.72), rgba(30, 41, 59, 0.78)), url('asset/background.jpg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            font-family: 'Outfit', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-shell {
            width: 100%;
            max-width: 880px;
            background: var(--surface-glass);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.35);
            border-radius: 28px;
            display: flex;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(2, 6, 23, 0.45);
            animation: fadeUp 0.45s ease-out;
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(18px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .brand-panel {
            flex: 1;
            background: linear-gradient(160deg, #0f172a 0%, #1e293b 60%, #312e81 100%);
            color: #ffffff;
            padding: 44px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .logo-badge {
            width: 84px;
            height: auto;
            max-height: 84px;
            object-fit: contain;
            display: block;
            border: none;
            border-radius: 0;
            box-shadow: none;
            background: transparent;
            margin-bottom: 22px;
        }

        .brand-panel h2 {
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 10px;
        }

        .brand-panel p {
            color: #cbd5e1;
            font-size: 0.95rem;
            line-height: 1.6;
        }

        .feature-list {
            list-style: none;
            padding: 0;
            margin: 24px 0 0 0;
            display: flex;
            flex-direction: column;
            gap: 10px;
            font-size: 0.88rem;
            color: #e2e8f0;
        }

        .feature-list li {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .feature-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #22c55e;
            flex-shrink: 0;
        }

        .form-panel {
            flex: 1.15;
            padding: 44px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-panel h1 {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--text-main);
            margin-bottom: 6px;
        }

        .form-subtitle {
            color: var(--text-muted);
            font-size: 0.92rem;
            margin-bottom: 28px;
        }

        .field-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-muted);
            margin-bottom: 7px;
        }

        .input-shell {
            position: relative;
        }

        .form-input {
            width: 100%;
            padding: 13px 16px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            background: #f8fafc;
            font-size: 0.98rem;
            color: var(--text-main);
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary-color);
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: var(--text-muted);
            cursor: pointer;
            padding: 4px;
            display: flex;
            align-items: center;
        }

        .toggle-password:hover {
            color: var(--text-main);
        }

        .submit-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-hover));
            color: #ffffff;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 10px 22px rgba(79, 70, 229, 0.28);
        }

        .submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 28px rgba(79, 70, 229, 0.36);
        }

        .error-alert {
            background: #fef2f2;
            color: #b91c1c;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 0.88rem;
            margin-bottom: 20px;
            border: 1px solid #fecaca;
            font-weight: 600;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.85rem;
            color: var(--text-muted);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .form-footer-links {
            margin-top: 22px;
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.82rem;
            color: var(--text-muted);
        }

        .back-link:hover {
            color: var(--primary-color);
        }

        @media (max-width: 768px) {
            .login-shell {
                flex-direction: column;
                max-width: 440px;
            }

            .brand-panel {
                padding: 30px 26px;
            }

            .feature-list {
                display: none;
            }

            .form-panel {
                padding: 32px 26px;
            }
        }
    </style>
</head>

<body>
    <div class="login-shell">
        <div class="brand-panel">
            <div>
                <img src="asset/logo.jpg" alt="Institution Logo" class="logo-badge">
                <h2>CBT Lab Control</h2>
                <p>Manage synced examinations, monitor live student sessions, audit results, and synchronize with the main portal.</p>
                <ul class="feature-list">
                    <li><span class="feature-dot"></span><span>CMS Program &amp; Exam Synchronization</span></li>
                    <li><span class="feature-dot"></span><span>Real-Time Session &amp; Timer Monitoring</span></li>
                    <li><span class="feature-dot"></span><span>Result Auditing &amp; Portal Push</span></li>
                </ul>
            </div>
            <div class="small" style="color: #94a3b8; margin-top: 24px;">Lab Server Administration</div>
        </div>

        <div class="form-panel">
            <h1>Administrator Sign In</h1>
            <p class="form-subtitle">Enter your administrative credentials to continue.</p>

            <?php if (isset($error)) { ?>
                <div class="error-alert"><?php echo htmlspecialchars($error); ?></div>
            <?php } ?>

            <form method="POST" id="adminLoginForm">
                <div class="mb-3">
                    <label class="field-label" for="adminUsername">Admin Username</label>
                    <input type="text" id="adminUsername" name="username" class="form-input" placeholder="Enter username" required autocomplete="off" autofocus>
                </div>

                <div class="mb-4">
                    <label class="field-label" for="adminPassword">Password</label>
                    <div class="input-shell">
                        <input type="password" id="adminPassword" name="password" class="form-input pe-5" placeholder="••••••••" required>
                        <button type="button" class="toggle-password" id="togglePasswordBtn" aria-label="Show password">
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="submit-btn" id="loginSubmitBtn">Sign In to Admin Panel</button>
            </form>

            <div class="form-footer-links">
                <span>Writing an exam?</span>
                <a href="index.php" class="back-link">
                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M19 12H5M12 19l-7-7 7-7"></path>
                    </svg>
                    Student Login
                </a>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('togglePasswordBtn').addEventListener('click', function () {
            var input = document.getElementById('adminPassword');
            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });

        document.getElementById('adminLoginForm').addEventListener('submit', function () {
            var btn = document.getElementById('loginSubmitBtn');
            btn.disabled = true;
            btn.textContent = 'Signing in...';
        });
    </script>
</body>

</html>
