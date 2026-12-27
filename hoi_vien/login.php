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
    $taiKhoan = trim((string) ($_POST['tai_khoan'] ?? ''));
    $matKhau = (string) ($_POST['mat_khau'] ?? '');

    try {
        $auth = new AuthService($pdo);
        $auth->loginMember($taiKhoan, $matKhau);
        setFlash('success', 'Đăng nhập Cổng Hội viên thành công!');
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
    <title>Đăng nhập Hội viên - <?= e($tenQuan) ?></title>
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
    <div class="w-100" style="max-width: 440px;">
        <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="card-header bg-primary text-white text-center py-4">
                <i class="bi bi-person-badge fs-1"></i>
                <h1 class="h5 fw-bold mb-1 mt-2">Cổng Hội Viên</h1>
                <small class="opacity-75"><?= e($tenQuan) ?></small>
            </div>
            <div class="card-body p-4">
                <?= renderFlash() ?>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('hoi_vien/login.php')) ?>">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label for="tai_khoan" class="form-label fw-medium">Số điện thoại hoặc Tên đăng nhập</label>
                        <input type="text" class="form-control form-control-lg" id="tai_khoan" name="tai_khoan"
                               value="<?= e(old('tai_khoan')) ?>" placeholder="VD: 0911222333 hoặc khach1" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label for="mat_khau" class="form-label fw-medium">Mật khẩu</label>
                        <input type="password" class="form-control form-control-lg" id="mat_khau" name="mat_khau" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập
                    </button>
                </form>

                <div class="mt-3 p-2 rounded bg-light border small">
                    <div class="fw-semibold text-muted mb-1">Tài khoản Hội viên demo:</div>
                    <div>SĐT/User: <code>0911222333</code> hoặc <code>khach1</code> &bull; Mật khẩu: <code>password</code></div>
                </div>

                <hr class="my-3">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 small">
                    <a href="<?= e(url('index.php')) ?>" class="text-decoration-none">
                        <i class="bi bi-arrow-left me-1"></i>Về Trang chủ
                    </a>
                    <?php if ($choPhepDkOnline): ?>
                        <a href="<?= e(url('hoi_vien/register.php')) ?>" class="fw-semibold text-decoration-none">
                            Chưa có tài khoản? Đăng ký ngay &rarr;
                        </a>
                    <?php else: ?>
                        <span class="text-muted">Đăng ký hội viên trực tiếp tại quầy</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>