<?php
/**
 * Demo Payment Initiation & Auto-Approval step.
 * Selecting an online demo method (eSewa / Khalti / ConnectIPS) marks the booking paid,
 * auto-approves it, and issues the QR digital ticket immediately.
 * Selecting "Pay at Counter" leaves it pending for manual operator approval.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
expire_holds();

// Auto-add payment columns on existing databases without requiring reinstall
foreach ([
    "ALTER TABLE bookings ADD COLUMN payment_method VARCHAR(30) NULL",
    "ALTER TABLE bookings ADD COLUMN payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid'",
    "ALTER TABLE bookings ADD COLUMN payment_ref VARCHAR(40) NULL",
    "ALTER TABLE bookings ADD COLUMN paid_at DATETIME NULL",
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {
        // Column already exists
    }
}

$ref = mb_substr(input('ref'), 0, 20);
$b = db_one(
    "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination,
            bu.bus_name, bu.registration_number, o.organization_name, o.user_id AS operator_user_id
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);

if (!$b) {
    http_response_code(404);
    render_error('Booking not found', 'We could not find that booking in your account.');
}
if ($b['status'] === 'approved' || $b['status'] === 'completed') {
    redirect('ticket.php?ref=' . urlencode($b['booking_reference']));
}
if ($b['status'] !== 'pending') {
    flash('warn', 'This booking is ' . $b['status'] . ' and cannot be paid.');
    redirect('booking.php?ref=' . urlencode($b['booking_reference']));
}

$methods = [
    'esewa'      => ['eSewa', 'Instant demo wallet payment', 'fa-wallet', '#16a34a'],
    'khalti'     => ['Khalti', 'Instant demo digital wallet', 'fa-mobile-screen-button', '#7c3aed'],
    'connectips' => ['ConnectIPS / Fonepay', 'Instant demo bank transfer / QR', 'fa-building-columns', '#0284c7'],
    'counter'    => ['Pay at Counter / Bus', 'Requires operator manual approval', 'fa-money-bill-wave', '#b45309'],
];

if (is_post()) {
    csrf_verify();
    $method = input('payment_method');
    if (!isset($methods[$method])) {
        flash('error', 'Please select a payment method.');
        redirect('payment.php?ref=' . urlencode($ref));
    }

    if ($method === 'counter') {
        db_exec("UPDATE bookings SET payment_method = 'counter', payment_status = 'unpaid' WHERE id = ? AND status = 'pending'", [$b['id']]);
        flash('info', 'Request sent to the operator for approval. You can pay at the counter or on the bus.');
        redirect('booking.php?ref=' . urlencode($ref));
    }

    // Online demo payment -> atomic auto-approval + QR ticket issuance
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $payRef = 'PAY-' . random_code(8);
        $n = db_exec(
            "UPDATE bookings
             SET status = 'approved',
                 payment_method = ?,
                 payment_status = 'paid',
                 payment_ref = ?,
                 paid_at = ?,
                 decided_at = ?,
                 decision_reason = NULL
             WHERE id = ? AND status = 'pending' AND hold_expires_at >= ?",
            [$method, $payRef, now(), now(), $b['id'], now()]
        );
        if ($n !== 1) {
            throw new DomainException('Your seat hold expired before payment completed. Please search again.');
        }

        if (!db_val('SELECT id FROM tickets WHERE booking_id = ?', [$b['id']])) {
            db_exec('INSERT INTO tickets (booking_id, ticket_token, status, issued_at) VALUES (?,?,?,?)',
                [$b['id'], ticket_token(), 'valid', now()]);
        }

        $methodLabel = $methods[$method][0];
        notify((int) $user['id'], 'Payment confirmed & ticket issued!',
            "{$b['booking_reference']} paid via {$methodLabel} ({$payRef}) and automatically approved. Your QR ticket is ready.",
            'ticket.php?ref=' . $b['booking_reference']);
        notify((int) $b['operator_user_id'], 'Paid booking auto-approved',
            "{$b['booking_reference']} ({$b['source']} → {$b['destination']}) paid via {$methodLabel} ({$payRef}) and auto-approved.",
            'operator/bookings.php?status=approved');
        audit('booking_paid_auto_approved', 'booking', (int) $b['id'], "{$b['booking_reference']} via {$methodLabel} ({$payRef})");

        $pdo->commit();
    } catch (DomainException $ex) {
        $pdo->rollBack();
        flash('error', $ex->getMessage());
        redirect('booking.php?ref=' . urlencode($ref));
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }

    flash('success', "Payment successful via {$methods[$method][0]}! Your booking is approved and QR ticket is ready.");
    redirect('ticket.php?ref=' . urlencode($ref));
}

$seats = booking_seat_labels((int) $b['id']);
$pageTitle      = 'Complete Payment';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Payment</span></div>
    <h1>Complete Payment</h1>
    <p>Choose a payment method to confirm booking <strong class="ref"><?= e($b['booking_reference']) ?></strong> and receive your QR ticket immediately.</p>
</div>

<div class="grid grid-side">
    <section class="card">
        <h2>Select Payment Method</h2>
        <div class="alert alert-info" style="font-size:.86rem">
            <i class="fa-solid fa-circle-info"></i> <strong>Demo Payment Gateway:</strong> Selecting eSewa, Khalti, or ConnectIPS simulates instant payment and automatically approves your ticket (no real money is charged).
        </div>

        <form method="post" id="payForm">
            <?= csrf_field() ?>
            <div class="pay-grid">
                <?php $first = true; foreach ($methods as $key => [$label, $desc, $icon, $color]): ?>
                    <label class="pay-option">
                        <input type="radio" name="payment_method" value="<?= e($key) ?>" <?= $first ? 'checked' : '' ?>>
                        <span class="pay-ic" style="color:<?= e($color) ?>"><i class="fa-solid <?= e($icon) ?>"></i></span>
                        <span class="pay-text">
                            <strong><?= e($label) ?></strong>
                            <small><?= e($desc) ?></small>
                        </span>
                        <span class="pay-check"><i class="fa-solid fa-circle-check"></i></span>
                    </label>
                <?php $first = false; endforeach; ?>
            </div>

            <div class="row between" style="margin-top:20px;padding-top:16px;border-top:1px solid var(--line)">
                <div>
                    <small class="muted">Total Payable</small>
                    <div style="font-size:1.45rem;font-weight:800;color:var(--brand-dark)"><?= e(npr($b['total_fare'])) ?></div>
                </div>
                <button class="btn btn-solid-pill" type="submit" id="payBtn" style="padding:12px 26px">
                    <i class="fa-solid fa-lock"></i> Pay <?= e(npr($b['total_fare'])) ?> &amp; Confirm Ticket
                </button>
            </div>
        </form>
    </section>

    <aside class="card">
        <h3>Booking Summary</h3>
        <table class="table">
            <tr><th>Reference</th><td class="ref" style="font-size:.9rem"><?= e($b['booking_reference']) ?></td></tr>
            <tr><th>Route</th><td><?= e($b['source']) ?> → <?= e($b['destination']) ?></td></tr>
            <tr><th>Boarding / Drop</th><td><?= e($b['boarding_point'] ?: $b['source']) ?> → <?= e($b['dropping_point'] ?: $b['destination']) ?></td></tr>
            <tr><th>Departure</th><td><?= e(fmt_date($b['travel_date'])) ?><br><small><?= e(fmt_time($b['departure_time'])) ?></small></td></tr>
            <tr><th>Operator</th><td><?= e($b['organization_name']) ?><br><small><?= e($b['bus_name']) ?></small></td></tr>
            <tr><th>Seat(s)</th><td><strong><?= e($seats) ?></strong></td></tr>
            <tr><th>Passenger</th><td><?= e($b['contact_name']) ?><br><small><?= e($b['contact_phone']) ?></small></td></tr>
            <tr><th>Hold until</th><td><small style="color:var(--warn);font-weight:600"><?= e(fmt_datetime($b['hold_expires_at'])) ?></small></td></tr>
        </table>
    </aside>
</div>

<script>
(function () {
    var btn = document.getElementById('payBtn');
    var fareText = <?= json_encode(npr($b['total_fare'])) ?>;
    document.querySelectorAll('input[name="payment_method"]').forEach(function (r) {
        r.addEventListener('change', function () {
            if (r.value === 'counter') {
                btn.innerHTML = '<i class="fa-regular fa-paper-plane"></i> Send Request (Pay Later)';
            } else {
                btn.innerHTML = '<i class="fa-solid fa-lock"></i> Pay ' + fareText + ' &amp; Confirm Ticket';
            }
        });
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
