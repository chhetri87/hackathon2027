<?php
$self = basename($_SERVER['SCRIPT_NAME'] ?? '');
$pendingOps = (int) db_val("SELECT COUNT(*) FROM operators WHERE verification_status = 'pending'");
$openComp   = (int) db_val("SELECT COUNT(*) FROM complaints WHERE status IN ('submitted','under_review')");
$tabs = [
    'index.php'      => 'Overview',
    'operators.php'  => 'Operators' . ($pendingOps ? " ({$pendingOps})" : ''),
    'users.php'      => 'Users',
    'complaints.php' => 'Complaints' . ($openComp ? " ({$openComp})" : ''),
    'audit.php'      => 'Audit log',
];
?>
<div class="page-head">
    <div>
        <h1>SuperAdmin</h1>
        <div class="muted">Platform oversight &amp; moderation</div>
    </div>
</div>
<nav class="dash-nav" aria-label="SuperAdmin sections">
    <?php foreach ($tabs as $file => $label): ?>
        <a href="<?= e(url('admin/' . $file)) ?>" class="<?= $self === $file ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
