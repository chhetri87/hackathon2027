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
