<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);
$bangGiaService = new BangGiaService($pdo);

$normalizeTime = static function (string $val): string {
    $val = trim($val);
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $val)) {
        return $val . ':00';
    }
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $val)) {
        return $val;
    }
    throw new InvalidArgumentException('Định dạng khung giờ không hợp lệ.');
};

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create' || $action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $khuVucId = (int) ($_POST['khu_vuc_id'] ?? 0);
            $tenBangGia = trim((string) ($_POST['ten_bang_gia'] ?? ''));
            $loaiGia = (string) ($_POST['loai_gia'] ?? 'theo_gio');
            $doiTuong = (string) ($_POST['doi_tuong'] ?? 'tat_ca');
            $khungGioTu = $normalizeTime((string) ($_POST['khung_gio_tu'] ?? '00:00:00'));
            $khungGioDen = $normalizeTime((string) ($_POST['khung_gio_den'] ?? '23:59:59'));
            $donGiaRaw = str_replace([',', ' '], '', trim((string) ($_POST['don_gia'] ?? '')));
            $thoiLuongRaw = trim((string) ($_POST['thoi_luong_goi_phut'] ?? ''));
            $uuTien = (int) ($_POST['uu_tien'] ?? 0);
            $trangThai = (string) ($_POST['trang_thai'] ?? 'hoat_dong');

            if ($khuVucId <= 0 || $tenBangGia === '') {
                throw new InvalidArgumentException('Vui lòng chọn khu vực và nhập tên bảng giá.');
            }
            if (!in_array($loaiGia, ['theo_gio', 'goi_combo'], true)) {
                throw new InvalidArgumentException('Loại giá không hợp lệ.');
            }
            if (!in_array($doiTuong, ['tat_ca', 'hoi_vien', 'vang_lai'], true)) {
                throw new InvalidArgumentException('Đối tượng áp dụng không hợp lệ.');
            }
            if (!in_array($trangThai, ['hoat_dong', 'ngung'], true)) {
                throw new InvalidArgumentException('Trạng thái không hợp lệ.');
            }
            if ($donGiaRaw === '' || !is_numeric($donGiaRaw) || (float) $donGiaRaw < 0) {
                throw new InvalidArgumentException('Đơn giá phải là số không âm.');
            }
            $donGia = round((float) $donGiaRaw, 2);

            $thoiLuongGoiPhut = null;
            if ($loaiGia === 'goi_combo') {
                if ($thoiLuongRaw === '' || !ctype_digit($thoiLuongRaw) || (int) $thoiLuongRaw <= 0) {
                    throw new InvalidArgumentException('Gói combo bắt buộc nhập thời lượng (phút) lớn hơn 0.');
                }
                $thoiLuongGoiPhut = (int) $thoiLuongRaw;
            }

            $stmtKv = $pdo->prepare('SELECT id FROM khu_vuc WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtKv->execute([$khuVucId]);
            if (!$stmtKv->fetch()) {
                throw new RuntimeException('Khu vực không tồn tại.');
            }

            $newData = [
                'khu_vuc_id'          => $khuVucId,
                'ten_bang_gia'        => mb_substr($tenBangGia, 0, 100),
                'loai_gia'            => $loaiGia,
                'doi_tuong'           => $doiTuong,
                'khung_gio_tu'        => $khungGioTu,
                'khung_gio_den'       => $khungGioDen,
                'don_gia'             => $donGia,
                'thoi_luong_goi_phut' => $thoiLuongGoiPhut,
                'uu_tien'             => $uuTien,
                'trang_thai'          => $trangThai,
            ];

            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO bang_gia
                     (khu_vuc_id, ten_bang_gia, loai_gia, doi_tuong, khung_gio_tu, khung_gio_den, don_gia, thoi_luong_goi_phut, uu_tien, trang_thai)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute(array_values($newData));
                $newId = (int) $pdo->lastInsertId();

                $audit->ghiNhatKy((int) $user['id'], (string) $user['vai_tro'], 'TAO_BANG_GIA', 'bang_gia', $newId, null, $newData);
                setFlash('success', 'Đã thêm quy tắc bảng giá mới.');
                redirect('admin/bang_gia.php');
            }

            // Update
            if ($id <= 0) {
                throw new InvalidArgumentException('Thiếu ID bảng giá cần cập nhật.');
            }
            $stmtOld = $pdo->prepare('SELECT * FROM bang_gia WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy quy tắc bảng giá.');
            }

            $stmt = $pdo->prepare(
                'UPDATE bang_gia
                 SET khu_vuc_id = ?, ten_bang_gia = ?, loai_gia = ?, doi_tuong = ?,
                     khung_gio_tu = ?, khung_gio_den = ?, don_gia = ?, thoi_luong_goi_phut = ?,
                     uu_tien = ?, trang_thai = ?
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([...array_values($newData), $id]);

            $oldData = [
                'khu_vuc_id'          => (int) $oldRow['khu_vuc_id'],
                'ten_bang_gia'        => $oldRow['ten_bang_gia'],
                'loai_gia'            => $oldRow['loai_gia'],
                'doi_tuong'           => $oldRow['doi_tuong'],
                'khung_gio_tu'        => $oldRow['khung_gio_tu'],
                'khung_gio_den'       => $oldRow['khung_gio_den'],
                'don_gia'             => (float) $oldRow['don_gia'],
                'thoi_luong_goi_phut' => $oldRow['thoi_luong_goi_phut'] !== null ? (int) $oldRow['thoi_luong_goi_phut'] : null,
                'uu_tien'             => (int) $oldRow['uu_tien'],
                'trang_thai'          => $oldRow['trang_thai'],
            ];

            $audit->ghiNhatKy((int) $user['id'], (string) $user['vai_tro'], 'SUA_BANG_GIA', 'bang_gia', $id, $oldData, $newData);
            setFlash('success', 'Đã cập nhật quy tắc bảng giá.');
            redirect('admin/bang_gia.php');
        }

        if ($action === 'toggle_status') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM bang_gia WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy bảng giá.');
            }

            $newStatus = $oldRow['trang_thai'] === 'hoat_dong' ? 'ngung' : 'hoat_dong';
            $pdo->prepare('UPDATE bang_gia SET trang_thai = ? WHERE id = ?')->execute([$newStatus, $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'DOI_TRANG_THAI_BANG_GIA',
                'bang_gia',
                $id,
                ['trang_thai' => $oldRow['trang_thai']],
                ['trang_thai' => $newStatus]
            );

            setFlash('success', 'Đã đổi trạng thái bảng giá.');
            redirect('admin/bang_gia.php');
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM bang_gia WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy bảng giá cần xóa.');
            }

            $pdo->prepare('UPDATE bang_gia SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'XOA_BANG_GIA',
                'bang_gia',
                $id,
                ['ten_bang_gia' => $oldRow['ten_bang_gia'], 'don_gia' => (float) $oldRow['don_gia']],
                ['deleted_at' => date('Y-m-d H:i:s')]
            );

            setFlash('success', 'Đã xóa mềm quy tắc bảng giá.');
            redirect('admin/bang_gia.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/bang_gia.php');
    }
}

$khuVucList = $pdo->query(
    'SELECT id, ten_khu_vuc FROM khu_vuc WHERE deleted_at IS NULL ORDER BY id ASC'
)->fetchAll();

$bangGiaList = $pdo->query(
    'SELECT bg.*, kv.ten_khu_vuc
     FROM bang_gia bg
     INNER JOIN khu_vuc kv ON kv.id = bg.khu_vuc_id
     WHERE bg.deleted_at IS NULL AND kv.deleted_at IS NULL
     ORDER BY kv.id ASC, bg.uu_tien DESC, bg.id ASC'
)->fetchAll();

// Test thử tra cứu giá
$defaultKvId = !empty($khuVucList) ? (int) $khuVucList[0]['id'] : 0;
$testKvId = (int) ($_GET['test_khu_vuc_id'] ?? $defaultKvId);
$testLoaiKhach = (string) ($_GET['test_loai_khach'] ?? 'hoi_vien');
if (!in_array($testLoaiKhach, ['hoi_vien', 'vang_lai'], true)) {
    $testLoaiKhach = 'hoi_vien';
}
$testGio = trim((string) ($_GET['test_gio'] ?? date('H:i:s')));
$testResultHourly = null;
$testResultCombos = [];
$testError = '';

if ($testKvId > 0) {
    try {
        $testResultHourly = $bangGiaService->layDonGiaTheoGio($testKvId, $testLoaiKhach, $testGio);
        $testResultCombos = $bangGiaService->layDanhSachGoiCombo($testKvId, $testLoaiKhach, $testGio);
    } catch (Throwable $e) {
        $testError = $e->getMessage();
    }
}

$pageTitle = 'Quản lý bảng giá';
$activeMenu = 'bang_gia';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Bảng giá theo khu vực, khung giờ & đối tượng</h2>
        <small class="text-muted">Độ ưu tiên lớn hơn được chọn trước; khung giờ Từ &gt; Đến được hiểu là khung giờ qua đêm</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateBangGia">
        <i class="bi bi-plus-lg me-1"></i>Thêm bảng giá
    </button>
</div>

<!-- Khung Test thử tra cứu giá -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-2">
        <span class="fw-semibold text-primary"><i class="bi bi-calculator me-1"></i>Test thử tra cứu giá (BangGiaService)</span>
    </div>
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-medium mb-1">Khu vực</label>
                <select name="test_khu_vuc_id" class="form-select form-select-sm">
                    <?php foreach ($khuVucList as $kv): ?>
                        <option value="<?= (int) $kv['id'] ?>" <?= $testKvId === (int) $kv['id'] ? 'selected' : '' ?>>
                            <?= e($kv['ten_khu_vuc']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Đối tượng</label>
                <select name="test_loai_khach" class="form-select form-select-sm">
                    <option value="hoi_vien" <?= $testLoaiKhach === 'hoi_vien' ? 'selected' : '' ?>>Hội viên</option>
                    <option value="vang_lai" <?= $testLoaiKhach === 'vang_lai' ? 'selected' : '' ?>>Khách vãng lai</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Giờ giả lập</label>
                <input type="time" step="1" name="test_gio" class="form-control form-control-sm" value="<?= e($testGio) ?>">
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-search me-1"></i>Tra cứu thử
                </button>
            </div>
        </form>

        <?php if ($testError !== ''): ?>
            <div class="alert alert-danger mt-3 mb-0 py-2 small"><?= e($testError) ?></div>
        <?php elseif ($testKvId > 0): ?>
            <div class="row g-3 mt-1">
                <div class="col-12 col-md-6">
                    <div class="p-3 bg-light rounded-2 h-100">
                        <div class="small text-muted mb-1">Đơn giá theo giờ khớp nhất:</div>
                        <?php if ($testResultHourly): ?>
                            <div class="fw-bold text-success fs-5">
                                <?= e(formatVND($testResultHourly['don_gia'])) ?> / giờ
                            </div>
                            <div class="small">
                                Quy tắc: <strong><?= e($testResultHourly['ten_bang_gia']) ?></strong>
                                (Ưu tiên: <?= (int) $testResultHourly['uu_tien'] ?>,
                                <?= e(substr((string) $testResultHourly['khung_gio_tu'], 0, 5)) ?> - <?= e(substr((string) $testResultHourly['khung_gio_den'], 0, 5)) ?>)
                            </div>
                        <?php else: ?>
                            <div class="text-danger fw-semibold">Chưa có quy tắc giá theo giờ phù hợp!</div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <div class="p-3 bg-light rounded-2 h-100">
                        <div class="small text-muted mb-1">Gói combo khả dụng tại giờ này:</div>
                        <?php if ($testResultCombos !== []): ?>
                            <ul class="mb-0 ps-3 small">
                                <?php foreach ($testResultCombos as $cb): ?>
                                    <li>
                                        <strong><?= e($cb['ten_bang_gia']) ?></strong>:
                                        <?= e(formatVND($cb['don_gia'])) ?> / <?= (int) $cb['thoi_luong_goi_phut'] ?> phút
                                        (<?= e(substr((string) $cb['khung_gio_tu'], 0, 5)) ?> - <?= e(substr((string) $cb['khung_gio_den'], 0, 5)) ?>)
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <div class="text-muted small">Không có gói combo nào áp dụng tại khung giờ này.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Danh sách bảng giá -->
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Khu vực</th>
                    <th>Tên bảng giá</th>
                    <th>Loại</th>
                    <th>Đối tượng</th>
                    <th>Khung giờ</th>
                    <th class="text-end">Đơn giá</th>
                    <th class="text-center">Ưu tiên</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end" style="width: 190px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($bangGiaList === []): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Chưa có bảng giá nào.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($bangGiaList as $bg): ?>
                        <?php
                        $isOvernight = $bg['khung_gio_tu'] > $bg['khung_gio_den'];
                        $doiTuongLabel = match ($bg['doi_tuong']) {
                            'hoi_vien' => ['bg-info text-dark', 'Hội viên'],
                            'vang_lai' => ['bg-warning text-dark', 'Vãng lai'],
                            default    => ['bg-secondary', 'Tất cả'],
                        };
                        ?>
                        <tr>
                            <td><?= e($bg['ten_khu_vuc']) ?></td>
                            <td class="fw-semibold"><?= e($bg['ten_bang_gia']) ?></td>
                            <td>
                                <?php if ($bg['loai_gia'] === 'goi_combo'): ?>
                                    <span class="badge text-bg-primary">Combo (<?= (int) $bg['thoi_luong_goi_phut'] ?>p)</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border">Theo giờ</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $doiTuongLabel[0] ?>"><?= e($doiTuongLabel[1]) ?></span></td>
                            <td class="font-monospace small">
                                <?= e(substr((string) $bg['khung_gio_tu'], 0, 5)) ?> - <?= e(substr((string) $bg['khung_gio_den'], 0, 5)) ?>
                                <?php if ($isOvernight): ?>
                                    <span class="badge bg-dark-subtle text-dark-emphasis ms-1">Qua đêm</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold"><?= e(formatVND($bg['don_gia'])) ?></td>
                            <td class="text-center"><?= (int) $bg['uu_tien'] ?></td>
                            <td class="text-center">
                                <span class="badge <?= $bg['trang_thai'] === 'hoat_dong' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $bg['trang_thai'] === 'hoat_dong' ? 'Hoạt động' : 'Ngưng' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-edit-bg"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditBangGia"
                                        data-id="<?= (int) $bg['id'] ?>"
                                        data-khuvuc="<?= (int) $bg['khu_vuc_id'] ?>"
                                        data-ten="<?= e($bg['ten_bang_gia']) ?>"
                                        data-loai="<?= e($bg['loai_gia']) ?>"
                                        data-doituong="<?= e($bg['doi_tuong']) ?>"
                                        data-tu="<?= e($bg['khung_gio_tu']) ?>"
                                        data-den="<?= e($bg['khung_gio_den']) ?>"
                                        data-dongia="<?= e((string) ((float) $bg['don_gia'])) ?>"
                                        data-thoiluong="<?= e((string) ($bg['thoi_luong_goi_phut'] ?? '')) ?>"
                                        data-uutien="<?= (int) $bg['uu_tien'] ?>"
                                        data-trangthai="<?= e($bg['trang_thai']) ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $bg['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Đổi trạng thái">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </button>
                                </form>

                                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm bảng giá này?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $bg['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa mềm">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Thêm Bảng Giá -->
<div class="modal fade" id="modalCreateBangGia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Thêm quy tắc bảng giá</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Khu vực <span class="text-danger">*</span></label>
                        <select name="khu_vuc_id" class="form-select" required>
                            <?php foreach ($khuVucList as $kv): ?>
                                <option value="<?= (int) $kv['id'] ?>"><?= e($kv['ten_khu_vuc']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Tên bảng giá <span class="text-danger">*</span></label>
                        <input type="text" name="ten_bang_gia" class="form-control" maxlength="100" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Loại giá</label>
                        <select name="loai_gia" id="create_bg_loai" class="form-select">
                            <option value="theo_gio">Theo giờ</option>
                            <option value="goi_combo">Gói combo</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Đối tượng</label>
                        <select name="doi_tuong" class="form-select">
                            <option value="tat_ca">Tất cả</option>
                            <option value="hoi_vien">Hội viên</option>
                            <option value="vang_lai">Khách vãng lai</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Độ ưu tiên</label>
                        <input type="number" name="uu_tien" class="form-control" value="1">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Khung giờ từ</label>
                        <input type="time" step="1" name="khung_gio_tu" class="form-control" value="00:00:00" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Khung giờ đến</label>
                        <input type="time" step="1" name="khung_gio_den" class="form-control" value="23:59:59" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Đơn giá (VNĐ) <span class="text-danger">*</span></label>
                        <input type="number" name="don_gia" class="form-control" min="0" step="500" required>
                    </div>
                    <div class="col-md-6 d-none" id="create_bg_thoiluong_wrap">
                        <label class="form-label fw-medium">Thời lượng gói combo (phút) <span class="text-danger">*</span></label>
                        <input type="number" name="thoi_luong_goi_phut" id="create_bg_thoiluong" class="form-control" min="1">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="ngung">Ngưng</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu bảng giá</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Bảng Giá -->
<div class="modal fade" id="modalEditBangGia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_bg_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật quy tắc bảng giá</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Khu vực <span class="text-danger">*</span></label>
                        <select name="khu_vuc_id" id="edit_bg_khuvuc" class="form-select" required>
                            <?php foreach ($khuVucList as $kv): ?>
                                <option value="<?= (int) $kv['id'] ?>"><?= e($kv['ten_khu_vuc']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Tên bảng giá <span class="text-danger">*</span></label>
                        <input type="text" name="ten_bang_gia" id="edit_bg_ten" class="form-control" maxlength="100" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Loại giá</label>
                        <select name="loai_gia" id="edit_bg_loai" class="form-select">
                            <option value="theo_gio">Theo giờ</option>
                            <option value="goi_combo">Gói combo</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Đối tượng</label>
                        <select name="doi_tuong" id="edit_bg_doituong" class="form-select">
                            <option value="tat_ca">Tất cả</option>
                            <option value="hoi_vien">Hội viên</option>
                            <option value="vang_lai">Khách vãng lai</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Độ ưu tiên</label>
                        <input type="number" name="uu_tien" id="edit_bg_uutien" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Khung giờ từ</label>
                        <input type="time" step="1" name="khung_gio_tu" id="edit_bg_tu" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Khung giờ đến</label>
                        <input type="time" step="1" name="khung_gio_den" id="edit_bg_den" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Đơn giá (VNĐ) <span class="text-danger">*</span></label>
                        <input type="number" name="don_gia" id="edit_bg_dongia" class="form-control" min="0" step="500" required>
                    </div>
                    <div class="col-md-6 d-none" id="edit_bg_thoiluong_wrap">
                        <label class="form-label fw-medium">Thời lượng gói combo (phút) <span class="text-danger">*</span></label>
                        <input type="number" name="thoi_luong_goi_phut" id="edit_bg_thoiluong" class="form-control" min="1">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" id="edit_bg_trangthai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="ngung">Ngưng</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Cập nhật</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function toggleComboDuration(selectEl, wrapEl, inputEl) {
    if (!selectEl || !wrapEl || !inputEl) return;
    const isCombo = selectEl.value === 'goi_combo';
    wrapEl.classList.toggle('d-none', !isCombo);
    inputEl.required = isCombo;
    if (!isCombo) {
        inputEl.value = '';
    }
}

const createLoai = document.getElementById('create_bg_loai');
const createWrap = document.getElementById('create_bg_thoiluong_wrap');
const createInput = document.getElementById('create_bg_thoiluong');
createLoai?.addEventListener('change', () => toggleComboDuration(createLoai, createWrap, createInput));

const editLoai = document.getElementById('edit_bg_loai');
const editWrap = document.getElementById('edit_bg_thoiluong_wrap');
const editInput = document.getElementById('edit_bg_thoiluong');
editLoai?.addEventListener('change', () => toggleComboDuration(editLoai, editWrap, editInput));

document.querySelectorAll('.btn-edit-bg').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit_bg_id').value = this.dataset.id || '';
        document.getElementById('edit_bg_khuvuc').value = this.dataset.khuvuc || '';
        document.getElementById('edit_bg_ten').value = this.dataset.ten || '';
        document.getElementById('edit_bg_loai').value = this.dataset.loai || 'theo_gio';
        document.getElementById('edit_bg_doituong').value = this.dataset.doituong || 'tat_ca';
        document.getElementById('edit_bg_tu').value = this.dataset.tu || '00:00:00';
        document.getElementById('edit_bg_den').value = this.dataset.den || '23:59:59';
        document.getElementById('edit_bg_dongia').value = this.dataset.dongia || '0';
        document.getElementById('edit_bg_thoiluong').value = this.dataset.thoiluong || '';
        document.getElementById('edit_bg_uutien').value = this.dataset.uutien || '0';
        document.getElementById('edit_bg_trangthai').value = this.dataset.trangthai || 'hoat_dong';
        toggleComboDuration(editLoai, editWrap, editInput);
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
