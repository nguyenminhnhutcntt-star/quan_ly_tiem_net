<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $khuVucId = (int) ($_POST['khu_vuc_id'] ?? 0);
            $tenMay = trim((string) ($_POST['ten_may'] ?? ''));
            $trangThai = (string) ($_POST['trang_thai'] ?? 'trong');
            $ghiChu = trim((string) ($_POST['ghi_chu'] ?? ''));

            if ($khuVucId <= 0 || $tenMay === '') {
                throw new InvalidArgumentException('Vui lòng chọn khu vực và nhập tên máy.');
            }
            if (!in_array($trangThai, ['trong', 'bao_tri'], true)) {
                throw new InvalidArgumentException('Trạng thái khởi tạo chỉ được chọn Trống hoặc Bảo trì.');
            }

            $stmtKv = $pdo->prepare('SELECT id FROM khu_vuc WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtKv->execute([$khuVucId]);
            if (!$stmtKv->fetch()) {
                throw new RuntimeException('Khu vực được chọn không tồn tại.');
            }

            $stmtDup = $pdo->prepare('SELECT id FROM may WHERE ten_may = ? AND deleted_at IS NULL LIMIT 1');
            $stmtDup->execute([$tenMay]);
            if ($stmtDup->fetch()) {
                throw new RuntimeException('Tên máy "' . $tenMay . '" đã tồn tại.');
            }

            $maDinhDanh = 'tok_' . bin2hex(random_bytes(20));

            $stmt = $pdo->prepare(
                'INSERT INTO may (khu_vuc_id, ten_may, ma_dinh_danh, trang_thai, ghi_chu)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $khuVucId,
                mb_substr($tenMay, 0, 30),
                $maDinhDanh,
                $trangThai,
                $ghiChu !== '' ? mb_substr($ghiChu, 0, 255) : null,
            ]);

            $newId = (int) $pdo->lastInsertId();
            $audit->ghiNhatKy((int) $user['id'], (string) $user['vai_tro'], 'TAO_MAY', 'may', $newId, null, [
                'khu_vuc_id'   => $khuVucId,
                'ten_may'      => $tenMay,
                'ma_dinh_danh' => $maDinhDanh,
                'trang_thai'   => $trangThai,
                'ghi_chu'      => $ghiChu,
            ]);

            setFlash('success', 'Đã thêm máy "' . $tenMay . '" thành công.');
            redirect('admin/quan_ly_may.php');
        }

        if ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $khuVucId = (int) ($_POST['khu_vuc_id'] ?? 0);
            $tenMay = trim((string) ($_POST['ten_may'] ?? ''));
            $trangThai = (string) ($_POST['trang_thai'] ?? 'trong');
            $ghiChu = trim((string) ($_POST['ghi_chu'] ?? ''));

            if ($id <= 0 || $khuVucId <= 0 || $tenMay === '') {
                throw new InvalidArgumentException('Thông tin cập nhật máy không hợp lệ.');
            }

            $stmtOld = $pdo->prepare('SELECT * FROM may WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy máy cần cập nhật.');
            }

            $stmtKv = $pdo->prepare('SELECT id FROM khu_vuc WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtKv->execute([$khuVucId]);
            if (!$stmtKv->fetch()) {
                throw new RuntimeException('Khu vực không tồn tại.');
            }

            $stmtDup = $pdo->prepare('SELECT id FROM may WHERE ten_may = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
            $stmtDup->execute([$tenMay, $id]);
            if ($stmtDup->fetch()) {
                throw new RuntimeException('Tên máy "' . $tenMay . '" đã tồn tại.');
            }

            if ($oldRow['trang_thai'] === 'dang_su_dung') {
                if (in_array($trangThai, ['trong', 'bao_tri'], true)) {
                    throw new RuntimeException('Không thể đổi trạng thái thành Trống/Bảo trì khi máy đang có người sử dụng.');
                }
                $trangThai = 'dang_su_dung';
                if ($khuVucId !== (int) $oldRow['khu_vuc_id']) {
                    throw new RuntimeException('Không thể đổi khu vực khi máy đang có phiên chơi.');
                }
            } elseif (!in_array($trangThai, ['trong', 'bao_tri'], true)) {
                throw new InvalidArgumentException('Trạng thái máy không hợp lệ.');
            }

            $stmt = $pdo->prepare(
                'UPDATE may SET khu_vuc_id = ?, ten_may = ?, trang_thai = ?, ghi_chu = ?
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([
                $khuVucId,
                mb_substr($tenMay, 0, 30),
                $trangThai,
                $ghiChu !== '' ? mb_substr($ghiChu, 0, 255) : null,
                $id,
            ]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'SUA_MAY',
                'may',
                $id,
                [
                    'khu_vuc_id' => $oldRow['khu_vuc_id'],
                    'ten_may'    => $oldRow['ten_may'],
                    'trang_thai' => $oldRow['trang_thai'],
                    'ghi_chu'    => $oldRow['ghi_chu'],
                ],
                [
                    'khu_vuc_id' => $khuVucId,
                    'ten_may'    => $tenMay,
                    'trang_thai' => $trangThai,
                    'ghi_chu'    => $ghiChu,
                ]
            );

            setFlash('success', 'Đã cập nhật thông tin máy "' . $tenMay . '".');
            redirect('admin/quan_ly_may.php');
        }

        if ($action === 'toggle_status') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM may WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy máy.');
            }
            if ($oldRow['trang_thai'] === 'dang_su_dung') {
                throw new RuntimeException('Máy đang được sử dụng, không thể chuyển trạng thái Trống/Bảo trì.');
            }

            $newStatus = $oldRow['trang_thai'] === 'trong' ? 'bao_tri' : 'trong';
            $pdo->prepare('UPDATE may SET trang_thai = ? WHERE id = ?')->execute([$newStatus, $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'DOI_TRANG_THAI_MAY',
                'may',
                $id,
                ['trang_thai' => $oldRow['trang_thai']],
                ['trang_thai' => $newStatus]
            );

            setFlash('success', 'Đã cập nhật trạng thái máy "' . $oldRow['ten_may'] . '".');
            redirect('admin/quan_ly_may.php');
        }

        if ($action === 'regen_token') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM may WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy máy.');
            }

            $newToken = 'tok_' . bin2hex(random_bytes(20));
            $pdo->prepare('UPDATE may SET ma_dinh_danh = ? WHERE id = ?')->execute([$newToken, $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'DOI_TOKEN_MAY',
                'may',
                $id,
                ['ma_dinh_danh' => $oldRow['ma_dinh_danh']],
                ['ma_dinh_danh' => $newToken]
            );

            setFlash('success', 'Đã cấp lại pc_token mới cho máy "' . $oldRow['ten_may'] . '". Link cũ đã bị vô hiệu hóa.');
            redirect('admin/quan_ly_may.php');
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT * FROM may WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy máy cần xóa.');
            }
            if ($oldRow['trang_thai'] === 'dang_su_dung') {
                throw new RuntimeException('Không thể xóa mềm máy đang có phiên chơi hoạt động.');
            }

            $pdo->prepare('UPDATE may SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                (string) $user['vai_tro'],
                'XOA_MAY',
                'may',
                $id,
                ['ten_may' => $oldRow['ten_may'], 'trang_thai' => $oldRow['trang_thai']],
                ['deleted_at' => date('Y-m-d H:i:s')]
            );

            setFlash('success', 'Đã xóa mềm máy "' . $oldRow['ten_may'] . '".');
            redirect('admin/quan_ly_may.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/quan_ly_may.php');
    }
}

$filterKhuVuc = (int) ($_GET['khu_vuc_id'] ?? 0);
$filterTrangThai = (string) ($_GET['trang_thai'] ?? '');

$khuVucList = $pdo->query(
    'SELECT id, ten_khu_vuc, trang_thai FROM khu_vuc WHERE deleted_at IS NULL ORDER BY id ASC'
)->fetchAll();

$where = ['m.deleted_at IS NULL', 'kv.deleted_at IS NULL'];
$params = [];
if ($filterKhuVuc > 0) {
    $where[] = 'm.khu_vuc_id = ?';
    $params[] = $filterKhuVuc;
}
if (in_array($filterTrangThai, ['trong', 'dang_su_dung', 'bao_tri'], true)) {
    $where[] = 'm.trang_thai = ?';
    $params[] = $filterTrangThai;
}

$stmtMay = $pdo->prepare(
    'SELECT m.*, kv.ten_khu_vuc
     FROM may m
     INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY kv.id ASC, m.id ASC'
);
$stmtMay->execute($params);
$mayList = $stmtMay->fetchAll();

$pageTitle = 'Quản lý máy trạm';
$activeMenu = 'quan_ly_may';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Danh sách máy trạm & Token định danh</h2>
        <small class="text-muted">Mỗi máy trạm sử dụng link <code>pc_token</code> riêng để khóa định danh trình duyệt client</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateMay">
        <i class="bi bi-plus-lg me-1"></i>Thêm máy mới
    </button>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-center">
            <div class="col-auto">
                <select name="khu_vuc_id" class="form-select form-select-sm">
                    <option value="0">-- Tất cả khu vực --</option>
                    <?php foreach ($khuVucList as $kv): ?>
                        <option value="<?= (int) $kv['id'] ?>" <?= $filterKhuVuc === (int) $kv['id'] ? 'selected' : '' ?>>
                            <?= e($kv['ten_khu_vuc']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <select name="trang_thai" class="form-select form-select-sm">
                    <option value="">-- Tất cả trạng thái --</option>
                    <option value="trong" <?= $filterTrangThai === 'trong' ? 'selected' : '' ?>>Trống</option>
                    <option value="dang_su_dung" <?= $filterTrangThai === 'dang_su_dung' ? 'selected' : '' ?>>Đang sử dụng</option>
                    <option value="bao_tri" <?= $filterTrangThai === 'bao_tri' ? 'selected' : '' ?>>Bảo trì</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-primary">Lọc</button>
                <a href="<?= e(url('admin/quan_ly_may.php')) ?>" class="btn btn-sm btn-outline-secondary">Đặt lại</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Tên máy</th>
                    <th>Khu vực</th>
                    <th class="text-center">Trạng thái</th>
                    <th>Link máy trạm (pc_token)</th>
                    <th>Ghi chú</th>
                    <th class="text-end" style="width: 260px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($mayList === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Không có máy nào phù hợp.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($mayList as $may): ?>
                        <?php
                        $clientPath = rtrim((string) BASE_URL, '/') . '/client/index.php?pc_token=' . $may['ma_dinh_danh'];
                        $clientFullLink = fullUrl('client/index.php?pc_token=' . $may['ma_dinh_danh']);
                        $badge = match ($may['trang_thai']) {
                            'dang_su_dung' => ['bg-primary', 'Đang sử dụng'],
                            'bao_tri'      => ['bg-secondary', 'Bảo trì'],
                            default        => ['bg-success', 'Trống'],
                        };
                        ?>
                        <tr>
                            <td class="fw-bold"><?= e($may['ten_may']) ?></td>
                            <td><?= e($may['ten_khu_vuc']) ?></td>
                            <td class="text-center">
                                <span class="badge <?= $badge[0] ?>"><?= e($badge[1]) ?></span>
                            </td>
                            <td style="min-width: 290px;">
                                <div class="input-group input-group-sm">
                                    <input type="text"
                                           class="form-control font-monospace small"
                                           value="<?= e($clientPath) ?>"
                                           readonly
                                           title="<?= e($clientFullLink) ?>">
                                    <button type="button"
                                            class="btn btn-outline-primary btn-copy-link"
                                            data-link="<?= e($clientFullLink) ?>">
                                        <i class="bi bi-clipboard"></i> Copy Link
                                    </button>
                                </div>
                            </td>
                            <td class="text-muted small"><?= e($may['ghi_chu'] ?? '') ?></td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-edit-may"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditMay"
                                        data-id="<?= (int) $may['id'] ?>"
                                        data-khuvuc="<?= (int) $may['khu_vuc_id'] ?>"
                                        data-ten="<?= e($may['ten_may']) ?>"
                                        data-trangthai="<?= e($may['trang_thai']) ?>"
                                        data-ghichu="<?= e($may['ghi_chu'] ?? '') ?>">
                                    <i class="bi bi-pencil"></i> Sửa
                                </button>

                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $may['id'] ?>">
                                    <button type="submit"
                                            class="btn btn-sm btn-outline-warning"
                                            <?= $may['trang_thai'] === 'dang_su_dung' ? 'disabled title="Máy đang sử dụng"' : 'title="Chuyển Trống / Bảo trì"' ?>>
                                        <i class="bi bi-wrench-adjustable"></i>
                                    </button>
                                </form>

                                <form method="post" class="d-inline" onsubmit="return confirm('Đổi token sẽ vô hiệu hóa link cũ của máy này. Tiếp tục?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="regen_token">
                                    <input type="hidden" name="id" value="<?= (int) $may['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-info" title="Đổi Token">
                                        <i class="bi bi-key"></i> Đổi Token
                                    </button>
                                </form>

                                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm máy này?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $may['id'] ?>">
                                    <button type="submit"
                                            class="btn btn-sm btn-outline-danger"
                                            <?= $may['trang_thai'] === 'dang_su_dung' ? 'disabled title="Không thể xóa máy đang sử dụng"' : 'title="Xóa mềm"' ?>>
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

<!-- Modal Thêm Máy -->
<div class="modal fade" id="modalCreateMay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Thêm máy trạm mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Khu vực <span class="text-danger">*</span></label>
                    <select name="khu_vuc_id" class="form-select" required>
                        <?php foreach ($khuVucList as $kv): ?>
                            <option value="<?= (int) $kv['id'] ?>"><?= e($kv['ten_khu_vuc']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Tên máy <span class="text-danger">*</span></label>
                    <input type="text" name="ten_may" class="form-control" maxlength="30" placeholder="VD: VIP-03" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Trạng thái ban đầu</label>
                    <select name="trang_thai" class="form-select">
                        <option value="trong">Trống</option>
                        <option value="bao_tri">Bảo trì</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Ghi chú</label>
                    <input type="text" name="ghi_chu" class="form-control" maxlength="255">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Thêm máy & Sinh Token</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Máy -->
<div class="modal fade" id="modalEditMay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_may_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật máy trạm</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Khu vực <span class="text-danger">*</span></label>
                    <select name="khu_vuc_id" id="edit_may_khuvuc" class="form-select" required>
                        <?php foreach ($khuVucList as $kv): ?>
                            <option value="<?= (int) $kv['id'] ?>"><?= e($kv['ten_khu_vuc']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Tên máy <span class="text-danger">*</span></label>
                    <input type="text" name="ten_may" id="edit_may_ten" class="form-control" maxlength="30" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Trạng thái</label>
                    <select name="trang_thai" id="edit_may_trangthai" class="form-select">
                        <option value="trong">Trống</option>
                        <option value="bao_tri">Bảo trì</option>
                        <option value="dang_su_dung" id="opt_dang_su_dung" hidden>Đang sử dụng</option>
                    </select>
                    <div class="form-text text-danger d-none" id="edit_may_locked_note">
                        Máy đang có người chơi, không thể đổi sang Trống hoặc Bảo trì.
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Ghi chú</label>
                    <input type="text" name="ghi_chu" id="edit_may_ghichu" class="form-control" maxlength="255">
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
document.querySelectorAll('.btn-copy-link').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const link = this.dataset.link || '';
        const originalHtml = this.innerHTML;
        const button = this;

        function markCopied() {
            button.innerHTML = '<i class="bi bi-check-lg"></i> Đã copy';
            button.classList.remove('btn-outline-primary');
            button.classList.add('btn-success');
            setTimeout(function () {
                button.innerHTML = originalHtml;
                button.classList.remove('btn-success');
                button.classList.add('btn-outline-primary');
            }, 1500);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(link).then(markCopied).catch(function () {
                prompt('Copy link máy trạm:', link);
            });
        } else {
            prompt('Copy link máy trạm:', link);
        }
    });
});

document.querySelectorAll('.btn-edit-may').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const status = this.dataset.trangthai || 'trong';
        const statusSelect = document.getElementById('edit_may_trangthai');
        const optPlaying = document.getElementById('opt_dang_su_dung');
        const lockedNote = document.getElementById('edit_may_locked_note');

        document.getElementById('edit_may_id').value = this.dataset.id || '';
        document.getElementById('edit_may_khuvuc').value = this.dataset.khuvuc || '';
        document.getElementById('edit_may_ten').value = this.dataset.ten || '';
        document.getElementById('edit_may_ghichu').value = this.dataset.ghichu || '';

        if (status === 'dang_su_dung') {
            optPlaying.hidden = false;
            statusSelect.value = 'dang_su_dung';
            statusSelect.querySelectorAll('option[value="trong"], option[value="bao_tri"]').forEach(o => o.disabled = true);
            lockedNote.classList.remove('d-none');
        } else {
            optPlaying.hidden = true;
            statusSelect.querySelectorAll('option[value="trong"], option[value="bao_tri"]').forEach(o => o.disabled = false);
            statusSelect.value = status;
            lockedNote.classList.add('d-none');
        }
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
