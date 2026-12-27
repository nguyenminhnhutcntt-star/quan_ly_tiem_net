<?php
/**
 * Dịch vụ quản lý Nhà cung cấp, Sản phẩm, Tồn kho, Nhập/Kiểm kê kho và Đơn hàng dịch vụ.
 */

class OrderKhoService
{
    private PDO $pdo;
    private AuditService $audit;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->audit = new AuditService($pdo);
    }

    /* =========================================================================
     * NHÀ CUNG CẤP (CRUD + Soft Delete)
     * ========================================================================= */

    /**
     * @return array<int, array<string, mixed>>
     */
    public function danhSachNhaCungCap(): array
    {
        return $this->pdo->query(
            'SELECT * FROM nha_cung_cap WHERE deleted_at IS NULL ORDER BY id DESC'
        )->fetchAll();
    }

    public function taoNhaCungCap(array $data, int $nhanVienId, string $vaiTro): int
    {
        $ten = trim((string) ($data['ten_ncc'] ?? ''));
        $sdt = trim((string) ($data['so_dien_thoai'] ?? ''));
        $diaChi = trim((string) ($data['dia_chi'] ?? ''));

        if ($ten === '') {
            throw new InvalidArgumentException('Tên nhà cung cấp không được để trống.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO nha_cung_cap (ten_ncc, so_dien_thoai, dia_chi) VALUES (?, ?, ?)'
        );
        $stmt->execute([
            mb_substr($ten, 0, 150),
            $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
            $diaChi !== '' ? mb_substr($diaChi, 0, 255) : null,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        $this->audit->ghiNhatKy($nhanVienId, $vaiTro, 'TAO_NCC', 'nha_cung_cap', $newId, null, [
            'ten_ncc'       => $ten,
            'so_dien_thoai' => $sdt,
            'dia_chi'       => $diaChi,
        ]);

        return $newId;
    }

    public function capNhatNhaCungCap(int $id, array $data, int $nhanVienId, string $vaiTro): void
    {
        $stmtOld = $this->pdo->prepare('SELECT * FROM nha_cung_cap WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmtOld->execute([$id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy nhà cung cấp.');
        }

        $ten = trim((string) ($data['ten_ncc'] ?? ''));
        $sdt = trim((string) ($data['so_dien_thoai'] ?? ''));
        $diaChi = trim((string) ($data['dia_chi'] ?? ''));

        if ($ten === '') {
            throw new InvalidArgumentException('Tên nhà cung cấp không được để trống.');
        }

        $this->pdo->prepare(
            'UPDATE nha_cung_cap SET ten_ncc = ?, so_dien_thoai = ?, dia_chi = ? WHERE id = ? AND deleted_at IS NULL'
        )->execute([
            mb_substr($ten, 0, 150),
            $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
            $diaChi !== '' ? mb_substr($diaChi, 0, 255) : null,
            $id,
        ]);

        $this->audit->ghiNhatKy($nhanVienId, $vaiTro, 'SUA_NCC', 'nha_cung_cap', $id, $oldRow, [
            'ten_ncc'       => $ten,
            'so_dien_thoai' => $sdt,
            'dia_chi'       => $diaChi,
        ]);
    }

    public function xoaMemNhaCungCap(int $id, int $nhanVienId, string $vaiTro): void
    {
        $stmtOld = $this->pdo->prepare('SELECT * FROM nha_cung_cap WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmtOld->execute([$id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy nhà cung cấp cần xóa.');
        }

        $this->pdo->prepare('UPDATE nha_cung_cap SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')
            ->execute([$id]);

        $this->audit->ghiNhatKy($nhanVienId, $vaiTro, 'XOA_NCC', 'nha_cung_cap', $id, [
            'ten_ncc' => $oldRow['ten_ncc'],
        ], ['deleted_at' => date('Y-m-d H:i:s')]);
    }

    /* =========================================================================
     * SẢN PHẨM & UPLOAD ẢNH
     * ========================================================================= */

    /**
     * @return array<int, array<string, mixed>>
     */
    public function danhSachSanPham(bool $onlyAvailable = false): array
    {
        $where = ['sp.deleted_at IS NULL'];
        if ($onlyAvailable) {
            $where[] = "sp.trang_thai = 'dang_ban'";
            $where[] = 'sp.ton_kho > 0';
        }

        return $this->pdo->query(
            'SELECT sp.*, ncc.ten_ncc
             FROM san_pham sp
             LEFT JOIN nha_cung_cap ncc ON ncc.id = sp.nha_cung_cap_id AND ncc.deleted_at IS NULL
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY sp.danh_muc ASC, sp.id DESC'
        )->fetchAll();
    }

    public function uploadAnhSanPham(?array $file): string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return '';
        }

        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Tải ảnh lên thất bại (Mã lỗi upload: ' . (int) $file['error'] . ').');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > MAX_UPLOAD_SIZE) {
            throw new InvalidArgumentException('Dung lượng ảnh không hợp lệ (tối đa 2MB).');
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            throw new InvalidArgumentException('Chỉ chấp nhận ảnh định dạng JPG, JPEG, PNG hoặc WEBP.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Tệp upload không hợp lệ.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($mimeMap[$mime])) {
            throw new InvalidArgumentException('Nội dung file không phải ảnh hợp lệ (MIME: ' . $mime . ').');
        }

        $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'products';
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
            throw new RuntimeException('Không thể tạo thư mục lưu ảnh sản phẩm.');
        }

        $fileName = 'prod_' . bin2hex(random_bytes(16)) . '.' . $mimeMap[$mime];
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $fileName;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            throw new RuntimeException('Không thể lưu file ảnh lên máy chủ.');
        }

        return 'uploads/products/' . $fileName;
    }

    public function taoSanPham(array $data, ?array $imageFile, int $nhanVienId, string $vaiTro): int
    {
        $ten = trim((string) ($data['ten_san_pham'] ?? ''));
        $danhMuc = (string) ($data['danh_muc'] ?? 'do_an');
        $nccId = !empty($data['nha_cung_cap_id']) ? (int) $data['nha_cung_cap_id'] : null;
        $giaVon = (float) ($data['gia_von'] ?? 0);
        $giaBan = (float) ($data['gia_ban'] ?? 0);
        $tonKho = (int) ($data['ton_kho'] ?? 0);
        $nguongCanhBao = (int) ($data['nguong_canh_bao'] ?? 5);
        $trangThai = (string) ($data['trang_thai'] ?? 'dang_ban');

        if ($ten === '') {
            throw new InvalidArgumentException('Tên sản phẩm không được để trống.');
        }
        if (!in_array($danhMuc, ['do_an', 'nuoc_uong', 'the_game', 'khac'], true)) {
            throw new InvalidArgumentException('Danh mục sản phẩm không hợp lệ.');
        }
        if ($giaVon < 0 || $giaBan < 0 || $tonKho < 0 || $nguongCanhBao < 0) {
            throw new InvalidArgumentException('Giá vốn, giá bán, tồn kho và ngưỡng cảnh báo không được âm.');
        }
        if (!in_array($trangThai, ['dang_ban', 'ngung_ban'], true)) {
            throw new InvalidArgumentException('Trạng thái sản phẩm không hợp lệ.');
        }

        $imagePath = $this->uploadAnhSanPham($imageFile);

        $stmt = $this->pdo->prepare(
            'INSERT INTO san_pham
             (nha_cung_cap_id, ten_san_pham, danh_muc, gia_von, gia_ban, ton_kho, nguong_canh_bao, hinh_anh, trang_thai)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $nccId,
            mb_substr($ten, 0, 150),
            $danhMuc,
            round($giaVon, 2),
            round($giaBan, 2),
            $tonKho,
            $nguongCanhBao,
            $imagePath !== '' ? $imagePath : null,
            $trangThai,
        ]);

        $newId = (int) $this->pdo->lastInsertId();

        if ($tonKho > 0) {
            $this->pdo->prepare(
                "INSERT INTO lich_su_kho
                 (san_pham_id, nhan_vien_id, nha_cung_cap_id, loai, so_luong_thay_doi, ton_truoc, ton_sau, don_gia_nhap, ghi_chu)
                 VALUES (?, ?, ?, 'nhap_kho', ?, 0, ?, ?, 'Khởi tạo tồn kho ban đầu')"
            )->execute([$newId, $nhanVienId, $nccId, $tonKho, $tonKho, round($giaVon, 2)]);
        }

        $this->audit->ghiNhatKy($nhanVienId, $vaiTro, 'TAO_SAN_PHAM', 'san_pham', $newId, null, [
            'ten_san_pham' => $ten,
            'danh_muc'     => $danhMuc,
            'gia_von'      => $giaVon,
            'gia_ban'      => $giaBan,
            'ton_kho'      => $tonKho,
            'trang_thai'   => $trangThai,
        ]);

        return $newId;
    }

    public function capNhatSanPham(int $id, array $data, ?array $imageFile, int $nhanVienId, string $vaiTro): void
    {
        $stmtOld = $this->pdo->prepare('SELECT * FROM san_pham WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmtOld->execute([$id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy sản phẩm.');
        }

        $ten = trim((string) ($data['ten_san_pham'] ?? ''));
        $danhMuc = (string) ($data['danh_muc'] ?? 'do_an');
        $nccId = !empty($data['nha_cung_cap_id']) ? (int) $data['nha_cung_cap_id'] : null;
        $giaVon = (float) ($data['gia_von'] ?? 0);
        $giaBan = (float) ($data['gia_ban'] ?? 0);
        $nguongCanhBao = (int) ($data['nguong_canh_bao'] ?? 5);
        $trangThai = (string) ($data['trang_thai'] ?? 'dang_ban');

        if ($ten === '') {
            throw new InvalidArgumentException('Tên sản phẩm không được để trống.');
        }
        if (!in_array($danhMuc, ['do_an', 'nuoc_uong', 'the_game', 'khac'], true)) {
            throw new InvalidArgumentException('Danh mục sản phẩm không hợp lệ.');
        }
        if ($giaVon < 0 || $giaBan < 0 || $nguongCanhBao < 0) {
            throw new InvalidArgumentException('Giá vốn, giá bán và ngưỡng cảnh báo không được âm.');
        }
        if (!in_array($trangThai, ['dang_ban', 'ngung_ban'], true)) {
            throw new InvalidArgumentException('Trạng thái sản phẩm không hợp lệ.');
        }

        $newImagePath = $this->uploadAnhSanPham($imageFile);
        $finalImage = $newImagePath !== '' ? $newImagePath : ($oldRow['hinh_anh'] ?? null);

        $this->pdo->prepare(
            'UPDATE san_pham
             SET nha_cung_cap_id = ?, ten_san_pham = ?, danh_muc = ?, gia_von = ?,
                 gia_ban = ?, nguong_canh_bao = ?, hinh_anh = ?, trang_thai = ?
             WHERE id = ? AND deleted_at IS NULL'
        )->execute([
            $nccId,
            mb_substr($ten, 0, 150),
            $danhMuc,
            round($giaVon, 2),
            round($giaBan, 2),
            $nguongCanhBao,
            $finalImage,
            $trangThai,
            $id,
        ]);

        if ($newImagePath !== '' && !empty($oldRow['hinh_anh'])) {
            $oldFullPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $oldRow['hinh_anh']);
            if (is_file($oldFullPath)) {
                @unlink($oldFullPath);
            }
        }

        $this->audit->ghiNhatKy(
            $nhanVienId,
            $vaiTro,
            'SUA_SAN_PHAM',
            'san_pham',
            $id,
            [
                'ten_san_pham' => $oldRow['ten_san_pham'],
                'gia_von'      => (float) $oldRow['gia_von'],
                'gia_ban'      => (float) $oldRow['gia_ban'],
                'trang_thai'   => $oldRow['trang_thai'],
            ],
            [
                'ten_san_pham' => $ten,
                'gia_von'      => $giaVon,
                'gia_ban'      => $giaBan,
                'trang_thai'   => $trangThai,
            ]
        );
    }

    public function xoaMemSanPham(int $id, int $nhanVienId, string $vaiTro): void
    {
        $stmtOld = $this->pdo->prepare('SELECT * FROM san_pham WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmtOld->execute([$id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy sản phẩm cần xóa.');
        }

        $stmtPending = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM chi_tiet_don ct
             INNER JOIN don_hang dh ON dh.id = ct.don_hang_id
             WHERE ct.san_pham_id = ? AND dh.trang_thai IN ('cho_duyet', 'dang_lam')"
        );
        $stmtPending->execute([$id]);
        if ((int) $stmtPending->fetchColumn() > 0) {
            throw new RuntimeException('Không thể xóa sản phẩm đang nằm trong đơn hàng chờ duyệt hoặc đang làm.');
        }

        $this->pdo->prepare('UPDATE san_pham SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')
            ->execute([$id]);

        $this->audit->ghiNhatKy($nhanVienId, $vaiTro, 'XOA_SAN_PHAM', 'san_pham', $id, [
            'ten_san_pham' => $oldRow['ten_san_pham'],
        ], ['deleted_at' => date('Y-m-d H:i:s')]);
    }

    /* =========================================================================
     * NHẬP KHO & KIỂM KÊ KHO
     * ========================================================================= */

    public function nhapKho(
        int $sanPhamId,
        int $nhanVienId,
        int $soLuong,
        ?float $donGiaNhap = null,
        ?int $nhaCungCapId = null,
        string $ghiChu = ''
    ): void {
        if ($soLuong <= 0) {
            throw new InvalidArgumentException('Số lượng nhập kho phải lớn hơn 0.');
        }
        if ($donGiaNhap !== null && $donGiaNhap < 0) {
            throw new InvalidArgumentException('Đơn giá nhập không được âm.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                'SELECT * FROM san_pham WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
            );
            $stmtLock->execute([$sanPhamId]);
            $sp = $stmtLock->fetch();
            if (!$sp) {
                throw new RuntimeException('Không tìm thấy sản phẩm cần nhập kho.');
            }

            $tonTruoc = (int) $sp['ton_kho'];
            $tonSau = $tonTruoc + $soLuong;
            $giaVonMoi = ($donGiaNhap !== null) ? round($donGiaNhap, 2) : (float) $sp['gia_von'];
            $nccFinal = $nhaCungCapId ?: ($sp['nha_cung_cap_id'] !== null ? (int) $sp['nha_cung_cap_id'] : null);

            $this->pdo->prepare(
                'UPDATE san_pham SET ton_kho = ?, gia_von = ? WHERE id = ?'
            )->execute([$tonSau, $giaVonMoi, $sanPhamId]);

            $this->pdo->prepare(
                "INSERT INTO lich_su_kho
                 (san_pham_id, nhan_vien_id, nha_cung_cap_id, loai, so_luong_thay_doi, ton_truoc, ton_sau, don_gia_nhap, ghi_chu)
                 VALUES (?, ?, ?, 'nhap_kho', ?, ?, ?, ?, ?)"
            )->execute([
                $sanPhamId,
                $nhanVienId,
                $nccFinal,
                $soLuong,
                $tonTruoc,
                $tonSau,
                $donGiaNhap !== null ? round($donGiaNhap, 2) : null,
                $ghiChu !== '' ? mb_substr(trim($ghiChu), 0, 255) : 'Nhập kho hàng hóa',
            ]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'admin',
                'NHAP_KHO',
                'san_pham',
                $sanPhamId,
                ['ton_kho' => $tonTruoc, 'gia_von' => (float) $sp['gia_von']],
                ['ton_kho' => $tonSau, 'gia_von' => $giaVonMoi, 'so_luong_nhap' => $soLuong]
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function kiemKeKho(int $sanPhamId, int $nhanVienId, int $tonThucTe, string $ghiChu = ''): void
    {
        if ($tonThucTe < 0) {
            throw new InvalidArgumentException('Số lượng tồn thực tế không được âm.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                'SELECT * FROM san_pham WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
            );
            $stmtLock->execute([$sanPhamId]);
            $sp = $stmtLock->fetch();
            if (!$sp) {
                throw new RuntimeException('Không tìm thấy sản phẩm cần kiểm kê.');
            }

            $tonTruoc = (int) $sp['ton_kho'];
            $chenhLech = $tonThucTe - $tonTruoc;

            $this->pdo->prepare('UPDATE san_pham SET ton_kho = ? WHERE id = ?')
                ->execute([$tonThucTe, $sanPhamId]);

            $this->pdo->prepare(
                "INSERT INTO lich_su_kho
                 (san_pham_id, nhan_vien_id, nha_cung_cap_id, loai, so_luong_thay_doi, ton_truoc, ton_sau, don_gia_nhap, ghi_chu)
                 VALUES (?, ?, NULL, 'kiem_ke', ?, ?, ?, NULL, ?)"
            )->execute([
                $sanPhamId,
                $nhanVienId,
                $chenhLech,
                $tonTruoc,
                $tonThucTe,
                $ghiChu !== '' ? mb_substr(trim($ghiChu), 0, 255) : 'Kiểm kê điều chỉnh tồn kho',
            ]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'admin',
                'KIEM_KE_KHO',
                'san_pham',
                $sanPhamId,
                ['ton_kho' => $tonTruoc],
                ['ton_kho' => $tonThucTe, 'chenh_lech' => $chenhLech, 'ghi_chu' => $ghiChu]
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /* =========================================================================
     * ĐƠN HÀNG DỊCH VỤ (Chờ duyệt -> Đang làm -> Đã giao / Hủy hoàn tồn)
     * ========================================================================= */

    /**
     * @param array<int, array{san_pham_id: int, so_luong: int}> $items
     */
    public function taoDonHang(
        array $items,
        string $hinhThucTt,
        ?int $mayId = null,
        ?int $phienChoiId = null,
        ?int $hoiVienId = null,
        ?int $caId = null,
        ?int $nhanVienTaoId = null,
        string $ghiChu = ''
    ): int {
        if (!in_array($hinhThucTt, ['cong_vao_phien', 'tru_tai_khoan', 'tien_mat', 'chuyen_khoan'], true)) {
            throw new InvalidArgumentException('Hình thức thanh toán đơn hàng không hợp lệ.');
        }

        $grouped = [];
        foreach ($items as $item) {
            $spId = (int) ($item['san_pham_id'] ?? 0);
            $qty = (int) ($item['so_luong'] ?? 0);
            if ($spId > 0 && $qty > 0) {
                $grouped[$spId] = ($grouped[$spId] ?? 0) + $qty;
            }
        }
        if ($grouped === []) {
            throw new InvalidArgumentException('Vui lòng chọn ít nhất 1 món với số lượng lớn hơn 0.');
        }
        ksort($grouped);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $phien = null;
            if ($phienChoiId !== null && $phienChoiId > 0) {
                $stmtPhien = $this->pdo->prepare('SELECT * FROM phien_choi WHERE id = ? LIMIT 1');
                $stmtPhien->execute([$phienChoiId]);
                $phien = $stmtPhien->fetch();
            }

            if ($hinhThucTt === 'cong_vao_phien') {
                if (!$phien || $phien['trang_thai'] !== 'dang_choi') {
                    throw new RuntimeException('Phiên chơi không còn hoạt động để cộng vào phiên.');
                }
            }

            $actorNvId = $nhanVienTaoId;
            if (!$actorNvId && $phien && !empty($phien['nv_mo_id'])) {
                $actorNvId = (int) $phien['nv_mo_id'];
            }
            if (!$actorNvId) {
                $actorNvId = (int) $this->pdo->query("SELECT id FROM nhan_vien WHERE trang_thai = 'hoat_dong' ORDER BY id ASC LIMIT 1")->fetchColumn();
            }
            if ($actorNvId <= 0) {
                throw new RuntimeException('Không xác định được nhân viên ghi nhận xuất kho.');
            }

            $chiTietRows = [];
            $tongTien = 0.0;

            $stmtLockSp = $this->pdo->prepare(
                'SELECT id, ten_san_pham, gia_ban, gia_von, ton_kho, trang_thai
                 FROM san_pham
                 WHERE id = ? AND deleted_at IS NULL
                 FOR UPDATE'
            );
            $stmtAtomicDeduct = $this->pdo->prepare(
                "UPDATE san_pham
                 SET ton_kho = ton_kho - ?
                 WHERE id = ? AND ton_kho >= ? AND trang_thai = 'dang_ban' AND deleted_at IS NULL"
            );
            $stmtLogKho = $this->pdo->prepare(
                "INSERT INTO lich_su_kho
                 (san_pham_id, nhan_vien_id, nha_cung_cap_id, loai, so_luong_thay_doi, ton_truoc, ton_sau, don_gia_nhap, ghi_chu)
                 VALUES (?, ?, NULL, 'ban_hang', ?, ?, ?, NULL, ?)"
            );

            foreach ($grouped as $spId => $qty) {
                $stmtLockSp->execute([$spId]);
                $sp = $stmtLockSp->fetch();
                if (!$sp) {
                    throw new RuntimeException('Sản phẩm #' . $spId . ' không tồn tại hoặc đã bị xóa.');
                }

                $tonTruoc = (int) $sp['ton_kho'];
                $stmtAtomicDeduct->execute([$qty, $spId, $qty]);
                if ($stmtAtomicDeduct->rowCount() === 0) {
                    throw new RuntimeException(
                        sprintf('Sản phẩm "%s" không đủ tồn kho (còn %d) hoặc đã ngừng bán!', $sp['ten_san_pham'], $tonTruoc)
                    );
                }

                $tonSau = $tonTruoc - $qty;
                $donGia = round((float) $sp['gia_ban'], 2);
                $giaVon = round((float) $sp['gia_von'], 2);
                $thanhTien = round($donGia * $qty, 2);
                $tongTien = round($tongTien + $thanhTien, 2);

                $chiTietRows[] = [
                    'san_pham_id'      => $spId,
                    'ten_mon_snapshot' => (string) $sp['ten_san_pham'],
                    'don_gia_snapshot' => $donGia,
                    'gia_von_snapshot' => $giaVon,
                    'so_luong'         => $qty,
                    'thanh_tien'       => $thanhTien,
                    'ton_truoc'        => $tonTruoc,
                    'ton_sau'          => $tonSau,
                ];
            }

            if ($hinhThucTt === 'tru_tai_khoan') {
                if (!$hoiVienId || $hoiVienId <= 0) {
                    throw new InvalidArgumentException('Chỉ hội viên mới có thể thanh toán trừ tài khoản.');
                }
                $stmtHv = $this->pdo->prepare('SELECT so_du_thuc, so_du_km FROM hoi_vien WHERE id = ? AND deleted_at IS NULL LIMIT 1');
                $stmtHv->execute([$hoiVienId]);
                $hv = $stmtHv->fetch();
                if (!$hv || round((float) $hv['so_du_thuc'] + (float) $hv['so_du_km'], 2) < $tongTien) {
                    throw new RuntimeException('Số dư tài khoản hội viên không đủ để thanh toán đơn hàng này.');
                }
            }

            $stmtDon = $this->pdo->prepare(
                "INSERT INTO don_hang
                 (phien_choi_id, may_id, hoi_vien_id, ca_id, nhan_vien_duyet_id, tong_tien, hinh_thuc_tt, trang_thai, ghi_chu)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, 'cho_duyet', ?)"
            );
            $stmtDon->execute([
                $phienChoiId,
                $mayId,
                $hoiVienId,
                $caId,
                $tongTien,
                $hinhThucTt,
                $ghiChu !== '' ? mb_substr(trim($ghiChu), 0, 255) : null,
            ]);
            $donHangId = (int) $this->pdo->lastInsertId();

            $stmtCt = $this->pdo->prepare(
                'INSERT INTO chi_tiet_don
                 (don_hang_id, san_pham_id, ten_mon_snapshot, don_gia_snapshot, gia_von_snapshot, so_luong, thanh_tien)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($chiTietRows as $ct) {
                $stmtCt->execute([
                    $donHangId,
                    $ct['san_pham_id'],
                    $ct['ten_mon_snapshot'],
                    $ct['don_gia_snapshot'],
                    $ct['gia_von_snapshot'],
                    $ct['so_luong'],
                    $ct['thanh_tien'],
                ]);

                $stmtLogKho->execute([
                    $ct['san_pham_id'],
                    $actorNvId,
                    -$ct['so_luong'],
                    $ct['ton_truoc'],
                    $ct['ton_sau'],
                    'Xuất bán cho đơn hàng #' . $donHangId,
                ]);
            }

            if ($ownTx) {
                $this->pdo->commit();
            }

            return $donHangId;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Chuyển đơn từ 'cho_duyet' sang 'dang_lam' (để khách ở máy thấy tiến trình đang chuẩn bị món).
     */
    public function chuyenDangLam(int $donHangId, int $nhanVienId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                "SELECT * FROM don_hang WHERE id = ? AND trang_thai = 'cho_duyet' FOR UPDATE"
            );
            $stmtLock->execute([$donHangId]);
            $don = $stmtLock->fetch();
            if (!$don) {
                throw new RuntimeException('Đơn hàng không tồn tại hoặc không ở trạng thái chờ duyệt.');
            }

            $stmtUpdate = $this->pdo->prepare(
                "UPDATE don_hang SET trang_thai = 'dang_lam', nhan_vien_duyet_id = ? WHERE id = ? AND trang_thai = 'cho_duyet'"
            );
            $stmtUpdate->execute([$nhanVienId, $donHangId]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'thu_ngan',
                'NHAN_LAM_DON',
                'don_hang',
                $donHangId,
                ['trang_thai' => 'cho_duyet'],
                ['trang_thai' => 'dang_lam']
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Duyệt & giao đơn hàng đang ở trạng thái 'cho_duyet' hoặc 'dang_lam'.
     */
    public function duyetGiaoDon(int $donHangId, int $nhanVienId, int $caId, ?string $overrideHinhThuc = null): void
    {
        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmtLock = $this->pdo->prepare(
                "SELECT * FROM don_hang WHERE id = ? AND trang_thai IN ('cho_duyet', 'dang_lam') FOR UPDATE"
            );
            $stmtLock->execute([$donHangId]);
            $don = $stmtLock->fetch();

            if (!$don) {
                throw new RuntimeException('Đơn hàng không tồn tại hoặc đã hoàn tất/hủy trước đó.');
            }

            $hinhThuc = $overrideHinhThuc ?? (string) $don['hinh_thuc_tt'];
            if (!in_array($hinhThuc, ['cong_vao_phien', 'tru_tai_khoan', 'tien_mat', 'chuyen_khoan'], true)) {
                throw new InvalidArgumentException('Hình thức thanh toán không hợp lệ.');
            }

            $tongTien = round((float) $don['tong_tien'], 2);

            if ($hinhThuc === 'cong_vao_phien') {
                $stmtPhien = $this->pdo->prepare("SELECT id, trang_thai FROM phien_choi WHERE id = ? FOR UPDATE");
                $stmtPhien->execute([(int) $don['phien_choi_id']]);
                $phien = $stmtPhien->fetch();
                if (!$phien || $phien['trang_thai'] !== 'dang_choi') {
                    throw new RuntimeException('Phiên chơi đã kết thúc! Vui lòng chọn thu Tiền mặt / Chuyển khoản hoặc Hủy đơn.');
                }
            } elseif ($hinhThuc === 'tru_tai_khoan') {
                $hoiVienService = new HoiVienService($this->pdo);
                $hoiVienService->truTienTaiKhoan(
                    (int) $don['hoi_vien_id'],
                    $tongTien,
                    $caId,
                    $nhanVienId,
                    'do_an',
                    'don_hang',
                    $donHangId,
                    'Thanh toán đơn dịch vụ #' . $donHangId
                );
            } else {
                $this->pdo->prepare(
                    "INSERT INTO giao_dich
                     (ca_id, hoi_vien_id, nhan_vien_id, loai, phuong_thuc, so_tien,
                      tham_chieu_loai, tham_chieu_id, idempotency_key, ghi_chu)
                     VALUES (?, ?, ?, 'do_an', ?, ?, 'don_hang', ?, NULL, ?)"
                )->execute([
                    $caId,
                    $don['hoi_vien_id'] !== null ? (int) $don['hoi_vien_id'] : null,
                    $nhanVienId,
                    $hinhThuc,
                    $tongTien,
                    $donHangId,
                    'Thu tiền đơn dịch vụ #' . $donHangId,
                ]);
            }

            $this->pdo->prepare(
                "UPDATE don_hang
                 SET trang_thai = 'da_giao', hinh_thuc_tt = ?, nhan_vien_duyet_id = ?, ca_id = ?
                 WHERE id = ? AND trang_thai IN ('cho_duyet', 'dang_lam')"
            )->execute([$hinhThuc, $nhanVienId, $caId, $donHangId]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'thu_ngan',
                'DUYET_GIAO_DON',
                'don_hang',
                $donHangId,
                ['trang_thai' => $don['trang_thai'], 'hinh_thuc_tt' => $don['hinh_thuc_tt']],
                ['trang_thai' => 'da_giao', 'hinh_thuc_tt' => $hinhThuc, 'tong_tien' => $tongTien]
            );

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Hủy đơn hàng đang 'cho_duyet' hoặc 'dang_lam' và hoàn trả tồn kho cho từng món.
     */
    public function huyDonHang(int $donHangId, int $nhanVienId, string $lyDo = ''): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                "SELECT * FROM don_hang WHERE id = ? AND trang_thai IN ('cho_duyet', 'dang_lam') FOR UPDATE"
            );
            $stmtLock->execute([$donHangId]);
            $don = $stmtLock->fetch();

            if (!$don) {
                throw new RuntimeException('Đơn hàng không tồn tại hoặc đã hoàn tất/hủy trước đó.');
            }

            $stmtItems = $this->pdo->prepare(
                'SELECT * FROM chi_tiet_don WHERE don_hang_id = ? ORDER BY san_pham_id ASC'
            );
            $stmtItems->execute([$donHangId]);
            $items = $stmtItems->fetchAll();

            $stmtLockSp = $this->pdo->prepare('SELECT id, ton_kho FROM san_pham WHERE id = ? FOR UPDATE');
            $stmtRestoreSp = $this->pdo->prepare('UPDATE san_pham SET ton_kho = ? WHERE id = ?');
            $stmtLogKho = $this->pdo->prepare(
                "INSERT INTO lich_su_kho
                 (san_pham_id, nhan_vien_id, nha_cung_cap_id, loai, so_luong_thay_doi, ton_truoc, ton_sau, don_gia_nhap, ghi_chu)
                 VALUES (?, ?, NULL, 'hoan_nhap', ?, ?, ?, NULL, ?)"
            );

            $lyDoClean = trim($lyDo);
            $noteKho = 'Hoàn nhập do hủy đơn #' . $donHangId . ($lyDoClean !== '' ? (': ' . $lyDoClean) : '');

            foreach ($items as $item) {
                $spId = (int) $item['san_pham_id'];
                $qty = (int) $item['so_luong'];

                $stmtLockSp->execute([$spId]);
                $sp = $stmtLockSp->fetch();
                if ($sp) {
                    $tonTruoc = (int) $sp['ton_kho'];
                    $tonSau = $tonTruoc + $qty;
                    $stmtRestoreSp->execute([$tonSau, $spId]);

                    $stmtLogKho->execute([
                        $spId,
                        $nhanVienId,
                        $qty,
                        $tonTruoc,
                        $tonSau,
                        mb_substr($noteKho, 0, 255),
                    ]);
                }
            }

            $ghiChuMoi = trim((string) ($don['ghi_chu'] ?? ''));
            if ($lyDoClean !== '') {
                $ghiChuMoi = $ghiChuMoi !== '' ? ($ghiChuMoi . ' | Hủy: ' . $lyDoClean) : ('Hủy: ' . $lyDoClean);
            }

            $this->pdo->prepare(
                "UPDATE don_hang
                 SET trang_thai = 'da_huy', nhan_vien_duyet_id = ?, ghi_chu = ?
                 WHERE id = ? AND trang_thai IN ('cho_duyet', 'dang_lam')"
            )->execute([
                $nhanVienId,
                $ghiChuMoi !== '' ? mb_substr($ghiChuMoi, 0, 255) : null,
                $donHangId,
            ]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'thu_ngan',
                'HUY_DON_HANG',
                'don_hang',
                $donHangId,
                ['trang_thai' => $don['trang_thai']],
                ['trang_thai' => 'da_huy', 'ly_do' => $lyDoClean]
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bán lẻ trực tiếp tại quầy (tạo đơn + duyệt giao ngay trong 1 transaction).
     *
     * @param array<int, array{san_pham_id: int, so_luong: int}> $items
     */
    public function banLeTaiQuay(
        array $items,
        string $hinhThucTt,
        int $nhanVienId,
        int $caId,
        ?int $hoiVienId = null,
        string $ghiChu = ''
    ): int {
        if (!in_array($hinhThucTt, ['tien_mat', 'chuyen_khoan'], true)) {
            throw new InvalidArgumentException('Bán lẻ tại quầy chỉ nhận Tiền mặt hoặc Chuyển khoản.');
        }

        $this->pdo->beginTransaction();
        try {
            $donId = $this->taoDonHang($items, $hinhThucTt, null, null, $hoiVienId, $caId, $nhanVienId, $ghiChu);
            $this->duyetGiaoDon($donId, $nhanVienId, $caId);
            $this->pdo->commit();
            return $donId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}