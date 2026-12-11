<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', APP_NAME);
$holdMins = setting('seat_hold_minutes', (string) SEAT_HOLD_MINUTES);
$pageTitle = 'Terms & Conditions';
$floatingHeader = true;
require __DIR__ . '/includes/header.php';
?>
<style>
html { scroll-behavior: smooth; }
.tc-wrap {
    max-width: 960px;
    margin: 0 auto 56px;
}
.tc-hero {
    text-align: center;
    padding: 36px 24px 28px;
    margin-bottom: 24px;
}
.tc-hero h1 {
    font-family: "Source Serif 4", Georgia, serif;
    font-size: clamp(2rem, 4vw, 2.85rem);
    font-weight: 700;
    color: #0f1f19;
    margin: 12px 0 10px;
    letter-spacing: -.025em;
    line-height: 1.12;
}
.tc-hero h1 em {
    font-style: italic;
    color: var(--brand);
}
.tc-hero p {
    max-width: 620px;
    margin: 0 auto 18px;
    color: #4b6156;
    font-size: .98rem;
    line-height: 1.6;
}
.tc-pills {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 8px;
}
.tc-pills a {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 999px;
    background: #fff;
    border: 1px solid #d9e8df;
    color: #164432;
    font-size: .8rem;
    font-weight: 600;
    text-decoration: none;
    transition: all .16s ease;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .03);
}
.tc-pills a:hover {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
    transform: translateY(-1px);
}
.tc-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}
@media (max-width: 760px) {
    .tc-grid { grid-template-columns: 1fr; }
}
.tc-card {
    background: #fff;
    border: 1px solid #e0ece5;
    border-radius: 18px;
    padding: 24px 24px 22px;
    box-shadow: 0 8px 24px rgba(15, 23, 42, .04);
    scroll-margin-top: 96px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    transition: border-color .18s ease, box-shadow .18s ease;
}
.tc-card:hover {
    border-color: #bfe0ce;
    box-shadow: 0 14px 32px rgba(15, 92, 66, .08);
}
.tc-card-head {
    display: flex;
    align-items: center;
    gap: 12px;
}
.tc-ic {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    flex-shrink: 0;
}
.tc-num {
    font-size: .7rem;
    font-weight: 800;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: var(--brand);
    display: block;
}
.tc-card h2 {
    margin: 0;
    font-size: 1.06rem;
    color: #0f172a;
    line-height: 1.25;
}
.tc-card p {
    margin: 0;
    font-size: .88rem;
    color: #475569;
    line-height: 1.6;
}
.tc-list {
    margin: 2px 0 0;
    padding: 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.tc-list li {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    font-size: .84rem;
    color: #334155;
    line-height: 1.45;
}
.tc-list li i {
    color: var(--brand);
    margin-top: 3px;
    font-size: .76rem;
    flex-shrink: 0;
}
.tc-foot-bar {
    margin-top: 24px;
    background: linear-gradient(135deg, #f2faf5, #eaf5fb);
    border: 1px solid #d4e8dc;
    border-radius: 18px;
    padding: 20px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
</style>

<div class="tc-wrap">
    <section class="tc-hero">
        <span class="why-eyebrow"><i class="fa-solid fa-scale-balanced"></i> Legal &amp; Platform Policy</span>
        <h1>Terms &amp; <em>Conditions</em></h1>
        <p>Clear, transparent rules for passengers and Yatayat operators using <?= e($siteName) ?> across Nepal. Last updated <?= date('F Y') ?>.</p>
        <nav class="tc-pills" aria-label="Jump to section">
            <a href="#tc-role"><i class="fa-solid fa-bus"></i> Platform Role</a>
            <a href="#tc-booking"><i class="fa-solid fa-chair"></i> Seat Holds</a>
            <a href="#tc-payment"><i class="fa-solid fa-wallet"></i> Payments &amp; Refunds</a>
            <a href="#tc-rentals"><i class="fa-solid fa-key"></i> Vehicle Rentals</a>
            <a href="#tc-operators"><i class="fa-solid fa-crown"></i> Operator Packages</a>
            <a href="#tc-privacy"><i class="fa-solid fa-shield-halved"></i> Privacy &amp; Safety</a>
        </nav>
    </section>

    <div class="tc-grid">
        <article class="tc-card" id="tc-role">
            <div class="tc-card-head">
                <span class="tc-ic" style="background:#eef8f2;color:#15803d"><i class="fa-solid fa-bus"></i></span>
                <div>
                    <span class="tc-num">Section 01</span>
                    <h2>Platform Role</h2>
                </div>
            </div>
            <p><?= e($siteName) ?> connects passengers with verified Nepali Yatayat operators for route discovery, seat reservations, vehicle rentals, live tracking, and digital QR e-tickets.</p>
            <ul class="tc-list">
                <li><i class="fa-solid fa-check"></i> Transport services are operated directly by each verified Yatayat operator.</li>
                <li><i class="fa-solid fa-check"></i> Operators are responsible for vehicle safety, punctuality, and boarding verification.</li>
            </ul>
        </article>

        <article class="tc-card" id="tc-booking">
            <div class="tc-card-head">
                <span class="tc-ic" style="background:#e0f2fe;color:#0369a1"><i class="fa-solid fa-chair"></i></span>
                <div>
                    <span class="tc-num">Section 02</span>
                    <h2>Booking Requests &amp; Seat Holds</h2>
                </div>
            </div>
            <p>Selecting seats and submitting a booking holds your seats temporarily for <strong><?= e($holdMins) ?> minutes</strong> while payment or operator review is completed.</p>
            <ul class="tc-list">
                <li><i class="fa-solid fa-check"></i> Bookings close automatically once a vehicle's scheduled departure time has passed.</li>
                <li><i class="fa-solid fa-check"></i> Digital QR tickets are issued immediately after payment or operator approval.</li>
            </ul>
        </article>

        <article class="tc-card" id="tc-payment">
            <div class="tc-card-head">
                <span class="tc-ic" style="background:#f3ebff;color:#6d28d9"><i class="fa-solid fa-wallet"></i></span>
                <div>
                    <span class="tc-num">Section 03</span>
                    <h2>Fares, Payments &amp; Cancellations</h2>
                </div>
            </div>
            <p>Ticket fares are locked when your booking is created. Online payments are processed via Khalti, or passengers may choose counter/bus payment where offered.</p>
            <ul class="tc-list">
                <li><i class="fa-solid fa-check"></i> Cancelling a paid booking <strong>before departure</strong> refunds <strong>80%</strong> (20% cancellation fee).</li>
                <li><i class="fa-solid fa-check"></i> Cancellations made <strong>after departure time</strong> are not eligible for a refund.</li>
                <li><i class="fa-solid fa-check"></i> Each promo code can be redeemed once per passenger account.</li>
            </ul>
        </article>

        <article class="tc-card" id="tc-rentals">
            <div class="tc-card-head">
                <span class="tc-ic" style="background:#fef3c7;color:#b45309"><i class="fa-solid fa-key"></i></span>
                <div>
                    <span class="tc-num">Section 04</span>
                    <h2>Vehicle Rental &amp; Charter</h2>
                </div>
            </div>
            <p>Passengers can charter Jeeps, Microbuses, or Buses on a daily or hourly basis with either <strong>With Driver</strong> or <strong>Self-Drive</strong> pricing where supported.</p>
            <ul class="tc-list">
                <li><i class="fa-solid fa-check"></i> Advance or full payment options are available via Khalti with downloadable bills &amp; QR tickets.</li>
                <li><i class="fa-solid fa-check"></i> Remaining balances for advance bookings can be settled directly from your rental dashboard.</li>
            </ul>
        </article>

        <article class="tc-card" id="tc-operators">
            <div class="tc-card-head">
                <span class="tc-ic" style="background:#ecfdf5;color:#0f5c42"><i class="fa-solid fa-crown"></i></span>
                <div>
                    <span class="tc-num">Section 05</span>
                    <h2>Operator Listings &amp; Monthly Packages</h2>
                </div>
            </div>
            <p>Approved Yatayat operators receive <strong><?= OPERATOR_FREE_VEHICLES ?> free listing slots</strong> each for vehicles, routes, and rentals.</p>
            <ul class="tc-list">
                <li><i class="fa-solid fa-check"></i> Extra slots require a monthly package of <strong><?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month</strong> paid to SuperAdmin via Khalti.</li>
                <li><i class="fa-solid fa-check"></i> Paid packages activate upon SuperAdmin approval and auto-terminate after 30 days until renewed.</li>
            </ul>
        </article>

        <article class="tc-card" id="tc-privacy">
            <div class="tc-card-head">
                <span class="tc-ic" style="background:#fee2e2;color:#b91c1c"><i class="fa-solid fa-shield-halved"></i></span>
                <div>
                    <span class="tc-num">Section 06</span>
                    <h2>Privacy, Live Tracking &amp; Conduct</h2>
                </div>
            </div>
            <p>Your personal details and trip data are protected and shared strictly with the operator fulfilling your confirmed journey.</p>
            <ul class="tc-list">
                <li><i class="fa-solid fa-check"></i> Live bus tracking is consent-based and visible only to passengers booked on that trip.</li>
                <li><i class="fa-solid fa-check"></i> Fake bookings, spam, or abusive complaints may result in account suspension or removal.</li>
            </ul>
        </article>
    </div>

    <div class="tc-foot-bar">
        <div>
            <strong style="display:block;color:#0f1f19;font-size:.96rem">Have questions about our terms?</strong>
            <small class="muted">Reach our support team anytime at <a href="mailto:<?= e(setting('support_email')) ?>"><?= e(setting('support_email')) ?></a>.</small>
        </div>
        <div class="row" style="gap:10px">
            <a class="btn btn-sm btn-outline-pill" href="<?= e(url('index.php#contact')) ?>" style="text-decoration:none">Contact Support</a>
            <a class="btn btn-sm btn-solid-pill" href="<?= e(url('index.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to Home</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
