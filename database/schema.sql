-- ============================================================================
-- CSDL HỆ THỐNG QUẢN LÝ TIỆM NÉT (PHP THUẦN + PDO)
-- Tương thích: MySQL 5.7+/8.0 & MariaDB 10.2+ (XAMPP)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE DATABASE IF NOT EXISTS tiem_net_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE tiem_net_db;

-- ----------------------------------------------------------------------------
-- 1. CÀI ĐẶT HỆ THỐNG
-- ----------------------------------------------------------------------------
CREATE TABLE cai_dat (
    khoa VARCHAR(50) PRIMARY KEY,
    gia_tri TEXT NOT NULL,
    mo_ta VARCHAR(255) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 2. NHÂN VIÊN (Admin & Thu ngân)
-- ----------------------------------------------------------------------------
CREATE TABLE nhan_vien (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ten_dang_nhap VARCHAR(50) NOT NULL UNIQUE,
    mat_khau VARCHAR(255) NOT NULL,
    ho_ten VARCHAR(100) NOT NULL,
    so_dien_thoai VARCHAR(20) NULL,
    vai_tro ENUM('admin', 'thu_ngan') NOT NULL DEFAULT 'thu_ngan',
    trang_thai ENUM('hoat_dong', 'khoa') NOT NULL DEFAULT 'hoat_dong',
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 3. HỘI VIÊN (Tách số dư thực & số dư khuyến mãi)
-- ----------------------------------------------------------------------------
CREATE TABLE hoi_vien (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ten_dang_nhap VARCHAR(50) NOT NULL UNIQUE,
    mat_khau VARCHAR(255) NOT NULL,
    ho_ten VARCHAR(100) NOT NULL,
    so_dien_thoai VARCHAR(20) NULL,
    hang_thanh_vien ENUM('thuong', 'bac', 'vang', 'vip') NOT NULL DEFAULT 'thuong',
    so_du_thuc DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    so_du_km DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    trang_thai ENUM('hoat_dong', 'khoa') NOT NULL DEFAULT 'hoat_dong',
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 4. KHU VỰC & MÁY TRẠM
-- ----------------------------------------------------------------------------
CREATE TABLE khu_vuc (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ten_khu_vuc VARCHAR(100) NOT NULL,
    mo_ta VARCHAR(255) NULL,
    trang_thai ENUM('hoat_dong', 'ngung') NOT NULL DEFAULT 'hoat_dong',
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE may (
    id INT AUTO_INCREMENT PRIMARY KEY,
    khu_vuc_id INT NOT NULL,
    ten_may VARCHAR(30) NOT NULL,
    ma_dinh_danh VARCHAR(64) NOT NULL UNIQUE, -- pc_token bind cứng client
    trang_thai ENUM('trong', 'dang_su_dung', 'bao_tri') NOT NULL DEFAULT 'trong',
    ghi_chu VARCHAR(255) NULL,
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 5. BẢNG GIÁ ĐA CHIỀU (Khu vực + Khung giờ + Đối tượng + Gói combo)
-- ----------------------------------------------------------------------------
CREATE TABLE bang_gia (
    id INT AUTO_INCREMENT PRIMARY KEY,
    khu_vuc_id INT NOT NULL,
    ten_bang_gia VARCHAR(100) NOT NULL,
    loai_gia ENUM('theo_gio', 'goi_combo') NOT NULL DEFAULT 'theo_gio',
    doi_tuong ENUM('tat_ca', 'hoi_vien', 'vang_lai') NOT NULL DEFAULT 'tat_ca',
    khung_gio_tu TIME NOT NULL DEFAULT '00:00:00',
    khung_gio_den TIME NOT NULL DEFAULT '23:59:59', -- Nếu từ > đến (VD 22:00 -> 06:00) nghĩa là qua đêm
    don_gia DECIMAL(15, 2) NOT NULL,               -- Giá/giờ (nếu theo_gio) hoặc Giá trọn gói (nếu goi_combo)
    thoi_luong_goi_phut INT NULL,                  -- Số phút được chơi nếu là gói combo
    uu_tien INT NOT NULL DEFAULT 0,                -- Số lớn hơn được ưu tiên chọn trước
    trang_thai ENUM('hoat_dong', 'ngung') NOT NULL DEFAULT 'hoat_dong',
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 6. KHUYẾN MÃI NẠP TIỀN
-- ----------------------------------------------------------------------------
CREATE TABLE khuyen_mai (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ten_khuyen_mai VARCHAR(150) NOT NULL,
    nap_toi_thieu DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    loai_tang ENUM('phan_tram', 'so_tien') NOT NULL DEFAULT 'phan_tram',
    gia_tri_tang DECIMAL(15, 2) NOT NULL,
    tang_toi_da DECIMAL(15, 2) NULL,
    ngay_bat_dau DATETIME NOT NULL,
    ngay_ket_thuc DATETIME NOT NULL,
    trang_thai ENUM('hoat_dong', 'ngung') NOT NULL DEFAULT 'hoat_dong',
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 7. CA LÀM VIỆC (Ràng buộc 1 nhân viên chỉ mở tối đa 1 ca tại 1 thời điểm)
-- ----------------------------------------------------------------------------
CREATE TABLE ca_lam_viec (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nhan_vien_id INT NOT NULL,
    thoi_gian_mo DATETIME NOT NULL,
    thoi_gian_dong DATETIME NULL,
    tien_dau_ca DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    tong_thu_tien_mat_ht DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    tong_thu_chuyen_khoan_ht DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    tien_thuc_nop DECIMAL(15, 2) NULL,
    chenh_lech DECIMAL(15, 2) NULL,
    ghi_chu VARCHAR(255) NULL,
    trang_thai ENUM('mo', 'dong') NOT NULL DEFAULT 'mo',
    active_flag TINYINT(1) GENERATED ALWAYS AS (IF(trang_thai = 'mo', 1, NULL)) STORED,
    UNIQUE KEY uq_nv_ca_mo (nhan_vien_id, active_flag),
    FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 8. PHIÊN CHƠI (Hội viên & Khách vãng lai + Ràng buộc 1 máy 1 phiên đang chơi)
-- ----------------------------------------------------------------------------
CREATE TABLE phien_choi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    may_id INT NOT NULL,
    ca_mo_id INT NOT NULL,
    ca_dong_id INT NULL,
    nv_mo_id INT NOT NULL,
    nv_dong_id INT NULL,
    hoi_vien_id INT NULL,                          -- NULL nếu là khách vãng lai
    loai_khach ENUM('hoi_vien', 'vang_lai') NOT NULL,
    bang_gia_id INT NULL,
    loai_phien ENUM('theo_gio', 'goi_combo') NOT NULL DEFAULT 'theo_gio',
    don_gia_snapshot DECIMAL(15, 2) NOT NULL,      -- Snapshot giá tại thời điểm mở máy
    gio_bat_dau DATETIME NOT NULL,
    gio_ket_thuc DATETIME NULL,
    last_heartbeat DATETIME NULL,                  -- Cập nhật liên tục khi máy client còn mở
    so_phut_choi INT NOT NULL DEFAULT 0,
    tien_gio DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    tien_dich_vu DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    tong_thanh_toan DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    hinh_thuc_tt ENUM('tru_tai_khoan', 'tien_mat', 'chuyen_khoan') NULL,
    ghi_chu VARCHAR(255) NULL,
    trang_thai ENUM('dang_choi', 'da_ket_thuc', 'dong_bat_thuong') NOT NULL DEFAULT 'dang_choi',
    active_flag TINYINT(1) GENERATED ALWAYS AS (IF(trang_thai = 'dang_choi', 1, NULL)) STORED,
    UNIQUE KEY uq_may_phien_mo (may_id, active_flag),
    FOREIGN KEY (may_id) REFERENCES may(id),
    FOREIGN KEY (ca_mo_id) REFERENCES ca_lam_viec(id),
    FOREIGN KEY (ca_dong_id) REFERENCES ca_lam_viec(id),
    FOREIGN KEY (nv_mo_id) REFERENCES nhan_vien(id),
    FOREIGN KEY (nv_dong_id) REFERENCES nhan_vien(id),
    FOREIGN KEY (hoi_vien_id) REFERENCES hoi_vien(id),
    FOREIGN KEY (bang_gia_id) REFERENCES bang_gia(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 9. NHÀ CUNG CẤP, SẢN PHẨM & TỒN KHO
-- ----------------------------------------------------------------------------
CREATE TABLE nha_cung_cap (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ten_ncc VARCHAR(150) NOT NULL,
    so_dien_thoai VARCHAR(20) NULL,
    dia_chi VARCHAR(255) NULL,
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE san_pham (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nha_cung_cap_id INT NULL,
    ten_san_pham VARCHAR(150) NOT NULL,
    danh_muc ENUM('do_an', 'nuoc_uong', 'the_game', 'khac') NOT NULL DEFAULT 'do_an',
    gia_von DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    gia_ban DECIMAL(15, 2) NOT NULL,
    ton_kho INT NOT NULL DEFAULT 0,
    nguong_canh_bao INT NOT NULL DEFAULT 5,
    hinh_anh VARCHAR(255) NULL,
    trang_thai ENUM('dang_ban', 'ngung_ban') NOT NULL DEFAULT 'dang_ban',
    deleted_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (nha_cung_cap_id) REFERENCES nha_cung_cap(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 10. ĐƠN HÀNG DỊCH VỤ & CHI TIẾT ĐƠN (Snapshot tên & giá)
-- ----------------------------------------------------------------------------
CREATE TABLE don_hang (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phien_choi_id INT NULL,                        -- Gắn vào phiên đang chơi hoặc NULL nếu mua lẻ tại quầy
    may_id INT NULL,
    hoi_vien_id INT NULL,
    ca_id INT NULL,
    nhan_vien_duyet_id INT NULL,
    tong_tien DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    hinh_thuc_tt ENUM('cong_vao_phien', 'tru_tai_khoan', 'tien_mat', 'chuyen_khoan') NOT NULL DEFAULT 'cong_vao_phien',
    trang_thai ENUM('cho_duyet', 'da_giao', 'da_huy') NOT NULL DEFAULT 'cho_duyet',
    ghi_chu VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (phien_choi_id) REFERENCES phien_choi(id),
    FOREIGN KEY (may_id) REFERENCES may(id),
    FOREIGN KEY (hoi_vien_id) REFERENCES hoi_vien(id),
    FOREIGN KEY (ca_id) REFERENCES ca_lam_viec(id),
    FOREIGN KEY (nhan_vien_duyet_id) REFERENCES nhan_vien(id)
) ENGINE=InnoDB;

CREATE TABLE chi_tiet_don (
    id INT AUTO_INCREMENT PRIMARY KEY,
    don_hang_id INT NOT NULL,
    san_pham_id INT NOT NULL,
    ten_mon_snapshot VARCHAR(150) NOT NULL,
    don_gia_snapshot DECIMAL(15, 2) NOT NULL,
    gia_von_snapshot DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    so_luong INT NOT NULL,
    thanh_tien DECIMAL(15, 2) NOT NULL,
    FOREIGN KEY (don_hang_id) REFERENCES don_hang(id),
    FOREIGN KEY (san_pham_id) REFERENCES san_pham(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 11. LỊCH SỬ NHẬP / XUẤT / KIỂM KÊ KHO
-- ----------------------------------------------------------------------------
CREATE TABLE lich_su_kho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    san_pham_id INT NOT NULL,
    nhan_vien_id INT NOT NULL,
    nha_cung_cap_id INT NULL,
    loai ENUM('nhap_kho', 'ban_hang', 'kiem_ke', 'hoan_nhap') NOT NULL,
    so_luong_thay_doi INT NOT NULL,                -- Dương (+), Âm (-)
    ton_truoc INT NOT NULL,
    ton_sau INT NOT NULL,
    don_gia_nhap DECIMAL(15, 2) NULL,
    ghi_chu VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (san_pham_id) REFERENCES san_pham(id),
    FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id),
    FOREIGN KEY (nha_cung_cap_id) REFERENCES nha_cung_cap(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 12. SỔ CÁI GIAO DỊCH (Truy vết 100% dòng tiền)
-- ----------------------------------------------------------------------------
CREATE TABLE giao_dich (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ca_id INT NULL,
    hoi_vien_id INT NULL,
    nhan_vien_id INT NULL,
    loai ENUM('nap_tien', 'tang_khuyen_mai', 'tien_gio', 'do_an', 'hoan_tien') NOT NULL,
    phuong_thuc ENUM('tien_mat', 'chuyen_khoan', 'so_du_thuc', 'so_du_km') NOT NULL,
    so_tien DECIMAL(15, 2) NOT NULL,
    thuc_truoc DECIMAL(15, 2) NULL,
    thuc_sau DECIMAL(15, 2) NULL,
    km_truoc DECIMAL(15, 2) NULL,
    km_sau DECIMAL(15, 2) NULL,
    tham_chieu_loai VARCHAR(50) NULL,              -- VD: 'phien_choi', 'don_hang', 'khuyen_mai'
    tham_chieu_id INT NULL,
    idempotency_key VARCHAR(64) NULL UNIQUE,       -- Chống submit lặp / F5 nạp tiền 2 lần
    ghi_chu VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ca_id) REFERENCES ca_lam_viec(id),
    FOREIGN KEY (hoi_vien_id) REFERENCES hoi_vien(id),
    FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 13. NHẬT KÝ HỆ THỐNG (Audit Log - Ai sửa giá, khóa acc, hủy đơn...)
-- ----------------------------------------------------------------------------
CREATE TABLE nhat_ky_he_thong (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nguoi_thuc_hien_id INT NULL,
    vai_tro VARCHAR(20) NOT NULL,
    hanh_dong VARCHAR(100) NOT NULL,
    doi_tuong VARCHAR(50) NOT NULL,
    doi_tuong_id INT NULL,
    du_lieu_cu TEXT NULL,
    du_lieu_moi TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (nguoi_thuc_hien_id) REFERENCES nhan_vien(id)
) ENGINE=InnoDB;

-- ============================================================================
-- DỮ LIỆU MẪU ĐỂ CHẠY THỬ NGAY
-- Lưu ý: Mật khẩu mặc định của tất cả tài khoản demo bên dưới là: password
-- (Sau khi đăng nhập nên test chức năng đổi mật khẩu)
-- ============================================================================

INSERT INTO cai_dat (khoa, gia_tri, mo_ta) VALUES
('ten_quan', 'CYBER GAMING PRO', 'Tên tiệm nét hiển thị trên web và hóa đơn'),
('dia_chi', '123 Đường Công Nghệ, TP.HCM', 'Địa chỉ in trên hóa đơn'),
('so_dien_thoai', '0909 123 456', 'Hotline tiệm'),
('lam_tron_tien', '1000', 'Bước làm tròn tiền giờ chơi (VNĐ)'),
('so_du_toi_thieu', '1000', 'Số dư tối thiểu để mở máy hội viên (VNĐ)'),
('chinh_sach_tru_km', 'km_truoc', 'km_truoc = trừ số dư KM trước, thuc_truoc = trừ số dư thực trước'),
('tran_gio_choi_toi_da', '24', 'Số giờ tối đa 1 phiên để chống chạy oan khi mất điện'),
('heartbeat_timeout_phut', '5', 'Số phút mất kết nối trước khi cảnh báo phiên treo');

-- Mật khẩu hash chuẩn bcrypt cho chuỗi "password"
INSERT INTO nhan_vien (ten_dang_nhap, mat_khau, ho_ten, vai_tro) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Quản Trị Viên', 'admin'),
('thungan1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Nguyễn Thu Ngân', 'thu_ngan');

INSERT INTO hoi_vien (ten_dang_nhap, mat_khau, ho_ten, so_dien_thoai, hang_thanh_vien, so_du_thuc, so_du_km) VALUES
('khach1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Trần Văn Gamer', '0911222333', 'vang', 100000.00, 20000.00),
('khach2', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Lê Thị Streamer', '0988777666', 'thuong', 50000.00, 0.00);

INSERT INTO khu_vuc (ten_khu_vuc, mo_ta) VALUES
('Khu Thường', 'Máy cấu hình phổ thông, không gian mở'),
('Khu Máy Lạnh', 'Phòng kín máy lạnh, màn hình 165Hz'),
('Phòng VIP', 'Ghế gaming, RTX 4060, màn hình 240Hz');

INSERT INTO may (khu_vuc_id, ten_may, ma_dinh_danh, trang_thai) VALUES
(1, 'MAY-01', 'tok_may01_9f8a7b6c5d4e3f2a1b0c9d8e7f6a5b4c', 'trong'),
(1, 'MAY-02', 'tok_may02_8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c3b', 'trong'),
(2, 'ML-01',  'tok_ml01_7d6c5b4a3f2e1d0c9b8a7f6e5d4c3b2a',  'trong'),
(2, 'ML-02',  'tok_ml02_6c5b4a3f2e1d0c9b8a7f6e5d4c3b2a1f',  'bao_tri'),
(3, 'VIP-01', 'tok_vip01_5b4a3f2e1d0c9b8a7f6e5d4c3b2a1f0e', 'trong'),
(3, 'VIP-02', 'tok_vip02_4a3f2e1d0c9b8a7f6e5d4c3b2a1f0e9d', 'trong');

INSERT INTO bang_gia (khu_vuc_id, ten_bang_gia, loai_gia, doi_tuong, khung_gio_tu, khung_gio_den, don_gia, thoi_luong_goi_phut, uu_tien) VALUES
-- Khu Thường
(1, 'Thường - Vãng lai', 'theo_gio', 'vang_lai', '00:00:00', '23:59:59', 8000.00, NULL, 1),
(1, 'Thường - Hội viên', 'theo_gio', 'hoi_vien', '00:00:00', '23:59:59', 7000.00, NULL, 2),
(1, 'Thường - Sáng ưu đãi (6h-11h)', 'theo_gio', 'hoi_vien', '06:00:00', '11:00:00', 6000.00, NULL, 5),
(1, 'Gói qua đêm Thường (22h-06h)', 'goi_combo', 'tat_ca', '22:00:00', '06:00:00', 30000.00, 480, 10),
-- Khu Máy Lạnh
(2, 'Máy lạnh - Vãng lai', 'theo_gio', 'vang_lai', '00:00:00', '23:59:59', 10000.00, NULL, 1),
(2, 'Máy lạnh - Hội viên', 'theo_gio', 'hoi_vien', '00:00:00', '23:59:59', 9000.00, NULL, 2),
-- Phòng VIP
(3, 'VIP - Vãng lai', 'theo_gio', 'vang_lai', '00:00:00', '23:59:59', 14000.00, NULL, 1),
(3, 'VIP - Hội viên', 'theo_gio', 'hoi_vien', '00:00:00', '23:59:59', 12000.00, NULL, 2);

INSERT INTO khuyen_mai (ten_khuyen_mai, nap_toi_thieu, loai_tang, gia_tri_tang, tang_toi_da, ngay_bat_dau, ngay_ket_thuc) VALUES
('Nạp từ 100k tặng 20%', 100000.00, 'phan_tram', 20.00, 100000.00, '2025-01-01 00:00:00', '2030-12-31 23:59:59');

INSERT INTO nha_cung_cap (ten_ncc, so_dien_thoai, dia_chi) VALUES
('Đại lý Nước Giải Khát Minh Anh', '0901234567', 'Quận 10, TP.HCM'),
('Tổng kho Thực Phẩm Nhanh', '0907654321', 'Bình Thạnh, TP.HCM');

INSERT INTO san_pham (nha_cung_cap_id, ten_san_pham, danh_muc, gia_von, gia_ban, ton_kho, nguong_canh_bao) VALUES
(2, 'Mì tôm trứng xúc xích', 'do_an', 12000.00, 25000.00, 40, 10),
(2, 'Cơm chiên dương châu', 'do_an', 18000.00, 35000.00, 20, 5),
(1, 'Sting Dâu lon/chai', 'nuoc_uong', 8500.00, 15000.00, 80, 15),
(1, 'Bò húc (Redbull)', 'nuoc_uong', 10500.00, 18000.00, 60, 15),
(NULL, 'Thẻ Garena 50.000đ', 'the_game', 47500.00, 50000.00, 15, 3);