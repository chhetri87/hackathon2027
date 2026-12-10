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

$results  = [];
$searched = $from !== '' || $to !== '';
if ($searched) {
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
        } else {
            $iTo = place_index($points, $to);
            if ($iTo <= 0) {
                continue;
            }
            $iFrom = 0;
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

$pageTitle = 'Search buses';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<section class="card">
    <?php require __DIR__ . '/includes/search_form.php'; ?>
</section>

<?php if ($searched): ?>
    <div class="page-head">
        <h1 style="font-size:1.25rem">
            <?= $from !== '' ? e($from) : 'Any origin' ?> → <?= $to !== '' ? e($to) : 'Any destination' ?>
            <span class="ne">· <?= e(fmt_date($date)) ?></span>
        </h1>
        <div class="row">
            <a class="btn btn-sm" href="<?= e(url('search.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&date=' . date('Y-m-d', strtotime($date . ' -1 day')))) ?>" <?= $date <= date('Y-m-d') ? 'aria-disabled="true" style="pointer-events:none;opacity:.4"' : '' ?>>← Previous day</a>
            <a class="btn btn-sm" href="<?= e(url('search.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&date=' . date('Y-m-d', strtotime($date . ' +1 day')))) ?>">Next day →</a>
        </div>
    </div>

    <?php if (!$results): ?>
        <div class="card empty">
            <div class="icon">🚏</div>
            <p><strong>No buses found for this route and date.</strong></p>
            <p>Try another date, or check the spelling of the place names. Intermediate stops are searchable too.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($results as $r): ?>
        <article class="card bus-card">
            <div>
                <strong><?= e($r['organization_name']) ?></strong>
                <div class="muted"><?= e($r['bus_name']) ?> · <span class="tag"><?= e($r['bus_type']) ?></span></div>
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
                    <?php if (mb_strtolower($r['board_place']) !== mb_strtolower($r['source'])): ?>(bus starts <?= e($r['source']) ?> at <?= e(fmt_time($r['departure_time'])) ?>)<?php endif; ?>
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
        <p class="muted" style="font-size:.85rem">Fares are set by each operator for the full route. Seat availability is checked again when you submit a request.</p>
    <?php endif; ?>
<?php else: ?>
    <div class="card empty"><div class="icon">🗺️</div><p>Enter where you are travelling from and to.</p></div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
