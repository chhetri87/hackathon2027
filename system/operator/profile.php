<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op = require_operator();

if (is_post()) {
    csrf_verify();
    $phone   = preg_replace('/\D+/', '', input('contact_phone'));
    $address = mb_substr(input('address'), 0, 255);
    $policy  = mb_substr(input('cancellation_policy'), 0, 2000);

    if (!preg_match('/^9\d{9}$/', $phone)) {
        flash('error', 'Enter a 10-digit Nepali mobile number starting with 9.');
    } elseif (mb_strlen($address) < 3) {
        flash('error', 'Enter your office address.');
    } else {
        db_exec('UPDATE operators SET contact_phone = ?, address = ?, cancellation_policy = ? WHERE id = ?',
            [$phone, $address, $policy ?: null, $op['id']]);
        audit('operator_profile_updated', 'operator', (int) $op['id']);
        flash('success', 'Operator profile updated.');
    }
    redirect('operator/profile.php');
}

$pageTitle = 'Profile & policy';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="card narrow" style="max-width:640px">
    <h2>Organisation profile &amp; cancellation policy</h2>
    <form method="post">
        <?= csrf_field() ?>
        <div class="field">
            <label>Organisation name</label>
            <input type="text" value="<?= e($op['organization_name']) ?>" disabled>
        </div>
        <div class="field">
            <label>Registration number</label>
            <input type="text" value="<?= e($op['registration_number']) ?>" disabled>
        </div>
        <div class="field">
            <label for="contact_phone">Contact phone</label>
            <input type="tel" id="contact_phone" name="contact_phone" required value="<?= e($op['contact_phone']) ?>">
        </div>
        <div class="field">
            <label for="address">Office address</label>
            <input type="text" id="address" name="address" required maxlength="255" value="<?= e($op['address']) ?>">
        </div>
        <div class="field">
            <label for="cancellation_policy">Cancellation policy <span class="hint">(shown to passengers before they request a booking or cancel)</span></label>
            <textarea id="cancellation_policy" name="cancellation_policy" maxlength="2000"><?= e($op['cancellation_policy'] ?? '') ?></textarea>
        </div>
        <button class="btn btn-primary" type="submit">Save changes</button>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
