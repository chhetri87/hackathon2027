<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    csrf_verify();
    $cid     = input_int('complaint_id');
    $status  = input('status');
    $message = mb_substr(input('message'), 0, 2000);
    $opId    = input_int('operator_id');

    $c = db_one('SELECT * FROM complaints WHERE id = ?', [$cid]);
    if (!$c) {
        flash('error', 'Complaint not found.');
    } elseif (!in_array($status, ['submitted', 'under_review', 'resolved', 'closed'], true)) {
        flash('error', 'Invalid status.');
    } elseif (mb_strlen($message) < 5) {
        flash('error', 'Please enter a response or moderation note (at least 5 characters).');
    } else {
        $newOpId = $opId > 0 ? $opId : ($c['operator_id'] ? (int) $c['operator_id'] : null);
        db_exec('UPDATE complaints SET status = ?, operator_id = ?, updated_at = ? WHERE id = ?',
            [$status, $newOpId, now(), $cid]);
        db_exec('INSERT INTO complaint_updates (complaint_id, actor_id, message, status, created_at) VALUES (?,?,?,?,?)',
            [$cid, $admin['id'], $message, $status, now()]);
        notify((int) $c['passenger_id'], 'Update on complaint ' . $c['reference_number'],
            'GaunGadi SuperAdmin updated your complaint to ' . (STATUS_LABELS[$status][0] ?? $status) . '.',
            'complaints.php');
        audit('admin_complaint_updated', 'complaint', $cid, "{$c['reference_number']} → {$status}");
        flash('success', "Updated {$c['reference_number']}.");
    }
    redirect('admin/complaints.php');
}

$operators = db_all("SELECT id, organization_name FROM operators WHERE verification_status = 'approved' ORDER BY organization_name");
$complaints = db_all(
    "SELECT c.*, u.full_name AS passenger_name, u.phone AS passenger_phone, o.organization_name
     FROM complaints c
     JOIN users u ON u.id = c.passenger_id
     LEFT JOIN operators o ON o.id = c.operator_id
     ORDER BY FIELD(c.status, 'submitted', 'under_review', 'resolved', 'closed'), c.created_at DESC
     LIMIT 100"
);
$updates = [];
if ($complaints) {
    $ids = array_map('intval', array_column($complaints, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT cu.*, u.role FROM complaint_updates cu JOIN users u ON u.id = cu.actor_id WHERE cu.complaint_id IN ($in) ORDER BY cu.created_at", $ids) as $u) {
        $updates[(int) $u['complaint_id']][] = $u;
    }
}

$pageTitle = 'Complaint oversight';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="card">
    <h2>All complaints &amp; authority reports</h2>
    <?php if (!$complaints): ?>
        <div class="empty"><div class="icon">✅</div><p>No complaints on the platform.</p></div>
    <?php endif; ?>
    <?php foreach ($complaints as $c): ?>
        <article class="summary-box" style="margin-bottom:14px">
            <div class="row between">
                <div>
                    <span class="ref"><?= e($c['reference_number']) ?></span> ·
                    <strong><?= e($c['category']) ?></strong> ·
                    <span class="tag"><?= $c['recipient_type'] === 'traffic_police' ? 'Traffic Police report (recorded only)' : 'Operator complaint' ?></span>
                </div>
                <?= status_badge($c['status']) ?>
            </div>
            <div class="muted" style="font-size:.88rem">
                Passenger: <?= e($c['passenger_name']) ?> (<?= e($c['passenger_phone']) ?>)
                <?php if ($c['organization_name']): ?> · Operator: <?= e($c['organization_name']) ?><?php endif; ?>
                · <?= e(fmt_datetime($c['created_at'])) ?>
            </div>
            <p style="white-space:pre-line"><?= e($c['description']) ?></p>

            <?php foreach ($updates[(int) $c['id']] ?? [] as $u): ?>
                <div style="border-left:3px solid var(--brand);padding-left:10px;margin:8px 0">
                    <small><strong><?= $u['role'] === 'admin' ? 'SuperAdmin' : 'Operator' ?></strong> · <?= e(fmt_datetime($u['created_at'])) ?> · <?= e(STATUS_LABELS[$u['status']][0] ?? $u['status']) ?></small>
                    <div style="white-space:pre-line"><?= e($u['message']) ?></div>
                </div>
            <?php endforeach; ?>

            <form method="post" style="margin-top:12px">
                <?= csrf_field() ?>
                <input type="hidden" name="complaint_id" value="<?= (int) $c['id'] ?>">
                <div class="grid grid-3">
                    <div class="field">
                        <label>Admin note / response</label>
                        <input type="text" name="message" required minlength="5" maxlength="2000" placeholder="Resolution or referral note">
                    </div>
                    <div class="field">
                        <label>Assign operator <span class="hint">(optional)</span></label>
                        <select name="operator_id">
                            <option value="0">— Keep current —</option>
                            <?php foreach ($operators as $o): ?>
                                <option value="<?= (int) $o['id'] ?>" <?= (int) $c['operator_id'] === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['organization_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Status</label>
                        <div class="row" style="flex-wrap:nowrap">
                            <select name="status">
                                <option value="submitted" <?= $c['status'] === 'submitted' ? 'selected' : '' ?>>Submitted</option>
                                <option value="under_review" <?= $c['status'] === 'under_review' ? 'selected' : '' ?>>Under review</option>
                                <option value="resolved" <?= $c['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                <option value="closed" <?= $c['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                            </select>
                            <button class="btn btn-primary" type="submit">Update</button>
                        </div>
                    </div>
                </div>
            </form>
        </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
