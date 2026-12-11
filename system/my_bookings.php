<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
expire_holds();

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'delete_booking') {
        $bid = input_int('booking_id');
        $bk  = db_one('SELECT id, booking_reference FROM bookings WHERE id = ? AND passenger_id = ?', [$bid, $user['id']]);
        if ($bk) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                foreach ([
                    ['DELETE FROM reviews WHERE booking_id = ?', [$bid]],
                    ['DELETE FROM tickets WHERE booking_id = ?', [$bid]],
                    ['DELETE FROM payments WHERE booking_id = ?', [$bid]],
                    ['DELETE FROM booking_seats WHERE booking_id = ?', [$bid]],
                    ['DELETE FROM bookings WHERE id = ? AND passenger_id = ?', [$bid, $user['id']]],
                ] as [$sql, $params]) {
                    try { db_exec($sql, $params); } catch (Throwable $ignored) {}
                }
                $pdo->commit();
                audit('booking_deleted_by_passenger', 'booking', $bid, $bk['booking_reference']);
                flash('success', "Deleted seat booking {$bk['booking_reference']}.");
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'Could not delete booking.');
            }
        }
        redirect('my_bookings.php');
    }

    if ($action === 'delete_rental') {
        $rid = input_int('rental_id');
        $rr  = db_one('SELECT id, vehicle_type FROM rental_requests WHERE id = ? AND passenger_id = ?', [$rid, $user['id']]);
        if ($rr) {
            db_exec('DELETE FROM rental_requests WHERE id = ? AND passenger_id = ?', [$rid, $user['id']]);
            $rRef = 'RNT-' . str_pad((string) $rid, 4, '0', STR_PAD_LEFT);
            audit('rental_deleted_by_passenger', 'rental', $rid, $rRef . ' (' . $rr['vehicle_type'] . ')');
            flash('success', "Deleted rental booking {$rRef}.");
        }
        redirect('my_bookings.php#rental-bookings');
    }
}

$bookings = db_all(
    "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination, o.organization_name
     FROM bookings bk
     JOIN schedules s  ON s.id = bk.schedule_id
     JOIN routes r     ON r.id = s.route_id
     JOIN buses bu     ON bu.id = s.bus_id
     JOIN operators o  ON o.id = bu.operator_id
     WHERE bk.passenger_id = ?
     ORDER BY (s.travel_date >= CURDATE()) DESC, s.travel_date ASC, s.departure_time ASC, bk.id DESC",
    [$user['id']]
);

$rentals = [];
try {
    $rentals = db_all(
        "SELECT rr.*, o.organization_name, rv.rate_per_day
         FROM rental_requests rr
         LEFT JOIN operators o ON o.id = rr.operator_id
         LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
         WHERE rr.passenger_id = ?
         ORDER BY rr.created_at DESC
         LIMIT 50",
        [$user['id']]
    );
} catch (Throwable $ignored) {}

$pageTitle = 'My bookings';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>My bookings</h1>
    <div class="row" style="gap:8px">
        <a class="btn" href="<?= e(url('rentals.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-key"></i> Rent a Vehicle</a>
        <a class="btn btn-primary" href="<?= e(url('search.php')) ?>">+ New search</a>
    </div>
</div>

<section class="card" style="margin-bottom:20px">
    <h2 style="margin-top:0;margin-bottom:14px;font-size:1.08rem"><i class="fa-solid fa-bus" style="color:var(--brand);margin-right:6px"></i> Seat Bookings (<?= count($bookings) ?>)</h2>
    <?php if (!$bookings): ?>
        <div class="empty" style="padding:28px 12px"><p>You have no seat bookings yet.</p><a class="btn btn-primary btn-sm" href="<?= e(url('search.php')) ?>">Find a vehicle</a></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Reference</th><th>Journey</th><th>Date</th><th>Seats</th><th>Fare</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td class="ref" style="font-size:.9rem"><?= e($b['booking_reference']) ?></td>
                        <td><?= e($b['source']) ?> → <?= e($b['destination']) ?><br><small><?= e($b['organization_name']) ?></small></td>
                        <td><?= e(fmt_date($b['travel_date'])) ?><br><small><?= e(fmt_time($b['departure_time'])) ?></small></td>
                        <td><?= e(booking_seat_labels((int) $b['id'])) ?></td>
                        <td><?= e(npr($b['total_fare'])) ?></td>
                        <td><?= status_badge($b['status']) ?></td>
                        <td class="actions">
                            <a class="btn btn-sm" href="<?= e(url('booking.php?ref=' . urlencode($b['booking_reference']))) ?>">Details</a>
                            <?php if (in_array($b['status'], ['approved', 'completed'], true)): ?>
                                <a class="btn btn-sm btn-primary" href="<?= e(url('ticket.php?ref=' . urlencode($b['booking_reference']))) ?>">Ticket</a>
                            <?php endif; ?>
                            <form method="post" style="margin:0;display:inline" data-confirm="Permanently delete seat booking <?= e($b['booking_reference']) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_booking">
                                <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                                <button type="submit" class="btn btn-sm" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca" title="Delete booking">
                                    <i class="fa-regular fa-trash-can"></i> Delete
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="rental-bookings">
    <h2 style="margin-top:0;margin-bottom:14px;font-size:1.08rem"><i class="fa-solid fa-key" style="color:var(--brand);margin-right:6px"></i> Rental Bookings (<?= count($rentals) ?>)</h2>
    <?php if (!$rentals): ?>
        <div class="empty" style="padding:28px 12px">
            <p style="margin:0 0 10px">You have no vehicle rental bookings yet.</p>
            <a class="btn btn-primary btn-sm" href="<?= e(url('rentals.php')) ?>" style="text-decoration:none">Explore Rental Vehicles</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Vehicle &amp; Route</th>
                        <th>Date &amp; Duration</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rentals as $rr):
                    $rRef = 'RNT-' . str_pad((string) $rr['id'], 4, '0', STR_PAD_LEFT);
                    $rD = (int) ($rr['days'] ?? 0);
                    $rH = (int) ($rr['hours'] ?? 0);
                    if ($rD === 0 && $rH === 0) {
                        $rD = max(1, (int) ($rr['duration_value'] ?? 1));
                    }
                    $dp = [];
                    if ($rD > 0) $dp[] = $rD . ' day' . ($rD > 1 ? 's' : '');
                    if ($rH > 0) $dp[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
                    $totAmt = (float) ($rr['total_amount'] > 0 ? $rr['total_amount'] : ($rD * (int) ($rr['rate_per_day'] ?? 0)));
                    $pSt = $rr['payment_status'] ?? 'unpaid';
                    $remDue = max(0, round($totAmt - (float) ($rr['paid_amount'] ?? 0), 2));
                ?>
                    <tr>
                        <td class="ref" style="font-size:.9rem"><?= e($rRef) ?></td>
                        <td>
                            <strong><?= e($rr['vehicle_type']) ?></strong> <span class="tag" style="font-size:.72rem"><?= e(($rr['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver') ?></span><br>
                            <small><?= e($rr['pickup']) ?> → <?= e($rr['destination']) ?> · <?= e($rr['organization_name'] ?: 'Gantabya Partner') ?></small>
                        </td>
                        <td>
                            <?= e(fmt_date($rr['travel_date'])) ?><br>
                            <small class="muted"><?= e(implode(', ', $dp)) ?></small>
                        </td>
                        <td><strong><?= e(npr($totAmt)) ?></strong></td>
                        <td>
                            <?php if ($pSt === 'paid'): ?>
                                <span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Paid</span>
                            <?php elseif ($pSt === 'partial'): ?>
                                <small style="color:#0369a1;font-weight:700;display:block">Advance: <?= e(npr((float) $rr['paid_amount'])) ?></small>
                                <a href="<?= e(url('rental_payment.php?id=' . (int) $rr['id'] . '&mode=remaining')) ?>" style="font-size:.76rem;color:var(--brand);font-weight:700;text-decoration:none">Pay <?= e(npr($remDue)) ?> →</a>
                            <?php else: ?>
                                <a class="btn btn-sm btn-primary" href="<?= e(url('rental_payment.php?id=' . (int) $rr['id'])) ?>" style="text-decoration:none">Pay Now</a>
                            <?php endif; ?>
                        </td>
                        <td><?= status_badge($rr['status'] ?? 'pending') ?></td>
                        <td class="actions">
                            <a class="btn btn-sm btn-primary" href="<?= e(url('rental_ticket.php?id=' . (int) $rr['id'])) ?>" style="text-decoration:none"><i class="fa-solid fa-qrcode"></i> Ticket &amp; QR</a>
                            <?php if (in_array($pSt, ['paid', 'partial'], true)): ?>
                                <a class="btn btn-sm" href="<?= e(url('rental_bill.php?id=' . (int) $rr['id'])) ?>" style="text-decoration:none">Bill</a>
                            <?php endif; ?>
                            <form method="post" style="margin:0;display:inline" data-confirm="Permanently delete rental booking <?= e($rRef) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_rental">
                                <input type="hidden" name="rental_id" value="<?= (int) $rr['id'] ?>">
                                <button type="submit" class="btn btn-sm" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca" title="Delete rental booking">
                                    <i class="fa-regular fa-trash-can"></i> Delete
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
