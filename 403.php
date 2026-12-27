<?php
/**
 * Trang báo lỗi 403 - Không có quyền truy cập.
 */

try {
    if (!defined('APP_BOOTSTRAPPED')) {
        require_once __DIR__ . '/bootstrap.php';
    }
} catch (Throwable) {
    if (!defined('BASE_URL')) {
        $localCfg = __DIR__ . '/config/config.local.php';
        if (is_file($localCfg)) {
            require_once $localCfg;
        }
        require_once __DIR__ . '/config/config.php';
    }
    if (!function_exists('e')) {
        require_once __DIR__ . '/includes/functions.php';
    }
}

if (!headers_sent()) {
    http_response_code(403);
}

$homeUrl = function_exists('isLoggedIn') && isLoggedIn()
    ? url(currentUserRole() === 'admin' ? 'admin/dashboard.php' : 'staff/so_do_may.php')
    : url('login.php');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - Không có quyền truy cập</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
    <div class="card shadow-sm border-0 text-center" style="max-width: 480px; width: 100%;">
        <div class="card-body p-4 p-md-5">
            <div class="text-danger mb-3">
                <i class="bi bi-shield-lock-fill" style="font-size: 4rem;"></i>
            </div>
            <h1 class="display-5 fw-bold text-dark">403</h1>
            <h2 class="h5 fw-semibold mb-3">Không có quyền truy cập</h2>
            <p class="text-muted mb-4">
                Bạn không có quyền truy cập tài nguyên này hoặc thư mục đã bị khóa bảo vệ bởi hệ thống.
            </p>
            <div class="d-flex justify-content-center gap-2">
                <a href="<?= e($homeUrl) ?>" class="btn btn-primary">
                    <i class="bi bi-house-door me-1"></i>Về trang chính
                </a>
                <button type="button" onclick="history.back()" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại
                </button>
            </div>
        </div>
    </div>
</body>
</html>
