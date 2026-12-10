<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
expire_holds();

$uid = (int) $user['id'];
$stats = [
    'total'      => (int) db_val('SELECT COUNT(*) FROM bookings WHERE passenger_id = ?', [$uid]),
    'approved'   => (int) db_val("SELECT COUNT(*) FROM bookings WHERE passenger_id = ? AND status IN ('approved','completed')", [$uid]),
    'pending'    => (int) db_val("SELECT COUNT(*) FROM bookings WHERE passenger_id = ? AND status = 'pending'", [$uid]),
    'complaints' => (int) db_val("SELECT COUNT(*) FROM complaints WHERE passenger_id = ? AND status IN ('submitted','under_review')", [$uid]),
];

$recentBookings = db_all(
    "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination, r.estimated_duration_min,
            bu.bus_name, o.organization_name, t.status AS ticket_status
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     LEFT JOIN tickets t ON t.booking_id = bk.id
     WHERE bk.passenger_id = ?
     ORDER BY bk.created_at DESC
     LIMIT 5",
    [$uid]
);

$nextTrip = db_one(
    "SELECT bk.booking_reference, bk.status, bk.total_fare, s.travel_date, s.departure_time, r.source, r.destination, r.estimated_duration_min, bu.bus_name, o.organization_name
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.passenger_id = ? AND bk.status IN ('approved','pending') AND s.travel_date >= CURDATE()
     ORDER BY s.travel_date ASC, s.departure_time ASC
     LIMIT 1",
    [$uid]
);

$latestTicket = db_one(
    "SELECT bk.booking_reference FROM bookings bk JOIN tickets t ON t.booking_id = bk.id
     WHERE bk.passenger_id = ? AND bk.status IN ('approved','completed')
     ORDER BY bk.created_at DESC LIMIT 1",
    [$uid]
);

$recentBills = db_all(
    "SELECT bk.id, bk.booking_reference, bk.total_fare, bk.payment_method, bk.payment_status, bk.payment_ref, bk.paid_at, bk.created_at,
            s.travel_date, r.source, r.destination, o.organization_name
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.passenger_id = ? AND bk.status IN ('approved','completed')
     ORDER BY COALESCE(bk.paid_at, bk.decided_at, bk.created_at) DESC
     LIMIT 5",
    [$uid]
);

// Live upcoming schedules uploaded by approved operators (newest uploaded first so new schedules show immediately!)
$liveSchedules = db_all(
    "SELECT s.id AS schedule_id, s.travel_date, s.departure_time, s.fare, s.bus_id, s.created_at AS sched_created_at,
            r.id AS route_id, r.source, r.destination, r.estimated_duration_min,
            bu.bus_name, bu.bus_type, o.organization_name
     FROM schedules s
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE s.status = 'scheduled' AND TIMESTAMP(s.travel_date, s.departure_time) > NOW()
       AND r.active = 1 AND bu.active = 1 AND o.verification_status = 'approved'
     ORDER BY s.created_at DESC, s.id DESC
     LIMIT 10"
);

// Latest operator route/schedule/fare updates (from audit_logs) + passenger's own recent alerts
$opUpdates = db_all(
    "SELECT a.action, a.details, a.created_at, o.organization_name
     FROM audit_logs a
     JOIN operators o ON o.user_id = a.actor_id
     WHERE a.action IN ('route_added','route_activated','schedule_added','fare_updated','schedule_cancelled','bus_added','tracking_started')
       AND o.verification_status = 'approved'
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 6"
);
$myAlerts = db_all(
    'SELECT title, message, link, created_at, read_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 4',
    [$uid]
);

$pageTitle = 'Passenger Dashboard';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Passenger Dashboard</span></div>
    <h1>Welcome back, <?= e(explode(' ', $user['full_name'])[0]) ?></h1>
    <p>Track your bus bookings, download QR tickets, and plan your next trip across Nepal.</p>
</div>

<!-- 4 Gradient KPI Cards -->
<section class="gx-kpi-grid">
    <div class="gx-kpi emerald">
        <div>
            <div class="gx-kpi-lbl">Total Bookings</div>
            <div class="gx-kpi-num"><?= $stats['total'] ?></div>
            <div class="gx-kpi-sub">All-time seat requests</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-ticket"></i></div>
    </div>
    <div class="gx-kpi teal">
        <div>
            <div class="gx-kpi-lbl">Confirmed Trips</div>
            <div class="gx-kpi-num"><?= $stats['approved'] ?></div>
            <div class="gx-kpi-sub">Approved &amp; completed</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
    </div>
    <div class="gx-kpi amber">
        <div>
            <div class="gx-kpi-lbl">Pending Requests</div>
            <div class="gx-kpi-num"><?= $stats['pending'] ?></div>
            <div class="gx-kpi-sub">Awaiting operator review</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-regular fa-clock"></i></div>
    </div>
    <div class="gx-kpi forest">
        <div>
            <div class="gx-kpi-lbl">Open Complaints</div>
            <div class="gx-kpi-num"><?= $stats['complaints'] ?></div>
            <div class="gx-kpi-sub">Active support cases</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-headset"></i></div>
    </div>
</section>

<!-- Quick-Access Module Strip -->
<section class="gx-mod-grid gx-mod-6">
    <a class="gx-mod" href="<?= e(url('search.php')) ?>"><i class="fa-solid fa-magnifying-glass"></i><strong>Search Vehicles</strong><span>Buses, Jeeps &amp; seats</span></a>
    <a class="gx-mod" href="<?= e(url('my_bookings.php')) ?>"><i class="fa-solid fa-ticket"></i><strong>My Bookings</strong><span>Track status</span></a>
    <a class="gx-mod" href="<?= e(url('ticket.php')) ?>"><i class="fa-solid fa-qrcode"></i><strong>Digital Ticket</strong><span>View &amp; choose QR</span></a>
    <a class="gx-mod" href="<?= e(url('tracking.php')) ?>"><i class="fa-solid fa-location-dot"></i><strong>Live Tracking</strong><span>Bus location</span></a>
    <a class="gx-mod" href="<?= e(url('lost_found.php')) ?>"><i class="fa-solid fa-suitcase"></i><strong>Lost &amp; Found</strong><span>Report &amp; claim</span></a>
    <a class="gx-mod" href="<?= e(url('reviews.php')) ?>"><i class="fa-solid fa-star"></i><strong>Reviews</strong><span>Rate trips</span></a>
</section>

<!-- Recent Bookings -->
<section>
    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Recent Bookings</h2>
            <a href="<?= e(url('my_bookings.php')) ?>">View all →</a>
        </div>
        <?php if (!$recentBookings): ?>
            <div class="empty" style="padding:20px 8px">
                <p>No bookings yet.</p>
                <a class="btn btn-sm btn-solid-pill" href="<?= e(url('search.php')) ?>">Find a bus</a>
            </div>
        <?php else: ?>
            <ul class="gx-list">
                <?php foreach ($recentBookings as $b): ?>
                    <li>
                        <span class="gx-av"><i class="fa-solid fa-bus"></i></span>
                        <div class="gx-list-mid">
                            <strong><?= e($b['source']) ?> → <?= e($b['destination']) ?></strong>
                            <small>
                                <?= e($b['booking_reference']) ?> · <?= e(fmt_date($b['travel_date'])) ?> <?= e(fmt_time($b['departure_time'])) ?> · Seats <?= e(booking_seat_labels((int) $b['id'])) ?>
                            </small>
                        </div>
                        <div class="gx-list-end">
                            <strong><?= e(npr($b['total_fare'])) ?></strong>
                            <?= status_badge($b['status']) ?>
                            <div style="margin-top:3px;font-size:.76rem">
                                <a href="<?= e(url('booking.php?ref=' . urlencode($b['booking_reference']))) ?>">Details</a>
                                <?php if (in_array($b['status'], ['approved', 'completed'], true) && $b['ticket_status']): ?>
                                    · <a href="<?= e(url('ticket.php?ref=' . urlencode($b['booking_reference']))) ?>">Ticket</a>
                                    · <a href="<?= e(url('bill.php?ref=' . urlencode($b['booking_reference']))) ?>">Bill</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

<?php if ($recentBills): ?>
<section class="card" style="margin-top:18px">
    <div class="widget-head">
        <h2><i class="fa-solid fa-file-invoice-dollar" style="color:var(--brand);margin-right:6px"></i> Payment Bills &amp; Receipts</h2>
        <span class="hint">Generated automatically after payment</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Bill No.</th>
                    <th>Route &amp; Operator</th>
                    <th>Payment</th>
                    <th>Amount</th>
                    <th>Issued</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentBills as $bl): $billNo = 'INV-' . str_replace('GG-', '', $bl['booking_reference']); ?>
                <tr>
                    <td class="ref"><strong><?= e($billNo) ?></strong></td>
                    <td>
                        <strong><?= e($bl['source']) ?> → <?= e($bl['destination']) ?></strong><br>
                        <small class="muted"><?= e($bl['organization_name']) ?> · <?= e(fmt_date($bl['travel_date'])) ?></small>
                    </td>
                    <td>
                        <?php if (($bl['payment_status'] ?? 'unpaid') === 'paid'): ?>
                            <span class="badge badge-approved">Paid · <?= e(strtoupper((string) ($bl['payment_method'] ?: 'online'))) ?></span>
                        <?php else: ?>
                            <span class="badge badge-pending">Counter</span>
                        <?php endif; ?>
                        <?php if (!empty($bl['payment_ref'])): ?>
                            <br><small class="muted">Ref: <?= e($bl['payment_ref']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><strong><?= e(npr($bl['total_fare'])) ?></strong></td>
                    <td><small><?= e(fmt_datetime($bl['paid_at'] ?: $bl['created_at'])) ?></small></td>
                    <td class="row" style="gap:6px">
                        <a class="btn btn-sm btn-primary" href="<?= e(url('bill.php?ref=' . urlencode($bl['booking_reference']))) ?>" style="text-decoration:none"><i class="fa-solid fa-receipt"></i> Bill</a>
                        <a class="btn btn-sm" href="<?= e(url('ticket.php?ref=' . urlencode($bl['booking_reference']))) ?>" style="text-decoration:none"><i class="fa-solid fa-qrcode"></i> Ticket</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<!-- Live Operator Schedules & Updates -->
<section class="grid grid-2" style="margin-top:18px">
    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2><i class="fa-solid fa-calendar-days" style="color:var(--brand);margin-right:6px"></i> Latest Operator Schedules</h2>
            <a href="<?= e(url('routes.php')) ?>">All routes →</a>
        </div>
        <?php if (!$liveSchedules): ?>
            <p class="muted">No upcoming operator schedules published yet.</p>
        <?php else: ?>
            <ul class="gx-list">
                <?php foreach ($liveSchedules as $ls):
                    $left = seats_available((int) $ls['schedule_id'], (int) $ls['bus_id']); ?>
                    <li>
                        <span class="gx-av"><i class="fa-solid fa-bus"></i></span>
                        <div class="gx-list-mid">
                            <strong><?= e($ls['source']) ?> → <?= e($ls['destination']) ?></strong>
                            <small>
                                <?= e($ls['organization_name']) ?> · <?= e($ls['bus_name']) ?> (<?= e($ls['bus_type']) ?>)<br>
                                <i class="fa-regular fa-calendar"></i> <?= e(fmt_date($ls['travel_date'])) ?> at <strong><?= e(fmt_time($ls['departure_time'])) ?></strong> · <?= $left ?> seat<?= $left === 1 ? '' : 's' ?> left
                            </small>
                        </div>
                        <div class="gx-list-end">
                            <strong><?= e(npr($ls['fare'])) ?></strong>
                            <div style="margin-top:4px">
                                <?php if ($left > 0): ?>
                                    <a class="btn btn-sm btn-primary" style="padding:3px 10px;font-size:.76rem;text-decoration:none" href="<?= e(url('schedule.php?id=' . (int) $ls['schedule_id'])) ?>">Book</a>
                                <?php else: ?>
                                    <span class="badge badge-bad">Full</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2><i class="fa-solid fa-bullhorn" style="color:var(--brand);margin-right:6px"></i> Operator Updates &amp; Alerts</h2>
            <a href="<?= e(url('notifications.php')) ?>">All alerts →</a>
        </div>
        <?php if (!$opUpdates && !$myAlerts): ?>
            <p class="muted">No recent operator updates yet.</p>
        <?php else: ?>
            <ul class="act-list">
                <?php foreach ($opUpdates as $u):
                    $tone = str_contains($u['action'], 'cancel') ? 'r' : (str_contains($u['action'], 'fare') ? 'a' : 'g');
                    $ic   = str_contains($u['action'], 'route') ? 'fa-route' : (str_contains($u['action'], 'fare') ? 'fa-tag' : (str_contains($u['action'], 'tracking') ? 'fa-location-dot' : 'fa-bus')); ?>
                    <li>
                        <span class="act-ic <?= $tone ?>" aria-hidden="true"><i class="fa-solid <?= $ic ?>"></i></span>
                        <div class="act-body">
                            <strong><?= e($u['organization_name']) ?> · <?= e(ucfirst(str_replace('_', ' ', $u['action']))) ?></strong>
                            <span><?= e($u['details'] ?: 'Updated service details') ?></span>
                        </div>
                        <span class="act-time"><?= e(time_ago($u['created_at'])) ?></span>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($myAlerts as $al): ?>
                    <li>
                        <span class="act-ic b" aria-hidden="true"><i class="fa-regular fa-bell"></i></span>
                        <div class="act-body">
                            <strong><?= $al['link'] ? '<a href="' . e(url($al['link'])) . '" style="text-decoration:none;color:inherit">' . e($al['title']) . '</a>' : e($al['title']) ?></strong>
                            <span><?= e($al['message']) ?></span>
                        </div>
                        <span class="act-time"><?= e(time_ago($al['created_at'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
