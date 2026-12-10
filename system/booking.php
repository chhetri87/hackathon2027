<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
expire_holds();

// Auto-add refund tracking columns on existing DBs
foreach ([
    "ALTER TABLE bookings ADD COLUMN cancellation_fee DECIMAL(10,2) NOT NULL DEFAULT 0",
    "ALTER TABLE bookings ADD COLUMN refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0",
    "ALTER TABLE bookings ADD COLUMN refund_status ENUM('none','initiated','refunded') NOT NULL DEFAULT 'none'",
    "ALTER TABLE bookings ADD COLUMN refund_ref VARCHAR(80) NULL",
    "ALTER TABLE bookings ADD COLUMN refunded_at DATETIME NULL",
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {}
}

$ref = mb_substr(input('ref'), 0, 20);
$b = db_one(
    "SELECT bk.*, s.travel_date, s.departure_time, s.arrival_time, s.route_id,
            r.source, r.destination, bu.bus_name, bu.registration_number,
            o.organization_name, o.contact_phone AS operator_phone, o.cancellation_policy, o.user_id AS operator_user_id,
            o.khalti_mode, o.khalti_secret_key,
            t.status AS ticket_status
     FROM bookings bk
     JOIN schedules s  ON s.id = bk.schedule_id
     JOIN routes r     ON r.id = s.route_id
     JOIN buses bu     ON bu.id = s.bus_id
     JOIN operators o  ON o.id = bu.operator_id
     LEFT JOIN tickets t ON t.booking_id = bk.id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);
if (!$b) {
    http_response_code(404);
    render_error('Booking not found', 'We could not find that booking in your account.');
}

$depTs          = strtotime($b['travel_date'] . ' ' . $b['departure_time']);
$nowTs          = time();
$refundEligible = ($nowTs < $depTs); // Real cancellation time must be before departure time
$canCancel      = in_array($b['status'], ['pending', 'approved'], true);
$isPaid         = ($b['payment_status'] ?? 'unpaid') === 'paid';
$previewFee     = ($isPaid && $refundEligible) ? round(((float) $b['total_fare']) * 0.20, 2) : ($isPaid ? (float) $b['total_fare'] : 0.0);
$previewRefund  = ($isPaid && $refundEligible) ? round(((float) $b['total_fare']) - $previewFee, 2) : 0.0;

if (is_post() && input('action') === 'cancel') {
    csrf_verify();
    if (!$canCancel) {
        flash('error', 'This booking can no longer be cancelled.');
        redirect('booking.php?ref=' . urlencode($ref));
    }
    $reason     = mb_substr(input('reason'), 0, 200);
    $cancelFee  = 0.0;
    $refundAmt  = 0.0;
    $refundStat = 'none';
    $refundRef  = null;
    $refundedAt = null;

    if ($isPaid && $refundEligible) {
        $paidAmt    = (float) $b['total_fare'];
        $cancelFee  = round($paidAmt * 0.20, 2); // 20% cancellation fee
        $refundAmt  = round($paidAmt - $cancelFee, 2); // 80% refund
        $refundStat = 'initiated';

        // Attempt Khalti Refund API automatically if paid via Khalti
        if (($b['payment_method'] ?? '') === 'khalti' && !empty($b['payment_ref'])) {
            $opCreds = ['khalti_mode' => $b['khalti_mode'] ?? 'sandbox', 'khalti_secret_key' => $b['khalti_secret_key'] ?? ''];
            $creds   = khalti_resolve_credentials($opCreds);
            if ($creds['secret'] !== '' && function_exists('curl_init')) {
                $host = $creds['mode'] === 'live' ? 'https://khalti.com' : 'https://dev.khalti.com';
                $rUrl = $host . '/api/merchant-transaction/' . rawurlencode((string) $b['payment_ref']) . '/refund/';
                $ch = curl_init($rUrl);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => json_encode([
                        'amount' => (int) round($refundAmt * 100),
                        'mobile' => $b['contact_phone'],
                    ]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 15,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_HTTPHEADER     => [
                        'Authorization: Key ' . $creds['secret'],
                        'Content-Type: application/json',
                    ],
                ]);
                $raw  = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $rData = is_string($raw) ? json_decode($raw, true) : null;
                if ($code >= 200 && $code < 300) {
                    $refundStat = 'refunded';
                    $refundRef  = mb_substr((string) ($rData['idx'] ?? $rData['detail'] ?? 'KHALTI-REFUND'), 0, 80);
                    $refundedAt = now();
                }
            }
        }
    } elseif ($isPaid && !$refundEligible) {
        // Real cancellation time is past the vehicle's departure time -> NO refund
        $cancelFee  = (float) $b['total_fare'];
        $refundAmt  = 0.0;
        $refundStat = 'none';
    }

    $pdo = db();
    $pdo->beginTransaction();
    $n = db_exec(
        "UPDATE bookings
         SET status = 'cancelled',
             decision_reason = ?,
             decided_by = ?,
             decided_at = ?,
             cancellation_fee = ?,
             refund_amount = ?,
             refund_status = ?,
             refund_ref = ?,
             refunded_at = ?
         WHERE id = ? AND status IN ('pending','approved')",
        [
            'Cancelled by passenger' . ($reason ? ': ' . $reason : ''),
            $user['id'],
            now(),
            $cancelFee,
            $refundAmt,
            $refundStat,
            $refundRef,
            $refundedAt,
            $b['id'],
        ]
    );
    if ($n === 1) {
        release_booking((int) $b['id']);
        $refundNote = $isPaid
            ? ' Paid ' . npr($b['total_fare']) . ' — 20% fee (' . npr($cancelFee) . ') deducted, 80% refund (' . npr($refundAmt) . ') ' . ($refundStat === 'refunded' ? 'completed via Khalti.' : 'initiated.')
            : '';
        notify((int) $b['operator_user_id'], 'Booking cancelled by passenger',
            "{$b['booking_reference']} ({$b['source']} → {$b['destination']}, " . fmt_date($b['travel_date']) . ") was cancelled by the passenger.{$refundNote}",
            'operator/bookings.php');
        if ($isPaid && $refundEligible) {
            notify((int) $user['id'], 'Cancellation & 80% Refund Processed',
                "{$b['booking_reference']} cancelled. 20% fee (" . npr($cancelFee) . ") deducted; " . npr($refundAmt) . ($refundStat === 'refunded' ? ' refunded to your Khalti account.' : ' refund initiated (80%).'),
                'booking.php?ref=' . $b['booking_reference']);
        } elseif ($isPaid && !$refundEligible) {
            notify((int) $user['id'], 'Booking cancelled (No Refund)',
                "{$b['booking_reference']} was cancelled after departure time. No refund applies.",
                'booking.php?ref=' . $b['booking_reference']);
        }
        audit('booking_cancelled_by_passenger', 'booking', (int) $b['id'], trim($reason . $refundNote));
    }
    $pdo->commit();

    if ($isPaid && $refundEligible) {
        flash('success', 'Booking cancelled before departure! After 20% cancellation fee (' . npr($cancelFee) . '), your 80% refund of ' . npr($refundAmt) . ' has been ' . ($refundStat === 'refunded' ? 'refunded via Khalti.' : 'initiated.'));
    } elseif ($isPaid && !$refundEligible) {
        flash('warn', 'Booking cancelled. No refund issued because the vehicle departure time has already passed.');
    } else {
        flash('success', 'Your booking has been cancelled and the seats released.');
    }
    redirect('booking.php?ref=' . urlencode($ref));
}

$seats = booking_seat_labels((int) $b['id']);
$pageTitle = 'Booking ' . $b['booking_reference'];
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<p><a class="btn btn-sm" href="<?= e(url('my_bookings.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back</a></p>
<section class="card narrow" style="max-width:720px">
    <div class="row between">
        <div>
            <div class="muted">Booking reference</div>
            <div class="ref"><strong><?= e($b['booking_reference']) ?></strong></div>
        </div>
        <?= status_badge($b['status'], true) ?>
    </div>

    <?php if ($b['status'] === 'pending'): ?>
        <div class="alert alert-warn" style="margin-top:14px">
            <strong>Waiting for operator approval.</strong> This is not a confirmed ticket yet.
            Your seats are held until <strong><?= e(fmt_datetime($b['hold_expires_at'])) ?></strong>; if the operator does not respond by then, the seats are released automatically.
        </div>
    <?php elseif ($b['status'] === 'approved'): ?>
        <div class="alert alert-success" style="margin-top:14px">
            <strong>Approved!</strong> Your digital ticket is ready. Show it to the conductor when boarding. Pay the fare to the operator as instructed.
        </div>
    <?php elseif ($b['status'] === 'rejected'): ?>
        <div class="alert alert-error" style="margin-top:14px">
            <strong>The operator rejected this request.</strong>
            <?= $b['decision_reason'] ? 'Reason: ' . e($b['decision_reason']) : 'No reason was given.' ?> The seats have been released.
        </div>
    <?php elseif ($b['status'] === 'expired'): ?>
        <div class="alert alert-info" style="margin-top:14px">This request expired because the operator did not respond in time. The seats were released — you can search again.</div>
    <?php elseif ($b['status'] === 'cancelled'): ?>
        <div class="alert alert-info" style="margin-top:14px">
            This booking was cancelled<?= $b['decision_reason'] ? ' (' . e($b['decision_reason']) . ')' : '' ?>.
            <?php if ((float) ($b['refund_amount'] ?? 0) > 0): ?>
                <div style="margin-top:8px;padding-top:8px;border-top:1px solid rgba(3,105,161,.2);font-size:.9rem">
                    <strong>Refund Summary (80% after 20% cancellation fee):</strong><br>
                    Paid: <strong><?= e(npr($b['total_fare'])) ?></strong> ·
                    Cancellation Fee (20%): <strong>-<?= e(npr($b['cancellation_fee'])) ?></strong> ·
                    Refund (80%): <strong style="color:#15803d"><?= e(npr($b['refund_amount'])) ?></strong>
                    <span class="badge <?= ($b['refund_status'] ?? '') === 'refunded' ? 'badge-approved' : 'badge-pending' ?>" style="margin-left:6px">
                        <?= ($b['refund_status'] ?? '') === 'refunded' ? 'Refunded via Khalti' : 'Refund Initiated' ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="table-wrap">
    <table class="table">
        <tr><th>Route</th><td><?= e($b['source']) ?> → <?= e($b['destination']) ?></td></tr>
        <tr><th>Boarding point</th><td><?= e($b['boarding_point'] ?: $b['source']) ?></td></tr>
        <tr><th>Dropping point</th><td><?= e($b['dropping_point'] ?: $b['destination']) ?></td></tr>
        <tr><th>Date & departure</th><td><?= e(fmt_date($b['travel_date'])) ?>, <?= e(fmt_time($b['departure_time'])) ?> from <?= e($b['source']) ?></td></tr>
        <tr><th>Operator</th><td><?= e($b['organization_name']) ?> · <?= e($b['operator_phone']) ?></td></tr>
        <tr><th>Bus</th><td><?= e($b['bus_name']) ?> (<?= e($b['registration_number']) ?>)</td></tr>
        <tr><th>Seats</th><td><?= e($seats) ?></td></tr>
        <tr><th>Passenger</th><td><?= e($b['contact_name']) ?> · <?= e($b['contact_phone']) ?></td></tr>
        <tr><th>Total fare</th><td><strong><?= e(npr($b['total_fare'])) ?></strong> <span class="hint">(<?= $isPaid ? 'Paid via ' . e(strtoupper((string) ($b['payment_method'] ?: 'online'))) : 'fare locked at request time; unpaid' ?>)</span></td></tr>
        <tr><th>Requested</th><td><?= e(fmt_datetime($b['created_at'])) ?></td></tr>
        <?php if ($b['decided_at']): ?><tr><th>Last decision</th><td><?= e(fmt_datetime($b['decided_at'])) ?></td></tr><?php endif; ?>
    </table>
    </div>

    <div class="row" style="margin-top:16px">
        <?php if ($b['status'] === 'pending'): ?>
            <a class="btn btn-solid-pill" href="<?= e(url('payment.php?ref=' . urlencode($b['booking_reference']))) ?>"><i class="fa-solid fa-credit-card"></i> Pay Now &amp; Confirm Ticket</a>
        <?php endif; ?>
        <?php if (in_array($b['status'], ['approved', 'completed'], true) && $b['ticket_status']): ?>
            <a class="btn btn-primary" href="<?= e(url('ticket.php?ref=' . urlencode($b['booking_reference']))) ?>">🎫 View digital ticket</a>
        <?php endif; ?>
        <a class="btn" href="<?= e(url('complaints.php?booking=' . urlencode($b['booking_reference']))) ?>">Report a problem</a>
    </div>

    <?php if ($canCancel): ?>
        <details style="margin-top:18px">
            <summary><strong><?= $b['status'] === 'pending' ? 'Withdraw this request' : 'Cancel this booking' ?></strong></summary>
            <div class="summary-box" style="margin-top:10px">
                <p style="margin-top:0"><strong>Operator cancellation policy:</strong><br><?= e($b['cancellation_policy'] ?: 'No policy published. Contact the operator about refunds.') ?></p>
                <?php if ($isPaid && $refundEligible): ?>
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;margin-bottom:12px;font-size:.88rem">
                        <strong style="color:#166534;display:block;margin-bottom:6px"><i class="fa-solid fa-rotate-left"></i> Automatic Refund Breakdown (20% Cancellation Fee)</strong>
                        <div class="row between"><span>Paid Amount</span><strong><?= e(npr($b['total_fare'])) ?></strong></div>
                        <div class="row between" style="color:#b91c1c"><span>Cancellation Fee (20%)</span><strong>- <?= e(npr($previewFee)) ?></strong></div>
                        <div class="row between" style="margin-top:6px;padding-top:6px;border-top:1px dashed #86efac;font-size:.96rem;color:#15803d">
                            <strong>Refund Amount (80%)</strong><strong><?= e(npr($previewRefund)) ?></strong>
                        </div>
                        <div class="hint" style="margin-top:6px">Current time is before departure (<?= e(fmt_datetime($b['travel_date'] . ' ' . $b['departure_time'])) ?>) — 80% refund applies. No refund once departure time passes.</div>
                    </div>
                <?php elseif ($isPaid && !$refundEligible): ?>
                    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px 14px;margin-bottom:12px;font-size:.88rem;color:#991b1b">
                        <strong><i class="fa-solid fa-triangle-exclamation"></i> No Refund Eligible</strong><br>
                        Current time has passed the vehicle's departure time (<?= e(fmt_datetime($b['travel_date'] . ' ' . $b['departure_time'])) ?>). Cancelling now will <strong>not</strong> issue a refund (Rs. 0).
                    </div>
                <?php else: ?>
                    <p class="hint">No online payment has been made yet — cancelling simply releases your seats with zero charge.</p>
                <?php endif; ?>
                <form method="post" data-confirm="<?= $isPaid ? ($refundEligible ? 'Cancel booking ' . e($b['booking_reference']) . '? 20% fee (' . e(npr($previewFee)) . ') will be deducted and ' . e(npr($previewRefund)) . ' (80%) will be refunded.' : 'Cancel booking ' . e($b['booking_reference']) . '? Departure time has passed — NO REFUND will be issued.') : 'Cancel booking ' . e($b['booking_reference']) . '? This releases your seats.' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <div class="field">
                        <label for="reason">Reason <span class="hint">(optional)</span></label>
                        <input type="text" id="reason" name="reason" maxlength="200">
                    </div>
                    <button class="btn btn-danger" type="submit">Confirm cancellation</button>
                </form>
            </div>
        </details>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
