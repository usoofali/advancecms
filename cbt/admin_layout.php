<?php
$current_page = $current_page ?? basename($_SERVER['PHP_SELF']);
$admin_name = $_SESSION['fullname'] ?? ($_SESSION['username'] ?? 'Administrator');
$admin_initials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $admin_name) ?: 'AD', 0, 2));

$pending_sync_badge = 0;
if (isset($pdo)) {
    try {
        $pending_sync_badge = (int) $pdo->query('SELECT COUNT(*) FROM exam_session s JOIN exams e ON s.exam = e.id WHERE e.cms_uuid IS NOT NULL AND s.is_synced = 0 AND s.submit_status = 1')->fetchColumn();
    } catch (Throwable $e) {
        $pending_sync_badge = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="asset/logo.jpg">
    <title>Admin Portal - CBT Management</title>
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
            --primary-soft: rgba(22, 163, 74, 0.12);
            --indigo-accent: #4f46e5;
            --glass-bg: rgba(255, 255, 255, 0.92);
            --glass-border: rgba(226, 232, 240, 0.85);
            --text-main: #0f172a;
            --text-muted: #64748b;
            --sidebar-width: 270px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            background-color: #f1f5f9;
            background-image: linear-gradient(135deg, rgba(248, 250, 252, 0.92), rgba(241, 245, 249, 0.88)), url('asset/background.jpg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            font-family: 'Outfit', sans-serif;
            color: var(--text-main);
            min-height: 100vh;
            margin: 0;
        }

        .admin-wrapper {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styling */
        .admin-sidebar {
            width: var(--sidebar-width);
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border-right: 1px solid var(--glass-border);
            padding: 24px 18px;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            z-index: 1040;
            transition: transform 0.25s ease;
            box-shadow: 4px 0 24px rgba(15, 23, 42, 0.04);
        }

        .brand-box {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 28px;
            padding: 6px 10px;
        }

        .brand-box img {
            width: 42px;
            height: 42px;
            object-fit: cover;
            border-radius: 12px;
            border: 2px solid #e2e8f0;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
        }

        .brand-box .brand-title {
            font-size: 1.1rem;
            font-weight: 800;
            margin: 0;
            color: var(--text-main);
            letter-spacing: -0.02em;
            line-height: 1.2;
        }

        .brand-box .brand-sub {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--primary-color);
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .nav-section-label {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #94a3b8;
            padding: 0 12px;
            margin-bottom: 10px;
        }

        .nav-menu {
            list-style: none;
            padding: 0;
            margin: 0;
            flex-grow: 1;
            overflow-y: auto;
        }

        .nav-item {
            margin-bottom: 6px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 12px;
            color: var(--text-muted);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.93rem;
            transition: all 0.2s ease;
        }

        .nav-link-inner {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .nav-link:hover {
            background: var(--primary-soft);
            color: var(--primary-color);
        }

        .nav-link.active {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-hover));
            color: #ffffff;
            box-shadow: 0 8px 18px rgba(22, 163, 74, 0.25);
        }

        .sidebar-footer {
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
            margin-top: 16px;
        }

        .admin-profile-pill {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            margin-bottom: 10px;
        }

        .admin-avatar {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, #0f172a, #334155);
            color: #ffffff;
            font-size: 0.8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        /* Mobile Topbar */
        .mobile-topbar {
            display: none;
            position: sticky;
            top: 0;
            z-index: 1020;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--glass-border);
            padding: 12px 18px;
            align-items: center;
            justify-content: space-between;
        }

        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            z-index: 1035;
        }

        /* Main Content */
        .admin-main {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 32px 36px;
            min-width: 0;
        }

        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }

        .page-title h2 {
            font-size: 1.7rem;
            font-weight: 800;
            margin: 0 0 4px 0;
            letter-spacing: -0.02em;
            color: var(--text-main);
        }

        .page-title p {
            color: var(--text-muted);
            margin: 0;
            font-size: 0.95rem;
        }

        /* Cards & Shared Components */
        .glass-card {
            background: var(--glass-bg);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
        }

        .kpi-card {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 20px 22px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.04);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            height: 100%;
        }

        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 32px rgba(15, 23, 42, 0.08);
        }

        .kpi-icon {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .table > thead th {
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            border-bottom: 1px solid #e2e8f0;
            padding-top: 12px;
            padding-bottom: 12px;
            background: transparent;
        }

        .table > tbody td {
            padding-top: 14px;
            padding-bottom: 14px;
            border-color: #f1f5f9;
        }

        .fw-600 { font-weight: 600; }
        .fw-700 { font-weight: 700; }
        .fw-800 { font-weight: 800; }
        .x-small { font-size: 0.75rem; }

        .badge-soft-success {
            background: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        .badge-soft-warning {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .badge-soft-danger {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .badge-soft-primary {
            background: #e0e7ff;
            color: #4338ca;
            border: 1px solid #c7d2fe;
        }

        .badge-soft-info {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }

        .badge-soft-secondary {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .pagination .page-link {
            border: none;
            color: var(--text-muted);
            font-weight: 600;
            background: transparent;
            transition: all 0.2s ease;
        }

        .pagination .page-item.active .page-link {
            background: var(--primary-color);
            color: white;
            box-shadow: 0 4px 10px rgba(22, 163, 74, 0.28);
        }

        .pagination .page-item.disabled .page-link {
            background: transparent;
            opacity: 0.45;
        }

        .pagination .page-link:hover:not(.disabled) {
            background: var(--primary-soft);
            color: var(--primary-color);
        }

        @media (max-width: 991.98px) {
            .admin-wrapper {
                flex-direction: column;
            }

            .mobile-topbar {
                display: flex;
            }

            .admin-sidebar {
                transform: translateX(-100%);
            }

            .admin-sidebar.open {
                transform: translateX(0);
            }

            .sidebar-backdrop.show {
                display: block;
            }

            .admin-main {
                margin-left: 0;
                padding: 20px 16px;
            }
        }
    </style>
</head>

<body>
    <div class="mobile-topbar">
        <div class="d-flex align-items-center gap-2">
            <img src="asset/logo.jpg" alt="Logo" style="width: 34px; height: 34px; border-radius: 9px; object-fit: cover;">
            <span class="fw-bold">CBT Admin Portal</span>
        </div>
        <button type="button" class="btn btn-light btn-sm border rounded-3 px-3 fw-semibold" id="mobileSidebarToggle">
            Menu
        </button>
    </div>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="admin-wrapper">
        <aside class="admin-sidebar" id="adminSidebar">
            <div class="brand-box">
                <img src="asset/logo.jpg" alt="Logo">
                <div>
                    <div class="brand-title">CBT Lab Admin</div>
                    <div class="brand-sub">Examination Server</div>
                </div>
            </div>

            <div class="nav-section-label">Navigation</div>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="admin_dashboard.php" class="nav-link <?php echo $current_page === 'admin_dashboard.php' ? 'active' : ''; ?>">
                        <span class="nav-link-inner">
                            <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <rect x="3" y="3" width="7" height="7" rx="1.5"></rect>
                                <rect x="14" y="3" width="7" height="7" rx="1.5"></rect>
                                <rect x="14" y="14" width="7" height="7" rx="1.5"></rect>
                                <rect x="3" y="14" width="7" height="7" rx="1.5"></rect>
                            </svg>
                            <span>Dashboard</span>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="manage_exams.php" class="nav-link <?php echo $current_page === 'manage_exams.php' ? 'active' : ''; ?>">
                        <span class="nav-link-inner">
                            <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                                <rect x="9" y="3" width="6" height="4" rx="1"></rect>
                                <path d="M9 12h6M9 16h4"></path>
                            </svg>
                            <span>Manage Exams</span>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="manage_sessions.php" class="nav-link <?php echo $current_page === 'manage_sessions.php' ? 'active' : ''; ?>">
                        <span class="nav-link-inner">
                            <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="9"></circle>
                                <path d="M12 7v5l3 3"></path>
                            </svg>
                            <span>Active Sessions</span>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="manage_results.php" class="nav-link <?php echo $current_page === 'manage_results.php' ? 'active' : ''; ?>">
                        <span class="nav-link-inner">
                            <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10m-6 0a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2m0 0V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-2a2 2 0 0 1-2-2z"></path>
                            </svg>
                            <span>View Results</span>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="manage_students.php" class="nav-link <?php echo $current_page === 'manage_students.php' ? 'active' : ''; ?>">
                        <span class="nav-link-inner">
                            <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87m-4-12a4 4 0 0 1 0 7.75"></path>
                            </svg>
                            <span>Manage Students</span>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="sync_manager.php" class="nav-link <?php echo $current_page === 'sync_manager.php' ? 'active' : ''; ?>">
                        <span class="nav-link-inner">
                            <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"></path>
                            </svg>
                            <span>CMS Sync</span>
                        </span>
                        <?php if ($pending_sync_badge > 0) { ?>
                            <span class="badge rounded-pill <?php echo $current_page === 'sync_manager.php' ? 'bg-white text-success' : 'bg-warning text-dark'; ?>">
                                <?php echo $pending_sync_badge; ?>
                            </span>
                        <?php } ?>
                    </a>
                </li>
            </ul>

            <div class="sidebar-footer">
                <div class="admin-profile-pill">
                    <div class="admin-avatar"><?php echo htmlspecialchars($admin_initials); ?></div>
                    <div class="min-w-0">
                        <div class="fw-bold small text-truncate"><?php echo htmlspecialchars($admin_name); ?></div>
                        <div class="x-small text-muted">Administrator</div>
                    </div>
                </div>
                <a href="logout.php" class="nav-link text-danger">
                    <span class="nav-link-inner">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"></path>
                        </svg>
                        <span>Logout</span>
                    </span>
                </a>
            </div>
        </aside>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var toggle = document.getElementById('mobileSidebarToggle');
                var sidebar = document.getElementById('adminSidebar');
                var backdrop = document.getElementById('sidebarBackdrop');

                function closeDrawer() {
                    if (sidebar) sidebar.classList.remove('open');
                    if (backdrop) backdrop.classList.remove('show');
                }

                if (toggle) {
                    toggle.addEventListener('click', function () {
                        sidebar.classList.toggle('open');
                        backdrop.classList.toggle('show');
                    });
                }
                if (backdrop) {
                    backdrop.addEventListener('click', closeDrawer);
                }
            });
        </script>

        <main class="admin-main">
