<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();
expire_holds();

$stats = [
    'users'       => (int) db_val('SELECT COUNT(*) FROM users'),
    'ops_pending' => (int) db_val("SELECT COUNT(*) FROM operators WHERE verification_status = 'pending'"),
    'ops_ok'      => (int) db_val("SELECT COUNT(*) FROM operators WHERE verification_status = 'approved'"),
    'buses'       => (int) db_val('SELECT COUNT(*) FROM buses WHERE active = 1'),
    'routes'      => (int) db_val('SELECT COUNT(*) FROM routes WHERE active = 1'),
    'bookings'    => (int) db_val('SELECT COUNT(*) FROM bookings'),
    'complaints'  => (int) db_val("SELECT COUNT(*) FROM complaints WHERE status IN ('submitted','under_review')"),
];

$pendingOps = db_all(
    "SELECT o.*, u.full_name, u.email FROM operators o JOIN users u ON u.id = o.user_id
     WHERE o.verification_status = 'pending' ORDER BY o.created_at LIMIT 5"
);
$recentBookings = db_all(
    "SELECT bk.booking_reference, bk.status, bk.total_fare, bk.created_at, s.travel_date, r.source, r.destination, o.organization_name
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses b     ON b.id = s.bus_id
     JOIN operators o ON o.id = b.operator_id
     ORDER BY bk.created_at DESC LIMIT 8"
);

$pageTitle = 'SuperAdmin overview';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="grid grid-4" style="margin-bottom:18px">
    <div class="stat <?= $stats['ops_pending'] ? 'alert-stat' : '' ?>"><div class="num"><?= $stats['ops_pending'] ?></div><div class="lbl">Pending operator apps</div></div>
    <div class="stat"><div class="num"><?= $stats['ops_ok'] ?></div><div class="lbl">Approved operators</div></div>
    <div class="stat"><div class="num"><?= $stats['buses'] ?> / <?= $stats['routes'] ?></div><div class="lbl">Active buses / routes</div></div>
    <div class="stat <?= $stats['complaints'] ? 'alert-stat' : '' ?>"><div class="num"><?= $stats['complaints'] ?></div><div class="lbl">Open complaints</div></div>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="row between"><h2>Operator applications</h2><a href="<?= e(url('admin/operators.php')) ?>">Manage all →</a></div>
        <?php if (!$pendingOps): ?>
            <p class="muted">No pending operator applications.</p>
        <?php else: ?>
            <?php foreach ($pendingOps as $po): ?>
                <div class="summary-box" style="margin-bottom:8px">
                    <div class="row between">
                        <strong><?= e($po['organization_name']) ?></strong>
                        <small><?= e(fmt_datetime($po['created_at'])) ?></small>
                    </div>
                    <small><?= e($po['full_name']) ?> · <?= e($po['email']) ?> · Reg: <?= e($po['registration_number']) ?></small>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Recent bookings (<?= $stats['bookings'] ?> total)</h2>
        <?php if (!$recentBookings): ?>
            <p class="muted">No bookings yet.</p>
        <?php else: ?>
            <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Ref</th><th>Route</th><th>Fare</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($recentBookings as $rb): ?>
                    <tr>
                        <td class="ref" style="font-size:.85rem"><?= e($rb['booking_reference']) ?></td>
                        <td><?= e($rb['source']) ?> → <?= e($rb['destination']) ?><br><small><?= e($rb['organization_name']) ?> · <?= e(fmt_date($rb['travel_date'])) ?></small></td>
                        <td><?= e(npr($rb['total_fare'])) ?></td>
                        <td><?= status_badge($rb['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
