<?php
/**
 * Khalti ePayment v2 return_url callback.
 * Always performs server-side verification via POST /api/v2/epayment/lookup/
 * before marking a booking paid & auto-approved and issuing the QR ticket.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';

$user = require_login('passenger');

$pidx  = trim(input('pidx'));
$ref   = trim(input('purchase_order_id'));
$qStat = trim(input('status'));

if ($pidx === '' || $ref === '') {
    flash('error', 'Invalid Khalti callback response.');
    redirect('my_bookings.php');
}

$b = db_one(
    "SELECT bk.*, r.source, r.destination, o.user_id AS operator_user_id, o.khalti_mode, o.khalti_secret_key
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);

if (!$b) {
    flash('error', 'Booking not found in your account.');
    redirect('my_bookings.php');
}
if (in_array($b['status'], ['approved', 'completed'], true) && ($b['payment_status'] ?? '') === 'paid') {
    redirect('ticket.php?ref=' . urlencode($ref));
}
if ($qStat === 'User canceled') {
    flash('warn', 'Khalti payment was cancelled. Your seats remain held until expiry — you can try again.');
    redirect('payment.php?ref=' . urlencode($ref));
}

// Mandatory server-side verification via Khalti Lookup API (using the same operator's key)
$opCreds = ['khalti_mode' => $b['khalti_mode'] ?? 'sandbox', 'khalti_secret_key' => $b['khalti_secret_key'] ?? ''];
$lookup  = khalti_api_post('lookup/', ['pidx' => $pidx], $opCreds);
if (!$lookup['ok']) {
    audit('khalti_lookup_failed', 'booking', (int) $b['id'], $lookup['error'] ?: 'HTTP ' . $lookup['http_code']);
    flash('error', 'Could not verify Khalti payment: ' . ($lookup['error'] ?: 'verification failed'));
    redirect('payment.php?ref=' . urlencode($ref));
}

$kData     = $lookup['data'];
$kStatus   = (string) ($kData['status'] ?? '');
$kAmount   = (int) ($kData['total_amount'] ?? 0);
$kTxnId    = (string) ($kData['transaction_id'] ?? $pidx);
$expected  = (int) round(((float) $b['total_fare']) * 100);

if ($kStatus !== 'Completed') {
    flash('warn', "Khalti payment status is \"{$kStatus}\". Booking is not confirmed yet.");
    redirect('payment.php?ref=' . urlencode($ref));
}
if ($kAmount !== $expected) {
    audit('khalti_amount_mismatch', 'booking', (int) $b['id'], "Expected {$expected} paisa, got {$kAmount}");
    flash('error', 'Payment amount mismatch detected. Please contact support with reference ' . $ref . '.');
    redirect('booking.php?ref=' . urlencode($ref));
}
if (!empty($b['payment_ref']) && $b['payment_ref'] !== $pidx) {
    audit('khalti_pidx_mismatch', 'booking', (int) $b['id'], "Stored {$b['payment_ref']} vs callback {$pidx}");
    flash('error', 'Payment session mismatch. Please try again.');
    redirect('payment.php?ref=' . urlencode($ref));
}

// Atomic auto-approval + QR ticket issuance
$pdo = db();
$pdo->beginTransaction();
try {
    $n = db_exec(
        "UPDATE bookings
         SET status = 'approved',
             payment_method = 'khalti',
             payment_status = 'paid',
             payment_ref = ?,
             paid_at = ?,
             decided_at = ?,
             decision_reason = NULL
         WHERE id = ? AND status = 'pending'",
        [mb_substr($kTxnId, 0, 80), now(), now(), $b['id']]
    );
    if ($n === 1) {
        if (!db_val('SELECT id FROM tickets WHERE booking_id = ?', [$b['id']])) {
            db_exec('INSERT INTO tickets (booking_id, ticket_token, status, issued_at) VALUES (?,?,?,?)',
                [$b['id'], ticket_token(), 'valid', now()]);
        }
        notify((int) $user['id'], 'Khalti payment verified & ticket issued!',
            "{$b['booking_reference']} paid via Khalti (Txn: {$kTxnId}) and approved automatically.",
            'ticket.php?ref=' . $b['booking_reference']);
        notify((int) $b['operator_user_id'], 'Khalti paid booking confirmed',
            "{$b['booking_reference']} ({$b['source']} → {$b['destination']}) verified via Khalti (Txn: {$kTxnId}) and auto-approved.",
            'operator/bookings.php?status=approved');
        audit('khalti_payment_verified', 'booking', (int) $b['id'], "{$b['booking_reference']} txn={$kTxnId}");
    }
    $pdo->commit();
} catch (Throwable $t) {
    $pdo->rollBack();
    throw $t;
}

$mailRes = send_ticket_email((int) $b['id']);
if ($mailRes['ok']) {
    flash('success', 'Khalti payment verified! Your QR e-Ticket is ready and has been emailed to ' . $user['email'] . '.');
} else {
    flash('success', 'Khalti payment verified! Your booking is approved and QR ticket is ready.');
}
redirect('ticket.php?ref=' . urlencode($ref));
