<?php
require_once __DIR__ . '/_bootstrap.php';

apiRun(static function (PDO $pdo): void {
    // Rate limit nhẹ theo IP: tối đa 30 request / 60 giây
    $ipHash = md5(getClientIp());
    $rlDir = defined('LOG_PATH') ? LOG_PATH : (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs');
    if (!is_dir($rlDir)) {
        @mkdir($rlDir, 0755, true);
    }
    $rlFile = $rlDir . DIRECTORY_SEPARATOR . 'rl_may_trong_' . $ipHash . '.json';
    $now = time();
    $hits = [];

    if (is_file($rlFile)) {
        $raw = @file_get_contents($rlFile);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $hits = array_values(array_filter($decoded, static fn($ts): bool => is_int($ts) && ($now - $ts) < 60));
        }
    }

    if (count($hits) >= 30) {
        apiError('Bạn thao tác quá nhanh, vui lòng thử lại sau ít phút.', 429);
    }

    $hits[] = $now;
    @file_put_contents($rlFile, json_encode($hits), LOCK_EX);

    $rows = $pdo->query(
        "SELECT kv.id, kv.ten_khu_vuc,
                COUNT(CASE WHEN m.deleted_at IS NULL AND m.trang_thai IN ('trong', 'dang_su_dung') THEN 1 END) AS tong_may_hd,
                COUNT(CASE WHEN m.deleted_at IS NULL AND m.trang_thai = 'trong' THEN 1 END) AS may_trong
         FROM khu_vuc kv
         LEFT JOIN may m ON m.khu_vuc_id = kv.id
         WHERE kv.deleted_at IS NULL AND kv.trang_thai = 'hoat_dong'
         GROUP BY kv.id, kv.ten_khu_vuc
         ORDER BY kv.id ASC"
    )->fetchAll();

    $data = array_map(static fn(array $r): array => [
        'id'          => (int) $r['id'],
        'ten_khu_vuc' => (string) $r['ten_khu_vuc'],
        'may_trong'   => (int) $r['may_trong'],
        'tong_may_hd' => (int) $r['tong_may_hd'],
    ], $rows);

    apiSuccess($data, 'OK');
});