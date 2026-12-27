<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$caService = new CaService($pdo);

// Nếu đã có ca đang mở thì tự động chuyển sang sơ đồ máy
$caDangMo = $caService->getCaDangMo((int) $user['id']);
if ($caDangMo !== null) {
    redirect('staff/so_do_may.php');
}

$error = '';
$tienDauCaInput = '0';
$ghiChuInput = '';

if (isPost()) {
    requireCsrf();

    $tienDauCaRaw = str_replace([',', '.', ' '], '', trim((string) ($_POST['tien_dau_ca'] ?? '')));
    $tienDauCaInput = (string) ($_POST['tien_dau_ca'] ?? '0');
    $ghiChuInput = trim((string) ($_POST['ghi_chu'] ?? ''));

    try {
        if ($tienDauCaRaw === '' || !preg_match('/^\d+$/', $tienDauCaRaw)) {
            throw new InvalidArgumentException('Vui lòng nhập số tiền đầu ca hợp lệ (số nguyên không âm).');
        }

        $tienDauCa = (float) $tienDauCaRaw;
        $caId = $caService->moCa((int) $user['id'], $tienDauCa, $ghiChuInput);

        setFlash('success', sprintf('Đã mở ca làm việc #%d thành công (Tiền đầu ca: %s).', $caId, formatVND($tienDauCa)));
        redirect('staff/so_do_may.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pageTitle = 'Mở ca làm việc';
$activeMenu = 'mo_ca';
require ROOT_PATH . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6 col-xl-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-play-circle me-2 text-primary"></i>Mở ca làm việc mới
                </h2>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">
                    <?= e(date('d/m/Y H:i')) ?>
                </span>
            </div>

            <div class="card-body p-4">
                <div class="alert alert-info small mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    Nhân viên cần mở ca trước khi thực hiện các thao tác mở máy, thu tiền hoặc nạp tiền hội viên.
                </div>

                <div class="mb-3 p-3 bg-light rounded-2 small">
                    <div><strong>Nhân viên:</strong> <?= e($user['ho_ten']) ?> (<code><?= e($user['ten_dang_nhap']) ?></code>)</div>
                    <div><strong>Giờ máy chủ:</strong> <?= e(date('H:i:s d/m/Y')) ?></div>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('staff/mo_ca.php')) ?>" autocomplete="off">
                    <?= csrfField() ?>

                    <div class="mb-3">
                        <label for="tien_dau_ca" class="form-label fw-medium">Tiền đầu ca (VNĐ)</label>
                        <div class="input-group">
                            <input type="number"
                                   class="form-control"
                                   id="tien_dau_ca"
                                   name="tien_dau_ca"
                                   min="0"
                                   step="1000"
                                   value="<?= e($tienDauCaInput) ?>"
                                   required
                                   autofocus>
                            <span class="input-group-text">đ</span>
                        </div>
                        <div class="form-text">Nhập số tiền mặt bàn giao có sẵn trong két khi bắt đầu ca.</div>
                    </div>

                    <div class="mb-4">
                        <label for="ghi_chu" class="form-label fw-medium">Ghi chú mở ca (tùy chọn)</label>
                        <textarea class="form-control"
                                  id="ghi_chu"
                                  name="ghi_chu"
                                  rows="2"
                                  maxlength="255"
                                  placeholder="VD: Nhận bàn giao từ ca sáng..."><?= e($ghiChuInput) ?></textarea>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary py-2 fw-semibold">
                            <i class="bi bi-check-circle me-1"></i>Xác nhận mở ca
                        </button>
                        <?php if ($user['vai_tro'] === 'admin'): ?>
                            <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn btn-outline-secondary">
                                Về trang tổng quan Admin
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require ROOT_PATH . '/includes/footer.php'; ?>
