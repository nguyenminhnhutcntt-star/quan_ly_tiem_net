<?php
/**
 * Dịch vụ quản lý phiên chơi máy trạm: mở máy, chuyển máy, tính tạm tính, tắt máy & pseudo-cron phiên treo.
 */

class MayService
{
    private PDO $pdo;
    private BangGiaService $bangGiaService;
    private HoiVienService $hoiVienService;
    private AuditService $audit;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->bangGiaService = new BangGiaService($pdo);
        $this->hoiVienService = new HoiVienService($pdo);
        $this->audit = new AuditService($pdo);
    }

    /**
     * Mở máy cho khách vãng lai hoặc hội viên (Atomic Update + Transaction).
     *
     * @throws InvalidArgumentException|RuntimeException
     */
    public function moMay(
        int $mayId,
        int $caId,
        int $nvMoId,
        string $loaiKhach,
        ?int $hoiVienId = null,
        string $loaiPhien = 'theo_gio',
        ?int $comboId = null
    ): int {
        if (!in_array($loaiKhach, ['hoi_vien', 'vang_lai'], true)) {
            throw new InvalidArgumentException('Loại khách không hợp lệ.');
        }
        if (!in_array($loaiPhien, ['theo_gio', 'goi_combo'], true)) {
            throw new InvalidArgumentException('Loại phiên chơi không hợp lệ.');
        }

        $this->pdo->beginTransaction();
        try {
            // 1) Atomic update chuyển trạng thái máy từ 'trong' -> 'dang_su_dung'
            $stmtMayLock = $this->pdo->prepare(
                "UPDATE may SET trang_thai = 'dang_su_dung'
                 WHERE id = ? AND trang_thai = 'trong' AND deleted_at IS NULL"
            );
            $stmtMayLock->execute([$mayId]);
            if ($stmtMayLock->rowCount() === 0) {
                throw new RuntimeException('Máy này không trống hoặc vừa được người khác mở!');
            }

            $stmtMayInfo = $this->pdo->prepare(
                'SELECT m.*, kv.trang_thai AS kv_trang_thai
                 FROM may m
                 INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
                 WHERE m.id = ? AND kv.deleted_at IS NULL
                 LIMIT 1'
            );
            $stmtMayInfo->execute([$mayId]);
            $may = $stmtMayInfo->fetch();
            if (!$may || $may['kv_trang_thai'] !== 'hoat_dong') {
                throw new RuntimeException('Khu vực của máy này đang ngưng hoạt động.');
            }

            // 2) Kiểm tra hội viên nếu là khách hội viên
            if ($loaiKhach === 'hoi_vien') {
                if (!$hoiVienId || $hoiVienId <= 0) {
                    throw new InvalidArgumentException('Vui lòng chọn hội viên để mở máy.');
                }

                $stmtHv = $this->pdo->prepare(
                    'SELECT * FROM hoi_vien WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
                );
                $stmtHv->execute([$hoiVienId]);
                $hv = $stmtHv->fetch();

                if (!$hv) {
                    throw new RuntimeException('Không tìm thấy hội viên.');
                }
                if ($hv['trang_thai'] !== 'hoat_dong') {
                    throw new RuntimeException('Tài khoản hội viên đang bị khóa.');
                }

                $stmtDangNgoi = $this->pdo->prepare(
                    "SELECT p.id, m.ten_may
                     FROM phien_choi p
                     INNER JOIN may m ON m.id = p.may_id
                     WHERE p.hoi_vien_id = ? AND p.trang_thai = 'dang_choi'
                     LIMIT 1"
                );
                $stmtDangNgoi->execute([$hoiVienId]);
                $phienKhac = $stmtDangNgoi->fetch();
                if ($phienKhac) {
                    throw new RuntimeException('Hội viên này đang chơi ở máy ' . $phienKhac['ten_may'] . '.');
                }

                $soDuToiThieu = (float) getSetting('so_du_toi_thieu', 1000, $this->pdo);
                $tongSoDu = round((float) $hv['so_du_thuc'] + (float) $hv['so_du_km'], 2);
                if ($tongSoDu < $soDuToiThieu) {
                    throw new RuntimeException(
                        sprintf('Số dư hội viên (%s) nhỏ hơn mức tối thiểu %s để mở máy.', formatVND($tongSoDu), formatVND($soDuToiThieu))
                    );
                }
            } else {
                $hoiVienId = null;
            }

            // 3) Tra cứu bảng giá
            $khuVucId = (int) $may['khu_vuc_id'];
            if ($loaiPhien === 'goi_combo') {
                if (!$comboId || $comboId <= 0) {
                    throw new InvalidArgumentException('Vui lòng chọn gói combo.');
                }
                $combos = $this->bangGiaService->layDanhSachGoiCombo($khuVucId, $loaiKhach);
                $selectedCombo = null;
                foreach ($combos as $cb) {
                    if ((int) $cb['id'] === $comboId) {
                        $selectedCombo = $cb;
                        break;
                    }
                }
                if (!$selectedCombo) {
                    throw new RuntimeException('Gói combo không hợp lệ hoặc không áp dụng cho khu vực/khung giờ hiện tại.');
                }
                $bangGiaId = (int) $selectedCombo['id'];
                $donGiaSnapshot = (float) $selectedCombo['don_gia'];
            } else {
                $rule = $this->bangGiaService->layDonGiaTheoGio($khuVucId, $loaiKhach);
                if (!$rule) {
                    throw new RuntimeException('Chưa có quy tắc bảng giá theo giờ cho khu vực và thời điểm này.');
                }
                $bangGiaId = (int) $rule['id'];
                $donGiaSnapshot = (float) $rule['don_gia'];
            }

            $datMay = new DatMayService($this->pdo);
            $datMay->kiemTraGiuMay(
                $mayId,
                $hoiVienId,
                $loaiPhien === 'goi_combo' ? time() + (int) $selectedCombo['thoi_luong_goi_phut'] * 60 : null
            );
            if ($hoiVienId) {
                $datMay->nhanMay($hoiVienId, $nvMoId);
            }

            // 4) Tạo phiên chơi
            $stmtInsert = $this->pdo->prepare(
                "INSERT INTO phien_choi
                 (may_id, ca_mo_id, nv_mo_id, hoi_vien_id, loai_khach, bang_gia_id,
                  loai_phien, don_gia_snapshot, gio_bat_dau, last_heartbeat, trang_thai, qr_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), 'dang_choi', ?)"
            );
            $stmtInsert->execute([
                $mayId,
                $caId,
                $nvMoId,
                $hoiVienId,
                $loaiKhach,
                $bangGiaId,
                $loaiPhien,
                $donGiaSnapshot,
                bin2hex(random_bytes(16)),
            ]);
            $phienId = (int) $this->pdo->lastInsertId();

            $this->audit->ghiNhatKy(
                $nvMoId,
                currentUserRole() ?? 'thu_ngan',
                'MO_MAY',
                'phien_choi',
                $phienId,
                null,
                [
                    'may_id'           => $mayId,
                    'ten_may'          => $may['ten_may'],
                    'loai_khach'       => $loaiKhach,
                    'hoi_vien_id'      => $hoiVienId,
                    'loai_phien'       => $loaiPhien,
                    'don_gia_snapshot' => $donGiaSnapshot,
                ]
            );

            $this->pdo->commit();
            return $phienId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Chuyển máy đang chơi sang một máy trống khác.
     *
     * @throws InvalidArgumentException|RuntimeException
     */
    public function chuyenMay(int $phienId, int $mayMoiId, int $nhanVienId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmtLockPhien = $this->pdo->prepare(
                "SELECT * FROM phien_choi WHERE id = ? AND trang_thai = 'dang_choi' FOR UPDATE"
            );
            $stmtLockPhien->execute([$phienId]);
            $phien = $stmtLockPhien->fetch();

            if (!$phien) {
                throw new RuntimeException('Phiên chơi không tồn tại hoặc đã kết thúc.');
            }

            $mayCuId = (int) $phien['may_id'];
            if ($mayMoiId <= 0 || $mayMoiId === $mayCuId) {
                throw new InvalidArgumentException('Vui lòng chọn máy đích khác với máy hiện tại.');
            }

            $stmtNewMay = $this->pdo->prepare(
                "UPDATE may SET trang_thai = 'dang_su_dung'
                 WHERE id = ? AND trang_thai = 'trong' AND deleted_at IS NULL"
            );
            $stmtNewMay->execute([$mayMoiId]);
            if ($stmtNewMay->rowCount() === 0) {
                throw new RuntimeException('Máy đích không trống hoặc đang bảo trì.');
            }

            $comboKetThuc = null;
            if ($phien['loai_phien'] === 'goi_combo') {
                $stmtCombo = $this->pdo->prepare('SELECT thoi_luong_goi_phut FROM bang_gia WHERE id = ?');
                $stmtCombo->execute([(int) $phien['bang_gia_id']]);
                $comboKetThuc = strtotime($phien['gio_bat_dau']) + (int) $stmtCombo->fetchColumn() * 60;
            }
            (new DatMayService($this->pdo))->kiemTraGiuMay($mayMoiId, (int) $phien['hoi_vien_id'] ?: null, $comboKetThuc);

            $this->pdo->prepare("UPDATE may SET trang_thai = 'trong' WHERE id = ?")
                ->execute([$mayCuId]);

            $this->pdo->prepare('UPDATE phien_choi SET may_id = ?, last_heartbeat = NOW() WHERE id = ?')
                ->execute([$mayMoiId, $phienId]);

            $this->audit->ghiNhatKy(
                $nhanVienId,
                currentUserRole() ?? 'thu_ngan',
                'CHUYEN_MAY',
                'phien_choi',
                $phienId,
                ['may_id' => $mayCuId],
                ['may_id' => $mayMoiId]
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
     * Tính tiền giờ & tiền dịch vụ tạm tính của một phiên đang chơi theo đồng hồ server.
     *
     * @return array{so_giay: int, so_phut_choi: int, tien_gio: float, tien_dich_vu: float, tong_thanh_toan: float}
     */
    public function tinhTamTinhPhien(array $phien): array
    {
        $startTs = strtotime((string) $phien['gio_bat_dau']);
        $nowTs = time();
        $lich = (new DatMayService($this->pdo))->lichNhuongMay($phien);
        if ($lich) {
            $nowTs = min($nowTs, $lich['gio_khoa']);
        }
        $soGiay = $startTs !== false ? max(0, $nowTs - $startTs) : 0;
        $soPhutChoi = $soGiay > 0 ? (int) ceil($soGiay / 60) : 0;

        $buocLamTron = max(1, (int) getSetting('lam_tron_tien', 1000, $this->pdo));

        if ($phien['loai_phien'] === 'goi_combo') {
            $tienGio = round((float) $phien['don_gia_snapshot'], 2);
        } else {
            $tienGio = $this->bangGiaService->tinhTienGio(
                $soGiay,
                (float) $phien['don_gia_snapshot'],
                $buocLamTron
            );
        }

        $stmtDv = $this->pdo->prepare(
            "SELECT COALESCE(SUM(tong_tien), 0)
             FROM don_hang
             WHERE phien_choi_id = ?
               AND hinh_thuc_tt = 'cong_vao_phien'
               AND trang_thai = 'da_giao'"
        );
        $stmtDv->execute([(int) $phien['id']]);
        $tienDichVu = round((float) $stmtDv->fetchColumn(), 2);

        return [
            'so_giay'         => $soGiay,
            'so_phut_choi'    => $soPhutChoi,
            'tien_gio'        => $tienGio,
            'tien_dich_vu'    => $tienDichVu,
            'tong_thanh_toan' => round($tienGio + $tienDichVu, 2),
        ];
    }

    /**
     * Tắt máy và thanh toán phiên chơi (Transaction + FOR UPDATE).
     * Trả về ID phiên chơi vừa đóng để in hóa đơn.
     *
     * @throws InvalidArgumentException|RuntimeException
     */
    public function tatMay(
        int $phienId,
        int $caDongId,
        int $nvDongId,
        string $hinhThucThuThieu = 'tien_mat'
    ): int {
        if (!in_array($hinhThucThuThieu, ['tien_mat', 'chuyen_khoan'], true)) {
            throw new InvalidArgumentException('Hình thức thu tiền không hợp lệ.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmtLock = $this->pdo->prepare(
                "SELECT * FROM phien_choi WHERE id = ? AND trang_thai = 'dang_choi' FOR UPDATE"
            );
            $stmtLock->execute([$phienId]);
            $phien = $stmtLock->fetch();

            if (!$phien) {
                throw new RuntimeException('Phiên chơi không tồn tại hoặc đã được tắt trước đó.');
            }

            $tinh = $this->tinhTamTinhPhien($phien);
            $soPhutChoi = $tinh['so_phut_choi'];
            $tienGio = $tinh['tien_gio'];
            $tienDichVu = $tinh['tien_dich_vu'];
            $tongThanhToan = $tinh['tong_thanh_toan'];

            $stmtInsertGd = $this->pdo->prepare(
                'INSERT INTO giao_dich
                 (ca_id, hoi_vien_id, nhan_vien_id, loai, phuong_thuc, so_tien,
                  tham_chieu_loai, tham_chieu_id, idempotency_key, ghi_chu)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, ?)'
            );

            $ghiChuPhien = $phien['ghi_chu'] ? (string) $phien['ghi_chu'] : '';

            if ($phien['loai_khach'] === 'vang_lai') {
                $hinhThucFinal = $hinhThucThuThieu;

                if ($tienGio > 0) {
                    $stmtInsertGd->execute([
                        $caDongId,
                        null,
                        $nvDongId,
                        'tien_gio',
                        $hinhThucFinal,
                        $tienGio,
                        'phien_choi',
                        $phienId,
                        'Thu tiền giờ khách vãng lai - Phiên #' . $phienId,
                    ]);
                }
                if ($tienDichVu > 0) {
                    $stmtInsertGd->execute([
                        $caDongId,
                        null,
                        $nvDongId,
                        'do_an',
                        $hinhThucFinal,
                        $tienDichVu,
                        'phien_choi',
                        $phienId,
                        'Thu tiền dịch vụ khách vãng lai - Phiên #' . $phienId,
                    ]);
                }
            } else {
                // Khách hội viên
                $hoiVienId = (int) $phien['hoi_vien_id'];
                $stmtHv = $this->pdo->prepare('SELECT * FROM hoi_vien WHERE id = ? FOR UPDATE');
                $stmtHv->execute([$hoiVienId]);
                $hv = $stmtHv->fetch();
                if (!$hv) {
                    throw new RuntimeException('Không tìm thấy tài khoản hội viên của phiên chơi.');
                }

                $tongSoDu = round((float) $hv['so_du_thuc'] + (float) $hv['so_du_km'], 2);

                if ($tongThanhToan <= 0) {
                    $hinhThucFinal = 'tru_tai_khoan';
                } elseif ($tongSoDu >= $tongThanhToan) {
                    if ($tienGio > 0) {
                        $this->hoiVienService->truTienTaiKhoan(
                            $hoiVienId,
                            $tienGio,
                            $caDongId,
                            $nvDongId,
                            'tien_gio',
                            'phien_choi',
                            $phienId,
                            'Trừ tiền giờ phiên #' . $phienId
                        );
                    }
                    if ($tienDichVu > 0) {
                        $this->hoiVienService->truTienTaiKhoan(
                            $hoiVienId,
                            $tienDichVu,
                            $caDongId,
                            $nvDongId,
                            'do_an',
                            'phien_choi',
                            $phienId,
                            'Trừ tiền dịch vụ phiên #' . $phienId
                        );
                    }
                    $hinhThucFinal = 'tru_tai_khoan';
                } else {
                    // Trừ sạch số dư hiện có trong tài khoản, phần thiếu thu tiền mặt/CK
                    $tkGio = $tongSoDu > 0 ? round(min($tienGio, $tongSoDu), 2) : 0.0;
                    $conLaiTrongTk = round(max(0.0, $tongSoDu - $tkGio), 2);
                    $tkDv = $conLaiTrongTk > 0 ? round(min($tienDichVu, $conLaiTrongTk), 2) : 0.0;

                    if ($tkGio > 0) {
                        $this->hoiVienService->truTienTaiKhoan(
                            $hoiVienId,
                            $tkGio,
                            $caDongId,
                            $nvDongId,
                            'tien_gio',
                            'phien_choi',
                            $phienId,
                            'Trừ một phần tiền giờ phiên #' . $phienId
                        );
                    }
                    if ($tkDv > 0) {
                        $this->hoiVienService->truTienTaiKhoan(
                            $hoiVienId,
                            $tkDv,
                            $caDongId,
                            $nvDongId,
                            'do_an',
                            'phien_choi',
                            $phienId,
                            'Trừ một phần tiền dịch vụ phiên #' . $phienId
                        );
                    }

                    $thieuGio = round($tienGio - $tkGio, 2);
                    $thieuDv = round($tienDichVu - $tkDv, 2);

                    if ($thieuGio > 0) {
                        $stmtInsertGd->execute([
                            $caDongId,
                            $hoiVienId,
                            $nvDongId,
                            'tien_gio',
                            $hinhThucThuThieu,
                            $thieuGio,
                            'phien_choi',
                            $phienId,
                            'Thu bổ sung tiền giờ còn thiếu - Phiên #' . $phienId,
                        ]);
                    }
                    if ($thieuDv > 0) {
                        $stmtInsertGd->execute([
                            $caDongId,
                            $hoiVienId,
                            $nvDongId,
                            'do_an',
                            $hinhThucThuThieu,
                            $thieuDv,
                            'phien_choi',
                            $phienId,
                            'Thu bổ sung tiền dịch vụ còn thiếu - Phiên #' . $phienId,
                        ]);
                    }

                    $hinhThucFinal = $hinhThucThuThieu;
                    $noteSplit = sprintf(
                        'Trừ TK: %s | Thu thêm (%s): %s',
                        formatVND($tkGio + $tkDv),
                        $hinhThucThuThieu === 'chuyen_khoan' ? 'CK' : 'Tiền mặt',
                        formatVND($thieuGio + $thieuDv)
                    );
                    $ghiChuPhien = $ghiChuPhien !== '' ? ($ghiChuPhien . ' | ' . $noteSplit) : $noteSplit;
                }
            }

            $stmtUpdPhien = $this->pdo->prepare(
                "UPDATE phien_choi
                 SET ca_dong_id = ?,
                     nv_dong_id = ?,
                     gio_ket_thuc = NOW(),
                     so_phut_choi = ?,
                     tien_gio = ?,
                     tien_dich_vu = ?,
                     tong_thanh_toan = ?,
                     hinh_thuc_tt = ?,
                     ghi_chu = ?,
                     trang_thai = 'da_ket_thuc'
                 WHERE id = ? AND trang_thai = 'dang_choi'"
            );
            $stmtUpdPhien->execute([
                $caDongId,
                $nvDongId,
                $soPhutChoi,
                $tienGio,
                $tienDichVu,
                $tongThanhToan,
                $hinhThucFinal,
                $ghiChuPhien !== '' ? mb_substr($ghiChuPhien, 0, 255) : null,
                $phienId,
            ]);

            $this->pdo->prepare("UPDATE may SET trang_thai = 'trong' WHERE id = ?")
                ->execute([(int) $phien['may_id']]);

            $this->audit->ghiNhatKy(
                $nvDongId,
                currentUserRole() ?? 'thu_ngan',
                'TAT_MAY',
                'phien_choi',
                $phienId,
                ['trang_thai' => 'dang_choi', 'may_id' => (int) $phien['may_id']],
                [
                    'trang_thai'      => 'da_ket_thuc',
                    'so_phut_choi'    => $soPhutChoi,
                    'tien_gio'        => $tienGio,
                    'tien_dich_vu'    => $tienDichVu,
                    'tong_thanh_toan' => $tongThanhToan,
                    'hinh_thuc_tt'    => $hinhThucFinal,
                ]
            );

            $this->pdo->commit();
            return $phienId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pseudo-cron kiểm tra các phiên chơi mất heartbeat hoặc vượt trần giờ chơi tối đa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function kiemTraPhienTreo(): array
    {
        $heartbeatTimeoutPhut = max(1, (int) getSetting('heartbeat_timeout_phut', 5, $this->pdo));
        $tranGioToiDa = max(1, (int) getSetting('tran_gio_choi_toi_da', 24, $this->pdo));

        $stmt = $this->pdo->query(
            "SELECT p.id AS phien_id,
                    p.may_id,
                    m.ten_may,
                    p.gio_bat_dau,
                    p.last_heartbeat,
                    TIMESTAMPDIFF(MINUTE, COALESCE(p.last_heartbeat, p.gio_bat_dau), NOW()) AS phut_mat_ket_noi,
                    TIMESTAMPDIFF(HOUR, p.gio_bat_dau, NOW()) AS gio_da_choi
             FROM phien_choi p
             INNER JOIN may m ON m.id = p.may_id
             WHERE p.trang_thai = 'dang_choi'
             ORDER BY p.gio_bat_dau ASC"
        );

        $warnings = [];
        foreach ($stmt->fetchAll() as $row) {
            $phutMat = (int) $row['phut_mat_ket_noi'];
            $gioDaChoi = (int) $row['gio_da_choi'];

            $matKetNoi = $phutMat >= $heartbeatTimeoutPhut;
            $quaTran = $gioDaChoi >= $tranGioToiDa;

            $nhuongMay = (new DatMayService($this->pdo))->canhBaoNhuongMay($row);

            if (!$matKetNoi && !$quaTran && !$nhuongMay) {
                continue;
            }

            $reasons = [];
            if ($matKetNoi) {
                $reasons[] = sprintf('Mất heartbeat %d phút (>= %d phút)', $phutMat, $heartbeatTimeoutPhut);
            }
            if ($quaTran) {
                $reasons[] = sprintf('Vượt trần %d giờ (>= %d giờ)', $gioDaChoi, $tranGioToiDa);
            }

            if ($nhuongMay) {
                $lich = (new DatMayService($this->pdo))->lichNhuongMay($row);
                $reasons[] = 'Khách đặt trước đến lúc ' . date('H:i', $lich['gio_den'])
                    . ($nhuongMay['khoa'] ? ' - máy đã khóa, tắt máy thanh toán ngay' : ' - nhắc khách kết thúc');
            }

            $warnings[] = [
                'phien_id'         => (int) $row['phien_id'],
                'may_id'           => (int) $row['may_id'],
                'ten_may'          => (string) $row['ten_may'],
                'mat_ket_noi'      => $matKetNoi,
                'qua_tran_gio'     => $quaTran,
                'phut_mat_ket_noi' => $phutMat,
                'gio_da_choi'      => $gioDaChoi,
                'message'          => $row['ten_may'] . ': ' . implode(' & ', $reasons),
            ];
        }

        return $warnings;
    }
}
