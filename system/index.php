<?php
require_once __DIR__ . '/includes/bootstrap.php';

$places = known_places();
$popular = db_all("SELECT r.source, r.destination, COUNT(DISTINCT o.id) AS operators, MIN(s.fare) AS min_fare
                   FROM schedules s
                   JOIN routes r ON r.id = s.route_id
                   JOIN buses b ON b.id = s.bus_id
                   JOIN operators o ON o.id = b.operator_id
                   WHERE s.travel_date >= CURDATE() AND s.status = 'scheduled' AND r.active = 1 AND b.active = 1
                     AND o.verification_status = 'approved'
                   GROUP BY r.source, r.destination
                   ORDER BY operators DESC, r.source
                   LIMIT 6");
$today = date('Y-m-d');
$homePromos = active_promo_codes();

// Live active vehicles added by approved operators (with their nearest upcoming schedule/route)
$liveVehicles = [];
try {
    $liveVehicles = db_all(
        "SELECT b.id, b.bus_name, b.registration_number, b.bus_type, b.capacity, b.amenities, b.bus_photos,
                o.id AS operator_id, o.organization_name, u.full_name AS operator_name,
                ns.id AS next_schedule_id, ns.travel_date, ns.departure_time, ns.fare,
                nr.source AS next_source, nr.destination AS next_dest
         FROM buses b
         JOIN operators o ON o.id = b.operator_id
         JOIN users u     ON u.id = o.user_id
         LEFT JOIN schedules ns ON ns.id = (
             SELECT s2.id FROM schedules s2
             WHERE s2.bus_id = b.id AND s2.status = 'scheduled'
               AND CONCAT(s2.travel_date, ' ', s2.departure_time) >= NOW()
             ORDER BY s2.travel_date ASC, s2.departure_time ASC
             LIMIT 1
         )
         LEFT JOIN routes nr ON nr.id = ns.route_id
         WHERE b.active = 1 AND o.verification_status = 'approved'
         ORDER BY (ns.id IS NOT NULL) DESC, b.id DESC
         LIMIT 24"
    );
} catch (Throwable $ignored) {}

// Verified Yatayat operator profiles with live fleet/route counts and passenger ratings
$yatayats = [];
$yatayatReviews = [];
try {
    $yatayats = db_all(
        "SELECT o.id, o.organization_name, o.address, o.contact_phone, u.full_name AS owner_name, u.avatar,
                (SELECT COUNT(*) FROM buses b WHERE b.operator_id = o.id AND b.active = 1) AS bus_count,
                (SELECT COUNT(*) FROM routes r WHERE r.operator_id = o.id AND r.active = 1) AS route_count,
                (SELECT ROUND(AVG(rv.rating), 1) FROM reviews rv WHERE rv.operator_id = o.id AND rv.moderation_status = 'published') AS avg_rating,
                (SELECT COUNT(*) FROM reviews rv WHERE rv.operator_id = o.id AND rv.moderation_status = 'published') AS review_count
         FROM operators o
         JOIN users u ON u.id = o.user_id
         WHERE o.verification_status = 'approved'
         ORDER BY avg_rating DESC, review_count DESC, o.organization_name ASC
         LIMIT 6"
    );
    if ($yatayats) {
        $opIds = array_map('intval', array_column($yatayats, 'id'));
        $inOp  = implode(',', array_fill(0, count($opIds), '?'));
        $revRows = db_all(
            "SELECT rv.operator_id, rv.rating, rv.comment, rv.created_at, u.full_name AS passenger_name
             FROM reviews rv
             JOIN users u ON u.id = rv.passenger_id
             WHERE rv.operator_id IN ($inOp) AND rv.moderation_status = 'published'
             ORDER BY rv.created_at DESC",
            $opIds
        );
        foreach ($revRows as $rr) {
            $oid = (int) $rr['operator_id'];
            if (count($yatayatReviews[$oid] ?? []) < 2) {
                $yatayatReviews[$oid][] = $rr;
            }
        }
    }
} catch (Throwable $ignored) {}

$pageTitle = 'Every Journey, Connected to Every Corner';
$fullWidthPage = true;
require __DIR__ . '/includes/header.php';

require __DIR__ . '/includes/hero/gaungadi_hero.php';
?>

<div class="container" id="about" style="padding-top:34px;scroll-margin-top:78px">
    <section class="feature-strip" aria-label="Platform highlights">
        <div class="feature-strip-item">
            <div class="feature-strip-icon" aria-hidden="true"><i class="fa-solid fa-ticket"></i></div>
            <div><strong>Easy Booking</strong><span>Book in a few clicks</span></div>
        </div>
        <div class="feature-strip-item">
            <div class="feature-strip-icon" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
            <div><strong>Clear Status</strong><span>Instant approval updates</span></div>
        </div>
        <div class="feature-strip-item">
            <div class="feature-strip-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></div>
            <div><strong>Secure &amp; Reliable</strong><span>Your data, our priority</span></div>
        </div>
        <div class="feature-strip-item">
            <div class="feature-strip-icon" aria-hidden="true"><i class="fa-solid fa-headset"></i></div>
            <div><strong>24/7 Support</strong><span>Dedicated help desk</span></div>
        </div>
        <div class="feature-strip-item">
            <div class="feature-strip-icon" aria-hidden="true"><i class="fa-solid fa-qrcode"></i></div>
            <div><strong>Digital Ticket</strong><span>QR code, paperless</span></div>
        </div>
    </section>

    <section class="why-section">
        <div class="why-lead">
            <span class="why-eyebrow"><i class="fa-solid fa-sparkles"></i> Built for Nepal</span>
            <h2>Why Choose <em><?= e(setting('site_name', APP_NAME)) ?></em>?</h2>
            <p>Experience a smarter, safer, and more transparent way to travel across rural hills and city highways in Nepal.</p>
            <ul class="why-bullets">
                <li><i class="fa-solid fa-check"></i> Verified Yatayat operators &amp; clear fares</li>
                <li><i class="fa-solid fa-check"></i> Real seat layouts — no double booking</li>
                <li><i class="fa-solid fa-check"></i> Instant QR digital tickets on approval</li>
            </ul>
        </div>
        <div class="why-cards">
            <article class="why-card">
                <div class="why-ic emerald" aria-hidden="true"><i class="fa-solid fa-bus-simple"></i></div>
                <h3>Smart Travel</h3>
                <p>Find schedules, intermediate stops, and fares in seconds — no more endless phone calls to counters.</p>
                <span class="why-tag"><i class="fa-regular fa-clock"></i> Fast Discovery</span>
            </article>
            <article class="why-card">
                <div class="why-ic sky" aria-hidden="true"><i class="fa-solid fa-map-location-dot"></i></div>
                <h3>Across Nepal</h3>
                <p>Built for both major highways and underserved rural village routes so every destination stays connected.</p>
                <span class="why-tag"><i class="fa-solid fa-mountain"></i> Rural &amp; City</span>
            </article>
            <article class="why-card">
                <div class="why-ic amber" aria-hidden="true"><i class="fa-solid fa-users"></i></div>
                <h3>For Everyone</h3>
                <p>Simple, mobile-first Nepali &amp; English interface designed for everyday passengers and local operators alike.</p>
                <span class="why-tag"><i class="fa-solid fa-hand-holding-heart"></i> Accessible UI</span>
            </article>
        </div>
    </section>

    <section class="how-section" aria-label="How booking works">
        <div class="how-head">
            <span class="why-eyebrow"><i class="fa-solid fa-route"></i> Simple 3-Step Flow</span>
            <h2>How <em><?= e(setting('site_name', APP_NAME)) ?></em> Works</h2>
            <p>Book rural and highway buses transparently in three quick steps.</p>
        </div>
        <div class="how-grid">
            <article class="how-step">
                <span class="how-num">01</span>
                <div class="how-ic"><i class="fa-solid fa-magnifying-glass-location"></i></div>
                <h3>Search Your Route</h3>
                <p>Enter your departure village or city, destination, and travel date to compare operators, stops, and fares.</p>
            </article>
            <article class="how-step">
                <span class="how-num">02</span>
                <div class="how-ic"><i class="fa-solid fa-couch"></i></div>
                <h3>Select Seats &amp; Request</h3>
                <p>Choose available seats from the live 2+2 seat map and submit your request. Seats are held while reviewed.</p>
            </article>
            <article class="how-step">
                <span class="how-num">03</span>
                <div class="how-ic"><i class="fa-solid fa-qrcode"></i></div>
                <h3>Get Your QR Ticket</h3>
                <p>Once the Yatayat operator approves, receive your digital e-ticket with a unique reference and QR code.</p>
            </article>
        </div>
    </section>

    <?php if ($liveVehicles): ?>
    <section class="how-section" id="vehicles" aria-label="Available vehicles" style="padding-top:10px">
        <div class="how-head">
            <span class="why-eyebrow"><i class="fa-solid fa-bus"></i> Live Fleet</span>
            <h2>Available <em>Vehicles</em> Across Nepal</h2>
            <p>Browse verified buses, microbuses, and 4WD jeeps published directly by approved Yatayat operators.</p>
        </div>
        <div class="grid grid-3" id="homeVehiclesGrid" style="gap:18px;align-items:stretch">
            <?php foreach ($liveVehicles as $lvIdx => $lv):
                $photos = !empty($lv['bus_photos']) ? (json_decode((string) $lv['bus_photos'], true) ?: []) : [];
                $thumb  = !empty($photos[0]) ? url($photos[0]) : null;
                $bookHref = !empty($lv['next_schedule_id'])
                    ? url('schedule.php?id=' . (int) $lv['next_schedule_id'])
                    : url('yatayat.php?id=' . (int) $lv['operator_id']);
                $isExtra = $lvIdx >= 3;
            ?>
            <article class="card<?= $isExtra ? ' home-veh-extra' : '' ?>" style="margin:0;padding:16px;border-radius:16px;display:<?= $isExtra ? 'none' : 'flex' ?>;flex-direction:column;gap:10px;border:1px solid #e1ede6;box-shadow:0 8px 22px rgba(15,23,42,.05)">
                <?php if ($thumb): ?>
                    <img src="<?= e($thumb) ?>" alt="<?= e($lv['bus_name']) ?>" style="width:100%;height:148px;object-fit:cover;border-radius:12px;border:1px solid var(--line)">
                <?php else: ?>
                    <div style="width:100%;height:148px;border-radius:12px;background:linear-gradient(135deg,#eef8f3,#dff1e7);color:var(--brand);font-size:2.2rem;display:flex;align-items:center;justify-content:center;border:1px solid #d4e8dc">
                        <i class="fa-solid fa-bus"></i>
                    </div>
                <?php endif; ?>
                <div class="row between" style="gap:8px;align-items:flex-start;flex-wrap:nowrap">
                    <div style="min-width:0">
                        <strong style="font-size:1rem;color:#0f172a;display:block;line-height:1.25"><?= e($lv['bus_name']) ?></strong>
                        <small class="muted" style="font-size:.76rem"><i class="fa-solid fa-user-tie" style="color:var(--brand);margin-right:3px"></i><?= e($lv['operator_name'] ?: $lv['organization_name']) ?> · <?= e($lv['registration_number']) ?></small>
                    </div>
                    <span class="tag" style="background:#eef7f2;color:#0f5c42;font-weight:700;font-size:.72rem;white-space:nowrap;flex-shrink:0"><?= e($lv['bus_type'] ?: 'Standard') ?></span>
                </div>
                <div class="row" style="gap:6px;flex-wrap:wrap;font-size:.75rem">
                    <span class="tag"><i class="fa-solid fa-chair"></i> <?= (int) $lv['capacity'] ?> Seats</span>
                    <?php if (!empty($lv['next_source']) && !empty($lv['next_dest'])): ?>
                        <span class="tag" style="background:#f8fafc"><i class="fa-solid fa-route" style="color:var(--brand)"></i> <?= e($lv['next_source']) ?> → <?= e($lv['next_dest']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="row between" style="margin-top:auto;padding-top:10px;border-top:1px solid var(--line);align-items:center;gap:8px">
                    <div>
                        <?php if (!empty($lv['fare'])): ?>
                            <strong style="font-size:1.02rem;color:#0f5c42"><?= e(npr((float) $lv['fare'])) ?></strong>
                            <small class="muted" style="display:block;font-size:.72rem"><?= e(fmt_date($lv['travel_date'])) ?> · <?= e(fmt_time($lv['departure_time'])) ?></small>
                        <?php else: ?>
                            <small class="muted" style="font-size:.76rem">Active fleet</small>
                        <?php endif; ?>
                    </div>
                    <a class="btn btn-sm btn-solid-pill" href="<?= e($bookHref) ?>" style="text-decoration:none;padding:6px 14px;font-size:.78rem">
                        <?= !empty($lv['next_schedule_id']) ? 'Book Seats →' : 'View Fleet →' ?>
                    </a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php if (count($liveVehicles) > 3): ?>
        <div style="text-align:center;margin-top:20px">
            <button type="button" id="toggleHomeVehiclesBtn" class="btn btn-outline-pill" style="padding:9px 24px;font-weight:700">
                View More Vehicles (<?= count($liveVehicles) - 3 ?>) <i class="fa-solid fa-chevron-down" style="margin-left:5px;font-size:.78rem"></i>
            </button>
        </div>
        <script>
        (function () {
            var btn = document.getElementById('toggleHomeVehiclesBtn');
            if (!btn) return;
            var expanded = false;
            var extraCount = <?= count($liveVehicles) - 3 ?>;
            btn.addEventListener('click', function () {
                expanded = !expanded;
                document.querySelectorAll('#homeVehiclesGrid .home-veh-extra').forEach(function (card) {
                    card.style.display = expanded ? 'flex' : 'none';
                });
                btn.innerHTML = expanded
                    ? 'Show Less <i class="fa-solid fa-chevron-up" style="margin-left:5px;font-size:.78rem"></i>'
                    : 'View More Vehicles (' + extraCount + ') <i class="fa-solid fa-chevron-down" style="margin-left:5px;font-size:.78rem"></i>';
            });
        })();
        </script>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($homePromos): ?>
    <style>
        .home-coupon-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 430px));
            justify-content: center;
            gap: 18px;
        }
        .home-coupon-card {
            position: relative;
            display: flex;
            align-items: stretch;
            background: #fff;
            border: 1px solid #d9e8df;
            border-radius: 14px;
            overflow: visible;
            box-shadow: 0 8px 22px rgba(15, 23, 42, .06);
            transition: transform .18s ease, box-shadow .18s ease;
        }
        .home-coupon-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(15, 92, 66, .12);
        }
        .home-coupon-stub {
            position: relative;
            width: 108px;
            flex-shrink: 0;
            background: linear-gradient(155deg, #1b7a57, #0f523a);
            color: #fff;
            border-radius: 13px 0 0 13px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 14px 10px;
            text-align: center;
            border-right: 2px dashed rgba(255, 255, 255, .45);
        }
        .home-coupon-card[data-cat="discount"] .home-coupon-stub {
            background: linear-gradient(155deg, #0d7a8a, #0e5466);
        }
        .home-coupon-stub::before,
        .home-coupon-stub::after {
            content: "";
            position: absolute;
            right: -9px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: var(--bg, #f7fbf8);
            border: 1px solid #d9e8df;
            z-index: 2;
        }
        .home-coupon-stub::before { top: -9px; }
        .home-coupon-stub::after  { bottom: -9px; }
        .home-coupon-val { font-size: 1.38rem; font-weight: 800; line-height: 1.05; letter-spacing: -.02em; }
        .home-coupon-off { font-size: .68rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; opacity: .9; margin-top: 2px; }
        .home-coupon-cat { margin-top: 8px; font-size: .62rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; background: rgba(255, 255, 255, .18); padding: 2px 7px; border-radius: 999px; }
        .home-coupon-body { flex: 1; min-width: 0; padding: 13px 16px 13px 18px; display: flex; flex-direction: column; justify-content: space-between; gap: 8px; }
        .home-coupon-body h3 { margin: 0 0 2px; font-size: .98rem; color: #0f172a; line-height: 1.25; }
        .home-coupon-body p  { margin: 0; font-size: .8rem; color: #475569; line-height: 1.35; }
        .home-coupon-meta    { font-size: .72rem; color: #64748b; line-height: 1.35; }
        .home-coupon-foot    { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-top: 8px; border-top: 1px dashed #e2ece6; }
        .home-coupon-code    { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .82rem; font-weight: 800; letter-spacing: .08em; color: #0f5c42; background: #f1faf5; border: 1px dashed #8cc5a6; padding: 4px 10px; border-radius: 8px; }
    </style>
    <section class="how-section" id="offers" aria-label="Exclusive offers and promo codes" style="padding-top:10px">
        <div class="how-head">
            <span class="why-eyebrow"><i class="fa-solid fa-tags"></i> Deals &amp; Discounts</span>
            <h2>Exclusive <em>Offers</em> &amp; Promo Codes</h2>
            <p>Copy a promo code below and apply it during ticket or rental booking to unlock instant savings.</p>
        </div>
        <div class="home-coupon-grid">
            <?php foreach ($homePromos as $pr):
                $isPct   = $pr['discount_type'] === 'percent';
                $stubVal = $isPct ? ((int) $pr['discount_value'] . '%') : ('Rs.' . (int) $pr['discount_value']);
                $cat     = ($pr['category'] ?? 'offer') === 'discount' ? 'discount' : 'offer';
                $orgLabel = !empty($pr['organization_name']) ? $pr['organization_name'] : 'All Verified Yatayats';
                $metaParts = [$orgLabel];
                if ((float) $pr['min_fare'] > 0) $metaParts[] = 'Min fare ' . npr((float) $pr['min_fare']);
                if (!empty($pr['expires_at']))   $metaParts[] = 'Valid till ' . fmt_date($pr['expires_at']);
                $metaParts[] = '1 use per passenger';
            ?>
            <article class="home-coupon-card" data-cat="<?= e($cat) ?>">
                <div class="home-coupon-stub">
                    <div class="home-coupon-val"><?= e($stubVal) ?></div>
                    <div class="home-coupon-off">OFF</div>
                    <span class="home-coupon-cat"><?= e($cat) ?></span>
                </div>
                <div class="home-coupon-body">
                    <div>
                        <h3><?= e($pr['title']) ?></h3>
                        <p><?= e($pr['description'] ?: 'Apply this promo code at checkout for an instant discount.') ?></p>
                    </div>
                    <div class="home-coupon-meta"><?= e(implode(' · ', $metaParts)) ?></div>
                    <div class="home-coupon-foot">
                        <code class="home-coupon-code"><?= e($pr['code']) ?></code>
                        <button type="button" class="btn btn-sm btn-solid-pill" data-copy-promo="<?= e($pr['code']) ?>" style="padding:5px 13px;font-size:.78rem">
                            <i class="fa-regular fa-copy"></i> Copy
                        </button>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <script>
        (function () {
            document.querySelectorAll('[data-copy-promo]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var code = btn.getAttribute('data-copy-promo') || '';
                    if (!code) return;
                    var orig = btn.innerHTML;
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(code).catch(function () {});
                    }
                    btn.innerHTML = '<i class="fa-solid fa-check"></i> Copied!';
                    setTimeout(function () { btn.innerHTML = orig; }, 1600);
                });
            });
        })();
        </script>
    </section>
    <?php endif; ?>

    <?php if ($yatayats):
        // Ensure enough cards per half so the infinite right-to-left loop has no blank gaps
        $repeatCount = max(1, (int) ceil(5 / count($yatayats)));
        $halfOps = [];
        for ($r = 0; $r < $repeatCount; $r++) {
            foreach ($yatayats as $opItem) {
                $halfOps[] = $opItem;
            }
        }
        $marqueeDuration = max(18, count($halfOps) * 6);
    ?>
    <style>
        .op-marquee {
            position: relative;
            overflow: hidden;
            padding: 8px 0 18px;
            -webkit-mask-image: linear-gradient(to right, transparent 0%, #000 4%, #000 96%, transparent 100%);
            mask-image: linear-gradient(to right, transparent 0%, #000 4%, #000 96%, transparent 100%);
        }
        .op-marquee-track {
            display: flex;
            align-items: stretch;
            gap: 16px;
            width: max-content;
            will-change: transform;
            animation: opMarqueeLeft <?= $marqueeDuration ?>s linear infinite;
        }
        .op-marquee-track.is-paused,
        .op-marquee-track:has(.op-marquee-card:hover) {
            animation-play-state: paused;
        }
        .op-marquee-card {
            flex: 0 0 272px;
            max-width: 82vw;
            margin: 0;
            display: flex;
            flex-direction: column;
            border-radius: 14px;
            padding: 15px;
            box-shadow: 0 6px 20px rgba(15, 23, 42, .05);
            transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
        }
        .op-marquee-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 28px rgba(15, 92, 66, .13);
            border-color: #a7f3d0;
        }
        @keyframes opMarqueeLeft {
            0%   { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }
        @media (prefers-reduced-motion: reduce) {
            .op-marquee-track { animation: none; }
        }
    </style>
    <section class="how-section" id="operators" aria-label="Verified Yatayat operators" style="padding-top:10px">
        <div class="how-head">
            <span class="why-eyebrow"><i class="fa-solid fa-bus"></i> Verified Yatayat Partners</span>
            <h2>Trusted <em>Yatayat</em> Operators</h2>
            <p>Explore verified bus operators, active fleets, and honest ratings from boarded passengers.</p>
        </div>
        <div class="op-marquee">
            <div class="op-marquee-track" id="opMarqueeTrack">
                <?php for ($pass = 0; $pass < 2; $pass++): ?>
                    <?php foreach ($halfOps as $op):
                        $ownerName = trim((string) ($op['owner_name'] ?: $op['organization_name']));
                        $opInit = mb_strtoupper(mb_substr($ownerName, 0, 2));
                        $opRevs = $yatayatReviews[(int) $op['id']] ?? [];
                        $avg    = $op['avg_rating'] !== null ? number_format((float) $op['avg_rating'], 1) : null;
                        $rcnt   = (int) ($op['review_count'] ?? 0);
                    ?>
                    <article class="card op-marquee-card"<?= $pass === 1 ? ' aria-hidden="true"' : '' ?>>
                        <div class="row between" style="align-items:center;gap:8px;margin-bottom:8px;flex-wrap:nowrap">
                            <?php if (!empty($op['avatar'])): ?>
                                <img src="<?= e(url($op['avatar'])) ?>" alt="<?= e($ownerName) ?>" style="width:42px;height:42px;border-radius:12px;object-fit:cover;border:1.5px solid #bbf7d0;flex-shrink:0">
                            <?php else: ?>
                                <span style="width:42px;height:42px;border-radius:12px;background:linear-gradient(135deg,#2e7d5b,#15803d);color:#fff;font-weight:800;font-size:.86rem;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0"><?= e($opInit) ?></span>
                            <?php endif; ?>
                            <span class="badge" style="background:#fef3c7;color:#92400e;font-weight:700;font-size:.72rem;padding:3px 8px;white-space:nowrap;flex-shrink:0">
                                <i class="fa-solid fa-star" style="color:#f59e0b"></i> <?= $avg !== null ? e($avg) : 'New' ?>
                            </span>
                        </div>
                        <div style="margin-bottom:10px;min-width:0">
                            <strong style="font-size:.94rem;color:#0f172a;display:block;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($ownerName) ?></strong>
                            <small class="muted" style="font-size:.74rem;display:block;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><i class="fa-solid fa-location-dot" style="color:var(--brand)"></i> <?= e($op['address']) ?></small>
                        </div>

                        <div class="row" style="gap:5px;flex-wrap:wrap;margin-bottom:10px;font-size:.7rem">
                            <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;padding:2px 7px"><i class="fa-solid fa-circle-check"></i> Verified</span>
                            <span class="tag" style="padding:2px 7px"><i class="fa-solid fa-bus"></i> <?= (int) $op['bus_count'] ?> Vehicle<?= (int) $op['bus_count'] === 1 ? '' : 's' ?></span>
                            <span class="tag" style="padding:2px 7px"><i class="fa-solid fa-route"></i> <?= (int) $op['route_count'] ?> Route<?= (int) $op['route_count'] === 1 ? '' : 's' ?></span>
                            <span class="tag" style="padding:2px 7px"><i class="fa-regular fa-comment-dots"></i> <?= $rcnt ?></span>
                        </div>

                        <!-- Latest Verified Passenger Reviews -->
                        <div style="flex:1;margin-bottom:10px">
                            <?php if ($opRevs): ?>
                                <div class="stack" style="gap:6px">
                                    <?php foreach ($opRevs as $rv): ?>
                                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:9px;padding:7px 9px;font-size:.76rem">
                                            <div class="row between" style="gap:5px;margin-bottom:2px">
                                                <strong style="color:#0f172a"><?= e($rv['passenger_name']) ?></strong>
                                                <span style="color:#f59e0b;font-size:.68rem">
                                                    <?php for ($si = 1; $si <= 5; $si++): ?>
                                                        <i class="<?= $si <= (int) $rv['rating'] ? 'fa-solid' : 'fa-regular' ?> fa-star"></i>
                                                    <?php endfor; ?>
                                                </span>
                                            </div>
                                            <div style="color:#475569;line-height:1.35">
                                                <?= $rv['comment'] ? e(mb_strimwidth((string) $rv['comment'], 0, 82, '…')) : '<span class="muted">Rated ' . (int) $rv['rating'] . '/5 stars</span>' ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div style="background:#f8fafc;border:1px dashed #cbd5e1;border-radius:9px;padding:9px;font-size:.76rem;color:#64748b;text-align:center">
                                    No passenger reviews yet — rate after boarding!
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="row between" style="padding-top:9px;border-top:1px solid var(--line);align-items:center;font-size:.75rem">
                            <span class="muted"><i class="fa-solid fa-shield-halved" style="color:var(--brand)"></i> Verified</span>
                            <a class="btn btn-sm btn-outline-pill" href="<?= e(url('yatayat.php?id=' . (int) $op['id'])) ?>" style="text-decoration:none;padding:4px 10px;font-size:.74rem"<?= $pass === 1 ? ' tabindex="-1"' : '' ?>>View Details →</a>
                        </div>
                    </article>
                    <?php endforeach; ?>
                <?php endfor; ?>
            </div>
        </div>
        <script>
        (function(){
            var track = document.getElementById('opMarqueeTrack');
            if (!track) return;
            track.querySelectorAll('.op-marquee-card').forEach(function(card){
                card.addEventListener('mouseenter', function(){ track.classList.add('is-paused'); });
                card.addEventListener('mouseleave', function(){ track.classList.remove('is-paused'); });
            });
        })();
        </script>
    </section>
    <?php endif; ?>

    <section class="home-contact" id="contact" style="scroll-margin-top:86px">
        <div class="card home-contact-card">
            <div class="grid grid-2" style="gap:28px;align-items:start">
                <div>
                    <span class="why-eyebrow"><i class="fa-regular fa-paper-plane"></i> Contact Us</span>
                    <h2 class="home-contact-title">Have a question or <em>run a Yatayat</em>?</h2>
                    <p class="muted" style="margin:0 0 20px">Reach out for booking support, route inquiries, or onboarding your buses onto <?= e(setting('site_name', APP_NAME)) ?>.</p>
                    <div class="stack" style="margin-bottom:20px">
                        <div class="row">
                            <span class="feature-strip-icon" style="width:40px;height:40px;font-size:1rem"><i class="fa-regular fa-envelope"></i></span>
                            <div><small class="muted">Email</small><br><a class="contact-info-link" href="mailto:<?= e(setting('support_email')) ?>"><strong><?= e(setting('support_email')) ?></strong></a></div>
                        </div>
                        <div class="row">
                            <span class="feature-strip-icon" style="width:40px;height:40px;font-size:1rem"><i class="fa-solid fa-phone"></i></span>
                            <div><small class="muted">Phone</small><br><a class="contact-info-link" href="tel:<?= e(setting('support_phone')) ?>"><strong><?= e(setting('support_phone')) ?></strong></a></div>
                        </div>
                    </div>
                    <a class="btn btn-outline-pill" href="<?= e(url('register.php?type=operator')) ?>"><i class="fa-solid fa-bus"></i> Register as Operator</a>
                </div>

                <form method="post" action="<?= e(url('contact.php')) ?>" data-contact-form>
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="home">
                    <div class="grid grid-2">
                        <div class="field">
                            <label for="hc_name">Full name</label>
                            <input type="text" id="hc_name" name="full_name" required maxlength="120" value="<?= e(current_user()['full_name'] ?? '') ?>" placeholder="Your name">
                        </div>
                        <div class="field">
                            <label for="hc_email">Email</label>
                            <input type="email" id="hc_email" name="email" required maxlength="160" value="<?= e(current_user()['email'] ?? '') ?>" placeholder="you@example.com">
                        </div>
                    </div>
                    <div class="grid grid-2">
                        <div class="field">
                            <label for="hc_phone">Phone <span class="hint">(optional)</span></label>
                            <input type="tel" id="hc_phone" name="phone" maxlength="20" value="<?= e(current_user()['phone'] ?? '') ?>" placeholder="98XXXXXXXX">
                        </div>
                        <div class="field">
                            <label for="hc_subject">Subject</label>
                            <input type="text" id="hc_subject" name="subject" required maxlength="140" placeholder="How can we help?">
                        </div>
                    </div>
                    <div class="field">
                        <label for="hc_message">Message</label>
                        <textarea id="hc_message" name="message" required minlength="10" maxlength="3000" style="min-height:84px" placeholder="Write your message..."></textarea>
                    </div>
                    <button class="btn btn-solid-pill" type="submit"><i class="fa-regular fa-paper-plane"></i> Send Message</button>
                </form>
            </div>
        </div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
