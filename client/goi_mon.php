<?php
require_once dirname(__DIR__) . '/bootstrap.php';

// Bắt buộc định danh máy trạm qua session đã bind bởi ?pc_token=...
$may = requireClientMachine($pdo);
$mayId = (int) $may['id'];

$stmtPhien = $pdo->prepare(
    "SELECT p.*, hv.ten_dang_nhap AS hv_username, hv.ho_ten AS hv_ho_ten, hv.so_du_thuc, hv.so_du_km
     FROM phien_choi p
     LEFT JOIN hoi_vien hv ON hv.id = p.hoi_vien_id
     WHERE p.may_id = ? AND p.trang_thai = 'dang_choi'
     LIMIT 1"
);
$stmtPhien->execute([$mayId]);
$phien = $stmtPhien->fetch();

if ($may['trang_thai'] === 'bao_tri' || !$phien) {
    setFlash('warning', 'Máy hiện chưa mở phiên chơi, không thể gọi món.');
    redirect('client/index.php');
}

$isHoiVien = $phien['loai_khach'] === 'hoi_vien';
$orderKhoService = new OrderKhoService($pdo);

if (isPost()) {
    requireCsrf();

    $qtyMap = $_POST['qty'] ?? [];
    $hinhThucTt = (string) ($_POST['hinh_thuc_tt'] ?? 'cong_vao_phien');
    $ghiChu = trim((string) ($_POST['ghi_chu'] ?? ''));

    try {
        $allowedMethods = $isHoiVien ? ['cong_vao_phien', 'tru_tai_khoan'] : ['cong_vao_phien'];
        if (!in_array($hinhThucTt, $allowedMethods, true)) {
            throw new InvalidArgumentException('Hình thức thanh toán không hợp lệ cho phiên chơi hiện tại.');
        }

        $items = [];
        if (is_array($qtyMap)) {
            foreach ($qtyMap as $spId => $qty) {
                if ((int) $qty > 0) {
                    $items[] = [
                        'san_pham_id' => (int) $spId,
                        'so_luong'    => (int) $qty,
                    ];
                }
            }
        }

        $donId = $orderKhoService->taoDonHang(
            $items,
            $hinhThucTt,
            $mayId,
            (int) $phien['id'],
            $isHoiVien ? (int) $phien['hoi_vien_id'] : null,
            (int) $phien['ca_mo_id'],
            null,
            $ghiChu
        );

        setFlash('success', 'Đã gửi đơn hàng #' . $donId . ' tới quầy thu ngân! Vui lòng theo dõi tiến trình bên dưới.');
        redirect('client/goi_mon.php');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('client/goi_mon.php');
    }
}

$products = $orderKhoService->danhSachSanPham(true);

$stmtMyOrders = $pdo->prepare(
    'SELECT * FROM don_hang WHERE phien_choi_id = ? ORDER BY id DESC'
);
$stmtMyOrders->execute([(int) $phien['id']]);
$myOrders = $stmtMyOrders->fetchAll();

$itemsByOrder = [];
if ($myOrders !== []) {
    $ids = array_map(static fn($r) => (int) $r['id'], $myOrders);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmtCt = $pdo->prepare("SELECT * FROM chi_tiet_don WHERE don_hang_id IN ($ph) ORDER BY id ASC");
    $stmtCt->execute($ids);
    foreach ($stmtCt->fetchAll() as $ct) {
        $itemsByOrder[(int) $ct['don_hang_id']][] = $ct;
    }
}

$danhMucMap = [
    'do_an'     => 'Đồ ăn',
    'nuoc_uong' => 'Nước uống',
    'the_game'  => 'Thẻ game',
    'khac'      => 'Khác',
];

$tenQuan = getSetting('ten_quan', APP_NAME, $pdo);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gọi món - <?= e($may['ten_may']) ?> - <?= e($tenQuan) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #090d16;
            color: #f8fafc;
            min-height: 100vh;
            font-size: 1.03rem;
        }
        .menu-card {
            background-color: #162033;
            border: 1px solid rgba(148, 163, 184, 0.25);
            border-radius: 0.9rem;
        }
        .step-pill {
            font-size: 0.78rem;
            padding: 0.25rem 0.55rem;
            border-radius: 999px;
        }
    </style>
</head>
<body class="p-3 p-md-4">
    <div class="container" style="max-width: 1120px;">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h1 class="h3 fw-bold text-white mb-0">
                    <i class="bi bi-cup-straw me-2 text-info"></i>Gọi đồ ăn &amp; nước uống &mdash; <?= e($may['ten_may']) ?>
                </h1>
                <small class="text-light-emphasis">
                    Khách: <?= $isHoiVien ? e($phien['hv_ho_ten'] . ' (' . $phien['hv_username'] . ')') : 'Khách vãng lai' ?>
                </small>
            </div>
            <a href="<?= e(url('client/index.php')) ?>" class="btn btn-outline-light fw-semibold">
                <i class="bi bi-arrow-left me-1"></i>Quay lại màn hình máy
            </a>
        </div>

        <?= renderFlash() ?>

        <form method="post" action="<?= e(url('client/goi_mon.php')) ?>">
            <?= csrfField() ?>

            <div class="row g-4">
                <div class="col-12 col-lg-8">
                    <?php if ($products === []): ?>
                        <div class="alert alert-warning">Hiện tại chưa có món nào còn hàng.</div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($products as $sp): ?>
                                <div class="col-12 col-sm-6">
                                    <div class="card menu-card h-100 p-3">
                                        <div class="d-flex gap-3">
                                            <?php if (!empty($sp['hinh_anh'])): ?>
                                                <img src="<?= e(url((string) $sp['hinh_anh'])) ?>"
                                                     alt="<?= e($sp['ten_san_pham']) ?>"
                                                     class="rounded object-fit-cover flex-shrink-0"
                                                     style="width: 80px; height: 80px;">
                                            <?php else: ?>
                                                <div class="bg-dark rounded d-flex align-items-center justify-content-center text-secondary flex-shrink-0"
                                                     style="width: 80px; height: 80px;">
                                                    <i class="bi bi-cup-hot fs-2"></i>
                                                </div>
                                            <?php endif; ?>

                                            <div class="flex-grow-1 min-w-0">
                                                <div class="fw-bold text-white fs-6 text-truncate"><?= e($sp['ten_san_pham']) ?></div>
                                                <div class="small text-light-emphasis"><?= e($danhMucMap[$sp['danh_muc']] ?? $sp['danh_muc']) ?> &bull; Còn <?= (int) $sp['ton_kho'] ?></div>
                                                <div class="fw-bold text-warning fs-5 mt-1"><?= e(formatVND($sp['gia_ban'])) ?></div>
                                            </div>
                                        </div>

                                        <div class="mt-3 d-flex align-items-center justify-content-between">
                                            <label class="small text-light-emphasis mb-0 fw-semibold">Số lượng:</label>
                                            <div class="input-group" style="width: 145px;">
                                                <button type="button" class="btn btn-outline-light fw-bold btn-qty-minus">-</button>
                                                <input type="number"
                                                       name="qty[<?= (int) $sp['id'] ?>]"
                                                       class="form-control text-center fw-bold bg-dark text-white border-secondary client-qty-input"
                                                       data-name="<?= e($sp['ten_san_pham']) ?>"
                                                       data-price="<?= e((string) ((float) $sp['gia_ban'])) ?>"
                                                       min="0"
                                                       max="<?= (int) $sp['ton_kho'] ?>"
                                                       value="0">
                                                <button type="button" class="btn btn-outline-light fw-bold btn-qty-plus">+</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="card menu-card p-4 mb-4">
                        <h2 class="h5 fw-bold text-white mb-3"><i class="bi bi-cart3 me-2 text-info"></i>Giỏ hàng của bạn</h2>
                        <ul class="list-unstyled mb-3" id="cartList">
                            <li class="text-secondary fst-italic">Chưa chọn món nào.</li>
                        </ul>
                        <div class="d-flex justify-content-between border-top border-secondary border-opacity-25 pt-3 mb-3">
                            <span class="fw-bold fs-6">Tổng cộng:</span>
                            <strong class="fs-4 text-warning" id="cartTotal">0 đ</strong>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Hình thức thanh toán</label>
                            <select name="hinh_thuc_tt" class="form-select bg-dark text-white border-secondary">
                                <option value="cong_vao_phien">Cộng vào phiên chơi (trả lúc tắt máy)</option>
                                <?php if ($isHoiVien): ?>
                                    <option value="tru_tai_khoan">Trừ ngay vào tài khoản hội viên</option>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Ghi chú món (tùy chọn)</label>
                            <input type="text" name="ghi_chu" class="form-control bg-dark text-white border-secondary" maxlength="255" placeholder="VD: Ít đá, không hành...">
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold" id="btnSubmitOrder" disabled>
                            <i class="bi bi-send me-1"></i>Gửi đơn hàng
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <!-- Trạng thái đơn hàng 3 bước trực quan -->
        <div class="card menu-card p-4 mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h2 class="h5 fw-bold text-white mb-0"><i class="bi bi-receipt me-2 text-warning"></i>Theo dõi đơn đã gọi trong phiên</h2>
                <small class="text-info"><i class="bi bi-arrow-repeat me-1"></i>Tự động cập nhật tiến trình mỗi 10 giây</small>
            </div>
            <?php if ($myOrders === []): ?>
                <div class="text-secondary">Bạn chưa gọi đơn nào trong phiên chơi này.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-dark align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Mã đơn</th>
                                <th>Món đã gọi</th>
                                <th class="text-end">Tổng tiền</th>
                                <th class="text-center" style="min-width: 320px;">Tiến trình phục vụ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myOrders as $o): ?>
                                <?php
                                $oid = (int) $o['id'];
                                $parts = [];
                                foreach ($itemsByOrder[$oid] ?? [] as $ct) {
                                    $parts[] = e($ct['ten_mon_snapshot']) . ' x' . (int) $ct['so_luong'];
                                }
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold">#<?= $oid ?></div>
                                        <small class="text-secondary"><?= e(formatDateTime($o['created_at'], 'H:i:s')) ?></small>
                                    </td>
                                    <td><?= implode(', ', $parts) ?></td>
                                    <td class="text-end fw-bold text-warning"><?= e(formatVND($o['tong_tien'])) ?></td>
                                    <td class="text-center" data-order-progress-wrap="<?= $oid ?>" data-status="<?= e($o['trang_thai']) ?>">
                                        <?php if ($o['trang_thai'] === 'da_huy'): ?>
                                            <span class="badge bg-secondary step-pill">Đã hủy</span>
                                        <?php else: ?>
                                            <?php
                                            $st = $o['trang_thai'];
                                            $s1 = 'bg-success text-white';
                                            $s2 = in_array($st, ['dang_lam', 'da_giao'], true) ? 'bg-primary text-white' : 'bg-dark text-secondary border border-secondary';
                                            $s3 = $st === 'da_giao' ? 'bg-success text-white' : 'bg-dark text-secondary border border-secondary';
                                            ?>
                                            <div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-center">
                                                <span class="badge step-pill <?= $s1 ?>">1. Đã nhận</span>
                                                <i class="bi bi-chevron-right text-secondary small"></i>
                                                <span class="badge step-pill <?= $s2 ?>">2. Đang làm</span>
                                                <i class="bi bi-chevron-right text-secondary small"></i>
                                                <span class="badge step-pill <?= $s3 ?>">3. Đã giao</span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    (function () {
        const inputs = document.querySelectorAll('.client-qty-input');
        const cartList = document.getElementById('cartList');
        const cartTotal = document.getElementById('cartTotal');
        const btnSubmit = document.getElementById('btnSubmitOrder');
        const heartbeatUrl = <?= json_encode(url('api/heartbeat.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const clientIndexUrl = <?= json_encode(url('client/index.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

        function formatVnd(n) {
            return new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' đ';
        }

        function updateCart() {
            let total = 0;
            let count = 0;
            cartList.innerHTML = '';

            inputs.forEach(function (inp) {
                const max = parseInt(inp.max || '999', 10);
                let q = Math.max(0, parseInt(inp.value || '0', 10) || 0);
                if (q > max) {
                    q = max;
                    inp.value = q;
                }
                if (q > 0) {
                    count++;
                    const price = parseFloat(inp.dataset.price || '0') || 0;
                    const sub = q * price;
                    total += sub;
                    const li = document.createElement('li');
                    li.className = 'd-flex justify-content-between mb-1';
                    li.innerHTML = '<span></span><strong class="text-light"></strong>';
                    li.children[0].textContent = (inp.dataset.name || '') + ' x' + q;
                    li.children[1].textContent = formatVnd(sub);
                    cartList.appendChild(li);
                }
            });

            if (count === 0) {
                const li = document.createElement('li');
                li.className = 'text-secondary fst-italic';
                li.textContent = 'Chưa chọn món nào.';
                cartList.appendChild(li);
            }

            cartTotal.textContent = formatVnd(total);
            btnSubmit.disabled = count === 0;
        }

        document.querySelectorAll('.btn-qty-minus').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const inp = this.parentElement.querySelector('.client-qty-input');
                if (!inp) return;
                inp.value = Math.max(0, (parseInt(inp.value || '0', 10) || 0) - 1);
                updateCart();
            });
        });

        document.querySelectorAll('.btn-qty-plus').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const inp = this.parentElement.querySelector('.client-qty-input');
                if (!inp) return;
                const max = parseInt(inp.max || '999', 10);
                inp.value = Math.min(max, (parseInt(inp.value || '0', 10) || 0) + 1);
                updateCart();
            });
        });

        inputs.forEach(function (inp) {
            inp.addEventListener('input', updateCart);
        });
        updateCart();

        function renderProgressCell(cell, st) {
            if (!cell || cell.dataset.status === st) return;
            cell.dataset.status = st;
            if (st === 'da_huy') {
                cell.innerHTML = '<span class="badge bg-secondary step-pill">Đã hủy</span>';
                return;
            }
            const s2 = (st === 'dang_lam' || st === 'da_giao') ? 'bg-primary text-white' : 'bg-dark text-secondary border border-secondary';
            const s3 = (st === 'da_giao') ? 'bg-success text-white' : 'bg-dark text-secondary border border-secondary';
            cell.innerHTML =
                '<div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-center">' +
                    '<span class="badge step-pill bg-success text-white">1. Đã nhận</span>' +
                    '<i class="bi bi-chevron-right text-secondary small"></i>' +
                    '<span class="badge step-pill ' + s2 + '">2. Đang làm</span>' +
                    '<i class="bi bi-chevron-right text-secondary small"></i>' +
                    '<span class="badge step-pill ' + s3 + '">3. Đã giao</span>' +
                '</div>';
        }

        // Duy trì heartbeat và cập nhật tiến trình đơn hàng real-time
        setInterval(async function () {
            try {
                const res = await fetch(heartbeatUrl, { headers: { 'Accept': 'application/json' } });
                if (res.status === 401) {
                    window.location.href = clientIndexUrl;
                    return;
                }
                if (!res.ok) return;
                const json = await res.json();
                if (!json.ok || !json.data) return;

                if (json.data.locked) {
                    window.location.href = clientIndexUrl;
                    return;
                }

                const orders = json.data.my_orders || [];
                orders.forEach(function (o) {
                    const cell = document.querySelector('[data-order-progress-wrap="' + o.id + '"]');
                    if (cell) {
                        renderProgressCell(cell, o.trang_thai);
                    }
                });
            } catch (e) {}
        }, 10000);
    })();
    </script>
</body>
</html>