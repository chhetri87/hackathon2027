<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
$uid  = (int) $user['id'];

// Auto-create tables on existing DBs
db()->exec("CREATE TABLE IF NOT EXISTS lost_found_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_number VARCHAR(20) NOT NULL UNIQUE,
    reporter_id INT UNSIGNED NOT NULL,
    operator_id INT UNSIGNED NULL,
    booking_id INT UNSIGNED NULL,
    report_type ENUM('lost','found') NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    travel_date DATE NULL,
    status ENUM('submitted','under_review','found','ready_for_claim','returned','closed') NOT NULL DEFAULT 'submitted',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

db()->exec("CREATE TABLE IF NOT EXISTS lost_found_claims (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NOT NULL,
    claimant_id INT UNSIGNED NOT NULL,
    claim_details TEXT NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$myBookings = db_all(
    "SELECT bk.id, bk.booking_reference, r.source, r.destination, s.travel_date, bu.operator_id
     FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN routes r ON r.id = s.route_id JOIN buses bu ON bu.id = s.bus_id
     WHERE bk.passenger_id = ? ORDER BY s.travel_date DESC LIMIT 25",
    [$uid]
);
$operators = db_all("SELECT id, organization_name FROM operators WHERE verification_status = 'approved' ORDER BY organization_name");

if (is_post()) {
    csrf_verify();
    $action = input('action', 'report');

    if ($action === 'report') {
        $type       = input('report_type') === 'found' ? 'found' : 'lost';
        $itemName   = mb_substr(input('item_name'), 0, 120);
        $desc       = mb_substr(input('description'), 0, 2000);
        $travelDate = input('travel_date');
        $bookingRef = input('booking_ref');
        $operatorId = input_int('operator_id');

        $booking = null;
        foreach ($myBookings as $mb) {
            if ($bookingRef !== '' && $mb['booking_reference'] === $bookingRef) {
                $booking = $mb;
            }
        }
        if ($booking) {
            $operatorId = (int) $booking['operator_id'];
        }
        if (!in_array($operatorId, array_map('intval', array_column($operators, 'id')), true)) {
            $operatorId = 0;
        }
        $dateVal = (DateTime::createFromFormat('Y-m-d', $travelDate) !== false) ? $travelDate : null;

        if (mb_strlen($itemName) < 3) {
            flash('error', 'Please enter the item name (at least 3 characters).');
        } elseif (mb_strlen($desc) < 10) {
            flash('error', 'Please describe the item and where it was lost or found.');
        } else {
            $ref = unique_reference('LF', 'lost_found_reports', 'reference_number');
            db_exec('INSERT INTO lost_found_reports (reference_number, reporter_id, operator_id, booking_id, report_type, item_name, description, travel_date, status, created_at, updated_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$ref, $uid, $operatorId ?: null, $booking['id'] ?? null, $type, $itemName, $desc, $dateVal, 'submitted', now(), now()]);
            $rid = (int) db()->lastInsertId();

            if ($operatorId > 0) {
                $opUser = (int) db_val('SELECT user_id FROM operators WHERE id = ?', [$operatorId]);
                if ($opUser) {
                    notify($opUser, 'New Lost & Found report', "{$ref} (" . ucfirst($type) . "): {$itemName}", 'operator/lost_found.php');
                }
            }
            audit('lost_found_reported', 'lost_found', $rid, "{$ref} ({$type}): {$itemName}");
            flash('success', "Report {$ref} submitted. Track its status below.");
        }
    } elseif ($action === 'claim') {
        $reportId = input_int('report_id');
        $details  = mb_substr(input('claim_details'), 0, 1500);
        $rep = db_one("SELECT * FROM lost_found_reports WHERE id = ? AND status IN ('found','ready_for_claim')", [$reportId]);
        if (!$rep) {
            flash('error', 'This item is not open for claims.');
        } elseif (mb_strlen($details) < 10) {
            flash('error', 'Provide identifying details (colour, brand, contents, seat) so the operator can verify ownership.');
        } elseif (db_val('SELECT 1 FROM lost_found_claims WHERE report_id = ? AND claimant_id = ?', [$reportId, $uid])) {
            flash('warn', 'You have already submitted a claim for this item.');
        } else {
            db_exec('INSERT INTO lost_found_claims (report_id, claimant_id, claim_details, status, created_at) VALUES (?,?,?,?,?)',
                [$reportId, $uid, $details, 'pending', now()]);
            if ($rep['operator_id']) {
                $opUser = (int) db_val('SELECT user_id FROM operators WHERE id = ?', [$rep['operator_id']]);
                if ($opUser) {
                    notify($opUser, 'New item claim submitted', "Claim submitted for {$rep['reference_number']} ({$rep['item_name']}).", 'operator/lost_found.php');
                }
            }
            audit('lost_found_claimed', 'lost_found', $reportId, $rep['reference_number']);
            flash('success', "Claim submitted for {$rep['reference_number']}. The operator will verify ownership before return.");
        }
    }
    redirect('lost_found.php');
}

$myReports = db_all(
    'SELECT r.*, o.organization_name FROM lost_found_reports r LEFT JOIN operators o ON o.id = r.operator_id
     WHERE r.reporter_id = ? ORDER BY r.created_at DESC',
    [$uid]
);
// Privacy-safe found items open for claim (no reporter contact details or full private description shown publicly)
$claimable = db_all(
    "SELECT r.id, r.reference_number, r.item_name, r.travel_date, r.status, r.created_at, o.organization_name,
            (SELECT status FROM lost_found_claims c WHERE c.report_id = r.id AND c.claimant_id = ? LIMIT 1) AS my_claim_status
     FROM lost_found_reports r LEFT JOIN operators o ON o.id = r.operator_id
     WHERE r.status IN ('found','ready_for_claim') AND r.reporter_id <> ?
     ORDER BY r.updated_at DESC LIMIT 20",
    [$uid, $uid]
);

$pageTitle = 'Lost & Found';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Lost &amp; Found</span></div>
    <h1>Lost &amp; Found</h1>
    <p>Report a lost or found item on a bus, or submit a verified ownership claim.</p>
</div>

<div class="grid grid-side">
    <div class="stack">
        <section class="card">
            <h2>My Reports (<?= count($myReports) ?>)</h2>
            <?php if (!$myReports): ?>
                <div class="empty"><p>You have not submitted any lost or found reports yet.</p></div>
            <?php else: ?>
                <?php foreach ($myReports as $r): ?>
                    <article class="summary-box" style="margin-bottom:10px">
                        <div class="row between">
                            <div>
                                <span class="ref" style="font-size:.9rem"><?= e($r['reference_number']) ?></span> ·
                                <span class="tag"><?= e(ucfirst($r['report_type'])) ?></span>
                                <strong><?= e($r['item_name']) ?></strong>
                            </div>
                            <?= status_badge($r['status']) ?>
                        </div>
                        <div class="muted" style="font-size:.84rem;margin:4px 0">
                            <?= $r['organization_name'] ? 'Operator: ' . e($r['organization_name']) . ' · ' : '' ?>
                            <?= $r['travel_date'] ? 'Trip date: ' . e(fmt_date($r['travel_date'])) . ' · ' : '' ?>
                            Reported <?= e(fmt_datetime($r['created_at'])) ?>
                        </div>
                        <p style="margin:4px 0 0;white-space:pre-line;font-size:.9rem"><?= e($r['description']) ?></p>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Found Items Available to Claim</h2>
            <p class="hint" style="margin-top:0">To prevent fraud, full identifying details are hidden. Submit proof of ownership and the responsible operator will verify before return.</p>
            <?php if (!$claimable): ?>
                <p class="muted">No unclaimed found items listed right now.</p>
            <?php else: ?>
                <?php foreach ($claimable as $c): ?>
                    <article class="summary-box" style="margin-bottom:10px">
                        <div class="row between">
                            <div>
                                <span class="ref" style="font-size:.9rem"><?= e($c['reference_number']) ?></span> ·
                                <strong><?= e($c['item_name']) ?></strong>
                            </div>
                            <?= status_badge($c['status']) ?>
                        </div>
                        <div class="muted" style="font-size:.84rem;margin:4px 0 8px">
                            <?= $c['organization_name'] ? e($c['organization_name']) . ' · ' : '' ?>
                            <?= $c['travel_date'] ? 'Date: ' . e(fmt_date($c['travel_date'])) : 'Reported ' . e(fmt_date($c['created_at'])) ?>
                        </div>
                        <?php if ($c['my_claim_status']): ?>
                            <div>Your claim status: <?= status_badge($c['my_claim_status']) ?></div>
                        <?php else: ?>
                            <details>
                                <summary class="btn btn-sm btn-primary">Request Claim</summary>
                                <form method="post" style="margin-top:10px">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="claim">
                                    <input type="hidden" name="report_id" value="<?= (int) $c['id'] ?>">
                                    <div class="field">
                                        <label>Identifying details (proof of ownership)</label>
                                        <textarea name="claim_details" required minlength="10" maxlength="1500" placeholder="Describe colour, brand, unique marks, seat number, or contents inside"></textarea>
                                    </div>
                                    <button class="btn btn-sm btn-primary" type="submit">Submit Ownership Claim</button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <aside class="card">
        <h2>Register Lost or Found Item</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="report">
            <div class="field">
                <label>Report type</label>
                <div class="radio-cards">
                    <label><input type="radio" name="report_type" value="lost" checked> Lost Item</label>
                    <label><input type="radio" name="report_type" value="found"> Found Item</label>
                </div>
            </div>
            <div class="field">
                <label for="item_name">Item name</label>
                <input type="text" id="item_name" name="item_name" required maxlength="120" placeholder="e.g. Black backpack, Phone, Wallet">
            </div>
            <div class="field">
                <label for="booking_ref">Related booking <span class="hint">(optional)</span></label>
                <select id="booking_ref" name="booking_ref">
                    <option value="">— None —</option>
                    <?php foreach ($myBookings as $mb): ?>
                        <option value="<?= e($mb['booking_reference']) ?>"><?= e($mb['booking_reference'] . ' · ' . $mb['source'] . ' → ' . $mb['destination'] . ' · ' . $mb['travel_date']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="operator_id">Operator <span class="hint">(if known)</span></label>
                <select id="operator_id" name="operator_id">
                    <option value="0">— Select operator —</option>
                    <?php foreach ($operators as $o): ?><option value="<?= (int) $o['id'] ?>"><?= e($o['organization_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="travel_date">Travel date <span class="hint">(optional)</span></label>
                <input type="date" id="travel_date" name="travel_date" value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="field">
                <label for="description">Description</label>
                <textarea id="description" name="description" required minlength="10" maxlength="2000" placeholder="Describe the item, seat/rack location, and any helpful details"></textarea>
            </div>
            <button class="btn btn-solid-pill btn-block" type="submit">Submit Report</button>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
