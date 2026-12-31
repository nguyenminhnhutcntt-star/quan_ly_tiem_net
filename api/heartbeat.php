<?php
require_once __DIR__ . '/_bootstrap.php';

apiRun(static function (PDO $pdo): void {
    $may = requireClientMachine($pdo);
    $mayId = (int) $may['id'];

    if ($may['trang_thai'] === 'bao_tri') {
        apiSuccess([
            'locked'              => true,
            'lock_reason'         => 'Máy đang bảo trì. Vui lòng liên hệ quầy thu ngân!',
            'low_balance_warning' => false,
            'warning_message'     => '',
            'may'                 => [
                'id'          => $mayId,
                'ten_may'     => (string) $may['ten_may'],
                'ten_khu_vuc' => (string) $may['ten_khu_vuc'],
                'trang_thai'  => (string) $may['trang_thai'],
            ],
            'phien'               => null,
            'my_orders'           => [],
            'server_time'         => date('H:i:s d/m/Y'),
        ], 'OK');
    }

    $stmtPhien = $pdo->prepare(
        "SELECT p.*, hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten,
                hv.hang_thanh_vien, hv.so_du_thuc, hv.so_du_km,
                bg.thoi_luong_goi_phut
         FROM phien_choi p
         LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
         LEFT JOIN bang_gia bg ON bg.id = p.bang_gia_id
         WHERE p.may_id = ? AND p.trang_thai = 'dang_choi'
         LIMIT 1"
    );
    $stmtPhien->execute([$mayId]);
    $phien = $stmtPhien->fetch();

    if (!$phien) {
        apiSuccess([
            'locked'              => true,
            'lock_reason'         => 'Máy đang khóa. Vui lòng liên hệ quầy thu ngân để mở máy!',
            'low_balance_warning' => false,
            'warning_message'     => '',
            'may'                 => [
                'id'          => $mayId,
                'ten_may'     => (string) $may['ten_may'],
                'ten_khu_vuc' => (string) $may['ten_khu_vuc'],
                'trang_thai'  => (string) $may['trang_thai'],
            ],
            'phien'               => null,
            'my_orders'           => [],
            'server_time'         => date('H:i:s d/m/Y'),
        ], 'OK');
    }

    // Cập nhật last_heartbeat
    $pdo->prepare("UPDATE phien_choi SET last_heartbeat = NOW() WHERE id = ? AND trang_thai = 'dang_choi'")
        ->execute([(int) $phien['id']]);

    $mayService = new MayService($pdo);
    $tinh = $mayService->tinhTamTinhPhien($phien);

    $settings = getAllSettings($pdo);
    $nguongTien = (float) ($settings['nguong_canh_bao_tien'] ?? 10000);
    $nguongPhut = max(1, (int) ($settings['nguong_canh_bao_phut'] ?? 15));

    $locked = false;
    $lockReason = '';
    $lowBalanceWarning = false;
    $warningMessage = '';

    $isHoiVien = $phien['loai_khach'] === 'hoi_vien';
    $soDuThuc = $isHoiVien ? round((float) $phien['so_du_thuc'], 2) : null;
    $soDuKm = $isHoiVien ? round((float) $phien['so_du_km'], 2) : null;
    $soDuTong = $isHoiVien ? round($soDuThuc + $soDuKm, 2) : null;
    $soDuConLai = $isHoiVien ? round($soDuTong - $tinh['tong_thanh_toan'], 2) : null;

    $phutConLai = null;
    if ($phien['loai_phien'] === 'goi_combo' && !empty($phien['thoi_luong_goi_phut'])) {
        $phutConLai = max(0, (int) $phien['thoi_luong_goi_phut'] - (int) $tinh['so_phut_choi']);
    } elseif ($isHoiVien && (float) $phien['don_gia_snapshot'] > 0) {
        $phutConLai = max(0, (int) floor(($soDuConLai / (float) $phien['don_gia_snapshot']) * 60));
    }

    if ($isHoiVien && $soDuConLai <= 0) {
        $locked = true;
        $lockReason = 'Tài khoản đã hết tiền, vui lòng nạp thêm tại quầy!';
    } elseif ($isHoiVien && ($soDuConLai <= $nguongTien || ($phutConLai !== null && $phutConLai <= $nguongPhut))) {
        $lowBalanceWarning = true;
        $warningMessage = 'Sắp hết tiền! Còn khoảng ' . formatVND($soDuConLai)
            . ($phutConLai !== null ? (' (~' . $phutConLai . ' phút)') : '')
            . '. Hãy gọi nhân viên hoặc nạp thêm để không bị ngắt kết nối.';
    } elseif (!$isHoiVien && $phutConLai !== null && $phutConLai <= $nguongPhut) {
        $lowBalanceWarning = true;
        $warningMessage = 'Gói combo của bạn sắp hết thời lượng (còn ~' . $phutConLai . ' phút).';
    }

    $nhuongMay = (new DatMayService($pdo))->canhBaoNhuongMay($phien);
    if ($nhuongMay && $nhuongMay['khoa']) {
        $locked = true;
        $lockReason = $nhuongMay['thong_bao'];
    } elseif ($nhuongMay) {
        $lowBalanceWarning = true;
        $warningMessage = trim($nhuongMay['thong_bao'] . ' ' . $warningMessage);
    }

    // Lấy trạng thái đơn gọi món trong phiên để client/goi_mon.php cập nhật real-time
    $stmtOrders = $pdo->prepare('SELECT id, trang_thai FROM don_hang WHERE phien_choi_id = ? ORDER BY id DESC');
    $stmtOrders->execute([(int) $phien['id']]);
    $myOrders = array_map(static fn(array $r): array => [
        'id'         => (int) $r['id'],
        'trang_thai' => (string) $r['trang_thai'],
    ], $stmtOrders->fetchAll());

    apiSuccess([
        'locked'              => $locked,
        'lock_reason'         => $lockReason,
        'low_balance_warning' => $lowBalanceWarning,
        'warning_message'     => $warningMessage,
        'may'                 => [
            'id'          => $mayId,
            'ten_may'     => (string) $may['ten_may'],
            'ten_khu_vuc' => (string) $may['ten_khu_vuc'],
            'trang_thai'  => (string) $may['trang_thai'],
        ],
        'phien'               => [
            'id'               => (int) $phien['id'],
            'loai_khach'       => (string) $phien['loai_khach'],
            'ten_khach'        => $isHoiVien
                ? ($phien['hv_ho_ten'] . ' (' . $phien['hv_username'] . ')')
                : 'Khách vãng lai',
            'loai_phien'       => (string) $phien['loai_phien'],
            'don_gia_snapshot' => (float) $phien['don_gia_snapshot'],
            'gio_bat_dau_fmt'  => formatDateTime((string) $phien['gio_bat_dau'], 'H:i d/m/Y'),
            'so_giay'          => $tinh['so_giay'],
            'so_phut'          => $tinh['so_phut_choi'],
            'phut_con_lai'     => $phutConLai,
            'tien_gio'         => $tinh['tien_gio'],
            'tien_dich_vu'     => $tinh['tien_dich_vu'],
            'tien_tam_tinh'    => $tinh['tong_thanh_toan'],
            'so_du_thuc'       => $soDuThuc,
            'so_du_km'         => $soDuKm,
            'so_du_tong'       => $soDuTong,
            'so_du_con_lai'    => $soDuConLai,
        ],
        'my_orders'           => $myOrders,
        'server_time'         => date('H:i:s d/m/Y'),
    ], 'OK');
});