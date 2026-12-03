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
    <title>Semester Examination - Login</title>
    <!-- Modern Typography: Outfit from Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap/css/bootstrap.min.css">
    <script src="jquery/jquery-3.2.1.min.js"></script>
    <script src="swal/sweetalert2.all.min.js"></script>
    <style>
        :root {
            --primary-color: #4CAF50;
            --primary-hover: #45a049;
            --bg-overlay: rgba(0, 0, 0, 0.4);
            --glass-bg: rgba(255, 255, 255, 0.85);
            --glass-border: rgba(255, 255, 255, 0.3);
            --text-main: #2d3436;
            --text-muted: #636e72;
            --error-bg: #ffeaa7;
            --error-text: #d63031;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-image: linear-gradient(var(--bg-overlay), var(--bg-overlay)), url('asset/background.jpg');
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

        .login-card {
            width: 100%;
            max-width: 900px;
            background: var(--glass-bg);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--glass-border);
            border-radius: 28px;
            padding: 0;
            display: flex;
            overflow: hidden;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.3);
            animation: fadeIn 0.6s ease-out;
        }

        .brand-section {
            background: rgba(255, 255, 255, 0.5);
            padding: 40px;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            border-right: 1px solid rgba(0, 0, 0, 0.05);
        }

        .form-section {
            padding: 40px;
            flex: 1.2;
            text-align: left;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .logo-container {
            margin-bottom: 20px;
        }

        .logo-container img {
            width: 80px;
            height: 80px;
            object-fit: contain;
            border-radius: 50%;
            border: 4px solid white;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        h1 {
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 5px;
            letter-spacing: -0.5px;
        }

        .subtitle {
            font-size: 0.9rem;
            color: var(--text-muted);
            margin-bottom: 20px;
        }


        .form-group {
            margin-bottom: 15px;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-muted);
            padding-left: 5px;
        }

        select,
        input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid transparent;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.9);
            font-size: 0.95rem;
            color: var(--text-main);
            transition: all 0.3s ease;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
            font-family: inherit;
        }

        select:focus,
        input:focus {
            outline: none;
            border-color: var(--primary-color);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(76, 175, 80, 0.1);
        }

        button {
            width: 100%;
            padding: 14px;
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            margin-top: 5px;
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
        }

        button:hover {
            background: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
        }

        button:active {
            transform: translateY(0);
        }

        /* Customize select arrow */
        select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='%23636e72' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 18px;
            padding-right: 45px;
        }

        @media (max-width: 850px) {
            .login-card {
                flex-direction: column;
                max-width: 450px;
                border-radius: 24px;
                height: auto;
            }

            .brand-section {
                padding: 30px;
                border-right: none;
                border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            }

            .form-section {
                padding: 30px;
            }
        }

        @media (max-width: 480px) {
            .login-card {
                border-radius: 0;
                height: 100vh;
                max-width: 100%;
            }

            body {
                padding: 0;
            }
        }
    </style>
</head>

<body>
    <div class="login-card">
        <div class="brand-section">
            <div class="logo-container">
                <img src="asset/logo.jpg" alt="Logo">
            </div>
            <h1>Semester Examinations</h1>
            <p class="subtitle">Welcome back. Please verify your identity to begin the exam session.</p>
        </div>

        <div class="form-section">
            <form id="loginForm" method="POST">
                <div class="form-group">
                    <label>Select Examination</label>
                    <select name="exam" required>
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
                    <label>Admission Number</label>
                    <input type="text" name="username" placeholder="Admission Number" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="••••••••" required>
                </div>

                <button type="submit">Login</button>
            </form>
        </div>
    </div>
    <?php if (isset($error) && ! empty($error)) { ?>
        <script>
            $(document).ready(function() {
                Swal.mixin({
                    toast: true,
                    position: "top-end",
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true,
                    didOpen: (toast) => {
                        toast.onmouseenter = Swal.stopTimer;
                        toast.onmouseleave = Swal.resumeTimer;
                    }
                }).fire({
                    icon: "error",
                    title: "Authentication Failed",
                    text: '<?php echo htmlspecialchars($error); ?>'
                });
            });
        </script>
    <?php } ?>
</body>

</html>