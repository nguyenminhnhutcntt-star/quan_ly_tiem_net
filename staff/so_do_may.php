<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$ca = requireOpenShift($pdo, (int) $user['id']);

$mayService = new MayService($pdo);
$bangGiaService = new BangGiaService($pdo);
$hoiVienService = new HoiVienService($pdo);
$datMayService = new DatMayService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'mo_may') {
            $mayId = (int) ($_POST['may_id'] ?? 0);
            $loaiKhach = (string) ($_POST['loai_khach'] ?? 'vang_lai');
            $hoiVienId = !empty($_POST['hoi_vien_id']) ? (int) $_POST['hoi_vien_id'] : null;
            $loaiPhien = (string) ($_POST['loai_phien'] ?? 'theo_gio');
            $comboId = !empty($_POST['combo_id']) ? (int) $_POST['combo_id'] : null;

            $phienId = $mayService->moMay(
                $mayId,
                (int) $ca['id'],
                (int) $user['id'],
                $loaiKhach,
                $hoiVienId,
                $loaiPhien,
                $comboId
            );

            setFlash('success', 'Đã mở máy thành công (Phiên #' . $phienId . ').');
            redirect('staff/so_do_may.php');
        }

        if ($action === 'chuyen_may') {
            $phienId = (int) ($_POST['phien_id'] ?? 0);
            $mayMoiId = (int) ($_POST['may_moi_id'] ?? 0);

            $mayService->chuyenMay($phienId, $mayMoiId, (int) $user['id']);
            setFlash('success', 'Đã chuyển máy cho phiên #' . $phienId . ' thành công.');
            redirect('staff/so_do_may.php');
        }

        if ($action === 'tat_may') {
            $phienId = (int) ($_POST['phien_id'] ?? 0);
            $hinhThucThu = (string) ($_POST['hinh_thuc_thu'] ?? 'tien_mat');

            $closedId = $mayService->tatMay($phienId, (int) $ca['id'], (int) $user['id'], $hinhThucThu);
            setFlash('success', 'Đã tắt máy và thanh toán hoàn tất cho phiên #' . $closedId . '.');
            redirect('staff/so_do_may.php?closed_phien=' . $closedId);
        }

        if ($action === 'huy_dat') {
            $datMayService->huy((int) ($_POST['dat_id'] ?? 0), null, (int) $user['id']);
            setFlash('success', 'Đã hủy đơn đặt máy và hoàn cọc cho hội viên.');
            redirect('staff/so_do_may.php');
        }

        if ($action === 'xu_ly_ho_tro') {
            $ycId = (int) ($_POST['yeu_cau_id'] ?? 0);
            $stmtYc = $pdo->prepare(
                "UPDATE yeu_cau_ho_tro
                 SET trang_thai = 'da_xu_ly', nhan_vien_id = ?
                 WHERE id = ? AND trang_thai = 'cho_xu_ly'"
            );
            $stmtYc->execute([(int) $user['id'], $ycId]);
            if ($stmtYc->rowCount() === 0) {
                throw new RuntimeException('Yêu cầu hỗ trợ không tồn tại hoặc đã được xử lý trước đó.');
            }
            setFlash('success', 'Đã đánh dấu xử lý yêu cầu hỗ trợ #' . $ycId . '.');
            redirect('staff/so_do_may.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('staff/so_do_may.php');
    }
}

$closedPhienId = (int) ($_GET['closed_phien'] ?? 0);

$khuVucRows = $pdo->query(
    'SELECT id, ten_khu_vuc, mo_ta, trang_thai FROM khu_vuc WHERE deleted_at IS NULL ORDER BY id ASC'
)->fetchAll();

$mayRows = $pdo->query(
    "SELECT m.*, kv.ten_khu_vuc,
            p.id AS phien_id, p.loai_khach, p.hoi_vien_id, p.loai_phien,
            p.don_gia_snapshot, p.gio_bat_dau, p.last_heartbeat, p.qr_token,
            hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten,
            hv.hang_thanh_vien, hv.so_du_thuc, hv.so_du_km
     FROM may m
     INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
     LEFT JOIN phien_choi p ON p.may_id = m.id AND p.trang_thai = 'dang_choi'
     LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
     WHERE m.deleted_at IS NULL AND kv.deleted_at IS NULL
     ORDER BY kv.id ASC, m.id ASC"
)->fetchAll();

$counts = ['trong' => 0, 'dang_su_dung' => 0, 'bao_tri' => 0];
$machinesByKv = [];
$trongMachines = [];
$comboByKvAndType = [];

foreach ($khuVucRows as $kv) {
    $kvId = (int) $kv['id'];
    $machinesByKv[$kvId] = [
        'info'     => $kv,
        'machines' => [],
    ];
    $comboByKvAndType[$kvId] = [
        'hoi_vien' => $bangGiaService->layDanhSachGoiCombo($kvId, 'hoi_vien'),
        'vang_lai' => $bangGiaService->layDanhSachGoiCombo($kvId, 'vang_lai'),
    ];
}

foreach ($mayRows as $row) {
    $st = (string) $row['trang_thai'];
    if (isset($counts[$st])) {
        $counts[$st]++;
    }

    if ($st === 'trong') {
        $trongMachines[] = [
            'id'          => (int) $row['id'],
            'ten_may'     => (string) $row['ten_may'],
            'ten_khu_vuc' => (string) $row['ten_khu_vuc'],
        ];
    }

    $phienCalc = null;
    if (!empty($row['phien_id'])) {
        $phienCalc = $mayService->tinhTamTinhPhien([
            'id'               => (int) $row['phien_id'],
            'loai_phien'       => (string) $row['loai_phien'],
            'don_gia_snapshot' => (float) $row['don_gia_snapshot'],
            'gio_bat_dau'      => (string) $row['gio_bat_dau'],
        ]);
    }
    $row['_calc'] = $phienCalc;

    $kvId = (int) $row['khu_vuc_id'];
    if (isset($machinesByKv[$kvId])) {
        $machinesByKv[$kvId]['machines'][] = $row;
    }
}

// Yêu cầu hỗ trợ từ máy trạm đang chờ xử lý
$yeuCauHoTroList = $pdo->query(
    "SELECT yc.*, m.ten_may
     FROM yeu_cau_ho_tro yc
     INNER JOIN may m ON m.id = yc.may_id
     WHERE yc.trang_thai = 'cho_xu_ly'
     ORDER BY yc.id ASC"
)->fetchAll();

$hoiVienActiveList = $hoiVienService->danhSach('', 'hoat_dong');
$canhBaoTreo = $mayService->kiemTraPhienTreo();

$pageTitle = 'Sơ đồ máy trạm';
$activeMenu = 'so_do_may';
require ROOT_PATH . '/includes/header.php';
?>

<!-- Thanh thông báo in hóa đơn sau khi tắt máy -->
<?php if ($closedPhienId > 0): ?>
    <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm">
        <div>
            <i class="bi bi-check-circle-fill me-1"></i>
            Phiên chơi <strong>#<?= $closedPhienId ?></strong> đã được đóng và quyết toán xong.
        </div>
        <a href="<?= e(url('staff/in_hoa_don.php?loai=phien&id=' . $closedPhienId)) ?>"
           target="_blank"
           class="btn btn-sm btn-success">
            <i class="bi bi-printer me-1"></i>In hóa đơn phiên #<?= $closedPhienId ?>
        </a>
    </div>
<?php endif; ?>

<!-- Thông báo realtime khi có yêu cầu hỗ trợ mới từ client -->
<div id="liveSupportNotifyBanner" class="alert alert-danger d-none d-flex justify-content-between align-items-center shadow-sm">
    <span><i class="bi bi-bell-fill me-1"></i>Có yêu cầu hỗ trợ / xin chuyển máy mới từ máy trạm!</span>
    <a href="<?= e(url('staff/so_do_may.php')) ?>" class="btn btn-sm btn-danger">Tải lại ngay</a>
</div>

<!-- Danh sách yêu cầu hỗ trợ từ máy trạm -->
<?php if ($yeuCauHoTroList !== []): ?>
    <div class="card border-danger border-2 shadow-sm mb-4">
        <div class="card-header bg-danger-subtle py-2 d-flex justify-content-between align-items-center">
            <span class="fw-bold text-danger-emphasis">
                <i class="bi bi-headset me-1"></i>Yêu cầu hỗ trợ từ máy trạm (<?= count($yeuCauHoTroList) ?>)
            </span>
        </div>
        <div class="list-group list-group-flush">
            <?php foreach ($yeuCauHoTroList as $yc): ?>
                <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="badge bg-dark me-1"><?= e($yc['ten_may']) ?></span>
                        <span class="badge <?= $yc['loai_yeu_cau'] === 'goi_nhan_vien' ? 'text-bg-warning' : 'text-bg-info' ?> me-1">
                            <?= $yc['loai_yeu_cau'] === 'goi_nhan_vien' ? 'Gọi nhân viên' : 'Xin chuyển máy' ?>
                        </span>
                        <span class="fw-medium"><?= e($yc['noi_dung'] ?? '') ?></span>
                        <small class="text-muted ms-1">(<?= e(formatDateTime((string) $yc['created_at'], 'H:i:s')) ?>)</small>
                    </div>
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="xu_ly_ho_tro">
                        <input type="hidden" name="yeu_cau_id" value="<?= (int) $yc['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-success">
                            <i class="bi bi-check-lg me-1"></i>Đã xử lý
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Cảnh báo phiên treo / mất heartbeat -->
<div id="hungSessionAlert" class="<?= empty($canhBaoTreo) ? 'd-none' : '' ?> alert alert-warning shadow-sm">
    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Cảnh báo phiên treo / mất kết nối:</div>
    <ul class="mb-0 ps-3 small" id="hungSessionList">
        <?php foreach ($canhBaoTreo as $warn): ?>
            <li><?= e($warn['message']) ?></li>
        <?php endforeach; ?>
    </ul>
</div>

<!-- Tổng quan trạng thái & thao tác nhanh -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge text-bg-success py-2 px-3">Trống: <span id="cntTrong"><?= $counts['trong'] ?></span></span>
            <span class="badge text-bg-danger py-2 px-3">Đang sử dụng: <span id="cntDangDung"><?= $counts['dang_su_dung'] ?></span></span>
            <span class="badge text-bg-secondary py-2 px-3">Bảo trì: <span id="cntBaoTri"><?= $counts['bao_tri'] ?></span></span>
            <span class="text-muted small ms-2">
                <i class="bi bi-arrow-repeat me-1"></i>Cập nhật lúc: <span id="lastPollTime"><?= e(date('H:i:s')) ?></span>
            </span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('staff/nap_tien.php')) ?>" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-cash-coin me-1"></i>Nạp tiền hội viên
            </a>
            <a href="<?= e(url('staff/hoi_vien.php')) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-people me-1"></i>Hội viên
            </a>
            <a href="<?= e(url('staff/chot_ca.php')) ?>" class="btn btn-sm btn-danger">
                <i class="bi bi-stop-circle me-1"></i>Chốt ca #<?= (int) $ca['id'] ?>
            </a>
        </div>
    </div>
</div>

<?php $donDatList = $datMayService->danhSachCho(); ?>
<?php if ($donDatList !== []): ?>
    <div class="card border-primary shadow-sm mb-4">
        <div class="card-header bg-primary-subtle py-2 fw-bold text-primary-emphasis">
            <i class="bi bi-calendar-check me-1"></i>Máy được đặt trước (<?= count($donDatList) ?>)
        </div>
        <div class="list-group list-group-flush">
            <?php foreach ($donDatList as $don): ?>
                <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="badge bg-dark me-1"><?= e($don['ten_may']) ?></span>
                        <strong><?= e(formatDateTime($don['gio_den'], 'H:i d/m')) ?></strong>
                        &middot; <?= e($don['ho_ten']) ?> (<?= e($don['so_dien_thoai'] ?? '') ?>)
                        &middot; cọc <?= e(formatVND($don['tien_coc'])) ?>
                    </div>
                    <form method="post" class="d-inline" onsubmit="return confirm('Hủy đơn và hoàn cọc?')">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="huy_dat">
                        <input type="hidden" name="dat_id" value="<?= (int) $don['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Hủy, hoàn cọc</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Sơ đồ máy theo từng khu vực -->
<?php foreach ($machinesByKv as $kvId => $group): ?>
    <div class="mb-4">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <h2 class="h6 fw-bold text-uppercase text-dark mb-0">
                <i class="bi bi-grid-1x2-fill text-primary me-2"></i><?= e($group['info']['ten_khu_vuc']) ?>
                <?php if ($group['info']['trang_thai'] === 'ngung'): ?>
                    <span class="badge text-bg-secondary ms-1">Đang ngưng</span>
                <?php endif; ?>
            </h2>
            <small class="text-muted"><?= e($group['info']['mo_ta'] ?? '') ?></small>
        </div>

        <div class="row g-3">
            <?php if ($group['machines'] === []): ?>
                <div class="col-12">
                    <div class="text-muted small fst-italic">Chưa có máy nào trong khu vực này.</div>
                </div>
            <?php endif; ?>

            <?php foreach ($group['machines'] as $may): ?>
                <?php
                $mayId = (int) $may['id'];
                $st = (string) $may['trang_thai'];
                $calc = $may['_calc'];
                $isPlaying = $st === 'dang_su_dung' && !empty($may['phien_id']);
                $isHoiVien = $isPlaying && $may['loai_khach'] === 'hoi_vien';
                $soDuTong = $isHoiVien
                    ? round((float) $may['so_du_thuc'] + (float) $may['so_du_km'], 2)
                    : null;

                $cardBorder = match ($st) {
                    'dang_su_dung' => 'border-danger border-2 bg-danger-subtle',
                    'bao_tri'      => 'border-secondary bg-light opacity-75',
                    default        => 'border-success border-2 bg-white',
                };
                ?>
                <div class="col-12 col-sm-6 col-md-4 col-xl-3">
                    <div class="card h-100 shadow-sm <?= $cardBorder ?>" data-may-card="<?= $mayId ?>">
                        <div class="card-body d-flex flex-column justify-content-between p-3">
                            <div>
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div class="fw-bold fs-5 text-dark">
                                        <i class="bi bi-pc-display me-1"></i><?= e($may['ten_may']) ?>
                                    </div>
                                    <?php if ($st === 'trong'): ?>
                                        <span class="badge text-bg-success">Trống</span>
                                    <?php elseif ($isPlaying): ?>
                                        <span class="badge text-bg-danger">Đang chơi</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Bảo trì</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($isPlaying && $calc): ?>
                                    <div class="small mb-2">
                                        <div class="fw-semibold text-truncate" title="<?= e($isHoiVien ? $may['hv_ho_ten'] : 'Khách vãng lai') ?>">
                                            <i class="bi bi-person-fill me-1"></i>
                                            <?= $isHoiVien ? e($may['hv_ho_ten'] . ' (' . $may['hv_username'] . ')') : 'Khách vãng lai' ?>
                                        </div>
                                        <?php if ($isHoiVien): ?>
                                            <div class="text-muted">
                                                Số dư TK: <strong class="text-dark" data-so-du="<?= $mayId ?>"><?= e(formatVND($soDuTong)) ?></strong>
                                            </div>
                                        <?php endif; ?>
                                        <div class="text-muted">
                                            Mở lúc: <strong><?= e(formatDateTime((string) $may['gio_bat_dau'], 'H:i')) ?></strong>
                                            (<span data-so-phut="<?= $mayId ?>"><?= (int) $calc['so_phut_choi'] ?></span> phút)
                                        </div>
                                        <div class="text-muted">
                                            Hình thức:
                                            <span class="badge bg-white text-dark border">
                                                <?= $may['loai_phien'] === 'goi_combo' ? 'Combo' : 'Theo giờ' ?>
                                                (<?= e(formatVND($may['don_gia_snapshot'])) ?>)
                                            </span>
                                        </div>
                                    </div>

                                    <div class="p-2 rounded bg-white border mb-2">
                                        <div class="d-flex justify-content-between small">
                                            <span>Tiền giờ + DV:</span>
                                            <span>
                                                <span data-tien-gio="<?= $mayId ?>"><?= e(formatVND($calc['tien_gio'])) ?></span>
                                                + <span data-tien-dv="<?= $mayId ?>"><?= e(formatVND($calc['tien_dich_vu'])) ?></span>
                                            </span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-1">
                                            <span class="small fw-semibold">Tạm tính:</span>
                                            <span class="fw-bold text-danger fs-6" data-tam-tinh="<?= $mayId ?>">
                                                <?= e(formatVND($calc['tong_thanh_toan'])) ?>
                                            </span>
                                        </div>
                                    </div>

                                    <div class="mb-2 d-none" data-low-balance-badge="<?= $mayId ?>">
                                        <span class="badge text-bg-warning w-100 py-1">
                                            <i class="bi bi-exclamation-circle me-1"></i>Sắp hết / Đã hết tiền TK
                                        </span>
                                    </div>
                                <?php elseif ($st === 'bao_tri'): ?>
                                    <p class="small text-muted mb-2"><?= e($may['ghi_chu'] ?: 'Máy đang bảo trì kỹ thuật.') ?></p>
                                <?php else: ?>
                                    <p class="small text-muted mb-2">Máy sẵn sàng phục vụ khách.</p>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex gap-1 mt-2">
                                <?php if ($st === 'trong'): ?>
                                    <button type="button"
                                            class="btn btn-success btn-sm w-100 btn-open-mo-may"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalMoMay"
                                            data-may-id="<?= $mayId ?>"
                                            data-ten-may="<?= e($may['ten_may']) ?>"
                                            data-kv-id="<?= $kvId ?>"
                                            data-kv-ten="<?= e($may['ten_khu_vuc']) ?>"
                                            <?= $group['info']['trang_thai'] === 'ngung' ? 'disabled' : '' ?>>
                                        <i class="bi bi-play-fill me-1"></i>Mở máy
                                    </button>
                                <?php elseif ($isPlaying && $calc): ?>
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm flex-fill px-1 text-nowrap btn-open-chuyen-may"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalChuyenMay"
                                            data-phien-id="<?= (int) $may['phien_id'] ?>"
                                            data-may-id="<?= $mayId ?>"
                                            data-ten-may="<?= e($may['ten_may']) ?>">
                                        <i class="bi bi-arrow-left-right me-1"></i>Chuyển
                                    </button>
                                    <button type="button"
                                            class="btn btn-danger btn-sm flex-fill px-1 text-nowrap btn-open-tat-may"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalTatMay"
                                            data-phien-id="<?= (int) $may['phien_id'] ?>"
                                            data-may-id="<?= $mayId ?>"
                                            data-ten-may="<?= e($may['ten_may']) ?>"
                                            data-loai-khach="<?= e($may['loai_khach']) ?>"
                                            data-ten-khach="<?= e($isHoiVien ? $may['hv_ho_ten'] . ' (' . $may['hv_username'] . ')' : 'Khách vãng lai') ?>"
                                            data-so-du="<?= e((string) ($soDuTong ?? 0)) ?>"
                                            data-tien-gio="<?= e((string) $calc['tien_gio']) ?>"
                                            data-tien-dv="<?= e((string) $calc['tien_dich_vu']) ?>"
                                            data-tong-tt="<?= e((string) $calc['tong_thanh_toan']) ?>">
                                        <i class="bi bi-power me-1"></i>Tắt &amp; TT
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-outline-secondary btn-sm w-100" disabled>Bảo trì</button>
                                <?php endif; ?>
                                <?php if ($isPlaying && !empty($may['qr_token'])): ?>
                                    <button type="button"
                                            class="btn btn-outline-dark btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalQrMay"
                                            data-ten="<?= e($may['ten_may']) ?>"
                                            data-link="<?= e(fullUrl('client/index.php?ma=' . $may['qr_token'])) ?>"
                                            title="Mã QR cho khách">
                                        <i class="bi bi-qr-code"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modal Mở Máy -->
<div class="modal fade" id="modalMoMay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="mo_may">
            <input type="hidden" name="may_id" id="mo_may_id">
            <div class="modal-header">
                <h5 class="modal-title">Mở máy <span id="mo_ten_may" class="text-primary"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 small text-muted">
                    Khu vực: <strong id="mo_ten_kv"></strong>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-medium">Loại khách</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="loai_khach" id="lk_vang_lai" value="vang_lai" checked>
                        <label class="btn btn-outline-primary" for="lk_vang_lai">Khách vãng lai</label>
                        <input type="radio" class="btn-check" name="loai_khach" id="lk_hoi_vien" value="hoi_vien">
                        <label class="btn btn-outline-primary" for="lk_hoi_vien">Hội viên</label>
                    </div>
                </div>

                <div class="mb-3 d-none" id="wrap_chon_hoi_vien">
                    <label class="form-label fw-medium">Tìm &amp; chọn hội viên <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm mb-2" id="search_hv_modal" placeholder="Gõ tên, username hoặc SĐT để lọc...">
                    <select name="hoi_vien_id" id="select_hoi_vien" class="form-select" size="4">
                        <?php foreach ($hoiVienActiveList as $hv): ?>
                            <?php $tongHv = (float) $hv['so_du_thuc'] + (float) $hv['so_du_km']; ?>
                            <option value="<?= (int) $hv['id'] ?>"
                                    data-search="<?= e(mb_strtolower($hv['ten_dang_nhap'] . ' ' . $hv['ho_ten'] . ' ' . ($hv['so_dien_thoai'] ?? ''))) ?>">
                                <?= e($hv['ho_ten']) ?> (<?= e($hv['ten_dang_nhap']) ?>) - Tổng dư: <?= e(formatVND($tongHv)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-medium">Hình thức tính giờ</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="loai_phien" id="lp_theo_gio" value="theo_gio" checked>
                        <label class="btn btn-outline-secondary" for="lp_theo_gio">Theo giờ</label>
                        <input type="radio" class="btn-check" name="loai_phien" id="lp_goi_combo" value="goi_combo">
                        <label class="btn btn-outline-secondary" for="lp_goi_combo">Gói combo</label>
                    </div>
                </div>

                <div class="mb-0 d-none" id="wrap_chon_combo">
                    <label class="form-label fw-medium">Chọn gói combo</label>
                    <select name="combo_id" id="select_combo" class="form-select"></select>
                    <div class="form-text text-warning d-none" id="no_combo_note">
                        Không có gói combo nào đang áp dụng cho khu vực &amp; khung giờ này.
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-play-fill me-1"></i>Xác nhận mở máy</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Chuyển Máy -->
<div class="modal fade" id="modalChuyenMay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="chuyen_may">
            <input type="hidden" name="phien_id" id="chuyen_phien_id">
            <div class="modal-header">
                <h5 class="modal-title">Chuyển máy từ <span id="chuyen_ten_may_cu" class="text-primary"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-medium">Chọn máy trống đích <span class="text-danger">*</span></label>
                <select name="may_moi_id" class="form-select" required>
                    <?php if ($trongMachines === []): ?>
                        <option value="">-- Không còn máy trống --</option>
                    <?php else: ?>
                        <?php foreach ($trongMachines as $tm): ?>
                            <option value="<?= (int) $tm['id'] ?>"><?= e($tm['ten_may']) ?> (<?= e($tm['ten_khu_vuc']) ?>)</option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary" <?= $trongMachines === [] ? 'disabled' : '' ?>>Xác nhận chuyển máy</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tắt Máy & Thanh Toán -->
<div class="modal fade" id="modalTatMay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="tat_may">
            <input type="hidden" name="phien_id" id="tat_phien_id">
            <div class="modal-header">
                <h5 class="modal-title">Tắt máy &amp; Thanh toán <span id="tat_ten_may" class="text-danger"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="p-3 bg-light rounded-2 mb-3 small">
                    <div><strong>Khách hàng:</strong> <span id="tat_ten_khach"></span></div>
                    <div id="tat_so_du_wrap"><strong>Số dư tài khoản:</strong> <span id="tat_so_du"></span></div>
                </div>

                <table class="table table-sm table-bordered mb-3">
                    <tr>
                        <td>Tiền giờ tạm tính</td>
                        <td class="text-end fw-semibold" id="tat_tien_gio">0 đ</td>
                    </tr>
                    <tr>
                        <td>Tiền dịch vụ (đồ ăn / nước)</td>
                        <td class="text-end fw-semibold" id="tat_tien_dv">0 đ</td>
                    </tr>
                    <tr class="table-danger">
                        <td class="fw-bold">Tổng thanh toán</td>
                        <td class="text-end fw-bold fs-5 text-danger" id="tat_tong_tt">0 đ</td>
                    </tr>
                </table>

                <div class="alert alert-info py-2 small d-none" id="tat_hv_du_tien_note">
                    <i class="bi bi-wallet2 me-1"></i>Tài khoản hội viên đủ số dư, hệ thống sẽ tự động trừ vào tài khoản.
                </div>

                <div class="alert alert-warning py-2 small d-none" id="tat_hv_thieu_tien_note">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Tài khoản hội viên không đủ! Phần còn thiếu cần thu thêm: <strong id="tat_so_tien_thieu">0 đ</strong>.
                </div>

                <div class="mb-0" id="tat_hinh_thuc_wrap">
                    <label class="form-label fw-medium">Hình thức thu tiền</label>
                    <select name="hinh_thuc_thu" class="form-select">
                        <option value="tien_mat">Tiền mặt</option>
                        <option value="chuyen_khoan">Chuyển khoản</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-power me-1"></i>Xác nhận tắt máy &amp; Thu tiền</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Mã QR cho khách -->
<div class="modal fade" id="modalQrMay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Mã QR <span id="qr_ten_may" class="text-primary"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body text-center">
                <div id="qr_box" class="d-inline-block p-2 bg-white border rounded"></div>
                <div class="small text-muted mt-2">Quét để xem giờ chơi và gọi món</div>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-outline-primary btn-sm" id="qr_copy">
                    <i class="bi bi-clipboard me-1"></i>Sao chép link
                </button>
            </div>
        </div>
    </div>
</div>

<?php
$comboJson = json_encode($comboByKvAndType, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$apiStatusUrl = json_encode(url('api/trang_thai_may.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$initialSupportIds = json_encode(array_map(static fn($r) => (int) $r['id'], $yeuCauHoTroList));

$extraScripts = <<<HTML
<script>
(function () {
    const comboData = {$comboJson};
    const apiUrl = {$apiStatusUrl};
    const initialSupportIds = {$initialSupportIds};
    let currentKvId = 0;

    function formatVnd(n) {
        return new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';
    }

    function refreshComboOptions() {
        const loaiKhach = document.getElementById('lk_hoi_vien').checked ? 'hoi_vien' : 'vang_lai';
        const isCombo = document.getElementById('lp_goi_combo').checked;
        const wrap = document.getElementById('wrap_chon_combo');
        const select = document.getElementById('select_combo');
        const note = document.getElementById('no_combo_note');

        wrap.classList.toggle('d-none', !isCombo);
        select.innerHTML = '';

        const list = (comboData[currentKvId] && comboData[currentKvId][loaiKhach]) ? comboData[currentKvId][loaiKhach] : [];
        if (list.length === 0) {
            note.classList.remove('d-none');
            select.required = false;
        } else {
            note.classList.add('d-none');
            select.required = isCombo;
            list.forEach(function (c) {
                const opt = document.createElement('option');
                opt.value = c.id;
                opt.textContent = c.ten_bang_gia + ' - ' + formatVnd(c.don_gia) + ' (' + c.thoi_luong_goi_phut + ' phút)';
                select.appendChild(opt);
            });
        }
    }

    function toggleCustomerType() {
        const isHv = document.getElementById('lk_hoi_vien').checked;
        document.getElementById('wrap_chon_hoi_vien').classList.toggle('d-none', !isHv);
        document.getElementById('select_hoi_vien').required = isHv;
        refreshComboOptions();
    }

    document.getElementById('lk_vang_lai')?.addEventListener('change', toggleCustomerType);
    document.getElementById('lk_hoi_vien')?.addEventListener('change', toggleCustomerType);
    document.getElementById('lp_theo_gio')?.addEventListener('change', refreshComboOptions);
    document.getElementById('lp_goi_combo')?.addEventListener('change', refreshComboOptions);

    document.getElementById('search_hv_modal')?.addEventListener('input', function () {
        const q = (this.value || '').trim().toLowerCase();
        const select = document.getElementById('select_hoi_vien');
        Array.from(select.options).forEach(function (opt) {
            const hay = opt.dataset.search || '';
            opt.hidden = q !== '' && !hay.includes(q);
        });
    });

    document.querySelectorAll('.btn-open-mo-may').forEach(function (btn) {
        btn.addEventListener('click', function () {
            currentKvId = parseInt(this.dataset.kvId || '0', 10);
            document.getElementById('mo_may_id').value = this.dataset.mayId || '';
            document.getElementById('mo_ten_may').textContent = this.dataset.tenMay || '';
            document.getElementById('mo_ten_kv').textContent = this.dataset.kvTen || '';
            document.getElementById('lk_vang_lai').checked = true;
            document.getElementById('lp_theo_gio').checked = true;
            toggleCustomerType();
        });
    });

    document.querySelectorAll('.btn-open-chuyen-may').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('chuyen_phien_id').value = this.dataset.phienId || '';
            document.getElementById('chuyen_ten_may_cu').textContent = this.dataset.tenMay || '';
        });
    });

    function fillTatMayModal(data) {
        document.getElementById('tat_phien_id').value = data.phienId;
        document.getElementById('tat_ten_may').textContent = data.tenMay;
        document.getElementById('tat_ten_khach').textContent = data.tenKhach;
        document.getElementById('tat_tien_gio').textContent = formatVnd(data.tienGio);
        document.getElementById('tat_tien_dv').textContent = formatVnd(data.tienDv);
        document.getElementById('tat_tong_tt').textContent = formatVnd(data.tongTt);

        const soDuWrap = document.getElementById('tat_so_du_wrap');
        const duNote = document.getElementById('tat_hv_du_tien_note');
        const thieuNote = document.getElementById('tat_hv_thieu_tien_note');
        const hinhThucWrap = document.getElementById('tat_hinh_thuc_wrap');

        if (data.loaiKhach === 'hoi_vien') {
            soDuWrap.classList.remove('d-none');
            document.getElementById('tat_so_du').textContent = formatVnd(data.soDu);
            if (data.soDu >= data.tongTt) {
                duNote.classList.remove('d-none');
                thieuNote.classList.add('d-none');
                hinhThucWrap.classList.add('d-none');
            } else {
                duNote.classList.add('d-none');
                thieuNote.classList.remove('d-none');
                document.getElementById('tat_so_tien_thieu').textContent = formatVnd(data.tongTt - data.soDu);
                hinhThucWrap.classList.remove('d-none');
            }
        } else {
            soDuWrap.classList.add('d-none');
            duNote.classList.add('d-none');
            thieuNote.classList.add('d-none');
            hinhThucWrap.classList.remove('d-none');
        }
    }

    document.querySelectorAll('.btn-open-tat-may').forEach(function (btn) {
        btn.addEventListener('click', function () {
            fillTatMayModal({
                phienId: this.dataset.phienId || '',
                tenMay: this.dataset.tenMay || '',
                loaiKhach: this.dataset.loaiKhach || 'vang_lai',
                tenKhach: this.dataset.tenKhach || '',
                soDu: parseFloat(this.dataset.soDu || '0'),
                tienGio: parseFloat(this.dataset.tienGio || '0'),
                tienDv: parseFloat(this.dataset.tienDv || '0'),
                tongTt: parseFloat(this.dataset.tongTt || '0')
            });
        });
    });

    // Nhận thông báo realtime khi có yêu cầu hỗ trợ mới từ api/kiem_tra_order.php
    window.onPendingOrdersUpdated = function (data) {
        const reqs = data.yeu_cau_ho_tro || [];
        const hasNewReq = reqs.some(r => !initialSupportIds.includes(parseInt(r.id, 10)));
        const banner = document.getElementById('liveSupportNotifyBanner');
        if (banner && hasNewReq) {
            banner.classList.remove('d-none');
        }
    };

    // Polling mỗi 5 giây cập nhật tiền tạm tính và cảnh báo
    async function pollStatus() {
        try {
            const resp = await fetch(apiUrl, { headers: { 'Accept': 'application/json' } });
            if (!resp.ok) return;
            const json = await resp.json();
            if (!json.ok || !json.data) return;

            const machines = json.data.machines || [];
            let cTrong = 0, cDang = 0, cBaoTri = 0;

            machines.forEach(function (m) {
                if (m.trang_thai === 'trong') cTrong++;
                else if (m.trang_thai === 'dang_su_dung') cDang++;
                else cBaoTri++;

                if (m.phien) {
                    const p = m.phien;
                    const elPhut = document.querySelector('[data-so-phut="' + m.id + '"]');
                    const elGio = document.querySelector('[data-tien-gio="' + m.id + '"]');
                    const elDv = document.querySelector('[data-tien-dv="' + m.id + '"]');
                    const elTong = document.querySelector('[data-tam-tinh="' + m.id + '"]');
                    const elBadge = document.querySelector('[data-low-balance-badge="' + m.id + '"]');
                    const btnTat = document.querySelector('.btn-open-tat-may[data-may-id="' + m.id + '"]');

                    if (elPhut) elPhut.textContent = p.so_phut;
                    if (elGio) elGio.textContent = formatVnd(p.tien_gio);
                    if (elDv) elDv.textContent = formatVnd(p.tien_dich_vu);
                    if (elTong) elTong.textContent = formatVnd(p.tien_tam_tinh);
                    if (elBadge) {
                        elBadge.classList.toggle('d-none', !(p.sap_het_tien || p.het_tien));
                    }
                    if (btnTat) {
                        btnTat.dataset.tienGio = p.tien_gio;
                        btnTat.dataset.tienDv = p.tien_dich_vu;
                        btnTat.dataset.tongTt = p.tien_tam_tinh;
                        if (p.so_du_tong !== null) btnTat.dataset.soDu = p.so_du_tong;
                    }
                }
            });

            document.getElementById('cntTrong').textContent = cTrong;
            document.getElementById('cntDangDung').textContent = cDang;
            document.getElementById('cntBaoTri').textContent = cBaoTri;
            document.getElementById('lastPollTime').textContent = (json.data.server_time || '').split(' ')[0] || '';

            const warns = json.data.canh_bao_treo || [];
            const alertEl = document.getElementById('hungSessionAlert');
            const listEl = document.getElementById('hungSessionList');
            if (alertEl && listEl) {
                alertEl.classList.toggle('d-none', warns.length === 0);
                listEl.innerHTML = '';
                warns.forEach(function (w) {
                    const li = document.createElement('li');
                    li.textContent = w.message;
                    listEl.appendChild(li);
                });
            }
        } catch (err) {}
    }

    setInterval(pollStatus, 5000);
})();
</script>
HTML;
$extraScripts .= <<<'HTML'
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
(function () {
    const modal = document.getElementById('modalQrMay');
    const box = document.getElementById('qr_box');
    const copyBtn = document.getElementById('qr_copy');
    let link = '';

    modal.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        link = btn.dataset.link;
        document.getElementById('qr_ten_may').textContent = btn.dataset.ten;
        copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i>Sao chép link';
        box.innerHTML = '';
        if (typeof QRCode === 'undefined') {
            box.textContent = 'Không tải được thư viện QR.';
            return;
        }
        new QRCode(box, { text: link, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
    });

    copyBtn.addEventListener('click', function () {
        if (!navigator.clipboard) {
            prompt('Link máy trạm:', link);
            return;
        }
        navigator.clipboard.writeText(link).then(function () {
            copyBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Đã sao chép';
        });
    });
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>