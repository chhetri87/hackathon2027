<?php
/**
 * Passenger complaints: submit and track. Recipient is either a registered operator
 * or a "Traffic Police report" which is only RECORDED on the platform (no official integration).
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');

$myBookings = db_all(
    "SELECT bk.id, bk.booking_reference, r.source, r.destination, s.travel_date, bu.operator_id
     FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN routes r ON r.id = s.route_id JOIN buses bu ON bu.id = s.bus_id
     WHERE bk.passenger_id = ? ORDER BY s.travel_date DESC LIMIT 30",
    [$user['id']]
);
$operators = db_all("SELECT id, organization_name FROM operators WHERE verification_status = 'approved' ORDER BY organization_name");

if (is_post()) {
    csrf_verify();
    $recipient  = input('recipient_type') === 'traffic_police' ? 'traffic_police' : 'operator';
    $category   = input('category');
    $desc       = mb_substr(input('description'), 0, 3000);
    $bookingRef = input('booking_ref');
    $operatorId = input_int('operator_id');

    $booking = null;
    if ($bookingRef !== '') {
        foreach ($myBookings as $mb) {
            if ($mb['booking_reference'] === $bookingRef) {
                $booking = $mb;
            }
        }
    }
    if ($booking && $recipient === 'operator') {
        $operatorId = (int) $booking['operator_id'];
    }

    $errors = [];
    if (!in_array($category, COMPLAINT_CATEGORIES, true)) {
        $errors[] = 'Choose a complaint category.';
    }
    if (mb_strlen($desc) < 15) {
        $errors[] = 'Please describe what happened (at least 15 characters).';
    }
    if ($recipient === 'operator' && !in_array($operatorId, array_map('intval', array_column($operators, 'id')), true)) {
        $errors[] = 'Choose the operator this complaint is about.';
    }

    if ($errors) {
        foreach ($errors as $er) {
            flash('error', $er);
        }
    } else {
        $ref = unique_reference('CMP', 'complaints', 'reference_number');
        db_exec('INSERT INTO complaints (reference_number, passenger_id, recipient_type, operator_id, booking_id, category, description, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$ref, $user['id'], $recipient, $recipient === 'operator' ? $operatorId : ($booking['operator_id'] ?? null),
             $booking['id'] ?? null, $category, $desc, 'submitted', now(), now()]);
        $cid = (int) db()->lastInsertId();

        if ($recipient === 'operator') {
            $opUser = (int) db_val('SELECT user_id FROM operators WHERE id = ?', [$operatorId]);
            notify($opUser, 'New complaint received', "{$ref}: {$category}", 'operator/complaints.php');
        }
        foreach (db_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) {
            notify((int) $a['id'], $recipient === 'traffic_police' ? 'New authority report recorded' : 'New complaint submitted', "{$ref}: {$category}", 'admin/complaints.php');
        }
        audit('complaint_submitted', 'complaint', $cid, $ref);
        flash('success', "Complaint {$ref} submitted. You can track its status below.");
        redirect('complaints.php');
    }
    redirect('complaints.php' . ($bookingRef ? '?booking=' . urlencode($bookingRef) : ''));
}

$complaints = db_all(
    'SELECT c.*, o.organization_name FROM complaints c LEFT JOIN operators o ON o.id = c.operator_id
     WHERE c.passenger_id = ? ORDER BY c.created_at DESC',
    [$user['id']]
);
$updates = [];
if ($complaints) {
    $ids = array_map('intval', array_column($complaints, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT cu.*, u.full_name, u.role FROM complaint_updates cu JOIN users u ON u.id = cu.actor_id WHERE cu.complaint_id IN ($in) ORDER BY cu.created_at", $ids) as $u) {
        $updates[(int) $u['complaint_id']][] = $u;
    }
}

$prefBooking = input('booking');
$pageTitle = 'Complaints';
require __DIR__ . '/includes/header.php';
?>
<div class="grid grid-side">
    <section class="card">
        <h1>My complaints <span class="ne">मेरो उजुरी</span></h1>
        <?php if (!$complaints): ?>
            <div class="empty"><div class="icon">📝</div><p>You have not submitted any complaints.</p></div>
        <?php endif; ?>
        <?php foreach ($complaints as $c): ?>
            <article class="summary-box" style="margin-bottom:12px">
                <div class="row between">
                    <div><span class="ref"><?= e($c['reference_number']) ?></span> · <strong><?= e($c['category']) ?></strong></div>
                    <?= status_badge($c['status']) ?>
                </div>
                <div class="muted" style="font-size:.88rem">
                    <?php if ($c['recipient_type'] === 'operator'): ?>
                        Sent to operator: <?= e($c['organization_name'] ?? '—') ?>
                    <?php else: ?>
                        Traffic Police report — <em>recorded on GaunGadi and reviewed by the SuperAdmin; not officially delivered to Nepal Traffic Police.</em>
                    <?php endif; ?>
                    · <?= e(fmt_datetime($c['created_at'])) ?>
                </div>
                <p style="white-space:pre-line"><?= e($c['description']) ?></p>
                <?php foreach ($updates[(int) $c['id']] ?? [] as $u): ?>
                    <div style="border-left:3px solid var(--brand);padding-left:10px;margin-top:8px">
                        <small><strong><?= e($u['role'] === 'admin' ? 'GaunGadi Admin' : ($u['role'] === 'operator' ? 'Operator' : 'You')) ?></strong> · <?= e(fmt_datetime($u['created_at'])) ?> · <?= e(STATUS_LABELS[$u['status']][0] ?? $u['status']) ?></small>
                        <div style="white-space:pre-line"><?= e($u['message']) ?></div>
                    </div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    </section>

    <aside class="card">
        <h2>Submit a complaint</h2>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label>Send to</label>
                <div class="radio-cards">
                    <label><input type="radio" name="recipient_type" value="operator" checked> Operator</label>
                    <label><input type="radio" name="recipient_type" value="traffic_police"> Traffic Police report</label>
                </div>
                <p class="hint">GaunGadi is <strong>not</strong> officially integrated with Nepal Traffic Police. Authority reports are recorded and reviewed by the GaunGadi SuperAdmin only. For emergencies call 100.</p>
            </div>
            <div class="field">
                <label for="booking_ref">Related booking <span class="hint">(optional)</span></label>
                <select id="booking_ref" name="booking_ref">
                    <option value="">— None —</option>
                    <?php foreach ($myBookings as $mb): ?>
                        <option value="<?= e($mb['booking_reference']) ?>" <?= $prefBooking === $mb['booking_reference'] ? 'selected' : '' ?>>
                            <?= e($mb['booking_reference'] . ' · ' . $mb['source'] . ' → ' . $mb['destination'] . ' · ' . $mb['travel_date']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="operator_id">Operator <span class="hint">(auto-filled from booking)</span></label>
                <select id="operator_id" name="operator_id">
                    <option value="0">— Select operator —</option>
                    <?php foreach ($operators as $o): ?><option value="<?= (int) $o['id'] ?>"><?= e($o['organization_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="category">Category</label>
                <select id="category" name="category" required>
                    <option value="">— Select —</option>
                    <?php foreach (COMPLAINT_CATEGORIES as $cat): ?><option><?= e($cat) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="description">What happened?</label>
                <textarea id="description" name="description" required minlength="15" maxlength="3000" placeholder="Date, time, bus number and what happened"></textarea>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Submit complaint</button>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
