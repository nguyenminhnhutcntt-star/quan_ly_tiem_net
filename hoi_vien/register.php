<?php
require_once dirname(__DIR__) . '/bootstrap.php';

if (isMemberLoggedIn()) {
    redirect('hoi_vien/dashboard.php');
}

$tenQuan = getSetting('ten_quan', APP_NAME, $pdo);
$choPhepDkOnline = getSetting('cho_phep_dk_online', '1', $pdo) === '1';
$error = '';

if (isPost()) {
    requireCsrf();
    $hoTen = trim((string) ($_POST['ho_ten'] ?? ''));
    $sdt = trim((string) ($_POST['so_dien_thoai'] ?? ''));
    $tenDangNhap = trim((string) ($_POST['ten_dang_nhap'] ?? ''));
    $matKhau = (string) ($_POST['mat_khau'] ?? '');
    $xacNhan = (string) ($_POST['xac_nhan_mat_khau'] ?? '');

    try {
        if ($matKhau !== $xacNhan) {
            throw new InvalidArgumentException('Xác nhận mật khẩu không khớp.');
        }
        $auth = new AuthService($pdo);
        $auth->registerMember($hoTen, $sdt, $matKhau, $tenDangNhap);
        setFlash('success', 'Đăng ký hội viên thành công! Bạn có thể nạp tiền QR hoặc nạp tại quầy để chơi.');
        redirect('hoi_vien/dashboard.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký Hội viên - <?= e($tenQuan) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0b0f19 0%, #172033 100%);
            min-height: 100vh;
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center p-3">
    <div class="w-100" style="max-width: 470px;">
        <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="card-header bg-info text-dark text-center py-4">
                <i class="bi bi-person-plus-fill fs-1"></i>
                <h1 class="h5 fw-bold mb-1 mt-2">Đăng ký Hội viên Online</h1>
                <small><?= e($tenQuan) ?></small>
            </div>
            <div class="card-body p-4">
                <?php if (!$choPhepDkOnline): ?>
                    <div class="alert alert-warning">
                        Quán hiện đang tắt đăng ký online. Vui lòng đến quầy thu ngân để tạo tài khoản hội viên.
                    </div>
                    <div class="d-flex gap-2">
                        <a href="<?= e(url('hoi_vien/login.php')) ?>" class="btn btn-primary flex-fill">Đăng nhập</a>
                        <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-secondary flex-fill">Trang chủ</a>
                    </div>
                <?php else: ?>
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(url('hoi_vien/register.php')) ?>">
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label for="ho_ten" class="form-label fw-medium">Họ và tên <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="ho_ten" name="ho_ten" value="<?= e(old('ho_ten')) ?>" maxlength="100" required>
                        </div>
                        <div class="mb-3">
                            <label for="so_dien_thoai" class="form-label fw-medium">Số điện thoại <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" id="so_dien_thoai" name="so_dien_thoai" value="<?= e(old('so_dien_thoai')) ?>" placeholder="VD: 0909123456" required>
                            <div class="form-text">Dùng làm số định danh và đăng nhập nhanh.</div>
                        </div>
                        <div class="mb-3">
                            <label for="ten_dang_nhap" class="form-label fw-medium">Tên đăng nhập (để trống sẽ lấy theo SĐT)</label>
                            <input type="text" class="form-control" id="ten_dang_nhap" name="ten_dang_nhap" value="<?= e(old('ten_dang_nhap')) ?>" maxlength="50">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label for="mat_khau" class="form-label fw-medium">Mật khẩu <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="mat_khau" name="mat_khau" minlength="6" required>
                            </div>
                            <div class="col-6">
                                <label for="xac_nhan_mat_khau" class="form-label fw-medium">Nhập lại MK <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="xac_nhan_mat_khau" name="xac_nhan_mat_khau" minlength="6" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-info text-dark btn-lg w-100 fw-bold">
                            <i class="bi bi-check2-circle me-1"></i>Tạo tài khoản Hội viên
                        </button>
                    </form>

                    <hr class="my-3">
                    <div class="d-flex justify-content-between small">
                        <a href="<?= e(url('index.php')) ?>" class="text-decoration-none">&larr; Trang chủ</a>
                        <a href="<?= e(url('hoi_vien/login.php')) ?>" class="fw-semibold text-decoration-none">Đã có tài khoản? Đăng nhập</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>