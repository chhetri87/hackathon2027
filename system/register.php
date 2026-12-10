<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$type   = input('type') === 'operator' ? 'operator' : 'passenger';
$old    = [];
$errors = [];

if (is_post()) {
    csrf_verify();
    $old = [
        'full_name'           => input('full_name'),
        'email'               => mb_strtolower(input('email')),
        'phone'               => preg_replace('/\D+/', '', input('phone')),
        'organization_name'   => input('organization_name'),
        'registration_number' => input('registration_number'),
        'address'             => input('address'),
    ];
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (mb_strlen($old['full_name']) < 3 || mb_strlen($old['full_name']) > 120) {
        $errors['full_name'] = 'Please enter your full name (3–120 characters).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 160) {
        $errors['email'] = 'Please enter a valid email address.';
    } elseif (db_val('SELECT 1 FROM users WHERE email = ?', [$old['email']])) {
        $errors['email'] = 'An account with this email already exists.';
    }
    if (!preg_match('/^9\d{9}$/', $old['phone'])) {
        $errors['phone'] = 'Enter a 10-digit Nepali mobile number starting with 9.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors['password'] = 'Password must be at least 8 characters and include letters and numbers.';
    } elseif ($password !== $confirm) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }
    if ($type === 'operator') {
        if (mb_strlen($old['organization_name']) < 3) {
            $errors['organization_name'] = 'Enter the transport company / Yatayat name.';
        }
        if (mb_strlen($old['registration_number']) < 3) {
            $errors['registration_number'] = 'Enter the company or transport-office registration number.';
        }
        if (mb_strlen($old['address']) < 3) {
            $errors['address'] = 'Enter the office address.';
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('INSERT INTO users (full_name, email, phone, password_hash, role, created_at) VALUES (?,?,?,?,?,?)',
                [$old['full_name'], $old['email'], $old['phone'], password_hash($password, PASSWORD_DEFAULT), $type, now()]);
            $userId = (int) $pdo->lastInsertId();

            if ($type === 'operator') {
                db_exec('INSERT INTO operators (user_id, organization_name, registration_number, contact_phone, address, created_at) VALUES (?,?,?,?,?,?)',
                    [$userId, mb_substr($old['organization_name'], 0, 160), mb_substr($old['registration_number'], 0, 80), $old['phone'], mb_substr($old['address'], 0, 255), now()]);
                $opId = (int) $pdo->lastInsertId();
                foreach (db_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $admin) {
                    notify((int) $admin['id'], 'New operator application', $old['organization_name'] . ' has applied to become a Yatayat Operator.', 'admin/operators.php');
                }
                login_user($userId);
                audit('operator_applied', 'operator', $opId, $old['organization_name']);
            } else {
                login_user($userId);
            }
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }

        if ($type === 'operator') {
            flash('success', 'Application submitted. A SuperAdmin will review your organisation before you can publish buses.');
            redirect('operator/index.php');
        }
        flash('success', 'Welcome to GaunGadi! Your account is ready.');
        $after = $_SESSION['after_login'] ?? null;
        unset($_SESSION['after_login']);
        if ($after && str_starts_with($after, app_base_path())) {
            header('Location: ' . $after);
            exit;
        }
        redirect('search.php');
    }
}

$err = function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<div class="hint" style="color:var(--bad)">' . e($errors[$k]) . '</div>' : '';
};
$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow">
    <h1>Create account <span class="ne">खाता खोल्नुहोस्</span></h1>

    <div class="radio-cards" style="margin-bottom:18px">
        <label><input type="radio" name="t" <?= $type === 'passenger' ? 'checked' : '' ?> onclick="location.href='<?= e(url('register.php')) ?>'"> 🧳 Passenger <span class="ne">यात्री</span></label>
        <label><input type="radio" name="t" <?= $type === 'operator' ? 'checked' : '' ?> onclick="location.href='<?= e(url('register.php?type=operator')) ?>'"> 🚌 Yatayat Operator <span class="ne">यातायात</span></label>
    </div>

    <?php if ($errors): ?><div class="alert alert-error">Please correct the highlighted fields.</div><?php endif; ?>

    <form method="post" action="<?= e(url('register.php?type=' . $type)) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="full_name"><?= $type === 'operator' ? 'Contact person name' : 'Full name' ?> <span class="ne">पूरा नाम</span></label>
            <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($old['full_name'] ?? '') ?>" autocomplete="name">
            <?= $err('full_name') ?>
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required maxlength="160" value="<?= e($old['email'] ?? '') ?>" autocomplete="email">
            <?= $err('email') ?>
        </div>
        <div class="field">
            <label for="phone">Mobile number <span class="ne">मोबाइल नम्बर</span></label>
            <input type="tel" id="phone" name="phone" required inputmode="numeric" placeholder="98XXXXXXXX" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel">
            <?= $err('phone') ?>
        </div>

        <?php if ($type === 'operator'): ?>
        <fieldset>
            <legend>Organisation details</legend>
            <div class="field">
                <label for="organization_name">Transport company / Yatayat name</label>
                <input type="text" id="organization_name" name="organization_name" required maxlength="160" value="<?= e($old['organization_name'] ?? '') ?>">
                <?= $err('organization_name') ?>
            </div>
            <div class="field">
                <label for="registration_number">Registration number <span class="hint">(company / transport office)</span></label>
                <input type="text" id="registration_number" name="registration_number" required maxlength="80" value="<?= e($old['registration_number'] ?? '') ?>">
                <?= $err('registration_number') ?>
            </div>
            <div class="field">
                <label for="address">Office address</label>
                <input type="text" id="address" name="address" required maxlength="255" value="<?= e($old['address'] ?? '') ?>">
                <?= $err('address') ?>
            </div>
            <p class="hint">Your organisation will be reviewed by a SuperAdmin before your buses appear in search.</p>
        </fieldset>
        <?php endif; ?>

        <div class="field">
            <label for="password">Password <span class="hint">(min. 8 characters, letters and numbers)</span></label>
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
            <?= $err('password') ?>
        </div>
        <div class="field">
            <label for="password_confirm">Confirm password</label>
            <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password">
            <?= $err('password_confirm') ?>
        </div>
        <button class="btn btn-primary btn-block" type="submit"><?= $type === 'operator' ? 'Submit operator application' : 'Create passenger account' ?></button>
    </form>
    <p class="muted" style="margin-top:16px">Already registered? <a href="<?= e(url('login.php')) ?>">Log in</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
