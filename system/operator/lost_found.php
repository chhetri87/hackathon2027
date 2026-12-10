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

foreach ([
    "ALTER TABLE lost_found_reports ADD COLUMN operator_name_text VARCHAR(160) NULL AFTER operator_id",
    "ALTER TABLE lost_found_reports ADD COLUMN item_photo VARCHAR(255) NULL AFTER description",
    "ALTER TABLE lost_found_claims ADD COLUMN ticket_photo VARCHAR(255) NULL AFTER claim_details",
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {}
}

db()->exec("CREATE TABLE IF NOT EXISTS lost_found_claims (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NOT NULL,
    claimant_id INT UNSIGNED NOT NULL,
    claim_details TEXT NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

foreach ([
    "ALTER TABLE lost_found_reports ADD COLUMN operator_name_text VARCHAR(160) NULL AFTER operator_id",
    "ALTER TABLE lost_found_reports ADD COLUMN item_photo VARCHAR(255) NULL AFTER description",
    "ALTER TABLE lost_found_claims ADD COLUMN ticket_photo VARCHAR(255) NULL AFTER claim_details",
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {}
}

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'log_found') {
        $itemName = trim(mb_substr(input('item_name'), 0, 120));
        $desc     = trim(mb_substr(input('description'), 0, 1500));
        $tDate    = trim(input('travel_date'));
        if ($tDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tDate)) {
            $tDate = null;
        }

        $photoPath = null;
        if (!empty($_FILES['item_photo']['name']) && ($_FILES['item_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['item_photo'];
            if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 4 * 1024 * 1024) {
                flash('error', 'Item photo must be under 4 MB.');
                redirect('operator/lost_found.php');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($f['tmp_name']);
            $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($map[$mime])) {
                flash('error', 'Item photo must be PNG, JPG, or WEBP.');
                redirect('operator/lost_found.php');
            }
            $dir = __DIR__ . '/../assets/uploads/lost_found';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = 'lf_op_' . $opId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
            if (move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
                $photoPath = 'assets/uploads/lost_found/' . $fname;
            }
        }

        if (mb_strlen($itemName) < 2 || mb_strlen($desc) < 5) {
            flash('error', 'Enter both an item name and short description.');
        } else {
            $ref = unique_reference('LF', 'lost_found_reports', 'reference_number');
            db_exec(
                "INSERT INTO lost_found_reports (reference_number, reporter_id, operator_id, operator_name_text, report_type, item_name, description, item_photo, travel_date, status, created_at, updated_at)
                 VALUES (?,?,?,?,'found',?,?,?,?,'ready_for_claim',?,?)",
                [$ref, $user['id'], $opId, $op['organization_name'], $itemName, $desc, $photoPath, $tDate ?: null, now(), now()]
            );
            audit('lost_found_logged_by_operator', 'lost_found', (int) db()->lastInsertId(), "{$ref}: {$itemName}");
            flash('success', "Logged found item {$ref} ({$itemName}). Passengers can now view and claim it on Lost & Found.");
        }
    } elseif ($action === 'status') {
        $rid    = input_int('report_id');
        $status = input('status');
        $rep = db_one('SELECT * FROM lost_found_reports WHERE id = ? AND operator_id = ?', [$rid, $opId]);
        $allowed = ['submitted', 'under_review', 'found', 'ready_for_claim', 'returned', 'closed'];
        if ($rep && in_array($status, $allowed, true)) {
            db_exec('UPDATE lost_found_reports SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $rid]);
            if ((int) $rep['reporter_id'] !== (int) $user['id']) {
                notify((int) $rep['reporter_id'], 'Lost & Found update: ' . $rep['reference_number'],
                    "{$op['organization_name']} updated {$rep['item_name']} to " . (STATUS_LABELS[$status][0] ?? $status) . '.',
                    'lost_found.php');
            }
            audit('lost_found_updated', 'lost_found', $rid, $status);
            flash('success', "Updated {$rep['reference_number']} to " . (STATUS_LABELS[$status][0] ?? ucfirst($status)) . '.');
        }
    } elseif ($action === 'claim_decision') {
        $cid      = input_int('claim_id');
        $decision = input('decision') === 'approved' ? 'approved' : 'rejected';
        $claim = db_one(
            'SELECT c.*, r.reference_number, r.item_name, r.reporter_id FROM lost_found_claims c JOIN lost_found_reports r ON r.id = c.report_id WHERE c.id = ? AND r.operator_id = ?',
            [$cid, $opId]
        );
        if ($claim) {
            db_exec('UPDATE lost_found_claims SET status = ?, reviewed_by = ? WHERE id = ?', [$decision, $user['id'], $cid]);
            if ($decision === 'approved') {
                db_exec("UPDATE lost_found_reports SET status = 'returned', updated_at = ? WHERE id = ?", [now(), $claim['report_id']]);
                // Auto-reject any other pending claims for the same item
                $others = db_all("SELECT id, claimant_id FROM lost_found_claims WHERE report_id = ? AND id <> ? AND status = 'pending'", [$claim['report_id'], $cid]);
                foreach ($others as $ot) {
                    db_exec("UPDATE lost_found_claims SET status = 'rejected', reviewed_by = ? WHERE id = ?", [$user['id'], $ot['id']]);
                    notify((int) $ot['claimant_id'], 'Item already returned: ' . $claim['reference_number'],
                        "{$claim['item_name']} ({$claim['reference_number']}) has already been verified and returned to its owner.",
                        'lost_found.php');
                }
                if ((int) $claim['reporter_id'] !== (int) $user['id'] && (int) $claim['reporter_id'] !== (int) $claim['claimant_id']) {
                    notify((int) $claim['reporter_id'], 'Item returned: ' . $claim['reference_number'],
                        "{$op['organization_name']} verified ownership and marked {$claim['item_name']} as returned.",
                        'lost_found.php');
                }
            }
            notify((int) $claim['claimant_id'], 'Item claim ' . $decision,
                "Your ownership claim for {$claim['reference_number']} ({$claim['item_name']}) was {$decision} by {$op['organization_name']}.",
                'lost_found.php');
            audit('lost_found_claim_' . $decision, 'lost_found', (int) $claim['report_id'], "Claim #{$cid}");
            flash('success', $decision === 'approved'
                ? "Claim approved! {$claim['reference_number']} marked as Returned and removed from active feed."
                : "Claim rejected for {$claim['reference_number']}.");
        }
    } elseif ($action === 'delete_report') {
        $rid = input_int('report_id');
        $rep = db_one('SELECT id, reference_number FROM lost_found_reports WHERE id = ? AND operator_id = ?', [$rid, $opId]);
        if ($rep) {
            db_exec('DELETE FROM lost_found_claims WHERE report_id = ?', [$rid]);
            try { db_exec('DELETE FROM lost_found_comments WHERE report_id = ?', [$rid]); } catch (Throwable $ignored) {}
            db_exec('DELETE FROM lost_found_reports WHERE id = ?', [$rid]);
            audit('lost_found_deleted', 'lost_found', $rid, $rep['reference_number']);
            flash('success', "Deleted report {$rep['reference_number']}.");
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

$cntAll = count($reports);
$cntOpen = 0;
$cntPendingClaims = 0;
$cntResolved = 0;
foreach ($reports as $r) {
    $isRes = in_array($r['status'], ['returned', 'closed'], true);
    if ($isRes) $cntResolved++; else $cntOpen++;
    foreach ($claimsByReport[(int) $r['id']] ?? [] as $c) {
        if ($c['status'] === 'pending') { $cntPendingClaims++; break; }
    }
}

$pageTitle     = 'Lost & Found';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<style>
.lf-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 16px;
    padding: 12px 16px;
    margin-bottom: 18px;
    box-shadow: 0 2px 10px rgba(15, 34, 24, .04);
}
.lf-pills { display: flex; gap: 6px; flex-wrap: wrap; }
.lf-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 13px;
    border-radius: 999px;
    font-size: .82rem;
    font-weight: 600;
    color: #3f5549;
    background: #f4f7f5;
    border: none;
    cursor: pointer;
    transition: all .15s;
}
.lf-pill.active { background: var(--brand); color: #fff; }
.lf-pill span { font-size: .72rem; padding: 1px 7px; border-radius: 999px; background: rgba(15,34,24,.08); }
.lf-pill.active span { background: rgba(255,255,255,.22); }
.lf-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 18px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 4px 16px rgba(15, 34, 24, .04);
}
.lf-grid {
    display: grid;
    grid-template-columns: minmax(260px, 1.25fr) minmax(260px, 1fr);
    gap: 20px;
    align-items: start;
}
@media (max-width: 880px) {
    .lf-grid { grid-template-columns: 1fr; }
}
.lf-item-row {
    display: flex;
    gap: 16px;
    align-items: flex-start;
}
.lf-thumb {
    width: 112px;
    height: 112px;
    border-radius: 14px;
    object-fit: cover;
    border: 1px solid #e2ebe5;
    flex-shrink: 0;
}
.lf-ref {
    font-family: ui-monospace, Consolas, monospace;
    font-weight: 700;
    font-size: .82rem;
    background: #eef5f1;
    color: #163327;
    padding: 3px 8px;
    border-radius: 7px;
}
.lf-claim-box {
    background: #f8fbf9;
    border: 1px solid #e2ede6;
    border-left: 3px solid var(--brand);
    border-radius: 12px;
    padding: 12px 14px;
    margin-top: 10px;
}
.lf-modal-bg {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 999;
    background: rgba(10, 25, 18, .48);
    backdrop-filter: blur(3px);
    align-items: center;
    justify-content: center;
    padding: 18px;
}
.lf-modal-bg.is-open { display: flex; }
.lf-modal {
    width: 100%;
    max-width: 620px;
    background: #fff;
    border-radius: 22px;
    box-shadow: 0 22px 54px rgba(10, 28, 20, .24);
    overflow: hidden;
}
</style>

<div class="dash-head row between" style="align-items:flex-end;flex-wrap:wrap;gap:12px">
    <div>
        <div class="dash-crumb"><i class="fa-solid fa-suitcase"></i> <span>/</span> <span>Lost &amp; Found Desk</span></div>
        <h1>Lost &amp; Found Desk</h1>
        <p>Log items found on your vehicles, review passenger ticket proofs, and approve verified handovers.</p>
    </div>
    <button type="button" class="btn btn-primary" id="lf-open-modal" style="border-radius:11px;padding:10px 18px">
        <i class="fa-solid fa-plus"></i> Log Found Item
    </button>
</div>

<div class="lf-toolbar">
    <div class="lf-pills">
        <button type="button" class="lf-pill active" data-lf-filter="all">All <span><?= $cntAll ?></span></button>
        <button type="button" class="lf-pill" data-lf-filter="open">Open <span><?= $cntOpen ?></span></button>
        <button type="button" class="lf-pill" data-lf-filter="claims">Pending Claims <span><?= $cntPendingClaims ?></span></button>
        <button type="button" class="lf-pill" data-lf-filter="resolved">Returned / Closed <span><?= $cntResolved ?></span></button>
    </div>
    <input type="search" id="lf-search" placeholder="Search item, ref, passenger..." style="padding:7px 14px;border-radius:999px;border:1px solid #d5e0da;font-size:.84rem;min-width:220px">
</div>

<?php if (!$reports): ?>
    <div class="card empty" style="padding:48px 16px">
        <i class="fa-solid fa-suitcase-rolling" style="font-size:2.2rem;color:var(--brand);margin-bottom:10px;display:block"></i>
        <p style="margin:0 0 6px;font-weight:600;color:#14281f">No Lost &amp; Found reports yet.</p>
        <small class="muted">When a driver finds an item on your vehicle, click <strong>+ Log Found Item</strong> above so passengers can claim it.</small>
    </div>
<?php else: ?>
    <div id="lf-list">
    <?php foreach ($reports as $r):
        $claims = $claimsByReport[(int) $r['id']] ?? [];
        $hasPendingClaim = false;
        foreach ($claims as $cl) { if ($cl['status'] === 'pending') { $hasPendingClaim = true; break; } }
        $isResolved = in_array($r['status'], ['returned', 'closed'], true);
        $hay = strtolower($r['reference_number'] . ' ' . $r['item_name'] . ' ' . $r['description'] . ' ' . $r['reporter_name'] . ' ' . $r['reporter_phone']);
    ?>
        <article class="lf-card"
            data-lf-item
            data-resolved="<?= $isResolved ? '1' : '0' ?>"
            data-pending-claim="<?= $hasPendingClaim ? '1' : '0' ?>"
            data-search="<?= e($hay) ?>">
            <div class="lf-grid">
                <!-- Left: Item Info -->
                <div>
                    <div class="row between" style="align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap">
                        <div class="row" style="gap:6px;align-items:center">
                            <span class="lf-ref"><?= e($r['reference_number']) ?></span>
                            <span class="tag" style="font-size:.73rem;<?= $r['report_type'] === 'found' ? 'background:#e6f7ee;color:#0f5c42' : 'background:#fef3c7;color:#92400e' ?>">
                                <?= $r['report_type'] === 'found' ? 'Found Item' : 'Lost Item' ?>
                            </span>
                            <?= status_badge($r['status']) ?>
                        </div>
                        <small class="muted"><?= e(fmt_datetime($r['created_at'])) ?></small>
                    </div>

                    <div class="lf-item-row">
                        <?php if (!empty($r['item_photo'])): ?>
                            <a href="<?= e(url($r['item_photo'])) ?>" target="_blank" rel="noopener">
                                <img class="lf-thumb" src="<?= e(url($r['item_photo'])) ?>" alt="<?= e($r['item_name']) ?>">
                            </a>
                        <?php endif; ?>
                        <div style="min-width:0;flex:1">
                            <h3 style="margin:0 0 4px;font-size:1.05rem;color:#12261d"><?= e($r['item_name']) ?></h3>
                            <p style="margin:0 0 8px;color:#4a5f54;font-size:.88rem;line-height:1.45;white-space:pre-line"><?= e($r['description']) ?></p>
                            <div style="font-size:.8rem;color:#5c7065">
                                <i class="fa-regular fa-user" style="margin-right:4px"></i>
                                <strong><?= e($r['reporter_name']) ?></strong> ·
                                <a href="tel:<?= e($r['reporter_phone']) ?>" style="color:var(--brand);font-weight:600;text-decoration:none"><?= e($r['reporter_phone']) ?></a>
                                <?php if (!empty($r['travel_date'])): ?>
                                    · Trip: <?= e(fmt_date($r['travel_date'])) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Actions & Claims -->
                <div>
                    <div class="row between" style="gap:8px;flex-wrap:wrap;margin-bottom:10px">
                        <form method="post" class="row" style="gap:6px;margin:0;flex:1">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="status">
                            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                            <select name="status" style="height:36px;padding:0 10px;border-radius:9px;border:1px solid #d5e0da;font-size:.83rem;flex:1;min-width:140px">
                                <?php foreach (['submitted','under_review','found','ready_for_claim','returned','closed'] as $st): ?>
                                    <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e(STATUS_LABELS[$st][0] ?? ucfirst($st)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-primary" type="submit" style="height:36px;border-radius:9px;padding:0 14px">Update</button>
                        </form>
                        <form method="post" style="margin:0" data-confirm="Delete report <?= e($r['reference_number']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_report">
                            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                            <button class="btn btn-sm" type="submit" style="height:36px;border-radius:9px;padding:0 11px;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca" title="Delete report">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        </form>
                    </div>

                    <?php if (!$claims): ?>
                        <div style="padding:12px 14px;border-radius:12px;background:#f8fbf9;border:1px dashed #d5e3db;font-size:.82rem;color:#64796e">
                            <i class="fa-regular fa-hand" style="margin-right:5px"></i> No passenger claims submitted yet.
                        </div>
                    <?php else: ?>
                        <div style="font-size:.74rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#5c7065;margin-bottom:4px">
                            Ownership Claims (<?= count($claims) ?>)
                        </div>
                        <?php foreach ($claims as $cl): ?>
                            <div class="lf-claim-box">
                                <div class="row between" style="align-items:center;gap:8px;margin-bottom:6px">
                                    <div>
                                        <strong style="font-size:.88rem;color:#12261d"><?= e($cl['full_name']) ?></strong>
                                        <a href="tel:<?= e($cl['phone']) ?>" style="font-size:.8rem;color:var(--brand);margin-left:6px;text-decoration:none;font-weight:600"><?= e($cl['phone']) ?></a>
                                    </div>
                                    <?= status_badge($cl['status']) ?>
                                </div>
                                <p style="margin:0 0 8px;font-size:.84rem;color:#3d5247"><?= e($cl['claim_details']) ?></p>
                                <?php if ($cl['status'] === 'pending'): ?>
                                    <div class="row" style="gap:6px;flex-wrap:wrap">
                                        <form method="post" style="margin:0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="claim_decision">
                                            <input type="hidden" name="claim_id" value="<?= (int) $cl['id'] ?>">
                                            <input type="hidden" name="decision" value="approved">
                                            <button class="btn btn-sm btn-ok" type="submit" style="border-radius:8px"><i class="fa-solid fa-check"></i> Approve &amp; Handover</button>
                                        </form>
                                        <form method="post" style="margin:0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="claim_decision">
                                            <input type="hidden" name="claim_id" value="<?= (int) $cl['id'] ?>">
                                            <input type="hidden" name="decision" value="rejected">
                                            <button class="btn btn-sm" type="submit" style="border-radius:8px;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca">Reject</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Log Found Item Modal -->
<div class="lf-modal-bg" id="lf-modal" aria-hidden="true">
    <div class="lf-modal" role="dialog" aria-modal="true">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 22px;border-bottom:1px solid #ebf1ee">
            <h3 style="margin:0;font-size:1.06rem;color:#12261d"><i class="fa-solid fa-suitcase" style="color:var(--brand);margin-right:6px"></i> Log Found Item</h3>
            <button type="button" id="lf-close-modal" style="width:32px;height:32px;border-radius:999px;border:1px solid #dbe5e0;background:#f6f9f7;cursor:pointer;font-size:1rem">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" style="margin:0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="log_found">
            <div style="padding:20px 22px">
                <div class="grid grid-2" style="gap:12px">
                    <div class="field">
                        <label for="lf_item_name">Item Name</label>
                        <input type="text" id="lf_item_name" name="item_name" required maxlength="120" placeholder="e.g. Black Backpack / Mobile Phone">
                    </div>
                    <div class="field">
                        <label for="lf_travel_date">Found Date (Optional)</label>
                        <input type="date" id="lf_travel_date" name="travel_date" value="<?= e(date('Y-m-d')) ?>">
                    </div>
                </div>
                <div class="field">
                    <label for="lf_desc">Description &amp; Where Found</label>
                    <textarea id="lf_desc" name="description" required rows="3" placeholder="Bus route, seat area, color/brand details (keep one detail private to verify the owner)..."></textarea>
                </div>
                <div class="field" style="margin-bottom:0">
                    <label for="lf_photo">Item Photo <span class="hint">(optional · PNG/JPG/WEBP, max 4 MB)</span></label>
                    <input type="file" id="lf_photo" name="item_photo" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
                </div>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;padding:14px 22px 18px;border-top:1px solid #ebf1ee;background:#fafcfb">
                <button type="button" class="btn" id="lf-cancel-modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Publish to Lost &amp; Found</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('lf-modal');
    var openBtn = document.getElementById('lf-open-modal');
    var closeBtn = document.getElementById('lf-close-modal');
    var cancelBtn = document.getElementById('lf-cancel-modal');
    function closeM() { if (modal) { modal.classList.remove('is-open'); modal.setAttribute('aria-hidden', 'true'); } }
    if (openBtn && modal) openBtn.addEventListener('click', function () { modal.classList.add('is-open'); modal.setAttribute('aria-hidden', 'false'); });
    if (closeBtn) closeBtn.addEventListener('click', closeM);
    if (cancelBtn) cancelBtn.addEventListener('click', closeM);
    if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeM(); });

    var activeFilter = 'all';
    var searchInp = document.getElementById('lf-search');
    var items = document.querySelectorAll('[data-lf-item]');
    var pills = document.querySelectorAll('[data-lf-filter]');

    function applyFilter() {
        var q = searchInp ? searchInp.value.trim().toLowerCase() : '';
        items.forEach(function (el) {
            var res = el.getAttribute('data-resolved') === '1';
            var pc  = el.getAttribute('data-pending-claim') === '1';
            var hay = el.getAttribute('data-search') || '';
            var okTab = activeFilter === 'all'
                || (activeFilter === 'open' && !res)
                || (activeFilter === 'claims' && pc)
                || (activeFilter === 'resolved' && res);
            var okQ = !q || hay.indexOf(q) !== -1;
            el.style.display = (okTab && okQ) ? '' : 'none';
        });
    }
    pills.forEach(function (p) {
        p.addEventListener('click', function () {
            activeFilter = p.getAttribute('data-lf-filter') || 'all';
            pills.forEach(function (b) { b.classList.toggle('active', b === p); });
            applyFilter();
        });
    });
    if (searchInp) searchInp.addEventListener('input', applyFilter);
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
