<?php

// mock/sync_engine.php

require_once 'db.php';
$config = require 'sync_config.php';

function cms_api_call($endpoint, $method = 'GET', $data = null)
{
    $config = require 'sync_config.php';
    $url = rtrim($config['cms_url'], '/').'/api/'.ltrim($endpoint, '/');

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer '.$config['api_token'],
        'Accept: application/json',
        'Content-Type: application/json',
    ]);

    if ($data) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'code' => $httpCode,
        'body' => json_decode($response, true),
        'raw' => $response,
    ];
}

function ensure_sync_schema(PDO $pdo)
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS `exam_students` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `exam_id` int(11) NOT NULL,
            `user_id` int(11) NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `exam_user_unique` (`exam_id`, `user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');

    $colStmt = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'session'");
    if (! $colStmt->fetch()) {
        $pdo->exec('ALTER TABLE `users` ADD COLUMN `session` varchar(25) DEFAULT NULL AFTER `semester`');
    }

    $tables = ['answers', 'dept', 'exam_session', 'exam_setting', 'exam_students', 'exams', 'question', 'sync_logs', 'users'];
    $placeholders = implode(',', array_fill(0, count($tables), '?'));
    $tblStmt = $pdo->prepare("
        SELECT TABLE_NAME, TABLE_COLLATION
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ($placeholders)
    ");
    $tblStmt->execute($tables);

    foreach ($tblStmt->fetchAll(PDO::FETCH_ASSOC) as $tableInfo) {
        $tableName = $tableInfo['TABLE_NAME'];
        $collation = (string) ($tableInfo['TABLE_COLLATION'] ?? '');

        if ($collation !== 'utf8mb4_unicode_ci') {
            $pdo->exec("ALTER TABLE `{$tableName}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
    }

    $ensured = true;
}

function log_sync($type, $status, $message, $details = null)
{
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO sync_logs (type, status, message, details) VALUES (?, ?, ?, ?)');
    $stmt->execute([$type, $status, $message, $details ? json_encode($details) : null]);
}

function sync_programs()
{
    global $pdo;
    ensure_sync_schema($pdo);

    $response = cms_api_call('v1/cbt/programs');

    if ($response['code'] !== 200 || ! is_array($response['body'])) {
        $msg = 'Failed to pull programs from CMS: '.($response['body']['message'] ?? 'Unknown Error');
        log_sync('programs', 'fail', $msg);

        return ['success' => false, 'message' => $msg];
    }

    $programs = $response['body'];
    $stmt = $pdo->prepare('INSERT INTO dept (id, name, code) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), code = VALUES(code)');
    $count = 0;

    foreach ($programs as $program) {
        if (empty($program['id']) || empty($program['name'])) {
            continue;
        }

        $code = strtoupper(substr((string) ($program['acronym'] ?? $program['code'] ?? $program['name']), 0, 20));
        $stmt->execute([
            (int) $program['id'],
            substr((string) $program['name'], 0, 120),
            $code,
        ]);
        $count++;
    }

    log_sync('programs', 'success', "Successfully synced $count programs from CMS.");

    return ['success' => true, 'count' => $count];
}

function pull_exams()
{
    global $pdo;
    ensure_sync_schema($pdo);

    $programSync = sync_programs();
    $response = cms_api_call('v1/cbt/exams');

    if ($response['code'] !== 200) {
        $msg = 'Failed to reach CMS: '.($response['body']['message'] ?? 'Unknown Error');
        log_sync('pull', 'fail', $msg);

        return ['success' => false, 'message' => $msg];
    }

    $exams = $response['body'];
    $count = 0;
    $exam_list = [];

    foreach ($exams as $exam) {
        // Download Package
        $pkgResponse = cms_api_call('v1/cbt/package/'.$exam['uuid']);
        if ($pkgResponse['code'] === 200) {
            $tempZip = 'temp_exam.zip';
            file_put_contents($tempZip, $pkgResponse['raw']);

            $zip = new ZipArchive;
            if ($zip->open($tempZip) === true) {
                $manifest = json_decode($zip->getFromName('manifest.json'), true);
                process_manifest($manifest, $pdo);
                $zip->close();
                unlink($tempZip);
                $count++;
                $exam_list[] = $exam['title'];
            }
        }
    }

    log_sync('pull', 'success', "Successfully pulled $count exam packages.", ['exams' => $exam_list]);
    reconcile_student_levels_from_exams($pdo);

    return [
        'success' => true,
        'count' => $count,
        'programs_synced' => $programSync['count'] ?? 0,
        'programs_warning' => $programSync['success'] ? null : ($programSync['message'] ?? null),
    ];
}

function reconcile_student_levels_from_exams(PDO $pdo, array $userIds = [])
{
    ensure_sync_schema($pdo);

    $params = [];
    $filterSql = '';
    if (! empty($userIds)) {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $filterSql = " AND u.user_id IN ($placeholders)";
        $params = $userIds;
    }

    $sql = "
        UPDATE users u
        JOIN (
            SELECT es.user_id, CAST(MAX(CAST(e.level AS UNSIGNED)) AS CHAR) AS resolved_level
            FROM exam_students es
            JOIN exams e ON e.id = es.exam_id
            WHERE e.level IS NOT NULL AND TRIM(e.level) != '' AND CAST(e.level AS UNSIGNED) > 0
            GROUP BY es.user_id
        ) lvl ON lvl.user_id = u.user_id
        SET u.level = lvl.resolved_level
        WHERE u.role = 'student' AND u.level COLLATE utf8mb4_unicode_ci != lvl.resolved_level COLLATE utf8mb4_unicode_ci{$filterSql}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->rowCount();
}

function process_manifest($data, $pdo)
{
    ensure_sync_schema($pdo);

    // 0. Ensure Exam Program exists in dept
    $exam = $data['exam'];
    if (! empty($exam['program']['id']) && ! empty($exam['program']['name'])) {
        $progStmt = $pdo->prepare('INSERT INTO dept (id, name, code) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), code = VALUES(code)');
        $progStmt->execute([
            (int) $exam['program']['id'],
            substr((string) $exam['program']['name'], 0, 120),
            strtoupper(substr((string) ($exam['program']['acronym'] ?? $exam['program']['name']), 0, 20)),
        ]);
    }

    // 1. Sync Exam Header
    $stmt = $pdo->prepare("INSERT INTO exams (cms_uuid, code, title, time_allowed, number_of_questions, status, open, session, semester, level, dept, description, date) 
                          VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, 'Sync from CMS', ?) 
                          ON DUPLICATE KEY UPDATE title=VALUES(title), code=VALUES(code), time_allowed=VALUES(time_allowed), date=VALUES(date), session=VALUES(session), semester=VALUES(semester), level=VALUES(level), dept=VALUES(dept), number_of_questions=VALUES(number_of_questions)");
    $stmt->execute([
        $exam['uuid'],
        substr($exam['course_code'] ?? $exam['uuid'], 0, 11),  // code is varchar(11)
        $exam['title'],
        $exam['duration'],
        $exam['total_questions'],
        $exam['session'] ?? '2025/2026',
        $exam['semester'] ?? 'First',
        $exam['level'] ?? '100',
        $exam['dept'] ?? 1,
        $exam['exam_date'] ?? null,
    ]);

    $stmtExamId = $pdo->prepare('SELECT id FROM exams WHERE cms_uuid = ?');
    $stmtExamId->execute([$exam['uuid']]);
    $localExamId = (int) $stmtExamId->fetchColumn();

    // 2. Sync Questions
    // Clear existing questions for this exam to prevent duplication
    $pdo->prepare('DELETE FROM question WHERE exam = ?')->execute([$localExamId]);
    foreach ($data['questions'] as $q) {
        $stmt = $pdo->prepare('INSERT INTO question (exam, question, option1, option2, option3, option4, answer) 
                              VALUES (?, ?, ?, ?, ?, ?, ?)');

        $correct = 0;
        foreach ($q['options'] as $idx => $opt) {
            if ($opt['is_correct'] ?? false) {
                $correct = $idx + 1;
                break;
            }
        }

        $stmt->execute([
            $localExamId,
            $q['text'],
            $q['options'][0]['text'] ?? '',
            $q['options'][1]['text'] ?? '',
            $q['options'][2]['text'] ?? '',
            $q['options'][3]['text'] ?? '',
            $correct,
        ]);
    }

    // 3. Sync Students & Per-Exam Eligibility
    $examSemester = $exam['semester'] ?? 'First';
    $examSession = $exam['session'] ?? '2025/2026';
    $stmtCheckWithSession = $pdo->prepare('SELECT user_id FROM users WHERE username = ? AND semester = ? AND session = ?');
    $stmtCheckLegacy = $pdo->prepare('SELECT user_id FROM users WHERE username = ? AND semester = ? AND session IS NULL');
    $stmtInsert = $pdo->prepare("INSERT INTO users (username, fullname, password, dept, level, role, semester, session) VALUES (?, ?, ?, ?, ?, 'student', ?, ?)");
    $stmtUpdate = $pdo->prepare('UPDATE users SET fullname = ?, password = ?, dept = ?, level = ?, session = ? WHERE user_id = ?');
    $pdo->prepare('DELETE FROM exam_students WHERE exam_id = ?')->execute([$localExamId]);
    $stmtEligible = $pdo->prepare('INSERT IGNORE INTO exam_students (exam_id, user_id) VALUES (?, ?)');

    $syncedUserIds = [];
    $courseLevel = trim((string) ($exam['level'] ?? ''));

    foreach ($data['students'] as $s) {
        $studentDept = $s['program_id'] ?? ($exam['dept'] ?? 1);
        $manifestStudentLevel = trim((string) ($s['level'] ?? ''));
        $studentLevel = $courseLevel !== '' ? $courseLevel : ($manifestStudentLevel !== '' ? $manifestStudentLevel : '100');

        $stmtCheckWithSession->execute([$s['matric_no'], $examSemester, $examSession]);
        $localUserId = $stmtCheckWithSession->fetchColumn();

        if (! $localUserId) {
            $stmtCheckLegacy->execute([$s['matric_no'], $examSemester]);
            $localUserId = $stmtCheckLegacy->fetchColumn();
        }

        if ($localUserId) {
            $localUserId = (int) $localUserId;
            $stmtUpdate->execute([$s['name'], $s['pin'], $studentDept, $studentLevel, $examSession, $localUserId]);
        } else {
            $stmtInsert->execute([$s['matric_no'], $s['name'], $s['pin'], $studentDept, $studentLevel, $examSemester, $examSession]);
            $localUserId = (int) $pdo->lastInsertId();
        }

        $stmtEligible->execute([$localExamId, $localUserId]);
        $syncedUserIds[] = $localUserId;
    }

    if (! empty($syncedUserIds)) {
        reconcile_student_levels_from_exams($pdo, $syncedUserIds);
    }
}

function push_results()
{
    global $pdo;

    // Find exams with completed (submitted) results
    $exams = $pdo->query('
        SELECT DISTINCT e.id, e.cms_uuid, e.title 
        FROM exam_session s 
        JOIN exams e ON s.exam = e.id 
        WHERE e.cms_uuid IS NOT NULL AND s.submit_status = 1 AND s.is_synced = 0
    ')->fetchAll();

    $pushed_count = 0;
    $errors = [];

    foreach ($exams as $exam) {
        $results_stmt = $pdo->prepare('SELECT * FROM exam_session WHERE exam = ? AND submit_status = 1 AND is_synced = 0');
        $results_stmt->execute([$exam['id']]);
        $rows = $results_stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            continue;
        }

        $payload = [
            'exam_uuid' => $exam['cms_uuid'],
            'submission_token' => bin2hex(random_bytes(16)),
            'results' => [],
        ];

        $session_ids = [];
        foreach ($rows as $r) {
            // Build real per-question responses from the answers table
            $responses = [];
            $ans_stmt = $pdo->prepare('SELECT * FROM answers WHERE user_id = ? AND exam = ?');
            $ans_stmt->execute([$r['user_id'], $r['exam']]);
            $answers = $ans_stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($answers as $a) {
                $correctIdx = (int) $a['answer'];
                $chosenIdx = (int) $a['user_answer'];

                $responses[] = [
                    'question_number' => $a['question_number'],
                    'question_text' => $a['question'],
                    'correct_option' => $correctIdx,
                    'correct_text' => $a['option'.$correctIdx] ?? 'N/A',
                    'chosen_option' => $chosenIdx,
                    'chosen_text' => $chosenIdx > 0 ? ($a['option'.$chosenIdx] ?? 'N/A') : 'No Answer',
                    'is_correct' => $chosenIdx === $correctIdx,
                ];
            }

            $payload['results'][] = [
                'matric_no' => $r['username'],
                'score_raw' => $r['total_score'],
                'score_percent' => $r['percent_score'],
                'attempt' => $r['attempt_number'] ?? 1,
                'attempt_type' => $r['attempt_type'] ?? 'normal',
                'responses' => $responses,
            ];
            $session_ids[] = $r['session_id'];
        }

        $response = cms_api_call('v1/cbt/results', 'POST', $payload);
        if ($response['code'] === 200) {
            // Mark as synced locally
            $placeholders = implode(',', array_fill(0, count($session_ids), '?'));
            $pdo->prepare("UPDATE exam_session SET is_synced = 1 WHERE session_id IN ($placeholders)")->execute($session_ids);

            $pushed_count += count($session_ids);
            log_sync('push', 'success', 'Pushed '.count($session_ids)." results for {$exam['title']}", ['exam_id' => $exam['id']]);
        } else {
            $msg = "Failed to push results for {$exam['title']}: ".($response['body']['message'] ?? 'Unknown Error');
            log_sync('push', 'fail', $msg, ['payload' => $payload]);
            $errors[] = $msg;
        }
    }

    return [
        'success' => empty($errors),
        'count' => $pushed_count,
        'errors' => $errors,
    ];
}

function purge_local_cbt_data($scope = 'all', $clearProgramsAndLogs = false)
{
    global $pdo;
    ensure_sync_schema($pdo);

    $scope = $scope === 'students_only' ? 'students_only' : 'all';

    try {
        $pdo->beginTransaction();

        $deleted = [];
        $deleted['answers'] = $pdo->exec('DELETE FROM answers');
        $deleted['sessions'] = $pdo->exec('DELETE FROM exam_session');
        $deleted['exam_students'] = $pdo->exec('DELETE FROM exam_students');

        if ($scope === 'all') {
            $deleted['questions'] = $pdo->exec('DELETE FROM question');
            $deleted['exams'] = $pdo->exec('DELETE FROM exams');
        }

        $deleted['students'] = $pdo->exec("DELETE FROM users WHERE role != 'admin'");

        if ($clearProgramsAndLogs) {
            $deleted['programs'] = $pdo->exec('DELETE FROM dept');
            $deleted['logs'] = $pdo->exec('DELETE FROM sync_logs');
        }

        $pdo->commit();

        $summary = $scope === 'all'
            ? 'Master Purge completed (all students, exams, questions, and sessions removed; admin accounts preserved).'
            : 'Student Purge completed (all student records, sessions, and answers removed; exams and admins preserved).';

        log_sync('purge', 'success', $summary, $deleted);

        return [
            'success' => true,
            'message' => $summary,
            'deleted' => $deleted,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $msg = 'Purge failed: '.$e->getMessage();
        try {
            log_sync('purge', 'fail', $msg);
        } catch (Throwable $ignored) {
        }

        return [
            'success' => false,
            'message' => $msg,
        ];
    }
}
