<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$tokenParam = isset($_GET['pc_token']) ? trim((string) $_GET['pc_token']) : null;
$tokenError = '';

if (isset($_GET['ma'])) {
    unset($_SESSION['client_may_id'], $_SESSION['client_pc_token']);
    $_SESSION['client_qr'] = trim((string) $_GET['ma']);
} elseif ($tokenParam !== null) {
    unset($_SESSION['client_qr']);
}

$qrToken = (string) ($_SESSION['client_qr'] ?? '');

if ($tokenParam !== null && $qrToken === '') {
    if ($tokenParam === '') {
        unset($_SESSION['client_may_id'], $_SESSION['client_pc_token']);
        $tokenError = 'Mã định danh máy trạm (pc_token) không được để trống.';
    } else {
        $stmtTok = $pdo->prepare(
            'SELECT m.*, kv.ten_khu_vuc
             FROM may m
             INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
             WHERE m.ma_dinh_danh = ? AND m.deleted_at IS NULL AND kv.deleted_at IS NULL
             LIMIT 1'
        );
        $stmtTok->execute([$tokenParam]);
        $matchedMay = $stmtTok->fetch();

        if (!$matchedMay) {
            unset($_SESSION['client_may_id'], $_SESSION['client_pc_token']);
            $tokenError = 'Mã định danh máy trạm (pc_token) không hợp lệ hoặc máy đã bị xóa.';
        } else {
            $_SESSION['client_may_id'] = (int) $matchedMay['id'];
            $_SESSION['client_pc_token'] = (string) $matchedMay['ma_dinh_danh'];
        }
    }
}

$may = null;
if ($qrToken !== '') {
    $may = findMachineByQr($pdo, $qrToken);
    if (!$may) {
        $tokenError = 'Phiên chơi đã kết thúc, mã QR không còn hiệu lực.';
    }
} elseif ($tokenError === '' && !empty($_SESSION['client_may_id']) && !empty($_SESSION['client_pc_token'])) {
    $stmtMay = $pdo->prepare(
        'SELECT m.*, kv.ten_khu_vuc
         FROM may m
         INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
         WHERE m.id = ? AND m.ma_dinh_danh = ? AND m.deleted_at IS NULL AND kv.deleted_at IS NULL
         LIMIT 1'
    );
    $stmtMay->execute([(int) $_SESSION['client_may_id'], (string) $_SESSION['client_pc_token']]);
    $may = $stmtMay->fetch() ?: null;
    if (!$may) {
        unset($_SESSION['client_may_id'], $_SESSION['client_pc_token']);
        $tokenError = 'Định danh máy trạm đã hết hiệu lực hoặc token vừa bị quản trị viên thu hồi.';
    }
} elseif ($tokenError === '') {
    $tokenError = 'Máy trạm chưa được định danh. Vui lòng truy cập bằng đường dẫn chứa ?pc_token=... do quản trị viên cấp.';
}

// Nếu chưa định danh hợp lệ -> trả 403, tuyệt đối không cho chọn máy bằng dropdown
if ($tokenError !== '' || !$may) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>403 - Không truy cập được</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    </head>
    <body class="bg-dark text-light d-flex align-items-center justify-content-center min-vh-100 p-3">
        <div class="card bg-secondary bg-opacity-25 border-danger text-center" style="max-width: 480px; width: 100%;">
            <div class="card-body p-4 p-md-5">
                <i class="bi bi-pc-display-horizontal text-danger" style="font-size: 4rem;"></i>
                <h1 class="h4 fw-bold mt-3 text-white">403 - Không truy cập được</h1>
                <p class="text-light-emphasis mb-0"><?= e($tokenError) ?></p>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$settings = getAllSettings($pdo);
$tenQuan = (string) ($settings['ten_quan'] ?? APP_NAME);
$nguongTien = (float) ($settings['nguong_canh_bao_tien'] ?? 10000);
$nguongPhut = max(1, (int) ($settings['nguong_canh_bao_phut'] ?? 15));

$mayService = new MayService($pdo);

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
$stmtPhien->execute([(int) $may['id']]);
$phien = $stmtPhien->fetch();

// Xử lý POST yêu cầu hỗ trợ (Gọi nhân viên / Xin chuyển máy)
if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($may['trang_thai'] === 'bao_tri' || !$phien) {
            throw new RuntimeException('Máy chưa mở phiên chơi, không thể gửi yêu cầu.');
        }

        if (!in_array($action, ['goi_nhan_vien', 'xin_chuyen_may'], true)) {
            throw new InvalidArgumentException('Yêu cầu không hợp lệ.');
        }

        $noiDung = trim((string) ($_POST['noi_dung'] ?? ''));
        if ($action === 'goi_nhan_vien' && $noiDung === '') {
            $noiDung = 'Cần nhân viên hỗ trợ trực tiếp tại máy.';
        }
        if ($action === 'xin_chuyen_may' && $noiDung === '') {
            $noiDung = 'Xin chuyển sang máy khác.';
        }

        // Chống bấm gửi trùng liên tục trong 60 giây
        $stmtSpam = $pdo->prepare(
            "SELECT id FROM yeu_cau_ho_tro
             WHERE phien_choi_id = ? AND loai_yeu_cau = ? AND trang_thai = 'cho_xu_ly'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
             LIMIT 1"
        );
        $stmtSpam->execute([(int) $phien['id'], $action]);
        if ($stmtSpam->fetch()) {
            throw new RuntimeException('Yêu cầu của bạn đã được gửi trước đó, vui lòng chờ thu ngân xử lý.');
        }

        $pdo->prepare(
            "INSERT INTO yeu_cau_ho_tro (may_id, phien_choi_id, loai_yeu_cau, noi_dung, trang_thai)
             VALUES (?, ?, ?, ?, 'cho_xu_ly')"
        )->execute([
            (int) $may['id'],
            (int) $phien['id'],
            $action,
            mb_substr($noiDung, 0, 255),
        ]);

        $msg = $action === 'goi_nhan_vien'
            ? 'Đã gửi thông báo gọi nhân viên tới quầy thu ngân!'
            : 'Đã gửi yêu cầu xin chuyển máy tới quầy thu ngân!';
        setFlash('success', $msg);
        redirect('client/index.php');
    } catch (Throwable $e) {
        setFlash('warning', $e->getMessage());
        redirect('client/index.php');
    }
}

$locked = false;
$lockReason = '';
$lowBalanceWarning = false;
$warningMessage = '';
$tinh = ['so_phut_choi' => 0, 'tien_gio' => 0, 'tien_dich_vu' => 0, 'tong_thanh_toan' => 0];
$isHoiVien = false;
$soDuThuc = 0.0;
$soDuKm = 0.0;
$soDuConLai = 0.0;
$phutConLai = null;

if ($may['trang_thai'] === 'bao_tri') {
    $locked = true;
    $lockReason = 'Máy đang bảo trì. Vui lòng liên hệ quầy thu ngân!';
} elseif (!$phien) {
    $locked = true;
    $lockReason = 'Máy đang khóa. Vui lòng liên hệ quầy thu ngân để mở máy!';
} else {
    $pdo->prepare("UPDATE phien_choi SET last_heartbeat = NOW() WHERE id = ? AND trang_thai = 'dang_choi'")
        ->execute([(int) $phien['id']]);
    $tinh = $mayService->tinhTamTinhPhien($phien);
    $isHoiVien = $phien['loai_khach'] === 'hoi_vien';

    if ($isHoiVien) {
        $soDuThuc = round((float) $phien['so_du_thuc'], 2);
        $soDuKm = round((float) $phien['so_du_km'], 2);
        $soDuConLai = round(($soDuThuc + $soDuKm) - $tinh['tong_thanh_toan'], 2);
    }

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
}

// Bảng giá khu vực hiện tại để xem nhanh
$stmtBangGia = $pdo->prepare(
    "SELECT ten_bang_gia, loai_gia, doi_tuong, khung_gio_tu, khung_gio_den, don_gia, thoi_luong_goi_phut
     FROM bang_gia
     WHERE khu_vuc_id = ? AND deleted_at IS NULL AND trang_thai = 'hoat_dong'
     ORDER BY loai_gia ASC, uu_tien DESC, id ASC"
);
$stmtBangGia->execute([(int) $may['khu_vuc_id']]);
$bangGiaKhuVuc = $stmtBangGia->fetchAll();

// Lịch sử yêu cầu hỗ trợ trong phiên hiện tại
$myRequests = [];
if ($phien) {
    $stmtReq = $pdo->prepare(
        'SELECT * FROM yeu_cau_ho_tro WHERE phien_choi_id = ? ORDER BY id DESC LIMIT 5'
    );
    $stmtReq->execute([(int) $phien['id']]);
    $myRequests = $stmtReq->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($may['ten_may']) ?> - <?= e($tenQuan) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #090d16 0%, #151e2e 100%);
            color: #f8fafc;
            min-height: 100vh;
            font-size: 1.05rem;
        }
        .client-card {
            background-color: rgba(24, 34, 52, 0.96);
            border: 1px solid rgba(148, 163, 184, 0.25);
            border-radius: 1rem;
        }
        .action-tile {
            min-height: 82px;
            font-size: 1.08rem;
            font-weight: 700;
            border-radius: 0.9rem;
        }
        .soft-lock-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(2, 6, 23, 0.97);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
    </style>
</head>
<body class="p-3 p-md-4">
    <!-- Màn hình phủ khóa mềm toàn trang -->
    <div id="softLockOverlay" class="soft-lock-overlay <?= $locked ? '' : 'd-none' ?>">
        <div class="text-center p-4 p-md-5 rounded-4 border border-danger border-opacity-50 bg-dark shadow-lg" style="max-width: 540px; width: 100%;">
            <div class="text-danger mb-3">
                <i class="bi bi-lock-fill" style="font-size: 4.5rem;"></i>
            </div>
            <div class="badge bg-primary mb-2 fs-5 px-3 py-2"><?= e($may['ten_may']) ?> &bull; <?= e($may['ten_khu_vuc']) ?></div>
            <h2 class="h3 fw-bold text-white mt-3 mb-3" id="lockReasonText"><?= e($lockReason) ?></h2>
            <p class="text-secondary mb-0">
                (Khóa mềm mức trình duyệt &mdash; tự động mở lại ngay khi quầy thu ngân mở máy hoặc nạp thêm tiền)
            </p>
        </div>
    </div>

    <div class="container" style="max-width: 960px;">
        <!-- Header lớn, tương phản cao -->
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div>
                <div class="text-uppercase small text-info fw-bold"><?= e($tenQuan) ?></div>
                <h1 class="h2 fw-bold text-white mb-0">
                    <i class="bi bi-pc-display me-2 text-primary"></i><?= e($may['ten_may']) ?>
                    <span class="badge bg-primary fs-6 fw-semibold ms-1"><?= e($may['ten_khu_vuc']) ?></span>
                </h1>
            </div>
            <div class="text-end small text-light-emphasis">
                <div><i class="bi bi-broadcast text-success me-1"></i>Tự động cập nhật 10 giây</div>
                <div>Đồng hồ máy chủ: <strong id="clientServerTime" class="text-white"><?= e(date('H:i:s')) ?></strong></div>
            </div>
        </div>

        <?= renderFlash() ?>

        <!-- Banner cảnh báo sắp hết tiền / sắp hết giờ -->
        <div id="lowBalanceBanner" class="alert alert-warning border-2 border-warning text-dark fw-semibold fs-6 shadow <?= $lowBalanceWarning ? '' : 'd-none' ?>">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
            <span id="lowBalanceText"><?= e($warningMessage) ?></span>
        </div>

        <!-- Thông tin phiên & Số dư -->
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card client-card h-100 p-4">
                    <div class="small text-info text-uppercase fw-bold mb-3">Phiên chơi hiện tại</div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-light-emphasis">Khách hàng:</span>
                        <strong class="text-white fs-5" id="clientTenKhach">
                            <?= $phien ? ($isHoiVien ? e($phien['hv_ho_ten'] . ' (' . $phien['hv_username'] . ')') : 'Khách vãng lai') : '---' ?>
                        </strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-light-emphasis">Bắt đầu lúc:</span>
                        <strong class="text-white" id="clientGioBatDau">
                            <?= $phien ? e(formatDateTime((string) $phien['gio_bat_dau'], 'H:i d/m')) : '---' ?>
                        </strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-light-emphasis">Đã chơi:</span>
                        <strong class="text-info fs-4"><span id="clientSoPhut"><?= (int) $tinh['so_phut_choi'] ?></span> phút</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-0">
                        <span class="text-light-emphasis">Đơn giá:</span>
                        <strong class="text-white" id="clientDonGia">
                            <?= $phien ? e(formatVND($phien['don_gia_snapshot'])) . ($phien['loai_phien'] === 'goi_combo' ? ' (Combo)' : '/giờ') : '---' ?>
                        </strong>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card client-card h-100 p-4">
                    <div class="small text-warning text-uppercase fw-bold mb-3">Chi phí &amp; Số dư</div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-light-emphasis">Tiền giờ + Dịch vụ:</span>
                        <strong class="text-white">
                            <span id="clientTienGio"><?= e(formatVND($tinh['tien_gio'])) ?></span>
                            + <span id="clientTienDv"><?= e(formatVND($tinh['tien_dich_vu'])) ?></span>
                        </strong>
                    </div>
                    <div class="d-flex justify-content-between border-top border-secondary border-opacity-25 pt-2 mb-3">
                        <span class="fw-bold text-warning fs-5">Tổng tạm tính:</span>
                        <strong class="text-warning fs-3" id="clientTongTamTinh"><?= e(formatVND($tinh['tong_thanh_toan'])) ?></strong>
                    </div>

                    <div id="clientWalletBox" class="<?= $isHoiVien ? '' : 'd-none' ?> p-3 rounded bg-black bg-opacity-50 border border-secondary border-opacity-25">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-light-emphasis">Số dư Thực / KM:</span>
                            <span>
                                <strong class="text-info" id="clientSoDuThuc"><?= e(formatVND($soDuThuc)) ?></strong> /
                                <strong class="text-success" id="clientSoDuKm"><?= e(formatVND($soDuKm)) ?></strong>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-light-emphasis">Ước tính còn lại:</span>
                            <span class="text-end">
                                <strong class="text-white fs-5" id="clientSoDuConLai"><?= e(formatVND($soDuConLai)) ?></strong>
                                <small class="text-info d-block" id="clientPhutConLai">
                                    <?= $phutConLai !== null ? ('(~' . $phutConLai . ' phút)') : '' ?>
                                </small>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4 Nút Thao tác nhanh (<= 2 chạm, chữ to) -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <a href="<?= e(url('client/goi_mon.php')) ?>" class="btn btn-primary w-100 action-tile d-flex flex-column align-items-center justify-content-center gap-1">
                    <i class="bi bi-cup-straw fs-3"></i>
                    <span>Gọi đồ ăn / Nước</span>
                </a>
            </div>
            <div class="col-6 col-md-3">
                <button type="button" class="btn btn-warning text-dark w-100 action-tile d-flex flex-column align-items-center justify-content-center gap-1"
                        data-bs-toggle="modal" data-bs-target="#modalGoiNhanVien">
                    <i class="bi bi-bell-fill fs-3"></i>
                    <span>Gọi nhân viên</span>
                </button>
            </div>
            <div class="col-6 col-md-3">
                <button type="button" class="btn btn-info text-dark w-100 action-tile d-flex flex-column align-items-center justify-content-center gap-1"
                        data-bs-toggle="modal" data-bs-target="#modalXinChuyenMay">
                    <i class="bi bi-arrow-left-right fs-3"></i>
                    <span>Xin chuyển máy</span>
                </button>
            </div>
            <div class="col-6 col-md-3">
                <button type="button" class="btn btn-outline-light w-100 action-tile d-flex flex-column align-items-center justify-content-center gap-1"
                        data-bs-toggle="modal" data-bs-target="#modalBangGia">
                    <i class="bi bi-tags-fill fs-3"></i>
                    <span>Xem bảng giá</span>
                </button>
            </div>
        </div>

        <!-- Trạng thái yêu cầu hỗ trợ đã gửi -->
        <?php if ($myRequests !== []): ?>
            <div class="card client-card p-3">
                <div class="small fw-bold text-info mb-2"><i class="bi bi-headset me-1"></i>Yêu cầu hỗ trợ gần đây</div>
                <div class="d-flex flex-column gap-2 small">
                    <?php foreach ($myRequests as $req): ?>
                        <div class="d-flex justify-content-between align-items-center border-bottom border-secondary border-opacity-25 pb-2">
                            <div>
                                <span class="badge <?= $req['loai_yeu_cau'] === 'goi_nhan_vien' ? 'bg-warning text-dark' : 'bg-info text-dark' ?> me-1">
                                    <?= $req['loai_yeu_cau'] === 'goi_nhan_vien' ? 'Gọi NV' : 'Đổi máy' ?>
                                </span>
                                <span class="text-white"><?= e($req['noi_dung'] ?? '') ?></span>
                                <span class="text-secondary ms-1">(<?= e(formatDateTime((string) $req['created_at'], 'H:i')) ?>)</span>
                            </div>
                            <span class="badge <?= $req['trang_thai'] === 'da_xu_ly' ? 'bg-success' : 'bg-secondary' ?>">
                                <?= $req['trang_thai'] === 'da_xu_ly' ? 'Đã xử lý' : 'Đang chờ NV' ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal Gọi nhân viên -->
    <div class="modal fade" id="modalGoiNhanVien" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" class="modal-content bg-dark text-white border-warning">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="goi_nhan_vien">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title fw-bold text-warning"><i class="bi bi-bell-fill me-2"></i>Gọi nhân viên hỗ trợ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold">Bạn cần hỗ trợ gì? (có thể để trống)</label>
                    <input type="text" name="noi_dung" class="form-control form-control-lg bg-secondary bg-opacity-25 text-white border-secondary"
                           maxlength="255" placeholder="VD: Nạp thêm tiền tại máy, lỗi tai nghe/chuột...">
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-warning text-dark fw-bold px-4">Gửi ngay</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Xin chuyển máy -->
    <div class="modal fade" id="modalXinChuyenMay" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" class="modal-content bg-dark text-white border-info">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="xin_chuyen_may">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title fw-bold text-info"><i class="bi bi-arrow-left-right me-2"></i>Xin chuyển máy</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold">Ghi chú máy / khu vực muốn chuyển sang</label>
                    <input type="text" name="noi_dung" class="form-control form-control-lg bg-secondary bg-opacity-25 text-white border-secondary"
                           maxlength="255" placeholder="VD: Xin chuyển sang Phòng VIP hoặc ngồi cạnh bạn ở MAY-02">
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-info text-dark fw-bold px-4">Gửi yêu cầu</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Xem bảng giá -->
    <div class="modal fade" id="modalBangGia" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content bg-dark text-white border-secondary">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-tags me-2 text-info"></i>Bảng giá khu vực: <?= e($may['ten_khu_vuc']) ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body p-0">
                    <table class="table table-dark table-striped mb-0">
                        <thead>
                            <tr>
                                <th>Tên quy tắc / Gói</th>
                                <th>Đối tượng</th>
                                <th>Khung giờ</th>
                                <th class="text-end">Đơn giá</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bangGiaKhuVuc as $bg): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($bg['ten_bang_gia']) ?></div>
                                        <?php if ($bg['loai_gia'] === 'goi_combo'): ?>
                                            <span class="badge bg-warning text-dark">Combo <?= (int) $bg['thoi_luong_goi_phut'] ?> phút</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $bg['doi_tuong'] === 'hoi_vien' ? 'Hội viên' : ($bg['doi_tuong'] === 'vang_lai' ? 'Vãng lai' : 'Tất cả') ?></td>
                                    <td class="font-monospace"><?= e(substr((string) $bg['khung_gio_tu'], 0, 5)) ?> - <?= e(substr((string) $bg['khung_gio_den'], 0, 5)) ?></td>
                                    <td class="text-end fw-bold text-warning">
                                        <?= e(formatVND($bg['don_gia'])) ?><?= $bg['loai_gia'] === 'theo_gio' ? '/h' : '' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function () {
        const heartbeatUrl = <?= json_encode(url('api/heartbeat.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

        function formatVnd(n) {
            return new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';
        }

        async function sendHeartbeat() {
            try {
                const res = await fetch(heartbeatUrl, { headers: { 'Accept': 'application/json' } });
                if (res.status === 401) {
                    window.location.reload();
                    return;
                }
                if (!res.ok) return;
                const json = await res.json();
                if (!json.ok || !json.data) return;

                const d = json.data;
                const overlay = document.getElementById('softLockOverlay');
                const lockText = document.getElementById('lockReasonText');
                if (overlay) {
                    overlay.classList.toggle('d-none', !d.locked);
                }
                if (lockText && d.lock_reason) {
                    lockText.textContent = d.lock_reason;
                }

                const warnBanner = document.getElementById('lowBalanceBanner');
                const warnText = document.getElementById('lowBalanceText');
                if (warnBanner && warnText) {
                    warnBanner.classList.toggle('d-none', !d.low_balance_warning);
                    if (d.warning_message) {
                        warnText.textContent = d.warning_message;
                    }
                }

                const serverTimeEl = document.getElementById('clientServerTime');
                if (serverTimeEl && d.server_time) {
                    serverTimeEl.textContent = d.server_time.split(' ')[0];
                }

                if (d.phien) {
                    const p = d.phien;
                    document.getElementById('clientTenKhach').textContent = p.ten_khach;
                    document.getElementById('clientGioBatDau').textContent = p.gio_bat_dau_fmt;
                    document.getElementById('clientSoPhut').textContent = p.so_phut;
                    document.getElementById('clientDonGia').textContent = formatVnd(p.don_gia_snapshot) + (p.loai_phien === 'goi_combo' ? ' (Combo)' : '/giờ');
                    document.getElementById('clientTienGio').textContent = formatVnd(p.tien_gio);
                    document.getElementById('clientTienDv').textContent = formatVnd(p.tien_dich_vu);
                    document.getElementById('clientTongTamTinh').textContent = formatVnd(p.tien_tam_tinh);

                    const walletBox = document.getElementById('clientWalletBox');
                    if (p.loai_khach === 'hoi_vien') {
                        walletBox.classList.remove('d-none');
                        document.getElementById('clientSoDuThuc').textContent = formatVnd(p.so_du_thuc);
                        document.getElementById('clientSoDuKm').textContent = formatVnd(p.so_du_km);
                        document.getElementById('clientSoDuConLai').textContent = formatVnd(p.so_du_con_lai);
                        const phutEl = document.getElementById('clientPhutConLai');
                        if (phutEl) {
                            phutEl.textContent = p.phut_con_lai !== null ? ('(~' + p.phut_con_lai + ' phút)') : '';
                        }
                    } else {
                        walletBox.classList.add('d-none');
                    }
                }
            } catch (e) {}
        }

        setInterval(sendHeartbeat, 10000);
    })();
    </script>
</body>
</html>