<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];
$user = current_user();

if (is_post()) {
    csrf_verify();
    $cid     = input_int('complaint_id');
    $status  = input('status');
    $message = mb_substr(input('message'), 0, 2000);

    $c = db_one("SELECT * FROM complaints WHERE id = ? AND operator_id = ? AND recipient_type = 'operator'", [$cid, $opId]);
    if (!$c) {
        flash('error', 'Complaint not found.');
    } elseif (!in_array($status, ['under_review', 'resolved', 'closed'], true)) {
        flash('error', 'Invalid status.');
    } elseif (mb_strlen($message) < 5) {
        flash('error', 'Please enter a response note (at least 5 characters).');
    } else {
        db_exec('UPDATE complaints SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $cid]);
        db_exec('INSERT INTO complaint_updates (complaint_id, actor_id, message, status, created_at) VALUES (?,?,?,?,?)',
            [$cid, $user['id'], $message, $status, now()]);
        notify((int) $c['passenger_id'], 'Update on complaint ' . $c['reference_number'],
            "{$op['organization_name']} updated your complaint to " . (STATUS_LABELS[$status][0] ?? $status) . '.',
            'complaints.php');
        audit('complaint_updated', 'complaint', $cid, "Operator set status to {$status}");
        flash('success', "Updated complaint {$c['reference_number']}.");
    }
    redirect('operator/complaints.php');
}

$complaints = db_all(
    "SELECT c.*, u.full_name AS passenger_name, u.phone AS passenger_phone
     FROM complaints c JOIN users u ON u.id = c.passenger_id
     WHERE c.operator_id = ? AND c.recipient_type = 'operator'
     ORDER BY FIELD(c.status, 'submitted', 'under_review', 'resolved', 'closed'), c.created_at DESC",
    [$opId]
);
$updates = [];
if ($complaints) {
    $ids = array_map('intval', array_column($complaints, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT cu.*, u.role FROM complaint_updates cu JOIN users u ON u.id = cu.actor_id WHERE cu.complaint_id IN ($in) ORDER BY cu.created_at", $ids) as $u) {
        $updates[(int) $u['complaint_id']][] = $u;
    }
}

$pageTitle = 'Complaints';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="card">
    <h2>Complaints assigned to <?= e($op['organization_name']) ?></h2>
    <?php if (!$complaints): ?>
        <div class="empty"><div class="icon">✅</div><p>No complaints assigned to your organisation.</p></div>
    <?php endif; ?>
    <?php foreach ($complaints as $c): ?>
        <article class="summary-box" style="margin-bottom:14px">
            <div class="row between">
                <div><span class="ref"><?= e($c['reference_number']) ?></span> · <strong><?= e($c['category']) ?></strong></div>
                <?= status_badge($c['status']) ?>
            </div>
            <div class="muted" style="font-size:.88rem">From <?= e($c['passenger_name']) ?> (<?= e($c['passenger_phone']) ?>) · <?= e(fmt_datetime($c['created_at'])) ?></div>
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
                <div class="grid grid-2">
                    <div class="field">
                        <label>Response / resolution note</label>
                        <input type="text" name="message" required minlength="5" maxlength="2000" placeholder="Explain what action was taken">
                    </div>
                    <div class="field">
                        <label>Update status</label>
                        <div class="row" style="flex-wrap:nowrap">
                            <select name="status">
                                <option value="under_review" <?= $c['status'] === 'under_review' ? 'selected' : '' ?>>Under review</option>
                                <option value="resolved" <?= $c['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                <option value="closed" <?= $c['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                            </select>
                            <button class="btn btn-primary" type="submit">Send</button>
                        </div>
                    </div>
                </div>
            </form>
        </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
