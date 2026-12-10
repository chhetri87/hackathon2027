<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op = require_operator(false);
$pageTitle     = 'Operator Dashboard';
$operatorShell = true;

if ($op['verification_status'] !== 'approved') {
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="card narrow" style="margin-left:0">
        <h1><?= e($op['organization_name']) ?></h1>
        <?php if ($op['verification_status'] === 'pending'): ?>
            <div class="alert alert-warn"><strong>Application under review.</strong> A <?= e(setting('site_name', APP_NAME)) ?> SuperAdmin is verifying your organisation. You will be able to add buses, routes and schedules once approved.</div>
        <?php elseif ($op['verification_status'] === 'rejected'): ?>
            <div class="alert alert-error"><strong>Application rejected.</strong> <?= $op['review_note'] ? 'Reason: ' . e($op['review_note']) : '' ?> Please contact support.</div>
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
    'buses'    => (int) db_val('SELECT COUNT(*) FROM buses WHERE operator_id = ? AND active = 1', [$opId]),
    'routes'   => (int) db_val('SELECT COUNT(*) FROM routes WHERE operator_id = ? AND active = 1', [$opId]),
    'upcoming' => (int) db_val("SELECT COUNT(*) FROM schedules s JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND s.travel_date >= CURDATE() AND s.status = 'scheduled'", [$opId]),
    'pending'  => (int) db_val("SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status = 'pending'", [$opId]),
    'approved' => (int) db_val("SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status IN ('approved','completed')", [$opId]),
    'decided'  => (int) db_val("SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status IN ('approved','completed','rejected')", [$opId]),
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
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-bus"></i> <span>/</span> <span>Yatayat Operator</span></div>
    <h1><?= e($op['organization_name']) ?></h1>
    <p>Manage your buses, routes, departures, and passenger booking requests.</p>
</div>

<!-- 4 Gradient KPI Cards -->
<section class="gx-kpi-grid">
    <div class="gx-kpi amber">
        <div>
            <div class="gx-kpi-lbl">Pending Requests</div>
            <div class="gx-kpi-num"><?= $stats['pending'] ?></div>
            <div class="gx-kpi-sub">Waiting for your decision</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-regular fa-clock"></i></div>
    </div>
    <div class="gx-kpi emerald">
        <div>
            <div class="gx-kpi-lbl">Upcoming Departures</div>
            <div class="gx-kpi-num"><?= $stats['upcoming'] ?></div>
            <div class="gx-kpi-sub">Scheduled trips</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-regular fa-calendar-check"></i></div>
    </div>
    <div class="gx-kpi teal">
        <div>
            <div class="gx-kpi-lbl">Active Fleet &amp; Routes</div>
            <div class="gx-kpi-num"><?= $stats['buses'] ?> / <?= $stats['routes'] ?></div>
            <div class="gx-kpi-sub">Buses &amp; active routes</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-bus"></i></div>
    </div>
    <div class="gx-kpi forest">
        <div>
            <div class="gx-kpi-lbl">Approval Rate</div>
            <div class="gx-kpi-num"><?= $approvalRate === null ? '—' : $approvalRate . '%' ?></div>
            <div class="gx-kpi-sub"><?= $stats['approved'] ?> approved bookings</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
    </div>
</section>

<!-- Quick-Access Module Strip -->
<section class="gx-mod-grid gx-mod-6">
    <a class="gx-mod" href="<?= e(url('operator/bookings.php?status=pending')) ?>"><i class="fa-solid fa-ticket"></i><strong>Bookings</strong><span>Approve or reject</span></a>
    <a class="gx-mod" href="<?= e(url('operator/schedules.php')) ?>"><i class="fa-regular fa-calendar-days"></i><strong>Schedules</strong><span>Departures &amp; fares</span></a>
    <a class="gx-mod" href="<?= e(url('operator/buses.php')) ?>"><i class="fa-solid fa-bus"></i><strong>Buses &amp; Seats</strong><span>Fleet &amp; media</span></a>
    <a class="gx-mod" href="<?= e(url('operator/routes.php')) ?>"><i class="fa-solid fa-route"></i><strong>Routes</strong><span>Stops &amp; timing</span></a>
    <a class="gx-mod" href="<?= e(url('operator/tracking.php')) ?>"><i class="fa-solid fa-location-dot"></i><strong>Live Tracking</strong><span>Share bus GPS</span></a>
    <a class="gx-mod" href="<?= e(url('operator/verify.php')) ?>"><i class="fa-solid fa-qrcode"></i><strong>Verify Ticket</strong><span>Scan &amp; board</span></a>
</section>

<div class="grid grid-2">
    <section class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Needs Your Decision</h2>
            <a href="<?= e(url('operator/bookings.php?status=pending')) ?>">View all →</a>
        </div>
        <?php if (!$pending): ?>
            <p class="muted">No pending booking requests right now.</p>
        <?php else: ?>
            <ul class="gx-list">
                <?php foreach ($pending as $p):
                    $parts = preg_split('/\s+/', trim($p['contact_name']));
                    $ini = mb_strtoupper(mb_substr($parts[0] ?? 'P', 0, 1) . mb_substr($parts[1] ?? '', 0, 1)); ?>
                    <li>
                        <span class="gx-av"><?= e($ini) ?></span>
                        <div class="gx-list-mid">
                            <strong><?= e($p['contact_name']) ?> · <?= e(booking_seat_labels((int) $p['id'])) ?></strong>
                            <small><?= e($p['booking_reference']) ?> · <?= e($p['source']) ?> → <?= e($p['destination']) ?> · <?= e(fmt_date($p['travel_date'])) ?></small>
                        </div>
                        <div class="gx-list-end">
                            <strong><?= e(npr($p['total_fare'])) ?></strong>
                            <small style="color:var(--warn)">Exp <?= e(date('g:i A', strtotime($p['hold_expires_at']))) ?></small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Today's Departures &amp; Occupancy</h2>
            <a href="<?= e(url('operator/schedules.php')) ?>">All schedules →</a>
        </div>
        <?php if (!$today): ?>
            <p class="muted">No departures scheduled for today.</p>
        <?php else: ?>
            <?php foreach ($today as $t):
                $tot = max(1, (int) $t['total']);
                $pct = min(100, (int) round(((int) $t['booked'] / $tot) * 100)); ?>
                <div class="gx-prog">
                    <div class="gx-prog-top">
                        <span><strong><?= e(fmt_time($t['departure_time'])) ?></strong> · <?= e($t['source']) ?> → <?= e($t['destination']) ?> <small class="muted">(<?= e($t['bus_name']) ?>)</small></span>
                        <span><strong><?= (int) $t['booked'] ?>/<?= (int) $t['total'] ?></strong> · <a href="<?= e(url('operator/manifest.php?schedule=' . $t['id'])) ?>">Manifest</a></span>
                    </div>
                    <div class="gx-prog-bar"><span style="width:<?= $pct ?>%"></span></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
