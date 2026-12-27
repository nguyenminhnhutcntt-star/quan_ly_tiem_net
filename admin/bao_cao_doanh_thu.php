<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');

$tuNgay = trim((string) ($_GET['tu_ngay'] ?? date('Y-m-d', strtotime('-29 days'))));
$denNgay = trim((string) ($_GET['den_ngay'] ?? date('Y-m-d')));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuNgay)) {
    $tuNgay = date('Y-m-d', strtotime('-29 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $denNgay)) {
    $denNgay = date('Y-m-d');
}
if ($tuNgay > $denNgay) {
    [$tuNgay, $denNgay] = [$denNgay, $tuNgay];
}

// 1. Tổng hợp thực thu theo ngày từ giao_dich (CHỈ tính tien_mat & chuyen_khoan)
$stmtGdDaily = $pdo->prepare(
    "SELECT DATE(created_at) AS ngay,
            COALESCE(SUM(CASE WHEN phuong_thuc IN ('tien_mat', 'chuyen_khoan') AND loai = 'nap_tien' THEN so_tien ELSE 0 END), 0) AS nap_hoi_vien,
            COALESCE(SUM(CASE WHEN phuong_thuc IN ('tien_mat', 'chuyen_khoan') AND loai = 'tien_gio' THEN so_tien ELSE 0 END), 0) AS thu_tien_gio,
            COALESCE(SUM(CASE WHEN phuong_thuc IN ('tien_mat', 'chuyen_khoan') AND loai = 'do_an' THEN so_tien ELSE 0 END), 0) AS thu_do_an,
            COALESCE(SUM(CASE WHEN phuong_thuc IN ('tien_mat', 'chuyen_khoan') AND loai = 'hoan_tien' THEN so_tien ELSE 0 END), 0) AS hoan_tien,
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
     WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY DATE(created_at)
     ORDER BY ngay ASC"
);
$stmtGdDaily->execute([$tuNgay, $denNgay]);
$gdByDate = [];
foreach ($stmtGdDaily->fetchAll() as $row) {
    $gdByDate[(string) $row['ngay']] = $row;
}

// 2. Doanh số tiền giờ tiêu dùng theo ngày từ phien_choi đã kết thúc
$stmtPhienDaily = $pdo->prepare(
    "SELECT DATE(gio_ket_thuc) AS ngay,
            COALESCE(SUM(tien_gio), 0) AS doanh_so_gio
     FROM phien_choi
     WHERE trang_thai = 'da_ket_thuc'
       AND DATE(gio_ket_thuc) BETWEEN ? AND ?
     GROUP BY DATE(gio_ket_thuc)"
);
$stmtPhienDaily->execute([$tuNgay, $denNgay]);
$phienByDate = [];
foreach ($stmtPhienDaily->fetchAll() as $row) {
    $phienByDate[(string) $row['ngay']] = (float) $row['doanh_so_gio'];
}

// 3. Doanh thu & Lãi gộp đồ ăn (F&B) theo ngày từ chi_tiet_don của đơn da_giao
$stmtFbDaily = $pdo->prepare(
    "SELECT DATE(dh.created_at) AS ngay,
            COALESCE(SUM(ct.thanh_tien), 0) AS doanh_thu_fb,
            COALESCE(SUM(ct.thanh_tien - (ct.gia_von_snapshot * ct.so_luong)), 0) AS lai_gop_fb
     FROM chi_tiet_don ct
     INNER JOIN don_hang dh ON dh.id = ct.don_hang_id
     WHERE dh.trang_thai = 'da_giao'
       AND DATE(dh.created_at) BETWEEN ? AND ?
     GROUP BY DATE(dh.created_at)"
);
$stmtFbDaily->execute([$tuNgay, $denNgay]);
$fbByDate = [];
foreach ($stmtFbDaily->fetchAll() as $row) {
    $fbByDate[(string) $row['ngay']] = $row;
}

// Xây dựng bảng chi tiết theo từng ngày trong khoảng lọc
$dailyRows = [];
$totals = [
    'nap_hoi_vien' => 0.0,
    'thu_tien_gio' => 0.0,
    'thu_do_an'    => 0.0,
    'hoan_tien'    => 0.0,
    'thuc_thu_tm'  => 0.0,
    'thuc_thu_ck'  => 0.0,
    'tong_thuc_thu'=> 0.0,
    'doanh_so_gio' => 0.0,
    'doanh_thu_fb' => 0.0,
    'lai_gop_fb'   => 0.0,
];

$curDt = new DateTime($tuNgay);
$endDt = new DateTime($denNgay);
while ($curDt <= $endDt) {
    $d = $curDt->format('Y-m-d');
    $gd = $gdByDate[$d] ?? [];
    $fb = $fbByDate[$d] ?? [];

    $napHv = (float) ($gd['nap_hoi_vien'] ?? 0);
    $thuGio = (float) ($gd['thu_tien_gio'] ?? 0);
    $thuDoAn = (float) ($gd['thu_do_an'] ?? 0);
    $hoanTien = (float) ($gd['hoan_tien'] ?? 0);
    $tm = (float) ($gd['thuc_thu_tm'] ?? 0);
    $ck = (float) ($gd['thuc_thu_ck'] ?? 0);
    $tongTt = $tm + $ck;
    $dsGio = (float) ($phienByDate[$d] ?? 0);
    $dtFb = (float) ($fb['doanh_thu_fb'] ?? 0);
    $lgFb = (float) ($fb['lai_gop_fb'] ?? 0);

    $dailyRows[] = [
        'ngay'         => $d,
        'nap_hoi_vien' => $napHv,
        'thu_tien_gio' => $thuGio,
        'thu_do_an'    => $thuDoAn,
        'hoan_tien'    => $hoanTien,
        'thuc_thu_tm'  => $tm,
        'thuc_thu_ck'  => $ck,
        'tong_thuc_thu'=> $tongTt,
        'doanh_so_gio' => $dsGio,
        'doanh_thu_fb' => $dtFb,
        'lai_gop_fb'   => $lgFb,
    ];

    $totals['nap_hoi_vien'] += $napHv;
    $totals['thu_tien_gio'] += $thuGio;
    $totals['thu_do_an']    += $thuDoAn;
    $totals['hoan_tien']    += $hoanTien;
    $totals['thuc_thu_tm']  += $tm;
    $totals['thuc_thu_ck']  += $ck;
    $totals['tong_thuc_thu']+= $tongTt;
    $totals['doanh_so_gio'] += $dsGio;
    $totals['doanh_thu_fb'] += $dtFb;
    $totals['lai_gop_fb']   += $lgFb;

    $curDt->modify('+1 day');
}

// Xuất Excel (CSV UTF-8 BOM) ngay nếu có ?export=csv
if (($_GET['export'] ?? '') === 'csv') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $filename = 'bao_cao_doanh_thu_' . $tuNgay . '_den_' . $denNgay . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Ngày',
        'Thực thu Nạp hội viên (VNĐ)',
        'Thực thu Tiền giờ (VNĐ)',
        'Thực thu Đồ ăn (VNĐ)',
        'Hoàn tiền (VNĐ)',
        'Thực thu Tiền mặt (VNĐ)',
        'Thực thu Chuyển khoản (VNĐ)',
        'Tổng Thực Thu (VNĐ)',
        'Doanh số Tiêu dùng Giờ chơi (VNĐ)',
        'Doanh thu F&B (VNĐ)',
        'Lãi gộp F&B (VNĐ)',
    ]);

    foreach ($dailyRows as $r) {
        fputcsv($out, [
            $r['ngay'],
            (int) round($r['nap_hoi_vien']),
            (int) round($r['thu_tien_gio']),
            (int) round($r['thu_do_an']),
            (int) round($r['hoan_tien']),
            (int) round($r['thuc_thu_tm']),
            (int) round($r['thuc_thu_ck']),
            (int) round($r['tong_thuc_thu']),
            (int) round($r['doanh_so_gio']),
            (int) round($r['doanh_thu_fb']),
            (int) round($r['lai_gop_fb']),
        ]);
    }

    fputcsv($out, [
        'TỔNG CỘNG',
        (int) round($totals['nap_hoi_vien']),
        (int) round($totals['thu_tien_gio']),
        (int) round($totals['thu_do_an']),
        (int) round($totals['hoan_tien']),
        (int) round($totals['thuc_thu_tm']),
        (int) round($totals['thuc_thu_ck']),
        (int) round($totals['tong_thuc_thu']),
        (int) round($totals['doanh_so_gio']),
        (int) round($totals['doanh_thu_fb']),
        (int) round($totals['lai_gop_fb']),
    ]);

    fclose($out);
    exit;
}

// 4. Thông số tham khảo phần khuyến mãi (KHÔNG tính vào thực thu)
$stmtKmRef = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN loai = 'tang_khuyen_mai' THEN so_tien ELSE 0 END), 0) AS tong_tang_km,
        COALESCE(SUM(CASE WHEN phuong_thuc = 'so_du_km' AND loai IN ('tien_gio', 'do_an') THEN so_tien ELSE 0 END), 0) AS tieu_dung_bang_km
     FROM giao_dich
     WHERE DATE(created_at) BETWEEN ? AND ?"
);
$stmtKmRef->execute([$tuNgay, $denNgay]);
$kmRef = $stmtKmRef->fetch() ?: ['tong_tang_km' => 0, 'tieu_dung_bang_km' => 0];

// 5. Top 5 máy doanh thu cao nhất
$stmtTopMay = $pdo->prepare(
    "SELECT m.ten_may, COALESCE(SUM(p.tong_thanh_toan), 0) AS doanh_thu, COUNT(p.id) AS so_phien
     FROM phien_choi p
     INNER JOIN may m ON m.id = p.may_id
     WHERE p.trang_thai = 'da_ket_thuc'
       AND DATE(p.gio_ket_thuc) BETWEEN ? AND ?
     GROUP BY m.id, m.ten_may
     ORDER BY doanh_thu DESC
     LIMIT 5"
);
$stmtTopMay->execute([$tuNgay, $denNgay]);
$topMayRows = $stmtTopMay->fetchAll();

// 6. Mật độ lượt mở máy theo khung giờ 0h-23h
$stmtHours = $pdo->prepare(
    "SELECT HOUR(gio_bat_dau) AS gio, COUNT(*) AS so_luot
     FROM phien_choi
     WHERE DATE(gio_bat_dau) BETWEEN ? AND ?
     GROUP BY HOUR(gio_bat_dau)"
);
$stmtHours->execute([$tuNgay, $denNgay]);
$hourMap = array_fill(0, 24, 0);
foreach ($stmtHours->fetchAll() as $hr) {
    $hourMap[(int) $hr['gio']] = (int) $hr['so_luot'];
}

$pageTitle = 'Báo cáo doanh thu';
$activeMenu = 'bao_cao_doanh_thu';
$includeChartJs = true;
require ROOT_PATH . '/includes/header.php';
?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Từ ngày</label>
                <input type="date" name="tu_ngay" class="form-control form-control-sm" value="<?= e($tuNgay) ?>" required>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-medium mb-1">Đến ngày</label>
                <input type="date" name="den_ngay" class="form-control form-control-sm" value="<?= e($denNgay) ?>" required>
            </div>
            <div class="col-12 col-md-6 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-funnel me-1"></i>Xem báo cáo
                </button>
                <a href="<?= e(url('admin/bao_cao_doanh_thu.php')) ?>" class="btn btn-sm btn-outline-secondary">30 ngày gần nhất</a>
                <a href="<?= e(url('admin/bao_cao_doanh_thu.php?export=csv&tu_ngay=' . urlencode($tuNgay) . '&den_ngay=' . urlencode($denNgay))) ?>"
                   class="btn btn-sm btn-success ms-md-auto">
                    <i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel (CSV UTF-8)
                </a>
            </div>
        </form>
    </div>
</div>

<!-- 2 Góc nhìn doanh thu -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100 border-top border-4 border-success">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-bold text-success">
                    <i class="bi bi-cash-stack me-2"></i>Góc nhìn 1: Tổng Thực Thu (Dòng tiền vào)
                </h2>
            </div>
            <div class="card-body">
                <div class="fs-3 fw-bold text-success mb-3"><?= e(formatVND($totals['tong_thuc_thu'])) ?></div>
                <table class="table table-sm mb-0 small">
                    <tr>
                        <td>Nạp tiền hội viên (TM + CK)</td>
                        <td class="text-end fw-semibold"><?= e(formatVND($totals['nap_hoi_vien'])) ?></td>
                    </tr>
                    <tr>
                        <td>Thu tiền giờ vãng lai / thu thêm (TM + CK)</td>
                        <td class="text-end fw-semibold"><?= e(formatVND($totals['thu_tien_gio'])) ?></td>
                    </tr>
                    <tr>
                        <td>Bán đồ ăn / nước uống (TM + CK)</td>
                        <td class="text-end fw-semibold"><?= e(formatVND($totals['thu_do_an'])) ?></td>
                    </tr>
                    <tr>
                        <td>Hoàn tiền (trừ dòng tiền)</td>
                        <td class="text-end fw-semibold text-danger">- <?= e(formatVND($totals['hoan_tien'])) ?></td>
                    </tr>
                    <tr class="table-light">
                        <td class="fw-semibold">Chi tiết kênh thu</td>
                        <td class="text-end">
                            TM: <strong><?= e(formatVND($totals['thuc_thu_tm'])) ?></strong> |
                            CK: <strong><?= e(formatVND($totals['thuc_thu_ck'])) ?></strong>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100 border-top border-4 border-primary">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-bold text-primary">
                    <i class="bi bi-graph-up-arrow me-2"></i>Góc nhìn 2: Doanh số Tiêu dùng &amp; Lợi nhuận F&amp;B
                </h2>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <div class="p-3 bg-light rounded-2">
                            <div class="small text-muted">Doanh số giờ chơi</div>
                            <div class="fs-5 fw-bold text-primary"><?= e(formatVND($totals['doanh_so_gio'])) ?></div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 bg-light rounded-2">
                            <div class="small text-muted">Doanh thu &amp; Lãi gộp F&amp;B</div>
                            <div class="fs-5 fw-bold text-dark"><?= e(formatVND($totals['doanh_thu_fb'])) ?></div>
                            <div class="small text-success fw-semibold">Lãi gộp: <?= e(formatVND($totals['lai_gop_fb'])) ?></div>
                        </div>
                    </div>
                </div>
                <div class="alert alert-warning small mb-0 py-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Trong kỳ đã tặng KM: <strong><?= e(formatVND($kmRef['tong_tang_km'])) ?></strong>;
                    khách tiêu dùng bằng số dư KM: <strong><?= e(formatVND($kmRef['tieu_dung_bang_km'])) ?></strong>
                    (các khoản <code>so_du_km</code> này KHÔNG cộng vào Tổng Thực Thu).
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 3 Biểu đồ Chart.js -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h3 class="h6 mb-0 fw-semibold">1. Thực thu theo ngày (Tiền mặt vs Chuyển khoản)</h3>
            </div>
            <div class="card-body">
                <canvas id="chartDailyRevenue" height="95"></canvas>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h3 class="h6 mb-0 fw-semibold">2. Top 5 máy doanh thu cao nhất</h3>
            </div>
            <div class="card-body">
                <?php if ($topMayRows === []): ?>
                    <div class="text-muted small py-4 text-center">Chưa có phiên hoàn tất trong khoảng thời gian này.</div>
                <?php else: ?>
                    <canvas id="chartTopMay" height="190"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h3 class="h6 mb-0 fw-semibold">3. Mật độ lượt mở máy theo khung giờ (0h &ndash; 23h)</h3>
            </div>
            <div class="card-body">
                <canvas id="chartHourlyDensity" height="145"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Bảng số liệu chi tiết theo ngày -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h3 class="h6 mb-0 fw-semibold">Bảng tổng hợp chi tiết theo ngày</h3>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Ngày</th>
                    <th class="text-end">Nạp HV</th>
                    <th class="text-end">Thu giờ</th>
                    <th class="text-end">Thu đồ ăn</th>
                    <th class="text-end">Tiền mặt</th>
                    <th class="text-end">Chuyển khoản</th>
                    <th class="text-end">Tổng Thực Thu</th>
                    <th class="text-end">DS Giờ chơi</th>
                    <th class="text-end">Doanh thu F&amp;B</th>
                    <th class="text-end">Lãi gộp F&amp;B</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_reverse($dailyRows) as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= e(formatDateTime($r['ngay'], 'd/m/Y')) ?></td>
                        <td class="text-end"><?= e(formatVND($r['nap_hoi_vien'], false)) ?></td>
                        <td class="text-end"><?= e(formatVND($r['thu_tien_gio'], false)) ?></td>
                        <td class="text-end"><?= e(formatVND($r['thu_do_an'], false)) ?></td>
                        <td class="text-end"><?= e(formatVND($r['thuc_thu_tm'], false)) ?></td>
                        <td class="text-end"><?= e(formatVND($r['thuc_thu_ck'], false)) ?></td>
                        <td class="text-end fw-bold text-success"><?= e(formatVND($r['tong_thuc_thu'])) ?></td>
                        <td class="text-end text-primary"><?= e(formatVND($r['doanh_so_gio'], false)) ?></td>
                        <td class="text-end"><?= e(formatVND($r['doanh_thu_fb'], false)) ?></td>
                        <td class="text-end fw-semibold"><?= e(formatVND($r['lai_gop_fb'], false)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td>TỔNG CỘNG</td>
                    <td class="text-end"><?= e(formatVND($totals['nap_hoi_vien'], false)) ?></td>
                    <td class="text-end"><?= e(formatVND($totals['thu_tien_gio'], false)) ?></td>
                    <td class="text-end"><?= e(formatVND($totals['thu_do_an'], false)) ?></td>
                    <td class="text-end"><?= e(formatVND($totals['thuc_thu_tm'], false)) ?></td>
                    <td class="text-end"><?= e(formatVND($totals['thuc_thu_ck'], false)) ?></td>
                    <td class="text-end text-success"><?= e(formatVND($totals['tong_thuc_thu'])) ?></td>
                    <td class="text-end text-primary"><?= e(formatVND($totals['doanh_so_gio'], false)) ?></td>
                    <td class="text-end"><?= e(formatVND($totals['doanh_thu_fb'], false)) ?></td>
                    <td class="text-end"><?= e(formatVND($totals['lai_gop_fb'], false)) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php
$dailyLabelsJson = json_encode(array_map(static fn($r) => date('d/m', strtotime($r['ngay'])), $dailyRows));
$dailyTmJson = json_encode(array_map(static fn($r) => round($r['thuc_thu_tm']), $dailyRows));
$dailyCkJson = json_encode(array_map(static fn($r) => round($r['thuc_thu_ck']), $dailyRows));

$topMayLabelsJson = json_encode(array_map(static fn($r) => $r['ten_may'], $topMayRows), JSON_UNESCAPED_UNICODE);
$topMayDataJson = json_encode(array_map(static fn($r) => round((float) $r['doanh_thu']), $topMayRows));

$hourLabelsJson = json_encode(array_map(static fn($h) => sprintf('%02dh', $h), range(0, 23)));
$hourDataJson = json_encode(array_values($hourMap));

$extraScripts = <<<HTML
<script>
(function () {
    if (typeof Chart === 'undefined') return;
    const fmt = v => new Intl.NumberFormat('vi-VN').format(v) + ' đ';

    new Chart(document.getElementById('chartDailyRevenue'), {
        type: 'bar',
        data: {
            labels: {$dailyLabelsJson},
            datasets: [
                { label: 'Tiền mặt', data: {$dailyTmJson}, backgroundColor: 'rgba(25, 135, 84, 0.8)' },
                { label: 'Chuyển khoản', data: {$dailyCkJson}, backgroundColor: 'rgba(13, 110, 253, 0.8)' }
            ]
        },
        options: {
            responsive: true,
            scales: {
                x: { stacked: true },
                y: { stacked: true, beginAtZero: true, ticks: { callback: fmt } }
            }
        }
    });

    const topMayCanvas = document.getElementById('chartTopMay');
    if (topMayCanvas) {
        new Chart(topMayCanvas, {
            type: 'bar',
            data: {
                labels: {$topMayLabelsJson},
                datasets: [{
                    label: 'Doanh thu máy',
                    data: {$topMayDataJson},
                    backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#0dcaf0', '#6f42c1']
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true, ticks: { callback: fmt } } }
            }
        });
    }

    new Chart(document.getElementById('chartHourlyDensity'), {
        type: 'line',
        data: {
            labels: {$hourLabelsJson},
            datasets: [{
                label: 'Số lượt mở máy',
                data: {$hourDataJson},
                borderColor: '#fd7e14',
                backgroundColor: 'rgba(253, 126, 20, 0.15)',
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
