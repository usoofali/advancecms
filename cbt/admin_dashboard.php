<?php
require 'admin_auth.php';

// Logo upload logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_logo'])) {
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $tmpName = $_FILES['logo']['tmp_name'];
        $type = mime_content_type($tmpName);
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if (in_array($type, $allowedTypes)) {
            $destPath = __DIR__.'/asset/logo.jpg';
            if (! is_dir(__DIR__.'/asset')) {
                mkdir(__DIR__.'/asset', 0777, true);
            }

            $image = false;
            switch ($type) {
                case 'image/jpeg':
                    $image = @imagecreatefromjpeg($tmpName);
                    break;
                case 'image/png':
                    $image = @imagecreatefrompng($tmpName);
                    break;
                case 'image/gif':
                    $image = @imagecreatefromgif($tmpName);
                    break;
                case 'image/webp':
                    $image = @imagecreatefromwebp($tmpName);
                    break;
            }

            if ($image !== false) {
                if ($type !== 'image/jpeg') {
                    $bg = imagecreatetruecolor(imagesx($image), imagesy($image));
                    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
                    imagecopy($bg, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
                    imagedestroy($image);
                    $image = $bg;
                }

                imagejpeg($image, $destPath, 90);
                imagedestroy($image);
                $success_msg = 'Logo updated successfully.';
            } else {
                $error_msg = 'Failed to process the image.';
            }
        } else {
            $error_msg = 'Invalid file type. Please upload an image (JPG, PNG, GIF, WEBP).';
        }
    } else {
        $error_msg = 'Error uploading file. Please try again.';
    }
}

// Fetch Dashboard KPIs
$exams_count = (int) $pdo->query('SELECT COUNT(*) FROM exams')->fetchColumn();
$active_exams_count = (int) $pdo->query('SELECT COUNT(*) FROM exams WHERE status = 0')->fetchColumn();
$hidden_exams_count = max(0, $exams_count - $active_exams_count);

$active_sessions = (int) $pdo->query('SELECT COUNT(*) FROM exam_session WHERE submit_status = 0 AND stop_at > NOW()')->fetchColumn();
$submitted_results_count = (int) $pdo->query('SELECT COUNT(*) FROM exam_session WHERE submit_status = 1')->fetchColumn();
$pending_results_count = (int) $pdo->query('SELECT COUNT(*) FROM exam_session s JOIN exams e ON s.exam = e.id WHERE e.cms_uuid IS NOT NULL AND s.submit_status = 1 AND s.is_synced = 0')->fetchColumn();

$unique_students_count = (int) $pdo->query("SELECT COUNT(DISTINCT username) FROM users WHERE role = 'student'")->fetchColumn();
$student_records_count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
$programs_count = (int) $pdo->query('SELECT COUNT(*) FROM dept')->fetchColumn();

$recent_exams = $pdo->query('
    SELECT e.*, d.code AS dept_code
    FROM exams e
    LEFT JOIN dept d ON e.dept = d.id
    ORDER BY e.id DESC
    LIMIT 6
')->fetchAll(PDO::FETCH_ASSOC);

$last_sync = null;
try {
    $last_sync = $pdo->query('SELECT * FROM sync_logs ORDER BY created_at DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $last_sync = null;
}

require 'admin_layout.php';
?>

<div class="page-header">
    <div class="page-title">
        <h2>Admin Dashboard</h2>
        <p>Overview of synced examinations, live test sessions, and portal synchronization.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="sync_manager.php" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
            CMS Sync Hub
        </a>
    </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card d-flex align-items-start justify-content-between gap-3">
            <div>
                <div class="x-small text-uppercase fw-bold text-muted mb-1">Examinations</div>
                <div class="h2 fw-800 mb-1"><?php echo $exams_count; ?></div>
                <div class="x-small text-muted">
                    <span class="text-success fw-bold"><?php echo $active_exams_count; ?> Active</span>
                    &middot; <?php echo $hidden_exams_count; ?> Hidden
                </div>
            </div>
            <div class="kpi-icon badge-soft-primary">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                    <rect x="9" y="3" width="6" height="4" rx="1"></rect>
                </svg>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card d-flex align-items-start justify-content-between gap-3">
            <div>
                <div class="x-small text-uppercase fw-bold text-muted mb-1">Live Sessions</div>
                <div class="h2 fw-800 text-success mb-1"><?php echo $active_sessions; ?></div>
                <div class="x-small text-muted">Currently writing now</div>
            </div>
            <div class="kpi-icon badge-soft-success">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 7v5l3 3"></path>
                </svg>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card d-flex align-items-start justify-content-between gap-3">
            <div>
                <div class="x-small text-uppercase fw-bold text-muted mb-1">Students</div>
                <div class="h2 fw-800 text-info mb-1"><?php echo $unique_students_count; ?></div>
                <div class="x-small text-muted"><?php echo $student_records_count; ?> session records &middot; <?php echo $programs_count; ?> programs</div>
            </div>
            <div class="kpi-icon badge-soft-info">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                </svg>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card d-flex align-items-start justify-content-between gap-3">
            <div>
                <div class="x-small text-uppercase fw-bold text-muted mb-1">Results Sync</div>
                <div class="h2 fw-800 <?php echo $pending_results_count > 0 ? 'text-warning' : 'text-success'; ?> mb-1">
                    <?php echo $pending_results_count; ?>
                </div>
                <div class="x-small text-muted">Pending push &middot; <?php echo $submitted_results_count; ?> total</div>
            </div>
            <div class="kpi-icon <?php echo $pending_results_count > 0 ? 'badge-soft-warning' : 'badge-soft-success'; ?>">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
                </svg>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="glass-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Recent Examinations</h5>
                    <div class="x-small text-muted">Latest packages synced to this lab server</div>
                </div>
                <a href="manage_exams.php" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-bold">View All Exams</a>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Examination</th>
                            <th>Program &amp; Level</th>
                            <th>Specs</th>
                            <th>Date</th>
                            <th class="text-end">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_exams as $exam) {
                            $lvlText = is_numeric($exam['level']) ? $exam['level'].' Level' : $exam['level'];
                            $dateText = ! empty($exam['date']) ? date('M d, Y', strtotime($exam['date'])) : 'Unscheduled';
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($exam['code']); ?></div>
                                    <div class="x-small text-muted text-truncate" style="max-width: 240px;">
                                        <?php echo htmlspecialchars($exam['title']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge rounded-pill badge-soft-primary me-1"><?php echo htmlspecialchars($exam['dept_code'] ?: 'GEN'); ?></span>
                                    <span class="badge rounded-pill badge-soft-secondary"><?php echo htmlspecialchars($lvlText); ?></span>
                                </td>
                                <td class="x-small text-muted">
                                    <div><?php echo (int) $exam['number_of_questions']; ?> Qs</div>
                                    <div><?php echo (int) $exam['time_allowed']; ?> mins</div>
                                </td>
                                <td class="small text-muted"><?php echo htmlspecialchars($dateText); ?></td>
                                <td class="text-end">
                                    <span class="badge rounded-pill <?php echo $exam['status'] == 0 ? 'badge-soft-success' : 'badge-soft-danger'; ?>">
                                        <?php echo $exam['status'] == 0 ? 'Active' : 'Hidden'; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php } ?>
                        <?php if (empty($recent_exams)) { ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted small">
                                    No examinations synced yet. Visit <b>CMS Sync</b> to pull exams from the portal.
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4 d-flex flex-column gap-4">
        <div class="glass-card">
            <h5 class="fw-bold mb-3">Quick Actions</h5>
            <div class="d-grid gap-2">
                <a href="sync_manager.php" class="btn btn-light py-2 px-3 border rounded-3 text-start d-flex align-items-center justify-content-between">
                    <span class="d-flex align-items-center gap-3">
                        <span class="badge-soft-warning p-2 rounded-3">
                            <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"></path>
                            </svg>
                        </span>
                        <span class="fw-600 small">Sync Programs &amp; Exams</span>
                    </span>
                    <span class="text-muted small">&rsaquo;</span>
                </a>
                <a href="manage_exams.php" class="btn btn-light py-2 px-3 border rounded-3 text-start d-flex align-items-center justify-content-between">
                    <span class="d-flex align-items-center gap-3">
                        <span class="badge-soft-primary p-2 rounded-3">
                            <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                            </svg>
                        </span>
                        <span class="fw-600 small">Manage Examinations</span>
                    </span>
                    <span class="text-muted small">&rsaquo;</span>
                </a>
                <a href="manage_sessions.php" class="btn btn-light py-2 px-3 border rounded-3 text-start d-flex align-items-center justify-content-between">
                    <span class="d-flex align-items-center gap-3">
                        <span class="badge-soft-success p-2 rounded-3">
                            <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="9"></circle>
                                <path d="M12 7v5l3 3"></path>
                            </svg>
                        </span>
                        <span class="fw-600 small">Monitor Live Sessions</span>
                    </span>
                    <span class="text-muted small">&rsaquo;</span>
                </a>
                <a href="manage_results.php" class="btn btn-light py-2 px-3 border rounded-3 text-start d-flex align-items-center justify-content-between">
                    <span class="d-flex align-items-center gap-3">
                        <span class="badge-soft-info p-2 rounded-3">
                            <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10"></path>
                            </svg>
                        </span>
                        <span class="fw-600 small">View &amp; Audit Results</span>
                    </span>
                    <span class="text-muted small">&rsaquo;</span>
                </a>
                <a href="manage_students.php" class="btn btn-light py-2 px-3 border rounded-3 text-start d-flex align-items-center justify-content-between">
                    <span class="d-flex align-items-center gap-3">
                        <span class="badge-soft-secondary p-2 rounded-3">
                            <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                            </svg>
                        </span>
                        <span class="fw-600 small">Manage Students</span>
                    </span>
                    <span class="text-muted small">&rsaquo;</span>
                </a>
            </div>

            <?php if ($last_sync) { ?>
                <div class="mt-3 p-3 rounded-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="x-small fw-bold text-uppercase text-muted">Last Sync Event</span>
                        <span class="badge rounded-pill <?php echo $last_sync['status'] === 'success' ? 'badge-soft-success' : 'badge-soft-danger'; ?>">
                            <?php echo htmlspecialchars(strtoupper($last_sync['type'].' · '.$last_sync['status'])); ?>
                        </span>
                    </div>
                    <div class="x-small text-dark text-truncate"><?php echo htmlspecialchars($last_sync['message']); ?></div>
                    <div class="x-small text-muted mt-1"><?php echo date('M d, Y H:i', strtotime($last_sync['created_at'])); ?></div>
                </div>
            <?php } ?>
        </div>

        <div class="glass-card">
            <h6 class="fw-bold mb-3">Institution Logo</h6>
            <?php if (isset($success_msg)) { ?>
                <div class="alert alert-success py-2 px-3 mb-3 x-small"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php } ?>
            <?php if (isset($error_msg)) { ?>
                <div class="alert alert-danger py-2 px-3 mb-3 x-small"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php } ?>
            <div class="d-flex align-items-center gap-3 mb-3">
                <img id="logoPreview" src="asset/logo.jpg?v=<?php echo @filemtime(__DIR__.'/asset/logo.jpg') ?: time(); ?>" alt="Current Logo" class="rounded-3 border" style="width: 56px; height: 56px; object-fit: cover;">
                <div class="x-small text-muted">Displayed on student login, admin login, and sidebar navigation.</div>
            </div>
            <form action="" method="post" enctype="multipart/form-data" class="d-flex flex-column gap-2">
                <input type="file" name="logo" id="logoFileInput" accept="image/*" class="form-control form-control-sm" required>
                <button type="submit" name="update_logo" class="btn btn-sm btn-primary fw-bold rounded-3">Upload New Logo</button>
            </form>
        </div>
    </div>
</div>

</main>
</div>

<script src="bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
    document.getElementById('logoFileInput').addEventListener('change', function (e) {
        var file = e.target.files && e.target.files[0];
        if (!file) return;
        var reader = new FileReader();
        reader.onload = function (ev) {
            document.getElementById('logoPreview').src = ev.target.result;
        };
        reader.readAsDataURL(file);
    });
</script>
</body>

</html>
