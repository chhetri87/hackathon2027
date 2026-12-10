<?php
/**
 * Gantabya installer: creates the database, tables and clearly-labelled demo data.
 * Only accessible from the local machine. Re-running it RESETS all data.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (PHP_SAPI !== 'cli' && !in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('The installer can only be run from localhost.');
}

$messages = [];
$error    = null;
$done     = false;

function run_install(): array
{
    $log = [];
    $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT), DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $log[] = 'Database `' . DB_NAME . '` ready.';

    $pdo = db();
    $sql = (string) file_get_contents(__DIR__ . '/database/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }
    $log[] = 'Tables created.';

    seed_demo_data();
    $log[] = 'Demo data inserted (clearly labelled sample records).';
    return $log;
}

function add_user(string $name, string $email, string $phone, string $password, string $role): int
{
    db_exec('INSERT INTO users (full_name, email, phone, password_hash, role, created_at) VALUES (?,?,?,?,?,?)',
        [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $role, now()]);
    return (int) db()->lastInsertId();
}

function add_operator(int $userId, string $org, string $reg, string $phone, string $address, string $status, string $policy): int
{
    db_exec('INSERT INTO operators (user_id, organization_name, registration_number, contact_phone, address, cancellation_policy, verification_status, reviewed_at, created_at)
             VALUES (?,?,?,?,?,?,?,?,?)',
        [$userId, $org, $reg, $phone, $address, $policy, $status, $status === 'approved' ? now() : null, now()]);
    return (int) db()->lastInsertId();
}

function add_bus(int $operatorId, string $name, string $reg, int $capacity, string $type, string $amenities): int
{
    db_exec('INSERT INTO buses (operator_id, bus_name, registration_number, capacity, bus_type, amenities, created_at) VALUES (?,?,?,?,?,?,?)',
        [$operatorId, $name, $reg, $capacity, $type, $amenities, now()]);
    $id = (int) db()->lastInsertId();
    create_bus_seats($id, $capacity);
    return $id;
}

function add_route(int $operatorId, string $source, string $destination, int $minutes, array $stops): int
{
    db_exec('INSERT INTO routes (operator_id, source, destination, estimated_duration_min, created_at) VALUES (?,?,?,?,?)',
        [$operatorId, $source, $destination, $minutes, now()]);
    $id = (int) db()->lastInsertId();
    foreach ($stops as $i => [$stop, $offset]) {
        db_exec('INSERT INTO route_stops (route_id, stop_name, stop_order, minutes_from_start) VALUES (?,?,?,?)', [$id, $stop, $i + 1, $offset]);
    }
    return $id;
}

function add_schedule(int $busId, int $routeId, string $date, string $dep, int $minutes, float $fare): int
{
    $arr = date('H:i:s', strtotime($dep) + $minutes * 60);
    db_exec('INSERT INTO schedules (bus_id, route_id, travel_date, departure_time, arrival_time, fare, created_at) VALUES (?,?,?,?,?,?,?)',
        [$busId, $routeId, $date, $dep, $arr, $fare, now()]);
    return (int) db()->lastInsertId();
}

function add_booking(int $passengerId, int $scheduleId, array $seatNumbers, string $status, string $name, string $phone, ?int $decidedBy): string
{
    $sched = db_one('SELECT * FROM schedules WHERE id = ?', [$scheduleId]);
    $ref   = unique_reference('GG', 'bookings', 'booking_reference');
    $total = $sched['fare'] * count($seatNumbers);
    db_exec('INSERT INTO bookings (passenger_id, schedule_id, booking_reference, status, total_fare, contact_name, contact_phone, decided_by, decided_at, hold_expires_at, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$passengerId, $scheduleId, $ref, $status, $total, $name, $phone, $decidedBy, $decidedBy ? now() : null,
         date('Y-m-d H:i:s', time() + SEAT_HOLD_MINUTES * 60), now()]);
    $bookingId = (int) db()->lastInsertId();
    foreach ($seatNumbers as $sn) {
        $seatId = (int) db_val('SELECT id FROM seats WHERE bus_id = ? AND seat_number = ?', [$sched['bus_id'], $sn]);
        db_exec('INSERT INTO booking_seats (booking_id, schedule_id, seat_id, fare_at_booking) VALUES (?,?,?,?)', [$bookingId, $scheduleId, $seatId, $sched['fare']]);
    }
    if ($status === 'approved') {
        db_exec('INSERT INTO tickets (booking_id, ticket_token, issued_at) VALUES (?,?,?)', [$bookingId, ticket_token(), now()]);
    }
    return $ref;
}

function seed_demo_data(): void
{
    $policy = 'Demo policy: cancellation requests are accepted up to 6 hours before departure. Payment is collected at the counter or on the bus.';

    $admin = add_user('Platform Admin', 'admin@gantabya.test', '9800000000', 'Admin@123', 'admin');

    $uMountain = add_user('Mountain Express Desk', 'mountain@gantabya.test', '9801111111', 'Operator@123', 'operator');
    $uGreen    = add_user('Green Valley Desk', 'greenvalley@gantabya.test', '9802222222', 'Operator@123', 'operator');
    $uSunrise  = add_user('Sunrise Bus Desk', 'sunrise@gantabya.test', '9803333333', 'Operator@123', 'operator');
    $uHimal    = add_user('Himal Yatayat Desk', 'himal@gantabya.test', '9804444444', 'Operator@123', 'operator');

    $opMountain = add_operator($uMountain, 'Mountain Express (Demo)', 'DEMO-REG-1001', '9801111111', 'Dhading Besi, Dhading', 'approved', $policy);
    $opGreen    = add_operator($uGreen, 'Green Valley Yatayat (Demo)', 'DEMO-REG-1002', '9802222222', 'Dhading Besi, Dhading', 'approved', $policy);
    $opSunrise  = add_operator($uSunrise, 'Sunrise Bus Sewa (Demo)', 'DEMO-REG-1003', '9803333333', 'Kalanki, Kathmandu', 'approved', $policy);
    add_operator($uHimal, 'Himal Yatayat (Demo applicant)', 'DEMO-REG-1004', '9804444444', 'Gorkha Bazaar, Gorkha', 'pending', $policy);

    $ram  = add_user('Ram Shrestha', 'ram@gantabya.test', '9811111111', 'Passenger@123', 'passenger');
    $sita = add_user('Sita Gurung', 'sita@gantabya.test', '9812222222', 'Passenger@123', 'passenger');

    $busM1 = add_bus($opMountain, 'Mountain Express 1', 'BA 2 KHA 1234', 32, 'Standard', 'Luggage carrier, Phone charging');
    $busM2 = add_bus($opMountain, 'Mountain Express 2', 'BA 2 KHA 5678', 28, 'Standard', 'Luggage carrier');
    $busG1 = add_bus($opGreen, 'Green Valley Deluxe', 'BA 3 KHA 4321', 36, 'Deluxe', 'Reclining seats, Wi-Fi (when available)');
    $busS1 = add_bus($opSunrise, 'Sunrise Tourist', 'GA 1 KHA 7777', 32, 'Tourist', 'Reclining seats, Water bottle');

    $toKtm  = [['Malekhu', 70], ['Galchhi', 115], ['Naubise', 160], ['Thankot', 200]];
    $toDhad = [['Thankot', 30], ['Naubise', 70], ['Galchhi', 120], ['Malekhu', 165]];

    $rM1 = add_route($opMountain, 'Dhading Besi', 'Kathmandu', 240, $toKtm);
    $rM2 = add_route($opMountain, 'Kathmandu', 'Dhading Besi', 240, $toDhad);
    $rG1 = add_route($opGreen, 'Dhading Besi', 'Kathmandu', 225, $toKtm);
    $rS1 = add_route($opSunrise, 'Kathmandu', 'Gorkha', 300, [['Naubise', 60], ['Malekhu', 120], ['Mugling', 180], ['Abukhaireni', 230]]);

    $firstMountain = null;
    $firstSunrise  = null;
    for ($d = 0; $d < 7; $d++) {
        $date = date('Y-m-d', strtotime("+{$d} day"));
        $s = add_schedule($busM1, $rM1, $date, '07:00:00', 240, 450);
        add_schedule($busM1, $rM2, $date, '14:00:00', 240, 450);
        add_schedule($busM2, $rM1, $date, '13:00:00', 240, 450);
        add_schedule($busG1, $rG1, $date, '06:30:00', 225, 550);
        add_schedule($busG1, $rG1, $date, '11:00:00', 225, 550);
        $s2 = add_schedule($busS1, $rS1, $date, '07:30:00', 300, 650);
        add_schedule($busS1, $rS1, $date, '12:30:00', 300, 650);
        if ($d === 1) {
            $firstMountain = $s;
            $firstSunrise  = $s2;
        }
    }

    // Sample bookings for tomorrow so every dashboard has something to show.
    add_booking($ram, $firstMountain, ['A1', 'A2'], 'approved', 'Ram Shrestha', '9811111111', $uMountain);
    add_booking($sita, $firstMountain, ['C3'], 'pending', 'Sita Gurung', '9812222222', null);
    add_booking($ram, $firstSunrise, ['B4'], 'pending', 'Ram Shrestha', '9811111111', null);

    db_exec('INSERT INTO complaints (reference_number, passenger_id, recipient_type, operator_id, category, description, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?)',
        ['CMP-DEMO01', $sita, 'operator', $opGreen, 'Delay or no-show', 'Demo complaint: the 6:30 bus left 40 minutes late without notice.', 'submitted', now(), now()]);

    db_exec('INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, details, created_at) VALUES (?,?,?,?,?,?)',
        [$admin, 'install', 'system', null, 'Database installed with demo data', now()]);
}

if (is_post() || PHP_SAPI === 'cli') {
    if (PHP_SAPI !== 'cli') {
        csrf_verify();
    }
    try {
        $messages = run_install();
        $done = true;
        unset($_SESSION['uid']);
    } catch (Throwable $t) {
        $error = $t->getMessage();
    }
    if (PHP_SAPI === 'cli') {
        echo $error ? "ERROR: {$error}\n" : implode("\n", $messages) . "\n";
        exit($error ? 1 : 0);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<main class="container">
<section class="card narrow" style="margin-top:40px">
    <h1>🚌 <?= e(APP_NAME) ?> installer</h1>
    <?php if ($error): ?>
        <div class="alert alert-error"><strong>Installation failed:</strong> <?= e($error) ?><br>
        Check that MySQL is running in XAMPP and the credentials in <code>config.php</code> are correct.</div>
    <?php endif; ?>

    <?php if ($done): ?>
        <div class="alert alert-success"><?= implode('<br>', array_map('e', $messages)) ?></div>
        <h2>Demo accounts</h2>
        <table class="table">
            <thead><tr><th>Role</th><th>Email</th><th>Password</th></tr></thead>
            <tbody>
                <tr><td>SuperAdmin</td><td>admin@gantabya.test</td><td>Admin@123</td></tr>
                <tr><td>Operator</td><td>mountain@gantabya.test</td><td>Operator@123</td></tr>
                <tr><td>Operator</td><td>greenvalley@gantabya.test</td><td>Operator@123</td></tr>
                <tr><td>Operator</td><td>sunrise@gantabya.test</td><td>Operator@123</td></tr>
                <tr><td>Operator (pending approval)</td><td>himal@gantabya.test</td><td>Operator@123</td></tr>
                <tr><td>Passenger</td><td>ram@gantabya.test</td><td>Passenger@123</td></tr>
                <tr><td>Passenger</td><td>sita@gantabya.test</td><td>Passenger@123</td></tr>
            </tbody>
        </table>
        <p><a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Open Gantabya →</a></p>
    <?php else: ?>
        <p>This creates the <code><?= e(DB_NAME) ?></code> database on <code><?= e(DB_HOST) ?></code> with tables and
           clearly labelled <strong>demo</strong> operators, buses, routes and schedules for the next 7 days.</p>
        <div class="alert alert-warn"><strong>Warning:</strong> running the installer again deletes all existing Gantabya data.</div>
        <form method="post">
            <?= csrf_field() ?>
            <button class="btn btn-primary" type="submit">Install / reset demo database</button>
        </form>
    <?php endif; ?>
</section>
</main>
</body>
</html>
