<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
expire_holds();

$ref = mb_substr(input('ref'), 0, 20);
$b = db_one(
    "SELECT bk.*, s.travel_date, s.departure_time, s.arrival_time, s.route_id,
            r.source, r.destination, bu.bus_name, bu.registration_number,
            o.organization_name, o.contact_phone AS operator_phone, o.cancellation_policy, o.user_id AS operator_user_id,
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

$departed  = has_departed($b['travel_date'], $b['departure_time']);
$canCancel = !$departed && in_array($b['status'], ['pending', 'approved'], true);

if (is_post() && input('action') === 'cancel') {
    csrf_verify();
    if (!$canCancel) {
        flash('error', 'This booking can no longer be cancelled.');
        redirect('booking.php?ref=' . urlencode($ref));
    }
    $reason = mb_substr(input('reason'), 0, 200);
    $pdo = db();
    $pdo->beginTransaction();
    $n = db_exec("UPDATE bookings SET status = 'cancelled', decision_reason = ?, decided_by = ?, decided_at = ?
                  WHERE id = ? AND status IN ('pending','approved')",
        ['Cancelled by passenger' . ($reason ? ': ' . $reason : ''), $user['id'], now(), $b['id']]);
    if ($n === 1) {
        release_booking((int) $b['id']);
        notify((int) $b['operator_user_id'], 'Booking cancelled by passenger',
            "{$b['booking_reference']} ({$b['source']} → {$b['destination']}, " . fmt_date($b['travel_date']) . ') was cancelled by the passenger.',
            'operator/bookings.php');
        audit('booking_cancelled_by_passenger', 'booking', (int) $b['id'], $reason);
    }
    $pdo->commit();
    flash('success', 'Your booking has been cancelled and the seats released.');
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
        <div class="alert alert-info" style="margin-top:14px">This booking was cancelled<?= $b['decision_reason'] ? ' (' . e($b['decision_reason']) . ')' : '' ?>.</div>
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
        <tr><th>Total fare</th><td><strong><?= e(npr($b['total_fare'])) ?></strong> <span class="hint">(fare locked at request time; paid offline)</span></td></tr>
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
                <p class="hint">Gantabya does not process payments or refunds. Any refund is handled directly by the operator.</p>
                <form method="post" data-confirm="Cancel booking <?= e($b['booking_reference']) ?>? This releases your seats.">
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
