<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

// Preserve safe internal ?next= redirect (e.g. login.php?next=rentals.php)
$nextParam = trim((string) ($_GET['next'] ?? ''));
if ($nextParam !== '' && preg_match('/^[a-zA-Z0-9_\/-]+(?:\.php)?(\?[a-zA-Z0-9_=&%-]*)?$/', $nextParam)) {
    $_SESSION['after_login'] = url($nextParam);
}

$email = '';
if (is_post()) {
    csrf_verify();
    $email    = mb_strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');

    $lock = $_SESSION['login_lock_until'] ?? 0;
    if ($lock > time()) {
        flash('error', 'Too many failed attempts. Please wait ' . ($lock - time()) . ' seconds and try again.');
    } elseif (turnstile_enabled() && !turnstile_verify((string) ($_POST['cf-turnstile-response'] ?? ''))) {
        flash('error', 'Please complete the Cloudflare security check and try again.');
    } else {
        $user = db_one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($user && password_verify($password, $user['password_hash'])) {
            if ($user['status'] !== 'active') {
                flash('error', 'This account is suspended. Please contact Gantabya support.');
            } else {
                unset($_SESSION['login_fails'], $_SESSION['login_lock_until']);
                if (!empty($_POST['remember'])) {
                    $p = session_get_cookie_params();
                    setcookie(session_name(), session_id(), time() + 60 * 60 * 24 * 14, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
                }
                login_user((int) $user['id']);
                if ($user['role'] === 'admin') {
                    audit('admin_login', 'user', (int) $user['id']);
                }
                $after = $_SESSION['after_login'] ?? null;
                unset($_SESSION['after_login']);
                flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                if ($user['role'] === 'operator') {
                    if ($after && str_contains($after, 'rentals.php')) {
                        redirect('operator/rentals.php');
                    }
                    redirect('operator/index.php');
                } elseif ($user['role'] === 'admin') {
                    redirect('admin/index.php');
                } elseif ($after && str_starts_with($after, app_base_path())) {
                    header('Location: ' . $after);
                    exit;
                }
                redirect('dashboard.php');
            }
        } else {
            $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;
            if ($_SESSION['login_fails'] >= 5) {
                $_SESSION['login_lock_until'] = time() + 60;
                $_SESSION['login_fails'] = 0;
            }
            flash('error', 'Incorrect email or password.');
        }
    }
    redirect('login.php?email=' . urlencode($email));
}

$email = input('email');
$pageTitle     = 'Login to your account';
$authLayout    = true;
$loadTurnstile = turnstile_enabled();
require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/css/auth-split.css')) ?>?v=10">

<div class="split-auth">
    <div class="split-auth-left">
        <div class="split-top-pills" aria-hidden="true">
            <span><i class="fa-solid fa-circle-check"></i> Verified Yatayats</span>
            <span><i class="fa-solid fa-qrcode"></i> Instant QR Tickets</span>
            <span><i class="fa-solid fa-location-dot"></i> Live Tracking</span>
        </div>

        <div class="split-form-box">
            <div class="split-head">
                <div class="split-eyebrow"><span class="dot"></span> Welcome Back</div>
                <h1>Login to your account<br>with <em><?= e(setting('site_name', APP_NAME)) ?></em></h1>
                <p class="split-sub">Sign in to manage your bookings, QR tickets &amp; live trips.</p>
            </div>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <input type="email" id="email" name="email" required autocomplete="email" placeholder="Your e-mail address" value="<?= e($email) ?>" aria-label="Email Address">
                </div>
                <div class="field">
                    <div class="split-pw-wrap">
                        <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Password" aria-label="Password">
                        <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>
                <div class="split-meta-row">
                    <label>
                        <input type="checkbox" name="remember" value="1">
                        <span>Remember me</span>
                    </label>
                    <a href="<?= e(url('forgot_password.php')) ?>">Forgot password?</a>
                </div>
                <?php if ($loadTurnstile): ?>
                <div class="field" style="margin:12px 0">
                    <div class="cf-turnstile" data-sitekey="<?= e(trim(setting('turnstile_site_key'))) ?>" data-theme="light"></div>
                </div>
                <?php endif; ?>
                <button class="split-submit" type="submit">Sign In</button>
            </form>

            <div class="split-or">or choose</div>
            <div class="split-social">
                <a class="split-social-btn" href="<?= e(url('google_auth.php?from=login')) ?>">
                    <svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                    Continue with Google
                </a>
            </div>

            <p class="split-switch">Don't have an account? <a href="<?= e(url('register.php')) ?>">Click here</a></p>
        </div>

        <div class="split-footer-note">
            <a href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to Home</a>
            <span>&middot;</span>
            <span>Secured by</span>
            <a class="split-footer-logo" href="<?= e(url('index.php')) ?>">
                <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>">
            </a>
        </div>
    </div>

    <div class="split-auth-right" aria-hidden="true">
        <img src="<?= e(url('assets/img/login-nepal-travel.jpg')) ?>" alt="Gantabya Nepal Bus Journey">
        <div class="split-auth-overlay">
            <p>Connecting rural hills and city highways across Nepal with verified Yatayat operators, instant QR digital tickets, and live route tracking.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
