SET NAMES utf8mb4;
USE tiem_net_db;

-- 1. Cột còn thiếu
ALTER TABLE khu_vuc
    ADD COLUMN IF NOT EXISTS cau_hinh_pc VARCHAR(255) NULL AFTER mo_ta,
    ADD COLUMN IF NOT EXISTS game_noi_bat VARCHAR(255) NULL AFTER cau_hinh_pc;

ALTER TABLE hoi_vien
    ADD COLUMN IF NOT EXISTS avatar VARCHAR(255) NULL AFTER so_dien_thoai;

-- 2. Thêm trạng thái 'dang_lam' cho đơn hàng
ALTER TABLE don_hang
    MODIFY trang_thai ENUM('cho_duyet', 'dang_lam', 'da_giao', 'da_huy') NOT NULL DEFAULT 'cho_duyet';

-- 3. Yêu cầu nạp tiền qua VietQR
CREATE TABLE IF NOT EXISTS yeu_cau_nap_qr (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hoi_vien_id INT NOT NULL,
    so_tien DECIMAL(15, 2) NOT NULL,
    anh_bien_lai VARCHAR(255) NOT NULL,
    ghi_chu VARCHAR(255) NULL,
    trang_thai ENUM('cho_duyet', 'da_duyet', 'tu_choi') NOT NULL DEFAULT 'cho_duyet',
    nhan_vien_duyet_id INT NULL,
    ca_id INT NULL,
    giao_dich_id INT NULL,
    ly_do_tu_choi VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (hoi_vien_id) REFERENCES hoi_vien(id),
    FOREIGN KEY (nhan_vien_duyet_id) REFERENCES nhan_vien(id),
    FOREIGN KEY (ca_id) REFERENCES ca_lam_viec(id),
    FOREIGN KEY (giao_dich_id) REFERENCES giao_dich(id)
) ENGINE=InnoDB;

-- 4. Máy trạm gọi nhân viên / xin chuyển máy
CREATE TABLE IF NOT EXISTS yeu_cau_ho_tro (
    id INT AUTO_INCREMENT PRIMARY KEY,
    may_id INT NOT NULL,
    phien_choi_id INT NULL,
    loai_yeu_cau ENUM('goi_nhan_vien', 'xin_chuyen_may') NOT NULL,
    noi_dung VARCHAR(255) NULL,
    trang_thai ENUM('cho_xu_ly', 'da_xu_ly') NOT NULL DEFAULT 'cho_xu_ly',
    nhan_vien_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (may_id) REFERENCES may(id),
    FOREIGN KEY (phien_choi_id) REFERENCES phien_choi(id),
    FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id)
) ENGINE=InnoDB;

-- 5. Đánh giá của hội viên
CREATE TABLE IF NOT EXISTS danh_gia (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hoi_vien_id INT NULL,
    ten_hien_thi VARCHAR(100) NOT NULL,
    nhan_danh_hieu VARCHAR(100) NULL,
    avatar_mau VARCHAR(100) NULL,
    so_sao TINYINT UNSIGNED NOT NULL DEFAULT 5,
    noi_dung VARCHAR(500) NOT NULL,
    trang_thai ENUM('hien', 'an') NOT NULL DEFAULT 'hien',
    phan_hoi_admin VARCHAR(500) NULL,
    nhan_vien_phan_hoi_id INT NULL,
    thoi_gian_phan_hoi DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (hoi_vien_id) REFERENCES hoi_vien(id),
    FOREIGN KEY (nhan_vien_phan_hoi_id) REFERENCES nhan_vien(id)
) ENGINE=InnoDB;

-- Mã QR riêng cho từng phiên chơi
ALTER TABLE phien_choi
    ADD COLUMN IF NOT EXISTS qr_token VARCHAR(32) NULL UNIQUE;

UPDATE phien_choi SET qr_token = MD5(CONCAT(UUID(), RAND(), id))
WHERE trang_thai = 'dang_choi' AND qr_token IS NULL;

-- Đặt máy trước có đặt cọc
ALTER TABLE giao_dich
    MODIFY loai ENUM('nap_tien', 'tang_khuyen_mai', 'tien_gio', 'do_an', 'hoan_tien', 'dat_coc', 'hoan_coc') NOT NULL;

CREATE TABLE IF NOT EXISTS dat_may (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hoi_vien_id INT NOT NULL,
    may_id INT NOT NULL,
    gio_den DATETIME NOT NULL,
    tien_coc DECIMAL(15, 2) NOT NULL,
    coc_thuc DECIMAL(15, 2) NOT NULL DEFAULT 0,
    coc_km DECIMAL(15, 2) NOT NULL DEFAULT 0,
    trang_thai ENUM('cho_den', 'da_nhan', 'da_huy', 'qua_han') NOT NULL DEFAULT 'cho_den',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    may_dang_giu INT AS (IF(trang_thai = 'cho_den', may_id, NULL)) STORED UNIQUE,
    hv_dang_giu INT AS (IF(trang_thai = 'cho_den', hoi_vien_id, NULL)) STORED UNIQUE,
    FOREIGN KEY (hoi_vien_id) REFERENCES hoi_vien(id),
    FOREIGN KEY (may_id) REFERENCES may(id)
) ENGINE=InnoDB;