<?php
/**
 * Dịch vụ ghi nhật ký thao tác hệ thống vào bảng nhat_ky_he_thong.
 */

class AuditService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Ghi nhận một thao tác vào nhat_ky_he_thong.
     * Tự động serialize dữ liệu cũ/mới sang JSON và lưu kèm IP thực hiện.
     */
    public function ghiNhatKy(
        ?int $nhanVienId,
        string $vaiTro,
        string $hanhDong,
        string $doiTuong,
        ?int $doiTuongId = null,
        mixed $duLieuCu = null,
        mixed $duLieuMoi = null
    ): void {
        try {
            $oldJson = $duLieuCu !== null
                ? json_encode($duLieuCu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;
            $newJson = $duLieuMoi !== null
                ? json_encode($duLieuMoi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            $stmt = $this->pdo->prepare(
                'INSERT INTO nhat_ky_he_thong
                 (nguoi_thuc_hien_id, vai_tro, hanh_dong, doi_tuong, doi_tuong_id, du_lieu_cu, du_lieu_moi, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $nhanVienId,
                mb_substr($vaiTro, 0, 20),
                mb_substr($hanhDong, 0, 100),
                mb_substr($doiTuong, 0, 50),
                $doiTuongId,
                $oldJson,
                $newJson,
                getClientIp(),
            ]);
        } catch (Throwable $e) {
            appLog('Lỗi ghi nhật ký AuditService: ' . $e->getMessage(), 'WARNING');
        }
    }
}
