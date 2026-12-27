<?php
/**
 * Đăng xuất an toàn: xóa session, hủy cookie phiên và chuyển về login.php.
 */

require_once __DIR__ . '/bootstrap.php';

logoutUser();

if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]
        );
    }

    session_destroy();
}

// Khởi tạo phiên mới sạch sẽ để lưu flash thông báo đăng xuất
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    session_start();
    session_regenerate_id(true);
    setFlash('success', 'Bạn đã đăng xuất thành công.');
}

redirect('login.php');
