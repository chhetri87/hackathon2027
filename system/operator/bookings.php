<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op = require_operator();
$opId = (int) $op['id'];
$user = current_user();
expire_holds();

if (is_post()) {
    csrf_verify();
    $action    = input('action');
    $bookingId = input_int('booking_id');
    $reason    = mb_substr(input('reason'), 0, 255);
    $filter    = input('filter', 'pending');

    // Ownership check: booking must belong to a bus owned by this operator
    $bk = db_one(
        "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination
         FROM bookings bk
         JOIN schedules s ON s.id = bk.schedule_id
         JOIN buses b     ON b.id = s.bus_id
         JOIN routes r    ON r.id = s.route_id
         WHERE bk.id = ? AND b.operator_id = ?",
        [$bookingId, $opId]
    );

    if (!$bk) {
        flash('error', 'Booking not found or does not belong to your organisation.');
        redirect('operator/bookings.php?status=' . urlencode($filter));
    }

    $pdo = db();
    if ($action === 'approve' && $bk['status'] === 'pending') {
        $pdo->beginTransaction();
        try {
            $n = db_exec(
                "UPDATE bookings SET status = 'approved', decided_by = ?, decided_at = ?, decision_reason = NULL
                 WHERE id = ? AND status = 'pending'",
                [$user['id'], now(), $bookingId]
            );
            if ($n === 1) {
                $existing = db_val('SELECT id FROM tickets WHERE booking_id = ?', [$bookingId]);
                if (!$existing) {
                    db_exec('INSERT INTO tickets (booking_id, ticket_token, status, issued_at) VALUES (?,?,?,?)',
                        [$bookingId, ticket_token(), 'valid', now()]);
                }
                notify((int) $bk['passenger_id'], 'Booking approved!',
                    "Your booking {$bk['booking_reference']} ({$bk['source']} → {$bk['destination']}, " . fmt_date($bk['travel_date']) . ') is approved. Your digital ticket is ready.',
                    'ticket.php?ref=' . $bk['booking_reference']);
                audit('booking_approved', 'booking', $bookingId, $bk['booking_reference']);
                flash('success', "Approved {$bk['booking_reference']} and issued digital ticket.");
            } else {
                flash('warn', 'Booking was already updated or expired.');
            }
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
    } elseif ($action === 'reject' && $bk['status'] === 'pending') {
        $pdo->beginTransaction();
        try {
            $n = db_exec(
                "UPDATE bookings SET status = 'rejected', decision_reason = ?, decided_by = ?, decided_at = ?
                 WHERE id = ? AND status = 'pending'",
                [$reason ?: 'Declined by operator', $user['id'], now(), $bookingId]
            );
            if ($n === 1) {
                release_booking($bookingId);
                notify((int) $bk['passenger_id'], 'Booking request rejected',
                    "Your request {$bk['booking_reference']} was declined." . ($reason ? " Reason: {$reason}" : '') . ' Seats have been released.',
                    'booking.php?ref=' . $bk['booking_reference']);
                audit('booking_rejected', 'booking', $bookingId, $reason);
                flash('success', "Rejected {$bk['booking_reference']} and released its seats.");
            }
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
    } elseif ($action === 'complete' && $bk['status'] === 'approved') {
        db_exec("UPDATE bookings SET status = 'completed' WHERE id = ? AND status = 'approved'", [$bookingId]);
        notify((int) $bk['passenger_id'], 'Journey completed',
            "Your trip {$bk['booking_reference']} ({$bk['source']} → {$bk['destination']}) has been marked completed.",
            'booking.php?ref=' . $bk['booking_reference']);
        audit('booking_completed', 'booking', $bookingId, $bk['booking_reference']);
        flash('success', "Marked {$bk['booking_reference']} as completed.");
    } elseif ($action === 'cancel' && $bk['status'] === 'approved') {
        $pdo->beginTransaction();
        try {
            $n = db_exec(
                "UPDATE bookings SET status = 'cancelled', decision_reason = ?, decided_by = ?, decided_at = ?
                 WHERE id = ? AND status = 'approved'",
                ['Cancelled by operator' . ($reason ? ': ' . $reason : ''), $user['id'], now(), $bookingId]
            );
            if ($n === 1) {
                release_booking($bookingId);
                notify((int) $bk['passenger_id'], 'Booking cancelled by operator',
                    "Your booking {$bk['booking_reference']} was cancelled by the operator." . ($reason ? " Reason: {$reason}" : ''),
                    'booking.php?ref=' . $bk['booking_reference']);
                audit('booking_cancelled_by_operator', 'booking', $bookingId, $reason);
                flash('success', "Cancelled {$bk['booking_reference']} and voided its ticket.");
            }
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
    }

    redirect('operator/bookings.php?status=' . urlencode($filter));
}

$status = input('status', 'pending');
$allowed = ['all', 'pending', 'approved', 'rejected', 'cancelled', 'completed', 'expired'];
if (!in_array($status, $allowed, true)) {
    $status = 'pending';
}

$sql = "SELECT bk.*, s.travel_date, s.departure_time, r.source, r.destination, b.bus_name
        FROM bookings bk
        JOIN schedules s ON s.id = bk.schedule_id
        JOIN buses b     ON b.id = s.bus_id
        JOIN routes r    ON r.id = s.route_id
        WHERE b.operator_id = ?";
$params = [$opId];
if ($status !== 'all') {
    $sql .= ' AND bk.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY bk.created_at DESC LIMIT 100';
$bookings = db_all($sql, $params);

$pageTitle = 'Booking requests';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<div class="row" style="margin-bottom:14px">
    <?php foreach ($allowed as $st): ?>
        <a class="btn btn-sm <?= $status === $st ? 'btn-primary' : '' ?>" href="<?= e(url('operator/bookings.php?status=' . $st)) ?>"><?= e(ucfirst($st)) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$bookings): ?>
    <div class="card empty"><div class="icon">📋</div><p>No <?= $status === 'all' ? '' : e($status) . ' ' ?>bookings found.</p></div>
<?php else: ?>
    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Journey</th>
                    <th>Passenger</th>
                    <th>Seats &amp; fare</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $bk): ?>
                <tr>
                    <td>
                        <span class="ref" style="font-size:.9rem"><?= e($bk['booking_reference']) ?></span><br>
                        <small><?= e(fmt_datetime($bk['created_at'])) ?></small>
                        <?php if ($bk['status'] === 'pending'): ?>
                            <br><small style="color:var(--warn)">Expires <?= e(date('g:i A', strtotime($bk['hold_expires_at']))) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <strong><?= e($bk['source']) ?> → <?= e($bk['destination']) ?></strong><br>
                        <small><?= e(fmt_date($bk['travel_date'])) ?> · <?= e(fmt_time($bk['departure_time'])) ?></small><br>
                        <small><?= e($bk['bus_name']) ?> · Board: <?= e($bk['boarding_point'] ?: $bk['source']) ?></small>
                    </td>
                    <td>
                        <?= e($bk['contact_name']) ?><br>
                        <small><?= e($bk['contact_phone']) ?></small>
                    </td>
                    <td>
                        <strong><?= e(booking_seat_labels((int) $bk['id'])) ?></strong><br>
                        <small><?= e(npr($bk['total_fare'])) ?></small>
                    </td>
                    <td>
                        <?= status_badge($bk['status']) ?>
                        <?php if ($bk['decision_reason']): ?>
                            <br><small class="muted"><?= e($bk['decision_reason']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($bk['status'] === 'pending'): ?>
                            <div class="actions">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                    <input type="hidden" name="filter" value="<?= e($status) ?>">
                                    <button class="btn btn-sm btn-ok" type="submit">Approve</button>
                                </form>
                                <details>
                                    <summary class="btn btn-sm btn-danger">Reject</summary>
                                    <form method="post" style="margin-top:6px;min-width:200px">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                        <input type="hidden" name="filter" value="<?= e($status) ?>">
                                        <input type="text" name="reason" placeholder="Reason (optional)" maxlength="255" style="margin-bottom:6px">
                                        <button class="btn btn-sm btn-danger btn-block" type="submit">Confirm reject</button>
                                    </form>
                                </details>
                            </div>
                        <?php elseif ($bk['status'] === 'approved'): ?>
                            <div class="actions">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="complete">
                                    <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                    <input type="hidden" name="filter" value="<?= e($status) ?>">
                                    <button class="btn btn-sm" type="submit">Mark completed</button>
                                </form>
                                <form method="post" data-confirm="Cancel <?= e($bk['booking_reference']) ?> and void its ticket?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                    <input type="hidden" name="filter" value="<?= e($status) ?>">
                                    <button class="btn btn-sm btn-danger" type="submit">Cancel</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
