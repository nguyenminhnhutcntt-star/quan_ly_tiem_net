<?php

class DatMayService
{
    public const PHUT_CANH_BAO = 15;
    public const PHUT_KHOA_TRUOC = 5;
    public const PHUT_DAT_MAY_BAN = 30;
    public const PHUT_CHO_TRE = 15;
    public const PHUT_HUY_MIEN_PHI = 30;
    public const GIO_DAT_TOI_DA = 24;

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function danhSachMay(): array
    {
        $rows = $this->pdo->query(
            "SELECT m.id, m.ten_may, m.khu_vuc_id, kv.ten_khu_vuc
             FROM may m
             INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
             WHERE m.deleted_at IS NULL AND m.trang_thai <> 'bao_tri'
               AND kv.deleted_at IS NULL AND kv.trang_thai = 'hoat_dong'
               AND m.id NOT IN (SELECT may_id FROM dat_may WHERE trang_thai = 'cho_den')
             ORDER BY kv.id, m.id"
        )->fetchAll();

        foreach ($rows as &$row) {
            $row['tien_coc'] = $this->tienCoc((int) $row['khu_vuc_id']);
        }

        return $rows;
    }

    public function tienCoc(int $khuVucId): float
    {
        $rule = (new BangGiaService($this->pdo))->layDonGiaTheoGio($khuVucId, 'hoi_vien');

        return $rule ? (float) $rule['don_gia'] : 0.0;
    }

    public function datMay(int $hoiVienId, int $mayId, string $gioDen): void
    {
        $gio = strtotime($gioDen);
        if ($gio === false || $gio < time() + 15 * 60 || $gio > time() + self::GIO_DAT_TOI_DA * 3600) {
            throw new InvalidArgumentException('Giờ đến phải cách hiện tại từ 15 phút đến 24 giờ.');
        }

        $this->xuLyQuaHan();
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM may WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $stmt->execute([$mayId]);
            $may = $stmt->fetch();
            if (!$may || $may['trang_thai'] === 'bao_tri') {
                throw new RuntimeException('Máy này hiện không nhận đặt trước.');
            }
            if ($may['trang_thai'] === 'dang_su_dung') {
                if ($gio < time() + self::PHUT_DAT_MAY_BAN * 60) {
                    throw new RuntimeException('Máy đang có người chơi, vui lòng chọn giờ đến sau ít nhất ' . self::PHUT_DAT_MAY_BAN . ' phút hoặc chọn máy khác.');
                }
                if ($this->comboKetThuc($mayId) > $gio - self::PHUT_KHOA_TRUOC * 60) {
                    throw new RuntimeException('Máy đang chạy gói combo đến sát giờ đó, vui lòng chọn giờ muộn hơn hoặc máy khác.');
                }
            }
            if ($this->layDonCho('may_id', $mayId)) {
                throw new RuntimeException('Máy này đã có người đặt.');
            }
            if ($this->layDonCho('hoi_vien_id', $hoiVienId)) {
                throw new RuntimeException('Bạn đang có một đơn đặt máy chưa dùng.');
            }

            $stmt = $this->pdo->prepare("SELECT id FROM phien_choi WHERE hoi_vien_id = ? AND trang_thai = 'dang_choi'");
            $stmt->execute([$hoiVienId]);
            if ($stmt->fetch()) {
                throw new RuntimeException('Bạn đang chơi tại quán nên không cần đặt trước.');
            }

            $tienCoc = $this->tienCoc((int) $may['khu_vuc_id']);
            if ($tienCoc <= 0) {
                throw new RuntimeException('Khu vực này chưa có bảng giá.');
            }

            $this->pdo->prepare('INSERT INTO dat_may (hoi_vien_id, may_id, gio_den, tien_coc) VALUES (?, ?, ?, ?)')
                ->execute([$hoiVienId, $mayId, date('Y-m-d H:i:00', $gio), $tienCoc]);
            $datId = (int) $this->pdo->lastInsertId();

            $tru = (new HoiVienService($this->pdo))->truTienTaiKhoan(
                $hoiVienId,
                $tienCoc,
                null,
                null,
                'dat_coc',
                'dat_may',
                $datId,
                'Đặt cọc giữ máy ' . $may['ten_may']
            );

            $this->pdo->prepare('UPDATE dat_may SET coc_thuc = ?, coc_km = ? WHERE id = ?')
                ->execute([$tru['tru_thuc'], $tru['tru_km'], $datId]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Hội viên hủy trễ sẽ mất cọc; thu ngân hủy thì luôn hoàn cọc.
     * Trả về true nếu cọc được hoàn.
     */
    public function huy(int $datId, ?int $hoiVienId = null, ?int $nhanVienId = null): bool
    {
        $this->xuLyQuaHan();
        $this->pdo->beginTransaction();
        try {
            $don = $this->layDonCho('id', $datId);
            if (!$don || ($hoiVienId !== null && (int) $don['hoi_vien_id'] !== $hoiVienId)) {
                throw new RuntimeException('Đơn đặt máy không còn hiệu lực.');
            }

            $hoan = $hoiVienId === null
                || strtotime($don['gio_den']) - time() >= self::PHUT_HUY_MIEN_PHI * 60;

            if ($hoan) {
                $this->hoanCoc($don, $nhanVienId);
            }
            $this->pdo->prepare("UPDATE dat_may SET trang_thai = 'da_huy' WHERE id = ?")->execute([$datId]);
            if ($nhanVienId !== null) {
                (new AuditService($this->pdo))->ghiNhatKy($nhanVienId, currentUserRole() ?? 'thu_ngan', 'HUY_DAT_MAY', 'dat_may', $datId);
            }

            $this->pdo->commit();
            return $hoan;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Gọi bên trong transaction mở máy hoặc chuyển máy.
     */
    public function kiemTraGiuMay(int $mayId, ?int $hoiVienId, ?int $comboKetThuc = null): void
    {
        $this->xuLyQuaHan();

        $don = $this->layDonCho('may_id', $mayId);
        if (!$don || (int) $don['hoi_vien_id'] === (int) $hoiVienId) {
            return;
        }

        $gioDen = strtotime($don['gio_den']);
        if ($gioDen - time() <= self::PHUT_CANH_BAO * 60) {
            throw new RuntimeException('Máy đã được đặt trước lúc ' . date('H:i', $gioDen) . '.');
        }
        if ($comboKetThuc !== null && $comboKetThuc > $gioDen - self::PHUT_KHOA_TRUOC * 60) {
            throw new RuntimeException('Máy được đặt trước lúc ' . date('H:i', $gioDen) . ', gói combo này dài quá giờ đó. Hãy tính theo giờ hoặc chọn máy khác.');
        }
    }

    /**
     * Lịch khách đặt trước mà phiên đang chơi phải nhường máy.
     * Đơn quá hạn vẫn tính để phiên đã bị khóa không bị tính giờ trở lại.
     *
     * @return array{gio_den: int, gio_khoa: int}|null
     */
    public function lichNhuongMay(array $phien): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.gio_den
             FROM phien_choi p
             INNER JOIN dat_may d ON d.may_id = p.may_id
             WHERE p.id = ? AND d.trang_thai IN ('cho_den', 'qua_han')
               AND d.gio_den > p.gio_bat_dau AND d.hoi_vien_id <> COALESCE(p.hoi_vien_id, 0)
             ORDER BY d.gio_den
             LIMIT 1"
        );
        $stmt->execute([(int) ($phien['id'] ?? $phien['phien_id'])]);
        $gioDen = $stmt->fetchColumn();
        if ($gioDen === false) {
            return null;
        }

        $gioDen = strtotime($gioDen);

        return ['gio_den' => $gioDen, 'gio_khoa' => $gioDen - self::PHUT_KHOA_TRUOC * 60];
    }

    /**
     * @return array{khoa: bool, thong_bao: string}|null null khi chưa đến lúc cảnh báo
     */
    public function canhBaoNhuongMay(array $phien): ?array
    {
        $lich = $this->lichNhuongMay($phien);
        if (!$lich || time() < $lich['gio_den'] - self::PHUT_CANH_BAO * 60) {
            return null;
        }

        $gioDen = date('H:i', $lich['gio_den']);
        if (time() >= $lich['gio_khoa']) {
            return [
                'khoa'      => true,
                'thong_bao' => 'Máy đã được giữ cho khách đặt trước lúc ' . $gioDen . '. Phiên của bạn đã dừng tính giờ, vui lòng đến quầy thanh toán.',
            ];
        }

        return [
            'khoa'      => false,
            'thong_bao' => 'Máy sẽ được dọn dẹp để phục vụ khách đã đặt trước lúc ' . $gioDen
                . '. Vui lòng lưu game và kết thúc phiên trước ' . date('H:i', $lich['gio_khoa']) . '.',
        ];
    }

    private function comboKetThuc(int $mayId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.gio_bat_dau, bg.thoi_luong_goi_phut
             FROM phien_choi p
             INNER JOIN bang_gia bg ON bg.id = p.bang_gia_id
             WHERE p.may_id = ? AND p.trang_thai = 'dang_choi' AND p.loai_phien = 'goi_combo'"
        );
        $stmt->execute([$mayId]);
        $phien = $stmt->fetch();

        return $phien ? strtotime($phien['gio_bat_dau']) + (int) $phien['thoi_luong_goi_phut'] * 60 : 0;
    }

    public function nhanMay(int $hoiVienId, int $nhanVienId): void
    {
        $don = $this->layDonCho('hoi_vien_id', $hoiVienId);
        if ($don) {
            $this->hoanCoc($don, $nhanVienId);
            $this->pdo->prepare("UPDATE dat_may SET trang_thai = 'da_nhan' WHERE id = ?")->execute([$don['id']]);
        }
    }

    public function xuLyQuaHan(): void
    {
        $this->pdo->exec(
            "UPDATE dat_may SET trang_thai = 'qua_han'
             WHERE trang_thai = 'cho_den' AND gio_den < NOW() - INTERVAL " . self::PHUT_CHO_TRE . ' MINUTE'
        );
    }

    public function danhSachCho(): array
    {
        $this->xuLyQuaHan();

        return $this->pdo->query(
            "SELECT d.*, m.ten_may, hv.ho_ten, hv.so_dien_thoai
             FROM dat_may d
             INNER JOIN may m ON m.id = d.may_id
             INNER JOIN hoi_vien hv ON hv.id = d.hoi_vien_id
             WHERE d.trang_thai = 'cho_den'
             ORDER BY d.gio_den"
        )->fetchAll();
    }

    public function lichSu(int $hoiVienId): array
    {
        $this->xuLyQuaHan();

        $stmt = $this->pdo->prepare(
            'SELECT d.*, m.ten_may
             FROM dat_may d
             INNER JOIN may m ON m.id = d.may_id
             WHERE d.hoi_vien_id = ?
             ORDER BY d.id DESC
             LIMIT 10'
        );
        $stmt->execute([$hoiVienId]);

        return $stmt->fetchAll();
    }

    private function layDonCho(string $cot, int $giaTri): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM dat_may WHERE {$cot} = ? AND trang_thai = 'cho_den' FOR UPDATE");
        $stmt->execute([$giaTri]);

        return $stmt->fetch() ?: null;
    }

    private function hoanCoc(array $don, ?int $nhanVienId): void
    {
        $stmt = $this->pdo->prepare('SELECT so_du_thuc, so_du_km FROM hoi_vien WHERE id = ? FOR UPDATE');
        $stmt->execute([$don['hoi_vien_id']]);
        $hv = $stmt->fetch();

        $thuc = (float) $hv['so_du_thuc'];
        $km = (float) $hv['so_du_km'];
        $insert = $this->pdo->prepare(
            "INSERT INTO giao_dich
             (hoi_vien_id, nhan_vien_id, loai, phuong_thuc, so_tien, thuc_truoc, thuc_sau, km_truoc, km_sau,
              tham_chieu_loai, tham_chieu_id, ghi_chu)
             VALUES (?, ?, 'hoan_coc', ?, ?, ?, ?, ?, ?, 'dat_may', ?, 'Hoàn cọc giữ máy')"
        );

        foreach (['so_du_thuc' => (float) $don['coc_thuc'], 'so_du_km' => (float) $don['coc_km']] as $vi => $tien) {
            if ($tien <= 0) {
                continue;
            }
            $thucSau = $vi === 'so_du_thuc' ? $thuc + $tien : $thuc;
            $kmSau = $vi === 'so_du_km' ? $km + $tien : $km;
            $insert->execute([$don['hoi_vien_id'], $nhanVienId, $vi, $tien, $thuc, $thucSau, $km, $kmSau, $don['id']]);
            $thuc = $thucSau;
            $km = $kmSau;
        }

        $this->pdo->prepare('UPDATE hoi_vien SET so_du_thuc = ?, so_du_km = ? WHERE id = ?')
            ->execute([$thuc, $km, $don['hoi_vien_id']]);
    }
}
