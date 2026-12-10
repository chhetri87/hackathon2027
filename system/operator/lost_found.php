<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
$user = current_user();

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

if (is_post()) {
    csrf_verify();
    $action = input('action');
    if ($action === 'status') {
        $rid    = input_int('report_id');
        $status = input('status');
        $rep = db_one('SELECT * FROM lost_found_reports WHERE id = ? AND operator_id = ?', [$rid, $opId]);
        $allowed = ['submitted', 'under_review', 'found', 'ready_for_claim', 'returned', 'closed'];
        if ($rep && in_array($status, $allowed, true)) {
            db_exec('UPDATE lost_found_reports SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $rid]);
            notify((int) $rep['reporter_id'], 'Lost & Found update: ' . $rep['reference_number'],
                "{$op['organization_name']} updated {$rep['item_name']} to " . (STATUS_LABELS[$status][0] ?? $status) . '.',
                'lost_found.php');
            audit('lost_found_updated', 'lost_found', $rid, $status);
            flash('success', "Updated {$rep['reference_number']}.");
        }
    } elseif ($action === 'claim_decision') {
        $cid      = input_int('claim_id');
        $decision = input('decision') === 'approved' ? 'approved' : 'rejected';
        $claim = db_one(
            'SELECT c.*, r.reference_number, r.item_name FROM lost_found_claims c JOIN lost_found_reports r ON r.id = c.report_id WHERE c.id = ? AND r.operator_id = ?',
            [$cid, $opId]
        );
        if ($claim) {
            db_exec('UPDATE lost_found_claims SET status = ?, reviewed_by = ? WHERE id = ?', [$decision, $user['id'], $cid]);
            if ($decision === 'approved') {
                db_exec("UPDATE lost_found_reports SET status = 'returned', updated_at = ? WHERE id = ?", [now(), $claim['report_id']]);
            }
            notify((int) $claim['claimant_id'], 'Item claim ' . $decision,
                "Your ownership claim for {$claim['reference_number']} ({$claim['item_name']}) was {$decision}.",
                'lost_found.php');
            flash('success', "Claim marked as {$decision}.");
        }
    }
    redirect('operator/lost_found.php');
}

$reports = db_all(
    'SELECT r.*, u.full_name AS reporter_name, u.phone AS reporter_phone
     FROM lost_found_reports r JOIN users u ON u.id = r.reporter_id
     WHERE r.operator_id = ? ORDER BY r.updated_at DESC LIMIT 80',
    [$opId]
);
$claimsByReport = [];
if ($reports) {
    $ids = array_map('intval', array_column($reports, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT c.*, u.full_name, u.phone FROM lost_found_claims c JOIN users u ON u.id = c.claimant_id WHERE c.report_id IN ($in) ORDER BY c.created_at DESC", $ids) as $cl) {
        $claimsByReport[(int) $cl['report_id']][] = $cl;
    }
}

$pageTitle     = 'Lost & Found';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>Lost &amp; Found Reports — <?= e($op['organization_name']) ?></h2>
    <?php if (!$reports): ?>
        <div class="empty"><p>No lost &amp; found reports assigned to your organisation.</p></div>
    <?php else: ?>
        <?php foreach ($reports as $r): ?>
            <article class="summary-box" style="margin-bottom:14px">
                <div class="row between">
                    <div>
                        <span class="ref" style="font-size:.9rem"><?= e($r['reference_number']) ?></span> ·
                        <span class="tag"><?= e(ucfirst($r['report_type'])) ?></span>
                        <strong><?= e($r['item_name']) ?></strong>
                    </div>
                    <?= status_badge($r['status']) ?>
                </div>
                <div class="muted" style="font-size:.85rem;margin:4px 0">
                    Reporter: <?= e($r['reporter_name']) ?> (<?= e($r['reporter_phone']) ?>) · <?= e(fmt_datetime($r['created_at'])) ?>
                </div>
                <p style="white-space:pre-line;margin:4px 0 10px"><?= e($r['description']) ?></p>

                <form method="post" class="row" style="gap:8px;margin-bottom:10px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                    <select name="status" style="max-width:220px">
                        <?php foreach (['submitted','under_review','found','ready_for_claim','returned','closed'] as $st): ?>
                            <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e(STATUS_LABELS[$st][0] ?? ucfirst($st)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-primary" type="submit">Update Status</button>
                </form>

                <?php foreach ($claimsByReport[(int) $r['id']] ?? [] as $cl): ?>
                    <div style="border-left:3px solid var(--brand);padding-left:10px;margin-top:8px">
                        <div class="row between">
                            <strong>Claim by <?= e($cl['full_name']) ?> (<?= e($cl['phone']) ?>)</strong>
                            <?= status_badge($cl['status']) ?>
                        </div>
                        <p style="margin:4px 0 8px;font-size:.88rem"><?= e($cl['claim_details']) ?></p>
                        <?php if ($cl['status'] === 'pending'): ?>
                            <div class="actions">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="claim_decision">
                                    <input type="hidden" name="claim_id" value="<?= (int) $cl['id'] ?>">
                                    <input type="hidden" name="decision" value="approved">
                                    <button class="btn btn-sm btn-ok" type="submit">Approve &amp; Mark Returned</button>
                                </form>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="claim_decision">
                                    <input type="hidden" name="claim_id" value="<?= (int) $cl['id'] ?>">
                                    <input type="hidden" name="decision" value="rejected">
                                    <button class="btn btn-sm btn-danger" type="submit">Reject Claim</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
