<?php
/**
 * Các hàm tiện ích dùng chung toàn hệ thống.
 */

/**
 * Escape chuỗi trước khi xuất ra HTML để chống XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Định dạng tiền tệ VNĐ (mặc định: 10.000 đ).
 */
function formatVND(float|int|string|null $amount, bool $withSymbol = true): string
{
    $num = (float) ($amount ?? 0);
    $formatted = number_format($num, 0, ',', '.');
    return $withSymbol ? ($formatted . ' đ') : $formatted;
}

/**
 * Định dạng ngày giờ hiển thị theo chuẩn Việt Nam.
 */
function formatDateTime(?string $dateTime, string $format = 'd/m/Y H:i'): string
{
    if ($dateTime === null || trim($dateTime) === '') {
        return '';
    }
    try {
        $dt = new DateTime($dateTime, new DateTimeZone(APP_TIMEZONE));
        return $dt->format($format);
    } catch (Throwable) {
        return $dateTime;
    }
}

/**
 * Tạo URL nội bộ dựa trên BASE_URL.
 */
function url(string $path = ''): string
{
    $base = rtrim((string) BASE_URL, '/');
    $cleanPath = ltrim($path, '/');

    if ($cleanPath === '') {
        return $base !== '' ? $base . '/' : '/';
    }

    return ($base !== '' ? $base : '') . '/' . $cleanPath;
}

/**
 * Tạo full URL gồm scheme + host + BASE_URL + path (dùng cho copy link máy trạm).
 */
function fullUrl(string $path = ''): string
{
    $relativeOrFull = url($path);
    if (preg_match('#^https?://#i', $relativeOrFull)) {
        return $relativeOrFull;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    return $scheme . '://' . $host . $relativeOrFull;
}

/**
 * Chuyển hướng HTTP an toàn và dừng thực thi.
 */
function redirect(string $path, int $statusCode = 302): never
{
    if (preg_match('#^https?://#i', $path)) {
        $target = $path;
    } else {
        $base = rtrim((string) BASE_URL, '/');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $target = $path;
        } elseif ($path === $base) {
            $target = $path !== '' ? $path : '/';
        } else {
            $target = url($path);
        }
    }

    header('Location: ' . $target, true, $statusCode);
    exit;
}

/**
 * Lưu thông báo flash vào session.
 * $type thường dùng: success, danger, warning, info.
 */
function setFlash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        $_SESSION['_flash'] = [];
    }
    $_SESSION['_flash'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Lấy và xóa thông báo flash khỏi session.
 * - Không truyền $type: trả về mảng tất cả flash [['type' => ..., 'message' => ...], ...].
 * - Có truyền $type: trả về chuỗi thông báo đầu tiên khớp $type (hoặc null nếu không có).
 */
function getFlash(?string $type = null): array|string|null
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return $type === null ? [] : null;
    }

    if ($type === null) {
        $all = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return $all;
    }

    $matched = null;
    $remaining = [];
    foreach ($_SESSION['_flash'] as $item) {
        if ($matched === null && isset($item['type']) && $item['type'] === $type) {
            $matched = (string) ($item['message'] ?? '');
        } else {
            $remaining[] = $item;
        }
    }

    if ($remaining === []) {
        unset($_SESSION['_flash']);
    } else {
        $_SESSION['_flash'] = $remaining;
    }

    return $matched;
}

/**
 * Kiểm tra có flash trong session hay không.
 */
function hasFlash(?string $type = null): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return false;
    }
    if ($type === null) {
        return count($_SESSION['_flash']) > 0;
    }
    foreach ($_SESSION['_flash'] as $item) {
        if (($item['type'] ?? null) === $type) {
            return true;
        }
    }
    return false;
}

/**
 * Render toàn bộ flash messages thành Bootstrap 5 alerts.
 */
function renderFlash(): string
{
    $flashes = getFlash();
    if ($flashes === []) {
        return '';
    }

    $allowedTypes = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
    $html = '';
    foreach ($flashes as $flash) {
        $type = (string) ($flash['type'] ?? 'info');
        if ($type === 'error') {
            $type = 'danger';
        }
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'info';
        }
        $msg = (string) ($flash['message'] ?? '');
        $html .= sprintf(
            '<div class="alert alert-%s alert-dismissible fade show shadow-sm" role="alert">%s<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button></div>',
            e($type),
            e($msg)
        );
    }

    return $html;
}

/**
 * Kiểm tra request hiện tại có phải POST không.
 */
function isPost(): bool
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}

/**
 * Lấy địa chỉ IP client.
 */
function getClientIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * Lấy instance PDO hiện tại.
 */
function getDb(): PDO
{
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        return $GLOBALS['pdo'];
    }
    throw new RuntimeException('Kết nối cơ sở dữ liệu chưa được khởi tạo.');
}

/**
 * Đọc toàn bộ cấu hình từ bảng cai_dat (cache theo request).
 *
 * @return array<string, string>
 */
function getAllSettings(?PDO $pdo = null, bool $refresh = false): array
{
    static $cache = null;

    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $cache = [];
    try {
        $db = $pdo ?? getDb();
        $stmt = $db->query('SELECT khoa, gia_tri FROM cai_dat');
        foreach ($stmt->fetchAll() as $row) {
            $cache[(string) $row['khoa']] = (string) $row['gia_tri'];
        }
    } catch (Throwable $e) {
        appLog('Không thể đọc bảng cai_dat: ' . $e->getMessage(), 'WARNING');
    }

    return $cache;
}

/**
 * Lấy 1 giá trị cài đặt từ bảng cai_dat.
 */
function getSetting(string $key, mixed $default = null, ?PDO $pdo = null): mixed
{
    $settings = getAllSettings($pdo);
    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

/**
 * Làm tròn tiền theo bước (mặc định 1.000đ) dùng hàm ceil/round phù hợp quy tắc quán.
 */
function roundMoney(float $amount, int $step = 1000): float
{
    if ($amount <= 0) {
        return 0.0;
    }
    if ($step <= 1) {
        return round($amount, 0);
    }
    return (float) (ceil($amount / $step) * $step);
}

/**
 * Ghi log ứng dụng vào thư mục logs/app.log.
 */
function appLog(string $message, string $level = 'INFO'): void
{
    $logDir = defined('LOG_PATH') ? LOG_PATH : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $logFile = $logDir . DIRECTORY_SEPARATOR . 'app.log';
    $line = sprintf("[%s] [%s] [%s] %s\n", date('Y-m-d H:i:s'), strtoupper($level), getClientIp(), $message);
    @file_put_contents($logFile, $line, FILE_APPEND);
}

/**
 * Lấy lại giá trị form POST trước đó để giữ input khi có lỗi.
 */
function old(string $key, mixed $default = ''): string
{
    return (string) ($_POST[$key] ?? $default);
}
