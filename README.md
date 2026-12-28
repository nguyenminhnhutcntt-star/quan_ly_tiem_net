# HỆ THỐNG QUẢN LÝ TIỆM NÉT (CYBER GAMING PRO) - PHP THUẦN

Website quản lý vận hành tiệm nét toàn diện viết bằng **PHP thuần (PDO)** và **MySQL/MariaDB**, tách biệt rõ 4 phân hệ người dùng: **Trang chủ công khai**, **Cổng Hội viên tại nhà**, **Máy trạm trong quán**, và **Hệ thống Thu ngân / Quản trị viên**.

---

## 1. Tài khoản Demo để kiểm thử nhanh

_(Mật khẩu mặc định của tất cả tài khoản demo: `password`)_

- **Quản trị viên (Admin):** `login.php` &rarr; `admin` / `password`
- **Thu ngân (Staff):** `login.php` &rarr; `thungan1` / `password` _(cần mở ca làm việc trước khi thao tác)_
- **Hội viên tại nhà (`hoi_vien/`):** `hoi_vien/login.php` &rarr; `0911222333` (hoặc `khach1`) / `password`
- **Máy trạm (`client/`):** Đăng nhập Admin &rarr; `admin/quan_ly_may.php` &rarr; bấm **Copy Link** ở máy muốn test (`client/index.php?pc_token=...`)

---

## 2. Các phân hệ & Tính năng chính

### A. Trang chủ công khai (`index.php`)

- Hiển thị số lượng máy trống theo thời gian thực (`api/may_trong.php` có rate limit IP), **tuyệt đối không lộ `pc_token` hay thông tin khách đang ngồi**.
- Cấu hình PC & danh sách game cài sẵn theo khu vực, Bảng giá đa chiều đọc động từ CSDL, Chương trình khuyến mãi, Thực đơn F&B.
- Đánh giá của hội viên kèm **Phản hồi từ Chủ quán** (`danh_gia`), tích hợp nút Gọi hotline, Chat Zalo và nhúng Google Maps.

### B. Cổng Hội viên tại nhà (`hoi_vien/`)

- Đăng nhập bằng **SĐT hoặc Tên đăng nhập**, hỗ trợ tự đăng ký online qua SĐT duy nhất (bật/tắt trong Cài đặt).
- Xem số dư tách bạch **Số dư thực** và **Số dư khuyến mãi**, lịch sử phiên chơi, lịch sử nạp tiền, bảng giá ưu đãi.
- **Nạp tiền qua VietQR tĩnh** (tự sinh QR theo số tiền & nội dung + upload ảnh biên lai chờ thu ngân duyệt).
- Tự đổi **Ảnh đại diện (Avatar)**, đổi mật khẩu, gửi đánh giá về quán.

### C. Giao diện Máy trạm (`client/`)

- **Định danh cứng bằng `pc_token`** (`may.ma_dinh_danh`), không cho phép chọn máy qua dropdown để tránh gọi món/soi số dư nhầm máy khác.
- Cập nhật đồng hồ, tiền tạm tính, số dư & giữ phiên sống qua `api/heartbeat.php`.
- Cảnh báo sớm khi sắp hết tiền (`<= 10.000đ` hoặc `<= 15 phút`), **khóa mềm overlay toàn màn hình** khi hết tiền hoặc chưa mở máy.
- Gọi đồ ăn/nước uống & theo dõi tiến trình 3 bước (`Đã nhận -> Đang làm -> Đã giao`), nút **Gọi nhân viên**, **Xin chuyển máy**, xem bảng giá.

### D. Thu ngân (`staff/`) & Quản trị viên (`admin/`)

- **Quản lý ca (`mo_ca.php`, `chot_ca.php`):** Bắt buộc mở ca trước khi thu tiền/mở máy; đối soát tiền đầu ca + thực thu tiền mặt trong ca vs tiền thực nộp.
- **Sơ đồ máy (`so_do_may.php`):** Mở máy cho cả **Hội viên** và **Khách vãng lai**, tính tiền theo khu vực / khung giờ (kể cả qua đêm) / gói combo, chuyển máy, tắt máy, in hóa đơn khổ **80mm** (`in_hoa_don.php`), xử lý yêu cầu hỗ trợ từ máy trạm.
- **Nạp tiền (`nap_tien.php`, `duyet_nap_qr.php`):** Áp dụng khuyến mãi tự động, dùng `idempotency_key` + PRG chống nạp lặp 2 lần, duyệt biên lai QR của hội viên.
- **Kho & Đơn hàng (`san_pham_kho.php`, `don_hang.php`):** Giá vốn, nhà cung cấp, nhập kho, kiểm kê, cảnh báo tồn thấp, trừ/hoàn tồn kho nguyên tử.
- **Báo cáo & Đối soát (`admin/`):** Dashboard KPI + Chart.js, Báo cáo doanh thu tách Thực thu dòng tiền vs Tiêu dùng & Lãi gộp F&B + Xuất Excel (CSV UTF-8 BOM), Sổ cái giao dịch (`giao_dich`), Lịch sử phiên chơi, Lịch sử ca, Nhật ký hệ thống (`nhat_ky_he_thong`), Quản lý đánh giá khách hàng (`danh_gia.php`).

---

## 3. Lưu ý & Giới hạn kỹ thuật (Báo cáo)

1. **Khóa mềm máy trạm:** Ứng dụng web PHP chạy trên trình duyệt không thể khóa cứng hệ điều hành Windows (Ctrl+Alt+Del). Hệ thống triển khai khóa mềm bằng màn hình phủ overlay toàn trang kèm `heartbeat`; để khóa cứng cần cài thêm desktop agent trên máy trạm gọi API về server.
2. **Thanh toán VietQR:** Sử dụng mã VietQR chuẩn Napas 247 (quét được bằng app Ngân hàng, MoMo, ZaloPay) kết hợp upload biên lai và thu ngân xác nhận thủ công để phù hợp mô hình quán vừa/nhỏ chưa tích hợp cổng Merchant API.

---

## 4. Hướng dẫn cài đặt (XAMPP & Hosting)

1. Import cơ sở dữ liệu vào MySQL/MariaDB (`database/schema.sql` và các bản migration nếu cài mới; hoặc import file `.sql` đã xuất hoàn chỉnh). Sau khi import database/schema.sql, import tiếp database/bo_sung.sql.
2. Sao chép `config/config.local.php` (cập nhật `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `BASE_URL`, `APP_ENV`).
3. Đảm bảo Apache bật `mod_rewrite` / hỗ trợ `.htaccess` để chặn truy cập trực tiếp vào `config/`, `database/`, `includes/`, `services/`, `logs/` và chặn thực thi PHP trong `uploads/`.
