<?php
require_once __DIR__ . '/_bootstrap.php';

apiRun(static function (PDO $pdo): void {
    $mayService = new MayService($pdo);

    // Chế độ 1: Thu ngân / Admin xem toàn bộ trạng thái máy trạm
    if (isLoggedIn()) {
        requireRole(['thu_ngan', 'admin']);

        $stmt = $pdo->query(
            "SELECT m.id, m.khu_vuc_id, m.ten_may, m.trang_thai, m.ghi_chu,
                    kv.ten_khu_vuc,
                    p.id AS phien_id, p.loai_khach, p.hoi_vien_id, p.loai_phien,
                    p.don_gia_snapshot, p.gio_bat_dau, p.last_heartbeat,
                    hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten,
                    hv.hang_thanh_vien, hv.so_du_thuc, hv.so_du_km
             FROM may m
             INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
             LEFT JOIN phien_choi p ON p.may_id = m.id AND p.trang_thai = 'dang_choi'
             LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
             WHERE m.deleted_at IS NULL AND kv.deleted_at IS NULL
             ORDER BY kv.id ASC, m.id ASC"
        );

        $machines = [];
        $activeSessions = [];

        foreach ($stmt->fetchAll() as $row) {
            $item = [
                'id'          => (int) $row['id'],
                'khu_vuc_id'  => (int) $row['khu_vuc_id'],
                'ten_khu_vuc' => (string) $row['ten_khu_vuc'],
                'ten_may'     => (string) $row['ten_may'],
                'trang_thai'  => (string) $row['trang_thai'],
                'phien'       => null,
            ];

            if (!empty($row['phien_id'])) {
                $phienRow = [
                    'id'               => (int) $row['phien_id'],
                    'loai_phien'       => (string) $row['loai_phien'],
                    'don_gia_snapshot' => (float) $row['don_gia_snapshot'],
                    'gio_bat_dau'      => (string) $row['gio_bat_dau'],
                ];
                $tinh = $mayService->tinhTamTinhPhien($phienRow);

                $isHoiVien = $row['loai_khach'] === 'hoi_vien';
                $soDuTong = $isHoiVien
                    ? round((float) $row['so_du_thuc'] + (float) $row['so_du_km'], 2)
                    : null;

                $sapHetTien = false;
                $hetTien = false;
                if ($isHoiVien && $soDuTong !== null) {
                    $conLai = $soDuTong - $tinh['tong_thanh_toan'];
                    $hetTien = $conLai <= 0;
                    // Cảnh báo nếu tiền còn lại <= 10 phút chơi (~ đơn giá / 6) hoặc <= 3.000đ
                    $nguongCanhBao = max(3000.0, round((float) $row['don_gia_snapshot'] / 6, 2));
                    $sapHetTien = !$hetTien && $conLai <= $nguongCanhBao;
                }

                $phienInfo = [
                    'phien_id'         => (int) $row['phien_id'],
                    'loai_khach'       => (string) $row['loai_khach'],
                    'hoi_vien_id'      => $row['hoi_vien_id'] !== null ? (int) $row['hoi_vien_id'] : null,
                    'ten_khach'        => $isHoiVien
                        ? ($row['hv_ho_ten'] . ' (' . $row['hv_username'] . ')')
                        : 'Khách vãng lai',
                    'hang_thanh_vien'  => $row['hang_thanh_vien'],
                    'so_du_tong'       => $soDuTong,
                    'loai_phien'       => (string) $row['loai_phien'],
                    'don_gia_snapshot' => (float) $row['don_gia_snapshot'],
                    'gio_bat_dau'      => (string) $row['gio_bat_dau'],
                    'gio_bat_dau_fmt'  => formatDateTime((string) $row['gio_bat_dau'], 'H:i'),
                    'so_giay'          => $tinh['so_giay'],
                    'so_phut'          => $tinh['so_phut_choi'],
                    'tien_gio'         => $tinh['tien_gio'],
                    'tien_dich_vu'     => $tinh['tien_dich_vu'],
                    'tien_tam_tinh'    => $tinh['tong_thanh_toan'],
                    'sap_het_tien'     => $sapHetTien,
                    'het_tien'         => $hetTien,
                ];

                $item['phien'] = $phienInfo;
                $activeSessions[] = array_merge(['may_id' => (int) $row['id'], 'ten_may' => (string) $row['ten_may']], $phienInfo);
            }

            $machines[] = $item;
        }

        $canhBaoTreo = $mayService->kiemTraPhienTreo();

        apiSuccess([
            'machines'        => $machines,
            'active_sessions' => $activeSessions,
            'canh_bao_treo'   => $canhBaoTreo,
            'server_time'     => date('H:i:s d/m/Y'),
        ], 'OK');
    }

    // Chế độ 2: Máy trạm Client (Lượt 5) chỉ được xem trạng thái của chính máy mình
    if (!empty($_SESSION['client_may_id'])) {
        $may = requireClientMachine($pdo);
        $stmtP = $pdo->prepare(
            "SELECT p.*, hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten, hv.so_du_thuc, hv.so_du_km
             FROM phien_choi p
             LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
             WHERE p.may_id = ? AND p.trang_thai = 'dang_choi'
             LIMIT 1"
        );
        $stmtP->execute([(int) $may['id']]);
        $phien = $stmtP->fetch();

        $phienData = null;
        $locked = true;
        if ($phien) {
            $tinh = $mayService->tinhTamTinhPhien($phien);
            $soDuTong = $phien['loai_khach'] === 'hoi_vien'
                ? round((float) $phien['so_du_thuc'] + (float) $phien['so_du_km'], 2)
                : null;
            $hetTien = ($soDuTong !== null) && ($soDuTong - $tinh['tong_thanh_toan'] <= 0);
            $locked = $hetTien;

            $phienData = [
                'phien_id'      => (int) $phien['id'],
                'loai_khach'    => (string) $phien['loai_khach'],
                'ten_khach'     => $phien['loai_khach'] === 'hoi_vien' ? $phien['hv_ho_ten'] : 'Khách vãng lai',
                'so_du_tong'    => $soDuTong,
                'so_phut'       => $tinh['so_phut_choi'],
                'tien_gio'      => $tinh['tien_gio'],
                'tien_dich_vu'  => $tinh['tien_dich_vu'],
                'tien_tam_tinh' => $tinh['tong_thanh_toan'],
                'het_tien'      => $hetTien,
            ];
        }

        apiSuccess([
            'may_id'     => (int) $may['id'],
            'ten_may'    => (string) $may['ten_may'],
            'trang_thai' => (string) $may['trang_thai'],
            'locked'     => $locked,
            'phien'      => $phienData,
        ], 'OK');
    }

    apiError('Vui lòng đăng nhập để truy cập API.', 401);
});
