<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
expire_holds();

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_schedule') {
        $busId   = input_int('bus_id');
        $routeId = input_int('route_id');
        $date    = input('travel_date');
        $dep     = input('departure_time');
        $fare    = (float) input('fare');

        $bus   = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ? AND active = 1', [$busId, $opId]);
        $route = db_one('SELECT * FROM routes WHERE id = ? AND operator_id = ? AND active = 1', [$routeId, $opId]);
        $dObj  = DateTime::createFromFormat('Y-m-d', $date);
        $tObj  = DateTime::createFromFormat('H:i', $dep);

        if (!$bus || !$route) {
            flash('error', 'Choose an active bus and route belonging to your organisation.');
        } elseif (!$dObj || $dObj->format('Y-m-d') !== $date || $date < date('Y-m-d')) {
            flash('error', 'Choose today or a future travel date.');
        } elseif (!$tObj) {
            flash('error', 'Enter a valid departure time.');
        } elseif ($fare < 20 || $fare > 50000) {
            flash('error', 'Fare must be between Rs. 20 and Rs. 50,000.');
        } else {
            $depFull = $tObj->format('H:i:00');
            $arrFull = date('H:i:s', strtotime($depFull) + (int) $route['estimated_duration_min'] * 60);
            try {
                db_exec('INSERT INTO schedules (bus_id, route_id, travel_date, departure_time, arrival_time, fare, created_at) VALUES (?,?,?,?,?,?,?)',
                    [$busId, $routeId, $date, $depFull, $arrFull, $fare, now()]);
                $sid = (int) db()->lastInsertId();
                audit('schedule_added', 'schedule', $sid, "{$route['source']} → {$route['destination']} on {$date} {$depFull}");
                flash('success', 'Schedule created.');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    flash('error', 'This bus already has a departure at that exact date and time.');
                } else {
                    throw $ex;
                }
            }
        }
    } elseif ($action === 'update_fare') {
        $sid  = input_int('schedule_id');
        $fare = (float) input('fare');
        $s = db_one('SELECT s.* FROM schedules s JOIN buses b ON b.id = s.bus_id WHERE s.id = ? AND b.operator_id = ?', [$sid, $opId]);
        if ($s && $fare >= 20 && $fare <= 50000) {
            db_exec('UPDATE schedules SET fare = ? WHERE id = ?', [$fare, $sid]);
            audit('fare_updated', 'schedule', $sid, "Fare set to {$fare}");
            flash('success', 'Fare updated. Existing bookings keep their locked fare.');
        }
    } elseif ($action === 'cancel_schedule') {
        $sid = input_int('schedule_id');
        $s = db_one('SELECT s.*, r.source, r.destination FROM schedules s JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id WHERE s.id = ? AND b.operator_id = ?', [$sid, $opId]);
        if ($s && $s['status'] === 'scheduled') {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                db_exec("UPDATE schedules SET status = 'cancelled' WHERE id = ?", [$sid]);
                $affected = db_all("SELECT id, passenger_id, booking_reference FROM bookings WHERE schedule_id = ? AND status IN ('pending','approved')", [$sid]);
                foreach ($affected as $bk) {
                    db_exec("UPDATE bookings SET status = 'cancelled', decision_reason = 'Schedule cancelled by operator', decided_at = ? WHERE id = ?", [now(), $bk['id']]);
                    release_booking((int) $bk['id']);
                    notify((int) $bk['passenger_id'], 'Bus departure cancelled',
                        "Your booking {$bk['booking_reference']} ({$s['source']} → {$s['destination']}, " . fmt_date($s['travel_date']) . ') was cancelled because the operator cancelled this departure.',
                        'booking.php?ref=' . $bk['booking_reference']);
                }
                audit('schedule_cancelled', 'schedule', $sid, count($affected) . ' booking(s) cancelled');
                $pdo->commit();
                flash('success', 'Schedule cancelled' . ($affected ? ' and ' . count($affected) . ' passenger(s) notified.' : '.'));
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
        }
    }
    redirect('operator/schedules.php');
}

$buses  = db_all('SELECT * FROM buses WHERE operator_id = ? AND active = 1 ORDER BY bus_name', [$opId]);
$routes = db_all('SELECT * FROM routes WHERE operator_id = ? AND active = 1 ORDER BY source, destination', [$opId]);
$schedules = db_all(
    "SELECT s.*, b.bus_name, r.source, r.destination,
            (SELECT COUNT(*) FROM booking_seats bs WHERE bs.schedule_id = s.id AND bs.is_active = 1) AS booked,
            (SELECT COUNT(*) FROM seats st WHERE st.bus_id = b.id AND st.active = 1) AS total
     FROM schedules s JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id
     WHERE b.operator_id = ? AND s.travel_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
     ORDER BY s.travel_date ASC, s.departure_time ASC LIMIT 80",
    [$opId]
);

$pageTitle = 'Schedules & fares';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<div class="grid grid-side">
    <section class="card">
        <h2>Upcoming schedules</h2>
        <?php if (!$schedules): ?>
            <div class="empty"><div class="icon">📅</div><p>No upcoming schedules. Add one on the right.</p></div>
        <?php else: ?>
            <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Date &amp; time</th><th>Route &amp; bus</th><th>Fare</th><th>Seats</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($schedules as $s): ?>
                    <tr>
                        <td><strong><?= e(fmt_date($s['travel_date'])) ?></strong><br><small><?= e(fmt_time($s['departure_time'])) ?></small></td>
                        <td><?= e($s['source']) ?> → <?= e($s['destination']) ?><br><small><?= e($s['bus_name']) ?></small></td>
                        <td>
                            <form method="post" class="row" style="gap:4px;margin:0;flex-wrap:nowrap">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_fare">
                                <input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>">
                                <input type="number" name="fare" value="<?= (int) $s['fare'] ?>" min="20" max="50000" style="width:82px;padding:5px 7px" aria-label="Fare">
                                <button class="btn btn-sm" type="submit">Save</button>
                            </form>
                        </td>
                        <td><?= (int) $s['booked'] ?> / <?= (int) $s['total'] ?></td>
                        <td><?= status_badge($s['status']) ?></td>
                        <td class="actions">
                            <a class="btn btn-sm" href="<?= e(url('operator/manifest.php?schedule=' . $s['id'])) ?>">Manifest</a>
                            <?php if ($s['status'] === 'scheduled'): ?>
                                <form method="post" data-confirm="Cancel this departure? Any active bookings will be cancelled and passengers notified.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel_schedule">
                                    <input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>">
                                    <button class="btn btn-sm btn-danger" type="submit">Cancel</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>

    <aside class="card">
        <h2>Add a schedule</h2>
        <?php if (!$buses || !$routes): ?>
            <div class="alert alert-info">You need at least one active <a href="<?= e(url('operator/buses.php')) ?>">bus</a> and one active <a href="<?= e(url('operator/routes.php')) ?>">route</a> first.</div>
        <?php else: ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_schedule">
                <div class="field">
                    <label for="bus_id">Bus</label>
                    <select id="bus_id" name="bus_id" required>
                        <?php foreach ($buses as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['bus_name'] . ' (' . $b['registration_number'] . ')') ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="route_id">Route</label>
                    <select id="route_id" name="route_id" required>
                        <?php foreach ($routes as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['source'] . ' → ' . $r['destination']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="travel_date">Travel date</label>
                        <input type="date" id="travel_date" name="travel_date" required min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
                    </div>
                    <div class="field">
                        <label for="departure_time">Departure</label>
                        <input type="time" id="departure_time" name="departure_time" required value="07:00">
                    </div>
                </div>
                <div class="field">
                    <label for="fare">Fare per seat (NPR)</label>
                    <input type="number" id="fare" name="fare" required min="20" max="50000" value="450">
                </div>
                <button class="btn btn-primary btn-block" type="submit">Add schedule</button>
            </form>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
