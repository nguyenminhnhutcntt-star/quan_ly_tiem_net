<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$ca = requireOpenShift($pdo, (int) $user['id']);
$hoiVienService = new HoiVienService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $ycId = (int) ($_POST['yeu_cau_id'] ?? 0);

    try {
        if ($action === 'duyet') {
            $gdId = $hoiVienService->duyetYeuCauNapQr($ycId, (int) $user['id'], (int) $ca['id']);
            setFlash('success', 'Đã duyệt yêu cầu nạp QR #' . $ycId . ' và cộng tiền thành công (GD #' . $gdId . ').');
            redirect('staff/duyet_nap_qr.php?approved_gd=' . $gdId);
        }

        if ($action === 'tu_choi') {
            $lyDo = (string) ($_POST['ly_do_tu_choi'] ?? '');
            $hoiVienService->tuChoiYeuCauNapQr($ycId, (int) $user['id'], (int) $ca['id'], $lyDo);
            setFlash('warning', 'Đã từ chối yêu cầu nạp QR #' . $ycId . '.');
            redirect('staff/duyet_nap_qr.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('staff/duyet_nap_qr.php');
    }
}

$approvedGdId = (int) ($_GET['approved_gd'] ?? 0);

$pendingList = $pdo->query(
    "SELECT yc.*, hv.ten_dang_nhap, hv.ho_ten, hv.so_dien_thoai
     FROM yeu_cau_nap_qr yc
     INNER JOIN hoi_vien hv ON hv.id = yc.hoi_vien_id
     WHERE yc.trang_thai = 'cho_duyet'
     ORDER BY yc.id ASC"
)->fetchAll();

$historyList = $pdo->query(
    "SELECT yc.*, hv.ten_dang_nhap, hv.ho_ten, nv.ho_ten AS nv_duyet_ten
     FROM yeu_cau_nap_qr yc
     INNER JOIN hoi_vien hv ON hv.id = yc.hoi_vien_id
     LEFT JOIN nhan_vien nv ON nv.id = yc.nhan_vien_duyet_id
     WHERE yc.trang_thai IN ('da_duyet', 'tu_choi')
     ORDER BY yc.id DESC
     LIMIT 30"
)->fetchAll();

$pageTitle = 'Duyệt nạp tiền VietQR';
$activeMenu = 'duyet_nap_qr';
require ROOT_PATH . '/includes/header.php';
?>

<?php if ($approvedGdId > 0): ?>
    <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm">
        <div>
            <i class="bi bi-check-circle-fill me-1"></i>
            Giao dịch nạp chuyển khoản <strong>#<?= $approvedGdId ?></strong> đã được ghi nhận vào ca làm việc.
        </div>
        <a href="<?= e(url('staff/in_hoa_don.php?loai=nap_tien&id=' . $approvedGdId)) ?>"
           target="_blank"
           class="btn btn-sm btn-success">
            <i class="bi bi-printer me-1"></i>In phiếu nạp tiền #<?= $approvedGdId ?>
        </a>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Duyệt yêu cầu nạp tiền VietQR từ Hội viên</h2>
        <small class="text-muted">Kiểm tra kỹ tài khoản ngân hàng đã nhận đủ tiền trước khi bấm Duyệt cộng số dư</small>
    </div>
    <a href="<?= e(url('staff/nap_tien.php')) ?>" class="btn btn-sm btn-outline-primary">
        <i class="bi bi-cash-coin me-1"></i>Nạp tiền trực tiếp tại quầy
    </a>
</div>

<!-- Danh sách chờ duyệt -->
<div class="card border-warning border-2 shadow-sm mb-4">
    <div class="card-header bg-warning-subtle py-3">
        <h3 class="h6 mb-0 fw-bold text-dark">
            <i class="bi bi-hourglass-split me-1"></i>Yêu cầu chờ duyệt (<?= count($pendingList) ?>)
        </h3>
    </div>
    <div class="card-body p-0">
        <?php if ($pendingList === []): ?>
            <div class="text-center text-muted py-4">Hiện không có yêu cầu nạp QR nào đang chờ duyệt.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã YC</th>
                            <th>Hội viên</th>
                            <th class="text-end">Số tiền &amp; KM dự kiến</th>
                            <th>Biên lai chuyển khoản</th>
                            <th>Ghi chú</th>
                            <th class="text-end" style="width: 240px;">Xử lý</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingList as $yc): ?>
                            <?php
                            $ycId = (int) $yc['id'];
                            $kmMatch = $hoiVienService->tinhKhuyenMaiTotNhat((float) $yc['so_tien']);
                            $imgUrl = url((string) $yc['anh_bien_lai']);
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-bold">#<?= $ycId ?></div>
                                    <small class="text-muted"><?= e(formatDateTime((string) $yc['created_at'], 'H:i d/m')) ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($yc['ho_ten']) ?></div>
                                    <small class="text-muted"><?= e($yc['ten_dang_nhap']) ?> &bull; <?= e($yc['so_dien_thoai'] ?? '') ?></small>
                                </td>
                                <td class="text-end">
                                    <div class="fw-bold text-primary fs-6"><?= e(formatVND($yc['so_tien'])) ?></div>
                                    <?php if ($kmMatch): ?>
                                        <small class="text-success fw-semibold">+ KM <?= e(formatVND($kmMatch['tien_km'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-dark btn-zoom-receipt"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalReceiptZoom"
                                            data-img="<?= e($imgUrl) ?>"
                                            data-title="Biên lai yêu cầu #<?= $ycId ?> - <?= e($yc['ho_ten']) ?>">
                                        <img src="<?= e($imgUrl) ?>" alt="Biên lai #<?= $ycId ?>" class="rounded me-1 object-fit-cover" style="width: 36px; height: 36px;">
                                        Xem ảnh
                                    </button>
                                </td>
                                <td class="small text-muted"><?= e($yc['ghi_chu'] ?? '') ?></td>
                                <td class="text-end">
                                    <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận ĐÃ NHẬN ĐỦ <?= e(formatVND($yc['so_tien'])) ?> chuyển khoản và cộng tiền cho hội viên?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="duyet">
                                        <input type="hidden" name="yeu_cau_id" value="<?= $ycId ?>">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="bi bi-check-lg me-1"></i>Duyệt
                                        </button>
                                    </form>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger btn-reject-qr"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalRejectQr"
                                            data-id="<?= $ycId ?>"
                                            data-info="#<?= $ycId ?> (<?= e($yc['ho_ten']) ?> - <?= e(formatVND($yc['so_tien'])) ?>)">
                                        <i class="bi bi-x-lg me-1"></i>Từ chối
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Lịch sử duyệt QR -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h3 class="h6 mb-0 fw-semibold"><i class="bi bi-clock-history me-2 text-primary"></i>Lịch sử xử lý gần đây</h3>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Mã YC</th>
                    <th>Thời gian gửi</th>
                    <th>Hội viên</th>
                    <th class="text-end">Số tiền</th>
                    <th>Biên lai</th>
                    <th class="text-center">Trạng thái</th>
                    <th>Người xử lý &amp; Ghi chú</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($historyList === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Chưa có lịch sử duyệt nạp QR.</td></tr>
                <?php else: ?>
                    <?php foreach ($historyList as $yc): ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $yc['id'] ?></td>
                            <td><?= e(formatDateTime((string) $yc['created_at'], 'H:i d/m/Y')) ?></td>
                            <td><?= e($yc['ho_ten']) ?> (<?= e($yc['ten_dang_nhap']) ?>)</td>
                            <td class="text-end fw-bold"><?= e(formatVND($yc['so_tien'])) ?></td>
                            <td>
                                <button type="button"
                                        class="btn btn-xs btn-outline-secondary py-0 px-2 btn-zoom-receipt"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalReceiptZoom"
                                        data-img="<?= e(url((string) $yc['anh_bien_lai'])) ?>"
                                        data-title="Biên lai #<?= (int) $yc['id'] ?>">
                                    Xem ảnh
                                </button>
                            </td>
                            <td class="text-center">
                                <?php if ($yc['trang_thai'] === 'da_duyet'): ?>
                                    <span class="badge text-bg-success">Đã duyệt</span>
                                <?php else: ?>
                                    <span class="badge text-bg-danger">Từ chối</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($yc['nv_duyet_ten'] ?? '') ?></div>
                                <?php if ($yc['trang_thai'] === 'da_duyet' && !empty($yc['giao_dich_id'])): ?>
                                    <a href="<?= e(url('staff/in_hoa_don.php?loai=nap_tien&id=' . (int) $yc['giao_dich_id'])) ?>" target="_blank" class="text-decoration-none">
                                        GD #<?= (int) $yc['giao_dich_id'] ?> (In phiếu)
                                    </a>
                                <?php elseif (!empty($yc['ly_do_tu_choi'])): ?>
                                    <span class="text-danger">Lý do: <?= e($yc['ly_do_tu_choi']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Phóng to ảnh biên lai -->
<div class="modal fade" id="modalReceiptZoom" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="receiptZoomTitle">Ảnh biên lai</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body text-center bg-dark">
                <img src="" id="receiptZoomImg" alt="Biên lai" class="img-fluid rounded" style="max-height: 75vh;">
            </div>
        </div>
    </div>
</div>

<!-- Modal Từ chối nạp QR -->
<div class="modal fade" id="modalRejectQr" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="tu_choi">
            <input type="hidden" name="yeu_cau_id" id="reject_yc_id">
            <div class="modal-header">
                <h5 class="modal-title text-danger">Từ chối yêu cầu <span id="reject_yc_info"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-medium">Lý do từ chối <span class="text-danger">*</span></label>
                <input type="text" name="ly_do_tu_choi" class="form-control" maxlength="255" placeholder="VD: Chưa nhận được tiền, ảnh biên lai mờ/sai số tiền..." required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-danger">Xác nhận từ chối</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.btn-zoom-receipt').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('receiptZoomTitle').textContent = this.dataset.title || 'Ảnh biên lai';
        document.getElementById('receiptZoomImg').src = this.dataset.img || '';
    });
});
document.querySelectorAll('.btn-reject-qr').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('reject_yc_id').value = this.dataset.id || '';
        document.getElementById('reject_yc_info').textContent = this.dataset.info || '';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>