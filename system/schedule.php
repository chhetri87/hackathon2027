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
require __DIR__ . '/includes/header.php';
?>
<p class="no-print"><a href="<?= e(url('search.php?from=' . urlencode($from ?: $s['source']) . '&to=' . urlencode($to ?: $s['destination']) . '&date=' . $s['travel_date'])) ?>">← Back to results</a></p>

<div class="grid grid-side">
    <div>
        <section class="card">
            <div class="row between">
                <div>
                    <h1 style="margin-bottom:2px"><?= e($s['source']) ?> → <?= e($s['destination']) ?></h1>
                    <div class="muted"><?= e($s['organization_name']) ?> · <?= e($s['bus_name']) ?> (<?= e($s['registration_number']) ?>)</div>
                </div>
                <div class="price" style="font-size:1.5rem;font-weight:800;color:var(--brand-dark)"><span data-seat-fare><?= e(npr($initialFare)) ?></span> <span class="ne">/ seat</span></div>
            </div>
            <div class="row" style="margin-top:10px">
                <span class="tag">📅 <?= e(fmt_date($s['travel_date'])) ?></span>
                <span class="tag">🕖 Departs <?= e(fmt_time($s['departure_time'])) ?></span>
                <span class="tag">⏱ ~<?= e(fmt_duration((int) $s['estimated_duration_min'])) ?></span>
                <span class="tag">🚌 <?= e($s['bus_type']) ?></span>
            </div>
            <?php if ($s['amenities']): ?><p class="muted" style="margin-bottom:6px">Amenities: <?= e($s['amenities']) ?></p><?php endif; ?>
            <?php if (!empty($s['bus_description'])): ?><p style="margin:6px 0 0;font-size:.92rem;color:#334155"><?= e($s['bus_description']) ?></p><?php endif; ?>
            <?php $busPhotos = !empty($s['bus_photos']) ? (json_decode($s['bus_photos'], true) ?: []) : [];
            if ($busPhotos): ?>
                <div class="row" style="margin-top:12px;gap:10px">
                    <?php foreach ($busPhotos as $bp): ?>
                        <a href="<?= e(url($bp)) ?>" target="_blank" rel="noopener">
                            <img src="<?= e(url($bp)) ?>" alt="<?= e($s['bus_name']) ?>" style="width:116px;height:82px;object-fit:cover;border-radius:10px;border:1px solid var(--line);display:block">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Select seats</h2>
            <?php if ($departed): ?>
                <div class="alert alert-warn">This bus has already departed. Booking is closed.</div>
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
                <div class="grid grid-2">
                    <?php $seatMeta = vehicle_seat_layout_meta((string) ($s['bus_type'] ?? 'Standard')); ?>
                    <div>
                        <div class="seat-legend"><span class="l-avail">Available</span><span class="l-sel">Selected</span><span class="l-taken">Unavailable</span></div>
                        <div class="bus-shell" role="group" aria-label="Seat layout" style="max-width:<?= e($seatMeta['max_width']) ?>">
                            <div class="bus-front"><span><?= $seatMeta['mode'] === 'jeep' ? 'Front Cabin' : 'Door' ?></span><span>🛞 Driver</span></div>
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
                    <div class="stack">
                        <div class="summary-box">
                            <div><strong>Selected:</strong> <span data-selected-seats>None selected</span></div>
                            <div><strong>Per seat:</strong> <span data-per-seat><?= e(npr($initialFare)) ?></span></div>
                            <div data-subtotal-row style="display:none"><strong>Subtotal:</strong> <span data-subtotal>Rs. 0</span></div>
                            <div data-discount-row style="display:none;color:#15803d"><strong>Promo (<span data-discount-tag></span>):</strong> <span data-discount>- Rs. 0</span></div>
                            <div><strong>Total Payable:</strong> <span data-total style="font-weight:800;color:var(--brand-dark)">Rs. 0</span></div>
                            <div class="hint" data-segment-hint><?= $free ?> of <?= count($seats) ?> seats available · max <?= $maxSeats ?> per request</div>
                        </div>

                        <?php if (!$user): ?>
                            <?php $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? ''; ?>
                            <div class="alert alert-info">Please <a href="<?= e(url('login.php')) ?>">log in</a> or <a href="<?= e(url('register.php')) ?>">create a passenger account</a> to request seats.</div>
                        <?php elseif ($user['role'] !== 'passenger'): ?>
                            <div class="alert alert-info">Only passenger accounts can submit booking requests.</div>
                        <?php else: ?>
                            <div class="field">
                                <label for="contact_name">Passenger / contact name</label>
                                <input type="text" id="contact_name" name="contact_name" required maxlength="120" value="<?= e($user['full_name']) ?>">
                            </div>
                            <div class="field">
                                <label for="contact_phone">Contact phone</label>
                                <input type="tel" id="contact_phone" name="contact_phone" required inputmode="numeric" value="<?= e($user['phone']) ?>">
                            </div>
                            <div class="grid grid-2">
                                <div class="field">
                                    <label for="boarding_point">Boarding point</label>
                                    <select id="boarding_point" name="boarding_point">
                                        <?php foreach (array_slice($points, 0, -1) as $p): ?>
                                            <option <?= $p === $defaultBoarding ? 'selected' : '' ?>><?= e($p) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field">
                                    <label for="dropping_point">Dropping point</label>
                                    <select id="dropping_point" name="dropping_point">
                                        <?php foreach (array_slice($points, 1) as $p): ?>
                                            <option <?= $p === $defaultDropping ? 'selected' : '' ?>><?= e($p) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <style>
                            .promo-box { background:#f6fbf8; border:1px dashed #b9d9c8; border-radius:14px; padding:12px 14px; }
                            .promo-row { display:flex; gap:8px; align-items:center; }
                            .promo-row input { flex:1; text-transform:uppercase; font-family:ui-monospace,monospace; font-weight:700; letter-spacing:.04em; border-radius:10px; }
                            </style>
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

                            <button class="btn btn-primary btn-block" type="submit" data-submit <?= ($departed || !$free) ? 'disabled' : '' ?>><?= $departed ? 'Booking Closed (Vehicle Departed)' : 'Continue to Payment →' ?></button>
                            <p class="hint">Your seats are held for <?= $holdMins ?> minutes while you complete payment or await operator approval.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </section>
    </div>

    <aside>
        <style>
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
        </style>
        <section class="card">
            <h2>Route &amp; stops</h2>
            <ul class="timeline" data-route-timeline>
                <li data-stop-name="<?= e($s['source']) ?>">
                    <strong><?= e($s['source']) ?></strong><span class="tl-badge-slot"></span><br>
                    <small><?= e(fmt_time($s['departure_time'])) ?> · start</small>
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
            <p class="hint">Times after departure are estimates and may vary with road and weather conditions.</p>
        </section>
        <section class="card">
            <h3>Cancellation policy</h3>
            <p class="muted" style="margin:0"><?= e($s['cancellation_policy'] ?: 'The operator has not published a cancellation policy yet. Contact the operator before travelling.') ?></p>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
