<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');

if (is_post()) {
    csrf_verify();
    $formAction = input('form_action', 'profile');

    if ($formAction === 'change_password') {
        $currentPw = (string) ($_POST['current_password'] ?? '');
        $newPw     = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPw !== '' && !password_verify($currentPw, (string) ($user['password_hash'] ?? ''))) {
            flash('error', 'Current password is incorrect.');
            redirect('profile.php#security');
        }
        if (mb_strlen($newPw) < 6) {
            flash('error', 'New password must be at least 6 characters.');
            redirect('profile.php#security');
        }
        if ($newPw !== $confirmPw) {
            flash('error', 'New password and confirm password do not match.');
            redirect('profile.php#security');
        }

        $newHash = password_hash($newPw, PASSWORD_DEFAULT);
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [$newHash, $user['id']]);
        audit('password_changed', 'user', (int) $user['id'], 'Passenger updated account password from My Profile');
        flash('success', 'Your password has been updated! You can now sign in with your email and new password.');
        redirect('profile.php#security');
    }

    $name  = mb_substr(input('full_name'), 0, 120);
    $email = strtolower(mb_substr(trim(input('email')), 0, 160));
    $phone = preg_replace('/\D+/', '', input('phone'));

    if (mb_strlen($name) < 3) {
        flash('error', 'Full name must be at least 3 characters.');
        redirect('profile.php');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Enter a valid email address (e.g. yourname@gmail.com).');
        redirect('profile.php');
    }
    if (db_val('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $user['id']])) {
        flash('error', 'That email address is already used by another account.');
        redirect('profile.php');
    }
    if (!preg_match('/^9\d{9}$/', $phone)) {
        flash('error', 'Enter a 10-digit Nepali mobile number starting with 9.');
        redirect('profile.php');
    }

    $avatarPath = $user['avatar'] ?? null;
    if (!empty($_FILES['avatar']['name']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['avatar'];
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
            flash('error', 'Profile photo must be a valid image under 2 MB.');
            redirect('profile.php');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($file['tmp_name']);
        $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (!isset($map[$mime])) {
            flash('error', 'Profile photo must be PNG, JPG, or WEBP.');
            redirect('profile.php');
        }
        $dir = __DIR__ . '/assets/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $fname = 'avatar_' . (int) $user['id'] . '_' . time() . '.' . $map[$mime];
        if (move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
            $avatarPath = 'assets/uploads/' . $fname;
        }
    }

    db_exec('UPDATE users SET full_name = ?, email = ?, phone = ?, avatar = ? WHERE id = ?', [$name, $email, $phone, $avatarPath, $user['id']]);
    flash('success', 'Profile updated! e-Tickets will be sent to ' . $email . '.');
    redirect('profile.php');
}

$pageTitle = 'My Profile';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>My Profile</span></div>
    <h1>My Profile</h1>
    <p>Keep your passenger contact details and profile photo up to date.</p>
</div>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="grid grid-side">
        <section class="card" style="margin-bottom:0">
            <h2>Personal Information</h2>
            <div class="grid grid-2">
                <div class="field">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($user['full_name']) ?>">
                </div>
                <div class="field">
                    <label for="phone">Mobile number</label>
                    <input type="tel" id="phone" name="phone" required inputmode="numeric" value="<?= e($user['phone']) ?>">
                </div>
            </div>
            <div class="field">
                <label for="email">Email address <span class="hint">(e-Tickets are sent to this Gmail after payment)</span></label>
                <input type="email" id="email" name="email" required maxlength="160" value="<?= e($user['email']) ?>" placeholder="yourname@gmail.com">
            </div>
            <button class="btn btn-solid-pill" type="submit"><i class="fa-solid fa-check"></i> Save Changes</button>
        </section>

        <aside class="card" style="margin-bottom:0;text-align:center">
            <h2>Profile Photo</h2>
            <div class="profile-avatar-box">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= e(url($user['avatar'])) ?>" alt="<?= e($user['full_name']) ?>">
                <?php else: ?>
                    <span><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 2))) ?></span>
                <?php endif; ?>
            </div>
            <strong style="display:block;margin-bottom:2px"><?= e($user['full_name']) ?></strong>
            <div class="muted" style="font-size:.84rem;margin-bottom:14px"><?= e($user['email']) ?></div>
            <div class="field" style="text-align:left">
                <label for="avatar">Upload profile photo <span class="hint">(PNG/JPG/WEBP, max 2 MB)</span></label>
                <input type="file" id="avatar" name="avatar" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
            </div>
        </aside>
    </div>
</form>

<!-- Change / Set Account Password (works for both Email & Google Sign-In accounts) -->
<section class="card" id="security" style="margin-top:20px">
    <div class="row between" style="align-items:center;gap:10px;margin-bottom:6px;flex-wrap:wrap">
        <h2 style="margin:0"><i class="fa-solid fa-lock" style="color:var(--brand);margin-right:6px"></i> Change / Set Password</h2>
        <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:.76rem">
            <i class="fa-brands fa-google"></i> Works for Email &amp; Google Sign-In accounts
        </span>
    </div>
    <p class="muted" style="margin-top:0;font-size:.88rem">
        Set a new password for <strong><?= e($user['email']) ?></strong>. If you signed up with Google and don't have an old password, simply leave <em>Current password</em> blank.
    </p>
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="change_password">
        <div class="grid grid-3" style="gap:14px">
            <div class="field" style="margin-bottom:0">
                <label for="current_password">Current password <span class="hint">(optional for Google login)</span></label>
                <input type="password" id="current_password" name="current_password" maxlength="100" placeholder="Leave blank if Google sign-in">
            </div>
            <div class="field" style="margin-bottom:0">
                <label for="new_password">New password</label>
                <input type="password" id="new_password" name="new_password" required minlength="6" maxlength="100" placeholder="Minimum 6 characters">
            </div>
            <div class="field" style="margin-bottom:0">
                <label for="confirm_password">Confirm new password</label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="6" maxlength="100" placeholder="Re-enter new password">
            </div>
        </div>
        <div class="row" style="margin-top:16px;justify-content:flex-start;gap:12px;align-items:center">
            <button class="btn btn-solid-pill" type="submit"><i class="fa-solid fa-key"></i> Update Password</button>
            <span class="hint" style="margin:0">After saving, you can sign in using either Google or your email + new password.</span>
        </div>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
