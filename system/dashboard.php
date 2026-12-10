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

// Live active routes from approved operators (including newly added routes without a schedule yet)
$liveRoutes = db_all(
    "SELECT r.id AS route_id, r.source, r.destination, r.estimated_duration_min, r.created_at AS route_created_at,
            o.organization_name,
            s.id AS schedule_id, s.travel_date, s.departure_time, s.fare, s.bus_id,
            bu.bus_name
     FROM routes r
     JOIN operators o ON o.id = r.operator_id
     LEFT JOIN schedules s ON s.id = (
         SELECT s2.id FROM schedules s2
         JOIN buses b2 ON b2.id = s2.bus_id
         WHERE s2.route_id = r.id AND s2.status = 'scheduled' AND s2.travel_date >= CURDATE() AND b2.active = 1
         ORDER BY s2.travel_date ASC, s2.departure_time ASC
         LIMIT 1
     )
     LEFT JOIN buses bu ON bu.id = s.bus_id
     WHERE r.active = 1 AND o.verification_status = 'approved'
     ORDER BY r.created_at DESC, r.id DESC
     LIMIT 8"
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
    <a class="gx-mod" href="<?= e(url('search.php')) ?>"><i class="fa-solid fa-magnifying-glass"></i><strong>Search Buses</strong><span>Routes &amp; seats</span></a>
    <a class="gx-mod" href="<?= e(url('my_bookings.php')) ?>"><i class="fa-solid fa-ticket"></i><strong>My Bookings</strong><span>Track status</span></a>
    <a class="gx-mod" href="<?= e(url($latestTicket ? 'ticket.php?ref=' . urlencode($latestTicket['booking_reference']) : 'my_bookings.php')) ?>"><i class="fa-solid fa-qrcode"></i><strong>Digital Ticket</strong><span>View &amp; print QR</span></a>
    <a class="gx-mod" href="<?= e(url('tracking.php')) ?>"><i class="fa-solid fa-location-dot"></i><strong>Live Tracking</strong><span>Bus location</span></a>
    <a class="gx-mod" href="<?= e(url('lost_found.php')) ?>"><i class="fa-solid fa-suitcase"></i><strong>Lost &amp; Found</strong><span>Report &amp; claim</span></a>
    <a class="gx-mod" href="<?= e(url('reviews.php')) ?>"><i class="fa-solid fa-star"></i><strong>Reviews</strong><span>Rate trips</span></a>
</section>

<!-- 2-Column Content Row -->
<section class="grid grid-2">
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
            <h2>Upcoming Trip &amp; Quick Actions</h2>
            <?php if ($nextTrip): ?>
                <a href="<?= e(url('booking.php?ref=' . urlencode($nextTrip['booking_reference']))) ?>">View trip →</a>
            <?php endif; ?>
        </div>
        <?php if ($nextTrip): ?>
            <div class="summary-box" style="margin-bottom:16px;background:#f3faf6;border-color:#c2e5d4">
                <div class="row between" style="margin-bottom:6px">
                    <strong><?= e($nextTrip['source']) ?> → <?= e($nextTrip['destination']) ?></strong>
                    <?= status_badge($nextTrip['status']) ?>
                </div>
                <div class="muted" style="font-size:.86rem">
                    <i class="fa-regular fa-calendar"></i> <?= e(fmt_date($nextTrip['travel_date'])) ?> · <?= e(fmt_time($nextTrip['departure_time'])) ?><br>
                    <i class="fa-solid fa-bus"></i> <?= e($nextTrip['bus_name']) ?> (<?= e($nextTrip['organization_name']) ?>) · <?= e(npr($nextTrip['total_fare'])) ?>
                </div>
            </div>
        <?php else: ?>
            <div class="summary-box" style="margin-bottom:16px">
                <strong>No upcoming trip scheduled</strong>
                <p class="muted" style="margin:4px 0 10px;font-size:.86rem">Search available routes and request your preferred seat.</p>
                <a class="btn btn-sm btn-solid-pill" href="<?= e(url('search.php')) ?>"><i class="fa-solid fa-magnifying-glass"></i> Search Buses</a>
            </div>
        <?php endif; ?>

        <ul class="qlink-list">
            <li><a href="<?= e(url($latestTicket ? 'ticket.php?ref=' . urlencode($latestTicket['booking_reference']) : 'my_bookings.php')) ?>"><span class="qlink-ic" style="background:#dcfce7;color:#15803d"><i class="fa-solid fa-download"></i></span> Download Latest QR Ticket</a></li>
            <li><a href="<?= e(url('tracking.php')) ?>"><span class="qlink-ic" style="background:#ccfbf1;color:#0f766e"><i class="fa-solid fa-location-dot"></i></span> Track Live Bus Location</a></li>
            <li><a href="<?= e(url($nextTrip ? 'booking.php?ref=' . urlencode($nextTrip['booking_reference']) : 'my_bookings.php')) ?>"><span class="qlink-ic" style="background:#fee2e2;color:#b91c1c"><i class="fa-solid fa-xmark"></i></span> Manage / Cancel Booking</a></li>
            <li><a href="<?= e(url('complaints.php')) ?>"><span class="qlink-ic" style="background:#dbeafe;color:#1d4ed8"><i class="fa-solid fa-headset"></i></span> File Operator / Traffic Police Complaint</a></li>
            <li><a href="<?= e(url('lost_found.php')) ?>"><span class="qlink-ic" style="background:#fef3c7;color:#b45309"><i class="fa-solid fa-suitcase"></i></span> Report Lost or Found Item</a></li>
            <li><a href="<?= e(url('reviews.php')) ?>"><span class="qlink-ic" style="background:#f3e8ff;color:#7e22ce"><i class="fa-solid fa-star"></i></span> Rate &amp; Review Completed Trip</a></li>
        </ul>
    </div>
</section>

<!-- Live Operator Routes & Updates -->
<section class="grid grid-2" style="margin-top:18px">
    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2><i class="fa-solid fa-route" style="color:var(--brand);margin-right:6px"></i> Available Routes &amp; Schedules</h2>
            <a href="<?= e(url('search.php')) ?>">Search all →</a>
        </div>
        <?php if (!$liveRoutes): ?>
            <p class="muted">No active operator routes published yet.</p>
        <?php else: ?>
            <ul class="gx-list">
                <?php foreach ($liveRoutes as $lr):
                    $hasSched = !empty($lr['schedule_id']);
                    $left = $hasSched ? seats_available((int) $lr['schedule_id'], (int) $lr['bus_id']) : 0; ?>
                    <li>
                        <span class="gx-av"><i class="fa-solid fa-route"></i></span>
                        <div class="gx-list-mid">
                            <strong><?= e($lr['source']) ?> → <?= e($lr['destination']) ?></strong>
                            <small>
                                <?= e($lr['organization_name']) ?> · ~<?= e(fmt_duration((int) $lr['estimated_duration_min'])) ?>
                                <?php if ($hasSched): ?>
                                    · Next: <?= e(fmt_date($lr['travel_date'])) ?> <?= e(fmt_time($lr['departure_time'])) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                        <div class="gx-list-end">
                            <?php if ($hasSched): ?>
                                <strong><?= e(npr($lr['fare'])) ?></strong>
                                <small style="display:block;color:<?= $left <= 5 ? 'var(--accent)' : 'var(--brand)' ?>;font-weight:600"><?= $left ?> seat<?= $left === 1 ? '' : 's' ?> left</small>
                                <?php if ($left > 0): ?>
                                    <a class="btn btn-sm btn-primary" style="margin-top:4px;padding:3px 10px;font-size:.76rem" href="<?= e(url('schedule.php?id=' . (int) $lr['schedule_id'])) ?>">Book</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-info">New Route</span>
                                <small style="display:block;margin-top:3px" class="muted">Schedule soon</small>
                            <?php endif; ?>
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
