<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$hvId = (int) $hv['id'];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$stmtCount = $pdo->prepare('SELECT COUNT(*) FROM phien_choi WHERE hoi_vien_id = ?');
$stmtCount->execute([$hvId]);
$totalRows = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT p.*, m.ten_may, kv.ten_khu_vuc
     FROM phien_choi p
     INNER JOIN may m ON m.id = p.may_id
     INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
     WHERE p.hoi_vien_id = ?
     ORDER BY p.id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$hvId]);
$rows = $stmt->fetchAll();

$pageTitle = 'Lịch sử phiên chơi';
$activeHvMenu = 'lich_su_choi';
require __DIR__ . '/_header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h1 class="h6 mb-0 fw-bold"><i class="bi bi-clock-history me-2 text-primary"></i>Lịch sử các phiên chơi của bạn</h1>
        <span class="small text-muted">Tổng: <?= $totalRows ?> phiên</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Mã phiên</th>
                    <th>Máy &amp; Khu vực</th>
                    <th>Giờ bắt đầu &rarr; kết thúc</th>
                    <th class="text-center">Thời lượng</th>
                    <th class="text-end">Đơn giá</th>
                    <th class="text-end">Tiền giờ</th>
                    <th class="text-end">Tiền DV</th>
                    <th class="text-end">Tổng cộng</th>
                    <th class="text-center">Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">Bạn chưa có lịch sử phiên chơi nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $r['id'] ?></td>
                            <td>
                                <strong><?= e($r['ten_may']) ?></strong>
                                <div class="text-muted"><?= e($r['ten_khu_vuc']) ?></div>
                            </td>
                            <td>
                                <div>Vào: <?= e(formatDateTime((string) $r['gio_bat_dau'], 'H:i d/m/Y')) ?></div>
                                <div class="text-muted">Ra: <?= $r['gio_ket_thuc'] ? e(formatDateTime((string) $r['gio_ket_thuc'], 'H:i d/m/Y')) : '---' ?></div>
                            </td>
                            <td class="text-center"><?= (int) $r['so_phut_choi'] ?> phút</td>
                            <td class="text-end"><?= e(formatVND($r['don_gia_snapshot'])) ?></td>
                            <td class="text-end"><?= e(formatVND($r['tien_gio'])) ?></td>
                            <td class="text-end"><?= e(formatVND($r['tien_dich_vu'])) ?></td>
                            <td class="text-end fw-bold text-primary"><?= e(formatVND($r['tong_thanh_toan'])) ?></td>
                            <td class="text-center">
                                <?php if ($r['trang_thai'] === 'dang_choi'): ?>
                                    <span class="badge text-bg-primary">Đang chơi</span>
                                <?php elseif ($r['trang_thai'] === 'dong_bat_thuong'): ?>
                                    <span class="badge text-bg-danger">Đóng bất thường</span>
                                <?php else: ?>
                                    <span class="badge text-bg-success">Hoàn tất</span>
                                <?php endif; ?>
                            </td>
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
                        <a class="page-link" href="<?= e(url('hoi_vien/lich_su_choi.php?page=' . $i)) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>