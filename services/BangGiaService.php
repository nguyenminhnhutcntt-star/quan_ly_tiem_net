<?php
/**
 * Dịch vụ tra cứu bảng giá đa chiều (khu vực, đối tượng, khung giờ kể cả qua đêm, gói combo)
 * và tính tiền giờ chơi có làm tròn.
 */

class BangGiaService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy đơn giá theo giờ phù hợp nhất tại thời điểm chỉ định (mặc định giờ server).
     * Xử lý chính xác khung giờ qua đêm (khung_gio_tu > khung_gio_den, VD: 22:00 -> 06:00).
     *
     * @param string $loaiKhach 'hoi_vien' | 'vang_lai'
     */
    public function layDonGiaTheoGio(int $khuVucId, string $loaiKhach, ?string $thoiDiem = null): ?array
    {
        $this->validateLoaiKhach($loaiKhach);
        $gio = $this->chuanHoaGio($thoiDiem);

        $stmt = $this->pdo->prepare(
            "SELECT *
             FROM bang_gia
             WHERE deleted_at IS NULL
               AND trang_thai = 'hoat_dong'
               AND loai_gia = 'theo_gio'
               AND khu_vuc_id = ?
               AND doi_tuong IN (?, 'tat_ca')
             ORDER BY uu_tien DESC,
                      CASE WHEN doi_tuong = ? THEN 0 ELSE 1 END ASC,
                      id DESC"
        );
        $stmt->execute([$khuVucId, $loaiKhach, $loaiKhach]);

        foreach ($stmt->fetchAll() as $row) {
            if ($this->khopKhungGio($gio, (string) $row['khung_gio_tu'], (string) $row['khung_gio_den'])) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Lấy danh sách các gói combo đang áp dụng tại khu vực, đối tượng và thời điểm chỉ định.
     *
     * @param string $loaiKhach 'hoi_vien' | 'vang_lai'
     * @return array<int, array<string, mixed>>
     */
    public function layDanhSachGoiCombo(int $khuVucId, string $loaiKhach, ?string $thoiDiem = null): array
    {
        $this->validateLoaiKhach($loaiKhach);
        $gio = $this->chuanHoaGio($thoiDiem);

        $stmt = $this->pdo->prepare(
            "SELECT *
             FROM bang_gia
             WHERE deleted_at IS NULL
               AND trang_thai = 'hoat_dong'
               AND loai_gia = 'goi_combo'
               AND khu_vuc_id = ?
               AND doi_tuong IN (?, 'tat_ca')
             ORDER BY uu_tien DESC,
                      CASE WHEN doi_tuong = ? THEN 0 ELSE 1 END ASC,
                      id ASC"
        );
        $stmt->execute([$khuVucId, $loaiKhach, $loaiKhach]);

        $matched = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($this->khopKhungGio($gio, (string) $row['khung_gio_tu'], (string) $row['khung_gio_den'])) {
                $matched[] = $row;
            }
        }

        return $matched;
    }

    /**
     * Tính tiền giờ chơi từ số giây chơi và đơn giá/giờ, làm tròn lên theo bước làm tròn.
     * - Nếu $soGiay <= 0 => trả về 0.0
     * - Nếu $soGiay > 0 => làm tròn lên theo $buocLamTron, tối thiểu 1 bước làm tròn
     */
    public function tinhTienGio(int|float $soGiay, float|string $donGiaGio, int $buocLamTron = 1000): float
    {
        $seconds = (int) max(0, (int) $soGiay);
        $rate = (float) $donGiaGio;

        if ($seconds <= 0 || $rate <= 0) {
            return 0.0;
        }

        if ($buocLamTron <= 1) {
            $raw = round(($seconds * $rate) / 3600, 6);
            return max(1.0, (float) ceil($raw));
        }

        // Nhân trước chia sau + làm tròn 9 chữ số thập phân để tránh sai số dấu phẩy động (VD: 1/3 giờ * 9000)
        $units = round(($seconds * $rate) / (3600 * $buocLamTron), 9);
        $steps = max(1, (int) ceil($units));

        return (float) ($steps * $buocLamTron);
    }

    /**
     * Kiểm tra một thời điểm H:i:s có nằm trong khung giờ từ -> đến hay không.
     * Hỗ trợ cả khung giờ trong ngày (tu <= den) và qua đêm (tu > den).
     */
    public function khopKhungGio(string $gio, string $tu, string $den): bool
    {
        if ($tu <= $den) {
            return $gio >= $tu && $gio <= $den;
        }

        // Khung giờ qua đêm (VD: 22:00:00 -> 06:00:00)
        return $gio >= $tu || $gio <= $den;
    }

    /**
     * Kiểm tra đối tượng khách hợp lệ.
     */
    private function validateLoaiKhach(string $loaiKhach): void
    {
        if (!in_array($loaiKhach, ['hoi_vien', 'vang_lai'], true)) {
            throw new InvalidArgumentException('Loại khách không hợp lệ (chỉ nhận hoi_vien hoặc vang_lai).');
        }
    }

    /**
     * Chuẩn hóa chuỗi giờ về định dạng H:i:s.
     */
    private function chuanHoaGio(?string $thoiDiem): string
    {
        if ($thoiDiem === null || trim($thoiDiem) === '') {
            return date('H:i:s');
        }

        $raw = trim($thoiDiem);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $raw)) {
            return $raw . ':00';
        }
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $raw)) {
            return $raw;
        }

        throw new InvalidArgumentException('Định dạng thời điểm không hợp lệ (cần H:i hoặc H:i:s).');
    }
}
