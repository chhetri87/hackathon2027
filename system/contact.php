<?php
require_once __DIR__ . '/includes/bootstrap.php';

$old    = [];
$errors = [];

if (is_post()) {
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if ($isAjax) {
        $sent = $_POST['csrf'] ?? '';
        if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'Session expired. Please refresh and try again.']);
            exit;
        }
    } else {
        csrf_verify();
    }
    $fromHome = input('return_to') === 'home';
    $old = [
        'full_name' => mb_substr(input('full_name'), 0, 120),
        'email'     => mb_strtolower(mb_substr(input('email'), 0, 160)),
        'phone'     => mb_substr(preg_replace('/[^\d+\-\s]/', '', input('phone')), 0, 20),
        'subject'   => mb_substr(input('subject'), 0, 140),
        'message'   => mb_substr(input('message'), 0, 3000),
    ];

    if (mb_strlen($old['full_name']) < 2) {
        $errors['full_name'] = 'Please enter your name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (mb_strlen($old['subject']) < 3) {
        $errors['subject'] = 'Please enter a short subject.';
    }
    if (mb_strlen($old['message']) < 10) {
        $errors['message'] = 'Please write a message (at least 10 characters).';
    }

    if (!$errors) {
        // Auto-create table on existing databases without requiring reinstall.
        db()->exec('CREATE TABLE IF NOT EXISTS contact_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL,
            phone VARCHAR(20) NULL,
            subject VARCHAR(140) NOT NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        db_exec('INSERT INTO contact_messages (full_name, email, phone, subject, message, created_at) VALUES (?,?,?,?,?,?)',
            [$old['full_name'], $old['email'], $old['phone'] ?: null, $old['subject'], $old['message'], now()]);
        $cid = (int) db()->lastInsertId();

        foreach (db_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $admin) {
            notify((int) $admin['id'], 'New contact message', "{$old['full_name']}: {$old['subject']}", 'admin/messages.php');
        }
        audit('contact_message_received', 'contact', $cid, "{$old['full_name']} ({$old['email']}): {$old['subject']}");

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'message' => 'Thank you! Your message has been sent to our SuperAdmin team.']);
            exit;
        }

        flash('success', 'Thank you! Your message has been sent. Our support team will get back to you soon.');
        redirect($fromHome ? 'index.php#contact' : 'contact.php');
    } elseif ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => reset($errors)]);
        exit;
    } elseif ($fromHome) {
        flash('error', reset($errors));
        redirect('index.php#contact');
    }
}

$err = function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<div class="hint" style="color:var(--bad)">' . e($errors[$k]) . '</div>' : '';
};

$siteName = setting('site_name', APP_NAME);
$pageTitle = 'Contact Us';
require __DIR__ . '/includes/header.php';
?>
<div class="grid grid-side" style="margin-top:8px">
    <section class="card">
        <span class="why-eyebrow" style="margin-bottom:10px"><i class="fa-regular fa-paper-plane"></i> Get in Touch</span>
        <h1 style="margin-bottom:6px">Contact <?= e($siteName) ?></h1>
        <p class="muted" style="margin-top:0">Have a question about routes, bookings, or onboarding your Yatayat? Send us a message below.</p>

        <?php if ($errors): ?><div class="alert alert-error">Please fix the highlighted fields below.</div><?php endif; ?>

        <form method="post" data-contact-form novalidate>
            <?= csrf_field() ?>
            <div class="grid grid-2">
                <div class="field">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($old['full_name'] ?? (current_user()['full_name'] ?? '')) ?>" placeholder="Your full name">
                    <?= $err('full_name') ?>
                </div>
                <div class="field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" required maxlength="160" value="<?= e($old['email'] ?? (current_user()['email'] ?? '')) ?>" placeholder="you@example.com">
                    <?= $err('email') ?>
                </div>
            </div>
            <div class="grid grid-2">
                <div class="field">
                    <label for="phone">Phone <span class="hint">(optional)</span></label>
                    <input type="tel" id="phone" name="phone" maxlength="20" value="<?= e($old['phone'] ?? (current_user()['phone'] ?? '')) ?>" placeholder="98XXXXXXXX">
                </div>
                <div class="field">
                    <label for="subject">Subject</label>
                    <input type="text" id="subject" name="subject" required maxlength="140" value="<?= e($old['subject'] ?? '') ?>" placeholder="Booking help, Operator inquiry, etc.">
                    <?= $err('subject') ?>
                </div>
            </div>
            <div class="field">
                <label for="message">Message</label>
                <textarea id="message" name="message" required minlength="10" maxlength="3000" placeholder="Write your message here..."><?= e($old['message'] ?? '') ?></textarea>
                <?= $err('message') ?>
            </div>
            <button class="btn btn-solid-pill" type="submit"><i class="fa-regular fa-paper-plane"></i> Send Message</button>
        </form>
    </section>

    <aside class="stack">
        <section class="card">
            <h3>Direct Support</h3>
            <div class="stack" style="margin-top:12px">
                <div class="row" style="align-items:flex-start">
                    <span class="feature-strip-icon" style="width:40px;height:40px;font-size:1rem"><i class="fa-regular fa-envelope"></i></span>
                    <div>
                        <small class="muted">Email</small><br>
                        <a class="contact-info-link" href="mailto:<?= e(setting('support_email')) ?>"><strong><?= e(setting('support_email')) ?></strong></a>
                    </div>
                </div>
                <div class="row" style="align-items:flex-start">
                    <span class="feature-strip-icon" style="width:40px;height:40px;font-size:1rem"><i class="fa-solid fa-phone"></i></span>
                    <div>
                        <small class="muted">Phone</small><br>
                        <a class="contact-info-link" href="tel:<?= e(setting('support_phone')) ?>"><strong><?= e(setting('support_phone')) ?></strong></a>
                    </div>
                </div>
                <div class="row" style="align-items:flex-start">
                    <span class="feature-strip-icon" style="width:40px;height:40px;font-size:1rem"><i class="fa-solid fa-location-dot"></i></span>
                    <div>
                        <small class="muted">Coverage</small><br>
                        <strong>Rural &amp; Highway Routes, Nepal</strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="card" style="background:var(--brand-soft);border-color:#c2e5d4">
            <h3 style="margin-bottom:6px">Are you a Yatayat Operator?</h3>
            <p class="muted" style="margin:0 0 14px;font-size:.88rem">List your buses, manage schedules, and approve bookings from one dashboard.</p>
            <a class="btn btn-solid-pill btn-sm" href="<?= e(url('register.php?type=operator')) ?>"><i class="fa-solid fa-bus"></i> Register as Operator</a>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
