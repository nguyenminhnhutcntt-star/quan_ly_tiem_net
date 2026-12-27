<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');

$tuNgay = trim((string) ($_GET['tu_ngay'] ?? date('Y-m-d', strtotime('-14 days'))));
$denNgay = trim((string) ($_GET['den_ngay'] ?? date('Y-m-d')));
$hanhDong = trim((string) ($_GET['hanh_dong'] ?? ''));
$doiTuong = trim((string) ($_GET['doi_tuong'] ?? ''));
$nguoiId = (int) ($_GET['nguoi_thuc_hien_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuNgay)) {
    $tuNgay = date('Y-m-d', strtotime('-14 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $denNgay)) {
    $denNgay = date('Y-m-d');
}

$where = ['DATE(nk.created_at) BETWEEN ? AND ?'];
$params = [$tuNgay, $denNgay];

if ($hanhDong !== '') {
    $where[] = 'nk.hanh_dong LIKE ?';
    $params[] = '%' . $hanhDong . '%';
}
if ($doiTuong !== '') {
    $where[] = 'nk.doi_tuong = ?';
    $params[] = $doiTuong;
}
if ($nguoiId > 0) {
    $where[] = 'nk.nguoi_thuc_hien_id = ?';
    $params[] = $nguoiId;
}

$whereSql = implode(' AND ', $where);

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM nhat_ky_he_thong nk WHERE $whereSql");
$stmtCount->execute($params);
$totalRows = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT nk.*, nv.ho_ten, nv.ten_dang_nhap
     FROM nhat_ky_he_thong nk
     LEFT JOIN nhan_vien nv ON nv.id = nk.nguoi_thuc_hien_id
     WHERE $whereSql
     ORDER BY nk.id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$doiTuongList = $pdo->query('SELECT DISTINCT doi_tuong FROM nhat_ky_he_thong ORDER BY doi_tuong ASC')->fetchAll(PDO::FETCH_COLUMN);
$nvList = $pdo->query('SELECT id, ho_ten, ten_dang_nhap FROM nhan_vien ORDER BY id ASC')->fetchAll();

$formatPrettyJson = static function (?string $raw): string {
    if ($raw === null || trim($raw) === '') {
        return '';
    }
    $decoded = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        return (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return $raw;
};

$buildPageUrl = static function (int $p) use ($tuNgay, $denNgay, $hanhDong, $doiTuong, $nguoiId): string {
    return url('admin/nhat_ky.php?' . http_build_query([
        'tu_ngay'            => $tuNgay,
        'den_ngay'           => $denNgay,
        'hanh_dong'          => $hanhDong,
        'doi_tuong'          => $doiTuong,
        'nguoi_thuc_hien_id' => $nguoiId,
        'page'               => $p,
    ]));
};

$pageTitle = 'Nhật ký hệ thống';
$activeMenu = 'nhat_ky';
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
                <label class="form-label small fw-medium mb-1">Hành động</label>
                <input type="text" name="hanh_dong" class="form-control form-control-sm" value="<?= e($hanhDong) ?>" placeholder="VD: SUA_BANG_GIA">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Đối tượng</label>
                <select name="doi_tuong" class="form-select form-select-sm">
                    <option value="">-- Tất cả --</option>
                    <?php foreach ($doiTuongList as $dt): ?>
                        <option value="<?= e((string) $dt) ?>" <?= $doiTuong === $dt ? 'selected' : '' ?>><?= e((string) $dt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-8 col-md-2">
                <label class="form-label small fw-medium mb-1">Người thực hiện</label>
                <select name="nguoi_thuc_hien_id" class="form-select form-select-sm">
                    <option value="0">-- Tất cả --</option>
                    <?php foreach ($nvList as $nv): ?>
                        <option value="<?= (int) $nv['id'] ?>" <?= $nguoiId === (int) $nv['id'] ? 'selected' : '' ?>>
                            <?= e($nv['ho_ten']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-4 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Lọc</button>
                <a href="<?= e(url('admin/nhat_ky.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center small">
        <span class="fw-semibold">Tổng số bản ghi: <?= $totalRows ?></span>
        <span class="text-muted">Trang <?= $page ?> / <?= $totalPages ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Thời gian</th>
                    <th>Người thực hiện</th>
                    <th>Hành động</th>
                    <th>Đối tượng</th>
                    <th>Dữ liệu cũ &rarr; mới</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Không có bản ghi nhật ký nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $oldPretty = $formatPrettyJson($r['du_lieu_cu']);
                        $newPretty = $formatPrettyJson($r['du_lieu_moi']);
                        ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $r['id'] ?></td>
                            <td><?= e(formatDateTime($r['created_at'], 'H:i:s d/m/Y')) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($r['ho_ten'] ?? 'Hệ thống / Hội viên') ?></div>
                                <span class="badge bg-light text-dark border"><?= e($r['vai_tro']) ?></span>
                            </td>
                            <td><code><?= e($r['hanh_dong']) ?></code></td>
                            <td>
                                <?= e($r['doi_tuong']) ?>
                                <?= $r['doi_tuong_id'] !== null ? ('#' . (int) $r['doi_tuong_id']) : '' ?>
                            </td>
                            <td style="max-width: 420px;">
                                <div class="row g-2">
                                    <?php if ($oldPretty !== ''): ?>
                                        <div class="col-12 col-md-6">
                                            <div class="text-danger fw-semibold" style="font-size: 0.7rem;">Cũ:</div>
                                            <pre class="bg-light border rounded p-1 mb-0" style="font-size: 0.72rem; max-height: 120px; overflow: auto;"><?= e($oldPretty) ?></pre>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($newPretty !== ''): ?>
                                        <div class="col-12 <?= $oldPretty !== '' ? 'col-md-6' : '' ?>">
                                            <div class="text-success fw-semibold" style="font-size: 0.7rem;">Mới:</div>
                                            <pre class="bg-light border rounded p-1 mb-0" style="font-size: 0.72rem; max-height: 120px; overflow: auto;"><?= e($newPretty) ?></pre>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="font-monospace"><?= e($r['ip_address'] ?? '') ?></td>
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
