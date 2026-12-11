<?php
require_once __DIR__ . '/includes/bootstrap.php';

expire_holds();

$from = mb_substr(input('from'), 0, 80);
$to   = mb_substr(input('to'), 0, 80);
$date = input('date', date('Y-m-d'));
$d    = DateTime::createFromFormat('Y-m-d', $date);
if (!$d || $d->format('Y-m-d') !== $date || $date < date('Y-m-d')) {
    $date = date('Y-m-d');
}

$results      = [];
$searched     = $from !== '' || $to !== '';
$dateExplicit = isset($_GET['date']) && trim((string) $_GET['date']) !== '';
$hasQuery     = $searched || $dateExplicit;

if ($hasQuery) {
    $candidates = db_all(
        "SELECT s.id, s.travel_date, s.departure_time, s.arrival_time, s.fare, s.bus_id, s.route_id,
                b.bus_name, b.bus_type, b.amenities, r.source, r.destination, r.estimated_duration_min,
                o.organization_name
         FROM schedules s
         JOIN buses b     ON b.id = s.bus_id
         JOIN routes r    ON r.id = s.route_id
         JOIN operators o ON o.id = b.operator_id
         WHERE s.travel_date = ? AND s.status = 'scheduled' AND b.active = 1 AND r.active = 1
           AND o.verification_status = 'approved'
         ORDER BY s.departure_time",
        [$date]
    );

    $stopsByRoute = [];
    if ($candidates) {
        $routeIds = array_values(array_unique(array_map('intval', array_column($candidates, 'route_id'))));
        $in = implode(',', array_fill(0, count($routeIds), '?'));
        foreach (db_all("SELECT * FROM route_stops WHERE route_id IN ($in) ORDER BY route_id, stop_order", $routeIds) as $st) {
            $stopsByRoute[(int) $st['route_id']][] = $st;
        }
    }

    foreach ($candidates as $c) {
        $stops  = $stopsByRoute[(int) $c['route_id']] ?? [];
        $points = route_points($c, $stops);
        $last   = count($points) - 1;

        if ($from !== '' && $to !== '') {
            $iFrom = place_index($points, $from);
            $iTo   = place_index($points, $to);
            if ($iFrom < 0 || $iTo < 0 || $iFrom >= $iTo) {
                continue;
            }
        } elseif ($from !== '') {
            $iFrom = place_index($points, $from);
            if ($iFrom < 0 || $iFrom >= $last) {
                continue;
            }
            $iTo = $last;
        } elseif ($to !== '') {
            $iTo = place_index($points, $to);
            if ($iTo <= 0) {
                continue;
            }
            $iFrom = 0;
        } else {
            $iFrom = 0;
            $iTo   = $last;
        }

        // Minutes from the route start to the passenger's boarding point.
        $offset = 0;
        if ($iFrom > 0) {
            $offset = (int) $stops[$iFrom - 1]['minutes_from_start'];
        }
        $boardTs = strtotime($c['travel_date'] . ' ' . $c['departure_time']) + $offset * 60;
        if ($boardTs <= time()) {
            continue; // already departed from the boarding point
        }
        $c['board_place'] = $points[$iFrom];
        $c['drop_place']  = $points[$iTo];
        $c['fare']        = segment_fare((float) $c['fare'], $c, $stops, $c['board_place'], $c['drop_place']);
        $c['board_time']  = date('H:i:s', $boardTs);
        $c['points']      = $points;
        $c['seats_left']  = seats_available((int) $c['id'], (int) $c['bus_id']);
        $c['via']         = array_slice($points, 1, -1);
        $results[] = $c;
    }
}

$pageTitle = 'Search Vehicles';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<section class="card">
    <?php require __DIR__ . '/includes/search_form.php'; ?>
</section>

<?php if ($hasQuery): ?>
    <div class="page-head">
        <h1 style="font-size:1.25rem">
            <?php if ($searched): ?>
                <?= $from !== '' ? e($from) : 'Any origin' ?> → <?= $to !== '' ? e($to) : 'Any destination' ?>
                <span class="ne">· <?= e(fmt_date($date)) ?></span>
            <?php else: ?>
                Available Vehicles (<?= count($results) ?>)
                <span class="ne">· <?= e(fmt_date($date)) ?></span>
            <?php endif; ?>
        </h1>
        <div class="row" style="gap:8px;flex-wrap:wrap">
            <a class="btn btn-sm" href="<?= e(url('search.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&date=' . date('Y-m-d', strtotime($date . ' -1 day')))) ?>" <?= $date <= date('Y-m-d') ? 'aria-disabled="true" style="pointer-events:none;opacity:.4"' : '' ?>>← Previous day</a>
            <a class="btn btn-sm" href="<?= e(url('search.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&date=' . date('Y-m-d', strtotime($date . ' +1 day')))) ?>">Next day →</a>
        </div>
    </div>

    <?php if (!$results): ?>
        <div class="card empty">
            <div class="icon"><i class="fa-solid fa-bus" style="color:var(--brand)"></i></div>
            <p><strong>No vehicles found for this route and date.</strong></p>
            <p>Try another date, or check the spelling of the place names. Intermediate stops are searchable too.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($results as $r): ?>
        <article class="card bus-card">
            <div>
                <strong><?= e($r['organization_name']) ?></strong>
                <div class="muted" style="margin-top:3px">
                    <?= e($r['bus_name']) ?>
                    <span class="tag" style="margin-left:6px;background:#eef7f2;color:#0f5c42;font-weight:700">Type: <?= e($r['bus_type']) ?></span>
                </div>
                <?php if ($r['via']): ?><div class="stops">Via <?= e(implode(' · ', $r['via'])) ?></div><?php endif; ?>
            </div>
            <div>
                <div class="times">
                    <span><?= e(fmt_time($r['board_time'])) ?></span>
                    <span class="line" aria-hidden="true"></span>
                    <span class="muted" style="font-size:.85rem;font-weight:500"><?= e(fmt_duration((int) $r['estimated_duration_min'])) ?> route</span>
                </div>
                <div class="stops">
                    Boards at <strong><?= e($r['board_place']) ?></strong> → <strong><?= e($r['drop_place']) ?></strong>
                    <?php if (mb_strtolower($r['board_place']) !== mb_strtolower($r['source'])): ?>(starts <?= e($r['source']) ?> at <?= e(fmt_time($r['departure_time'])) ?>)<?php endif; ?>
                </div>
            </div>
            <div class="cta">
                <div class="price"><?= e(npr($r['fare'])) ?></div>
                <div class="<?= $r['seats_left'] <= 5 ? '' : 'muted' ?>" style="<?= $r['seats_left'] <= 5 ? 'color:var(--accent);font-weight:600' : '' ?>">
                    <?= (int) $r['seats_left'] ?> seat<?= $r['seats_left'] == 1 ? '' : 's' ?> left
                </div>
                <?php if ($r['seats_left'] > 0): ?>
                    <a class="btn btn-primary" style="margin-top:8px" href="<?= e(url('schedule.php?id=' . $r['id'] . '&from=' . urlencode($r['board_place']) . '&to=' . urlencode($r['drop_place']))) ?>">View seats</a>
                <?php else: ?>
                    <span class="badge badge-bad" style="margin-top:8px">Full</span>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if ($results): ?>
        <p class="muted" style="font-size:.85rem">Fares are set by each operator for the route. Seat availability is checked again when you submit a request.</p>
    <?php endif; ?>
<?php else: ?>
    <?php
    $sampleRoutes = db_all(
        "SELECT r.id, r.source, r.destination, r.estimated_duration_min, o.organization_name, u.full_name AS operator_name,
                (SELECT MIN(s.fare) FROM schedules s JOIN buses b ON b.id = s.bus_id
                 WHERE s.route_id = r.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND b.active = 1) AS min_fare,
                (SELECT MIN(s.travel_date) FROM schedules s JOIN buses b ON b.id = s.bus_id
                 WHERE s.route_id = r.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND b.active = 1) AS next_date,
                (SELECT COUNT(*) FROM schedules s JOIN buses b ON b.id = s.bus_id
                 WHERE s.route_id = r.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND b.active = 1) AS upcoming_count,
                (SELECT GROUP_CONCAT(DISTINCT b.bus_type ORDER BY b.bus_type SEPARATOR ', ') FROM schedules s JOIN buses b ON b.id = s.bus_id
                 WHERE s.route_id = r.id AND b.active = 1) AS vehicle_types
         FROM routes r
         JOIN operators o ON o.id = r.operator_id
         JOIN users u     ON u.id = o.user_id
         WHERE r.active = 1 AND o.verification_status = 'approved'
         ORDER BY upcoming_count DESC, r.id DESC
         LIMIT 4"
    );
    ?>
    <?php if ($sampleRoutes): ?>
        <section style="margin-top:20px">
            <div class="row between" style="margin-bottom:12px;align-items:center">
                <h2 style="margin:0;font-size:1.1rem"><i class="fa-solid fa-route" style="color:var(--brand);margin-right:6px"></i> Popular Approved Routes</h2>
                <a href="<?= e(url('routes.php')) ?>" style="font-size:.86rem;color:var(--brand);text-decoration:none;font-weight:600">Explore all routes →</a>
            </div>
            <div class="grid grid-2" style="gap:16px">
                <?php foreach ($sampleRoutes as $sr):
                    $srDate = $sr['next_date'] ?: date('Y-m-d');
                    $srUrl  = url('search.php?from=' . urlencode($sr['source']) . '&to=' . urlencode($sr['destination']) . '&date=' . urlencode($srDate));
                ?>
                    <article class="card" style="margin:0;padding:18px 20px;border-radius:16px;display:flex;flex-direction:column;gap:10px">
                        <div class="row between" style="align-items:center;gap:8px">
                            <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0"><i class="fa-solid fa-user-tie"></i> <?= e($sr['operator_name'] ?: $sr['organization_name']) ?></span>
                            <small class="muted"><i class="fa-regular fa-clock"></i> ~<?= e(fmt_duration((int) $sr['estimated_duration_min'])) ?></small>
                        </div>
                        <div style="font-size:1.05rem;font-weight:700;color:#0f172a">
                            <?= e($sr['source']) ?> <span style="color:var(--brand);margin:0 4px">→</span> <?= e($sr['destination']) ?>
                        </div>
                        <?php if (!empty($sr['vehicle_types'])): ?>
                            <div><span class="tag" style="background:#eef7f2;color:#0f5c42;font-weight:700;font-size:.75rem">Type: <?= e($sr['vehicle_types']) ?></span></div>
                        <?php endif; ?>
                        <div class="row between" style="margin-top:auto;padding-top:10px;border-top:1px solid var(--line);align-items:center">
                            <div>
                                <?php if ($sr['min_fare'] !== null): ?>
                                    <small class="muted">From</small> <strong style="color:var(--brand-dark)"><?= e(npr($sr['min_fare'])) ?></strong>
                                <?php else: ?>
                                    <small class="muted">Scheduled route</small>
                                <?php endif; ?>
                            </div>
                            <a class="btn btn-sm btn-solid-pill" href="<?= e($srUrl) ?>" style="text-decoration:none">Search Vehicles →</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
