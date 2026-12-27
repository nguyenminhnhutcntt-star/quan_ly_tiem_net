<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$hvId = (int) $hv['id'];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*) FROM giao_dich
     WHERE hoi_vien_id = ? AND loai IN ('nap_tien', 'tang_khuyen_mai', 'hoan_tien')"
);
$stmtCount->execute([$hvId]);
$totalRows = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT * FROM giao_dich
     WHERE hoi_vien_id = ? AND loai IN ('nap_tien', 'tang_khuyen_mai', 'hoan_tien')
     ORDER BY id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$hvId]);
$rows = $stmt->fetchAll();

$loaiLabels = [
    'nap_tien'        => ['text-bg-primary', 'Nạp tiền'],
    'tang_khuyen_mai' => ['text-bg-success', 'Tặng KM'],
    'hoan_tien'       => ['text-bg-warning', 'Hoàn tiền'],
];

$ptLabels = [
    'tien_mat'     => 'Tiền mặt tại quầy',
    'chuyen_khoan' => 'Chuyển khoản / QR',
    'so_du_km'     => 'Cộng vào số dư KM',
    'so_du_thuc'   => 'Số dư thực',
];

$pageTitle = 'Lịch sử nạp tiền';
$activeHvMenu = 'lich_su_nap';
require __DIR__ . '/_header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h1 class="h6 mb-0 fw-bold"><i class="bi bi-cash-stack me-2 text-primary"></i>Lịch sử nạp tiền &amp; khuyến mãi</h1>
        <span class="small text-muted">Tổng: <?= $totalRows ?> giao dịch</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Mã GD</th>
                    <th>Thời gian</th>
                    <th>Loại</th>
                    <th>Hình thức</th>
                    <th class="text-end">Số tiền</th>
                    <th>Số dư Thực</th>
                    <th>Số dư KM</th>
                    <th>Ghi chú</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Bạn chưa có lịch sử nạp tiền nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $lb = $loaiLabels[$r['loai']] ?? ['bg-secondary', $r['loai']]; ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $r['id'] ?></td>
                            <td><?= e(formatDateTime((string) $r['created_at'], 'H:i d/m/Y')) ?></td>
                            <td><span class="badge <?= $lb[0] ?>"><?= e($lb[1]) ?></span></td>
                            <td><?= e($ptLabels[$r['phuong_thuc']] ?? $r['phuong_thuc']) ?></td>
                            <td class="text-end fw-bold text-success">+<?= e(formatVND($r['so_tien'])) ?></td>
                            <td class="font-monospace">
                                <?= $r['thuc_sau'] !== null ? e(formatVND($r['thuc_sau'])) : '-' ?>
                            </td>
                            <td class="font-monospace">
                                <?= $r['km_sau'] !== null ? e(formatVND($r['km_sau'])) : '-' ?>
                            </td>
                            <td class="text-muted"><?= e($r['ghi_chu'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-2">
            <ul class="pagination pagination-sm justify-content-end mb-0">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e(url('hoi_vien/lich_su_nap.php?page=' . $i)) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>