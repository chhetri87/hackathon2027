<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();
expire_holds();

$status  = input('status', 'all');
$allowed = ['all', 'pending', 'approved', 'rejected', 'cancelled', 'completed', 'expired'];
if (!in_array($status, $allowed, true)) {
    $status = 'all';
}

$sql = "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination, b.bus_name, o.organization_name
        FROM bookings bk
        JOIN schedules s ON s.id = bk.schedule_id
        JOIN routes r    ON r.id = s.route_id
        JOIN buses b     ON b.id = s.bus_id
        JOIN operators o ON o.id = b.operator_id";
$params = [];
if ($status !== 'all') {
    $sql .= ' WHERE bk.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY bk.created_at DESC LIMIT 150';
$bookings = db_all($sql, $params);

$pageTitle  = 'Booking Monitoring';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="row" style="margin-bottom:14px">
    <?php foreach ($allowed as $st): ?>
        <a class="btn btn-sm <?= $status === $st ? 'btn-primary' : '' ?>" href="<?= e(url('admin/bookings.php?status=' . $st)) ?>"><?= e(ucfirst($st)) ?></a>
    <?php endforeach; ?>
</div>

<section class="card">
    <h2>Platform bookings (<?= count($bookings) ?>)</h2>
    <?php if (!$bookings): ?>
        <div class="empty"><div class="icon">🎫</div><p>No matching bookings found.</p></div>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Reference</th><th>Journey</th><th>Operator</th><th>Passenger</th><th>Seats &amp; fare</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($bookings as $bk): ?>
                <tr>
                    <td><span class="ref" style="font-size:.88rem"><?= e($bk['booking_reference']) ?></span><br><small><?= e(fmt_datetime($bk['created_at'])) ?></small></td>
                    <td><strong><?= e($bk['source']) ?> → <?= e($bk['destination']) ?></strong><br><small><?= e(fmt_date($bk['travel_date'])) ?> · <?= e(fmt_time($bk['departure_time'])) ?></small></td>
                    <td><?= e($bk['organization_name']) ?><br><small><?= e($bk['bus_name']) ?></small></td>
                    <td><?= e($bk['contact_name']) ?><br><small><?= e($bk['contact_phone']) ?></small></td>
                    <td><strong><?= e(booking_seat_labels((int) $bk['id'])) ?></strong><br><small><?= e(npr($bk['total_fare'])) ?></small></td>
                    <td><?= status_badge($bk['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
