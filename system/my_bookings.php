<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
expire_holds();

$bookings = db_all(
    "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination, o.organization_name
     FROM bookings bk
     JOIN schedules s  ON s.id = bk.schedule_id
     JOIN routes r     ON r.id = s.route_id
     JOIN buses bu     ON bu.id = s.bus_id
     JOIN operators o  ON o.id = bu.operator_id
     WHERE bk.passenger_id = ?
     ORDER BY (s.travel_date >= CURDATE()) DESC, s.travel_date ASC, s.departure_time ASC, bk.id DESC",
    [$user['id']]
);

$pageTitle = 'My bookings';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>My bookings <span class="ne">मेरो बुकिङ</span></h1>
    <a class="btn btn-primary" href="<?= e(url('search.php')) ?>">+ New search</a>
</div>

<?php if (!$bookings): ?>
    <div class="card empty"><div class="icon">🎫</div><p>You have no bookings yet.</p><a class="btn btn-primary" href="<?= e(url('search.php')) ?>">Find a bus</a></div>
<?php else: ?>
    <div class="card table-wrap">
        <table class="table">
            <thead><tr><th>Reference</th><th>Journey</th><th>Date</th><th>Seats</th><th>Fare</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($bookings as $b): ?>
                <tr>
                    <td class="ref" style="font-size:.9rem"><?= e($b['booking_reference']) ?></td>
                    <td><?= e($b['source']) ?> → <?= e($b['destination']) ?><br><small><?= e($b['organization_name']) ?></small></td>
                    <td><?= e(fmt_date($b['travel_date'])) ?><br><small><?= e(fmt_time($b['departure_time'])) ?></small></td>
                    <td><?= e(booking_seat_labels((int) $b['id'])) ?></td>
                    <td><?= e(npr($b['total_fare'])) ?></td>
                    <td><?= status_badge($b['status']) ?></td>
                    <td class="actions">
                        <a class="btn btn-sm" href="<?= e(url('booking.php?ref=' . urlencode($b['booking_reference']))) ?>">Details</a>
                        <?php if (in_array($b['status'], ['approved', 'completed'], true)): ?>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('ticket.php?ref=' . urlencode($b['booking_reference']))) ?>">Ticket</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
