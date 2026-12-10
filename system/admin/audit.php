<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$logs = db_all(
    'SELECT a.*, u.full_name, u.email, u.role
     FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id
     ORDER BY a.created_at DESC, a.id DESC LIMIT 150'
);

$pageTitle = 'Audit log';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="card">
    <h2>Audit log</h2>
    <?php if (!$logs): ?>
        <p class="muted">No audit events recorded yet.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td><small><?= e(fmt_datetime($l['created_at'])) ?></small></td>
                    <td><?= $l['full_name'] ? e($l['full_name']) . '<br><small>' . e($l['role']) . '</small>' : '<span class="muted">System</span>' ?></td>
                    <td><code><?= e($l['action']) ?></code></td>
                    <td><?= e($l['entity_type']) ?><?= $l['entity_id'] ? ' #' . (int) $l['entity_id'] : '' ?></td>
                    <td><?= e($l['details'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
