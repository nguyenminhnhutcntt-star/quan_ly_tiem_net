<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $tenKhuVuc = trim((string) ($_POST['ten_khu_vuc'] ?? ''));
            $moTa = trim((string) ($_POST['mo_ta'] ?? ''));
            $cauHinhPc = trim((string) ($_POST['cau_hinh_pc'] ?? ''));
            $gameNoiBat = trim((string) ($_POST['game_noi_bat'] ?? ''));
            $trangThai = (string) ($_POST['trang_thai'] ?? 'hoat_dong');

            if ($tenKhuVuc === '') {
                throw new InvalidArgumentException('Tên khu vực không được để trống.');
            }
            if (!in_array($trangThai, ['hoat_dong', 'ngung'], true)) {
                throw new InvalidArgumentException('Trạng thái khu vực không hợp lệ.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO khu_vuc (ten_khu_vuc, mo_ta, cau_hinh_pc, game_noi_bat, trang_thai)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                mb_substr($tenKhuVuc, 0, 100),
                $moTa !== '' ? mb_substr($moTa, 0, 255) : null,
                $cauHinhPc !== '' ? mb_substr($cauHinhPc, 0, 255) : null,
                $gameNoiBat !== '' ? mb_substr($gameNoiBat, 0, 255) : null,
                $trangThai,
            ]);

            $newId = (int) $pdo->lastInsertId();
            $audit->ghiNhatKy((int) $user['id'], (string) $user['vai_tro'], 'TAO_KHU_VUC', 'khu_vuc', $newId, null, [
                'ten_khu_vuc'  => $tenKhuVuc,
                'mo_ta'        => $moTa,
                'cau_hinh_pc'  => $cauHinhPc,
                'game_noi_bat' => $gameNoiBat,
                'trang_thai'   => $trangThai,
            ]);

            setFlash('success', 'Thêm khu vực thành công.');
            redirect('admin/khu_vuc.php');
        }

        if ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $tenKhuVuc = trim((string) ($_POST['ten_khu_vuc'] ?? ''));
            $moTa = trim((string) ($_POST['mo_ta'] ?? ''));
            $cauHinhPc = trim((string) ($_POST['cau_hinh_pc'] ?? ''));
            $gameNoiBat = trim((string) ($_POST['game_noi_bat'] ?? ''));
            $trangThai = (string) ($_POST['trang_thai'] ?? 'hoat_dong');

            if ($id <= 0 || $tenKhuVuc === '') {
                throw new InvalidArgumentException('Thông tin cập nhật khu vực không hợp lệ.');
            }
            if (!in_array($trangThai, ['hoat_dong', 'ngung'], true)) {
                throw new InvalidArgumentException('Trạng thái khu vực không hợp lệ.');
            }

            $stmtOld = $pdo->prepare('SELECT * FROM khu_vuc WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy khu vực cần sửa.');
            }

            $stmt = $pdo->prepare(
                'UPDATE khu_vuc
                 SET ten_khu_vuc = ?, mo_ta = ?, cau_hinh_pc = ?, game_noi_bat = ?, trang_thai = ?
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([
                mb_substr($tenKhuVuc, 0, 100),
                $moTa !== '' ? mb_substr($moTa, 0, 255) : null,
                $cauHinhPc !== '' ? mb_substr($cauHinhPc, 0, 255) : null,
                $gameNoiBat !== '' ? mb_substr($gameNoiBat, 0, 255) : null,
                $trangThai,
                $id,
            ]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'SUA_KHU_VUC',
                'khu_vuc',
                $id,
                [
                    'ten_khu_vuc'  => $oldRow['ten_khu_vuc'],
                    'mo_ta'        => $oldRow['mo_ta'],
                    'cau_hinh_pc'  => $oldRow['cau_hinh_pc'] ?? null,
                    'game_noi_bat' => $oldRow['game_noi_bat'] ?? null,
                    'trang_thai'   => $oldRow['trang_thai'],
                ],
                [
                    'ten_khu_vuc'  => $tenKhuVuc,
                    'mo_ta'        => $moTa,
                    'cau_hinh_pc'  => $cauHinhPc,
                    'game_noi_bat' => $gameNoiBat,
                    'trang_thai'   => $trangThai,
                ]
            );

            setFlash('success', 'Cập nhật khu vực thành công.');
            redirect('admin/khu_vuc.php');
        }

        if ($action === 'toggle_status') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM khu_vuc WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy khu vực.');
            }

            $newStatus = $oldRow['trang_thai'] === 'hoat_dong' ? 'ngung' : 'hoat_dong';
            $pdo->prepare('UPDATE khu_vuc SET trang_thai = ? WHERE id = ?')->execute([$newStatus, $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'DOI_TRANG_THAI_KHU_VUC',
                'khu_vuc',
                $id,
                ['trang_thai' => $oldRow['trang_thai']],
                ['trang_thai' => $newStatus]
            );

            setFlash('success', 'Đã đổi trạng thái khu vực.');
            redirect('admin/khu_vuc.php');
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM khu_vuc WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy khu vực cần xóa.');
            }

            $stmtCheckMay = $pdo->prepare('SELECT COUNT(*) FROM may WHERE khu_vuc_id = ? AND deleted_at IS NULL');
            $stmtCheckMay->execute([$id]);
            $soMay = (int) $stmtCheckMay->fetchColumn();
            if ($soMay > 0) {
                throw new RuntimeException(
                    sprintf('Không thể xóa mềm khu vực "%s" vì vẫn còn %d máy trạm chưa xóa.', $oldRow['ten_khu_vuc'], $soMay)
                );
            }

            $pdo->prepare('UPDATE khu_vuc SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'XOA_KHU_VUC',
                'khu_vuc',
                $id,
                ['ten_khu_vuc' => $oldRow['ten_khu_vuc'], 'trang_thai' => $oldRow['trang_thai']],
                ['deleted_at' => date('Y-m-d H:i:s')]
            );

            setFlash('success', 'Đã xóa mềm khu vực thành công.');
            redirect('admin/khu_vuc.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/khu_vuc.php');
    }
}

$khuVucList = $pdo->query(
    'SELECT kv.*,
            (SELECT COUNT(*) FROM may m WHERE m.khu_vuc_id = kv.id AND m.deleted_at IS NULL) AS so_may
     FROM khu_vuc kv
     WHERE kv.deleted_at IS NULL
     ORDER BY kv.id ASC'
)->fetchAll();

$pageTitle = 'Quản lý khu vực';
$activeMenu = 'khu_vuc';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Danh sách khu vực máy</h2>
        <small class="text-muted">Phân khu cấu hình PC, game cài sẵn (hiển thị trang chủ) và áp dụng bảng giá theo khu vực</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateKhuVuc">
        <i class="bi bi-plus-lg me-1"></i>Thêm khu vực
    </button>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 60px;">ID</th>
                    <th>Tên khu vực &amp; Mô tả</th>
                    <th>Cấu hình PC &amp; Game nổi bật</th>
                    <th class="text-center">Số máy</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end" style="width: 210px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($khuVucList === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Chưa có khu vực nào.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($khuVucList as $kv): ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $kv['id'] ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($kv['ten_khu_vuc']) ?></div>
                                <?php if (!empty($kv['mo_ta'])): ?>
                                    <small class="text-muted"><?= e($kv['mo_ta']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if (!empty($kv['cau_hinh_pc'])): ?>
                                    <div><i class="bi bi-cpu text-primary me-1"></i><?= e($kv['cau_hinh_pc']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($kv['game_noi_bat'])): ?>
                                    <div class="text-muted"><i class="bi bi-controller text-success me-1"></i><?= e($kv['game_noi_bat']) ?></div>
                                <?php endif; ?>
                                <?php if (empty($kv['cau_hinh_pc']) && empty($kv['game_noi_bat'])): ?>
                                    <span class="text-muted">Chưa cập nhật</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= (int) $kv['so_may'] ?> máy</span>
                            </td>
                            <td class="text-center">
                                <?php if ($kv['trang_thai'] === 'hoat_dong'): ?>
                                    <span class="badge text-bg-success">Hoạt động</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Ngưng</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-edit-kv"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditKhuVuc"
                                        data-id="<?= (int) $kv['id'] ?>"
                                        data-ten="<?= e($kv['ten_khu_vuc']) ?>"
                                        data-mota="<?= e($kv['mo_ta'] ?? '') ?>"
                                        data-cauhinh="<?= e($kv['cau_hinh_pc'] ?? '') ?>"
                                        data-game="<?= e($kv['game_noi_bat'] ?? '') ?>"
                                        data-trangthai="<?= e($kv['trang_thai']) ?>">
                                    <i class="bi bi-pencil"></i> Sửa
                                </button>

                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $kv['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Đổi trạng thái">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </button>
                                </form>

                                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm khu vực này?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $kv['id'] ?>">
                                    <button type="submit"
                                            class="btn btn-sm btn-outline-danger"
                                            <?= (int) $kv['so_may'] > 0 ? 'title="Còn máy chưa xóa"' : 'title="Xóa mềm"' ?>>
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

<!-- Modal Thêm Khu Vực -->
<div class="modal fade" id="modalCreateKhuVuc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Thêm khu vực mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label fw-medium">Tên khu vực <span class="text-danger">*</span></label>
                        <input type="text" name="ten_khu_vuc" class="form-control" maxlength="100" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="ngung">Ngưng</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Cấu hình PC (CPU / VGA / RAM / Màn hình)</label>
                        <input type="text" name="cau_hinh_pc" class="form-control" maxlength="255" placeholder="VD: Core i5-13400F | RTX 4060 | RAM 16GB | Màn 180Hz">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Game nổi bật cài sẵn</label>
                        <input type="text" name="game_noi_bat" class="form-control" maxlength="255" placeholder="VD: Valorant, LMHT, PUBG, CS2, FC Online">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Mô tả thêm</label>
                        <textarea name="mo_ta" class="form-control" rows="2" maxlength="255"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu khu vực</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Khu Vực -->
<div class="modal fade" id="modalEditKhuVuc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_kv_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật khu vực</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label fw-medium">Tên khu vực <span class="text-danger">*</span></label>
                        <input type="text" name="ten_khu_vuc" id="edit_kv_ten" class="form-control" maxlength="100" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" id="edit_kv_trangthai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="ngung">Ngưng</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Cấu hình PC (CPU / VGA / RAM / Màn hình)</label>
                        <input type="text" name="cau_hinh_pc" id="edit_kv_cauhinh" class="form-control" maxlength="255">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Game nổi bật cài sẵn</label>
                        <input type="text" name="game_noi_bat" id="edit_kv_game" class="form-control" maxlength="255">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Mô tả thêm</label>
                        <textarea name="mo_ta" id="edit_kv_mota" class="form-control" rows="2" maxlength="255"></textarea>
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
document.querySelectorAll('.btn-edit-kv').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit_kv_id').value = this.dataset.id || '';
        document.getElementById('edit_kv_ten').value = this.dataset.ten || '';
        document.getElementById('edit_kv_mota').value = this.dataset.mota || '';
        document.getElementById('edit_kv_cauhinh').value = this.dataset.cauhinh || '';
        document.getElementById('edit_kv_game').value = this.dataset.game || '';
        document.getElementById('edit_kv_trangthai').value = this.dataset.trangthai || 'hoat_dong';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>