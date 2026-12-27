<?php
/**
 * Dịch vụ quản lý ca làm việc: mở ca, tính tổng kết doanh thu ca, chốt ca đối soát tiền mặt.
 */

class CaService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy ca làm việc đang mở của nhân viên.
     */
    public function getCaDangMo(int $nhanVienId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.*, nv.ho_ten, nv.ten_dang_nhap
             FROM ca_lam_viec c
             INNER JOIN nhan_vien nv ON nv.id = c.nhan_vien_id
             WHERE c.nhan_vien_id = ? AND c.trang_thai = 'mo'
             ORDER BY c.id DESC
             LIMIT 1"
        );
        $stmt->execute([$nhanVienId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Mở ca làm việc mới cho nhân viên.
     * Bắt lỗi trùng UNIQUE KEY uq_nv_ca_mo (SQLSTATE 23000) để thông báo thân thiện.
     *
     * @throws InvalidArgumentException|RuntimeException
     */
    public function moCa(int $nhanVienId, float $tienDauCa, string $ghiChu = ''): int
    {
        if ($tienDauCa < 0) {
            throw new InvalidArgumentException('Tiền đầu ca phải lớn hơn hoặc bằng 0.');
        }

        $tienDauCa = round($tienDauCa, 2);
        $ghiChu = mb_substr(trim($ghiChu), 0, 255);

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO ca_lam_viec (nhan_vien_id, thoi_gian_mo, tien_dau_ca, ghi_chu, trang_thai)
                 VALUES (?, NOW(), ?, ?, 'mo')"
            );
            $stmt->execute([
                $nhanVienId,
                $tienDauCa,
                $ghiChu !== '' ? $ghiChu : null,
            ]);

            $caId = (int) $this->pdo->lastInsertId();
            $this->ghiNhatKy($nhanVienId, 'MO_CA', $caId, null, [
                'tien_dau_ca' => $tienDauCa,
                'ghi_chu'     => $ghiChu,
            ]);

            return $caId;
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            if ($sqlState === '23000' || $driverCode === 1062) {
                throw new RuntimeException('Bạn đã có một ca làm việc đang mở. Vui lòng chốt ca hiện tại trước khi mở ca mới.');
            }
            throw $e;
        }
    }

    /**
     * Tính tổng kết thu tiền mặt & chuyển khoản thực thu của một ca từ bảng `giao_dich`.
     * - Cộng: nap_tien, tien_gio, do_an
     * - Trừ: hoan_tien
     * - KHÔNG tính: tang_khuyen_mai, so_du_thuc, so_du_km
     */
    public function tinhTongKetCa(int $caId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE
                    WHEN phuong_thuc = 'tien_mat' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
                    WHEN phuong_thuc = 'tien_mat' AND loai = 'hoan_tien' THEN -so_tien
                    ELSE 0
                END), 0) AS tong_thu_tien_mat,
                COALESCE(SUM(CASE
                    WHEN phuong_thuc = 'chuyen_khoan' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
                    WHEN phuong_thuc = 'chuyen_khoan' AND loai = 'hoan_tien' THEN -so_tien
                    ELSE 0
                END), 0) AS tong_thu_chuyen_khoan,
                COALESCE(SUM(CASE
                    WHEN phuong_thuc = 'tien_mat' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
                    ELSE 0
                END), 0) AS thu_tien_mat_gop,
                COALESCE(SUM(CASE
                    WHEN phuong_thuc = 'tien_mat' AND loai = 'hoan_tien' THEN so_tien
                    ELSE 0
                END), 0) AS hoan_tien_mat,
                COALESCE(SUM(CASE
                    WHEN phuong_thuc = 'chuyen_khoan' AND loai IN ('nap_tien', 'tien_gio', 'do_an') THEN so_tien
                    ELSE 0
                END), 0) AS thu_chuyen_khoan_gop,
                COALESCE(SUM(CASE
                    WHEN phuong_thuc = 'chuyen_khoan' AND loai = 'hoan_tien' THEN so_tien
                    ELSE 0
                END), 0) AS hoan_chuyen_khoan,
                COUNT(*) AS so_giao_dich
             FROM giao_dich
             WHERE ca_id = ?"
        );
        $stmt->execute([$caId]);
        $row = $stmt->fetch() ?: [];

        return [
            'tong_thu_tien_mat'     => round((float) ($row['tong_thu_tien_mat'] ?? 0), 2),
            'tong_thu_chuyen_khoan' => round((float) ($row['tong_thu_chuyen_khoan'] ?? 0), 2),
            'thu_tien_mat_gop'      => round((float) ($row['thu_tien_mat_gop'] ?? 0), 2),
            'hoan_tien_mat'         => round((float) ($row['hoan_tien_mat'] ?? 0), 2),
            'thu_chuyen_khoan_gop'  => round((float) ($row['thu_chuyen_khoan_gop'] ?? 0), 2),
            'hoan_chuyen_khoan'     => round((float) ($row['hoan_chuyen_khoan'] ?? 0), 2),
            'so_giao_dich'          => (int) ($row['so_giao_dich'] ?? 0),
        ];
    }

    /**
     * Chốt ca làm việc an toàn trong PDO Transaction + SELECT ... FOR UPDATE.
     * Toàn bộ doanh thu và tiền phải nộp được tính lại trên server.
     *
     * @throws InvalidArgumentException|RuntimeException
     */
    public function chotCa(int $caId, int $nhanVienId, float $tienThucNop, string $ghiChu = ''): array
    {
        if ($tienThucNop < 0) {
            throw new InvalidArgumentException('Tiền thực nộp phải lớn hơn hoặc bằng 0.');
        }

        $tienThucNop = round($tienThucNop, 2);
        $ghiChu = mb_substr(trim($ghiChu), 0, 255);

        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                'SELECT * FROM ca_lam_viec WHERE id = ? AND nhan_vien_id = ? FOR UPDATE'
            );
            $stmtLock->execute([$caId, $nhanVienId]);
            $ca = $stmtLock->fetch();

            if (!$ca) {
                throw new RuntimeException('Không tìm thấy ca làm việc thuộc nhân viên hiện tại.');
            }

            if ($ca['trang_thai'] !== 'mo') {
                throw new RuntimeException('Ca làm việc này đã được chốt trước đó.');
            }

            // Tính lại toàn bộ doanh thu ca trên server
            $tongKet = $this->tinhTongKetCa($caId);
            $tienDauCa = round((float) $ca['tien_dau_ca'], 2);
            $tongThuTienMat = $tongKet['tong_thu_tien_mat'];
            $tongThuChuyenKhoan = $tongKet['tong_thu_chuyen_khoan'];

            $tienPhaiNop = round($tienDauCa + $tongThuTienMat, 2);
            $chenhLech = round($tienThucNop - $tienPhaiNop, 2);

            $ghiChuCuoi = $ghiChu !== '' ? $ghiChu : ($ca['ghi_chu'] ?? null);

            $stmtUpdate = $this->pdo->prepare(
                "UPDATE ca_lam_viec
                 SET thoi_gian_dong = NOW(),
                     tong_thu_tien_mat_ht = ?,
                     tong_thu_chuyen_khoan_ht = ?,
                     tien_thuc_nop = ?,
                     chenh_lech = ?,
                     ghi_chu = ?,
                     trang_thai = 'dong'
                 WHERE id = ? AND nhan_vien_id = ? AND trang_thai = 'mo'"
            );
            $stmtUpdate->execute([
                $tongThuTienMat,
                $tongThuChuyenKhoan,
                $tienThucNop,
                $chenhLech,
                $ghiChuCuoi,
                $caId,
                $nhanVienId,
            ]);

            if ($stmtUpdate->rowCount() <= 0) {
                throw new RuntimeException('Không thể cập nhật trạng thái chốt ca.');
            }

            $ketQua = [
                'ca_id'                    => $caId,
                'tien_dau_ca'              => $tienDauCa,
                'tong_thu_tien_mat_ht'     => $tongThuTienMat,
                'tong_thu_chuyen_khoan_ht' => $tongThuChuyenKhoan,
                'tien_phai_nop'            => $tienPhaiNop,
                'tien_thuc_nop'            => $tienThucNop,
                'chenh_lech'               => $chenhLech,
            ];

            $this->ghiNhatKy($nhanVienId, 'CHOT_CA', $caId, ['trang_thai' => 'mo'], $ketQua);

            $this->pdo->commit();
            return $ketQua;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ghi nhật ký thao tác ca làm việc.
     */
    private function ghiNhatKy(int $nhanVienId, string $hanhDong, int $caId, mixed $duLieuCu, mixed $duLieuMoi): void
    {
        try {
            $vaiTro = currentUserRole() ?? 'thu_ngan';
            $stmt = $this->pdo->prepare(
                'INSERT INTO nhat_ky_he_thong
                 (nguoi_thuc_hien_id, vai_tro, hanh_dong, doi_tuong, doi_tuong_id, du_lieu_cu, du_lieu_moi, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $nhanVienId,
                $vaiTro,
                $hanhDong,
                'ca_lam_viec',
                $caId,
                $duLieuCu !== null ? json_encode($duLieuCu, JSON_UNESCAPED_UNICODE) : null,
                $duLieuMoi !== null ? json_encode($duLieuMoi, JSON_UNESCAPED_UNICODE) : null,
                getClientIp(),
            ]);
        } catch (Throwable $e) {
            appLog('Không thể ghi nhật ký CaService: ' . $e->getMessage(), 'WARNING');
        }
    }
}
