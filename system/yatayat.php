<?php
/**
 * Public Yatayat Operator Profile & Details page (editorial Gantabya UI).
 * Shows operator hero, fleet gallery with bus & driver photos, visual route strips,
 * filterable upcoming departures grid, cancellation policy, and verified reviews.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$opId = input_int('id');
$op = db_one(
    "SELECT o.id, o.organization_name, o.registration_number, o.address, o.cancellation_policy, o.created_at,
            u.avatar
     FROM operators o
     JOIN users u ON u.id = o.user_id
     WHERE o.id = ? AND o.verification_status = 'approved'",
    [$opId]
);

if (!$op) {
    http_response_code(404);
    render_error('Yatayat not found', 'We could not find that verified Yatayat operator.');
}

$buses = db_all("SELECT * FROM buses WHERE operator_id = ? AND active = 1 ORDER BY id DESC", [$opId]);
$rentalVehicles = [];
try {
    $rentalVehicles = db_all("SELECT * FROM rental_vehicles WHERE operator_id = ? AND active = 1 ORDER BY id DESC", [$opId]);
} catch (Throwable $ignored) {}
$totalActiveVehicles = count($buses) + count($rentalVehicles);

$routes = db_all("SELECT r.* FROM routes r WHERE r.operator_id = ? AND r.active = 1 ORDER BY r.source, r.destination", [$opId]);
$stopsByRoute = [];
if ($routes) {
    $rIds = array_map('intval', array_column($routes, 'id'));
    $inR  = implode(',', array_fill(0, count($rIds), '?'));
    foreach (db_all("SELECT route_id, stop_name FROM route_stops WHERE route_id IN ($inR) ORDER BY stop_order", $rIds) as $st) {
        $stopsByRoute[(int) $st['route_id']][] = $st['stop_name'];
    }
}

$schedules = db_all(
    "SELECT s.id, s.travel_date, s.departure_time, s.fare, r.source, r.destination, b.bus_name, b.bus_type, b.capacity,
            (SELECT COUNT(*) FROM booking_seats bs WHERE bs.schedule_id = s.id AND bs.is_active = 1) AS booked_seats
     FROM schedules s
     JOIN routes r ON r.id = s.route_id
     JOIN buses b  ON b.id = s.bus_id
     WHERE b.operator_id = ? AND s.status = 'scheduled' AND TIMESTAMP(s.travel_date, s.departure_time) > NOW() AND b.active = 1 AND r.active = 1
     ORDER BY s.travel_date ASC, s.departure_time ASC
     LIMIT 18",
    [$opId]
);

$reviews = [];
$avgRating = null;
$reviewCount = 0;
try {
    $stats = db_one(
        "SELECT ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS total
         FROM reviews WHERE operator_id = ? AND moderation_status = 'published'",
        [$opId]
    );
    $avgRating   = $stats && $stats['avg_rating'] !== null ? number_format((float) $stats['avg_rating'], 1) : null;
    $reviewCount = (int) ($stats['total'] ?? 0);

    $reviews = db_all(
        "SELECT rv.rating, rv.comment, rv.created_at, u.full_name AS passenger_name, u.avatar AS passenger_avatar,
                r.source, r.destination, s.travel_date
         FROM reviews rv
         JOIN users u          ON u.id = rv.passenger_id
         LEFT JOIN bookings bk ON bk.id = rv.booking_id
         LEFT JOIN schedules s ON s.id = bk.schedule_id
         LEFT JOIN routes r    ON r.id = s.route_id
         WHERE rv.operator_id = ? AND rv.moderation_status = 'published'
         ORDER BY rv.created_at DESC
         LIMIT 20",
        [$opId]
    );
} catch (Throwable $ignored) {}

$opInit = mb_strtoupper(mb_substr((string) $op['organization_name'], 0, 2));
$uniqueDates = array_values(array_unique(array_column($schedules, 'travel_date')));
$pageTitle = $op['organization_name'] . ' — Yatayat Profile';
require __DIR__ . '/includes/header.php';
?>
<style>
html { scroll-behavior: smooth; }
#departures, #reviews { scroll-margin-top: 92px; }
.yt-hero {
    background: radial-gradient(circle at 12% 20%, rgba(181,217,140,.28), transparent 46%),
                radial-gradient(circle at 88% 15%, rgba(198,228,241,.36), transparent 44%),
                linear-gradient(180deg, #f5f9f4 0%, #ffffff 100%);
    border: 1px solid #dfece3;
    border-radius: 20px;
    padding: 26px 28px 30px;
    margin-bottom: 26px;
}
.yt-hero > .container { padding: 0; max-width: none; }
.yt-title {
    font-family: 'Source Serif 4', Georgia, serif;
    font-size: clamp(1.75rem, 3vw, 2.45rem);
    font-weight: 700;
    color: #0f172a;
    margin: 0;
    line-height: 1.15;
    letter-spacing: -0.02em;
}
.yt-stat-row {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-top: 22px;
}
.yt-stat {
    background: rgba(255,255,255,.92);
    border: 1px solid #dfece3;
    border-radius: 14px;
    padding: 14px 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 4px 14px rgba(15,23,42,.03);
}
.yt-stat-ic {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    background: #eaf6ee;
    color: var(--brand-dark);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}
.yt-sec-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.yt-sec-head h2 {
    font-family: 'Source Serif 4', Georgia, serif;
    font-size: 1.45rem;
    margin: 0;
    color: #0f172a;
}
.yt-route-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 10px;
}
.yt-route-line {
    flex: 1;
    min-width: 70px;
    border-top: 2px dashed #b7d8c5;
    position: relative;
    text-align: center;
}
.yt-route-dur {
    position: relative;
    top: -11px;
    background: #f0fdf4;
    color: #166534;
    border: 1px solid #bbf7d0;
    border-radius: 999px;
    padding: 2px 10px;
    font-size: .74rem;
    font-weight: 700;
}
.yt-dep-card {
    background: #fff;
    border: 1px solid #e4ece7;
    border-radius: 16px;
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    box-shadow: 0 4px 16px rgba(15,23,42,.04);
    transition: transform .15s, box-shadow .15s, border-color .15s;
}
.yt-dep-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 26px rgba(15,23,42,.08);
    border-color: #b7d8c5;
}
@media (max-width: 820px) {
    .yt-stat-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>

<!-- Editorial Sage Hero Band -->
<section class="yt-hero">
    <div class="container">
        <div class="row between" style="margin-bottom:18px;gap:10px;flex-wrap:wrap">
            <a class="btn btn-sm" href="<?= e(url('index.php#operators')) ?>" style="text-decoration:none;border-radius:999px;background:#fff"><i class="fa-solid fa-arrow-left"></i> Back to Home</a>
            <span class="tag" style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0"><i class="fa-solid fa-circle-check"></i> Verified Gantabya Partner</span>
        </div>

        <div class="row between" style="gap:18px;flex-wrap:wrap;align-items:center">
            <div class="row" style="gap:18px;align-items:center">
                <?php if (!empty($op['avatar'])): ?>
                    <img src="<?= e(url($op['avatar'])) ?>" alt="<?= e($op['organization_name']) ?>" style="width:76px;height:76px;border-radius:20px;object-fit:cover;border:2px solid #bbf7d0;background:#fff;box-shadow:0 8px 20px rgba(46,125,91,.14)">
                <?php else: ?>
                    <span style="width:76px;height:76px;border-radius:20px;background:linear-gradient(135deg,#2e7d5b,#15803d);color:#fff;font-weight:800;font-size:1.6rem;display:inline-flex;align-items:center;justify-content:center;box-shadow:0 8px 20px rgba(46,125,91,.2)"><?= e($opInit) ?></span>
                <?php endif; ?>
                <div>
                    <h1 class="yt-title"><?= e($op['organization_name']) ?></h1>
                    <div class="muted" style="margin-top:6px;font-size:.93rem">
                        <i class="fa-solid fa-location-dot" style="color:var(--brand)"></i> <?= e($op['address']) ?>
                        <?php if (!empty($op['registration_number'])): ?>
                            <span style="margin:0 6px">·</span><i class="fa-regular fa-id-card"></i> Reg: <?= e($op['registration_number']) ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="row" style="gap:10px">
                <a class="btn btn-solid-pill" href="#departures" style="text-decoration:none;padding:11px 22px"><i class="fa-regular fa-calendar-check"></i> Book a Seat</a>
                <a class="btn btn-outline-pill" href="#reviews" style="text-decoration:none;padding:10px 20px"><i class="fa-regular fa-star"></i> Reviews</a>
            </div>
        </div>

        <div class="yt-stat-row">
            <a class="yt-stat" href="#reviews" style="text-decoration:none;color:inherit">
                <span class="yt-stat-ic" style="background:#fef3c7;color:#d97706"><i class="fa-solid fa-star"></i></span>
                <div>
                    <strong style="display:block;font-size:1.05rem;line-height:1.1"><?= $avgRating !== null ? e($avgRating) . ' / 5.0' : 'New' ?></strong>
                    <small class="muted"><?= $reviewCount ?> verified review<?= $reviewCount === 1 ? '' : 's' ?></small>
                </div>
            </a>
            <div class="yt-stat">
                <span class="yt-stat-ic"><i class="fa-solid fa-bus"></i></span>
                <div>
                    <strong style="display:block;font-size:1.05rem;line-height:1.1"><?= $totalActiveVehicles ?> Active Vehicle<?= $totalActiveVehicles === 1 ? '' : 's' ?></strong>
                    <small class="muted">Inspected fleet</small>
                </div>
            </div>
            <div class="yt-stat">
                <span class="yt-stat-ic" style="background:#e0f2fe;color:#0369a1"><i class="fa-solid fa-route"></i></span>
                <div>
                    <strong style="display:block;font-size:1.05rem;line-height:1.1"><?= count($routes) ?> Route<?= count($routes) === 1 ? '' : 's' ?></strong>
                    <small class="muted">Active corridors</small>
                </div>
            </div>
            <div class="yt-stat">
                <span class="yt-stat-ic" style="background:#f3e8ff;color:#7e22ce"><i class="fa-regular fa-clock"></i></span>
                <div>
                    <strong style="display:block;font-size:1.05rem;line-height:1.1"><?= count($schedules) ?> Departure<?= count($schedules) === 1 ? '' : 's' ?></strong>
                    <small class="muted">Upcoming trips</small>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="container" style="padding-top:30px;padding-bottom:46px">
    <!-- 1. Fleet & Bus Gallery (Full Width) -->
    <section style="margin-bottom:34px">
        <div class="yt-sec-head">
            <div>
                <span class="why-eyebrow" style="margin-bottom:6px"><i class="fa-solid fa-bus"></i> Fleet Showcase</span>
                <h2>Buses &amp; Amenities</h2>
            </div>
            <span class="muted" style="font-size:.86rem"><?= $totalActiveVehicles ?> active vehicle<?= $totalActiveVehicles === 1 ? '' : 's' ?></span>
        </div>

        <?php if (!$buses && !$rentalVehicles): ?>
            <div class="card"><p class="muted" style="margin:0">No active vehicles listed right now.</p></div>
        <?php else: ?>
            <?php if ($buses): ?>
            <div class="grid <?= count($buses) === 1 ? '' : 'grid-2' ?>" style="gap:20px">
                <?php foreach ($buses as $bus):
                    $photos = [];
                    if (!empty($bus['bus_photos'])) {
                        $dec = json_decode((string) $bus['bus_photos'], true);
                        if (is_array($dec)) {
                            $photos = array_values(array_filter($dec, 'is_string'));
                        }
                    }
                    $amenities = array_values(array_filter(array_map('trim', explode(',', (string) ($bus['amenities'] ?? '')))));
                ?>
                <article class="card" style="margin:0;padding:0;overflow:hidden;border-radius:18px;border:1px solid #e4ece7">
                    <?php if ($photos): ?>
                        <div style="display:grid;grid-template-columns:<?= count($photos) > 1 ? '1.6fr 1fr' : '1fr' ?>;gap:4px;background:#f1f5f9">
                            <a href="<?= e(url($photos[0])) ?>" target="_blank" rel="noopener" style="display:block">
                                <img src="<?= e(url($photos[0])) ?>" alt="<?= e($bus['bus_name']) ?>" style="width:100%;height:220px;object-fit:cover;display:block">
                            </a>
                            <?php if (count($photos) > 1): ?>
                                <div style="display:grid;grid-template-rows:repeat(<?= min(2, count($photos) - 1) ?>, 1fr);gap:4px">
                                    <?php foreach (array_slice($photos, 1, 2) as $ph): ?>
                                        <a href="<?= e(url($ph)) ?>" target="_blank" rel="noopener" style="display:block">
                                            <img src="<?= e(url($ph)) ?>" alt="<?= e($bus['bus_name']) ?>" style="width:100%;height:<?= count($photos) === 2 ? '220px' : '108px' ?>;object-fit:cover;display:block">
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div style="padding:20px 22px">
                        <div class="row between" style="gap:10px;margin-bottom:8px;flex-wrap:wrap">
                            <div>
                                <h3 style="margin:0;font-size:1.15rem;color:#0f172a"><?= e($bus['bus_name']) ?></h3>
                                <div class="muted" style="font-size:.84rem;margin-top:2px">
                                    <?= e($bus['registration_number']) ?> · <?= e($bus['bus_type']) ?> · <strong><?= (int) $bus['capacity'] ?> seats</strong>
                                </div>
                            </div>
                            <span class="badge badge-approved">Active</span>
                        </div>

                        <?php if (!empty($bus['description'])): ?>
                            <p style="margin:10px 0;font-size:.9rem;color:#334155;line-height:1.55;white-space:pre-line"><?= e($bus['description']) ?></p>
                        <?php endif; ?>

                        <?php if ($amenities): ?>
                            <div class="row" style="gap:6px;flex-wrap:wrap;margin-top:10px">
                                <?php foreach ($amenities as $am): ?>
                                    <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0"><i class="fa-solid fa-check" style="font-size:.72rem"></i> <?= e($am) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($bus['driver_name']) || !empty($bus['driver_photo'])): ?>
                            <div class="row" style="gap:10px;padding-top:12px;border-top:1px solid var(--line);margin-top:14px">
                                <?php if (!empty($bus['driver_photo'])): ?>
                                    <a href="<?= e(url($bus['driver_photo'])) ?>" target="_blank" rel="noopener">
                                        <img src="<?= e(url($bus['driver_photo'])) ?>" alt="<?= e($bus['driver_name'] ?: 'Driver') ?>" style="width:42px;height:42px;border-radius:50%;object-fit:cover;border:1.5px solid #bbf7d0">
                                    </a>
                                <?php else: ?>
                                    <span style="width:42px;height:42px;border-radius:50%;background:#e6f4ec;color:var(--brand-dark);display:inline-flex;align-items:center;justify-content:center"><i class="fa-solid fa-user-tie"></i></span>
                                <?php endif; ?>
                                <div style="font-size:.85rem">
                                    <small class="muted">Assigned Driver</small><br>
                                    <strong><?= e($bus['driver_name'] ?: 'Verified Driver') ?></strong>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($rentalVehicles): ?>
            <div class="grid <?= count($rentalVehicles) === 1 ? '' : 'grid-2' ?>" style="gap:20px;margin-top:<?= $buses ? '20px' : '0' ?>">
                <?php foreach ($rentalVehicles as $rv):
                    $perks = array_values(array_filter(array_map('trim', explode(',', (string) ($rv['perks'] ?? '')))));
                ?>
                <article class="card" style="margin:0;padding:0;overflow:hidden;border-radius:18px;border:1px solid #e4ece7">
                    <?php if (!empty($rv['photo'])): ?>
                        <a href="<?= e(url($rv['photo'])) ?>" target="_blank" rel="noopener" style="display:block;background:#f1f5f9">
                            <img src="<?= e(url($rv['photo'])) ?>" alt="<?= e($rv['vehicle_name']) ?>" style="width:100%;height:220px;object-fit:cover;display:block">
                        </a>
                    <?php endif; ?>
                    <div style="padding:20px 22px">
                        <div class="row between" style="gap:10px;margin-bottom:8px;flex-wrap:wrap">
                            <div>
                                <h3 style="margin:0;font-size:1.15rem;color:#0f172a"><?= e($rv['vehicle_name']) ?></h3>
                                <div class="muted" style="font-size:.84rem;margin-top:2px">
                                    <?= e(ucfirst((string) $rv['category'])) ?> · <strong><?= (int) $rv['seats'] ?> seats</strong> · Rental
                                </div>
                            </div>
                            <span class="badge badge-approved">For Rent · <?= e(npr((int) $rv['rate_per_day'])) ?>/day</span>
                        </div>
                        <?php if (!empty($rv['description'])): ?>
                            <p style="margin:10px 0;font-size:.9rem;color:#334155;line-height:1.55;white-space:pre-line"><?= e($rv['description']) ?></p>
                        <?php endif; ?>
                        <?php if ($perks): ?>
                            <div class="row" style="gap:6px;flex-wrap:wrap;margin-top:10px">
                                <?php foreach ($perks as $pk): ?>
                                    <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0"><i class="fa-solid fa-check" style="font-size:.72rem"></i> <?= e($pk) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line)">
                            <a class="btn btn-sm btn-solid-pill" href="<?= e(url('rentals.php')) ?>" style="text-decoration:none;padding:7px 16px">Book Rental →</a>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- 2. Active Routes & Stops (Full Width Horizontal Route Cards) -->
    <section style="margin-bottom:34px">
        <div class="yt-sec-head">
            <div>
                <span class="why-eyebrow" style="margin-bottom:6px"><i class="fa-solid fa-route"></i> Route Network</span>
                <h2>Active Routes &amp; Stops</h2>
            </div>
        </div>
        <?php if (!$routes): ?>
            <div class="card"><p class="muted" style="margin:0">No active routes listed.</p></div>
        <?php else: ?>
            <div class="grid <?= count($routes) === 1 ? '' : 'grid-2' ?>" style="gap:16px">
                <?php foreach ($routes as $rt):
                    $stList = $stopsByRoute[(int) $rt['id']] ?? [];
                ?>
                    <article class="card" style="margin:0;padding:20px 22px;border-radius:16px;border:1px solid #e4ece7">
                        <div class="yt-route-bar">
                            <strong style="font-size:1.05rem;color:#0f172a"><i class="fa-solid fa-circle-dot" style="color:var(--brand);font-size:.82rem;margin-right:5px"></i><?= e($rt['source']) ?></strong>
                            <div class="yt-route-line">
                                <span class="yt-route-dur"><i class="fa-regular fa-clock"></i> ~<?= e(fmt_duration((int) $rt['estimated_duration_min'])) ?></span>
                            </div>
                            <strong style="font-size:1.05rem;color:#0f172a"><i class="fa-solid fa-location-dot" style="color:var(--brand);font-size:.86rem;margin-right:5px"></i><?= e($rt['destination']) ?></strong>
                        </div>
                        <?php if ($stList): ?>
                            <div class="row" style="gap:6px;flex-wrap:wrap;align-items:center;font-size:.8rem">
                                <span class="muted" style="font-weight:600">Stops:</span>
                                <?php foreach ($stList as $stName): ?>
                                    <span class="tag" style="background:#f8fafc;border:1px solid #e2e8f0"><?= e($stName) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 3. Upcoming Departures (Full Width 3-Column Card Grid with Date Filter Pills) -->
    <section id="departures" style="margin-bottom:34px">
        <div class="yt-sec-head">
            <div>
                <span class="why-eyebrow" style="margin-bottom:6px"><i class="fa-regular fa-calendar-check"></i> Live Schedules</span>
                <h2>Upcoming Departures</h2>
            </div>
            <?php if (count($uniqueDates) > 1): ?>
                <div class="row" style="gap:6px;flex-wrap:wrap" id="depDateFilters">
                    <button type="button" class="btn btn-sm btn-primary" data-dep-date="all" style="border-radius:999px">All Dates</button>
                    <?php foreach (array_slice($uniqueDates, 0, 4) as $dVal): ?>
                        <button type="button" class="btn btn-sm" data-dep-date="<?= e($dVal) ?>" style="border-radius:999px"><?= e(fmt_date($dVal)) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$schedules): ?>
            <div class="card"><p class="muted" style="margin:0">No upcoming scheduled departures right now.</p></div>
        <?php else: ?>
            <div class="grid grid-3" style="gap:16px" id="depGrid">
                <?php foreach ($schedules as $sc):
                    $avail = max(0, (int) $sc['capacity'] - (int) $sc['booked_seats']);
                ?>
                    <article class="yt-dep-card" data-date="<?= e($sc['travel_date']) ?>">
                        <div class="row between" style="align-items:center;gap:8px">
                            <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-weight:700">
                                <i class="fa-regular fa-clock"></i> <?= e(fmt_time($sc['departure_time'])) ?>
                            </span>
                            <small class="muted" style="font-weight:600"><?= e(fmt_date($sc['travel_date'])) ?></small>
                        </div>
                        <div>
                            <strong style="font-size:1rem;color:#0f172a;display:block"><?= e($sc['source']) ?> → <?= e($sc['destination']) ?></strong>
                            <small class="muted"><?= e($sc['bus_name']) ?> · <?= e($sc['bus_type']) ?></small>
                        </div>
                        <div class="row between" style="margin-top:auto;padding-top:10px;border-top:1px solid #f1f5f9;align-items:center">
                            <div>
                                <strong style="font-size:1.12rem;color:var(--brand-dark)"><?= e(npr($sc['fare'])) ?></strong>
                                <div class="muted" style="font-size:.76rem"><?= $avail ?> seat<?= $avail === 1 ? '' : 's' ?> available</div>
                            </div>
                            <a class="btn btn-sm btn-solid-pill" href="<?= e(url('schedule.php?id=' . (int) $sc['id'])) ?>" style="text-decoration:none">Select Seats →</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 4. Verified Reviews & Cancellation Policy (Balanced 2-Column) -->
    <section id="reviews" class="grid grid-side" style="align-items:start;gap:20px">
        <div class="card" style="margin:0;border-radius:18px;padding:22px">
            <div class="yt-sec-head" style="margin-bottom:14px">
                <h2><i class="fa-solid fa-star" style="color:#f59e0b;margin-right:6px"></i> Verified Passenger Reviews (<?= $reviewCount ?>)</h2>
                <?php if ($avgRating !== null): ?>
                    <span class="badge" style="background:#fef3c7;color:#92400e;font-weight:700"><?= e($avgRating) ?> / 5.0 ★</span>
                <?php endif; ?>
            </div>
            <?php if (!$reviews): ?>
                <div class="empty" style="padding:26px 12px">
                    <i class="fa-regular fa-star" style="font-size:1.8rem;color:#f59e0b;margin-bottom:8px;display:block"></i>
                    <p style="margin:0">No passenger reviews yet. Passengers can leave a verified review after boarding a bus from <?= e($op['organization_name']) ?>.</p>
                </div>
            <?php else: ?>
                <div class="stack" style="gap:12px">
                    <?php foreach ($reviews as $rv):
                        $pInit = mb_strtoupper(mb_substr((string) $rv['passenger_name'], 0, 2));
                    ?>
                        <article class="summary-box" style="margin:0;background:#fff;border-radius:14px;padding:14px 16px">
                            <div class="row between" style="gap:8px;margin-bottom:6px">
                                <div class="row" style="gap:10px">
                                    <?php if (!empty($rv['passenger_avatar'])): ?>
                                        <img src="<?= e(url($rv['passenger_avatar'])) ?>" alt="<?= e($rv['passenger_name']) ?>" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:1px solid var(--line)">
                                    <?php else: ?>
                                        <span style="width:36px;height:36px;border-radius:50%;background:#e6f4ec;color:var(--brand-dark);font-weight:700;font-size:.8rem;display:inline-flex;align-items:center;justify-content:center"><?= e($pInit) ?></span>
                                    <?php endif; ?>
                                    <div>
                                        <strong style="display:block;font-size:.92rem"><?= e($rv['passenger_name']) ?></strong>
                                        <small class="muted">
                                            <?php if (!empty($rv['source']) && !empty($rv['destination'])): ?>
                                                <?= e($rv['source']) ?> → <?= e($rv['destination']) ?> · <?= e(fmt_date($rv['travel_date'])) ?>
                                            <?php else: ?>
                                                Verified Passenger · <?= e(fmt_date($rv['created_at'])) ?>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                </div>
                                <span style="color:#f59e0b;font-size:.82rem;white-space:nowrap">
                                    <?php for ($si = 1; $si <= 5; $si++): ?>
                                        <i class="<?= $si <= (int) $rv['rating'] ? 'fa-solid' : 'fa-regular' ?> fa-star"></i>
                                    <?php endfor; ?>
                                </span>
                            </div>
                            <?php if (!empty($rv['comment'])): ?>
                                <p style="margin:4px 0 0;font-size:.9rem;color:#334155;white-space:pre-line"><?= e($rv['comment']) ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <aside class="card" style="margin:0;border-radius:18px;padding:22px;background:#f7fbf8;border:1px solid #dfece3">
            <h3 style="margin:0 0 10px;color:var(--brand-dark)"><i class="fa-solid fa-shield-halved" style="margin-right:6px"></i> Operator Policy &amp; Info</h3>
            <div style="font-size:.88rem;color:#334155;line-height:1.6">
                <?php if (!empty($op['cancellation_policy'])): ?>
                    <p style="margin:0 0 14px;white-space:pre-line"><?= e($op['cancellation_policy']) ?></p>
                <?php else: ?>
                    <p style="margin:0 0 14px">Standard Gantabya booking and cancellation terms apply. Operator contact details are shared automatically on your digital ticket after booking.</p>
                <?php endif; ?>
            </div>
            <div style="padding-top:12px;border-top:1px solid #dfece3;font-size:.82rem;color:#64748b">
                <i class="fa-solid fa-lock" style="color:var(--brand)"></i> Operator phone numbers are kept private on public pages and shared directly on your confirmed ticket.
            </div>
        </aside>
    </section>
</div>

<script>
(function () {
    var btns = document.querySelectorAll('[data-dep-date]');
    var cards = document.querySelectorAll('#depGrid .yt-dep-card');
    if (!btns.length || !cards.length) return;
    btns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var val = btn.getAttribute('data-dep-date');
            btns.forEach(function (b) { b.classList.remove('btn-primary'); });
            btn.classList.add('btn-primary');
            cards.forEach(function (c) {
                c.style.display = (val === 'all' || c.getAttribute('data-date') === val) ? '' : 'none';
            });
        });
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
