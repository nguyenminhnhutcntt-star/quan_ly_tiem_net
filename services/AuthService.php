<?php
/**
 * Dịch vụ xác thực nhân viên & hội viên, chống brute-force, đổi mật khẩu và reset mật khẩu.
 */

class AuthService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Đăng nhập nhân viên (admin / thu_ngan).
     */
    public function login(string $tenDangNhap, string $matKhau): array
    {
        $tenDangNhap = trim($tenDangNhap);
        if ($tenDangNhap === '' || $matKhau === '') {
            throw new InvalidArgumentException('Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, ten_dang_nhap, mat_khau, ho_ten, vai_tro, trang_thai, failed_attempts, locked_until
             FROM nhan_vien
             WHERE ten_dang_nhap = ?
             LIMIT 1'
        );
        $stmt->execute([$tenDangNhap]);
        $user = $stmt->fetch();

        if (!$user) {
            throw new RuntimeException('Tên đăng nhập hoặc mật khẩu không đúng.');
        }

        if ($user['trang_thai'] !== 'hoat_dong') {
            throw new RuntimeException('Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.');
        }

        $now = time();
        $lockedUntilTs = !empty($user['locked_until']) ? strtotime((string) $user['locked_until']) : false;
        if ($lockedUntilTs !== false && $lockedUntilTs > $now) {
            $remainingMinutes = (int) ceil(($lockedUntilTs - $now) / 60);
            throw new RuntimeException(
                sprintf('Tài khoản đang tạm khóa do đăng nhập sai quá %d lần. Vui lòng thử lại sau %d phút.', LOGIN_MAX_ATTEMPTS, $remainingMinutes)
            );
        }

        if (!password_verify($matKhau, (string) $user['mat_khau'])) {
            $currentAttempts = ($lockedUntilTs !== false && $lockedUntilTs <= $now)
                ? 0
                : (int) $user['failed_attempts'];

            $newAttempts = $currentAttempts + 1;

            if ($newAttempts >= LOGIN_MAX_ATTEMPTS) {
                $lockedUntil = date('Y-m-d H:i:s', $now + (LOGIN_LOCK_MINUTES * 60));
                $this->pdo->prepare(
                    'UPDATE nhan_vien SET failed_attempts = ?, locked_until = ? WHERE id = ?'
                )->execute([$newAttempts, $lockedUntil, (int) $user['id']]);

                $this->ghiNhatKy(
                    (int) $user['id'],
                    (string) $user['vai_tro'],
                    'KHOA_TAM_DANG_NHAP',
                    'nhan_vien',
                    (int) $user['id'],
                    null,
                    ['failed_attempts' => $newAttempts, 'locked_until' => $lockedUntil]
                );

                throw new RuntimeException(
                    sprintf('Bạn đã nhập sai mật khẩu %d lần liên tiếp. Tài khoản bị khóa trong %d phút.', LOGIN_MAX_ATTEMPTS, LOGIN_LOCK_MINUTES)
                );
            }

            $this->pdo->prepare(
                'UPDATE nhan_vien SET failed_attempts = ?, locked_until = NULL WHERE id = ?'
            )->execute([$newAttempts, (int) $user['id']]);

            $conLai = LOGIN_MAX_ATTEMPTS - $newAttempts;
            throw new RuntimeException(
                sprintf('Tên đăng nhập hoặc mật khẩu không đúng. (Còn %d lần thử trước khi tạm khóa)', $conLai)
            );
        }

        $this->pdo->prepare(
            'UPDATE nhan_vien SET failed_attempts = 0, locked_until = NULL WHERE id = ?'
        )->execute([(int) $user['id']]);

        setAuthenticatedUser($user);

        $this->ghiNhatKy(
            (int) $user['id'],
            (string) $user['vai_tro'],
            'DANG_NHAP',
            'nhan_vien',
            (int) $user['id'],
            null,
            ['ten_dang_nhap' => $user['ten_dang_nhap']]
        );

        unset($user['mat_khau']);
        return $user;
    }

    /**
     * Đăng nhập Hội viên vào Cổng tự phục vụ (cho phép nhập SĐT hoặc Tên đăng nhập).
     */
    public function loginMember(string $taiKhoan, string $matKhau): array
    {
        $taiKhoan = trim($taiKhoan);
        if ($taiKhoan === '' || $matKhau === '') {
            throw new InvalidArgumentException('Vui lòng nhập đầy đủ số điện thoại/tên đăng nhập và mật khẩu.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, ten_dang_nhap, mat_khau, ho_ten, so_dien_thoai, hang_thanh_vien,
                    so_du_thuc, so_du_km, trang_thai
             FROM hoi_vien
             WHERE (ten_dang_nhap = ? OR so_dien_thoai = ?) AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$taiKhoan, $taiKhoan]);
        $hv = $stmt->fetch();

        if (!$hv || !password_verify($matKhau, (string) $hv['mat_khau'])) {
            throw new RuntimeException('Số điện thoại / tên đăng nhập hoặc mật khẩu không đúng.');
        }

        if ($hv['trang_thai'] !== 'hoat_dong') {
            throw new RuntimeException('Tài khoản hội viên đang bị khóa. Vui lòng liên hệ quầy thu ngân.');
        }

        setAuthenticatedMember($hv);

        $this->ghiNhatKy(
            null,
            'hoi_vien',
            'DANG_NHAP_HOI_VIEN',
            'hoi_vien',
            (int) $hv['id'],
            null,
            ['ten_dang_nhap' => $hv['ten_dang_nhap'], 'so_dien_thoai' => $hv['so_dien_thoai']]
        );

        unset($hv['mat_khau']);
        return $hv;
    }

    /**
     * Hội viên tự đăng ký online (dùng SĐT duy nhất + mật khẩu).
     */
    public function registerMember(string $hoTen, string $soDienThoai, string $matKhau, string $tenDangNhap = ''): array
    {
        if (getSetting('cho_phep_dk_online', '1', $this->pdo) !== '1') {
            throw new RuntimeException('Quán hiện đang tắt tính năng đăng ký online. Vui lòng đăng ký trực tiếp tại quầy.');
        }

        $hoTen = trim($hoTen);
        $soDienThoai = preg_replace('/\s+/', '', trim($soDienThoai));
        $tenDangNhap = trim($tenDangNhap);

        if ($hoTen === '') {
            throw new InvalidArgumentException('Họ tên không được để trống.');
        }
        if (!preg_match('/^0\d{9,10}$/', $soDienThoai)) {
            throw new InvalidArgumentException('Số điện thoại không hợp lệ (VD: 0909123456).');
        }
        if ($tenDangNhap === '') {
            $tenDangNhap = $soDienThoai;
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $tenDangNhap)) {
            throw new InvalidArgumentException('Tên đăng nhập dài 3-50 ký tự (chữ, số, _, ., -).');
        }
        if (mb_strlen($matKhau) < 6) {
            throw new InvalidArgumentException('Mật khẩu phải có ít nhất 6 ký tự.');
        }

        $stmtCheck = $this->pdo->prepare(
            'SELECT id, ten_dang_nhap, so_dien_thoai FROM hoi_vien WHERE ten_dang_nhap = ? OR so_dien_thoai = ? LIMIT 1'
        );
        $stmtCheck->execute([$tenDangNhap, $soDienThoai]);
        $dup = $stmtCheck->fetch();
        if ($dup) {
            if ($dup['so_dien_thoai'] === $soDienThoai) {
                throw new RuntimeException('Số điện thoại này đã được đăng ký hội viên.');
            }
            throw new RuntimeException('Tên đăng nhập này đã có người sử dụng.');
        }

        $hash = password_hash($matKhau, PASSWORD_DEFAULT);

        try {
            $this->pdo->prepare(
                "INSERT INTO hoi_vien (ten_dang_nhap, mat_khau, ho_ten, so_dien_thoai, hang_thanh_vien, so_du_thuc, so_du_km, trang_thai)
                 VALUES (?, ?, ?, ?, 'thuong', 0.00, 0.00, 'hoat_dong')"
            )->execute([$tenDangNhap, $hash, mb_substr($hoTen, 0, 100), $soDienThoai]);
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($sqlState === '23000' || $driverCode === 1062) {
                throw new RuntimeException('Số điện thoại hoặc tên đăng nhập đã tồn tại.');
            }
            throw $e;
        }

        $newId = (int) $this->pdo->lastInsertId();
        $hv = [
            'id'              => $newId,
            'ten_dang_nhap'   => $tenDangNhap,
            'ho_ten'          => mb_substr($hoTen, 0, 100),
            'so_dien_thoai'   => $soDienThoai,
            'hang_thanh_vien' => 'thuong',
            'so_du_thuc'      => 0.0,
            'so_du_km'        => 0.0,
        ];

        setAuthenticatedMember($hv);

        $this->ghiNhatKy(
            null,
            'hoi_vien',
            'DANG_KY_HOI_VIEN_ONLINE',
            'hoi_vien',
            $newId,
            null,
            ['ten_dang_nhap' => $tenDangNhap, 'so_dien_thoai' => $soDienThoai, 'ho_ten' => $hoTen]
        );

        return $hv;
    }

    /**
     * Đổi mật khẩu dùng chung cho cả bảng `nhan_vien` và `hoi_vien`.
     */
    public function doiMatKhau(int $userId, string $roleType, string $matKhauCu, string $matKhauMoi): void
    {
        if ($matKhauCu === '' || $matKhauMoi === '') {
            throw new InvalidArgumentException('Vui lòng nhập đầy đủ mật khẩu cũ và mật khẩu mới.');
        }

        if (mb_strlen($matKhauMoi) < 6) {
            throw new InvalidArgumentException('Mật khẩu mới phải có ít nhất 6 ký tự.');
        }

        if ($matKhauCu === $matKhauMoi) {
            throw new InvalidArgumentException('Mật khẩu mới không được trùng với mật khẩu hiện tại.');
        }

        if (in_array($roleType, ['nhan_vien', 'admin', 'thu_ngan'], true)) {
            $table = 'nhan_vien';
            $sqlSelect = "SELECT id, ten_dang_nhap, mat_khau, vai_tro FROM nhan_vien WHERE id = ? AND trang_thai = 'hoat_dong' LIMIT 1";
        } elseif ($roleType === 'hoi_vien') {
            $table = 'hoi_vien';
            $sqlSelect = "SELECT id, ten_dang_nhap, mat_khau FROM hoi_vien WHERE id = ? AND trang_thai = 'hoat_dong' AND deleted_at IS NULL LIMIT 1";
        } else {
            throw new InvalidArgumentException('Loại tài khoản không hợp lệ.');
        }

        $stmt = $this->pdo->prepare($sqlSelect);
        $stmt->execute([$userId]);
        $account = $stmt->fetch();

        if (!$account) {
            throw new RuntimeException('Tài khoản không tồn tại hoặc đang bị khóa.');
        }

        if (!password_verify($matKhauCu, (string) $account['mat_khau'])) {
            throw new RuntimeException('Mật khẩu hiện tại không chính xác.');
        }

        $newHash = password_hash($matKhauMoi, PASSWORD_DEFAULT);
        $this->pdo->prepare("UPDATE {$table} SET mat_khau = ? WHERE id = ?")->execute([$newHash, $userId]);

        $actorRole = $table === 'nhan_vien' ? (string) $account['vai_tro'] : 'hoi_vien';
        $actorId = $table === 'nhan_vien' ? $userId : null;

        $this->ghiNhatKy(
            $actorId,
            $actorRole,
            'DOI_MAT_KHAU',
            $table,
            $userId,
            null,
            ['ten_dang_nhap' => $account['ten_dang_nhap']]
        );
    }

    /**
     * Admin đặt lại mật khẩu cho nhân viên và ghi nhận vào nhat_ky_he_thong.
     */
    public function adminResetMatKhau(int $adminId, int $nhanVienId, string $matKhauMoi): void
    {
        if (mb_strlen($matKhauMoi) < 6) {
            throw new InvalidArgumentException('Mật khẩu mới phải có ít nhất 6 ký tự.');
        }

        $stmtAdmin = $this->pdo->prepare(
            "SELECT id, vai_tro FROM nhan_vien WHERE id = ? AND vai_tro = 'admin' AND trang_thai = 'hoat_dong' LIMIT 1"
        );
        $stmtAdmin->execute([$adminId]);
        if (!$stmtAdmin->fetch()) {
            throw new RuntimeException('Chỉ quản trị viên đang hoạt động mới có quyền đặt lại mật khẩu.');
        }

        $stmtTarget = $this->pdo->prepare(
            'SELECT id, ten_dang_nhap, ho_ten, vai_tro FROM nhan_vien WHERE id = ? LIMIT 1'
        );
        $stmtTarget->execute([$nhanVienId]);
        $target = $stmtTarget->fetch();

        if (!$target) {
            throw new RuntimeException('Không tìm thấy nhân viên cần đặt lại mật khẩu.');
        }

        $newHash = password_hash($matKhauMoi, PASSWORD_DEFAULT);
        $this->pdo->prepare(
            'UPDATE nhan_vien SET mat_khau = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?'
        )->execute([$newHash, $nhanVienId]);

        $this->ghiNhatKy(
            $adminId,
            'admin',
            'ADMIN_RESET_MAT_KHAU',
            'nhan_vien',
            $nhanVienId,
            null,
            [
                'ten_dang_nhap' => $target['ten_dang_nhap'],
                'ho_ten'        => $target['ho_ten'],
            ]
        );
    }

    private function ghiNhatKy(
        ?int $nguoiThucHienId,
        string $vaiTro,
        string $hanhDong,
        string $doiTuong,
        ?int $doiTuongId,
        mixed $duLieuCu,
        mixed $duLieuMoi
    ): void {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO nhat_ky_he_thong
                 (nguoi_thuc_hien_id, vai_tro, hanh_dong, doi_tuong, doi_tuong_id, du_lieu_cu, du_lieu_moi, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $nguoiThucHienId,
                $vaiTro,
                $hanhDong,
                $doiTuong,
                $doiTuongId,
                $duLieuCu !== null ? json_encode($duLieuCu, JSON_UNESCAPED_UNICODE) : null,
                $duLieuMoi !== null ? json_encode($duLieuMoi, JSON_UNESCAPED_UNICODE) : null,
                getClientIp(),
            ]);
        } catch (Throwable $e) {
            appLog('Không thể ghi nhật ký AuthService: ' . $e->getMessage(), 'WARNING');
        }
    }
}