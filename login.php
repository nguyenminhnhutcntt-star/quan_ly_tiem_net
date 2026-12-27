<?php
require_once __DIR__ . '/bootstrap.php';

$caService = new CaService($pdo);

if (isLoggedIn()) {
    $role = currentUserRole();
    if ($role === 'admin') {
        redirect('admin/dashboard.php');
    }
    $caDangMo = $caService->getCaDangMo((int) currentUserId());
    redirect($caDangMo ? 'staff/so_do_may.php' : 'staff/mo_ca.php');
}

$error = '';
$tenDangNhap = '';

if (isPost()) {
    requireCsrf();
    $tenDangNhap = trim((string) ($_POST['ten_dang_nhap'] ?? ''));
    $matKhau = (string) ($_POST['mat_khau'] ?? '');

    try {
        $authService = new AuthService($pdo);
        $user = $authService->login($tenDangNhap, $matKhau);

        setFlash('success', 'Chào mừng ' . $user['ho_ten'] . ' đăng nhập thành công!');

        if ($user['vai_tro'] === 'admin') {
            redirect('admin/dashboard.php');
        }

        $caDangMo = $caService->getCaDangMo((int) $user['id']);
        redirect($caDangMo ? 'staff/so_do_may.php' : 'staff/mo_ca.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$tenQuan = getSetting('ten_quan', APP_NAME);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập Quản trị &amp; Thu ngân - <?= e($tenQuan) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --bg-main: #0a0f1e;
            --card-glass: rgba(13, 21, 38, 0.82);
            --text-main: #e6edf7;
            --text-sub: #cdd9ec;
            --cyan: #00e5ff;
            --purple: #a855f7;
            --border-subtle: rgba(255, 255, 255, 0.12);
        }
        body {
            background:
                radial-gradient(circle at 20% 20%, rgba(0, 229, 255, 0.16), transparent 45%),
                radial-gradient(circle at 80% 80%, rgba(168, 85, 247, 0.16), transparent 45%),
                var(--bg-main);
            color: var(--text-main);
            font-family: 'Be Vietnam Pro', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
        }
        .login-card {
            max-width: 460px;
            width: 100%;
            background: var(--card-glass);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
        }
        .brand-badge {
            width: 58px;
            height: 58px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--cyan), var(--purple));
            color: #04121a;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 24px rgba(0, 229, 255, 0.3);
        }
        .form-label {
            color: var(--text-sub);
        }
        .login-input,
        .login-addon {
            background-color: rgba(10, 15, 30, 0.75);
            border-color: rgba(255, 255, 255, 0.16);
            color: var(--text-main);
        }
        .login-input::placeholder {
            color: rgba(205, 217, 236, 0.45);
        }
        .login-input:focus {
            background-color: rgba(10, 15, 30, 0.95);
            border-color: var(--cyan);
            color: #ffffff;
            box-shadow: 0 0 0 3px rgba(0, 229, 255, 0.18);
        }
        .btn-cyber-cyan {
            background: linear-gradient(135deg, #00e5ff 0%, #00b8d4 100%);
            color: #04121a;
            border: none;
            border-radius: 8px;
            font-weight: 700;
            box-shadow: 0 0 22px rgba(0, 229, 255, 0.3);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .btn-cyber-cyan:hover {
            color: #04121a;
            transform: translateY(-1px);
            box-shadow: 0 0 30px rgba(0, 229, 255, 0.5);
        }
        .demo-box {
            background: rgba(0, 229, 255, 0.06);
            border: 1px solid rgba(0, 229, 255, 0.22);
            border-radius: 12px;
            color: var(--text-sub);
        }
        a, button { cursor: pointer; }
        a:focus-visible, button:focus-visible, input:focus-visible {
            outline: 2px solid var(--cyan);
            outline-offset: 2px;
        }
        @media (prefers-reduced-motion: reduce) {
            * { transition-duration: 0.01ms !important; }
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center p-3">
    <div class="card login-card">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="brand-badge mb-3">
                    <i class="bi bi-controller fs-2" aria-hidden="true"></i>
                </div>
                <h1 class="h4 fw-bold text-white mb-1" style="font-family: 'Space Grotesk', 'Be Vietnam Pro', sans-serif;">
                    <?= e($tenQuan) ?>
                </h1>
                <p class="small mb-0" style="color: var(--text-sub);">Cổng đăng nhập Quản trị &amp; Thu ngân</p>
            </div>

            <?= renderFlash() ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 py-2 small" role="alert">
                    <i class="bi bi-exclamation-octagon-fill flex-shrink-0" aria-hidden="true"></i>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" autocomplete="off" novalidate>
                <?= csrfField() ?>

                <div class="mb-3">
                    <label for="ten_dang_nhap" class="form-label small fw-semibold">Tên đăng nhập</label>
                    <div class="input-group">
                        <span class="input-group-text login-addon"><i class="bi bi-person" aria-hidden="true"></i></span>
                        <input type="text"
                               class="form-control login-input"
                               id="ten_dang_nhap"
                               name="ten_dang_nhap"
                               value="<?= e($tenDangNhap) ?>"
                               placeholder="Nhập tên đăng nhập"
                               required
                               autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="mat_khau" class="form-label small fw-semibold">Mật khẩu</label>
                    <div class="input-group">
                        <span class="input-group-text login-addon"><i class="bi bi-lock" aria-hidden="true"></i></span>
                        <input type="password"
                               class="form-control login-input"
                               id="mat_khau"
                               name="mat_khau"
                               placeholder="Nhập mật khẩu"
                               required>
                        <button class="btn btn-outline-secondary login-addon" type="button" id="togglePassword"
                                aria-label="Hiện hoặc ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-cyber-cyan w-100 py-2">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Đăng nhập hệ thống
                </button>
            </form>

            <div class="demo-box mt-4 p-3 small">
                <div class="fw-semibold mb-2" style="color: var(--cyan);">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Tài khoản demo (dùng để kiểm thử):
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                    <span><strong>Admin:</strong> <code>admin</code> / <code>password</code></span>
                    <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 quick-fill" data-user="admin" data-pass="password">Điền</button>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <span><strong>Thu ngân:</strong> <code>thungan1</code> / <code>password</code></span>
                    <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 quick-fill" data-user="thungan1" data-pass="password">Điền</button>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top border-white border-opacity-10 small">
                <a href="<?= e(url('index.php')) ?>" class="text-decoration-none" style="color: var(--text-sub);">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Về Trang chủ
                </a>
                <a href="<?= e(url('hoi_vien/login.php')) ?>" class="text-decoration-none fw-semibold" style="color: var(--cyan);">
                    Đăng nhập Hội viên &rarr;
                </a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('togglePassword')?.addEventListener('click', function () {
            const input = document.getElementById('mat_khau');
            const icon = this.querySelector('i');
            if (!input) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });

        document.querySelectorAll('.quick-fill').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const userInput = document.getElementById('ten_dang_nhap');
                const passInput = document.getElementById('mat_khau');
                if (userInput) userInput.value = this.dataset.user || '';
                if (passInput) passInput.value = this.dataset.pass || '';
            });
        });
    </script>
</body>
</html>