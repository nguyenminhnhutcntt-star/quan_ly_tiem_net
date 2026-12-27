<?php
require_once dirname(__DIR__) . '/bootstrap.php';

$user = requireRole('admin');
$audit = new AuditService($pdo);

$settingKeys = [
    'ten_quan'               => 'Tên tiệm nét hiển thị trên web và hóa đơn',
    'dia_chi'                => 'Địa chỉ in trên hóa đơn',
    'so_dien_thoai'          => 'Hotline tiệm',
    'lam_tron_tien'          => 'Bước làm tròn tiền giờ chơi (VNĐ)',
    'so_du_toi_thieu'        => 'Số dư tối thiểu để mở máy hội viên (VNĐ)',
    'chinh_sach_tru_km'      => 'Chính sách trừ số dư KM',
    'tran_gio_choi_toi_da'   => 'Số giờ tối đa 1 phiên chống chạy oan khi mất điện',
    'heartbeat_timeout_phut' => 'Số phút mất kết nối trước khi cảnh báo phiên treo',
    'gio_mo_cua'             => 'Giờ mở cửa hiển thị trang chủ',
    'link_zalo'              => 'Link Zalo liên hệ nhanh',
    'google_maps_embed'      => 'URL iframe nhúng Google Maps của quán',
    'cho_phep_dk_online'     => '1 = cho hội viên tự đăng ký online, 0 = chỉ đăng ký tại quầy',
    'nguong_canh_bao_tien'   => 'Số dư còn lại cảnh báo sắp hết tiền trên máy trạm (VNĐ)',
    'nguong_canh_bao_phut'   => 'Số phút còn lại cảnh báo sắp hết giờ trên máy trạm',
    'ngan_hang_ma'           => 'Mã ngân hàng VietQR (VD: MB, VCB, TCB, ACB, BIDV)',
    'ngan_hang_stk'          => 'Số tài khoản nhận chuyển khoản nạp tiền',
    'ngan_hang_chu_tk'       => 'Tên chủ tài khoản ngân hàng',
];

$extractSafeMapsUrl = static function (string $input): string {
    $raw = trim($input);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/<iframe[^>]+src=["\']([^"\']+)["\']/i', $raw, $matches)) {
        $raw = trim($matches[1]);
    }
    if (!filter_var($raw, FILTER_VALIDATE_URL) || stripos($raw, 'https://') !== 0) {
        throw new InvalidArgumentException('URL Google Maps nhúng phải bắt đầu bằng https:// hợp lệ.');
    }
    $host = strtolower((string) parse_url($raw, PHP_URL_HOST));
    if (!str_contains($host, 'google.com') && !str_contains($host, 'goo.gl')) {
        throw new InvalidArgumentException('URL Google Maps phải thuộc tên miền google.com.');
    }
    return $raw;
};

$currentSettings = getAllSettings($pdo, true);
$error = '';

if (isPost()) {
    requireCsrf();

    try {
        $tenQuan = trim((string) ($_POST['ten_quan'] ?? ''));
        $diaChi = trim((string) ($_POST['dia_chi'] ?? ''));
        $soDienThoai = trim((string) ($_POST['so_dien_thoai'] ?? ''));
        $lamTronTien = trim((string) ($_POST['lam_tron_tien'] ?? '1000'));
        $soDuToiThieu = trim((string) ($_POST['so_du_toi_thieu'] ?? '1000'));
        $chinhSachTruKm = (string) ($_POST['chinh_sach_tru_km'] ?? 'km_truoc');
        $tranGioChoi = trim((string) ($_POST['tran_gio_choi_toi_da'] ?? '24'));
        $heartbeatTimeout = trim((string) ($_POST['heartbeat_timeout_phut'] ?? '5'));

        $gioMoCua = trim((string) ($_POST['gio_mo_cua'] ?? 'Mở cửa 24/7'));
        $linkZalo = trim((string) ($_POST['link_zalo'] ?? ''));
        $googleMapsEmbed = $extractSafeMapsUrl((string) ($_POST['google_maps_embed'] ?? ''));
        $choPhepDkOnline = (string) ($_POST['cho_phep_dk_online'] ?? '1');
        $nguongCanhBaoTien = trim((string) ($_POST['nguong_canh_bao_tien'] ?? '10000'));
        $nguongCanhBaoPhut = trim((string) ($_POST['nguong_canh_bao_phut'] ?? '15'));
        $nganHangMa = strtoupper(trim((string) ($_POST['ngan_hang_ma'] ?? '')));
        $nganHangStk = preg_replace('/\s+/', '', trim((string) ($_POST['ngan_hang_stk'] ?? '')));
        $nganHangChuTk = strtoupper(trim((string) ($_POST['ngan_hang_chu_tk'] ?? '')));

        if ($tenQuan === '') {
            throw new InvalidArgumentException('Tên tiệm nét không được để trống.');
        }
        if (!ctype_digit($lamTronTien) || (int) $lamTronTien < 1) {
            throw new InvalidArgumentException('Bước làm tròn tiền phải là số nguyên dương (>= 1).');
        }
        if (!is_numeric($soDuToiThieu) || (float) $soDuToiThieu < 0) {
            throw new InvalidArgumentException('Số dư tối thiểu phải lớn hơn hoặc bằng 0.');
        }
        if (!in_array($chinhSachTruKm, ['km_truoc', 'thuc_truoc'], true)) {
            throw new InvalidArgumentException('Chính sách trừ khuyến mãi không hợp lệ.');
        }
        if (!ctype_digit($tranGioChoi) || (int) $tranGioChoi < 1) {
            throw new InvalidArgumentException('Trần giờ chơi tối đa phải là số nguyên dương (>= 1 giờ).');
        }
        if (!ctype_digit($heartbeatTimeout) || (int) $heartbeatTimeout < 1) {
            throw new InvalidArgumentException('Thời gian cảnh báo mất kết nối phải là số nguyên dương (>= 1 phút).');
        }
        if ($linkZalo !== '' && (!filter_var($linkZalo, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $linkZalo))) {
            throw new InvalidArgumentException('Link Zalo phải là URL hợp lệ bắt đầu bằng https:// hoặc http://.');
        }
        if (!in_array($choPhepDkOnline, ['0', '1'], true)) {
            throw new InvalidArgumentException('Tùy chọn đăng ký hội viên online không hợp lệ.');
        }
        if (!is_numeric($nguongCanhBaoTien) || (float) $nguongCanhBaoTien < 0) {
            throw new InvalidArgumentException('Ngưỡng cảnh báo hết tiền phải >= 0.');
        }
        if (!ctype_digit($nguongCanhBaoPhut) || (int) $nguongCanhBaoPhut < 1) {
            throw new InvalidArgumentException('Ngưỡng cảnh báo hết phút phải >= 1.');
        }
        if ($nganHangMa !== '' && !preg_match('/^[A-Z0-9_-]{2,20}$/', $nganHangMa)) {
            throw new InvalidArgumentException('Mã ngân hàng VietQR chỉ gồm chữ cái in hoa hoặc số (VD: MB, VCB, TCB).');
        }

        $newValues = [
            'ten_quan'               => $tenQuan,
            'dia_chi'                => $diaChi,
            'so_dien_thoai'          => $soDienThoai,
            'lam_tron_tien'          => (string) ((int) $lamTronTien),
            'so_du_toi_thieu'        => (string) ((int) round((float) $soDuToiThieu)),
            'chinh_sach_tru_km'      => $chinhSachTruKm,
            'tran_gio_choi_toi_da'   => (string) ((int) $tranGioChoi),
            'heartbeat_timeout_phut' => (string) ((int) $heartbeatTimeout),
            'gio_mo_cua'             => $gioMoCua,
            'link_zalo'              => $linkZalo,
            'google_maps_embed'      => $googleMapsEmbed,
            'cho_phep_dk_online'     => $choPhepDkOnline,
            'nguong_canh_bao_tien'   => (string) ((int) round((float) $nguongCanhBaoTien)),
            'nguong_canh_bao_phut'   => (string) ((int) $nguongCanhBaoPhut),
            'ngan_hang_ma'           => $nganHangMa,
            'ngan_hang_stk'          => $nganHangStk,
            'ngan_hang_chu_tk'       => $nganHangChuTk,
        ];

        $oldValues = [];
        foreach (array_keys($settingKeys) as $k) {
            $oldValues[$k] = $currentSettings[$k] ?? null;
        }

        $pdo->beginTransaction();
        $stmtUpsert = $pdo->prepare(
            'INSERT INTO cai_dat (khoa, gia_tri, mo_ta)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE gia_tri = VALUES(gia_tri)'
        );
        foreach ($newValues as $key => $val) {
            $stmtUpsert->execute([$key, $val, $settingKeys[$key]]);
        }
        $pdo->commit();

        $audit->ghiNhatKy(
            (int) $user['id'],
            (string) $user['vai_tro'],
            'CAP_NHAT_CAI_DAT',
            'cai_dat',
            null,
            $oldValues,
            $newValues
        );

        setFlash('success', 'Đã lưu cài đặt hệ thống thành công.');
        redirect('admin/cai_dat.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

$val = static function (string $key, string $default = '') use ($currentSettings): string {
    if (isPost() && isset($_POST[$key])) {
        return (string) $_POST[$key];
    }
    return (string) ($currentSettings[$key] ?? $default);
};

$pageTitle = 'Cài đặt hệ thống';
$activeMenu = 'cai_dat';
require ROOT_PATH . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-xl-10">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold">
                    <i class="bi bi-gear me-2 text-primary"></i>Tham số vận hành, Trang chủ &amp; VietQR
                </h2>
            </div>
            <div class="card-body p-4">
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('admin/cai_dat.php')) ?>">
                    <?= csrfField() ?>

                    <h3 class="h6 text-uppercase text-muted fw-bold mb-3">1. Thông tin quán &amp; Hóa đơn</h3>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="ten_quan" class="form-label fw-medium">Tên tiệm nét <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="ten_quan" name="ten_quan" value="<?= e($val('ten_quan', APP_NAME)) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="so_dien_thoai" class="form-label fw-medium">Hotline tiệm</label>
                            <input type="text" class="form-control" id="so_dien_thoai" name="so_dien_thoai" value="<?= e($val('so_dien_thoai')) ?>">
                        </div>
                        <div class="col-12">
                            <label for="dia_chi" class="form-label fw-medium">Địa chỉ</label>
                            <input type="text" class="form-control" id="dia_chi" name="dia_chi" value="<?= e($val('dia_chi')) ?>">
                        </div>
                    </div>

                    <h3 class="h6 text-uppercase text-muted fw-bold mb-3">2. Quy tắc tính tiền &amp; Cảnh báo máy trạm</h3>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="lam_tron_tien" class="form-label fw-medium">Bước làm tròn tiền giờ (VNĐ)</label>
                            <input type="number" class="form-control" id="lam_tron_tien" name="lam_tron_tien" min="1" step="100" value="<?= e($val('lam_tron_tien', '1000')) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="so_du_toi_thieu" class="form-label fw-medium">Số dư tối thiểu mở máy (VNĐ)</label>
                            <input type="number" class="form-control" id="so_du_toi_thieu" name="so_du_toi_thieu" min="0" step="500" value="<?= e($val('so_du_toi_thieu', '1000')) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="chinh_sach_tru_km" class="form-label fw-medium">Chính sách trừ số dư KM</label>
                            <?php $policy = $val('chinh_sach_tru_km', 'km_truoc'); ?>
                            <select class="form-select" id="chinh_sach_tru_km" name="chinh_sach_tru_km">
                                <option value="km_truoc" <?= $policy === 'km_truoc' ? 'selected' : '' ?>>Trừ số dư KM trước</option>
                                <option value="thuc_truoc" <?= $policy === 'thuc_truoc' ? 'selected' : '' ?>>Trừ số dư thực trước</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="tran_gio_choi_toi_da" class="form-label fw-medium">Trần giờ chơi/phiên (giờ)</label>
                            <input type="number" class="form-control" id="tran_gio_choi_toi_da" name="tran_gio_choi_toi_da" min="1" value="<?= e($val('tran_gio_choi_toi_da', '24')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label for="heartbeat_timeout_phut" class="form-label fw-medium">Cảnh báo mất heartbeat (phút)</label>
                            <input type="number" class="form-control" id="heartbeat_timeout_phut" name="heartbeat_timeout_phut" min="1" value="<?= e($val('heartbeat_timeout_phut', '5')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label for="nguong_canh_bao_tien" class="form-label fw-medium">Cảnh báo sắp hết tiền (VNĐ)</label>
                            <input type="number" class="form-control" id="nguong_canh_bao_tien" name="nguong_canh_bao_tien" min="0" step="1000" value="<?= e($val('nguong_canh_bao_tien', '10000')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label for="nguong_canh_bao_phut" class="form-label fw-medium">Cảnh báo sắp hết giờ (phút)</label>
                            <input type="number" class="form-control" id="nguong_canh_bao_phut" name="nguong_canh_bao_phut" min="1" value="<?= e($val('nguong_canh_bao_phut', '15')) ?>" required>
                        </div>
                    </div>

                    <h3 class="h6 text-uppercase text-muted fw-bold mb-3">3. Trang chủ công khai &amp; Đăng ký hội viên</h3>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="gio_mo_cua" class="form-label fw-medium">Giờ mở cửa</label>
                            <input type="text" class="form-control" id="gio_mo_cua" name="gio_mo_cua" value="<?= e($val('gio_mo_cua', 'Mở cửa 24/7')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="link_zalo" class="form-label fw-medium">Link Zalo liên hệ</label>
                            <input type="url" class="form-control" id="link_zalo" name="link_zalo" value="<?= e($val('link_zalo')) ?>" placeholder="https://zalo.me/0909123456">
                        </div>
                        <div class="col-md-4">
                            <label for="cho_phep_dk_online" class="form-label fw-medium">Đăng ký hội viên online</label>
                            <?php $dkOnline = $val('cho_phep_dk_online', '1'); ?>
                            <select class="form-select" id="cho_phep_dk_online" name="cho_phep_dk_online">
                                <option value="1" <?= $dkOnline === '1' ? 'selected' : '' ?>>Cho phép khách tự đăng ký online</option>
                                <option value="0" <?= $dkOnline === '0' ? 'selected' : '' ?>>Chỉ đăng ký trực tiếp tại quầy</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="google_maps_embed" class="form-label fw-medium">Link nhúng Google Maps (Embed URL)</label>
                            <input type="text" class="form-control" id="google_maps_embed" name="google_maps_embed" value="<?= e($val('google_maps_embed')) ?>" placeholder="Dán URL https://www.google.com/maps/embed?pb=... hoặc nguyên thẻ iframe của Google Maps">
                            <div class="form-text">Mở Google Maps &rarr; Chia sẻ &rarr; Nhúng bản đồ &rarr; Sao chép HTML dán vào đây hệ thống sẽ tự tách lấy link an toàn.</div>
                        </div>
                    </div>

                    <h3 class="h6 text-uppercase text-muted fw-bold mb-3">4. Tài khoản ngân hàng VietQR (Nạp tiền online)</h3>
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label for="ngan_hang_ma" class="form-label fw-medium">Mã ngân hàng (BIN/Code)</label>
                            <input type="text" class="form-control" id="ngan_hang_ma" name="ngan_hang_ma" value="<?= e($val('ngan_hang_ma', 'MB')) ?>" placeholder="MB, VCB, TCB, ACB...">
                        </div>
                        <div class="col-md-4">
                            <label for="ngan_hang_stk" class="form-label fw-medium">Số tài khoản</label>
                            <input type="text" class="form-control" id="ngan_hang_stk" name="ngan_hang_stk" value="<?= e($val('ngan_hang_stk')) ?>">
                        </div>
                        <div class="col-md-5">
                            <label for="ngan_hang_chu_tk" class="form-label fw-medium">Chủ tài khoản (Không dấu)</label>
                            <input type="text" class="form-control" id="ngan_hang_chu_tk" name="ngan_hang_chu_tk" value="<?= e($val('ngan_hang_chu_tk')) ?>" placeholder="NGUYEN VAN A">
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-save me-1"></i>Lưu cài đặt
                        </button>
                        <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn btn-outline-secondary">Quay lại</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require ROOT_PATH . '/includes/footer.php'; ?>