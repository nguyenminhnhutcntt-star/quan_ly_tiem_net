<?php
/**
 * Bảo vệ CSRF và chống submit lặp (One-Time Token / Idempotency Key).
 */

/**
 * Lấy hoặc khởi tạo CSRF token trong session.
 */
function csrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }

    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

/**
 * Tạo input hidden chứa CSRF token cho form HTML.
 */
function csrfField(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Kiểm tra tính hợp lệ của CSRF token từ POST hoặc header X-CSRF-Token.
 */
function verifyCsrf(?string $token = null): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_csrf_token'])) {
        return false;
    }

    $provided = $token
        ?? ($_POST['_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    if (!is_string($provided) || $provided === '') {
        return false;
    }

    return hash_equals((string) $_SESSION['_csrf_token'], $provided);
}

/**
 * Bắt buộc CSRF hợp lệ; nếu sai thì dừng với lỗi 403 (hoặc JSON nếu là API).
 */
function requireCsrf(): void
{
    if (verifyCsrf()) {
        return;
    }

    if (defined('IS_API_REQUEST') && IS_API_REQUEST === true && function_exists('apiError')) {
        apiError('Phiên làm việc hoặc CSRF token không hợp lệ. Vui lòng tải lại trang.', 403);
    }

    http_response_code(403);
    setFlash('danger', 'Phiên làm việc không hợp lệ hoặc đã hết hạn (CSRF). Vui lòng thử lại.');
    if (!empty($_SERVER['HTTP_REFERER'])) {
        redirect((string) $_SERVER['HTTP_REFERER']);
    }
    $page403 = ROOT_PATH . DIRECTORY_SEPARATOR . '403.php';
    if (is_file($page403)) {
        require $page403;
    } else {
        echo '403 Forbidden - Invalid CSRF token.';
    }
    exit;
}

/**
 * Sinh token dùng 1 lần (lưu vào session để chống submit 2 lần / F5).
 * Độ dài 32 ký tự hex (tương thích cột giao_dich.idempotency_key VARCHAR(64)).
 */
function oneTimeToken(string $scope = 'default'): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return bin2hex(random_bytes(16));
    }

    if (!isset($_SESSION['_one_time_tokens']) || !is_array($_SESSION['_one_time_tokens'])) {
        $_SESSION['_one_time_tokens'] = [];
    }
    if (!isset($_SESSION['_one_time_tokens'][$scope]) || !is_array($_SESSION['_one_time_tokens'][$scope])) {
        $_SESSION['_one_time_tokens'][$scope] = [];
    }

    // Giới hạn tối đa 20 token mỗi scope để tránh phình session
    if (count($_SESSION['_one_time_tokens'][$scope]) >= 20) {
        $_SESSION['_one_time_tokens'][$scope] = array_slice($_SESSION['_one_time_tokens'][$scope], -19, null, true);
    }

    $token = bin2hex(random_bytes(16));
    $_SESSION['_one_time_tokens'][$scope][$token] = time();

    return $token;
}

/**
 * Kiểm tra và tiêu thụ (consume) one-time token.
 */
function verifyOneTimeToken(string $token, string $scope = 'default', bool $consume = true): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE || $token === '') {
        return false;
    }

    $tokens = $_SESSION['_one_time_tokens'][$scope] ?? null;
    if (!is_array($tokens) || !array_key_exists($token, $tokens)) {
        return false;
    }

    if ($consume) {
        unset($_SESSION['_one_time_tokens'][$scope][$token]);
    }

    return true;
}

/**
 * Tạo input hidden chứa one-time token (mặc định name="idempotency_key").
 */
function oneTimeField(string $scope = 'default', string $fieldName = 'idempotency_key'): string
{
    return '<input type="hidden" name="' . e($fieldName) . '" value="' . e(oneTimeToken($scope)) . '">';
}
