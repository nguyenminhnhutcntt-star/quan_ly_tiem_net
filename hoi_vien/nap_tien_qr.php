<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$hvId = (int) $hv['id'];
$hoiVienService = new HoiVienService($pdo);

$settings = getAllSettings($pdo);
$bankMa = trim((string) ($settings['ngan_hang_ma'] ?? ''));
$bankStk = trim((string) ($settings['ngan_hang_stk'] ?? ''));
$bankChuTk = trim((string) ($settings['ngan_hang_chu_tk'] ?? ''));
$bankConfigured = ($bankMa !== '' && $bankStk !== '');

$uploadReceipt = static function (?array $file): string {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new InvalidArgumentException('Vui lòng chọn ảnh biên lai chuyển khoản.');
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Tải ảnh biên lai thất bại.');
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_UPLOAD_SIZE) {
        throw new InvalidArgumentException('Ảnh biên lai phải nhỏ hơn 2MB.');
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new InvalidArgumentException('Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WEBP.');
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Tệp tải lên không hợp lệ.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeMap[$mime])) {
        throw new InvalidArgumentException('File tải lên không phải ảnh hợp lệ.');
    }

    $dir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'receipts';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        throw new RuntimeException('Không thể tạo thư mục lưu biên lai.');
    }

    $name = 'qr_' . bin2hex(random_bytes(16)) . '.' . $mimeMap[$mime];
    if (!move_uploaded_file($tmpPath, $dir . DIRECTORY_SEPARATOR . $name)) {
        throw new RuntimeException('Không thể lưu ảnh biên lai lên máy chủ.');
    }

    return 'uploads/receipts/' . $name;
};

if (isPost()) {
    requireCsrf();

    try {
        if (!$bankConfigured) {
            throw new RuntimeException('Quán chưa cấu hình tài khoản ngân hàng nhận chuyển khoản.');
        }

        $soTienRaw = str_replace([',', '.', ' '], '', trim((string) ($_POST['so_tien'] ?? '')));
        $ghiChu = trim((string) ($_POST['ghi_chu'] ?? ''));

        if ($soTienRaw === '' || !ctype_digit($soTienRaw)) {
            throw new InvalidArgumentException('Số tiền nạp không hợp lệ.');
        }
        $soTien = (float) $soTienRaw;
        if ($soTien < 10000 || $soTien > 50000000) {
            throw new InvalidArgumentException('Số tiền nạp QR từ 10.000 đ đến 50.000.000 đ.');
        }

        // Chống gửi spam quá nhiều yêu cầu chờ duyệt
        $stmtCnt = $pdo->prepare(
            "SELECT COUNT(*) FROM yeu_cau_nap_qr WHERE hoi_vien_id = ? AND trang_thai = 'cho_duyet'"
        );
        $stmtCnt->execute([$hvId]);
        if ((int) $stmtCnt->fetchColumn() >= 3) {
            throw new RuntimeException('Bạn đang có 3 yêu cầu chờ duyệt. Vui lòng đợi thu ngân xử lý trước khi gửi thêm.');
        }

        $receiptPath = $uploadReceipt($_FILES['anh_bien_lai'] ?? null);

        $pdo->prepare(
            "INSERT INTO yeu_cau_nap_qr (hoi_vien_id, so_tien, anh_bien_lai, ghi_chu, trang_thai)
             VALUES (?, ?, ?, ?, 'cho_duyet')"
        )->execute([
            $hvId,
            $soTien,
            $receiptPath,
            $ghiChu !== '' ? mb_substr($ghiChu, 0, 255) : null,
        ]);

        setFlash('success', 'Đã gửi yêu cầu nạp ' . formatVND($soTien) . '! Thu ngân sẽ kiểm tra biên lai và cộng tiền ngay.');
        redirect('hoi_vien/nap_tien_qr.php');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('hoi_vien/nap_tien_qr.php');
    }
}

$promos = $hoiVienService->layKhuyenMaiDangHieuLuc();

$stmtHistory = $pdo->prepare(
    'SELECT * FROM yeu_cau_nap_qr WHERE hoi_vien_id = ? ORDER BY id DESC LIMIT 20'
);
$stmtHistory->execute([$hvId]);
$myRequests = $stmtHistory->fetchAll();

$noiDungCk = 'NAP ' . preg_replace('/[^A-Z0-9]/', '', strtoupper($hv['ten_dang_nhap']));

$pageTitle = 'Nạp tiền qua VietQR';
$activeHvMenu = 'nap_tien_qr';
require __DIR__ . '/_header.php';
?>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h1 class="h6 mb-0 fw-bold"><i class="bi bi-qr-code me-2 text-primary"></i>Bước 1: Quét mã chuyển khoản</h1>
            </div>
            <div class="card-body text-center">
                <?php if (!$bankConfigured): ?>
                    <div class="alert alert-warning mb-0">
                        Quán chưa cấu hình tài khoản ngân hàng VietQR. Vui lòng nạp trực tiếp tại quầy thu ngân.
                    </div>
                <?php else: ?>
                    <div class="mb-2">
                        <img id="vietQrImg"
                             src="<?= e('https://img.vietqr.io/image/' . rawurlencode($bankMa) . '-' . rawurlencode($bankStk) . '-compact2.png?amount=50000&addInfo=' . rawurlencode($noiDungCk) . '&accountName=' . rawurlencode($bankChuTk)) ?>"
                             alt="Mã VietQR"
                             class="img-fluid rounded border bg-white p-2"
                             style="max-width: 270px;">
                    </div>
                    <div class="small text-start bg-light rounded p-3 border">
                        <div><strong>Ngân hàng:</strong> <?= e($bankMa) ?></div>
                        <div><strong>Số tài khoản:</strong> <code class="fs-6"><?= e($bankStk) ?></code></div>
                        <?php if ($bankChuTk !== ''): ?>
                            <div><strong>Chủ tài khoản:</strong> <?= e($bankChuTk) ?></div>
                        <?php endif; ?>
                        <div><strong>Nội dung CK:</strong> <code class="fs-6 text-primary"><?= e($noiDungCk) ?></code></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-bold"><i class="bi bi-upload me-2 text-success"></i>Bước 2: Nhập số tiền &amp; Gửi ảnh biên lai</h2>
            </div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                    <?= csrfField() ?>

                    <div class="mb-3">
                        <label class="form-label fw-medium">Số tiền đã chuyển (VNĐ) <span class="text-danger">*</span></label>
                        <input type="number" name="so_tien" id="qrAmountInput" class="form-control form-control-lg fw-bold text-primary"
                               min="10000" max="50000000" step="1000" value="50000" required>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <?php foreach ([20000, 50000, 100000, 200000, 500000] as $preset): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-preset-qr" data-amount="<?= $preset ?>">
                                    <?= e(formatVND($preset)) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="small text-success fw-semibold mt-2" id="qrPromoPreview"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium">Ảnh chụp biên lai chuyển khoản (JPG/PNG/WEBP, &le; 2MB) <span class="text-danger">*</span></label>
                        <input type="file" name="anh_bien_lai" class="form-control" accept=".jpg,.jpeg,.png,.webp" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-medium">Ghi chú thêm (tùy chọn)</label>
                        <input type="text" name="ghi_chu" class="form-control" maxlength="255" placeholder="VD: Đã chuyển từ MB Bank...">
                    </div>

                    <button type="submit" class="btn btn-success btn-lg w-100 fw-semibold" <?= !$bankConfigured ? 'disabled' : '' ?>>
                        <i class="bi bi-send-check me-1"></i>Gửi yêu cầu xác nhận nạp tiền
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Lịch sử yêu cầu nạp QR của tôi -->
<div class="card border-0 shadow-sm mt-4">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold">Yêu cầu nạp QR bạn đã gửi</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Mã YC</th>
                    <th>Thời gian</th>
                    <th class="text-end">Số tiền</th>
                    <th>Biên lai</th>
                    <th class="text-center">Trạng thái</th>
                    <th>Phản hồi của thu ngân</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($myRequests === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">Bạn chưa gửi yêu cầu nạp QR nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($myRequests as $r): ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $r['id'] ?></td>
                            <td><?= e(formatDateTime((string) $r['created_at'], 'H:i d/m/Y')) ?></td>
                            <td class="text-end fw-bold"><?= e(formatVND($r['so_tien'])) ?></td>
                            <td>
                                <a href="<?= e(url((string) $r['anh_bien_lai'])) ?>" target="_blank" class="text-decoration-none">Xem ảnh</a>
                            </td>
                            <td class="text-center">
                                <?php if ($r['trang_thai'] === 'da_duyet'): ?>
                                    <span class="badge text-bg-success">Đã duyệt</span>
                                <?php elseif ($r['trang_thai'] === 'tu_choi'): ?>
                                    <span class="badge text-bg-danger">Từ chối</span>
                                <?php else: ?>
                                    <span class="badge text-bg-warning">Chờ duyệt</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($r['trang_thai'] === 'tu_choi' && !empty($r['ly_do_tu_choi'])): ?>
                                    <span class="text-danger"><?= e($r['ly_do_tu_choi']) ?></span>
                                <?php elseif ($r['trang_thai'] === 'da_duyet'): ?>
                                    <span class="text-success">Đã cộng vào số dư</span>
                                <?php else: ?>
                                    <span class="text-muted">Đang chờ thu ngân kiểm tra</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$promosJson = json_encode($promos, JSON_UNESCAPED_UNICODE);
$bankMaJs = json_encode($bankMa);
$bankStkJs = json_encode($bankStk);
$bankChuTkJs = json_encode($bankChuTk);
$addInfoJs = json_encode($noiDungCk);

$extraScripts = <<<HTML
<script>
(function () {
    const promos = {$promosJson};
    const bankMa = {$bankMaJs};
    const bankStk = {$bankStkJs};
    const bankChu = {$bankChuTkJs};
    const addInfo = {$addInfoJs};

    const amountInput = document.getElementById('qrAmountInput');
    const qrImg = document.getElementById('vietQrImg');
    const promoEl = document.getElementById('qrPromoPreview');

    function formatVnd(n) {
        return new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';
    }

    function updatePreview() {
        const amt = Math.max(0, parseInt(amountInput.value || '0', 10) || 0);
        if (qrImg && bankMa && bankStk && amt > 0) {
            qrImg.src = 'https://img.vietqr.io/image/' + encodeURIComponent(bankMa) + '-' + encodeURIComponent(bankStk)
                + '-compact2.png?amount=' + amt + '&addInfo=' + encodeURIComponent(addInfo)
                + '&accountName=' + encodeURIComponent(bankChu);
        }

        if (!promoEl) return;
        let bestKm = 0;
        let bestName = '';
        promos.forEach(function (km) {
            const minNap = parseFloat(km.nap_toi_thieu || 0);
            if (amt < minNap) return;
            let val = km.loai_tang === 'phan_tram'
                ? Math.round(amt * (parseFloat(km.gia_tri_tang) / 100))
                : parseFloat(km.gia_tri_tang);
            if (km.tang_toi_da !== null && km.tang_toi_da !== '') {
                val = Math.min(val, parseFloat(km.tang_toi_da));
            }
            if (val > bestKm) {
                bestKm = val;
                bestName = km.ten_khuyen_mai;
            }
        });

        promoEl.textContent = bestKm > 0
            ? ('Ưu đãi dự kiến khi được duyệt: +' + formatVnd(bestKm) + ' vào số dư KM (' + bestName + ')')
            : '';
    }

    document.querySelectorAll('.btn-preset-qr').forEach(function (btn) {
        btn.addEventListener('click', function () {
            amountInput.value = this.dataset.amount || '50000';
            updatePreview();
        });
    });

    amountInput?.addEventListener('input', updatePreview);
    updatePreview();
})();
</script>
HTML;
require __DIR__ . '/_footer.php';
?>