<?php
require_once __DIR__ . '/bootstrap.php';

$user = requireLogin();
$error = '';

if (isPost()) {
    requireCsrf();

    $matKhauCu = (string) ($_POST['mat_khau_cu'] ?? '');
    $matKhauMoi = (string) ($_POST['mat_khau_moi'] ?? '');
    $xacNhan = (string) ($_POST['xac_nhan_mat_khau'] ?? '');

    try {
        if ($matKhauMoi !== $xacNhan) {
            throw new InvalidArgumentException('Mật khẩu mới và xác nhận mật khẩu không khớp.');
        }

        $authService = new AuthService($pdo);
        $authService->doiMatKhau((int) $user['id'], (string) $user['vai_tro'], $matKhauCu, $matKhauMoi);

        setFlash('success', 'Đổi mật khẩu thành công!');
        redirect('doi_mat_khau.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pageTitle = 'Đổi mật khẩu';
$activeMenu = 'doi_mat_khau';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6 col-xl-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-key me-2 text-primary"></i>Đổi mật khẩu tài khoản
                </h2>
            </div>
            <div class="card-body p-4">
                <div class="mb-3 p-3 bg-light rounded-2 small">
                    <div><strong>Tài khoản:</strong> <?= e($user['ten_dang_nhap']) ?></div>
                    <div><strong>Họ tên:</strong> <?= e($user['ho_ten']) ?></div>
                    <div>
                        <strong>Vai trò:</strong>
                        <span class="badge <?= $user['vai_tro'] === 'admin' ? 'bg-warning text-dark' : 'bg-info text-dark' ?>">
                            <?= $user['vai_tro'] === 'admin' ? 'Admin' : 'Thu ngân' ?>
                        </span>
                    </div>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('doi_mat_khau.php')) ?>" autocomplete="off">
                    <?= csrfField() ?>

                    <div class="mb-3">
                        <label for="mat_khau_cu" class="form-label fw-medium">Mật khẩu hiện tại</label>
                        <input type="password"
                               class="form-control"
                               id="mat_khau_cu"
                               name="mat_khau_cu"
                               required
                               autofocus>
                    </div>

                    <div class="mb-3">
                        <label for="mat_khau_moi" class="form-label fw-medium">Mật khẩu mới</label>
                        <input type="password"
                               class="form-control"
                               id="mat_khau_moi"
                               name="mat_khau_moi"
                               minlength="6"
                               placeholder="Ít nhất 6 ký tự"
                               required>
                    </div>

                    <div class="mb-4">
                        <label for="xac_nhan_mat_khau" class="form-label fw-medium">Xác nhận mật khẩu mới</label>
                        <input type="password"
                               class="form-control"
                               id="xac_nhan_mat_khau"
                               name="xac_nhan_mat_khau"
                               minlength="6"
                               required>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>Cập nhật mật khẩu
                        </button>
                        <a href="<?= e(url($user['vai_tro'] === 'admin' ? 'admin/dashboard.php' : 'staff/so_do_may.php')) ?>"
                           class="btn btn-outline-secondary">
                            Quay lại
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
