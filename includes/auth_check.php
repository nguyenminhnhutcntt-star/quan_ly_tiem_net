<?php
/**
 * Kiểm tra xác thực, phân quyền (RBAC), idle timeout (60 phút),
 * kiểm tra ca làm việc đang mở, định danh máy trạm client
 * và xác thực Cổng Hội viên (hoi_vien/) tách biệt hoàn toàn.
 */

/**
 * Kiểm tra nhân viên đã đăng nhập chưa.
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user']['id']) && !empty($_SESSION['user']['vai_tro']);
}

/**
 * Lấy thông tin nhân viên đang đăng nhập từ session.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    return $_SESSION['user'];
}

/**
 * Lấy ID nhân viên đang đăng nhập.
 */
function currentUserId(): ?int
{
    return isLoggedIn() ? (int) $_SESSION['user']['id'] : null;
}

/**
 * Lấy vai trò nhân viên đang đăng nhập ('admin' | 'thu_ngan').
 */
function currentUserRole(): ?string
{
    return isLoggedIn() ? (string) $_SESSION['user']['vai_tro'] : null;
}

/**
 * Thiết lập phiên đăng nhập nhân viên (kèm session_regenerate_id).
 */
function setAuthenticatedUser(array $user): void
{
    if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli' && !headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['user'] = [
        'id'            => (int) $user['id'],
        'ten_dang_nhap' => (string) $user['ten_dang_nhap'],
        'ho_ten'        => (string) $user['ho_ten'],
        'vai_tro'       => (string) $user['vai_tro'],
    ];
    $_SESSION['last_activity'] = time();
}

/**
 * Xóa thông tin đăng nhập nhân viên khỏi session.
 */
function logoutUser(): void
{
    unset($_SESSION['user'], $_SESSION['last_activity']);
}

/**
 * Kiểm tra idle timeout (60 phút cho staff/admin).
 */
function checkIdleTimeout(): bool
{
    if (!isLoggedIn()) {
        return false;
    }

    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > IDLE_TIMEOUT_SECONDS) {
        logoutUser();
        if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli' && !headers_sent()) {
            session_regenerate_id(true);
        }
        return false;
    }

    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * Bắt buộc nhân viên đã đăng nhập, còn hạn idle và tài khoản chưa bị khóa.
 */
function requireLogin(): array
{
    $isApi = defined('IS_API_REQUEST') && IS_API_REQUEST === true;

    if (!isLoggedIn()) {
        if ($isApi && function_exists('apiError')) {
            apiError('Vui lòng đăng nhập để tiếp tục.', 401);
        }
        setFlash('warning', 'Vui lòng đăng nhập để tiếp tục.');
        redirect('login.php');
    }

    if (!checkIdleTimeout()) {
        if ($isApi && function_exists('apiError')) {
            apiError('Phiên làm việc đã hết hạn do không hoạt động quá 60 phút.', 401);
        }
        setFlash('warning', 'Phiên làm việc đã hết hạn do không hoạt động quá 60 phút. Vui lòng đăng nhập lại.');
        redirect('login.php');
    }

    try {
        $pdo = getDb();
        $stmt = $pdo->prepare('SELECT id, ten_dang_nhap, ho_ten, vai_tro, trang_thai FROM nhan_vien WHERE id = ? LIMIT 1');
        $stmt->execute([currentUserId()]);
        $freshUser = $stmt->fetch();

        if (!$freshUser || $freshUser['trang_thai'] !== 'hoat_dong') {
            logoutUser();
            if ($isApi && function_exists('apiError')) {
                apiError('Tài khoản đã bị khóa hoặc không tồn tại.', 401);
            }
            setFlash('danger', 'Tài khoản của bạn đã bị khóa hoặc không còn tồn tại.');
            redirect('login.php');
        }

        $_SESSION['user'] = [
            'id'            => (int) $freshUser['id'],
            'ten_dang_nhap' => (string) $freshUser['ten_dang_nhap'],
            'ho_ten'        => (string) $freshUser['ho_ten'],
            'vai_tro'       => (string) $freshUser['vai_tro'],
        ];
    } catch (Throwable $e) {
        appLog('Lỗi kiểm tra trạng thái nhân viên: ' . $e->getMessage(), 'ERROR');
    }

    return $_SESSION['user'];
}

/**
 * Bắt buộc nhân viên có vai trò nằm trong danh sách cho phép.
 *
 * @param string|array<int, string> $roles
 */
function requireRole(string|array $roles): array
{
    $user = requireLogin();
    $allowedRoles = is_array($roles) ? $roles : [$roles];

    if (!in_array($user['vai_tro'], $allowedRoles, true)) {
        if (defined('IS_API_REQUEST') && IS_API_REQUEST === true && function_exists('apiError')) {
            apiError('Bạn không có quyền thực hiện thao tác này.', 403);
        }

        http_response_code(403);
        $page403 = ROOT_PATH . DIRECTORY_SEPARATOR . '403.php';
        if (is_file($page403)) {
            require $page403;
        } else {
            echo '403 Forbidden';
        }
        exit;
    }

    return $user;
}

/**
 * Lấy ca làm việc đang mở của nhân viên hiện tại.
 */
function getCurrentOpenShift(?PDO $pdo = null, ?int $nhanVienId = null): ?array
{
    $nvId = $nhanVienId ?? currentUserId();
    if (!$nvId) {
        return null;
    }

    $db = $pdo ?? getDb();
    $stmt = $db->prepare(
        "SELECT * FROM ca_lam_viec WHERE nhan_vien_id = ? AND trang_thai = 'mo' ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$nvId]);
    $shift = $stmt->fetch();

    return $shift ?: null;
}

/**
 * Bắt buộc nhân viên phải có ca làm việc đang mở trước khi thao tác tiền/máy.
 */
function requireOpenShift(?PDO $pdo = null, ?int $nhanVienId = null): array
{
    $user = requireLogin();
    $nvId = $nhanVienId ?? (int) $user['id'];
    $shift = getCurrentOpenShift($pdo, $nvId);

    if ($shift === null) {
        if (defined('IS_API_REQUEST') && IS_API_REQUEST === true && function_exists('apiError')) {
            apiError('Bạn cần mở ca làm việc trước khi thực hiện thao tác này.', 400);
        }
        setFlash('warning', 'Bạn cần mở ca làm việc trước khi thực hiện thao tác tiền/máy.');
        redirect('staff/mo_ca.php');
    }

    return $shift;
}

/**
 * Máy đang chạy phiên chơi gắn với mã QR. Phiên đã kết thúc thì trả về null.
 */
function findMachineByQr(PDO $pdo, string $qrToken): ?array
{
    $stmt = $pdo->prepare(
        "SELECT m.*, kv.ten_khu_vuc
         FROM phien_choi p
         INNER JOIN may m ON m.id = p.may_id
         INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
         WHERE p.qr_token = ? AND p.trang_thai = 'dang_choi'
           AND m.deleted_at IS NULL AND kv.deleted_at IS NULL
         LIMIT 1"
    );
    $stmt->execute([$qrToken]);
    return $stmt->fetch() ?: null;
}

/**
 * Xác thực máy trạm client thông qua session đã bind bởi ?pc_token=... hoặc ?ma=...
 */
function requireClientMachine(?PDO $pdo = null): array
{
    $isApi = defined('IS_API_REQUEST') && IS_API_REQUEST === true;

    $qrToken = (string) ($_SESSION['client_qr'] ?? '');
    if ($qrToken !== '') {
        $may = findMachineByQr($pdo ?? getDb(), $qrToken);
        if ($may) {
            return $may;
        }
        $message = 'Phiên chơi đã kết thúc, mã QR không còn hiệu lực.';
        if ($isApi && function_exists('apiError')) {
            apiError($message, 401);
        }
        http_response_code(403);
        echo $message;
        exit;
    }

    $mayId = (int) ($_SESSION['client_may_id'] ?? 0);
    $pcToken = (string) ($_SESSION['client_pc_token'] ?? '');

    if ($mayId <= 0 || $pcToken === '') {
        if ($isApi && function_exists('apiError')) {
            apiError('Máy trạm chưa được định danh (thiếu pc_token).', 401);
        }
        http_response_code(403);
        echo 'Máy trạm chưa được định danh. Vui lòng truy cập bằng đường dẫn ?pc_token=... của máy.';
        exit;
    }

    $db = $pdo ?? getDb();
    $stmt = $db->prepare(
        'SELECT m.*, kv.ten_khu_vuc
         FROM may m
         INNER JOIN khu_vuc kv ON kv.id = m.khu_vuc_id
         WHERE m.id = ? AND m.ma_dinh_danh = ? AND m.deleted_at IS NULL AND kv.deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([$mayId, $pcToken]);
    $may = $stmt->fetch();

    if (!$may) {
        unset($_SESSION['client_may_id'], $_SESSION['client_pc_token']);
        if ($isApi && function_exists('apiError')) {
            apiError('Định danh máy trạm không hợp lệ hoặc máy đã bị xóa.', 401);
        }
        http_response_code(403);
        echo 'Định danh máy trạm không hợp lệ.';
        exit;
    }

    return $may;
}

/* ============================================================================
 * XÁC THỰC CỔNG HỘI VIÊN (hoi_vien/) - TÁCH BIỆT HOÀN TOÀN VỚI STAFF & CLIENT
 * ============================================================================ */

function isMemberLoggedIn(): bool
{
    return !empty($_SESSION['hoi_vien']['id']);
}

function currentMember(): ?array
{
    return isMemberLoggedIn() ? $_SESSION['hoi_vien'] : null;
}

function currentMemberId(): ?int
{
    return isMemberLoggedIn() ? (int) $_SESSION['hoi_vien']['id'] : null;
}

function setAuthenticatedMember(array $hv): void
{
    if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli' && !headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['hoi_vien'] = [
        'id'              => (int) $hv['id'],
        'ten_dang_nhap'   => (string) $hv['ten_dang_nhap'],
        'ho_ten'          => (string) $hv['ho_ten'],
        'so_dien_thoai'   => (string) ($hv['so_dien_thoai'] ?? ''),
        'hang_thanh_vien' => (string) ($hv['hang_thanh_vien'] ?? 'thuong'),
        'so_du_thuc'      => (float) ($hv['so_du_thuc'] ?? 0),
        'so_du_km'        => (float) ($hv['so_du_km'] ?? 0),
        'avatar' => $hv['avatar'] ?? null,
    ];
    $_SESSION['hv_last_activity'] = time();
}

function logoutMember(): void
{
    unset($_SESSION['hoi_vien'], $_SESSION['hv_last_activity']);
}

/**
 * Bắt buộc hội viên đăng nhập vào Cổng Hội viên (không bao giờ yêu cầu mở ca).
 */
function requireMember(): array
{
    if (!isMemberLoggedIn()) {
        setFlash('warning', 'Vui lòng đăng nhập tài khoản hội viên để tiếp tục.');
        redirect('hoi_vien/login.php');
    }

    $lastActivity = (int) ($_SESSION['hv_last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > IDLE_TIMEOUT_SECONDS) {
        logoutMember();
        setFlash('warning', 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.');
        redirect('hoi_vien/login.php');
    }
    $_SESSION['hv_last_activity'] = time();

    $pdo = getDb();
    $stmt = $pdo->prepare(
        'SELECT id, ten_dang_nhap, ho_ten, avatar, so_dien_thoai, hang_thanh_vien, so_du_thuc, so_du_km, trang_thai
         FROM hoi_vien
         WHERE id = ? AND deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([currentMemberId()]);
    $fresh = $stmt->fetch();

    if (!$fresh || $fresh['trang_thai'] !== 'hoat_dong') {
        logoutMember();
        setFlash('danger', 'Tài khoản hội viên của bạn đang bị khóa hoặc không tồn tại.');
        redirect('hoi_vien/login.php');
    }

    $_SESSION['hoi_vien'] = [
        'id'              => (int) $fresh['id'],
        'ten_dang_nhap'   => (string) $fresh['ten_dang_nhap'],
        'ho_ten'          => (string) $fresh['ho_ten'],
        'so_dien_thoai'   => (string) ($fresh['so_dien_thoai'] ?? ''),
        'hang_thanh_vien' => (string) $fresh['hang_thanh_vien'],
        'so_du_thuc'      => (float) $fresh['so_du_thuc'],
        'so_du_km'        => (float) $fresh['so_du_km'],
        'avatar' => $fresh['avatar'] ?? null,
    ];

    return $_SESSION['hoi_vien'];
}