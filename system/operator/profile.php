<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$user = current_user();

// Auto-add per-operator payment columns on existing DBs
foreach ([
    "ALTER TABLE operators ADD COLUMN khalti_mode ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox' AFTER cancellation_policy",
    "ALTER TABLE operators ADD COLUMN khalti_public_key VARCHAR(160) NULL AFTER khalti_mode",
    "ALTER TABLE operators ADD COLUMN khalti_secret_key VARCHAR(160) NULL AFTER khalti_public_key",
    "ALTER TABLE operators ADD COLUMN esewa_id VARCHAR(60) NULL AFTER khalti_secret_key",
    "ALTER TABLE operators ADD COLUMN esewa_qr VARCHAR(255) NULL AFTER esewa_id",
    "ALTER TABLE operators ADD COLUMN esewa_qr_payload TEXT NULL AFTER esewa_qr",
    "ALTER TABLE operators ADD COLUMN bank_details VARCHAR(255) NULL AFTER esewa_qr_payload",
    "ALTER TABLE operators ADD COLUMN bank_qr VARCHAR(255) NULL AFTER bank_details",
    "ALTER TABLE operators ADD COLUMN bank_qr_payload TEXT NULL AFTER bank_qr",
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {}
}
// Reload operator row so new columns are always present
$op = db_one('SELECT * FROM operators WHERE id = ?', [$op['id']]);

function save_op_image(array $file, string $subDir, string $prefix): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
        throw new DomainException('Uploaded image must be under 2 MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($file['tmp_name']);
    $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    if (!isset($map[$mime])) {
        throw new DomainException('Image must be PNG, JPG, or WEBP.');
    }
    $dir = __DIR__ . '/../assets/uploads' . ($subDir ? '/' . $subDir : '');
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $fname = $prefix . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
        throw new DomainException('Could not save uploaded image.');
    }
    return 'assets/uploads/' . ($subDir ? $subDir . '/' : '') . $fname;
}

if (is_post()) {
    csrf_verify();
    $phone       = preg_replace('/\D+/', '', input('contact_phone'));
    $address     = mb_substr(input('address'), 0, 255);
    $policy      = mb_substr(input('cancellation_policy'), 0, 2000);
    $fullName    = mb_substr(input('full_name', $user['full_name']), 0, 120);
    $khaltiMode  = input('khalti_mode') === 'live' ? 'live' : 'sandbox';
    $khaltiPub   = mb_substr(input('khalti_public_key'), 0, 160);
    $khaltiKey   = mb_substr(input('khalti_secret_key'), 0, 160);
    $esewaId      = mb_substr(input('esewa_id'), 0, 60);
    $esewaPayload = mb_substr(trim(input('esewa_qr_payload')), 0, 2000);
    $bankDetails  = mb_substr(input('bank_details'), 0, 255);
    $bankPayload  = mb_substr(trim(input('bank_qr_payload')), 0, 2000);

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

    try {
        $avatarPath = save_op_image($_FILES['avatar'] ?? [], '', 'avatar_' . (int) $user['id']) ?: ($user['avatar'] ?? null);
        $esewaQr    = save_op_image($_FILES['esewa_qr'] ?? [], 'qr', 'esewa_' . (int) $op['id']) ?: ($op['esewa_qr'] ?? null);
        $bankQr     = save_op_image($_FILES['bank_qr'] ?? [], 'qr', 'bank_' . (int) $op['id']) ?: ($op['bank_qr'] ?? null);
    } catch (DomainException $ex) {
        flash('error', $ex->getMessage());
        redirect('operator/profile.php');
    }

    db_exec('UPDATE users SET full_name = ?, phone = ?, avatar = ? WHERE id = ?', [$fullName, $phone, $avatarPath, $user['id']]);
    db_exec(
        'UPDATE operators
         SET contact_phone = ?, address = ?, cancellation_policy = ?,
             khalti_mode = ?, khalti_public_key = ?, khalti_secret_key = ?,
             esewa_id = ?, esewa_qr = ?, esewa_qr_payload = ?,
             bank_details = ?, bank_qr = ?, bank_qr_payload = ?
         WHERE id = ?',
        [
            $phone, $address, $policy ?: null,
            $khaltiMode, $khaltiPub !== '' ? $khaltiPub : null, $khaltiKey !== '' ? $khaltiKey : null,
            $esewaId ?: null, $esewaQr, $esewaPayload !== '' ? $esewaPayload : null,
            $bankDetails ?: null, $bankQr, $bankPayload !== '' ? $bankPayload : null,
            $op['id'],
        ]
    );
    audit('operator_profile_updated', 'operator', (int) $op['id'], 'Updated profile & payment receiving settings');
    flash('success', 'Operator profile and payment settings saved.');
    redirect('operator/profile.php');
}

$pageTitle     = 'Profile & Payment Setup';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-bus"></i> <span>/</span> <span>Profile &amp; Payment Setup</span></div>
    <h1>Organisation Profile &amp; Payment Setup</h1>
    <p>Configure your profile photo, cancellation policy, and your own Khalti API key, eSewa QR, and Bank QR so passenger ticket payments go directly to your Yatayat.</p>
</div>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="grid grid-side" style="margin-bottom:18px">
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
            <div class="field" style="margin-bottom:0">
                <label for="cancellation_policy">Cancellation policy <span class="hint">(shown to passengers before booking or cancelling)</span></label>
                <textarea id="cancellation_policy" name="cancellation_policy" maxlength="2000" style="min-height:84px"><?= e($op['cancellation_policy'] ?? '') ?></textarea>
            </div>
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
            <div class="field" style="text-align:left;margin-bottom:0">
                <label for="avatar">Upload profile photo</label>
                <label class="file-picker-box" for="avatar"><i class="fa-regular fa-image"></i> <span data-file-name="avatar">Choose photo (PNG/JPG)</span></label>
                <input type="file" id="avatar" name="avatar" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file>
            </div>
        </aside>
    </div>

    <!-- Per-Operator Payment Receiving Setup -->
    <section class="card">
        <h2><i class="fa-solid fa-wallet" style="color:var(--brand);margin-right:6px"></i> Payment Receiving Setup (Direct to Your Yatayat)</h2>
        <p class="muted" style="margin-top:0">Passengers booking your buses will pay directly using your Khalti API key, eSewa QR, or Bank / Fonepay QR below.</p>

        <div class="grid grid-3">
            <!-- Khalti API -->
            <div class="summary-box">
                <h3 style="margin-bottom:8px;color:#5c2d91"><i class="fa-solid fa-wallet"></i> Khalti ePayment v2 API</h3>
                <div class="field">
                    <label for="khalti_mode">Environment</label>
                    <select id="khalti_mode" name="khalti_mode">
                        <option value="sandbox" <?= ($op['khalti_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' ?>>Sandbox / Test (dev.khalti.com)</option>
                        <option value="live" <?= ($op['khalti_mode'] ?? 'sandbox') === 'live' ? 'selected' : '' ?>>Live / Production (khalti.com)</option>
                    </select>
                </div>
                <div class="field">
                    <label for="khalti_public_key">Your Khalti Public Key <span class="hint">(optional)</span></label>
                    <input type="text" id="khalti_public_key" name="khalti_public_key" maxlength="160" value="<?= e($op['khalti_public_key'] ?? '') ?>" placeholder="Public key from Khalti dashboard">
                </div>
                <div class="field" style="margin-bottom:0">
                    <label for="khalti_secret_key">Your Khalti Secret Key</label>
                    <input type="password" id="khalti_secret_key" name="khalti_secret_key" maxlength="160" value="<?= e($op['khalti_secret_key'] ?? '') ?>" placeholder="Secret key (used server-side)">
                    <div class="hint">Use <strong>Sandbox</strong> for keys from <code>test-admin.khalti.com</code>, or <strong>Live</strong> for <code>admin.khalti.com</code>.</div>
                </div>
            </div>

            <!-- eSewa QR -->
            <div class="summary-box">
                <h3 style="margin-bottom:8px;color:#15803d"><i class="fa-solid fa-qrcode"></i> eSewa / Merchant QR</h3>
                <?php if (!empty($op['esewa_qr'])): ?>
                    <div style="margin-bottom:10px;text-align:center">
                        <img id="esewaQrPreview" src="<?= e(url($op['esewa_qr'])) ?>" alt="eSewa QR" style="max-height:110px;border-radius:10px;border:1px solid var(--line);background:#fff;padding:4px">
                    </div>
                <?php endif; ?>
                <div class="field">
                    <label for="esewa_id">eSewa ID / Mobile <span class="hint">(optional)</span></label>
                    <input type="text" id="esewa_id" name="esewa_id" maxlength="60" value="<?= e($op['esewa_id'] ?? '') ?>" placeholder="e.g. 980XXXXXXX">
                </div>
                <div class="field">
                    <label for="esewa_qr">Upload eSewa / Fonepay Merchant QR</label>
                    <label class="file-picker-box" for="esewa_qr"><i class="fa-solid fa-qrcode"></i> <span data-file-name="esewa_qr"><?= !empty($op['esewa_qr']) ? 'Replace eSewa QR' : 'Upload eSewa QR' ?></span></label>
                    <input type="file" id="esewa_qr" name="esewa_qr" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file data-qr-decode="esewa_qr_payload" data-qr-status="esewaQrStatus">
                </div>
                <div class="field" style="margin-bottom:0">
                    <label for="esewa_qr_payload">EMVCo / NepalQR Payload <span class="hint">(auto-detected on upload)</span></label>
                    <input type="text" id="esewa_qr_payload" name="esewa_qr_payload" maxlength="2000" value="<?= e($op['esewa_qr_payload'] ?? '') ?>" placeholder="000201... (auto-filled when you upload a Merchant QR)">
                    <div id="esewaQrStatus" class="hint" style="margin-top:4px">
                        <?php if (emvco_is_valid($op['esewa_qr_payload'] ?? '')): ?>
                            <span style="color:#15803d;font-weight:600"><i class="fa-solid fa-circle-check"></i> EMVCo NepalQR active — ticket amount will auto-fill when scanned!</span>
                        <?php elseif (!empty($op['esewa_qr_payload'])): ?>
                            <span style="color:#b45309"><i class="fa-solid fa-circle-info"></i> Personal eSewa QR detected. eSewa app only auto-fills amount on Merchant / Fonepay / NepalQR (<code>000201...</code>) codes.</span>
                        <?php else: ?>
                            Upload a Fonepay / eSewa Merchant QR (NepalQR) for automatic ticket amount pre-fill.
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Bank / Fonepay QR -->
            <div class="summary-box">
                <h3 style="margin-bottom:8px;color:#0369a1"><i class="fa-solid fa-building-columns"></i> Bank / Fonepay QR</h3>
                <?php if (!empty($op['bank_qr'])): ?>
                    <div style="margin-bottom:10px;text-align:center">
                        <img id="bankQrPreview" src="<?= e(url($op['bank_qr'])) ?>" alt="Bank QR" style="max-height:110px;border-radius:10px;border:1px solid var(--line);background:#fff;padding:4px">
                    </div>
                <?php endif; ?>
                <div class="field">
                    <label for="bank_details">Bank &amp; Account Details <span class="hint">(optional)</span></label>
                    <input type="text" id="bank_details" name="bank_details" maxlength="255" value="<?= e($op['bank_details'] ?? '') ?>" placeholder="e.g. Nabil Bank · A/C 0123456789">
                </div>
                <div class="field">
                    <label for="bank_qr">Upload Bank / Fonepay QR</label>
                    <label class="file-picker-box" for="bank_qr"><i class="fa-solid fa-qrcode"></i> <span data-file-name="bank_qr"><?= !empty($op['bank_qr']) ? 'Replace Bank QR' : 'Upload Bank QR' ?></span></label>
                    <input type="file" id="bank_qr" name="bank_qr" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file data-qr-decode="bank_qr_payload" data-qr-status="bankQrStatus">
                </div>
                <div class="field" style="margin-bottom:0">
                    <label for="bank_qr_payload">EMVCo / NepalQR Payload <span class="hint">(auto-detected on upload)</span></label>
                    <input type="text" id="bank_qr_payload" name="bank_qr_payload" maxlength="2000" value="<?= e($op['bank_qr_payload'] ?? '') ?>" placeholder="000201... (auto-filled when you upload a Bank/Fonepay QR)">
                    <div id="bankQrStatus" class="hint" style="margin-top:4px">
                        <?php if (emvco_is_valid($op['bank_qr_payload'] ?? '')): ?>
                            <span style="color:#15803d;font-weight:600"><i class="fa-solid fa-circle-check"></i> EMVCo NepalQR active — auto-fills amount in eSewa, Fonepay &amp; Bank apps!</span>
                        <?php else: ?>
                            Works with eSewa, Khalti, Fonepay &amp; all Nepali mobile banking apps.
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row" style="justify-content:flex-end;margin-top:16px">
            <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px"><i class="fa-solid fa-check"></i> Save Profile &amp; Payment Settings</button>
        </div>
    </section>
</form>

<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script>
(function () {
    function decodeImageElement(img) {
        if (typeof jsQR !== 'function') return null;
        var scales = [1, 0.75, 0.5, 1.5];
        var canvas = document.createElement('canvas');
        var ctx = canvas.getContext('2d', { willReadFrequently: true });
        for (var i = 0; i < scales.length; i++) {
            var w = Math.round(img.naturalWidth * scales[i]);
            var h = Math.round(img.naturalHeight * scales[i]);
            if (w < 60 || h < 60 || w > 2000 || h > 2000) continue;
            canvas.width = w;
            canvas.height = h;
            ctx.drawImage(img, 0, 0, w, h);
            var imgData = ctx.getImageData(0, 0, w, h);
            var code = jsQR(imgData.data, w, h, { inversionAttempts: 'attemptBoth' });
            if (code && code.data) return code.data.trim();
        }
        return null;
    }

    function updateQrStatus(payload, statusEl, inputEl) {
        if (!statusEl) return;
        if (payload && payload.indexOf('000201') === 0) {
            if (inputEl) inputEl.value = payload;
            statusEl.innerHTML = '<span style="color:#15803d;font-weight:600"><i class="fa-solid fa-circle-check"></i> EMVCo / NepalQR decoded! Click Save — ticket amount will auto-fill when scanned.</span>';
        } else if (payload) {
            if (inputEl) inputEl.value = payload;
            statusEl.innerHTML = '<span style="color:#b45309"><i class="fa-solid fa-circle-info"></i> Personal QR decoded (non-EMVCo). eSewa app only auto-fills amount on Merchant / Fonepay / NepalQR (<code>000201...</code>) codes.</span>';
        } else {
            statusEl.innerHTML = '<span style="color:#b45309"><i class="fa-solid fa-triangle-exclamation"></i> Could not auto-read QR from image. Try a clearer crop of the QR code or paste the <code>000201...</code> string.</span>';
        }
    }

    document.querySelectorAll('input[data-qr-decode]').forEach(function (fileInput) {
        fileInput.addEventListener('change', function () {
            var f = fileInput.files && fileInput.files[0];
            if (!f) return;
            var targetInput = document.getElementById(fileInput.getAttribute('data-qr-decode'));
            var statusEl = document.getElementById(fileInput.getAttribute('data-qr-status'));
            var reader = new FileReader();
            reader.onload = function (ev) {
                var img = new Image();
                img.onload = function () {
                    updateQrStatus(decodeImageElement(img), statusEl, targetInput);
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(f);
        });
    });

    // Auto-detect from already-uploaded QR images if payload is still empty
    [
        ['esewaQrPreview', 'esewa_qr_payload', 'esewaQrStatus'],
        ['bankQrPreview',  'bank_qr_payload',  'bankQrStatus']
    ].forEach(function (pair) {
        var img = document.getElementById(pair[0]);
        var inp = document.getElementById(pair[1]);
        var st  = document.getElementById(pair[2]);
        if (!img || !inp || inp.value.trim() !== '') return;
        function tryExisting() {
            var decoded = decodeImageElement(img);
            if (decoded) updateQrStatus(decoded, st, inp);
        }
        if (img.complete && img.naturalWidth > 0) {
            tryExisting();
        } else {
            img.addEventListener('load', tryExisting);
        }
    });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
