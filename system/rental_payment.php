<?php
/**
 * Rental Payment Checkout (Advance 25% or Full 100% Payment via Operator's Khalti ePayment v2 API).
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
$reqId = input_int('id');

$rq = db_one(
    "SELECT rr.*, o.organization_name, o.user_id AS operator_user_id, o.khalti_mode, o.khalti_secret_key,
            rv.rate_per_day, rv.rate_per_hour
     FROM rental_requests rr
     LEFT JOIN operators o ON o.id = rr.operator_id
     LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
     WHERE rr.id = ? AND rr.passenger_id = ?",
    [$reqId, $user['id']]
);

if (!$rq) {
    http_response_code(404);
    render_error('Rental request not found', 'We could not find that rental request in your account.');
}
if (($rq['payment_status'] ?? 'unpaid') === 'paid') {
    flash('info', 'Full payment for this rental request has already been completed.');
    redirect('rentals.php#my-rental-requests');
}

$isRemaining = (($rq['payment_status'] ?? 'unpaid') === 'partial');

$rD = (int) ($rq['days'] ?? 0);
$rH = (int) ($rq['hours'] ?? 0);
if ($rD === 0 && $rH === 0) {
    $rD = max(1, (int) ($rq['duration_value'] ?? 1));
}
$durParts = [];
if ($rD > 0) $durParts[] = $rD . ' day' . ($rD > 1 ? 's' : '');
if ($rH > 0) $durParts[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
$durDisplay = implode(', ', $durParts);

$totalAmount = (float) $rq['total_amount'];
if ($totalAmount <= 0) {
    $rateDay = (int) ($rq['rate_per_day'] ?? 8000);
    $rateHr  = (int) ($rq['rate_per_hour'] ?: round($rateDay / 8));
    $totalAmount = (float) ($rD * $rateDay + $rH * $rateHr);
}
$alreadyPaid     = $isRemaining ? (float) ($rq['paid_amount'] ?? 0) : 0.0;
$remainingAmount = max(0, round($totalAmount - $alreadyPaid, 2));
$advanceAmount   = round($totalAmount * 0.25, 0);
if ($advanceAmount < 10) {
    $advanceAmount = $totalAmount;
}

$opCreds     = ['khalti_mode' => $rq['khalti_mode'] ?? 'sandbox', 'khalti_secret_key' => $rq['khalti_secret_key'] ?? ''];
$khaltiCreds = khalti_resolve_credentials($opCreds);
$khaltiReady = $khaltiCreds['secret'] !== '';

if (is_post()) {
    csrf_verify();
    $plan   = $isRemaining ? 'full' : (input('payment_plan') === 'advance' ? 'advance' : 'full');
    $method = input('payment_method', 'khalti');
    $payAmt = $isRemaining ? $remainingAmount : ($plan === 'advance' ? $advanceAmount : $totalAmount);

    if ($method === 'later' && !$isRemaining) {
        db_exec(
            "UPDATE rental_requests SET payment_plan = ?, payable_amount = ?, payment_method = 'counter', payment_status = 'unpaid' WHERE id = ? AND passenger_id = ?",
            [$plan, $payAmt, $reqId, $user['id']]
        );
        flash('info', 'Rental request sent to ' . ($rq['organization_name'] ?: 'the operator') . ' for manual confirmation.');
        redirect('rentals.php#my-rental-requests');
    }

    if (!$khaltiReady) {
        flash('error', ($rq['organization_name'] ?: 'This operator') . ' has not configured their Khalti Secret Key yet.');
        redirect('rental_payment.php?id=' . $reqId);
    }

    $orderId   = 'RENT-' . $reqId;
    $planLabel = $isRemaining ? 'Remaining Balance' : ($plan === 'advance' ? '25% Advance' : 'Full Payment');
    $res = khalti_api_post('initiate/', [
        'return_url'          => absolute_url('rental_khalti_callback.php'),
        'website_url'         => absolute_url('rentals.php'),
        'amount'              => (int) round($payAmt * 100),
        'purchase_order_id'   => $orderId,
        'purchase_order_name' => ($rq['organization_name'] ?: 'Gantabya') . " Rental ({$planLabel}): {$rq['vehicle_type']}",
        'customer_info'       => [
            'name'  => $rq['full_name'],
            'email' => $user['email'],
            'phone' => $rq['phone'],
        ],
    ], $opCreds);

    if (!$res['ok'] || empty($res['data']['pidx']) || empty($res['data']['payment_url'])) {
        $msg = $res['error'] ?: 'Could not initiate Khalti payment.';
        audit('rental_khalti_initiate_failed', 'rental', $reqId, $msg);
        flash('error', 'Khalti initiation failed: ' . $msg);
        redirect('rental_payment.php?id=' . $reqId);
    }

    $pidx = (string) $res['data']['pidx'];
    db_exec(
        "UPDATE rental_requests
         SET total_amount = ?, payment_plan = ?, payable_amount = ?, payment_method = 'khalti', payment_ref = ?
         WHERE id = ? AND passenger_id = ?",
        [$totalAmount, $plan, $payAmt, mb_substr($pidx, 0, 80), $reqId, $user['id']]
    );
    audit('rental_khalti_initiated', 'rental', $reqId, "{$orderId} ({$plan}) pidx={$pidx}");

    header('Location: ' . $res['data']['payment_url']);
    exit;
}

$pageTitle      = 'Rental Payment';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Rental Services</span> <span>/</span> <span><?= $isRemaining ? 'Pay Remaining Balance' : 'Payment' ?></span></div>
    <h1><?= $isRemaining ? 'Pay Remaining Rental Balance' : 'Complete Rental Payment' ?></h1>
    <p>
        <?php if ($isRemaining): ?>
            You have already paid <strong><?= e(npr($alreadyPaid)) ?></strong> (25% Advance). Pay the remaining <strong><?= e(npr($remainingAmount)) ?></strong> to <strong><?= e($rq['organization_name'] ?: 'the operator') ?></strong> via Khalti.
        <?php else: ?>
            Pay <strong><?= e($rq['organization_name'] ?: 'the operator') ?></strong> directly via Khalti — choose <strong>25% Advance</strong> or <strong>Full Payment</strong>.
        <?php endif; ?>
    </p>
</div>

<div class="grid grid-side">
    <section class="card">
        <h2><?= $isRemaining ? 'Remaining Balance Payment' : '1. Choose Payment Plan' ?></h2>
        <?php if ($khaltiReady && $khaltiCreds['mode'] === 'sandbox'): ?>
            <div class="alert alert-info" style="font-size:.85rem">
                <i class="fa-solid fa-shield-halved"></i> Khalti is using <strong><?= $khaltiCreds['source'] === 'operator' ? e($rq['organization_name']) . "'s" : 'platform' ?> Sandbox API</strong> (<code>dev.khalti.com</code>). Test MPIN: <code>1111</code>, OTP: <code>987654</code>.
            </div>
        <?php elseif (!$khaltiReady): ?>
            <div class="alert alert-warn" style="font-size:.85rem">
                <i class="fa-solid fa-circle-info"></i> This operator has not added their Khalti API key yet. You can submit for manual approval below.
            </div>
        <?php endif; ?>

        <form method="post" id="rentalPayForm">
            <?= csrf_field() ?>
            <?php if ($isRemaining): ?>
                <input type="hidden" name="payment_plan" value="full">
                <input type="hidden" name="payment_method" value="khalti">
                <div class="summary-box" style="background:#f0fdf4;border-color:#bbf7d0;margin-bottom:18px">
                    <div class="row between" style="margin-bottom:6px"><span>Total Rental Amount</span><strong><?= e(npr($totalAmount)) ?></strong></div>
                    <div class="row between" style="margin-bottom:6px;color:#15803d"><span>Advance Already Paid</span><strong>- <?= e(npr($alreadyPaid)) ?></strong></div>
                    <div class="row between" style="padding-top:8px;border-top:1px dashed #86efac;font-size:1.05rem;color:var(--brand-dark)">
                        <strong>Remaining Balance Due</strong><strong><?= e(npr($remainingAmount)) ?></strong>
                    </div>
                </div>
                <div class="row between" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line);flex-wrap:wrap;gap:12px">
                    <a class="btn" href="<?= e(url('rentals.php#my-rental-requests')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back</a>
                    <button class="btn btn-solid-pill" type="submit" style="padding:12px 26px" <?= !$khaltiReady ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-lock"></i> Pay Remaining <?= e(npr($remainingAmount)) ?> with Khalti
                    </button>
                </div>
            <?php else: ?>
            <div class="pay-grid" style="margin-bottom:18px">
                <label class="pay-option">
                    <input type="radio" name="payment_plan" value="advance" checked data-plan-amt="<?= (int) $advanceAmount ?>">
                    <span class="pay-ic" style="color:#0369a1;background:#e0f2fe"><i class="fa-solid fa-percent"></i></span>
                    <span class="pay-text">
                        <strong>Advance Payment (25%)</strong>
                        <small>Pay <?= e(npr($advanceAmount)) ?> now · Remaining <?= e(npr($totalAmount - $advanceAmount)) ?> on trip day</small>
                    </span>
                    <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                </label>

                <label class="pay-option">
                    <input type="radio" name="payment_plan" value="full" data-plan-amt="<?= (int) $totalAmount ?>">
                    <span class="pay-ic" style="color:#15803d;background:#dcfce7"><i class="fa-solid fa-circle-check"></i></span>
                    <span class="pay-text">
                        <strong>Full Payment (100%)</strong>
                        <small>Pay complete <?= e(npr($totalAmount)) ?> now · Nothing due later</small>
                    </span>
                    <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                </label>
            </div>

            <h2>2. Payment Method</h2>
            <div class="pay-grid">
                <label class="pay-option">
                    <input type="radio" name="payment_method" value="khalti" <?= $khaltiReady ? 'checked' : 'disabled' ?>>
                    <span class="pay-ic" style="color:#5c2d91;background:#f3ebff"><i class="fa-solid fa-wallet"></i></span>
                    <span class="pay-text">
                        <strong>Pay with Khalti</strong>
                        <small><?= $khaltiReady ? 'Instant verification & auto-approved rental' : 'Not configured by operator' ?></small>
                    </span>
                    <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                </label>

                <label class="pay-option">
                    <input type="radio" name="payment_method" value="later" <?= !$khaltiReady ? 'checked' : '' ?>>
                    <span class="pay-ic" style="color:#b45309;background:#fef3c7"><i class="fa-solid fa-handshake"></i></span>
                    <span class="pay-text">
                        <strong>Pay Directly to Operator</strong>
                        <small>Pending until operator approves manually</small>
                    </span>
                    <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                </label>
            </div>

            <div class="row between" style="margin-top:20px;padding-top:16px;border-top:1px solid var(--line);flex-wrap:wrap;gap:12px">
                <div>
                    <small class="muted" id="payNowLabel">Payable Now (25% Advance)</small>
                    <div id="payNowAmt" style="font-size:1.45rem;font-weight:800;color:var(--brand-dark)"><?= e(npr($advanceAmount)) ?></div>
                </div>
                <button class="btn btn-solid-pill" type="submit" id="rentalPayBtn" style="padding:12px 26px"></button>
            </div>
            <?php endif; ?>
        </form>
    </section>

    <aside class="card">
        <h3>Rental Summary</h3>
        <table class="table">
            <tr><th>Reference</th><td class="ref">RENT-<?= (int) $rq['id'] ?></td></tr>
            <tr><th>Vehicle</th><td><strong><?= e($rq['vehicle_type']) ?></strong></td></tr>
            <tr><th>Operator</th><td><?= e($rq['organization_name'] ?: 'Gantabya Partner') ?></td></tr>
            <tr><th>Driver Option</th><td><span class="tag"><?= e(($rq['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver') ?></span></td></tr>
            <tr><th>Route</th><td><?= e($rq['pickup']) ?> → <?= e($rq['destination']) ?></td></tr>
            <tr><th>Start Date</th><td><?= e(fmt_date($rq['travel_date'])) ?></td></tr>
            <tr><th>Duration</th><td><strong><?= e($durDisplay) ?></strong></td></tr>
            <tr><th>Total Amount</th><td><strong><?= e(npr($totalAmount)) ?></strong></td></tr>
            <tr><th>Passenger</th><td><?= e($rq['full_name']) ?><br><small class="muted"><?= e($rq['phone']) ?></small></td></tr>
        </table>
    </aside>
</div>

<script>
(function () {
    var planRadios = document.querySelectorAll('input[name="payment_plan"]');
    var methRadios = document.querySelectorAll('input[name="payment_method"]');
    var lbl = document.getElementById('payNowLabel');
    var amtEl = document.getElementById('payNowAmt');
    var btn = document.getElementById('rentalPayBtn');

    function syncPayUi() {
        var plan = document.querySelector('input[name="payment_plan"]:checked');
        var meth = document.querySelector('input[name="payment_method"]:checked');
        var isAdv = plan && plan.value === 'advance';
        var amt   = plan ? parseInt(plan.getAttribute('data-plan-amt'), 10) : 0;
        var formatted = 'Rs. ' + amt.toLocaleString('en-IN');
        if (lbl) lbl.textContent = isAdv ? 'Payable Now (25% Advance)' : 'Payable Now (Full Payment)';
        if (amtEl) amtEl.textContent = formatted;
        if (btn) {
            if (meth && meth.value === 'later') {
                btn.innerHTML = '<i class="fa-regular fa-paper-plane"></i> Confirm Without Online Payment';
            } else {
                btn.innerHTML = '<i class="fa-solid fa-lock"></i> Pay ' + formatted + ' with Khalti';
            }
        }
    }
    planRadios.forEach(function (r) { r.addEventListener('change', syncPayUi); });
    methRadios.forEach(function (r) { r.addEventListener('change', syncPayUi); });
    syncPayUi();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
