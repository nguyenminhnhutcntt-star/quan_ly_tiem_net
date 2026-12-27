<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$hoiVienService = new HoiVienService($pdo);

$bangGiaRows = $pdo->query(
    "SELECT bg.*, kv.ten_khu_vuc
     FROM bang_gia bg
     INNER JOIN khu_vuc kv ON kv.id = bg.khu_vuc_id
     WHERE bg.deleted_at IS NULL AND bg.trang_thai = 'hoat_dong'
       AND kv.deleted_at IS NULL AND kv.trang_thai = 'hoat_dong'
       AND bg.doi_tuong IN ('hoi_vien', 'tat_ca')
     ORDER BY kv.id ASC, bg.loai_gia ASC, bg.uu_tien DESC, bg.id ASC"
)->fetchAll();

$promos = $hoiVienService->layKhuyenMaiDangHieuLuc();

$pageTitle = 'Bảng giá & Khuyến mãi';
$activeHvMenu = 'bang_gia';
require __DIR__ . '/_header.php';
?>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h1 class="h6 mb-0 fw-bold"><i class="bi bi-tags me-2 text-primary"></i>Bảng giá ưu đãi dành cho Hội viên</h1>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Khu vực</th>
                            <th>Quy tắc / Gói</th>
                            <th>Khung giờ</th>
                            <th class="text-end">Đơn giá</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bangGiaRows as $bg): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($bg['ten_khu_vuc']) ?></td>
                                <td>
                                    <div><?= e($bg['ten_bang_gia']) ?></div>
                                    <?php if ($bg['loai_gia'] === 'goi_combo'): ?>
                                        <span class="badge text-bg-primary">Combo <?= (int) $bg['thoi_luong_goi_phut'] ?> phút</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace">
                                    <?= e(substr((string) $bg['khung_gio_tu'], 0, 5)) ?> - <?= e(substr((string) $bg['khung_gio_den'], 0, 5)) ?>
                                </td>
                                <td class="text-end fw-bold text-primary">
                                    <?= e(formatVND($bg['don_gia'])) ?><?= $bg['loai_gia'] === 'theo_gio' ? '/giờ' : '' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-bold"><i class="bi bi-gift me-2 text-success"></i>Khuyến mãi đang chạy</h2>
            </div>
            <div class="card-body">
                <?php if ($promos === []): ?>
                    <p class="text-muted small mb-0">Hiện chưa có chương trình khuyến mãi nạp tiền.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($promos as $km): ?>
                            <div class="p-3 rounded border border-success-subtle bg-success-subtle bg-opacity-25 small">
                                <div class="fw-bold text-success mb-1"><?= e($km['ten_khuyen_mai']) ?></div>
                                <div>Nạp tối thiểu: <strong><?= e(formatVND($km['nap_toi_thieu'])) ?></strong></div>
                                <div>
                                    Ưu đãi:
                                    <strong>
                                        <?= $km['loai_tang'] === 'phan_tram'
                                            ? ('Tặng ' . rtrim(rtrim(number_format((float) $km['gia_tri_tang'], 2, '.', ''), '0'), '.') . '%')
                                            : ('Tặng ' . formatVND($km['gia_tri_tang'])) ?>
                                    </strong>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>