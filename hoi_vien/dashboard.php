<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$hv = requireMember();
$hvId = (int) $hv['id'];

$hangLabels = [
    'thuong' => ['bg-secondary', 'Thành viên Thường'],
    'bac'    => ['bg-info text-dark', 'Hạng Bạc'],
    'vang'   => ['bg-warning text-dark', 'Hạng Vàng'],
    'vip'    => ['bg-danger', 'Hạng VIP'],
];
$hangInfo = $hangLabels[$hv['hang_thanh_vien']] ?? ['bg-secondary', $hv['hang_thanh_vien']];

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'doi_avatar') {
            $file = $_FILES['avatar'] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new InvalidArgumentException('Vui lòng chọn ảnh đại diện.');
            }
            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Tải ảnh lên thất bại.');
            }
            $size = (int) ($file['size'] ?? 0);
            if ($size <= 0 || $size > MAX_UPLOAD_SIZE) {
                throw new InvalidArgumentException('Dung lượng ảnh tối đa 2MB.');
            }
            $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                throw new InvalidArgumentException('Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WEBP.');
            }
            $tmpPath = (string) ($file['tmp_name'] ?? '');
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($mimeMap[$mime])) {
                throw new InvalidArgumentException('File tải lên không phải ảnh hợp lệ.');
            }

            $dir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'avatars';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                throw new RuntimeException('Không thể tạo thư mục lưu ảnh đại diện.');
            }

            $newFileName = 'avt_' . $hvId . '_' . bin2hex(random_bytes(8)) . '.' . $mimeMap[$mime];
            if (!move_uploaded_file($tmpPath, $dir . DIRECTORY_SEPARATOR . $newFileName)) {
                throw new RuntimeException('Không thể lưu ảnh lên máy chủ.');
            }

            $newRelPath = 'uploads/avatars/' . $newFileName;
            $oldAvatar = (string) ($hv['avatar'] ?? '');

            $pdo->prepare('UPDATE hoi_vien SET avatar = ? WHERE id = ?')->execute([$newRelPath, $hvId]);

            if ($oldAvatar !== '') {
                $oldFull = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldAvatar);
                if (is_file($oldFull)) {
                    @unlink($oldFull);
                }
            }

            setFlash('success', 'Đã cập nhật ảnh đại diện mới!');
            redirect('hoi_vien/dashboard.php');
        }
        if ($action === 'gui_danh_gia') {
            $soSao = (int) ($_POST['so_sao'] ?? 5);
            $noiDung = trim((string) ($_POST['noi_dung'] ?? ''));
            $khuVucHayChoi = trim((string) ($_POST['khu_vuc_choi'] ?? ''));

            if ($soSao < 1 || $soSao > 5) {
                throw new InvalidArgumentException('Số sao đánh giá phải từ 1 đến 5.');
            }
            if (mb_strlen($noiDung) < 5) {
                throw new InvalidArgumentException('Vui lòng nhập nhận xét tối thiểu 5 ký tự.');
            }

            // Chống spam: mỗi hội viên gửi tối đa 1 đánh giá / 24 giờ
            $stmtSpam = $pdo->prepare(
                'SELECT id FROM danh_gia WHERE hoi_vien_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 1'
            );
            $stmtSpam->execute([$hvId]);
            if ($stmtSpam->fetch()) {
                throw new RuntimeException('Bạn đã gửi đánh giá trong 24 giờ qua. Cảm ơn bạn!');
            }

            $nhanDanhHieu = $hangInfo[1] . ($khuVucHayChoi !== '' ? (' • ' . mb_substr($khuVucHayChoi, 0, 40)) : '');

            $pdo->prepare(
                "INSERT INTO danh_gia (hoi_vien_id, ten_hien_thi, nhan_danh_hieu, so_sao, noi_dung, trang_thai)
                 VALUES (?, ?, ?, ?, ?, 'hien')"
            )->execute([
                $hvId,
                mb_substr((string) $hv['ho_ten'], 0, 100),
                mb_substr($nhanDanhHieu, 0, 100),
                $soSao,
                mb_substr($noiDung, 0, 500),
            ]);

            setFlash('success', 'Cảm ơn bạn đã gửi đánh giá! Nhận xét của bạn đã hiển thị trên Trang chủ.');
            redirect('hoi_vien/dashboard.php#viet-danh-gia');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('hoi_vien/dashboard.php#viet-danh-gia');
    }
}

$soDuThuc = (float) $hv['so_du_thuc'];
$soDuKm = (float) $hv['so_du_km'];
$tongSoDu = $soDuThuc + $soDuKm;

$stmtPendingQr = $pdo->prepare(
    "SELECT COUNT(*) FROM yeu_cau_nap_qr WHERE hoi_vien_id = ? AND trang_thai = 'cho_duyet'"
);
$stmtPendingQr->execute([$hvId]);
$pendingQrCount = (int) $stmtPendingQr->fetchColumn();

$stmtRecentPlay = $pdo->prepare(
    'SELECT p.*, m.ten_may, kv.ten_khu_vuc
     FROM phien_choi p
     INNER JOIN may m ON m.id = p.may_id
     INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
     WHERE p.hoi_vien_id = ?
     ORDER BY p.id DESC
     LIMIT 5'
);
$stmtRecentPlay->execute([$hvId]);
$recentPlays = $stmtRecentPlay->fetchAll();

$stmtRecentGd = $pdo->prepare(
    'SELECT * FROM giao_dich WHERE hoi_vien_id = ? ORDER BY id DESC LIMIT 5'
);
$stmtRecentGd->execute([$hvId]);
$recentGds = $stmtRecentGd->fetchAll();

$stmtMyReviews = $pdo->prepare(
    'SELECT * FROM danh_gia WHERE hoi_vien_id = ? ORDER BY id DESC LIMIT 5'
);
$stmtMyReviews->execute([$hvId]);
$myReviews = $stmtMyReviews->fetchAll();

$pageTitle = 'Tổng quan tài khoản';
$activeHvMenu = 'dashboard';
require __DIR__ . '/_header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-3">
    <div class="d-flex align-items-center gap-3">
        <?php if (!empty($hv['avatar'])): ?>
            <img src="<?= e(url((string) $hv['avatar'])) ?>"
                 alt="<?= e($hv['ho_ten']) ?>"
                 class="rounded-circle object-fit-cover border border-2 border-primary shadow-sm flex-shrink-0"
                 style="width: 64px; height: 64px;">
        <?php else: ?>
            <div class="rounded-circle bg-primary text-white fw-bold fs-4 d-flex align-items-center justify-content-center shadow-sm flex-shrink-0"
                 style="width: 64px; height: 64px;">
                <?= e(mb_substr((string) $hv['ho_ten'], 0, 1)) ?>
            </div>
        <?php endif; ?>
        <div>
            <h1 class="h4 fw-bold mb-1">Xin chào, <?= e($hv['ho_ten']) ?></h1>
            <div class="small text-muted">
                Tài khoản: <code><?= e($hv['ten_dang_nhap']) ?></code>
                <?php if ($hv['so_dien_thoai'] !== ''): ?>
                    &bull; SĐT: <strong><?= e($hv['so_dien_thoai']) ?></strong>
                <?php endif; ?>
                &bull; <span class="badge <?= $hangInfo[0] ?>"><?= e($hangInfo[1]) ?></span>
            </div>
        </div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary fw-semibold" data-bs-toggle="modal" data-bs-target="#modalDoiAvatar">
            <i class="bi bi-camera me-1"></i>Đổi Avatar
        </button>
        <a href="<?= e(url('hoi_vien/nap_tien_qr.php')) ?>" class="btn btn-primary fw-semibold">
            <i class="bi bi-qr-code-scan me-1"></i>Nạp tiền qua VietQR
        </a>
    </div>
</div>

<!-- Modal Đổi Avatar -->
<div class="modal fade" id="modalDoiAvatar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="doi_avatar">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-camera me-2 text-primary"></i>Đổi ảnh đại diện</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-medium">Chọn ảnh mới (JPG, PNG, WEBP &le; 2MB)</label>
                <input type="file" name="avatar" class="form-control" accept=".jpg,.jpeg,.png,.webp" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu Avatar</button>
            </div>
        </form>
    </div>
</div>

<?php if ($pendingQrCount > 0): ?>
    <div class="alert alert-info shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-hourglass-split me-1"></i>Bạn đang có <strong><?= $pendingQrCount ?></strong> yêu cầu nạp QR chờ thu ngân xác nhận.</span>
        <a href="<?= e(url('hoi_vien/nap_tien_qr.php')) ?>" class="btn btn-sm btn-outline-primary">Xem chi tiết</a>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold">Số dư thực</div>
                <div class="fs-3 fw-bold text-primary mt-1"><?= e(formatVND($soDuThuc)) ?></div>
                <small class="text-muted">Tiền nạp trực tiếp / chuyển khoản</small>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold">Số dư khuyến mãi</div>
                <div class="fs-3 fw-bold text-success mt-1"><?= e(formatVND($soDuKm)) ?></div>
                <small class="text-muted">Tiền được tặng từ chương trình KM</small>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold">Tổng khả dụng</div>
                <div class="fs-3 fw-bold text-dark mt-1"><?= e(formatVND($tongSoDu)) ?></div>
                <small class="text-muted">Dùng thanh toán giờ chơi &amp; dịch vụ</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold"><i class="bi bi-clock-history me-1 text-primary"></i>Phiên chơi gần đây</h2>
                <a href="<?= e(url('hoi_vien/lich_su_choi.php')) ?>" class="small text-decoration-none">Xem tất cả &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Máy</th>
                            <th>Thời gian</th>
                            <th class="text-center">Phút</th>
                            <th class="text-end">Tổng tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentPlays === []): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Chưa có lịch sử chơi nào.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentPlays as $p): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($p['ten_may']) ?></strong>
                                        <div class="text-muted"><?= e($p['ten_khu_vuc']) ?></div>
                                    </td>
                                    <td><?= e(formatDateTime((string) $p['gio_bat_dau'], 'H:i d/m')) ?></td>
                                    <td class="text-center">
                                        <?= $p['trang_thai'] === 'dang_choi'
                                            ? '<span class="badge text-bg-primary">Đang chơi</span>'
                                            : ((int) $p['so_phut_choi'] . 'p') ?>
                                    </td>
                                    <td class="text-end fw-semibold"><?= e(formatVND($p['tong_thanh_toan'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold"><i class="bi bi-journal-text me-1 text-success"></i>Biến động số dư gần đây</h2>
                <a href="<?= e(url('hoi_vien/lich_su_nap.php')) ?>" class="small text-decoration-none">Xem tất cả &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Thời gian</th>
                            <th>Loại</th>
                            <th class="text-end">Số tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentGds === []): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Chưa có giao dịch nào.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentGds as $gd): ?>
                                <?php $isPlus = in_array($gd['loai'], ['nap_tien', 'tang_khuyen_mai', 'hoan_tien', 'hoan_coc'], true); ?>
                                <tr>
                                    <td><?= e(formatDateTime((string) $gd['created_at'], 'H:i d/m')) ?></td>
                                    <td><?= e($gd['ghi_chu'] ?: $gd['loai']) ?></td>
                                    <td class="text-end fw-bold <?= $isPlus ? 'text-success' : 'text-danger' ?>">
                                        <?= $isPlus ? '+' : '-' ?><?= e(formatVND($gd['so_tien'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Gửi đánh giá & Xem phản hồi của Chủ quán -->
<div class="card border-0 shadow-sm" id="viet-danh-gia">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-star-fill text-warning me-2"></i>Gửi đánh giá của bạn về quán</h2>
    </div>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-12 col-lg-5">
                <form method="post" action="<?= e(url('hoi_vien/dashboard.php')) ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="gui_danh_gia">
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Đánh giá sao</label>
                        <select name="so_sao" class="form-select form-select-sm">
                            <option value="5">5 sao - Quá tuyệt vời</option>
                            <option value="4">4 sao - Rất tốt</option>
                            <option value="3">3 sao - Bình thường</option>
                            <option value="2">2 sao - Cần cải thiện</option>
                            <option value="1">1 sao - Không hài lòng</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Khu vực / Game hay chơi (tùy chọn)</label>
                        <input type="text" name="khu_vuc_choi" class="form-control form-control-sm" maxlength="40" placeholder="VD: Phòng VIP, Valorant...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Nội dung nhận xét <span class="text-danger">*</span></label>
                        <textarea name="noi_dung" class="form-control form-control-sm" rows="3" maxlength="500" placeholder="Chia sẻ cảm nhận về cấu hình máy, đồ ăn, thái độ phục vụ..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-warning text-dark fw-semibold btn-sm px-3">
                        <i class="bi bi-send me-1"></i>Gửi đánh giá
                    </button>
                </form>
            </div>
            <div class="col-12 col-lg-7">
                <div class="small fw-semibold text-muted mb-2">Đánh giá bạn đã gửi gần đây:</div>
                <?php if ($myReviews === []): ?>
                    <div class="text-muted small">Bạn chưa gửi đánh giá nào. Hãy để lại cảm nhận của mình nhé!</div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($myReviews as $mr): ?>
                            <div class="p-3 rounded bg-light border small">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-warning fw-bold">
                                        <?= (int) $mr['so_sao'] ?> <i class="bi bi-star-fill"></i>
                                    </span>
                                    <span class="text-muted"><?= e(formatDateTime((string) $mr['created_at'], 'H:i d/m/Y')) ?></span>
                                </div>
                                <div class="mb-1"><?= e($mr['noi_dung']) ?></div>
                                <?php if (!empty($mr['phan_hoi_admin'])): ?>
                                    <div class="mt-2 p-2 rounded bg-white border-start border-3 border-primary">
                                        <strong class="text-primary">Phản hồi từ Chủ quán:</strong>
                                        <?= e($mr['phan_hoi_admin']) ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Đang chờ chủ quán phản hồi</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>