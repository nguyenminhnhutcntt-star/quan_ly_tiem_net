<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');

$tuNgay = trim((string) ($_GET['tu_ngay'] ?? date('Y-m-d', strtotime('-29 days'))));
$denNgay = trim((string) ($_GET['den_ngay'] ?? date('Y-m-d')));
$loai = (string) ($_GET['loai'] ?? '');
$phuongThuc = (string) ($_GET['phuong_thuc'] ?? '');
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuNgay)) {
    $tuNgay = date('Y-m-d', strtotime('-29 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $denNgay)) {
    $denNgay = date('Y-m-d');
}

$where = ['DATE(gd.created_at) BETWEEN ? AND ?'];
$params = [$tuNgay, $denNgay];

if (in_array($loai, ['nap_tien', 'tang_khuyen_mai', 'tien_gio', 'do_an', 'hoan_tien', 'dat_coc', 'hoan_coc'], true)) {
    $where[] = 'gd.loai = ?';
    $params[] = $loai;
}
if (in_array($phuongThuc, ['tien_mat', 'chuyen_khoan', 'so_du_thuc', 'so_du_km'], true)) {
    $where[] = 'gd.phuong_thuc = ?';
    $params[] = $phuongThuc;
}
if ($search !== '') {
    $where[] = '(hv.ho_ten LIKE ? OR hv.ten_dang_nhap LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$whereSql = implode(' AND ', $where);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM giao_dich gd
     LEFT JOIN hoi_vien hv ON hv.id = gd.hoi_vien_id
     WHERE $whereSql"
);
$stmtCount->execute($params);
$totalRows = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT gd.*, hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten, nv.ho_ten AS nv_ho_ten
     FROM giao_dich gd
     LEFT JOIN hoi_vien hv ON hv.id = gd.hoi_vien_id
     LEFT JOIN nhan_vien nv ON nv.id = gd.nhan_vien_id
     WHERE $whereSql
     ORDER BY gd.id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$buildPageUrl = static function (int $p) use ($tuNgay, $denNgay, $loai, $phuongThuc, $search): string {
    return url('admin/bao_cao_giao_dich.php?' . http_build_query([
        'tu_ngay'     => $tuNgay,
        'den_ngay'    => $denNgay,
        'loai'        => $loai,
        'phuong_thuc' => $phuongThuc,
        'q'           => $search,
        'page'        => $p,
    ]));
};

$loaiLabels = [
    'nap_tien'        => ['text-bg-success', 'Nạp tiền'],
    'tang_khuyen_mai' => ['text-bg-info', 'Tặng KM'],
    'tien_gio'        => ['text-bg-primary', 'Tiền giờ'],
    'do_an'           => ['text-bg-warning', 'Đồ ăn / DV'],
    'hoan_tien'       => ['text-bg-danger', 'Hoàn tiền'],
    'dat_coc'         => ['text-bg-dark', 'Đặt cọc'],
    'hoan_coc'        => ['text-bg-info', 'Hoàn cọc'],
];

$ptLabels = [
    'tien_mat'     => 'Tiền mặt',
    'chuyen_khoan' => 'Chuyển khoản',
    'so_du_thuc'   => 'Số dư thực',
    'so_du_km'     => 'Số dư KM',
];

$pageTitle = 'Sổ cái giao dịch';
$activeMenu = 'bao_cao_giao_dich';
require ROOT_PATH . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Từ ngày</label>
                <input type="date" name="tu_ngay" class="form-control form-control-sm" value="<?= e($tuNgay) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Đến ngày</label>
                <input type="date" name="den_ngay" class="form-control form-control-sm" value="<?= e($denNgay) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Loại GD</label>
                <select name="loai" class="form-select form-select-sm">
                    <option value="">-- Tất cả --</option>
                    <?php foreach ($loaiLabels as $k => $meta): ?>
                        <option value="<?= e($k) ?>" <?= $loai === $k ? 'selected' : '' ?>><?= e($meta[1]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Phương thức</label>
                <select name="phuong_thuc" class="form-select form-select-sm">
                    <option value="">-- Tất cả --</option>
                    <?php foreach ($ptLabels as $k => $lbl): ?>
                        <option value="<?= e($k) ?>" <?= $phuongThuc === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-8 col-md-2">
                <label class="form-label small fw-medium mb-1">Tìm hội viên</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Tên / username...">
            </div>
            <div class="col-4 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Lọc</button>
                <a href="<?= e(url('admin/bao_cao_giao_dich.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center small">
        <span class="fw-semibold">Tổng số giao dịch: <?= $totalRows ?></span>
        <span class="text-muted">Trang <?= $page ?> / <?= $totalPages ?> (30 dòng/trang)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Thời gian</th>
                    <th>Ca</th>
                    <th>Hội viên</th>
                    <th>Loại</th>
                    <th>Phương thức</th>
                    <th class="text-end">Số tiền</th>
                    <th>Biến động Thực</th>
                    <th>Biến động KM</th>
                    <th>Nhân viên &amp; Ghi chú</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">Không có giao dịch nào phù hợp.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $lb = $loaiLabels[$r['loai']] ?? ['bg-secondary', $r['loai']]; ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $r['id'] ?></td>
                            <td><?= e(formatDateTime($r['created_at'], 'H:i:s d/m/Y')) ?></td>
                            <td><?= $r['ca_id'] !== null ? ('#' . (int) $r['ca_id']) : '-' ?></td>
                            <td>
                                <?php if ($r['hoi_vien_id'] !== null): ?>
                                    <div class="fw-semibold"><?= e($r['hv_ho_ten'] ?? '') ?></div>
                                    <div class="text-muted"><?= e($r['hv_username'] ?? '') ?></div>
                                <?php else: ?>
                                    <span class="text-muted">Vãng lai / Quầy</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $lb[0] ?>"><?= e($lb[1]) ?></span></td>
                            <td><?= e($ptLabels[$r['phuong_thuc']] ?? $r['phuong_thuc']) ?></td>
                            <td class="text-end fw-bold"><?= e(formatVND($r['so_tien'])) ?></td>
                            <td class="font-monospace">
                                <?php if ($r['thuc_truoc'] !== null && $r['thuc_sau'] !== null): ?>
                                    <?= e(formatVND($r['thuc_truoc'], false)) ?> &rarr; <strong><?= e(formatVND($r['thuc_sau'], false)) ?></strong>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="font-monospace">
                                <?php if ($r['km_truoc'] !== null && $r['km_sau'] !== null): ?>
                                    <?= e(formatVND($r['km_truoc'], false)) ?> &rarr; <strong><?= e(formatVND($r['km_sau'], false)) ?></strong>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($r['nv_ho_ten'] ?? 'Hệ thống') ?></div>
                                <?php if (!empty($r['ghi_chu'])): ?>
                                    <div class="text-muted"><?= e($r['ghi_chu']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($r['tham_chieu_loai'])): ?>
                                    <div class="text-muted">Ref: <?= e($r['tham_chieu_loai']) ?> #<?= (int) $r['tham_chieu_id'] ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-2">
            <nav>
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl($i)) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php require ROOT_PATH . '/includes/footer.php'; ?>
