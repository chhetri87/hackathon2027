<?php
/**
 * Handles a passenger booking request. All validation happens here on the server;
 * seat uniqueness is guaranteed by a row lock on the schedule plus a UNIQUE key on booking_seats.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    redirect('search.php');
}
csrf_verify();
$user = require_login('passenger');

expire_holds();

$scheduleId = input_int('schedule_id');
$seatIds    = array_values(array_unique(array_map('intval', (array) ($_POST['seat_ids'] ?? []))));
$name       = mb_substr(input('contact_name'), 0, 120);
$phone      = preg_replace('/\D+/', '', input('contact_phone'));
$boarding   = mb_substr(input('boarding_point'), 0, 80);
$dropping   = mb_substr(input('dropping_point'), 0, 80);
$promoRaw   = mb_substr(input('promo_code'), 0, 40);
$back       = 'schedule.php?id=' . $scheduleId;

ensure_promo_schema();

// Auto-add dropping_point on existing databases without requiring reinstall
try {
    db()->exec('ALTER TABLE bookings ADD COLUMN dropping_point VARCHAR(80) NULL AFTER boarding_point');
} catch (PDOException $ignored) {
    // Column already exists
}

$maxSeats = max(1, (int) setting('max_seats_per_booking', (string) MAX_SEATS_PER_BOOKING));
$holdMins = max(5, (int) setting('seat_hold_minutes', (string) SEAT_HOLD_MINUTES));

if (!$seatIds) {
    flash('error', 'Please select at least one seat.');
    redirect($back);
}
if (count($seatIds) > $maxSeats) {
    flash('error', 'You can request at most ' . $maxSeats . ' seats in one booking.');
    redirect($back);
}
if (mb_strlen($name) < 3) {
    flash('error', 'Please enter the passenger / contact name.');
    redirect($back);
}
if (!preg_match('/^9\d{9}$/', $phone)) {
    flash('error', 'Enter a 10-digit Nepali mobile number starting with 9.');
    redirect($back);
}

$pdo = db();
$pdo->beginTransaction();
try {
    // Lock the schedule row so concurrent requests for the same departure are serialised.
    $s = db_one(
        "SELECT s.*, b.operator_id, r.source, r.destination, r.estimated_duration_min, o.user_id AS operator_user_id
         FROM schedules s
         JOIN buses b     ON b.id = s.bus_id
         JOIN routes r    ON r.id = s.route_id
         JOIN operators o ON o.id = b.operator_id
         WHERE s.id = ? AND s.status = 'scheduled' AND b.active = 1 AND r.active = 1 AND o.verification_status = 'approved'
         FOR UPDATE",
        [$scheduleId]
    );
    if (!$s) {
        throw new DomainException('This schedule is no longer available.');
    }
    if (has_departed($s['travel_date'], $s['departure_time'])) {
        throw new DomainException('This bus has already departed.');
    }

    $stops  = route_stops_for((int) $s['route_id']);
    $points = route_points($s, $stops);
    $iBoard = $boarding !== '' ? place_index(array_slice($points, 0, -1), $boarding) : -1;
    if ($iBoard < 0) {
        $iBoard   = 0;
        $boarding = $s['source'];
    } else {
        $boarding = $points[$iBoard];
    }
    $iDrop = $dropping !== '' ? place_index($points, $dropping) : -1;
    if ($iDrop <= $iBoard) {
        if ($dropping !== '' && $iDrop >= 0) {
            throw new DomainException('Dropping point must be after the boarding point along the route.');
        }
        $dropping = $s['destination'];
    } else {
        $dropping = $points[$iDrop];
    }

    $in = implode(',', array_fill(0, count($seatIds), '?'));
    $validSeats = db_all("SELECT id, seat_number FROM seats WHERE bus_id = ? AND active = 1 AND id IN ($in)", array_merge([(int) $s['bus_id']], $seatIds));
    if (count($validSeats) !== count($seatIds)) {
        throw new DomainException('One or more selected seats do not exist on this bus.');
    }

    $taken = db_all("SELECT s.seat_number FROM booking_seats bs JOIN seats s ON s.id = bs.seat_id
                     WHERE bs.schedule_id = ? AND bs.is_active = 1 AND bs.seat_id IN ($in)", array_merge([$scheduleId], $seatIds));
    if ($taken) {
        throw new DomainException('Sorry, seat(s) ' . implode(', ', array_column($taken, 'seat_number')) . ' were just taken. Please choose other seats.');
    }

    $ref      = unique_reference('GG', 'bookings', 'booking_reference');
    $fare     = segment_fare((float) $s['fare'], $s, $stops, $boarding, $dropping);
    $subtotal = $fare * count($seatIds);
    $promoRes = evaluate_promo_code($promoRaw, $subtotal, (int) $s['operator_id']);
    if ($promoRaw !== '' && !$promoRes['ok']) {
        throw new DomainException($promoRes['message']);
    }
    $appliedPromo = $promoRes['code'];
    $discountAmt  = (float) $promoRes['discount'];
    $total        = (float) $promoRes['final_total'];

    $hold  = date('Y-m-d H:i:s', time() + $holdMins * 60);
    $depTs = strtotime($s['travel_date'] . ' ' . $s['departure_time']);
    if (strtotime($hold) > $depTs) {
        $hold = date('Y-m-d H:i:s', $depTs); // never hold past departure
    }

    db_exec('INSERT INTO bookings (passenger_id, schedule_id, booking_reference, status, total_fare, subtotal_fare, promo_code, discount_amount, contact_name, contact_phone, boarding_point, dropping_point, hold_expires_at, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$user['id'], $scheduleId, $ref, 'pending', $total, $subtotal, $appliedPromo, $discountAmt, $name, $phone, $boarding, $dropping, $hold, now()]);
    $bookingId = (int) $pdo->lastInsertId();

    $ins = $pdo->prepare('INSERT INTO booking_seats (booking_id, schedule_id, seat_id, fare_at_booking) VALUES (?,?,?,?)');
    foreach ($seatIds as $seatId) {
        $ins->execute([$bookingId, $scheduleId, $seatId, $fare]);
    }

    notify((int) $s['operator_user_id'], 'New booking request',
        "{$ref}: " . count($seatIds) . " seat(s) on {$s['source']} → {$s['destination']}, " . fmt_date($s['travel_date']) . ' ' . fmt_time($s['departure_time']) . '.',
        'operator/bookings.php?status=pending');

    $pdo->commit();
} catch (DomainException $ex) {
    $pdo->rollBack();
    flash('error', $ex->getMessage());
    redirect($back);
} catch (PDOException $ex) {
    $pdo->rollBack();
    if ($ex->getCode() === '23000') { // unique key violation: a seat was taken concurrently
        flash('error', 'Sorry, one of those seats was just taken. Please choose again.');
        redirect($back);
    }
    throw $ex;
}

if (!empty($appliedPromo) && $discountAmt > 0) {
    flash('success', "Promo {$appliedPromo} applied! You saved " . npr($discountAmt) . '. Choose a payment method below to confirm your ticket.');
} else {
    flash('info', 'Seats held! Choose a payment method below to confirm your ticket instantly.');
}
redirect('payment.php?ref=' . $ref);
