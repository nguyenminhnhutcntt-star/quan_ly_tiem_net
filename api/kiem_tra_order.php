<?php
require_once __DIR__ . '/_bootstrap.php';

apiRun(static function (PDO $pdo): void {
    requireRole(['thu_ngan', 'admin']);

    $stmt = $pdo->query(
        "SELECT dh.id, dh.phien_choi_id, dh.may_id, dh.tong_tien, dh.hinh_thuc_tt, dh.ghi_chu, dh.created_at,
                m.ten_may, hv.ho_ten AS hv_ho_ten, hv.ten_dang_nhap AS hv_username
         FROM don_hang dh
         LEFT JOIN may m ON m.id = dh.may_id
         LEFT JOIN hoi_vien hv ON hv.id = dh.hoi_vien_id
         WHERE dh.trang_thai = 'cho_duyet'
         ORDER BY dh.id ASC"
    );
    $orders = $stmt->fetchAll();

    $danhSachMoi = [];
    if ($orders !== []) {
        $ids = array_map(static fn(array $r): int => (int) $r['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtCt = $pdo->prepare(
            "SELECT don_hang_id, ten_mon_snapshot, so_luong, thanh_tien
             FROM chi_tiet_don
             WHERE don_hang_id IN ($placeholders)
             ORDER BY id ASC"
        );
        $stmtCt->execute($ids);

        $itemsByOrder = [];
        foreach ($stmtCt->fetchAll() as $ct) {
            $itemsByOrder[(int) $ct['don_hang_id']][] = [
                'ten_mon'    => (string) $ct['ten_mon_snapshot'],
                'so_luong'   => (int) $ct['so_luong'],
                'thanh_tien' => (float) $ct['thanh_tien'],
            ];
        }

        foreach ($orders as $o) {
            $oid = (int) $o['id'];
            $danhSachMoi[] = [
                'id'           => $oid,
                'ten_may'      => $o['ten_may'] ?: 'Tại quầy',
                'ten_khach'    => $o['hv_ho_ten'] ? ($o['hv_ho_ten'] . ' (' . $o['hv_username'] . ')') : 'Khách vãng lai',
                'tong_tien'    => (float) $o['tong_tien'],
                'hinh_thuc_tt' => (string) $o['hinh_thuc_tt'],
                'created_at'   => formatDateTime((string) $o['created_at'], 'H:i:s'),
                'items'        => $itemsByOrder[$oid] ?? [],
            ];
        }
    }

    // Lấy yêu cầu hỗ trợ đang chờ xử lý (Gọi nhân viên / Xin chuyển máy)
    $stmtYc = $pdo->query(
        "SELECT yc.id, yc.may_id, yc.phien_choi_id, yc.loai_yeu_cau, yc.noi_dung, yc.created_at, m.ten_may
         FROM yeu_cau_ho_tro yc
         INNER JOIN may m ON m.id = yc.may_id
         WHERE yc.trang_thai = 'cho_xu_ly'
         ORDER BY yc.id ASC"
    );
    $yeuCauHoTro = array_map(static fn(array $r): array => [
        'id'           => (int) $r['id'],
        'may_id'       => (int) $r['may_id'],
        'ten_may'      => (string) $r['ten_may'],
        'loai_yeu_cau' => (string) $r['loai_yeu_cau'],
        'noi_dung'     => (string) ($r['noi_dung'] ?? ''),
        'created_at'   => formatDateTime((string) $r['created_at'], 'H:i:s'),
    ], $stmtYc->fetchAll());

    apiSuccess([
        'so_don_cho'        => count($danhSachMoi),
        'danh_sach_moi'     => $danhSachMoi,
        'so_yeu_cau_ho_tro' => count($yeuCauHoTro),
        'yeu_cau_ho_tro'    => $yeuCauHoTro,
    ], 'OK');
});