<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';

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

    if ($action === 'test_smtp_conn') {
        $res = smtp_test_connection(
            input('smtp_host', 'smtp.gmail.com'),
            input_int('smtp_port', 587),
            input('smtp_username'),
            input('smtp_password')
        );
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($res);
        exit;
    }

    if ($action === 'test_smtp') {
        $testTo = trim(input('test_email'));
        if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email address to send a test email.');
            redirect('admin/settings.php');
        }
        $res = smtp_send_email(
            $testTo,
            'Gantabya Admin',
            setting('site_name', APP_NAME) . ' — Gmail SMTP Test Successful',
            '<div style="font-family:Arial,sans-serif;padding:18px;border:1px solid #d1fae5;border-radius:12px;background:#f0fdf4"><h2 style="color:#0f5c41;margin-top:0">Gmail SMTP is working!</h2><p>Your ' . e(setting('site_name', APP_NAME)) . ' server can now email digital QR e-Tickets to passengers automatically after payment.</p></div>'
        );
        if ($res['ok']) {
            flash('success', 'Test email sent to ' . $testTo . '! Check your inbox.');
        } else {
            flash('error', 'Test email failed: ' . $res['error']);
        }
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
        'khalti_mode'           => input('khalti_mode') === 'live' ? 'live' : 'sandbox',
        'khalti_public_key'     => mb_substr(input('khalti_public_key'), 0, 160),
        'khalti_secret_key'     => mb_substr(input('khalti_secret_key'), 0, 160),
        'geoapify_api_key'      => mb_substr(trim(input('geoapify_api_key')), 0, 160),
        'google_client_id'      => mb_substr(trim(input('google_client_id')), 0, 200),
        'google_client_secret'  => mb_substr(trim(input('google_client_secret')), 0, 200),
        'geoapify_map_style'    => in_array(input('geoapify_map_style'), ['osm-bright', 'klokantech-basic', 'osm-carto', 'positron'], true) ? input('geoapify_map_style') : 'osm-bright',
        'smtp_host'             => mb_substr(input('smtp_host', 'smtp.gmail.com'), 0, 120),
        'smtp_port'             => (string) max(1, min(65535, input_int('smtp_port', 587))),
        'smtp_username'         => mb_substr(input('smtp_username'), 0, 160),
        'smtp_password'         => mb_substr(input('smtp_password'), 0, 120),
        'smtp_from_name'        => mb_substr(input('smtp_from_name'), 0, 100),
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

            <fieldset style="border:1.5px solid #e9d5ff;background:#fcfaff;border-radius:14px;padding:18px 20px;margin-bottom:18px">
                <legend style="color:#5c2d91;font-weight:800;padding:0 8px"><i class="fa-solid fa-wallet"></i> Khalti ePayment v2 API (SuperAdmin Receiving Account)</legend>
                <p class="hint" style="margin:0 0 14px">Operator monthly package fees (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month per extra vehicle or rental) are paid directly into this SuperAdmin Khalti account. Use <strong>Sandbox</strong> for keys from <code>test-admin.khalti.com</code> or <strong>Live</strong> for <code>admin.khalti.com</code>.</p>
                <div class="field" style="margin-bottom:12px">
                    <label for="khalti_mode">Khalti Environment</label>
                    <select id="khalti_mode" name="khalti_mode" style="background:#fff">
                        <option value="sandbox" <?= ($s['khalti_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' ?>>Sandbox / Test (dev.khalti.com)</option>
                        <option value="live" <?= ($s['khalti_mode'] ?? 'sandbox') === 'live' ? 'selected' : '' ?>>Live / Production (khalti.com)</option>
                    </select>
                </div>
                <div class="grid grid-2" style="gap:14px">
                    <div class="field" style="margin-bottom:0">
                        <label for="khalti_public_key">Public Key <span class="hint">(optional)</span></label>
                        <input type="text" id="khalti_public_key" name="khalti_public_key" autocomplete="off" maxlength="160" value="<?= e($s['khalti_public_key'] ?? '') ?>" placeholder="live_public_key_..." style="background:#fff">
                    </div>
                    <div class="field" style="margin-bottom:0">
                        <label for="khalti_secret_key">Secret Key</label>
                        <input type="password" id="khalti_secret_key" name="khalti_secret_key" autocomplete="new-password" maxlength="160" value="<?= e($s['khalti_secret_key'] ?? '') ?>" placeholder="live_secret_key_..." style="background:#fff">
                    </div>
                </div>
            </fieldset>

            <fieldset style="border:1px solid #a7f3d0;background:#f4fbf8;border-radius:12px;padding:16px">
                <legend style="color:#0f5c42;font-weight:700"><i class="fa-solid fa-map-location-dot"></i> Geoapify Maps &amp; Live Routing API</legend>
                <p class="hint" style="margin-top:0">Enter your API key from <code>myprojects.geoapify.com</code> to power high-detail map tiles, real Nepal highway routing, live distance/ETA, and live bus tracking across Passenger, Operator, and Routes pages.</p>
                <div class="grid grid-2" style="gap:14px">
                    <div class="field" style="margin-bottom:0">
                        <label for="geoapify_api_key">Geoapify API Key</label>
                        <input type="text" id="geoapify_api_key" name="geoapify_api_key" autocomplete="off" maxlength="160" value="<?= e($s['geoapify_api_key'] ?? '') ?>" placeholder="Paste your Geoapify API key..." style="background:#fff">
                    </div>
                    <div class="field" style="margin-bottom:0">
                        <label for="geoapify_map_style">Map Style</label>
                        <select id="geoapify_map_style" name="geoapify_map_style" style="background:#fff">
                            <option value="osm-bright" <?= ($s['geoapify_map_style'] ?? 'osm-bright') === 'osm-bright' ? 'selected' : '' ?>>OSM Bright (Recommended)</option>
                            <option value="klokantech-basic" <?= ($s['geoapify_map_style'] ?? '') === 'klokantech-basic' ? 'selected' : '' ?>>Klokantech Basic (Clean)</option>
                            <option value="osm-carto" <?= ($s['geoapify_map_style'] ?? '') === 'osm-carto' ? 'selected' : '' ?>>OSM Carto (Detailed)</option>
                            <option value="positron" <?= ($s['geoapify_map_style'] ?? '') === 'positron' ? 'selected' : '' ?>>Positron (Minimal Light)</option>
                        </select>
                    </div>
                </div>
                <div class="row" style="gap:12px;align-items:center;flex-wrap:wrap;margin-top:10px">
                    <button class="btn btn-sm" type="button" id="btnTestGeoapify"><i class="fa-solid fa-route"></i> Test Geoapify Key</button>
                    <span id="geoapifyTestStatus" style="font-size:.84rem;font-weight:600"></span>
                </div>
            </fieldset>

            <fieldset>
                <legend><i class="fa-brands fa-google"></i> Google Sign-In / Sign-Up</legend>
                <p class="hint" style="margin-top:0">Create an OAuth client in Google Cloud Console (APIs &amp; Services → Credentials) and add this Authorized redirect URI: <code><?= e(absolute_url('google_auth.php')) ?></code></p>
                <div class="grid grid-2" style="gap:14px">
                    <div class="field" style="margin-bottom:0">
                        <label for="google_client_id">Google Client ID</label>
                        <input type="text" id="google_client_id" name="google_client_id" autocomplete="off" maxlength="200" value="<?= e($s['google_client_id'] ?? '') ?>" placeholder="xxxx.apps.googleusercontent.com" style="background:#fff">
                    </div>
                    <div class="field" style="margin-bottom:0">
                        <label for="google_client_secret">Google Client Secret</label>
                        <input type="password" id="google_client_secret" name="google_client_secret" autocomplete="new-password" maxlength="200" value="<?= e($s['google_client_secret'] ?? '') ?>" placeholder="GOCSPX-..." style="background:#fff">
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Gmail SMTP (Auto-Email e-Ticket to Passenger)</legend>
                <p class="hint" style="margin-top:0">Use your Gmail address and a <strong>16-character Google App Password</strong> (Google Account &rarr; Security &rarr; 2-Step Verification &rarr; App Passwords). After payment or approval, the QR e-Ticket is emailed automatically to the passenger's email.</p>
                <div class="grid grid-3">
                    <div class="field">
                        <label for="smtp_host">SMTP Host</label>
                        <input type="text" id="smtp_host" name="smtp_host" maxlength="120" value="<?= e($s['smtp_host'] ?? 'smtp.gmail.com') ?>" placeholder="smtp.gmail.com">
                    </div>
                    <div class="field">
                        <label for="smtp_port">SMTP Port</label>
                        <input type="number" id="smtp_port" name="smtp_port" min="1" max="65535" value="<?= e($s['smtp_port'] ?? '587') ?>">
                    </div>
                    <div class="field">
                        <label for="smtp_from_name">Sender Name</label>
                        <input type="text" id="smtp_from_name" name="smtp_from_name" maxlength="100" value="<?= e($s['smtp_from_name'] ?? 'Gantabya e-Ticketing') ?>" placeholder="Gantabya e-Ticketing">
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="smtp_username">Gmail Address <span class="hint">(must be your real @gmail.com)</span></label>
                        <input type="email" id="smtp_username" name="smtp_username" autocomplete="off" maxlength="160" value="<?= e($s['smtp_username'] ?? '') ?>" placeholder="yourname@gmail.com">
                    </div>
                    <div class="field">
                        <label for="smtp_password">Gmail App Password</label>
                        <input type="password" id="smtp_password" name="smtp_password" autocomplete="new-password" maxlength="120" value="<?= e($s['smtp_password'] ?? '') ?>" placeholder="xxxx xxxx xxxx xxxx">
                    </div>
                </div>
                <div class="row" style="gap:12px;align-items:center;flex-wrap:wrap;margin-top:6px">
                    <button class="btn btn-sm" type="button" id="btnTestSmtpConn"><i class="fa-solid fa-plug-circle-check"></i> Test Connection</button>
                    <span id="smtpConnStatus" style="font-size:.86rem;font-weight:600"></span>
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
            <h3>Test Gmail Ticket Email</h3>
            <p class="muted" style="font-size:.86rem">Save your Gmail SMTP settings first, then send a test email to confirm delivery.</p>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="test_smtp">
                <div class="field">
                    <label for="test_email">Send test to</label>
                    <input type="email" id="test_email" name="test_email" required value="<?= e($s['smtp_username'] ?? $s['support_email'] ?? '') ?>" placeholder="recipient@gmail.com">
                </div>
                <button class="btn btn-sm btn-primary" type="submit"><i class="fa-regular fa-paper-plane"></i> Send Test Email</button>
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
<script>
(function () {
    var btn = document.getElementById('btnTestSmtpConn');
    var out = document.getElementById('smtpConnStatus');
    if (!btn || !out) return;
    btn.addEventListener('click', function () {
        btn.disabled = true;
        out.style.color = '#64748b';
        out.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Testing connection to Gmail SMTP...';
        var csrfEl = document.querySelector('input[name="csrf"]');
        var fd = new FormData();
        if (csrfEl) fd.append('csrf', csrfEl.value);
        fd.append('action', 'test_smtp_conn');
        fd.append('smtp_host', document.getElementById('smtp_host').value);
        fd.append('smtp_port', document.getElementById('smtp_port').value);
        fd.append('smtp_username', document.getElementById('smtp_username').value);
        fd.append('smtp_password', document.getElementById('smtp_password').value);
        fetch(window.location.href, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                btn.disabled = false;
                if (d && d.ok) {
                    out.style.color = '#15803d';
                    out.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + d.message;
                } else {
                    out.style.color = '#b91c1c';
                    out.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> ' + (d && d.message ? d.message : 'Connection failed.');
                }
            })
            .catch(function () {
                btn.disabled = false;
                out.style.color = '#b91c1c';
                out.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> Network error while testing SMTP.';
            });
    });
})();
(function () {
    var gBtn = document.getElementById('btnTestGeoapify');
    var gOut = document.getElementById('geoapifyTestStatus');
    var gKey = document.getElementById('geoapify_api_key');
    if (!gBtn || !gOut || !gKey) return;
    gBtn.addEventListener('click', function () {
        var key = gKey.value.trim();
        if (!key) {
            gOut.style.color = '#b91c1c';
            gOut.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> Please paste your Geoapify API key first.';
            return;
        }
        gBtn.disabled = true;
        gOut.style.color = '#64748b';
        gOut.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Verifying Geoapify Routing API...';
        fetch('https://api.geoapify.com/v1/routing?waypoints=27.7172,85.3240|27.9114,84.8966&mode=drive&apiKey=' + encodeURIComponent(key))
            .then(function (r) { return r.json(); })
            .then(function (d) {
                gBtn.disabled = false;
                if (d && d.features && d.features.length > 0) {
                    var km = (d.features[0].properties.distance / 1000).toFixed(1);
                    var mins = Math.round(d.features[0].properties.time / 60);
                    gOut.style.color = '#15803d';
                    gOut.innerHTML = '<i class="fa-solid fa-circle-check"></i> Geoapify Connected! Live route ready (' + km + ' km · ~' + mins + ' min). Click "Save platform settings" below.';
                } else {
                    gOut.style.color = '#b91c1c';
                    gOut.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> ' + (d && d.message ? d.message : 'Invalid Geoapify API key.');
                }
            })
            .catch(function () {
                gBtn.disabled = false;
                gOut.style.color = '#b91c1c';
                gOut.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> Could not reach Geoapify API. Check internet connection.';
            });
    });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
