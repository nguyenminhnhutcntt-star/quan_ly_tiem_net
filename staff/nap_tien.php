<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$ca = requireOpenShift($pdo, (int) $user['id']);
$hoiVienService = new HoiVienService($pdo);

if (isPost()) {
    requireCsrf();

    $hoiVienId = (int) ($_POST['hoi_vien_id'] ?? 0);
    $soTienRaw = str_replace([',', '.', ' '], '', trim((string) ($_POST['so_tien'] ?? '')));
    $phuongThuc = (string) ($_POST['phuong_thuc'] ?? 'tien_mat');
    $idempotencyKey = trim((string) ($_POST['idempotency_key'] ?? ''));
    $ghiChu = trim((string) ($_POST['ghi_chu'] ?? ''));

    try {
        if ($hoiVienId <= 0) {
            throw new InvalidArgumentException('Vui lòng chọn hội viên cần nạp tiền.');
        }
        if ($soTienRaw === '' || !ctype_digit($soTienRaw) || (float) $soTienRaw <= 0) {
            throw new InvalidArgumentException('Số tiền nạp phải là số nguyên dương lớn hơn 0.');
        }
        if (!verifyOneTimeToken($idempotencyKey, 'nap_tien', true)) {
            throw new RuntimeException('Giao dịch này đã được xử lý hoặc phiên biểu mẫu đã hết hạn. Vui lòng kiểm tra trước khi nạp lại!');
        }

        $soTien = (float) $soTienRaw;
        $gdId = $hoiVienService->napTien(
            $hoiVienId,
            (int) $user['id'],
            (int) $ca['id'],
            $soTien,
            $phuongThuc,
            $idempotencyKey,
            $ghiChu
        );

        setFlash('success', 'Nạp tiền thành công (Mã giao dịch #' . $gdId . ').');
        redirect('staff/nap_tien.php?success_gd_id=' . $gdId . '&hoi_vien_id=' . $hoiVienId);
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('staff/nap_tien.php' . ($hoiVienId > 0 ? '?hoi_vien_id=' . $hoiVienId : ''));
    }
}

$selectedHvId = (int) ($_GET['hoi_vien_id'] ?? 0);
$successGdId = (int) ($_GET['success_gd_id'] ?? 0);

$hoiVienList = $hoiVienService->danhSach('', 'hoat_dong');
$activePromos = $hoiVienService->layKhuyenMaiDangHieuLuc();

$recentDeposits = $pdo->query(
    "SELECT gd.id, gd.so_tien, gd.phuong_thuc, gd.thuc_sau, gd.created_at,
            hv.ten_dang_nhap, hv.ho_ten
     FROM giao_dich gd
     INNER JOIN hoi_vien hv ON hv.id = gd.hoi_vien_id
     WHERE gd.loai = 'nap_tien'
     ORDER BY gd.id DESC
     LIMIT 8"
)->fetchAll();

$pageTitle = 'Nạp tiền hội viên';
$activeMenu = 'nap_tien';
require ROOT_PATH . '/includes/header.php';
?>

<?php if ($successGdId > 0): ?>
    <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm">
        <div>
            <i class="bi bi-check-circle-fill me-1"></i>
            Giao dịch nạp tiền <strong>#<?= $successGdId ?></strong> đã được ghi nhận vào sổ cái.
        </div>
        <a href="<?= e(url('staff/in_hoa_don.php?loai=nap_tien&id=' . $successGdId)) ?>"
           target="_blank"
           class="btn btn-sm btn-success">
            <i class="bi bi-printer me-1"></i>In phiếu nạp tiền
        </a>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-cash-coin me-2 text-success"></i>Nạp tiền vào tài khoản hội viên
                </h2>
                <span class="badge text-bg-light border">Ca #<?= (int) $ca['id'] ?></span>
            </div>
            <div class="card-body p-4">
                <form method="post" action="<?= e(url('staff/nap_tien.php')) ?>" id="formNapTien" autocomplete="off">
                    <?= csrfField() ?>
                    <?= oneTimeField('nap_tien', 'idempotency_key') ?>

                    <div class="mb-3">
                        <label for="hoi_vien_id" class="form-label fw-medium">Chọn hội viên <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm mb-2" id="filterHvInput" placeholder="Gõ nhanh tên, username hoặc SĐT...">
                        <select name="hoi_vien_id" id="hoi_vien_id" class="form-select" required>
                            <option value="">-- Chọn hội viên --</option>
                            <?php foreach ($hoiVienList as $hv): ?>
                                <?php $hvId = (int) $hv['id']; ?>
                                <option value="<?= $hvId ?>"
                                        data-search="<?= e(mb_strtolower($hv['ten_dang_nhap'] . ' ' . $hv['ho_ten'] . ' ' . ($hv['so_dien_thoai'] ?? ''))) ?>"
                                        <?= $selectedHvId === $hvId ? 'selected' : '' ?>>
                                    <?= e($hv['ho_ten']) ?> (<?= e($hv['ten_dang_nhap']) ?>) — Thực: <?= e(formatVND($hv['so_du_thuc'])) ?> | KM: <?= e(formatVND($hv['so_du_km'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="so_tien" class="form-label fw-medium">Số tiền nạp (VNĐ) <span class="text-danger">*</span></label>
                        <div class="input-group input-group-lg mb-2">
                            <input type="number"
                                   class="form-control fw-bold"
                                   id="so_tien"
                                   name="so_tien"
                                   min="1000"
                                   step="1000"
                                   value="50000"
                                   required>
                            <span class="input-group-text">đ</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ([20000, 50000, 100000, 200000, 500000] as $preset): ?>
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-preset-amount"
                                        data-amount="<?= $preset ?>">
                                    <?= e(formatVND($preset)) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="p-3 rounded-2 bg-light border mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Tiền nạp vào số dư thực:</span>
                            <strong id="previewThuc">50.000 đ</strong>
                        </div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Khuyến mãi dự kiến tặng:</span>
                            <strong class="text-success" id="previewKm">0 đ</strong>
                        </div>
                        <div class="small text-muted mb-2" id="previewKmName">Chưa đạt mức khuyến mãi hoặc không có KM áp dụng.</div>
                        <div class="d-flex justify-content-between border-top pt-2">
                            <span class="fw-semibold">Tổng cộng nhận được:</span>
                            <strong class="text-primary fs-5" id="previewTong">50.000 đ</strong>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-5">
                            <label for="phuong_thuc" class="form-label fw-medium">Hình thức thu</label>
                            <select name="phuong_thuc" id="phuong_thuc" class="form-select">
                                <option value="tien_mat">Tiền mặt</option>
                                <option value="chuyen_khoan">Chuyển khoản</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label for="ghi_chu" class="form-label fw-medium">Ghi chú</label>
                            <input type="text" name="ghi_chu" id="ghi_chu" class="form-control" maxlength="255" placeholder="Tùy chọn...">
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-success btn-lg fw-semibold" id="btnSubmitNap">
                            <i class="bi bi-check2-circle me-1"></i>Xác nhận nạp tiền
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-gift me-2 text-warning"></i>Khuyến mãi đang áp dụng</h2>
            </div>
            <div class="card-body">
                <?php if ($activePromos === []): ?>
                    <div class="text-muted small">Hiện không có chương trình khuyến mãi nào đang chạy.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($activePromos as $km): ?>
                            <li class="list-group-item px-0">
                                <div class="fw-semibold"><?= e($km['ten_khuyen_mai']) ?></div>
                                <div class="text-muted">
                                    Nạp từ <?= e(formatVND($km['nap_toi_thieu'])) ?>:
                                    tặng <?= $km['loai_tang'] === 'phan_tram' ? e((string) ((float) $km['gia_tri_tang'])) . '%' : e(formatVND($km['gia_tri_tang'])) ?>
                                    <?= $km['tang_toi_da'] !== null ? '(tối đa ' . e(formatVND($km['tang_toi_da'])) . ')' : '' ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-clock-history me-2 text-primary"></i>Giao dịch nạp gần đây</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Hội viên</th>
                            <th class="text-end">Số tiền</th>
                            <th class="text-end">In</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentDeposits === []): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Chưa có giao dịch nạp.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentDeposits as $gd): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($gd['ho_ten']) ?></div>
                                        <div class="text-muted"><?= e(formatDateTime($gd['created_at'], 'H:i d/m')) ?> • <?= $gd['phuong_thuc'] === 'chuyen_khoan' ? 'CK' : 'TM' ?></div>
                                    </td>
                                    <td class="text-end fw-semibold text-success"><?= e(formatVND($gd['so_tien'])) ?></td>
                                    <td class="text-end">
                                        <a href="<?= e(url('staff/in_hoa_don.php?loai=nap_tien&id=' . (int) $gd['id'])) ?>"
                                           target="_blank"
                                           class="btn btn-xs btn-outline-secondary py-0 px-2"
                                           title="In phiếu">
                                            <i class="bi bi-printer"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$promosJson = json_encode($activePromos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$extraScripts = <<<HTML
<script>
(function () {
    const promos = {$promosJson};
    const input = document.getElementById('so_tien');
    const previewThuc = document.getElementById('previewThuc');
    const previewKm = document.getElementById('previewKm');
    const previewKmName = document.getElementById('previewKmName');
    const previewTong = document.getElementById('previewTong');
    const form = document.getElementById('formNapTien');
    const btnSubmit = document.getElementById('btnSubmitNap');

    function formatVnd(n) {
        return new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';
    }

    function updatePreview() {
        const amount = Math.max(0, parseFloat(input?.value || '0') || 0);
        let bestKm = 0;
        let bestName = '';

        promos.forEach(function (km) {
            const minNap = parseFloat(km.nap_toi_thieu || '0');
            if (amount < minNap) return;

            let bonus = 0;
            const val = parseFloat(km.gia_tri_tang || '0');
            if (km.loai_tang === 'phan_tram') {
                bonus = Math.round(amount * (val / 100));
            } else {
                bonus = Math.round(val);
            }
            if (km.tang_toi_da !== null && km.tang_toi_da !== '') {
                bonus = Math.min(bonus, parseFloat(km.tang_toi_da));
            }
            if (bonus > bestKm) {
                bestKm = bonus;
                bestName = km.ten_khuyen_mai;
            }
        });

        previewThuc.textContent = formatVnd(amount);
        previewKm.textContent = formatVnd(bestKm);
        previewTong.textContent = formatVnd(amount + bestKm);
        previewKmName.textContent = bestKm > 0
            ? ('Áp dụng: ' + bestName)
            : 'Chưa đạt mức khuyến mãi hoặc không có KM áp dụng.';
    }

    document.querySelectorAll('.btn-preset-amount').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (input) {
                input.value = this.dataset.amount || '0';
                updatePreview();
            }
        });
    });

    document.getElementById('filterHvInput')?.addEventListener('input', function () {
        const q = (this.value || '').trim().toLowerCase();
        const select = document.getElementById('hoi_vien_id');
        Array.from(select.options).forEach(function (opt) {
            if (!opt.value) return;
            const hay = opt.dataset.search || '';
            opt.hidden = q !== '' && !hay.includes(q);
        });
    });

    input?.addEventListener('input', updatePreview);
    updatePreview();

    // Khóa nút ngay khi submit để chống double-click phía client (phía server đã có idempotency_key)
    form?.addEventListener('submit', function () {
        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang xử lý...';
        }
    });
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
