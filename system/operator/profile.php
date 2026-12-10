<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$user = current_user();

if (is_post()) {
    csrf_verify();
    $phone   = preg_replace('/\D+/', '', input('contact_phone'));
    $address = mb_substr(input('address'), 0, 255);
    $policy  = mb_substr(input('cancellation_policy'), 0, 2000);
    $fullName = mb_substr(input('full_name', $user['full_name']), 0, 120);

    if (mb_strlen($fullName) < 2) {
        flash('error', 'Contact person name must be at least 2 characters.');
        redirect('operator/profile.php');
    }
    if (!preg_match('/^9\d{9}$/', $phone)) {
        flash('error', 'Enter a 10-digit Nepali mobile number starting with 9.');
        redirect('operator/profile.php');
    }
    if (mb_strlen($address) < 3) {
        flash('error', 'Enter your office address.');
        redirect('operator/profile.php');
    }

    // Optional profile photo upload
    $avatarPath = $user['avatar'] ?? null;
    if (!empty($_FILES['avatar']['name']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['avatar'];
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
            flash('error', 'Profile photo must be a valid image under 2 MB.');
            redirect('operator/profile.php');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($file['tmp_name']);
        $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (!isset($map[$mime])) {
            flash('error', 'Profile photo must be PNG, JPG, or WEBP.');
            redirect('operator/profile.php');
        }
        $dir = __DIR__ . '/../assets/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $fname = 'avatar_' . (int) $user['id'] . '_' . time() . '.' . $map[$mime];
        if (move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
            $avatarPath = 'assets/uploads/' . $fname;
        }
    }

    db_exec('UPDATE users SET full_name = ?, phone = ?, avatar = ? WHERE id = ?', [$fullName, $phone, $avatarPath, $user['id']]);
    db_exec('UPDATE operators SET contact_phone = ?, address = ?, cancellation_policy = ? WHERE id = ?',
        [$phone, $address, $policy ?: null, $op['id']]);
    audit('operator_profile_updated', 'operator', (int) $op['id']);
    flash('success', 'Operator profile updated.');
    redirect('operator/profile.php');
}

$pageTitle     = 'Profile & Policy';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-bus"></i> <span>/</span> <span>Profile &amp; Policy</span></div>
    <h1>Organisation Profile &amp; Policy</h1>
    <p>Update your operator photo, contact details, and passenger cancellation policy.</p>
</div>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="grid grid-side">
        <section class="card" style="margin-bottom:0">
            <h2>Organisation Details</h2>
            <div class="grid grid-2">
                <div class="field">
                    <label>Organisation name</label>
                    <input type="text" value="<?= e($op['organization_name']) ?>" disabled>
                </div>
                <div class="field">
                    <label>Registration number</label>
                    <input type="text" value="<?= e($op['registration_number']) ?>" disabled>
                </div>
            </div>
            <div class="grid grid-3">
                <div class="field">
                    <label for="full_name">Contact person</label>
                    <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($user['full_name']) ?>">
                </div>
                <div class="field">
                    <label for="contact_phone">Contact phone</label>
                    <input type="tel" id="contact_phone" name="contact_phone" required value="<?= e($op['contact_phone']) ?>">
                </div>
                <div class="field">
                    <label for="address">Office address</label>
                    <input type="text" id="address" name="address" required maxlength="255" value="<?= e($op['address']) ?>">
                </div>
            </div>
            <div class="field">
                <label for="cancellation_policy">Cancellation policy <span class="hint">(shown to passengers before booking or cancelling)</span></label>
                <textarea id="cancellation_policy" name="cancellation_policy" maxlength="2000" style="min-height:92px"><?= e($op['cancellation_policy'] ?? '') ?></textarea>
            </div>
            <button class="btn btn-solid-pill" type="submit"><i class="fa-solid fa-check"></i> Save Changes</button>
        </section>

        <aside class="card" style="margin-bottom:0;text-align:center">
            <h2>Profile Photo</h2>
            <div class="profile-avatar-box">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= e(url($user['avatar'])) ?>" alt="<?= e($user['full_name']) ?>">
                <?php else: ?>
                    <span><?= e(mb_strtoupper(mb_substr($op['organization_name'], 0, 2))) ?></span>
                <?php endif; ?>
            </div>
            <strong style="display:block;margin-bottom:2px"><?= e($op['organization_name']) ?></strong>
            <div class="muted" style="font-size:.84rem;margin-bottom:14px"><?= e($user['email']) ?> · <?= status_badge($op['verification_status']) ?></div>
            <div class="field" style="text-align:left">
                <label for="avatar">Upload profile photo <span class="hint">(PNG/JPG/WEBP, max 2 MB)</span></label>
                <input type="file" id="avatar" name="avatar" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
            </div>
        </aside>
    </div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
