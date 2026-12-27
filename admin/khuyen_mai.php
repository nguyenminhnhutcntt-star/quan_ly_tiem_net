<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);

$parseDateTime = static function (string $input): string {
    $raw = str_replace('T', ' ', trim($input));
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
        $raw .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $raw);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $raw) {
        throw new InvalidArgumentException('Định dạng ngày giờ khuyến mãi không hợp lệ.');
    }
    return $raw;
};

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create' || $action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $tenKm = trim((string) ($_POST['ten_khuyen_mai'] ?? ''));
            $napToiThieuRaw = str_replace([',', ' '], '', trim((string) ($_POST['nap_toi_thieu'] ?? '0')));
            $loaiTang = (string) ($_POST['loai_tang'] ?? 'phan_tram');
            $giaTriTangRaw = str_replace([',', ' '], '', trim((string) ($_POST['gia_tri_tang'] ?? '')));
            $tangToiDaRaw = str_replace([',', ' '], '', trim((string) ($_POST['tang_toi_da'] ?? '')));
            $ngayBatDau = $parseDateTime((string) ($_POST['ngay_bat_dau'] ?? ''));
            $ngayKetThuc = $parseDateTime((string) ($_POST['ngay_ket_thuc'] ?? ''));
            $trangThai = (string) ($_POST['trang_thai'] ?? 'hoat_dong');

            if ($tenKm === '') {
                throw new InvalidArgumentException('Tên chương trình khuyến mãi không được để trống.');
            }
            if (!is_numeric($napToiThieuRaw) || (float) $napToiThieuRaw < 0) {
                throw new InvalidArgumentException('Mức nạp tối thiểu không hợp lệ.');
            }
            if (!in_array($loaiTang, ['phan_tram', 'so_tien'], true)) {
                throw new InvalidArgumentException('Loại tặng không hợp lệ.');
            }
            if ($giaTriTangRaw === '' || !is_numeric($giaTriTangRaw) || (float) $giaTriTangRaw <= 0) {
                throw new InvalidArgumentException('Giá trị tặng phải lớn hơn 0.');
            }
            if ($loaiTang === 'phan_tram' && (float) $giaTriTangRaw > 500) {
                throw new InvalidArgumentException('Phần trăm khuyến mãi không được vượt quá 500%.');
            }
            $tangToiDa = null;
            if ($tangToiDaRaw !== '') {
                if (!is_numeric($tangToiDaRaw) || (float) $tangToiDaRaw <= 0) {
                    throw new InvalidArgumentException('Mức tặng tối đa phải lớn hơn 0 hoặc để trống.');
                }
                $tangToiDa = round((float) $tangToiDaRaw, 2);
            }
            if ($ngayKetThuc < $ngayBatDau) {
                throw new InvalidArgumentException('Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.');
            }
            if (!in_array($trangThai, ['hoat_dong', 'ngung'], true)) {
                throw new InvalidArgumentException('Trạng thái không hợp lệ.');
            }

            $newData = [
                'ten_khuyen_mai' => mb_substr($tenKm, 0, 150),
                'nap_toi_thieu'  => round((float) $napToiThieuRaw, 2),
                'loai_tang'      => $loaiTang,
                'gia_tri_tang'   => round((float) $giaTriTangRaw, 2),
                'tang_toi_da'    => $tangToiDa,
                'ngay_bat_dau'   => $ngayBatDau,
                'ngay_ket_thuc'  => $ngayKetThuc,
                'trang_thai'     => $trangThai,
            ];

            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO khuyen_mai
                     (ten_khuyen_mai, nap_toi_thieu, loai_tang, gia_tri_tang, tang_toi_da, ngay_bat_dau, ngay_ket_thuc, trang_thai)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute(array_values($newData));
                $newId = (int) $pdo->lastInsertId();

                $audit->ghiNhatKy((int) $user['id'], (string) $user['vai_tro'], 'TAO_KHUYEN_MAI', 'khuyen_mai', $newId, null, $newData);
                setFlash('success', 'Đã thêm chương trình khuyến mãi mới.');
                redirect('admin/khuyen_mai.php');
            }

            if ($id <= 0) {
                throw new InvalidArgumentException('Thiếu ID khuyến mãi.');
            }
            $stmtOld = $pdo->prepare('SELECT * FROM khuyen_mai WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy chương trình khuyến mãi.');
            }

            $stmt = $pdo->prepare(
                'UPDATE khuyen_mai
                 SET ten_khuyen_mai = ?, nap_toi_thieu = ?, loai_tang = ?, gia_tri_tang = ?,
                     tang_toi_da = ?, ngay_bat_dau = ?, ngay_ket_thuc = ?, trang_thai = ?
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([...array_values($newData), $id]);

            $oldData = [
                'ten_khuyen_mai' => $oldRow['ten_khuyen_mai'],
                'nap_toi_thieu'  => (float) $oldRow['nap_toi_thieu'],
                'loai_tang'      => $oldRow['loai_tang'],
                'gia_tri_tang'   => (float) $oldRow['gia_tri_tang'],
                'tang_toi_da'    => $oldRow['tang_toi_da'] !== null ? (float) $oldRow['tang_toi_da'] : null,
                'ngay_bat_dau'   => $oldRow['ngay_bat_dau'],
                'ngay_ket_thuc'  => $oldRow['ngay_ket_thuc'],
                'trang_thai'     => $oldRow['trang_thai'],
            ];

            $audit->ghiNhatKy((int) $user['id'], (string) $user['vai_tro'], 'SUA_KHUYEN_MAI', 'khuyen_mai', $id, $oldData, $newData);
            setFlash('success', 'Đã cập nhật chương trình khuyến mãi.');
            redirect('admin/khuyen_mai.php');
        }

        if ($action === 'toggle_status') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM khuyen_mai WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy chương trình khuyến mãi.');
            }

            $newStatus = $oldRow['trang_thai'] === 'hoat_dong' ? 'ngung' : 'hoat_dong';
            $pdo->prepare('UPDATE khuyen_mai SET trang_thai = ? WHERE id = ?')->execute([$newStatus, $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'DOI_TRANG_THAI_KHUYEN_MAI',
                'khuyen_mai',
                $id,
                ['trang_thai' => $oldRow['trang_thai']],
                ['trang_thai' => $newStatus]
            );

            setFlash('success', 'Đã đổi trạng thái khuyến mãi.');
            redirect('admin/khuyen_mai.php');
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM khuyen_mai WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy khuyến mãi cần xóa.');
            }

            $pdo->prepare('UPDATE khuyen_mai SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'XOA_KHUYEN_MAI',
                'khuyen_mai',
                $id,
                ['ten_khuyen_mai' => $oldRow['ten_khuyen_mai']],
                ['deleted_at' => date('Y-m-d H:i:s')]
            );

            setFlash('success', 'Đã xóa mềm chương trình khuyến mãi.');
            redirect('admin/khuyen_mai.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/khuyen_mai.php');
    }
}

$kmList = $pdo->query(
    'SELECT * FROM khuyen_mai WHERE deleted_at IS NULL ORDER BY id DESC'
)->fetchAll();

$nowStr = date('Y-m-d H:i:s');
$defaultStart = date('Y-m-d\TH:i');
$defaultEnd = date('Y-m-d\T23:59', strtotime('+30 days'));

$pageTitle = 'Quản lý khuyến mãi';
$activeMenu = 'khuyen_mai';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Chương trình khuyến mãi nạp tiền</h2>
        <small class="text-muted">Tiền tặng khuyến mãi được cộng vào số dư KM riêng của hội viên, không tính vào doanh thu thực thu</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateKm">
        <i class="bi bi-plus-lg me-1"></i>Thêm khuyến mãi
    </button>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Tên chương trình</th>
                    <th class="text-end">Nạp tối thiểu</th>
                    <th>Ưu đãi</th>
                    <th class="text-end">Tặng tối đa</th>
                    <th>Thời gian áp dụng</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end" style="width: 190px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($kmList === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Chưa có chương trình khuyến mãi nào.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($kmList as $km): ?>
                        <?php
                        $inEffect = ($km['trang_thai'] === 'hoat_dong' && $km['ngay_bat_dau'] <= $nowStr && $km['ngay_ket_thuc'] >= $nowStr);
                        $startLocal = date('Y-m-d\TH:i', strtotime((string) $km['ngay_bat_dau']));
                        $endLocal = date('Y-m-d\TH:i', strtotime((string) $km['ngay_ket_thuc']));
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($km['ten_khuyen_mai']) ?></div>
                                <?php if ($inEffect): ?>
                                    <span class="badge bg-success-subtle text-success-emphasis">Đang hiệu lực</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= e(formatVND($km['nap_toi_thieu'])) ?></td>
                            <td>
                                <?php if ($km['loai_tang'] === 'phan_tram'): ?>
                                    <span class="badge text-bg-info">Tặng <?= e(rtrim(rtrim(number_format((float) $km['gia_tri_tang'], 2, '.', ''), '0'), '.')) ?>%</span>
                                <?php else: ?>
                                    <span class="badge text-bg-primary">Tặng <?= e(formatVND($km['gia_tri_tang'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?= $km['tang_toi_da'] !== null ? e(formatVND($km['tang_toi_da'])) : '<span class="text-muted">Không giới hạn</span>' ?>
                            </td>
                            <td class="small">
                                <div>Từ: <?= e(formatDateTime($km['ngay_bat_dau'])) ?></div>
                                <div>Đến: <?= e(formatDateTime($km['ngay_ket_thuc'])) ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $km['trang_thai'] === 'hoat_dong' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $km['trang_thai'] === 'hoat_dong' ? 'Hoạt động' : 'Ngưng' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-edit-km"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditKm"
                                        data-id="<?= (int) $km['id'] ?>"
                                        data-ten="<?= e($km['ten_khuyen_mai']) ?>"
                                        data-nap="<?= e((string) ((float) $km['nap_toi_thieu'])) ?>"
                                        data-loai="<?= e($km['loai_tang']) ?>"
                                        data-giatri="<?= e((string) ((float) $km['gia_tri_tang'])) ?>"
                                        data-toida="<?= e($km['tang_toi_da'] !== null ? (string) ((float) $km['tang_toi_da']) : '') ?>"
                                        data-batdau="<?= e($startLocal) ?>"
                                        data-ketthuc="<?= e($endLocal) ?>"
                                        data-trangthai="<?= e($km['trang_thai']) ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $km['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Đổi trạng thái">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </button>
                                </form>

                                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm chương trình khuyến mãi này?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $km['id'] ?>">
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

<!-- Modal Thêm Khuyến Mãi -->
<div class="modal fade" id="modalCreateKm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Thêm chương trình khuyến mãi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-medium">Tên chương trình <span class="text-danger">*</span></label>
                        <input type="text" name="ten_khuyen_mai" class="form-control" maxlength="150" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Mức nạp tối thiểu (VNĐ)</label>
                        <input type="number" name="nap_toi_thieu" class="form-control" min="0" step="1000" value="0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Loại tặng</label>
                        <select name="loai_tang" class="form-select">
                            <option value="phan_tram">Phần trăm (%)</option>
                            <option value="so_tien">Số tiền cố định (VNĐ)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Giá trị tặng <span class="text-danger">*</span></label>
                        <input type="number" name="gia_tri_tang" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Tặng tối đa (VNĐ, để trống nếu không giới hạn)</label>
                        <input type="number" name="tang_toi_da" class="form-control" min="1000" step="1000">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Ngày bắt đầu <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="ngay_bat_dau" class="form-control" value="<?= e($defaultStart) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Ngày kết thúc <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="ngay_ket_thuc" class="form-control" value="<?= e($defaultEnd) ?>" required>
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
                <button type="submit" class="btn btn-primary">Lưu khuyến mãi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Khuyến Mãi -->
<div class="modal fade" id="modalEditKm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_km_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật chương trình khuyến mãi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-medium">Tên chương trình <span class="text-danger">*</span></label>
                        <input type="text" name="ten_khuyen_mai" id="edit_km_ten" class="form-control" maxlength="150" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Mức nạp tối thiểu (VNĐ)</label>
                        <input type="number" name="nap_toi_thieu" id="edit_km_nap" class="form-control" min="0" step="1000" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Loại tặng</label>
                        <select name="loai_tang" id="edit_km_loai" class="form-select">
                            <option value="phan_tram">Phần trăm (%)</option>
                            <option value="so_tien">Số tiền cố định (VNĐ)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Giá trị tặng <span class="text-danger">*</span></label>
                        <input type="number" name="gia_tri_tang" id="edit_km_giatri" class="form-control" min="1" step="0.01" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Tặng tối đa (VNĐ, để trống nếu không giới hạn)</label>
                        <input type="number" name="tang_toi_da" id="edit_km_toida" class="form-control" min="1000" step="1000">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Ngày bắt đầu <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="ngay_bat_dau" id="edit_km_batdau" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Ngày kết thúc <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="ngay_ket_thuc" id="edit_km_ketthuc" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" id="edit_km_trangthai" class="form-select">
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
document.querySelectorAll('.btn-edit-km').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit_km_id').value = this.dataset.id || '';
        document.getElementById('edit_km_ten').value = this.dataset.ten || '';
        document.getElementById('edit_km_nap').value = this.dataset.nap || '0';
        document.getElementById('edit_km_loai').value = this.dataset.loai || 'phan_tram';
        document.getElementById('edit_km_giatri').value = this.dataset.giatri || '';
        document.getElementById('edit_km_toida').value = this.dataset.toida || '';
        document.getElementById('edit_km_batdau').value = this.dataset.batdau || '';
        document.getElementById('edit_km_ketthuc').value = this.dataset.ketthuc || '';
        document.getElementById('edit_km_trangthai').value = this.dataset.trangthai || 'hoat_dong';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
