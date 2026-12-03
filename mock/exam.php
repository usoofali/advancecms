<?php
session_start();
require 'db.php';

if (! isset($_SESSION['user_id']) || ! isset($_SESSION['exam_id'])) {
    header('Location: index.php');
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$exam_id = (int) $_SESSION['exam_id'];
$username = (string) ($_SESSION['username'] ?? '');

$examStmt = $pdo->prepare('SELECT * FROM exams WHERE id = ?');
$examStmt->execute([$exam_id]);
$exams = $examStmt->fetch(PDO::FETCH_ASSOC);

if (! $exams) {
    header('Location: index.php?error=1');
    exit();
}

$session_stmt = $pdo->prepare('SELECT * FROM exam_session WHERE user_id = :user_id AND exam = :exam AND username = :username ORDER BY attempt_number DESC LIMIT 1');
$session_stmt->execute(['user_id' => $user_id, 'username' => $username, 'exam' => $exam_id]);
$exam_session = $session_stmt->fetch(PDO::FETCH_ASSOC);

if (! $exam_session || (int) $exam_session['submit_status'] !== 0) {
    header('Location: index.php?error=1');
    exit();
}

$stmt = $pdo->prepare('SELECT * FROM answers WHERE user_id = :user_id AND exam = :exam ORDER BY question_number ASC');
$stmt->execute(['user_id' => $user_id, 'exam' => $exam_id]);
$questions = $stmt->fetchAll(PDO::FETCH_ASSOC);
$questionCount = count($questions);

$remaining_time = strtotime($exam_session['stop_at']) - time();
$remainingTime = max(0, (int) ceil($remaining_time));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="asset/logo.jpg">
    <title>Exam Session - <?php echo htmlspecialchars($exams['code']); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap/css/bootstrap.min.css">
    <script src="jquery/jquery-3.2.1.min.js"></script>
    <style>
        :root {
            --primary-color: #16a34a;
            --primary-hover: #15803d;
            --primary-soft: rgba(22, 163, 74, 0.12);
            --secondary-bg: #f8fafc;
            --glass-bg: rgba(255, 255, 255, 0.95);
            --glass-border: rgba(226, 232, 240, 0.9);
            --text-main: #0f172a;
            --text-muted: #64748b;
            --selected-bg: #f0fdf4;
            --selected-border: #22c55e;
        }

        * {
            box-sizing: border-box;
        }

        body {
            background-color: #f1f5f9;
            background-image: linear-gradient(135deg, rgba(248, 250, 252, 0.9), rgba(241, 245, 249, 0.88)), url('asset/background.jpg');
            background-size: cover;
            background-attachment: fixed;
            font-family: 'Outfit', sans-serif;
            color: var(--text-main);
            height: 100vh;
            overflow: hidden;
            padding: 0;
            margin: 0;
        }

        .exam-app-wrapper {
            display: flex;
            flex-direction: column;
            height: 100vh;
            padding: 12px 16px;
            gap: 12px;
            max-width: 1440px;
            margin: 0 auto;
        }

        .top-header {
            background: var(--glass-bg);
            backdrop-filter: blur(12px);
            border-radius: 16px;
            padding: 10px 18px;
            box-shadow: 0 5px 20px rgba(15, 23, 42, 0.06);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 11px;
            border: 1px solid var(--glass-border);
            flex-shrink: 0;
        }

        .brand-meta {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .brand-meta img {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            object-fit: cover;
            border: 1.5px solid #e2e8f0;
        }

        .user-meta h2 {
            font-size: 0.96rem;
            font-weight: 700;
            margin: 0;
            color: var(--text-main);
        }

        .user-meta p {
            margin: 1px 0 0 0;
            font-size: 0.78rem;
            color: var(--text-muted);
        }

        .timer-box {
            background: #f0fdf4;
            color: #15803d;
            padding: 6px 16px;
            border-radius: 11px;
            font-weight: 800;
            font-size: 1.06rem;
            letter-spacing: 0.04em;
            display: flex;
            align-items: center;
            gap: 7px;
            border: 1px solid #bbf7d0;
            transition: all 0.3s ease;
        }

        .timer-box.warning {
            background: #fef3c7;
            color: #b45309;
            border-color: #fde68a;
        }

        .timer-box.danger {
            background: #fee2e2;
            color: #b91c1c;
            border-color: #fecaca;
            animation: timerPulse 1.2s infinite ease-in-out;
        }

        @keyframes timerPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.03); }
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .calc-btn {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            padding: 7px 14px;
            border-radius: 11px;
            font-weight: 700;
            font-size: 0.84rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
        }

        .calc-btn:hover {
            background: #dbeafe;
            color: #1e40af;
        }

        .submit-btn {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: #ffffff;
            border: none;
            padding: 8px 18px;
            border-radius: 11px;
            font-weight: 700;
            font-size: 0.84rem;
            letter-spacing: 0.03em;
            transition: all 0.2s ease;
            box-shadow: 0 5px 14px rgba(234, 88, 12, 0.25);
        }

        .submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 9px 20px rgba(234, 88, 12, 0.35);
        }

        /* Main Content Grid */
        .exam-main-grid {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 14px;
            flex-grow: 1;
            min-height: 0;
        }

        .question-card {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 18px;
            padding: 20px 24px;
            box-shadow: 0 8px 26px rgba(15, 23, 42, 0.05);
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            position: relative;
        }

        .question-header-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 9px;
            padding-bottom: 12px;
            margin-bottom: 15px;
            border-bottom: 1px solid #e2e8f0;
        }

        .q-number {
            font-size: 0.78rem;
            font-weight: 800;
            color: var(--primary-color);
            background: var(--primary-soft);
            padding: 4px 12px;
            border-radius: 99px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .question-tools {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .save-pill {
            font-size: 0.75rem;
            font-weight: 700;
            padding: 4px 11px;
            border-radius: 99px;
            background: #f1f5f9;
            color: var(--text-muted);
        }

        .save-pill.saving {
            background: #fef3c7;
            color: #b45309;
        }

        .save-pill.saved {
            background: #dcfce7;
            color: #15803d;
        }

        .save-pill.error {
            background: #fee2e2;
            color: #b91c1c;
        }

        .flag-btn {
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #475569;
            font-size: 0.76rem;
            font-weight: 700;
            padding: 4px 11px;
            border-radius: 99px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .flag-btn.flagged {
            background: #fef3c7;
            color: #b45309;
            border-color: #f59e0b;
        }

        #question {
            font-size: 1.06rem;
            font-weight: 600;
            line-height: 1.52;
            margin-bottom: 18px;
            color: var(--text-main);
        }

        #question img {
            max-width: 100%;
            max-height: 230px;
            width: auto;
            border-radius: 10px;
            margin-top: 9px;
            cursor: zoom-in;
            border: 1px solid #e2e8f0;
        }

        .options-list {
            display: grid;
            gap: 10px;
            align-content: start;
            flex-grow: 1;
        }

        .option-item {
            position: relative;
        }

        .option-item input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .option-label {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 15px;
            background: var(--secondary-bg);
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.18s ease;
            font-weight: 500;
            font-size: 0.93rem;
            line-height: 1.42;
            color: #1e293b;
        }

        .option-key {
            width: 27px;
            height: 27px;
            border-radius: 8px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            color: #475569;
            font-weight: 800;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: all 0.18s ease;
        }

        .option-label:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }

        .option-item input:checked + .option-label {
            background: var(--selected-bg);
            border-color: var(--selected-border);
            color: #14532d;
            box-shadow: 0 3px 12px rgba(34, 197, 94, 0.13);
        }

        .option-item input:checked + .option-label .option-key {
            background: var(--primary-color);
            border-color: var(--primary-color);
            color: #ffffff;
        }

        .navigation-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 11px;
            margin-top: 16px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            flex-shrink: 0;
        }

        .nav-nav-btn {
            padding: 9px 19px;
            border-radius: 11px;
            font-weight: 700;
            font-size: 0.87rem;
            border: none;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-prev {
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .btn-prev:hover {
            background: #e2e8f0;
        }

        .btn-next {
            background: var(--primary-color);
            color: #ffffff;
        }

        .btn-next:hover {
            background: var(--primary-hover);
        }

        /* Side Navigation */
        .side-nav {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 18px;
            padding: 16px;
            box-shadow: 0 8px 26px rgba(15, 23, 42, 0.05);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            min-height: 0;
        }

        .progress-summary {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 10px 13px;
            margin-bottom: 10px;
            flex-shrink: 0;
            font-size: 0.82rem;
        }

        .map-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            font-size: 0.7rem;
            color: var(--text-muted);
            font-weight: 600;
            margin-bottom: 10px;
            flex-shrink: 0;
        }

        .legend-dot {
            width: 9px;
            height: 9px;
            border-radius: 3px;
            display: inline-block;
            margin-right: 4px;
        }

        .question-map-container {
            overflow-y: auto;
            flex-grow: 1;
            padding: 5px;
            margin: 0 -5px;
        }

        .question-map {
            display: grid;
            grid-template-columns: repeat(8, 1fr);
            gap: 6px;
        }

        .map-btn {
            aspect-ratio: 1;
            border: 1px solid #e2e8f0;
            border-radius: 7px;
            font-weight: 700;
            font-size: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
            background: #f8fafc;
            color: #64748b;
            padding: 0;
            position: relative;
        }

        .map-btn:hover {
            border-color: #94a3b8;
        }

        .map-btn.answered {
            background: var(--primary-color);
            border-color: var(--primary-color);
            color: #ffffff;
        }

        .map-btn.flagged::after {
            content: '';
            position: absolute;
            top: 2px;
            right: 2px;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #f59e0b;
            border: 1px solid #ffffff;
        }

        .map-btn.current {
            box-shadow: 0 0 0 2px #ffffff, 0 0 0 3.5px #0f172a;
            z-index: 1;
        }

        /* Calculator */
        .calculator-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
        }

        .calc-display {
            background: #0f172a;
            color: #f8fafc;
            border-radius: 12px;
            padding: 14px 16px;
            text-align: right;
            font-size: 1.45rem;
            font-weight: 700;
            margin-bottom: 12px;
            min-height: 58px;
            word-break: break-all;
        }

        .calc-key {
            border: 1px solid #e2e8f0;
            padding: 12px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 700;
            background: #ffffff;
            transition: all 0.15s ease;
        }

        .calc-key:hover {
            background: #f1f5f9;
        }

        .calc-key.operator {
            background: #eff6ff;
            color: #1d4ed8;
            border-color: #bfdbfe;
        }

        .calc-key.equals {
            background: var(--primary-color);
            color: #ffffff;
            border-color: var(--primary-color);
        }

        .calc-key.clear {
            background: #fef2f2;
            color: #dc2626;
            border-color: #fecaca;
        }

        @media (max-width: 992px) {
            body {
                overflow: auto;
                height: auto;
            }

            .exam-app-wrapper {
                height: auto;
                min-height: 100vh;
            }

            .exam-main-grid {
                grid-template-columns: 1fr;
            }

            .side-nav {
                order: -1;
                max-height: 250px;
            }

            .question-map {
                grid-template-columns: repeat(auto-fill, minmax(38px, 1fr));
            }
        }
    </style>
</head>

<body>
    <div class="exam-app-wrapper">
        <header class="top-header">
            <div class="brand-meta">
                <img src="asset/logo.jpg" alt="Logo">
                <div class="user-meta">
                    <h2><?php echo htmlspecialchars($_SESSION['fullname'].' ('.$username.')'); ?></h2>
                    <p><?php echo htmlspecialchars($exams['code'].' — '.$exams['title']); ?></p>
                </div>
            </div>

            <div class="timer-box" id="timerBox">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10" />
                    <polyline points="12 6 12 12 16 14" />
                </svg>
                <span id="time">00:00:00</span>
            </div>

            <div class="header-actions">
                <button type="button" class="calc-btn" data-bs-toggle="modal" data-bs-target="#calcModal">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect>
                        <line x1="8" y1="6" x2="16" y2="6"></line>
                        <line x1="16" y1="14" x2="16" y2="14"></line>
                        <line x1="16" y1="18" x2="16" y2="18"></line>
                        <line x1="12" y1="14" x2="12" y2="14"></line>
                        <line x1="12" y1="18" x2="12" y2="18"></line>
                        <line x1="8" y1="14" x2="8" y2="14"></line>
                        <line x1="8" y1="18" x2="8" y2="18"></line>
                    </svg>
                    <span class="d-none d-sm-inline">Calculator</span>
                </button>
                <button id="submit-exam" class="submit-btn text-uppercase">Submit Exam</button>
            </div>
        </header>

        <main class="exam-main-grid">
            <section class="question-card">
                <div class="question-header-bar">
                    <span id="question_no" class="q-number">Question 1 of <?php echo $questionCount; ?></span>
                    <div class="question-tools">
                        <span id="saving-status" class="save-pill">Ready</span>
                        <button type="button" id="flag-btn" class="flag-btn" title="Flag question for review (F)">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path>
                                <line x1="4" y1="22" x2="4" y2="15"></line>
                            </svg>
                            <span id="flag-btn-text">Flag</span>
                        </button>
                    </div>
                </div>

                <div id="question">Loading question...</div>

                <div id="options" class="options-list">
                    <!-- Dynamic Options -->
                </div>

                <div class="navigation-footer">
                    <button type="button" id="prev-question" class="nav-nav-btn btn-prev">
                        &larr; Previous
                    </button>
                    <div class="small text-muted d-none d-md-block">
                        Keys: <kbd>A</kbd>–<kbd>D</kbd> answer &middot; <kbd>&larr;</kbd>/<kbd>&rarr;</kbd> navigate &middot; <kbd>F</kbd> flag
                    </div>
                    <button type="button" id="next-question" class="nav-nav-btn btn-next">
                        Next Question &rarr;
                    </button>
                </div>
            </section>

            <aside class="side-nav">
                <div class="progress-summary">
                    <div class="d-flex justify-content-between align-items-center fw-bold mb-1">
                        <span>Answered: <span id="answeredCount" class="text-success">0</span> / <?php echo $questionCount; ?></span>
                        <span class="text-warning" id="flaggedCountWrap" style="display: none;">Flagged: <span id="flaggedCount">0</span></span>
                    </div>
                    <div class="progress" style="height: 5px; border-radius: 99px;">
                        <div id="progressBar" class="progress-bar bg-success" role="progressbar" style="width: 0%;"></div>
                    </div>
                </div>

                <div class="map-legend">
                    <span><span class="legend-dot" style="background: #16a34a;"></span>Answered</span>
                    <span><span class="legend-dot" style="background: #f8fafc; border: 1px solid #cbd5e1;"></span>Unanswered</span>
                    <span><span class="legend-dot" style="background: #f59e0b;"></span>Flagged</span>
                    <span><span class="legend-dot" style="background: #0f172a;"></span>Current</span>
                </div>

                <div class="question-map-container">
                    <div id="question-map" class="question-map">
                        <?php foreach ($questions as $q) { ?>
                            <button type="button" id="q<?php echo (int) $q['question_number']; ?>"
                                class="map-btn <?php echo $q['user_answer'] ? 'answered' : ''; ?>"
                                data-id="<?php echo (int) $q['question_number']; ?>">
                                <?php echo (int) $q['question_number']; ?>
                            </button>
                        <?php } ?>
                    </div>
                </div>
            </aside>
        </main>
    </div>

    <!-- Image Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 overflow-hidden">
                <div class="modal-body p-2 bg-dark text-center">
                    <img id="modalImage" src="" class="img-fluid rounded" alt="Question Figure">
                </div>
            </div>
        </div>
    </div>

    <!-- Calculator Modal -->
    <div class="modal fade" id="calcModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 pb-1">
                    <h5 class="modal-title fw-bold" style="font-size: 1rem;">Calculator</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-2">
                    <div id="calc-display" class="calc-display">0</div>
                    <div class="calculator-grid">
                        <button type="button" class="calc-key clear" onclick="clearCalc()">C</button>
                        <button type="button" class="calc-key clear" onclick="backspaceCalc()">&larr;</button>
                        <button type="button" class="calc-key operator" onclick="appendCalc('(')">(</button>
                        <button type="button" class="calc-key operator" onclick="appendCalc(')')">)</button>

                        <button type="button" class="calc-key" onclick="appendCalc('7')">7</button>
                        <button type="button" class="calc-key" onclick="appendCalc('8')">8</button>
                        <button type="button" class="calc-key" onclick="appendCalc('9')">9</button>
                        <button type="button" class="calc-key operator" onclick="appendCalc('/')">÷</button>

                        <button type="button" class="calc-key" onclick="appendCalc('4')">4</button>
                        <button type="button" class="calc-key" onclick="appendCalc('5')">5</button>
                        <button type="button" class="calc-key" onclick="appendCalc('6')">6</button>
                        <button type="button" class="calc-key operator" onclick="appendCalc('*')">×</button>

                        <button type="button" class="calc-key" onclick="appendCalc('1')">1</button>
                        <button type="button" class="calc-key" onclick="appendCalc('2')">2</button>
                        <button type="button" class="calc-key" onclick="appendCalc('3')">3</button>
                        <button type="button" class="calc-key operator" onclick="appendCalc('-')">−</button>

                        <button type="button" class="calc-key" onclick="appendCalc('0')">0</button>
                        <button type="button" class="calc-key" onclick="appendCalc('.')">.</button>
                        <button type="button" class="calc-key equals" onclick="calculateResult()">=</button>
                        <button type="button" class="calc-key operator" onclick="appendCalc('+')">+</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="swal/sweetalert2.all.min.js"></script>
    <script src="bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        let remainingTime = <?php echo $remainingTime; ?>;
        const totalQuestions = <?php echo $questionCount; ?>;
        const flagStorageKey = 'cbt_flags_<?php echo $exam_id.'_'.$user_id; ?>';
        let currentQuestionId = 1;
        let isLoadingQuestion = false;
        let flaggedQuestions = new Set();

        try {
            const savedFlags = JSON.parse(localStorage.getItem(flagStorageKey) || '[]');
            if (Array.isArray(savedFlags)) {
                savedFlags.forEach(num => flaggedQuestions.add(Number(num)));
            }
        } catch (e) {}

        function persistFlags() {
            try {
                localStorage.setItem(flagStorageKey, JSON.stringify(Array.from(flaggedQuestions)));
            } catch (e) {}
        }

        function updateProgressCounts() {
            const answered = $('.map-btn.answered').length;
            const flagged = flaggedQuestions.size;
            const pct = totalQuestions > 0 ? Math.round((answered / totalQuestions) * 100) : 0;

            $('#answeredCount').text(answered);
            $('#progressBar').css('width', pct + '%');
            $('#flaggedCount').text(flagged);
            $('#flaggedCountWrap').toggle(flagged > 0);
        }

        function syncFlagUI() {
            const isFlagged = flaggedQuestions.has(Number(currentQuestionId));
            $('#flag-btn').toggleClass('flagged', isFlagged);
            $('#flag-btn-text').text(isFlagged ? 'Flagged' : 'Flag');

            $('.map-btn').each(function () {
                const qNum = Number($(this).data('id'));
                $(this).toggleClass('flagged', flaggedQuestions.has(qNum));
            });
            updateProgressCounts();
        }

        function toggleFlagCurrent() {
            const qNum = Number(currentQuestionId);
            if (flaggedQuestions.has(qNum)) {
                flaggedQuestions.delete(qNum);
            } else {
                flaggedQuestions.add(qNum);
            }
            persistFlags();
            syncFlagUI();
        }

        function setSaveStatus(state, text) {
            $('#saving-status')
                .removeClass('saving saved error')
                .addClass(state)
                .text(text);
        }

        function formatTime(s) {
            const safe = Math.max(0, s);
            const h = String(Math.floor(safe / 3600)).padStart(2, '0');
            const m = String(Math.floor((safe % 3600) / 60)).padStart(2, '0');
            const sec = String(safe % 60).padStart(2, '0');
            return `${h}:${m}:${sec}`;
        }

        function updateTimer() {
            if (remainingTime <= 0) {
                $.post('submit_exam.php', { user_id: <?php echo $user_id; ?> }).done(() => window.location.href = 'completed.php');
                return;
            }

            $('#time').text(formatTime(remainingTime));
            const box = $('#timerBox');
            box.removeClass('warning danger');
            if (remainingTime <= 180) {
                box.addClass('danger');
            } else if (remainingTime <= 600) {
                box.addClass('warning');
            }
            remainingTime--;
        }

        function loadQuestion(id) {
            if (isLoadingQuestion || !id) return;
            isLoadingQuestion = true;
            currentQuestionId = Number(id);
            $('.map-btn').removeClass('current');
            $(`.map-btn[data-id="${currentQuestionId}"]`).addClass('current');
            syncFlagUI();

            $.get('fetch_question.php', { id: currentQuestionId }, function (data) {
                if (!data) return;
                $('#question_no').text(`Question ${data.question_number} of ${totalQuestions}`);
                $('#question').html(data.question);

                let opts = '';
                const labels = ['A', 'B', 'C', 'D'];
                [data.option1, data.option2, data.option3, data.option4].forEach((opt, i) => {
                    opts += `
                        <div class="option-item">
                            <input type="radio" id="opt${i}" name="answer" value="${i + 1}" ${data.user_answer == (i + 1) ? 'checked' : ''}>
                            <label class="option-label" for="opt${i}">
                                <span class="option-key">${labels[i]}</span>
                                <span>${opt}</span>
                            </label>
                        </div>`;
                });
                $('#options').html(opts);
                $('#prev-question').css('visibility', currentQuestionId > 1 ? 'visible' : 'hidden');

                if (currentQuestionId >= totalQuestions) {
                    $('#next-question').html('Finish &amp; Submit').removeClass('btn-next').addClass('btn-warning text-dark');
                } else {
                    $('#next-question').html('Next Question &rarr;').removeClass('btn-warning text-dark').addClass('btn-next');
                }
            }, 'json').always(() => isLoadingQuestion = false);
        }

        function openSubmitConfirm() {
            const answered = $('.map-btn.answered').length;
            const unanswered = Math.max(0, totalQuestions - answered);
            const flagged = flaggedQuestions.size;

            let summaryHtml = `
                <div class="text-start bg-light p-3 rounded-4 border small mb-2">
                    <div class="d-flex justify-content-between mb-1"><span>Answered Questions:</span><strong class="text-success">${answered} / ${totalQuestions}</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Unanswered Questions:</span><strong class="${unanswered > 0 ? 'text-danger' : 'text-muted'}">${unanswered}</strong></div>
                    <div class="d-flex justify-content-between"><span>Flagged for Review:</span><strong class="${flagged > 0 ? 'text-warning' : 'text-muted'}">${flagged}</strong></div>
                </div>
                <p class="small text-muted mb-0">Once submitted, you cannot return to this examination.</p>
            `;

            Swal.fire({
                title: 'Submit Examination?',
                html: summaryHtml,
                icon: unanswered > 0 ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: '#16a34a',
                cancelButtonColor: '#94a3b8',
                confirmButtonText: 'Yes, Submit Now'
            }).then(v => {
                if (v.isConfirmed) {
                    Swal.fire({ title: 'Submitting...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                    $.post('submit_exam.php', { user_id: <?php echo $user_id; ?> }).done(() => {
                        try { localStorage.removeItem(flagStorageKey); } catch (e) {}
                        Swal.fire('Submitted', 'Your examination has been recorded successfully!', 'success').then(() => window.location.href = 'completed.php');
                    });
                }
            });
        }

        $(document).ready(function () {
            updateTimer();
            setInterval(updateTimer, 1000);
            syncFlagUI();

            const firstId = $('.map-btn').first().data('id');
            if (firstId) {
                loadQuestion(firstId);
            }

            // --- Connectivity & Downtime Monitor ---
            let isOffline = false;
            let downtimeStart = null;
            let offlineSwal = null;
            let restorationTimer = null;
            let downtimeCounter = null;

            $(document).ajaxComplete(function (event, xhr) {
                if (xhr.status === 0 || xhr.status >= 500) {
                    handleConnectionFailure();
                } else if (isOffline && xhr.status === 200) {
                    handleConnectionRestoration();
                }
            });

            function handleConnectionFailure() {
                if (!isOffline) {
                    isOffline = true;
                    downtimeStart = new Date();

                    offlineSwal = Swal.fire({
                        title: 'Network Connection Lost',
                        html: `
                            <div class="p-3">
                                <p class="mb-2">The server is currently unreachable.</p>
                                <div class="bg-light p-3 rounded-4 mb-3 border">
                                    <span class="text-muted d-block small text-uppercase fw-bold">Downtime Recorded</span>
                                    <h2 class="fw-bold text-danger mb-0"><span id="downtime-clock">0</span>s</h2>
                                </div>
                                <b class="text-danger">DO NOT REFRESH THIS PAGE.</b><br>
                                Your time is being paused and will be added back automatically.
                            </div>
                        `,
                        icon: 'warning',
                        allowOutsideClick: false,
                        showConfirmButton: false,
                        backdrop: 'rgba(15, 23, 42, 0.55)'
                    });

                    downtimeCounter = setInterval(function () {
                        const diff = Math.round((new Date() - downtimeStart) / 1000);
                        const clockEl = document.getElementById('downtime-clock');
                        if (clockEl) clockEl.innerText = diff;
                    }, 1000);

                    restorationTimer = setInterval(function () {
                        $.get('check_connectivity.php').done(handleConnectionRestoration);
                    }, 10000);
                }
            }

            function handleConnectionRestoration() {
                if (isOffline) {
                    isOffline = false;
                    clearInterval(restorationTimer);
                    clearInterval(downtimeCounter);

                    const diffSeconds = Math.round((new Date() - downtimeStart) / 1000);
                    if (offlineSwal) offlineSwal.close();

                    Swal.fire({
                        title: 'Connection Restored!',
                        html: `Detected downtime of <b>${diffSeconds} seconds</b>.<br>Applying time compensation...`,
                        icon: 'success',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    $.post('check_connectivity.php', { increment_seconds: diffSeconds }, function (res) {
                        if (res.success) {
                            Swal.fire({
                                title: 'Time Compensated',
                                text: `${diffSeconds} seconds have been added to your exam timer.`,
                                icon: 'success',
                                timer: 3000
                            }).then(() => {
                                window.location.reload();
                            });
                        }
                    });
                    downtimeStart = null;
                }
            }

            $('.map-btn').click(function () {
                loadQuestion($(this).data('id'));
            });

            $('#flag-btn').click(toggleFlagCurrent);

            $(document).on('click', '#question img', function () {
                $('#modalImage').attr('src', $(this).attr('src'));
                $('#imageModal').modal('show');
            });

            $(document).on('change', 'input[name="answer"]', function () {
                const savingQuestionId = currentQuestionId;
                setSaveStatus('saving', 'Saving...');

                $.post('save_answer.php', {
                    exam: <?php echo $exam_id; ?>,
                    user_id: <?php echo $user_id; ?>,
                    question_id: savingQuestionId,
                    answer: $(this).val()
                }).done(res => {
                    try {
                        const data = typeof res === 'string' ? JSON.parse(res) : res;
                        if (data.success) {
                            $(`.map-btn[data-id="${savingQuestionId}"]`).addClass('answered');
                            updateProgressCounts();
                            setSaveStatus('saved', 'Saved');
                        } else {
                            setSaveStatus('error', 'Retry failed');
                        }
                    } catch (e) {
                        setSaveStatus('error', 'Save error');
                    }
                }).fail(() => setSaveStatus('error', 'Retrying...'));
            });

            $('#next-question').click(function () {
                if (currentQuestionId < totalQuestions) {
                    loadQuestion(currentQuestionId + 1);
                } else {
                    openSubmitConfirm();
                }
            });

            $('#prev-question').click(function () {
                if (currentQuestionId > 1) {
                    loadQuestion(currentQuestionId - 1);
                }
            });

            $('#submit-exam').click(openSubmitConfirm);

            // Keyboard Shortcuts (disabled when modals are open)
            $(document).on('keydown', function (e) {
                if ($('.modal.show').length > 0 || $('.swal2-container').length > 0) {
                    return;
                }
                const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
                if (tag === 'input' || tag === 'textarea' || tag === 'select') {
                    return;
                }

                const key = e.key.toLowerCase();
                if (e.key === 'ArrowRight' && currentQuestionId < totalQuestions) {
                    loadQuestion(currentQuestionId + 1);
                } else if (e.key === 'ArrowLeft' && currentQuestionId > 1) {
                    loadQuestion(currentQuestionId - 1);
                } else if (key === 'f') {
                    toggleFlagCurrent();
                } else if (['1', '2', '3', '4'].includes(key)) {
                    const idx = Number(key) - 1;
                    const radio = document.getElementById('opt' + idx);
                    if (radio) {
                        radio.checked = true;
                        $(radio).trigger('change');
                    }
                } else if (['a', 'b', 'c', 'd'].includes(key)) {
                    const idx = ['a', 'b', 'c', 'd'].indexOf(key);
                    const radio = document.getElementById('opt' + idx);
                    if (radio) {
                        radio.checked = true;
                        $(radio).trigger('change');
                    }
                }
            });
        });

        // Calculator Logic
        let calcExpression = '';
        function updateCalcDisplay() {
            document.getElementById('calc-display').innerText = calcExpression || '0';
        }
        function appendCalc(val) {
            calcExpression += val;
            updateCalcDisplay();
        }
        function backspaceCalc() {
            calcExpression = calcExpression.slice(0, -1);
            updateCalcDisplay();
        }
        function clearCalc() {
            calcExpression = '';
            updateCalcDisplay();
        }
        function calculateResult() {
            try {
                if (!/^[0-9+\-*/().\s]+$/.test(calcExpression)) {
                    throw new Error('Invalid');
                }
                const result = new Function('return ' + calcExpression)();
                calcExpression = Number.isFinite(result) ? String(result) : 'Error';
                updateCalcDisplay();
            } catch (e) {
                calcExpression = 'Error';
                updateCalcDisplay();
                setTimeout(clearCalc, 1200);
            }
        }
    </script>
</body>

</html>
