<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/qrcode.php';

$user = require_login('passenger');

$ref = mb_substr(input('ref'), 0, 20);
$t = db_one(
    "SELECT bk.*, t.ticket_token, t.status AS ticket_status, t.issued_at, t.boarded_at,
            s.travel_date, s.departure_time, s.arrival_time,
            r.source, r.destination, bu.bus_name, bu.registration_number, o.organization_name, o.contact_phone AS operator_phone
     FROM bookings bk
     JOIN tickets t    ON t.booking_id = bk.id
     JOIN schedules s  ON s.id = bk.schedule_id
     JOIN routes r     ON r.id = s.route_id
     JOIN buses bu     ON bu.id = s.bus_id
     JOIN operators o  ON o.id = bu.operator_id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);
if (!$t || !in_array($t['status'], ['approved', 'completed'], true)) {
    http_response_code(404);
    render_error('Ticket not available', 'A digital ticket is only issued after the operator approves your booking request.');
}

// The QR code only carries a random, non-guessable token. Validity is always checked against the server.
$verifyUrl = absolute_url('operator/verify.php?t=' . $t['ticket_token']);
$qrSvg = QrCode::svg($verifyUrl, 170);
$seats = booking_seat_labels((int) $t['id']);

$pageTitle = 'Ticket ' . $t['booking_reference'];
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<p class="no-print"><a class="btn btn-sm" href="<?= e(url('booking.php?ref=' . urlencode($t['booking_reference']))) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back</a></p>

<article class="ticket">
    <div class="ticket-head">
        <div class="row" style="gap:12px">
            <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>" style="height:38px;width:auto;max-width:150px;object-fit:contain;background:rgba(255,255,255,.95);padding:4px 10px;border-radius:8px;display:block">
            <div>
                <strong style="font-size:1.05rem">e-Ticket</strong><br>
                <small><?= e($t['organization_name']) ?></small>
            </div>
        </div>
        <div style="text-align:right">
            <small>Reference</small><br>
            <span class="ref"><strong><?= e($t['booking_reference']) ?></strong></span>
        </div>
    </div>
    <div class="ticket-body">
        <dl>
            <dt>Route</dt><dd><?= e($t['source']) ?> → <?= e($t['destination']) ?></dd>
            <dt>Boarding</dt><dd><?= e($t['boarding_point'] ?: $t['source']) ?></dd>
            <dt>Dropping</dt><dd><?= e($t['dropping_point'] ?: $t['destination']) ?></dd>
            <dt>Date</dt><dd><?= e(fmt_date($t['travel_date'])) ?></dd>
            <dt>Departure</dt><dd><?= e(fmt_time($t['departure_time'])) ?> from <?= e($t['source']) ?></dd>
            <dt>Bus</dt><dd><?= e($t['bus_name']) ?> · <?= e($t['registration_number']) ?></dd>
            <dt>Seat(s)</dt><dd style="font-size:1.2rem"><?= e($seats) ?></dd>
            <dt>Passenger</dt><dd><?= e($t['contact_name']) ?></dd>
            <dt>Fare</dt><dd><?= e(npr($t['total_fare'])) ?> <span class="hint">(<?= ($t['payment_status'] ?? 'unpaid') === 'paid' ? 'Paid via ' . e(strtoupper((string) ($t['payment_method'] ?? 'online'))) : 'Pay operator' ?>)</span></dd>
            <dt>Status</dt><dd><?= status_badge($t['ticket_status'] === 'valid' ? $t['status'] : $t['ticket_status']) ?></dd>
        </dl>
        <div class="qr">
            <?= $qrSvg ?>
            <div class="hint">Scan to verify with the operator</div>
        </div>
    </div>
    <div class="ticket-foot">
        Issued <?= e(fmt_datetime($t['issued_at'])) ?> · Operator contact: <?= e($t['operator_phone']) ?><br>
        This ticket is valid only if the operator's verification shows it as valid. A screenshot of the QR alone is not proof of validity.
        <?php if (DEMO_MODE): ?><br><strong>Demo ticket — sample data for hackathon demonstration.</strong><?php endif; ?>
    </div>
</article>

<p class="no-print" style="text-align:center;margin-top:18px">
    <button class="btn btn-primary" type="button" data-print>🖨 Print / save as PDF</button>
</p>
<?php require __DIR__ . '/includes/footer.php'; ?>
