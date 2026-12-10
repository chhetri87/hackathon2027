<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$email = '';
if (is_post()) {
    csrf_verify();
    $email    = mb_strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');

    $lock = $_SESSION['login_lock_until'] ?? 0;
    if ($lock > time()) {
        flash('error', 'Too many failed attempts. Please wait ' . ($lock - time()) . ' seconds and try again.');
    } else {
        $user = db_one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($user && password_verify($password, $user['password_hash'])) {
            if ($user['status'] !== 'active') {
                flash('error', 'This account is suspended. Please contact GaunGadi support.');
            } else {
                unset($_SESSION['login_fails'], $_SESSION['login_lock_until']);
                login_user((int) $user['id']);
                if ($user['role'] === 'admin') {
                    audit('admin_login', 'user', (int) $user['id']);
                }
                $after = $_SESSION['after_login'] ?? null;
                unset($_SESSION['after_login']);
                flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                if ($user['role'] === 'operator') {
                    redirect('operator/index.php');
                } elseif ($user['role'] === 'admin') {
                    redirect('admin/index.php');
                } elseif ($after && str_starts_with($after, app_base_path())) {
                    header('Location: ' . $after);
                    exit;
                }
                redirect('my_bookings.php');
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
$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow">
    <h1>Log in <span class="ne">लगइन</span></h1>
    <p class="muted">Passengers, Yatayat Operators and SuperAdmins all log in here.</p>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required autocomplete="email" value="<?= e($email) ?>">
        </div>
        <div class="field">
            <label for="password">Password <span class="ne">पासवर्ड</span></label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary btn-block" type="submit">Log in</button>
    </form>
    <p class="muted" style="margin-top:16px">New to GaunGadi? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
    <?php if (DEMO_MODE): ?>
    <details class="summary-box">
        <summary>Demo accounts</summary>
        <p style="margin:.5em 0 0;font-size:.9rem">
            Passenger: <code>ram@gaungadi.test</code> / <code>Passenger@123</code><br>
            Operator: <code>mountain@gaungadi.test</code> / <code>Operator@123</code><br>
            Admin: <code>admin@gaungadi.test</code> / <code>Admin@123</code>
        </p>
    </details>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
