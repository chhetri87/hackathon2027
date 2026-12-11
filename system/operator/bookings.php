<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';

$op = require_operator();
$opId = (int) $op['id'];
$user = current_user();
expire_holds();

if (is_post()) {
    csrf_verify();
    $action    = input('action');
    $bookingId = input_int('booking_id');
    $reason    = mb_substr(input('reason'), 0, 255);
    $filter    = input('filter', 'all');

    if ($action === 'bulk_delete') {
        $rawIds = $_POST['booking_ids'] ?? [];
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : []), fn($v) => $v > 0)));
        if (!$ids) {
            flash('warn', 'Please select at least one booking to delete.');
            redirect('operator/bookings.php?status=' . urlencode($filter));
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $owned = db_all(
            "SELECT bk.id, bk.booking_reference
             FROM bookings bk
             JOIN schedules s ON s.id = bk.schedule_id
             JOIN buses b     ON b.id = s.bus_id
             WHERE bk.id IN ({$ph}) AND b.operator_id = ?",
            array_merge($ids, [$opId])
        );
        if (!$owned) {
            flash('error', 'No matching bookings found for your organisation.');
            redirect('operator/bookings.php?status=' . urlencode($filter));
        }
        $ownedIds = array_map(fn($r) => (int) $r['id'], $owned);
        $ownedPh  = implode(',', array_fill(0, count($ownedIds), '?'));
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec("DELETE FROM booking_seats WHERE booking_id IN ({$ownedPh})", $ownedIds);
            db_exec("DELETE FROM tickets WHERE booking_id IN ({$ownedPh})", $ownedIds);
            foreach (['complaints', 'lost_found', 'reviews'] as $refTbl) {
                try {
                    db_exec("UPDATE {$refTbl} SET booking_id = NULL WHERE booking_id IN ({$ownedPh})", $ownedIds);
                } catch (Throwable $ignored) {}
            }
            $n = db_exec("DELETE FROM bookings WHERE id IN ({$ownedPh})", $ownedIds);
            $refs = implode(', ', array_map(fn($r) => $r['booking_reference'], $owned));
            audit('bookings_bulk_deleted', 'booking', $ownedIds[0], $refs);
            $pdo->commit();
            flash('success', "Deleted {$n} booking" . ($n === 1 ? '' : 's') . '.');
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
        redirect('operator/bookings.php?status=' . urlencode($filter));
    }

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
            if ($n === 1) {
                $mailRes = send_ticket_email($bookingId);
                if ($mailRes['ok']) {
                    flash('success', "Approved {$bk['booking_reference']}, issued digital ticket, and emailed it to the passenger.");
                }
            }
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
        db_exec("UPDATE tickets SET status = 'boarded', boarded_at = COALESCE(boarded_at, ?) WHERE booking_id = ? AND status = 'valid'", [now(), $bookingId]);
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
    } elseif ($action === 'delete') {
        $pdo->beginTransaction();
        try {
            db_exec('DELETE FROM booking_seats WHERE booking_id = ?', [$bookingId]);
            db_exec('DELETE FROM tickets WHERE booking_id = ?', [$bookingId]);
            foreach (['complaints', 'lost_found', 'reviews'] as $refTbl) {
                try {
                    db_exec("UPDATE {$refTbl} SET booking_id = NULL WHERE booking_id = ?", [$bookingId]);
                } catch (Throwable $ignored) {}
            }
            $n = db_exec('DELETE FROM bookings WHERE id = ?', [$bookingId]);
            if ($n === 1) {
                audit('booking_deleted', 'booking', $bookingId, $bk['booking_reference']);
                flash('success', "Deleted booking {$bk['booking_reference']}.");
            }
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
    }

    redirect('operator/bookings.php?status=' . urlencode($filter));
}

$status = input('status', 'all');
$allowed = ['all', 'pending', 'approved', 'completed', 'cancelled', 'rejected', 'expired'];
if (!in_array($status, $allowed, true)) {
    $status = 'all';
}

// Per-status counts for filter pills
$countRows = db_all(
    "SELECT bk.status, COUNT(*) AS cnt
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN buses b     ON b.id = s.bus_id
     WHERE b.operator_id = ?
     GROUP BY bk.status",
    [$opId]
);
$counts = array_fill_keys($allowed, 0);
foreach ($countRows as $cr) {
    $stKey = (string) $cr['status'];
    $c = (int) $cr['cnt'];
    $counts['all'] += $c;
    if (isset($counts[$stKey])) {
        $counts[$stKey] = $c;
    }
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

$pageTitle     = 'Booking Requests';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<style>
.bk-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 16px;
    padding: 12px 16px;
    margin-bottom: 16px;
    box-shadow: 0 2px 10px rgba(15, 34, 24, .04);
}
.bk-tabs {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.bk-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 13px;
    border-radius: 999px;
    font-size: .82rem;
    font-weight: 600;
    color: #3f5549;
    background: #f4f7f5;
    border: 1px solid transparent;
    text-decoration: none;
    transition: all .15s ease;
}
.bk-tab:hover {
    background: #e8f1ec;
    color: var(--brand);
    text-decoration: none;
}
.bk-tab.active {
    background: var(--brand);
    color: #fff;
    box-shadow: 0 3px 10px rgba(15, 92, 66, .22);
}
.bk-tab .bk-cnt {
    font-size: .72rem;
    padding: 1px 7px;
    border-radius: 999px;
    background: rgba(15, 34, 24, .08);
    color: inherit;
}
.bk-tab.active .bk-cnt {
    background: rgba(255, 255, 255, .22);
    color: #fff;
}
.bk-search-wrap {
    position: relative;
    min-width: 240px;
    flex: 0 1 280px;
}
.bk-search-wrap i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #7c9186;
    font-size: .85rem;
    pointer-events: none;
}
.bk-search {
    width: 100%;
    padding: 8px 12px 8px 34px;
    border-radius: 999px;
    border: 1px solid #d7e2dc;
    background: #f9fbfa;
    font-size: .84rem;
    outline: none;
    transition: border-color .15s, background .15s;
}
.bk-search:focus {
    border-color: var(--brand);
    background: #fff;
}
.bk-table-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.bk-table {
    width: 100%;
    border-collapse: collapse;
}
.bk-table th {
    background: #f6f9f7;
    color: #5c7065;
    font-size: .73rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    padding: 13px 16px;
    border-bottom: 1px solid #e6eee9;
    text-align: left;
    white-space: nowrap;
}
.bk-table td {
    padding: 15px 16px;
    border-bottom: 1px solid #eef3f0;
    vertical-align: top;
    font-size: .87rem;
}
.bk-table tbody tr:last-child td {
    border-bottom: none;
}
.bk-table tbody tr:hover {
    background: #fafdfb;
}
.bk-ref-code {
    display: inline-block;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-weight: 700;
    font-size: .84rem;
    color: #163327;
    background: #eef5f1;
    padding: 3px 8px;
    border-radius: 7px;
    white-space: nowrap;
}
.bk-meta {
    display: block;
    color: #6b7f74;
    font-size: .77rem;
    margin-top: 4px;
    white-space: nowrap;
}
.bk-route {
    font-weight: 700;
    color: #12261d;
    white-space: nowrap;
}
.bk-sub {
    display: block;
    color: #5f7268;
    font-size: .79rem;
    margin-top: 3px;
}
.bk-pax-name {
    font-weight: 600;
    color: #162920;
    white-space: nowrap;
}
.bk-seats-pill {
    display: inline-block;
    font-weight: 700;
    font-size: .82rem;
    color: #0f5c42;
    background: #e9f6f0;
    padding: 2px 8px;
    border-radius: 6px;
    margin-bottom: 4px;
}
.bk-fare {
    font-weight: 700;
    color: #14281f;
    font-size: .88rem;
    white-space: nowrap;
}
.bk-pay-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: .71rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
    margin-top: 4px;
    background: #eef2f6;
    color: #3b4c5e;
    white-space: nowrap;
}
.bk-pay-pill.paid {
    background: #e6f7ee;
    color: #157347;
}
.bk-pay-ref {
    display: block;
    max-width: 155px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: .72rem;
    color: #7c8f84;
    margin-top: 3px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}
.bk-reason {
    display: block;
    max-width: 210px;
    font-size: .76rem;
    color: #6b7d73;
    margin-top: 5px;
    line-height: 1.35;
}
.bk-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: nowrap;
}
.bk-actions form {
    margin: 0;
}
.bk-actions .btn-sm {
    white-space: nowrap;
    padding: 6px 11px;
    font-size: .78rem;
    border-radius: 8px;
}
.bk-reject-pop {
    position: relative;
}
.bk-reject-pop summary {
    list-style: none;
    cursor: pointer;
}
.bk-reject-pop summary::-webkit-details-marker {
    display: none;
}
.bk-reject-box {
    position: absolute;
    right: 0;
    top: calc(100% + 6px);
    z-index: 20;
    background: #fff;
    border: 1px solid #dce5e0;
    border-radius: 12px;
    padding: 10px;
    min-width: 220px;
    box-shadow: 0 10px 26px rgba(15, 34, 24, .14);
}
.bk-sel-col {
    display: none;
    width: 42px;
    text-align: center;
    vertical-align: middle !important;
}
.bk-select-mode .bk-sel-col {
    display: table-cell;
}
.bk-sel-chk {
    width: 17px;
    height: 17px;
    accent-color: #dc2626;
    cursor: pointer;
}
.bk-table tbody tr.is-selected {
    background: #fef2f2 !important;
}
.bk-del-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 15px;
    border-radius: 999px;
    font-size: .83rem;
    font-weight: 600;
    border: 1px solid #fecaca;
    background: #fef2f2;
    color: #b91c1c;
    cursor: pointer;
    transition: all .15s ease;
}
.bk-del-btn:hover {
    background: #fee2e2;
    border-color: #fca5a5;
}
.bk-del-confirm {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 999px;
    font-size: .83rem;
    font-weight: 600;
    border: 1px solid #dc2626;
    background: #dc2626;
    color: #fff;
    cursor: pointer;
    transition: all .15s ease;
}
.bk-del-confirm:disabled {
    opacity: .45;
    cursor: not-allowed;
}
.bk-del-cancel {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 999px;
    font-size: .83rem;
    font-weight: 600;
    border: 1px solid #d5e0da;
    background: #fff;
    color: #3f5549;
    cursor: pointer;
}
</style>

<div class="dash-head row between" style="align-items:flex-end;flex-wrap:wrap;gap:12px">
    <div>
        <div class="dash-crumb"><i class="fa-solid fa-ticket"></i> <span>/</span> <span>Booking Requests</span></div>
        <h1>Booking Requests</h1>
        <p>Review passenger reservations, verify Khalti/QR payments, and update trip statuses.</p>
    </div>
    <?php if ($bookings): ?>
    <div class="row" style="gap:8px;align-items:center">
        <button type="button" id="bk-enter-delete" class="bk-del-btn">
            <i class="fa-regular fa-trash-can"></i> Delete
        </button>
        <div id="bk-delete-controls" style="display:none;align-items:center;gap:8px">
            <form method="post" id="bk-bulk-delete-form" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="bulk_delete">
                <input type="hidden" name="filter" value="<?= e($status) ?>">
                <div id="bk-bulk-inputs"></div>
                <button type="submit" id="bk-confirm-delete" class="bk-del-confirm" disabled>
                    <i class="fa-regular fa-trash-can"></i> Delete Selected (<span id="bk-sel-count">0</span>)
                </button>
            </form>
            <button type="button" id="bk-exit-delete" class="bk-del-cancel">Cancel</button>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="bk-toolbar">
    <div class="bk-tabs">
        <?php foreach ($allowed as $st): ?>
            <a class="bk-tab <?= $status === $st ? 'active' : '' ?>" href="<?= e(url('operator/bookings.php?status=' . $st)) ?>">
                <span><?= e(ucfirst($st)) ?></span>
                <span class="bk-cnt"><?= (int) $counts[$st] ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="bk-search-wrap">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input id="bk-live-search" class="bk-search" type="search" placeholder="Filter ref, passenger, route...">
    </div>
</div>

<?php if (!$bookings): ?>
    <div class="card empty" style="padding:44px 16px">
        <i class="fa-regular fa-clipboard" style="font-size:2rem;color:var(--brand);margin-bottom:10px;display:block"></i>
        <p style="margin:0;font-weight:600;color:#1d3328">No <?= $status === 'all' ? '' : e($status) . ' ' ?>bookings found.</p>
        <small class="muted">Switch tabs above or wait for new passenger booking requests.</small>
    </div>
<?php else: ?>
    <div class="bk-table-card table-wrap" id="bk-table-wrap">
        <table class="bk-table" id="bk-table">
            <thead>
                <tr>
                    <th class="bk-sel-col"><input type="checkbox" id="bk-select-all" class="bk-sel-chk" title="Select all visible"></th>
                    <th>Reference</th>
                    <th>Journey</th>
                    <th>Passenger</th>
                    <th>Seats &amp; Fare</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $bk):
                $searchHay = strtolower(
                    $bk['booking_reference'] . ' ' .
                    $bk['contact_name'] . ' ' .
                    $bk['contact_phone'] . ' ' .
                    $bk['source'] . ' ' .
                    $bk['destination'] . ' ' .
                    $bk['bus_name']
                );
                $isPaid = ($bk['payment_status'] ?? '') === 'paid';
            ?>
                <tr data-search="<?= e($searchHay) ?>">
                    <td class="bk-sel-col">
                        <input type="checkbox" class="bk-sel-chk bk-row-chk" value="<?= (int) $bk['id'] ?>" aria-label="Select <?= e($bk['booking_reference']) ?>">
                    </td>
                    <td>
                        <span class="bk-ref-code"><?= e($bk['booking_reference']) ?></span>
                        <span class="bk-meta"><?= e(fmt_datetime($bk['created_at'])) ?></span>
                        <?php if ($bk['status'] === 'pending'): ?>
                            <span class="bk-meta" style="color:#b45309;font-weight:600"><i class="fa-regular fa-clock"></i> Hold until <?= e(date('g:i A', strtotime($bk['hold_expires_at']))) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="bk-route"><?= e($bk['source']) ?> → <?= e($bk['destination']) ?></div>
                        <span class="bk-sub"><i class="fa-regular fa-calendar" style="margin-right:4px"></i><?= e(fmt_date($bk['travel_date'])) ?> · <?= e(fmt_time($bk['departure_time'])) ?></span>
                        <span class="bk-sub">
                            <?= e($bk['bus_name']) ?> · Board: <strong><?= e($bk['boarding_point'] ?: $bk['source']) ?></strong>
                            <?php if (!empty($bk['dropping_point'])): ?>
                                · Drop: <strong><?= e($bk['dropping_point']) ?></strong>
                            <?php endif; ?>
                        </span>
                    </td>
                    <td>
                        <div class="bk-pax-name"><?= e($bk['contact_name']) ?></div>
                        <span class="bk-meta"><i class="fa-solid fa-phone" style="font-size:.68rem;margin-right:4px"></i><?= e($bk['contact_phone']) ?></span>
                    </td>
                    <td>
                        <div><span class="bk-seats-pill"><?= e(booking_seat_labels((int) $bk['id'])) ?></span></div>
                        <div class="bk-fare"><?= e(npr($bk['total_fare'])) ?></div>
                        <?php if (!empty($bk['payment_method'])): ?>
                            <span class="bk-pay-pill <?= $isPaid ? 'paid' : '' ?>">
                                <i class="fa-solid <?= $isPaid ? 'fa-circle-check' : 'fa-wallet' ?>"></i>
                                <?= e(strtoupper(str_replace('_', ' ', $bk['payment_method']))) ?><?= $isPaid ? ' · Paid' : '' ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($bk['payment_ref'])): ?>
                            <span class="bk-pay-ref" title="Ref: <?= e($bk['payment_ref']) ?>">Ref: <?= e($bk['payment_ref']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($bk['payment_proof'])): ?>
                            <a href="<?= e(url($bk['payment_proof'])) ?>" target="_blank" rel="noopener" style="display:inline-block;margin-top:4px;font-size:.76rem"><i class="fa-solid fa-receipt"></i> View receipt</a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= status_badge($bk['status']) ?>
                        <?php if ($bk['decision_reason']): ?>
                            <span class="bk-reason"><?= e($bk['decision_reason']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($bk['status'] === 'pending'): ?>
                            <div class="bk-actions">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                    <input type="hidden" name="filter" value="<?= e($status) ?>">
                                    <button class="btn btn-sm btn-ok" type="submit"><i class="fa-solid fa-check"></i> Approve</button>
                                </form>
                                <details class="bk-reject-pop">
                                    <summary class="btn btn-sm btn-danger"><i class="fa-solid fa-xmark"></i> Reject</summary>
                                    <div class="bk-reject-box">
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reject">
                                            <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                            <input type="hidden" name="filter" value="<?= e($status) ?>">
                                            <input type="text" name="reason" placeholder="Reason (optional)" maxlength="255" style="margin-bottom:8px;width:100%">
                                            <button class="btn btn-sm btn-danger btn-block" type="submit">Confirm Reject</button>
                                        </form>
                                    </div>
                                </details>
                            </div>
                        <?php elseif ($bk['status'] === 'approved'): ?>
                            <div class="bk-actions">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="complete">
                                    <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                    <input type="hidden" name="filter" value="<?= e($status) ?>">
                                    <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-flag-checkered"></i> Complete</button>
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
    <script>
    (function () {
        var inp = document.getElementById('bk-live-search');
        var rows = document.querySelectorAll('#bk-table tbody tr');
        if (inp && rows.length) {
            inp.addEventListener('input', function () {
                var q = inp.value.trim().toLowerCase();
                rows.forEach(function (tr) {
                    var hay = tr.getAttribute('data-search') || '';
                    tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
                });
                syncSelectAll();
            });
        }

        var wrap = document.getElementById('bk-table-wrap');
        var enterBtn = document.getElementById('bk-enter-delete');
        var exitBtn = document.getElementById('bk-exit-delete');
        var controls = document.getElementById('bk-delete-controls');
        var confirmBtn = document.getElementById('bk-confirm-delete');
        var countEl = document.getElementById('bk-sel-count');
        var selectAll = document.getElementById('bk-select-all');
        var bulkForm = document.getElementById('bk-bulk-delete-form');
        var bulkInputs = document.getElementById('bk-bulk-inputs');
        var rowChks = document.querySelectorAll('.bk-row-chk');

        function updateSelection() {
            var checked = [];
            rowChks.forEach(function (chk) {
                var tr = chk.closest('tr');
                if (chk.checked) {
                    checked.push(chk.value);
                    if (tr) tr.classList.add('is-selected');
                } else {
                    if (tr) tr.classList.remove('is-selected');
                }
            });
            if (countEl) countEl.textContent = String(checked.length);
            if (confirmBtn) confirmBtn.disabled = checked.length === 0;
            syncSelectAll();
        }

        function syncSelectAll() {
            if (!selectAll) return;
            var visible = Array.prototype.filter.call(rowChks, function (chk) {
                var tr = chk.closest('tr');
                return tr && tr.style.display !== 'none';
            });
            if (!visible.length) {
                selectAll.checked = false;
                selectAll.indeterminate = false;
                return;
            }
            var checkedCount = visible.filter(function (c) { return c.checked; }).length;
            selectAll.checked = checkedCount === visible.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < visible.length;
        }

        if (enterBtn && wrap && controls) {
            enterBtn.addEventListener('click', function () {
                wrap.classList.add('bk-select-mode');
                enterBtn.style.display = 'none';
                controls.style.display = 'flex';
            });
        }

        if (exitBtn && wrap && controls && enterBtn) {
            exitBtn.addEventListener('click', function () {
                wrap.classList.remove('bk-select-mode');
                controls.style.display = 'none';
                enterBtn.style.display = '';
                rowChks.forEach(function (chk) { chk.checked = false; });
                updateSelection();
            });
        }

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                rowChks.forEach(function (chk) {
                    var tr = chk.closest('tr');
                    if (tr && tr.style.display !== 'none') {
                        chk.checked = selectAll.checked;
                    }
                });
                updateSelection();
            });
        }

        rowChks.forEach(function (chk) {
            chk.addEventListener('change', updateSelection);
        });

        if (bulkForm && bulkInputs) {
            bulkForm.addEventListener('submit', function (e) {
                var selected = Array.prototype.filter.call(rowChks, function (c) { return c.checked; });
                if (!selected.length) {
                    e.preventDefault();
                    return;
                }
                if (bulkForm.dataset.ggConfirmed !== '1') {
                    e.preventDefault();
                    var msg = 'Permanently delete ' + selected.length + ' selected booking(s)? This cannot be undone.';
                    if (typeof window.ggConfirm === 'function') {
                        window.ggConfirm(msg, function () {
                            bulkForm.dataset.ggConfirmed = '1';
                            bulkForm.requestSubmit ? bulkForm.requestSubmit() : bulkForm.submit();
                        });
                    }
                    return;
                }
                bulkForm.dataset.ggConfirmed = '';
                bulkInputs.innerHTML = '';
                selected.forEach(function (c) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'booking_ids[]';
                    hidden.value = c.value;
                    bulkInputs.appendChild(hidden);
                });
            });
        }
    })();
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
