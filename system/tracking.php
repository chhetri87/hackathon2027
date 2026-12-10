<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
$uid  = (int) $user['id'];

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

// JSON endpoint for live map refresh
if (input('ajax') === '1') {
    $sid = input_int('schedule');
    $trip = db_one(
        'SELECT t.id, t.tracking_enabled, bl.latitude, bl.longitude, bl.location_note, bl.recorded_at
         FROM trips t
         LEFT JOIN bus_locations bl ON bl.id = (SELECT id FROM bus_locations WHERE trip_id = t.id ORDER BY recorded_at DESC, id DESC LIMIT 1)
         WHERE t.schedule_id = ?',
        [$sid]
    );
    header('Content-Type: application/json; charset=utf-8');
    if (!$trip || !(int) $trip['tracking_enabled'] || $trip['latitude'] === null) {
        echo json_encode(['active' => false]);
        exit;
    }
    echo json_encode([
        'active'      => true,
        'lat'         => (float) $trip['latitude'],
        'lng'         => (float) $trip['longitude'],
        'note'        => $trip['location_note'] ?: 'On route',
        'recorded_at' => fmt_datetime($trip['recorded_at']),
        'ago'         => time_ago($trip['recorded_at']),
    ]);
    exit;
}

// Passenger's approved upcoming/recent bookings
$myTrips = db_all(
    "SELECT bk.booking_reference, s.id AS schedule_id, s.route_id, s.travel_date, s.departure_time,
            r.source, r.destination, bu.bus_name, bu.registration_number, o.organization_name,
            COALESCE(t.tracking_enabled, 0) AS tracking_enabled,
            bl.latitude, bl.longitude, bl.location_note, bl.recorded_at
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     LEFT JOIN trips t ON t.schedule_id = s.id
     LEFT JOIN bus_locations bl ON bl.id = (SELECT id FROM bus_locations WHERE trip_id = t.id ORDER BY recorded_at DESC, id DESC LIMIT 1)
     WHERE bk.passenger_id = ? AND bk.status IN ('approved','pending') AND s.travel_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
     ORDER BY t.tracking_enabled DESC, s.travel_date ASC, s.departure_time ASC",
    [$uid]
);

$selectedId = input_int('schedule');
$selected   = null;
foreach ($myTrips as $mt) {
    if ($selectedId && (int) $mt['schedule_id'] === $selectedId) {
        $selected = $mt;
        break;
    }
}
if (!$selected && $myTrips) {
    $selected = $myTrips[0];
}

$selectedStops = [];
if ($selected && !empty($selected['route_id'])) {
    try {
        $selectedStops = array_column(
            db_all('SELECT stop_name FROM route_stops WHERE route_id = ? ORDER BY stop_order ASC', [(int) $selected['route_id']]),
            'stop_name'
        );
    } catch (Throwable $ignored) {}
}

$geoApiKey   = trim((string) setting('geoapify_api_key', ''));
$geoMapStyle = (string) setting('geoapify_map_style', 'osm-bright');

$pageTitle      = 'Live Bus Tracking';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="<?= e(url('assets/js/geoapify-route.js')) ?>?v=2"></script>

<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Live Bus Tracking</span></div>
    <h1>Live Bus Location</h1>
    <p>View consent-based live bus coordinates shared by your Yatayat operator during active trips.</p>
</div>

<div class="grid grid-side">
    <section class="card">
        <div class="row between" style="margin-bottom:12px">
            <div>
                <h2 style="margin:0">
                    <?= $selected ? e($selected['source'] . ' → ' . $selected['destination']) : 'Trip Map' ?>
                </h2>
                <?php if ($selected): ?>
                    <small class="muted"><?= e($selected['organization_name']) ?> · <?= e($selected['bus_name']) ?> (<?= e($selected['registration_number']) ?>)</small>
                <?php endif; ?>
            </div>
            <?php if ($selected): ?>
                <div class="row" style="gap:8px">
                    <button type="button" class="btn btn-sm btn-primary" id="btnToggleBusDrive"><i class="fa-solid fa-pause"></i> Pause Bus</button>
                    <button type="button" class="btn btn-sm" id="btnRefreshLoc"><i class="fa-solid fa-rotate"></i> Refresh</button>
                </div>
            <?php endif; ?>
        </div>

        <div id="trackStatus" class="alert <?= ($selected && (int) $selected['tracking_enabled'] && $selected['latitude'] !== null) ? 'alert-success' : 'alert-info' ?>">
            <?php if (!$selected): ?>
                You have no upcoming booked trips to track yet. <a href="<?= e(url('search.php')) ?>">Search vehicles</a> to book a trip.
            <?php elseif ((int) $selected['tracking_enabled'] && $selected['latitude'] !== null): ?>
                <strong>Tracking active</strong> · Last updated: <span id="trackTime"><?= e(fmt_datetime($selected['recorded_at'])) ?> (<?= e(time_ago($selected['recorded_at'])) ?>)</span>
                <?php if ($selected['location_note']): ?> · <span id="trackNote"><?= e($selected['location_note']) ?></span><?php endif; ?>
            <?php else: ?>
                <strong>Location unavailable.</strong> The operator has not enabled live location sharing for this trip yet.
            <?php endif; ?>
        </div>

        <div id="routeMetricsBar" class="row" style="gap:8px;flex-wrap:wrap;margin-bottom:10px;display:none"></div>

        <div id="busMap" style="height:400px;border-radius:14px;border:1px solid var(--line);z-index:1"></div>
        <p class="hint" style="margin:10px 0 0">
            <?= $geoApiKey !== '' ? 'Live highway routing &amp; map tiles powered by Geoapify.' : 'Map tiles © OpenStreetMap contributors. Add a Geoapify API key in SuperAdmin Settings for live road routing &amp; ETA.' ?>
        </p>
    </section>

    <aside class="card">
        <h2>My Active Trips</h2>
        <?php if (!$myTrips): ?>
            <p class="muted">No active or upcoming bookings found.</p>
            <a class="btn btn-sm btn-solid-pill" href="<?= e(url('search.php')) ?>">Find a Bus</a>
        <?php else: ?>
            <?php foreach ($myTrips as $mt):
                $isSel = $selected && (int) $selected['schedule_id'] === (int) $mt['schedule_id'];
                $live  = (int) $mt['tracking_enabled'] === 1 && $mt['latitude'] !== null; ?>
                <a class="summary-box" style="display:block;text-decoration:none;color:inherit;margin-bottom:10px;<?= $isSel ? 'border-color:var(--brand);background:#f3faf6' : '' ?>"
                   href="<?= e(url('tracking.php?schedule=' . (int) $mt['schedule_id'])) ?>">
                    <div class="row between" style="margin-bottom:4px">
                        <strong><?= e($mt['source']) ?> → <?= e($mt['destination']) ?></strong>
                        <span class="badge <?= $live ? 'badge-ok' : 'badge-muted' ?>"><?= $live ? 'Live' : 'Offline' ?></span>
                    </div>
                    <small class="muted"><?= e($mt['bus_name']) ?> · <?= e(fmt_date($mt['travel_date'])) ?> <?= e(fmt_time($mt['departure_time'])) ?></small>
                    <?php if ($live): ?>
                        <div style="font-size:.76rem;color:var(--brand);margin-top:4px">Updated <?= e(time_ago($mt['recorded_at'])) ?></div>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </aside>
</div>

<script>
(function () {
    var apiKey   = <?= json_encode($geoApiKey) ?>;
    var mapStyle = <?= json_encode($geoMapStyle) ?>;
    var hasLoc   = <?= ($selected && (int) $selected['tracking_enabled'] && $selected['latitude'] !== null) ? 'true' : 'false' ?>;
    var initLat  = <?= ($selected && $selected['latitude'] !== null) ? (float) $selected['latitude'] : 27.7172 ?>;
    var initLng  = <?= ($selected && $selected['longitude'] !== null) ? (float) $selected['longitude'] : 85.3240 ?>;
    var source   = <?= json_encode($selected['source'] ?? '') ?>;
    var dest     = <?= json_encode($selected['destination'] ?? '') ?>;
    var stops    = <?= json_encode($selectedStops) ?>;

    var map = GantabyaGeoapify.initMap('busMap', apiKey, mapStyle, [initLat, initLng], hasLoc ? 12 : 8);
    var metricsBar = document.getElementById('routeMetricsBar');
    var driveBtn   = document.getElementById('btnToggleBusDrive');
    var destPt     = null;
    var routeTotal = null;
    var animator   = null;

    function renderMetrics(total, liveTick) {
        if (!metricsBar) return;
        var html = '';
        if (total) {
            html += '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-solid fa-road"></i> Route: ' + total.distanceKm + ' km</span>';
            html += '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-regular fa-clock"></i> Est. Drive: ' + total.durationText + '</span>';
        }
        if (liveTick) {
            if (liveTick.arrived) {
                html += '<span class="tag" style="background:#dcfce7;color:#15803d;font-weight:700"><i class="fa-solid fa-flag-checkered"></i> Arrived at Destination (100%)</span>';
            } else {
                html += '<span class="tag" style="background:#fffbeb;color:#b45309;font-weight:700"><i class="fa-solid fa-bus"></i> Remaining: ' + liveTick.remainingKm + ' km · ETA ' + liveTick.remainingText + ' (' + liveTick.pct + '%)</span>';
            }
        }
        if (html) {
            metricsBar.innerHTML = html;
            metricsBar.style.display = 'flex';
        }
    }

    if (source && dest) {
        GantabyaGeoapify.drawLiveRoute(map, apiKey, {
            source: source,
            destination: dest,
            stops: stops,
            onRouteInfo: function (info) {
                if (info && info.dest) destPt = info.dest;
                if (info && info.total) routeTotal = info.total;
                renderMetrics(routeTotal, null);
                if (info && info.latlngs && info.latlngs.length > 1) {
                    if (animator) animator.destroy();
                    animator = GantabyaGeoapify.createRouteAnimator(map, info.latlngs, {
                        busName: <?= json_encode($selected['bus_name'] ?? 'Gantabya Bus') ?>,
                        totalKm: routeTotal ? routeTotal.distanceKm : null,
                        totalSec: routeTotal ? routeTotal.durationSec : null,
                        loopSeconds: 360,
                        onTick: function (tick) {
                            renderMetrics(routeTotal, tick);
                        },
                        onArrive: function () {
                            if (driveBtn) driveBtn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Replay Route';
                        }
                    });
                    if (animator) {
                        if (hasLoc) animator.jumpTo(initLat, initLng);
                        animator.start();
                    }
                }
            }
        });
    }

    if (driveBtn) {
        driveBtn.addEventListener('click', function () {
            if (!animator) return;
            var isNowRunning = animator.toggle();
            driveBtn.innerHTML = isNowRunning
                ? '<i class="fa-solid fa-pause"></i> Pause Bus'
                : '<i class="fa-solid fa-play"></i> Move Bus';
        });
    }

    var schedId = <?= $selected ? (int) $selected['schedule_id'] : 0 ?>;
    var statusEl = document.getElementById('trackStatus');
    var lastRecordedAt = <?= json_encode($selected && !empty($selected['recorded_at']) ? fmt_datetime($selected['recorded_at']) : '') ?>;
    function poll() {
        if (!schedId) { return; }
        fetch('<?= e(url('tracking.php')) ?>?ajax=1&schedule=' + schedId)
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.active) {
                    statusEl.className = 'alert alert-success';
                    statusEl.innerHTML = '<strong>Tracking active</strong> · Last updated: ' + d.recorded_at + ' (' + d.ago + ') · ' + d.note;
                    if (animator && d.recorded_at && d.recorded_at !== lastRecordedAt) {
                        lastRecordedAt = d.recorded_at;
                        animator.jumpTo(d.lat, d.lng);
                        animator.marker.bindPopup('<strong><?= e($selected['bus_name'] ?? 'Bus') ?></strong><br>' + d.note);
                    }
                } else {
                    statusEl.className = 'alert alert-info';
                    statusEl.innerHTML = '<strong>Live route preview active.</strong> Operator GPS sharing is currently off — showing live bus movement along the highway route.';
                }
            }).catch(function () {});
    }
    var btn = document.getElementById('btnRefreshLoc');
    if (btn) { btn.addEventListener('click', poll); }
    if (schedId) { setInterval(poll, 15000); }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
