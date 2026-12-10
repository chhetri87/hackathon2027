<?php
/**
 * Operator Rental Services:
 *  - Post & manage rental vehicles (4WD Jeep, Microbus, Deluxe Bus, Tourist Coach) with photo & daily rate.
 *  - Receive and Approve / Decline passenger rental requests submitted specifically for this operator's vehicles.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

// Auto-create tables & columns on existing DBs
db()->exec("CREATE TABLE IF NOT EXISTS rental_vehicles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operator_id INT UNSIGNED NOT NULL,
    category ENUM('jeep','micro','bus','coach') NOT NULL DEFAULT 'jeep',
    vehicle_name VARCHAR(120) NOT NULL,
    tag_label VARCHAR(50) NULL,
    seats TINYINT UNSIGNED NOT NULL DEFAULT 7,
    rate_per_day INT UNSIGNED NOT NULL,
    description TEXT NOT NULL,
    perks VARCHAR(255) NULL,
    photo VARCHAR(255) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    KEY idx_rv_op (operator_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

db()->exec("CREATE TABLE IF NOT EXISTS rental_requests (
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
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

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

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_rental') {
        $rentQ = operator_module_quota($opId, 'rental');
        if ($rentQ['remaining'] <= 0) {
            flash('warn', 'Your first ' . OPERATOR_FREE_VEHICLES . ' rental vehicles are free. Pay ' . npr(VEHICLE_SLOT_MONTHLY_FEE) . '/month per additional rental vehicle to unlock a new slot.');
            redirect('operator/vehicle_slot_payment.php?module=rental');
        }
        $name      = mb_substr(trim(input('vehicle_name')), 0, 120);
        $cat       = in_array(input('category'), ['jeep', 'micro', 'bus', 'coach'], true) ? input('category') : 'jeep';
        $driveOpt  = in_array(input('drive_option'), ['with_driver', 'self_drive', 'both'], true) ? input('drive_option') : 'with_driver';
        $tag       = mb_substr(trim(input('tag_label')), 0, 50);
        $seats     = max(4, min(60, input_int('seats', 7)));
        $rate      = max(500, min(500000, input_int('rate_per_day', 8000)));
        $rateHr    = input_int('rate_per_hour', 0);
        if ($rateHr < 100) {
            $rateHr = (int) round($rate / 8);
        }
        $selfRate   = input_int('self_drive_rate_per_day', 0);
        if ($selfRate < 500) {
            $selfRate = (int) max(500, round(($rate * 0.8) / 50) * 50);
        }
        $selfRateHr = input_int('self_drive_rate_per_hour', 0);
        if ($selfRateHr < 100) {
            $selfRateHr = (int) max(100, round($selfRate / 8));
        }
        $perks     = mb_substr(trim(input('perks')), 0, 255);
        $desc  = mb_substr(trim(input('description')), 0, 1500);

        $photoPath = null;
        if (!empty($_FILES['photo']['name']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['photo'];
            if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 3 * 1024 * 1024) {
                flash('error', 'Vehicle photo must be under 3 MB.');
                redirect('operator/rentals.php');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($f['tmp_name']);
            $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($map[$mime])) {
                flash('error', 'Vehicle photo must be PNG, JPG, or WEBP.');
                redirect('operator/rentals.php');
            }
            $dir = __DIR__ . '/../assets/uploads/rentals';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $fname = 'rent_' . $opId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
            if (move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
                $photoPath = 'assets/uploads/rentals/' . $fname;
            }
        }

        if (mb_strlen($name) < 3) {
            flash('error', 'Enter a vehicle name (at least 3 characters).');
        } elseif (mb_strlen($desc) < 10) {
            flash('error', 'Enter a short description of the rental vehicle.');
        } else {
            db_exec(
                'INSERT INTO rental_vehicles (operator_id, category, drive_option, vehicle_name, tag_label, seats, rate_per_day, rate_per_hour, self_drive_rate_per_day, self_drive_rate_per_hour, description, perks, photo, active, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)',
                [$opId, $cat, $driveOpt, $name, $tag ?: null, $seats, $rate, $rateHr, $selfRate, $selfRateHr, $desc, $perks ?: null, $photoPath, now()]
            );
            audit('rental_vehicle_added', 'rental', (int) db()->lastInsertId(), "{$name} (NPR {$rate}/day)");
            flash('success', "Posted {$name} to Rental Service! Passengers can now reserve it directly from you.");
        }
    } elseif ($action === 'edit_rental') {
        $vid      = input_int('vehicle_id');
        $existing = db_one('SELECT * FROM rental_vehicles WHERE id = ? AND operator_id = ?', [$vid, $opId]);
        $name     = mb_substr(trim(input('vehicle_name')), 0, 120);
        $cat      = in_array(input('category'), ['jeep', 'micro', 'bus', 'coach'], true) ? input('category') : 'jeep';
        $driveOpt = in_array(input('drive_option'), ['with_driver', 'self_drive', 'both'], true) ? input('drive_option') : 'with_driver';
        $tag      = mb_substr(trim(input('tag_label')), 0, 50);
        $seats    = max(4, min(60, input_int('seats', 7)));
        $rate     = max(500, min(500000, input_int('rate_per_day', 8000)));
        $rateHr   = input_int('rate_per_hour', 0);
        if ($rateHr < 100) {
            $rateHr = (int) round($rate / 8);
        }
        $selfRate   = input_int('self_drive_rate_per_day', 0);
        if ($selfRate < 500) {
            $selfRate = (int) max(500, round(($rate * 0.8) / 50) * 50);
        }
        $selfRateHr = input_int('self_drive_rate_per_hour', 0);
        if ($selfRateHr < 100) {
            $selfRateHr = (int) max(100, round($selfRate / 8));
        }
        $perks    = mb_substr(trim(input('perks')), 0, 255);
        $desc     = mb_substr(trim(input('description')), 0, 1500);

        if (!$existing) {
            flash('error', 'Rental vehicle not found.');
        } elseif (mb_strlen($name) < 3) {
            flash('error', 'Enter a vehicle name (at least 3 characters).');
        } elseif (mb_strlen($desc) < 10) {
            flash('error', 'Enter a short description of the rental vehicle.');
        } else {
            $photoPath = $existing['photo'] ?? null;
            if (!empty($_FILES['photo']['name']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $f = $_FILES['photo'];
                if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 3 * 1024 * 1024) {
                    flash('error', 'Vehicle photo must be under 3 MB.');
                    redirect('operator/rentals.php?edit=' . $vid);
                }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = (string) $finfo->file($f['tmp_name']);
                $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
                if (!isset($map[$mime])) {
                    flash('error', 'Vehicle photo must be PNG, JPG, or WEBP.');
                    redirect('operator/rentals.php?edit=' . $vid);
                }
                $dir = __DIR__ . '/../assets/uploads/rentals';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $fname = 'rent_' . $opId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
                if (move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
                    $photoPath = 'assets/uploads/rentals/' . $fname;
                }
            }
            db_exec(
                'UPDATE rental_vehicles
                 SET category = ?, drive_option = ?, vehicle_name = ?, tag_label = ?, seats = ?, rate_per_day = ?, rate_per_hour = ?, self_drive_rate_per_day = ?, self_drive_rate_per_hour = ?, description = ?, perks = ?, photo = ?
                 WHERE id = ? AND operator_id = ?',
                [$cat, $driveOpt, $name, $tag ?: null, $seats, $rate, $rateHr, $selfRate, $selfRateHr, $desc, $perks ?: null, $photoPath, $vid, $opId]
            );
            audit('rental_vehicle_updated', 'rental', $vid, "{$name} (NPR {$rate}/day)");
            flash('success', "Updated rental vehicle {$name}!");
        }
    } elseif ($action === 'toggle_rental') {
        $vid = input_int('vehicle_id');
        $v = db_one('SELECT id, vehicle_name, active FROM rental_vehicles WHERE id = ? AND operator_id = ?', [$vid, $opId]);
        if ($v) {
            $next = $v['active'] ? 0 : 1;
            db_exec('UPDATE rental_vehicles SET active = ? WHERE id = ?', [$next, $vid]);
            flash('success', $v['vehicle_name'] . ($next ? ' is now visible on Rental Service.' : ' hidden from Rental Service.'));
        }
    } elseif ($action === 'delete_rental') {
        $vid = input_int('vehicle_id');
        $v = db_one('SELECT id, vehicle_name FROM rental_vehicles WHERE id = ? AND operator_id = ?', [$vid, $opId]);
        if ($v) {
            db_exec('DELETE FROM rental_vehicles WHERE id = ? AND operator_id = ?', [$vid, $opId]);
            flash('success', "Deleted rental listing {$v['vehicle_name']}.");
        }
    } elseif ($action === 'request_decision') {
        $reqId    = input_int('request_id');
        $decision = input('decision') === 'approved' ? 'approved' : 'rejected';
        $rq = db_one('SELECT * FROM rental_requests WHERE id = ? AND operator_id = ?', [$reqId, $opId]);
        if ($rq) {
            db_exec('UPDATE rental_requests SET status = ? WHERE id = ?', [$decision, $reqId]);
            if (!empty($rq['passenger_id'])) {
                notify(
                    (int) $rq['passenger_id'],
                    'Rental request ' . $decision,
                    "{$op['organization_name']} {$decision} your rental request for {$rq['vehicle_type']} ({$rq['pickup']} → {$rq['destination']}).",
                    'rentals.php'
                );
            }
            audit('rental_request_' . $decision, 'rental', $reqId, "{$rq['vehicle_type']} ({$rq['full_name']})");
            flash('success', "Rental request from {$rq['full_name']} marked as {$decision}.");
        }
    }
    redirect('operator/rentals.php');
}

$myRentals = db_all('SELECT * FROM rental_vehicles WHERE operator_id = ? ORDER BY active DESC, id DESC', [$opId]);
$editRentalId = input_int('edit');
$editRental = null;
if ($editRentalId > 0) {
    foreach ($myRentals as $mrRow) {
        if ((int) $mrRow['id'] === $editRentalId) {
            $editRental = $mrRow;
            break;
        }
    }
}
$requests  = db_all(
    'SELECT rr.*, rv.rate_per_day
     FROM rental_requests rr
     LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
     WHERE rr.operator_id = ?
     ORDER BY FIELD(rr.status, "pending", "approved", "rejected"), rr.created_at DESC
     LIMIT 60',
    [$opId]
);

$rentalQuota = operator_module_quota($opId, 'rental');
$catLabels = ['jeep' => '4WD Jeep', 'micro' => 'Microbus', 'bus' => 'Deluxe Bus', 'coach' => 'Tourist Coach'];
$driveLabels = ['with_driver' => 'With Driver', 'self_drive' => 'Self-Drive', 'both' => 'Self-Drive / With Driver'];
$pageTitle     = 'Rental Services';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-bus"></i> <span>/</span> <span>Rental Services</span></div>
    <h1>Rental Services &amp; Requests</h1>
    <p>Post vehicles available for private charter/rental. When passengers reserve your vehicle on the Rental Service page, their request arrives directly here.</p>
</div>

<!-- Top Horizontal Form: Post / Edit a Rental Vehicle -->
<section class="card" style="margin-bottom:20px">
    <div class="row between" style="margin-bottom:12px;flex-wrap:wrap;gap:10px;align-items:center">
        <div>
            <h2 style="margin:0"><?= $editRental ? 'Edit Rental Vehicle: ' . e($editRental['vehicle_name']) : 'Post a Rental Vehicle' ?></h2>
            <small class="muted">
                Rental slots: <strong><?= $rentalQuota['used'] ?> / <?= $rentalQuota['max_allowed'] ?></strong>
                (<?= $rentalQuota['free_limit'] ?> Free<?= $rentalQuota['paid_slots'] > 0 ? (' + ' . $rentalQuota['paid_slots'] . ' Paid Monthly') : '' ?>)
                <?php if (!empty($rentalQuota['pending_approval'])): ?>
                    · <strong style="color:#b45309"><?= (int) $rentalQuota['pending_approval'] ?> awaiting SuperAdmin approval</strong>
                <?php endif; ?>
                · Extra rentals: <strong><?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month each</strong>
            </small>
        </div>
        <?php if ($editRental): ?>
            <a class="btn btn-sm" href="<?= e(url('operator/rentals.php')) ?>" style="text-decoration:none">Cancel Edit</a>
        <?php else: ?>
            <a class="btn btn-sm" href="<?= e(url('operator/vehicle_slot_payment.php?module=rental')) ?>" style="text-decoration:none;border-color:#fde68a;background:#fffbeb;color:#92400e;font-weight:600">
                <i class="fa-solid fa-crown"></i> Monthly Package (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/mo)
            </a>
        <?php endif; ?>
    </div>
    <?php if (!$editRental && $rentalQuota['remaining'] <= 0): ?>
        <div style="background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%);border:1px solid #fcd34d;border-radius:14px;padding:18px 20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-weight:800;color:#78350f;margin-bottom:3px"><i class="fa-solid fa-lock"></i> Free Rental Limit Reached (<?= $rentalQuota['used'] ?> / <?= $rentalQuota['max_allowed'] ?> Used)</div>
                <small style="color:#92400e">Your first <?= OPERATOR_FREE_VEHICLES ?> rental vehicles are free. Pay <?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month per extra rental listing via Khalti (approved by SuperAdmin).</small>
            </div>
            <a class="btn btn-primary" href="<?= e(url('operator/vehicle_slot_payment.php?module=rental')) ?>" style="text-decoration:none;border-radius:11px;background:#5c2d91;border-color:#5c2d91;white-space:nowrap">
                <i class="fa-solid fa-wallet"></i> Pay <?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?> / Month →
            </a>
        </div>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editRental ? 'edit_rental' : 'add_rental' ?>">
        <?php if ($editRental): ?>
            <input type="hidden" name="vehicle_id" value="<?= (int) $editRental['id'] ?>">
        <?php endif; ?>

        <div class="grid grid-4">
            <div class="field">
                <label for="vehicle_name">Vehicle name</label>
                <input type="text" id="vehicle_name" name="vehicle_name" required maxlength="120" value="<?= e($editRental['vehicle_name'] ?? '') ?>" placeholder="e.g. Mahindra Scorpio 4WD">
            </div>
            <div class="field">
                <label for="category">Category</label>
                <?php $curCat = $editRental['category'] ?? 'jeep'; ?>
                <select id="category" name="category">
                    <option value="jeep" <?= $curCat === 'jeep' ? 'selected' : '' ?>>4WD Jeep</option>
                    <option value="micro" <?= $curCat === 'micro' ? 'selected' : '' ?>>Microbus</option>
                    <option value="bus" <?= $curCat === 'bus' ? 'selected' : '' ?>>Deluxe Bus</option>
                    <option value="coach" <?= $curCat === 'coach' ? 'selected' : '' ?>>Tourist Coach</option>
                </select>
            </div>
            <div class="field">
                <label for="seats">Seats</label>
                <input type="number" id="seats" name="seats" required min="4" max="60" value="<?= e((string) ($editRental['seats'] ?? 7)) ?>">
            </div>
            <div class="field">
                <label for="rate_per_day">With-Driver rate/day (NPR)</label>
                <input type="number" id="rate_per_day" name="rate_per_day" required min="500" max="500000" value="<?= e((string) ($editRental['rate_per_day'] ?? 8500)) ?>">
            </div>
        </div>

        <?php
        $defSelfDay = isset($editRental['self_drive_rate_per_day']) && $editRental['self_drive_rate_per_day']
            ? (int) $editRental['self_drive_rate_per_day']
            : (isset($editRental['rate_per_day']) ? (int) max(500, round(($editRental['rate_per_day'] * 0.8) / 50) * 50) : 6800);
        $defSelfHr = isset($editRental['self_drive_rate_per_hour']) && $editRental['self_drive_rate_per_hour']
            ? (int) $editRental['self_drive_rate_per_hour']
            : (int) max(100, round($defSelfDay / 8));
        ?>
        <div class="grid grid-4">
            <div class="field">
                <label for="rate_per_hour">With-Driver rate/hr (NPR)</label>
                <input type="number" id="rate_per_hour" name="rate_per_hour" min="100" max="100000" value="<?= e((string) ($editRental['rate_per_hour'] ?? (isset($editRental['rate_per_day']) ? round($editRental['rate_per_day'] / 8) : 1200))) ?>" placeholder="e.g. 1200">
            </div>
            <div class="field">
                <label for="self_drive_rate_per_day">Self-Drive rate/day (NPR)</label>
                <input type="number" id="self_drive_rate_per_day" name="self_drive_rate_per_day" min="500" max="500000" value="<?= e((string) $defSelfDay) ?>" placeholder="e.g. 6800">
            </div>
            <div class="field">
                <label for="self_drive_rate_per_hour">Self-Drive rate/hr (NPR)</label>
                <input type="number" id="self_drive_rate_per_hour" name="self_drive_rate_per_hour" min="100" max="100000" value="<?= e((string) $defSelfHr) ?>" placeholder="e.g. 850">
            </div>
            <div class="field">
                <label for="drive_option">Driver option</label>
                <?php $curDrive = $editRental['drive_option'] ?? 'both'; ?>
                <select id="drive_option" name="drive_option">
                    <option value="both" <?= $curDrive === 'both' ? 'selected' : '' ?>>Both (Self-Drive or With Driver)</option>
                    <option value="with_driver" <?= $curDrive === 'with_driver' ? 'selected' : '' ?>>With Operator Driver</option>
                    <option value="self_drive" <?= $curDrive === 'self_drive' ? 'selected' : '' ?>>Self-Drive Only</option>
                </select>
            </div>
        </div>

        <div class="grid grid-2">
            <div class="field">
                <label for="tag_label">Highlight tag <span class="hint">(optional)</span></label>
                <input type="text" id="tag_label" name="tag_label" maxlength="50" value="<?= e($editRental['tag_label'] ?? '') ?>" placeholder="e.g. Hill & Off-Road, Wedding Special">
            </div>
            <div class="field">
                <label for="photo">Vehicle photo <span class="hint">(<?= $editRental && !empty($editRental['photo']) ? 'optional to replace' : 'PNG/JPG/WEBP, max 3 MB' ?>)</span></label>
                <label class="file-picker-box" for="photo"><i class="fa-solid fa-camera"></i> <span data-file-name="photo"><?= $editRental && !empty($editRental['photo']) ? 'Replace vehicle photo' : 'Upload vehicle photo' ?></span></label>
                <input type="file" id="photo" name="photo" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file>
            </div>
        </div>

        <div class="grid grid-2">
            <div class="field" style="margin-bottom:0">
                <label for="perks">Features / Perks <span class="hint">(comma-separated)</span></label>
                <input type="text" id="perks" name="perks" maxlength="255" value="<?= e($editRental['perks'] ?? '') ?>" placeholder="4x4 Drive, Experienced Hill Driver, Roof Carrier">
            </div>
            <div class="field" style="margin-bottom:0">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" required minlength="10" maxlength="1500" value="<?= e($editRental['description'] ?? '') ?>" placeholder="Suitable routes, luggage space, and driver experience...">
            </div>
        </div>

        <div class="row" style="justify-content:flex-end;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid var(--line)">
            <?php if ($editRental): ?>
                <a class="btn" href="<?= e(url('operator/rentals.php')) ?>" style="text-decoration:none">Cancel</a>
            <?php endif; ?>
            <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px"><i class="fa-solid <?= $editRental ? 'fa-check' : 'fa-plus' ?>"></i> <?= $editRental ? 'Save Rental Changes' : 'Publish Rental Vehicle' ?></button>
        </div>
    </form>
    <?php endif; ?>
</section>

<!-- Incoming Passenger Rental Requests for This Operator -->
<section class="card" style="margin-bottom:20px">
    <h2>Incoming Rental Requests (<?= count($requests) ?>)</h2>
    <?php if (!$requests): ?>
        <div class="empty" style="padding:20px 8px"><p>No rental requests received for your vehicles yet.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Passenger</th>
                        <th>Vehicle &amp; Trip</th>
                        <th>Date &amp; Days</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $rq): ?>
                    <tr>
                        <td>
                            <strong><?= e($rq['full_name']) ?></strong><br>
                            <a href="tel:<?= e($rq['phone']) ?>" style="font-size:.84rem;color:var(--brand);text-decoration:none;font-weight:600"><i class="fa-solid fa-phone"></i> <?= e($rq['phone']) ?></a>
                        </td>
                        <td>
                            <strong><?= e($rq['vehicle_type']) ?></strong>
                            <span class="tag" style="margin-left:4px;font-size:.74rem"><?= e($driveLabels[$rq['drive_option'] ?? 'with_driver'] ?? 'With Driver') ?></span><br>
                            <small class="muted"><?= e($rq['pickup']) ?> → <?= e($rq['destination']) ?></small>
                            <?php if (!empty($rq['notes'])): ?>
                                <div style="font-size:.8rem;color:#475569;margin-top:2px">Note: <?= e($rq['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                                $rD = (int) ($rq['days'] ?? 0);
                                $rH = (int) ($rq['hours'] ?? 0);
                                if ($rD === 0 && $rH === 0) {
                                    $rD = max(1, (int) ($rq['duration_value'] ?? 1));
                                }
                                $dp = [];
                                if ($rD > 0) $dp[] = $rD . ' day' . ($rD > 1 ? 's' : '');
                                if ($rH > 0) $dp[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
                                $tot   = (float) ($rq['total_amount'] > 0 ? $rq['total_amount'] : ($rD * (int) ($rq['rate_per_day'] ?? 0)));
                                $pStat = $rq['payment_status'] ?? 'unpaid';
                            ?>
                            <?= e(fmt_date($rq['travel_date'])) ?><br>
                            <small class="muted"><?= e(implode(', ', $dp)) ?> · Total <strong><?= e(npr($tot)) ?></strong></small><br>
                            <?php if ($pStat === 'paid'): ?>
                                <span class="badge badge-approved" style="font-size:.7rem">Full Paid (<?= e(strtoupper((string) ($rq['payment_method'] ?: 'Khalti'))) ?>)</span>
                            <?php elseif ($pStat === 'partial'): ?>
                                <span class="badge" style="background:#e0f2fe;color:#0369a1;font-size:.7rem">Advance Paid: <?= e(npr((float) $rq['paid_amount'])) ?></span>
                            <?php else: ?>
                                <small class="muted">Unpaid</small>
                            <?php endif; ?>
                        </td>
                        <td><?= status_badge($rq['status']) ?></td>
                        <td>
                            <?php if ($rq['status'] === 'pending'): ?>
                                <div class="row" style="gap:6px">
                                    <form method="post" style="margin:0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="request_decision">
                                        <input type="hidden" name="request_id" value="<?= (int) $rq['id'] ?>">
                                        <input type="hidden" name="decision" value="approved">
                                        <button class="btn btn-sm btn-primary" type="submit">Approve</button>
                                    </form>
                                    <form method="post" style="margin:0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="request_decision">
                                        <input type="hidden" name="request_id" value="<?= (int) $rq['id'] ?>">
                                        <input type="hidden" name="decision" value="rejected">
                                        <button class="btn btn-sm" type="submit" style="color:#b91c1c;border-color:#fecaca">Decline</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <small class="muted"><?= e(fmt_datetime($rq['created_at'])) ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- My Posted Rental Vehicles -->
<section class="card">
    <h2>My Posted Rental Vehicles (<?= count($myRentals) ?>)</h2>
    <?php if (!$myRentals): ?>
        <div class="empty" style="padding:20px 8px"><p>You have not posted any rental vehicles yet. Use the form above to publish your first vehicle.</p></div>
    <?php else: ?>
        <div class="grid grid-3" style="gap:16px">
            <?php foreach ($myRentals as $rv): ?>
                <article class="summary-box" style="margin:0;background:#fff;display:flex;flex-direction:column">
                    <?php if (!empty($rv['photo'])): ?>
                        <img src="<?= e(url($rv['photo'])) ?>" alt="<?= e($rv['vehicle_name']) ?>" style="width:100%;height:140px;object-fit:cover;border-radius:10px;border:1px solid var(--line);margin-bottom:10px">
                    <?php endif; ?>
                    <div class="row between" style="gap:6px;margin-bottom:4px">
                        <strong><?= e($rv['vehicle_name']) ?></strong>
                        <span class="badge <?= $rv['active'] ? 'badge-approved' : 'badge-expired' ?>"><?= $rv['active'] ? 'Active' : 'Hidden' ?></span>
                    </div>
                    <div class="muted" style="font-size:.82rem;margin-bottom:6px">
                        <?= e($catLabels[$rv['category']] ?? ucfirst($rv['category'])) ?> · <?= e($driveLabels[$rv['drive_option'] ?? 'with_driver'] ?? 'With Driver') ?> · <?= (int) $rv['seats'] ?> seats<br>
                        <strong>NPR <?= number_format((int) $rv['rate_per_day']) ?>/day</strong> · NPR <?= number_format((int) ($rv['rate_per_hour'] ?: round($rv['rate_per_day'] / 8))) ?>/hr
                    </div>
                    <p style="font-size:.84rem;color:#475569;margin:0 0 12px;flex:1"><?= e($rv['description']) ?></p>
                    <div class="row between" style="gap:6px;padding-top:10px;border-top:1px solid var(--line)">
                        <div class="row" style="gap:6px">
                            <a class="btn btn-sm btn-primary" href="<?= e(url('operator/rentals.php?edit=' . (int) $rv['id'])) ?>" style="text-decoration:none"><i class="fa-regular fa-pen-to-square"></i> Edit</a>
                            <form method="post" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_rental">
                                <input type="hidden" name="vehicle_id" value="<?= (int) $rv['id'] ?>">
                                <button class="btn btn-sm" type="submit"><?= $rv['active'] ? 'Hide' : 'Show' ?></button>
                            </form>
                        </div>
                        <form method="post" style="margin:0" onsubmit="return confirm('Delete <?= e($rv['vehicle_name']) ?>?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_rental">
                            <input type="hidden" name="vehicle_id" value="<?= (int) $rv['id'] ?>">
                            <button class="btn btn-sm" type="submit" style="color:#b91c1c;border-color:#fecaca"><i class="fa-regular fa-trash-can"></i> Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
