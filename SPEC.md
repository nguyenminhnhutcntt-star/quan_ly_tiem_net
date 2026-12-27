# ĐẶC TẢ KỸ THUẬT - HỆ THỐNG QUẢN LÝ TIỆM NÉT (PHP THUẦN)

## 1. Môi trường & Ràng buộc công nghệ

- **Ngôn ngữ:** PHP thuần (tương thích PHP 8.0+), tuyệt đối KHÔNG dùng Laravel/Composer/Framework bên ngoài.
- **Database:** MySQL / MariaDB (XAMPP local và Shared Hosting Apache), kết nối qua **PDO** (Prepared Statements, `ERRMODE_EXCEPTION`).
- **Frontend:** HTML5, CSS3, Bootstrap 5 (CDN), Vanilla JS (`fetch` API), Chart.js (CDN) cho biểu đồ.
- **Múi giờ:** Bắt buộc `Asia/Ho_Chi_Minh` trong PHP (`date_default_timezone_set`) và MySQL (`SET time_zone = '+07:00'`).
- **Quy ước đặt tên:** Tên file, thư mục, bảng, cột SQL viết thường `snake_case` (trừ tên class trong `services/` viết `PascalCase`).

## 2. Cây thư mục chuẩn

quan_ly_tiem_net/
├── .gitignore
├── .htaccess # Options -Indexes, điều hướng 403/404
├── bootstrap.php # Nạp config, DB, session hardening, CSRF, helpers (require 1 dòng)
├── SPEC.md
├── README.md
├── config/
│ ├── .htaccess # Require all denied
│ ├── config.php # Hằng số chung, BASE_URL fallback
│ ├── config.local.php # DB credentials + BASE_URL riêng từng môi trường (gitignore)
│ └── db.php # Khởi tạo $pdo
├── database/
│ ├── .htaccess # Require all denied
│ └── schema.sql # Cấu trúc CSDL + seed data
├── includes/
│ ├── .htaccess # Require all denied
│ ├── auth_check.php # requireRole(), requireOpenShift(), idle timeout
│ ├── csrf.php # csrfToken(), verifyCsrf(), oneTimeToken() chống submit 2 lần
│ ├── functions.php # formatVND(), redirect(), setFlash(), getFlash(), e()
│ ├── header.php
│ ├── sidebar.php
│ └── footer.php
├── services/
│ ├── .htaccess # Require all denied
│ ├── AuthService.php # Login (chống brute-force), đổi mật khẩu, reset pass
│ ├── BangGiaService.php # Tính đơn giá theo khu vực, khung giờ, đối tượng, gói combo
│ ├── MayService.php # Mở máy (hội viên/vãng lai), tắt máy, chuyển máy, heartbeat
│ ├── HoiVienService.php # Tạo/sửa/khóa mềm, nạp tiền (tách thực/KM), trừ tiền
│ ├── CaService.php # Mở ca, tính doanh thu ca (tiền mặt/CK), chốt ca
│ ├── OrderKhoService.php # Tạo/duyệt/hủy đơn, trừ tồn kho nguyên tử, nhập kho, kiểm kê
│ └── AuditService.php # Ghi nhat_ky_he_thong
├── api/
│ ├── \_bootstrap.php # Set header JSON, try-catch Exception trả {ok, data, message}
│ ├── trang_thai_may.php # Trả trạng thái máy + tiền giờ tạm tính real-time + pseudo-cron
│ ├── heartbeat.php # Máy trạm ping cập nhật last_heartbeat
│ └── kiem_tra_order.php # Thu ngân polling đơn mới
├── admin/ # Chỉ role = 'admin'
│ ├── dashboard.php
│ ├── khu_vuc.php
│ ├── bang_gia.php
│ ├── khuyen_mai.php
│ ├── quan_ly_may.php # CRUD máy + copy link pc_token cho máy trạm
│ ├── nhan_vien.php
│ ├── san_pham_kho.php # Giá vốn, giá bán, NCC, cảnh báo tồn thấp, nhập/kiểm kê kho
│ ├── lich_su_choi.php # Chi tiết mọi phiên chơi
│ ├── bao_cao_giao_dich.php # Sổ cái giao dịch
│ ├── bao_cao_doanh_thu.php # Doanh thu theo ngày/tháng, tách giờ/đồ ăn, top máy, xuất CSV UTF-8 BOM
│ ├── lich_su_ca.php # Đối soát chênh lệch các ca
│ ├── nhat_ky.php # Nhật ký thao tác hệ thống
│ └── cai_dat.php # Tên quán, quy tắc làm tròn, số dư tối thiểu, chính sách trừ KM
├── staff/ # role IN ('thu_ngan', 'admin')
│ ├── mo_ca.php # Bắt buộc mở ca trước khi thao tác tiền/máy
│ ├── so_do_may.php # Mở máy (hội viên/vãng lai), tắt máy, chuyển máy
│ ├── hoi_vien.php # Tạo, sửa, khóa hội viên
│ ├── nap_tien.php # Nạp tiền (PRG + idempotency_key)
│ ├── don_hang.php # Duyệt/giao/hủy order đồ ăn
│ ├── chot_ca.php # Đối soát tiền mặt thực nộp
│ └── in_hoa_don.php # Mẫu in 80mm (@media print)
├── client/ # Giao diện máy trạm (khóa mềm + gọi món)
│ ├── index.php # Định danh bắt buộc bằng ?pc_token=... -> lưu session máy
│ └── goi_mon.php # Gọi món gắn cứng với may_id trong session
├── uploads/
│ ├── .htaccess # Chặn thực thi .php/.phar
│ └── products/
├── logs/
│ └── .htaccess # Require all denied
├── 403.php
├── 404.php
├── doi_mat_khau.php
├── login.php
└── logout.php

## 3. Quy tắc Bảo mật (Bắt buộc)

1. **Chặn thư mục nhạy cảm:** `config/`, `database/`, `includes/`, `services/`, `logs/` phải có `.htaccess` chặn truy cập trực tiếp (tương thích cả Apache 2.2 và 2.4). `uploads/` chặn thực thi PHP.
2. **Session Hardening:** `httponly = true`, `samesite = 'Lax'`, `use_strict_mode = 1`. Gọi `session_regenerate_id(true)` ngay khi đăng nhập thành công. Giới hạn đăng nhập sai 5 lần khóa 15 phút (`failed_attempts`, `locked_until`). Timeout idle 60 phút cho staff/admin.
3. **CSRF & XSS:** Mọi form POST phải kiểm tra CSRF token. Mọi output ra HTML phải bọc hàm escape `e($str)` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
4. **Định danh Client:** `client/index.php` và `client/goi_mon.php` KHÔNG cho phép chọn máy từ dropdown. Bắt buộc nhận `pc_token` khớp bảng `may.ma_dinh_danh`, bind vào session máy trạm.
5. **API JSON chuẩn:** Mọi file trong `api/` đều require `api/_bootstrap.php`, luôn trả JSON `{ "ok": bool, "data": mixed, "message": string }`, không bao giờ phun HTML lỗi PHP ra API.

## 4. Quy tắc Tiền bạc & Concurrency (Bắt buộc)

1. **Kiểu dữ liệu tiền:** Dùng `DECIMAL(15,2)` trong MySQL, tuyệt đối không dùng `FLOAT`/`DOUBLE`. Mọi tính toán thời gian dùng đồng hồ server (`time()` / `NOW()`), không tin đồng hồ client.
2. **Atomic Update & Transaction:** Mọi thao tác mở máy, tắt máy, nạp tiền, trừ tiền, trừ tồn kho phải nằm trong `PDO::beginTransaction()` và dùng câu lệnh `UPDATE ... WHERE <điều_kiện>` kèm kiểm tra `$stmt->rowCount() > 0` (hoặc `SELECT ... FOR UPDATE`).
3. **Idempotency (Chống nạp tiền 2 lần):** Form nạp tiền dùng Pattern **POST-Redirect-GET** + `idempotency_key` (token dùng 1 lần lưu trong `giao_dich.idempotency_key UNIQUE`).
4. **Tách số dư thực & khuyến mãi:** Bảng `hoi_vien` tách `so_du_thuc` và `so_du_km`. Báo cáo doanh thu CHỈ tính trên `tien_mat` / `chuyen_khoan` thực thu (không tính tiền tặng KM vào doanh thu). Chính sách trừ (ưu tiên trừ KM trước hoặc Thực trước) đọc từ bảng `cai_dat`.
5. **Snapshot giá:** `phien_choi` lưu cứng `don_gia_gio` tại thời điểm mở; `chi_tiet_don` lưu cứng `ten_mon_snapshot`, `don_gia_snapshot`, `gia_von_snapshot`. Sửa bảng giá/sản phẩm không làm sai dữ liệu cũ.
6. **Soft Delete:** Các bảng `khu_vuc`, `may`, `bang_gia`, `khuyen_mai`, `hoi_vien`, `san_pham`, `nha_cung_cap` dùng `deleted_at DATETIME NULL`, không `DELETE` cứng nếu đã phát sinh dữ liệu.

## 5. Quy tắc Nghiệp vụ cốt lõi

- **Bảng giá:** Khi mở máy, `BangGiaService` tìm đơn giá phù hợp theo thứ tự ưu tiên: Khu vực + Đối tượng (`hoi_vien` / `vang_lai`) + Khung giờ hiện tại (hoặc gói combo được chọn).
- **Khách vãng lai:** `phien_choi.hoi_vien_id` cho phép `NULL` (`loai_khach = 'vang_lai'`). Khi tắt máy, thu ngân thu `tien_mat` hoặc `chuyen_khoan`, ghi vào `giao_dich` gắn `ca_id`.
- **Đối soát ca:** `Tiền mặt phải nộp = tien_dau_ca + SUM(giao_dich tien_mat trong ca) - SUM(hoan_tien tien_mat trong ca)`. `Chênh lệch = tien_thuc_nop - Tiền mặt phải nộp`.
- **Khóa mềm máy trạm:** `client/index.php` polling `api/trang_thai_may.php` + gửi `api/heartbeat.php` mỗi 30 giây. Nếu máy hết tiền hoặc bị đóng phiên, phủ overlay khóa màn hình toàn trang (ghi rõ trong báo cáo đây là khóa mềm mức trình duyệt).
- **Pseudo-cron phiên treo:** Khi gọi `so_do_may.php` hoặc `api/trang_thai_may.php`, tự động kiểm tra các phiên có `last_heartbeat` quá hạn (hoặc vượt `tran_gio_choi_toi_da` trong `cai_dat`) để cảnh báo thu ngân hoặc đánh dấu `dong_bat_thuong`.

## 6. Thứ tự triển khai cho AI Agent (Làm từng lượt, test xong mới qua lượt sau)

- **Lượt 1:** Tạo `.htaccess` các thư mục, `bootstrap.php`, `config/*`, `includes/functions.php`, `includes/csrf.php`, `includes/auth_check.php`, `api/_bootstrap.php`, `403.php`, `404.php`.
- **Lượt 2:** `AuthService.php`, `login.php`, `logout.php`, `doi_mat_khau.php`, `CaService.php`, `staff/mo_ca.php`, `staff/chot_ca.php`.
- **Lượt 3:** `admin/khu_vuc.php`, `admin/bang_gia.php`, `admin/khuyen_mai.php`, `admin/quan_ly_may.php`, `admin/cai_dat.php`, `BangGiaService.php`.
- **Lượt 4:** `MayService.php`, `HoiVienService.php`, `staff/so_do_may.php`, `staff/hoi_vien.php`, `staff/nap_tien.php`, `staff/in_hoa_don.php`, `api/trang_thai_may.php`.
- **Lượt 5:** `client/index.php`, `client/goi_mon.php`, `api/heartbeat.php`, `OrderKhoService.php`, `admin/san_pham_kho.php`, `staff/don_hang.php`, `api/kiem_tra_order.php`.
- **Lượt 6:** `admin/dashboard.php`, `admin/lich_su_choi.php`, `admin/bao_cao_giao_dich.php`, `admin/bao_cao_doanh_thu.php` (Chart.js + CSV UTF-8 BOM), `admin/lich_su_ca.php`, `admin/nhan_vien.php`, `admin/nhat_ky.php`.

## 7. Mở rộng đã hoàn thiện (Lượt 7, Lượt 8 & Trang chủ)

- **Tách biệt 3 phiên xác thực độc lập:**
  - `$_SESSION['user']`: Nhân viên / Admin (`requireLogin()`, `requireRole()`, `requireOpenShift()`).
  - `$_SESSION['hoi_vien']`: Hội viên cổng tự phục vụ (`requireMember()` — không yêu cầu mở ca).
  - `$_SESSION['client_may_id']` + `$_SESSION['client_pc_token']`: Máy trạm (`requireClientMachine()`).
- **Trang chủ public (`index.php`) & `api/may_trong.php`:** Rate limit 30 req/60s theo IP, chỉ trả số máy trống theo khu vực; hiển thị cấu hình PC (`khu_vuc.cau_hinh_pc`, `game_noi_bat`), Zalo, Google Maps, bảng giá động, khuyến mãi, menu F&B và đánh giá (`danh_gia`).
- **Nâng cấp máy trạm & đơn hàng:** `don_hang.trang_thai` hỗ trợ `'cho_duyet' -> 'dang_lam' -> 'da_giao' | 'da_huy'`; bảng `yeu_cau_ho_tro` nhận yêu cầu gọi nhân viên / xin chuyển máy; `api/heartbeat.php` cảnh báo sớm theo `nguong_canh_bao_tien` & `nguong_canh_bao_phut`.
- **Cổng Hội viên (`hoi_vien/`) & Duyệt nạp QR (`staff/duyet_nap_qr.php`):** Đăng ký/đăng nhập bằng SĐT (`hoi_vien.so_dien_thoai UNIQUE`), tự đổi avatar (`hoi_vien.avatar` lưu tại `uploads/avatars/`), nạp VietQR tĩnh + upload biên lai (`yeu_cau_nap_qr` lưu tại `uploads/receipts/`), gửi đánh giá & xem phản hồi từ `admin/danh_gia.php`.
