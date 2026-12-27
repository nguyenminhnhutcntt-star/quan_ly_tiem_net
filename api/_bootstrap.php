<?php
/**
 * Bootstrap chuẩn cho mọi API endpoint trong thư mục api/.
 * - Bắt buộc trả JSON định dạng: { "ok": bool, "data": mixed, "message": string }
 * - Không bao giờ phun HTML lỗi PHP ra response.
 */

if (!defined('IS_API_REQUEST')) {
    define('IS_API_REQUEST', true);
}

if (ob_get_level() === 0) {
    ob_start();
}

$GLOBALS['_api_responded'] = false;

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
}

/**
 * Trả về JSON chuẩn API và kết thúc script.
 */
function apiResponse(bool $ok, mixed $data = null, string $message = '', int $statusCode = 200): never
{
    $GLOBALS['_api_responded'] = true;

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'ok'      => $ok,
        'data'    => $data,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

/**
 * Phản hồi thành công.
 */
function apiSuccess(mixed $data = null, string $message = 'OK', int $statusCode = 200): never
{
    apiResponse(true, $data, $message, $statusCode);
}

/**
 * Phản hồi thất bại.
 */
function apiError(string $message = 'Có lỗi xảy ra.', int $statusCode = 400, mixed $data = null): never
{
    apiResponse(false, $data, $message, $statusCode);
}

/**
 * Thực thi logic API trong khối try-catch chuẩn để bắt mọi Throwable.
 */
function apiRun(callable $callback): never
{
    try {
        $pdo = function_exists('getDb') ? getDb() : null;
        $callback($pdo);
        if (!$GLOBALS['_api_responded']) {
            apiSuccess(null, 'OK');
        }
    } catch (InvalidArgumentException|DomainException $e) {
        apiError($e->getMessage(), 400);
    } catch (Throwable $e) {
        if (function_exists('appLog')) {
            appLog('[API_EXCEPTION] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'ERROR');
        }
        $msg = (defined('APP_ENV') && APP_ENV === 'development')
            ? $e->getMessage()
            : 'Lỗi hệ thống. Vui lòng thử lại sau.';
        apiError($msg, 500);
    }
    exit;
}

// Chuyển đổi PHP warning/notice thành ErrorException để không lọt HTML ra JSON
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Bắt mọi uncaught exception ở tầng API
set_exception_handler(static function (Throwable $e): never {
    if (function_exists('appLog')) {
        appLog('[API_UNCAUGHT] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'ERROR');
    }
    $msg = (defined('APP_ENV') && APP_ENV === 'development')
        ? $e->getMessage()
        : 'Lỗi hệ thống. Vui lòng thử lại sau.';
    apiError($msg, 500);
});

// Bắt fatal error nếu xảy ra trước khi apiResponse được gọi
register_shutdown_function(static function (): void {
    if (!empty($GLOBALS['_api_responded'])) {
        return;
    }
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        $msg = (defined('APP_ENV') && APP_ENV === 'development')
            ? ($error['message'] . ' (' . basename($error['file']) . ':' . $error['line'] . ')')
            : 'Lỗi nghiêm trọng từ máy chủ.';
        echo json_encode([
            'ok'      => false,
            'data'    => null,
            'message' => $msg,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
});

// Nạp bootstrap chính trong try-catch (kể cả lỗi DB cũng phải trả JSON chuẩn)
try {
    require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bootstrap.php';
} catch (Throwable $e) {
    $msg = (defined('APP_ENV') && APP_ENV === 'development')
        ? ('Không thể khởi tạo hệ thống: ' . $e->getMessage())
        : 'Hệ thống đang bảo trì hoặc không thể kết nối dữ liệu.';
    apiError($msg, 500);
}
