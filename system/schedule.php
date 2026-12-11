<?php
require_once __DIR__ . '/includes/bootstrap.php';

expire_holds();

$id   = input_int('id');
$from = mb_substr(input('from'), 0, 80);
$to   = mb_substr(input('to'), 0, 80);

$s = db_one(
    "SELECT s.*, b.operator_id, b.bus_name, b.bus_type, b.amenities, b.description AS bus_description, b.bus_photos, b.registration_number, b.capacity,
            r.source, r.destination, r.estimated_duration_min,
            o.organization_name, o.cancellation_policy, o.contact_phone AS operator_phone
     FROM schedules s
     JOIN buses b     ON b.id = s.bus_id
     JOIN routes r    ON r.id = s.route_id
     JOIN operators o ON o.id = b.operator_id
     WHERE s.id = ? AND s.status = 'scheduled' AND b.active = 1 AND r.active = 1 AND o.verification_status = 'approved'",
    [$id]
);
if (!$s) {
    http_response_code(404);
    render_error('Schedule not found', 'This bus schedule is no longer available.');
}

$stops  = route_stops_for((int) $s['route_id']);
$points = route_points($s, $stops);
$departed = has_departed($s['travel_date'], $s['departure_time']);

$seats = db_all(
    'SELECT st.id, st.seat_number, st.seat_row, st.seat_col,
            (SELECT COUNT(*) FROM booking_seats bs WHERE bs.seat_id = st.id AND bs.schedule_id = ? AND bs.is_active = 1) AS taken
     FROM seats st WHERE st.bus_id = ? AND st.active = 1 ORDER BY st.seat_row, st.seat_col',
    [$s['id'], $s['bus_id']]
);
$free = count(array_filter($seats, fn($x) => !(int) $x['taken']));

$user = current_user();
$idxFrom = place_index($points, $from);
$idxTo   = place_index($points, $to);
$defaultBoarding = ($idxFrom >= 0 && $idxFrom < count($points) - 1) ? $points[$idxFrom] : $s['source'];
$defaultDropping = ($idxTo > 0) ? $points[$idxTo] : $s['destination'];
$pointMinutes    = route_point_minutes($s, $stops);
$initialFare     = segment_fare((float) $s['fare'], $s, $stops, $defaultBoarding, $defaultDropping);
$depTs = strtotime($s['travel_date'] . ' ' . $s['departure_time']);
$promos = active_promo_codes((int) $s['operator_id']);

$pageTitle = $s['source'] . ' → ' . $s['destination'];
$passengerShell = true;
$busPhotos = !empty($s['bus_photos']) ? (json_decode((string) $s['bus_photos'], true) ?: []) : [];
$amenitiesList = array_values(array_filter(array_map('trim', explode(',', (string) ($s['amenities'] ?? '')))));
require __DIR__ . '/includes/header.php';
?>
<style>
.sc-wrap { max-width: 1180px; margin: 0 auto; }
.sc-hero {
    background: radial-gradient(circle at 12% 18%, rgba(181,217,140,.28), transparent 46%),
                radial-gradient(circle at 88% 15%, rgba(198,228,241,.36), transparent 44%),
                linear-gradient(180deg, #f5f9f4 0%, #ffffff 100%);
    border: 1px solid #dfece3;
    border-radius: 20px;
    padding: 22px 26px;
    margin-bottom: 22px;
    box-shadow: 0 8px 26px rgba(15,23,42,.04);
}
.sc-hero-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.sc-route-title {
    font-family: 'Source Serif 4', Georgia, serif;
    font-size: clamp(1.55rem, 2.6vw, 2.15rem);
    font-weight: 700;
    color: #0f172a;
    margin: 0;
    line-height: 1.15;
    letter-spacing: -0.02em;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.sc-route-arrow {
    color: var(--brand);
    font-size: 1.15rem;
}
.sc-price-pill {
    background: linear-gradient(135deg, #1b7a57, #0f523a);
    color: #fff;
    padding: 12px 20px;
    border-radius: 16px;
    text-align: right;
    box-shadow: 0 10px 22px rgba(15, 92, 66, .18);
    min-width: 148px;
}
.sc-price-pill .sc-price-val {
    font-size: 1.45rem;
    font-weight: 800;
    line-height: 1.1;
    display: block;
}
.sc-price-pill .sc-price-sub {
    font-size: .74rem;
    opacity: .88;
    font-weight: 600;
    letter-spacing: .04em;
    text-transform: uppercase;
}
.sc-meta-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-top: 18px;
}
.sc-meta-chip {
    background: rgba(255,255,255,.92);
    border: 1px solid #dfece3;
    border-radius: 12px;
    padding: 10px 13px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.sc-meta-ic {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: #eaf5ee;
    color: #0f5c42;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .9rem;
    flex-shrink: 0;
}
.sc-meta-chip small {
    display: block;
    font-size: .7rem;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: .04em;
    font-weight: 600;
}
.sc-meta-chip strong {
    font-size: .88rem;
    color: #0f172a;
}
.sc-media-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px dashed #d7e6dc;
}
.sc-photos {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
.sc-photos a {
    display: block;
    border-radius: 12px;
    overflow: hidden;
    border: 2px solid #fff;
    box-shadow: 0 4px 12px rgba(15,23,42,.08);
    transition: transform .18s ease;
}
.sc-photos a:hover { transform: translateY(-2px); }
.sc-photos img {
    width: 112px;
    height: 76px;
    object-fit: cover;
    display: block;
}
.sc-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.75fr) minmax(300px, 1fr);
    gap: 22px;
    align-items: start;
}
.sc-card {
    background: #fff;
    border: 1px solid #e2ece6;
    border-radius: 18px;
    padding: 22px 24px;
    box-shadow: 0 8px 24px rgba(15,23,42,.04);
    margin-bottom: 18px;
}
.sc-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 1px solid #edf3ef;
}
.sc-card-head h2, .sc-card-head h3 {
    margin: 0;
    font-size: 1.15rem;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 8px;
}
.sc-seat-split {
    display: grid;
    grid-template-columns: minmax(230px, .95fr) minmax(0, 1.15fr);
    gap: 24px;
    align-items: start;
}
.sc-cabin-stage {
    background: #f8fbf9;
    border: 1px solid #e1ece5;
    border-radius: 16px;
    padding: 18px 16px;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.sc-cabin-stage .seat-legend {
    margin-bottom: 14px;
    justify-content: center;
    gap: 10px;
    font-size: .74rem;
    flex-wrap: nowrap;
    white-space: nowrap;
}
.sc-cabin-stage .bus-shell {
    background: #fff;
    border: 1.5px solid #d5e5dc;
    border-radius: 18px;
    box-shadow: 0 6px 18px rgba(15,23,42,.05);
    width: 100%;
}
.sc-summary {
    background: linear-gradient(180deg, #f8fcf9 0%, #ffffff 100%);
    border: 1px solid #dbeae1;
    border-radius: 16px;
    padding: 16px 18px;
    display: flex;
    flex-direction: column;
    gap: 9px;
}
.sc-sum-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: .9rem;
    color: #334155;
}
.sc-sum-total {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 4px;
    padding-top: 10px;
    border-top: 1px dashed #cde0d5;
    font-size: 1.04rem;
    color: #0f172a;
}
.sc-guest-cta {
    background: #f4faf6;
    border: 1px solid #cfe6d8;
    border-radius: 16px;
    padding: 18px;
    text-align: center;
}
.sc-guest-cta p {
    margin: 0 0 12px;
    font-size: .9rem;
    color: #1e3a2f;
    line-height: 1.45;
}
.sc-guest-btns {
    display: flex;
    gap: 10px;
    justify-content: center;
    flex-wrap: wrap;
}
.sc-aside-sticky {
    position: sticky;
    top: 86px;
}
.promo-box {
    background: #f6fbf8;
    border: 1px dashed #b9d9c8;
    border-radius: 14px;
    padding: 12px 14px;
}
.promo-row { display: flex; gap: 8px; align-items: center; }
.promo-row input {
    flex: 1;
    text-transform: uppercase;
    font-family: ui-monospace, monospace;
    font-weight: 700;
    letter-spacing: .04em;
    border-radius: 10px;
}
.timeline li { transition: opacity .2s ease; }
.timeline li.tl-outside { opacity: .42; }
.timeline li.tl-board::before { background: var(--brand) !important; border-color: var(--brand) !important; box-shadow: 0 0 0 4px rgba(15, 92, 66, .18); }
.timeline li.tl-drop::before  { background: #d97706 !important; border-color: #d97706 !important; box-shadow: 0 0 0 4px rgba(217, 119, 6, .2); }
.timeline li.tl-active::before { border-color: var(--brand); }
.tl-pill {
    display: inline-block;
    font-size: .68rem;
    font-weight: 700;
    padding: 1px 7px;
    border-radius: 999px;
    margin-left: 6px;
    vertical-align: middle;
}
.tl-pill-board { background: #e6f7ee; color: #0f5c42; }
.tl-pill-drop  { background: #fef3c7; color: #b45309; }
@media (max-width: 960px) {
    .sc-layout { grid-template-columns: 1fr; }
    .sc-aside-sticky { position: static; }
    .sc-meta-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 680px) {
    .sc-seat-split { grid-template-columns: 1fr; }
    .sc-hero { padding: 18px; }
    .sc-card { padding: 18px; }
}
</style>

<div class="sc-wrap">
    <!-- Top Trip Hero -->
    <section class="sc-hero">
        <div class="sc-hero-top no-print">
            <a class="btn btn-sm" href="<?= e(url('search.php?from=' . urlencode($from ?: $s['source']) . '&to=' . urlencode($to ?: $s['destination']) . '&date=' . $s['travel_date'])) ?>" style="text-decoration:none;border-radius:999px;background:#fff">
                <i class="fa-solid fa-arrow-left"></i> Back to Results
            </a>
            <a class="tag" href="<?= e(url('yatayat.php?id=' . (int) $s['operator_id'])) ?>" style="text-decoration:none;background:#dcfce7;color:#166534;border:1px solid #bbf7d0;font-weight:700">
                <i class="fa-solid fa-circle-check"></i> <?= e($s['organization_name']) ?>
            </a>
        </div>

        <div class="row between" style="gap:16px;align-items:center;flex-wrap:wrap">
            <div>
                <h1 class="sc-route-title">
                    <span><?= e($s['source']) ?></span>
                    <i class="fa-solid fa-arrow-right-long sc-route-arrow" aria-hidden="true"></i>
                    <span><?= e($s['destination']) ?></span>
                </h1>
                <div class="muted" style="margin-top:6px;font-size:.92rem;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <span><i class="fa-solid fa-bus" style="color:var(--brand)"></i> <strong><?= e($s['bus_name']) ?></strong></span>
                    <span>·</span>
                    <span><?= e($s['registration_number']) ?></span>
                    <span>·</span>
                    <span><?= (int) $s['capacity'] ?> seats total</span>
                </div>
            </div>
            <div class="sc-price-pill">
                <span class="sc-price-val" data-seat-fare><?= e(npr($initialFare)) ?></span>
                <span class="sc-price-sub">Per Seat Fare</span>
            </div>
        </div>

        <div class="sc-meta-grid">
            <div class="sc-meta-chip">
                <span class="sc-meta-ic"><i class="fa-regular fa-calendar"></i></span>
                <div><small>Travel Date</small><strong><?= e(fmt_date($s['travel_date'])) ?></strong></div>
            </div>
            <div class="sc-meta-chip">
                <span class="sc-meta-ic" style="background:#e0f2fe;color:#0369a1"><i class="fa-regular fa-clock"></i></span>
                <div><small>Departure</small><strong><?= e(fmt_time($s['departure_time'])) ?></strong></div>
            </div>
            <div class="sc-meta-chip">
                <span class="sc-meta-ic" style="background:#fef3c7;color:#b45309"><i class="fa-solid fa-hourglass-half"></i></span>
                <div><small>Est. Duration</small><strong>~<?= e(fmt_duration((int) $s['estimated_duration_min'])) ?></strong></div>
            </div>
            <div class="sc-meta-chip">
                <span class="sc-meta-ic" style="background:#f3e8ff;color:#7e22ce"><i class="fa-solid fa-van-shuttle"></i></span>
                <div><small>Vehicle Type</small><strong><?= e($s['bus_type'] ?: 'Standard') ?></strong></div>
            </div>
        </div>

        <?php if ($busPhotos || $amenitiesList || !empty($s['bus_description'])): ?>
        <div class="sc-media-bar">
            <div style="flex:1;min-width:220px">
                <?php if ($amenitiesList): ?>
                    <div class="row" style="gap:6px;flex-wrap:wrap">
                        <?php foreach ($amenitiesList as $am): ?>
                            <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:.78rem"><i class="fa-solid fa-check" style="font-size:.68rem"></i> <?= e($am) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($s['bus_description'])): ?>
                    <p style="margin:<?= $amenitiesList ? '8px' : '0' ?> 0 0;font-size:.88rem;color:#475569;line-height:1.5"><?= e($s['bus_description']) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($busPhotos): ?>
                <div class="sc-photos">
                    <?php foreach ($busPhotos as $bp): ?>
                        <a href="<?= e(url($bp)) ?>" target="_blank" rel="noopener" title="View full vehicle photo">
                            <img src="<?= e(url($bp)) ?>" alt="<?= e($s['bus_name']) ?>">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </section>

    <div class="sc-layout">
        <div>
            <section class="sc-card">
                <div class="sc-card-head">
                    <h2><i class="fa-solid fa-couch" style="color:var(--brand)"></i> Select Your Seats</h2>
                    <span class="badge <?= $free > 0 && !$departed ? 'badge-approved' : 'badge-pending' ?>">
                        <?= $free ?> of <?= count($seats) ?> seats available
                    </span>
                </div>

                <?php if ($departed): ?>
                    <div class="alert alert-warn">This vehicle has already departed. Booking is closed.</div>
                <?php elseif ($free === 0): ?>
                    <div class="alert alert-warn">All seats are taken or on hold for this departure.</div>
                <?php endif; ?>

                <?php
                $maxSeats = max(1, (int) setting('max_seats_per_booking', (string) MAX_SEATS_PER_BOOKING));
                $holdMins = max(5, (int) setting('seat_hold_minutes', (string) SEAT_HOLD_MINUTES));
                ?>
                <form method="post" action="<?= e(url('book.php')) ?>" data-seat-form
                      data-fare="<?= e($initialFare) ?>"
                      data-full-fare="<?= e($s['fare']) ?>"
                      data-total-mins="<?= max(1, (int) $s['estimated_duration_min']) ?>"
                      data-stop-mins="<?= e(json_encode($pointMinutes)) ?>"
                      data-points="<?= e(json_encode($points)) ?>"
                      data-promos="<?= e(json_encode($promos)) ?>"
                      data-used-promos="<?= e(json_encode(passenger_used_promo_codes())) ?>"
                      data-max="<?= $maxSeats ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="schedule_id" value="<?= (int) $s['id'] ?>">
                    <input type="hidden" name="promo_code" id="promo_code_hidden" value="">
                    <div class="sc-seat-split">
                        <?php $seatMeta = vehicle_seat_layout_meta((string) ($s['bus_type'] ?? 'Standard')); ?>
                        <div class="sc-cabin-stage">
                            <div class="seat-legend"><span class="l-avail">Available</span><span class="l-sel">Selected</span><span class="l-taken">Unavailable</span></div>
                            <div class="bus-shell" role="group" aria-label="Seat layout" style="max-width:<?= e($seatMeta['max_width']) ?>">
                                <div class="bus-front">
                                    <span><i class="fa-solid fa-door-open" style="color:var(--brand);margin-right:4px"></i><?= $seatMeta['mode'] === 'jeep' ? 'Front Cabin' : 'Door' ?></span>
                                    <span><i class="fa-solid fa-steering-wheel" style="margin-right:4px"></i>Driver</span>
                                </div>
                                <div class="seat-grid" style="grid-template-columns:<?= e($seatMeta['grid_css']) ?>">
                                    <?php foreach ($seats as $st):
                                        $col = (int) $st['seat_col'];
                                        $gridCol = seat_grid_col($col, $seatMeta);
                                        $taken = (int) $st['taken'] > 0; ?>
                                        <label class="seat" style="grid-column:<?= $gridCol ?>;grid-row:<?= (int) $st['seat_row'] ?>" title="Seat <?= e($st['seat_number']) ?><?= $taken ? ' (unavailable)' : '' ?>">
                                            <input type="checkbox" name="seat_ids[]" value="<?= (int) $st['id'] ?>" data-label="<?= e($st['seat_number']) ?>" <?= ($taken || $departed) ? 'disabled' : '' ?> aria-label="Seat <?= e($st['seat_number']) ?><?= $taken ? ' unavailable' : '' ?>">
                                            <span><?= e($st['seat_number']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="stack" style="gap:14px">
                            <div class="sc-summary">
                                <div class="sc-sum-row">
                                    <span>Selected Seats</span>
                                    <strong data-selected-seats style="color:#0f172a">None selected</strong>
                                </div>
                                <div class="sc-sum-row">
                                    <span>Fare per Seat</span>
                                    <strong data-per-seat><?= e(npr($initialFare)) ?></strong>
                                </div>
                                <div class="sc-sum-row" data-subtotal-row style="display:none">
                                    <span>Subtotal</span>
                                    <strong data-subtotal>Rs. 0</strong>
                                </div>
                                <div class="sc-sum-row" data-discount-row style="display:none;color:#15803d">
                                    <span>Promo (<span data-discount-tag></span>)</span>
                                    <strong data-discount>- Rs. 0</strong>
                                </div>
                                <div class="sc-sum-total">
                                    <strong>Total Payable</strong>
                                    <span data-total style="font-weight:800;font-size:1.18rem;color:var(--brand-dark)">Rs. 0</span>
                                </div>
                                <div class="hint" data-segment-hint style="margin:2px 0 0"><?= $free ?> of <?= count($seats) ?> seats available · max <?= $maxSeats ?> per request</div>
                            </div>

                            <?php if (!$user): ?>
                                <?php $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? ''; ?>
                                <div class="sc-guest-cta">
                                    <i class="fa-solid fa-ticket" style="font-size:1.45rem;color:var(--brand);margin-bottom:8px;display:block"></i>
                                    <p>Sign in with your passenger account to reserve seats and receive an instant QR digital ticket.</p>
                                    <div class="sc-guest-btns">
                                        <a class="btn btn-sm btn-solid-pill" href="<?= e(url('login.php')) ?>" style="text-decoration:none;padding:8px 20px">Log In</a>
                                        <a class="btn btn-sm btn-outline-pill" href="<?= e(url('register.php')) ?>" style="text-decoration:none;padding:8px 18px">Create Account</a>
                                    </div>
                                </div>
                            <?php elseif ($user['role'] !== 'passenger'): ?>
                                <div class="alert alert-info" style="margin:0">Only passenger accounts can submit booking requests.</div>
                            <?php else: ?>
                                <div class="grid grid-2" style="gap:12px;align-items:end">
                                    <div class="field" style="margin:0">
                                        <label for="contact_name" style="white-space:nowrap">Passenger name</label>
                                        <input type="text" id="contact_name" name="contact_name" required maxlength="120" value="<?= e($user['full_name']) ?>">
                                    </div>
                                    <div class="field" style="margin:0">
                                        <label for="contact_phone" style="white-space:nowrap">Contact phone</label>
                                        <input type="tel" id="contact_phone" name="contact_phone" required inputmode="numeric" value="<?= e($user['phone']) ?>">
                                    </div>
                                </div>
                                <div class="grid grid-2" style="gap:12px">
                                    <div class="field" style="margin:0">
                                        <label for="boarding_point">Boarding point</label>
                                        <select id="boarding_point" name="boarding_point">
                                            <?php foreach (array_slice($points, 0, -1) as $p): ?>
                                                <option <?= $p === $defaultBoarding ? 'selected' : '' ?>><?= e($p) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="field" style="margin:0">
                                        <label for="dropping_point">Dropping point</label>
                                        <select id="dropping_point" name="dropping_point">
                                            <?php foreach (array_slice($points, 1) as $p): ?>
                                                <option <?= $p === $defaultDropping ? 'selected' : '' ?>><?= e($p) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="promo-box">
                                    <label for="promo_code_input" style="display:block;font-size:.78rem;font-weight:700;color:#154a36;margin-bottom:6px">
                                        <i class="fa-solid fa-tags"></i> Have a Promo Code?
                                    </label>
                                    <div class="promo-row">
                                        <input type="text" id="promo_code_input" placeholder="Enter promo code" maxlength="40" autocomplete="off">
                                        <button type="button" id="promo_apply_btn" class="btn btn-sm btn-primary" style="border-radius:10px;padding:8px 14px">Apply</button>
                                        <button type="button" id="promo_remove_btn" class="btn btn-sm" style="display:none;border-radius:10px;padding:8px 10px;color:#b91c1c" title="Remove promo">&times;</button>
                                    </div>
                                    <div id="promo_msg" style="display:none;font-size:.79rem;font-weight:600;margin-top:6px"></div>
                                </div>

                                <button class="btn btn-primary btn-block" type="submit" data-submit style="padding:12px 18px;border-radius:12px;font-size:.96rem" <?= ($departed || !$free) ? 'disabled' : '' ?>>
                                    <?= $departed ? 'Booking Closed (Vehicle Departed)' : 'Continue to Payment →' ?>
                                </button>
                                <p class="hint" style="margin:0;text-align:center"><i class="fa-regular fa-clock"></i> Seats are held for <?= $holdMins ?> minutes while you complete payment or await operator approval.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </section>
        </div>

        <aside class="sc-aside-sticky">
            <section class="sc-card">
                <div class="sc-card-head">
                    <h2><i class="fa-solid fa-route" style="color:var(--brand)"></i> Route &amp; Stops</h2>
                    <span class="tag" style="font-size:.74rem"><?= count($points) ?> stops</span>
                </div>
                <ul class="timeline" data-route-timeline style="margin-bottom:14px">
                    <li data-stop-name="<?= e($s['source']) ?>">
                        <strong><?= e($s['source']) ?></strong><span class="tl-badge-slot"></span><br>
                        <small><?= e(fmt_time($s['departure_time'])) ?> · departure</small>
                    </li>
                    <?php foreach ($stops as $st): ?>
                        <li data-stop-name="<?= e($st['stop_name']) ?>">
                            <strong><?= e($st['stop_name']) ?></strong><span class="tl-badge-slot"></span><br>
                            <small>~<?= e(date('g:i A', $depTs + (int) $st['minutes_from_start'] * 60)) ?></small>
                        </li>
                    <?php endforeach; ?>
                    <li class="end" data-stop-name="<?= e($s['destination']) ?>">
                        <strong><?= e($s['destination']) ?></strong><span class="tl-badge-slot"></span><br>
                        <small>~<?= e(fmt_time($s['arrival_time'])) ?> · estimated arrival</small>
                    </li>
                </ul>
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:9px 12px;font-size:.78rem;color:#64748b;line-height:1.45">
                    <i class="fa-solid fa-circle-info" style="color:var(--brand);margin-right:4px"></i>
                    Times after departure are estimates and may vary with road and weather conditions.
                </div>
            </section>

            <section class="sc-card" style="margin-bottom:0">
                <div class="sc-card-head" style="margin-bottom:12px;padding-bottom:10px">
                    <h3><i class="fa-solid fa-shield-halved" style="color:var(--brand)"></i> Cancellation Policy</h3>
                </div>
                <p class="muted" style="margin:0;font-size:.88rem;line-height:1.55">
                    <?= e($s['cancellation_policy'] ?: 'The operator has not published a cancellation policy yet. Contact the operator before travelling.') ?>
                </p>
            </section>
        </aside>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
