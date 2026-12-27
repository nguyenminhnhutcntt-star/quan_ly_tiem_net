<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole(['thu_ngan', 'admin']);
$ca = requireOpenShift($pdo, (int) $user['id']);
$orderKhoService = new OrderKhoService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'dang_lam') {
            $donId = (int) ($_POST['don_hang_id'] ?? 0);
            $orderKhoService->chuyenDangLam($donId, (int) $user['id']);
            setFlash('success', 'Đã tiếp nhận làm đơn hàng #' . $donId . '.');
            redirect('staff/don_hang.php');
        }

        if ($action === 'duyet_giao') {
            $donId = (int) ($_POST['don_hang_id'] ?? 0);
            $override = trim((string) ($_POST['override_hinh_thuc'] ?? ''));
            $overrideParam = $override !== '' ? $override : null;

            $orderKhoService->duyetGiaoDon($donId, (int) $user['id'], (int) $ca['id'], $overrideParam);
            setFlash('success', 'Đã duyệt & giao đơn hàng #' . $donId . '.');
            redirect('staff/don_hang.php');
        }

        if ($action === 'huy_don') {
            $donId = (int) ($_POST['don_hang_id'] ?? 0);
            $lyDo = (string) ($_POST['ly_do'] ?? '');

            $orderKhoService->huyDonHang($donId, (int) $user['id'], $lyDo);
            setFlash('success', 'Đã hủy đơn hàng #' . $donId . ' và hoàn trả tồn kho.');
            redirect('staff/don_hang.php');
        }

        if ($action === 'ban_le') {
            $qtyMap = $_POST['qty'] ?? [];
            $hinhThucTt = (string) ($_POST['hinh_thuc_tt'] ?? 'tien_mat');
            $ghiChu = (string) ($_POST['ghi_chu'] ?? '');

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

            $donId = $orderKhoService->banLeTaiQuay($items, $hinhThucTt, (int) $user['id'], (int) $ca['id'], null, $ghiChu);
            setFlash('success', 'Đã tạo và thanh toán đơn bán lẻ tại quầy #' . $donId . '.');
            redirect('staff/don_hang.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('staff/don_hang.php');
    }
}

$activeOrders = $pdo->query(
    "SELECT dh.*, m.ten_may, hv.ho_ten AS hv_ho_ten, hv.ten_dang_nhap AS hv_username, p.trang_thai AS phien_trang_thai
     FROM don_hang dh
     LEFT JOIN may m ON m.id = dh.may_id
     LEFT JOIN hoi_vien hv ON hv.id = dh.hoi_vien_id
     LEFT JOIN phien_choi p ON p.id = dh.phien_choi_id
     WHERE dh.trang_thai IN ('cho_duyet', 'dang_lam')
     ORDER BY FIELD(dh.trang_thai, 'cho_duyet', 'dang_lam'), dh.id ASC"
)->fetchAll();

$historyOrders = $pdo->query(
    "SELECT dh.*, m.ten_may, hv.ho_ten AS hv_ho_ten, hv.ten_dang_nhap AS hv_username, nv.ho_ten AS nv_duyet_ten
     FROM don_hang dh
     LEFT JOIN may m ON m.id = dh.may_id
     LEFT JOIN hoi_vien hv ON hv.id = dh.hoi_vien_id
     LEFT JOIN nhan_vien nv ON nv.id = dh.nhan_vien_duyet_id
     WHERE dh.trang_thai IN ('da_giao', 'da_huy')
     ORDER BY dh.id DESC
     LIMIT 50"
)->fetchAll();

$allOrderIds = array_merge(
    array_map(static fn($r) => (int) $r['id'], $activeOrders),
    array_map(static fn($r) => (int) $r['id'], $historyOrders)
);
$itemsByOrder = [];
if ($allOrderIds !== []) {
    $ph = implode(',', array_fill(0, count($allOrderIds), '?'));
    $stmtCt = $pdo->prepare("SELECT * FROM chi_tiet_don WHERE don_hang_id IN ($ph) ORDER BY id ASC");
    $stmtCt->execute($allOrderIds);
    foreach ($stmtCt->fetchAll() as $ct) {
        $itemsByOrder[(int) $ct['don_hang_id']][] = $ct;
    }
}

$availableProducts = $orderKhoService->danhSachSanPham(true);

$hinhThucMap = [
    'cong_vao_phien' => 'Cộng vào phiên chơi',
    'tru_tai_khoan'  => 'Trừ TK hội viên',
    'tien_mat'       => 'Tiền mặt',
    'chuyen_khoan'   => 'Chuyển khoản',
];

$pendingOnlyIds = [];
foreach ($activeOrders as $ao) {
    if ($ao['trang_thai'] === 'cho_duyet') {
        $pendingOnlyIds[] = (int) $ao['id'];
    }
}

$pageTitle = 'Đơn hàng dịch vụ';
$activeMenu = 'don_hang';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Quản lý Order Đồ ăn / Nước uống</h2>
        <small class="text-muted">Quy trình 3 bước: Chờ duyệt &rarr; Đang làm &rarr; Đã giao (tự động cập nhật mỗi 5 giây)</small>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalBanLe">
        <i class="bi bi-cart-plus me-1"></i>Bán lẻ tại quầy
    </button>
</div>

<div id="newOrderNotifyBanner" class="alert alert-info d-none d-flex justify-content-between align-items-center shadow-sm">
    <span><i class="bi bi-bell-fill me-1"></i>Có đơn hàng mới vừa được gửi từ máy trạm!</span>
    <a href="<?= e(url('staff/don_hang.php')) ?>" class="btn btn-sm btn-primary">Tải lại danh sách</a>
</div>

<!-- Đơn đang xử lý (Chờ duyệt + Đang làm) -->
<div class="card border-warning border-2 shadow-sm mb-4">
    <div class="card-header bg-warning-subtle py-3 d-flex justify-content-between align-items-center">
        <h3 class="h6 mb-0 fw-bold text-dark">
            <i class="bi bi-hourglass-split me-1 text-warning-emphasis"></i>
            Đơn hàng cần xử lý (<span id="pendingOrderCountLabel"><?= count($activeOrders) ?></span>)
        </h3>
    </div>
    <div class="card-body p-0">
        <?php if ($activeOrders === []): ?>
            <div class="text-center text-muted py-4">Hiện không có đơn hàng nào đang chờ xử lý.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã đơn</th>
                            <th>Máy / Khách</th>
                            <th>Danh sách món</th>
                            <th class="text-end">Tổng tiền</th>
                            <th>Thanh toán</th>
                            <th class="text-center">Trạng thái</th>
                            <th class="text-end" style="width: 310px;">Xử lý</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeOrders as $don): ?>
                            <?php
                            $did = (int) $don['id'];
                            $st = (string) $don['trang_thai'];
                            $sessionClosed = ($don['hinh_thuc_tt'] === 'cong_vao_phien' && $don['phien_trang_thai'] !== 'dang_choi');
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-bold">#<?= $did ?></div>
                                    <small class="text-muted"><?= e(formatDateTime($don['created_at'], 'H:i:s d/m')) ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($don['ten_may'] ?: 'Tại quầy') ?></div>
                                    <small class="text-muted">
                                        <?= $don['hv_ho_ten'] ? e($don['hv_ho_ten'] . ' (' . $don['hv_username'] . ')') : 'Khách vãng lai' ?>
                                    </small>
                                </td>
                                <td>
                                    <ul class="mb-0 ps-3 small">
                                        <?php foreach ($itemsByOrder[$did] ?? [] as $ct): ?>
                                            <li><?= e($ct['ten_mon_snapshot']) ?> &times; <strong><?= (int) $ct['so_luong'] ?></strong> (<?= e(formatVND($ct['thanh_tien'])) ?>)</li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <?php if (!empty($don['ghi_chu'])): ?>
                                        <div class="small text-muted fst-italic mt-1">Ghi chú: <?= e($don['ghi_chu']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold text-danger"><?= e(formatVND($don['tong_tien'])) ?></td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= e($hinhThucMap[$don['hinh_thuc_tt']] ?? $don['hinh_thuc_tt']) ?></span>
                                    <?php if ($sessionClosed): ?>
                                        <div class="small text-danger mt-1">Phiên chơi đã kết thúc!</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($st === 'dang_lam'): ?>
                                        <span class="badge text-bg-primary">Đang làm</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-warning">Chờ duyệt</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($st === 'cho_duyet'): ?>
                                        <form method="post" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="dang_lam">
                                            <input type="hidden" name="don_hang_id" value="<?= $did ?>">
                                            <button type="submit" class="btn btn-sm btn-primary" title="Báo cho khách là bếp đang chuẩn bị món">
                                                <i class="bi bi-fire me-1"></i>Nhận làm
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($sessionClosed): ?>
                                        <form method="post" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="duyet_giao">
                                            <input type="hidden" name="don_hang_id" value="<?= $did ?>">
                                            <input type="hidden" name="override_hinh_thuc" value="tien_mat">
                                            <button type="submit" class="btn btn-sm btn-success">Thu TM &amp; Giao</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="duyet_giao">
                                            <input type="hidden" name="don_hang_id" value="<?= $did ?>">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-check-lg me-1"></i>Giao món
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="post" class="d-inline" onsubmit="return confirm('Hủy đơn #<?= $did ?> và hoàn lại tồn kho?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="huy_don">
                                        <input type="hidden" name="don_hang_id" value="<?= $did ?>">
                                        <input type="hidden" name="ly_do" value="Thu ngân hủy đơn">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hủy đơn">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Lịch sử đơn hàng -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h3 class="h6 mb-0 fw-semibold"><i class="bi bi-journal-check me-2 text-primary"></i>Lịch sử đơn đã giao / đã hủy (50 đơn gần nhất)</h3>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Mã</th>
                    <th>Thời gian</th>
                    <th>Máy / Khách</th>
                    <th>Chi tiết món</th>
                    <th class="text-end">Tổng tiền</th>
                    <th>Thanh toán</th>
                    <th class="text-center">Trạng thái</th>
                    <th>Người duyệt</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($historyOrders === []): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Chưa có lịch sử đơn hàng.</td></tr>
                <?php else: ?>
                    <?php foreach ($historyOrders as $don): ?>
                        <?php $did = (int) $don['id']; ?>
                        <tr>
                            <td class="fw-semibold">#<?= $did ?></td>
                            <td class="small"><?= e(formatDateTime($don['created_at'], 'H:i d/m')) ?></td>
                            <td class="small">
                                <strong><?= e($don['ten_may'] ?: 'Tại quầy') ?></strong>
                                <div class="text-muted"><?= $don['hv_ho_ten'] ? e($don['hv_ho_ten']) : 'Vãng lai' ?></div>
                            </td>
                            <td class="small">
                                <?php
                                $parts = [];
                                foreach ($itemsByOrder[$did] ?? [] as $ct) {
                                    $parts[] = e($ct['ten_mon_snapshot']) . ' x' . (int) $ct['so_luong'];
                                }
                                echo implode(', ', $parts);
                                ?>
                            </td>
                            <td class="text-end fw-semibold"><?= e(formatVND($don['tong_tien'])) ?></td>
                            <td class="small"><?= e($hinhThucMap[$don['hinh_thuc_tt']] ?? $don['hinh_thuc_tt']) ?></td>
                            <td class="text-center">
                                <?php if ($don['trang_thai'] === 'da_giao'): ?>
                                    <span class="badge text-bg-success">Đã giao</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Đã hủy</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e($don['nv_duyet_ten'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Bán lẻ tại quầy -->
<div class="modal fade" id="modalBanLe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="ban_le">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-cart-plus me-2 text-primary"></i>Bán lẻ tại quầy</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <?php if ($availableProducts === []): ?>
                    <div class="alert alert-warning mb-0">Không có sản phẩm nào còn tồn kho để bán.</div>
                <?php else: ?>
                    <div class="table-responsive mb-3" style="max-height: 320px; overflow-y: auto;">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Sản phẩm</th>
                                    <th class="text-end">Đơn giá</th>
                                    <th class="text-center">Tồn</th>
                                    <th style="width: 110px;">Số lượng</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($availableProducts as $sp): ?>
                                    <tr>
                                        <td class="fw-medium"><?= e($sp['ten_san_pham']) ?></td>
                                        <td class="text-end"><?= e(formatVND($sp['gia_ban'])) ?></td>
                                        <td class="text-center"><?= (int) $sp['ton_kho'] ?></td>
                                        <td>
                                            <input type="number"
                                                   name="qty[<?= (int) $sp['id'] ?>]"
                                                   class="form-control form-control-sm ban-le-qty"
                                                   data-price="<?= e((string) ((float) $sp['gia_ban'])) ?>"
                                                   min="0"
                                                   max="<?= (int) $sp['ton_kho'] ?>"
                                                   value="0">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="p-3 bg-light rounded-2 mb-3 d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">Tổng tiền thanh toán:</span>
                        <strong class="fs-5 text-danger" id="banLeTotal">0 đ</strong>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label fw-medium">Hình thức thu tiền</label>
                            <select name="hinh_thuc_tt" class="form-select">
                                <option value="tien_mat">Tiền mặt</option>
                                <option value="chuyen_khoan">Chuyển khoản</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-medium">Ghi chú</label>
                            <input type="text" name="ghi_chu" class="form-control" maxlength="255" placeholder="Khách mua lẻ tại quầy...">
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary" <?= $availableProducts === [] ? 'disabled' : '' ?>>
                    Xác nhận bán &amp; Thu tiền
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$initialPendingIds = json_encode($pendingOnlyIds);
$extraScripts = <<<HTML
<script>
(function () {
    const initialIds = {$initialPendingIds};

    document.querySelectorAll('.ban-le-qty').forEach(function (inp) {
        inp.addEventListener('input', function () {
            let sum = 0;
            document.querySelectorAll('.ban-le-qty').forEach(function (el) {
                const q = Math.max(0, parseInt(el.value || '0', 10) || 0);
                const p = parseFloat(el.dataset.price || '0') || 0;
                sum += q * p;
            });
            const totalEl = document.getElementById('banLeTotal');
            if (totalEl) {
                totalEl.textContent = new Intl.NumberFormat('vi-VN').format(Math.round(sum)) + ' đ';
            }
        });
    });

    // Khi footer polling phát hiện có đơn cho_duyet mới, hiện banner mời tải lại
    window.onPendingOrdersUpdated = function (data) {
        const list = data.danh_sach_moi || [];
        const currentIds = list.map(o => parseInt(o.id, 10));
        const hasNew = currentIds.some(id => !initialIds.includes(id));
        const banner = document.getElementById('newOrderNotifyBanner');
        if (banner && hasNew) {
            banner.classList.remove('d-none');
        }
    };
})();
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>