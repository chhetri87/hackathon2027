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
$pageTitle = 'Bus travel made simple';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <h1>Find your bus, book with clarity.</h1>
    <p><?= e(APP_TAGLINE) ?></p>
    <?php require __DIR__ . '/includes/search_form.php'; ?>
</section>

<?php if ($popular): ?>
<section class="card">
    <h2>Popular routes <span class="ne">लोकप्रिय रुट</span></h2>
    <div class="grid grid-3">
        <?php foreach ($popular as $p): ?>
            <a class="stat" style="text-decoration:none;color:inherit" href="<?= e(url('search.php?from=' . urlencode($p['source']) . '&to=' . urlencode($p['destination']) . '&date=' . $today)) ?>">
                <strong><?= e($p['source']) ?> → <?= e($p['destination']) ?></strong><br>
                <span class="muted"><?= (int) $p['operators'] ?> operator<?= $p['operators'] > 1 ? 's' : '' ?> · from <?= e(npr($p['min_fare'])) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="grid grid-4">
    <div class="card feature"><div class="icon">🔎</div><h3>Find a bus</h3><p class="muted">Search routes, stops, departure times, fares and seats in one place.</p></div>
    <div class="card feature"><div class="icon">💺</div><h3>Pick your seat</h3><p class="muted">See which seats are free and request the ones you want.</p></div>
    <div class="card feature"><div class="icon">✅</div><h3>Clear status</h3><p class="muted">Track whether your request is pending, approved or rejected — no guessing.</p></div>
    <div class="card feature"><div class="icon">🎫</div><h3>Digital ticket</h3><p class="muted">Approved bookings get a ticket with a unique reference and QR code.</p></div>
</section>

<section class="card">
    <div class="row between">
        <div>
            <h2 style="margin-bottom:4px">Run a Yatayat or bus company?</h2>
            <p class="muted" style="margin:0">Manage buses, routes, schedules and booking requests from one simple dashboard.</p>
        </div>
        <a class="btn btn-primary" href="<?= e(url('register.php?type=operator')) ?>">Register as operator</a>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
