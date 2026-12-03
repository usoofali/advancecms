<?php
require 'admin_auth.php';

$exams = $pdo->query('SELECT id, code, title FROM exams ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);
$departments = $pdo->query('SELECT id, code, name FROM dept ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);
$levels = $pdo->query("SELECT DISTINCT level FROM exams WHERE level IS NOT NULL AND level != '' ORDER BY CAST(level AS UNSIGNED), level ASC")->fetchAll(PDO::FETCH_COLUMN);

try {
    $results = $pdo->query('
        SELECT
            s.*,
            u.fullname,
            e.code AS exam_code,
            e.title AS exam_title,
            e.level AS exam_level,
            e.dept AS exam_dept,
            d.code AS dept_code
        FROM exam_session s
        JOIN users u ON s.user_id = u.user_id
        JOIN exams e ON s.exam = e.id
        LEFT JOIN dept d ON e.dept = d.id
        WHERE s.submit_status = 1
        ORDER BY s.started_at DESC
    ')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    exit('Database Error: '.$e->getMessage());
}

$total_results = count($results);
$synced_count = 0;
$percent_sum = 0.0;
foreach ($results as $row) {
    if (! empty($row['is_synced'])) {
        $synced_count++;
    }
    $percent_sum += (float) $row['percent_score'];
}
$pending_count = $total_results - $synced_count;
$avg_percent = $total_results > 0 ? ($percent_sum / $total_results) : 0.0;

require 'admin_layout.php';
?>

<div class="page-header">
    <div class="page-title">
        <h2>Examination Results</h2>
        <p>Review submitted scripts, inspect question-level audit trails, and export scores.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="export_results.php" id="exportCsvBtn" class="btn btn-outline-success rounded-pill px-4 fw-bold">
            Export CSV
        </a>
        <?php if ($pending_count > 0) { ?>
            <a href="sync_manager.php?action=push" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                Push <?php echo $pending_count; ?> to CMS
            </a>
        <?php } ?>
    </div>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="x-small text-uppercase fw-bold text-muted">Submitted Scripts</div>
            <div class="h3 fw-800 mb-0 mt-1"><?php echo $total_results; ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="x-small text-uppercase fw-bold text-muted">Average Score</div>
            <div class="h3 fw-800 text-primary mb-0 mt-1"><?php echo number_format($avg_percent, 1); ?>%</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="x-small text-uppercase fw-bold text-muted">Synced to CMS</div>
            <div class="h3 fw-800 text-success mb-0 mt-1"><?php echo $synced_count; ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="x-small text-uppercase fw-bold text-muted">Pending Sync</div>
            <div class="h3 fw-800 <?php echo $pending_count > 0 ? 'text-warning' : 'text-muted'; ?> mb-0 mt-1"><?php echo $pending_count; ?></div>
        </div>
    </div>
</div>

<!-- Filters Section -->
<div class="glass-card mb-4">
    <div class="row g-3">
        <div class="col-md-3">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Search Student</label>
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 rounded-start-pill ps-3">
                    <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </span>
                <input type="text" id="resultSearch" class="form-control border-start-0 rounded-end-pill py-2"
                    placeholder="Name or admission no...">
            </div>
        </div>
        <div class="col-md-3">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Examination</label>
            <select id="examFilter" class="form-select rounded-pill py-2">
                <option value="">All Examinations</option>
                <?php foreach ($exams as $e) { ?>
                    <option value="<?php echo htmlspecialchars($e['code']); ?>">
                        <?php echo htmlspecialchars($e['code'].' - '.$e['title']); ?>
                    </option>
                <?php } ?>
            </select>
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
                <?php foreach ($levels as $lvl) {
                    $lvlLabel = is_numeric($lvl) ? $lvl.' Level' : $lvl;
                    ?>
                    <option value="<?php echo htmlspecialchars($lvl); ?>">
                        <?php echo htmlspecialchars($lvlLabel); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-1">
            <label class="x-small fw-bold text-uppercase text-muted mb-1">Sync</label>
            <select id="syncFilter" class="form-select rounded-pill py-2">
                <option value="">All</option>
                <option value="synced">Synced</option>
                <option value="pending">Pending</option>
            </select>
        </div>
        <div class="col-md-1 d-flex align-items-end">
            <button id="resetFilters" class="btn btn-light w-100 rounded-pill py-2 border fw-bold text-muted">Clear</button>
        </div>
    </div>
</div>

<div class="glass-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="resultsTable">
            <thead>
                <tr>
                    <th>Student Details</th>
                    <th>Examination</th>
                    <th class="text-center">Attempt</th>
                    <th class="text-center">Attempted</th>
                    <th class="text-center">Score</th>
                    <th class="text-center">Sync Status</th>
                    <th class="text-end">Percentage</th>
                    <th class="text-end">Audit Trail</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $r) {
                    $pct = (float) $r['percent_score'];
                    $barClass = $pct >= 50 ? 'bg-success' : ($pct >= 40 ? 'bg-warning' : 'bg-danger');
                    $textClass = $pct >= 50 ? 'text-success' : ($pct >= 40 ? 'text-warning' : 'text-danger');
                    $lvlLabel = is_numeric($r['exam_level']) ? $r['exam_level'].' Level' : $r['exam_level'];
                    $attemptNum = (int) ($r['attempt_number'] ?? 1);
                    $attemptType = ucfirst((string) ($r['attempt_type'] ?? 'normal'));
                    $isSynced = ! empty($r['is_synced']);
                    ?>
                    <tr class="result-row"
                        data-search="<?php echo htmlspecialchars(strtolower($r['fullname'].' '.$r['username'].' '.$r['exam_code'])); ?>"
                        data-exam="<?php echo htmlspecialchars((string) $r['exam_code']); ?>"
                        data-dept="<?php echo htmlspecialchars((string) $r['exam_dept']); ?>"
                        data-level="<?php echo htmlspecialchars((string) $r['exam_level']); ?>"
                        data-sync="<?php echo $isSynced ? 'synced' : 'pending'; ?>">
                        <td>
                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($r['fullname']); ?></div>
                            <div class="x-small text-muted"><?php echo htmlspecialchars($r['username']); ?></div>
                        </td>
                        <td>
                            <div class="small fw-bold text-primary"><?php echo htmlspecialchars($r['exam_code']); ?></div>
                            <div class="x-small text-muted">
                                <span class="badge rounded-pill badge-soft-secondary me-1"><?php echo htmlspecialchars($r['dept_code'] ?: 'GEN'); ?></span>
                                <span><?php echo htmlspecialchars($lvlLabel); ?> &middot; <?php echo htmlspecialchars($r['exam_title']); ?></span>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="badge rounded-pill badge-soft-secondary">
                                #<?php echo $attemptNum; ?> <?php echo htmlspecialchars($attemptType); ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-light text-dark border">
                                <?php echo (int) $r['attempted']; ?> / <?php echo (int) $r['total_questions']; ?>
                            </span>
                        </td>
                        <td class="text-center fw-bold">
                            <?php echo (int) $r['total_score']; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($isSynced) { ?>
                                <span class="badge rounded-pill badge-soft-success">Synced</span>
                            <?php } else { ?>
                                <span class="badge rounded-pill badge-soft-warning">Pending</span>
                            <?php } ?>
                        </td>
                        <td class="text-end" style="min-width: 110px;">
                            <div class="fw-bold <?php echo $textClass; ?>">
                                <?php echo number_format($pct, 1); ?>%
                            </div>
                            <div class="progress mt-1" style="height: 5px; border-radius: 99px;">
                                <div class="progress-bar <?php echo $barClass; ?>" role="progressbar"
                                    style="width: <?php echo min(100, max(0, $pct)); ?>%"></div>
                            </div>
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 fw-600 audit-btn"
                                data-session="<?php echo (int) $r['session_id']; ?>"
                                data-student="<?php echo htmlspecialchars($r['fullname']); ?>"
                                data-score="<?php echo (int) $r['total_score']; ?> / <?php echo (int) $r['total_questions']; ?> (<?php echo number_format($pct, 1); ?>%)">
                                Audit
                            </button>
                        </td>
                    </tr>
                <?php } ?>
                <tr id="noResults" style="display: none;">
                    <td colspan="8" class="text-center py-5">
                        <div class="text-muted">
                            <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" class="mb-3 opacity-25">
                                <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            <h5>No results found</h5>
                            <p class="small mb-0">Try adjusting your search or filters.</p>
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

<!-- Audit Modal -->
<div class="modal fade" id="auditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 bg-light rounded-top-4 px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0">
                        Response Audit: <span id="auditStudentName" class="text-primary"></span>
                    </h5>
                    <div class="x-small text-muted mt-1" id="auditScoreSummary"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3" id="auditContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 text-muted">Loading responses...</p>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-3">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

</main>
</div>

<script src="bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function () {
    let currentPage = 1;
    const pageSize = 15;
    let visibleRows = [];

    function updateExportLink() {
        const params = new URLSearchParams();
        const exam = String($('#examFilter').val() || '');
        const level = String($('#levelFilter').val() || '');
        if (exam !== '') params.set('exam', exam);
        if (level !== '') params.set('level', level);
        const query = params.toString();
        $('#exportCsvBtn').attr('href', 'export_results.php' + (query ? '?' + query : ''));
    }

    function updatePagination() {
        const totalItems = visibleRows.length;
        const totalPages = Math.ceil(totalItems / pageSize);
        if (currentPage > totalPages) currentPage = totalPages || 1;
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        $('.result-row').hide();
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

    function filterResults() {
        const searchTerm = String($('#resultSearch').val() || '').toLowerCase();
        const examFilter = String($('#examFilter').val() || '');
        const deptFilter = String($('#deptFilter').val() || '');
        const levelFilter = String($('#levelFilter').val() || '');
        const syncFilter = String($('#syncFilter').val() || '');

        visibleRows = [];
        $('.result-row').each(function () {
            const row = $(this);
            const searchData = String(row.attr('data-search') || '');
            const rowExam = String(row.attr('data-exam') || '');
            const rowDept = String(row.attr('data-dept') || '');
            const rowLevel = String(row.attr('data-level') || '');
            const rowSync = String(row.attr('data-sync') || '');

            const matchesSearch = searchData.includes(searchTerm);
            const matchesExam = examFilter === '' || rowExam === examFilter;
            const matchesDept = deptFilter === '' || rowDept === deptFilter;
            const matchesLevel = levelFilter === '' || rowLevel === levelFilter;
            const matchesSync = syncFilter === '' || rowSync === syncFilter;

            if (matchesSearch && matchesExam && matchesDept && matchesLevel && matchesSync) {
                visibleRows.push(this);
            }
        });

        if (visibleRows.length === 0) {
            $('#noResults').show();
            $('.result-row').hide();
        } else {
            $('#noResults').hide();
        }

        currentPage = 1;
        updatePagination();
        updateExportLink();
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

    $('#resultSearch').on('input', filterResults);
    $('#examFilter, #deptFilter, #levelFilter, #syncFilter').on('change', filterResults);
    $('#resetFilters').on('click', function () {
        $('#resultSearch').val('');
        $('#examFilter, #deptFilter, #levelFilter, #syncFilter').val('');
        filterResults();
    });

    $(document).on('click', '.audit-btn', function () {
        const sessionId = $(this).data('session');
        const studentName = $(this).data('student');
        const scoreSummary = $(this).data('score');

        $('#auditStudentName').text(studentName);
        $('#auditScoreSummary').text('Score: ' + scoreSummary);
        $('#auditContent').html('<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-2 text-muted">Loading responses...</p></div>');
        $('#auditModal').modal('show');

        $.get('get_responses.php', { session_id: sessionId }, function (html) {
            $('#auditContent').html(html);
        }).fail(function () {
            $('#auditContent').html('<div class="alert alert-danger m-3">Unable to load responses. Please try again.</div>');
        });
    });

    filterResults();
});
</script>
</body>
</html>
