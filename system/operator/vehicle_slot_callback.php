<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
$user = current_user();
ensure_vehicle_subscription_schema();

$subId  = input_int('sub_id');
$pidx   = trim(input('pidx'));
$status = trim(input('status'));

$sub = db_one('SELECT * FROM operator_vehicle_subscriptions WHERE id = ? AND operator_id = ?', [$subId, $opId]);
if (!$sub) {
    flash('error', 'Vehicle package order not found.');
    redirect('operator/buses.php');
}

if ($sub['payment_status'] === 'paid') {
    flash('success', 'Monthly vehicle slot is already active! You can add your vehicle now.');
    redirect('operator/buses.php');
}

if ($pidx === '') {
    $pidx = (string) ($sub['payment_ref'] ?? '');
}

if ($status !== '' && strcasecmp($status, 'Completed') !== 0) {
    db_exec("UPDATE operator_vehicle_subscriptions SET payment_status = 'failed' WHERE id = ?", [$subId]);
    flash('warn', 'Khalti payment was not completed (' . $status . '). Please try again.');
    redirect('operator/vehicle_slot_payment.php');
}

// Use SuperAdmin's Khalti account (site_settings) FIRST — matching vehicle_slot_payment.php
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

$lookup = khalti_api_post('lookup/', ['pidx' => $pidx], $khaltiTarget);
$verifiedStatus = (string) ($lookup['data']['status'] ?? '');
$verifiedPaisa  = (int) ($lookup['data']['total_amount'] ?? 0);
$expectedPaisa  = (int) round(((float) $sub['amount']) * 100);

if ($lookup['ok'] && strcasecmp($verifiedStatus, 'Completed') === 0 && $verifiedPaisa >= $expectedPaisa) {
    $txnId  = (string) ($lookup['data']['transaction_id'] ?? $pidx);
    $modKey = $sub['module_type'] ?? 'vehicle';
    $modInf = OPERATOR_PACKAGE_MODULES[$modKey] ?? OPERATOR_PACKAGE_MODULES['vehicle'];

    db_exec(
        "UPDATE operator_vehicle_subscriptions
         SET payment_status = 'paid', approval_status = 'pending', payment_ref = ?
         WHERE id = ? AND payment_status <> 'paid'",
        [$txnId, $subId]
    );
    audit('vehicle_slot_paid_pending_approval', 'subscription', $subId, "{$modInf['label']} +{$sub['slots_added']} slot(s) paid Rs. {$sub['amount']} — awaiting SuperAdmin approval");

    // Notify all SuperAdmins for approval
    foreach (db_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $adm) {
        notify((int) $adm['id'], 'Monthly Package Approval Needed',
            "{$op['organization_name']} paid " . npr((float) $sub['amount']) . " via Khalti for +{$sub['slots_added']} {$modInf['label']} slot(s). Review and approve.",
            'admin/packages.php');
    }

    notify((int) $user['id'], 'Payment Received — Pending SuperAdmin Approval',
        "Your Khalti payment of " . npr((float) $sub['amount']) . " for +{$sub['slots_added']} {$modInf['label']} slot(s) is verified and waiting for SuperAdmin approval.",
        'operator/vehicle_slot_payment.php?module=' . urlencode($modKey));

    flash('success', "Khalti payment verified! Your +{$sub['slots_added']} {$modInf['label']} monthly slot request has been sent to SuperAdmin for approval.");
    redirect('operator/vehicle_slot_payment.php?module=' . urlencode($modKey));
}

db_exec("UPDATE operator_vehicle_subscriptions SET payment_status = 'failed' WHERE id = ?", [$subId]);
flash('error', 'Could not verify Khalti payment (' . ($lookup['error'] ?: $verifiedStatus ?: 'unknown') . ').');
redirect('operator/vehicle_slot_payment.php');
