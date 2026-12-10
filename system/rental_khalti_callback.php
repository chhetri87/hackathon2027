<?php
/**
 * Khalti ePayment v2 callback for Vehicle Rentals.
 * Performs mandatory server-side verification via POST /api/v2/epayment/lookup/
 * before marking the rental request Advance-Paid (partial) or Full-Paid and auto-approving.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');

$pidx  = trim(input('pidx'));
$order = trim(input('purchase_order_id'));
$qStat = trim(input('status'));

if ($pidx === '' || !preg_match('/^RENT-(\d+)$/', $order, $m)) {
    flash('error', 'Invalid Khalti rental payment callback.');
    redirect('rentals.php');
}
$reqId = (int) $m[1];

$rq = db_one(
    "SELECT rr.*, o.organization_name, o.user_id AS operator_user_id, o.khalti_mode, o.khalti_secret_key
     FROM rental_requests rr
     LEFT JOIN operators o ON o.id = rr.operator_id
     WHERE rr.id = ? AND rr.passenger_id = ?",
    [$reqId, $user['id']]
);

if (!$rq) {
    flash('error', 'Rental request not found in your account.');
    redirect('rentals.php');
}
if ($qStat === 'User canceled') {
    flash('warn', 'Khalti payment was cancelled. You can retry payment anytime.');
    redirect('rental_payment.php?id=' . $reqId);
}

$opCreds = ['khalti_mode' => $rq['khalti_mode'] ?? 'sandbox', 'khalti_secret_key' => $rq['khalti_secret_key'] ?? ''];
$lookup  = khalti_api_post('lookup/', ['pidx' => $pidx], $opCreds);
if (!$lookup['ok']) {
    audit('rental_khalti_lookup_failed', 'rental', $reqId, $lookup['error'] ?: 'HTTP ' . $lookup['http_code']);
    flash('error', 'Could not verify Khalti payment: ' . ($lookup['error'] ?: 'verification failed'));
    redirect('rental_payment.php?id=' . $reqId);
}

$kData    = $lookup['data'];
$kStatus  = (string) ($kData['status'] ?? '');
$kAmount  = (int) ($kData['total_amount'] ?? 0);
$kTxnId   = (string) ($kData['transaction_id'] ?? $pidx);
$expected = (int) round(((float) $rq['payable_amount']) * 100);

if ($kStatus !== 'Completed') {
    flash('warn', "Khalti payment status is \"{$kStatus}\". Rental is not confirmed yet.");
    redirect('rental_payment.php?id=' . $reqId);
}
if ($expected > 0 && $kAmount !== $expected) {
    audit('rental_khalti_amount_mismatch', 'rental', $reqId, "Expected {$expected} paisa, got {$kAmount}");
    flash('error', 'Payment amount mismatch detected. Please contact support.');
    redirect('rentals.php');
}

$paidNow   = round($kAmount / 100, 2);
$prevPaid  = (($rq['payment_status'] ?? 'unpaid') === 'partial') ? (float) ($rq['paid_amount'] ?? 0) : 0.0;
$totalPaid = round($prevPaid + $paidNow, 2);
$totalCost = (float) $rq['total_amount'];
$isFullNow = ($totalCost > 0 && $totalPaid >= $totalCost - 0.5) || (($rq['payment_plan'] ?? 'full') === 'full');
$payState  = $isFullNow ? 'paid' : 'partial';
$remRs     = max(0, round($totalCost - $totalPaid, 2));

db_exec(
    "UPDATE rental_requests
     SET status = 'approved',
         payment_method = 'khalti',
         payment_status = ?,
         paid_amount = ?,
         payment_ref = ?,
         paid_at = ?
     WHERE id = ? AND passenger_id = ?",
    [$payState, $totalPaid, mb_substr($kTxnId, 0, 80), now(), $reqId, $user['id']]
);

$planText = $isFullNow
    ? ($prevPaid > 0
        ? "Remaining balance (" . npr($paidNow) . ") paid via Khalti — Full rental (" . npr($totalPaid) . ") now settled"
        : "Full amount (" . npr($totalPaid) . ") paid via Khalti")
    : "25% Advance (" . npr($totalPaid) . ") paid via Khalti; remaining " . npr($remRs) . " due";

notify((int) $user['id'], $isFullNow ? 'Rental full payment verified!' : 'Rental confirmed & advance paid!',
    "{$rq['vehicle_type']} ({$rq['pickup']} → {$rq['destination']}) — {$planText}.",
    'rentals.php#my-rental-requests');

if (!empty($rq['operator_user_id'])) {
    notify((int) $rq['operator_user_id'], $isFullNow ? 'Rental full payment received!' : 'Paid rental booking confirmed!',
        "{$rq['full_name']} ({$rq['phone']}) — {$rq['vehicle_type']} — {$planText} (Txn: {$kTxnId}).",
        'operator/rentals.php');
}

audit('rental_khalti_paid', 'rental', $reqId, "RENT-{$reqId} {$payState} Rs.{$paidNow} (total Rs.{$totalPaid}) txn={$kTxnId}");
flash('success', "Khalti payment verified! ({$planText}).");
redirect('rentals.php#my-rental-requests');
