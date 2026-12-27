<?php
/**
 * Header giao diện chính + Master Design System cho toàn bộ khu vực Admin & Thu ngân.
 */

$pageTitle = $pageTitle ?? 'Hệ thống quản lý tiệm nét';
$activeMenu = $activeMenu ?? '';
$hideSidebar = $hideSidebar ?? false;
$extraHead = $extraHead ?? '';

$tenQuan = getSetting('ten_quan', APP_NAME);
$currentUser = currentUser();
$openShift = ($currentUser && isset($GLOBALS['pdo'])) ? getCurrentOpenShift($GLOBALS['pdo']) : null;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title><?= e($pageTitle) ?> - <?= e($tenQuan) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --sidebar-width: 264px;
            --sidebar-bg: #0b1120;
            --sidebar-hover: rgba(255, 255, 255, 0.06);
            --workspace-bg: #f1f5f9;
            --card-bg: #ffffff;
            --card-border: #e2e8f0;
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --accent-cyan: #00e5ff;
            --accent-blue: #0284c7;
            --radius-card: 14px;
            --radius-btn: 8px;
        }

        body {
            background-color: var(--workspace-bg);
            color: var(--text-primary);
            font-family: 'Be Vietnam Pro', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
            font-variant-numeric: tabular-nums;
        }

        h1, h2, h3, .h4, .h5, .h6, .fs-3, .fs-4, .fs-5 {
            font-family: 'Space Grotesk', 'Be Vietnam Pro', sans-serif;
            letter-spacing: -0.01em;
        }

        /* Layout & Sidebar */
        .app-wrapper {
            display: flex;
            min-height: 100vh;
        }
        .app-sidebar,
        .app-sidebar-offcanvas {
            width: var(--sidebar-width);
            background-color: var(--sidebar-bg);
            color: #cbd5e1;
            flex-shrink: 0;
            border-right: 1px solid rgba(255, 255, 255, 0.08);
        }
        @media (min-width: 992px) {
            .app-sidebar {
                position: sticky;
                top: 0;
                height: 100vh;
            }
        }
        .app-sidebar nav::-webkit-scrollbar {
            width: 5px;
        }
        .app-sidebar nav::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.25);
            border-radius: 999px;
        }
        .sidebar-heading {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            padding: 0.5rem 0.75rem 0.3rem;
            font-weight: 700;
        }
        .sidebar-link {
            color: #cbd5e1;
            border-radius: var(--radius-btn);
            padding: 0.55rem 0.75rem;
            margin-bottom: 3px;
            font-size: 0.9rem;
            font-weight: 500;
            border-left: 3px solid transparent;
            transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease;
        }
        .sidebar-link:hover {
            background-color: var(--sidebar-hover);
            color: #ffffff;
        }
        .sidebar-link.active {
            background: linear-gradient(90deg, rgba(0, 229, 255, 0.16) 0%, rgba(2, 132, 199, 0.1) 100%);
            border-left-color: var(--accent-cyan);
            color: #ffffff;
            font-weight: 600;
        }
        .sidebar-link.active i {
            color: var(--accent-cyan);
        }

        /* Topbar & Workspace */
        .app-main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .app-topbar {
            background-color: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--card-border);
            position: sticky;
            top: 0;
            z-index: 1020;
        }
        .app-content {
            flex: 1;
            padding: 1.25rem;
        }
        @media (min-width: 992px) {
            .app-content {
                padding: 1.5rem 1.75rem;
            }
        }

        /* Master Design System cho Cards, Tables, Buttons, Forms */
        .card {
            border-radius: var(--radius-card);
            border: 1px solid var(--card-border);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 4px 12px rgba(15, 23, 42, 0.03);
        }
        .card-header {
            border-bottom: 1px solid var(--card-border);
            border-top-left-radius: var(--radius-card) !important;
            border-top-right-radius: var(--radius-card) !important;
        }
        [data-may-card] {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        [data-may-card]:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08) !important;
        }

        .table thead th {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-secondary);
            font-weight: 700;
            background-color: #f8fafc;
            border-bottom-width: 1px;
            padding-top: 0.7rem;
            padding-bottom: 0.7rem;
        }
        .table td {
            padding-top: 0.65rem;
            padding-bottom: 0.65rem;
        }

        .btn {
            border-radius: var(--radius-btn);
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }
        .btn:active {
            transform: scale(0.98);
        }
        .btn-primary {
            background-color: var(--accent-blue);
            border-color: var(--accent-blue);
        }
        .btn-primary:hover {
            background-color: #0369a1;
            border-color: #0369a1;
        }

        .form-control, .form-select {
            border-radius: var(--radius-btn);
            border-color: #cbd5e1;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
        }

        /* Accessibility & Resilient Text (UI UX Pro Max Checklist) */
        a, button, [role="button"] {
            cursor: pointer;
        }
        a:focus-visible,
        button:focus-visible,
        input:focus-visible,
        select:focus-visible,
        textarea:focus-visible {
            outline: 2px solid var(--accent-blue);
            outline-offset: 2px;
        }
        .badge {
            font-weight: 600;
            max-width: 100%;
            white-space: normal;
        }
        .text-muted {
            color: var(--text-secondary) !important;
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
    <?= $extraHead ?>
</head>
<body>
<div class="app-wrapper">
    <?php if (!$hideSidebar && $currentUser): ?>
        <?php require __DIR__ . '/sidebar.php'; ?>
    <?php endif; ?>

    <div class="app-main">
        <?php if (!$hideSidebar && $currentUser): ?>
            <header class="app-topbar px-3 px-lg-4 py-2 d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button"
                            data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar"
                            aria-label="Mở menu điều hướng">
                        <i class="bi bi-list fs-5" aria-hidden="true"></i>
                    </button>
                    <h1 class="h5 mb-0 fw-bold text-dark text-truncate"><?= e($pageTitle) ?></h1>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                    <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener"
                       class="btn btn-outline-secondary btn-sm d-none d-md-inline-flex align-items-center gap-1"
                       title="Xem trang chủ khách hàng">
                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                        <span>Trang chủ</span>
                    </a>
                    <a href="<?= e(url('staff/don_hang.php')) ?>"
                       class="badge rounded-pill text-bg-danger text-decoration-none py-2 px-3 d-none"
                       id="headerPendingOrdersBadge">
                        <i class="bi bi-bell-fill me-1" aria-hidden="true"></i><span data-pending-orders-badge>0</span> đơn chờ duyệt
                    </a>
                    <?php if ($openShift): ?>
                        <a href="<?= e(url('staff/chot_ca.php')) ?>" class="badge rounded-pill text-bg-success text-decoration-none py-2 px-3">
                            <i class="bi bi-clock me-1" aria-hidden="true"></i>
                            Ca #<?= (int) $openShift['id'] ?> đang mở (<?= e(formatDateTime($openShift['thoi_gian_mo'], 'H:i d/m')) ?>)
                        </a>
                    <?php else: ?>
                        <a href="<?= e(url('staff/mo_ca.php')) ?>" class="badge rounded-pill text-bg-warning text-decoration-none py-2 px-3">
                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Chưa mở ca
                        </a>
                    <?php endif; ?>
                </div>
            </header>
        <?php endif; ?>

        <main class="app-content">
            <?= renderFlash() ?>