<?php
/**
 * Sidebar điều hướng chính (dùng chung desktop + mobile offcanvas).
 * Yêu cầu biến $currentUser (từ header.php) và tùy chọn $activeMenu.
 */

$activeMenu = $activeMenu ?? '';
$role = $currentUser['vai_tro'] ?? '';

$staffMenus = [
    ['key' => 'so_do_may',    'label' => 'Sơ đồ máy',       'icon' => 'bi-pc-display',      'href' => 'staff/so_do_may.php'],
    ['key' => 'mo_ca',        'label' => 'Mở ca làm việc',  'icon' => 'bi-play-circle',     'href' => 'staff/mo_ca.php'],
    ['key' => 'chot_ca',      'label' => 'Chốt ca',         'icon' => 'bi-stop-circle',     'href' => 'staff/chot_ca.php'],
    ['key' => 'hoi_vien',     'label' => 'Hội viên',        'icon' => 'bi-people',          'href' => 'staff/hoi_vien.php'],
    ['key' => 'nap_tien',     'label' => 'Nạp tiền',        'icon' => 'bi-cash-coin',       'href' => 'staff/nap_tien.php'],
    ['key' => 'duyet_nap_qr', 'label' => 'Duyệt nạp QR',    'icon' => 'bi-qr-code-scan',    'href' => 'staff/duyet_nap_qr.php'],
    ['key' => 'don_hang',     'label' => 'Đơn hàng dịch vụ','icon' => 'bi-cup-straw',       'href' => 'staff/don_hang.php'],
];

$adminMenus = [
    ['key' => 'dashboard',           'label' => 'Tổng quan',         'icon' => 'bi-speedometer2',       'href' => 'admin/dashboard.php'],
    ['key' => 'khu_vuc',             'label' => 'Khu vực',           'icon' => 'bi-grid-1x2',         'href' => 'admin/khu_vuc.php'],
    ['key' => 'quan_ly_may',         'label' => 'Quản lý máy',       'icon' => 'bi-hdd-network',      'href' => 'admin/quan_ly_may.php'],
    ['key' => 'bang_gia',            'label' => 'Bảng giá',          'icon' => 'bi-tags',             'href' => 'admin/bang_gia.php'],
    ['key' => 'khuyen_mai',          'label' => 'Khuyến mãi',        'icon' => 'bi-gift',             'href' => 'admin/khuyen_mai.php'],
    ['key' => 'san_pham_kho',        'label' => 'Sản phẩm & Kho',    'icon' => 'bi-box-seam',         'href' => 'admin/san_pham_kho.php'],
    ['key' => 'nhan_vien',           'label' => 'Nhân viên',         'icon' => 'bi-person-badge',     'href' => 'admin/nhan_vien.php'],
    ['key' => 'lich_su_choi',        'label' => 'Lịch sử chơi',      'icon' => 'bi-clock-history',    'href' => 'admin/lich_su_choi.php'],
    ['key' => 'bao_cao_giao_dich',   'label' => 'Sổ cái giao dịch',  'icon' => 'bi-journal-text',     'href' => 'admin/bao_cao_giao_dich.php'],
    ['key' => 'bao_cao_doanh_thu',   'label' => 'Báo cáo doanh thu', 'icon' => 'bi-graph-up-arrow',   'href' => 'admin/bao_cao_doanh_thu.php'],
    ['key' => 'lich_su_ca',          'label' => 'Lịch sử ca',        'icon' => 'bi-calendar2-check',  'href' => 'admin/lich_su_ca.php'],
    ['key' => 'nhat_ky',             'label' => 'Nhật ký hệ thống',  'icon' => 'bi-shield-check',     'href' => 'admin/nhat_ky.php'],
    ['key' => 'danh_gia',            'label' => 'Đánh giá khách',    'icon' => 'bi-star-half',        'href' => 'admin/danh_gia.php'],
    ['key' => 'cai_dat',             'label' => 'Cài đặt hệ thống',  'icon' => 'bi-gear',             'href' => 'admin/cai_dat.php'],
];

$renderNavLinks = static function (array $items, string $activeKey): string {
    $html = '';
    foreach ($items as $item) {
        $isActive = ($item['key'] === $activeKey) ? ' active' : '';
        $badgeHtml = $item['key'] === 'don_hang'
            ? '<span class="badge rounded-pill bg-danger ms-auto d-none" data-pending-orders-badge>0</span>'
            : '';
        $html .= sprintf(
            '<a class="nav-link sidebar-link d-flex align-items-center%s" href="%s"><i class="bi %s me-2"></i><span>%s</span>%s</a>',
            $isActive,
            e(url($item['href'])),
            e($item['icon']),
            e($item['label']),
            $badgeHtml
        );
    }
    return $html;
};

ob_start();
?>
<div class="d-flex flex-column h-100">
    <div class="sidebar-brand px-3 py-3 border-bottom border-secondary border-opacity-25">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-2 p-2"><i class="bi bi-controller fs-5"></i></span>
            <div class="overflow-hidden">
                <div class="fw-bold text-white text-truncate"><?= e($tenQuan ?? APP_NAME) ?></div>
                <small class="text-secondary">Quản lý Tiệm Nét</small>
            </div>
        </div>
    </div>

    <nav class="nav flex-column flex-nowrap px-2 py-3 flex-grow-1 overflow-auto">
        <?php if (in_array($role, ['admin', 'thu_ngan'], true)): ?>
            <div class="sidebar-heading">Vận hành</div>
            <?= $renderNavLinks($staffMenus, $activeMenu) ?>
        <?php endif; ?>

        <?php if ($role === 'admin'): ?>
            <div class="sidebar-heading mt-3">Quản trị</div>
            <?= $renderNavLinks($adminMenus, $activeMenu) ?>
        <?php endif; ?>

        <div class="sidebar-heading mt-3">Tài khoản</div>
        <a class="nav-link sidebar-link<?= $activeMenu === 'doi_mat_khau' ? ' active' : '' ?>" href="<?= e(url('doi_mat_khau.php')) ?>">
            <i class="bi bi-key me-2"></i><span>Đổi mật khẩu</span>
        </a>
        <a class="nav-link sidebar-link text-danger-emphasis" href="<?= e(url('logout.php')) ?>">
            <i class="bi bi-box-arrow-right me-2"></i><span>Đăng xuất</span>
        </a>
    </nav>

    <?php if ($currentUser): ?>
        <div class="p-3 border-top border-secondary border-opacity-25 bg-black bg-opacity-25">
            <div class="small fw-semibold text-white text-truncate"><?= e($currentUser['ho_ten']) ?></div>
            <div class="d-flex align-items-center justify-content-between mt-1">
                <span class="badge <?= $role === 'admin' ? 'bg-warning text-dark' : 'bg-info text-dark' ?>">
                    <?= $role === 'admin' ? 'Admin' : 'Thu ngân' ?>
                </span>
                <small class="text-secondary"><?= e($currentUser['ten_dang_nhap']) ?></small>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php
$sidebarHtml = ob_get_clean();
?>

<!-- Sidebar Desktop -->
<aside class="app-sidebar d-none d-lg-block">
    <?= $sidebarHtml ?>
</aside>

<!-- Sidebar Mobile (Offcanvas) -->
<div class="offcanvas offcanvas-start app-sidebar-offcanvas" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="offcanvas-header border-bottom border-secondary border-opacity-25 py-2">
        <h6 class="offcanvas-title text-white mb-0" id="mobileSidebarLabel">Menu điều hướng</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Đóng"></button>
    </div>
    <div class="offcanvas-body p-0">
        <?= $sidebarHtml ?>
    </div>
</div>