<?php
$self = basename($_SERVER['SCRIPT_NAME'] ?? '');
$pendingCount = (int) db_val(
    "SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id
     WHERE b.operator_id = ? AND bk.status = 'pending'",
    [$op['id']]
);
$openComplaints = (int) db_val("SELECT COUNT(*) FROM complaints WHERE operator_id = ? AND recipient_type = 'operator' AND status IN ('submitted','under_review')", [$op['id']]);
$tabs = [
    'index.php'      => 'Dashboard',
    'bookings.php'   => 'Booking requests' . ($pendingCount ? " ({$pendingCount})" : ''),
    'schedules.php'  => 'Schedules & fares',
    'buses.php'      => 'Vehicles & seats',
    'rentals.php'    => 'Rental services',
    'routes.php'     => 'Routes & stops',
    'verify.php'     => 'Verify ticket',
    'complaints.php' => 'Complaints' . ($openComplaints ? " ({$openComplaints})" : ''),
    'profile.php'    => 'Profile & policy',
];
?>
<div class="page-head">
    <div>
        <h1><?= e($op['organization_name']) ?></h1>
        <div class="muted">Yatayat Operator dashboard · <?= status_badge($op['verification_status']) ?></div>
    </div>
</div>
<nav class="dash-nav" aria-label="Operator sections">
    <?php foreach ($tabs as $file => $label): ?>
        <a href="<?= e(url('operator/' . $file)) ?>" class="<?= $self === $file || ($self === 'manifest.php' && $file === 'schedules.php') ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
