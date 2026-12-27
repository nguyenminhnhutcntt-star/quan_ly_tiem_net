<?php
/**
 * Cấu hình hằng số dùng chung toàn hệ thống và BASE_URL fallback.
 */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
}

if (!defined('LOG_PATH')) {
    define('LOG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'logs');
}

if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', 'Asia/Ho_Chi_Minh');
}

if (!defined('APP_NAME')) {
    define('APP_NAME', 'CYBER GAMING PRO');
}

if (!defined('APP_ENV')) {
    define('APP_ENV', 'production');
}

// Fallback thông số DB nếu chưa có config.local.php
if (!defined('DB_HOST')) {
    define('DB_HOST', '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'tiem_net_db');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

// Quy tắc bảo mật & vận hành theo SPEC
if (!defined('IDLE_TIMEOUT_SECONDS')) {
    define('IDLE_TIMEOUT_SECONDS', 3600); // 60 phút
}
if (!defined('LOGIN_MAX_ATTEMPTS')) {
    define('LOGIN_MAX_ATTEMPTS', 5);
}
if (!defined('LOGIN_LOCK_MINUTES')) {
    define('LOGIN_LOCK_MINUTES', 15);
}
if (!defined('HEARTBEAT_INTERVAL_SECONDS')) {
    define('HEARTBEAT_INTERVAL_SECONDS', 30);
}
if (!defined('MAX_UPLOAD_SIZE')) {
    define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2MB
}
if (!defined('ALLOWED_IMAGE_EXTENSIONS')) {
    define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
}

// BASE_URL fallback: tự tính toán từ DOCUMENT_ROOT nếu chưa định nghĩa trong config.local.php
if (!defined('BASE_URL')) {
    $computedBaseUrl = '';
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: '');
        $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: ROOT_PATH);
        if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
            $relative = substr($appRoot, strlen($docRoot));
            $computedBaseUrl = '/' . trim($relative, '/');
            if ($computedBaseUrl === '/') {
                $computedBaseUrl = '';
            }
        }
    }
    define('BASE_URL', $computedBaseUrl);
}
