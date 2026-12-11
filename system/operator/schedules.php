<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
expire_holds();

$findOrCreateRoute = static function (string $source, string $dest) use ($opId): array {
    $r = db_one(
        'SELECT * FROM routes WHERE operator_id = ? AND LOWER(source) = LOWER(?) AND LOWER(destination) = LOWER(?) ORDER BY active DESC, id ASC LIMIT 1',
        [$opId, $source, $dest]
    );
    if ($r) {
        if (!(int) $r['active']) {
            db_exec('UPDATE routes SET active = 1 WHERE id = ?', [(int) $r['id']]);
            $r['active'] = 1;
        }
        return $r;
    }
    $rQuota = operator_module_quota($opId, 'route');
    if ($rQuota['remaining'] <= 0) {
        flash('warn', 'Your first ' . OPERATOR_FREE_VEHICLES . ' routes are free. Pay ' . npr(VEHICLE_SLOT_MONTHLY_FEE) . '/month to add another new route (or use an existing route).');
        redirect('operator/vehicle_slot_payment.php?module=route');
    }
    db_exec(
        'INSERT INTO routes (operator_id, source, destination, estimated_duration_min, created_at) VALUES (?,?,?,?,?)',
        [$opId, $source, $dest, 240, now()]
    );
    $rid = (int) db()->lastInsertId();
    audit('route_added', 'route', $rid, "{$source} → {$dest} (auto-created from schedule)");
    return [
        'id' => $rid,
        'operator_id' => $opId,
        'source' => $source,
        'destination' => $dest,
        'estimated_duration_min' => 240,
        'active' => 1,
    ];
};

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_schedule') {
        $busId  = input_int('bus_id');
        $source = trim(mb_substr(input('source'), 0, 80));
        $dest   = trim(mb_substr(input('destination'), 0, 80));
        $date   = input('travel_date');
        $dep    = input('departure_time');
        $fare   = (float) input('fare');

        $bus   = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ? AND active = 1', [$busId, $opId]);
        $dObj  = DateTime::createFromFormat('Y-m-d', $date);
        $tObj  = DateTime::createFromFormat('H:i', $dep);

        if (!$bus) {
            flash('error', 'Choose an active vehicle belonging to your organisation.');
        } elseif (mb_strlen($source) < 2 || mb_strlen($dest) < 2) {
            flash('error', 'Enter both Start (From) and End (To) locations.');
        } elseif (mb_strtolower($source) === mb_strtolower($dest)) {
            flash('error', 'Start and End locations must be different.');
        } elseif (!$dObj || $dObj->format('Y-m-d') !== $date || $date < date('Y-m-d')) {
            flash('error', 'Choose today or a future travel date.');
        } elseif (!$tObj) {
            flash('error', 'Enter a valid departure time.');
        } elseif ($fare < 20 || $fare > 50000) {
            flash('error', 'Fare must be between Rs. 20 and Rs. 50,000.');
        } else {
            $route   = $findOrCreateRoute($source, $dest);
            $routeId = (int) $route['id'];
            $depFull = $tObj->format('H:i:00');
            $arrFull = date('H:i:s', strtotime($depFull) + (int) $route['estimated_duration_min'] * 60);
            try {
                db_exec('INSERT INTO schedules (bus_id, route_id, travel_date, departure_time, arrival_time, fare, created_at) VALUES (?,?,?,?,?,?,?)',
                    [$busId, $routeId, $date, $depFull, $arrFull, $fare, now()]);
                $sid = (int) db()->lastInsertId();
                audit('schedule_added', 'schedule', $sid, "{$route['source']} → {$route['destination']} on {$date} {$depFull}");
                flash('success', "Schedule created ({$route['source']} → {$route['destination']}).");
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    flash('error', 'This vehicle already has a departure at that exact date and time.');
                } else {
                    throw $ex;
                }
            }
        }
    } elseif ($action === 'edit_schedule') {
        $sid    = input_int('schedule_id');
        $busId  = input_int('bus_id');
        $source = trim(mb_substr(input('source'), 0, 80));
        $dest   = trim(mb_substr(input('destination'), 0, 80));
        $date   = input('travel_date');
        $dep    = input('departure_time');
        $fare   = (float) input('fare');
        $status = input('status', 'scheduled');

        $existing = db_one('SELECT s.* FROM schedules s JOIN buses b ON b.id = s.bus_id WHERE s.id = ? AND b.operator_id = ?', [$sid, $opId]);
        $bus      = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ? AND active = 1', [$busId, $opId]);
        $dObj     = DateTime::createFromFormat('Y-m-d', $date);
        $tObj     = DateTime::createFromFormat('H:i', $dep);
        if (!in_array($status, ['scheduled', 'cancelled', 'completed'], true)) {
            $status = 'scheduled';
        }

        if (!$existing) {
            flash('error', 'Schedule not found.');
        } elseif (!$bus) {
            flash('error', 'Choose an active vehicle belonging to your organisation.');
        } elseif (mb_strlen($source) < 2 || mb_strlen($dest) < 2) {
            flash('error', 'Enter both Start (From) and End (To) locations.');
        } elseif (mb_strtolower($source) === mb_strtolower($dest)) {
            flash('error', 'Start and End locations must be different.');
        } elseif (!$dObj || $dObj->format('Y-m-d') !== $date) {
            flash('error', 'Enter a valid travel date.');
        } elseif (!$tObj) {
            flash('error', 'Enter a valid departure time.');
        } elseif ($fare < 20 || $fare > 50000) {
            flash('error', 'Fare must be between Rs. 20 and Rs. 50,000.');
        } else {
            $route   = $findOrCreateRoute($source, $dest);
            $routeId = (int) $route['id'];
            $depFull = $tObj->format('H:i:00');
            $arrFull = date('H:i:s', strtotime($depFull) + (int) $route['estimated_duration_min'] * 60);
            try {
                db_exec(
                    'UPDATE schedules SET bus_id = ?, route_id = ?, travel_date = ?, departure_time = ?, arrival_time = ?, fare = ?, status = ? WHERE id = ?',
                    [$busId, $routeId, $date, $depFull, $arrFull, $fare, $status, $sid]
                );
                audit('schedule_updated', 'schedule', $sid, "{$route['source']} → {$route['destination']} on {$date} {$depFull} (Rs. {$fare}, {$status})");
                flash('success', 'Schedule updated.');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    flash('error', 'That vehicle already has another departure at that exact date and time.');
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
        if ($s) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $affected = db_all("SELECT id, passenger_id, booking_reference, status FROM bookings WHERE schedule_id = ?", [$sid]);
                $notified = 0;
                $bkIds = [];
                foreach ($affected as $bk) {
                    $bkIds[] = (int) $bk['id'];
                    if (in_array($bk['status'], ['pending', 'approved'], true)) {
                        notify((int) $bk['passenger_id'], 'Vehicle departure cancelled',
                            "Your booking {$bk['booking_reference']} ({$s['source']} → {$s['destination']}, " . fmt_date($s['travel_date']) . ') was cancelled because the operator removed this departure.',
                            'dashboard.php');
                        $notified++;
                    }
                }
                db_exec('DELETE FROM booking_seats WHERE schedule_id = ?', [$sid]);
                if ($bkIds) {
                    $ph = implode(',', array_fill(0, count($bkIds), '?'));
                    db_exec("DELETE FROM tickets WHERE booking_id IN ({$ph})", $bkIds);
                    foreach (['complaints', 'lost_found', 'reviews'] as $refTbl) {
                        try {
                            db_exec("UPDATE {$refTbl} SET booking_id = NULL WHERE booking_id IN ({$ph})", $bkIds);
                        } catch (Throwable $ignored) {}
                    }
                    db_exec("DELETE FROM bookings WHERE id IN ({$ph})", $bkIds);
                }
                try {
                    db_exec('DELETE FROM trips WHERE schedule_id = ?', [$sid]);
                } catch (Throwable $ignored) {}
                db_exec('DELETE FROM schedules WHERE id = ?', [$sid]);
                audit('schedule_deleted', 'schedule', $sid, "{$s['source']} → {$s['destination']} ({$s['travel_date']} {$s['departure_time']}); {$notified} passenger(s) notified");
                $pdo->commit();
                flash('success', 'Schedule cancelled and removed' . ($notified ? " ({$notified} passenger" . ($notified === 1 ? '' : 's') . ' notified).' : '.'));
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
    "SELECT s.*, b.bus_name, b.registration_number, r.source, r.destination,
            (SELECT COUNT(*) FROM booking_seats bs WHERE bs.schedule_id = s.id AND bs.is_active = 1) AS booked,
            (SELECT COUNT(*) FROM seats st WHERE st.bus_id = b.id AND st.active = 1) AS total
     FROM schedules s JOIN buses b ON b.id = s.bus_id JOIN routes r ON r.id = s.route_id
     WHERE b.operator_id = ? AND s.travel_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
     ORDER BY s.travel_date ASC, s.departure_time ASC LIMIT 80",
    [$opId]
);

$pageTitle     = 'Schedules & Fares';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<style>
.sc-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    padding: 20px 22px;
    margin-bottom: 18px;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.sc-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.sc-card-head h2 {
    margin: 0;
    font-size: 1.08rem;
    color: #12261d;
    display: flex;
    align-items: center;
    gap: 8px;
}
.sc-count-badge {
    font-size: .75rem;
    font-weight: 700;
    padding: 2px 9px;
    border-radius: 999px;
    background: #e9f6f0;
    color: var(--brand);
}
.sc-add-grid {
    display: grid;
    grid-template-columns: minmax(165px, 1.15fr) minmax(240px, 1.85fr) minmax(132px, .85fr) minmax(110px, .7fr) minmax(96px, .6fr) auto;
    gap: 12px;
    align-items: end;
}
@media (max-width: 1180px) {
    .sc-add-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 680px) {
    .sc-add-grid {
        grid-template-columns: 1fr;
    }
}
.sc-route-pair {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    gap: 6px;
    align-items: end;
}
.sc-swap-btn {
    width: 38px;
    height: 42px;
    border-radius: 11px;
    border: 1px solid #d5e0da;
    background: #f4f8f6;
    color: var(--brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .15s ease;
    font-size: .9rem;
}
.sc-swap-btn:hover {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
    transform: rotate(180deg);
}
.sc-fare-fixed {
    display: inline-block;
    font-weight: 700;
    font-size: .92rem;
    color: #12261d;
    background: #f2f7f4;
    padding: 5px 11px;
    border-radius: 8px;
    white-space: nowrap;
}
.sc-add-grid .field {
    margin-bottom: 0;
}
.sc-add-grid label {
    display: block;
    font-size: .76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #5c7065;
    margin-bottom: 6px;
}
.sc-add-grid input,
.sc-add-grid select {
    width: 100%;
    height: 42px;
    padding: 0 12px;
    border: 1px solid #d5e0da;
    border-radius: 11px;
    background: #fbfdfc;
    font-size: .88rem;
    outline: none;
    transition: border-color .15s, background .15s;
}
.sc-add-grid input:focus,
.sc-add-grid select:focus {
    border-color: var(--brand);
    background: #fff;
}
.sc-add-btn {
    height: 42px;
    padding: 0 20px;
    border-radius: 11px;
    white-space: nowrap;
    font-weight: 600;
}
.sc-search-wrap {
    position: relative;
    min-width: 220px;
    flex: 0 1 260px;
}
.sc-search-wrap i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #7c9186;
    font-size: .84rem;
    pointer-events: none;
}
.sc-search {
    width: 100%;
    padding: 8px 12px 8px 34px;
    border-radius: 999px;
    border: 1px solid #d7e2dc;
    background: #f9fbfa;
    font-size: .84rem;
    outline: none;
}
.sc-search:focus {
    border-color: var(--brand);
    background: #fff;
}
.sc-table-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.sc-table-top {
    padding: 16px 20px;
    border-bottom: 1px solid #ebf1ee;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.sc-table {
    width: 100%;
    border-collapse: collapse;
}
.sc-table th {
    background: #f6f9f7;
    color: #5c7065;
    font-size: .73rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    padding: 13px 16px;
    border-bottom: 1px solid #e6eee9;
    text-align: left;
    white-space: nowrap;
}
.sc-table td {
    padding: 14px 16px;
    border-bottom: 1px solid #eef3f0;
    vertical-align: middle;
    font-size: .88rem;
}
.sc-table tbody tr:last-child td {
    border-bottom: none;
}
.sc-table tbody tr:hover {
    background: #fafdfb;
}
.sc-date {
    font-weight: 700;
    color: #12261d;
    white-space: nowrap;
}
.sc-time {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: .78rem;
    color: #5c7065;
    margin-top: 3px;
    white-space: nowrap;
}
.sc-route {
    font-weight: 700;
    color: #12261d;
    white-space: nowrap;
}
.sc-bus {
    display: block;
    font-size: .78rem;
    color: #5f7268;
    margin-top: 2px;
    white-space: nowrap;
}
.sc-fare-form {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 0;
}
.sc-fare-input {
    width: 86px;
    height: 34px;
    padding: 0 10px;
    border: 1px solid #d5e0da;
    border-radius: 9px;
    font-size: .86rem;
    font-weight: 600;
    color: #12261d;
    background: #fbfdfc;
}
.sc-fare-input:focus {
    border-color: var(--brand);
    background: #fff;
    outline: none;
}
.sc-occ {
    min-width: 96px;
}
.sc-occ-txt {
    font-size: .82rem;
    font-weight: 700;
    color: #1c3429;
    margin-bottom: 4px;
}
.sc-occ-bar {
    height: 6px;
    border-radius: 999px;
    background: #e7efe9;
    overflow: hidden;
}
.sc-occ-bar span {
    display: block;
    height: 100%;
    background: var(--brand);
    border-radius: 999px;
}
.sc-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: nowrap;
}
.sc-actions form {
    margin: 0;
}
.sc-actions .btn-sm {
    border-radius: 8px;
    padding: 6px 12px;
    font-size: .79rem;
    white-space: nowrap;
}
.sc-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 999;
    background: rgba(10, 25, 18, .48);
    backdrop-filter: blur(3px);
    align-items: center;
    justify-content: center;
    padding: 18px;
}
.sc-modal-backdrop.is-open {
    display: flex;
}
.sc-modal {
    width: 100%;
    max-width: 680px;
    background: #fff;
    border-radius: 22px;
    box-shadow: 0 22px 54px rgba(10, 28, 20, .24);
    overflow: hidden;
    border: 1px solid #e3ece7;
}
.sc-modal-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 22px;
    border-bottom: 1px solid #ebf1ee;
}
.sc-modal-head h3 {
    margin: 0;
    font-size: 1.08rem;
    color: #12261d;
    display: flex;
    align-items: center;
    gap: 8px;
}
.sc-modal-close {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    border: 1px solid #dbe5e0;
    background: #f6f9f7;
    color: #3f5549;
    cursor: pointer;
    font-size: 1rem;
}
.sc-modal-body {
    padding: 20px 22px;
}
.sc-edit-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
@media (max-width: 620px) {
    .sc-edit-grid { grid-template-columns: 1fr; }
}
.sc-edit-grid .field {
    margin-bottom: 0;
}
.sc-edit-grid label {
    display: block;
    font-size: .76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #5c7065;
    margin-bottom: 6px;
}
.sc-edit-grid input,
.sc-edit-grid select {
    width: 100%;
    height: 42px;
    padding: 0 12px;
    border: 1px solid #d5e0da;
    border-radius: 11px;
    background: #fbfdfc;
    font-size: .89rem;
}
.sc-modal-foot {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 22px 18px;
    border-top: 1px solid #ebf1ee;
    background: #fafcfb;
}
</style>

<div class="dash-head">
    <div class="dash-crumb"><i class="fa-regular fa-calendar-days"></i> <span>/</span> <span>Schedules &amp; Fares</span></div>
    <h1>Schedules &amp; Fares</h1>
    <p>Publish new departures horizontally below, update per-seat fares, and open live passenger manifests.</p>
</div>

<!-- Horizontal Add Schedule Card on Top -->
<section class="sc-card">
    <div class="sc-card-head" style="margin-bottom:14px">
        <h2><i class="fa-regular fa-calendar-plus" style="color:var(--brand)"></i> Add a Schedule</h2>
    </div>
    <?php
    $placeSuggestions = [];
    foreach ($routes as $r) {
        $placeSuggestions[trim($r['source'])] = true;
        $placeSuggestions[trim($r['destination'])] = true;
    }
    $placeList = array_keys($placeSuggestions);
    sort($placeList);
    ?>
    <datalist id="sc-places-list">
        <?php foreach ($placeList as $pl): ?>
            <option value="<?= e($pl) ?>"></option>
        <?php endforeach; ?>
    </datalist>

    <?php if (!$buses): ?>
        <div class="alert alert-info" style="margin:0">
            You need at least one active <a href="<?= e(url('operator/buses.php')) ?>">vehicle</a> first.
        </div>
    <?php else: ?>
        <form method="post" class="sc-add-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_schedule">
            <div class="field">
                <label for="bus_id">Vehicle</label>
                <select id="bus_id" name="bus_id" required>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int) $b['id'] ?>"><?= e($b['bus_name'] . ' (' . $b['registration_number'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sc-route-pair">
                <div class="field">
                    <label for="add_source">From (Start)</label>
                    <input type="text" id="add_source" name="source" list="sc-places-list" required placeholder="e.g. Kathmandu" value="<?= e($routes[0]['source'] ?? '') ?>">
                </div>
                <button type="button" class="sc-swap-btn" id="sc-add-swap" title="Reverse start &amp; end locations" aria-label="Reverse locations">
                    <i class="fa-solid fa-right-left"></i>
                </button>
                <div class="field">
                    <label for="add_destination">To (End)</label>
                    <input type="text" id="add_destination" name="destination" list="sc-places-list" required placeholder="e.g. Gorkha" value="<?= e($routes[0]['destination'] ?? '') ?>">
                </div>
            </div>
            <div class="field">
                <label for="travel_date">Travel Date</label>
                <input type="date" id="travel_date" name="travel_date" required min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
            </div>
            <div class="field">
                <label for="departure_time">Departure</label>
                <input type="time" id="departure_time" name="departure_time" required value="07:00">
            </div>
            <div class="field">
                <label for="fare">Fare (NPR)</label>
                <input type="number" id="fare" name="fare" required min="20" max="50000" value="450">
            </div>
            <button class="btn btn-primary sc-add-btn" type="submit">
                <i class="fa-solid fa-plus"></i> Add Schedule
            </button>
        </form>
    <?php endif; ?>
</section>

<!-- Full-Width Upcoming Schedules Table -->
<section class="sc-table-card">
    <div class="sc-table-top">
        <div class="row" style="align-items:center;gap:10px">
            <h2 style="margin:0;font-size:1.08rem;color:#12261d">Upcoming Schedules</h2>
            <span class="sc-count-badge"><?= count($schedules) ?></span>
        </div>
        <?php if ($schedules): ?>
        <div class="sc-search-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input id="sc-live-search" class="sc-search" type="search" placeholder="Filter route, vehicle, date...">
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$schedules): ?>
        <div class="empty" style="padding:44px 16px">
            <i class="fa-regular fa-calendar" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
            <p style="margin:0;font-weight:600;color:#14281f">No upcoming schedules yet.</p>
            <small class="muted">Use the form above to publish your first departure.</small>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="sc-table" id="sc-table">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Route &amp; Vehicle</th>
                        <th>Fare (NPR)</th>
                        <th>Occupancy</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($schedules as $s):
                    $tot = max(1, (int) $s['total']);
                    $pct = min(100, (int) round(((int) $s['booked'] / $tot) * 100));
                    $depTs = strtotime($s['travel_date'] . ' ' . $s['departure_time']);
                    $isPast = $depTs !== false && $depTs <= time();
                    $hay = strtolower($s['source'] . ' ' . $s['destination'] . ' ' . $s['bus_name'] . ' ' . fmt_date($s['travel_date']) . ' ' . fmt_time($s['departure_time']) . ' ' . $s['status']);
                ?>
                    <tr data-search="<?= e($hay) ?>">
                        <td>
                            <div class="sc-date"><?= e(fmt_date($s['travel_date'])) ?></div>
                            <span class="sc-time">
                                <i class="fa-regular fa-clock"></i> <?= e(fmt_time($s['departure_time'])) ?>
                                <?php if ($isPast && $s['status'] === 'scheduled'): ?>
                                    <span class="tag" style="font-size:.68rem;padding:1px 6px;margin-left:4px;background:#fef3c7;color:#92400e">Departed</span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td>
                            <div class="sc-route"><?= e($s['source']) ?> → <?= e($s['destination']) ?></div>
                            <span class="sc-bus"><?= e($s['bus_name']) ?> · <?= e($s['registration_number']) ?></span>
                        </td>
                        <td>
                            <span class="sc-fare-fixed"><?= e(npr($s['fare'])) ?></span>
                        </td>
                        <td class="sc-occ">
                            <div class="sc-occ-txt"><?= (int) $s['booked'] ?> / <?= (int) $s['total'] ?> seats</div>
                            <div class="sc-occ-bar"><span style="width:<?= $pct ?>%"></span></div>
                        </td>
                        <td><?= status_badge($s['status']) ?></td>
                        <td>
                            <div class="sc-actions">
                                <button type="button"
                                    class="btn btn-sm sc-edit-btn"
                                    data-id="<?= (int) $s['id'] ?>"
                                    data-bus="<?= (int) $s['bus_id'] ?>"
                                    data-source="<?= e($s['source']) ?>"
                                    data-destination="<?= e($s['destination']) ?>"
                                    data-date="<?= e($s['travel_date']) ?>"
                                    data-time="<?= e(substr((string) $s['departure_time'], 0, 5)) ?>"
                                    data-fare="<?= (int) $s['fare'] ?>"
                                    data-status="<?= e($s['status']) ?>">
                                    <i class="fa-regular fa-pen-to-square"></i> Edit
                                </button>
                                <button type="button"
                                    class="btn btn-sm btn-danger sc-cancel-btn"
                                    data-id="<?= (int) $s['id'] ?>"
                                    data-route="<?= e($s['source'] . ' → ' . $s['destination']) ?>"
                                    data-when="<?= e(fmt_date($s['travel_date']) . ' · ' . fmt_time($s['departure_time'])) ?>"
                                    data-booked="<?= (int) $s['booked'] ?>">
                                    Cancel
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Cancel / Remove Schedule Confirmation Modal -->
        <div class="sc-modal-backdrop" id="sc-cancel-modal" aria-hidden="true">
            <div class="sc-modal" style="max-width:400px;position:relative;text-align:center;padding:28px 24px 22px" role="dialog" aria-modal="true" aria-labelledby="sc-cancel-title">
                <button type="button" class="sc-modal-close" id="sc-cancel-close" aria-label="Close" style="position:absolute;top:14px;right:14px">&times;</button>
                <div style="width:58px;height:58px;border-radius:50%;background:#fef2f2;border:1px solid #fecaca;color:#dc2626;font-size:1.55rem;display:inline-flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <h3 id="sc-cancel-title" style="margin:0 0 8px;font-size:1.15rem;color:#0f172a">Cancel Schedule?</h3>
                <form method="post" style="margin:0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel_schedule">
                    <input type="hidden" name="schedule_id" id="cancel_schedule_id" value="">
                    <p style="margin:0 0 6px;color:#475569;font-size:.9rem;line-height:1.5">
                        Remove <strong id="sc-cancel-route" style="color:#0f172a"></strong><br>
                        <small id="sc-cancel-when" class="muted"></small>
                    </p>
                    <p id="sc-cancel-warn" style="margin:0 0 18px;color:#b91c1c;font-size:.8rem;line-height:1.4"></p>
                    <div style="display:flex;justify-content:center;gap:10px">
                        <button type="button" class="btn" id="sc-cancel-keep" style="min-width:110px">Cancel</button>
                        <button type="submit" class="btn btn-danger" style="min-width:130px"><i class="fa-regular fa-trash-can"></i> Remove</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Edit Schedule Modal -->
        <div class="sc-modal-backdrop" id="sc-edit-modal" aria-hidden="true">
            <div class="sc-modal" role="dialog" aria-modal="true" aria-labelledby="sc-edit-title">
                <div class="sc-modal-head">
                    <h3 id="sc-edit-title"><i class="fa-regular fa-pen-to-square" style="color:var(--brand)"></i> Edit Schedule</h3>
                    <button type="button" class="sc-modal-close" id="sc-edit-close" aria-label="Close">&times;</button>
                </div>
                <form method="post" style="margin:0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="edit_schedule">
                    <input type="hidden" name="schedule_id" id="edit_schedule_id" value="">
                    <div class="sc-modal-body">
                        <div class="sc-edit-grid">
                            <div class="field" style="grid-column:1/-1">
                                <label for="edit_bus_id">Vehicle</label>
                                <select id="edit_bus_id" name="bus_id" required>
                                    <?php foreach ($buses as $b): ?>
                                        <option value="<?= (int) $b['id'] ?>"><?= e($b['bus_name'] . ' (' . $b['registration_number'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="sc-route-pair" style="grid-column:1/-1">
                                <div class="field">
                                    <label for="edit_source">From (Start)</label>
                                    <input type="text" id="edit_source" name="source" list="sc-places-list" required placeholder="Start location">
                                </div>
                                <button type="button" class="sc-swap-btn" id="sc-edit-swap" title="Reverse start &amp; end locations" aria-label="Reverse locations">
                                    <i class="fa-solid fa-right-left"></i>
                                </button>
                                <div class="field">
                                    <label for="edit_destination">To (End)</label>
                                    <input type="text" id="edit_destination" name="destination" list="sc-places-list" required placeholder="End location">
                                </div>
                            </div>
                            <div class="field">
                                <label for="edit_travel_date">Travel Date</label>
                                <input type="date" id="edit_travel_date" name="travel_date" required>
                            </div>
                            <div class="field">
                                <label for="edit_departure_time">Departure Time</label>
                                <input type="time" id="edit_departure_time" name="departure_time" required>
                            </div>
                            <div class="field">
                                <label for="edit_fare">Fare per Seat (NPR)</label>
                                <input type="number" id="edit_fare" name="fare" required min="20" max="50000">
                            </div>
                            <div class="field">
                                <label for="edit_status">Status</label>
                                <select id="edit_status" name="status" required>
                                    <option value="scheduled">Scheduled</option>
                                    <option value="completed">Completed</option>
                                    <option value="cancelled">Cancelled</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="sc-modal-foot">
                        <button type="button" class="btn" id="sc-edit-cancel">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    var inp = document.getElementById('sc-live-search');
    var rows = document.querySelectorAll('#sc-table tbody tr');
    if (inp && rows.length) {
        inp.addEventListener('input', function () {
            var q = inp.value.trim().toLowerCase();
            rows.forEach(function (tr) {
                var hay = tr.getAttribute('data-search') || '';
                tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    var modal = document.getElementById('sc-edit-modal');
    var closeBtn = document.getElementById('sc-edit-close');
    var cancelBtn = document.getElementById('sc-edit-cancel');
    function closeModal() {
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }
    }
    function bindSwap(btnId, srcId, dstId) {
        var b = document.getElementById(btnId);
        var s = document.getElementById(srcId);
        var d = document.getElementById(dstId);
        if (!b || !s || !d) return;
        b.addEventListener('click', function () {
            var tmp = s.value;
            s.value = d.value;
            d.value = tmp;
        });
    }
    bindSwap('sc-add-swap', 'add_source', 'add_destination');
    bindSwap('sc-edit-swap', 'edit_source', 'edit_destination');

    document.querySelectorAll('.sc-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_schedule_id').value = btn.getAttribute('data-id') || '';
            document.getElementById('edit_bus_id').value = btn.getAttribute('data-bus') || '';
            document.getElementById('edit_source').value = btn.getAttribute('data-source') || '';
            document.getElementById('edit_destination').value = btn.getAttribute('data-destination') || '';
            document.getElementById('edit_travel_date').value = btn.getAttribute('data-date') || '';
            document.getElementById('edit_departure_time').value = btn.getAttribute('data-time') || '';
            document.getElementById('edit_fare').value = btn.getAttribute('data-fare') || '';
            document.getElementById('edit_status').value = btn.getAttribute('data-status') || 'scheduled';
            if (modal) {
                modal.classList.add('is-open');
                modal.setAttribute('aria-hidden', 'false');
            }
        });
    });
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });
    }

    var cModal = document.getElementById('sc-cancel-modal');
    var cClose = document.getElementById('sc-cancel-close');
    var cKeep  = document.getElementById('sc-cancel-keep');
    function closeCancelModal() {
        if (cModal) {
            cModal.classList.remove('is-open');
            cModal.setAttribute('aria-hidden', 'true');
        }
    }
    document.querySelectorAll('.sc-cancel-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var booked = parseInt(btn.getAttribute('data-booked') || '0', 10);
            document.getElementById('cancel_schedule_id').value = btn.getAttribute('data-id') || '';
            document.getElementById('sc-cancel-route').textContent = btn.getAttribute('data-route') || 'this schedule';
            document.getElementById('sc-cancel-when').textContent = btn.getAttribute('data-when') || '';
            var warnEl = document.getElementById('sc-cancel-warn');
            if (warnEl) {
                warnEl.textContent = booked > 0
                    ? 'Warning: ' + booked + ' seat(s) are currently booked on this departure. Removing it will cancel those bookings and notify the affected passengers.'
                    : 'This schedule will be permanently removed from the system and database.';
            }
            if (cModal) {
                cModal.classList.add('is-open');
                cModal.setAttribute('aria-hidden', 'false');
            }
        });
    });
    if (cClose) cClose.addEventListener('click', closeCancelModal);
    if (cKeep) cKeep.addEventListener('click', closeCancelModal);
    if (cModal) {
        cModal.addEventListener('click', function (e) {
            if (e.target === cModal) closeCancelModal();
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { closeModal(); closeCancelModal(); }
    });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
