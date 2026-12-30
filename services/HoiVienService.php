<?php
/**
 * Dịch vụ quản lý hội viên, nạp tiền (tách thực/KM, idempotency_key), trừ tiền và duyệt nạp QR.
 */

class HoiVienService
{
    private const MUC_LEN_HANG = [
        'bac'  => 500000,
        'vang' => 2000000,
        'vip'  => 5000000,
    ];

    private PDO $pdo;
    private AuditService $audit;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->audit = new AuditService($pdo);
    }

    public function danhSach(string $search = '', string $trangThai = ''): array
    {
        $where = ['deleted_at IS NULL'];
        $params = [];

        $search = trim($search);
        if ($search !== '') {
            $where[] = '(ten_dang_nhap LIKE ? OR ho_ten LIKE ? OR so_dien_thoai LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (in_array($trangThai, ['hoat_dong', 'khoa'], true)) {
            $where[] = 'trang_thai = ?';
            $params[] = $trangThai;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, ten_dang_nhap, ho_ten, so_dien_thoai, hang_thanh_vien,
                    so_du_thuc, so_du_km, trang_thai, created_at, updated_at
             FROM hoi_vien
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY id DESC'
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function layTheoId(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, ten_dang_nhap, ho_ten, so_dien_thoai, hang_thanh_vien,
                    so_du_thuc, so_du_km, trang_thai, created_at, updated_at
             FROM hoi_vien
             WHERE id = ? AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function taoMoi(array $data, int $nhanVienId, string $vaiTro): int
    {
        $tenDangNhap = trim((string) ($data['ten_dang_nhap'] ?? ''));
        $matKhau = (string) ($data['mat_khau'] ?? '');
        $hoTen = trim((string) ($data['ho_ten'] ?? ''));
        $sdt = trim((string) ($data['so_dien_thoai'] ?? ''));
        $hang = (string) ($data['hang_thanh_vien'] ?? 'thuong');
        $trangThai = (string) ($data['trang_thai'] ?? 'hoat_dong');

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $tenDangNhap)) {
            throw new InvalidArgumentException('Tên đăng nhập phải dài 3-50 ký tự (chỉ gồm chữ, số, _, ., -).');
        }
        if (mb_strlen($matKhau) < 6) {
            throw new InvalidArgumentException('Mật khẩu hội viên phải có ít nhất 6 ký tự.');
        }
        if ($hoTen === '') {
            throw new InvalidArgumentException('Họ tên hội viên không được để trống.');
        }
        if (!in_array($hang, ['thuong', 'bac', 'vang', 'vip'], true)) {
            throw new InvalidArgumentException('Hạng thành viên không hợp lệ.');
        }
        if (!in_array($trangThai, ['hoat_dong', 'khoa'], true)) {
            throw new InvalidArgumentException('Trạng thái không hợp lệ.');
        }

        $hash = password_hash($matKhau, PASSWORD_DEFAULT);

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO hoi_vien (ten_dang_nhap, mat_khau, ho_ten, so_dien_thoai, hang_thanh_vien, trang_thai)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $tenDangNhap,
                $hash,
                mb_substr($hoTen, 0, 100),
                $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
                $hang,
                $trangThai,
            ]);
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($sqlState === '23000' || $driverCode === 1062) {
                throw new RuntimeException('Tên đăng nhập hoặc số điện thoại đã tồn tại.');
            }
            throw $e;
        }

        $newId = (int) $this->pdo->lastInsertId();
        $this->audit->ghiNhatKy($nhanVienId, $vaiTro, 'TAO_HOI_VIEN', 'hoi_vien', $newId, null, [
            'ten_dang_nhap'   => $tenDangNhap,
            'ho_ten'          => $hoTen,
            'so_dien_thoai'   => $sdt,
            'hang_thanh_vien' => $hang,
            'trang_thai'      => $trangThai,
        ]);

        return $newId;
    }

    public function capNhat(int $id, array $data, int $nhanVienId, string $vaiTro): void
    {
        $oldRow = $this->layTheoId($id);
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy hội viên cần sửa.');
        }

        $hoTen = trim((string) ($data['ho_ten'] ?? ''));
        $sdt = trim((string) ($data['so_dien_thoai'] ?? ''));
        $hang = (string) ($data['hang_thanh_vien'] ?? 'thuong');
        $trangThai = (string) ($data['trang_thai'] ?? 'hoat_dong');
        $matKhauMoi = (string) ($data['mat_khau'] ?? '');

        if ($hoTen === '') {
            throw new InvalidArgumentException('Họ tên hội viên không được để trống.');
        }
        if (!in_array($hang, ['thuong', 'bac', 'vang', 'vip'], true)) {
            throw new InvalidArgumentException('Hạng thành viên không hợp lệ.');
        }
        if (!in_array($trangThai, ['hoat_dong', 'khoa'], true)) {
            throw new InvalidArgumentException('Trạng thái không hợp lệ.');
        }

        try {
            if ($matKhauMoi !== '') {
                if (mb_strlen($matKhauMoi) < 6) {
                    throw new InvalidArgumentException('Mật khẩu mới phải có ít nhất 6 ký tự.');
                }
                $stmt = $this->pdo->prepare(
                    'UPDATE hoi_vien
                     SET ho_ten = ?, so_dien_thoai = ?, hang_thanh_vien = ?, trang_thai = ?, mat_khau = ?
                     WHERE id = ? AND deleted_at IS NULL'
                );
                $stmt->execute([
                    mb_substr($hoTen, 0, 100),
                    $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
                    $hang,
                    $trangThai,
                    password_hash($matKhauMoi, PASSWORD_DEFAULT),
                    $id,
                ]);
            } else {
                $stmt = $this->pdo->prepare(
                    'UPDATE hoi_vien
                     SET ho_ten = ?, so_dien_thoai = ?, hang_thanh_vien = ?, trang_thai = ?
                     WHERE id = ? AND deleted_at IS NULL'
                );
                $stmt->execute([
                    mb_substr($hoTen, 0, 100),
                    $sdt !== '' ? mb_substr($sdt, 0, 20) : null,
                    $hang,
                    $trangThai,
                    $id,
                ]);
            }
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($sqlState === '23000' || $driverCode === 1062) {
                throw new RuntimeException('Số điện thoại này đã thuộc về hội viên khác.');
            }
            throw $e;
        }

        $this->audit->ghiNhatKy(
            $nhanVienId,
            $vaiTro,
            'SUA_HOI_VIEN',
            'hoi_vien',
            $id,
            [
                'ho_ten'          => $oldRow['ho_ten'],
                'so_dien_thoai'   => $oldRow['so_dien_thoai'],
                'hang_thanh_vien' => $oldRow['hang_thanh_vien'],
                'trang_thai'      => $oldRow['trang_thai'],
            ],
            [
                'ho_ten'          => $hoTen,
                'so_dien_thoai'   => $sdt,
                'hang_thanh_vien' => $hang,
                'trang_thai'      => $trangThai,
                'doi_mat_khau'    => $matKhauMoi !== '',
            ]
        );
    }

    public function doiTrangThai(int $id, int $nhanVienId, string $vaiTro): string
    {
        $oldRow = $this->layTheoId($id);
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy hội viên.');
        }

        $newStatus = $oldRow['trang_thai'] === 'hoat_dong' ? 'khoa' : 'hoat_dong';
        $this->pdo->prepare('UPDATE hoi_vien SET trang_thai = ? WHERE id = ? AND deleted_at IS NULL')
            ->execute([$newStatus, $id]);

        $this->audit->ghiNhatKy(
            $nhanVienId,
            $vaiTro,
            'DOI_TRANG_THAI_HOI_VIEN',
            'hoi_vien',
            $id,
            ['trang_thai' => $oldRow['trang_thai']],
            ['trang_thai' => $newStatus]
        );

        return $newStatus;
    }

    public function xoaMem(int $id, int $nhanVienId, string $vaiTro): void
    {
        $oldRow = $this->layTheoId($id);
        if (!$oldRow) {
            throw new RuntimeException('Không tìm thấy hội viên cần xóa.');
        }

        $stmtActive = $this->pdo->prepare(
            "SELECT COUNT(*) FROM phien_choi WHERE hoi_vien_id = ? AND trang_thai = 'dang_choi'"
        );
        $stmtActive->execute([$id]);
        if ((int) $stmtActive->fetchColumn() > 0) {
            throw new RuntimeException('Không thể xóa hội viên đang trong phiên chơi hoạt động.');
        }

        $this->pdo->prepare('UPDATE hoi_vien SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL')
            ->execute([$id]);

        $this->audit->ghiNhatKy(
            $nhanVienId,
            $vaiTro,
            'XOA_HOI_VIEN',
            'hoi_vien',
            $id,
            ['ten_dang_nhap' => $oldRow['ten_dang_nhap'], 'ho_ten' => $oldRow['ho_ten']],
            ['deleted_at' => date('Y-m-d H:i:s')]
        );
    }

    public function layKhuyenMaiDangHieuLuc(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id, ten_khuyen_mai, nap_toi_thieu, loai_tang, gia_tri_tang, tang_toi_da
             FROM khuyen_mai
             WHERE deleted_at IS NULL
               AND trang_thai = 'hoat_dong'
               AND NOW() BETWEEN ngay_bat_dau AND ngay_ket_thuc
             ORDER BY nap_toi_thieu DESC, id DESC"
        );
        return $stmt->fetchAll();
    }

    public function tinhKhuyenMaiTotNhat(float $soTien): ?array
    {
        if ($soTien <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT *
             FROM khuyen_mai
             WHERE deleted_at IS NULL
               AND trang_thai = 'hoat_dong'
               AND NOW() BETWEEN ngay_bat_dau AND ngay_ket_thuc
               AND nap_toi_thieu <= ?"
        );
        $stmt->execute([$soTien]);

        $best = null;
        $bestAmount = 0.0;

        foreach ($stmt->fetchAll() as $km) {
            if ($km['loai_tang'] === 'phan_tram') {
                $tienKm = round($soTien * ((float) $km['gia_tri_tang'] / 100), 2);
                if ($km['tang_toi_da'] !== null) {
                    $tienKm = min($tienKm, (float) $km['tang_toi_da']);
                }
            } else {
                $tienKm = round((float) $km['gia_tri_tang'], 2);
                if ($km['tang_toi_da'] !== null) {
                    $tienKm = min($tienKm, (float) $km['tang_toi_da']);
                }
            }

            if ($tienKm > $bestAmount) {
                $bestAmount = $tienKm;
                $best = $km;
            }
        }

        if ($best === null || $bestAmount <= 0) {
            return null;
        }

        return [
            'khuyen_mai' => $best,
            'tien_km'    => $bestAmount,
        ];
    }

    /**
     * Nạp tiền cho hội viên trong Transaction + FOR UPDATE + idempotency_key chống nạp 2 lần.
     * Hỗ trợ chạy độc lập hoặc bên trong transaction sẵn có.
     */
    public function napTien(
        int $hoiVienId,
        int $nhanVienId,
        int $caId,
        float $soTien,
        string $phuongThuc,
        string $idempotencyKey,
        string $ghiChu = ''
    ): int {
        if (!in_array($phuongThuc, ['tien_mat', 'chuyen_khoan'], true)) {
            throw new InvalidArgumentException('Phương thức nạp tiền không hợp lệ.');
        }
        $soTien = round($soTien, 2);
        if ($soTien <= 0) {
            throw new InvalidArgumentException('Số tiền nạp phải lớn hơn 0.');
        }
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '' || mb_strlen($idempotencyKey) > 64) {
            throw new InvalidArgumentException('Thiếu khóa chống trùng lặp giao dịch (idempotency_key).');
        }
        $ghiChu = mb_substr(trim($ghiChu), 0, 255);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmtLock = $this->pdo->prepare(
                'SELECT * FROM hoi_vien WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
            );
            $stmtLock->execute([$hoiVienId]);
            $hv = $stmtLock->fetch();

            if (!$hv) {
                throw new RuntimeException('Không tìm thấy hội viên.');
            }
            if ($hv['trang_thai'] !== 'hoat_dong') {
                throw new RuntimeException('Tài khoản hội viên đang bị khóa, không thể nạp tiền.');
            }

            $promoMatch = $this->tinhKhuyenMaiTotNhat($soTien);
            $tienKm = $promoMatch ? (float) $promoMatch['tien_km'] : 0.0;
            $kmId = $promoMatch ? (int) $promoMatch['khuyen_mai']['id'] : null;
            $kmTen = $promoMatch ? (string) $promoMatch['khuyen_mai']['ten_khuyen_mai'] : '';

            $thucTruoc = round((float) $hv['so_du_thuc'], 2);
            $kmTruoc = round((float) $hv['so_du_km'], 2);
            $thucSau = round($thucTruoc + $soTien, 2);
            $kmSau = round($kmTruoc + $tienKm, 2);

            $stmtUpd = $this->pdo->prepare(
                'UPDATE hoi_vien
                 SET so_du_thuc = so_du_thuc + ?, so_du_km = so_du_km + ?
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmtUpd->execute([$soTien, $tienKm, $hoiVienId]);
            if ($stmtUpd->rowCount() <= 0) {
                throw new RuntimeException('Không thể cập nhật số dư hội viên.');
            }

            $stmtGd1 = $this->pdo->prepare(
                "INSERT INTO giao_dich
                 (ca_id, hoi_vien_id, nhan_vien_id, loai, phuong_thuc, so_tien,
                  thuc_truoc, thuc_sau, km_truoc, km_sau,
                  tham_chieu_loai, tham_chieu_id, idempotency_key, ghi_chu)
                 VALUES (?, ?, ?, 'nap_tien', ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?)"
            );
            $stmtGd1->execute([
                $caId,
                $hoiVienId,
                $nhanVienId,
                $phuongThuc,
                $soTien,
                $thucTruoc,
                $thucSau,
                $kmTruoc,
                $kmTruoc,
                $idempotencyKey,
                $ghiChu !== '' ? $ghiChu : 'Nạp tiền tài khoản hội viên',
            ]);
            $napGdId = (int) $this->pdo->lastInsertId();

            if ($tienKm > 0 && $kmId !== null) {
                $stmtGd2 = $this->pdo->prepare(
                    "INSERT INTO giao_dich
                     (ca_id, hoi_vien_id, nhan_vien_id, loai, phuong_thuc, so_tien,
                      thuc_truoc, thuc_sau, km_truoc, km_sau,
                      tham_chieu_loai, tham_chieu_id, idempotency_key, ghi_chu)
                     VALUES (?, ?, ?, 'tang_khuyen_mai', 'so_du_km', ?, ?, ?, ?, ?, 'khuyen_mai', ?, NULL, ?)"
                );
                $stmtGd2->execute([
                    $caId,
                    $hoiVienId,
                    $nhanVienId,
                    $tienKm,
                    $thucSau,
                    $thucSau,
                    $kmTruoc,
                    $kmSau,
                    $kmId,
                    mb_substr('KM: ' . $kmTen . ' (GD nạp #' . $napGdId . ')', 0, 255),
                ]);
            }

            $this->capNhatHang($hoiVienId, (string) $hv['hang_thanh_vien']);

            if ($ownTx) {
                $this->pdo->commit();
            }
            return $napGdId;
        } catch (PDOException $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($sqlState === '23000' || $driverCode === 1062) {
                throw new RuntimeException('Giao dịch này đã được xử lý, không nạp lặp lại!');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function capNhatHang(int $hoiVienId, string $hangHienTai): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(so_tien), 0) FROM giao_dich WHERE hoi_vien_id = ? AND loai = 'nap_tien'"
        );
        $stmt->execute([$hoiVienId]);
        $tongNap = (float) $stmt->fetchColumn();

        $thuTu = ['thuong', 'bac', 'vang', 'vip'];
        $hangMoi = $hangHienTai;
        foreach (self::MUC_LEN_HANG as $hang => $muc) {
            if ($tongNap >= $muc && array_search($hang, $thuTu, true) > array_search($hangMoi, $thuTu, true)) {
                $hangMoi = $hang;
            }
        }

        if ($hangMoi !== $hangHienTai) {
            $this->pdo->prepare('UPDATE hoi_vien SET hang_thanh_vien = ? WHERE id = ?')
                ->execute([$hangMoi, $hoiVienId]);
        }
    }

    /**
     * Thu ngân duyệt yêu cầu nạp QR của hội viên (Transaction + FOR UPDATE + idempotency_key).
     */
    public function duyetYeuCauNapQr(int $yeuCauId, int $nhanVienId, int $caId): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                "SELECT * FROM yeu_cau_nap_qr WHERE id = ? AND trang_thai = 'cho_duyet' FOR UPDATE"
            );
            $stmtLock->execute([$yeuCauId]);
            $yc = $stmtLock->fetch();

            if (!$yc) {
                throw new RuntimeException('Yêu cầu nạp QR không tồn tại hoặc đã được xử lý trước đó.');
            }

            $note = 'Duyệt nạp QR #' . $yeuCauId;
            if (!empty($yc['ghi_chu'])) {
                $note .= ' - ' . $yc['ghi_chu'];
            }

            $gdId = $this->napTien(
                (int) $yc['hoi_vien_id'],
                $nhanVienId,
                $caId,
                (float) $yc['so_tien'],
                'chuyen_khoan',
                'qr_req_' . $yeuCauId,
                $note
            );

            $this->pdo->prepare(
                "UPDATE yeu_cau_nap_qr
                 SET trang_thai = 'da_duyet', nhan_vien_duyet_id = ?, ca_id = ?, giao_dich_id = ?
                 WHERE id = ? AND trang_thai = 'cho_duyet'"
            )->execute([$nhanVienId, $caId, $gdId, $yeuCauId]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'thu_ngan',
                'DUYET_NAP_QR',
                'yeu_cau_nap_qr',
                $yeuCauId,
                ['trang_thai' => 'cho_duyet'],
                ['trang_thai' => 'da_duyet', 'giao_dich_id' => $gdId, 'so_tien' => (float) $yc['so_tien']]
            );

            $this->pdo->commit();
            return $gdId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Thu ngân từ chối yêu cầu nạp QR kèm lý do.
     */
    public function tuChoiYeuCauNapQr(int $yeuCauId, int $nhanVienId, int $caId, string $lyDo): void
    {
        $lyDo = trim($lyDo);
        if ($lyDo === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do từ chối yêu cầu nạp QR.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                "SELECT * FROM yeu_cau_nap_qr WHERE id = ? AND trang_thai = 'cho_duyet' FOR UPDATE"
            );
            $stmtLock->execute([$yeuCauId]);
            $yc = $stmtLock->fetch();

            if (!$yc) {
                throw new RuntimeException('Yêu cầu nạp QR không tồn tại hoặc đã được xử lý trước đó.');
            }

            $this->pdo->prepare(
                "UPDATE yeu_cau_nap_qr
                 SET trang_thai = 'tu_choi', nhan_vien_duyet_id = ?, ca_id = ?, ly_do_tu_choi = ?
                 WHERE id = ? AND trang_thai = 'cho_duyet'"
            )->execute([$nhanVienId, $caId, mb_substr($lyDo, 0, 255), $yeuCauId]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'thu_ngan',
                'TU_CHOI_NAP_QR',
                'yeu_cau_nap_qr',
                $yeuCauId,
                ['trang_thai' => 'cho_duyet'],
                ['trang_thai' => 'tu_choi', 'ly_do' => $lyDo]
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
     * Trừ tiền tài khoản hội viên theo chính sách `chinh_sach_tru_km` ('km_truoc' hoặc 'thuc_truoc').
     */
    public function truTienTaiKhoan(
        int $hoiVienId,
        float $soTienCanTru,
        ?int $caId,
        ?int $nhanVienId,
        string $loaiGd,
        string $thamChieuLoai,
        int $thamChieuId,
        string $ghiChu = ''
    ): array {
        $soTienCanTru = round($soTienCanTru, 2);
        if ($soTienCanTru <= 0) {
            return ['tru_km' => 0.0, 'tru_thuc' => 0.0, 'tong_tru' => 0.0];
        }

        if (!in_array($loaiGd, ['tien_gio', 'do_an', 'dat_coc'], true)) {
            throw new InvalidArgumentException('Loại giao dịch trừ tiền không hợp lệ.');
        }

        $policy = (string) getSetting('chinh_sach_tru_km', 'km_truoc', $this->pdo);
        if (!in_array($policy, ['km_truoc', 'thuc_truoc'], true)) {
            $policy = 'km_truoc';
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmtLock = $this->pdo->prepare(
                'SELECT * FROM hoi_vien WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
            );
            $stmtLock->execute([$hoiVienId]);
            $hv = $stmtLock->fetch();

            if (!$hv) {
                throw new RuntimeException('Không tìm thấy hội viên để trừ tiền.');
            }

            $thucTruoc = round((float) $hv['so_du_thuc'], 2);
            $kmTruoc = round((float) $hv['so_du_km'], 2);
            $tongCo = round($thucTruoc + $kmTruoc, 2);

            if ($tongCo < $soTienCanTru) {
                throw new RuntimeException('Số dư tài khoản hội viên không đủ để thanh toán.');
            }

            if ($policy === 'km_truoc') {
                $truKm = round(min($kmTruoc, $soTienCanTru), 2);
                $truThuc = round($soTienCanTru - $truKm, 2);
            } else {
                $truThuc = round(min($thucTruoc, $soTienCanTru), 2);
                $truKm = round($soTienCanTru - $truThuc, 2);
            }

            $stmtUpd = $this->pdo->prepare(
                'UPDATE hoi_vien
                 SET so_du_thuc = so_du_thuc - ?, so_du_km = so_du_km - ?
                 WHERE id = ? AND so_du_thuc >= ? AND so_du_km >= ?'
            );
            $stmtUpd->execute([$truThuc, $truKm, $hoiVienId, $truThuc, $truKm]);
            if ($stmtUpd->rowCount() <= 0) {
                throw new RuntimeException('Không thể trừ tiền tài khoản do biến động số dư đồng thời.');
            }

            $thucHienTai = $thucTruoc;
            $kmHienTai = $kmTruoc;
            $ghiChu = mb_substr(trim($ghiChu), 0, 255);

            $stmtGd = $this->pdo->prepare(
                'INSERT INTO giao_dich
                 (ca_id, hoi_vien_id, nhan_vien_id, loai, phuong_thuc, so_tien,
                  thuc_truoc, thuc_sau, km_truoc, km_sau,
                  tham_chieu_loai, tham_chieu_id, idempotency_key, ghi_chu)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?)'
            );

            $steps = $policy === 'km_truoc'
                ? [['so_du_km', $truKm], ['so_du_thuc', $truThuc]]
                : [['so_du_thuc', $truThuc], ['so_du_km', $truKm]];

            foreach ($steps as [$phuongThuc, $amount]) {
                if ($amount <= 0) {
                    continue;
                }
                $thucSauStep = $phuongThuc === 'so_du_thuc'
                    ? round($thucHienTai - $amount, 2)
                    : $thucHienTai;
                $kmSauStep = $phuongThuc === 'so_du_km'
                    ? round($kmHienTai - $amount, 2)
                    : $kmHienTai;

                $stmtGd->execute([
                    $caId,
                    $hoiVienId,
                    $nhanVienId,
                    $loaiGd,
                    $phuongThuc,
                    $amount,
                    $thucHienTai,
                    $thucSauStep,
                    $kmHienTai,
                    $kmSauStep,
                    $thamChieuLoai,
                    $thamChieuId,
                    $ghiChu !== '' ? $ghiChu : null,
                ]);

                $thucHienTai = $thucSauStep;
                $kmHienTai = $kmSauStep;
            }

            if ($ownTx) {
                $this->pdo->commit();
            }

            return [
                'tru_km'   => $truKm,
                'tru_thuc' => $truThuc,
                'tong_tru' => $soTienCanTru,
            ];
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}