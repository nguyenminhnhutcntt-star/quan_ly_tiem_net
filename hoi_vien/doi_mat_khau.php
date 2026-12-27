<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$error = '';

if (isPost()) {
    requireCsrf();
    $matKhauCu = (string) ($_POST['mat_khau_cu'] ?? '');
    $matKhauMoi = (string) ($_POST['mat_khau_moi'] ?? '');
    $xacNhan = (string) ($_POST['xac_nhan_mat_khau'] ?? '');

    try {
        if ($matKhauMoi !== $xacNhan) {
            throw new InvalidArgumentException('Xác nhận mật khẩu mới không khớp.');
        }
        $auth = new AuthService($pdo);
        $auth->doiMatKhau((int) $hv['id'], 'hoi_vien', $matKhauCu, $matKhauMoi);
        setFlash('success', 'Đã đổi mật khẩu hội viên thành công.');
        redirect('hoi_vien/doi_mat_khau.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pageTitle = 'Đổi mật khẩu';
$activeHvMenu = 'doi_mat_khau';
require __DIR__ . '/_header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-md-6 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h1 class="h6 mb-0 fw-bold"><i class="bi bi-key me-2 text-primary"></i>Đổi mật khẩu tài khoản Hội viên</h1>
            </div>
            <div class="card-body p-4">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Mật khẩu hiện tại</label>
                        <input type="password" name="mat_khau_cu" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Mật khẩu mới (ít nhất 6 ký tự)</label>
                        <input type="password" name="mat_khau_moi" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-medium">Nhập lại mật khẩu mới</label>
                        <input type="password" name="xac_nhan_mat_khau" class="form-control" minlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 fw-semibold">Cập nhật mật khẩu</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>