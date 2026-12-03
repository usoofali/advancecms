<?php
require 'admin_auth.php';

// Ensure session column exists when manage_students.php is opened before sync
$hasSessionCol = false;
try {
    $hasSessionCol = (bool) $pdo->query("SHOW COLUMNS FROM `users` LIKE 'session'")->fetch();
} catch (Throwable $e) {
    $hasSessionCol = false;
}

// Handle student PIN/password update
if (isset($_POST['edit_student'])) {
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $password = strtoupper(trim($_POST['password'] ?? ''));

    if ($password !== '' && $user_id > 0) {
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ? AND role = 'student'");
        $stmt->execute([$password, $user_id]);
        $student_msg = ['success' => true, 'message' => 'Student PIN updated successfully.'];
    } else {
        $student_msg = ['success' => false, 'message' => 'Please enter a valid PIN or password.'];
    }
}

// Handle delete student
if (isset($_POST['delete_id'])) {
    $deleteId = (int) $_POST['delete_id'];
    try {
        $pdo->prepare('DELETE FROM exam_students WHERE user_id = ?')->execute([$deleteId]);
    } catch (Throwable $e) {
        // Ignore if table not created yet
    }
    $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ? AND role = 'student'");
    $stmt->execute([$deleteId]);
    $student_msg = ['success' => true, 'message' => 'Student record deleted.'];
}

// Fetch Programs / Departments and Dynamic Filters
$departments = $pdo->query('SELECT id, name, code FROM dept ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);
$dbLevels = $pdo->query("SELECT DISTINCT level FROM users WHERE role = 'student' AND level IS NOT NULL AND level != '' ORDER BY CAST(level AS UNSIGNED), level ASC")->fetchAll(PDO::FETCH_COLUMN);
$semesters = $pdo->query("SELECT DISTINCT semester FROM users WHERE role = 'student' AND semester IS NOT NULL AND semester != '' ORDER BY semester ASC")->fetchAll(PDO::FETCH_COLUMN);
$sessions = [];
if ($hasSessionCol) {
    $sessions = $pdo->query("SELECT DISTINCT session FROM users WHERE role = 'student' AND session IS NOT NULL AND session != '' ORDER BY session DESC")->fetchAll(PDO::FETCH_COLUMN);
}

$students = $pdo->query("
    SELECT u.*, d.code AS dept_code, d.name AS dept_name
    FROM users u
    LEFT JOIN dept d ON u.dept = d.id
    WHERE u.role = 'student'
    ORDER BY u.username ASC, u.user_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$uniqueUsernames = [];
foreach ($students as $st) {
    $uniqueUsernames[strtoupper($st['username'])] = true;
}

require 'admin_layout.php';
?>

<div class="page-header">
    <div class="page-title">
        <h2>Student Management</h2>
        <p>View synchronized student records across sessions/semesters and update exam PINs when needed.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge rounded-pill badge-soft-secondary px-3 py-2">
            <?php echo count($uniqueUsernames); ?> Unique &middot; <?php echo count($students); ?> Records
        </span>
        <a href="sync_manager.php#master-purge" class="btn btn-outline-danger rounded-pill px-3 fw-bold">
            Master Purge
        </a>
        <a href="sync_manager.php" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
            Sync from CMS
        </a>
    </div>
</div>

<!-- Filters -->
<div class="glass-card mb-4">
    <div class="row g-3">
        <div class="col-md-3">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Search Students</label>
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 rounded-start-pill ps-3">
                    <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </span>
                <input type="text" id="studentSearch" class="form-control border-start-0 rounded-end-pill py-2"
                    placeholder="Name or admission number...">
            </div>
        </div>
        <div class="col-md-2">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Program</label>
            <select id="deptFilter" class="form-select rounded-pill py-2">
                <option value="">All Programs</option>
                <?php foreach ($departments as $d) { ?>
                    <option value="<?php echo (int) $d['id']; ?>">
                        <?php echo htmlspecialchars($d['code']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Level</label>
            <select id="levelFilter" class="form-select rounded-pill py-2">
                <option value="">All Levels</option>
                <?php foreach ($dbLevels as $lvl) {
                    $lvlLabel = is_numeric($lvl) ? $lvl.' Level' : $lvl;
                    ?>
                    <option value="<?php echo htmlspecialchars($lvl); ?>">
                        <?php echo htmlspecialchars($lvlLabel); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Session</label>
            <select id="sessionFilter" class="form-select rounded-pill py-2">
                <option value="">All Sessions</option>
                <?php foreach ($sessions as $sess) { ?>
                    <option value="<?php echo htmlspecialchars($sess); ?>">
                        <?php echo htmlspecialchars($sess); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Semester</label>
            <select id="semesterFilter" class="form-select rounded-pill py-2">
                <option value="">All Semesters</option>
                <?php foreach ($semesters as $sem) { ?>
                    <option value="<?php echo htmlspecialchars($sem); ?>">
                        <?php echo htmlspecialchars($sem); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-1 d-flex align-items-end">
            <button id="resetFilters" class="btn btn-light w-100 rounded-pill py-2 border fw-bold text-muted">Reset</button>
        </div>
    </div>
</div>

<!-- Student Table -->
<div class="glass-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="studentTable">
            <thead>
                <tr>
                    <th>Student Info</th>
                    <th>Program &amp; Level</th>
                    <th>Session &amp; Semester</th>
                    <th>Exam PIN</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $s) {
                    $deptCode = $s['dept_code'] ?: 'N/A';
                    $lvlLabel = is_numeric($s['level']) ? $s['level'].' Level' : $s['level'];
                    $sessVal = $hasSessionCol ? ($s['session'] ?? '') : '';
                    $semVal = $s['semester'] ?? 'First';
                    ?>
                    <tr class="student-row"
                        data-search="<?php echo htmlspecialchars(strtolower($s['fullname'].' '.$s['username'].' '.$deptCode)); ?>"
                        data-dept="<?php echo htmlspecialchars((string) $s['dept']); ?>"
                        data-level="<?php echo htmlspecialchars((string) $s['level']); ?>"
                        data-session="<?php echo htmlspecialchars((string) $sessVal); ?>"
                        data-semester="<?php echo htmlspecialchars((string) $semVal); ?>">
                        <td>
                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($s['fullname']); ?></div>
                            <div class="x-small text-muted"><?php echo htmlspecialchars($s['username']); ?></div>
                        </td>
                        <td>
                            <span class="badge rounded-pill badge-soft-primary me-1"><?php echo htmlspecialchars($deptCode); ?></span>
                            <span class="badge rounded-pill badge-soft-secondary"><?php echo htmlspecialchars($lvlLabel); ?></span>
                        </td>
                        <td>
                            <div class="small fw-600"><?php echo htmlspecialchars($sessVal !== '' ? $sessVal : 'Legacy / Unset'); ?></div>
                            <div class="x-small text-muted"><?php echo htmlspecialchars($semVal); ?> Semester</div>
                        </td>
                        <td>
                            <div class="d-inline-flex align-items-center gap-2">
                                <code class="text-primary fw-bold pin-display" data-pin="<?php echo htmlspecialchars($s['password']); ?>">••••••</code>
                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 py-0 x-small toggle-pin-btn" title="Show/Hide PIN">
                                    Show
                                </button>
                            </div>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 edit-btn"
                                    data-id="<?php echo (int) $s['user_id']; ?>"
                                    data-name="<?php echo htmlspecialchars($s['fullname']); ?>"
                                    data-user="<?php echo htmlspecialchars($s['username']); ?>"
                                    data-pass="<?php echo htmlspecialchars($s['password']); ?>"
                                    data-program="<?php echo htmlspecialchars($deptCode.' · '.$lvlLabel); ?>"
                                    data-term="<?php echo htmlspecialchars(($sessVal !== '' ? $sessVal : 'Legacy').' · '.$semVal.' Semester'); ?>">
                                    Change PIN
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 delete-btn"
                                    data-id="<?php echo (int) $s['user_id']; ?>"
                                    data-name="<?php echo htmlspecialchars($s['fullname']); ?>">
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
                <tr id="noResults" style="display: none;">
                    <td colspan="5" class="text-center py-5">
                        <div class="text-muted opacity-75">
                            <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" class="mb-2 opacity-50">
                                <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            <h5>No students found</h5>
                            <p class="small mb-0">Try adjusting your filters or pull exam packages from CMS Sync.</p>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 border-top pt-3 px-2">
        <div class="small text-muted" id="paginationInfo">Showing 0 to 0 of 0 entries</div>
        <nav aria-label="Page navigation">
            <ul class="pagination pagination-sm mb-0" id="pagination-controls"></ul>
        </nav>
    </div>
</div>

<!-- Change Student PIN Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 bg-light rounded-top-4 px-4 py-3">
                <h5 class="modal-title fw-bold mb-0">Change Student PIN / Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="modal-body p-4">
                    <div class="p-3 rounded-3 bg-light border mb-3">
                        <div class="fw-bold text-dark" id="edit_fullname_text"></div>
                        <div class="x-small text-muted" id="edit_username_text"></div>
                        <div class="x-small text-muted mt-1" id="edit_meta_text"></div>
                    </div>
                    <div class="mb-2">
                        <label class="x-small fw-bold text-uppercase text-muted mb-1" for="edit_password">New Exam PIN / Password</label>
                        <input type="text" name="password" id="edit_password" class="form-control rounded-pill py-2 fw-bold" required>
                        <div class="form-text x-small">Student profile details are managed by CMS Sync; only the PIN/password is updated locally.</div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 px-4 pb-4">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_student" class="btn btn-primary rounded-pill px-4 fw-bold">Update PIN</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="deleteForm" method="POST" style="display:none;">
    <input type="hidden" name="delete_id" id="deleteId">
</form>

</main>
</div>

<script src="bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function () {
    <?php if (isset($student_msg)) { ?>
        Swal.fire({
            icon: '<?php echo $student_msg['success'] ? 'success' : 'error'; ?>',
            title: '<?php echo $student_msg['success'] ? 'Success' : 'Error'; ?>',
            text: '<?php echo addslashes($student_msg['message']); ?>'
        });
    <?php } ?>

    let currentPage = 1;
    const pageSize = 15;
    let visibleRows = [];

    function updatePagination() {
        const totalItems = visibleRows.length;
        const totalPages = Math.ceil(totalItems / pageSize);
        if (currentPage > totalPages) currentPage = totalPages || 1;
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        $('.student-row').hide();
        visibleRows.slice(start, end).forEach(row => $(row).show());
        const displayStart = totalItems === 0 ? 0 : start + 1;
        const displayEnd = Math.min(end, totalItems);
        $('#paginationInfo').text(`Showing ${displayStart} to ${displayEnd} of ${totalItems} entries`);

        let paginationHtml = `<li class="page-item ${currentPage === 1 ? 'disabled' : ''}"><a class="page-link rounded-pill px-3 me-1" href="#" data-page="${currentPage - 1}">Prev</a></li>`;

        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) {
                paginationHtml += `<li class="page-item ${currentPage === i ? 'active' : ''}"><a class="page-link rounded-pill px-3 me-1" href="#" data-page="${i}">${i}</a></li>`;
            }
        } else {
            paginationHtml += `<li class="page-item ${currentPage === 1 ? 'active' : ''}"><a class="page-link rounded-pill px-3 me-1" href="#" data-page="1">1</a></li>`;
            let startPage = Math.max(2, currentPage - 1);
            let endPage = Math.min(totalPages - 1, currentPage + 1);
            if (currentPage <= 3) endPage = 4;
            if (currentPage >= totalPages - 2) startPage = totalPages - 3;
            if (startPage > 2) paginationHtml += `<li class="page-item disabled"><span class="page-link px-2">...</span></li>`;
            for (let i = startPage; i <= endPage; i++) {
                paginationHtml += `<li class="page-item ${currentPage === i ? 'active' : ''}"><a class="page-link rounded-pill px-3 me-1" href="#" data-page="${i}">${i}</a></li>`;
            }
            if (endPage < totalPages - 1) paginationHtml += `<li class="page-item disabled"><span class="page-link px-2">...</span></li>`;
            paginationHtml += `<li class="page-item ${currentPage === totalPages ? 'active' : ''}"><a class="page-link rounded-pill px-3 me-1" href="#" data-page="${totalPages}">${totalPages}</a></li>`;
        }

        paginationHtml += `<li class="page-item ${currentPage === totalPages || totalPages === 0 ? 'disabled' : ''}"><a class="page-link rounded-pill px-3" href="#" data-page="${currentPage + 1}">Next</a></li>`;
        $('#pagination-controls').html(paginationHtml);
    }

    function filterStudents() {
        const searchTerm = String($('#studentSearch').val() || '').toLowerCase();
        const deptFilter = String($('#deptFilter').val() || '');
        const levelFilter = String($('#levelFilter').val() || '');
        const sessionFilter = String($('#sessionFilter').val() || '');
        const semesterFilter = String($('#semesterFilter').val() || '');

        visibleRows = [];
        $('.student-row').each(function () {
            const row = $(this);
            const searchData = String(row.attr('data-search') || '');
            const rowDept = String(row.attr('data-dept') || '');
            const rowLevel = String(row.attr('data-level') || '');
            const rowSession = String(row.attr('data-session') || '');
            const rowSemester = String(row.attr('data-semester') || '');

            const matchesSearch = searchData.includes(searchTerm);
            const matchesDept = deptFilter === '' || rowDept === deptFilter;
            const matchesLevel = levelFilter === '' || rowLevel === levelFilter;
            const matchesSession = sessionFilter === '' || rowSession === sessionFilter;
            const matchesSemester = semesterFilter === '' || rowSemester.toLowerCase() === semesterFilter.toLowerCase();

            if (matchesSearch && matchesDept && matchesLevel && matchesSession && matchesSemester) {
                visibleRows.push(this);
            }
        });

        if (visibleRows.length === 0) {
            $('#noResults').show();
            $('.student-row').hide();
        } else {
            $('#noResults').hide();
        }
        currentPage = 1;
        updatePagination();
    }

    $(document).on('click', '.page-link', function (e) {
        e.preventDefault();
        const page = parseInt($(this).data('page'));
        if (page && page !== currentPage) {
            currentPage = page;
            updatePagination();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    $('#studentSearch').on('input', filterStudents);
    $('#deptFilter, #levelFilter, #sessionFilter, #semesterFilter').on('change', filterStudents);
    $('#resetFilters').on('click', function () {
        $('#studentSearch').val('');
        $('#deptFilter, #levelFilter, #sessionFilter, #semesterFilter').val('');
        filterStudents();
    });

    $(document).on('click', '.toggle-pin-btn', function () {
        const btn = $(this);
        const display = btn.siblings('.pin-display');
        const isMasked = display.text().includes('•');
        if (isMasked) {
            display.text(display.attr('data-pin'));
            btn.text('Hide');
        } else {
            display.text('••••••');
            btn.text('Show');
        }
    });

    $(document).on('click', '.delete-btn', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');
        Swal.fire({
            title: 'Delete student?',
            text: `Are you sure you want to delete ${name}? This action cannot be undone.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Yes, delete'
        }).then((result) => {
            if (result.isConfirmed) {
                $('#deleteId').val(id);
                $('#deleteForm').submit();
            }
        });
    });

    $(document).on('click', '.edit-btn', function () {
        const btn = $(this);
        $('#edit_user_id').val(btn.attr('data-id'));
        $('#edit_fullname_text').text(btn.attr('data-name'));
        $('#edit_username_text').text(btn.attr('data-user'));
        $('#edit_meta_text').text(btn.attr('data-program') + ' · ' + btn.attr('data-term'));
        $('#edit_password').val(btn.attr('data-pass'));
        $('#editStudentModal').modal('show');
    });

    filterStudents();
});
</script>
</body>
</html>
