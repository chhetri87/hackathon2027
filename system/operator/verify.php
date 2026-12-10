<?php
/**
 * Server-side QR ticket verification for the operator.
 * Operators can scan a passenger's QR code (which opens ?t=<token>) or enter a booking reference.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

$token = trim(input('t'));
$ref   = mb_strtoupper(trim(input('ref')));

if (is_post() && input('action') === 'board') {
    csrf_verify();
    $ticketId = input_int('ticket_id');
    $t = db_one(
        "SELECT t.*, bk.booking_reference
         FROM tickets t
         JOIN bookings bk ON bk.id = t.booking_id
         JOIN schedules s ON s.id = bk.schedule_id
         JOIN buses b     ON b.id = s.bus_id
         WHERE t.id = ? AND b.operator_id = ?",
        [$ticketId, $opId]
    );
    if ($t && $t['status'] === 'valid') {
        db_exec("UPDATE tickets SET status = 'boarded', boarded_at = ? WHERE id = ? AND status = 'valid'", [now(), $ticketId]);
        audit('ticket_boarded', 'ticket', $ticketId, $t['booking_reference']);
        flash('success', "Ticket {$t['booking_reference']} marked as boarded.");
        redirect('operator/verify.php?t=' . urlencode($t['ticket_token']));
    }
    flash('error', 'Ticket could not be marked as boarded.');
    redirect('operator/verify.php');
}

$ticket = null;
$searched = false;
if ($token !== '' || $ref !== '') {
    $searched = true;
    if ($token !== '') {
        $ticket = db_one(
            "SELECT t.*, bk.booking_reference, bk.status AS booking_status, bk.contact_name, bk.contact_phone, bk.boarding_point, bk.total_fare, bk.id AS bk_id,
                    s.travel_date, s.departure_time, r.source, r.destination, b.bus_name, b.registration_number
             FROM tickets t
             JOIN bookings bk ON bk.id = t.booking_id
             JOIN schedules s ON s.id = bk.schedule_id
             JOIN buses b     ON b.id = s.bus_id
             JOIN routes r    ON r.id = s.route_id
             WHERE t.ticket_token = ? AND b.operator_id = ?",
            [$token, $opId]
        );
    } else {
        $ticket = db_one(
            "SELECT t.*, bk.booking_reference, bk.status AS booking_status, bk.contact_name, bk.contact_phone, bk.boarding_point, bk.total_fare, bk.id AS bk_id,
                    s.travel_date, s.departure_time, r.source, r.destination, b.bus_name, b.registration_number
             FROM tickets t
             JOIN bookings bk ON bk.id = t.booking_id
             JOIN schedules s ON s.id = bk.schedule_id
             JOIN buses b     ON b.id = s.bus_id
             JOIN routes r    ON r.id = s.route_id
             WHERE bk.booking_reference = ? AND b.operator_id = ?",
            [$ref, $opId]
        );
    }
}

$pageTitle = 'Verify ticket';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="card narrow" style="max-width:640px">
    <h2>Verify a digital ticket</h2>
    <p class="muted">Scan a passenger's QR code or enter their booking reference below. Only tickets belonging to your organisation are shown.</p>

    <form method="get" class="row" style="margin-bottom:16px">
        <input type="text" name="ref" placeholder="Booking reference (e.g. GG-7KQ2MX)" value="<?= e($ref) ?>" style="flex:1">
        <button class="btn btn-primary" type="submit">Check</button>
    </form>

    <?php if ($searched && !$ticket): ?>
        <div class="alert alert-error"><strong>Invalid or unknown ticket.</strong> No matching ticket was found for your organisation.</div>
    <?php elseif ($ticket): ?>
        <?php if ($ticket['status'] === 'valid' && $ticket['booking_status'] === 'approved'): ?>
            <div class="alert alert-success"><strong>Valid ticket.</strong> Passenger is confirmed to travel.</div>
        <?php elseif ($ticket['status'] === 'boarded'): ?>
            <div class="alert alert-info"><strong>Already boarded</strong> at <?= e(fmt_datetime($ticket['boarded_at'])) ?>.</div>
        <?php else: ?>
            <div class="alert alert-error"><strong>Ticket is void / not valid for boarding</strong> (booking status: <?= e($ticket['booking_status']) ?>).</div>
        <?php endif; ?>

        <table class="table">
            <tr><th>Reference</th><td class="ref"><?= e($ticket['booking_reference']) ?></td></tr>
            <tr><th>Passenger</th><td><?= e($ticket['contact_name']) ?> · <?= e($ticket['contact_phone']) ?></td></tr>
            <tr><th>Route</th><td><?= e($ticket['source']) ?> → <?= e($ticket['destination']) ?> (Board: <?= e($ticket['boarding_point'] ?: $ticket['source']) ?>)</td></tr>
            <tr><th>Departure</th><td><?= e(fmt_date($ticket['travel_date'])) ?>, <?= e(fmt_time($ticket['departure_time'])) ?></td></tr>
            <tr><th>Bus</th><td><?= e($ticket['bus_name']) ?> (<?= e($ticket['registration_number']) ?>)</td></tr>
            <tr><th>Seats</th><td><strong><?= e(booking_seat_labels((int) $ticket['bk_id'])) ?></strong></td></tr>
            <tr><th>Fare</th><td><?= e(npr($ticket['total_fare'])) ?></td></tr>
            <tr><th>Ticket status</th><td><?= status_badge($ticket['status']) ?></td></tr>
        </table>

        <?php if ($ticket['status'] === 'valid' && $ticket['booking_status'] === 'approved'): ?>
            <form method="post" style="margin-top:16px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="board">
                <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                <button class="btn btn-ok btn-block" type="submit">✓ Mark passenger boarded</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
