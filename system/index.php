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

// Verified Yatayat operator profiles with live fleet/route counts and passenger ratings
$yatayats = [];
$yatayatReviews = [];
try {
    $yatayats = db_all(
        "SELECT o.id, o.organization_name, o.address, o.contact_phone, u.avatar,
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

<div class="container" style="padding-top:34px">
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

    <section class="why-section" id="about">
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

    <?php if ($homePromos): ?>
    <section class="how-section" id="offers" aria-label="Exclusive offers and promo codes" style="padding-top:10px">
        <div class="how-head">
            <span class="why-eyebrow"><i class="fa-solid fa-tags"></i> Deals &amp; Discounts</span>
            <h2>Exclusive <em>Offers</em> &amp; Promo Codes</h2>
            <p>Copy a promo code below and apply it during ticket booking to unlock instant savings.</p>
        </div>
        <div class="grid grid-3" style="gap:18px;align-items:stretch">
            <?php foreach ($homePromos as $pr):
                $discLabel = $pr['discount_type'] === 'percent'
                    ? ((int) $pr['discount_value'] . '% OFF')
                    : ('Rs. ' . (int) $pr['discount_value'] . ' OFF');
                $orgLabel = !empty($pr['organization_name']) ? $pr['organization_name'] : 'All Verified Yatayats';
            ?>
            <article class="card" style="margin:0;display:flex;flex-direction:column;border-radius:18px;padding:20px;border:1.5px dashed #b9dbc8;background:linear-gradient(180deg,#ffffff 0%,#f7fcf9 100%);box-shadow:0 8px 24px rgba(15,34,24,.05)">
                <div class="row between" style="align-items:center;gap:8px;margin-bottom:10px">
                    <span class="badge" style="background:var(--brand);color:#fff;font-weight:800;font-size:.82rem;padding:4px 11px;border-radius:999px">
                        <i class="fa-solid fa-percent" style="margin-right:4px"></i><?= e($discLabel) ?>
                    </span>
                    <small style="color:#4f665a;font-weight:600;font-size:.76rem">
                        <i class="fa-solid fa-bus" style="color:var(--brand);margin-right:3px"></i><?= e($orgLabel) ?>
                    </small>
                </div>
                <strong style="font-size:1.05rem;color:#12261d;display:block;margin-bottom:4px"><?= e($pr['title']) ?></strong>
                <p style="margin:0 0 12px;color:#53685d;font-size:.86rem;line-height:1.45;flex:1">
                    <?= e($pr['description'] ?: 'Apply this promo code at checkout for an instant ticket discount.') ?>
                </p>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px;font-size:.75rem;color:#5c7065">
                    <?php if ((float) $pr['min_fare'] > 0): ?>
                        <span class="tag">Min fare: <?= e(npr((float) $pr['min_fare'])) ?></span>
                    <?php endif; ?>
                    <?php if ($pr['max_discount'] !== null && (float) $pr['max_discount'] > 0): ?>
                        <span class="tag">Max off: <?= e(npr((float) $pr['max_discount'])) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($pr['expires_at'])): ?>
                        <span class="tag">Valid till <?= e(fmt_date($pr['expires_at'])) ?></span>
                    <?php endif; ?>
                </div>
                <div class="row between" style="align-items:center;gap:8px;padding:8px 10px;border-radius:12px;background:#eef7f2;border:1px solid #cce3d6">
                    <code style="font-family:ui-monospace,Consolas,monospace;font-weight:800;font-size:.98rem;letter-spacing:.06em;color:#0f5c42"><?= e($pr['code']) ?></code>
                    <button type="button" class="btn btn-sm btn-primary" data-copy-promo="<?= e($pr['code']) ?>" style="border-radius:9px;padding:5px 12px;font-size:.78rem">
                        <i class="fa-regular fa-copy"></i> Copy
                    </button>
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
                        $opInit = mb_strtoupper(mb_substr((string) $op['organization_name'], 0, 2));
                        $opRevs = $yatayatReviews[(int) $op['id']] ?? [];
                        $avg    = $op['avg_rating'] !== null ? number_format((float) $op['avg_rating'], 1) : null;
                        $rcnt   = (int) ($op['review_count'] ?? 0);
                    ?>
                    <article class="card op-marquee-card"<?= $pass === 1 ? ' aria-hidden="true"' : '' ?>>
                        <div class="row between" style="align-items:flex-start;gap:8px;margin-bottom:9px">
                            <div class="row" style="gap:9px;min-width:0">
                                <?php if (!empty($op['avatar'])): ?>
                                    <img src="<?= e(url($op['avatar'])) ?>" alt="<?= e($op['organization_name']) ?>" style="width:38px;height:38px;border-radius:11px;object-fit:cover;border:1.5px solid #bbf7d0;flex-shrink:0">
                                <?php else: ?>
                                    <span style="width:38px;height:38px;border-radius:11px;background:linear-gradient(135deg,#2e7d5b,#15803d);color:#fff;font-weight:800;font-size:.82rem;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0"><?= e($opInit) ?></span>
                                <?php endif; ?>
                                <div style="min-width:0">
                                    <strong style="font-size:.9rem;color:#0f172a;display:block;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($op['organization_name']) ?></strong>
                                    <small class="muted" style="font-size:.72rem;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><i class="fa-solid fa-location-dot" style="color:var(--brand)"></i> <?= e($op['address']) ?></small>
                                </div>
                            </div>
                            <span class="badge" style="background:#fef3c7;color:#92400e;font-weight:700;font-size:.72rem;padding:3px 7px;white-space:nowrap;flex-shrink:0">
                                <i class="fa-solid fa-star" style="color:#f59e0b"></i> <?= $avg !== null ? e($avg) : 'New' ?>
                            </span>
                        </div>

                        <div class="row" style="gap:5px;flex-wrap:wrap;margin-bottom:10px;font-size:.7rem">
                            <span class="tag" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;padding:2px 7px"><i class="fa-solid fa-circle-check"></i> Verified</span>
                            <span class="tag" style="padding:2px 7px"><i class="fa-solid fa-bus"></i> <?= (int) $op['bus_count'] ?> Bus<?= (int) $op['bus_count'] === 1 ? '' : 'es' ?></span>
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

    <section class="home-contact" id="contact">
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
