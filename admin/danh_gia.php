<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);

if (isPost()) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    try {
        $stmtOld = $pdo->prepare('SELECT * FROM danh_gia WHERE id = ? LIMIT 1');
        $stmtOld->execute([$id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy đánh giá.');
        }

        if ($action === 'reply') {
            $phanHoi = trim((string) ($_POST['phan_hoi_admin'] ?? ''));
            if ($phanHoi === '') {
                throw new InvalidArgumentException('Nội dung phản hồi không được để trống.');
            }
            $phanHoiClean = mb_substr($phanHoi, 0, 500);

            $pdo->prepare(
                'UPDATE danh_gia
                 SET phan_hoi_admin = ?, nhan_vien_phan_hoi_id = ?, thoi_gian_phan_hoi = NOW()
                 WHERE id = ?'
            )->execute([$phanHoiClean, (int) $user['id'], $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                'admin',
                'TRA_LOI_DANH_GIA',
                'danh_gia',
                $id,
                ['phan_hoi_admin' => $oldRow['phan_hoi_admin']],
                ['phan_hoi_admin' => $phanHoiClean]
            );

            setFlash('success', 'Đã lưu phản hồi cho đánh giá #' . $id . '.');
            redirect('admin/danh_gia.php');
        }

        if ($action === 'toggle') {
            $newStatus = $oldRow['trang_thai'] === 'hien' ? 'an' : 'hien';
            $pdo->prepare('UPDATE danh_gia SET trang_thai = ? WHERE id = ?')->execute([$newStatus, $id]);

            $audit->ghiNhatKy(
                (int) $user['id'],
                'admin',
                'DOI_TRANG_THAI_DANH_GIA',
                'danh_gia',
                $id,
                ['trang_thai' => $oldRow['trang_thai']],
                ['trang_thai' => $newStatus]
            );

            setFlash('success', $newStatus === 'hien' ? 'Đã hiện đánh giá lên trang chủ.' : 'Đã ẩn đánh giá khỏi trang chủ.');
            redirect('admin/danh_gia.php');
        }

        throw new InvalidArgumentException('Hành động không hợp lệ.');
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
        redirect('admin/danh_gia.php');
    }
}

$filter = (string) ($_GET['filter'] ?? '');
$where = '1=1';
if ($filter === 'chua_tra_loi') {
    $where = "(dg.phan_hoi_admin IS NULL OR dg.phan_hoi_admin = '')";
} elseif (in_array($filter, ['hien', 'an'], true)) {
    $where = 'dg.trang_thai = ' . $pdo->quote($filter);
}

$reviews = $pdo->query(
    "SELECT dg.*, hv.ten_dang_nhap AS hv_username, nv.ho_ten AS nv_tra_loi
     FROM danh_gia dg
     LEFT JOIN hoi_vien hv ON hv.id = dg.hoi_vien_id
     LEFT JOIN nhan_vien nv ON nv.id = dg.nhan_vien_phan_hoi_id
     WHERE $where
     ORDER BY dg.id DESC"
)->fetchAll();

$pageTitle = 'Quản lý đánh giá khách hàng';
$activeMenu = 'danh_gia';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 fw-bold mb-0">Đánh giá &amp; Phản hồi khách hàng</h2>
        <small class="text-muted">Trả lời review của game thủ và quản lý hiển thị trên Trang chủ</small>
    </div>
    <div class="btn-group btn-group-sm">
        <a href="<?= e(url('admin/danh_gia.php')) ?>" class="btn <?= $filter === '' ? 'btn-primary' : 'btn-outline-secondary' ?>">Tất cả</a>
        <a href="<?= e(url('admin/danh_gia.php?filter=chua_tra_loi')) ?>" class="btn <?= $filter === 'chua_tra_loi' ? 'btn-warning' : 'btn-outline-secondary' ?>">Chưa trả lời</a>
        <a href="<?= e(url('admin/danh_gia.php?filter=hien')) ?>" class="btn <?= $filter === 'hien' ? 'btn-success' : 'btn-outline-secondary' ?>">Đang hiện</a>
        <a href="<?= e(url('admin/danh_gia.php?filter=an')) ?>" class="btn <?= $filter === 'an' ? 'btn-secondary' : 'btn-outline-secondary' ?>">Đang ẩn</a>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Khách hàng</th>
                    <th class="text-center">Số sao</th>
                    <th>Nội dung &amp; Phản hồi của quán</th>
                    <th class="text-center">Trạng thái</th>
                    <th class="text-end" style="width: 190px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($reviews === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Không có đánh giá nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($reviews as $rv): ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $rv['id'] ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($rv['ten_hien_thi']) ?></div>
                                <small class="text-muted"><?= e($rv['nhan_danh_hieu'] ?? ($rv['hv_username'] ?? 'Khách hàng')) ?></small>
                                <div class="small text-muted"><?= e(formatDateTime((string) $rv['created_at'], 'H:i d/m/Y')) ?></div>
                            </td>
                            <td class="text-center text-warning text-nowrap">
                                <?= (int) $rv['so_sao'] ?> <i class="bi bi-star-fill"></i>
                            </td>
                            <td style="max-width: 440px;">
                                <div class="mb-1"><?= e($rv['noi_dung']) ?></div>
                                <?php if (!empty($rv['phan_hoi_admin'])): ?>
                                    <div class="p-2 rounded bg-light border-start border-3 border-primary small">
                                        <strong class="text-primary">Phản hồi của quán:</strong> <?= e($rv['phan_hoi_admin']) ?>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            <?= e($rv['nv_tra_loi'] ?? 'Admin') ?> &bull; <?= e(formatDateTime((string) $rv['thoi_gian_phan_hoi'], 'H:i d/m/Y')) ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Chưa trả lời</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $rv['trang_thai'] === 'hien' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $rv['trang_thai'] === 'hien' ? 'Đang hiện' : 'Đang ẩn' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-sm btn-primary btn-reply-dg"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalReplyDg"
                                        data-id="<?= (int) $rv['id'] ?>"
                                        data-ten="<?= e($rv['ten_hien_thi']) ?>"
                                        data-noidung="<?= e($rv['noi_dung']) ?>"
                                        data-phanhoi="<?= e($rv['phan_hoi_admin'] ?? '') ?>">
                                    <i class="bi bi-reply-fill"></i> <?= empty($rv['phan_hoi_admin']) ? 'Trả lời' : 'Sửa reply' ?>
                                </button>

                                <form method="post" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $rv['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Ẩn / Hiện trên trang chủ">
                                        <i class="bi <?= $rv['trang_thai'] === 'hien' ? 'bi-eye-slash' : 'bi-eye' ?>"></i>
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

<!-- Modal Trả lời Đánh giá -->
<div class="modal fade" id="modalReplyDg" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="id" id="reply_dg_id">
            <div class="modal-header">
                <h5 class="modal-title">Trả lời đánh giá của <span id="reply_dg_ten" class="text-primary"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="p-2 bg-light rounded border small mb-3" id="reply_dg_noidung"></div>
                <div class="mb-0">
                    <label class="form-label fw-medium">Nội dung phản hồi của Chủ quán <span class="text-danger">*</span></label>
                    <textarea name="phan_hoi_admin" id="reply_dg_phanhoi" class="form-control" rows="3" maxlength="500"
                              placeholder="VD: Cảm ơn bạn đã góp ý và ủng hộ quán..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Lưu phản hồi</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.btn-reply-dg').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('reply_dg_id').value = this.dataset.id || '';
        document.getElementById('reply_dg_ten').textContent = this.dataset.ten || '';
        document.getElementById('reply_dg_noidung').textContent = this.dataset.noidung || '';
        document.getElementById('reply_dg_phanhoi').value = this.dataset.phanhoi || '';
    });
});
</script>
HTML;
require ROOT_PATH . '/includes/footer.php';
?>