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
            <div class="alert alert-warn"><strong>Application under review.</strong> A <?= e(setting('site_name', APP_NAME)) ?> SuperAdmin is verifying your organisation. You will be able to add vehicles, routes and schedules once approved.</div>
        <?php elseif ($op['verification_status'] === 'rejected'): ?>
            <div class="alert alert-error"><strong>Application rejected.</strong> <?= $op['review_note'] ? 'Reason: ' . e($op['review_note']) : '' ?> Please contact support.</div>
        <?php else: ?>
            <div class="alert alert-error"><strong>Operator account suspended.</strong> <?= $op['review_note'] ? 'Reason: ' . e($op['review_note']) : '' ?> Your vehicles are hidden from search.</div>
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

$rentalPending = 0;
$recentRentals = [];
try {
    $rentalPending = (int) db_val("SELECT COUNT(*) FROM rental_requests WHERE operator_id = ? AND status = 'pending'", [$opId]);
    $recentRentals = db_all(
        "SELECT id, full_name, phone, vehicle_type, drive_option, pickup, destination, travel_date, days, hours, total_amount, paid_amount, payment_status, status, created_at
         FROM rental_requests
         WHERE operator_id = ?
         ORDER BY created_at DESC
         LIMIT 5",
        [$opId]
    );
} catch (Throwable $ignored) {}

$stats = [
    'buses'    => (int) db_val('SELECT COUNT(*) FROM buses WHERE operator_id = ? AND active = 1', [$opId]),
    'routes'   => (int) db_val('SELECT COUNT(*) FROM routes WHERE operator_id = ? AND active = 1', [$opId]),
    'upcoming' => (int) db_val("SELECT COUNT(*) FROM schedules s JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND TIMESTAMP(s.travel_date, s.departure_time) > NOW() AND s.status = 'scheduled'", [$opId]),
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
$upcomingDeps = db_all(
    "SELECT s.*, b.bus_name, b.bus_type, b.id AS bus_id, r.source, r.destination,
            (SELECT COUNT(*) FROM booking_seats bs WHERE bs.schedule_id = s.id AND bs.is_active = 1) AS booked,
            (SELECT COUNT(*) FROM seats st WHERE st.bus_id = b.id AND st.active = 1) AS total
     FROM schedules s JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id
     WHERE b.operator_id = ? AND s.status = 'scheduled' AND TIMESTAMP(s.travel_date, s.departure_time) > NOW()
     ORDER BY s.travel_date ASC, s.departure_time ASC
     LIMIT 6",
    [$opId]
);

require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-bus"></i> <span>/</span> <span>Yatayat Operator</span></div>
    <h1><?= e($op['organization_name']) ?></h1>
    <p>Overview of your bookings, upcoming departures, fleet occupancy, and rental requests.</p>
</div>

<!-- 4 Clickable Gradient KPI Cards -->
<section class="gx-kpi-grid">
    <a class="gx-kpi amber" href="<?= e(url('operator/bookings.php?status=pending')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Pending Requests</div>
            <div class="gx-kpi-num"><?= $stats['pending'] ?></div>
            <div class="gx-kpi-sub"><?= $rentalPending ? $rentalPending . ' rental pending too' : 'Waiting for your decision' ?></div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-regular fa-clock"></i></div>
    </a>
    <a class="gx-kpi emerald" href="<?= e(url('operator/schedules.php')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Upcoming Departures</div>
            <div class="gx-kpi-num"><?= $stats['upcoming'] ?></div>
            <div class="gx-kpi-sub">Active scheduled trips</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-regular fa-calendar-check"></i></div>
    </a>
    <a class="gx-kpi teal" href="<?= e(url('operator/buses.php')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Active Fleet &amp; Routes</div>
            <div class="gx-kpi-num"><?= $stats['buses'] ?> / <?= $stats['routes'] ?></div>
            <div class="gx-kpi-sub">Vehicles &amp; active routes</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-bus"></i></div>
    </a>
    <a class="gx-kpi forest" href="<?= e(url('operator/bookings.php?status=approved')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Approval Rate</div>
            <div class="gx-kpi-num"><?= $approvalRate === null ? '—' : $approvalRate . '%' ?></div>
            <div class="gx-kpi-sub"><?= $stats['approved'] ?> approved bookings</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
    </a>
</section>

<div class="grid grid-2" style="margin-bottom:18px">
    <section class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Needs Your Decision</h2>
            <a href="<?= e(url('operator/bookings.php?status=pending')) ?>" style="text-decoration:none">View all →</a>
        </div>
        <?php if (!$pending): ?>
            <div class="empty" style="padding:32px 12px">
                <i class="fa-regular fa-circle-check" style="font-size:1.7rem;color:var(--brand);margin-bottom:6px;display:block"></i>
                <p style="margin:0">All caught up! No pending booking requests right now.</p>
            </div>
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
                            <div style="margin-top:4px">
                                <a class="btn btn-sm btn-primary" href="<?= e(url('operator/bookings.php?status=pending')) ?>" style="text-decoration:none;padding:3px 10px;font-size:.76rem">Review →</a>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Upcoming Departures &amp; Occupancy</h2>
            <a href="<?= e(url('operator/schedules.php')) ?>" style="text-decoration:none">All schedules →</a>
        </div>
        <?php if (!$upcomingDeps): ?>
            <div class="empty" style="padding:32px 12px">
                <i class="fa-regular fa-calendar" style="font-size:1.7rem;color:var(--brand);margin-bottom:6px;display:block"></i>
                <p style="margin:0">No upcoming departures scheduled.</p>
            </div>
        <?php else: ?>
            <?php foreach ($upcomingDeps as $t):
                $tot = max(1, (int) $t['total']);
                $pct = min(100, (int) round(((int) $t['booked'] / $tot) * 100)); ?>
                <div class="gx-prog">
                    <div class="gx-prog-top" style="align-items:center;gap:10px;flex-wrap:nowrap;justify-content:space-between">
                        <span style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                            <strong><?= e(fmt_date($t['travel_date'])) ?> · <?= e(fmt_time($t['departure_time'])) ?></strong> · <?= e($t['source']) ?> → <?= e($t['destination']) ?>
                            <small class="muted">(<?= e($t['bus_name']) ?>)</small>
                        </span>
                        <span class="row" style="gap:8px;align-items:center;flex-shrink:0">
                            <strong><?= (int) $t['booked'] ?>/<?= (int) $t['total'] ?></strong>
                            <a class="btn btn-sm" href="<?= e(url('operator/manifest.php?schedule=' . $t['id'])) ?>" style="text-decoration:none;padding:3px 10px;font-size:.76rem">Manifest</a>
                        </span>
                    </div>
                    <div class="gx-prog-bar"><span style="width:<?= $pct ?>%"></span></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>

<?php if ($recentRentals): ?>
<section class="card">
    <div class="widget-head">
        <h2><i class="fa-solid fa-key" style="color:var(--brand);margin-right:6px"></i> Recent Rental Requests</h2>
        <a href="<?= e(url('operator/rentals.php')) ?>" style="text-decoration:none">Manage rentals →</a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Passenger</th>
                    <th>Vehicle &amp; Route</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentRentals as $rr): ?>
                <tr>
                    <td>
                        <strong><?= e($rr['full_name']) ?></strong><br>
                        <small class="muted"><?= e($rr['phone']) ?></small>
                    </td>
                    <td>
                        <strong><?= e($rr['vehicle_type']) ?></strong> <span class="tag" style="font-size:.72rem"><?= e(($rr['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver') ?></span><br>
                        <small class="muted"><?= e($rr['pickup']) ?> → <?= e($rr['destination']) ?> · <?= e(fmt_date($rr['travel_date'])) ?></small>
                    </td>
                    <td>
                        <strong><?= e(npr((float) $rr['total_amount'])) ?></strong><br>
                        <?php if (($rr['payment_status'] ?? '') === 'paid'): ?>
                            <small style="color:#15803d;font-weight:600">Full Paid</small>
                        <?php elseif (($rr['payment_status'] ?? '') === 'partial'): ?>
                            <small style="color:#0369a1;font-weight:600">Advance: <?= e(npr((float) $rr['paid_amount'])) ?></small>
                        <?php else: ?>
                            <small class="muted">Unpaid</small>
                        <?php endif; ?>
                    </td>
                    <td><?= status_badge($rr['status'] ?? 'pending') ?></td>
                    <td><a class="btn btn-sm" href="<?= e(url('operator/rentals.php')) ?>" style="text-decoration:none">Open →</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
