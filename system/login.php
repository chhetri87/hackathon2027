<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

// Preserve safe internal ?next= redirect (e.g. login.php?next=rentals.php)
$nextParam = trim((string) ($_GET['next'] ?? ''));
if ($nextParam !== '' && preg_match('/^[a-zA-Z0-9_\/-]+\.php(\?[a-zA-Z0-9_=&%-]*)?$/', $nextParam)) {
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
<a class="auth-top-logo" href="<?= e(url('index.php')) ?>">
    <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>">
</a>

<section class="auth-card auth-classic">
    <h1>Login to your account</h1>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" required autocomplete="email" placeholder="Email Address" value="<?= e($email) ?>">
        </div>
        <div class="field">
            <div class="label-row">
                <label for="password">Password</label>
                <a class="forgot-link" href="<?= e(url('index.php#contact')) ?>">I forgot my password</a>
            </div>
            <div class="pw-wrap">
                <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Password">
                <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show password">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
        </div>
        <label class="remember-row">
            <input type="checkbox" name="remember" value="1">
            <span>Remember me on this device</span>
        </label>
        <?php if ($loadTurnstile): ?>
        <div class="field" style="margin:14px 0">
            <div class="cf-turnstile" data-sitekey="<?= e(trim(setting('turnstile_site_key'))) ?>" data-theme="light"></div>
        </div>
        <?php endif; ?>
        <button class="btn btn-primary btn-block auth-submit" type="submit">Sign In</button>
    </form>
</section>

<p class="auth-outside-note">Don't have account yet? <a href="<?= e(url('register.php')) ?>">Register</a></p>
<p class="auth-card-back"><a href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to Home</a></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
