<?php
require_once __DIR__ . '/includes/bootstrap.php';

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

$rawToken  = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenHash = $rawToken !== '' ? hash('sha256', $rawToken) : '';

$resetRow = null;
if ($tokenHash !== '') {
    $resetRow = db_one(
        'SELECT pr.*, u.full_name, u.status
         FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at >= ?
         LIMIT 1',
        [$tokenHash, now()]
    );
}

$error = '';
if (is_post()) {
    csrf_verify();
    if (!$resetRow) {
        flash('error', 'This password reset link is invalid or has expired. Please request a new one.');
        redirect('forgot_password.php');
    }

    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $error = 'Password must be at least 8 characters and include both letters and numbers.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match. Please re-enter carefully.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $resetRow['user_id']]);
            db_exec('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [now(), (int) $resetRow['user_id']]);
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
        audit('password_reset_completed', 'user', (int) $resetRow['user_id'], $resetRow['email']);
        flash('success', 'Your password has been updated! You can now sign in with your new password.');
        redirect('login.php?email=' . urlencode($resetRow['email']));
    }
}

$pageTitle  = 'Reset Password';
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
                <div class="split-eyebrow"><span class="dot"></span> Set New Password</div>
                <h1>Reset password<br>for <em><?= e(setting('site_name', APP_NAME)) ?></em></h1>
                <?php if ($resetRow): ?>
                    <p class="split-sub">Choosing a new password for <strong><?= e($resetRow['email']) ?></strong>.</p>
                <?php else: ?>
                    <p class="split-sub">This reset link is no longer active.</p>
                <?php endif; ?>
            </div>

            <?php if (!$resetRow): ?>
                <div class="alert alert-error" style="text-align:center;border-radius:14px;padding:16px;margin-bottom:18px">
                    <i class="fa-solid fa-link-slash" style="font-size:1.3rem;display:block;margin-bottom:6px"></i>
                    <strong>Invalid or expired reset link.</strong><br>
                    <small>Reset links expire after 30 minutes or after being used once.</small>
                </div>
                <a class="split-submit" href="<?= e(url('forgot_password.php')) ?>" style="display:flex;align-items:center;justify-content:center;text-decoration:none">
                    Request New Reset Link
                </a>
                <p class="split-switch"><a href="<?= e(url('login.php')) ?>">Back to Sign In</a></p>
            <?php else: ?>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-error" style="border-radius:12px;margin-bottom:14px"><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="token" value="<?= e($rawToken) ?>">
                    <div class="field">
                        <div class="split-pw-wrap">
                            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password" placeholder="New password (min 8 chars, letters &amp; numbers)" aria-label="New password">
                            <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="field">
                        <div class="split-pw-wrap">
                            <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="Confirm new password" aria-label="Confirm new password">
                            <button type="button" class="pw-toggle" data-pw-toggle="password_confirm" aria-label="Show password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <button class="split-submit" type="submit">Update Password</button>
                </form>
                <p class="split-switch">Remembered your password? <a href="<?= e(url('login.php')) ?>">Sign In</a></p>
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
