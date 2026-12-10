<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', APP_NAME);
$pageTitle = 'Terms & Conditions';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow" style="max-width:780px">
    <h1>Terms &amp; Conditions</h1>
    <p class="muted">Last updated: <?= date('F Y') ?></p>

    <h3>1. Platform Role</h3>
    <p><?= e($siteName) ?> connects passengers with registered Yatayat operators for bus discovery, seat requests, and digital e-tickets. Transport services are operated directly by each respective Yatayat operator.</p>

    <h3>2. Booking Requests &amp; Seat Holds</h3>
    <p>Submitting a booking request temporarily holds your selected seat(s) for <?= e(setting('seat_hold_minutes', (string) SEAT_HOLD_MINUTES)) ?> minutes while the operator reviews it. A booking is confirmed only after the operator approves it and issues a digital ticket.</p>

    <h3>3. Fares, Payments &amp; Cancellations</h3>
    <p>Fares are locked at the time of booking request. For this release, payments and any applicable refunds are handled offline directly with the operator according to the operator's published cancellation policy.</p>

    <h3>4. Privacy &amp; Account Use</h3>
    <p>Passenger contact details are shared only with the operator fulfilling your booking. Misuse of accounts, fake bookings, or abusive complaints may lead to account suspension.</p>

    <p style="margin-top:20px"><a class="btn btn-sm" href="<?= e(url('index.php')) ?>">← Back to Home</a></p>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
