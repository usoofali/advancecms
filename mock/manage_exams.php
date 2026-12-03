<?php
require 'admin_auth.php';

// Handle Status Toggle (MUST HAPPEN BEFORE ANY HTML OUTPUT)
if (isset($_GET['toggle_status']) && isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $stmt = $pdo->prepare('UPDATE exams SET status = 1 - status WHERE id = ?');
    $stmt->execute([$id]);
    header('Location: manage_exams.php?success=status_updated');
    exit();
}

// Handle Delete (MUST HAPPEN BEFORE ANY HTML OUTPUT)
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $pdo->prepare('DELETE FROM question WHERE exam = ?')->execute([$id]);
    try {
        $pdo->prepare('DELETE FROM exam_students WHERE exam_id = ?')->execute([$id]);
    } catch (Throwable $e) {
        // exam_students may not exist before first sync
    }
    $pdo->prepare('DELETE FROM exams WHERE id = ?')->execute([$id]);
    header('Location: manage_exams.php?success=exam_deleted');
    exit();
}

// Fetch exams with program code and eligible count
try {
    $exams = $pdo->query('
        SELECT e.*, d.code AS dept_code, d.name AS dept_name,
               (SELECT COUNT(*) FROM exam_students es WHERE es.exam_id = e.id) AS eligible_count
        FROM exams e
        LEFT JOIN dept d ON e.dept = d.id
        ORDER BY e.status ASC, e.id DESC
    ')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exams = $pdo->query('
        SELECT e.*, d.code AS dept_code, d.name AS dept_name, 0 AS eligible_count
        FROM exams e
        LEFT JOIN dept d ON e.dept = d.id
        ORDER BY e.status ASC, e.id DESC
    ')->fetchAll(PDO::FETCH_ASSOC);
}

$dept_rows = $pdo->query('SELECT id, code, name FROM dept ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);
$dept_map = array_column($dept_rows, 'code', 'id');

$levels = $pdo->query("SELECT DISTINCT level FROM exams WHERE level IS NOT NULL AND level != '' ORDER BY CAST(level AS UNSIGNED), level ASC")->fetchAll(PDO::FETCH_COLUMN);

$total_exams = count($exams);
$active_exams = 0;
foreach ($exams as $ex) {
    if ((int) $ex['status'] === 0) {
        $active_exams++;
    }
}
$hidden_exams = $total_exams - $active_exams;

require 'admin_layout.php';
?>

<div class="page-header">
    <div class="page-title">
        <h2>Manage Examinations</h2>
        <p>Control visibility, review synced exam details, and export question banks.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge rounded-pill badge-soft-secondary px-3 py-2">Total: <?php echo $total_exams; ?></span>
        <span class="badge rounded-pill badge-soft-success px-3 py-2">Active: <?php echo $active_exams; ?></span>
        <span class="badge rounded-pill badge-soft-danger px-3 py-2">Hidden: <?php echo $hidden_exams; ?></span>
        <a href="sync_manager.php" class="btn btn-primary fw-bold px-4 py-2 rounded-pill shadow-sm ms-md-2">
            Sync from CMS
        </a>
    </div>
</div>

<div class="glass-card mb-4">
    <div class="row g-3">
        <div class="col-md-4">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Search Examinations</label>
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 rounded-start-pill ps-3">
                    <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </span>
                <input type="text" id="examSearch" class="form-control border-start-0 rounded-end-pill py-2" placeholder="Search code, title, session...">
            </div>
        </div>
        <div class="col-md-3">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Program / Dept</label>
            <select id="deptFilter" class="form-select rounded-pill py-2">
                <option value="">All Programs</option>
                <?php foreach ($dept_rows as $dept) { ?>
                    <option value="<?php echo (int) $dept['id']; ?>">
                        <?php echo htmlspecialchars($dept['code'].' - '.$dept['name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Level</label>
            <select id="levelFilter" class="form-select rounded-pill py-2">
                <option value="">All Levels</option>
                <?php foreach ($levels as $lvl) {
                    $lvlLabel = is_numeric($lvl) ? $lvl.' Level' : $lvl;
                    ?>
                    <option value="<?php echo htmlspecialchars($lvl); ?>">
                        <?php echo htmlspecialchars($lvlLabel); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Visibility</label>
            <select id="statusFilter" class="form-select rounded-pill py-2">
                <option value="">All</option>
                <option value="active">Active</option>
                <option value="hidden">Hidden</option>
            </select>
        </div>
        <div class="col-md-1 d-flex align-items-end">
            <button id="resetFilters" class="btn btn-light w-100 rounded-pill py-2 border fw-bold text-muted" title="Reset Filters">Reset</button>
        </div>
    </div>
</div>

<div class="glass-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="examsTable">
            <thead>
                <tr>
                    <th>Exam Details</th>
                    <th>Term &amp; Eligibility</th>
                    <th>Configuration</th>
                    <th>Date</th>
                    <th>Visibility</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($exams as $exam) {
                    $deptCode = $exam['dept_code'] ?: ($dept_map[$exam['dept']] ?? 'GEN');
                    $deptName = $exam['dept_name'] ?: 'General';
                    $lvlLabel = is_numeric($exam['level']) ? $exam['level'].' Level' : $exam['level'];
                    $isActive = (int) $exam['status'] === 0;
                    $dateText = ! empty($exam['date']) ? date('M d, Y', strtotime($exam['date'])) : 'Not scheduled';
                    $searchBlob = strtolower(trim($exam['code'].' '.$exam['title'].' '.$deptCode.' '.$exam['session'].' '.$exam['semester']));
                    ?>
                <tr class="exam-row"
                    data-dept="<?php echo htmlspecialchars((string) $exam['dept']); ?>"
                    data-level="<?php echo htmlspecialchars((string) $exam['level']); ?>"
                    data-status="<?php echo $isActive ? 'active' : 'hidden'; ?>"
                    data-search="<?php echo htmlspecialchars($searchBlob); ?>">
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <div class="badge-soft-primary px-3 py-2 rounded-3 fw-bold small">
                                <?php echo htmlspecialchars($exam['code']); ?>
                            </div>
                            <div>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($exam['title']); ?></div>
                                <div class="x-small text-muted mt-1">
                                    <span class="badge rounded-pill badge-soft-secondary me-1"><?php echo htmlspecialchars($deptCode); ?></span>
                                    <span><?php echo htmlspecialchars($lvlLabel); ?></span>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="small fw-600">
                            <?php echo htmlspecialchars(($exam['session'] ?: 'N/A').' · '.($exam['semester'] ?: 'N/A')); ?>
                        </div>
                        <div class="x-small text-muted">
                            <?php if (! empty($exam['cms_uuid'])) { ?>
                                <span class="text-primary fw-600"><?php echo (int) $exam['eligible_count']; ?> synced students</span>
                            <?php } else { ?>
                                <span>Local exam</span>
                            <?php } ?>
                        </div>
                    </td>
                    <td>
                        <div class="small fw-600"><?php echo (int) $exam['time_allowed']; ?> Mins</div>
                        <div class="x-small text-muted"><?php echo (int) $exam['number_of_questions']; ?> Questions</div>
                    </td>
                    <td class="small text-muted">
                        <?php echo htmlspecialchars($dateText); ?>
                    </td>
                    <td>
                        <div class="form-check form-switch p-0 d-flex align-items-center gap-2 m-0">
                            <input class="form-check-input status-toggle ms-0" type="checkbox" role="switch"
                                data-id="<?php echo (int) $exam['id']; ?>"
                                <?php echo $isActive ? 'checked' : ''; ?>
                                style="cursor: pointer; width: 40px; height: 20px;">
                            <span class="x-small fw-bold <?php echo $isActive ? 'text-success' : 'text-danger'; ?>">
                                <?php echo $isActive ? 'Active' : 'Hidden'; ?>
                            </span>
                        </div>
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-light btn-sm rounded-pill px-3 fw-bold border" type="button" data-bs-toggle="dropdown">
                                Actions
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2">
                                <li>
                                    <button type="button" class="dropdown-item py-2 rounded-3 view-exam-btn"
                                        data-code="<?php echo htmlspecialchars($exam['code']); ?>"
                                        data-title="<?php echo htmlspecialchars($exam['title']); ?>"
                                        data-program="<?php echo htmlspecialchars($deptCode.' — '.$deptName); ?>"
                                        data-level="<?php echo htmlspecialchars($lvlLabel); ?>"
                                        data-session="<?php echo htmlspecialchars($exam['session'] ?: 'N/A'); ?>"
                                        data-semester="<?php echo htmlspecialchars($exam['semester'] ?: 'N/A'); ?>"
                                        data-duration="<?php echo (int) $exam['time_allowed']; ?> Minutes"
                                        data-questions="<?php echo (int) $exam['number_of_questions']; ?>"
                                        data-date="<?php echo htmlspecialchars($dateText); ?>"
                                        data-eligible="<?php echo (int) $exam['eligible_count']; ?>"
                                        data-uuid="<?php echo htmlspecialchars($exam['cms_uuid'] ?: 'Local Only'); ?>">
                                        View Details
                                    </button>
                                </li>
                                <li>
                                    <a class="dropdown-item py-2 rounded-3" href="download_exam.php?id=<?php echo (int) $exam['id']; ?>">
                                        Download Questions (CSV)
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider opacity-50"></li>
                                <li>
                                    <a class="dropdown-item py-2 rounded-3 text-danger delete-exam" href="#" data-id="<?php echo (int) $exam['id']; ?>">
                                        Delete Exam
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
                <?php } ?>
                <tr id="noResults" style="display: none;">
                    <td colspan="6" class="text-center py-5">
                        <div class="text-muted">
                            <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" class="mb-3 opacity-25">
                                <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            <h5>No examinations found</h5>
                            <p class="small mb-0">Try adjusting your filters or pull exams from the CMS.</p>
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

<!-- Read-Only Exam Details Modal -->
<div class="modal fade" id="examDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 bg-light rounded-top-4 px-4 py-3">
                <div>
                    <div class="x-small text-uppercase fw-bold text-primary" id="detailCode"></div>
                    <h5 class="modal-title fw-bold mb-0" id="detailTitle">Exam Details</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 small">
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Program</div>
                        <div class="fw-600" id="detailProgram"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Level</div>
                        <div class="fw-600" id="detailLevel"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Academic Session</div>
                        <div class="fw-600" id="detailSession"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Semester</div>
                        <div class="fw-600" id="detailSemester"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Duration</div>
                        <div class="fw-600" id="detailDuration"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Questions</div>
                        <div class="fw-600" id="detailQuestions"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Scheduled Date</div>
                        <div class="fw-600" id="detailDate"></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted x-small text-uppercase fw-bold">Registered Students</div>
                        <div class="fw-600" id="detailEligible"></div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted x-small text-uppercase fw-bold">CMS UUID</div>
                        <code class="x-small text-muted" id="detailUuid"></code>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

</main>
</div>

<script src="bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    let currentPage = 1;
    const pageSize = 10;
    let visibleRows = [];

    function updatePagination() {
        const totalItems = visibleRows.length;
        const totalPages = Math.ceil(totalItems / pageSize);

        if (currentPage > totalPages) currentPage = totalPages || 1;

        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;

        $('.exam-row').hide();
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

    function filterExams() {
        const searchTerm = String($('#examSearch').val() || '').toLowerCase();
        const deptFilter = String($('#deptFilter').val() || '');
        const levelFilter = String($('#levelFilter').val() || '');
        const statusFilter = String($('#statusFilter').val() || '');

        visibleRows = [];

        $('.exam-row').each(function() {
            const row = $(this);
            const searchData = String(row.attr('data-search') || '');
            const rowDept = String(row.attr('data-dept') || '');
            const rowLevel = String(row.attr('data-level') || '');
            const rowStatus = String(row.attr('data-status') || '');

            const matchesSearch = searchData.includes(searchTerm);
            const matchesDept = deptFilter === '' || rowDept === deptFilter;
            const matchesLevel = levelFilter === '' || rowLevel === levelFilter;
            const matchesStatus = statusFilter === '' || rowStatus === statusFilter;

            if (matchesSearch && matchesDept && matchesLevel && matchesStatus) {
                visibleRows.push(this);
            }
        });

        if (visibleRows.length === 0) {
            $('#noResults').show();
            $('.exam-row').hide();
        } else {
            $('#noResults').hide();
        }

        currentPage = 1;
        updatePagination();
    }

    $(document).on('click', '.page-link', function(e) {
        e.preventDefault();
        const page = parseInt($(this).data('page'));
        if (page && page !== currentPage) {
            currentPage = page;
            updatePagination();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    $('#examSearch').on('input', filterExams);
    $('#deptFilter, #levelFilter, #statusFilter').on('change', filterExams);

    $('#resetFilters').on('click', function() {
        $('#examSearch').val('');
        $('#deptFilter, #levelFilter, #statusFilter').val('');
        filterExams();
    });

    filterExams();

    $('.view-exam-btn').on('click', function() {
        const btn = $(this);
        $('#detailCode').text(btn.attr('data-code'));
        $('#detailTitle').text(btn.attr('data-title'));
        $('#detailProgram').text(btn.attr('data-program'));
        $('#detailLevel').text(btn.attr('data-level'));
        $('#detailSession').text(btn.attr('data-session'));
        $('#detailSemester').text(btn.attr('data-semester'));
        $('#detailDuration').text(btn.attr('data-duration'));
        $('#detailQuestions').text(btn.attr('data-questions'));
        $('#detailDate').text(btn.attr('data-date'));
        $('#detailEligible').text(btn.attr('data-eligible') + ' students');
        $('#detailUuid').text(btn.attr('data-uuid'));
        $('#examDetailsModal').modal('show');
    });

    $('.status-toggle').on('change', function() {
        const id = $(this).data('id');
        window.location.href = `manage_exams.php?toggle_status=1&id=${id}`;
    });

    $('.delete-exam').on('click', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        Swal.fire({
            title: 'Are you sure?',
            text: 'This will permanently delete the exam and ALL associated questions!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = `manage_exams.php?delete=1&id=${id}`;
            }
        });
    });

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('success')) {
        const type = urlParams.get('success');
        let msg = '';
        if (type === 'status_updated') msg = 'Exam visibility updated successfully.';
        if (type === 'exam_deleted') msg = 'Examination has been removed.';

        if (msg) {
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: msg,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    }
});
</script>
</body>
</html>
