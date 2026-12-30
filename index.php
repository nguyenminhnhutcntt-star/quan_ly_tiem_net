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
    : "radial-gradient(circle at 75% 35%, rgba(226, 185, 111, 0.12), transparent 55%), #0B0F17";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tenQuan) ?> - Hệ Thống Phòng Máy Cao Cấp</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* Luxury Cyber Lounge — synced with DESIGN.md */
        :root {
            --bg-main: #0B0F17;
            --bg-card: #121824;
            --bg-sub: #182132;
            --bg-nav: rgba(11, 15, 23, 0.88);
            --bg-hero-left: rgba(11, 15, 23, 0.94);
            --bg-hero-mid: rgba(11, 15, 23, 0.68);
            --bg-hero-right: rgba(11, 15, 23, 0.86);
            --bg-glass: rgba(18, 24, 36, 0.82);
            --bg-trust: rgba(11, 15, 23, 0.9);
            --text-main: #F1F5F9;
            --text-sub: #CBD5E1;
            --text-muted: #94A3B8;
            --ink-dark: #0B0F17;
            --accent: #E2B96F;
            --accent-hover: #F0CD8A;
            --accent-soft: rgba(226, 185, 111, 0.12);
            --accent-border: rgba(226, 185, 111, 0.36);
            --green: #10B981;
            --green-hover: #059669;
            --green-soft: #6EE7B7;
            --yellow: #F59E0B;
            --yellow-soft: #FCD34D;
            --red: #EF4444;
            --red-soft: #FCA5A5;
            --border-subtle: rgba(255, 255, 255, 0.08);
            --border-strong: rgba(255, 255, 255, 0.16);
            --shadow-elevated: 0 24px 60px rgba(0, 0, 0, 0.5);
            --font-body: 'Be Vietnam Pro', system-ui, -apple-system, sans-serif;
            --font-display: 'Barlow Condensed', 'Be Vietnam Pro', sans-serif;
            --radius-card: 16px;
            --radius-pill: 999px;
            --radius-btn: 10px;
        }

        html,
        body {
            overflow-x: clip;
            background-color: var(--bg-main);
            scrollbar-color: #243044 var(--bg-main);
        }

        body {
            color: var(--text-main);
            font-family: var(--font-body);
            scroll-behavior: smooth;
            -webkit-font-smoothing: antialiased;
        }

        ::selection {
            background: rgba(226, 185, 111, 0.28);
            color: var(--text-main);
        }

        h1, h2, h3 {
            text-wrap: balance;
        }

        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }

        .text-secondary,
        .text-muted {
            color: var(--text-muted) !important;
        }

        .text-accent {
            color: var(--accent) !important;
        }

        .text-available {
            color: var(--green-soft) !important;
        }

        /* Navbar */
        .cyber-nav {
            background: var(--bg-nav);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-bottom: 1px solid var(--border-subtle);
        }
        .brand-wordmark {
            font-family: var(--font-display);
            letter-spacing: 0.03em;
            white-space: nowrap;
            color: var(--text-main);
            min-width: 0;
            max-width: calc(100vw - 92px);
        }
        .brand-wordmark > span:last-child {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .brand-mark {
            background: var(--accent-soft);
            border: 1px solid var(--accent-border);
            color: var(--accent);
        }
        .cyber-nav .nav-link {
            color: var(--text-sub);
            font-weight: 500;
            font-size: 0.93rem;
            white-space: nowrap;
            transition: color 0.2s ease;
        }
        .cyber-nav .nav-link:hover {
            color: var(--text-main);
        }
        .status-pill {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.32);
            color: var(--green-soft);
            padding: 0.45rem 1rem;
            min-height: 44px;
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s ease, border-color 0.2s ease;
        }
        .status-pill:hover {
            background: rgba(16, 185, 129, 0.18);
            border-color: rgba(16, 185, 129, 0.5);
            color: var(--green-soft);
        }
        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--green);
            flex-shrink: 0;
        }
        .lounge-dropdown-menu {
            background: var(--bg-card);
            border: 1px solid var(--border-strong);
            box-shadow: var(--shadow-elevated);
            border-radius: 12px;
            padding: 6px;
        }
        .lounge-dropdown-menu .dropdown-item {
            color: var(--text-sub);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.9rem;
        }
        .lounge-dropdown-menu .dropdown-item:hover,
        .lounge-dropdown-menu .dropdown-item:focus {
            background: var(--bg-elevated, var(--bg-sub));
            color: var(--text-main);
        }
        .lounge-dropdown-menu .dropdown-divider {
            border-color: var(--border-subtle);
            margin: 6px 0;
        }

        /* 1. Hero Section */
        .hero-section {
            position: relative;
            overflow: clip;
            min-height: clamp(560px, 76dvh, 720px);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background:
                linear-gradient(95deg, var(--bg-hero-left) 0%, var(--bg-hero-mid) 58%, var(--bg-hero-right) 100%),
                <?= $heroBgStyle ?>;
            border-bottom: 1px solid var(--border-subtle);
        }
        .hero-section > .container,
        .hero-section > .trust-bar {
            position: relative;
            z-index: 2;
        }
        .hero-bg-atmosphere {
            position: absolute;
            inset: 0;
            pointer-events: none;
            z-index: 1;
            background:
                linear-gradient(180deg, rgba(11, 15, 23, 0.32) 0%, rgba(11, 15, 23, 0) 35%, rgba(11, 15, 23, 0.88) 100%),
                radial-gradient(640px circle at 16% 40%, rgba(226, 185, 111, 0.07), transparent 68%);
        }
        .hero-headline {
            font-family: var(--font-display);
            font-weight: 700;
            line-height: 0.98;
            letter-spacing: 0.01em;
            font-size: clamp(3rem, 6.2vw, 5.25rem);
            color: var(--text-main);
            overflow-wrap: break-word;
            min-width: 0;
        }
        .hero-subtitle {
            color: var(--text-sub);
            max-width: 500px;
            line-height: 1.7;
            font-size: 1.04rem;
        }
        .btn-accent {
            background: var(--accent);
            color: var(--ink-dark);
            border: 1px solid var(--accent);
            border-radius: var(--radius-btn);
            font-weight: 600;
            padding: 11px 24px;
            min-height: 44px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s ease, border-color 0.2s ease, transform 0.2s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .btn-accent:hover {
            background: var(--accent-hover);
            border-color: var(--accent-hover);
            color: var(--ink-dark);
            transform: translateY(-1px);
        }
        .btn-accent:active {
            transform: translateY(0) scale(0.985);
        }
        .btn-lounge-outline {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-strong);
            color: var(--text-main);
            border-radius: var(--radius-btn);
            font-weight: 500;
            padding: 11px 22px;
            min-height: 44px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: border-color 0.2s ease, background-color 0.2s ease, color 0.2s ease;
        }
        .btn-lounge-outline:hover {
            border-color: var(--accent-border);
            color: var(--accent);
            background: var(--accent-soft);
        }
        /* Digital Realtime Status Board */
        .hero-board-card {
            background: rgba(11, 15, 23, 0.78);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--shadow-elevated);
        }
        .board-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-subtle);
        }
        .board-title {
            font-family: var(--font-display);
            font-size: 0.95rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--text-sub);
        }
        .board-live-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.76rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--green-soft);
        }
        .board-readout {
            display: flex;
            align-items: baseline;
            gap: 10px;
            padding: 22px 0;
            border-bottom: 1px solid var(--border-subtle);
        }
        .board-digits {
            font-family: var(--font-display);
            font-size: clamp(3rem, 4.4vw, 3.85rem);
            font-weight: 700;
            line-height: 1;
            letter-spacing: -0.03em;
            color: var(--text-main);
            font-variant-numeric: tabular-nums;
        }
        .board-digits-sep {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 500;
            color: var(--text-muted);
            font-variant-numeric: tabular-nums;
        }
        .board-zone-list {
            display: flex;
            flex-direction: column;
            margin: 8px 0 0;
            padding: 0;
            list-style: none;
        }
        .board-zone-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 8px;
            margin-inline: -8px;
            border-radius: 8px;
            border-bottom: 1px solid var(--border-subtle);
            font-size: 0.93rem;
            transition: background-color 0.2s ease;
        }
        .board-zone-row:hover {
            background: rgba(255, 255, 255, 0.03);
        }
        .board-zone-row:last-child {
            border-bottom: none;
            padding-bottom: 4px;
        }
        .board-zone-name {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--text-sub);
            flex: 1;
            min-width: 0;
            transition: color 0.2s ease;
        }
        .board-zone-row:hover .board-zone-name {
            color: var(--text-main);
        }
        .board-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--green);
            flex-shrink: 0;
        }
        .board-dot.status-low { background: var(--yellow); }
        .board-dot.status-empty { background: var(--red); }
        .board-zone-count {
            font-family: var(--font-display);
            font-size: 1.02rem;
            font-weight: 600;
            color: var(--text-main);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .board-zone-count .board-total-num {
            color: var(--text-muted);
            font-weight: 500;
        }
        .board-zone-price {
            font-size: 0.8rem;
            color: var(--text-muted);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .trust-bar {
            background: var(--bg-trust);
            backdrop-filter: blur(12px);
            border-top: 1px solid var(--border-subtle);
        }
        .trust-item-icon {
            color: var(--accent);
        }
        .trust-item-icon.is-available {
            color: var(--green);
        }

        /* Surface & Cards chung */
        .section-pad {
            padding-block: clamp(4.25rem, 7vw, 5.75rem);
        }
        .section-pad-lg {
            padding-block: clamp(4.75rem, 7.5vw, 6.25rem);
        }
        .section-title {
            font-family: var(--font-display);
            font-size: clamp(1.85rem, 3vw, 2.5rem);
            font-weight: 600;
            letter-spacing: -0.02em;
            line-height: 1.16;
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
        .lounge-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.22);
            transition: border-color 0.24s ease, box-shadow 0.28s cubic-bezier(0.22, 1, 0.36, 1), transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .lounge-card:hover {
            border-color: var(--border-strong);
            box-shadow: 0 18px 42px rgba(0, 0, 0, 0.3);
        }

        /* 2. Khu vực máy (Tabs + Showcase 2 cột) */
        .zone-tabs {
            display: inline-flex;
            flex-wrap: nowrap;
            gap: 6px;
            padding: 5px;
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-pill);
            overflow-x: auto;
            max-width: 100%;
            -webkit-overflow-scrolling: touch;
        }
        .zone-tab-btn {
            border: 1px solid transparent;
            background: transparent;
            color: var(--text-sub);
            border-radius: var(--radius-pill);
            padding: 10px 20px;
            min-height: 44px;
            max-width: 240px;
            font-size: 0.9rem;
            font-weight: 500;
            white-space: nowrap;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease, transform 0.16s ease;
        }
        .zone-tab-btn > span:first-child {
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
        }
        .zone-tab-btn:active {
            transform: scale(0.98);
        }
        .zone-tab-btn:hover {
            color: var(--text-main);
            background: rgba(255, 255, 255, 0.04);
        }
        .zone-tab-btn.active {
            background: var(--bg-sub);
            border-color: var(--accent-border);
            color: var(--text-main);
            font-weight: 600;
        }
        .zone-tab-count {
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--green-soft);
            font-variant-numeric: tabular-nums;
        }
        .zone-showcase {
            display: grid;
            grid-template-columns: minmax(0, 1.08fr) minmax(0, 1fr);
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.34);
            transition: border-color 0.24s ease;
        }
        .zone-showcase.no-media {
            grid-template-columns: 1fr;
        }
        .zone-showcase:hover {
            border-color: var(--border-strong);
        }
        .zone-showcase-media {
            position: relative;
            min-height: 360px;
            background: var(--bg-main);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .zone-showcase-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.6s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .zone-showcase:hover .zone-showcase-media img {
            transform: scale(1.025);
        }
        .img-fallback-box {
            width: 100%;
            height: 100%;
            min-height: 200px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--bg-sub);
            color: var(--text-muted);
        }
        .zone-showcase-body {
            padding: clamp(28px, 4vw, 44px);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 24px;
            min-width: 0;
            overflow-wrap: anywhere;
        }
        .zone-spec-list {
            display: flex;
            flex-direction: column;
            border-top: 1px solid var(--border-subtle);
        }
        .zone-spec-item {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 16px;
            padding: 12px 0;
            border-bottom: 1px solid var(--border-subtle);
            font-size: 0.94rem;
            font-variant-numeric: tabular-nums;
            color: var(--text-main);
            min-width: 0;
        }
        .zone-spec-item > span {
            min-width: 0;
            overflow-wrap: anywhere;
        }
        .game-tag {
            background: var(--bg-sub);
            border: 1px solid var(--border-subtle);
            color: var(--text-sub);
            font-size: 0.76rem;
            font-weight: 500;
            padding: 4px 10px;
            border-radius: 6px;
        }
        .game-more-btn {
            background: transparent;
            border: 1px solid var(--accent-border);
            color: var(--accent);
            font-size: 0.76rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 6px;
            transition: background-color 0.2s ease;
        }
        .game-more-btn:hover {
            background: var(--accent-soft);
        }
        .zone-status-pill {
            --c: var(--green-soft);
            --c-bg: var(--green);
            background: color-mix(in srgb, var(--c-bg) 12%, transparent);
            color: var(--c);
            border: 1px solid color-mix(in srgb, var(--c-bg) 32%, transparent);
            border-radius: var(--radius-pill);
            padding: 0.32rem 0.8rem;
            font-size: 0.8rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .zone-status-pill.status-ok { --c: var(--green-soft); --c-bg: var(--green); }
        .zone-status-pill.status-low { --c: var(--yellow-soft); --c-bg: var(--yellow); }
        .zone-status-pill.status-empty { --c: var(--red-soft); --c-bg: var(--red); }
        .zone-price {
            font-family: var(--font-display);
            font-size: 1.45rem;
            font-weight: 700;
            color: var(--accent);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        @media (max-width: 991.98px) {
            .zone-showcase {
                grid-template-columns: 1fr;
            }
            .zone-showcase-media {
                min-height: 240px;
                aspect-ratio: 16 / 10;
            }
        }

        /* 3. Bảng giá */
        .pricing-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 28px;
            align-items: stretch;
        }
        .pricing-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            padding: clamp(24px, 3vw, 36px);
            position: relative;
        }
        .pricing-card.hot {
            border: 1px solid var(--accent-border);
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.32);
        }
        .hot-badge {
            background: var(--accent-soft);
            border: 1px solid var(--accent-border);
            color: var(--accent);
            font-size: 0.74rem;
            font-weight: 600;
            letter-spacing: 0.03em;
            padding: 4px 12px;
            border-radius: var(--radius-pill);
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
        }
        .table-lounge {
            --bs-table-bg: transparent;
            --bs-table-color: var(--text-main);
            --bs-table-border-color: var(--border-subtle);
            --bs-table-hover-bg: rgba(255, 255, 255, 0.025);
            min-width: 560px;
        }
        .table-lounge th {
            font-size: 0.76rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--text-muted);
            padding: 12px 16px;
            white-space: nowrap;
        }
        .table-lounge td {
            font-size: 0.94rem;
            padding: 18px 16px;
            color: var(--text-sub);
        }
        .table-lounge tbody tr:last-child td {
            border-bottom: none;
        }
        .table-lounge td:nth-child(2),
        .table-lounge td:nth-child(3),
        .table-lounge td:nth-child(4) {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }
        .pricing-amount {
            font-family: var(--font-display);
            font-size: 1.04rem;
            font-weight: 600;
            color: var(--text-main);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .pricing-card.hot .pricing-amount {
            color: var(--accent);
        }
        .combo-tag {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border-subtle);
            color: var(--text-sub);
            font-size: 0.73rem;
            font-weight: 500;
            padding: 2px 9px;
            border-radius: var(--radius-pill);
            display: inline-block;
            margin-top: 5px;
        }
        tr.night-row {
            background: rgba(226, 185, 111, 0.05);
        }

        /* 4. Ưu đãi nạp tiền */
        .promo-banner {
            display: grid;
            grid-template-columns: minmax(200px, 270px) minmax(0, 1fr);
            gap: 28px;
            align-items: center;
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-card);
            padding: 32px;
            transition: border-color 0.22s ease;
        }
        .promo-banner:hover {
            border-color: var(--accent-border);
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
            font-size: clamp(2.25rem, 4vw, 3.15rem);
            font-weight: 700;
            line-height: 1.05;
            letter-spacing: -0.02em;
            color: var(--accent);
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

        /* 5. Menu đồ ăn — Bistro / Lounge editorial list */
        .menu-filter-bar {
            display: flex;
            flex-wrap: nowrap;
            gap: 6px;
            overflow-x: auto;
            max-width: 100%;
            padding-bottom: 2px;
            -webkit-overflow-scrolling: touch;
        }
        .filter-menu-btn {
            white-space: nowrap;
            flex-shrink: 0;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            padding-inline: 16px;
            border-radius: var(--radius-pill);
            font-size: 0.86rem;
            font-weight: 500;
            background: transparent;
            border: 1px solid var(--border-subtle);
            color: var(--text-sub);
            transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
        }
        .filter-menu-btn:hover {
            border-color: var(--border-strong);
            color: var(--text-main);
            background: rgba(255, 255, 255, 0.04);
        }
        .filter-menu-btn.active {
            background: var(--accent);
            border-color: var(--accent);
            color: var(--ink-dark);
            font-weight: 600;
        }
        .bistro-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            column-gap: clamp(28px, 4vw, 56px);
            row-gap: 4px;
        }
        .bistro-item {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 16px 10px;
            margin-inline: -10px;
            border-radius: 12px;
            border-bottom: 1px solid var(--border-subtle);
            min-width: 0;
            transition: background-color 0.2s ease, opacity 0.2s ease;
        }
        .bistro-item:hover {
            background: rgba(255, 255, 255, 0.03);
        }
        .bistro-thumb {
            width: 72px;
            height: 72px;
            border-radius: 12px;
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            overflow: hidden;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .bistro-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.45s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .bistro-item:hover .bistro-thumb img {
            transform: scale(1.05);
        }
        .bistro-main {
            flex: 1;
            min-width: 0;
        }
        .bistro-row-top {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        .bistro-name {
            font-size: 1rem;
            font-weight: 600;
            line-height: 1.38;
            color: var(--text-main);
            margin: 0;
            min-width: 0;
            overflow-wrap: anywhere;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .bistro-leader {
            flex: 1;
            min-width: 12px;
            border-bottom: 1px dotted rgba(255, 255, 255, 0.16);
            margin-top: 0.72em;
        }
        .bistro-price {
            font-family: var(--font-display);
            font-size: 1rem;
            font-weight: 600;
            color: var(--accent);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .bistro-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 5px;
            font-size: 0.8rem;
            color: var(--text-muted);
        }
        .bistro-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-weight: 500;
        }
        .bistro-status::before {
            content: "";
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--green);
        }
        .bistro-status.is-in {
            color: var(--green-soft);
        }
        .bistro-status.is-out {
            color: var(--red-soft);
        }
        .bistro-status.is-out::before {
            background: var(--red);
        }
        @media (max-width: 991.98px) {
            .bistro-grid {
                grid-template-columns: 1fr;
            }
        }
        .menu-cat-tag {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border-subtle);
            color: var(--text-sub);
            border-radius: var(--radius-pill);
            padding: 3px 10px;
            font-size: 0.76rem;
            font-weight: 500;
            white-space: nowrap;
            display: inline-block;
        }

        /* 6. Reviews — flat divider, no nested card box */
        .review-cta-btn {
            min-height: 44px;
            white-space: nowrap;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
        }
        .review-avatar-lg {
            width: 44px;
            height: 44px;
            border: none;
            object-fit: cover;
            flex-shrink: 0;
        }
        .review-avatar-fallback {
            width: 44px;
            height: 44px;
            background: var(--accent-soft);
            border: 1px solid var(--accent-border);
            color: var(--accent);
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .review-stars {
            color: var(--accent);
            font-size: 0.8rem;
            letter-spacing: 0.08em;
        }
        .review-quote {
            color: var(--text-sub);
            font-size: 0.94rem;
            line-height: 1.65;
            overflow-wrap: anywhere;
        }
        .reply-row {
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1px solid var(--border-subtle);
            overflow-wrap: anywhere;
        }
        .reply-avatar {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid var(--border-strong);
            flex-shrink: 0;
        }

        /* 7. Footer */
        footer#lien-he {
            border-top: 1px solid var(--border-subtle);
            background: var(--bg-main);
        }
        .map-frame-wrap {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
        }
        .btn-call-green {
            background-color: var(--green);
            color: var(--ink-dark);
            border: 1px solid var(--green);
            border-radius: var(--radius-btn);
            font-weight: 600;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            transition: background-color 0.2s ease, border-color 0.2s ease;
        }
        .btn-call-green:hover {
            background-color: var(--green-hover);
            border-color: var(--green-hover);
            color: var(--ink-dark);
        }
        .btn-footer-ghost {
            background: transparent;
            border: 1px solid var(--border-subtle);
            color: var(--text-sub);
            border-radius: var(--radius-btn);
            font-weight: 500;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;
        }
        .btn-footer-ghost:hover {
            border-color: var(--accent-border);
            color: var(--accent);
            background: var(--accent-soft);
        }

        /* Floating Contact Dock (dark-glass hairline) */
        .floating-contact {
            position: fixed;
            right: max(16px, env(safe-area-inset-right));
            bottom: max(16px, env(safe-area-inset-bottom));
            z-index: 1030;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .floating-contact-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 16px;
            border-radius: var(--radius-pill);
            background: rgba(11, 15, 23, 0.86);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: var(--text-main);
            font-size: 0.86rem;
            font-weight: 600;
            text-decoration: none;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.45);
            transition: border-color 0.2s ease, background-color 0.2s ease, color 0.2s ease, transform 0.2s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .floating-contact-btn:hover {
            border-color: var(--accent-border);
            background: rgba(18, 24, 36, 0.94);
            color: var(--accent);
            transform: translateY(-2px);
        }
        .floating-contact-btn.is-call i {
            color: var(--green-soft);
        }
        .floating-contact-btn.is-zalo i {
            color: var(--accent);
        }
        @media (max-width: 575.98px) {
            .floating-contact {
                flex-direction: row;
                right: max(12px, env(safe-area-inset-right));
                bottom: max(12px, env(safe-area-inset-bottom));
                gap: 6px;
            }
            .floating-contact-btn {
                width: 44px;
                height: 44px;
                padding: 0;
                justify-content: center;
            }
            footer#lien-he {
                padding-bottom: 5.5rem !important;
            }
        }

        /* Responsive */
        @media (max-width: 575.98px) {
            .table-lounge {
                min-width: 0;
            }
            .table-lounge thead {
                display: none;
            }
            .table-lounge tbody tr {
                display: grid;
                grid-template-columns: 1fr auto;
                grid-template-areas:
                    "name price"
                    "meta time";
                gap: 6px 12px;
                padding: 12px 0;
                border-bottom: 1px solid var(--border-subtle);
            }
            .table-lounge tbody tr:last-child {
                border-bottom: none;
            }
            .table-lounge tbody tr.night-row {
                padding: 12px 10px;
                border-radius: 10px;
            }
            .table-lounge td {
                padding: 0;
                border: none;
            }
            .table-lounge td:nth-child(1) { grid-area: name; }
            .table-lounge td:nth-child(2) { grid-area: meta; }
            .table-lounge td:nth-child(3) { grid-area: time; text-align: right; font-size: 0.85rem; }
            .table-lounge td:nth-child(4) { grid-area: price; text-align: right; }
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
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .lounge-card, .pricing-card, .menu-card, .promo-banner {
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
                    <span class="status-dot" aria-hidden="true"></span>
                    <span><strong id="heroMayTrong"><?= $tongMayTrong ?></strong> máy đang trống</span>
                </a>

                <div class="dropdown">
                    <button class="btn btn-lounge-outline btn-sm px-3 py-2 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>Đăng nhập
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end lounge-dropdown-menu">
                        <li>
                            <a class="dropdown-item" href="<?= e(url('hoi_vien/login.php')) ?>">
                                <i class="bi bi-person-badge text-accent me-2"></i>Cổng Hội viên
                            </a>
                        </li>
                        <?php if ($choPhepDkOnline): ?>
                            <li>
                                <a class="dropdown-item" href="<?= e(url('hoi_vien/register.php')) ?>">
                                    <i class="bi bi-person-plus text-available me-2"></i>Đăng ký Hội viên mới
                                </a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?= e(url('login.php')) ?>">
                                <i class="bi bi-shield-lock text-secondary me-2"></i>Quản lý / Thu ngân
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>

<!-- Hero Full-screen -->
<header class="hero-section">
    <div class="hero-bg-atmosphere" aria-hidden="true"></div>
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
                    <a href="#khu-vuc" class="btn btn-accent">
                        <i class="bi bi-pc-display me-2" aria-hidden="true"></i>Xem máy trống
                    </a>
                    <a href="#bang-gia" class="btn btn-lounge-outline">
                        <i class="bi bi-tags me-2" aria-hidden="true"></i>Bảng giá
                    </a>
                    <a href="<?= e($linkZalo !== '' ? $linkZalo : '#lien-he') ?>"
                       <?= $linkZalo !== '' ? 'target="_blank" rel="noopener"' : '' ?>
                       class="btn btn-lounge-outline">
                        <i class="bi bi-chat-dots me-2" aria-hidden="true"></i>Nhắn Zalo
                    </a>
                </div>
            </div>

            <!-- Cột phải: Bảng trạng thái máy trống realtime gọn kiểu đồng hồ điện tử -->
            <div class="col-lg-5 px-0">
                <div class="hero-board-card">
                    <div class="board-header">
                        <span class="board-title">Bảng trạng thái máy</span>
                        <span class="board-live-tag"><span class="status-dot" aria-hidden="true"></span>Trực tiếp</span>
                    </div>

                    <div class="board-readout">
                        <span class="board-digits" id="heroBoardFree"><?= $tongMayTrong ?></span>
                        <span class="board-digits-sep">/ <span id="heroBoardTotal"><?= $tongMayHoatDong ?></span> máy trống</span>
                    </div>

                    <?php if ($khuVucList !== []): ?>
                        <ul class="board-zone-list">
                            <?php foreach ($khuVucList as $kvBoard): ?>
                                <?php
                                $bId = (int) $kvBoard['id'];
                                $bTrong = (int) $kvBoard['may_trong'];
                                $bTong = (int) $kvBoard['tong_may_hd'];
                                $bStatusCls = $bTrong > 0 ? ($bTrong <= 2 ? 'status-low' : 'status-ok') : 'status-empty';
                                ?>
                                <li class="board-zone-row" data-board-kv="<?= $bId ?>">
                                    <div class="board-zone-name">
                                        <span class="board-dot <?= e($bStatusCls) ?>" aria-hidden="true"></span>
                                        <span class="text-truncate fw-medium"><?= e($kvBoard['ten_khu_vuc']) ?></span>
                                    </div>
                                    <div class="d-flex align-items-baseline gap-3 flex-shrink-0">
                                        <?php if ($kvBoard['gia_tu'] !== null): ?>
                                            <span class="board-zone-price d-none d-sm-inline"><?= e(formatVND($kvBoard['gia_tu'])) ?>/h</span>
                                        <?php endif; ?>
                                        <span class="board-zone-count"<?= ($heroZone !== null && (int) $heroZone['id'] === $bId) ? ' id="heroZoneStatus" data-hero-zone-id="' . $bId . '"' : '' ?>>
                                            <span class="board-free-num"><?= $bTrong ?></span><span class="board-total-num">/<?= $bTong ?></span>
                                        </span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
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
                        <i class="bi bi-pc-display fs-5 trust-item-icon" aria-hidden="true"></i>
                        <span class="fw-medium small tabular-nums"><span id="heroTongMay"><?= $tongMayHoatDong ?></span> máy hoạt động</span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-grid fs-5 trust-item-icon" aria-hidden="true"></i>
                        <span class="fw-medium small tabular-nums"><?= $soKhuVuc ?> khu vực phòng máy</span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-clock fs-5 trust-item-icon" aria-hidden="true"></i>
                        <span class="fw-medium small"><?= e($gioMoCua) ?></span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-tags fs-5 trust-item-icon is-available" aria-hidden="true"></i>
                        <span class="fw-medium small tabular-nums"><?= $minGiaAll !== null ? ('Giá từ ' . e(formatVND($minGiaAll)) . '/giờ') : 'Bảng giá niêm yết' ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- Section 1: Khu vực, Cấu hình PC & Game (chia theo Tab) -->
<section id="khu-vuc" class="section-pad">
    <div class="container">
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
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-4 mb-5">
            <div>
                <h2 class="section-title mb-2">Khu vực &amp; Cấu hình PC</h2>
                <p class="text-secondary mb-0">Chọn từng khu vực để xem không gian phòng máy, phần cứng và game cài sẵn</p>
            </div>

            <?php if ($khuVucList !== []): ?>
                <div class="zone-tabs" role="tablist" aria-label="Chọn khu vực phòng máy">
                    <?php foreach ($khuVucList as $idx => $kvTab): ?>
                        <?php $tabId = (int) $kvTab['id']; ?>
                        <button type="button"
                                class="zone-tab-btn <?= $idx === 0 ? 'active' : '' ?>"
                                id="zone-tab-<?= $tabId ?>"
                                data-zone-tab="<?= $tabId ?>"
                                role="tab"
                                aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>"
                                aria-controls="zone-panel-<?= $tabId ?>">
                            <span><?= e($kvTab['ten_khu_vuc']) ?></span>
                            <span class="zone-tab-count" data-tab-count-kv="<?= $tabId ?>"><?= (int) $kvTab['may_trong'] ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php foreach ($khuVucList as $idx => $kv): ?>
            <?php
            $kvId = (int) $kv['id'];
            $trong = (int) $kv['may_trong'];
            $tong = (int) $kv['tong_may_hd'];
            $statusClass = $trong > 0 ? ($trong <= 2 ? 'status-low' : 'status-ok') : 'status-empty';
            $kvImg = $findZoneImage($kvId);
            $kvSpecs = !empty($kv['cau_hinh_pc'])
                ? array_values(array_filter(array_map('trim', explode('|', (string) $kv['cau_hinh_pc']))))
                : [];
            ?>
            <div class="zone-panel <?= $idx === 0 ? '' : 'd-none' ?>"
                 id="zone-panel-<?= $kvId ?>"
                 data-card-kv="<?= $kvId ?>"
                 role="tabpanel"
                 aria-labelledby="zone-tab-<?= $kvId ?>">
                <div class="zone-showcase<?= $kvImg === '' ? ' no-media' : '' ?>">
                    <?php if ($kvImg !== ''): ?>
                        <div class="zone-showcase-media">
                            <img src="<?= e(url($kvImg)) ?>" alt="<?= e($kv['ten_khu_vuc']) ?>" loading="lazy" decoding="async" data-fallback-icon="bi-pc-display">
                        </div>
                    <?php endif; ?>

                    <div class="zone-showcase-body">
                        <div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                                <h3 class="h3 fw-semibold mb-0" style="font-family: var(--font-display); color: var(--text-main);">
                                    <?= e($kv['ten_khu_vuc']) ?>
                                </h3>
                                <span class="zone-status-pill kv-card-badge <?= e($statusClass) ?>">
                                    <?= $trong > 0 ? ('Trống ' . $trong . ' máy') : 'Hết máy trống' ?>
                                </span>
                            </div>

                            <p class="text-secondary mb-4" style="line-height: 1.65;">
                                <?= e($kv['mo_ta'] ?: 'Không gian thoải mái, mạng cáp quang tốc độ cao.') ?>
                            </p>

                            <?php if ($kvSpecs !== []): ?>
                                <div class="zone-spec-list mb-4">
                                    <?php foreach ($kvSpecs as $specPart): ?>
                                        <div class="zone-spec-item">
                                            <span><?= e($specPart) ?></span>
                                            <i class="bi bi-check2 text-accent" aria-hidden="true"></i>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($kv['game_noi_bat'])): ?>
                                <?php
                                $allGames = array_values(array_filter(array_map('trim', explode(',', (string) $kv['game_noi_bat']))));
                                $maxVisibleGames = 4;
                                $hiddenGameCount = max(0, count($allGames) - $maxVisibleGames);
                                ?>
                                <div>
                                    <div class="small text-secondary fw-medium mb-2">Game sẵn sàng</div>
                                    <div class="d-flex flex-wrap gap-2 game-tag-list">
                                        <?php foreach ($allGames as $gIdx => $g): ?>
                                            <span class="game-tag<?= $gIdx >= $maxVisibleGames ? ' game-tag-extra d-none' : '' ?>"><?= e($g) ?></span>
                                        <?php endforeach; ?>
                                        <?php if ($hiddenGameCount > 0): ?>
                                            <button type="button" class="game-more-btn" data-expand-games>+<?= $hiddenGameCount ?> xem thêm</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-4" style="border-top: 1px solid var(--border-subtle);">
                            <div class="d-flex flex-column">
                                <span class="small text-secondary tabular-nums">Tổng quy mô: <strong class="kv-card-total" style="color: var(--text-main);"><?= $tong ?></strong> máy</span>
                                <?php if ($kv['gia_tu'] !== null): ?>
                                    <span class="zone-price mt-1">Chỉ từ <?= e(formatVND($kv['gia_tu'])) ?>/h</span>
                                <?php endif; ?>
                            </div>
                            <a href="<?= e($linkZalo !== '' ? $linkZalo : '#lien-he') ?>"
                               <?= $linkZalo !== '' ? 'target="_blank" rel="noopener"' : '' ?>
                               class="btn btn-accent px-4">
                                Giữ chỗ khu này
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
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
            <?php $highlightedOne = false; ?>
            <div class="pricing-grid">
                <?php foreach ($bangGiaByKhuVuc as $kvBlock): ?>
                    <?php
                    $isHotZone = !$highlightedOne && (
                        mb_stripos($kvBlock['ten_khu_vuc'], 'máy lạnh') !== false
                        || mb_stripos($kvBlock['ten_khu_vuc'], 'vip') !== false
                    );
                    if ($isHotZone) {
                        $highlightedOne = true;
                    }
                    ?>
                    <div class="pricing-card h-100 <?= $isHotZone ? 'hot' : '' ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                            <h3 class="h5 fw-semibold mb-0" style="font-family: var(--font-display); color: <?= $isHotZone ? 'var(--accent)' : 'var(--text-main)' ?>;">
                                <?= e($kvBlock['ten_khu_vuc']) ?>
                            </h3>
                            <?php if ($isHotZone): ?>
                                <span class="hot-badge">Gói chủ lực</span>
                            <?php endif; ?>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-lounge table-hover align-middle mb-0">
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
                                                <div class="fw-medium" style="color: var(--text-main);"><?= e($bg['ten_bang_gia']) ?></div>
                                                <?php if ($bg['loai_gia'] === 'goi_combo'): ?>
                                                    <span class="combo-tag tabular-nums">
                                                        Combo <?= (int) $bg['thoi_luong_goi_phut'] ?> phút
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= $doiTuongBadge ?></td>
                                            <td class="tabular-nums">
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
            <div class="lounge-card p-4 text-center text-secondary">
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
                                <div class="fw-semibold fs-4 mb-1" style="color: var(--text-main);"><?= e($km['ten_khuyen_mai']) ?></div>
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
                            <a href="<?= e(url('hoi_vien/nap_tien_qr.php')) ?>" class="btn btn-accent px-4 flex-shrink-0">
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
            <?php if (count($danhMucMap) > 1): ?>
                <div class="menu-filter-bar" role="group" aria-label="Lọc danh mục">
                    <button type="button" class="filter-menu-btn active" data-cat="all">Tất cả</button>
                    <?php foreach ($danhMucMap as $catKey => $catLabel): ?>
                        <button type="button" class="filter-menu-btn" data-cat="<?= e($catKey) ?>"><?= e($catLabel) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="bistro-grid" id="menuGrid">
            <?php if ($sanPhamList === []): ?>
                <div class="text-center text-secondary py-4" style="grid-column: 1 / -1;">Thực đơn đang được cập nhật.</div>
            <?php else: ?>
                <?php foreach ($sanPhamList as $sp): ?>
                    <?php $conHang = (int) $sp['con_hang'] === 1; ?>
                    <article class="bistro-item menu-item" data-cat="<?= e($sp['danh_muc']) ?>">
                        <div class="bistro-thumb">
                            <?php if (!empty($sp['hinh_anh'])): ?>
                                <img src="<?= e(url((string) $sp['hinh_anh'])) ?>" alt="<?= e($sp['ten_san_pham']) ?>" loading="lazy" decoding="async" data-fallback-icon="bi-cup-hot">
                            <?php else: ?>
                                <i class="bi bi-cup-hot text-secondary fs-4" aria-hidden="true"></i>
                            <?php endif; ?>
                        </div>
                        <div class="bistro-main">
                            <div class="bistro-row-top">
                                <h3 class="bistro-name"><?= e($sp['ten_san_pham']) ?></h3>
                                <span class="bistro-leader d-none d-sm-block" aria-hidden="true"></span>
                                <span class="bistro-price"><?= e(formatVND($sp['gia_ban'])) ?></span>
                            </div>
                            <div class="bistro-meta">
                                <span><?= e($danhMucMap[$sp['danh_muc']] ?? $sp['danh_muc']) ?></span>
                                <span aria-hidden="true">&middot;</span>
                                <span class="bistro-status <?= $conHang ? 'is-in' : 'is-out' ?>">
                                    <?= $conHang ? 'Sẵn sàng' : 'Tạm hết' ?>
                                </span>
                            </div>
                        </div>
                    </article>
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
            <a href="<?= e(url('hoi_vien/dashboard.php#viet-danh-gia')) ?>" class="btn btn-lounge-outline btn-sm px-3 review-cta-btn">
                <i class="bi bi-pencil-square me-2" aria-hidden="true"></i>Viết đánh giá của bạn
            </a>
        </div>

        <?php if ($reviews === []): ?>
            <div class="lounge-card p-4 text-center text-secondary">Chưa có đánh giá nào.</div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($reviews as $rv): ?>
                   <?php
                    $avatarPath = !empty($rv['hv_avatar'])
                        ? (string) $rv['hv_avatar']
                        : $findImgFile((string) ($rv['avatar_mau'] ?? ''));
                    ?>
                    <div class="col-12 col-md-6">
                        <div class="lounge-card p-4 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?php if ($avatarPath !== ''): ?>
                                    <img src="<?= e(url($avatarPath)) ?>"
                                         alt="<?= e($rv['ten_hien_thi']) ?>"
                                         loading="lazy" decoding="async"
                                         data-fallback-initial="<?= e(mb_substr((string) $rv['ten_hien_thi'], 0, 1)) ?>"
                                         class="rounded-circle review-avatar-lg">
                                <?php else: ?>
                                    <div class="rounded-circle fw-semibold d-flex align-items-center justify-content-center review-avatar-fallback">
                                        <?= e(mb_substr((string) $rv['ten_hien_thi'], 0, 1)) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate" style="color: var(--text-main);"><?= e($rv['ten_hien_thi']) ?></div>
                                    <?php if (!empty($rv['nhan_danh_hieu'])): ?>
                                        <div class="small text-accent text-truncate"><?= e($rv['nhan_danh_hieu']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="review-stars mb-2" aria-label="<?= (int) $rv['so_sao'] ?> trên 5 sao">
                                <?php for ($s = 0; $s < (int) $rv['so_sao']; $s++): ?>
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                <?php endfor; ?>
                            </div>

                            <p class="review-quote mb-0 flex-grow-1">
                                &ldquo;<?= e($rv['noi_dung']) ?>&rdquo;
                            </p>

                            <?php if (!empty($rv['phan_hoi_admin'])): ?>
                                <?php $ownerAvt = $findImgFile('owner-avatar') ?: $findImgFile('hero-cyber'); ?>
                                <div class="reply-row small">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <?php if ($ownerAvt !== ''): ?>
                                            <img src="<?= e(url($ownerAvt)) ?>" alt="<?= e($tenQuan) ?>" class="reply-avatar">
                                        <?php endif; ?>
                                        <span class="fw-semibold text-accent">
                                            <?= e($tenQuan) ?> phản hồi
                                        </span>
                                    </div>
                                    <div style="color: var(--text-sub); line-height: 1.55;"><?= e($rv['phan_hoi_admin']) ?></div>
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
                <h2 class="h4 fw-semibold mb-3" style="font-family: var(--font-display); color: var(--text-main);">
                    <i class="bi bi-controller text-accent me-2" aria-hidden="true"></i><?= e($tenQuan) ?>
                </h2>
                <?php if ($diaChi !== ''): ?>
                    <p class="text-secondary mb-2"><i class="bi bi-geo-alt text-accent me-2" aria-hidden="true"></i>Địa chỉ: <span style="color: var(--text-sub);"><?= e($diaChi) ?></span></p>
                <?php endif; ?>
                <p class="text-secondary mb-2"><i class="bi bi-clock text-accent me-2" aria-hidden="true"></i>Giờ mở cửa: <span style="color: var(--text-sub);"><?= e($gioMoCua) ?></span></p>
                <?php if ($soDienThoai !== ''): ?>
                    <p class="text-secondary mb-3"><i class="bi bi-telephone text-accent me-2" aria-hidden="true"></i>Hotline: <a href="<?= e($telHref) ?>" class="text-accent fw-semibold text-decoration-none tabular-nums"><?= e($soDienThoai) ?></a></p>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php if ($telHref !== ''): ?>
                        <a href="<?= e($telHref) ?>" class="btn btn-call-green btn-sm px-3 py-2">
                            <i class="bi bi-telephone-fill me-2" aria-hidden="true"></i>Gọi ngay
                        </a>
                    <?php endif; ?>
                    <?php if ($linkZalo !== ''): ?>
                        <a href="<?= e($linkZalo) ?>" target="_blank" rel="noopener" class="btn btn-footer-ghost btn-sm px-3 py-2">
                            <i class="bi bi-chat-dots me-2" aria-hidden="true"></i>Chat Zalo
                        </a>
                    <?php endif; ?>
                    <a href="<?= e(url('hoi_vien/login.php')) ?>" class="btn btn-footer-ghost btn-sm px-3 py-2">
                        <i class="bi bi-person-circle me-2" aria-hidden="true"></i>Đăng nhập Hội viên
                    </a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-footer-ghost btn-sm px-3 py-2">
                        <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>Cổng Quản trị
                    </a>
                </div>
                <div class="small text-secondary mt-3">&copy; 2026 <?= e($tenQuan) ?> <span class="mx-1">|</span> <?= e($diaChi) ?></div>
            </div>

            <div class="col-lg-6">
                <?php if ($hasValidMap): ?>
                    <div class="ratio ratio-16x9 rounded-3 overflow-hidden map-frame-wrap">
                        <iframe src="<?= e($googleMapsEmbed) ?>" title="Bản đồ chỉ đường <?= e($tenQuan) ?>" style="border:0;" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                <?php else: ?>
                    <div class="lounge-card p-4 text-center text-secondary small">
                        <i class="bi bi-map fs-2 text-accent d-block mb-2" aria-hidden="true"></i>
                        Chủ quán có thể gắn link Google Maps trong mục <strong>Admin / Cài đặt hệ thống</strong> để hiển thị bản đồ chỉ đường tại đây.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</footer>

<?php if ($telHref !== '' || $linkZalo !== ''): ?>
    <div class="floating-contact" aria-label="Liên hệ nhanh">
        <?php if ($telHref !== ''): ?>
            <a href="<?= e($telHref) ?>" class="floating-contact-btn is-call" aria-label="Gọi hotline">
                <i class="bi bi-telephone-fill" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">Hotline</span>
            </a>
        <?php endif; ?>
        <?php if ($linkZalo !== ''): ?>
            <a href="<?= e($linkZalo) ?>" target="_blank" rel="noopener" class="floating-contact-btn is-zalo" aria-label="Chat Zalo">
                <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">Zalo</span>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Mở rộng danh sách game ẩn trong tab khu vực
document.querySelectorAll('[data-expand-games]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const list = this.closest('.game-tag-list');
        if (!list) return;
        list.querySelectorAll('.game-tag-extra').forEach(function (tag) {
            tag.classList.remove('d-none');
        });
        this.remove();
    });
});
// Chuyển tab khu vực phòng máy
document.querySelectorAll('.zone-tab-btn').forEach(function (tab) {
    tab.addEventListener('click', function () {
        const targetId = this.dataset.zoneTab;
        document.querySelectorAll('.zone-tab-btn').forEach(function (t) {
            const isActive = t.dataset.zoneTab === targetId;
            t.classList.toggle('active', isActive);
            t.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        document.querySelectorAll('.zone-panel').forEach(function (panel) {
            panel.classList.toggle('d-none', panel.dataset.cardKv !== targetId);
        });
    });
});

document.querySelectorAll('.filter-menu-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.querySelectorAll('.filter-menu-btn').forEach(function (b) {
            b.classList.remove('active');
        });
        this.classList.add('active');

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

                    const tabCount = document.querySelector('[data-tab-count-kv="' + id + '"]');
                    if (tabCount) tabCount.textContent = String(trong);

                    const boardRow = document.querySelector('[data-board-kv="' + id + '"]');
                    if (boardRow) {
                        const dot = boardRow.querySelector('.board-dot');
                        const freeNum = boardRow.querySelector('.board-free-num');
                        const totalNum = boardRow.querySelector('.board-total-num');
                        if (dot) dot.className = 'board-dot ' + statusCls;
                        if (freeNum) freeNum.textContent = String(trong);
                        if (totalNum) totalNum.textContent = '/' + String(tong);
                    }
                });

                const heroTrongEl = document.getElementById('heroMayTrong');
                const heroTongEl = document.getElementById('heroTongMay');
                const boardFreeEl = document.getElementById('heroBoardFree');
                const boardTotalEl = document.getElementById('heroBoardTotal');
                if (heroTrongEl) heroTrongEl.textContent = String(sumTrong);
                if (heroTongEl) heroTongEl.textContent = String(sumTong);
                if (boardFreeEl) boardFreeEl.textContent = String(sumTrong);
                if (boardTotalEl) boardTotalEl.textContent = String(sumTong);
            })
            .catch(function () {});
    }

    setInterval(refreshEmptyPcs, 15000);
})();

// Fallback khi ảnh bị lỗi 404 / thiếu file (không hiện icon ảnh vỡ)
document.querySelectorAll('img[data-fallback-icon]').forEach(function (img) {
    img.addEventListener('error', function () {
        const icon = document.createElement('i');
        icon.className = 'bi ' + this.dataset.fallbackIcon + ' text-secondary fs-3';
        icon.setAttribute('aria-hidden', 'true');
        this.replaceWith(icon);
    }, { once: true });
});

document.querySelectorAll('img[data-fallback-initial]').forEach(function (img) {
    img.addEventListener('error', function () {
        const badge = document.createElement('div');
        badge.className = 'rounded-circle fw-semibold d-flex align-items-center justify-content-center review-avatar-fallback';
        badge.textContent = this.dataset.fallbackInitial || '?';
        this.replaceWith(badge);
    }, { once: true });
});
</script>
</body>
</html>