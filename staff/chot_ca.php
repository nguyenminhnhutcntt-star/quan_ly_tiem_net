<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$ca = requireOpenShift($pdo, (int) $user['id']);
$caService = new CaService($pdo);

$tongKet = $caService->tinhTongKetCa((int) $ca['id']);
$tienDauCa = (float) $ca['tien_dau_ca'];
$thuTienMat = (float) $tongKet['tong_thu_tien_mat'];
$thuChuyenKhoan = (float) $tongKet['tong_thu_chuyen_khoan'];
$tienPhaiNop = round($tienDauCa + $thuTienMat, 2);

$error = '';
$tienThucNopInput = (string) ((int) round($tienPhaiNop));
$ghiChuInput = (string) ($ca['ghi_chu'] ?? '');

if (isPost()) {
    requireCsrf();

    $tienThucNopRaw = str_replace([',', '.', ' '], '', trim((string) ($_POST['tien_thuc_nop'] ?? '')));
    $tienThucNopInput = (string) ($_POST['tien_thuc_nop'] ?? '');
    $ghiChuInput = trim((string) ($_POST['ghi_chu'] ?? ''));
    $afterAction = (string) ($_POST['after_action'] ?? 'mo_ca');

    try {
        if ($tienThucNopRaw === '' || !preg_match('/^\d+$/', $tienThucNopRaw)) {
            throw new InvalidArgumentException('Vui lòng nhập số tiền thực nộp hợp lệ (số nguyên không âm).');
        }

        $tienThucNop = (float) $tienThucNopRaw;
        $ketQua = $caService->chotCa((int) $ca['id'], (int) $user['id'], $tienThucNop, $ghiChuInput);

        $chenhLechText = $ketQua['chenh_lech'] > 0
            ? ('Dư +' . formatVND($ketQua['chenh_lech']))
            : ($ketQua['chenh_lech'] < 0
                ? ('Thiếu -' . formatVND(abs($ketQua['chenh_lech'])))
                : 'Khớp 0 đ');

        setFlash(
            'success',
            sprintf(
                'Chốt ca #%d thành công! Phải nộp: %s | Thực nộp: %s | Chênh lệch: %s.',
                $ketQua['ca_id'],
                formatVND($ketQua['tien_phai_nop']),
                formatVND($ketQua['tien_thuc_nop']),
                $chenhLechText
            )
        );

        if ($afterAction === 'logout') {
            redirect('logout.php');
        }
        redirect('staff/mo_ca.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pageTitle = 'Chốt ca & Đối soát';
$activeMenu = 'chot_ca';
require ROOT_PATH . '/includes/header.php';
?>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-receipt me-2 text-primary"></i>Tổng kết ca làm việc #<?= (int) $ca['id'] ?>
                </h2>
                <span class="badge text-bg-success">Đang mở</span>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-4 small">
                    <div class="col-sm-6">
                        <div class="p-3 bg-light rounded-2">
                            <div class="text-muted">Nhân viên trực ca</div>
                            <div class="fw-semibold fs-6"><?= e($user['ho_ten']) ?></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-3 bg-light rounded-2">
                            <div class="text-muted">Thời gian mở ca</div>
                            <div class="fw-semibold fs-6"><?= e(formatDateTime($ca['thoi_gian_mo'], 'H:i d/m/Y')) ?></div>
                        </div>
                    </div>
                </div>

                <table class="table table-bordered align-middle mb-0">
                    <tbody>
                        <tr>
                            <td>1. Tiền đầu ca (bàn giao đầu ca)</td>
                            <td class="text-end fw-semibold"><?= e(formatVND($tienDauCa)) ?></td>
                        </tr>
                        <tr>
                            <td>
                                2. Thu tiền mặt trong ca
                                <?php if ($tongKet['hoan_tien_mat'] > 0): ?>
                                    <div class="small text-muted">
                                        (Thu: <?= e(formatVND($tongKet['thu_tien_mat_gop'])) ?> - Hoàn tiền: <?= e(formatVND($tongKet['hoan_tien_mat'])) ?>)
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-semibold text-success">+ <?= e(formatVND($thuTienMat)) ?></td>
                        </tr>
                        <tr class="table-primary">
                            <td class="fw-bold">3. Tiền mặt phải nộp = (1) + (2)</td>
                            <td class="text-end fw-bold fs-5 text-primary"><?= e(formatVND($tienPhaiNop)) ?></td>
                        </tr>
                        <tr>
                            <td>
                                4. Thu chuyển khoản trong ca (đối chiếu sao kê)
                                <?php if ($tongKet['hoan_chuyen_khoan'] > 0): ?>
                                    <div class="small text-muted">
                                        (Thu: <?= e(formatVND($tongKet['thu_chuyen_khoan_gop'])) ?> - Hoàn tiền: <?= e(formatVND($tongKet['hoan_chuyen_khoan'])) ?>)
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-semibold text-info-emphasis"><?= e(formatVND($thuChuyenKhoan)) ?></td>
                        </tr>
                    </tbody>
                </table>

                <div class="form-text mt-3">
                    <i class="bi bi-info-circle me-1"></i>
                    Số liệu được tính từ <strong><?= (int) $tongKet['so_giao_dich'] ?></strong> giao dịch thực tế trong ca (không tính tiền tặng khuyến mãi và trừ tài khoản hội viên).
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-cash-stack me-2 text-danger"></i>Nhập tiền thực nộp & Chốt ca
                </h2>
            </div>
            <div class="card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('staff/chot_ca.php')) ?>" id="formChotCa" autocomplete="off">
                    <?= csrfField() ?>
                    <input type="hidden" name="after_action" id="after_action" value="mo_ca">

                    <div class="mb-3">
                        <label for="tien_thuc_nop" class="form-label fw-medium">Tiền mặt thực tế kiểm đếm (VNĐ)</label>
                        <div class="input-group">
                            <input type="number"
                                   class="form-control form-control-lg fw-bold"
                                   id="tien_thuc_nop"
                                   name="tien_thuc_nop"
                                   min="0"
                                   step="1000"
                                   value="<?= e($tienThucNopInput) ?>"
                                   required>
                            <span class="input-group-text">đ</span>
                        </div>
                    </div>

                    <div class="p-3 rounded-2 bg-light mb-3 d-flex justify-content-between align-items-center">
                        <span class="fw-medium">Chênh lệch tạm tính:</span>
                        <span id="chenhLechPreview" class="fw-bold fs-6">0 đ</span>
                    </div>

                    <div class="mb-4">
                        <label for="ghi_chu" class="form-label fw-medium">Ghi chú chốt ca</label>
                        <textarea class="form-control"
                                  id="ghi_chu"
                                  name="ghi_chu"
                                  rows="3"
                                  maxlength="255"
                                  placeholder="Ghi rõ lý do nếu có chênh lệch..."><?= e($ghiChuInput) ?></textarea>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit"
                                class="btn btn-danger py-2 fw-semibold btn-submit-chot-ca"
                                data-after="mo_ca">
                            <i class="bi bi-stop-circle me-1"></i>Xác nhận chốt ca
                        </button>
                        <button type="submit"
                                class="btn btn-outline-danger py-2 fw-semibold btn-submit-chot-ca"
                                data-after="logout">
                            <i class="bi bi-box-arrow-right me-1"></i>Chốt ca & Đăng xuất
                        </button>
                        <a href="<?= e(url('staff/so_do_may.php')) ?>" class="btn btn-outline-secondary">
                            Quay lại sơ đồ máy
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = sprintf(
    '<script>
    (function () {
        const tienPhaiNop = %s;
        const input = document.getElementById("tien_thuc_nop");
        const preview = document.getElementById("chenhLechPreview");
        const afterInput = document.getElementById("after_action");
        const form = document.getElementById("formChotCa");

        function formatVnd(n) {
            return new Intl.NumberFormat("vi-VN").format(Math.round(n)) + " đ";
        }

        function updatePreview() {
            const val = parseFloat(input?.value || "0") || 0;
            const diff = val - tienPhaiNop;
            if (!preview) return;
            if (diff > 0) {
                preview.textContent = "+" + formatVnd(diff) + " (Dư)";
                preview.className = "fw-bold fs-6 text-success";
            } else if (diff < 0) {
                preview.textContent = "-" + formatVnd(Math.abs(diff)) + " (Thiếu)";
                preview.className = "fw-bold fs-6 text-danger";
            } else {
                preview.textContent = "0 đ (Khớp)";
                preview.className = "fw-bold fs-6 text-primary";
            }
        }

        input?.addEventListener("input", updatePreview);
        updatePreview();

        document.querySelectorAll(".btn-submit-chot-ca").forEach(function (btn) {
            btn.addEventListener("click", function () {
                if (afterInput) {
                    afterInput.value = this.dataset.after || "mo_ca";
                }
            });
        });

        form?.addEventListener("submit", function (e) {
            const thucNop = parseFloat(input?.value || "0") || 0;
            const msg = "Xác nhận CHỐT CA #%d?\\n"
                + "- Tiền mặt phải nộp: " + formatVnd(tienPhaiNop) + "\\n"
                + "- Tiền thực nộp: " + formatVnd(thucNop) + "\\n"
                + "Sau khi chốt ca sẽ không thể chỉnh sửa lại.";
            if (!confirm(msg)) {
                e.preventDefault();
            }
        });
    })();
    </script>',
    json_encode($tienPhaiNop),
    (int) $ca['id']
);
require ROOT_PATH . '/includes/footer.php';
?>
