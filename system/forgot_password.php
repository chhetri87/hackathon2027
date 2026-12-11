<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';

if (current_user()) {
    redirect('index.php');
}

db()->exec('CREATE TABLE IF NOT EXISTS password_resets (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    email      VARCHAR(160) NOT NULL,
    token_hash CHAR(64)     NOT NULL,
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pr_token (token_hash),
    KEY idx_pr_user  (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$email = trim(mb_strtolower(input('email')));
$sent  = false;

if (is_post()) {
    csrf_verify();
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid email address.');
        redirect('forgot_password.php');
    }

    $user = db_one('SELECT id, full_name, email, status FROM users WHERE LOWER(email) = ? LIMIT 1', [$email]);
    if (!$user) {
        flash('error', 'No account found with that email address.');
        redirect('forgot_password.php?email=' . urlencode($email));
    }
    if ($user['status'] !== 'active') {
        flash('error', 'This account is currently suspended. Please contact Gantabya support.');
        redirect('forgot_password.php?email=' . urlencode($email));
    }

    // Keep any recent unexpired tokens valid until the password is actually changed
    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $expiresAt = date('Y-m-d H:i:s', time() + 30 * 60); // Valid for 30 minutes

    db_exec(
        'INSERT INTO password_resets (user_id, email, token_hash, expires_at, created_at) VALUES (?,?,?,?,?)',
        [(int) $user['id'], $user['email'], $tokenHash, $expiresAt, now()]
    );

    $resetUrl = absolute_url('reset_password.php?token=' . urlencode($rawToken));
    $siteName = setting('site_name', APP_NAME);

    $htmlBody = '<div style="font-family:Inter,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#f4faf6;border-radius:16px;border:1px solid #d4e8dc">'
        . '<div style="background:#ffffff;padding:26px;border-radius:12px;border:1px solid #e2ece6">'
        . '<h2 style="margin:0 0 8px;color:#0f3d2c;font-size:22px">Reset Your Password</h2>'
        . '<p style="margin:0 0 14px;color:#334155;font-size:15px;line-height:1.6">Hi <strong>' . e($user['full_name']) . '</strong>,</p>'
        . '<p style="margin:0 0 20px;color:#475569;font-size:14px;line-height:1.6">We received a request to reset your ' . e($siteName) . ' account password. Click the button below to choose a new password. This link expires in <strong>30 minutes</strong>.</p>'
        . '<div style="text-align:center;margin:24px 0">'
        . '<a href="' . e($resetUrl) . '" style="display:inline-block;background:#1b6649;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:13px 28px;border-radius:999px">Reset My Password</a>'
        . '</div>'
        . '<p style="margin:18px 0 6px;color:#64748b;font-size:12px">If the button does not work, copy and paste this link into your browser:</p>'
        . '<p style="margin:0 0 16px;word-break:break-all;font-size:12px"><a href="' . e($resetUrl) . '" style="color:#1b6649">' . e($resetUrl) . '</a></p>'
        . '<p style="margin:0;color:#94a3b8;font-size:12px">If you did not request a password reset, you can safely ignore this email.</p>'
        . '</div>'
        . '<p style="text-align:center;color:#64748b;font-size:12px;margin:14px 0 0">&copy; ' . date('Y') . ' ' . e($siteName) . ' &middot; Smart Rural E-Ticketing</p>'
        . '</div>';

    $res = smtp_send_email($user['email'], $user['full_name'], $siteName . ' — Password Reset Link', $htmlBody);
    audit('password_reset_requested', 'user', (int) $user['id'], $user['email']);

    if ($res['ok']) {
        flash('success', 'Password reset link sent to ' . $user['email'] . '! Please check your inbox (or spam folder).');
        redirect('forgot_password.php?sent=1&email=' . urlencode($user['email']));
    } else {
        flash('error', 'Could not send reset email: ' . $res['error']);
        redirect('forgot_password.php?email=' . urlencode($user['email']));
    }
}

$sent = input('sent') === '1';
$pageTitle  = 'Forgot Password';
$authLayout = true;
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
                <div class="split-eyebrow"><span class="dot"></span> Account Recovery</div>
                <h1>Forgot your password<br>for <em><?= e(setting('site_name', APP_NAME)) ?></em>?</h1>
                <p class="split-sub">Enter your registered email and we'll send you a secure password reset link.</p>
            </div>

            <?php if ($sent): ?>
                <div class="alert alert-success" style="text-align:center;border-radius:14px;padding:16px;margin-bottom:18px">
                    <i class="fa-solid fa-envelope-circle-check" style="font-size:1.4rem;display:block;margin-bottom:6px;color:#15803d"></i>
                    <strong>Check your email!</strong><br>
                    <small>We sent a 30-minute password reset link to <strong><?= e($email) ?></strong>.</small>
                </div>
                <a class="split-submit" href="<?= e(url('login.php')) ?>" style="display:flex;align-items:center;justify-content:center;text-decoration:none">
                    Back to Sign In
                </a>
                <p class="split-switch">Didn't receive it? <a href="<?= e(url('forgot_password.php?email=' . urlencode($email))) ?>">Send again</a></p>
            <?php else: ?>
                <form method="post" novalidate onsubmit="var b=this.querySelector('button[type=submit]');if(b){b.disabled=true;b.innerHTML='<i class=\'fa-solid fa-spinner fa-spin\' style=\'margin-right:6px\'></i> Sending...';}">
                    <?= csrf_field() ?>
                    <div class="field">
                        <input type="email" id="email" name="email" required autocomplete="email" placeholder="Your registered e-mail address" value="<?= e($email) ?>" aria-label="Email Address">
                    </div>
                    <button class="split-submit" type="submit">
                        <i class="fa-regular fa-paper-plane" style="margin-right:6px"></i> Send Reset Link
                    </button>
                </form>
                <p class="split-switch">Remembered your password? <a href="<?= e(url('login.php')) ?>">Back to Sign In</a></p>
            <?php endif; ?>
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
