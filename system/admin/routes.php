<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

if (is_post()) {
    csrf_verify();
    $routeId = input_int('route_id');
    $r = db_one('SELECT * FROM routes WHERE id = ?', [$routeId]);
    if ($r) {
        $next = $r['active'] ? 0 : 1;
        db_exec('UPDATE routes SET active = ? WHERE id = ?', [$next, $routeId]);
        audit($next ? 'admin_route_activated' : 'admin_route_deactivated', 'route', $routeId, "{$r['source']} → {$r['destination']}");
        flash('success', "Route {$r['source']} → {$r['destination']} " . ($next ? 'activated.' : 'deactivated.'));
    }
    redirect('admin/routes.php');
}

$routes = db_all(
    "SELECT r.*, o.organization_name,
            (SELECT COUNT(*) FROM schedules s WHERE s.route_id = r.id AND s.travel_date >= CURDATE() AND s.status = 'scheduled') AS upcoming_schedules
     FROM routes r JOIN operators o ON o.id = r.operator_id
     ORDER BY r.active DESC, r.source, r.destination"
);

$pageTitle  = 'Route Oversight';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>Platform routes (<?= count($routes) ?>)</h2>
    <?php if (!$routes): ?>
        <div class="empty"><div class="icon">🗺️</div><p>No routes created yet.</p></div>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Route</th><th>Operator</th><th>Est. duration</th><th>Upcoming departures</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($routes as $r): ?>
                <tr>
                    <td><strong><?= e($r['source']) ?> → <?= e($r['destination']) ?></strong></td>
                    <td><?= e($r['organization_name']) ?></td>
                    <td><?= e(fmt_duration((int) $r['estimated_duration_min'])) ?></td>
                    <td><?= (int) $r['upcoming_schedules'] ?></td>
                    <td><?= status_badge($r['active'] ? 'active' : 'suspended') ?></td>
                    <td>
                        <form method="post" style="margin:0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="route_id" value="<?= (int) $r['id'] ?>">
                            <button class="btn btn-sm <?= $r['active'] ? 'btn-danger' : 'btn-ok' ?>" type="submit"><?= $r['active'] ? 'Deactivate' : 'Activate' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
