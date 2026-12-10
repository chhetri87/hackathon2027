<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op = require_operator(false);
$pageTitle = 'Operator dashboard';

if ($op['verification_status'] !== 'approved') {
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="card narrow">
        <h1><?= e($op['organization_name']) ?></h1>
        <?php if ($op['verification_status'] === 'pending'): ?>
            <div class="alert alert-warn"><strong>Application under review.</strong> A GaunGadi SuperAdmin is verifying your organisation. You will be able to add buses, routes and schedules once approved.</div>
        <?php elseif ($op['verification_status'] === 'rejected'): ?>
            <div class="alert alert-error"><strong>Application rejected.</strong> <?= $op['review_note'] ? 'Reason: ' . e($op['review_note']) : '' ?> Please contact GaunGadi support.</div>
        <?php else: ?>
            <div class="alert alert-error"><strong>Operator account suspended.</strong> <?= $op['review_note'] ? 'Reason: ' . e($op['review_note']) : '' ?> Your buses are hidden from search.</div>
        <?php endif; ?>
        <table class="table">
            <tr><th>Registration no.</th><td><?= e($op['registration_number']) ?></td></tr>
            <tr><th>Contact phone</th><td><?= e($op['contact_phone']) ?></td></tr>
            <tr><th>Address</th><td><?= e($op['address']) ?></td></tr>
            <tr><th>Applied</th><td><?= e(fmt_datetime($op['created_at'])) ?></td></tr>
        </table>
    </section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

expire_holds();
$opId = (int) $op['id'];
$stats = [
    'buses'     => (int) db_val('SELECT COUNT(*) FROM buses WHERE operator_id = ? AND active = 1', [$opId]),
    'routes'    => (int) db_val('SELECT COUNT(*) FROM routes WHERE operator_id = ? AND active = 1', [$opId]),
    'upcoming'  => (int) db_val("SELECT COUNT(*) FROM schedules s JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND s.travel_date >= CURDATE() AND s.status = 'scheduled'", [$opId]),
    'pending'   => (int) db_val("SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status = 'pending'", [$opId]),
    'approved'  => (int) db_val("SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status IN ('approved','completed')", [$opId]),
    'decided'   => (int) db_val("SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status IN ('approved','completed','rejected')", [$opId]),
];
$approvalRate = $stats['decided'] ? round($stats['approved'] / $stats['decided'] * 100) : null;

$pending = db_all(
    "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination
     FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id
     WHERE b.operator_id = ? AND bk.status = 'pending' ORDER BY bk.hold_expires_at LIMIT 5",
    [$opId]
);
$today = db_all(
    "SELECT s.*, b.bus_name, b.id AS bus_id, r.source, r.destination,
            (SELECT COUNT(*) FROM booking_seats bs WHERE bs.schedule_id = s.id AND bs.is_active = 1) AS booked,
            (SELECT COUNT(*) FROM seats st WHERE st.bus_id = b.id AND st.active = 1) AS total
     FROM schedules s JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id
     WHERE b.operator_id = ? AND s.travel_date = CURDATE() ORDER BY s.departure_time",
    [$opId]
);

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="grid grid-4" style="margin-bottom:18px">
    <div class="stat <?= $stats['pending'] ? 'alert-stat' : '' ?>"><div class="num"><?= $stats['pending'] ?></div><div class="lbl">Pending requests</div></div>
    <div class="stat"><div class="num"><?= $stats['upcoming'] ?></div><div class="lbl">Upcoming departures</div></div>
    <div class="stat"><div class="num"><?= $stats['buses'] ?> / <?= $stats['routes'] ?></div><div class="lbl">Active buses / routes</div></div>
    <div class="stat"><div class="num"><?= $approvalRate === null ? '—' : $approvalRate . '%' ?></div><div class="lbl">Approval rate (<?= $stats['approved'] ?> approved)</div></div>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="row between"><h2>Needs your decision</h2><a href="<?= e(url('operator/bookings.php?status=pending')) ?>">View all →</a></div>
        <?php if (!$pending): ?>
            <p class="muted">No pending booking requests. 🎉</p>
        <?php endif; ?>
        <?php foreach ($pending as $p): ?>
            <div class="summary-box" style="margin-bottom:8px">
                <div class="row between">
                    <strong class="ref" style="font-size:.95rem"><?= e($p['booking_reference']) ?></strong>
                    <small>Hold expires <?= e(date('g:i A, j M', strtotime($p['hold_expires_at']))) ?></small>
                </div>
                <div><?= e($p['contact_name']) ?> · seats <?= e(booking_seat_labels((int) $p['id'])) ?></div>
                <small><?= e($p['source']) ?> → <?= e($p['destination']) ?>, <?= e(fmt_date($p['travel_date'])) ?> <?= e(fmt_time($p['departure_time'])) ?></small>
            </div>
        <?php endforeach; ?>
    </section>
    <section class="card">
        <h2>Today's departures</h2>
        <?php if (!$today): ?><p class="muted">No departures scheduled for today.</p><?php endif; ?>
        <div class="table-wrap">
        <table class="table">
            <?php foreach ($today as $t): ?>
                <tr>
                    <td><strong><?= e(fmt_time($t['departure_time'])) ?></strong></td>
                    <td><?= e($t['source']) ?> → <?= e($t['destination']) ?><br><small><?= e($t['bus_name']) ?></small></td>
                    <td><?= (int) $t['booked'] ?>/<?= (int) $t['total'] ?> seats</td>
                    <td><a class="btn btn-sm" href="<?= e(url('operator/manifest.php?schedule=' . $t['id'])) ?>">Manifest</a></td>
                </tr>
            <?php endforeach; ?>
        </table>
        </div>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
