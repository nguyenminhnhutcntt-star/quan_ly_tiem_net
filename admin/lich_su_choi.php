<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');

$tuNgay = trim((string) ($_GET['tu_ngay'] ?? date('Y-m-d', strtotime('-7 days'))));
$denNgay = trim((string) ($_GET['den_ngay'] ?? date('Y-m-d')));
$mayId = (int) ($_GET['may_id'] ?? 0);
$loaiKhach = (string) ($_GET['loai_khach'] ?? '');
$trangThai = (string) ($_GET['trang_thai'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuNgay)) {
    $tuNgay = date('Y-m-d', strtotime('-7 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $denNgay)) {
    $denNgay = date('Y-m-d');
}

$where = ['DATE(p.gio_bat_dau) BETWEEN ? AND ?'];
$params = [$tuNgay, $denNgay];

if ($mayId > 0) {
    $where[] = 'p.may_id = ?';
    $params[] = $mayId;
}
if (in_array($loaiKhach, ['hoi_vien', 'vang_lai'], true)) {
    $where[] = 'p.loai_khach = ?';
    $params[] = $loaiKhach;
}
if (in_array($trangThai, ['dang_choi', 'da_ket_thuc', 'dong_bat_thuong'], true)) {
    $where[] = 'p.trang_thai = ?';
    $params[] = $trangThai;
}

$whereSql = implode(' AND ', $where);

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM phien_choi p WHERE $whereSql");
$stmtCount->execute($params);
$totalRows = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT p.*, m.ten_may, kv.ten_khu_vuc,
            hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten,
            nv_mo.ho_ten AS nv_mo_ten,
            nv_dong.ho_ten AS nv_dong_ten
     FROM phien_choi p
     INNER JOIN may m ON m.id = p.may_id
     INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
     LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
     INNER JOIN nhan_vien nv_mo ON nv_mo.id = p.nv_mo_id
     LEFT JOIN nhan_vien nv_dong ON nv_dong.id = p.nv_dong_id
     WHERE $whereSql
     ORDER BY p.id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$phienList = $stmt->fetchAll();

// Lấy danh sách đơn hàng + chi tiết món cho các phiên trong trang hiện tại để hiển thị trong Modal chi tiết
$ordersByPhien = [];
if ($phienList !== []) {
    $phienIds = array_map(static fn($r) => (int) $r['id'], $phienList);
    $phPlace = implode(',', array_fill(0, count($phienIds), '?'));
    $stmtDon = $pdo->prepare(
        "SELECT dh.id, dh.phien_choi_id, dh.tong_tien, dh.hinh_thuc_tt, dh.trang_thai, dh.created_at,
                ct.ten_mon_snapshot, ct.don_gia_snapshot, ct.so_luong, ct.thanh_tien
         FROM don_hang dh
         INNER JOIN chi_tiet_don ct ON ct.don_hang_id = dh.id
         WHERE dh.phien_choi_id IN ($phPlace)
         ORDER BY dh.id ASC, ct.id ASC"
    );
    $stmtDon->execute($phienIds);
    foreach ($stmtDon->fetchAll() as $row) {
        $pid = (int) $row['phien_choi_id'];
        $did = (int) $row['id'];
        if (!isset($ordersByPhien[$pid][$did])) {
            $ordersByPhien[$pid][$did] = [
                'id'           => $did,
                'tong_tien'    => (float) $row['tong_tien'],
                'hinh_thuc_tt' => (string) $row['hinh_thuc_tt'],
                'trang_thai'   => (string) $row['trang_thai'],
                'created_at'   => formatDateTime((string) $row['created_at'], 'H:i d/m'),
                'items'        => [],
            ];
        }
        $ordersByPhien[$pid][$did]['items'][] = [
            'ten_mon'    => (string) $row['ten_mon_snapshot'],
            'don_gia'    => (float) $row['don_gia_snapshot'],
            'so_luong'   => (int) $row['so_luong'],
            'thanh_tien' => (float) $row['thanh_tien'],
        ];
    }
    foreach ($ordersByPhien as $pid => $map) {
        $ordersByPhien[$pid] = array_values($map);
    }
}

$mayList = $pdo->query('SELECT id, ten_may FROM may WHERE deleted_at IS NULL ORDER BY id ASC')->fetchAll();

$buildPageUrl = static function (int $p) use ($tuNgay, $denNgay, $mayId, $loaiKhach, $trangThai): string {
    return url('admin/lich_su_choi.php?' . http_build_query([
        'tu_ngay'    => $tuNgay,
        'den_ngay'   => $denNgay,
        'may_id'     => $mayId,
        'loai_khach' => $loaiKhach,
        'trang_thai' => $trangThai,
        'page'       => $p,
    ]));
};

$hinhThucMap = [
    'tru_tai_khoan' => 'Trừ tài khoản',
    'tien_mat'      => 'Tiền mặt',
    'chuyen_khoan'  => 'Chuyển khoản',
];

$pageTitle = 'Lịch sử phiên chơi';
$activeMenu = 'lich_su_choi';
require ROOT_PATH . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Từ ngày</label>
                <input type="date" name="tu_ngay" class="form-control form-control-sm" value="<?= e($tuNgay) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Đến ngày</label>
                <input type="date" name="den_ngay" class="form-control form-control-sm" value="<?= e($denNgay) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Máy</label>
                <select name="may_id" class="form-select form-select-sm">
                    <option value="0">-- Tất cả --</option>
                    <?php foreach ($mayList as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= $mayId === (int) $m['id'] ? 'selected' : '' ?>>
                            <?= e($m['ten_may']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Loại khách</label>
                <select name="loai_khach" class="form-select form-select-sm">
                    <option value="">-- Tất cả --</option>
                    <option value="hoi_vien" <?= $loaiKhach === 'hoi_vien' ? 'selected' : '' ?>>Hội viên</option>
                    <option value="vang_lai" <?= $loaiKhach === 'vang_lai' ? 'selected' : '' ?>>Vãng lai</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Trạng thái</label>
                <select name="trang_thai" class="form-select form-select-sm">
                    <option value="">-- Tất cả --</option>
                    <option value="dang_choi" <?= $trangThai === 'dang_choi' ? 'selected' : '' ?>>Đang chơi</option>
                    <option value="da_ket_thuc" <?= $trangThai === 'da_ket_thuc' ? 'selected' : '' ?>>Đã kết thúc</option>
                    <option value="dong_bat_thuong" <?= $trangThai === 'dong_bat_thuong' ? 'selected' : '' ?>>Đóng bất thường</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Lọc</button>
                <a href="<?= e(url('admin/lich_su_choi.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center small">
        <span class="fw-semibold">Tổng số phiên: <?= $totalRows ?></span>
        <span class="text-muted">Trang <?= $page ?> / <?= $totalPages ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Máy</th>
                    <th>Khách hàng</th>
                    <th>Vào / Ra</th>
                    <th class="text-center">Phút</th>
                    <th class="text-end">Đơn giá</th>
                    <th class="text-end">Tiền giờ</th>
                    <th class="text-end">Tiền DV</th>
                    <th class="text-end">Tổng TT</th>
                    <th>Hình thức</th>
                    <th>NV mở / đóng</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end">Chi tiết</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($phienList === []): ?>
                    <tr><td colspan="13" class="text-center text-muted py-4">Không có phiên chơi nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($phienList as $p): ?>
                        <?php
                        $pid = (int) $p['id'];
                        $stBadge = match ($p['trang_thai']) {
                            'dang_choi'       => ['text-bg-primary', 'Đang chơi'],
                            'dong_bat_thuong' => ['text-bg-danger', 'Bất thường'],
                            default           => ['text-bg-success', 'Đã kết thúc'],
                        };
                        ?>
                        <tr>
                            <td class="fw-semibold">#<?= $pid ?></td>
                            <td>
                                <div class="fw-bold"><?= e($p['ten_may']) ?></div>
                                <div class="text-muted"><?= e($p['ten_khu_vuc']) ?></div>
                            </td>
                            <td>
                                <?php if ($p['loai_khach'] === 'hoi_vien'): ?>
                                    <div class="fw-semibold"><?= e($p['hv_ho_ten'] ?? '') ?></div>
                                    <div class="text-muted"><?= e($p['hv_username'] ?? '') ?></div>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border">Vãng lai</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div>Vào: <?= e(formatDateTime($p['gio_bat_dau'], 'H:i d/m')) ?></div>
                                <div class="text-muted">Ra: <?= $p['gio_ket_thuc'] ? e(formatDateTime($p['gio_ket_thuc'], 'H:i d/m')) : '---' ?></div>
                            </td>
                            <td class="text-center"><?= (int) $p['so_phut_choi'] ?></td>
                            <td class="text-end">
                                <?= e(formatVND($p['don_gia_snapshot'])) ?>
                                <?php if ($p['loai_phien'] === 'goi_combo'): ?>
                                    <div><span class="badge bg-info text-dark">Combo</span></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= e(formatVND($p['tien_gio'])) ?></td>
                            <td class="text-end"><?= e(formatVND($p['tien_dich_vu'])) ?></td>
                            <td class="text-end fw-bold text-primary"><?= e(formatVND($p['tong_thanh_toan'])) ?></td>
                            <td><?= e($hinhThucMap[$p['hinh_thuc_tt']] ?? ($p['hinh_thuc_tt'] ?? '---')) ?></td>
                            <td>
                                <div>Mở: <?= e($p['nv_mo_ten']) ?></div>
                                <div class="text-muted">Đóng: <?= e($p['nv_dong_ten'] ?? '---') ?></div>
                            </td>
                            <td class="text-center"><span class="badge <?= $stBadge[0] ?>"><?= e($stBadge[1]) ?></span></td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-xs btn-outline-primary py-0 px-2 btn-view-phien"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalPhienDetail"
                                        data-phien-id="<?= $pid ?>"
                                        data-may="<?= e($p['ten_may']) ?>"
                                        data-note="<?= e($p['ghi_chu'] ?? '') ?>">
                                    Xem
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-2">
            <nav>
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl($i)) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Chi tiết đơn hàng trong phiên -->
<div class="modal fade" id="modalPhienDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Chi tiết phiên #<span id="modalPhienId"></span> (<span id="modalPhienMay"></span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 small text-muted" id="modalPhienNote"></div>
                <div id="modalPhienOrdersContainer"></div>
            </div>
            <div class="modal-footer">
                <a href="#" id="modalPhienPrintBtn" target="_blank" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-printer me-1"></i>In hóa đơn phiên
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<?php
$ordersJson = json_encode($ordersByPhien, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$printBaseUrl = json_encode(url('staff/in_hoa_don.php?loai=phien&id='), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$extraScripts = <<<HTML
<script>
(function () {
    const ordersMap = {$ordersJson};
    const printBase = {$printBaseUrl};
    const fmt = n => new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';

    document.querySelectorAll('.btn-view-phien').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const pid = this.dataset.phienId || '';
            document.getElementById('modalPhienId').textContent = pid;
            document.getElementById('modalPhienMay').textContent = this.dataset.may || '';
            const note = this.dataset.note || '';
            document.getElementById('modalPhienNote').textContent = note ? ('Ghi chú: ' + note) : '';
            document.getElementById('modalPhienPrintBtn').href = printBase + encodeURIComponent(pid);

            const container = document.getElementById('modalPhienOrdersContainer');
            const orders = ordersMap[pid] || [];
            if (orders.length === 0) {
                container.innerHTML = '<div class="text-muted small">Phiên này không có đơn hàng dịch vụ nào.</div>';
                return;
            }

            let html = '';
            orders.forEach(function (o) {
                html += '<div class="border rounded p-3 mb-2">';
                html += '<div class="d-flex justify-content-between small mb-2">'
                    + '<strong>Đơn #' + o.id + ' (' + o.created_at + ')</strong>'
                    + '<span class="badge bg-secondary">' + o.trang_thai + ' / ' + o.hinh_thuc_tt + '</span>'
                    + '</div>';
                html += '<table class="table table-sm mb-0 small"><thead><tr><th>Món</th><th class="text-center">SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead><tbody>';
                o.items.forEach(function (it) {
                    const tr = document.createElement('tr');
                    tr.innerHTML = '<td></td><td class="text-center"></td><td class="text-end"></td><td class="text-end fw-semibold"></td>';
                    tr.children[0].textContent = it.ten_mon;
                    tr.children[1].textContent = it.so_luong;
                    tr.children[2].textContent = fmt(it.don_gia);
                    tr.children[3].textContent = fmt(it.thanh_tien);
                    html += tr.outerHTML;
                });
                html += '</tbody></table>';
                html += '<div class="text-end fw-bold small mt-2">Tổng đơn: ' + fmt(o.tong_tien) + '</div>';
                html += '</div>';
            });
            container.innerHTML = html;
        });
    });
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
