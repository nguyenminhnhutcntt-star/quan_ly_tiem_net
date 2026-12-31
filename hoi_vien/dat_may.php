<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$datMayService = new DatMayService($pdo);

if (isPost()) {
    requireCsrf();
    try {
        if (($_POST['action'] ?? '') === 'huy') {
            $hoan = $datMayService->huy((int) ($_POST['dat_id'] ?? 0), (int) $hv['id']);
            setFlash($hoan ? 'success' : 'warning', $hoan ? 'Đã hủy và hoàn cọc.' : 'Đã hủy. Do hủy trễ nên không được hoàn cọc.');
        } else {
            $datMayService->datMay((int) $hv['id'], (int) ($_POST['may_id'] ?? 0), (string) ($_POST['gio_den'] ?? ''));
            setFlash('success', 'Đặt máy thành công. Vui lòng đến đúng giờ.');
        }
    } catch (InvalidArgumentException | RuntimeException $e) {
        setFlash('danger', $e->getMessage());
    }
    redirect('hoi_vien/dat_may.php');
}

$donDat = $datMayService->lichSu((int) $hv['id']);
$mayList = $datMayService->danhSachMay();

$stmt = $pdo->prepare('SELECT so_du_thuc + so_du_km FROM hoi_vien WHERE id = ?');
$stmt->execute([(int) $hv['id']]);
$soDu = (float) $stmt->fetchColumn();

$nhanTrangThai = [
    'cho_den' => ['text-bg-primary', 'Đang giữ máy'],
    'da_nhan' => ['text-bg-success', 'Đã nhận máy'],
    'da_huy'  => ['text-bg-secondary', 'Đã hủy'],
    'qua_han' => ['text-bg-danger', 'Quá hạn, mất cọc'],
];

$pageTitle = 'Đặt máy trước';
$activeHvMenu = 'dat_may';
require __DIR__ . '/_header.php';
?>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h1 class="h6 fw-bold mb-3"><i class="bi bi-calendar-plus me-2 text-primary"></i>Đặt máy trước</h1>
                <div class="small text-muted mb-3">Số dư: <strong><?= e(formatVND($soDu)) ?></strong></div>
                <form method="post">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label">Chọn máy</label>
                        <select name="may_id" class="form-select" required>
                            <option value="">-- Chọn máy --</option>
                            <?php foreach ($mayList as $may): ?>
                                <option value="<?= (int) $may['id'] ?>">
                                    <?= e($may['ten_may'] . ' · ' . $may['ten_khu_vuc'] . ' · cọc ' . formatVND($may['tien_coc'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Giờ đến</label>
                        <input type="datetime-local" name="gio_den" class="form-control" required
                               value="<?= e(date('Y-m-d\TH:i', time() + 3600)) ?>"
                               min="<?= e(date('Y-m-d\TH:i', time() + 15 * 60)) ?>"
                               max="<?= e(date('Y-m-d\TH:i', time() + DatMayService::GIO_DAT_TOI_DA * 3600)) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Đặt cọc và giữ máy</button>
                </form>
                <ul class="small text-muted mt-3 mb-0 ps-3">
                    <li>Tiền cọc bằng 1 giờ chơi, hoàn lại vào tài khoản khi bạn nhận máy.</li>
                    <li>Hủy trước giờ hẹn ít nhất <?= DatMayService::PHUT_HUY_MIEN_PHI ?> phút được hoàn cọc.</li>
                    <li>Đến trễ quá <?= DatMayService::PHUT_CHO_TRE ?> phút sẽ mất cọc.</li>
                    <li>Trước giờ hẹn máy vẫn có thể có khách khác, phiên đó tự khóa trước giờ hẹn <?= DatMayService::PHUT_KHOA_TRUOC ?> phút.</li>
                    <li>Máy đang có người chơi chỉ đặt được giờ đến sau ít nhất <?= DatMayService::PHUT_DAT_MAY_BAN ?> phút.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-bold">Đơn đặt của bạn</h2>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Máy</th><th>Giờ đến</th><th class="text-end">Cọc</th><th>Trạng thái</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php if (!$donDat): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Bạn chưa đặt máy lần nào.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($donDat as $don): ?>
                            <?php $nhan = $nhanTrangThai[$don['trang_thai']]; ?>
                            <tr>
                                <td class="fw-semibold"><?= e($don['ten_may']) ?></td>
                                <td><?= e(formatDateTime($don['gio_den'], 'H:i d/m')) ?></td>
                                <td class="text-end"><?= e(formatVND($don['tien_coc'])) ?></td>
                                <td><span class="badge <?= $nhan[0] ?>"><?= e($nhan[1]) ?></span></td>
                                <td class="text-end">
                                    <?php if ($don['trang_thai'] === 'cho_den'): ?>
                                        <form method="post" onsubmit="return confirm('Hủy đơn đặt máy này?')">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="huy">
                                            <input type="hidden" name="dat_id" value="<?= (int) $don['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Hủy</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
