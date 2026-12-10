<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
expire_holds();

$scheduleId = input_int('schedule');
$s = db_one(
    "SELECT s.*, b.bus_name, b.registration_number, r.source, r.destination
     FROM schedules s JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id
     WHERE s.id = ? AND b.operator_id = ?",
    [$scheduleId, $opId]
);
if (!$s) {
    http_response_code(404);
    render_error('Schedule not found', 'This schedule does not exist or does not belong to your organisation.');
}

$passengers = db_all(
    "SELECT bk.id, bk.booking_reference, bk.status, bk.contact_name, bk.contact_phone, bk.boarding_point, bk.dropping_point, bk.total_fare,
            t.status AS ticket_status, t.boarded_at
     FROM bookings bk
     LEFT JOIN tickets t ON t.booking_id = bk.id
     WHERE bk.schedule_id = ? AND bk.status IN ('approved','completed','pending')
     ORDER BY FIELD(bk.status, 'approved', 'completed', 'pending'), bk.id",
    [$scheduleId]
);

$pageTitle     = 'Passenger manifest';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head no-print">
    <div>
        <a href="<?= e(url('operator/schedules.php')) ?>">← Back to schedules</a>
        <h2 style="margin-top:6px"><?= e($s['source']) ?> → <?= e($s['destination']) ?> · <?= e(fmt_date($s['travel_date'])) ?> <?= e(fmt_time($s['departure_time'])) ?></h2>
        <div class="muted"><?= e($s['bus_name']) ?> (<?= e($s['registration_number']) ?>)</div>
    </div>
    <button class="btn" type="button" data-print>🖨 Print manifest</button>
</div>

<section class="card">
    <?php if (!$passengers): ?>
        <div class="empty"><div class="icon">🧾</div><p>No active bookings for this departure yet.</p></div>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Seats</th><th>Reference</th><th>Passenger</th><th>Boarding</th><th>Fare</th><th>Status</th><th>Boarding check</th></tr></thead>
            <tbody>
            <?php foreach ($passengers as $p): ?>
                <tr>
                    <td><strong><?= e(booking_seat_labels((int) $p['id'])) ?></strong></td>
                    <td class="ref" style="font-size:.9rem"><?= e($p['booking_reference']) ?></td>
                    <td><?= e($p['contact_name']) ?><br><small><?= e($p['contact_phone']) ?></small></td>
                    <td><?= e($p['boarding_point'] ?: $s['source']) ?> → <?= e($p['dropping_point'] ?: $s['destination']) ?></td>
                    <td><?= e(npr($p['total_fare'])) ?></td>
                    <td><?= status_badge($p['status']) ?></td>
                    <td>
                        <?php if ($p['ticket_status'] === 'boarded'): ?>
                            <?= status_badge('boarded') ?><br><small><?= e(fmt_datetime($p['boarded_at'])) ?></small>
                        <?php elseif ($p['ticket_status'] === 'valid'): ?>
                            <span class="muted">Not boarded</span>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
