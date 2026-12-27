<?php
require_once __DIR__ . '/bootstrap.php';

$settings = getAllSettings($pdo);
$tenQuan = trim((string) ($settings['ten_quan'] ?? APP_NAME));
$diaChi = trim((string) ($settings['dia_chi'] ?? ''));
$soDienThoai = trim((string) ($settings['so_dien_thoai'] ?? ''));
$gioMoCua = trim((string) ($settings['gio_mo_cua'] ?? 'Mở cửa 24/7'));
$linkZalo = trim((string) ($settings['link_zalo'] ?? ''));
$googleMapsEmbed = trim((string) ($settings['google_maps_embed'] ?? ''));
$choPhepDkOnline = ($settings['cho_phep_dk_online'] ?? '1') === '1';

// 1. Lấy khu vực kèm cấu hình PC, game nổi bật và số lượng máy trống (KHÔNG lấy pc_token)
$khuVucList = $pdo->query(
    "SELECT kv.id, kv.ten_khu_vuc, kv.mo_ta, kv.cau_hinh_pc, kv.game_noi_bat,
            COUNT(CASE WHEN m.deleted_at IS NULL AND m.trang_thai IN ('trong', 'dang_su_dung') THEN 1 END) AS tong_may_hd,
            COUNT(CASE WHEN m.deleted_at IS NULL AND m.trang_thai = 'trong' THEN 1 END) AS may_trong,
            (SELECT MIN(bg.don_gia)
             FROM bang_gia bg
             WHERE bg.khu_vuc_id = kv.id
               AND bg.deleted_at IS NULL
               AND bg.trang_thai = 'hoat_dong'
               AND bg.loai_gia = 'theo_gio') AS gia_tu
     FROM khu_vuc kv
     LEFT JOIN may m ON m.khu_vuc_id = kv.id
     WHERE kv.deleted_at IS NULL AND kv.trang_thai = 'hoat_dong'
     GROUP BY kv.id, kv.ten_khu_vuc, kv.mo_ta, kv.cau_hinh_pc, kv.game_noi_bat
     ORDER BY kv.id ASC"
)->fetchAll();

$tongMayTrong = 0;
$tongMayHoatDong = 0;
foreach ($khuVucList as $kv) {
    $tongMayTrong += (int) $kv['may_trong'];
    $tongMayHoatDong += (int) $kv['tong_may_hd'];
}

// 2. Lấy bảng giá đang hoạt động theo khu vực
$bangGiaRows = $pdo->query(
    "SELECT bg.khu_vuc_id, bg.ten_bang_gia, bg.loai_gia, bg.doi_tuong,
            bg.khung_gio_tu, bg.khung_gio_den, bg.don_gia, bg.thoi_luong_goi_phut,
            kv.ten_khu_vuc
     FROM bang_gia bg
     INNER JOIN khu_vuc kv ON kv.id = bg.khu_vuc_id
     WHERE bg.deleted_at IS NULL
       AND bg.trang_thai = 'hoat_dong'
       AND kv.deleted_at IS NULL
       AND kv.trang_thai = 'hoat_dong'
     ORDER BY kv.id ASC, bg.loai_gia ASC, bg.uu_tien DESC, bg.id ASC"
)->fetchAll();

$bangGiaByKhuVuc = [];
foreach ($bangGiaRows as $row) {
    $kvId = (int) $row['khu_vuc_id'];
    if (!isset($bangGiaByKhuVuc[$kvId])) {
        $bangGiaByKhuVuc[$kvId] = [
            'ten_khu_vuc' => (string) $row['ten_khu_vuc'],
            'items'       => [],
        ];
    }
    $bangGiaByKhuVuc[$kvId]['items'][] = $row;
}

// 3. Khuyến mãi đang hiệu lực
$khuyenMaiList = $pdo->query(
    "SELECT ten_khuyen_mai, nap_toi_thieu, loai_tang, gia_tri_tang, tang_toi_da, ngay_bat_dau, ngay_ket_thuc
     FROM khuyen_mai
     WHERE deleted_at IS NULL
       AND trang_thai = 'hoat_dong'
       AND NOW() BETWEEN ngay_bat_dau AND ngay_ket_thuc
     ORDER BY nap_toi_thieu ASC, id DESC"
)->fetchAll();

// 4. Menu sản phẩm đang bán (KHÔNG lộ gia_von hay tồn kho)
$sanPhamList = $pdo->query(
    "SELECT id, ten_san_pham, danh_muc, gia_ban, hinh_anh,
            (CASE WHEN ton_kho > 0 THEN 1 ELSE 0 END) AS con_hang
     FROM san_pham
     WHERE deleted_at IS NULL AND trang_thai = 'dang_ban'
     ORDER BY danh_muc ASC, id ASC"
)->fetchAll();

$danhMucMap = [
    'do_an'     => 'Đồ ăn',
    'nuoc_uong' => 'Nước uống',
    'the_game'  => 'Thẻ game',
    'khac'      => 'Khác',
];

$telHref = $soDienThoai !== '' ? ('tel:' . preg_replace('/[^0-9+]/', '', $soDienThoai)) : '';
$hasValidMap = $googleMapsEmbed !== '' && stripos($googleMapsEmbed, 'https://') === 0;

// Chọn khu vực cao nhất và các chỉ số thật cho Hero (không hardcode thông số)
$heroZone = null;
$minGiaAll = null;
foreach ($khuVucList as $kvItem) {
    if ($kvItem['gia_tu'] !== null) {
        $giaNum = (float) $kvItem['gia_tu'];
        if ($minGiaAll === null || $giaNum < $minGiaAll) {
            $minGiaAll = $giaNum;
        }
    }
    if ($heroZone === null || (float) ($kvItem['gia_tu'] ?? 0) >= (float) ($heroZone['gia_tu'] ?? 0)) {
        $heroZone = $kvItem;
    }
}
$soKhuVuc = count($khuVucList);
$heroSpecs = [];
if ($heroZone !== null && !empty($heroZone['cau_hinh_pc'])) {
    $heroSpecs = array_values(array_filter(array_map('trim', explode('|', (string) $heroZone['cau_hinh_pc']))));
}
$heroGames = ($heroZone !== null && !empty($heroZone['game_noi_bat'])) ? trim((string) $heroZone['game_noi_bat']) : '';
?>
<?php
$heroBgRel = '';
$heroFolder = is_dir(ROOT_PATH . '/img') ? 'img' : 'assets/img';
foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
    $candidate = $heroFolder . '/hero-cyber.' . $ext;
    if (is_file(ROOT_PATH . '/' . $candidate)) {
        $heroBgRel = $candidate;
        break;
    }
}
$heroBgStyle = $heroBgRel !== ''
    ? "url('" . e(url($heroBgRel)) . "') center center / cover no-repeat"
    : "radial-gradient(circle at 75% 35%, color-mix(in srgb, var(--purple) 22%, transparent), transparent 50%), radial-gradient(circle at 20% 20%, color-mix(in srgb, var(--cyan) 16%, transparent), transparent 45%)";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tenQuan) ?> - Hệ Thống Phòng Máy Cao Cấp</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* Hallmark · checked · built: the project · redesign: restyle */
        :root {
            --bg-main: #0a0f1e;
            --bg-card: #0d1526;
            --bg-sub: #1a2438;
            --bg-nav: rgba(10, 15, 30, 0.9);
            --bg-hero-left: rgba(8, 12, 26, 0.95);
            --bg-hero-mid: rgba(8, 12, 26, 0.62);
            --bg-hero-right: rgba(8, 12, 26, 0.88);
            --bg-glass: rgba(15, 25, 45, 0.72);
            --bg-trust: rgba(13, 21, 38, 0.88);
            --text-main: #e6edf7;
            --text-sub: #cdd9ec;
            --text-muted: #9aa8bf;
            --ink-dark: #04121a;
            --ink-light: #f4f7fc;
            --cyan: #00e5ff;
            --purple: #a855f7;
            --purple-btn: #7e22ce;
            --green: #22c55e;
            --green-hover: #16a34a;
            --green-soft: #86efac;
            --yellow: #f59e0b;
            --red: #ef4444;
            --red-soft: #fca5a5;
            --price: #ffb84d;
            --border-subtle: rgba(255, 255, 255, 0.12);
            --border-strong: rgba(255, 255, 255, 0.22);
            --font-body: 'Be Vietnam Pro', system-ui, -apple-system, sans-serif;
            --font-display: 'Space Grotesk', 'Be Vietnam Pro', sans-serif;
            --radius-card: 16px;
            --radius-pill: 999px;
            --radius-btn: 8px;
        }

        html,
        body {
            overflow-x: clip;
        }

        body {
            background-color: var(--bg-main);
            color: var(--text-main);
            font-family: var(--font-body);
            scroll-behavior: smooth;
        }

        h1, h2, h3 {
            text-wrap: balance;
        }

        .text-secondary,
        .text-muted {
            color: var(--text-muted) !important;
        }

        .text-cyber-green {
            color: var(--green);
        }

        /* Navbar */
        .cyber-nav {
            background: var(--bg-nav);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--border-subtle);
        }
        .brand-wordmark {
            font-family: var(--font-display);
            letter-spacing: 0.02em;
            white-space: nowrap;
        }
        .brand-mark {
            background: var(--cyan);
            color: var(--ink-dark);
        }
        .cyber-nav .nav-link {
            color: var(--text-sub);
            font-weight: 400;
            white-space: nowrap;
            transition: color 0.2s ease;
        }
        .cyber-nav .nav-link:hover {
            color: var(--cyan);
        }
        .status-pill {
            background: color-mix(in srgb, var(--green) 15%, transparent);
            border: 1px solid color-mix(in srgb, var(--green) 42%, transparent);
            color: var(--green-soft);
            padding: 0.45rem 1rem;
            min-height: 44px;
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 600;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
        }

        /* 1. Hero Section */
        .hero-section {
            position: relative;
            overflow: clip;
            min-height: clamp(600px, 80dvh, 780px);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background:
                linear-gradient(90deg, var(--bg-hero-left) 0%, var(--bg-hero-mid) 60%, var(--bg-hero-right) 100%),
                <?= $heroBgStyle ?>;
            border-bottom: 1px solid var(--border-subtle);
        }
        .hero-section > .container,
        .hero-section > .trust-bar {
            position: relative;
            z-index: 2;
        }
        .hero-bg-3d {
            position: absolute;
            inset: 0;
            overflow: clip;
            pointer-events: none;
            z-index: 1;
        }
        .hero-spotlight {
            position: absolute;
            inset: 0;
            background:
                radial-gradient(520px circle at 22% 38%, color-mix(in srgb, var(--cyan) 11%, transparent), transparent 70%),
                radial-gradient(620px circle at 76% 42%, color-mix(in srgb, var(--purple) 13%, transparent), transparent 72%);
        }
        .hero-grid-floor {
            position: absolute;
            left: -30%;
            right: -30%;
            bottom: -18%;
            height: 76%;
            background-image:
                linear-gradient(to right, color-mix(in srgb, var(--cyan) 22%, transparent) 1px, transparent 1px),
                linear-gradient(to bottom, color-mix(in srgb, var(--purple) 18%, transparent) 1px, transparent 1px);
            background-size: 64px 64px;
            transform-origin: center top;
            transform: perspective(560px) rotateX(68deg);
            -webkit-mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, 0.78) 40%, rgba(0, 0, 0, 0.92) 78%, transparent 100%);
            mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, 0.78) 40%, rgba(0, 0, 0, 0.92) 78%, transparent 100%);
            animation: heroGridDrift 22s linear infinite;
            opacity: 0.7;
        }
        @keyframes heroGridDrift {
            from { background-position: 0 0; }
            to { background-position: 0 64px; }
        }
        .hero-headline {
            font-family: var(--font-display);
            font-weight: 700;
            line-height: 1.05;
            letter-spacing: -0.02em;
            font-size: clamp(2.6rem, 5.8vw, 5rem);
            color: var(--text-main);
            overflow-wrap: break-word;
            min-width: 0;
        }
        .hero-subtitle {
            color: var(--text-sub);
            max-width: 560px;
            line-height: 1.65;
            font-size: 1.06rem;
        }
        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .btn-cyber-cyan {
            background: var(--cyan);
            color: var(--ink-dark);
            border: none;
            border-radius: var(--radius-btn);
            font-weight: 700;
            padding: 10px 22px;
            min-height: 44px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }
        .btn-cyber-cyan:hover {
            color: var(--ink-dark);
            opacity: 0.92;
            transform: translateY(-2px);
        }
        .btn-cyber-outline {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border-strong);
            color: var(--text-main);
            border-radius: var(--radius-btn);
            font-weight: 600;
            padding: 10px 22px;
            min-height: 44px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: border-color 0.2s ease, background-color 0.2s ease;
        }
        .btn-cyber-outline:hover {
            border-color: var(--cyan);
            color: var(--cyan);
            background: color-mix(in srgb, var(--cyan) 10%, transparent);
        }
        .btn-zalo-sm {
            background-color: var(--purple-btn);
            color: var(--ink-light);
            border: none;
            border-radius: var(--radius-btn);
            font-weight: 600;
            padding: 10px 20px;
            min-height: 44px;
            font-size: 0.95rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }
        .btn-zalo-sm:hover {
            color: var(--ink-light);
            opacity: 0.92;
            transform: translateY(-2px);
        }
        .hero-spec-card {
            background: var(--bg-glass);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.45);
        }
        .hero-card-title {
            font-family: var(--font-display);
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--text-main);
        }
        .status-ready-cyan {
            color: var(--cyan);
            font-size: 0.85rem;
            font-weight: 600;
            white-space: nowrap;
        }
        .spec-row {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 0;
            border-bottom: 1px solid var(--border-subtle);
            font-size: 0.95rem;
        }
        .spec-row:last-child {
            border-bottom: none;
        }
        .spec-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: color-mix(in srgb, var(--cyan) 14%, transparent);
            color: var(--cyan);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .trust-bar {
            background: var(--bg-trust);
            backdrop-filter: blur(12px);
            border-top: 1px solid var(--border-subtle);
        }

        /* Surface & Cards chung */
        .section-pad {
            padding-block: clamp(3.5rem, 6vw, 4.5rem);
        }
        .section-pad-lg {
            padding-block: clamp(4rem, 7vw, 5.25rem);
        }
        .section-title {
            font-family: var(--font-display);
            font-size: clamp(1.85rem, 3vw, 2.5rem);
            font-weight: 700;
            line-height: 1.15;
            text-wrap: balance;
            color: var(--text-main);
        }
        .section-surface {
            background-color: var(--bg-sub);
            border-top: 1px solid var(--border-subtle);
            border-bottom: 1px solid var(--border-subtle);
        }
        #khu-vuc,
        #thuc-don {
            overflow-x: clip;
        }
        .cyber-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            transition: transform 0.25s ease, border-color 0.25s ease;
        }

        /* 3D Tilt & Layered Parallax (chỉ kích hoạt trên thiết bị có chuột) */
        @media (hover: hover) and (pointer: fine) {
            .tilt-3d {
                position: relative;
                transform: perspective(1000px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)) translateZ(0);
                transform-style: preserve-3d;
                will-change: transform;
                transition: transform 0.4s cubic-bezier(0.22, 1, 0.36, 1), border-color 0.25s ease;
            }
            .tilt-3d.is-tilting {
                transition: transform 0.08s linear, border-color 0.25s ease;
            }
            .tilt-3d::before,
            .tilt-3d::after {
                content: "";
                position: absolute;
                inset: 0;
                border-radius: inherit;
                pointer-events: none;
                opacity: 0;
                transition: opacity 0.28s ease;
            }
            .tilt-3d::after {
                background: radial-gradient(340px circle at var(--mx, 50%) var(--my, 50%), color-mix(in srgb, var(--cyan) 14%, transparent), color-mix(in srgb, var(--purple) 6%, transparent) 38%, transparent 66%);
                z-index: 3;
            }
            .tilt-3d::before {
                padding: 1px;
                background: radial-gradient(280px circle at var(--mx, 50%) var(--my, 50%), color-mix(in srgb, var(--cyan) 60%, transparent), color-mix(in srgb, var(--purple) 25%, transparent) 42%, transparent 68%);
                -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
                -webkit-mask-composite: xor;
                mask-composite: exclude;
                z-index: 4;
            }
            .tilt-3d:hover::before,
            .tilt-3d:hover::after {
                opacity: 1;
            }
            .hero-spec-card.tilt-3d .tilt-layer-sm {
                transform: translateZ(14px);
            }
            .hero-spec-card.tilt-3d .tilt-layer-md {
                transform: translateZ(26px);
            }
            .zone-card.tilt-3d .zone-img-wrap,
            .zone-card.tilt-3d h3,
            .menu-card.tilt-3d .product-img-wrap,
            .menu-card.tilt-3d h3 {
                transform: translateZ(12px);
            }
            .zone-card.tilt-3d .zone-status-pill,
            .zone-card.tilt-3d .zone-price,
            .menu-card.tilt-3d .menu-price,
            .menu-card.tilt-3d .stock-badge,
            .menu-card.tilt-3d .stock-cat-badge {
                transform: translateZ(24px);
            }
        }

        /* 2. Khu vực máy */
        .zone-card:hover {
            border-color: color-mix(in srgb, var(--cyan) 45%, transparent);
        }
        .zone-img-wrap {
            aspect-ratio: 4 / 3;
            overflow: hidden;
            background: var(--bg-main);
            border-top-left-radius: calc(var(--radius-card) - 1px);
            border-top-right-radius: calc(var(--radius-card) - 1px);
        }
        .zone-spec-divider {
            border-top: 1px solid var(--border-subtle);
            padding-top: 0.75rem;
        }
        .zone-card .badge,
        .pricing-card .badge {
            font-size: 0.75rem;
        }
        .zone-status-pill {
            --c: var(--green-soft);
            --c-bg: var(--green);
            background: color-mix(in srgb, var(--c-bg) 16%, transparent);
            color: var(--c);
            border: 1px solid color-mix(in srgb, var(--c-bg) 42%, transparent);
            border-radius: var(--radius-pill);
            padding: 0.3rem 0.75rem;
            font-size: 0.8rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .zone-status-pill.status-ok { --c: var(--green-soft); --c-bg: var(--green); }
        .zone-status-pill.status-low { --c: var(--price); --c-bg: var(--yellow); }
        .zone-status-pill.status-empty { --c: var(--red-soft); --c-bg: var(--red); }
        .zone-price {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--price);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        /* 3. Bảng giá */
        .pricing-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 24px;
            align-items: stretch;
        }
        .pricing-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            position: relative;
        }
        .pricing-card.hot {
            border: 1px solid var(--cyan);
        }
        .hot-badge {
            position: absolute;
            top: -13px;
            left: 24px;
            background: var(--cyan);
            color: var(--ink-dark);
            font-size: 0.78rem;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: var(--radius-pill);
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
        }
        .table-cyber {
            --bs-table-bg: transparent;
            --bs-table-color: var(--text-main);
            --bs-table-border-color: var(--border-subtle);
            --bs-table-hover-bg: rgba(255, 255, 255, 0.03);
            min-width: 560px;
        }
        .table-cyber th {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text-muted);
            padding: 10px 14px;
            white-space: nowrap;
        }
        .table-cyber td {
            font-size: 0.92rem;
            padding: 12px 14px;
            color: var(--text-sub);
        }
        .table-cyber td:nth-child(2),
        .table-cyber td:nth-child(3),
        .table-cyber td:nth-child(4) {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }
        .pricing-amount {
            font-size: 0.96rem;
            font-weight: 700;
            color: var(--price);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        tr.night-row {
            background: color-mix(in srgb, var(--price) 8%, transparent);
        }
        tr.night-row td:first-child {
            border-left: 3px solid var(--price);
        }

        /* 4. Ưu đãi nạp tiền (Card 2 cột cân đối) */
        .promo-banner {
            display: grid;
            grid-template-columns: minmax(200px, 280px) minmax(0, 1fr);
            gap: 28px;
            align-items: center;
            background: var(--bg-card);
            border: 1px solid color-mix(in srgb, var(--price) 35%, transparent);
            border-radius: var(--radius-card);
            padding: 32px;
        }
        .promo-value-col {
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 6px;
            padding-right: 24px;
            border-right: 1px solid var(--border-subtle);
        }
        .promo-value-num {
            font-family: var(--font-display);
            font-size: clamp(2.25rem, 4vw, 3.25rem);
            font-weight: 700;
            line-height: 1.05;
            color: var(--price);
            font-variant-numeric: tabular-nums;
        }
        .promo-detail-col {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }
        .promo-meta-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 16px 28px;
            margin-top: 14px;
        }
        .promo-meta-item {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .promo-meta-label {
            font-size: 0.78rem;
            color: var(--text-muted);
        }
        .promo-meta-value {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text-main);
            font-variant-numeric: tabular-nums;
        }
        @media (max-width: 767.98px) {
            .promo-banner {
                grid-template-columns: 1fr;
                gap: 20px;
                padding: 24px;
            }
            .promo-value-col {
                padding-right: 0;
                padding-bottom: 16px;
                border-right: none;
                border-bottom: 1px solid var(--border-subtle);
            }
        }

        /* 5. Menu đồ ăn */
        .menu-filter-bar {
            display: flex;
            flex-wrap: nowrap;
            gap: 8px;
            overflow-x: auto;
            max-width: 100%;
            padding-bottom: 2px;
            -webkit-overflow-scrolling: touch;
        }
        .menu-filter-bar .btn {
            white-space: nowrap;
            flex-shrink: 0;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            padding-inline: 14px;
        }
        .menu-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            transition: transform 0.25s ease, border-color 0.25s ease;
        }
        .menu-card:hover {
            border-color: color-mix(in srgb, var(--cyan) 40%, transparent);
        }
        .product-img-wrap {
            height: 155px;
            background: var(--bg-main);
            overflow: hidden;
            border-top-left-radius: calc(var(--radius-card) - 1px);
            border-top-right-radius: calc(var(--radius-card) - 1px);
        }
        .item-body {
            padding: 14px;
        }
        .menu-cat-tag {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-sub);
            border-radius: var(--radius-pill);
            padding: 3px 10px;
            font-size: 0.78rem;
            font-weight: 400;
            white-space: nowrap;
            display: inline-block;
        }
        .stock-badge {
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
            border-radius: var(--radius-pill);
            padding: 3px 8px;
        }
        .stock-cat-badge {
            font-size: 0.75rem;
            font-weight: 400;
            white-space: nowrap;
            border-radius: var(--radius-pill);
            padding: 3px 8px;
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-sub);
        }
        .stock-in {
            background: color-mix(in srgb, var(--green) 16%, transparent);
            color: var(--green-soft);
            border: 1px solid color-mix(in srgb, var(--green) 42%, transparent);
        }
        .stock-out {
            background: color-mix(in srgb, var(--red) 16%, transparent);
            color: var(--red-soft);
            border: 1px solid color-mix(in srgb, var(--red) 42%, transparent);
        }
        .menu-price {
            font-size: 1rem;
            font-weight: 700;
            color: var(--price);
            font-variant-numeric: tabular-nums;
        }

        /* 6. Reviews */
        .review-cta-btn {
            min-height: 44px;
            white-space: nowrap;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
        }
        .reply-box {
            background: color-mix(in srgb, var(--cyan) 7%, transparent);
            border-left: 2px solid var(--cyan);
            border-radius: 0 10px 10px 0;
            padding: 12px;
        }
        .reply-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid color-mix(in srgb, var(--cyan) 45%, transparent);
            flex-shrink: 0;
        }

        /* 7. Footer nút gọn 2 kiểu */
        .map-frame-wrap {
            background: var(--bg-card);
        }
        .btn-call-green {
            background-color: var(--green);
            color: var(--ink-dark);
            border: none;
            border-radius: var(--radius-btn);
            font-weight: 700;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
        }
        .btn-call-green:hover {
            background-color: var(--green-hover);
            color: var(--ink-dark);
        }
        .btn-footer-ghost {
            background: transparent;
            border: 1px solid var(--border-strong);
            color: var(--text-sub);
            border-radius: var(--radius-btn);
            font-weight: 400;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
        }
        .btn-footer-ghost:hover {
            border-color: var(--cyan);
            color: var(--cyan);
            background: color-mix(in srgb, var(--cyan) 8%, transparent);
        }

        /* Responsive */
        @media (max-width: 575.98px) {
            .hero-actions {
                flex-direction: column;
                align-items: stretch;
            }
            .hero-actions > a {
                width: 100%;
                text-align: center;
            }
            .table-cyber {
                min-width: 0;
            }
            .table-cyber thead {
                display: none;
            }
            .table-cyber tbody tr {
                display: grid;
                grid-template-columns: 1fr auto;
                grid-template-areas:
                    "name price"
                    "meta time";
                gap: 6px 12px;
                padding: 12px 0;
                border-bottom: 1px solid var(--border-subtle);
            }
            .table-cyber tbody tr:last-child {
                border-bottom: none;
            }
            .table-cyber tbody tr.night-row {
                padding-left: 10px;
                border-left: 3px solid var(--price);
            }
            .table-cyber tbody tr.night-row td:first-child {
                border-left: none;
            }
            .table-cyber td {
                padding: 0;
                border: none;
            }
            .table-cyber td:nth-child(1) { grid-area: name; }
            .table-cyber td:nth-child(2) { grid-area: meta; }
            .table-cyber td:nth-child(3) { grid-area: time; text-align: right; font-size: 0.85rem; }
            .table-cyber td:nth-child(4) { grid-area: price; text-align: right; }
        }
        /* Cursor, Focus-Visible, Resilient Text & Reduced Motion */
        a, button, [role="button"], .btn {
            cursor: pointer;
        }

        a:focus-visible,
        button:focus-visible,
        input:focus-visible,
        select:focus-visible,
        textarea:focus-visible {
            outline: 2px solid var(--cyan);
            outline-offset: 2px;
        }

        .cyber-card, .pricing-card, .menu-card, .promo-banner {
            min-width: 0;
            overflow-wrap: break-word;
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
            .hero-grid-floor {
                animation: none !important;
            }
            .tilt-3d,
            .tilt-3d * {
                transform: none !important;
            }
            .tilt-3d::before,
            .tilt-3d::after {
                display: none !important;
            }
        }
    </style>
</head>
<body id="top">

<!-- Navbar -->
<nav class="navbar navbar-expand-xl navbar-dark cyber-nav sticky-top py-2">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2 brand-wordmark" href="<?= e(url('index.php')) ?>">
            <span class="d-inline-flex align-items-center justify-content-center rounded-2 p-2 brand-mark">
                <i class="bi bi-controller fs-5" aria-hidden="true"></i>
            </span>
            <span><?= e($tenQuan) ?></span>
        </a>

        <button class="navbar-toggler border-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-label="Mở menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav mx-auto mb-2 mb-xl-0 gap-xl-2">
                <li class="nav-item"><a class="nav-link" href="#top">Trang chủ</a></li>
                <li class="nav-item"><a class="nav-link" href="#khu-vuc">Dịch vụ</a></li>
                <li class="nav-item"><a class="nav-link" href="#bang-gia">Bảng giá</a></li>
                <li class="nav-item"><a class="nav-link" href="#khuyen-mai">Khuyến mãi</a></li>
                <li class="nav-item"><a class="nav-link" href="#lien-he">Liên hệ</a></li>
            </ul>

            <div class="d-flex align-items-center flex-wrap gap-2">
                <a href="#khu-vuc" class="status-pill text-decoration-none">
                    <span><strong id="heroMayTrong"><?= $tongMayTrong ?></strong> máy đang trống</span>
                </a>

                <div class="dropdown">
                    <button class="btn btn-cyber-outline btn-sm px-3 py-2 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>Đăng nhập
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark border-secondary shadow">
                        <li>
                            <a class="dropdown-item" href="<?= e(url('hoi_vien/login.php')) ?>">
                                <i class="bi bi-person-badge text-info me-2"></i>Cổng Hội viên
                            </a>
                        </li>
                        <?php if ($choPhepDkOnline): ?>
                            <li>
                                <a class="dropdown-item" href="<?= e(url('hoi_vien/register.php')) ?>">
                                    <i class="bi bi-person-plus text-success me-2"></i>Đăng ký Hội viên mới
                                </a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li>
                            <a class="dropdown-item" href="<?= e(url('login.php')) ?>">
                                <i class="bi bi-shield-lock text-warning me-2"></i>Quản lý / Thu ngân
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>

<!-- Hero Full-screen (min-height 90vh) -->
<header class="hero-section">
    <div class="hero-bg-3d" aria-hidden="true">
        <div class="hero-spotlight"></div>
        <div class="hero-grid-floor"></div>
    </div>
    <div class="container flex-grow-1 d-flex align-items-center py-5">
        <div class="row align-items-center g-5 w-100 mx-0">
            <!-- Cột trái -->
            <div class="col-12 col-lg-7 px-0 pe-lg-4">
                <h1 class="hero-headline mb-4">
                    CHIẾN GAME<br>ĐỈNH CAO
                </h1>

                <p class="hero-subtitle mb-4">
                    Không gian phòng máy sạch sẽ, màn hình tần số quét cao và gọi món phục vụ tận chỗ ngay tại máy.
                </p>

                <div class="d-flex flex-column flex-sm-row flex-wrap gap-3">
                    <a href="#khu-vuc" class="btn btn-cyber-cyan">
                        <i class="bi bi-pc-display me-2" aria-hidden="true"></i>Xem máy trống
                    </a>
                    <a href="#bang-gia" class="btn btn-cyber-outline">
                        <i class="bi bi-tags me-2" aria-hidden="true"></i>Bảng giá
                    </a>
                    <a href="<?= e($linkZalo !== '' ? $linkZalo : '#lien-he') ?>"
                       <?= $linkZalo !== '' ? 'target="_blank" rel="noopener"' : '' ?>
                       class="btn btn-zalo-sm">
                        <i class="bi bi-chat-dots-fill me-1" aria-hidden="true"></i>Nhắn Zalo
                    </a>
                </div>
            </div>

            <!-- Cột phải: Thông tin khu vực cao nhất lấy trực tiếp từ DB -->
            <div class="col-lg-5 d-none d-lg-block px-0">
                <div class="hero-spec-card tilt-3d p-4 p-xl-5">
                    <?php if ($heroZone !== null): ?>
                        <?php
                        $hzTrong = (int) $heroZone['may_trong'];
                        $hzTong = (int) $heroZone['tong_may_hd'];
                        $specIcons = ['bi-cpu-fill', 'bi-gpu-card', 'bi-memory', 'bi-display', 'bi-headset'];
                        ?>
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-3 tilt-layer-md">
                            <h2 class="hero-card-title mb-0"><?= e($heroZone['ten_khu_vuc']) ?></h2>
                            <span class="status-ready-cyan" id="heroZoneStatus" data-hero-zone-id="<?= (int) $heroZone['id'] ?>">
                                <?= $hzTrong > 0 ? ('Trống ' . $hzTrong . '/' . $hzTong . ' máy') : 'Hết máy trống' ?>
                            </span>
                        </div>

                        <?php if ($heroSpecs !== [] || $heroGames !== ''): ?>
                            <div class="mb-4 tilt-layer-sm">
                                <?php foreach ($heroSpecs as $idx => $specText): ?>
                                    <div class="spec-row">
                                        <span class="spec-icon"><i class="bi <?= e($specIcons[$idx] ?? 'bi-check2-circle') ?>" aria-hidden="true"></i></span>
                                        <div class="fw-semibold text-white"><?= e($specText) ?></div>
                                    </div>
                                <?php endforeach; ?>
                                <?php if ($heroGames !== ''): ?>
                                    <div class="spec-row">
                                        <span class="spec-icon"><i class="bi bi-controller" aria-hidden="true"></i></span>
                                        <div class="fw-semibold text-white"><?= e($heroGames) ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php elseif (!empty($heroZone['mo_ta'])): ?>
                            <p class="text-secondary mb-4 tilt-layer-sm"><?= e($heroZone['mo_ta']) ?></p>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between align-items-center gap-3 pt-3 border-top border-white border-opacity-10 tilt-layer-md">
                            <?php if ($heroZone['gia_tu'] !== null): ?>
                                <div>
                                    <div class="small text-secondary">Giá trải nghiệm</div>
                                    <div class="fs-4 fw-bold" style="color: var(--cyan); font-variant-numeric: tabular-nums;">Chỉ từ <?= e(formatVND($heroZone['gia_tu'])) ?>/giờ</div>
                                </div>
                            <?php endif; ?>
                            <a href="<?= e($linkZalo !== '' ? $linkZalo : '#lien-he') ?>"
                               <?= $linkZalo !== '' ? 'target="_blank" rel="noopener"' : '' ?>
                               class="btn btn-cyber-cyan px-4">
                                Đặt ngay
                            </a>
                        </div>
                    <?php else: ?>
                        <h2 class="hero-card-title mb-2">Trạng thái phòng máy</h2>
                        <p class="text-secondary mb-3">Đang có <strong class="text-white"><?= $tongMayTrong ?></strong> / <?= $tongMayHoatDong ?> máy trống.</p>
                        <a href="#khu-vuc" class="btn btn-cyber-cyan px-4">Xem khu vực</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Trust bar 4 cột lấy từ dữ liệu thật -->
    <div class="trust-bar py-3">
        <div class="container">
            <div class="row g-3 text-center text-md-start">
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-pc-display fs-4" style="color: var(--cyan);" aria-hidden="true"></i>
                        <span class="fw-semibold small"><span id="heroTongMay"><?= $tongMayHoatDong ?></span> máy hoạt động</span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-grid-fill fs-4" style="color: var(--purple);" aria-hidden="true"></i>
                        <span class="fw-semibold small"><?= $soKhuVuc ?> khu vực phòng máy</span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-clock-fill fs-4" style="color: var(--cyan);" aria-hidden="true"></i>
                        <span class="fw-semibold small"><?= e($gioMoCua) ?></span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-tags-fill fs-4" style="color: var(--green);" aria-hidden="true"></i>
                        <span class="fw-semibold small"><?= $minGiaAll !== null ? ('Giá từ ' . e(formatVND($minGiaAll)) . '/giờ') : 'Bảng giá niêm yết' ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- Section 1: Khu vực, Cấu hình PC & Game -->
<section id="khu-vuc" class="section-pad">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title mb-2">Khu vực, Cấu hình PC &amp; Game cài sẵn</h2>
            <p class="text-secondary mb-0">Thông số phần cứng từng khu vực giúp bạn chọn đúng dàn máy phù hợp tựa game yêu thích</p>
        </div>

        <div class="row g-4">
            <?php
                $findZoneImage = static function (int $kvId): string {
                    $imgFolder = is_dir(ROOT_PATH . '/img') ? 'img' : 'assets/img';
                    $candidates = ['kv-' . $kvId, 'kv-default'];
                    foreach ($candidates as $base) {
                        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                            $rel = $imgFolder . '/' . $base . '.' . $ext;
                            if (is_file(ROOT_PATH . '/' . $rel)) {
                                return $rel;
                            }
                        }
                    }
                    return '';
                };
                ?>
                <?php foreach ($khuVucList as $kv): ?>
                    <?php
                    $kvId = (int) $kv['id'];
                    $trong = (int) $kv['may_trong'];
                    $tong = (int) $kv['tong_may_hd'];
                    $statusClass = $trong > 0 ? ($trong <= 2 ? 'status-low' : 'status-ok') : 'status-empty';
                    $kvImg = $findZoneImage($kvId);
                    ?>
                      <div class="col-12 col-md-6 col-lg-4" data-card-kv="<?= $kvId ?>">
                        <div class="cyber-card zone-card tilt-3d h-100 d-flex flex-column">
                            <?php if ($kvImg !== ''): ?>
                                <div class="zone-img-wrap">
                                    <img src="<?= e(url($kvImg)) ?>"
                                         alt="<?= e($kv['ten_khu_vuc']) ?>"
                                         class="w-100 h-100 object-fit-cover">
                                </div>
                            <?php endif; ?>

                            <div class="p-4 d-flex flex-column flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <h3 class="h5 fw-bold text-white mb-0"><?= e($kv['ten_khu_vuc']) ?></h3>
                                    <span class="zone-status-pill kv-card-badge <?= e($statusClass) ?>">
                                        <?= $trong > 0 ? ('Trống ' . $trong . ' máy') : 'Hết máy trống' ?>
                                    </span>
                                </div>

                                <p class="text-secondary small mb-3">
                                    <?= e($kv['mo_ta'] ?: 'Không gian thoải mái, mạng cáp quang tốc độ cao.') ?>
                                </p>

                                <?php if (!empty($kv['cau_hinh_pc'])): ?>
                                    <div class="zone-spec-divider small mb-3">
                                        <div class="text-info fw-semibold mb-1"><i class="bi bi-cpu me-1" aria-hidden="true"></i>Cấu hình máy</div>
                                        <div class="text-light"><?= e($kv['cau_hinh_pc']) ?></div>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($kv['game_noi_bat'])): ?>
                                    <div class="small mb-3 flex-grow-1">
                                        <div class="text-cyber-green fw-semibold mb-1"><i class="bi bi-controller me-1" aria-hidden="true"></i>Game sẵn sàng</div>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach (explode(',', (string) $kv['game_noi_bat']) as $g): ?>
                                                <?php $g = trim($g); if ($g === '') continue; ?>
                                                <span class="badge bg-dark border border-secondary text-light"><?= e($g) ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="flex-grow-1"></div>
                                <?php endif; ?>

                                 <div class="pt-3 border-top border-white border-opacity-10 d-flex justify-content-between align-items-center">
                                    <span class="small text-secondary">Tổng máy: <strong class="text-white kv-card-total"><?= $tong ?></strong></span>
                                    <?php if ($kv['gia_tu'] !== null): ?>
                                        <span class="zone-price">Chỉ từ <?= e(formatVND($kv['gia_tu'])) ?>/h</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Section 2: Bảng giá -->
<section id="bang-gia" class="section-pad-lg section-surface">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title mb-2">Bảng giá giờ chơi &amp; Gói Combo</h2>
            <p class="text-secondary mb-0">
                <?= $choPhepDkOnline
                    ? 'Đăng ký hội viên online hoặc tại quầy để hưởng giá ưu đãi hơn khách vãng lai'
                    : 'Đăng ký hội viên trực tiếp tại quầy thu ngân để hưởng giá ưu đãi hơn khách vãng lai' ?>
            </p>
        </div>

       <?php if ($bangGiaByKhuVuc === []): ?>
            <div class="text-center text-secondary">Đang cập nhật bảng giá.</div>
        <?php else: ?>
            <div class="pricing-grid">
                <?php foreach ($bangGiaByKhuVuc as $kvBlock): ?>
                    <?php $isHotZone = mb_stripos($kvBlock['ten_khu_vuc'], 'máy lạnh') !== false; ?>
                    <div class="pricing-card p-3 p-md-4 h-100 <?= $isHotZone ? 'hot' : '' ?>">
                        <?php if ($isHotZone): ?>
                            <span class="hot-badge"><i class="bi bi-star-fill me-1" aria-hidden="true"></i>Phổ biến nhất</span>
                        <?php endif; ?>
                        <h3 class="h5 fw-bold mb-3" style="color: var(--cyan);">
                            <i class="bi bi-pc-display-horizontal me-2"></i><?= e($kvBlock['ten_khu_vuc']) ?>
                        </h3>
                        <div class="table-responsive">
                            <table class="table table-cyber table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Quy tắc / Gói</th>
                                        <th>Đối tượng</th>
                                        <th>Khung giờ</th>
                                        <th class="text-end">Đơn giá</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kvBlock['items'] as $bg): ?>
                                        <?php
                                        $isOvernight = $bg['khung_gio_tu'] > $bg['khung_gio_den']
                                            || mb_stripos((string) $bg['ten_bang_gia'], 'đêm') !== false;
                                        $doiTuongBadge = match ($bg['doi_tuong']) {
                                            'hoi_vien' => '<span class="menu-cat-tag">Hội viên</span>',
                                            'vang_lai' => '<span class="menu-cat-tag">Vãng lai</span>',
                                            default    => '<span class="menu-cat-tag">Tất cả</span>',
                                        };
                                        ?>
                                        <tr class="<?= $isOvernight ? 'night-row' : '' ?>">
                                            <td>
                                                <div class="fw-semibold text-white"><?= e($bg['ten_bang_gia']) ?></div>
                                                <?php if ($bg['loai_gia'] === 'goi_combo'): ?>
                                                    <span class="badge rounded-pill" style="background: rgba(255, 184, 77, 0.16); color: var(--price);">
                                                        Combo <?= (int) $bg['thoi_luong_goi_phut'] ?> phút
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= $doiTuongBadge ?></td>
                                            <td class="font-monospace">
                                                <?= e(substr((string) $bg['khung_gio_tu'], 0, 5)) ?> - <?= e(substr((string) $bg['khung_gio_den'], 0, 5)) ?>
                                            </td>
                                            <td class="text-end pricing-amount">
                                                <?= e(formatVND($bg['don_gia'])) ?><?= $bg['loai_gia'] === 'theo_gio' ? '/h' : '' ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Section 3: Khuyến mãi -->
<section id="khuyen-mai" class="section-pad">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title mb-2">Ưu đãi nạp tiền hội viên</h2>
            <p class="text-secondary mb-0">Áp dụng khi nạp tại quầy hoặc chuyển khoản qua Cổng Hội viên</p>
        </div>

        <?php if ($khuyenMaiList === []): ?>
            <div class="cyber-card p-4 text-center text-secondary">
                Hiện chưa có chương trình khuyến mãi nào đang diễn ra.
            </div>
        <?php else: ?>
            <div class="d-flex flex-column gap-4">
                <?php foreach ($khuyenMaiList as $km): ?>
                    <?php
                    $isPercent = $km['loai_tang'] === 'phan_tram';
                    $giftLabel = $isPercent ? 'Tặng thêm' : 'Tặng ngay';
                    $giftValue = $isPercent
                        ? (rtrim(rtrim(number_format((float) $km['gia_tri_tang'], 2, '.', ''), '0'), '.') . '%')
                        : formatVND($km['gia_tri_tang']);
                    ?>
                    <div class="promo-banner">
                        <div class="promo-value-col">
                            <span class="promo-meta-label"><?= e($giftLabel) ?></span>
                            <div class="promo-value-num"><?= e($giftValue) ?></div>
                        </div>
                        <div class="promo-detail-col">
                            <div>
                                <div class="fw-bold text-white fs-4 mb-1"><?= e($km['ten_khuyen_mai']) ?></div>
                                <div class="promo-meta-grid">
                                    <div class="promo-meta-item">
                                        <span class="promo-meta-label">Nạp tối thiểu</span>
                                        <span class="promo-meta-value"><?= e(formatVND($km['nap_toi_thieu'])) ?></span>
                                    </div>
                                    <?php if ($km['tang_toi_da'] !== null): ?>
                                        <div class="promo-meta-item">
                                            <span class="promo-meta-label">Tặng tối đa</span>
                                            <span class="promo-meta-value"><?= e(formatVND($km['tang_toi_da'])) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="promo-meta-item">
                                        <span class="promo-meta-label">Áp dụng đến</span>
                                        <span class="promo-meta-value"><?= e(formatDateTime($km['ngay_ket_thuc'], 'd/m/Y H:i')) ?></span>
                                    </div>
                                </div>
                            </div>
                            <a href="<?= e(url('hoi_vien/nap_tien_qr.php')) ?>" class="btn btn-cyber-cyan px-4 flex-shrink-0">
                                Nạp ngay
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Section 4: Thực đơn F&B -->
<section id="thuc-don" class="section-pad section-surface">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-5 gap-3">
            <div>
                <h2 class="section-title mb-2">Thực đơn Đồ ăn &amp; Thức uống</h2>
                <p class="text-secondary mb-0">Đặt món trực tiếp trên máy trạm và theo dõi trạng thái giao món theo thời gian thực</p>
            </div>
            <div class="menu-filter-bar" role="group" aria-label="Lọc danh mục">
                <button type="button" class="btn btn-primary btn-sm filter-menu-btn active" data-cat="all">Tất cả</button>
                <?php foreach ($danhMucMap as $catKey => $catLabel): ?>
                    <button type="button" class="btn btn-outline-light btn-sm filter-menu-btn" data-cat="<?= e($catKey) ?>"><?= e($catLabel) ?></button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="row g-3 g-md-4" id="menuGrid">
            <?php if ($sanPhamList === []): ?>
                <div class="col-12 text-center text-secondary py-4">Thực đơn đang được cập nhật.</div>
            <?php else: ?>
                <?php foreach ($sanPhamList as $sp): ?>
                    <?php $conHang = (int) $sp['con_hang'] === 1; ?>
                    <div class="col-6 col-md-4 col-lg-3 menu-item" data-cat="<?= e($sp['danh_muc']) ?>">
                        <div class="cyber-card menu-card tilt-3d h-100 d-flex flex-column">
                            <div class="product-img-wrap d-flex align-items-center justify-content-center">
                                <?php if (!empty($sp['hinh_anh'])): ?>
                                    <img src="<?= e(url((string) $sp['hinh_anh'])) ?>"
                                         alt="<?= e($sp['ten_san_pham']) ?>"
                                         class="w-100 h-100 object-fit-cover">
                                <?php else: ?>
                                    <i class="bi bi-cup-hot text-secondary fs-1"></i>
                                <?php endif; ?>
                            </div>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                                    <span class="stock-cat-badge">
                                        <?= e($danhMucMap[$sp['danh_muc']] ?? $sp['danh_muc']) ?>
                                    </span>
                                    <span class="stock-badge <?= $conHang ? 'stock-in' : 'stock-out' ?>">
                                        <?= $conHang ? 'Còn hàng' : 'Tạm hết' ?>
                                    </span>
                                </div>
                                <h3 class="h6 fw-semibold text-white mb-2 flex-grow-1"><?= e($sp['ten_san_pham']) ?></h3>
                                <div class="menu-price"><?= e(formatVND($sp['gia_ban'])) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php
$findImgFile = static function (string $baseName): string {
    if ($baseName === '') {
        return '';
    }
    $imgFolder = is_dir(ROOT_PATH . '/img') ? 'img' : 'assets/img';
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        $rel = $imgFolder . '/' . $baseName . '.' . $ext;
        if (is_file(ROOT_PATH . '/' . $rel)) {
            return $rel;
        }
    }
    return '';
};

$reviews = $pdo->query(
    "SELECT dg.ten_hien_thi, dg.nhan_danh_hieu, dg.avatar_mau, dg.so_sao, dg.noi_dung,
            dg.phan_hoi_admin, dg.thoi_gian_phan_hoi, hv.avatar AS hv_avatar
     FROM danh_gia dg
     LEFT JOIN hoi_vien hv ON hv.id = dg.hoi_vien_id
     WHERE dg.trang_thai = 'hien'
     ORDER BY dg.id DESC
     LIMIT 6"
)->fetchAll();
?>
<!-- Section 5: Đánh giá từ khách hàng -->
<section id="danh-gia" class="section-pad-lg">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-5 gap-3">
            <div>
                <h2 class="section-title mb-2">Game thủ nói gì về <?= e($tenQuan) ?>?</h2>
                <p class="text-secondary mb-0">Đánh giá thực tế từ hội viên và phản hồi trực tiếp từ chủ quán</p>
            </div>
            <a href="<?= e(url('hoi_vien/dashboard.php#viet-danh-gia')) ?>" class="btn btn-outline-warning btn-sm px-3 review-cta-btn">
                <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Viết đánh giá của bạn
            </a>
        </div>

        <?php if ($reviews === []): ?>
            <div class="cyber-card p-4 text-center text-secondary">Chưa có đánh giá nào.</div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($reviews as $rv): ?>
                   <?php
                    $avatarPath = !empty($rv['hv_avatar'])
                        ? (string) $rv['hv_avatar']
                        : $findImgFile((string) ($rv['avatar_mau'] ?? ''));
                    ?>
                    <div class="col-12 col-md-6">
                        <div class="cyber-card p-4 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?php if ($avatarPath !== ''): ?>
                                    <img src="<?= e(url($avatarPath)) ?>"
                                         alt="<?= e($rv['ten_hien_thi']) ?>"
                                         class="rounded-circle object-fit-cover border border-info border-opacity-50 flex-shrink-0"
                                         style="width: 56px; height: 56px;">
                                <?php else: ?>
                                    <div class="rounded-circle bg-primary bg-opacity-25 text-info fw-bold d-flex align-items-center justify-content-center border border-info border-opacity-50 flex-shrink-0"
                                         style="width: 56px; height: 56px;">
                                        <?= e(mb_substr((string) $rv['ten_hien_thi'], 0, 1)) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="fw-bold text-white text-truncate"><?= e($rv['ten_hien_thi']) ?></div>
                                    <?php if (!empty($rv['nhan_danh_hieu'])): ?>
                                        <div class="small text-info text-truncate"><?= e($rv['nhan_danh_hieu']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="text-warning small mb-2">
                                <?php for ($s = 0; $s < (int) $rv['so_sao']; $s++): ?>
                                    <i class="bi bi-star-fill"></i>
                                <?php endfor; ?>
                            </div>

                            <p class="text-secondary small mb-0 flex-grow-1" style="line-height: 1.6;">
                                &ldquo;<?= e($rv['noi_dung']) ?>&rdquo;
                            </p>

                            <?php if (!empty($rv['phan_hoi_admin'])): ?>
                                <?php $ownerAvt = $findImgFile('owner-avatar') ?: $findImgFile('hero-cyber'); ?>
                                <div class="reply-box mt-3 small">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <?php if ($ownerAvt !== ''): ?>
                                            <img src="<?= e(url($ownerAvt)) ?>" alt="<?= e($tenQuan) ?>" class="reply-avatar">
                                        <?php endif; ?>
                                        <span class="fw-semibold" style="color: var(--cyan);">
                                            Phản hồi từ <?= e($tenQuan) ?>:
                                        </span>
                                    </div>
                                    <div style="color: var(--text-sub);"><?= e($rv['phan_hoi_admin']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Footer / Địa chỉ & Bản đồ -->
<footer id="lien-he" class="py-5">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <h2 class="h4 fw-bold text-white mb-3">
                    <i class="bi bi-controller text-primary me-2"></i><?= e($tenQuan) ?>
                </h2>
                <?php if ($diaChi !== ''): ?>
                    <p class="text-secondary mb-2"><i class="bi bi-geo-alt text-info me-2"></i>Địa chỉ: <span class="text-light"><?= e($diaChi) ?></span></p>
                <?php endif; ?>
                <p class="text-secondary mb-2"><i class="bi bi-clock text-info me-2"></i>Giờ mở cửa: <span class="text-light"><?= e($gioMoCua) ?></span></p>
                <?php if ($soDienThoai !== ''): ?>
                    <p class="text-secondary mb-3"><i class="bi bi-telephone text-info me-2"></i>Hotline: <a href="<?= e($telHref) ?>" class="text-info fw-semibold text-decoration-none"><?= e($soDienThoai) ?></a></p>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php if ($telHref !== ''): ?>
                        <a href="<?= e($telHref) ?>" class="btn btn-call-green btn-sm px-3 py-2">
                            <i class="bi bi-telephone-fill me-1"></i>Gọi ngay
                        </a>
                    <?php endif; ?>
                    <?php if ($linkZalo !== ''): ?>
                        <a href="<?= e($linkZalo) ?>" target="_blank" rel="noopener" class="btn btn-footer-ghost btn-sm px-3 py-2">
                            <i class="bi bi-chat-dots-fill me-1"></i>Chat Zalo
                        </a>
                    <?php endif; ?>
                    <a href="<?= e(url('hoi_vien/login.php')) ?>" class="btn btn-footer-ghost btn-sm px-3 py-2">
                        <i class="bi bi-person-circle me-1"></i>Đăng nhập Hội viên
                    </a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-footer-ghost btn-sm px-3 py-2">
                        <i class="bi bi-shield-lock me-1"></i>Cổng Quản trị
                    </a>
                </div>
                <div class="small text-secondary mt-3">&copy; 2026 <?= e($tenQuan) ?> <span class="mx-1">|</span> <?= e($diaChi) ?></div>
                
            </div>

            <div class="col-lg-6">
                <?php if ($hasValidMap): ?>
                    <div class="ratio ratio-16x9 rounded-3 overflow-hidden border border-secondary border-opacity-25 map-frame-wrap">
                        <iframe src="<?= e($googleMapsEmbed) ?>" title="Bản đồ chỉ đường <?= e($tenQuan) ?>" style="border:0;" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                <?php else: ?>
                    <div class="cyber-card p-4 text-center text-secondary small">
                        <i class="bi bi-map fs-2 text-info d-block mb-2" aria-hidden="true"></i>
                        Chủ quán có thể gắn link Google Maps trong mục <strong>Admin / Cài đặt hệ thống</strong> để hiển thị bản đồ chỉ đường tại đây.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.filter-menu-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.querySelectorAll('.filter-menu-btn').forEach(function (b) {
            b.classList.remove('btn-primary', 'active');
            b.classList.add('btn-outline-light');
        });
        this.classList.remove('btn-outline-light');
        this.classList.add('btn-primary', 'active');

        const cat = this.dataset.cat;
        document.querySelectorAll('.menu-item').forEach(function (card) {
            card.classList.toggle('d-none', cat !== 'all' && card.dataset.cat !== cat);
        });
    });
});

// Tự động làm mới số máy trống mỗi 15 giây qua api/may_trong.php
(function () {
    const apiUrl = <?= json_encode(url('api/may_trong.php'), JSON_UNESCAPED_SLASHES) ?>;

    function refreshEmptyPcs() {
        fetch(apiUrl, { headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (json) {
                if (!json || !json.ok || !Array.isArray(json.data)) return;

                let sumTrong = 0;
                let sumTong = 0;

                json.data.forEach(function (kv) {
                    const id = String(kv.id);
                    const trong = Number(kv.may_trong || 0);
                    const tong = Number(kv.tong_may_hd || 0);
                    sumTrong += trong;
                    sumTong += tong;

                    const statusCls = trong > 0 ? (trong <= 2 ? 'status-low' : 'status-ok') : 'status-empty';
                    const card = document.querySelector('[data-card-kv="' + id + '"]');
                    if (card) {
                        const badge = card.querySelector('.kv-card-badge');
                        const totalEl = card.querySelector('.kv-card-total');
                        if (badge) {
                            badge.textContent = trong > 0 ? ('Trống ' + trong + ' máy') : 'Hết máy trống';
                            badge.className = 'zone-status-pill kv-card-badge ' + statusCls;
                        }
                        if (totalEl) totalEl.textContent = String(tong);
                    }

                    const heroZoneStatus = document.getElementById('heroZoneStatus');
                    if (heroZoneStatus && heroZoneStatus.dataset.heroZoneId === id) {
                        heroZoneStatus.textContent = trong > 0 ? ('Trống ' + trong + '/' + tong + ' máy') : 'Hết máy trống';
                    }
                });

                const heroTrongEl = document.getElementById('heroMayTrong');
                const heroTongEl = document.getElementById('heroTongMay');
                if (heroTrongEl) heroTrongEl.textContent = String(sumTrong);
                if (heroTongEl) heroTongEl.textContent = String(sumTong);
            })
            .catch(function () {});
    }

    setInterval(refreshEmptyPcs, 15000);
})();

// Hiệu ứng 3D tilt mượt theo chuột (chỉ bật khi có chuột và không bật reduced motion)
(function () {
    const canTilt = window.matchMedia('(hover: hover) and (pointer: fine)').matches
        && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!canTilt) return;

    const maxDeg = 7;
    document.querySelectorAll('.tilt-3d').forEach(function (card) {
        let rafId = 0;

        card.addEventListener('pointermove', function (e) {
            const rect = card.getBoundingClientRect();
            const px = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            const py = Math.max(0, Math.min(1, (e.clientY - rect.top) / rect.height));
            const ry = (px - 0.5) * (maxDeg * 2);
            const rx = (0.5 - py) * (maxDeg * 2);

            if (rafId) cancelAnimationFrame(rafId);
            rafId = requestAnimationFrame(function () {
                card.classList.add('is-tilting');
                card.style.setProperty('--mx', (px * 100).toFixed(2) + '%');
                card.style.setProperty('--my', (py * 100).toFixed(2) + '%');
                card.style.setProperty('--rx', rx.toFixed(2) + 'deg');
                card.style.setProperty('--ry', ry.toFixed(2) + 'deg');
            });
        });

        card.addEventListener('pointerleave', function () {
            if (rafId) cancelAnimationFrame(rafId);
            card.classList.remove('is-tilting');
            card.style.setProperty('--rx', '0deg');
            card.style.setProperty('--ry', '0deg');
        });
    });
})();
</script>
</body>
</html>