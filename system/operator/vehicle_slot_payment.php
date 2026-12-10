<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
$user = current_user();
ensure_vehicle_subscription_schema();

$module = input('module', 'vehicle');
if (!isset(OPERATOR_PACKAGE_MODULES[$module])) {
    $module = 'vehicle';
}
$modMeta = OPERATOR_PACKAGE_MODULES[$module];
$quota   = operator_module_quota($opId, $module);
$unitFee = VEHICLE_SLOT_MONTHLY_FEE; // Rs. 1,000 per extra listing / month

// Use SuperAdmin's Khalti account (site_settings) FIRST so monthly package fees go to SuperAdmin.
// Falls back to operator key only if SuperAdmin hasn't configured a key yet.
$khaltiTarget = null;
$adminCreds = khalti_resolve_credentials(null);
if (trim((string) $adminCreds['secret']) === '') {
    $khaltiTarget = $op;
    $opCreds = khalti_resolve_credentials($khaltiTarget);
    if (trim((string) $opCreds['secret']) === '') {
        $fallbackOp = db_one("SELECT khalti_secret_key, khalti_public_key, khalti_mode FROM operators WHERE khalti_secret_key IS NOT NULL AND khalti_secret_key <> '' ORDER BY id ASC LIMIT 1");
        if ($fallbackOp) {
            $khaltiTarget = $fallbackOp;
        }
    }
}

if (is_post() && input('action') === 'initiate_slot_payment') {
    csrf_verify();
    $postMod = input('module', $module);
    if (!isset(OPERATOR_PACKAGE_MODULES[$postMod])) {
        $postMod = 'vehicle';
    }
    $postMeta = OPERATOR_PACKAGE_MODULES[$postMod];
    $slots = max(1, min(10, input_int('slots', 1)));
    $totalAmt = (float) ($slots * $unitFee);
    $amountPaisa = (int) round($totalAmt * 100);

    db_exec(
        "INSERT INTO operator_vehicle_subscriptions (operator_id, module_type, slots_added, amount, payment_method, payment_status, created_at)
         VALUES (?,?,?,?,'khalti','pending',?)",
        [$opId, $postMod, $slots, $totalAmt, now()]
    );
    $subId = (int) db()->lastInsertId();
    $orderId = 'SLOT-' . strtoupper($postMod) . '-' . $subId . '-' . time();

    $adminUser = db_one("SELECT full_name, email, phone FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1");
    $payload = [
        'return_url'          => absolute_url('operator/vehicle_slot_callback.php?sub_id=' . $subId),
        'website_url'         => rtrim(absolute_url(''), '/'),
        'amount'              => $amountPaisa,
        'purchase_order_id'   => $orderId,
        'purchase_order_name' => "Gantabya Monthly {$postMeta['label']} Package (+{$slots} slot" . ($slots > 1 ? 's' : '') . ')',
        'customer_info'       => [
            'name'  => 'SuperAdmin (' . setting('site_name', APP_NAME) . ')',
            'email' => ($adminUser['email'] ?? '') ?: setting('support_email', 'admin@gantabya.test'),
            'phone' => ($adminUser['phone'] ?? '') ?: '9800000000',
        ],
    ];

    $res = khalti_api_post('initiate/', $payload, $khaltiTarget);
    if ($res['ok'] && !empty($res['data']['payment_url']) && !empty($res['data']['pidx'])) {
        db_exec('UPDATE operator_vehicle_subscriptions SET payment_ref = ? WHERE id = ?', [$res['data']['pidx'], $subId]);
        header('Location: ' . $res['data']['payment_url']);
        exit;
    }

    db_exec("UPDATE operator_vehicle_subscriptions SET payment_status = 'failed' WHERE id = ?", [$subId]);
    flash('error', 'Could not start Khalti payment: ' . ($res['error'] ?: 'Check Khalti API configuration.'));
    redirect('operator/vehicle_slot_payment.php');
}

$history = db_all(
    'SELECT * FROM operator_vehicle_subscriptions WHERE operator_id = ? ORDER BY created_at DESC LIMIT 20',
    [$opId]
);

$pageTitle     = 'Vehicle Monthly Package';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head row between" style="align-items:flex-end;flex-wrap:wrap;gap:12px">
    <div>
        <div class="dash-crumb"><i class="fa-solid fa-crown"></i> <span>/</span> <a href="<?= e(url($modMeta['url'])) ?>" style="color:inherit;text-decoration:none"><?= e($modMeta['label']) ?></a> <span>/</span> <span>Monthly Package</span></div>
        <h1>Fleet &amp; Routes Monthly Listing Package</h1>
        <p>Your first <strong><?= OPERATOR_FREE_VEHICLES ?> listings</strong> in each Fleet &amp; Routes module are free. Each additional listing costs <strong><?= e(npr($unitFee)) ?> / month</strong>.</p>
    </div>
    <a class="btn btn-sm" href="<?= e(url($modMeta['url'])) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to <?= e($modMeta['label']) ?></a>
</div>

<div class="grid grid-2" style="gap:20px;align-items:start">
    <section class="card">
        <h2 style="margin-top:0;display:flex;align-items:center;gap:8px">
            <i class="fa-solid fa-crown" style="color:#d97706"></i> Add Monthly Listing Slot(s)
        </h2>
        <div style="background:#f6fbf8;border:1px solid #d5e8dd;border-radius:14px;padding:14px 16px;margin-bottom:16px">
            <div class="row between" style="margin-bottom:6px">
                <span class="muted">Selected Module</span>
                <strong><?= e($modMeta['label']) ?></strong>
            </div>
            <div class="row between" style="margin-bottom:6px">
                <span class="muted">Current Usage</span>
                <strong><?= $quota['used'] ?> / <?= $quota['max_allowed'] ?> listings</strong>
            </div>
            <div class="row between" style="margin-bottom:6px">
                <span class="muted">Included Free</span>
                <strong><?= $quota['free_limit'] ?> Free</strong>
            </div>
            <div class="row between">
                <span class="muted">Active Paid Monthly Slots</span>
                <strong style="color:var(--brand)"><?= $quota['paid_slots'] ?> Slot<?= $quota['paid_slots'] === 1 ? '' : 's' ?></strong>
            </div>
        </div>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="initiate_slot_payment">
            <div class="field">
                <label for="pkg_module">Fleet &amp; Routes Category</label>
                <select id="pkg_module" name="module" onchange="window.location='<?= e(url('operator/vehicle_slot_payment.php?module=')) ?>'+encodeURIComponent(this.value)">
                    <?php foreach (OPERATOR_PACKAGE_MODULES as $mKey => $mInfo): ?>
                        <option value="<?= e($mKey) ?>" <?= $mKey === $module ? 'selected' : '' ?>><?= e($mInfo['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="slot_count">Number of Extra Listing Slots (30 Days each)</label>
                <select id="slot_count" name="slots">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <option value="<?= $i ?>">+<?= $i ?> <?= e(ucfirst($modMeta['singular'])) ?> Slot<?= $i > 1 ? 's' : '' ?> — <?= e(npr($i * $unitFee)) ?> / month</option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="row between" style="padding:12px 14px;background:#fafcfb;border:1px solid #e4ece7;border-radius:12px;margin-bottom:16px">
                <span>Total Monthly Package Fee</span>
                <strong id="vslot-total" style="font-size:1.2rem;color:var(--brand-dark)"><?= e(npr($unitFee)) ?></strong>
            </div>
            <button type="submit" class="btn btn-primary btn-block" style="padding:12px;border-radius:12px;font-size:.96rem;background:#5c2d91;border-color:#5c2d91">
                <i class="fa-solid fa-wallet"></i> Pay with Khalti &amp; Submit for Approval
            </button>
            <p class="hint" style="margin:10px 0 0;text-align:center">After Khalti payment, SuperAdmin approves and activates your 30-day vehicle slot(s).</p>
        </form>
    </section>

    <section class="card">
        <h2 style="margin-top:0">Package Payment History</h2>
        <?php if (!$history): ?>
            <div class="empty" style="padding:32px 12px">
                <i class="fa-regular fa-credit-card" style="font-size:1.8rem;color:var(--brand);margin-bottom:8px;display:block"></i>
                <p style="margin:0">No monthly vehicle packages purchased yet.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Package</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Valid Until</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($history as $h):
                        $hm = OPERATOR_PACKAGE_MODULES[$h['module_type'] ?? 'vehicle'] ?? OPERATOR_PACKAGE_MODULES['vehicle'];
                    ?>
                        <tr>
                            <td>
                                <strong>+<?= (int) $h['slots_added'] ?> <?= e($hm['label']) ?></strong><br>
                                <small class="muted"><?= e(fmt_datetime($h['created_at'])) ?></small>
                            </td>
                            <td><strong><?= e(npr((float) $h['amount'])) ?></strong></td>
                            <td>
                                <?php if ($h['payment_status'] === 'paid'): ?>
                                    <span class="badge badge-ok">Paid</span>
                                    <?php $appSt = $h['approval_status'] ?? 'pending'; ?>
                                    <div style="margin-top:4px">
                                        <?php if ($appSt === 'approved'): ?>
                                            <small style="color:#15803d;font-weight:700">Active (Auto-terminates on expiry)</small>
                                        <?php elseif ($appSt === 'expired'): ?>
                                            <small style="color:#b91c1c;font-weight:700">Expired — Renew Required</small>
                                        <?php elseif ($appSt === 'rejected'): ?>
                                            <small style="color:#b91c1c;font-weight:700">Rejected by Admin</small>
                                        <?php else: ?>
                                            <small style="color:#b45309;font-weight:700">Awaiting Admin Approval</small>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($h['payment_status'] === 'failed'): ?>
                                    <span class="badge badge-bad">Failed</span>
                                <?php else: ?>
                                    <span class="badge badge-warn">Unpaid</span>
                                <?php endif; ?>
                            </td>
                            <td><?= !empty($h['valid_until']) ? e(fmt_date($h['valid_until'])) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    var sel = document.getElementById('slot_count');
    var out = document.getElementById('vslot-total');
    var unit = <?= (int) $unitFee ?>;
    if (!sel || !out) return;
    sel.addEventListener('change', function () {
        var n = parseInt(sel.value || '1', 10) || 1;
        out.textContent = 'Rs. ' + (n * unit).toLocaleString('en-IN');
    });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
