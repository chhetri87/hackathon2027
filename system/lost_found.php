<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');
$uid  = (int) $user['id'];

// Auto-create tables & columns on existing DBs
db()->exec("CREATE TABLE IF NOT EXISTS lost_found_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_number VARCHAR(20) NOT NULL UNIQUE,
    reporter_id INT UNSIGNED NOT NULL,
    operator_id INT UNSIGNED NULL,
    operator_name_text VARCHAR(160) NULL,
    booking_id INT UNSIGNED NULL,
    report_type ENUM('lost','found') NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    item_photo VARCHAR(255) NULL,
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

db()->exec("CREATE TABLE IF NOT EXISTS lost_found_comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    comment_text TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_lfc_report (report_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$myBookings = db_all(
    "SELECT bk.id, bk.booking_reference, r.source, r.destination, s.travel_date, bu.operator_id, o.organization_name
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.passenger_id = ?
     ORDER BY s.travel_date DESC
     LIMIT 20",
    [$uid]
);
$operators = db_all("SELECT id, organization_name FROM operators WHERE verification_status = 'approved' ORDER BY organization_name");

if (is_post()) {
    csrf_verify();
    $action = input('action', 'report');

    if ($action === 'report') {
        $type         = input('report_type') === 'found' ? 'found' : 'lost';
        $itemName     = mb_substr(input('item_name'), 0, 120);
        $desc         = mb_substr(input('description'), 0, 2000);
        $travelDate   = input('travel_date');
        $bookingRef   = strtoupper(trim(input('booking_ref')));
        $operatorText = mb_substr(trim(input('operator_search')), 0, 160);
        $operatorId   = 0;

        $booking = null;
        if ($bookingRef !== '') {
            foreach ($myBookings as $mb) {
                if (strtoupper($mb['booking_reference']) === $bookingRef) {
                    $booking = $mb;
                    break;
                }
            }
        }
        if ($booking) {
            $operatorId = (int) $booking['operator_id'];
            if ($operatorText === '') {
                $operatorText = (string) $booking['organization_name'];
            }
        }
        // Match manually searched Yatayat name against registered operators
        if ($operatorId === 0 && $operatorText !== '') {
            $needle = mb_strtolower($operatorText);
            foreach ($operators as $opRow) {
                $opLower = mb_strtolower($opRow['organization_name']);
                if ($opLower === $needle || strpos($opLower, $needle) !== false || strpos($needle, $opLower) !== false) {
                    $operatorId   = (int) $opRow['id'];
                    $operatorText = (string) $opRow['organization_name'];
                    break;
                }
            }
        }

        // Optional item photo upload
        $photoPath = null;
        if (!empty($_FILES['item_photo']['name']) && $_FILES['item_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['item_photo'];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024) {
                flash('error', 'Item photo must be a valid image under 3 MB.');
                redirect('lost_found.php');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($file['tmp_name']);
            $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($map[$mime])) {
                flash('error', 'Item photo must be PNG, JPG, or WEBP.');
                redirect('lost_found.php');
            }
            $dir = __DIR__ . '/assets/uploads/lost_found';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $fname = 'lf_' . $uid . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$mime];
            if (move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
                $photoPath = 'assets/uploads/lost_found/' . $fname;
            }
        }

        $dateVal = (DateTime::createFromFormat('Y-m-d', $travelDate) !== false) ? $travelDate : null;

        if (mb_strlen($itemName) < 3) {
            flash('error', 'Please enter the item name (at least 3 characters).');
        } elseif (mb_strlen($desc) < 10) {
            flash('error', 'Please describe the item and where it was lost or found (at least 10 characters).');
        } else {
            $ref = unique_reference('LF', 'lost_found_reports', 'reference_number');
            $initStatus = ($type === 'found') ? 'found' : 'submitted';
            db_exec(
                'INSERT INTO lost_found_reports
                    (reference_number, reporter_id, operator_id, operator_name_text, booking_id, report_type, item_name, description, item_photo, travel_date, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $ref, $uid, $operatorId ?: null, $operatorText ?: null,
                    $booking['id'] ?? null, $type, $itemName, $desc, $photoPath,
                    $dateVal, $initStatus, now(), now(),
                ]
            );
            $rid = (int) db()->lastInsertId();

            if ($operatorId > 0) {
                $opUser = (int) db_val('SELECT user_id FROM operators WHERE id = ?', [$operatorId]);
                if ($opUser) {
                    notify($opUser, 'New Lost & Found post', "{$ref} (" . ucfirst($type) . "): {$itemName}", 'operator/lost_found.php');
                }
            }
            audit('lost_found_reported', 'lost_found', $rid, "{$ref} ({$type}): {$itemName}");
            flash('success', "Posted {$ref} to the Lost & Found News Feed!");
        }
    } elseif ($action === 'claim') {
        $reportId = input_int('report_id');
        $details  = mb_substr(input('claim_details'), 0, 1500);
        $rep = db_one(
            "SELECT * FROM lost_found_reports
             WHERE id = ? AND reporter_id <> ?
               AND (report_type = 'found' OR status IN ('found','ready_for_claim'))
               AND status NOT IN ('returned','closed')",
            [$reportId, $uid]
        );
        if (!$rep) {
            flash('error', 'This item is not open for claims.');
        } elseif (mb_strlen($details) < 10) {
            flash('error', 'Provide identifying details (colour, brand, contents, seat) to verify ownership.');
        } elseif (db_val('SELECT 1 FROM lost_found_claims WHERE report_id = ? AND claimant_id = ?', [$reportId, $uid])) {
            flash('warn', 'You have already submitted a claim for this item.');
        } elseif (empty($_FILES['ticket_photo']['name']) || ($_FILES['ticket_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash('error', 'Please upload a photo/screenshot of your bus ticket to claim this item.');
        } else {
            $tFile = $_FILES['ticket_photo'];
            if ($tFile['error'] !== UPLOAD_ERR_OK || $tFile['size'] > 3 * 1024 * 1024) {
                flash('error', 'Ticket image must be a valid image under 3 MB.');
                redirect('lost_found.php');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($tFile['tmp_name']);
            $map   = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($map[$mime])) {
                flash('error', 'Ticket image must be PNG, JPG, or WEBP.');
                redirect('lost_found.php');
            }
            $dir = __DIR__ . '/assets/uploads/lost_found';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $fname = 'claim_' . $reportId . '_' . $uid . '_' . time() . '.' . $map[$mime];
            if (!move_uploaded_file($tFile['tmp_name'], $dir . '/' . $fname)) {
                flash('error', 'Could not save uploaded ticket image. Please try again.');
                redirect('lost_found.php');
            }
            $ticketPhoto = 'assets/uploads/lost_found/' . $fname;

            db_exec(
                'INSERT INTO lost_found_claims (report_id, claimant_id, claim_details, ticket_photo, status, created_at) VALUES (?,?,?,?,?,?)',
                [$reportId, $uid, $details, $ticketPhoto, 'pending', now()]
            );
            if ($rep['operator_id']) {
                $opUser = (int) db_val('SELECT user_id FROM operators WHERE id = ?', [$rep['operator_id']]);
                if ($opUser) {
                    notify($opUser, 'New item claim submitted', "Claim submitted for {$rep['reference_number']} ({$rep['item_name']}).", 'operator/lost_found.php');
                }
            }
            if ((int) $rep['reporter_id'] !== $uid) {
                notify((int) $rep['reporter_id'], 'Someone claimed your found item', "A passenger submitted a claim for {$rep['reference_number']} ({$rep['item_name']}).", 'lost_found.php');
            }
            audit('lost_found_claimed', 'lost_found', $reportId, $rep['reference_number']);
            flash('success', "Ownership claim submitted for {$rep['reference_number']}!");
        }
    } elseif ($action === 'comment') {
        $reportId = input_int('report_id');
        $text     = mb_substr(trim(input('comment_text')), 0, 1000);
        $rep      = db_one('SELECT id, reporter_id, reference_number, item_name FROM lost_found_reports WHERE id = ?', [$reportId]);
        if (!$rep) {
            flash('error', 'Post not found.');
        } elseif (mb_strlen($text) < 2) {
            flash('error', 'Please enter a comment.');
        } else {
            db_exec(
                'INSERT INTO lost_found_comments (report_id, user_id, comment_text, created_at) VALUES (?,?,?,?)',
                [$reportId, $uid, $text, now()]
            );
            if ((int) $rep['reporter_id'] !== $uid) {
                notify(
                    (int) $rep['reporter_id'],
                    'New comment on Lost & Found post',
                    "{$user['full_name']} ({$user['phone']}) commented on {$rep['item_name']} ({$rep['reference_number']}): " . mb_substr($text, 0, 100),
                    'lost_found.php'
                );
            }
            flash('success', 'Comment posted!');
        }
    } elseif ($action === 'owner_claim_decision') {
        $claimId  = input_int('claim_id');
        $decision = input('decision') === 'approved' ? 'approved' : 'rejected';
        $cl = db_one(
            'SELECT c.*, r.reference_number, r.item_name, r.reporter_id
             FROM lost_found_claims c
             JOIN lost_found_reports r ON r.id = c.report_id
             WHERE c.id = ? AND r.reporter_id = ?',
            [$claimId, $uid]
        );
        if (!$cl) {
            flash('error', 'Claim not found or you are not the poster of this item.');
        } elseif ($cl['status'] !== 'pending') {
            flash('warn', 'This claim has already been reviewed.');
        } else {
            db_exec('UPDATE lost_found_claims SET status = ?, reviewed_by = ? WHERE id = ?', [$decision, $uid, $claimId]);
            if ($decision === 'approved') {
                db_exec("UPDATE lost_found_claims SET status = 'rejected', reviewed_by = ? WHERE report_id = ? AND id <> ? AND status = 'pending'", [$uid, $cl['report_id'], $claimId]);
                db_exec("UPDATE lost_found_reports SET status = 'returned', updated_at = ? WHERE id = ?", [now(), $cl['report_id']]);
                notify(
                    (int) $cl['claimant_id'],
                    'Item claim approved!',
                    "Your claim for {$cl['item_name']} ({$cl['reference_number']}) was approved by {$user['full_name']} ({$user['phone']}). Please contact them to collect your item.",
                    'lost_found.php'
                );
                audit('lost_found_claim_approved', 'lost_found', (int) $cl['report_id'], "Approved by finder {$user['full_name']}");
                flash('success', "Claim approved! {$cl['item_name']} has been removed from the feed.");
            } else {
                notify(
                    (int) $cl['claimant_id'],
                    'Item claim declined',
                    "Your claim for {$cl['item_name']} ({$cl['reference_number']}) was declined by the poster.",
                    'lost_found.php'
                );
                flash('info', 'Claim declined.');
            }
        }
    }
    redirect('lost_found.php');
}

$tab = input('tab', 'all');
if (!in_array($tab, ['all', 'found', 'lost', 'mine'], true)) {
    $tab = 'all';
}
$q = trim(input('q', ''));

$where  = ["r.status NOT IN ('returned','closed')"];
$params = [$uid];
if ($tab === 'found') {
    $where[] = "(r.report_type = 'found' OR r.status IN ('found','ready_for_claim'))";
} elseif ($tab === 'lost') {
    $where[] = "(r.report_type = 'lost' AND r.status NOT IN ('found','ready_for_claim'))";
} elseif ($tab === 'mine') {
    $where[] = 'r.reporter_id = ?';
    $params[] = $uid;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(r.item_name LIKE ? OR r.description LIKE ? OR r.reference_number LIKE ? OR COALESCE(o.organization_name, r.operator_name_text, "") LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}

$feed = db_all(
    "SELECT r.*, u.full_name AS reporter_name, u.phone AS reporter_phone, u.email AS reporter_email, u.avatar AS reporter_avatar,
            COALESCE(o.organization_name, r.operator_name_text) AS yatayat_name,
            (SELECT status FROM lost_found_claims c WHERE c.report_id = r.id AND c.claimant_id = ? LIMIT 1) AS my_claim_status,
            (SELECT COUNT(*) FROM lost_found_claims c2 WHERE c2.report_id = r.id) AS claim_count
     FROM lost_found_reports r
     JOIN users u ON u.id = r.reporter_id
     LEFT JOIN operators o ON o.id = r.operator_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY r.created_at DESC
     LIMIT 60",
    $params
);

$commentsByReport = [];
if ($feed) {
    $ids = array_map('intval', array_column($feed, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $allComments = db_all(
        "SELECT c.*, u.full_name, u.phone, u.avatar
         FROM lost_found_comments c
         JOIN users u ON u.id = c.user_id
         WHERE c.report_id IN ($in)
         ORDER BY c.created_at ASC",
        $ids
    );
    foreach ($allComments as $cm) {
        $commentsByReport[(int) $cm['report_id']][] = $cm;
    }
}

$claimsByReport = [];
$myPostIds = [];
foreach ($feed as $fp) {
    if ((int) $fp['reporter_id'] === $uid) {
        $myPostIds[] = (int) $fp['id'];
    }
}
if ($myPostIds) {
    $inC = implode(',', array_fill(0, count($myPostIds), '?'));
    foreach (db_all(
        "SELECT c.*, u.full_name, u.phone, u.email
         FROM lost_found_claims c
         JOIN users u ON u.id = c.claimant_id
         WHERE c.report_id IN ($inC)
         ORDER BY c.created_at DESC",
        $myPostIds
    ) as $clRow) {
        $claimsByReport[(int) $clRow['report_id']][] = $clRow;
    }
}

$pageTitle = 'Lost & Found Feed';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head row between" style="align-items:flex-end;flex-wrap:wrap;gap:12px">
    <div>
        <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Lost &amp; Found</span></div>
        <h1>Lost &amp; Found Feed</h1>
        <p>Browse lost &amp; found items posted by passengers across Nepal, comment to help, or post an item.</p>
    </div>
    <button type="button" id="openLfModal" class="btn btn-solid-pill" style="padding:11px 22px">
        <i class="fa-solid fa-plus"></i> Post Lost / Found Item
    </button>
</div>

<!-- Popup Modal Composer (opens only when passenger clicks "+ Post Lost / Found Item") -->
<div id="lfModalBackdrop" style="display:none;position:fixed;inset:0;z-index:1200;background:rgba(15,23,42,.55);backdrop-filter:blur(5px);padding:20px;overflow-y:auto;align-items:center;justify-content:center">
    <section style="width:100%;max-width:960px;margin:auto;background:#fff;border-radius:20px;overflow:hidden;box-shadow:0 28px 70px rgba(15,23,42,.28);border:1px solid #e2e8f0">
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="report">

            <!-- Clean Modal Header -->
            <div class="row between" style="padding:18px 26px;background:#f7fbf8;border-bottom:1px solid #e2ede6;gap:14px;flex-wrap:wrap">
                <div class="row" style="gap:12px">
                    <span style="width:40px;height:40px;border-radius:12px;background:#e6f4ec;color:var(--brand-dark);display:inline-flex;align-items:center;justify-content:center;font-size:1.05rem"><i class="fa-solid fa-suitcase-rolling"></i></span>
                    <div>
                        <h2 style="margin:0;font-size:1.12rem;line-height:1.2">Post Lost or Found Item</h2>
                        <div class="hint" style="margin-top:2px">Share item details and a photo so fellow passengers and the Yatayat can help.</div>
                    </div>
                </div>
                <div class="row" style="gap:12px;align-items:center">
                    <div class="radio-cards" style="margin:0;min-width:236px">
                        <label style="padding:8px 12px"><input type="radio" name="report_type" value="found" checked> Found Item</label>
                        <label style="padding:8px 12px"><input type="radio" name="report_type" value="lost"> Lost Item</label>
                    </div>
                    <button type="button" id="closeLfModal" aria-label="Close" style="width:34px;height:34px;border-radius:50%;border:1px solid #d7e3dc;background:#fff;color:#475569;font-size:1.15rem;cursor:pointer;display:inline-flex;align-items:center;justify-content:center">&times;</button>
                </div>
            </div>

            <!-- Horizontal 2-Pane Modal Body -->
            <div style="padding:22px 26px;display:grid;grid-template-columns:1.55fr 1fr;gap:24px;align-items:stretch" class="lf-modal-grid">
                <!-- Left Pane: Clean 2x2 Inputs + Wide Description -->
                <div style="display:flex;flex-direction:column;gap:14px">
                    <div class="grid grid-2" style="gap:14px">
                        <div class="field" style="margin:0">
                            <label for="item_name">Item name</label>
                            <input type="text" id="item_name" name="item_name" required maxlength="120" placeholder="e.g. Black backpack, Phone, Wallet">
                        </div>
                        <div class="field" style="margin:0;position:relative">
                            <label for="operator_search">Yatayat / Bus Operator <span class="hint">(type to search)</span></label>
                            <input type="text" id="operator_search" name="operator_search" autocomplete="off" maxlength="160" placeholder="Start typing Yatayat name...">
                            <div id="opSuggestBox" style="display:none;position:absolute;top:100%;left:0;right:0;z-index:30;margin-top:4px;background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:0 10px 24px rgba(15,23,42,.12);max-height:200px;overflow-y:auto"></div>
                        </div>
                    </div>

                    <div class="grid grid-2" style="gap:14px">
                        <div class="field" style="margin:0">
                            <label for="booking_ref">Booking reference <span class="hint">(optional)</span></label>
                            <input type="text" id="booking_ref" name="booking_ref" autocomplete="off" maxlength="20" placeholder="e.g. GG-Q6TBFN">
                        </div>
                        <div class="field" style="margin:0">
                            <label for="travel_date">Date found / lost <span class="hint">(optional)</span></label>
                            <input type="date" id="travel_date" name="travel_date" value="<?= e(date('Y-m-d')) ?>">
                        </div>
                    </div>

                    <div class="field" style="margin:0;flex:1;display:flex;flex-direction:column">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" required minlength="10" maxlength="2000" style="min-height:92px;flex:1;resize:none" placeholder="Describe where on the bus (seat/rack), route, colour, and any helpful identifying details..."></textarea>
                    </div>
                </div>

                <!-- Right Pane: Dedicated Photo Upload Dropzone -->
                <div style="display:flex;flex-direction:column">
                    <label for="item_photo" style="font-size:.86rem;font-weight:600;margin-bottom:6px;display:block">Item photo <span class="hint">(optional)</span></label>
                    <label for="item_photo" id="photoDropBox" style="flex:1;min-height:220px;border:2px dashed #b8d8c6;border-radius:14px;background:#f7fbf8;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:18px;cursor:pointer;position:relative;overflow:hidden;transition:border-color .15s,background .15s">
                        <div id="photoDropPlaceholder">
                            <span style="width:48px;height:48px;border-radius:50%;background:#e6f4ec;color:var(--brand-dark);display:inline-flex;align-items:center;justify-content:center;font-size:1.2rem;margin-bottom:10px"><i class="fa-solid fa-cloud-arrow-up"></i></span>
                            <div style="font-weight:700;color:#0f172a;font-size:.92rem" data-file-name="item_photo">Click to upload item photo</div>
                            <div class="hint" style="margin-top:4px">PNG, JPG or WEBP · Max 3 MB</div>
                        </div>
                        <img id="photoPreviewImg" src="" alt="Preview" style="display:none;position:absolute;inset:0;width:100%;height:100%;object-fit:cover">
                    </label>
                    <input type="file" id="item_photo" name="item_photo" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file>
                </div>
            </div>

            <!-- Clean Modal Footer -->
            <div class="row between" style="padding:14px 26px;background:#fafcfb;border-top:1px solid #e8efea;gap:10px">
                <span class="hint" style="margin:0"><i class="fa-solid fa-circle-info" style="color:var(--brand)"></i> Your contact details will appear on the post so others can reach you.</span>
                <div class="row" style="gap:10px">
                    <button type="button" id="cancelLfModal" class="btn">Cancel</button>
                    <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px"><i class="fa-regular fa-paper-plane"></i> Post to Feed</button>
                </div>
            </div>
        </form>
    </section>
</div>
<style>
@media (max-width: 780px) {
    .lf-modal-grid { grid-template-columns: 1fr !important; }
}
</style>

<!-- Instagram-Style Centered Feed Container -->
<div style="max-width:600px;margin:0 auto">
    <!-- Compact Filter & Search Bar -->
    <section class="card" style="padding:12px 14px;margin-bottom:18px;border-radius:14px">
        <form method="get" class="row between" style="gap:8px;flex-wrap:wrap">
            <div class="row" style="gap:5px;flex-wrap:wrap">
                <?php foreach (['all' => 'All', 'found' => 'Found', 'lost' => 'Lost', 'mine' => 'My Posts'] as $k => $lbl): ?>
                    <a class="btn btn-sm <?= $tab === $k ? 'btn-primary' : '' ?>" href="<?= e(url('lost_found.php?tab=' . $k . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>" style="text-decoration:none;border-radius:999px"><?= e($lbl) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="row" style="gap:6px;flex:1;min-width:170px">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="search" id="feedSearch" name="q" value="<?= e($q) ?>" placeholder="Search item or Yatayat..." style="padding:7px 12px;font-size:.85rem;border-radius:999px">
                <button class="btn btn-sm btn-primary" type="submit" title="Search" style="border-radius:999px"><i class="fa-solid fa-magnifying-glass"></i></button>
            </div>
        </form>
    </section>

    <?php if (!$feed): ?>
        <section class="card" style="text-align:center;padding:38px 20px;border-radius:16px">
            <i class="fa-regular fa-images" style="font-size:2.2rem;color:var(--brand);margin-bottom:10px;display:block"></i>
            <strong style="display:block;margin-bottom:4px">No posts in the feed yet</strong>
            <p class="muted" style="margin:0 0 14px;font-size:.9rem">Lost or found something on a bus? Post it with a photo so fellow passengers can help.</p>
            <button type="button" class="btn btn-solid-pill" onclick="document.getElementById('openLfModal').click()"><i class="fa-solid fa-plus"></i> Create First Post</button>
        </section>
    <?php else: ?>
        <div id="lfFeedList">
            <?php foreach ($feed as $post):
                $isMine       = ((int) $post['reporter_id'] === $uid);
                $isFound      = ($post['report_type'] === 'found');
                $canClaim     = !$isMine && ($isFound || in_array($post['status'], ['found', 'ready_for_claim'], true)) && !in_array($post['status'], ['returned', 'closed'], true);
                $initials     = mb_strtoupper(mb_substr((string) $post['reporter_name'], 0, 2));
                $postComments = $commentsByReport[(int) $post['id']] ?? [];
            ?>
            <article class="lf-post" data-search="<?= e(mb_strtolower($post['item_name'] . ' ' . $post['description'] . ' ' . ($post['yatayat_name'] ?? '') . ' ' . $post['reference_number'])) ?>" style="background:#fff;border:1px solid #e5e7eb;border-radius:16px;overflow:hidden;box-shadow:0 4px 18px rgba(15,23,42,.05);margin-bottom:22px">
                <!-- Instagram Post Header -->
                <div class="row between" style="padding:12px 16px;gap:10px">
                    <div class="row" style="gap:10px">
                        <?php if (!empty($post['reporter_avatar'])): ?>
                            <img src="<?= e(url($post['reporter_avatar'])) ?>" alt="<?= e($post['reporter_name']) ?>" style="width:40px;height:40px;border-radius:50%;object-fit:cover;border:2px solid var(--brand);padding:1px;background:#fff">
                        <?php else: ?>
                            <span style="width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,#2e7d5b,#15803d);color:#fff;font-weight:700;font-size:.85rem;display:inline-flex;align-items:center;justify-content:center;border:2px solid #bbf7d0"><?= e($initials) ?></span>
                        <?php endif; ?>
                        <div>
                            <div style="font-size:.93rem;font-weight:700;color:#0f172a;line-height:1.2">
                                <?= e($post['reporter_name']) ?><?= $isMine ? ' <span class="hint" style="font-weight:500">(You)</span>' : '' ?>
                            </div>
                            <div style="font-size:.77rem;color:#64748b;margin-top:2px">
                                <?= !empty($post['yatayat_name']) ? '<i class="fa-solid fa-bus" style="color:var(--brand)"></i> ' . e($post['yatayat_name']) : 'Bus Passenger' ?>
                                <?= !empty($post['travel_date']) ? ' · ' . e(fmt_date($post['travel_date'])) : '' ?>
                            </div>
                        </div>
                    </div>
                    <div class="row" style="gap:6px">
                        <span class="badge" style="background:<?= $isFound ? '#dcfce7;color:#166534' : '#fee2e2;color:#991b1b' ?>">
                            <?= $isFound ? 'Found' : 'Lost' ?>
                        </span>
                        <?= status_badge($post['status']) ?>
                    </div>
                </div>

                <!-- Instagram Full-Bleed Photo -->
                <?php if (!empty($post['item_photo'])): ?>
                    <a href="<?= e(url($post['item_photo'])) ?>" target="_blank" rel="noopener" style="display:block;background:#f8fafc;border-top:1px solid #f1f5f9;border-bottom:1px solid #f1f5f9">
                        <img src="<?= e(url($post['item_photo'])) ?>" alt="<?= e($post['item_name']) ?>" style="width:100%;max-height:460px;object-fit:cover;display:block">
                    </a>
                <?php endif; ?>

                <!-- Instagram Action Bar -->
                <div class="row between" style="padding:10px 16px 6px;gap:10px;flex-wrap:wrap">
                    <div class="row" style="gap:14px;align-items:center">
                        <button type="button" onclick="var inp=document.getElementById('cmInput<?= (int) $post['id'] ?>');if(inp)inp.focus();" style="background:none;border:0;padding:0;cursor:pointer;color:#0f172a;font-size:.92rem;display:inline-flex;align-items:center;gap:5px;font-weight:600">
                            <i class="fa-regular fa-comment" style="font-size:1.15rem"></i> <?= count($postComments) ?>
                        </button>
                        <a href="tel:<?= e($post['reporter_phone']) ?>" style="text-decoration:none;color:#0f172a;font-size:.86rem;display:inline-flex;align-items:center;gap:5px;font-weight:600" title="Call poster">
                            <i class="fa-solid fa-phone" style="color:var(--brand)"></i> <?= e($post['reporter_phone']) ?>
                        </a>
                        <a href="mailto:<?= e($post['reporter_email']) ?>" style="text-decoration:none;color:#475569;font-size:.84rem;display:inline-flex;align-items:center;gap:5px" title="Email poster">
                            <i class="fa-regular fa-envelope" style="color:var(--brand)"></i> Email
                        </a>
                    </div>
                    <small class="muted" style="font-size:.76rem"><?= e(time_ago($post['created_at'])) ?> · <span class="ref" style="font-size:.74rem"><?= e($post['reference_number']) ?></span></small>
                </div>

                <!-- Instagram Caption & Contact Details -->
                <?php $postClaims = $claimsByReport[(int) $post['id']] ?? []; ?>
                <div style="padding:4px 16px 12px;font-size:.91rem;line-height:1.5;color:#1e293b">
                    <strong style="color:#0f172a"><?= e($post['reporter_name']) ?></strong>
                    <strong style="color:var(--brand-dark);margin-left:4px"><?= e($post['item_name']) ?></strong> —
                    <span style="white-space:pre-line"><?= e($post['description']) ?></span>
                    <div class="row between" style="margin-top:8px;gap:10px;align-items:center;flex-wrap:wrap">
                        <span style="font-size:.78rem;color:#64748b">
                            Contact: <?= e($post['reporter_phone']) ?> · <?= e($post['reporter_email']) ?>
                        </span>
                        <?php if ($isMine && $postClaims): ?>
                            <button type="button" class="btn btn-sm btn-primary" style="border-radius:999px" onclick="var m=document.getElementById('claimModal<?= (int) $post['id'] ?>');if(m){m.style.display='flex';document.body.style.overflow='hidden';}">
                                <i class="fa-solid fa-file-shield"></i> Claim Details (<?= count($postClaims) ?>)
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Finder's Received Claims Popup Modal -->
                <?php if ($isMine && $postClaims): ?>

                    <div id="claimModal<?= (int) $post['id'] ?>" class="lf-claim-modal" style="display:none;position:fixed;inset:0;z-index:1250;background:rgba(15,23,42,.55);backdrop-filter:blur(5px);padding:20px;overflow-y:auto;align-items:center;justify-content:center" onclick="if(event.target===this){this.style.display='none';document.body.style.overflow='';}">
                        <section style="width:100%;max-width:620px;margin:auto;background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 24px 60px rgba(15,23,42,.28);border:1px solid #e2e8f0">
                            <div class="row between" style="padding:16px 22px;background:#f0fdf4;border-bottom:1px solid #bbf7d0;gap:10px">
                                <div>
                                    <h3 style="margin:0;color:#166534;font-size:1.02rem"><i class="fa-solid fa-file-shield"></i> Claim Details — <?= e($post['item_name']) ?></h3>
                                    <div class="hint" style="margin-top:2px"><?= count($postClaims) ?> ownership claim<?= count($postClaims) > 1 ? 's' : '' ?> received for <?= e($post['reference_number']) ?></div>
                                </div>
                                <button type="button" aria-label="Close" onclick="var m=document.getElementById('claimModal<?= (int) $post['id'] ?>');if(m){m.style.display='none';document.body.style.overflow='';}" style="width:32px;height:32px;border-radius:50%;border:1px solid #bbf7d0;background:#fff;color:#475569;font-size:1.1rem;cursor:pointer;display:inline-flex;align-items:center;justify-content:center">&times;</button>
                            </div>
                            <div style="padding:18px 22px;display:flex;flex-direction:column;gap:12px">
                                <?php foreach ($postClaims as $cl): ?>
                                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;font-size:.88rem">
                                        <div class="row between" style="gap:8px;margin-bottom:6px;flex-wrap:wrap">
                                            <div>
                                                <strong style="font-size:.95rem"><?= e($cl['full_name']) ?></strong><br>
                                                <a href="tel:<?= e($cl['phone']) ?>" style="color:var(--brand);text-decoration:none;font-weight:600"><i class="fa-solid fa-phone"></i> <?= e($cl['phone']) ?></a>
                                                <span class="muted"> · <?= e($cl['email']) ?></span>
                                            </div>
                                            <?= status_badge($cl['status']) ?>
                                        </div>
                                        <div style="margin:8px 0;padding:8px 10px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;color:#334155;white-space:pre-line"><?= e($cl['claim_details']) ?></div>
                                        <?php if (!empty($cl['ticket_photo'])): ?>
                                            <div style="margin:10px 0">
                                                <div class="hint" style="margin-bottom:5px"><i class="fa-solid fa-ticket"></i> Claimant's Bus Ticket Proof (click to open full size):</div>
                                                <a href="<?= e(url($cl['ticket_photo'])) ?>" target="_blank" rel="noopener">
                                                    <img src="<?= e(url($cl['ticket_photo'])) ?>" alt="Ticket Proof" style="width:100%;max-height:220px;object-fit:cover;border-radius:10px;border:1px solid var(--line);display:block">
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($cl['status'] === 'pending'): ?>
                                            <div class="row" style="gap:10px;margin-top:12px;flex-wrap:wrap">
                                                <form method="post" style="margin:0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="owner_claim_decision">
                                                    <input type="hidden" name="claim_id" value="<?= (int) $cl['id'] ?>">
                                                    <input type="hidden" name="decision" value="approved">
                                                    <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-check"></i> Approve &amp; Remove from Feed</button>
                                                </form>
                                                <form method="post" style="margin:0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="owner_claim_decision">
                                                    <input type="hidden" name="claim_id" value="<?= (int) $cl['id'] ?>">
                                                    <input type="hidden" name="decision" value="rejected">
                                                    <button class="btn btn-sm" type="submit" style="color:#b91c1c;border-color:#fecaca">Decline</button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    </div>
                <?php endif; ?>

                <!-- Claim Button (for Found items by others) -->
                <?php if ($post['my_claim_status']): ?>
                    <div style="padding:0 16px 10px;font-size:.84rem">Your ownership claim: <?= status_badge($post['my_claim_status']) ?></div>
                <?php elseif ($canClaim): ?>
                    <div style="padding:0 16px 10px">
                        <details>
                            <summary class="btn btn-sm btn-primary" style="display:inline-flex;align-items:center;gap:6px;border-radius:999px"><i class="fa-solid fa-hand-point-up"></i> Claim This Item</summary>
                            <form method="post" enctype="multipart/form-data" style="margin-top:10px;background:#f8fafc;padding:12px;border-radius:10px;border:1px solid var(--line)">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="claim">
                                <input type="hidden" name="report_id" value="<?= (int) $post['id'] ?>">
                                <div class="field" style="margin-bottom:8px">
                                    <label>Proof of ownership</label>
                                    <textarea name="claim_details" required minlength="10" maxlength="1500" style="min-height:66px" placeholder="Describe unique marks, colour, brand, contents inside, or your seat number"></textarea>
                                </div>
                                <div class="field" style="margin-bottom:10px">
                                    <label for="ticketPhoto<?= (int) $post['id'] ?>">Upload bus ticket image <span class="hint">(required · PNG/JPG/WEBP, max 3 MB)</span></label>
                                    <label class="file-picker-box" for="ticketPhoto<?= (int) $post['id'] ?>"><i class="fa-solid fa-ticket"></i> <span data-file-name="ticketPhoto<?= (int) $post['id'] ?>">Choose ticket photo / screenshot</span></label>
                                    <input type="file" id="ticketPhoto<?= (int) $post['id'] ?>" name="ticket_photo" required accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file>
                                </div>
                                <button class="btn btn-sm btn-primary" type="submit">Submit Ownership Claim</button>
                            </form>
                        </details>
                    </div>
                <?php endif; ?>

                <!-- Instagram Comments Thread -->
                <?php if ($postComments): ?>
                    <div style="padding:0 16px 10px;display:flex;flex-direction:column;gap:6px">
                        <?php foreach ($postComments as $cm): ?>
                            <div style="font-size:.86rem;line-height:1.4;color:#1e293b">
                                <strong style="color:#0f172a"><?= e($cm['full_name']) ?></strong>
                                <a href="tel:<?= e($cm['phone']) ?>" style="font-size:.76rem;color:var(--brand);text-decoration:none;margin:0 4px">(<?= e($cm['phone']) ?>)</a>
                                <span><?= e($cm['comment_text']) ?></span>
                                <small class="muted" style="margin-left:6px;font-size:.74rem"><?= e(time_ago($cm['created_at'])) ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Instagram Bottom Inline Comment Input -->
                <form method="post" style="display:flex;align-items:center;gap:8px;padding:10px 16px;border-top:1px solid #f1f5f9;background:#fcfdfd">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="comment">
                    <input type="hidden" name="report_id" value="<?= (int) $post['id'] ?>">
                    <input type="text" id="cmInput<?= (int) $post['id'] ?>" name="comment_text" required minlength="2" maxlength="1000" placeholder="Add a comment (e.g. I found your bag, call me)..." style="border:0;background:transparent;padding:4px 2px;font-size:.88rem;flex:1;outline:none;box-shadow:none">
                    <button type="submit" style="background:none;border:0;color:var(--brand);font-weight:700;font-size:.88rem;cursor:pointer;padding:4px 6px">Post</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    // Modal open / close
    var modal = document.getElementById('lfModalBackdrop');
    var openBtn = document.getElementById('openLfModal');
    var closeBtn = document.getElementById('closeLfModal');
    var cancelBtn = document.getElementById('cancelLfModal');
    function openModal() { if (modal) { modal.style.display = 'flex'; document.body.style.overflow = 'hidden'; } }
    function closeModal() { if (modal) { modal.style.display = 'none'; document.body.style.overflow = ''; } }
    if (openBtn) openBtn.addEventListener('click', openModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });
    // Live manual Yatayat search (no <select> dropdown)
    var operators = <?= json_encode(array_values(array_column($operators, 'organization_name')), JSON_UNESCAPED_UNICODE) ?>;
    var opInput = document.getElementById('operator_search');
    var opBox   = document.getElementById('opSuggestBox');

    function renderOpMatches(q) {
        if (!opBox) return;
        var term = (q || '').trim().toLowerCase();
        if (term === '') {
            opBox.style.display = 'none';
            opBox.innerHTML = '';
            return;
        }
        var matches = operators.filter(function (n) { return n.toLowerCase().indexOf(term) === 0; }).slice(0, 8);
        if (!matches.length) {
            opBox.style.display = 'none';
            opBox.innerHTML = '';
            return;
        }
        opBox.innerHTML = '';
        matches.forEach(function (name) {
            var b = document.createElement('button');
            b.type = 'button';
            b.style.cssText = 'display:flex;align-items:center;gap:8px;width:100%;text-align:left;padding:9px 12px;border:0;border-bottom:1px solid #f1f5f9;background:#fff;color:#0f172a;font-size:.88rem;cursor:pointer';
            b.innerHTML = '<i class="fa-solid fa-bus" style="color:#2e7d5b;font-size:.82rem"></i> <span>' + name.replace(/</g, '&lt;') + '</span>';
            b.addEventListener('mouseenter', function () { b.style.background = '#f0fdf4'; });
            b.addEventListener('mouseleave', function () { b.style.background = '#fff'; });
            b.addEventListener('mousedown', function (e) {
                e.preventDefault();
                opInput.value = name;
                opBox.style.display = 'none';
            });
            opBox.appendChild(b);
        });
        opBox.style.display = 'block';
    }

    if (opInput) {
        opInput.addEventListener('input', function () { renderOpMatches(opInput.value); });
        opInput.addEventListener('blur', function () {
            setTimeout(function () { if (opBox) opBox.style.display = 'none'; }, 120);
        });
    }

    // Photo preview inside right dropzone
    var photoInput = document.getElementById('item_photo');
    var prevPh     = document.getElementById('photoDropPlaceholder');
    var prevImg    = document.getElementById('photoPreviewImg');
    if (photoInput && prevImg) {
        photoInput.addEventListener('change', function () {
            var f = photoInput.files && photoInput.files[0];
            if (!f) {
                prevImg.style.display = 'none';
                if (prevPh) prevPh.style.display = 'block';
                return;
            }
            var r = new FileReader();
            r.onload = function (ev) {
                prevImg.src = ev.target.result;
                prevImg.style.display = 'block';
                if (prevPh) prevPh.style.display = 'none';
            };
            r.readAsDataURL(f);
        });
    }

    // Instant client-side feed search filter
    var feedSearch = document.getElementById('feedSearch');
    if (feedSearch) {
        feedSearch.addEventListener('input', function () {
            var term = feedSearch.value.trim().toLowerCase();
            document.querySelectorAll('.lf-post').forEach(function (card) {
                var hay = card.getAttribute('data-search') || '';
                card.style.display = (term === '' || hay.indexOf(term) !== -1) ? '' : 'none';
            });
        });
    }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
