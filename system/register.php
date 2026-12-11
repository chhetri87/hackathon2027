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
        $errors['full_name'] = 'Please enter your full name (3-120 characters).';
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
        flash('success', 'Welcome to Gantabya! Your account is ready.');
        $after = $_SESSION['after_login'] ?? null;
        unset($_SESSION['after_login']);
        if ($after && str_starts_with($after, app_base_path())) {
            header('Location: ' . $after);
            exit;
        }
        redirect('dashboard.php');
    }
}

$err = function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<div class="split-err">' . e($errors[$k]) . '</div>' : '';
};
$pageTitle  = 'Create account';
$authLayout = true;
require __DIR__ . '/includes/header.php';
?>
<style>
.auth-screen { background: #ffffff !important; padding: 0 !important; min-height: 100vh; display: block !important; }
.auth-wrap { max-width: none !important; width: 100% !important; margin: 0 !important; padding: 0 !important; }
</style>
<link rel="stylesheet" href="<?= e(url('assets/css/auth-split.css')) ?>?v=10">

<div class="split-auth">
    <div class="split-auth-left">
        <div class="split-top-pills" aria-hidden="true">
            <span><i class="fa-solid fa-circle-check"></i> Verified Yatayats</span>
            <span><i class="fa-solid fa-qrcode"></i> Instant QR Tickets</span>
            <span><i class="fa-solid fa-location-dot"></i> Live Tracking</span>
        </div>

        <div class="split-form-box wide">
            <div class="split-head">
                <div class="split-eyebrow"><span class="dot"></span> Join <?= e(setting('site_name', APP_NAME)) ?></div>
                <h1>Create your account<br>with <em><?= e(setting('site_name', APP_NAME)) ?></em></h1>
                <p class="split-sub">Book verified vehicles, reserve seats &amp; travel across Nepal.</p>
            </div>

            <div class="split-type">
                <a href="<?= e(url('register.php')) ?>" class="<?= $type === 'passenger' ? 'active' : '' ?>"><i class="fa-solid fa-user"></i> Passenger</a>
                <a href="<?= e(url('register.php?type=operator')) ?>" class="<?= $type === 'operator' ? 'active' : '' ?>"><i class="fa-solid fa-bus"></i> Operator</a>
            </div>

            <form method="post" action="<?= e(url('register.php?type=' . $type)) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="split-row-2">
                    <div class="field">
                        <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($old['full_name'] ?? '') ?>" placeholder="<?= $type === 'operator' ? 'Contact person' : 'Full name' ?>" autocomplete="name" aria-label="Full name">
                        <?= $err('full_name') ?>
                    </div>
                    <div class="field">
                        <input type="tel" id="phone" name="phone" required inputmode="numeric" placeholder="Mobile (98XXXXXXXX)" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel" aria-label="Mobile number">
                        <?= $err('phone') ?>
                    </div>
                </div>
                <div class="field">
                    <input type="email" id="email" name="email" required maxlength="160" value="<?= e($old['email'] ?? '') ?>" placeholder="Your e-mail address" autocomplete="email" aria-label="Email address">
                    <?= $err('email') ?>
                </div>

                <?php if ($type === 'operator'): ?>
                <div class="split-row-2">
                    <div class="field">
                        <input type="text" id="organization_name" name="organization_name" required maxlength="160" value="<?= e($old['organization_name'] ?? '') ?>" placeholder="Yatayat / Company name" aria-label="Company name">
                        <?= $err('organization_name') ?>
                    </div>
                    <div class="field">
                        <input type="text" id="registration_number" name="registration_number" required maxlength="80" value="<?= e($old['registration_number'] ?? '') ?>" placeholder="Registration number" aria-label="Registration number">
                        <?= $err('registration_number') ?>
                    </div>
                </div>
                <div class="field">
                    <input type="text" id="address" name="address" required maxlength="255" value="<?= e($old['address'] ?? '') ?>" placeholder="Office address (City / District)" aria-label="Office address">
                    <?= $err('address') ?>
                </div>
                <?php endif; ?>

                <div class="split-row-2">
                    <div class="field">
                        <div class="split-pw-wrap">
                            <input type="password" id="password" name="password" required minlength="8" placeholder="Password" autocomplete="new-password" aria-label="Password">
                            <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                        </div>
                        <?= $err('password') ?>
                    </div>
                    <div class="field">
                        <div class="split-pw-wrap">
                            <input type="password" id="password_confirm" name="password_confirm" required placeholder="Confirm password" autocomplete="new-password" aria-label="Confirm password">
                            <button type="button" class="pw-toggle" data-pw-toggle="password_confirm" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                        </div>
                        <?= $err('password_confirm') ?>
                    </div>
                </div>

                <p class="split-note"><?= $type === 'operator' ? 'SuperAdmin will review your organisation before vehicles appear publicly.' : 'Min 8 characters with letters &amp; numbers. Instant access to seats &amp; QR tickets.' ?></p>
                <button class="split-submit" type="submit"><?= $type === 'operator' ? 'Submit Application' : 'Sign up' ?></button>
            </form>

            <?php if ($type !== 'operator'): ?>
            <div class="split-or">or choose</div>
            <div class="split-social">
                <a class="split-social-btn" href="<?= e(url('google_auth.php?from=register')) ?>">
                    <svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                    Sign up with Google
                </a>
            </div>
            <?php endif; ?>

            <p class="split-switch">Already have an account? <a href="<?= e(url('login.php')) ?>">Click here</a></p>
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
