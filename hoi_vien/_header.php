<?php
if (!isset($hv) || !is_array($hv)) {
    $hv = requireMember();
}
$tenQuan = getSetting('ten_quan', APP_NAME, $pdo);
$activeHvMenu = $activeHvMenu ?? '';
$pageTitle = $pageTitle ?? 'Cổng Hội Viên';

$menus = [
    ['key' => 'dashboard',    'label' => 'Tổng quan',    'icon' => 'bi-wallet2',       'href' => 'hoi_vien/dashboard.php'],
    ['key' => 'dat_may',      'label' => 'Đặt máy',      'icon' => 'bi-calendar-plus', 'href' => 'hoi_vien/dat_may.php'],
    ['key' => 'nap_tien_qr',  'label' => 'Nạp tiền QR',  'icon' => 'bi-qr-code-scan',  'href' => 'hoi_vien/nap_tien_qr.php'],
    ['key' => 'lich_su_nap',  'label' => 'Lịch sử nạp',  'icon' => 'bi-cash-stack',    'href' => 'hoi_vien/lich_su_nap.php'],
    ['key' => 'lich_su_choi', 'label' => 'Lịch sử chơi', 'icon' => 'bi-clock-history', 'href' => 'hoi_vien/lich_su_choi.php'],
    ['key' => 'bang_gia',     'label' => 'Bảng giá & KM','icon' => 'bi-tags',          'href' => 'hoi_vien/bang_gia.php'],
    ['key' => 'doi_mat_khau', 'label' => 'Đổi mật khẩu', 'icon' => 'bi-key',           'href' => 'hoi_vien/doi_mat_khau.php'],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e($tenQuan) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .hv-nav-pills .nav-link {
            color: #475569;
            font-weight: 500;
            white-space: nowrap;
        }
        .hv-nav-pills .nav-link.active {
            background-color: #0d6efd;
            color: #fff;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(url('hoi_vien/dashboard.php')) ?>">
            <i class="bi bi-controller text-info"></i>
            <span><?= e($tenQuan) ?></span>
        </a>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-light btn-sm">
                <i class="bi bi-house"></i> <span class="d-none d-sm-inline">Trang chủ</span>
            </a>
            <span class="text-light small d-none d-md-inline">
                Xin chào, <strong><?= e($hv['ho_ten']) ?></strong>
            </span>
            <a href="<?= e(url('hoi_vien/logout.php')) ?>" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-box-arrow-right"></i> Thoát
            </a>
        </div>
    </div>
</nav>

<div class="bg-white border-bottom shadow-sm">
    <div class="container py-2">
        <ul class="nav nav-pills hv-nav-pills flex-nowrap overflow-auto gap-1">
            <?php foreach ($menus as $m): ?>
                <li class="nav-item">
                    <a class="nav-link py-1 px-3 <?= $activeHvMenu === $m['key'] ? 'active' : '' ?>"
                       href="<?= e(url($m['href'])) ?>">
                        <i class="bi <?= e($m['icon']) ?> me-1"></i><?= e($m['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<main class="container py-4 flex-grow-1">
    <?= renderFlash() ?>