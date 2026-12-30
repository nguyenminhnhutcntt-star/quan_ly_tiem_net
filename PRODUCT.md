# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Primary users are the operators and customers of a real small-to-medium Vietnamese cyber cafe (tiệm nét) running the system on XAMPP or shared Apache/PHP hosting:

- **Quản trị viên (Admin / Chủ quán):** Configures zones, machines, dynamic pricing, promotions, inventory/suppliers, staff accounts, venue settings, reviews, and audits revenue, cash shifts, and system logs.
- **Thu ngân (Staff):** Opens and closes shifts with cash reconciliation, manages the live machine floor map (open/transfer/end sessions for members and walk-in guests), tops up balances, approves VietQR receipts, fulfills F&B orders, handles support requests, and prints 80mm thermal receipts.
- **Hội viên (Members at home):** Registers/logs in by phone number or username, checks separated cash vs. bonus balances, reviews play/top-up history, books seats, submits VietQR top-up receipts, updates avatar/password, and leaves venue reviews.
- **Khách ngồi máy trạm (Client PC users):** Uses the browser-based station screen bound by `pc_token` to monitor session time, cost, and remaining balance, receive low-balance warnings, order food/drinks with 3-step status tracking, call staff, or request a machine transfer.
- **Khách vãng lai / người xem trang chủ (Public visitors):** Checks real-time available seat counts by zone, PC specs, featured games, pricing, promotions, F&B menu, reviews, hotline/Zalo, and venue map before visiting.

## Product Purpose

Operate an entire small-to-medium cyber cafe from one self-hosted PHP/MySQL application without third-party SaaS fees or complex infrastructure. Success means accurate cash, bonus, inventory, and shift reconciliation alongside smooth seat, order, and self-service member workflows.

## Positioning

- **Zero-framework portability:** Pure PHP 8.0+ (PDO) and MySQL/MariaDB that deploys directly on XAMPP or inexpensive Apache shared hosting with no Composer, Node build step, or framework overhead.
- **4 separated role portals in one system:** Public homepage (`index.php`), member self-service portal (`hoi_vien/`), `pc_token`-bound client station UI (`client/`), and cashier/admin operations (`staff/`, `admin/`), each with isolated session authentication.
- **Strict cash, inventory, and shift auditing:** Mandatory shift open/close reconciliation, `DECIMAL(15,2)` money storage, atomic transactions, `POST-Redirect-GET` + `idempotency_key` top-up protection, separated `so_du_thuc` vs. `so_du_km`, price/cost snapshots on sessions and orders, soft deletes, and manual VietQR receipt verification.
- **Privacy-safe real-time availability:** Public `api/may_trong.php` (rate-limited by IP) publishes live free-seat counts by zone without exposing `pc_token` or active customer data.

## Operating Context

- Runs on Apache with `.htaccess` protection blocking direct access to `config/`, `database/`, `includes/`, `services/`, `logs/`, and blocking PHP execution in `uploads/`.
- Timezone locked to `Asia/Ho_Chi_Minh` (`+07:00`) across PHP and MySQL.
- Cashiers operate at a front desk PC with an 80mm thermal receipt printer (`staff/in_hoa_don.php`) and live polling for F&B orders and support requests.
- Client PCs open a unique URL carrying `?pc_token=...` (copied from `admin/quan_ly_may.php`); the browser sends periodic heartbeats and displays a full-screen soft-lock overlay when idle or out of balance.
- VietQR static Napas 247 transfers are verified manually by staff from uploaded receipt images stored in `uploads/receipts/`.

## Capabilities and Constraints

- **Technology constraints:** Pure PHP 8.0+ (PDO prepared statements), MySQL/MariaDB, HTML5, CSS3, Bootstrap 5 (CDN), Vanilla JS (`fetch`), Chart.js (CDN). No npm, bundler, Laravel, or Composer dependencies.
- **Language:** Vietnamese-only UI.
- **Security rules:** CSRF validation on all POST forms, `e()` HTML escaping on output, session hardening (`httponly`, `samesite=Lax`, `use_strict_mode=1`, `session_regenerate_id`), brute-force lockout (5 attempts / 15 min), 60-minute idle timeout for staff/admin, and soft deletes for core entities with history.
- **Documented operational limits:**
  - Client station lock is a **browser-level soft lock** (cannot lock Windows OS / `Ctrl+Alt+Del` without a separate desktop agent).
  - VietQR top-ups use **static Napas 247 QR + receipt upload + manual cashier approval** (no live bank merchant webhook API).
- **Database schema & conventions:** Lowercase `snake_case` files, folders, tables, and SQL columns; `PascalCase` service classes under `services/`; `config/config.local.php` holds environment credentials (gitignored).

## Brand Commitments

- **Configurable venue name:** Driven by `cai_dat.ten_quan` in the database; default constant `APP_NAME` is `CYBER GAMING PRO`.
- **Voice & terminology:** Practical, direct Vietnamese cyber-cafe operations terminology (`ca làm việc`, `sơ đồ máy`, `hội viên`, `vãng lai`, `số dư thực`, `số dư KM`, `chốt ca`).
- **Existing assets:** Photography in `img/` (`hero-cyber.jpg`, `kv-1.jpg`–`kv-3.jpg`, `mon-1.jpg`–`mon-8.jpg`, `review-1.jpg`–`review-3.jpg`) and uploaded product/avatar/receipt images in `uploads/`.

## Evidence on Hand

- Full source code and specification in `README.md`, `SPEC.md`, `database/schema.sql`, and `database/bo_sung.sql`.
- Existing homepage captures in `.hallmark/` (`before/` and `shots/`).
- Demo accounts documented in `README.md` (not to be treated as real customer data or testimonials in public marketing claims).
- No external press, verified third-party benchmark numbers, or live bank API integration on hand.

## Product Principles

1. **Money and shift integrity first:** Never sacrifice atomic transactions, idempotency, price snapshots, or cash-vs-bonus separation for UI convenience.
2. **Isolate roles and data strictly:** Public views never leak tokens or customer identities; client PCs stay pinned to their assigned machine token; staff actions require an open shift.
3. **Keep deployment effortless:** Changes must work out of the box on XAMPP and standard Apache/PHP shared hosting without adding build steps or frameworks.
4. **Match interface ergonomics to each station:** Optimize cashier, admin, and client PC screens for desktop speed and scannability; keep the public homepage and member portal comfortable on mobile phones.

## Accessibility & Inclusion

- Desktop-first ergonomics for `staff/`, `admin/`, and `client/`.
- Mobile-friendly responsive layouts for public `index.php` and `hoi_vien/`.
- No formal WCAG certification target specified yet (open decision if needed later).
