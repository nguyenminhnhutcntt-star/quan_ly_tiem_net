<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);
$authService = new AuthService($pdo);
$currentAdminId = (int) $user['id'];

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $tenDangNhap = trim((string) ($_POST['ten_dang_nhap'] ?? ''));
            $matKhau = (string) ($_POST['mat_khau'] ?? '');
            $hoTen = trim((string) ($_POST['ho_ten'] ?? ''));
            $sdt = trim((string) ($_POST['so_dien_thoai'] ?? ''));
            $vaiTro = (string) ($_POST['vai_tro'] ?? 'thu_ngan');
            $trangThai = (string) ($_POST['trang_thai'] ?? 'hoat_dong');

            if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $tenDangNhap)) {
                throw new InvalidArgumentException('Tên đăng nhập phải dài 3-50 ký tự (chỉ gồm chữ, số, _, ., -).');
            }
            if (mb_strlen($matKhau) < 6) {
                throw new InvalidArgumentException('Mật khẩu phải có ít nhất 6 ký tự.');
            }
            if ($hoTen === '') {
                throw new InvalidArgumentException('Họ tên nhân viên không được để trống.');
            }
            if (!in_array($vaiTro, ['admin', 'thu_ngan'], true)) {
                throw new InvalidArgumentException('Vai trò không hợp lệ.');
            }
            if (!in_array($trangThai, ['hoat_dong', 'khoa'], true)) {
                throw new InvalidArgumentException('Trạng thái không hợp lệ.');
            }

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO nhan_vien (ten_dang_nhap, mat_khau, ho_ten, so_dien_thoai, vai_tro, trang_thai)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $tenDangNhap,
                    password_hash($matKhau, PASSWORD_DEFAULT),
                    mb_substr($hoTen, 0, 100),
                    $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
                    $vaiTro,
                    $trangThai,
                ]);
            } catch (PDOException $e) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                if ($sqlState === '23000' || $driverCode === 1062) {
                    throw new RuntimeException('Tên đăng nhập "' . $tenDangNhap . '" đã tồn tại.');
                }
                throw $e;
            }

            $newId = (int) $pdo->lastInsertId();
            $audit->ghiNhatKy($currentAdminId, 'admin', 'TAO_NHAN_VIEN', 'nhan_vien', $newId, null, [
                'ten_dang_nhap' => $tenDangNhap,
                'ho_ten'        => $hoTen,
                'so_dien_thoai' => $sdt,
                'vai_tro'       => $vaiTro,
                'trang_thai'    => $trangThai,
            ]);

            setFlash('success', 'Đã thêm nhân viên "' . $hoTen . '" thành công.');
            redirect('admin/nhan_vien.php');
        }

        if ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $hoTen = trim((string) ($_POST['ho_ten'] ?? ''));
            $sdt = trim((string) ($_POST['so_dien_thoai'] ?? ''));
            $vaiTro = (string) ($_POST['vai_tro'] ?? 'thu_ngan');
            $trangThai = (string) ($_POST['trang_thai'] ?? 'hoat_dong');

            if ($id <= 0 || $hoTen === '') {
                throw new InvalidArgumentException('Thông tin nhân viên không hợp lệ.');
            }
            if (!in_array($vaiTro, ['admin', 'thu_ngan'], true) || !in_array($trangThai, ['hoat_dong', 'khoa'], true)) {
                throw new InvalidArgumentException('Vai trò hoặc trạng thái không hợp lệ.');
            }

            // Bảo vệ: Admin không được tự khóa hoặc tự hạ quyền của chính mình
            if ($id === $currentAdminId) {
                if ($vaiTro !== 'admin') {
                    throw new RuntimeException('Không thể tự hạ quyền tài khoản Admin đang đăng nhập.');
                }
                if ($trangThai !== 'hoat_dong') {
                    throw new RuntimeException('Không thể tự khóa tài khoản của chính mình đang đăng nhập.');
                }
            }

            $stmtOld = $pdo->prepare('SELECT * FROM nhan_vien WHERE id = ? LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy nhân viên.');
            }

            $pdo->prepare(
                'UPDATE nhan_vien SET ho_ten = ?, so_dien_thoai = ?, vai_tro = ?, trang_thai = ? WHERE id = ?'
            )->execute([
                mb_substr($hoTen, 0, 100),
                $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
                $vaiTro,
                $trangThai,
                $id,
            ]);

            $audit->ghiNhatKy(
                $currentAdminId,
                'admin',
                'SUA_NHAN_VIEN',
                'nhan_vien',
                $id,
                [
                    'ho_ten'        => $oldRow['ho_ten'],
                    'so_dien_thoai' => $oldRow['so_dien_thoai'],
                    'vai_tro'       => $oldRow['vai_tro'],
                    'trang_thai'    => $oldRow['trang_thai'],
                ],
                [
                    'ho_ten'        => $hoTen,
                    'so_dien_thoai' => $sdt,
                    'vai_tro'       => $vaiTro,
                    'trang_thai'    => $trangThai,
                ]
            );

            setFlash('success', 'Đã cập nhật thông tin nhân viên.');
            redirect('admin/nhan_vien.php');
        }

        if ($action === 'toggle_status') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === $currentAdminId) {
                throw new RuntimeException('Không thể tự khóa tài khoản của chính mình đang đăng nhập.');
            }

            $stmtOld = $pdo->prepare('SELECT * FROM nhan_vien WHERE id = ? LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy nhân viên.');
            }

            $newStatus = $oldRow['trang_thai'] === 'hoat_dong' ? 'khoa' : 'hoat_dong';
            $pdo->prepare('UPDATE nhan_vien SET trang_thai = ? WHERE id = ?')->execute([$newStatus, $id]);

            $audit->ghiNhatKy(
                $currentAdminId,
                'admin',
                'DOI_TRANG_THAI_NHAN_VIEN',
                'nhan_vien',
                $id,
                ['trang_thai' => $oldRow['trang_thai']],
                ['trang_thai' => $newStatus]
            );

            setFlash('success', $newStatus === 'khoa' ? 'Đã khóa tài khoản nhân viên.' : 'Đã mở khóa tài khoản nhân viên.');
            redirect('admin/nhan_vien.php');
        }

        if ($action === 'unlock_bruteforce') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmtOld = $pdo->prepare('SELECT id, ten_dang_nhap, failed_attempts, locked_until FROM nhan_vien WHERE id = ? LIMIT 1');
            $stmtOld->execute([$id]);
            $oldRow = $stmtOld->fetch();
            if (!$oldRow) {
                throw new RuntimeException('Không tìm thấy nhân viên.');
            }

            $pdo->prepare('UPDATE nhan_vien SET failed_attempts = 0, locked_until = NULL WHERE id = ?')
                ->execute([$id]);

            $audit->ghiNhatKy(
                $currentAdminId,
                'admin',
                'MO_KHOA_BRUTEFORCE',
                'nhan_vien',
                $id,
                ['failed_attempts' => (int) $oldRow['failed_attempts'], 'locked_until' => $oldRow['locked_until']],
                ['failed_attempts' => 0, 'locked_until' => null]
            );

            setFlash('success', 'Đã mở khóa tạm thời (brute-force) cho tài khoản "' . $oldRow['ten_dang_nhap'] . '".');
            redirect('admin/nhan_vien.php');
        }

        if ($action === 'reset_password') {
            $id = (int) ($_POST['id'] ?? 0);
            $matKhauMoi = (string) ($_POST['mat_khau_moi'] ?? '');
            $authService->adminResetMatKhau($currentAdminId, $id, $matKhauMoi);

            setFlash('success', 'Đã đặt lại mật khẩu cho nhân viên thành công.');
            redirect('admin/nhan_vien.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/nhan_vien.php');
    }
}

$nvList = $pdo->query('SELECT * FROM nhan_vien ORDER BY id ASC')->fetchAll();
$nowTs = time();

$pageTitle = 'Quản lý nhân viên';
$activeMenu = 'nhan_vien';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Danh sách nhân viên (Admin &amp; Thu ngân)</h2>
        <small class="text-muted">Quản lý phân quyền, trạng thái hoạt động, mở khóa brute-force và reset mật khẩu</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateNv">
        <i class="bi bi-person-plus me-1"></i>Thêm nhân viên
    </button>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Tài khoản</th>
                    <th>Họ tên &amp; SĐT</th>
                    <th class="text-center">Vai trò</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-center">Bảo mật Brute-force</th>
                    <th class="text-end" style="width: 310px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($nvList as $nv): ?>
                    <?php
                    $nid = (int) $nv['id'];
                    $isSelf = ($nid === $currentAdminId);
                    $lockedTs = !empty($nv['locked_until']) ? strtotime((string) $nv['locked_until']) : false;
                    $isBruteLocked = ($lockedTs !== false && $lockedTs > $nowTs);
                    ?>
                    <tr>
                        <td class="fw-semibold">#<?= $nid ?></td>
                        <td>
                            <code><?= e($nv['ten_dang_nhap']) ?></code>
                            <?php if ($isSelf): ?>
                                <span class="badge bg-primary-subtle text-primary-emphasis ms-1">Bạn</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($nv['ho_ten']) ?></div>
                            <small class="text-muted"><?= e($nv['so_dien_thoai'] ?? 'Chưa có SĐT') ?></small>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $nv['vai_tro'] === 'admin' ? 'bg-warning text-dark' : 'bg-info text-dark' ?>">
                                <?= $nv['vai_tro'] === 'admin' ? 'Admin' : 'Thu ngân' ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $nv['trang_thai'] === 'hoat_dong' ? 'text-bg-success' : 'text-bg-danger' ?>">
                                <?= $nv['trang_thai'] === 'hoat_dong' ? 'Hoạt động' : 'Đang khóa' ?>
                            </span>
                        </td>
                        <td class="text-center small">
                            <?php if ($isBruteLocked): ?>
                                <span class="badge text-bg-danger">Khóa đến <?= e(formatDateTime((string) $nv['locked_until'], 'H:i d/m')) ?></span>
                            <?php elseif ((int) $nv['failed_attempts'] > 0): ?>
                                <span class="badge text-bg-warning">Sai <?= (int) $nv['failed_attempts'] ?> lần</span>
                            <?php else: ?>
                                <span class="text-muted">Bình thường</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <button type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-nv"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditNv"
                                    data-id="<?= $nid ?>"
                                    data-username="<?= e($nv['ten_dang_nhap']) ?>"
                                    data-hoten="<?= e($nv['ho_ten']) ?>"
                                    data-sdt="<?= e($nv['so_dien_thoai'] ?? '') ?>"
                                    data-vaitro="<?= e($nv['vai_tro']) ?>"
                                    data-trangthai="<?= e($nv['trang_thai']) ?>"
                                    data-isself="<?= $isSelf ? '1' : '0' ?>">
                                <i class="bi bi-pencil"></i> Sửa
                            </button>

                            <button type="button"
                                    class="btn btn-sm btn-outline-secondary btn-reset-pw"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalResetPw"
                                    data-id="<?= $nid ?>"
                                    data-username="<?= e($nv['ten_dang_nhap']) ?>"
                                    title="Reset mật khẩu">
                                <i class="bi bi-key"></i>
                            </button>

                            <?php if ($isBruteLocked || (int) $nv['failed_attempts'] > 0): ?>
                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="unlock_bruteforce">
                                    <input type="hidden" name="id" value="<?= $nid ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success" title="Mở khóa brute-force">
                                        <i class="bi bi-shield-check"></i> Mở khóa BF
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (!$isSelf): ?>
                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= $nid ?>">
                                    <button type="submit"
                                            class="btn btn-sm <?= $nv['trang_thai'] === 'hoat_dong' ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                            title="<?= $nv['trang_thai'] === 'hoat_dong' ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?>">
                                        <i class="bi <?= $nv['trang_thai'] === 'hoat_dong' ? 'bi-lock' : 'bi-unlock' ?>"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Thêm Nhân Viên -->
<div class="modal fade" id="modalCreateNv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content" autocomplete="off">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Thêm nhân viên mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Tên đăng nhập <span class="text-danger">*</span></label>
                    <input type="text" name="ten_dang_nhap" class="form-control" maxlength="50" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Mật khẩu <span class="text-danger">*</span></label>
                    <input type="password" name="mat_khau" class="form-control" minlength="6" placeholder="Ít nhất 6 ký tự" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Họ tên <span class="text-danger">*</span></label>
                    <input type="text" name="ho_ten" class="form-control" maxlength="100" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Số điện thoại</label>
                    <input type="text" name="so_dien_thoai" class="form-control" maxlength="20">
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label fw-medium">Vai trò</label>
                        <select name="vai_tro" class="form-select">
                            <option value="thu_ngan">Thu ngân</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="khoa">Khóa</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Tạo tài khoản</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Nhân Viên -->
<div class="modal fade" id="modalEditNv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_nv_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật nhân viên <code id="edit_nv_username"></code></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Họ tên <span class="text-danger">*</span></label>
                    <input type="text" name="ho_ten" id="edit_nv_hoten" class="form-control" maxlength="100" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Số điện thoại</label>
                    <input type="text" name="so_dien_thoai" id="edit_nv_sdt" class="form-control" maxlength="20">
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label fw-medium">Vai trò</label>
                        <select name="vai_tro" id="edit_nv_vaitro" class="form-select">
                            <option value="thu_ngan">Thu ngân</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" id="edit_nv_trangthai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="khoa">Khóa</option>
                        </select>
                    </div>
                </div>
                <div class="form-text text-warning-emphasis mt-2 d-none" id="edit_nv_self_note">
                    Đây là tài khoản Admin bạn đang đăng nhập: không thể tự hạ quyền hoặc tự khóa tài khoản.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reset Mật Khẩu -->
<div class="modal fade" id="modalResetPw" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content" autocomplete="off">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="id" id="reset_nv_id">
            <div class="modal-header">
                <h5 class="modal-title">Reset mật khẩu <code id="reset_nv_username"></code></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-0">
                    <label class="form-label fw-medium">Mật khẩu mới <span class="text-danger">*</span></label>
                    <input type="password" name="mat_khau_moi" class="form-control" minlength="6" placeholder="Ít nhất 6 ký tự" required>
                    <div class="form-text">Thao tác này đồng thời mở khóa brute-force và ghi vào nhật ký hệ thống.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-danger">Xác nhận reset mật khẩu</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.btn-edit-nv').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const isSelf = this.dataset.isself === '1';
        const roleSelect = document.getElementById('edit_nv_vaitro');
        const statusSelect = document.getElementById('edit_nv_trangthai');
        const selfNote = document.getElementById('edit_nv_self_note');

        document.getElementById('edit_nv_id').value = this.dataset.id || '';
        document.getElementById('edit_nv_username').textContent = this.dataset.username || '';
        document.getElementById('edit_nv_hoten').value = this.dataset.hoten || '';
        document.getElementById('edit_nv_sdt').value = this.dataset.sdt || '';
        roleSelect.value = this.dataset.vaitro || 'thu_ngan';
        statusSelect.value = this.dataset.trangthai || 'hoat_dong';

        roleSelect.querySelector('option[value="thu_ngan"]').disabled = isSelf;
        statusSelect.querySelector('option[value="khoa"]').disabled = isSelf;
        selfNote.classList.toggle('d-none', !isSelf);
    });
});

document.querySelectorAll('.btn-reset-pw').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('reset_nv_id').value = this.dataset.id || '';
        document.getElementById('reset_nv_username').textContent = this.dataset.username || '';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
