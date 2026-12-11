<?php
/**
 * Public Explore Routes listing:
 * Live directory of all active routes & intermediate stops managed by verified Yatayat operators.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$routes = db_all(
    "SELECT r.id, r.source, r.destination, r.estimated_duration_min,
            o.id AS operator_id, o.organization_name, u.full_name AS operator_name,
            (SELECT MIN(s.fare) FROM schedules s JOIN buses b ON b.id = s.bus_id
             WHERE s.route_id = r.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND b.active = 1) AS min_fare,
            (SELECT COUNT(*) FROM schedules s JOIN buses b ON b.id = s.bus_id
             WHERE s.route_id = r.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND b.active = 1) AS upcoming_count,
            (SELECT MIN(s.travel_date) FROM schedules s JOIN buses b ON b.id = s.bus_id
             WHERE s.route_id = r.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND b.active = 1) AS next_date,
            (SELECT GROUP_CONCAT(DISTINCT b.bus_type ORDER BY b.bus_type SEPARATOR ', ') FROM schedules s JOIN buses b ON b.id = s.bus_id
             WHERE s.route_id = r.id AND b.active = 1) AS vehicle_types
     FROM routes r
     JOIN operators o ON o.id = r.operator_id
     JOIN users u     ON u.id = o.user_id
     WHERE r.active = 1 AND o.verification_status = 'approved'
     ORDER BY upcoming_count DESC, r.source ASC, r.destination ASC"
);

$stopsByRoute = [];
if ($routes) {
    $ids = array_map('intval', array_column($routes, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT route_id, stop_name, minutes_from_start FROM route_stops WHERE route_id IN ($in) ORDER BY route_id, stop_order", $ids) as $st) {
        $stopsByRoute[(int) $st['route_id']][] = $st;
    }
}

$origins = array_values(array_unique(array_column($routes, 'source')));
sort($origins);

$geoApiKey   = trim((string) setting('geoapify_api_key', ''));
$geoMapStyle = (string) setting('geoapify_map_style', 'osm-bright');

$pageTitle = 'Explore Routes';
$floatingHeader = true;
require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="<?= e(url('assets/js/geoapify-route.js')) ?>"></script>
<section class="page-hero">
    <span class="why-eyebrow"><i class="fa-solid fa-route"></i> Live Route Directory</span>
    <h1>Explore Active <span style="color:var(--brand)">Routes</span> Across Nepal</h1>
    <p>Browse live rural and highway routes updated directly by verified Yatayat operators, including intermediate stops and starting fares.</p>

    <div style="max-width:520px;margin:18px auto 14px">
        <div class="row" style="background:#fff;border:1px solid #d7e5dc;border-radius:999px;padding:6px 14px;box-shadow:0 6px 18px rgba(15,23,42,.05);gap:8px">
            <i class="fa-solid fa-magnifying-glass" style="color:var(--brand)"></i>
            <input type="search" id="routeFilterInput" placeholder="Search origin, destination, stop, or Yatayat..." style="border:0;background:transparent;padding:6px 4px;flex:1;outline:none;box-shadow:none;font-size:.92rem">
        </div>
    </div>

    <?php if (count($origins) > 1): ?>
        <div class="filter-pills" id="originPills" role="tablist" aria-label="Filter by origin">
            <button type="button" class="fpill active" data-origin="all"><i class="fa-solid fa-border-all"></i> All Origins (<?= count($routes) ?>)</button>
            <?php foreach (array_slice($origins, 0, 8) as $orig): ?>
                <button type="button" class="fpill" data-origin="<?= e(mb_strtolower($orig)) ?>"><i class="fa-solid fa-location-dot"></i> <?= e($orig) ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if (!$routes): ?>
    <section class="card" style="max-width:620px;margin:0 auto 44px;text-align:center;padding:38px 24px;border-radius:18px">
        <i class="fa-solid fa-route" style="font-size:2rem;color:var(--brand);margin-bottom:10px;display:block"></i>
        <h3 style="margin:0 0 6px">No active routes listed yet</h3>
        <p class="muted" style="margin:0">Routes published by verified Yatayat operators will appear here automatically.</p>
    </section>
<?php else: ?>
    <section class="grid grid-2" id="routeListingGrid" style="gap:20px;margin-bottom:46px">
        <?php foreach ($routes as $rt):
            $stList  = $stopsByRoute[(int) $rt['id']] ?? [];
            $stNames = array_column($stList, 'stop_name');
            $opLabel = trim((string) ($rt['operator_name'] ?: $rt['organization_name']));
            $hay     = mb_strtolower($rt['source'] . ' ' . $rt['destination'] . ' ' . $opLabel . ' ' . $rt['organization_name'] . ' ' . implode(' ', $stNames));
            $sDate   = $rt['next_date'] ?: date('Y-m-d');
            $searchUrl = url('search.php?from=' . urlencode($rt['source']) . '&to=' . urlencode($rt['destination']) . '&date=' . urlencode($sDate));
        ?>
        <article class="card rt-card" data-origin="<?= e(mb_strtolower($rt['source'])) ?>" data-hay="<?= e($hay) ?>" style="margin:0;padding:22px;border-radius:18px;display:flex;flex-direction:column;gap:12px;border:1px solid #e4ece7;box-shadow:0 6px 22px rgba(15,23,42,.04)">
            <div class="row between" style="gap:8px;align-items:center;flex-wrap:wrap">
                <a href="<?= e(url('yatayat.php?id=' . (int) $rt['operator_id'])) ?>" style="text-decoration:none;font-size:.82rem;font-weight:700;color:var(--brand-dark);background:#f0fdf4;border:1px solid #bbf7d0;padding:4px 10px;border-radius:999px">
                    <i class="fa-solid fa-user-tie"></i> <?= e($opLabel) ?>
                </a>
                <span class="tag" style="background:#f8fafc;border:1px solid #e2e8f0">
                    <i class="fa-regular fa-clock"></i> ~<?= e(fmt_duration((int) $rt['estimated_duration_min'])) ?>
                </span>
            </div>

            <?php if (!empty($rt['vehicle_types'])): ?>
            <div style="font-size:.78rem">
                <span class="tag" style="background:#eef7f2;color:#0f5c42;font-weight:700"><i class="fa-solid fa-van-shuttle" style="margin-right:4px"></i>Type: <?= e($rt['vehicle_types']) ?></span>
            </div>
            <?php endif; ?>

            <!-- Visual Route Corridor -->
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <strong style="font-size:1.12rem;color:#0f172a"><i class="fa-solid fa-circle-dot" style="color:var(--brand);font-size:.82rem;margin-right:4px"></i><?= e($rt['source']) ?></strong>
                <span style="flex:1;min-width:48px;border-top:2px dashed #b7d8c5"></span>
                <strong style="font-size:1.12rem;color:#0f172a"><i class="fa-solid fa-location-dot" style="color:var(--brand);font-size:.86rem;margin-right:4px"></i><?= e($rt['destination']) ?></strong>
            </div>

            <!-- Intermediate Stops -->
            <div class="row" style="gap:6px;flex-wrap:wrap;align-items:center;font-size:.8rem">
                <span class="muted" style="font-weight:600">Stops:</span>
                <?php if ($stNames): ?>
                    <?php foreach ($stNames as $sn): ?>
                        <span class="tag" style="background:#f8fafc;border:1px solid #e2e8f0"><?= e($sn) ?></span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span class="muted">Direct route</span>
                <?php endif; ?>
            </div>

            <!-- Footer Fare & Action -->
            <div class="row between" style="margin-top:auto;padding-top:12px;border-top:1px solid var(--line);align-items:center;gap:10px;flex-wrap:wrap">
                <div>
                    <?php if ($rt['min_fare'] !== null): ?>
                        <small class="muted">Starting from</small>
                        <div style="font-size:1.15rem;font-weight:800;color:var(--brand-dark)"><?= e(npr($rt['min_fare'])) ?></div>
                    <?php else: ?>
                        <small class="muted">Schedule</small>
                        <div style="font-size:.9rem;font-weight:600;color:#475569">Coming soon</div>
                    <?php endif; ?>
                </div>
                <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap">
                    <?php if ((int) $rt['upcoming_count'] > 0): ?>
                        <small class="muted"><?= (int) $rt['upcoming_count'] ?> upcoming</small>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-pill"
                            data-live-route-map
                            data-source="<?= e($rt['source']) ?>"
                            data-dest="<?= e($rt['destination']) ?>"
                            data-stops="<?= e(json_encode($stNames)) ?>"
                            data-org="<?= e($rt['organization_name']) ?>">
                        <i class="fa-solid fa-map-location-dot"></i> Live Map
                    </button>
                    <a class="btn btn-sm btn-solid-pill" href="<?= e($searchUrl) ?>" style="text-decoration:none">Find Vehicles →</a>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<!-- Geoapify Live Route Map Modal -->
<div id="liveRouteModal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:18px;backdrop-filter:blur(4px)">
    <div class="card" style="width:100%;max-width:780px;margin:0;padding:20px;border-radius:18px;box-shadow:0 24px 60px rgba(15,23,42,.28)">
        <div class="row between" style="margin-bottom:10px;gap:10px;align-items:flex-start">
            <div>
                <h3 id="lrModalTitle" style="margin:0 0 2px">Live Route Map</h3>
                <small class="muted" id="lrModalSub"></small>
            </div>
            <button type="button" class="btn btn-sm btn-ghost" id="lrModalClose"><i class="fa-solid fa-xmark"></i> Close</button>
        </div>
        <div id="lrModalMetrics" class="row" style="gap:8px;flex-wrap:wrap;margin-bottom:10px"></div>
        <div id="lrModalMap" style="height:380px;border-radius:14px;border:1px solid var(--line)"></div>
    </div>
</div>

<script>
(function () {
    var apiKey   = <?= json_encode($geoApiKey) ?>;
    var mapStyle = <?= json_encode($geoMapStyle) ?>;
    var modal    = document.getElementById('liveRouteModal');
    var titleEl  = document.getElementById('lrModalTitle');
    var subEl    = document.getElementById('lrModalSub');
    var metEl    = document.getElementById('lrModalMetrics');
    var closeBtn = document.getElementById('lrModalClose');
    var routeMap = null;
    var activeLayer = null;

    function closeModal() { if (modal) modal.style.display = 'none'; }
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });

    document.querySelectorAll('[data-live-route-map]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var src   = btn.getAttribute('data-source') || '';
            var dst   = btn.getAttribute('data-dest') || '';
            var org   = btn.getAttribute('data-org') || '';
            var stops = [];
            try { stops = JSON.parse(btn.getAttribute('data-stops') || '[]'); } catch (_) {}

            titleEl.textContent = src + ' → ' + dst;
            subEl.textContent   = org + (apiKey ? ' · Live highway route via Geoapify' : ' · Add Geoapify API key in SuperAdmin Settings for road routing');
            metEl.innerHTML     = '<span class="muted" style="font-size:.82rem"><i class="fa-solid fa-spinner fa-spin"></i> Calculating live road route...</span>';
            modal.style.display = 'flex';

            setTimeout(function () {
                if (!routeMap) {
                    routeMap = GantabyaGeoapify.initMap('lrModalMap', apiKey, mapStyle, [27.7172, 85.3240], 8);
                } else {
                    routeMap.invalidateSize();
                    if (activeLayer) { routeMap.removeLayer(activeLayer); activeLayer = null; }
                }
                GantabyaGeoapify.drawLiveRoute(routeMap, apiKey, {
                    source: src,
                    destination: dst,
                    stops: stops,
                    onRouteInfo: function (info) {
                        if (info && info.total) {
                            metEl.innerHTML =
                                '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-solid fa-road"></i> Distance: ' + info.total.distanceKm + ' km</span>' +
                                '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-regular fa-clock"></i> Est. Drive: ' + info.total.durationText + '</span>';
                        } else {
                            metEl.innerHTML = '<span class="muted" style="font-size:.82rem">Showing direct route preview.</span>';
                        }
                    }
                }).then(function (res) {
                    if (res && res.layerGroup) activeLayer = res.layerGroup;
                });
            }, 60);
        });
    });
})();
</script>

<script>
(function () {
    var inp   = document.getElementById('routeFilterInput');
    var pills = document.querySelectorAll('#originPills [data-origin]');
    var cards = document.querySelectorAll('#routeListingGrid .rt-card');
    var activeOrigin = 'all';

    function applyFilter() {
        var q = inp ? inp.value.trim().toLowerCase() : '';
        cards.forEach(function (c) {
            var okOrigin = (activeOrigin === 'all' || c.getAttribute('data-origin') === activeOrigin);
            var okSearch = (q === '' || (c.getAttribute('data-hay') || '').indexOf(q) !== -1);
            c.style.display = (okOrigin && okSearch) ? 'flex' : 'none';
        });
    }

    if (inp) inp.addEventListener('input', applyFilter);
    pills.forEach(function (p) {
        p.addEventListener('click', function () {
            activeOrigin = p.getAttribute('data-origin');
            pills.forEach(function (x) { x.classList.remove('active'); });
            p.classList.add('active');
            applyFilter();
        });
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
