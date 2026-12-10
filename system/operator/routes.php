<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_route') {
        $source = mb_substr(input('source'), 0, 80);
        $dest   = mb_substr(input('destination'), 0, 80);
        $dur    = input_int('estimated_duration_min');
        $stopsRaw = input('stops');

        if (mb_strlen($source) < 2 || mb_strlen($dest) < 2) {
            flash('error', 'Enter both source and destination.');
        } elseif (mb_strtolower($source) === mb_strtolower($dest)) {
            flash('error', 'Source and destination must be different.');
        } elseif ($dur < 15 || $dur > 2880) {
            flash('error', 'Estimated duration must be between 15 and 2880 minutes.');
        } else {
            // Parse intermediate stops: one per line as "Stop Name, minutes" or just "Stop Name"
            $parsedStops = [];
            foreach (preg_split('/\r?\n/', $stopsRaw) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = array_map('trim', explode(',', $line, 2));
                $sName = mb_substr($parts[0], 0, 80);
                $mins  = isset($parts[1]) && is_numeric($parts[1]) ? max(0, (int) $parts[1]) : 0;
                if ($sName !== '') {
                    $parsedStops[] = [$sName, $mins];
                }
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                db_exec('INSERT INTO routes (operator_id, source, destination, estimated_duration_min, created_at) VALUES (?,?,?,?,?)',
                    [$opId, $source, $dest, $dur, now()]);
                $routeId = (int) $pdo->lastInsertId();
                foreach ($parsedStops as $idx => [$sName, $mins]) {
                    db_exec('INSERT INTO route_stops (route_id, stop_name, stop_order, minutes_from_start) VALUES (?,?,?,?)',
                        [$routeId, $sName, $idx + 1, $mins]);
                }
                audit('route_added', 'route', $routeId, "{$source} → {$dest}");
                $pdo->commit();
                flash('success', "Added route {$source} → {$dest}.");
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
        }
    } elseif ($action === 'toggle_route') {
        $routeId = input_int('route_id');
        $r = db_one('SELECT * FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
        if ($r) {
            $next = $r['active'] ? 0 : 1;
            db_exec('UPDATE routes SET active = ? WHERE id = ?', [$next, $routeId]);
            audit($next ? 'route_activated' : 'route_deactivated', 'route', $routeId, "{$r['source']} → {$r['destination']}");
            flash('success', "Route {$r['source']} → {$r['destination']} " . ($next ? 'activated.' : 'deactivated.'));
        }
    }
    redirect('operator/routes.php');
}

$routes = db_all('SELECT * FROM routes WHERE operator_id = ? ORDER BY active DESC, id DESC', [$opId]);
$stopsByRoute = [];
if ($routes) {
    $ids = array_map('intval', array_column($routes, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT * FROM route_stops WHERE route_id IN ($in) ORDER BY route_id, stop_order", $ids) as $st) {
        $stopsByRoute[(int) $st['route_id']][] = $st;
    }
}

$pageTitle = 'Routes & stops';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<div class="grid grid-side">
    <section class="card">
        <h2>My routes</h2>
        <?php if (!$routes): ?>
            <div class="empty"><div class="icon">🗺️</div><p>No routes yet. Create one on the right.</p></div>
        <?php else: ?>
            <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Route</th><th>Duration</th><th>Intermediate stops</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($routes as $r):
                    $stList = $stopsByRoute[(int) $r['id']] ?? []; ?>
                    <tr>
                        <td><strong><?= e($r['source']) ?> → <?= e($r['destination']) ?></strong></td>
                        <td><?= e(fmt_duration((int) $r['estimated_duration_min'])) ?></td>
                        <td>
                            <?php if ($stList): ?>
                                <?= e(implode(' · ', array_map(fn($x) => $x['stop_name'] . ($x['minutes_from_start'] ? ' (+' . $x['minutes_from_start'] . 'm)' : ''), $stList))) ?>
                            <?php else: ?>
                                <span class="muted">Direct</span>
                            <?php endif; ?>
                        </td>
                        <td><?= status_badge($r['active'] ? 'active' : 'suspended') ?></td>
                        <td>
                            <form method="post" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_route">
                                <input type="hidden" name="route_id" value="<?= (int) $r['id'] ?>">
                                <button class="btn btn-sm" type="submit"><?= $r['active'] ? 'Deactivate' : 'Activate' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>

    <aside class="card">
        <h2>Add a route</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_route">
            <div class="field">
                <label for="source">Source <span class="ne">सुरुको ठाउँ</span></label>
                <input type="text" id="source" name="source" required maxlength="80" placeholder="e.g. Dhading Besi">
            </div>
            <div class="field">
                <label for="destination">Destination <span class="ne">गन्तव्य</span></label>
                <input type="text" id="destination" name="destination" required maxlength="80" placeholder="e.g. Kathmandu">
            </div>
            <div class="field">
                <label for="estimated_duration_min">Estimated duration (minutes)</label>
                <input type="number" id="estimated_duration_min" name="estimated_duration_min" required min="15" max="2880" value="240">
            </div>
            <div class="field">
                <label for="stops">Intermediate stops <span class="hint">(optional, one per line: <code>Stop, minutes</code>)</span></label>
                <textarea id="stops" name="stops" placeholder="Malekhu, 70&#10;Galchhi, 115&#10;Naubise, 160&#10;Thankot, 200"></textarea>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Add route</button>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
