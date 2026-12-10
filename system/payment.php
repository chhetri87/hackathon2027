<?php
/**
 * Per-Operator Payment Checkout:
 *  - Khalti ePayment v2 API (uses the bus operator's own Khalti key -> instant auto-approval)
 *  - eSewa QR (shows the operator's uploaded eSewa QR + accepts txn ref / receipt screenshot)
 *  - Bank / Fonepay QR (shows the operator's uploaded Bank QR + accepts txn ref / receipt screenshot)
 *  - Pay at Counter / Bus (operator manual approval)
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/qrcode.php';

$user = require_login('passenger');
expire_holds();

// Auto-add payment columns on existing DBs
foreach ([
    "ALTER TABLE bookings ADD COLUMN payment_method VARCHAR(30) NULL",
    "ALTER TABLE bookings ADD COLUMN payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid'",
    "ALTER TABLE bookings ADD COLUMN payment_ref VARCHAR(80) NULL",
    "ALTER TABLE bookings ADD COLUMN payment_proof VARCHAR(255) NULL",
    "ALTER TABLE bookings ADD COLUMN paid_at DATETIME NULL",
    "ALTER TABLE operators ADD COLUMN khalti_mode ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox'",
    "ALTER TABLE operators ADD COLUMN khalti_secret_key VARCHAR(160) NULL",
    "ALTER TABLE operators ADD COLUMN esewa_id VARCHAR(60) NULL",
    "ALTER TABLE operators ADD COLUMN esewa_qr VARCHAR(255) NULL",
    "ALTER TABLE operators ADD COLUMN esewa_qr_payload TEXT NULL",
    "ALTER TABLE operators ADD COLUMN bank_details VARCHAR(255) NULL",
    "ALTER TABLE operators ADD COLUMN bank_qr VARCHAR(255) NULL",
    "ALTER TABLE operators ADD COLUMN bank_qr_payload TEXT NULL",
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {}
}

$ref = mb_substr(input('ref'), 0, 20);
$b = db_one(
    "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination,
            bu.bus_name, bu.registration_number,
            o.organization_name, o.user_id AS operator_user_id,
            o.khalti_mode, o.khalti_secret_key,
            o.esewa_id, o.esewa_qr, o.esewa_qr_payload,
            o.bank_details, o.bank_qr, o.bank_qr_payload
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);

if (!$b) {
    http_response_code(404);
    render_error('Booking not found', 'We could not find that booking in your account.');
}
if ($b['status'] === 'approved' || $b['status'] === 'completed') {
    redirect('ticket.php?ref=' . urlencode($b['booking_reference']));
}
if ($b['status'] !== 'pending') {
    flash('warn', 'This booking is ' . $b['status'] . ' and cannot be paid.');
    redirect('booking.php?ref=' . urlencode($b['booking_reference']));
}
if (has_departed($b['travel_date'], $b['departure_time'])) {
    flash('error', 'Booking is closed because this vehicle has already departed.');
    redirect('booking.php?ref=' . urlencode($b['booking_reference']));
}

$opCreds     = ['khalti_mode' => $b['khalti_mode'], 'khalti_secret_key' => $b['khalti_secret_key']];
$khaltiCreds = khalti_resolve_credentials($opCreds);
$khaltiReady = $khaltiCreds['secret'] !== '';
$hasEsewa    = !empty($b['esewa_qr']) || !empty($b['esewa_id']) || !empty($b['esewa_qr_payload']);
$hasBank     = !empty($b['bank_qr']) || !empty($b['bank_details']) || !empty($b['bank_qr_payload']);

if (is_post()) {
    csrf_verify();
    $method = input('payment_method');

    if ($method === 'counter') {
        db_exec("UPDATE bookings SET payment_method = 'counter', payment_status = 'unpaid' WHERE id = ? AND status = 'pending'", [$b['id']]);
        flash('info', 'Request sent to ' . $b['organization_name'] . ' for approval. Pay at the counter or on the bus.');
        redirect('booking.php?ref=' . urlencode($ref));
    }

    if ($method === 'esewa_qr' || $method === 'bank_qr') {
        $txnRef = mb_substr(input('txn_ref'), 0, 80);
        $proofPath = null;
        if (!empty($_FILES['payment_proof']['name']) && $_FILES['payment_proof']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['payment_proof'];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024) {
                flash('error', 'Payment screenshot must be under 3 MB.');
                redirect('payment.php?ref=' . urlencode($ref));
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($file['tmp_name']);
            $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($map[$mime])) {
                flash('error', 'Receipt screenshot must be PNG, JPG, or WEBP.');
                redirect('payment.php?ref=' . urlencode($ref));
            }
            $dir = __DIR__ . '/assets/uploads/receipts';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $fname = 'proof_' . (int) $b['id'] . '_' . time() . '.' . $map[$mime];
            if (move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
                $proofPath = 'assets/uploads/receipts/' . $fname;
            }
        }
        if ($txnRef === '' && !$proofPath) {
            flash('error', 'Please enter the transaction reference or upload your payment screenshot.');
            redirect('payment.php?ref=' . urlencode($ref));
        }
        db_exec(
            "UPDATE bookings SET payment_method = ?, payment_ref = ?, payment_proof = ? WHERE id = ? AND status = 'pending'",
            [$method, $txnRef ?: null, $proofPath, $b['id']]
        );
        $label = $method === 'esewa_qr' ? 'eSewa QR' : 'Bank / Fonepay QR';
        notify((int) $b['operator_user_id'], "{$label} payment submitted",
            "{$b['booking_reference']} submitted {$label} payment proof" . ($txnRef ? " (Ref: {$txnRef})" : '') . '. Review and approve.',
            'operator/bookings.php?status=pending');
        audit('qr_payment_submitted', 'booking', (int) $b['id'], "{$b['booking_reference']} via {$label}");
        flash('success', "{$label} payment proof sent to {$b['organization_name']}! Your ticket will be issued once they confirm receipt.");
        redirect('booking.php?ref=' . urlencode($ref));
    }

    if ($method !== 'khalti') {
        flash('error', 'Please select a valid payment method.');
        redirect('payment.php?ref=' . urlencode($ref));
    }
    if (!$khaltiReady) {
        flash('error', $b['organization_name'] . ' has not configured their Khalti Secret Key yet.');
        redirect('payment.php?ref=' . urlencode($ref));
    }

    $board = $b['boarding_point'] ?: $b['source'];
    $drop  = $b['dropping_point'] ?: $b['destination'];
    $amountPaisa = (int) round(((float) $b['total_fare']) * 100);

    $res = khalti_api_post('initiate/', [
        'return_url'          => absolute_url('khalti_callback.php'),
        'website_url'         => absolute_url('index.php'),
        'amount'              => $amountPaisa,
        'purchase_order_id'   => $b['booking_reference'],
        'purchase_order_name' => $b['organization_name'] . " Ticket: {$board} to {$drop}",
        'customer_info'       => [
            'name'  => $b['contact_name'],
            'email' => $user['email'],
            'phone' => $b['contact_phone'],
        ],
    ], $opCreds);

    if (!$res['ok'] || empty($res['data']['pidx']) || empty($res['data']['payment_url'])) {
        $msg = $res['error'] ?: 'Could not initiate Khalti payment.';
        audit('khalti_initiate_failed', 'booking', (int) $b['id'], $msg);
        flash('error', 'Khalti initiation failed: ' . $msg);
        redirect('payment.php?ref=' . urlencode($ref));
    }

    $pidx = (string) $res['data']['pidx'];
    db_exec(
        "UPDATE bookings SET payment_method = 'khalti', payment_ref = ? WHERE id = ? AND status = 'pending'",
        [mb_substr($pidx, 0, 80), $b['id']]
    );
    audit('khalti_initiated', 'booking', (int) $b['id'], "{$b['booking_reference']} pidx={$pidx} ({$khaltiCreds['source']})");

    header('Location: ' . $res['data']['payment_url']);
    exit;
}

$defaultMethod = $khaltiReady ? 'khalti' : 'counter';
$seats = booking_seat_labels((int) $b['id']);

// True Dynamic EMVCo / NepalQR codes (Tag 01=12, Tag 54=exact fare, valid CRC-16)
// Works natively in eSewa, Khalti, Fonepay, and all Nepali mobile banking apps!
$dynamicEsewaQrSvg = null;
if (emvco_is_valid($b['esewa_qr_payload'] ?? '')) {
    $dynPayload = emvco_with_amount((string) $b['esewa_qr_payload'], (float) $b['total_fare']);
    if ($dynPayload) {
        try {
            $dynamicEsewaQrSvg = QrCode::svg($dynPayload, 204, '#15803d');
        } catch (Throwable $ignored) {}
    }
}

$dynamicBankQrSvg = null;
if (emvco_is_valid($b['bank_qr_payload'] ?? '')) {
    $dynBankPayload = emvco_with_amount((string) $b['bank_qr_payload'], (float) $b['total_fare']);
    if ($dynBankPayload) {
        try {
            $dynamicBankQrSvg = QrCode::svg($dynBankPayload, 204, '#0369a1');
        } catch (Throwable $ignored) {}
    }
}

$pageTitle      = 'Complete Payment';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Payment</span></div>
    <h1>Pay <?= e($b['organization_name']) ?></h1>
    <p>Payment goes directly to <strong><?= e($b['organization_name']) ?></strong> for booking <strong class="ref"><?= e($b['booking_reference']) ?></strong>.</p>
</div>

<div class="grid grid-side">
    <section class="card">
        <h2>Select Payment Method</h2>
        <?php if ($khaltiReady && $khaltiCreds['mode'] === 'sandbox'): ?>
            <div class="alert alert-info" style="font-size:.85rem">
                <i class="fa-solid fa-shield-halved"></i> Khalti is using <strong><?= $khaltiCreds['source'] === 'operator' ? e($b['organization_name']) . "'s" : 'platform' ?> Sandbox API</strong> (<code>dev.khalti.com</code>). Test MPIN: <code>1111</code>, OTP: <code>987654</code>.
            </div>
        <?php elseif (!$khaltiReady): ?>
            <div class="alert alert-warn" style="font-size:.85rem">
                <i class="fa-solid fa-circle-info"></i> <strong><?= e($b['organization_name']) ?></strong> has not added their Khalti API key yet. You can pay at the counter / bus.
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" id="payForm">
            <?= csrf_field() ?>
            <div class="pay-grid">
                <label class="pay-option">
                    <input type="radio" name="payment_method" value="khalti" <?= $defaultMethod === 'khalti' ? 'checked' : '' ?> <?= !$khaltiReady ? 'disabled' : '' ?>>
                    <span class="pay-ic" style="color:#5c2d91;background:#f3ebff"><i class="fa-solid fa-wallet"></i></span>
                    <span class="pay-text">
                        <strong>Pay with Khalti</strong>
                        <small><?= $khaltiReady ? 'Instant verification & auto-approved ticket' : 'Not configured by operator' ?></small>
                    </span>
                    <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                </label>

                <label class="pay-option">
                    <input type="radio" name="payment_method" value="counter" <?= $defaultMethod === 'counter' ? 'checked' : '' ?>>
                    <span class="pay-ic" style="color:#b45309;background:#fef3c7"><i class="fa-solid fa-money-bill-wave"></i></span>
                    <span class="pay-text">
                        <strong>Pay at Counter / Bus</strong>
                        <small>Pending until operator approves manually</small>
                    </span>
                    <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                </label>
            </div>

            <!-- Dynamic QR Payment Box (shown when eSewa QR or Bank QR is selected) -->
            <div id="qrPayPanel" class="summary-box" style="margin-top:16px;display:none">
                <div class="grid grid-2" style="align-items:center">
                    <div style="text-align:center">
                        <div id="qrEsewaBox" style="display:none">
                            <?php if ($dynamicEsewaQrSvg): ?>
                                <div id="esewaDynWrap" style="display:inline-block;background:#fff;padding:10px;border-radius:14px;border:1.5px solid #bbf7d0">
                                    <?= $dynamicEsewaQrSvg ?>
                                    <div style="font-size:.76rem;color:#15803d;font-weight:700;margin-top:4px">
                                        <i class="fa-solid fa-bolt"></i> Auto-filled: <?= e(npr($b['total_fare'])) ?> (NepalQR)
                                    </div>
                                </div>
                                <?php if (!empty($b['esewa_qr'])): ?>
                                    <div id="esewaStaticWrap" style="display:none">
                                        <img src="<?= e(url($b['esewa_qr'])) ?>" alt="Static eSewa QR" style="max-width:200px;max-height:200px;border-radius:12px;border:1px solid var(--line);background:#fff;padding:6px">
                                    </div>
                                    <div style="margin-top:6px">
                                        <button type="button" class="link-btn" style="font-size:.78rem" onclick="var d=document.getElementById('esewaDynWrap'),s=document.getElementById('esewaStaticWrap');if(s.style.display==='none'){d.style.display='none';s.style.display='inline-block';this.textContent='Switch to Auto-Amount QR';}else{s.style.display='none';d.style.display='inline-block';this.textContent='Switch to Uploaded Static QR';}">Switch to Uploaded Static QR</button>
                                    </div>
                                <?php endif; ?>
                            <?php elseif (!empty($b['esewa_qr'])): ?>
                                <img src="<?= e(url($b['esewa_qr'])) ?>" alt="eSewa QR" style="max-width:200px;max-height:200px;border-radius:12px;border:1px solid var(--line);background:#fff;padding:6px">
                                <?php if ($dynamicBankQrSvg): ?>
                                    <div style="margin-top:6px;font-size:.78rem;color:#0369a1">
                                        <i class="fa-solid fa-circle-info"></i> Tip: Select <strong>Bank / Fonepay QR</strong> to scan with eSewa and auto-fill <?= e(npr($b['total_fare'])) ?>.
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (!empty($b['esewa_id'])): ?>
                                <div style="margin-top:6px;font-size:.88rem"><strong>eSewa ID:</strong> <?= e($b['esewa_id']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div id="qrBankBox" style="display:none">
                            <?php if ($dynamicBankQrSvg): ?>
                                <div id="bankDynWrap" style="display:inline-block;background:#fff;padding:10px;border-radius:14px;border:1.5px solid #bae6fd">
                                    <?= $dynamicBankQrSvg ?>
                                    <div style="font-size:.76rem;color:#0369a1;font-weight:700;margin-top:4px">
                                        <i class="fa-solid fa-bolt"></i> Auto-filled: <?= e(npr($b['total_fare'])) ?> (Works in eSewa &amp; Banks)
                                    </div>
                                </div>
                                <?php if (!empty($b['bank_qr'])): ?>
                                    <div id="bankStaticWrap" style="display:none">
                                        <img src="<?= e(url($b['bank_qr'])) ?>" alt="Static Bank QR" style="max-width:200px;max-height:200px;border-radius:12px;border:1px solid var(--line);background:#fff;padding:6px">
                                    </div>
                                    <div style="margin-top:6px">
                                        <button type="button" class="link-btn" style="font-size:.78rem" onclick="var d=document.getElementById('bankDynWrap'),s=document.getElementById('bankStaticWrap');if(s.style.display==='none'){d.style.display='none';s.style.display='inline-block';this.textContent='Switch to Auto-Amount QR';}else{s.style.display='none';d.style.display='inline-block';this.textContent='Switch to Uploaded Static QR';}">Switch to Uploaded Static QR</button>
                                    </div>
                                <?php endif; ?>
                            <?php elseif (!empty($b['bank_qr'])): ?>
                                <img src="<?= e(url($b['bank_qr'])) ?>" alt="Bank QR" style="max-width:200px;max-height:200px;border-radius:12px;border:1px solid var(--line);background:#fff;padding:6px">
                            <?php endif; ?>
                            <?php if (!empty($b['bank_details'])): ?>
                                <div style="margin-top:6px;font-size:.88rem"><strong>Bank:</strong> <?= e($b['bank_details']) ?></div>
                            <?php endif; ?>
                        </div>
                        <small class="muted" style="display:block;margin-top:4px">Scan &amp; pay <strong><?= e(npr($b['total_fare'])) ?></strong> with remark <code><?= e($b['booking_reference']) ?></code></small>
                    </div>
                    <div>
                        <div class="field">
                            <label for="txn_ref">Transaction / Reference ID</label>
                            <input type="text" id="txn_ref" name="txn_ref" maxlength="80" placeholder="e.g. 0007ABC123">
                        </div>
                        <div class="field" style="margin-bottom:0">
                            <label for="payment_proof">Payment Screenshot <span class="hint">(optional if ref entered)</span></label>
                            <label class="file-picker-box" for="payment_proof"><i class="fa-solid fa-receipt"></i> <span data-file-name="payment_proof">Upload payment screenshot</span></label>
                            <input type="file" id="payment_proof" name="payment_proof" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row between" style="margin-top:20px;padding-top:16px;border-top:1px solid var(--line)">
                <div>
                    <small class="muted">Total Payable</small>
                    <div style="font-size:1.45rem;font-weight:800;color:var(--brand-dark)"><?= e(npr($b['total_fare'])) ?></div>
                </div>
                <button class="btn btn-solid-pill" type="submit" id="payBtn" style="padding:12px 26px"></button>
            </div>
        </form>
    </section>

    <aside class="card">
        <h3>Booking Summary</h3>
        <table class="table">
            <tr><th>Reference</th><td class="ref" style="font-size:.9rem"><?= e($b['booking_reference']) ?></td></tr>
            <tr><th>Route</th><td><?= e($b['source']) ?> → <?= e($b['destination']) ?></td></tr>
            <tr><th>Boarding / Drop</th><td><?= e($b['boarding_point'] ?: $b['source']) ?> → <?= e($b['dropping_point'] ?: $b['destination']) ?></td></tr>
            <tr><th>Departure</th><td><?= e(fmt_date($b['travel_date'])) ?><br><small><?= e(fmt_time($b['departure_time'])) ?></small></td></tr>
            <tr><th>Operator</th><td><?= e($b['organization_name']) ?><br><small><?= e($b['bus_name']) ?></small></td></tr>
            <tr><th>Seat(s)</th><td><strong><?= e($seats) ?></strong></td></tr>
            <tr><th>Passenger</th><td><?= e($b['contact_name']) ?><br><small><?= e($b['contact_phone']) ?></small></td></tr>
            <tr><th>Hold until</th><td><small style="color:var(--warn);font-weight:600"><?= e(fmt_datetime($b['hold_expires_at'])) ?></small></td></tr>
        </table>
    </aside>
</div>

<script>
(function () {
    var btn = document.getElementById('payBtn');
    var qrPanel = document.getElementById('qrPayPanel');
    var qrEsewa = document.getElementById('qrEsewaBox');
    var qrBank  = document.getElementById('qrBankBox');
    var fareText = <?= json_encode(npr($b['total_fare'])) ?>;

    function syncPayUI() {
        var sel = document.querySelector('input[name="payment_method"]:checked');
        var v = sel ? sel.value : 'counter';
        qrPanel.style.display = (v === 'esewa_qr' || v === 'bank_qr') ? 'block' : 'none';
        if (qrEsewa) { qrEsewa.style.display = v === 'esewa_qr' ? 'block' : 'none'; }
        if (qrBank)  { qrBank.style.display  = v === 'bank_qr'  ? 'block' : 'none'; }

        if (v === 'khalti') {
            btn.innerHTML = '<i class="fa-solid fa-lock"></i> Pay ' + fareText + ' with Khalti';
        } else if (v === 'esewa_qr' || v === 'bank_qr') {
            btn.innerHTML = '<i class="fa-solid fa-check"></i> Submit QR Payment Proof';
        } else {
            btn.innerHTML = '<i class="fa-regular fa-paper-plane"></i> Send Request (Pay Later)';
        }
    }
    document.querySelectorAll('input[name="payment_method"]').forEach(function (r) {
        r.addEventListener('change', syncPayUI);
    });
    syncPayUI();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
