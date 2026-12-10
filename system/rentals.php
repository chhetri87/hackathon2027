<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if ($isAjax) {
        $sent = $_POST['csrf'] ?? '';
        if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'Session expired. Please refresh and try again.']);
            exit;
        }
    } else {
        csrf_verify();
    }

    $name    = mb_substr(input('full_name'), 0, 120);
    $phone   = preg_replace('/\D+/', '', input('phone'));
    $vehicle = mb_substr(input('vehicle_type'), 0, 80);
    $pickup  = mb_substr(input('pickup'), 0, 100);
    $dest    = mb_substr(input('destination'), 0, 100);
    $date    = input('travel_date');
    $days    = max(1, min(30, input_int('days', 1)));
    $notes   = mb_substr(input('notes'), 0, 500);

    $error = null;
    if (mb_strlen($name) < 2) {
        $error = 'Please enter your name.';
    } elseif (!preg_match('/^9\d{9}$/', $phone)) {
        $error = 'Enter a valid 10-digit Nepali mobile number starting with 9.';
    } elseif ($vehicle === '' || mb_strlen($pickup) < 2 || mb_strlen($dest) < 2) {
        $error = 'Please enter pickup location and destination.';
    } elseif (!DateTime::createFromFormat('Y-m-d', $date)) {
        $error = 'Please choose a valid travel date.';
    }

    if ($error) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $error]);
            exit;
        }
        flash('error', $error);
        redirect('rentals.php');
    }

    db()->exec('CREATE TABLE IF NOT EXISTS rental_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(120) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        vehicle_type VARCHAR(80) NOT NULL,
        pickup VARCHAR(100) NOT NULL,
        destination VARCHAR(100) NOT NULL,
        travel_date DATE NOT NULL,
        days TINYINT UNSIGNED NOT NULL DEFAULT 1,
        notes VARCHAR(500) NULL,
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    db_exec('INSERT INTO rental_requests (full_name, phone, vehicle_type, pickup, destination, travel_date, days, notes, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [$name, $phone, $vehicle, $pickup, $dest, $date, $days, $notes ?: null, now()]);
    $rid = (int) db()->lastInsertId();

    // Also record in contact_messages so SuperAdmin sees it directly in Messages inbox
    db()->exec('CREATE TABLE IF NOT EXISTS contact_messages (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL,
        phone VARCHAR(20) NULL,
        subject VARCHAR(140) NOT NULL,
        message TEXT NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $summary = "Vehicle: {$vehicle}\nRoute: {$pickup} → {$dest}\nDate: {$date} ({$days} day" . ($days > 1 ? 's' : '') . ")\nNotes: " . ($notes ?: 'None');
    db_exec('INSERT INTO contact_messages (full_name, email, phone, subject, message, created_at) VALUES (?,?,?,?,?,?)',
        [$name, 'rental-inquiry@gantabya.com.np', $phone, "Rental Request: {$vehicle}", $summary, now()]);

    foreach (db_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $admin) {
        notify((int) $admin['id'], 'New vehicle rental request', "{$name} requested {$vehicle} ({$pickup} → {$dest}).", 'admin/messages.php');
    }
    audit('rental_requested', 'rental', $rid, "{$vehicle}: {$pickup} → {$dest} ({$days}d)");

    $okMsg = "Rental request for {$vehicle} received! Our team will call you on {$phone} with confirmation.";
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => $okMsg]);
        exit;
    }
    flash('success', $okMsg);
    redirect('rentals.php');
}

$fleet = [
    [
        'cat' => 'jeep', 'name' => 'Mahindra Scorpio 4WD', 'tag' => 'Hill & Off-Road',
        'seats' => '7 Seats', 'rate' => 8500, 'icon' => 'fa-truck-monster',
        'desc' => 'Built for steep rural hills, Muktinath, Kalinchowk, Gorkha and gravel roads.',
        'perks' => ['Experienced Hill Driver', '4x4 Drive', 'Roof Carrier'],
    ],
    [
        'cat' => 'jeep', 'name' => 'Bolero 4WD Rural Jeep', 'tag' => 'Village Access',
        'seats' => '9 Seats', 'rate' => 7000, 'icon' => 'fa-car-side',
        'desc' => 'Dependable village-to-highway charter for family visits, weddings, and cargo.',
        'perks' => ['High Ground Clearance', 'Local Driver', 'Luggage Space'],
    ],
    [
        'cat' => 'micro', 'name' => 'Toyota Hiace Microbus', 'tag' => 'Highway Comfort',
        'seats' => '14 Seats', 'rate' => 11500, 'icon' => 'fa-van-shuttle',
        'desc' => 'Fast and comfortable AC microbus ideal for Pokhara, Chitwan, and family tours.',
        'perks' => ['Air Conditioned', 'Reclining Seats', 'USB Charging'],
    ],
    [
        'cat' => 'bus', 'name' => 'Deluxe 32-Seater Bus', 'tag' => 'Group Charter',
        'seats' => '32 Seats', 'rate' => 18000, 'icon' => 'fa-bus',
        'desc' => 'Spacious charter bus for college picnics, weddings, and community pilgrimages.',
        'perks' => ['Music System', 'Large Boot', 'Experienced Crew'],
    ],
    [
        'cat' => 'coach', 'name' => 'AC Tourist Coach', 'tag' => 'Premium Tour',
        'seats' => '36 Seats', 'rate' => 24000, 'icon' => 'fa-bus-simple',
        'desc' => 'Air-suspension tourist coach for multi-day Lumbini, Pokhara, and Ilam trips.',
        'perks' => ['Air Suspension', 'Full AC', 'Push-back Seats'],
    ],
    [
        'cat' => 'micro', 'name' => 'EV Microbus Shuttle', 'tag' => 'Eco Valley',
        'seats' => '15 Seats', 'rate' => 9500, 'icon' => 'fa-charging-station',
        'desc' => 'Quiet, zero-emission electric microbus for valley day trips and corporate shuttles.',
        'perks' => ['Zero Emission', 'Smooth Ride', 'AC Cabin'],
    ],
];

$user = current_user();
$pageTitle = 'Rental Service';
$floatingHeader = true;
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
    <span class="why-eyebrow"><i class="fa-solid fa-key"></i> Vehicle Charter &amp; Reserve</span>
    <h1>Rent a Bus, Microbus or <em>4WD Jeep</em></h1>
    <p>Reserve a full vehicle with an experienced Nepali driver for weddings, picnics, pilgrimages, or rural village trips. Rates shown are illustrative demo estimates.</p>
    <div class="filter-pills" role="tablist" aria-label="Filter vehicle types" data-filter-group="fleet">
        <button type="button" class="fpill active" data-filter="all"><i class="fa-solid fa-border-all"></i> All Vehicles</button>
        <button type="button" class="fpill" data-filter="jeep"><i class="fa-solid fa-mountain"></i> 4WD Jeep</button>
        <button type="button" class="fpill" data-filter="micro"><i class="fa-solid fa-van-shuttle"></i> Microbus</button>
        <button type="button" class="fpill" data-filter="bus"><i class="fa-solid fa-bus"></i> Deluxe Bus</button>
        <button type="button" class="fpill" data-filter="coach"><i class="fa-solid fa-crown"></i> Tourist Coach</button>
    </div>
</section>

<section class="rental-grid" data-filter-list="fleet">
    <?php foreach ($fleet as $v): ?>
        <article class="rental-card" data-cat="<?= e($v['cat']) ?>">
            <div class="rental-top">
                <div class="rental-ic"><i class="fa-solid <?= e($v['icon']) ?>"></i></div>
                <span class="why-tag"><?= e($v['tag']) ?></span>
            </div>
            <h3><?= e($v['name']) ?></h3>
            <p class="rental-desc"><?= e($v['desc']) ?></p>
            <div class="rental-perks">
                <span><i class="fa-solid fa-users"></i> <?= e($v['seats']) ?></span>
                <?php foreach ($v['perks'] as $pk): ?>
                    <span><i class="fa-solid fa-check"></i> <?= e($pk) ?></span>
                <?php endforeach; ?>
            </div>
            <div class="rental-foot">
                <div>
                    <small class="muted">Est. starting</small>
                    <div class="rental-price">NPR <?= number_format($v['rate']) ?><span>/day</span></div>
                </div>
                <button type="button" class="btn btn-solid-pill btn-sm"
                    data-open-rental
                    data-vehicle="<?= e($v['name']) ?>"
                    data-rate="<?= (int) $v['rate'] ?>">
                    Reserve <i class="fa-solid fa-arrow-right"></i>
                </button>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<!-- Interactive Rental Reservation Modal -->
<div class="gg-modal" id="rentalModal" hidden aria-modal="true" role="dialog" aria-labelledby="rentalModalTitle">
    <div class="gg-modal-backdrop" data-close-modal></div>
    <div class="gg-modal-box">
        <div class="row between" style="margin-bottom:10px">
            <h2 id="rentalModalTitle" style="margin:0">Request Vehicle Rental</h2>
            <button type="button" class="gg-toast-close" data-close-modal aria-label="Close">&times;</button>
        </div>
        <p class="muted" style="margin:0 0 14px;font-size:.88rem">Submit your trip details and our team will call you with an exact quote.</p>

        <form method="post" action="<?= e(url('rentals.php')) ?>" data-rental-form>
            <?= csrf_field() ?>
            <div class="field">
                <label for="r_vehicle">Selected Vehicle</label>
                <input type="text" id="r_vehicle" name="vehicle_type" readonly required>
            </div>
            <div class="grid grid-2">
                <div class="field">
                    <label for="r_name">Your Name</label>
                    <input type="text" id="r_name" name="full_name" required maxlength="120" value="<?= e($user['full_name'] ?? '') ?>" placeholder="Full name">
                </div>
                <div class="field">
                    <label for="r_phone">Mobile Number</label>
                    <input type="tel" id="r_phone" name="phone" required inputmode="numeric" value="<?= e($user['phone'] ?? '') ?>" placeholder="98XXXXXXXX">
                </div>
            </div>
            <div class="grid grid-2">
                <div class="field">
                    <label for="r_pickup">Pickup Location</label>
                    <input type="text" id="r_pickup" name="pickup" required maxlength="100" placeholder="e.g. Kathmandu">
                </div>
                <div class="field">
                    <label for="r_dest">Destination</label>
                    <input type="text" id="r_dest" name="destination" required maxlength="100" placeholder="e.g. Gorkha / Pokhara">
                </div>
            </div>
            <div class="grid grid-2">
                <div class="field">
                    <label for="r_date">Start Date</label>
                    <input type="date" id="r_date" name="travel_date" required min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
                </div>
                <div class="field">
                    <label for="r_days">Number of Days</label>
                    <input type="number" id="r_days" name="days" required min="1" max="30" value="1">
                </div>
            </div>
            <div class="field">
                <label for="r_notes">Trip Notes <span class="hint">(optional — wedding, picnic, luggage, etc.)</span></label>
                <input type="text" id="r_notes" name="notes" maxlength="500" placeholder="Any special requirements">
            </div>
            <div class="est-bar">
                <span>Estimated Rental (demo)</span>
                <strong id="r_estimate">NPR 0</strong>
            </div>
            <button class="btn btn-solid-pill btn-block" type="submit"><i class="fa-regular fa-paper-plane"></i> Send Rental Request</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
