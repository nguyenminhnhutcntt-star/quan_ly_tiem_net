<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$orderKhoService = new OrderKhoService($pdo);

$activeTab = (string) ($_GET['tab'] ?? 'san_pham');
if (!in_array($activeTab, ['san_pham', 'nha_cung_cap', 'lich_su_kho'], true)) {
    $activeTab = 'san_pham';
}

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $redirectTab = (string) ($_POST['tab'] ?? 'san_pham');
    if (!in_array($redirectTab, ['san_pham', 'nha_cung_cap', 'lich_su_kho'], true)) {
        $redirectTab = 'san_pham';
    }

    try {
        if ($action === 'sp_create') {
            $orderKhoService->taoSanPham($_POST, $_FILES['hinh_anh'] ?? null, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã thêm sản phẩm mới thành công.');
            redirect('admin/san_pham_kho.php?tab=san_pham');
        }

        if ($action === 'sp_update') {
            $id = (int) ($_POST['id'] ?? 0);
            $orderKhoService->capNhatSanPham($id, $_POST, $_FILES['hinh_anh'] ?? null, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã cập nhật sản phẩm thành công.');
            redirect('admin/san_pham_kho.php?tab=san_pham');
        }

        if ($action === 'sp_delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $orderKhoService->xoaMemSanPham($id, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã xóa mềm sản phẩm.');
            redirect('admin/san_pham_kho.php?tab=san_pham');
        }

        if ($action === 'nhap_kho') {
            $spId = (int) ($_POST['san_pham_id'] ?? 0);
            $soLuong = (int) ($_POST['so_luong'] ?? 0);
            $donGiaNhapRaw = trim((string) ($_POST['don_gia_nhap'] ?? ''));
            $donGiaNhap = $donGiaNhapRaw !== '' ? (float) $donGiaNhapRaw : null;
            $nccId = !empty($_POST['nha_cung_cap_id']) ? (int) $_POST['nha_cung_cap_id'] : null;
            $ghiChu = (string) ($_POST['ghi_chu'] ?? '');

            $orderKhoService->nhapKho($spId, (int) $user['id'], $soLuong, $donGiaNhap, $nccId, $ghiChu);
            setFlash('success', 'Nhập kho thành công (+' . $soLuong . ').');
            redirect('admin/san_pham_kho.php?tab=san_pham');
        }

        if ($action === 'kiem_ke') {
            $spId = (int) ($_POST['san_pham_id'] ?? 0);
            $tonThucTe = (int) ($_POST['ton_thuc_te'] ?? -1);
            $ghiChu = (string) ($_POST['ghi_chu'] ?? '');

            $orderKhoService->kiemKeKho($spId, (int) $user['id'], $tonThucTe, $ghiChu);
            setFlash('success', 'Đã cập nhật kiểm kê kho thành công.');
            redirect('admin/san_pham_kho.php?tab=san_pham');
        }

        if ($action === 'ncc_create') {
            $orderKhoService->taoNhaCungCap($_POST, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã thêm nhà cung cấp mới.');
            redirect('admin/san_pham_kho.php?tab=nha_cung_cap');
        }

        if ($action === 'ncc_update') {
            $id = (int) ($_POST['id'] ?? 0);
            $orderKhoService->capNhatNhaCungCap($id, $_POST, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã cập nhật nhà cung cấp.');
            redirect('admin/san_pham_kho.php?tab=nha_cung_cap');
        }

        if ($action === 'ncc_delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $orderKhoService->xoaMemNhaCungCap($id, (int) $user['id'], (string) $user['vai_tro']);
            setFlash('success', 'Đã xóa mềm nhà cung cấp.');
            redirect('admin/san_pham_kho.php?tab=nha_cung_cap');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/san_pham_kho.php?tab=' . $redirectTab);
    }
}

$sanPhamList = $orderKhoService->danhSachSanPham(false);
$nccList = $orderKhoService->danhSachNhaCungCap();

$lichSuKho = $pdo->query(
    'SELECT lk.*, sp.ten_san_pham, nv.ho_ten AS nhan_vien_ten, ncc.ten_ncc
     FROM lich_su_kho lk
     INNER JOIN san_pham sp ON sp.id = lk.san_pham_id
     INNER JOIN nhan_vien nv ON nv.id = lk.nhan_vien_id
     LEFT JOIN nha_cung_cap ncc ON ncc.id = lk.nha_cung_cap_id
     ORDER BY lk.id DESC
     LIMIT 100'
)->fetchAll();

$danhMucMap = [
    'do_an'     => 'Đồ ăn',
    'nuoc_uong' => 'Nước uống',
    'the_game'  => 'Thẻ game',
    'khac'      => 'Khác',
];

$loaiKhoMap = [
    'nhap_kho'  => ['bg-success', 'Nhập kho'],
    'ban_hang'  => ['bg-primary', 'Bán hàng'],
    'kiem_ke'   => ['bg-warning text-dark', 'Kiểm kê'],
    'hoan_nhap' => ['bg-info text-dark', 'Hoàn nhập'],
];

$lowStockCount = 0;
foreach ($sanPhamList as $sp) {
    if ((int) $sp['ton_kho'] <= (int) $sp['nguong_canh_bao']) {
        $lowStockCount++;
    }
}

$pageTitle = 'Sản phẩm & Kho';
$activeMenu = 'san_pham_kho';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Quản lý Sản phẩm, Nhà cung cấp &amp; Tồn kho</h2>
        <small class="text-muted">Nhập kho, kiểm kê và cảnh báo mặt hàng sắp hết tồn kho</small>
    </div>
    <?php if ($lowStockCount > 0): ?>
        <span class="badge text-bg-danger py-2 px-3">
            <i class="bi bi-exclamation-triangle me-1"></i><?= $lowStockCount ?> sản phẩm sắp hết / hết hàng
        </span>
    <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'san_pham' ? 'active fw-semibold' : '' ?>"
           href="<?= e(url('admin/san_pham_kho.php?tab=san_pham')) ?>">
            <i class="bi bi-box-seam me-1"></i>Sản phẩm (<?= count($sanPhamList) ?>)
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'nha_cung_cap' ? 'active fw-semibold' : '' ?>"
           href="<?= e(url('admin/san_pham_kho.php?tab=nha_cung_cap')) ?>">
            <i class="bi bi-truck me-1"></i>Nhà cung cấp (<?= count($nccList) ?>)
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'lich_su_kho' ? 'active fw-semibold' : '' ?>"
           href="<?= e(url('admin/san_pham_kho.php?tab=lich_su_kho')) ?>">
            <i class="bi bi-clock-history me-1"></i>Lịch sử kho
        </a>
    </li>
</ul>

<?php if ($activeTab === 'san_pham'): ?>
    <div class="mb-3 text-end">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateSp">
            <i class="bi bi-plus-lg me-1"></i>Thêm sản phẩm
        </button>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 70px;">Ảnh</th>
                        <th>Tên sản phẩm</th>
                        <th>Danh mục</th>
                        <th class="text-end">Giá vốn</th>
                        <th class="text-end">Giá bán</th>
                        <th class="text-center">Tồn kho</th>
                        <th class="text-center">Trạng thái</th>
                        <th class="text-end" style="width: 270px;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($sanPhamList === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Chưa có sản phẩm nào.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sanPhamList as $sp): ?>
                            <?php $isLow = (int) $sp['ton_kho'] <= (int) $sp['nguong_canh_bao']; ?>
                            <tr>
                                <td>
                                    <?php if (!empty($sp['hinh_anh'])): ?>
                                        <img src="<?= e(url((string) $sp['hinh_anh'])) ?>"
                                             alt="<?= e($sp['ten_san_pham']) ?>"
                                             class="rounded border object-fit-cover"
                                             style="width: 48px; height: 48px;">
                                    <?php else: ?>
                                        <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted"
                                             style="width: 48px; height: 48px;">
                                            <i class="bi bi-image"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($sp['ten_san_pham']) ?></div>
                                    <small class="text-muted"><?= e($sp['ten_ncc'] ?? 'Không có NCC') ?></small>
                                </td>
                                <td><?= e($danhMucMap[$sp['danh_muc']] ?? $sp['danh_muc']) ?></td>
                                <td class="text-end text-muted"><?= e(formatVND($sp['gia_von'])) ?></td>
                                <td class="text-end fw-bold text-primary"><?= e(formatVND($sp['gia_ban'])) ?></td>
                                <td class="text-center">
                                    <span class="fw-bold <?= $isLow ? 'text-danger' : 'text-dark' ?>"><?= (int) $sp['ton_kho'] ?></span>
                                    <?php if ($isLow): ?>
                                        <div><span class="badge text-bg-danger">Sắp hết (&le; <?= (int) $sp['nguong_canh_bao'] ?>)</span></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $sp['trang_thai'] === 'dang_ban' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                        <?= $sp['trang_thai'] === 'dang_ban' ? 'Đang bán' : 'Ngưng bán' ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn btn-sm btn-success btn-nhap-kho"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalNhapKho"
                                            data-id="<?= (int) $sp['id'] ?>"
                                            data-ten="<?= e($sp['ten_san_pham']) ?>"
                                            data-giavon="<?= e((string) ((float) $sp['gia_von'])) ?>"
                                            data-ncc="<?= e((string) ($sp['nha_cung_cap_id'] ?? '')) ?>"
                                            title="Nhập kho">
                                        <i class="bi bi-box-arrow-in-down"></i> Nhập
                                    </button>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-warning btn-kiem-ke"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalKiemKe"
                                            data-id="<?= (int) $sp['id'] ?>"
                                            data-ten="<?= e($sp['ten_san_pham']) ?>"
                                            data-ton="<?= (int) $sp['ton_kho'] ?>"
                                            title="Kiểm kê">
                                        <i class="bi bi-clipboard-check"></i>
                                    </button>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary btn-edit-sp"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditSp"
                                            data-id="<?= (int) $sp['id'] ?>"
                                            data-ten="<?= e($sp['ten_san_pham']) ?>"
                                            data-danhmuc="<?= e($sp['danh_muc']) ?>"
                                            data-ncc="<?= e((string) ($sp['nha_cung_cap_id'] ?? '')) ?>"
                                            data-giavon="<?= e((string) ((float) $sp['gia_von'])) ?>"
                                            data-giaban="<?= e((string) ((float) $sp['gia_ban'])) ?>"
                                            data-nguong="<?= (int) $sp['nguong_canh_bao'] ?>"
                                            data-trangthai="<?= e($sp['trang_thai']) ?>"
                                            title="Sửa">
                                        <i class="bi bi-pencil"></i>
                                    </button>

                                    <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm sản phẩm này?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="sp_delete">
                                        <input type="hidden" name="tab" value="san_pham">
                                        <input type="hidden" name="id" value="<?= (int) $sp['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa mềm">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'nha_cung_cap'): ?>
    <div class="mb-3 text-end">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateNcc">
            <i class="bi bi-plus-lg me-1"></i>Thêm nhà cung cấp
        </button>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Tên nhà cung cấp</th>
                        <th>Số điện thoại</th>
                        <th>Địa chỉ</th>
                        <th class="text-end" style="width: 160px;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($nccList === []): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Chưa có nhà cung cấp nào.</td></tr>
                    <?php else: ?>
                        <?php foreach ($nccList as $ncc): ?>
                            <tr>
                                <td class="fw-semibold">#<?= (int) $ncc['id'] ?></td>
                                <td class="fw-semibold"><?= e($ncc['ten_ncc']) ?></td>
                                <td><?= e($ncc['so_dien_thoai'] ?? '') ?></td>
                                <td class="text-muted"><?= e($ncc['dia_chi'] ?? '') ?></td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary btn-edit-ncc"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditNcc"
                                            data-id="<?= (int) $ncc['id'] ?>"
                                            data-ten="<?= e($ncc['ten_ncc']) ?>"
                                            data-sdt="<?= e($ncc['so_dien_thoai'] ?? '') ?>"
                                            data-diachi="<?= e($ncc['dia_chi'] ?? '') ?>">
                                        <i class="bi bi-pencil"></i> Sửa
                                    </button>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa mềm nhà cung cấp này?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="ncc_delete">
                                        <input type="hidden" name="tab" value="nha_cung_cap">
                                        <input type="hidden" name="id" value="<?= (int) $ncc['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Thời gian</th>
                        <th>Sản phẩm</th>
                        <th>Loại</th>
                        <th class="text-end">Thay đổi</th>
                        <th class="text-center">Tồn trước &rarr; sau</th>
                        <th class="text-end">Đơn giá nhập</th>
                        <th>Nhân viên</th>
                        <th>Ghi chú</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($lichSuKho === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Chưa có biến động kho nào.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lichSuKho as $lk): ?>
                            <?php
                            $lb = $loaiKhoMap[$lk['loai']] ?? ['bg-secondary', $lk['loai']];
                            $delta = (int) $lk['so_luong_thay_doi'];
                            ?>
                            <tr>
                                <td class="small"><?= e(formatDateTime($lk['created_at'], 'd/m/Y H:i:s')) ?></td>
                                <td class="fw-semibold"><?= e($lk['ten_san_pham']) ?></td>
                                <td><span class="badge <?= $lb[0] ?>"><?= e($lb[1]) ?></span></td>
                                <td class="text-end fw-bold <?= $delta >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= $delta > 0 ? ('+' . $delta) : $delta ?>
                                </td>
                                <td class="text-center"><?= (int) $lk['ton_truoc'] ?> &rarr; <strong><?= (int) $lk['ton_sau'] ?></strong></td>
                                <td class="text-end"><?= $lk['don_gia_nhap'] !== null ? e(formatVND($lk['don_gia_nhap'])) : '-' ?></td>
                                <td class="small"><?= e($lk['nhan_vien_ten']) ?></td>
                                <td class="small text-muted"><?= e($lk['ghi_chu'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Modal Thêm Sản Phẩm -->
<div class="modal fade" id="modalCreateSp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="sp_create">
            <input type="hidden" name="tab" value="san_pham">
            <div class="modal-header">
                <h5 class="modal-title">Thêm sản phẩm mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label fw-medium">Tên sản phẩm <span class="text-danger">*</span></label>
                        <input type="text" name="ten_san_pham" class="form-control" maxlength="150" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-medium">Danh mục</label>
                        <select name="danh_muc" class="form-select">
                            <?php foreach ($danhMucMap as $k => $v): ?>
                                <option value="<?= e($k) ?>"><?= e($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Nhà cung cấp</label>
                        <select name="nha_cung_cap_id" class="form-select">
                            <option value="">-- Không chọn --</option>
                            <?php foreach ($nccList as $ncc): ?>
                                <option value="<?= (int) $ncc['id'] ?>"><?= e($ncc['ten_ncc']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-medium">Giá vốn (VNĐ)</label>
                        <input type="number" name="gia_von" class="form-control" min="0" step="500" value="0" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-medium">Giá bán (VNĐ) <span class="text-danger">*</span></label>
                        <input type="number" name="gia_ban" class="form-control" min="0" step="500" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Tồn kho ban đầu</label>
                        <input type="number" name="ton_kho" class="form-control" min="0" value="0" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Ngưỡng cảnh báo sắp hết</label>
                        <input type="number" name="nguong_canh_bao" class="form-control" min="0" value="5" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" class="form-select">
                            <option value="dang_ban">Đang bán</option>
                            <option value="ngung_ban">Ngưng bán</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Ảnh sản phẩm (JPG/PNG/WEBP, &le; 2MB)</label>
                        <input type="file" name="hinh_anh" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu sản phẩm</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sửa Sản Phẩm -->
<div class="modal fade" id="modalEditSp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="sp_update">
            <input type="hidden" name="tab" value="san_pham">
            <input type="hidden" name="id" id="edit_sp_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật sản phẩm</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label fw-medium">Tên sản phẩm <span class="text-danger">*</span></label>
                        <input type="text" name="ten_san_pham" id="edit_sp_ten" class="form-control" maxlength="150" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-medium">Danh mục</label>
                        <select name="danh_muc" id="edit_sp_danhmuc" class="form-select">
                            <?php foreach ($danhMucMap as $k => $v): ?>
                                <option value="<?= e($k) ?>"><?= e($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Nhà cung cấp</label>
                        <select name="nha_cung_cap_id" id="edit_sp_ncc" class="form-select">
                            <option value="">-- Không chọn --</option>
                            <?php foreach ($nccList as $ncc): ?>
                                <option value="<?= (int) $ncc['id'] ?>"><?= e($ncc['ten_ncc']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-medium">Giá vốn (VNĐ)</label>
                        <input type="number" name="gia_von" id="edit_sp_giavon" class="form-control" min="0" step="500" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-medium">Giá bán (VNĐ) <span class="text-danger">*</span></label>
                        <input type="number" name="gia_ban" id="edit_sp_giaban" class="form-control" min="0" step="500" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Ngưỡng cảnh báo sắp hết</label>
                        <input type="number" name="nguong_canh_bao" id="edit_sp_nguong" class="form-control" min="0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Trạng thái</label>
                        <select name="trang_thai" id="edit_sp_trangthai" class="form-select">
                            <option value="dang_ban">Đang bán</option>
                            <option value="ngung_ban">Ngưng bán</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Đổi ảnh mới (để trống nếu giữ nguyên)</label>
                        <input type="file" name="hinh_anh" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Cập nhật</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Nhập Kho Nhanh -->
<div class="modal fade" id="modalNhapKho" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="nhap_kho">
            <input type="hidden" name="tab" value="san_pham">
            <input type="hidden" name="san_pham_id" id="nk_sp_id">
            <div class="modal-header">
                <h5 class="modal-title">Nhập kho: <span id="nk_sp_ten" class="text-primary"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Số lượng nhập thêm <span class="text-danger">*</span></label>
                    <input type="number" name="so_luong" class="form-control" min="1" value="10" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Đơn giá nhập (VNĐ - cập nhật giá vốn mới)</label>
                    <input type="number" name="don_gia_nhap" id="nk_don_gia" class="form-control" min="0" step="500">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Nhà cung cấp</label>
                    <select name="nha_cung_cap_id" id="nk_ncc" class="form-select">
                        <option value="">-- Mặc định của sản phẩm --</option>
                        <?php foreach ($nccList as $ncc): ?>
                            <option value="<?= (int) $ncc['id'] ?>"><?= e($ncc['ten_ncc']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Ghi chú nhập kho</label>
                    <input type="text" name="ghi_chu" class="form-control" maxlength="255" placeholder="VD: Nhập lô mới...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-success">Xác nhận nhập kho</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Kiểm Kê Kho -->
<div class="modal fade" id="modalKiemKe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="kiem_ke">
            <input type="hidden" name="tab" value="san_pham">
            <input type="hidden" name="san_pham_id" id="kk_sp_id">
            <div class="modal-header">
                <h5 class="modal-title">Kiểm kê: <span id="kk_sp_ten" class="text-warning-emphasis"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 small text-muted">
                    Tồn trên hệ thống hiện tại: <strong id="kk_ton_ht" class="text-dark">0</strong>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Số lượng tồn thực tế <span class="text-danger">*</span></label>
                    <input type="number" name="ton_thuc_te" id="kk_ton_thuc_te" class="form-control" min="0" required>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Lý do điều chỉnh</label>
                    <input type="text" name="ghi_chu" class="form-control" maxlength="255" placeholder="VD: Kiểm kê cuối tuần, hỏng vỡ...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-warning">Lưu kiểm kê</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Thêm / Sửa Nhà Cung Cấp -->
<div class="modal fade" id="modalCreateNcc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="ncc_create">
            <input type="hidden" name="tab" value="nha_cung_cap">
            <div class="modal-header">
                <h5 class="modal-title">Thêm nhà cung cấp</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Tên nhà cung cấp <span class="text-danger">*</span></label>
                    <input type="text" name="ten_ncc" class="form-control" maxlength="150" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Số điện thoại</label>
                    <input type="text" name="so_dien_thoai" class="form-control" maxlength="20">
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Địa chỉ</label>
                    <input type="text" name="dia_chi" class="form-control" maxlength="255">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditNcc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="ncc_update">
            <input type="hidden" name="tab" value="nha_cung_cap">
            <input type="hidden" name="id" id="edit_ncc_id">
            <div class="modal-header">
                <h5 class="modal-title">Cập nhật nhà cung cấp</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-medium">Tên nhà cung cấp <span class="text-danger">*</span></label>
                    <input type="text" name="ten_ncc" id="edit_ncc_ten" class="form-control" maxlength="150" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium">Số điện thoại</label>
                    <input type="text" name="so_dien_thoai" id="edit_ncc_sdt" class="form-control" maxlength="20">
                </div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Địa chỉ</label>
                    <input type="text" name="dia_chi" id="edit_ncc_diachi" class="form-control" maxlength="255">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Cập nhật</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.btn-edit-sp').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit_sp_id').value = this.dataset.id || '';
        document.getElementById('edit_sp_ten').value = this.dataset.ten || '';
        document.getElementById('edit_sp_danhmuc').value = this.dataset.danhmuc || 'do_an';
        document.getElementById('edit_sp_ncc').value = this.dataset.ncc || '';
        document.getElementById('edit_sp_giavon').value = this.dataset.giavon || '0';
        document.getElementById('edit_sp_giaban').value = this.dataset.giaban || '0';
        document.getElementById('edit_sp_nguong').value = this.dataset.nguong || '5';
        document.getElementById('edit_sp_trangthai').value = this.dataset.trangthai || 'dang_ban';
    });
});

document.querySelectorAll('.btn-nhap-kho').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('nk_sp_id').value = this.dataset.id || '';
        document.getElementById('nk_sp_ten').textContent = this.dataset.ten || '';
        document.getElementById('nk_don_gia').value = this.dataset.giavon || '';
        document.getElementById('nk_ncc').value = this.dataset.ncc || '';
    });
});

document.querySelectorAll('.btn-kiem-ke').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('kk_sp_id').value = this.dataset.id || '';
        document.getElementById('kk_sp_ten').textContent = this.dataset.ten || '';
        document.getElementById('kk_ton_ht').textContent = this.dataset.ton || '0';
        document.getElementById('kk_ton_thuc_te').value = this.dataset.ton || '0';
    });
});

document.querySelectorAll('.btn-edit-ncc').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit_ncc_id').value = this.dataset.id || '';
        document.getElementById('edit_ncc_ten').value = this.dataset.ten || '';
        document.getElementById('edit_ncc_sdt').value = this.dataset.sdt || '';
        document.getElementById('edit_ncc_diachi').value = this.dataset.diachi || '';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>
