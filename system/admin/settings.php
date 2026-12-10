<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();
$s = site_settings();

if (is_post()) {
    csrf_verify();
    $action = input('action', 'save');

    if ($action === 'reset_logo') {
        save_setting('site_logo', 'assets/img/logo.svg');
        site_settings(true);
        audit('settings_updated', 'system', null, 'Reset site logo to default');
        flash('success', 'Site logo reset to default.');
        redirect('admin/settings.php');
    }

    $fields = [
        'site_name'             => mb_substr(input('site_name'), 0, 80),
        'site_name_ne'          => mb_substr(input('site_name_ne'), 0, 80),
        'site_tagline'          => mb_substr(input('site_tagline'), 0, 200),
        'site_eyebrow'          => mb_substr(input('site_eyebrow'), 0, 80),
        'hero_title'            => mb_substr(input('hero_title'), 0, 140),
        'hero_subtitle'         => mb_substr(input('hero_subtitle'), 0, 240),
        'support_email'         => mb_substr(input('support_email'), 0, 160),
        'support_phone'         => mb_substr(input('support_phone'), 0, 30),
        'footer_note'           => mb_substr(input('footer_note'), 0, 300),
        'seat_hold_minutes'     => (string) max(5, min(180, input_int('seat_hold_minutes', SEAT_HOLD_MINUTES))),
        'max_seats_per_booking' => (string) max(1, min(12, input_int('max_seats_per_booking', MAX_SEATS_PER_BOOKING))),
        'demo_banner'           => isset($_POST['demo_banner']) ? '1' : '0',
        'turnstile_site_key'    => mb_substr(input('turnstile_site_key'), 0, 120),
        'turnstile_secret_key'  => mb_substr(input('turnstile_secret_key'), 0, 120),
    ];

    if (mb_strlen($fields['site_name']) < 2) {
        flash('error', 'Site name must be at least 2 characters.');
        redirect('admin/settings.php');
    }
    if ($fields['support_email'] !== '' && !filter_var($fields['support_email'], FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Enter a valid support email address.');
        redirect('admin/settings.php');
    }

    // Handle optional logo upload (PNG, JPG, WEBP, SVG — max 2 MB)
    if (!empty($_FILES['site_logo']['name']) && $_FILES['site_logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['site_logo'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            flash('error', 'Logo upload failed (error code ' . (int) $file['error'] . ').');
            redirect('admin/settings.php');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            flash('error', 'Logo file must be 2 MB or smaller.');
            redirect('admin/settings.php');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($file['tmp_name']);
        $allowed = [
            'image/png'     => 'png',
            'image/jpeg'    => 'jpg',
            'image/webp'    => 'webp',
            'image/svg+xml' => 'svg',
            'text/plain'    => 'svg', // some systems report SVG as text/plain
        ];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!isset($allowed[$mime]) || !in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
            flash('error', 'Logo must be a PNG, JPG, WEBP, or SVG image.');
            redirect('admin/settings.php');
        }
        if ($ext === 'svg') {
            $svgRaw = (string) file_get_contents($file['tmp_name']);
            if (stripos($svgRaw, '<svg') === false || preg_match('/<script|on\w+\s*=/i', $svgRaw)) {
                flash('error', 'SVG logo contains disallowed content.');
                redirect('admin/settings.php');
            }
        }
        $uploadDir = __DIR__ . '/../assets/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $targetExt  = $ext === 'jpeg' ? 'jpg' : $ext;
        $fileName   = 'logo_' . time() . '.' . $targetExt;
        $targetPath = $uploadDir . '/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            flash('error', 'Could not save uploaded logo. Check folder permissions on assets/uploads.');
            redirect('admin/settings.php');
        }
        $fields['site_logo'] = 'assets/uploads/' . $fileName;
    }

    foreach ($fields as $k => $v) {
        save_setting($k, $v);
    }
    site_settings(true);
    audit('settings_updated', 'system', null, 'Updated site branding & platform settings (' . $fields['site_name'] . ')');
    flash('success', 'Platform settings updated.');
    redirect('admin/settings.php');
}

$pageTitle  = 'Platform Settings';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-side">
    <section class="card">
        <h2>Site Branding &amp; Content</h2>
        <p class="muted">Update the platform logo, site names, home page copy, and operational settings. Changes apply immediately across the site.</p>

        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">

            <fieldset>
                <legend>Brand identity &amp; logo</legend>
                <div class="logo-preview">
                    <img src="<?= e(site_logo_url()) ?>" alt="Current site logo">
                    <div>
                        <strong>Current logo</strong><br>
                        <small class="muted"><?= e($s['site_logo']) ?></small>
                    </div>
                </div>
                <div class="field">
                    <label for="site_logo">Upload new logo <span class="hint">(PNG, JPG, WEBP, or SVG · max 2 MB)</span></label>
                    <input type="file" id="site_logo" name="site_logo" accept=".png,.jpg,.jpeg,.webp,.svg,image/png,image/jpeg,image/webp,image/svg+xml">
                </div>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="site_name">Site name (English)</label>
                        <input type="text" id="site_name" name="site_name" required maxlength="80" value="<?= e($s['site_name']) ?>">
                    </div>
                    <div class="field">
                        <label for="site_name_ne">Site name (Nepali)</label>
                        <input type="text" id="site_name_ne" name="site_name_ne" maxlength="80" value="<?= e($s['site_name_ne']) ?>">
                    </div>
                </div>
                <div class="field">
                    <label for="site_tagline">Tagline</label>
                    <input type="text" id="site_tagline" name="site_tagline" maxlength="200" value="<?= e($s['site_tagline']) ?>">
                </div>
            </fieldset>

            <fieldset>
                <legend>Home page hero &amp; footer</legend>
                <div class="field">
                    <label for="site_eyebrow">Hero eyebrow label</label>
                    <input type="text" id="site_eyebrow" name="site_eyebrow" maxlength="80" value="<?= e($s['site_eyebrow']) ?>">
                </div>
                <div class="field">
                    <label for="hero_title">Hero headline</label>
                    <input type="text" id="hero_title" name="hero_title" maxlength="140" value="<?= e($s['hero_title']) ?>">
                </div>
                <div class="field">
                    <label for="hero_subtitle">Hero subtitle</label>
                    <input type="text" id="hero_subtitle" name="hero_subtitle" maxlength="240" value="<?= e($s['hero_subtitle']) ?>">
                </div>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="support_email">Support email</label>
                        <input type="email" id="support_email" name="support_email" maxlength="160" value="<?= e($s['support_email']) ?>">
                    </div>
                    <div class="field">
                        <label for="support_phone">Support phone</label>
                        <input type="tel" id="support_phone" name="support_phone" maxlength="30" value="<?= e($s['support_phone']) ?>">
                    </div>
                </div>
                <div class="field">
                    <label for="footer_note">Footer disclaimer / note</label>
                    <textarea id="footer_note" name="footer_note" maxlength="300" style="min-height:70px"><?= e($s['footer_note']) ?></textarea>
                </div>
            </fieldset>

            <fieldset>
                <legend>Booking &amp; demo settings</legend>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="seat_hold_minutes">Pending seat hold (minutes)</label>
                        <input type="number" id="seat_hold_minutes" name="seat_hold_minutes" min="5" max="180" value="<?= e($s['seat_hold_minutes']) ?>">
                    </div>
                    <div class="field">
                        <label for="max_seats_per_booking">Max seats per booking</label>
                        <input type="number" id="max_seats_per_booking" name="max_seats_per_booking" min="1" max="12" value="<?= e($s['max_seats_per_booking']) ?>">
                    </div>
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-weight:500;cursor:pointer">
                    <input type="checkbox" name="demo_banner" value="1" <?= $s['demo_banner'] === '1' ? 'checked' : '' ?>>
                    Show "Demo data" disclaimer banner at top of site
                </label>
            </fieldset>

            <fieldset>
                <legend>Cloudflare Turnstile (Login Captcha)</legend>
                <p class="hint" style="margin-top:0">Add both keys from your Cloudflare Turnstile dashboard to enable bot protection on the login page. Leave blank to disable.</p>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="turnstile_site_key">Turnstile Site Key</label>
                        <input type="text" id="turnstile_site_key" name="turnstile_site_key" maxlength="120" value="<?= e($s['turnstile_site_key'] ?? '') ?>" placeholder="0x4AAAAAAA...">
                    </div>
                    <div class="field">
                        <label for="turnstile_secret_key">Turnstile Secret Key</label>
                        <input type="password" id="turnstile_secret_key" name="turnstile_secret_key" maxlength="120" value="<?= e($s['turnstile_secret_key'] ?? '') ?>" placeholder="0x4AAAAAAA...">
                    </div>
                </div>
            </fieldset>

            <button class="btn btn-primary" type="submit">Save platform settings</button>
        </form>
    </section>

    <aside class="stack">
        <section class="card">
            <h3>Logo actions</h3>
            <p class="muted">Want to switch back to the built-in mountain &amp; bus SVG logo?</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_logo">
                <button class="btn btn-sm" type="submit">Reset to default logo</button>
            </form>
        </section>
        <section class="card">
            <h3>Live preview</h3>
            <div class="summary-box">
                <div style="margin-bottom:8px">
                    <img src="<?= e(site_logo_url()) ?>" alt="<?= e($s['site_name']) ?>" style="height:42px;width:auto;max-width:180px;object-fit:contain;display:block">
                </div>
                <div style="font-size:.86rem"><strong><?= e($s['hero_title']) ?></strong></div>
                <div class="hint"><?= e($s['hero_subtitle']) ?></div>
            </div>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
