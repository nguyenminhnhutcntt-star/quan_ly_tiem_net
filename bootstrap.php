<?php
/**
 * Bootstrap hệ thống:
 * - Thiết lập múi giờ Asia/Ho_Chi_Minh
 * - Nạp cấu hình local + cấu hình chung
 * - Session hardening (HttpOnly, SameSite=Lax, use_strict_mode=1)
 * - Khởi tạo kết nối PDO ($pdo)
 * - Nạp helpers (functions, csrf, auth_check) và autoload services/*
 */

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);

// 1. Múi giờ bắt buộc
date_default_timezone_set('Asia/Ho_Chi_Minh');

// 2. Nạp cấu hình (config.local.php nạp trước để ghi đè hằng số trong config.php)
$localConfigFile = __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.local.php';
if (is_file($localConfigFile)) {
    require_once $localConfigFile;
}
require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';

// 3. Cấu hình ghi log lỗi PHP
if (!is_dir(LOG_PATH)) {
    @mkdir(LOG_PATH, 0755, true);
}
ini_set('log_errors', '1');
ini_set('error_log', LOG_PATH . DIRECTORY_SEPARATOR . 'php_errors.log');

if (defined('IS_API_REQUEST') && IS_API_REQUEST === true) {
    // Tuyệt đối không phun HTML lỗi PHP ra API JSON
    ini_set('display_errors', '0');
} elseif (APP_ENV === 'production') {
    ini_set('display_errors', '0');
} else {
    ini_set('display_errors', '1');
}

// 4. Session Hardening (chỉ chạy trên HTTP request, trước khi xuất output)
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_name('QLTN_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// 5. Autoload các class trong thư mục services/
spl_autoload_register(static function (string $className): void {
    $safeName = str_replace(['\\', '/'], '', $className);
    $serviceFile = ROOT_PATH . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR . $safeName . '.php';
    if (is_file($serviceFile)) {
        require_once $serviceFile;
    }
});

// 6. Nạp helpers (functions & csrf nạp trước để có sẵn ngay cả khi DB lỗi)
require_once ROOT_PATH . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';
require_once ROOT_PATH . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'csrf.php';

// 7. Kết nối CSDL ($pdo)
require_once ROOT_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

// 8. Nạp kiểm tra đăng nhập & phân quyền
require_once ROOT_PATH . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'auth_check.php';
