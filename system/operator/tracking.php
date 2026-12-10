<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
$user = current_user();

db()->exec('CREATE TABLE IF NOT EXISTS trips (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT UNSIGNED NOT NULL UNIQUE,
    tracking_enabled TINYINT(1) NOT NULL DEFAULT 0,
    started_at DATETIME NULL,
    ended_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

db()->exec('CREATE TABLE IF NOT EXISTS bus_locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id INT UNSIGNED NOT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    location_note VARCHAR(140) NULL,
    recorded_at DATETIME NOT NULL,
    source_user_id INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$checkpoints = [
    'Dhading Besi' => [27.9114, 84.8966],
    'Malekhu'      => [27.8094, 84.8286],
    'Galchhi'      => [27.7916, 85.0169],
    'Naubise'      => [27.7175, 85.1497],
    'Thankot'      => [27.6889, 85.2078],
    'Kathmandu'    => [27.7172, 85.3240],
    'Mugling'      => [27.8548, 84.5600],
    'Gorkha'       => [28.0000, 84.6333],
    'Pokhara'      => [28.2096, 83.9856],
];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $sid    = input_int('schedule_id');

    $sched = db_one(
        'SELECT s.* FROM schedules s JOIN buses b ON b.id = s.bus_id WHERE s.id = ? AND b.operator_id = ?',
        [$sid, $opId]
    );
    if (!$sched) {
        flash('error', 'Schedule not found for your organisation.');
        redirect('operator/tracking.php');
    }

    $trip = db_one('SELECT * FROM trips WHERE schedule_id = ?', [$sid]);
    if (!$trip) {
        db_exec('INSERT INTO trips (schedule_id, tracking_enabled, started_at) VALUES (?,0,?)', [$sid, now()]);
        $tripId = (int) db()->lastInsertId();
    } else {
        $tripId = (int) $trip['id'];
    }

    if ($action === 'start') {
        db_exec('UPDATE trips SET tracking_enabled = 1, started_at = ?, ended_at = NULL WHERE id = ?', [now(), $tripId]);
        audit('tracking_started', 'trip', $tripId, 'Schedule #' . $sid);
        flash('success', 'Live location sharing enabled for this trip.');
    } elseif ($action === 'stop') {
        db_exec('UPDATE trips SET tracking_enabled = 0, ended_at = ? WHERE id = ?', [now(), $tripId]);
        audit('tracking_stopped', 'trip', $tripId, 'Schedule #' . $sid);
        flash('success', 'Live location sharing stopped.');
    } elseif ($action === 'update_loc') {
        $lat  = (float) input('latitude');
        $lng  = (float) input('longitude');
        $note = mb_substr(input('location_note'), 0, 140);
        if ($lat < 26.0 || $lat > 31.0 || $lng < 80.0 || $lng > 89.0) {
            flash('error', 'Coordinates must be within Nepal.');
        } else {
            db_exec('UPDATE trips SET tracking_enabled = 1 WHERE id = ?', [$tripId]);
            db_exec('INSERT INTO bus_locations (trip_id, latitude, longitude, location_note, recorded_at, source_user_id) VALUES (?,?,?,?,?,?)',
                [$tripId, $lat, $lng, $note ?: 'Updated by operator', now(), $user['id']]);
            flash('success', 'Bus location updated.');
        }
    }
    redirect('operator/tracking.php');
}

$schedules = db_all(
    "SELECT s.id, s.route_id, s.travel_date, s.departure_time, b.bus_name, r.source, r.destination,
            COALESCE(t.tracking_enabled, 0) AS tracking_enabled,
            bl.latitude, bl.longitude, bl.location_note, bl.recorded_at
     FROM schedules s
     JOIN buses b ON b.id = s.bus_id
     JOIN routes r ON r.id = s.route_id
     LEFT JOIN trips t ON t.schedule_id = s.id
     LEFT JOIN bus_locations bl ON bl.id = (SELECT id FROM bus_locations WHERE trip_id = t.id ORDER BY recorded_at DESC, id DESC LIMIT 1)
     WHERE b.operator_id = ? AND s.travel_date >= CURDATE() AND s.status = 'scheduled'
     ORDER BY s.travel_date ASC, s.departure_time ASC LIMIT 20",
    [$opId]
);

$geoApiKey   = trim((string) setting('geoapify_api_key', ''));
$geoMapStyle = (string) setting('geoapify_map_style', 'osm-bright');

// Preload intermediate stops per route for live Geoapify route drawing
$stopsByRoute = [];
if ($schedules) {
    $rIds = array_values(array_unique(array_map(fn($x) => (int) $x['route_id'], $schedules)));
    if ($rIds) {
        try {
            $inR = implode(',', array_fill(0, count($rIds), '?'));
            foreach (db_all("SELECT route_id, stop_name FROM route_stops WHERE route_id IN ($inR) ORDER BY stop_order ASC", $rIds) as $st) {
                $stopsByRoute[(int) $st['route_id']][] = $st['stop_name'];
            }
        } catch (Throwable $ignored) {}
    }
}

$pageTitle     = 'Trip Location Sharing';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="<?= e(url('assets/js/geoapify-route.js')) ?>?v=2"></script>

<?php if ($schedules): ?>
<section class="card" style="margin-bottom:18px">
    <div class="row between" style="flex-wrap:wrap;gap:10px;margin-bottom:10px;align-items:center">
        <div>
            <h2 style="margin:0"><i class="fa-solid fa-map-location-dot" style="color:var(--brand);margin-right:6px"></i> Live Route Map</h2>
            <small class="muted" id="opMapSubtitle">Select any scheduled departure below to inspect its live Geoapify highway route.</small>
        </div>
        <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap">
            <div id="opRouteMetrics" class="row" style="gap:8px;flex-wrap:wrap"></div>
            <button type="button" class="btn btn-sm btn-primary" id="btnOpToggleDrive"><i class="fa-solid fa-pause"></i> Pause Bus</button>
        </div>
    </div>
    <div id="opBusMap" style="height:340px;border-radius:14px;border:1px solid var(--line);z-index:1"></div>
</section>
<?php endif; ?>
<section class="card">
    <h2>Live Bus Location Sharing</h2>
    <p class="muted">Share consent-based location updates for active departures. Passengers with a booking on that schedule see the latest point and update time.</p>

    <?php if (!$schedules): ?>
        <div class="empty"><p>No upcoming departures scheduled.</p></div>
    <?php else: ?>
        <?php foreach ($schedules as $s):
            $live = (int) $s['tracking_enabled'] === 1; ?>
            <article class="summary-box" style="margin-bottom:14px">
                <div class="row between" style="margin-bottom:8px">
                    <div>
                        <strong><?= e($s['source']) ?> → <?= e($s['destination']) ?></strong>
                        <div class="muted" style="font-size:.84rem"><?= e($s['bus_name']) ?> · <?= e(fmt_date($s['travel_date'])) ?> <?= e(fmt_time($s['departure_time'])) ?></div>
                    </div>
                    <span class="badge <?= $live ? 'badge-ok' : 'badge-muted' ?>"><?= $live ? 'Sharing Live' : 'Off' ?></span>
                </div>

                <?php if ($s['recorded_at']): ?>
                    <div class="muted" style="font-size:.82rem;margin-bottom:10px">
                        Last shared: <strong><?= e($s['location_note'] ?: 'On route') ?></strong> (<?= e($s['latitude']) ?>, <?= e($s['longitude']) ?>) · <?= e(fmt_datetime($s['recorded_at'])) ?>
                    </div>
                <?php endif; ?>

                <div class="actions" style="margin-bottom:10px">
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>">
                        <input type="hidden" name="action" value="<?= $live ? 'stop' : 'start' ?>">
                        <button class="btn btn-sm <?= $live ? 'btn-danger' : 'btn-ok' ?>" type="submit">
                            <?= $live ? 'Stop Sharing' : 'Start Sharing' ?>
                        </button>
                    </form>
                    <?php if ($live): ?>
                        <button type="button" class="btn btn-sm btn-primary" data-gps-push="<?= (int) $s['id'] ?>">
                            <i class="fa-solid fa-location-crosshairs"></i> Share My GPS
                        </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-ghost" data-show-route="<?= (int) $s['id'] ?>">
                        <i class="fa-solid fa-route"></i> Show on Map
                    </button>
                </div>

                <?php if ($live): ?>
                    <form method="post" class="row" style="gap:8px" id="locForm_<?= (int) $s['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_loc">
                        <input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>">
                        <input type="hidden" name="latitude" value="27.7172">
                        <input type="hidden" name="longitude" value="85.3240">
                        <select style="max-width:220px" onchange="var p=this.value.split(',');if(p.length===2){var f=this.form;f.latitude.value=p[0];f.longitude.value=p[1];f.location_note.value='Passing '+this.options[this.selectedIndex].text;}">
                            <option value="">— Quick checkpoint —</option>
                            <?php foreach ($checkpoints as $name => [$clat, $clng]): ?>
                                <option value="<?= $clat . ',' . $clng ?>"><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="location_note" placeholder="Location note (e.g. Near Malekhu)" maxlength="140" style="flex:1;min-width:180px">
                        <button class="btn btn-sm" type="submit">Publish Location</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<script>
document.querySelectorAll('[data-gps-push]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        if (!navigator.geolocation) {
            alert('Geolocation is not supported by this browser.');
            return;
        }
        var sid = btn.getAttribute('data-gps-push');
        var form = document.getElementById('locForm_' + sid);
        if (!form) { return; }
        btn.disabled = true;
        btn.textContent = 'Getting GPS...';
        navigator.geolocation.getCurrentPosition(function (pos) {
            form.latitude.value = pos.coords.latitude.toFixed(6);
            form.longitude.value = pos.coords.longitude.toFixed(6);
            form.location_note.value = 'Live device GPS';
            form.submit();
        }, function () {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-location-crosshairs"></i> Share My GPS';
            alert('Location permission was denied or unavailable. You can still pick a checkpoint.');
        }, { enableHighAccuracy: true, timeout: 10000 });
    });
});
<?php if ($schedules):
    $schedMapData = [];
    foreach ($schedules as $sc) {
        $schedMapData[(int) $sc['id']] = [
            'source' => $sc['source'],
            'dest'   => $sc['destination'],
            'bus'    => $sc['bus_name'],
            'stops'  => $stopsByRoute[(int) $sc['route_id']] ?? [],
            'live'   => ((int) $sc['tracking_enabled'] === 1 && $sc['latitude'] !== null),
            'lat'    => $sc['latitude'] !== null ? (float) $sc['latitude'] : null,
            'lng'    => $sc['longitude'] !== null ? (float) $sc['longitude'] : null,
            'note'   => $sc['location_note'] ?: 'On route',
        ];
    }
?>
(function () {
    var apiKey   = <?= json_encode($geoApiKey) ?>;
    var mapStyle = <?= json_encode($geoMapStyle) ?>;
    var data     = <?= json_encode($schedMapData) ?>;
    var ids      = Object.keys(data);
    if (!ids.length) return;

    var map = GantabyaGeoapify.initMap('opBusMap', apiKey, mapStyle, [27.7172, 85.3240], 8);
    var activeLayer = null;
    var animator    = null;
    var subEl       = document.getElementById('opMapSubtitle');
    var metEl       = document.getElementById('opRouteMetrics');
    var driveBtn    = document.getElementById('btnOpToggleDrive');

    function renderOpMetrics(total, tick) {
        if (!metEl) return;
        var h = '';
        if (total) {
            h += '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-solid fa-road"></i> ' + total.distanceKm + ' km</span>';
            h += '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-regular fa-clock"></i> ' + total.durationText + '</span>';
        }
        if (tick) {
            if (tick.arrived) {
                h += '<span class="tag" style="background:#dcfce7;color:#15803d;font-weight:700"><i class="fa-solid fa-flag-checkered"></i> Arrived (100%)</span>';
            } else {
                h += '<span class="tag" style="background:#fffbeb;color:#b45309;font-weight:700"><i class="fa-solid fa-bus"></i> Left: ' + tick.remainingKm + ' km · ETA ' + tick.remainingText + ' (' + tick.pct + '%)</span>';
            }
        }
        metEl.innerHTML = h;
    }

    function showSchedule(id) {
        var item = data[id];
        if (!item) return;
        if (activeLayer) { map.removeLayer(activeLayer); activeLayer = null; }
        if (animator)    { animator.destroy(); animator = null; }
        if (subEl) subEl.textContent = item.source + ' → ' + item.dest + ' · ' + item.bus;
        if (metEl) metEl.innerHTML = '<span class="muted" style="font-size:.82rem"><i class="fa-solid fa-spinner fa-spin"></i> Loading route...</span>';

        GantabyaGeoapify.drawLiveRoute(map, apiKey, {
            source: item.source,
            destination: item.dest,
            stops: item.stops,
            onRouteInfo: function (info) {
                var total = info ? info.total : null;
                renderOpMetrics(total, null);
                if (info && info.latlngs && info.latlngs.length > 1) {
                    if (animator) animator.destroy();
                    animator = GantabyaGeoapify.createRouteAnimator(map, info.latlngs, {
                        busName: item.bus,
                        totalKm: total ? total.distanceKm : null,
                        totalSec: total ? total.durationSec : null,
                        loopSeconds: 360,
                        onTick: function (tick) {
                            renderOpMetrics(total, tick);
                        },
                        onArrive: function () {
                            if (driveBtn) driveBtn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Replay Route';
                        }
                    });
                    if (animator) {
                        if (item.live && item.lat != null && item.lng != null) {
                            animator.jumpTo(item.lat, item.lng);
                        }
                        animator.start();
                        if (driveBtn) driveBtn.innerHTML = '<i class="fa-solid fa-pause"></i> Pause Bus';
                    }
                }
            }
        }).then(function (res) {
            if (res && res.layerGroup) activeLayer = res.layerGroup;
        });
    }

    if (driveBtn) {
        driveBtn.addEventListener('click', function () {
            if (!animator) return;
            var running = animator.toggle();
            driveBtn.innerHTML = running
                ? '<i class="fa-solid fa-pause"></i> Pause Bus'
                : '<i class="fa-solid fa-play"></i> Move Bus';
        });
    }

    document.querySelectorAll('[data-show-route]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            showSchedule(btn.getAttribute('data-show-route'));
            var el = document.getElementById('opBusMap');
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    // Auto-load first live schedule (or first upcoming schedule)
    var firstLive = ids.find(function (k) { return data[k].live; }) || ids[0];
    showSchedule(firstLive);
})();
<?php endif; ?>
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
