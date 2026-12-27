<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$caService = new CaService($pdo);

$nhanVienId = (int) ($_GET['nhan_vien_id'] ?? 0);
$tuNgay = trim((string) ($_GET['tu_ngay'] ?? date('Y-m-d', strtotime('-29 days'))));
$denNgay = trim((string) ($_GET['den_ngay'] ?? date('Y-m-d')));
$trangThai = (string) ($_GET['trang_thai'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuNgay)) {
    $tuNgay = date('Y-m-d', strtotime('-29 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $denNgay)) {
    $denNgay = date('Y-m-d');
}

$where = ['DATE(c.thoi_gian_mo) BETWEEN ? AND ?'];
$params = [$tuNgay, $denNgay];

if ($nhanVienId > 0) {
    $where[] = 'c.nhan_vien_id = ?';
    $params[] = $nhanVienId;
}
if (in_array($trangThai, ['mo', 'dong'], true)) {
    $where[] = 'c.trang_thai = ?';
    $params[] = $trangThai;
}

$stmt = $pdo->prepare(
    'SELECT c.*, nv.ho_ten, nv.ten_dang_nhap
     FROM ca_lam_viec c
     INNER JOIN nhan_vien nv ON nv.id = c.nhan_vien_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY c.id DESC
     LIMIT 100'
);
$stmt->execute($params);
$caList = $stmt->fetchAll();

// Nếu ca đang mở thì tính tạm thu hiện tại; đồng thời tải giao dịch từng ca cho Modal đối soát
$gdByCa = [];
if ($caList !== []) {
    $caIds = array_map(static fn($r) => (int) $r['id'], $caList);
    $ph = implode(',', array_fill(0, count($caIds), '?'));
    $stmtGd = $pdo->prepare(
        "SELECT gd.id, gd.ca_id, gd.loai, gd.phuong_thuc, gd.so_tien, gd.ghi_chu, gd.created_at,
                hv.ho_ten AS hv_ho_ten, hv.ten_dang_nhap AS hv_username
         FROM giao_dich gd
         LEFT JOIN hoi_vien hv ON hv.id = gd.hoi_vien_id
         WHERE gd.ca_id IN ($ph)
         ORDER BY gd.id ASC"
    );
    $stmtGd->execute($caIds);
    foreach ($stmtGd->fetchAll() as $gd) {
        $cid = (int) $gd['ca_id'];
        $gdByCa[$cid][] = [
            'id'          => (int) $gd['id'],
            'loai'        => (string) $gd['loai'],
            'phuong_thuc' => (string) $gd['phuong_thuc'],
            'so_tien'     => (float) $gd['so_tien'],
            'khach'       => $gd['hv_ho_ten'] ? ($gd['hv_ho_ten'] . ' (' . $gd['hv_username'] . ')') : 'Vãng lai / Quầy',
            'ghi_chu'     => (string) ($gd['ghi_chu'] ?? ''),
            'created_at'  => formatDateTime((string) $gd['created_at'], 'H:i:s d/m'),
        ];
    }
}

$nvList = $pdo->query('SELECT id, ho_ten, ten_dang_nhap FROM nhan_vien ORDER BY id ASC')->fetchAll();

$pageTitle = 'Lịch sử ca làm việc';
$activeMenu = 'lich_su_ca';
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
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Nhân viên</label>
                <select name="nhan_vien_id" class="form-select form-select-sm">
                    <option value="0">-- Tất cả nhân viên --</option>
                    <?php foreach ($nvList as $nv): ?>
                        <option value="<?= (int) $nv['id'] ?>" <?= $nhanVienId === (int) $nv['id'] ? 'selected' : '' ?>>
                            <?= e($nv['ho_ten']) ?> (<?= e($nv['ten_dang_nhap']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-medium mb-1">Trạng thái</label>
                <select name="trang_thai" class="form-select form-select-sm">
                    <option value="">-- Tất cả --</option>
                    <option value="mo" <?= $trangThai === 'mo' ? 'selected' : '' ?>>Đang mở</option>
                    <option value="dong" <?= $trangThai === 'dong' ? 'selected' : '' ?>>Đã chốt</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">Lọc</button>
                <a href="<?= e(url('admin/lich_su_ca.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Ca</th>
                    <th>Nhân viên</th>
                    <th>Mở / Đóng</th>
                    <th class="text-end">Đầu ca</th>
                    <th class="text-end">Thu TM (HT)</th>
                    <th class="text-end">Thu CK (HT)</th>
                    <th class="text-end">Phải nộp</th>
                    <th class="text-end">Thực nộp</th>
                    <th class="text-center">Chênh lệch</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end">Đối soát</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($caList === []): ?>
                    <tr><td colspan="11" class="text-center text-muted py-4">Không có ca làm việc nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($caList as $ca): ?>
                        <?php
                        $cid = (int) $ca['id'];
                        $isOpen = $ca['trang_thai'] === 'mo';
                        if ($isOpen) {
                            $liveTk = $caService->tinhTongKetCa($cid);
                            $thuTm = $liveTk['tong_thu_tien_mat'];
                            $thuCk = $liveTk['tong_thu_chuyen_khoan'];
                        } else {
                            $thuTm = (float) $ca['tong_thu_tien_mat_ht'];
                            $thuCk = (float) $ca['tong_thu_chuyen_khoan_ht'];
                        }
                        $phaiNop = round((float) $ca['tien_dau_ca'] + $thuTm, 2);
                        $chenhLech = $ca['chenh_lech'] !== null ? (float) $ca['chenh_lech'] : null;
                        ?>
                        <tr>
                            <td class="fw-bold">#<?= $cid ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($ca['ho_ten']) ?></div>
                                <div class="text-muted"><?= e($ca['ten_dang_nhap']) ?></div>
                            </td>
                            <td>
                                <div>Mở: <?= e(formatDateTime($ca['thoi_gian_mo'], 'H:i d/m')) ?></div>
                                <div class="text-muted">Đóng: <?= $ca['thoi_gian_dong'] ? e(formatDateTime($ca['thoi_gian_dong'], 'H:i d/m')) : '---' ?></div>
                            </td>
                            <td class="text-end"><?= e(formatVND($ca['tien_dau_ca'])) ?></td>
                            <td class="text-end text-success"><?= e(formatVND($thuTm)) ?></td>
                            <td class="text-end text-info-emphasis"><?= e(formatVND($thuCk)) ?></td>
                            <td class="text-end fw-semibold"><?= e(formatVND($phaiNop)) ?></td>
                            <td class="text-end fw-bold"><?= $ca['tien_thuc_nop'] !== null ? e(formatVND($ca['tien_thuc_nop'])) : '-' ?></td>
                            <td class="text-center">
                                <?php if ($chenhLech === null): ?>
                                    <span class="text-muted">-</span>
                                <?php elseif ($chenhLech < 0): ?>
                                    <span class="badge text-bg-danger">Thiếu <?= e(formatVND(abs($chenhLech))) ?></span>
                                <?php elseif ($chenhLech > 0): ?>
                                    <span class="badge text-bg-primary">Dư +<?= e(formatVND($chenhLech)) ?></span>
                                <?php else: ?>
                                    <span class="badge text-bg-success">Khớp 0 đ</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $isOpen ? 'text-bg-warning' : 'text-bg-secondary' ?>">
                                    <?= $isOpen ? 'Đang mở' : 'Đã chốt' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-xs btn-outline-primary py-0 px-2 btn-ca-detail"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalCaDetail"
                                        data-ca-id="<?= $cid ?>"
                                        data-nv="<?= e($ca['ho_ten']) ?>"
                                        data-note="<?= e($ca['ghi_chu'] ?? '') ?>">
                                    Chi tiết ca
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Chi tiết giao dịch trong ca -->
<div class="modal fade" id="modalCaDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Giao dịch trong Ca #<span id="modalCaId"></span> (<span id="modalCaNv"></span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="modalCaNote"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Mã GD</th>
                                <th>Thời gian</th>
                                <th>Khách hàng</th>
                                <th>Loại</th>
                                <th>Phương thức</th>
                                <th class="text-end">Số tiền</th>
                                <th>Ghi chú</th>
                            </tr>
                        </thead>
                        <tbody id="modalCaTbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<?php
$gdByCaJson = json_encode($gdByCa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$extraScripts = <<<HTML
<script>
(function () {
    const gdMap = {$gdByCaJson};
    const fmt = n => new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';

    document.querySelectorAll('.btn-ca-detail').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const cid = this.dataset.caId || '';
            document.getElementById('modalCaId').textContent = cid;
            document.getElementById('modalCaNv').textContent = this.dataset.nv || '';
            const note = this.dataset.note || '';
            document.getElementById('modalCaNote').textContent = note ? ('Ghi chú ca: ' + note) : '';

            const tbody = document.getElementById('modalCaTbody');
            tbody.innerHTML = '';
            const rows = gdMap[cid] || [];

            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Không có giao dịch nào phát sinh trong ca này.</td></tr>';
                return;
            }

            rows.forEach(function (r) {
                const tr = document.createElement('tr');
                tr.innerHTML = '<td></td><td></td><td></td><td></td><td></td><td class="text-end fw-semibold"></td><td></td>';
                tr.children[0].textContent = '#' + r.id;
                tr.children[1].textContent = r.created_at;
                tr.children[2].textContent = r.khach;
                tr.children[3].textContent = r.loai;
                tr.children[4].textContent = r.phuong_thuc;
                tr.children[5].textContent = fmt(r.so_tien);
                tr.children[6].textContent = r.ghi_chu;
                tbody.appendChild(tr);
            });
        });
    });
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
