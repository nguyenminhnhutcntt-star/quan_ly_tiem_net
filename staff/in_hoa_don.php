<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);

$loai = (string) ($_GET['loai'] ?? '');
$id = (int) ($_GET['id'] ?? 0);

$tenQuan = getSetting('ten_quan', APP_NAME, $pdo);
$diaChi = getSetting('dia_chi', '', $pdo);
$soDienThoai = getSetting('so_dien_thoai', '', $pdo);

$receiptData = null;
$orderItems = [];
$kmBonus = 0.0;
$kmName = '';
$errorMsg = '';

if ($id <= 0 || !in_array($loai, ['phien', 'nap_tien'], true)) {
    $errorMsg = 'Tham số in hóa đơn không hợp lệ.';
} elseif ($loai === 'phien') {
    $stmt = $pdo->prepare(
        'SELECT p.*, m.ten_may, kv.ten_khu_vuc,
                hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten,
                nv_mo.ho_ten AS nv_mo_ten,
                nv_dong.ho_ten AS nv_dong_ten
         FROM phien_choi p
         INNER JOIN may m ON m.id = p.may_id
         INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
         LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
         LEFT JOIN nhan_vien nv_mo ON nv_mo.id = p.nv_mo_id
         LEFT JOIN nhan_vien nv_dong ON nv_dong.id = p.nv_dong_id
         WHERE p.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $receiptData = $stmt->fetch();

    if (!$receiptData) {
        $errorMsg = 'Không tìm thấy phiên chơi #' . $id . '.';
    } else {
        $stmtItems = $pdo->prepare(
            "SELECT ct.ten_mon_snapshot, ct.don_gia_snapshot, ct.so_luong, ct.thanh_tien
             FROM chi_tiet_don ct
             INNER JOIN don_hang dh ON dh.id = ct.don_hang_id
             WHERE dh.phien_choi_id = ?
               AND dh.hinh_thuc_tt = 'cong_vao_phien'
               AND dh.trang_thai = 'da_giao'
             ORDER BY ct.id ASC"
        );
        $stmtItems->execute([$id]);
        $orderItems = $stmtItems->fetchAll();
    }
} else {
    $stmt = $pdo->prepare(
        "SELECT gd.*, hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten,
                nv.ho_ten AS nv_ho_ten
         FROM giao_dich gd
         LEFT JOIN hoi_vien hv ON hv.id = gd.hoi_vien_id
         LEFT JOIN nhan_vien nv ON nv.id = gd.nhan_vien_id
         WHERE gd.id = ? AND gd.loai = 'nap_tien'
         LIMIT 1"
    );
    $stmt->execute([$id]);
    $receiptData = $stmt->fetch();

    if (!$receiptData) {
        $errorMsg = 'Không tìm thấy phiếu nạp tiền #' . $id . '.';
    } else {
        $stmtKm = $pdo->prepare(
            "SELECT so_tien, ghi_chu, km_sau
             FROM giao_dich
             WHERE loai = 'tang_khuyen_mai'
               AND hoi_vien_id = ?
               AND ghi_chu LIKE ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmtKm->execute([
            (int) $receiptData['hoi_vien_id'],
            '%(GD nạp #' . $id . ')%',
        ]);
        $kmRow = $stmtKm->fetch();
        if ($kmRow) {
            $kmBonus = (float) $kmRow['so_tien'];
            $kmName = (string) ($kmRow['ghi_chu'] ?? '');
            $receiptData['km_sau_nap'] = (float) $kmRow['km_sau'];
        } else {
            $receiptData['km_sau_nap'] = (float) ($receiptData['km_sau'] ?? 0);
        }
    }
}

$hinhThucMap = [
    'tien_mat'      => 'Tiền mặt',
    'chuyen_khoan'  => 'Chuyển khoản',
    'tru_tai_khoan' => 'Trừ tài khoản hội viên',
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>In hóa đơn - <?= e($tenQuan) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #e5e7eb;
            font-family: 'Courier New', Courier, monospace;
        }
        .receipt-paper {
            width: 80mm;
            max-width: 100%;
            margin: 20px auto;
            background: #ffffff;
            padding: 12px 14px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
            font-size: 12px;
            color: #111;
        }
        .receipt-divider {
            border-top: 1px dashed #444;
            margin: 8px 0;
        }
        .receipt-table th,
        .receipt-table td {
            padding: 2px 0;
            vertical-align: top;
        }
        @media print {
            @page {
                size: 80mm auto;
                margin: 2mm;
            }
            body {
                background: #ffffff;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
            .receipt-paper {
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="container text-center mt-3 no-print">
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">
            <i class="bi bi-printer me-1"></i>In hóa đơn (80mm)
        </button>
        <a href="<?= e(url($loai === 'nap_tien' ? 'staff/nap_tien.php' : 'staff/so_do_may.php')) ?>"
           class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Quay lại
        </a>
    </div>

    <div class="receipt-paper">
        <?php if ($errorMsg !== ''): ?>
            <div class="text-center text-danger py-3"><?= e($errorMsg) ?></div>
        <?php else: ?>
            <div class="text-center">
                <div class="fw-bold fs-6 text-uppercase"><?= e($tenQuan) ?></div>
                <?php if ($diaChi !== ''): ?>
                    <div><?= e($diaChi) ?></div>
                <?php endif; ?>
                <?php if ($soDienThoai !== ''): ?>
                    <div>ĐT: <?= e($soDienThoai) ?></div>
                <?php endif; ?>
            </div>

            <div class="receipt-divider"></div>

            <?php if ($loai === 'phien'): ?>
                <div class="text-center fw-bold mb-2">HÓA ĐƠN THANH TOÁN PHIÊN CHƠI</div>
                <div>Mã phiếu: <strong>PH-<?= str_pad((string) $receiptData['id'], 5, '0', STR_PAD_LEFT) ?></strong></div>
                <div>Máy: <strong><?= e($receiptData['ten_may']) ?></strong> (<?= e($receiptData['ten_khu_vuc']) ?>)</div>
                <div>
                    Khách:
                    <?= $receiptData['loai_khach'] === 'hoi_vien'
                        ? e($receiptData['hv_ho_ten'] . ' (' . $receiptData['hv_username'] . ')')
                        : 'Khách vãng lai' ?>
                </div>
                <div>Giờ vào: <?= e(formatDateTime((string) $receiptData['gio_bat_dau'], 'd/m/Y H:i')) ?></div>
                <div>Giờ ra: <?= e(formatDateTime((string) ($receiptData['gio_ket_thuc'] ?? date('Y-m-d H:i:s')), 'd/m/Y H:i')) ?></div>
                <div>Thời lượng: <strong><?= (int) $receiptData['so_phut_choi'] ?> phút</strong></div>
                <div>Thu ngân: <?= e($receiptData['nv_dong_ten'] ?? $receiptData['nv_mo_ten'] ?? $user['ho_ten']) ?></div>

                <div class="receipt-divider"></div>

                <table class="w-100 receipt-table">
                    <thead>
                        <tr class="border-bottom border-dark">
                            <th>Khoản mục</th>
                            <th class="text-center">SL</th>
                            <th class="text-end">T.Tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                Tiền giờ (<?= $receiptData['loai_phien'] === 'goi_combo' ? 'Combo' : e(formatVND($receiptData['don_gia_snapshot'])) . '/h' ?>)
                            </td>
                            <td class="text-center">1</td>
                            <td class="text-end"><?= e(formatVND($receiptData['tien_gio'])) ?></td>
                        </tr>
                        <?php foreach ($orderItems as $item): ?>
                            <tr>
                                <td><?= e($item['ten_mon_snapshot']) ?></td>
                                <td class="text-center"><?= (int) $item['so_luong'] ?></td>
                                <td class="text-end"><?= e(formatVND($item['thanh_tien'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="receipt-divider"></div>

                <div class="d-flex justify-content-between">
                    <span>Tiền giờ:</span>
                    <span><?= e(formatVND($receiptData['tien_gio'])) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span>Tiền dịch vụ:</span>
                    <span><?= e(formatVND($receiptData['tien_dich_vu'])) ?></span>
                </div>
                <div class="d-flex justify-content-between fw-bold fs-6 mt-1">
                    <span>TỔNG CỘNG:</span>
                    <span><?= e(formatVND($receiptData['tong_thanh_toan'])) ?></span>
                </div>
                <div class="mt-1">
                    Thanh toán: <strong><?= e($hinhThucMap[$receiptData['hinh_thuc_tt']] ?? (string) $receiptData['hinh_thuc_tt']) ?></strong>
                </div>
                <?php if (!empty($receiptData['ghi_chu'])): ?>
                    <div class="mt-1">Ghi chú: <?= e($receiptData['ghi_chu']) ?></div>
                <?php endif; ?>

            <?php else: ?>
                <div class="text-center fw-bold mb-2">PHIẾU NẠP TIỀN HỘI VIÊN</div>
                <div>Mã GD: <strong>NT-<?= str_pad((string) $receiptData['id'], 5, '0', STR_PAD_LEFT) ?></strong></div>
                <div>Thời gian: <?= e(formatDateTime((string) $receiptData['created_at'], 'd/m/Y H:i:s')) ?></div>
                <div>Hội viên: <strong><?= e($receiptData['hv_ho_ten'] ?? '') ?></strong> (<?= e($receiptData['hv_username'] ?? '') ?>)</div>
                <div>Thu ngân: <?= e($receiptData['nv_ho_ten'] ?? $user['ho_ten']) ?></div>

                <div class="receipt-divider"></div>

                <div class="d-flex justify-content-between">
                    <span>Số tiền nạp thực:</span>
                    <strong><?= e(formatVND($receiptData['so_tien'])) ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span>Khuyến mãi tặng:</span>
                    <strong><?= e(formatVND($kmBonus)) ?></strong>
                </div>
                <div class="d-flex justify-content-between fw-bold fs-6 mt-1">
                    <span>TỔNG CỘNG NHẬN:</span>
                    <span><?= e(formatVND((float) $receiptData['so_tien'] + $kmBonus)) ?></span>
                </div>
                <?php if ($kmName !== ''): ?>
                    <div class="mt-1"><?= e($kmName) ?></div>
                <?php endif; ?>

                <div class="receipt-divider"></div>

                <div class="d-flex justify-content-between">
                    <span>Số dư thực sau nạp:</span>
                    <span><?= e(formatVND($receiptData['thuc_sau'] ?? 0)) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span>Số dư KM sau nạp:</span>
                    <span><?= e(formatVND($receiptData['km_sau_nap'] ?? 0)) ?></span>
                </div>
                <div class="mt-1">
                    Hình thức thu: <strong><?= e($hinhThucMap[$receiptData['phuong_thuc']] ?? (string) $receiptData['phuong_thuc']) ?></strong>
                </div>
            <?php endif; ?>

            <div class="receipt-divider"></div>
            <div class="text-center mt-2">
                <div>Cảm ơn quý khách &amp; Chúc chơi game vui vẻ!</div>
                <div class="small">In lúc: <?= e(date('H:i:s d/m/Y')) ?></div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
