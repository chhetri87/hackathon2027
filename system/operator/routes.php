<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

// Routes are added together with vehicles on operator/buses.php (keep POST & ?edit= working)
if (!is_post() && input_int('edit') <= 0) {
    redirect('operator/buses.php');
}

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_route') {
        $rq = operator_module_quota($opId, 'route');
        if ($rq['remaining'] <= 0) {
            flash('warn', 'Your first ' . OPERATOR_FREE_VEHICLES . ' routes are free. Pay ' . npr(VEHICLE_SLOT_MONTHLY_FEE) . '/month per additional route to unlock a new slot.');
            redirect('operator/vehicle_slot_payment.php?module=route');
        }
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

                $vehMsg = '';
                if (input('add_vehicle_with_route') === '1') {
                    $vQuota = operator_module_quota($opId, 'vehicle');
                    if ($vQuota['remaining'] <= 0) {
                        throw new DomainException('Free vehicle limit reached (' . $vQuota['used'] . '/' . $vQuota['max_allowed'] . '). Uncheck "Add a Vehicle" or buy a monthly vehicle slot first.');
                    }
                    $vName = trim(mb_substr(input('veh_name'), 0, 120));
                    $vReg  = mb_strtoupper(trim(mb_substr(input('veh_reg'), 0, 40)));
                    $vType = trim(mb_substr(input('veh_type', 'Standard'), 0, 40)) ?: 'Standard';
                    $vCap  = input_int('veh_capacity', 32);
                    if (mb_strlen($vName) < 2 || mb_strlen($vReg) < 4) {
                        throw new DomainException('Enter a valid Vehicle Name and Registration Number.');
                    }
                    if ($vCap < 4 || $vCap > 60) {
                        throw new DomainException('Vehicle seat capacity must be between 4 and 60.');
                    }
                    if (db_val('SELECT 1 FROM buses WHERE registration_number = ?', [$vReg])) {
                        throw new DomainException('A vehicle with registration number ' . $vReg . ' already exists.');
                    }
                    db_exec(
                        'INSERT INTO buses (operator_id, bus_name, registration_number, capacity, bus_type, created_at) VALUES (?,?,?,?,?,?)',
                        [$opId, $vName, $vReg, $vCap, $vType, now()]
                    );
                    $newBusId = (int) $pdo->lastInsertId();
                    create_bus_seats($newBusId, $vCap, $vType);
                    audit('bus_added', 'bus', $newBusId, "{$vName} ({$vReg}, {$vType}) added with route {$source} → {$dest}");
                    $vehMsg = " Also added vehicle {$vName} ({$vType}, {$vCap} seats).";
                }

                $pdo->commit();
                flash('success', "Added route {$source} → {$dest}." . $vehMsg);
            } catch (DomainException $dex) {
                $pdo->rollBack();
                flash('error', $dex->getMessage());
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
        }
    } elseif ($action === 'edit_route') {
        $routeId  = input_int('route_id');
        $existing = db_one('SELECT * FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
        $source   = mb_substr(input('source'), 0, 80);
        $dest     = mb_substr(input('destination'), 0, 80);
        $dur      = input_int('estimated_duration_min');
        $stopsRaw = input('stops');

        if (!$existing) {
            flash('error', 'Route not found in your organisation.');
        } elseif (mb_strlen($source) < 2 || mb_strlen($dest) < 2) {
            flash('error', 'Enter both source and destination.');
        } elseif (mb_strtolower($source) === mb_strtolower($dest)) {
            flash('error', 'Source and destination must be different.');
        } elseif ($dur < 15 || $dur > 2880) {
            flash('error', 'Estimated duration must be between 15 and 2880 minutes.');
        } else {
            $parsedStops = [];
            foreach (preg_split('/\r?\n/', $stopsRaw) as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $parts = array_map('trim', explode(',', $line, 2));
                $sName = mb_substr($parts[0], 0, 80);
                $mins  = isset($parts[1]) && is_numeric($parts[1]) ? max(0, (int) $parts[1]) : 0;
                if ($sName !== '') $parsedStops[] = [$sName, $mins];
            }
            $pdo = db();
            $pdo->beginTransaction();
            try {
                db_exec('UPDATE routes SET source = ?, destination = ?, estimated_duration_min = ? WHERE id = ? AND operator_id = ?',
                    [$source, $dest, $dur, $routeId, $opId]);
                db_exec('DELETE FROM route_stops WHERE route_id = ?', [$routeId]);
                foreach ($parsedStops as $idx => [$sName, $mins]) {
                    db_exec('INSERT INTO route_stops (route_id, stop_name, stop_order, minutes_from_start) VALUES (?,?,?,?)',
                        [$routeId, $sName, $idx + 1, $mins]);
                }
                audit('route_updated', 'route', $routeId, "{$source} → {$dest}");
                $pdo->commit();
                flash('success', "Updated route {$source} → {$dest}. Changes are live on Explore Routes!");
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
            audit($next ? 'route_unblocked' : 'route_blocked', 'route', $routeId, "{$r['source']} → {$r['destination']}");
            flash('success', "Route {$r['source']} → {$r['destination']} " . ($next ? 'unblocked.' : 'blocked.'));
        }
    } elseif ($action === 'delete_route') {
        $routeId = input_int('route_id');
        $r = db_one('SELECT * FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
        if ($r) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $schedIds = array_map('intval', array_column(db_all('SELECT id FROM schedules WHERE route_id = ?', [$routeId]), 'id'));
                if ($schedIds) {
                    $sph = implode(',', array_fill(0, count($schedIds), '?'));
                    $bkIds = array_map('intval', array_column(db_all("SELECT id FROM bookings WHERE schedule_id IN ({$sph})", $schedIds), 'id'));
                    db_exec("DELETE FROM booking_seats WHERE schedule_id IN ({$sph})", $schedIds);
                    if ($bkIds) {
                        $bph = implode(',', array_fill(0, count($bkIds), '?'));
                        db_exec("DELETE FROM tickets WHERE booking_id IN ({$bph})", $bkIds);
                        foreach (['complaints', 'lost_found_reports', 'reviews'] as $refTbl) {
                            try { db_exec("UPDATE {$refTbl} SET booking_id = NULL WHERE booking_id IN ({$bph})", $bkIds); } catch (Throwable $ignored) {}
                        }
                        db_exec("DELETE FROM bookings WHERE id IN ({$bph})", $bkIds);
                    }
                    try { db_exec("DELETE FROM trips WHERE schedule_id IN ({$sph})", $schedIds); } catch (Throwable $ignored) {}
                    db_exec("DELETE FROM schedules WHERE id IN ({$sph})", $schedIds);
                }
                db_exec('DELETE FROM route_stops WHERE route_id = ?', [$routeId]);
                db_exec('DELETE FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
                audit('route_deleted', 'route', $routeId, "{$r['source']} → {$r['destination']}");
                $pdo->commit();
                flash('success', "Deleted route {$r['source']} → {$r['destination']}.");
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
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

$editId = input_int('edit');
$editRoute = null;
$editStopsText = '';
if ($editId > 0) {
    foreach ($routes as $rr) {
        if ((int) $rr['id'] === $editId) {
            $editRoute = $rr;
            $stRows = $stopsByRoute[$editId] ?? [];
            $editStopsText = implode("\n", array_map(fn($x) => $x['stop_name'] . ($x['minutes_from_start'] ? ', ' . $x['minutes_from_start'] : ''), $stRows));
            break;
        }
    }
}

$routeQuota = operator_module_quota($opId, 'route');
$pageTitle     = 'Routes & Stops';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<style>
.rt-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    padding: 20px 22px;
    margin-bottom: 18px;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.rt-top-grid {
    display: grid;
    grid-template-columns: minmax(180px, 1.3fr) auto minmax(180px, 1.3fr) minmax(160px, .8fr);
    gap: 12px;
    align-items: end;
    margin-bottom: 14px;
}
@media (max-width: 860px) {
    .rt-top-grid { grid-template-columns: 1fr; }
}
.rt-card .field { margin-bottom: 0; }
.rt-card label {
    display: block;
    font-size: .75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #5c7065;
    margin-bottom: 6px;
}
.rt-card input[type="text"],
.rt-card input[type="number"] {
    width: 100%;
    height: 42px;
    padding: 0 12px;
    border: 1px solid #d5e0da;
    border-radius: 11px;
    background: #fbfdfc;
    font-size: .89rem;
}
.rt-card textarea {
    width: 100%;
    min-height: 76px;
    padding: 10px 12px;
    border: 1px solid #d5e0da;
    border-radius: 11px;
    background: #fbfdfc;
    font-size: .88rem;
    resize: none;
    line-height: 1.45;
}
.rt-swap-btn {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    border: 1px solid #d5e0da;
    background: #f4f8f6;
    color: var(--brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .18s ease;
}
.rt-swap-btn:hover {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
}
.rt-bottom-row {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 14px;
    align-items: end;
}
@media (max-width: 720px) {
    .rt-bottom-row { grid-template-columns: 1fr; }
}
.rt-table-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.rt-table-top {
    padding: 16px 20px;
    border-bottom: 1px solid #ebf1ee;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.rt-stop-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border-radius: 999px;
    background: #f3f7f5;
    border: 1px solid #e1ebe5;
    font-size: .76rem;
    color: #2c4338;
    margin: 2px 4px 2px 0;
}
.rt-stop-chip small {
    color: var(--brand);
    font-weight: 700;
}
.rt-dur-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 999px;
    background: #eef6f2;
    color: #0f5c42;
    font-size: .8rem;
    font-weight: 700;
    white-space: nowrap;
}
</style>

<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-route"></i> <span>/</span> <span>Routes &amp; Stops</span></div>
    <h1>Routes &amp; Stops</h1>
    <p>Add new routes with intermediate pickup and drop-off stops so passengers can search any town along your path.</p>
</div>

<!-- Horizontal Add / Edit Route Card on Top -->
<section class="rt-card">
    <div class="row between" style="margin-bottom:14px;align-items:center;flex-wrap:wrap;gap:10px">
        <div>
            <h2 style="margin:0;font-size:1.06rem;color:#12261d">
                <i class="fa-solid <?= $editRoute ? 'fa-pen-to-square' : 'fa-plus-circle' ?>" style="color:var(--brand);margin-right:6px"></i>
                <?= $editRoute ? 'Edit Route: ' . e($editRoute['source'] . ' → ' . $editRoute['destination']) : 'Add a Route' ?>
            </h2>
            <small class="muted">
                Route slots: <strong><?= $routeQuota['used'] ?> / <?= $routeQuota['max_allowed'] ?></strong>
                (<?= $routeQuota['free_limit'] ?> Free<?= $routeQuota['paid_slots'] > 0 ? (' + ' . $routeQuota['paid_slots'] . ' Paid Monthly') : '' ?>)
                <?php if (!empty($routeQuota['pending_approval'])): ?>
                    · <strong style="color:#b45309"><?= (int) $routeQuota['pending_approval'] ?> awaiting SuperAdmin approval</strong>
                <?php endif; ?>
                · Extra routes: <strong><?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month each</strong>
            </small>
        </div>
        <?php if ($editRoute): ?>
            <a class="btn btn-sm" href="<?= e(url('operator/routes.php')) ?>" style="text-decoration:none">Cancel Edit</a>
        <?php else: ?>
            <a class="btn btn-sm" href="<?= e(url('operator/vehicle_slot_payment.php?module=route')) ?>" style="text-decoration:none;border-color:#fde68a;background:#fffbeb;color:#92400e;font-weight:600">
                <i class="fa-solid fa-crown"></i> Monthly Package (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/mo)
            </a>
        <?php endif; ?>
    </div>
    <?php if (!$editRoute && $routeQuota['remaining'] <= 0): ?>
        <div style="background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%);border:1px solid #fcd34d;border-radius:14px;padding:18px 20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-weight:800;color:#78350f;margin-bottom:3px"><i class="fa-solid fa-lock"></i> Free Route Limit Reached (<?= $routeQuota['used'] ?> / <?= $routeQuota['max_allowed'] ?> Used)</div>
                <small style="color:#92400e">Your first <?= OPERATOR_FREE_VEHICLES ?> routes are free. Pay <?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month per extra route via Khalti (approved by SuperAdmin).</small>
            </div>
            <a class="btn btn-primary" href="<?= e(url('operator/vehicle_slot_payment.php?module=route')) ?>" style="text-decoration:none;border-radius:11px;background:#5c2d91;border-color:#5c2d91;white-space:nowrap">
                <i class="fa-solid fa-wallet"></i> Pay <?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?> / Month via Khalti →
            </a>
        </div>
    <?php else: ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editRoute ? 'edit_route' : 'add_route' ?>">
        <?php if ($editRoute): ?>
            <input type="hidden" name="route_id" value="<?= (int) $editRoute['id'] ?>">
        <?php endif; ?>

        <div class="rt-top-grid">
            <div class="field">
                <label for="source">Source (Start)</label>
                <input type="text" id="source" name="source" required maxlength="80" value="<?= e($editRoute['source'] ?? '') ?>" placeholder="e.g. Dhading Besi">
            </div>
            <button type="button" class="rt-swap-btn" data-swap-from="source" data-swap-to="destination" title="Reverse Source &amp; Destination" aria-label="Reverse locations">
                <i class="fa-solid fa-right-left"></i>
            </button>
            <div class="field">
                <label for="destination">Destination (End)</label>
                <input type="text" id="destination" name="destination" required maxlength="80" value="<?= e($editRoute['destination'] ?? '') ?>" placeholder="e.g. Kathmandu">
            </div>
            <div class="field">
                <label for="estimated_duration_min">Est. Duration (minutes)</label>
                <input type="number" id="estimated_duration_min" name="estimated_duration_min" required min="15" max="2880" value="<?= e((string) ($editRoute['estimated_duration_min'] ?? 240)) ?>">
            </div>
        </div>

        <?php if (!$editRoute): ?>
        <div style="margin:12px 0 14px;padding:13px 15px;border-radius:14px;background:#f7fbf8;border:1px solid #d9eae0">
            <label style="display:flex;align-items:center;gap:9px;cursor:pointer;font-weight:700;color:#123829;margin:0;text-transform:none;letter-spacing:0;font-size:.88rem">
                <input type="checkbox" id="rt_add_veh_chk" name="add_vehicle_with_route" value="1" style="width:17px;height:17px;accent-color:var(--brand)">
                <span><i class="fa-solid fa-bus" style="color:var(--brand);margin-right:4px"></i> Also add a Vehicle for this Route</span>
            </label>
            <div id="rt_add_veh_box" style="display:none;margin-top:12px">
                <div class="grid grid-4" style="gap:12px">
                    <div class="field">
                        <label for="veh_name">Vehicle Name</label>
                        <input type="text" id="veh_name" name="veh_name" maxlength="120" placeholder="e.g. Sunrise Scorpio">
                    </div>
                    <div class="field">
                        <label for="veh_reg">Registration / Plate</label>
                        <input type="text" id="veh_reg" name="veh_reg" maxlength="40" placeholder="e.g. BA 2 KHA 4567">
                    </div>
                    <div class="field">
                        <label for="veh_type">Vehicle Type</label>
                        <select id="veh_type" name="veh_type" style="width:100%;height:42px;padding:0 12px;border:1px solid #d5e0da;border-radius:11px;background:#fff;font-size:.89rem">
                            <option value="Standard">Standard Bus</option>
                            <option value="Deluxe">Deluxe Bus</option>
                            <option value="Tourist">Tourist Bus</option>
                            <option value="AC Deluxe">AC Deluxe Bus</option>
                            <option value="Microbus">Microbus (HiAce / EV)</option>
                            <option value="Jeep">Jeep (4x4 / Bolero)</option>
                            <option value="Scorpio Jeep">Scorpio / Sumo Jeep</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="veh_capacity">Total Seats</label>
                        <input type="number" id="veh_capacity" name="veh_capacity" min="4" max="60" value="32">
                    </div>
                </div>
            </div>
        </div>
        <script>
        (function () {
            var chk = document.getElementById('rt_add_veh_chk');
            var box = document.getElementById('rt_add_veh_box');
            var vt  = document.getElementById('veh_type');
            var vc  = document.getElementById('veh_capacity');
            if (chk && box) {
                var sync = function () {
                    box.style.display = chk.checked ? 'block' : 'none';
                    ['veh_name', 'veh_reg', 'veh_capacity'].forEach(function (id) {
                        var el = document.getElementById(id);
                        if (el) el.required = chk.checked;
                    });
                };
                chk.addEventListener('change', sync);
                sync();
            }
            if (vt && vc) {
                var defs = { 'Jeep': 9, 'Scorpio Jeep': 7, 'Microbus': 14, 'Standard': 32, 'Deluxe': 32, 'Tourist': 32, 'AC Deluxe': 32 };
                vt.addEventListener('change', function () {
                    if (defs[vt.value]) vc.value = String(defs[vt.value]);
                });
            }
        })();
        </script>
        <?php endif; ?>

        <div class="rt-bottom-row">
            <div class="field">
                <label for="stops">Intermediate Stops <span class="hint" style="text-transform:none;font-weight:500">(optional, one per line: <code>Stop Name, minutes</code>)</span></label>
                <textarea id="stops" name="stops" rows="2" placeholder="Malekhu, 70&#10;Galchhi, 115&#10;Naubise, 160"><?= e($editStopsText) ?></textarea>
            </div>
            <div class="row" style="gap:8px;align-items:center">
                <?php if ($editRoute): ?>
                    <a class="btn" href="<?= e(url('operator/routes.php')) ?>" style="text-decoration:none;height:42px;display:inline-flex;align-items:center">Cancel</a>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit" style="height:42px;padding:0 24px;border-radius:11px;white-space:nowrap">
                    <i class="fa-solid <?= $editRoute ? 'fa-check' : 'fa-plus' ?>"></i> <?= $editRoute ? 'Save Route Changes' : 'Add Route' ?>
                </button>
            </div>
        </div>
    </form>
    <?php endif; ?>
</section>

<!-- Full-Width My Routes Table -->
<section class="rt-table-card">
    <div class="rt-table-top">
        <div class="row" style="align-items:center;gap:10px">
            <h2 style="margin:0;font-size:1.06rem;color:#12261d">My Routes</h2>
            <span style="font-size:.75rem;font-weight:700;padding:2px 9px;border-radius:999px;background:#e9f6f0;color:var(--brand)"><?= count($routes) ?></span>
        </div>
        <?php if ($routes): ?>
            <input type="search" id="rt-search" placeholder="Filter route or stop..." style="padding:7px 14px;border-radius:999px;border:1px solid #d5e0da;font-size:.84rem;width:230px">
        <?php endif; ?>
    </div>

    <?php if (!$routes): ?>
        <div class="empty" style="padding:40px 16px">
            <i class="fa-solid fa-route" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
            <p style="margin:0;font-weight:600;color:#14281f">No routes added yet.</p>
            <small class="muted">Create your first route using the form above.</small>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table" id="rt-table" style="margin:0">
                <thead>
                    <tr>
                        <th>Route</th>
                        <th>Duration</th>
                        <th>Intermediate Stops</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($routes as $r):
                    $stList = $stopsByRoute[(int) $r['id']] ?? [];
                    $hay = strtolower($r['source'] . ' ' . $r['destination'] . ' ' . implode(' ', array_column($stList, 'stop_name')));
                ?>
                    <tr data-search="<?= e($hay) ?>">
                        <td style="white-space:nowrap">
                            <strong style="color:#12261d"><?= e($r['source']) ?> → <?= e($r['destination']) ?></strong>
                        </td>
                        <td>
                            <span class="rt-dur-pill"><i class="fa-regular fa-clock"></i> <?= e(fmt_duration((int) $r['estimated_duration_min'])) ?></span>
                        </td>
                        <td>
                            <?php if ($stList): ?>
                                <?php foreach ($stList as $x): ?>
                                    <span class="rt-stop-chip">
                                        <?= e($x['stop_name']) ?>
                                        <?php if ($x['minutes_from_start']): ?><small>+<?= (int) $x['minutes_from_start'] ?>m</small><?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="muted">Direct (no stops)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($r['active']): ?>
                                <span class="badge badge-ok">Active</span>
                            <?php else: ?>
                                <span class="badge badge-bad">Blocked</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:nowrap">
                                <a class="btn btn-sm btn-primary" href="<?= e(url('operator/routes.php?edit=' . (int) $r['id'])) ?>" style="text-decoration:none;height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap">
                                    <i class="fa-regular fa-pen-to-square"></i> Edit
                                </a>
                                <form method="post" style="margin:0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_route">
                                    <input type="hidden" name="route_id" value="<?= (int) $r['id'] ?>">
                                    <button class="btn btn-sm" type="submit" style="height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap;<?= $r['active'] ? 'background:#fffbeb;color:#b45309;border:1px solid #fde68a' : 'background:#eef7f2;color:#0f5c42;border:1px solid #bfe0ce' ?>">
                                        <i class="fa-solid <?= $r['active'] ? 'fa-ban' : 'fa-check' ?>"></i> <?= $r['active'] ? 'Block Route' : 'Unblock Route' ?>
                                    </button>
                                </form>
                                <form method="post" style="margin:0" data-confirm="Permanently delete route <?= e($r['source'] . ' → ' . $r['destination']) ?> and its schedules?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_route">
                                    <input type="hidden" name="route_id" value="<?= (int) $r['id'] ?>">
                                    <button class="btn btn-sm" type="submit" style="height:34px;padding:0 11px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca">
                                        <i class="fa-regular fa-trash-can"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <script>
        (function () {
            var inp = document.getElementById('rt-search');
            var rows = document.querySelectorAll('#rt-table tbody tr');
            if (inp && rows.length) {
                inp.addEventListener('input', function () {
                    var q = inp.value.trim().toLowerCase();
                    rows.forEach(function (tr) {
                        var hay = tr.getAttribute('data-search') || '';
                        tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
                    });
                });
            }
            var ta = document.getElementById('stops');
            if (ta) {
                var grow = function () { ta.style.height = 'auto'; ta.style.height = Math.max(76, ta.scrollHeight) + 'px'; };
                ta.addEventListener('input', grow);
                grow();
            }
        })();
        </script>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
