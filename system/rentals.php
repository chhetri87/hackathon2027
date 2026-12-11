<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    $actor  = current_user();
    if (!$actor) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Please log in as a passenger to request a vehicle rental.']);
            exit;
        }
        flash('info', 'Please log in as a passenger to request a vehicle rental.');
        redirect('login.php?next=rentals.php');
    }
    if (($actor['role'] ?? '') !== 'passenger') {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Only passenger accounts can submit vehicle rental requests.']);
            exit;
        }
        flash('error', 'Only passenger accounts can submit vehicle rental requests.');
        redirect('rentals.php');
    }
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

    $name     = mb_substr(input('full_name'), 0, 120);
    $phone    = preg_replace('/\D+/', '', input('phone'));
    $vehicle  = mb_substr(input('vehicle_type'), 0, 80);
    $rentalId = input_int('rental_vehicle_id');
    $driveOpt = input('drive_option') === 'self_drive' ? 'self_drive' : 'with_driver';
    $pickup   = mb_substr(input('pickup'), 0, 100);
    $dest     = mb_substr(input('destination'), 0, 100);
    $date     = input('travel_date');
    $days     = max(0, min(30, input_int('days', 0)));
    $hours    = max(0, min(23, input_int('hours', 0)));
    $notes    = mb_substr(input('notes'), 0, 500);

    $error = null;
    if (mb_strlen($name) < 2) {
        $error = 'Please enter your name.';
    } elseif (!preg_match('/^9\d{9}$/', $phone)) {
        $error = 'Enter a valid 10-digit Nepali mobile number starting with 9.';
    } elseif ($vehicle === '' || mb_strlen($pickup) < 2 || mb_strlen($dest) < 2) {
        $error = 'Please enter pickup location and destination.';
    } elseif (!DateTime::createFromFormat('Y-m-d', $date)) {
        $error = 'Please choose a valid travel date.';
    } elseif ($days === 0 && $hours === 0) {
        $error = 'Please enter at least 1 day or 1 hour for the rental duration.';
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
        rental_vehicle_id INT UNSIGNED NULL,
        operator_id INT UNSIGNED NULL,
        passenger_id INT UNSIGNED NULL,
        full_name VARCHAR(120) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        vehicle_type VARCHAR(80) NOT NULL,
        pickup VARCHAR(100) NOT NULL,
        destination VARCHAR(100) NOT NULL,
        travel_date DATE NOT NULL,
        days TINYINT UNSIGNED NOT NULL DEFAULT 1,
        notes VARCHAR(500) NULL,
        status ENUM("pending","approved","rejected") NOT NULL DEFAULT "pending",
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    foreach ([
        "ALTER TABLE rental_vehicles ADD COLUMN drive_option ENUM('with_driver','self_drive','both') NOT NULL DEFAULT 'with_driver' AFTER category",
        "ALTER TABLE rental_vehicles ADD COLUMN rate_per_hour INT UNSIGNED NULL AFTER rate_per_day",
        "ALTER TABLE rental_vehicles ADD COLUMN self_drive_rate_per_day INT UNSIGNED NULL AFTER rate_per_hour",
        "ALTER TABLE rental_vehicles ADD COLUMN self_drive_rate_per_hour INT UNSIGNED NULL AFTER self_drive_rate_per_day",
        "ALTER TABLE rental_requests ADD COLUMN rental_vehicle_id INT UNSIGNED NULL AFTER id",
        "ALTER TABLE rental_requests ADD COLUMN operator_id INT UNSIGNED NULL AFTER rental_vehicle_id",
        "ALTER TABLE rental_requests ADD COLUMN passenger_id INT UNSIGNED NULL AFTER operator_id",
        "ALTER TABLE rental_requests ADD COLUMN drive_option ENUM('with_driver','self_drive') NOT NULL DEFAULT 'with_driver' AFTER vehicle_type",
        "ALTER TABLE rental_requests ADD COLUMN duration_unit ENUM('days','hours') NOT NULL DEFAULT 'days' AFTER travel_date",
        "ALTER TABLE rental_requests ADD COLUMN duration_value SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER duration_unit",
        "ALTER TABLE rental_requests ADD COLUMN hours TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER days",
        "ALTER TABLE rental_requests ADD COLUMN total_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER days",
        "ALTER TABLE rental_requests ADD COLUMN subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER total_amount",
        "ALTER TABLE rental_requests ADD COLUMN promo_code VARCHAR(40) NULL AFTER subtotal_amount",
        "ALTER TABLE rental_requests ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER promo_code",
        "ALTER TABLE rental_requests ADD COLUMN payment_plan ENUM('advance','full') NOT NULL DEFAULT 'full' AFTER total_amount",
        "ALTER TABLE rental_requests ADD COLUMN payable_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER payment_plan",
        "ALTER TABLE rental_requests ADD COLUMN paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER payable_amount",
        "ALTER TABLE rental_requests ADD COLUMN payment_method VARCHAR(30) NULL AFTER paid_amount",
        "ALTER TABLE rental_requests ADD COLUMN payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid' AFTER payment_method",
        "ALTER TABLE rental_requests ADD COLUMN payment_ref VARCHAR(80) NULL AFTER payment_status",
        "ALTER TABLE rental_requests ADD COLUMN paid_at DATETIME NULL AFTER payment_ref",
        "ALTER TABLE rental_requests ADD COLUMN status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER notes",
    ] as $ddl) {
        try {
            db()->exec($ddl);
        } catch (PDOException $ignored) {}
    }

    // Resolve the owning operator & server-side price from rental_vehicles
    $targetOpId   = null;
    $targetOpName = null;
    $targetOpUser = 0;
    $totalAmount  = 0.0;
    if ($rentalId > 0) {
        try {
            $rvRow = db_one(
                "SELECT rv.id, rv.vehicle_name, rv.operator_id, rv.rate_per_day, rv.rate_per_hour, rv.self_drive_rate_per_day, rv.self_drive_rate_per_hour, o.organization_name, o.user_id
                 FROM rental_vehicles rv
                 JOIN operators o ON o.id = rv.operator_id
                 WHERE rv.id = ? AND rv.active = 1 AND o.verification_status = 'approved'",
                [$rentalId]
            );
            if ($rvRow) {
                $targetOpId   = (int) $rvRow['operator_id'];
                $targetOpName = (string) $rvRow['organization_name'];
                $targetOpUser = (int) $rvRow['user_id'];
                $vehicle      = (string) $rvRow['vehicle_name'];
                $rateDay      = (int) $rvRow['rate_per_day'];
                $rateHr       = (int) ($rvRow['rate_per_hour'] ?: round($rateDay / 8));
                $selfRateDay  = (int) (!empty($rvRow['self_drive_rate_per_day']) ? $rvRow['self_drive_rate_per_day'] : max(500, round(($rateDay * 0.8) / 50) * 50));
                $selfRateHr   = (int) (!empty($rvRow['self_drive_rate_per_hour']) ? $rvRow['self_drive_rate_per_hour'] : max(100, round($selfRateDay / 8)));
                $effDay       = ($driveOpt === 'self_drive') ? $selfRateDay : $rateDay;
                $effHr        = ($driveOpt === 'self_drive') ? $selfRateHr  : $rateHr;
                $totalAmount  = (float) ($days * $effDay + $hours * $effHr);
            }
        } catch (Throwable $ignored) {}
    }

    $subtotalAmount = $totalAmount;
    $promoRaw       = trim(mb_substr(input('promo_code'), 0, 40));
    $appliedPromo   = null;
    $discountAmount = 0.0;
    if ($promoRaw !== '' && $subtotalAmount > 0) {
        $pRes = evaluate_promo_code($promoRaw, $subtotalAmount, $targetOpId);
        if (!$pRes['ok']) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $pRes['message']]);
                exit;
            }
            flash('error', $pRes['message']);
            redirect('rentals.php');
        }
        $appliedPromo   = $pRes['code'];
        $discountAmount = (float) $pRes['discount'];
        $totalAmount    = (float) $pRes['final_total'];
    }

    $durUnit  = ($days === 0 && $hours > 0) ? 'hours' : 'days';
    $durVal   = ($days === 0 && $hours > 0) ? $hours : $days;
    $durParts = [];
    if ($days > 0)  $durParts[] = $days . ' ' . ($days > 1 ? 'days' : 'day');
    if ($hours > 0) $durParts[] = $hours . ' ' . ($hours > 1 ? 'hours' : 'hour');
    $durLabel = implode(', ', $durParts);

    $curUser = current_user();
    db_exec(
        'INSERT INTO rental_requests (rental_vehicle_id, operator_id, passenger_id, full_name, phone, vehicle_type, drive_option, pickup, destination, travel_date, duration_unit, duration_value, days, hours, total_amount, subtotal_amount, promo_code, discount_amount, payment_plan, payable_amount, paid_amount, payment_status, notes, status, created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,"full",?,0,"unpaid",?,"pending",?)',
        [$rentalId ?: null, $targetOpId, $curUser['id'] ?? null, $name, $phone, $vehicle, $driveOpt, $pickup, $dest, $date, $durUnit, $durVal, $days, $hours, $totalAmount, $subtotalAmount, $appliedPromo, $discountAmount, $totalAmount, $notes ?: null, now()]
    );
    $rid = (int) db()->lastInsertId();
    $driveTxt = $driveOpt === 'self_drive' ? 'Self-Drive' : 'With Driver';

    if ($targetOpUser > 0) {
        notify(
            $targetOpUser,
            'New rental request received',
            "{$name} ({$phone}) requested {$vehicle} ({$driveTxt}) · {$pickup} → {$dest} ({$durLabel}).",
            'operator/rentals.php'
        );
    }
    audit('rental_requested', 'rental', $rid, "{$vehicle}: {$pickup} → {$dest} ({$durLabel})");

    $payUrl = url('rental_payment.php?id=' . $rid);
    $okMsg  = "Rental request created! Redirecting to payment checkout...";
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => $okMsg, 'redirect_url' => $payUrl]);
        exit;
    }
    flash('info', 'Rental request saved! Choose Advance or Full Payment below to confirm.');
    redirect('rental_payment.php?id=' . $rid);
}

// Load live operator-posted rental vehicles first; fall back to built-in demo fleet if none posted yet
$catIcons = ['jeep' => 'fa-truck-monster', 'micro' => 'fa-van-shuttle', 'bus' => 'fa-bus', 'coach' => 'fa-bus-simple'];
$fleet = [];
try {
    $dbRentals = db_all(
        "SELECT rv.*, o.organization_name
         FROM rental_vehicles rv
         JOIN operators o ON o.id = rv.operator_id
         WHERE rv.active = 1 AND o.verification_status = 'approved'
         ORDER BY rv.created_at DESC"
    );
    foreach ($dbRentals as $dr) {
        $perks = array_values(array_filter(array_map('trim', explode(',', (string) ($dr['perks'] ?? '')))));
        $fleet[] = [
            'id'        => (int) $dr['id'],
            'op_id'     => (int) $dr['operator_id'],
            'op_name'   => (string) $dr['organization_name'],
            'cat'       => (string) $dr['category'],
            'drive_opt' => (string) ($dr['drive_option'] ?? 'with_driver'),
            'name'      => (string) $dr['vehicle_name'],
            'tag'      => (string) ($dr['tag_label'] ?: $dr['organization_name']),
            'seats'     => (int) $dr['seats'] . ' Seats',
            'rate'         => (int) $dr['rate_per_day'],
            'rate_hr'      => (int) (!empty($dr['rate_per_hour']) ? $dr['rate_per_hour'] : round(((int) $dr['rate_per_day']) / 8)),
            'self_rate'    => (int) (!empty($dr['self_drive_rate_per_day']) ? $dr['self_drive_rate_per_day'] : max(500, round((((int) $dr['rate_per_day']) * 0.8) / 50) * 50)),
            'self_rate_hr' => (int) (!empty($dr['self_drive_rate_per_hour']) ? $dr['self_drive_rate_per_hour'] : max(100, round((!empty($dr['self_drive_rate_per_day']) ? (int) $dr['self_drive_rate_per_day'] : max(500, round((((int) $dr['rate_per_day']) * 0.8) / 50) * 50)) / 8))),
            'icon'      => $catIcons[$dr['category']] ?? 'fa-bus',
            'photo'    => $dr['photo'] ?? null,
            'desc'     => (string) $dr['description'],
            'perks'    => $perks ?: ['Experienced Driver', 'Verified Yatayat'],
        ];
    }
    // (Only real operator-posted rental vehicles are displayed — no hardcoded demo fleet)
} catch (Throwable $ignored) {}

$user = current_user();
$isPassengerView = ($user && ($user['role'] ?? '') === 'passenger');

$myRentalRequests = [];
if ($isPassengerView) {
    try {
        $myRentalRequests = db_all(
            "SELECT rr.*, o.organization_name, rv.rate_per_day
             FROM rental_requests rr
             LEFT JOIN operators o ON o.id = rr.operator_id
             LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
             WHERE rr.passenger_id = ?
             ORDER BY rr.created_at DESC
             LIMIT 20",
            [$user['id']]
        );
    } catch (Throwable $ignored) {}
}

$pageTitle = 'Rental Services';
if ($isPassengerView) {
    $passengerShell = true;
} else {
    $floatingHeader = true;
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($isPassengerView): ?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Rental Services</span></div>
    <h1>Rental Services</h1>
    <p>Reserve a 4WD Jeep, Microbus, or Bus directly from verified Yatayat operators — with operator driver or self-drive.</p>
</div>
<div class="filter-pills" role="tablist" aria-label="Filter vehicle types" data-filter-group="fleet" style="justify-content:flex-start;margin-bottom:20px">
    <button type="button" class="fpill active" data-filter="all"><i class="fa-solid fa-border-all"></i> All Vehicles</button>
    <button type="button" class="fpill" data-filter="jeep"><i class="fa-solid fa-mountain"></i> 4WD Jeep</button>
    <button type="button" class="fpill" data-filter="micro"><i class="fa-solid fa-van-shuttle"></i> Microbus</button>
    <button type="button" class="fpill" data-filter="bus"><i class="fa-solid fa-bus"></i> Deluxe Bus</button>
    <button type="button" class="fpill" data-filter="coach"><i class="fa-solid fa-crown"></i> Tourist Coach</button>
</div>
<?php else: ?>
<section class="page-hero">
    <span class="why-eyebrow"><i class="fa-solid fa-key"></i> Vehicle Charter &amp; Reserve</span>
    <h1>Rent a Bus, Microbus or <span style="color:var(--brand)">4WD Jeep</span></h1>
    <p>Reserve a full vehicle directly from verified Nepali Yatayat operators for weddings, picnics, pilgrimages, or rural village trips.</p>
    <div class="filter-pills" role="tablist" aria-label="Filter vehicle types" data-filter-group="fleet">
        <button type="button" class="fpill active" data-filter="all"><i class="fa-solid fa-border-all"></i> All Vehicles</button>
        <button type="button" class="fpill" data-filter="jeep"><i class="fa-solid fa-mountain"></i> 4WD Jeep</button>
        <button type="button" class="fpill" data-filter="micro"><i class="fa-solid fa-van-shuttle"></i> Microbus</button>
        <button type="button" class="fpill" data-filter="bus"><i class="fa-solid fa-bus"></i> Deluxe Bus</button>
        <button type="button" class="fpill" data-filter="coach"><i class="fa-solid fa-crown"></i> Tourist Coach</button>
    </div>
</section>
<?php endif; ?>

<?php if (!$fleet): ?>
    <section class="card" style="max-width:640px;margin:0 auto 40px;text-align:center;padding:38px 24px;border-radius:18px">
        <i class="fa-solid fa-key" style="font-size:2rem;color:var(--brand);margin-bottom:10px;display:block"></i>
        <h3 style="margin:0 0 6px">No rental vehicles posted yet</h3>
        <p class="muted" style="margin:0">Verified Yatayat operators can list their 4WD Jeeps, Microbuses, and Buses for charter from their Operator Dashboard.</p>
    </section>
<?php else: ?>
<style>
.rental-list-h {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-width: 940px;
    margin: 0 auto 38px;
}
.rental-card-h {
    display: grid;
    grid-template-columns: 180px minmax(0, 1fr) auto;
    gap: 18px;
    align-items: center;
    background: #fff;
    border: 1px solid #e2ece6;
    border-radius: 16px;
    padding: 14px 18px;
    box-shadow: 0 6px 20px rgba(15, 23, 42, .05);
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
}
.rental-card-h:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px rgba(15, 92, 66, .10);
    border-color: #bfe0ce;
}
.rental-thumb-h {
    width: 180px;
    height: 118px;
    border-radius: 12px;
    object-fit: cover;
    border: 1px solid var(--line);
    display: block;
}
.rental-thumb-placeholder {
    width: 180px;
    height: 118px;
    border-radius: 12px;
    background: linear-gradient(135deg, #eef8f3, #dff1e7);
    color: var(--brand);
    font-size: 2rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #d4e8dc;
}
.rental-mid-h { min-width: 0; }
.rental-mid-h h3 { margin: 0; font-size: 1.05rem; line-height: 1.25; }
.rental-mid-h .rental-desc {
    margin: 4px 0 8px;
    font-size: .83rem;
    color: var(--muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.rental-mid-h .rental-perks {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 0;
}
.rental-mid-h .rental-perks span {
    font-size: .74rem;
    padding: 3px 9px;
}
.rental-end-h {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    justify-content: center;
    gap: 8px;
    padding-left: 18px;
    border-left: 1px solid var(--line);
    min-width: 158px;
    text-align: right;
}
.rental-end-h .rental-price { font-size: 1.18rem; line-height: 1.15; }
@media (max-width: 720px) {
    .rental-card-h { grid-template-columns: 1fr; gap: 12px; }
    .rental-thumb-h, .rental-thumb-placeholder { width: 100%; height: 155px; }
    .rental-end-h {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        padding: 10px 0 0;
        border-left: 0;
        border-top: 1px solid var(--line);
        text-align: left;
    }
}
</style>
<section class="rental-list-h" data-filter-list="fleet">
    <?php foreach ($fleet as $v):
        $minDayRate = min((int) $v['rate'], (int) $v['self_rate']);
        $minHrRate  = min((int) $v['rate_hr'], (int) $v['self_rate_hr']);
    ?>
        <article class="rental-card-h" data-cat="<?= e($v['cat']) ?>">
            <div>
                <?php if (!empty($v['photo'])): ?>
                    <img class="rental-thumb-h" src="<?= e(url($v['photo'])) ?>" alt="<?= e($v['name']) ?>">
                <?php else: ?>
                    <div class="rental-thumb-placeholder"><i class="fa-solid <?= e($v['icon']) ?>"></i></div>
                <?php endif; ?>
            </div>

            <div class="rental-mid-h">
                <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:3px">
                    <h3><?= e($v['name']) ?></h3>
                    <span class="why-tag" style="font-size:.72rem;padding:2px 9px"><?= e($v['tag']) ?></span>
                </div>
                <?php if (!empty($v['op_name'])): ?>
                    <div style="font-size:.78rem;color:var(--brand-dark);font-weight:600;margin-bottom:3px"><i class="fa-solid fa-bus"></i> <?= e($v['op_name']) ?></div>
                <?php endif; ?>
                <p class="rental-desc"><?= e($v['desc']) ?></p>
                <div class="rental-perks">
                    <span><i class="fa-solid fa-users"></i> <?= e($v['seats']) ?></span>
                    <span><i class="fa-solid fa-id-card"></i> <?= e(($v['drive_opt'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : (($v['drive_opt'] ?? 'with_driver') === 'both' ? 'Self-Drive / With Driver' : 'With Driver')) ?></span>
                    <?php foreach ($v['perks'] as $pk): ?>
                        <span><i class="fa-solid fa-check"></i> <?= e($pk) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="rental-end-h">
                <div>
                    <small class="muted" style="font-size:.74rem">Starting rate</small>
                    <div class="rental-price">NPR <?= number_format($minDayRate) ?><span>/day</span></div>
                    <small class="muted" style="font-size:.74rem">or NPR <?= number_format($minHrRate) ?>/hr</small>
                </div>
                <?php if ($isPassengerView): ?>
                    <button type="button" class="btn btn-solid-pill btn-sm"
                        data-open-rental
                        data-rental-id="<?= (int) ($v['id'] ?? 0) ?>"
                        data-operator-id="<?= (int) ($v['op_id'] ?? 0) ?>"
                        data-operator-name="<?= e($v['op_name'] ?? '') ?>"
                        data-drive-opt="<?= e($v['drive_opt'] ?? 'with_driver') ?>"
                        data-vehicle="<?= e($v['name']) ?>"
                        data-rate="<?= (int) $v['rate'] ?>"
                        data-rate-hr="<?= (int) $v['rate_hr'] ?>"
                        data-self-rate="<?= (int) $v['self_rate'] ?>"
                        data-self-rate-hr="<?= (int) $v['self_rate_hr'] ?>">
                        Reserve <i class="fa-solid fa-arrow-right"></i>
                    </button>
                <?php elseif (!$user): ?>
                    <a class="btn btn-solid-pill btn-sm" href="<?= e(url('login.php?next=rentals.php')) ?>" style="text-decoration:none">
                        Reserve <i class="fa-solid fa-arrow-right"></i>
                    </a>
                <?php else: ?>
                    <span class="tag" style="background:#f8fafc;color:#64748b;border:1px solid #e2e8f0">Passengers only</span>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($isPassengerView && $myRentalRequests): ?>
<section class="card" id="my-rental-requests" style="margin-top:24px">
    <h2>My Rental Requests (<?= count($myRentalRequests) ?>)</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Vehicle &amp; Operator</th>
                    <th>Driver Option</th>
                    <th>Trip &amp; Date</th>
                    <th>Est. Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Bill</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($myRentalRequests as $mr): ?>
                <tr>
                    <td>
                        <strong><?= e($mr['vehicle_type']) ?></strong><br>
                        <small class="muted"><?= e($mr['organization_name'] ?: 'Gantabya Partner') ?></small>
                    </td>
                    <td><span class="tag"><?= e(($mr['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver') ?></span></td>
                    <td>
                        <?php
                            $rD = (int) ($mr['days'] ?? 0);
                            $rH = (int) ($mr['hours'] ?? 0);
                            if ($rD === 0 && $rH === 0) {
                                $rD = max(1, (int) ($mr['duration_value'] ?? 1));
                            }
                            $dp = [];
                            if ($rD > 0) $dp[] = $rD . ' day' . ($rD > 1 ? 's' : '');
                            if ($rH > 0) $dp[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
                            $totAmt = (float) ($mr['total_amount'] > 0 ? $mr['total_amount'] : ($rD * (int) ($mr['rate_per_day'] ?? 0)));
                            $pSt = $mr['payment_status'] ?? 'unpaid';
                        ?>
                        <?= e($mr['pickup']) ?> → <?= e($mr['destination']) ?><br>
                        <small class="muted"><?= e(fmt_date($mr['travel_date'])) ?> · <?= e(implode(', ', $dp)) ?></small>
                    </td>
                    <td>
                        <strong><?= e(npr($totAmt)) ?></strong>
                    </td>
                    <td>
                        <?php if ($pSt === 'paid'): ?>
                            <span class="badge badge-ok" style="font-weight:700"><i class="fa-solid fa-circle-check"></i> Paid</span>
                        <?php elseif ($pSt === 'partial'):
                            $remDue = max(0, round($totAmt - (float) ($mr['paid_amount'] ?? 0), 2));
                        ?>
                            <small style="color:#0369a1;font-weight:700;display:block">Advance Paid: <?= e(npr((float) $mr['paid_amount'])) ?></small>
                            <a href="<?= e(url('rental_payment.php?id=' . (int) $mr['id'] . '&mode=remaining')) ?>" style="display:inline-block;margin-top:4px;font-size:.78rem;color:var(--brand);font-weight:700;text-decoration:none"><i class="fa-solid fa-wallet"></i> Pay Remaining (<?= e(npr($remDue)) ?>) →</a>
                        <?php else: ?>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('rental_payment.php?id=' . (int) $mr['id'])) ?>" style="text-decoration:none"><i class="fa-solid fa-wallet"></i> Pay Now</a>
                        <?php endif; ?>
                    </td>
                    <td><?= status_badge($mr['status'] ?? 'pending') ?></td>
                    <td>
                        <?php if (in_array($pSt, ['paid', 'partial'], true)): ?>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('rental_bill.php?id=' . (int) $mr['id'])) ?>" style="text-decoration:none"><i class="fa-solid fa-file-invoice"></i> View / Download Bill</a>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<!-- Interactive Rental Reservation Modal (Wide Horizontal Rounded Dialog) -->
<div class="gg-modal" id="rentalModal" hidden aria-modal="true" role="dialog" aria-labelledby="rentalModalTitle">
    <div class="gg-modal-backdrop" data-close-modal></div>
    <div class="gg-modal-box" style="max-width:840px;width:94%;border-radius:24px;padding:0;overflow:hidden;box-shadow:0 28px 70px rgba(15,23,42,.28);border:1px solid #e2e8f0">
        <div class="row between" style="padding:18px 26px;background:#f7fbf8;border-bottom:1px solid #e2ede6;gap:12px">
            <div class="row" style="gap:12px">
                <span style="width:40px;height:40px;border-radius:12px;background:#e6f4ec;color:var(--brand-dark);display:inline-flex;align-items:center;justify-content:center;font-size:1.05rem"><i class="fa-solid fa-key"></i></span>
                <div>
                    <h2 id="rentalModalTitle" style="margin:0;font-size:1.15rem;line-height:1.2">Request Vehicle Rental</h2>
                    <div class="hint" style="margin-top:2px">Choose driver preference &amp; trip details — your request goes directly to the operator.</div>
                </div>
            </div>
            <button type="button" data-close-modal aria-label="Close" style="width:34px;height:34px;border-radius:50%;border:1px solid #d7e3dc;background:#fff;color:#475569;font-size:1.15rem;cursor:pointer;display:inline-flex;align-items:center;justify-content:center">&times;</button>
        </div>

        <form method="post" action="<?= e(url('rentals.php')) ?>" data-rental-form data-rental-promos="<?= e(json_encode(active_promo_codes())) ?>" data-used-promos="<?= e(json_encode(passenger_used_promo_codes())) ?>" style="padding:20px 26px 22px">
            <?= csrf_field() ?>
            <input type="hidden" id="r_rental_id" name="rental_vehicle_id" value="0">
            <input type="hidden" id="r_promo_hidden" name="promo_code" value="">
            <div id="r_op_note" class="alert alert-info" style="display:none;font-size:.84rem;margin-bottom:14px;border-radius:12px"></div>

            <div class="grid grid-2" style="gap:14px;margin-bottom:4px">
                <div class="field">
                    <label for="r_vehicle">Selected Vehicle</label>
                    <input type="text" id="r_vehicle" name="vehicle_type" readonly required>
                </div>
                <div class="field">
                    <label>Driver Option</label>
                    <div class="radio-cards" style="margin:0">
                        <label id="r_opt_driver_lbl"><input type="radio" id="r_opt_driver" name="drive_option" value="with_driver" checked> <span>With Driver <small id="r_driver_price_tag" style="display:block;font-size:.73rem;color:#5c7065;font-weight:600"></small></span></label>
                        <label id="r_opt_self_lbl"><input type="radio" id="r_opt_self" name="drive_option" value="self_drive"> <span>Self-Drive <small id="r_self_price_tag" style="display:block;font-size:.73rem;color:#5c7065;font-weight:600"></small></span></label>
                    </div>
                </div>
            </div>

            <div class="grid grid-3" style="gap:14px;margin-bottom:4px">
                <div class="field">
                    <label for="r_name">Your Name</label>
                    <input type="text" id="r_name" name="full_name" required maxlength="120" value="<?= e($user['full_name'] ?? '') ?>" placeholder="Full name">
                </div>
                <div class="field">
                    <label for="r_phone">Mobile Number</label>
                    <input type="tel" id="r_phone" name="phone" required inputmode="numeric" value="<?= e($user['phone'] ?? '') ?>" placeholder="98XXXXXXXX">
                </div>
                <div class="field">
                    <label for="r_date">Start Date</label>
                    <input type="date" id="r_date" name="travel_date" required min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
                </div>
            </div>

            <div class="grid grid-4" style="gap:14px;margin-bottom:4px">
                <div class="field">
                    <label for="r_pickup" style="display:flex;justify-content:space-between;align-items:center;gap:6px">
                        <span>Pickup Location</span>
                        <button type="button" class="link-btn" style="font-size:.74rem;font-weight:700;color:var(--brand)" onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#r_pickup',toInput:'#r_dest',startMode:'A'})"><i class="fa-solid fa-map-pin"></i> Pick on Map</button>
                    </label>
                    <input type="text" id="r_pickup" name="pickup" required maxlength="100" placeholder="e.g. Kathmandu">
                </div>
                <div class="field">
                    <label for="r_dest" style="display:flex;justify-content:space-between;align-items:center;gap:6px">
                        <span>Destination</span>
                        <button type="button" class="link-btn" style="font-size:.74rem;font-weight:700;color:#dc2626" onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#r_pickup',toInput:'#r_dest',startMode:'B'})"><i class="fa-solid fa-location-dot"></i> Map</button>
                    </label>
                    <input type="text" id="r_dest" name="destination" required maxlength="100" placeholder="e.g. Gorkha / Pokhara">
                </div>
                <div class="field">
                    <label for="r_days">Days</label>
                    <input type="number" id="r_days" name="days" required min="0" max="30" value="1">
                </div>
                <div class="field">
                    <label for="r_hours">Hours</label>
                    <input type="number" id="r_hours" name="hours" required min="0" max="23" value="0">
                </div>
            </div>
            <?php if (empty($GLOBALS['__gg_geoapify_assets'])): $GLOBALS['__gg_geoapify_assets'] = true; ?>
                <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
                <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
                <script src="<?= e(url('assets/js/geoapify-route.js')) ?>"></script>
            <?php endif; ?>

            <div class="grid grid-2" style="gap:14px;margin-bottom:14px;align-items:start">
                <div class="field" style="margin:0">
                    <label for="r_notes">Trip Notes <span class="hint">(optional)</span></label>
                    <input type="text" id="r_notes" name="notes" maxlength="500" placeholder="Wedding, picnic, luggage, etc.">
                </div>
                <div class="field" style="margin:0">
                    <label for="r_promo_input"><i class="fa-solid fa-tags" style="color:var(--brand)"></i> Have a Promo Code?</label>
                    <div class="row" style="gap:6px;flex-wrap:nowrap">
                        <input type="text" id="r_promo_input" maxlength="40" placeholder="Enter promo code" autocomplete="off" style="flex:1;text-transform:uppercase;font-family:ui-monospace,monospace;font-weight:700">
                        <button type="button" id="r_promo_apply" class="btn btn-sm btn-primary" style="padding:8px 14px;border-radius:10px">Apply</button>
                        <button type="button" id="r_promo_remove" class="btn btn-sm" style="display:none;padding:8px 10px;border-radius:10px;color:#b91c1c" title="Remove promo">&times;</button>
                    </div>
                    <small id="r_promo_msg" style="display:none;font-weight:600;margin-top:4px"></small>
                </div>
            </div>

            <div class="row between" style="padding-top:14px;border-top:1px solid #e8efea;gap:12px;flex-wrap:wrap;align-items:center">
                <div>
                    <small class="muted" style="display:block">Estimated Rental Total</small>
                    <div id="r_discount_line" style="display:none;font-size:.8rem;color:#15803d;font-weight:700"></div>
                    <strong id="r_estimate" style="font-size:1.25rem;color:var(--brand-dark)">NPR 0</strong>
                </div>
                <div class="row" style="gap:10px">
                    <button type="button" class="btn" data-close-modal>Cancel</button>
                    <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px"><i class="fa-regular fa-paper-plane"></i> Send Rental Request</button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
