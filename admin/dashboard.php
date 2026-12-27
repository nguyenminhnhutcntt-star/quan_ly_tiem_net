<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$mayService = new MayService($pdo);

// 1. Thực thu hôm nay (tiền mặt + chuyển khoản, trừ hoàn tiền, KHÔNG tính tang_khuyen_mai)
$stmtToday = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE
            WHEN phuong_thuc = 'tien_mat' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
            WHEN phuong_thuc = 'tien_mat' AND loai = 'hoan_tien' THEN -so_tien
            ELSE 0
        END), 0) AS thuc_thu_tm,
        COALESCE(SUM(CASE
            WHEN phuong_thuc = 'chuyen_khoan' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
            WHEN phuong_thuc = 'chuyen_khoan' AND loai = 'hoan_tien' THEN -so_tien
            ELSE 0
        END), 0) AS thuc_thu_ck
     FROM giao_dich
     WHERE DATE(created_at) = CURDATE()"
);
$todayRow = $stmtToday->fetch() ?: ['thuc_thu_tm' => 0, 'thuc_thu_ck' => 0];
$thucThuTm = (float) $todayRow['thuc_thu_tm'];
$thucThuCk = (float) $todayRow['thuc_thu_ck'];
$tongThucThuHomNay = $thucThuTm + $thucThuCk;

// 2. Tình trạng máy trạm
$stmtMay = $pdo->query(
    "SELECT
        SUM(CASE WHEN trang_thai = 'dang_su_dung' THEN 1 ELSE 0 END) AS dang_su_dung,
        SUM(CASE WHEN trang_thai IN ('trong', 'dang_su_dung') THEN 1 ELSE 0 END) AS tong_hoat_dong,
        SUM(CASE WHEN trang_thai = 'bao_tri' THEN 1 ELSE 0 END) AS bao_tri,
        COUNT(*) AS tong_may
     FROM may
     WHERE deleted_at IS NULL"
);
$mayStats = $stmtMay->fetch() ?: ['dang_su_dung' => 0, 'tong_hoat_dong' => 0, 'bao_tri' => 0, 'tong_may' => 0];

// 3. Đơn hàng chờ duyệt & Sản phẩm sắp hết hàng
$soDonCho = (int) $pdo->query("SELECT COUNT(*) FROM don_hang WHERE trang_thai = 'cho_duyet'")->fetchColumn();

$lowStockProducts = $pdo->query(
    'SELECT id, ten_san_pham, ton_kho, nguong_canh_bao, trang_thai
     FROM san_pham
     WHERE deleted_at IS NULL AND ton_kho <= nguong_canh_bao
     ORDER BY ton_kho ASC, id ASC
     LIMIT 10'
)->fetchAll();

// 4. Ca đang mở & Cảnh báo phiên treo
$openShifts = $pdo->query(
    "SELECT c.id, c.thoi_gian_mo, c.tien_dau_ca, nv.ho_ten, nv.ten_dang_nhap
     FROM ca_lam_viec c
     INNER JOIN nhan_vien nv ON nv.id = c.nhan_vien_id
     WHERE c.trang_thai = 'mo'
     ORDER BY c.thoi_gian_mo ASC"
)->fetchAll();

$canhBaoTreo = $mayService->kiemTraPhienTreo();

// 5. Dữ liệu biểu đồ doanh thu thực thu 7 ngày gần nhất
$stmt7Days = $pdo->query(
    "SELECT DATE(created_at) AS ngay,
            COALESCE(SUM(CASE
                WHEN phuong_thuc = 'tien_mat' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
                WHEN phuong_thuc = 'tien_mat' AND loai = 'hoan_tien' THEN -so_tien
                ELSE 0
            END), 0) AS tm,
            COALESCE(SUM(CASE
                WHEN phuong_thuc = 'chuyen_khoan' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
                WHEN phuong_thuc = 'chuyen_khoan' AND loai = 'hoan_tien' THEN -so_tien
                ELSE 0
            END), 0) AS ck
     FROM giao_dich
     WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(created_at)
     ORDER BY ngay ASC"
);
$raw7Days = [];
foreach ($stmt7Days->fetchAll() as $r) {
    $raw7Days[(string) $r['ngay']] = $r;
}

$chartLabels = [];
$chartTm = [];
$chartCk = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $chartLabels[] = date('d/m', strtotime($d));
    $chartTm[] = isset($raw7Days[$d]) ? round((float) $raw7Days[$d]['tm'], 0) : 0;
    $chartCk[] = isset($raw7Days[$d]) ? round((float) $raw7Days[$d]['ck'], 0) : 0;
}

$pageTitle = 'Tổng quan Admin';
$activeMenu = 'dashboard';
$includeChartJs = true;
require ROOT_PATH . '/includes/header.php';
?>

<!-- 4 Thẻ KPI hôm nay -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Thực thu hôm nay</div>
                <div class="fs-4 fw-bold text-success mt-1"><?= e(formatVND($tongThucThuHomNay)) ?></div>
                <div class="small text-muted mt-1">
                    TM: <?= e(formatVND($thucThuTm)) ?> &bull; CK: <?= e(formatVND($thucThuCk)) ?>
                </div>
                <div class="text-muted" style="font-size: 0.75rem;">(Không tính tiền tặng khuyến mãi)</div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Máy đang sử dụng</div>
                <div class="fs-4 fw-bold text-primary mt-1">
                    <?= (int) $mayStats['dang_su_dung'] ?> / <?= (int) $mayStats['tong_hoat_dong'] ?> máy
                </div>
                <div class="small text-muted mt-1">
                    Bảo trì: <?= (int) $mayStats['bao_tri'] ?> &bull; Tổng: <?= (int) $mayStats['tong_may'] ?> máy
                </div>
                <a href="<?= e(url('staff/so_do_may.php')) ?>" class="small text-decoration-none">Xem sơ đồ máy &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Đơn dịch vụ chờ duyệt</div>
                <div class="fs-4 fw-bold <?= $soDonCho > 0 ? 'text-danger' : 'text-dark' ?> mt-1">
                    <?= $soDonCho ?> đơn
                </div>
                <div class="small text-muted mt-1">
                    SP sắp hết hàng: <strong class="<?= count($lowStockProducts) > 0 ? 'text-danger' : '' ?>"><?= count($lowStockProducts) ?></strong>
                </div>
                <a href="<?= e(url('staff/don_hang.php')) ?>" class="small text-decoration-none">Xử lý đơn hàng &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Ca đang mở &amp; Phiên treo</div>
                <div class="fs-4 fw-bold text-info-emphasis mt-1">
                    <?= count($openShifts) ?> ca đang mở
                </div>
                <div class="small mt-1">
                    Phiên nghi treo:
                    <strong class="<?= count($canhBaoTreo) > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= count($canhBaoTreo) ?> cảnh báo
                    </strong>
                </div>
                <a href="<?= e(url('admin/lich_su_ca.php')) ?>" class="small text-decoration-none">Xem lịch sử ca &rarr;</a>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Biểu đồ doanh thu 7 ngày -->
    <div class="col-12 col-xl-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-bar-chart-line me-2 text-primary"></i>Thực thu 7 ngày gần nhất (Tiền mặt vs Chuyển khoản)
                </h2>
                <a href="<?= e(url('admin/bao_cao_doanh_thu.php')) ?>" class="btn btn-sm btn-outline-primary">
                    Báo cáo chi tiết
                </a>
            </div>
            <div class="card-body">
                <canvas id="chart7Days" height="120"></canvas>
            </div>
        </div>
    </div>

    <!-- Cảnh báo phiên treo + Ca đang mở -->
    <div class="col-12 col-xl-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-exclamation-triangle me-2 text-danger"></i>Cảnh báo phiên nghi bị treo
                </h2>
            </div>
            <div class="card-body">
                <?php if ($canhBaoTreo === []): ?>
                    <div class="text-success small"><i class="bi bi-check-circle me-1"></i>Không có phiên chơi nào bất thường.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($canhBaoTreo as $warn): ?>
                            <li class="list-group-item px-0 text-danger">
                                <i class="bi bi-pc-display me-1"></i><?= e($warn['message']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-clock me-2 text-success"></i>Ca làm việc đang mở
                </h2>
            </div>
            <div class="card-body p-0">
                <?php if ($openShifts === []): ?>
                    <div class="p-3 text-muted small">Hiện chưa có nhân viên nào mở ca.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($openShifts as $ca): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold"><?= e($ca['ho_ten']) ?> (<code><?= e($ca['ten_dang_nhap']) ?></code>)</div>
                                    <div class="text-muted">Mở lúc: <?= e(formatDateTime($ca['thoi_gian_mo'], 'H:i d/m')) ?></div>
                                </div>
                                <span class="badge text-bg-light border">Đầu ca: <?= e(formatVND($ca['tien_dau_ca'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Danh sách sản phẩm sắp hết hàng -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold">
            <i class="bi bi-box-seam me-2 text-warning"></i>Sản phẩm sắp hết hàng (Tồn &le; Ngưỡng cảnh báo)
        </h2>
        <a href="<?= e(url('admin/san_pham_kho.php')) ?>" class="btn btn-sm btn-outline-secondary">Quản lý kho</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Sản phẩm</th>
                    <th class="text-center">Tồn kho hiện tại</th>
                    <th class="text-center">Ngưỡng cảnh báo</th>
                    <th class="text-center">Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($lowStockProducts === []): ?>
                    <tr>
                        <td colspan="4" class="text-center text-success py-3 small">
                            <i class="bi bi-check-circle me-1"></i>Tất cả sản phẩm đều đủ tồn kho.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lowStockProducts as $sp): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($sp['ten_san_pham']) ?></td>
                            <td class="text-center fw-bold text-danger"><?= (int) $sp['ton_kho'] ?></td>
                            <td class="text-center"><?= (int) $sp['nguong_canh_bao'] ?></td>
                            <td class="text-center">
                                <span class="badge <?= $sp['trang_thai'] === 'dang_ban' ? 'text-bg-danger' : 'text-bg-secondary' ?>">
                                    <?= (int) $sp['ton_kho'] === 0 ? 'Hết hàng' : 'Sắp hết' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$labelsJson = json_encode($chartLabels, JSON_UNESCAPED_UNICODE);
$tmJson = json_encode($chartTm);
$ckJson = json_encode($chartCk);

$extraScripts = <<<HTML
<script>
(function () {
    const ctx = document.getElementById('chart7Days');
    if (!ctx || typeof Chart === 'undefined') return;
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: {$labelsJson},
            datasets: [
                {
                    label: 'Tiền mặt',
                    data: {$tmJson},
                    backgroundColor: 'rgba(25, 135, 84, 0.8)'
                },
                {
                    label: 'Chuyển khoản',
                    data: {$ckJson},
                    backgroundColor: 'rgba(13, 110, 253, 0.8)'
                }
            ]
        },
        options: {
            responsive: true,
            scales: {
                x: { stacked: true },
                y: {
                    stacked: true,
                    beginAtZero: true,
                    ticks: {
                        callback: function (v) {
                            return new Intl.NumberFormat('vi-VN').format(v) + ' đ';
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            return ctx.dataset.label + ': ' + new Intl.NumberFormat('vi-VN').format(ctx.parsed.y) + ' đ';
                        }
                    }
                }
            }
        }
    });
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
