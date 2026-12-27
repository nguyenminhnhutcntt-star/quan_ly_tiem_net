<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$ca = requireOpenShift($pdo, (int) $user['id']);
$hoiVienService = new HoiVienService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $newId = $hoiVienService->taoMoi($_POST, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã tạo hội viên #' . $newId . ' thành công.');
            redirect('staff/hoi_vien.php');
        }

        if ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $hoiVienService->capNhat($id, $_POST, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã cập nhật thông tin hội viên.');
            redirect('staff/hoi_vien.php');
        }

        if ($action === 'toggle_status') {
            $id = (int) ($_POST['id'] ?? 0);
            $newStatus = $hoiVienService->doiTrangThai($id, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', $newStatus === 'khoa' ? 'Đã khóa tài khoản hội viên.' : 'Đã mở khóa tài khoản hội viên.');
            redirect('staff/hoi_vien.php');
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $hoiVienService->xoaMem($id, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã xóa mềm hội viên thành công.');
            redirect('staff/hoi_vien.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('staff/hoi_vien.php');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$filterTrangThai = (string) ($_GET['trang_thai'] ?? '');
$hoiVienList = $hoiVienService->danhSach($search, $filterTrangThai);

$hangBadges = [
    'thuong' => ['bg-secondary', 'Thường'],
    'bac'    => ['bg-info text-dark', 'Bạc'],
    'vang'   => ['bg-warning text-dark', 'Vàng'],
    'vip'    => ['bg-danger', 'VIP'],
];

$pageTitle = 'Quản lý hội viên';
$activeMenu = 'hoi_vien';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Danh sách hội viên</h2>
        <small class="text-muted">Số dư thực và số dư khuyến mãi được theo dõi tách biệt</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateHv">
        <i class="bi bi-person-plus me-1"></i>Thêm hội viên
    </button>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-center">
            <div class="col-12 col-md-5">
                <input type="text"
                       name="q"
                       class="form-control form-control-sm"
                       value="<?= e($search) ?>"
                       placeholder="Tìm theo tên đăng nhập, họ tên hoặc SĐT...">
            </div>
            <div class="col-auto">
                <select name="trang_thai" class="form-select form-select-sm">
                    <option value="">-- Tất cả trạng thái --</option>
                    <option value="hoat_dong" <?= $filterTrangThai === 'hoat_dong' ? 'selected' : '' ?>>Hoạt động</option>
                    <option value="khoa" <?= $filterTrangThai === 'khoa' ? 'selected' : '' ?>>Đang khóa</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search me-1"></i>Tìm</button>
                <a href="<?= e(url('staff/hoi_vien.php')) ?>" class="btn btn-sm btn-outline-secondary">Đặt lại</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Tài khoản</th>
                    <th>Họ tên &amp; SĐT</th>
                    <th class="text-center">Hạng</th>
                    <th class="text-end">Số dư thực</th>
                    <th class="text-end">Số dư KM</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end" style="width: 280px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($hoiVienList === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Không tìm thấy hội viên nào.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($hoiVienList as $hv): ?>
                        <?php $hb = $hangBadges[$hv['hang_thanh_vien']] ?? ['bg-secondary', $hv['hang_thanh_vien']]; ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $hv['id'] ?></td>
                            <td><code><?= e($hv['ten_dang_nhap']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= e($hv['ho_ten']) ?></div>
                                <small class="text-muted"><?= e($hv['so_dien_thoai'] ?? 'Chưa có SĐT') ?></small>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $hb[0] ?>"><?= e($hb[1]) ?></span>
                            </td>
                            <td class="text-end fw-semibold text-primary"><?= e(formatVND($hv['so_du_thuc'])) ?></td>
                            <td class="text-end fw-semibold text-success"><?= e(formatVND($hv['so_du_km'])) ?></td>
                            <td class="text-center">
                                <span class="badge <?= $hv['trang_thai'] === 'hoat_dong' ? 'text-bg-success' : 'text-bg-danger' ?>">
                                    <?= $hv['trang_thai'] === 'hoat_dong' ? 'Hoạt động' : 'Bị khóa' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="<?= e(url('staff/nap_tien.php?hoi_vien_id=' . (int) $hv['id'])) ?>"
                                   class="btn btn-sm btn-success" title="Nạp tiền">
                                    <i class="bi bi-cash-coin"></i> Nạp tiền
                                </a>

                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-edit-hv"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditHv"
                                        data-id="<?= (int) $hv['id'] ?>"
                                        data-username="<?= e($hv['ten_dang_nhap']) ?>"
                                        data-hoten="<?= e($hv['ho_ten']) ?>"
                                        data-sdt="<?= e($hv['so_dien_thoai'] ?? '') ?>"
                                        data-hang="<?= e($hv['hang_thanh_vien']) ?>"
                                        data-trangthai="<?= e($hv['trang_thai']) ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $hv['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Khóa / Mở khóa">
                                        <i class="bi <?= $hv['trang_thai'] === 'hoat_dong' ? 'bi-lock' : 'bi-unlock' ?>"></i>
                                    </button>
                                </form>

                                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm hội viên này?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $hv['id'] ?>">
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

<!-- Modal Thêm Hội Viên -->
<div class="modal fade" id="modalCreateHv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content" autocomplete="off">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Thêm hội viên mới</h5>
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
                        <label class="form-label fw-medium">Hạng thành viên</label>
                        <select name="hang_thanh_vien" class="form-select">
                            <option value="thuong">Thường</option>
                            <option value="bac">Bạc</option>
                            <option value="vang">Vàng</option>
                            <option value="vip">VIP</option>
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
                <button type="submit" class="btn btn-primary">Tạo hội viên</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Hội Viên -->
<div class="modal fade" id="modalEditHv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content" autocomplete="off">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_hv_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật hội viên <code id="edit_hv_username"></code></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Họ tên <span class="text-danger">*</span></label>
                    <input type="text" name="ho_ten" id="edit_hv_hoten" class="form-control" maxlength="100" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Số điện thoại</label>
                    <input type="text" name="so_dien_thoai" id="edit_hv_sdt" class="form-control" maxlength="20">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-medium">Hạng thành viên</label>
                        <select name="hang_thanh_vien" id="edit_hv_hang" class="form-select">
                            <option value="thuong">Thường</option>
                            <option value="bac">Bạc</option>
                            <option value="vang">Vàng</option>
                            <option value="vip">VIP</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" id="edit_hv_trangthai" class="form-select">
                            <option value="hoat_dong">Hoạt động</option>
                            <option value="khoa">Khóa</option>
                        </select>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Mật khẩu mới (để trống nếu không đổi)</label>
                    <input type="password" name="mat_khau" class="form-control" minlength="6" placeholder="Nhập để đặt lại mật khẩu">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.btn-edit-hv').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit_hv_id').value = this.dataset.id || '';
        document.getElementById('edit_hv_username').textContent = this.dataset.username || '';
        document.getElementById('edit_hv_hoten').value = this.dataset.hoten || '';
        document.getElementById('edit_hv_sdt').value = this.dataset.sdt || '';
        document.getElementById('edit_hv_hang').value = this.dataset.hang || 'thuong';
        document.getElementById('edit_hv_trangthai').value = this.dataset.trangthai || 'hoat_dong';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
