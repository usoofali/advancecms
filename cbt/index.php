<?php
session_start();
require 'db.php'; // Include your database connection

$exams = $pdo->prepare('
    SELECT e.*, d.code AS dept_code, d.name AS dept_name
    FROM exams e
    LEFT JOIN dept d ON e.dept = d.id
    WHERE e.status = 0
    ORDER BY e.session DESC, e.level ASC, e.code ASC
');
$exams->execute();
$exams = $exams->fetchAll();

function resolve_exam_user(PDO $pdo, array $passwordMatches, array $exam): ?array
{
    $examId = (int) $exam['id'];
    $examSemester = strtolower(trim((string) ($exam['semester'] ?? '')));
    $examSession = trim((string) ($exam['session'] ?? ''));

    $scoreCandidate = static function (array $candidate) use ($examSemester, $examSession): int {
        $score = 0;
        if ($examSemester !== '' && strtolower(trim((string) ($candidate['semester'] ?? ''))) === $examSemester) {
            $score += 2;
        }
        if ($examSession !== '' && trim((string) ($candidate['session'] ?? '')) === $examSession) {
            $score += 1;
        }

        return $score;
    };

    $byId = [];
    foreach ($passwordMatches as $candidate) {
        $byId[(int) $candidate['user_id']] = $candidate;
    }
    $ids = array_keys($byId);
    if (empty($ids)) {
        return null;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    if (! empty($exam['cms_uuid'])) {
        // Prefer a matching record that already has an active/existing session for this exam
        $sessionStmt = $pdo->prepare("SELECT user_id FROM exam_session WHERE exam = ? AND user_id IN ($placeholders) ORDER BY attempt_number DESC LIMIT 1");
        $sessionStmt->execute(array_merge([$examId], $ids));
        $existingUserId = $sessionStmt->fetchColumn();
        if ($existingUserId && isset($byId[(int) $existingUserId])) {
            return $byId[(int) $existingUserId];
        }

        // Otherwise choose among records registered for this exam, prioritizing matching semester/session
        $eligStmt = $pdo->prepare("SELECT user_id FROM exam_students WHERE exam_id = ? AND user_id IN ($placeholders)");
        $eligStmt->execute(array_merge([$examId], $ids));
        $eligibleIds = $eligStmt->fetchAll(PDO::FETCH_COLUMN);

        $bestCandidate = null;
        $bestScore = -1;
        foreach ($eligibleIds as $eligibleId) {
            $candidate = $byId[(int) $eligibleId] ?? null;
            if (! $candidate) {
                continue;
            }
            $score = $scoreCandidate($candidate);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCandidate = $candidate;
            }
        }

        return $bestCandidate;
    }

    // Local-only exam: match level and dept, prioritizing matching semester/session
    $bestCandidate = null;
    $bestScore = -1;
    foreach ($passwordMatches as $candidate) {
        if ($candidate['level'] != $exam['level'] || $candidate['dept'] != $exam['dept']) {
            continue;
        }
        $score = $scoreCandidate($candidate);
        if ($score > $bestScore) {
            $bestScore = $score;
            $bestCandidate = $candidate;
        }
    }

    return $bestCandidate;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $rawPassword = trim($_POST['password'] ?? '');
    $password = strtoupper($rawPassword);
    $exam = $_POST['exam'] ?? '';

    $user_exam = null;
    if ($exam !== '') {
        $stmt = $pdo->prepare('SELECT * FROM exams WHERE id = ?');
        $stmt->execute([$exam]);
        $user_exam = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Fetch all records for this admission number (a student can have records across sessions/semesters)
    $stmt = $pdo->prepare('SELECT * FROM users WHERE UPPER(TRIM(username)) = UPPER(?)');
    $stmt->execute([$username]);
    $candidateUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $passwordMatches = [];
    foreach ($candidateUsers as $candidate) {
        $storedPassword = trim((string) ($candidate['password'] ?? ''));
        $isAdmin = ($candidate['role'] ?? 'student') === 'admin';
        if ($password === strtoupper($storedPassword) || ($isAdmin && $rawPassword === $storedPassword)) {
            $passwordMatches[] = $candidate;
        }
    }

    if (! empty($passwordMatches)) {
        if ($exam !== '' && $user_exam) {
            $user = resolve_exam_user($pdo, $passwordMatches, $user_exam);

            if ($user) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['fullname'] = $user['fullname'];
                $_SESSION['role'] = $user['role'] ?? 'student';
                $_SESSION['exam_id'] = $exam;
                $_SESSION['dept_id'] = $user['dept'];
                header('Location: instruction.php');
                exit();
            } else {
                $error = 'Your password does not match this examination\'s session/semester, or you are not registered for this exam.';
            }
        } else {
            $error = 'Please select an exam.';
        }
    } else {
        $error = 'Incorrect admission number or password.';
    }
}

if (isset($_GET['error'])) {
    $error = 'Your examination has been submitted or session has expired.';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="asset/logo.jpg">
    <title>Semester Examination - Student Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap/css/bootstrap.min.css">
    <script src="jquery/jquery-3.2.1.min.js"></script>
    <script src="swal/sweetalert2.all.min.js"></script>
    <style>
        :root {
            --primary-color: #16a34a;
            --primary-hover: #15803d;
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
            background-image: linear-gradient(135deg, rgba(15, 23, 42, 0.68), rgba(15, 23, 42, 0.58)), url('asset/background.jpg');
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
            max-width: 920px;
            background: var(--surface-glass);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.38);
            border-radius: 26px;
            display: flex;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(2, 6, 23, 0.42);
            animation: fadeUp 0.45s ease-out;
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .brand-section {
            flex: 0.95;
            background: linear-gradient(160deg, #0f172a 0%, #1e293b 65%, #14532d 100%);
            color: #ffffff;
            padding: 40px 34px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            text-align: left;
        }

        .logo-container {
            margin-bottom: 22px;
        }

        .logo-container img {
            width: 84px;
            height: auto;
            max-height: 84px;
            object-fit: contain;
            display: block;
            border: none;
            border-radius: 0;
            box-shadow: none;
            background: transparent;
        }

        .brand-section h1 {
            font-size: 1.7rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 10px;
            color: #ffffff;
        }

        .brand-section .subtitle {
            font-size: 0.92rem;
            color: #cbd5e1;
            line-height: 1.55;
            margin-bottom: 0;
        }

        .brand-checklist {
            list-style: none;
            padding: 0;
            margin: 24px 0 0 0;
            display: flex;
            flex-direction: column;
            gap: 10px;
            font-size: 0.86rem;
            color: #e2e8f0;
        }

        .brand-checklist li {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .check-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #22c55e;
            flex-shrink: 0;
        }

        .form-section {
            flex: 1.25;
            padding: 40px 38px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-heading {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--text-main);
            margin-bottom: 4px;
        }

        .form-subheading {
            font-size: 0.88rem;
            color: var(--text-muted);
            margin-bottom: 22px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-muted);
        }

        .input-shell {
            position: relative;
        }

        .form-control-modern {
            width: 100%;
            padding: 12px 15px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            background: #f8fafc;
            font-size: 0.94rem;
            color: var(--text-main);
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .form-control-modern:focus {
            outline: none;
            border-color: var(--primary-color);
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(22, 163, 74, 0.14);
        }

        select.form-control-modern {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            background-size: 18px;
            padding-right: 42px;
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

        .login-btn {
            width: 100%;
            padding: 13px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-hover));
            color: #ffffff;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 6px;
            box-shadow: 0 10px 22px rgba(22, 163, 74, 0.26);
        }

        .login-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 28px rgba(22, 163, 74, 0.34);
        }

        .form-footer-links {
            margin-top: 20px;
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.82rem;
            color: var(--text-muted);
        }

        .admin-access-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--text-muted);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .admin-access-link:hover {
            color: var(--primary-color);
        }

        @media (max-width: 850px) {
            .login-shell {
                flex-direction: column;
                max-width: 460px;
            }

            .brand-section {
                padding: 28px 26px;
            }

            .brand-checklist {
                display: none;
            }

            .form-section {
                padding: 28px 26px;
            }
        }
    </style>
</head>

<body>
    <div class="login-shell">
        <div class="brand-section">
            <div>
                <div class="logo-container">
                    <img src="asset/logo.jpg" alt="Institution Logo">
                </div>
                <h1>Semester Examinations</h1>
                <p class="subtitle">Select your scheduled course and sign in with your admission number and exam PIN.</p>
                <ul class="brand-checklist">
                    <li><span class="check-dot"></span><span>Auto-saved answers on every selection</span></li>
                    <li><span class="check-dot"></span><span>Real-time countdown &amp; downtime protection</span></li>
                    <li><span class="check-dot"></span><span>Built-in calculator &amp; question review map</span></li>
                </ul>
            </div>
            <div class="small" style="color: #94a3b8; margin-top: 24px;">CBT Student Portal</div>
        </div>

        <div class="form-section">
            <div class="form-heading">Candidate Sign In</div>
            <p class="form-subheading">Verify your details to proceed to the exam instructions.</p>

            <form id="loginForm" method="POST">
                <div class="form-group">
                    <label for="examSelect">Select Examination</label>
                    <select id="examSelect" name="exam" class="form-control-modern" required>
                        <option value=''>Choose an exam...</option>
                        <?php
                        foreach ($exams as $exam) {
                            $deptCode = $exam['dept_code'] ?: 'GEN';
                            $termParts = array_filter([
                                trim((string) ($exam['session'] ?? '')),
                                trim((string) ($exam['semester'] ?? '')),
                            ]);
                            $termSuffix = ! empty($termParts) ? ' ['.implode(' · ', $termParts).']' : '';
                            ?>
                            <option value='<?php echo $exam['id']; ?>'>
                                <?php echo htmlspecialchars($exam['level'].' : '.$deptCode.' - '.$exam['code'].' - '.$exam['title'].$termSuffix); ?>
                            </option>
                            <?php
                        }
?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="studentUsername">Admission Number</label>
                    <input type="text" id="studentUsername" name="username" class="form-control-modern" placeholder="e.g. ACHST/MLT/2025/004" required autocomplete="off" autofocus>
                </div>

                <div class="form-group">
                    <label for="studentPassword">Exam PIN / Password</label>
                    <div class="input-shell">
                        <input type="password" id="studentPassword" name="password" class="form-control-modern pe-5" placeholder="••••••••" required>
                        <button type="button" class="toggle-password" id="toggleStudentPassword" aria-label="Show password">
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="login-btn" id="studentLoginBtn">Login</button>
            </form>

            <div class="form-footer-links">
               
            </div>
        </div>
    </div>

    <script>
        document.getElementById('toggleStudentPassword').addEventListener('click', function () {
            var input = document.getElementById('studentPassword');
            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });

        document.getElementById('loginForm').addEventListener('submit', function () {
            var btn = document.getElementById('studentLoginBtn');
            btn.disabled = true;
            btn.textContent = 'Verifying...';
        });
    </script>
    <?php if (isset($error) && ! empty($error)) { ?>
        <script>
            $(document).ready(function() {
                Swal.mixin({
                    toast: true,
                    position: "top-end",
                    showConfirmButton: false,
                    timer: 3500,
                    timerProgressBar: true,
                    didOpen: (toast) => {
                        toast.onmouseenter = Swal.stopTimer;
                        toast.onmouseleave = Swal.resumeTimer;
                    }
                }).fire({
                    icon: "error",
                    title: "Authentication Failed",
                    text: '<?php echo addslashes($error); ?>'
                });
            });
        </script>
    <?php } ?>
</body>

</html>