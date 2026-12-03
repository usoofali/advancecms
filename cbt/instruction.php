<?php
session_start();
require 'db.php';

if (! isset($_SESSION['user_id']) || ! isset($_SESSION['exam_id'])) {
    header('Location: index.php');
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$username = (string) ($_SESSION['username'] ?? '');
$name = (string) ($_SESSION['fullname'] ?? 'Student');
$exam_id = (int) $_SESSION['exam_id'];
$dept_id = (int) ($_SESSION['dept_id'] ?? 0);

$deptStmt = $pdo->prepare('SELECT * FROM dept WHERE id = ?');
$deptStmt->execute([$dept_id]);
$dept = $deptStmt->fetch(PDO::FETCH_ASSOC) ?: ['code' => 'GEN', 'name' => 'General'];

$examStmt = $pdo->prepare('
    SELECT e.*, d.code AS exam_dept_code, d.name AS exam_dept_name
    FROM exams e
    LEFT JOIN dept d ON e.dept = d.id
    WHERE e.id = ?
');
$examStmt->execute([$exam_id]);
$exam = $examStmt->fetch(PDO::FETCH_ASSOC);

if (! $exam) {
    header('Location: index.php');
    exit();
}

// Check for existing unsubmitted session
$check_session = $pdo->prepare('SELECT * FROM exam_session WHERE user_id = ? AND exam = ? AND submit_status = 0 ORDER BY attempt_number DESC LIMIT 1');
$check_session->execute([$user_id, $exam_id]);
$existing_session = $check_session->fetch(PDO::FETCH_ASSOC);

$is_continuable = $existing_session && (time() < strtotime($existing_session['stop_at']));
$button_text = $is_continuable ? 'Continue Examination' : 'Start Examination';

// Fetch the attempt info for the current or next attempt
$latest_session = $pdo->prepare('SELECT attempt_number, attempt_type FROM exam_session WHERE user_id = ? AND exam = ? ORDER BY attempt_number DESC LIMIT 1');
$latest_session->execute([$user_id, $exam_id]);
$attempt_info = $latest_session->fetch(PDO::FETCH_ASSOC);

$display_attempt = 1;
$display_type = 'Main Sitting';

if ($existing_session) {
    $display_attempt = (int) $existing_session['attempt_number'];
    $display_type = $existing_session['attempt_type'] === 'resit' ? 'Resit' : 'Main Sitting';
} elseif ($attempt_info) {
    $display_attempt = ((int) $attempt_info['attempt_number']) + 1;
    $display_type = 'Resit';
}

$levelDisplay = is_numeric($exam['level'] ?? '') ? $exam['level'].' Level' : ($exam['level'] ?? 'N/A');
$termDisplay = trim(($exam['session'] ?? '').' · '.($exam['semester'] ?? ''), ' ·') ?: 'Current Session';
$initials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'ST', 0, 2));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="asset/logo.jpg">
    <title>Exam Instructions - <?php echo htmlspecialchars($exam['code']); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap/css/bootstrap.min.css">
    <style>
        :root {
            --primary-color: #16a34a;
            --primary-hover: #15803d;
            --primary-soft: rgba(22, 163, 74, 0.12);
            --glass-bg: rgba(255, 255, 255, 0.94);
            --glass-border: rgba(255, 255, 255, 0.45);
            --text-main: #0f172a;
            --text-muted: #64748b;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-image: linear-gradient(135deg, rgba(15, 23, 42, 0.65), rgba(15, 23, 42, 0.55)), url('asset/background.jpg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            font-family: 'Outfit', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 12px;
            color: var(--text-main);
        }

        .instruction-shell {
            width: 100%;
            max-width: 960px;
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 20px 24px;
            box-shadow: 0 20px 50px rgba(2, 6, 23, 0.35);
            animation: slideFade 0.45s ease-out;
        }

        @keyframes slideFade {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .top-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
        }

        .candidate-pill {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .candidate-logo {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            object-fit: cover;
            border: 1.5px solid #e2e8f0;
            box-shadow: 0 3px 8px rgba(15, 23, 42, 0.08);
        }

        .candidate-avatar {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-hover));
            color: #ffffff;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.82rem;
        }

        .logout-btn {
            background: #fee2e2;
            color: #b91c1c !important;
            border: 1px solid #fecaca;
            padding: 6px 14px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .logout-btn:hover {
            background: #dc2626;
            color: #ffffff !important;
            border-color: #dc2626;
        }

        .exam-hero {
            margin-top: 12px;
            padding: 13px 18px;
            border-radius: 14px;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #ffffff;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .course-chip {
            display: inline-block;
            background: rgba(34, 197, 94, 0.2);
            color: #86efac;
            border: 1px solid rgba(34, 197, 94, 0.35);
            font-weight: 700;
            font-size: 0.7rem;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            padding: 2px 10px;
            border-radius: 99px;
            margin-bottom: 4px;
        }

        .exam-hero h2 {
            font-size: 1.15rem;
            font-weight: 800;
            margin: 0;
            letter-spacing: -0.02em;
        }

        .exam-hero-meta {
            color: #cbd5e1;
            font-size: 0.8rem;
            margin-top: 2px;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 16px;
            margin-top: 14px;
        }

        .rules-panel {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .section-heading {
            font-size: 0.82rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-main);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .rules-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .rules-list li {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            font-size: 0.83rem;
            line-height: 1.38;
            color: #334155;
        }

        .rule-check {
            width: 19px;
            height: 19px;
            border-radius: 6px;
            background: var(--primary-soft);
            color: var(--primary-color);
            font-weight: 800;
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .shortcut-tip {
            margin-top: 10px;
            padding: 8px 11px;
            border-radius: 10px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            font-size: 0.75rem;
        }

        .specs-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
        }

        .spec-tile {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 9px 12px;
        }

        .spec-label {
            font-size: 0.66rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-muted);
            margin-bottom: 2px;
        }

        .spec-value {
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--text-main);
        }

        .resume-banner {
            margin-top: 10px;
            padding: 8px 12px;
            border-radius: 10px;
            background: #fef3c7;
            border: 1px solid #fde68a;
            color: #92400e;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .start-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 11px 20px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-hover));
            color: #ffffff !important;
            border: none;
            border-radius: 12px;
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: 0 8px 18px rgba(22, 163, 74, 0.25);
            margin-top: 12px;
        }

        .start-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(22, 163, 74, 0.36);
        }

        @media (max-width: 900px) {
            .instruction-shell {
                padding: 24px 20px;
            }

            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 520px) {
            .specs-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="instruction-shell">
        <div class="top-bar">
            <div class="candidate-pill">
                <img src="asset/logo.jpg" alt="Institution Logo" class="candidate-logo">
                <div class="candidate-avatar d-none d-sm-flex"><?php echo htmlspecialchars($initials); ?></div>
                <div>
                    <h1 class="h6 fw-bold mb-0"><?php echo htmlspecialchars($name); ?></h1>
                    <div class="small text-muted" style="font-size: 0.78rem;">
                        <?php echo htmlspecialchars($username); ?>
                        &middot;
                        <span class="fw-semibold text-success"><?php echo htmlspecialchars($dept['code']); ?></span>
                        (<?php echo htmlspecialchars($dept['name']); ?>)
                    </div>
                </div>
            </div>

            <a href="logout.php" class="logout-btn">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"></path>
                </svg>
                Sign Out
            </a>
        </div>

        <div class="exam-hero">
            <div>
                <span class="course-chip"><?php echo htmlspecialchars($exam['code']); ?></span>
                <h2><?php echo htmlspecialchars($exam['title']); ?></h2>
                <div class="exam-hero-meta">
                    <?php echo htmlspecialchars($termDisplay); ?> &middot; <?php echo htmlspecialchars($levelDisplay); ?>
                </div>
            </div>
            <div class="text-md-end">
                <div class="text-uppercase fw-bold" style="color: #94a3b8; font-size: 0.68rem; letter-spacing: 0.06em;">Sitting Status</div>
                <div class="fw-bold" style="font-size: 0.96rem;">
                    Attempt #<?php echo $display_attempt; ?> &middot; <?php echo htmlspecialchars($display_type); ?>
                </div>
            </div>
        </div>

        <?php if ($is_continuable) { ?>
            <div class="resume-banner">
                Active examination session detected. Click <strong>Continue Examination</strong> below to resume with your saved answers and remaining time.
            </div>
        <?php } ?>

        <div class="content-grid">
            <div class="rules-panel">
                <div>
                    <div class="section-heading">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" class="text-success">
                            <path d="M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"></path>
                        </svg>
                        Examination Guidelines
                    </div>
                    <ul class="rules-list">
                        <li>
                            <span class="rule-check">1</span>
                            <span>Read each question carefully and select the best answer. Your selections are saved automatically.</span>
                        </li>
                        <li>
                            <span class="rule-check">2</span>
                            <span>Your countdown timer continues on the server. When time reaches zero, the exam submits automatically.</span>
                        </li>
                        <li>
                            <span class="rule-check">3</span>
                            <span>Do not refresh or close the browser tab during the test. Use the built-in Calculator if needed.</span>
                        </li>
                        <li>
                            <span class="rule-check">4</span>
                            <span>Phones, smartwatches, and unauthorized materials are strictly prohibited in the examination hall.</span>
                        </li>
                        <li>
                            <span class="rule-check">5</span>
                            <span>If you encounter any technical issue, raise your hand immediately to notify an invigilator.</span>
                        </li>
                    </ul>
                </div>

                <div class="shortcut-tip">
                    <strong>Keyboard Shortcuts:</strong> Use <kbd>A</kbd>–<kbd>D</kbd> or <kbd>1</kbd>–<kbd>4</kbd> to answer, <kbd>&larr;</kbd> / <kbd>&rarr;</kbd> to move between questions, and <kbd>F</kbd> to flag a question for review.
                </div>
            </div>

            <div class="d-flex flex-column justify-content-between">
                <div class="specs-grid">
                    <div class="spec-tile">
                        <div class="spec-label">Course Code</div>
                        <div class="spec-value text-success"><?php echo htmlspecialchars($exam['code']); ?></div>
                    </div>
                    <div class="spec-tile">
                        <div class="spec-label">Time Allowed</div>
                        <div class="spec-value"><?php echo (int) $exam['time_allowed']; ?> Minutes</div>
                    </div>
                    <div class="spec-tile">
                        <div class="spec-label">Total Questions</div>
                        <div class="spec-value"><?php echo (int) $exam['number_of_questions']; ?> MCQs</div>
                    </div>
                    <div class="spec-tile">
                        <div class="spec-label">Attempt</div>
                        <div class="spec-value">#<?php echo $display_attempt; ?> (<?php echo htmlspecialchars($display_type); ?>)</div>
                    </div>
                    <div class="spec-tile">
                        <div class="spec-label">Program</div>
                        <div class="spec-value"><?php echo htmlspecialchars($exam['exam_dept_code'] ?: $dept['code']); ?></div>
                    </div>
                    <div class="spec-tile">
                        <div class="spec-label">Level</div>
                        <div class="spec-value"><?php echo htmlspecialchars($levelDisplay); ?></div>
                    </div>
                </div>

                <div>
                    <a href="#" id="startExamBtn" class="start-btn">
                        <span><?php echo htmlspecialchars($button_text); ?></span>
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path d="M5 12h14M12 5l7 7-7 7"></path>
                        </svg>
                    </a>
                    <p class="text-center text-muted small mt-2 mb-0">
                        Please confirm your name and course above before starting.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script src="jquery/jquery-3.2.1.min.js"></script>
    <script src="swal/sweetalert2.all.min.js"></script>

    <script>
        $(document).ready(function () {
            $('#startExamBtn').on('click', function (e) {
                e.preventDefault();

                Swal.fire({
                    title: 'Preparing Examination...',
                    text: 'Loading your questions and starting timer. Please wait.',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                $.ajax({
                    url: 'start_exam.php',
                    method: 'POST',
                    dataType: 'json',
                    success: function (data) {
                        if (data.redirect) {
                            window.location.href = data.redirect;
                        } else if (data.error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Unable to Start',
                                text: data.error
                            });
                        } else {
                            Swal.fire({
                                icon: 'info',
                                title: 'Notice',
                                text: 'Your examination session has already been processed or completed.'
                            }).then((result) => {
                                if (result.isConfirmed) {
                                    window.location.href = 'index.php';
                                }
                            });
                        }
                    },
                    error: function () {
                        Swal.fire('Error', 'Connection failed. Please notify an invigilator and try again.', 'error');
                    }
                });
            });
        });
    </script>
</body>

</html>
