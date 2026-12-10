<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    csrf_verify();
    $opId   = input_int('operator_id');
    $action = input('action');
    $note   = mb_substr(input('note'), 0, 255);

    $op = db_one('SELECT * FROM operators WHERE id = ?', [$opId]);
    $map = [
        'approve' => 'approved',
        'reject'  => 'rejected',
        'suspend' => 'suspended',
    ];
    if ($op && isset($map[$action])) {
        $next = $map[$action];
        db_exec('UPDATE operators SET verification_status = ?, review_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?',
            [$next, $note ?: null, $admin['id'], now(), $opId]);
        $title = $next === 'approved' ? 'Operator application approved!' : ($next === 'rejected' ? 'Operator application rejected' : 'Operator account suspended');
        $msg   = $next === 'approved'
            ? "{$op['organization_name']} is now approved. You can add buses, routes and schedules."
            : "{$op['organization_name']} status was set to {$next}." . ($note ? " Note: {$note}" : '');
        notify((int) $op['user_id'], $title, $msg, 'operator/index.php');
        audit('operator_' . $next, 'operator', $opId, "{$op['organization_name']}" . ($note ? ": {$note}" : ''));
        flash('success', "{$op['organization_name']} marked as {$next}.");
    }
    redirect('admin/operators.php');
}

$operators = db_all(
    "SELECT o.*, u.full_name, u.email,
            (SELECT COUNT(*) FROM buses b WHERE b.operator_id = o.id AND b.active = 1) AS bus_count
     FROM operators o JOIN users u ON u.id = o.user_id
     ORDER BY FIELD(o.verification_status, 'pending', 'approved', 'suspended', 'rejected'), o.created_at DESC"
);

$pageTitle = 'Operator approval';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<section class="card">
    <h2>Yatayat Operators</h2>
    <?php if (!$operators): ?>
        <div class="empty"><div class="icon">🚌</div><p>No operators registered yet.</p></div>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Organisation</th><th>Contact</th><th>Buses</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($operators as $o): ?>
                <tr>
                    <td>
                        <strong><?= e($o['organization_name']) ?></strong><br>
                        <small>Reg: <?= e($o['registration_number']) ?> · <?= e($o['address']) ?></small>
                    </td>
                    <td><?= e($o['full_name']) ?><br><small><?= e($o['email']) ?> · <?= e($o['contact_phone']) ?></small></td>
                    <td><?= (int) $o['bus_count'] ?></td>
                    <td>
                        <?= status_badge($o['verification_status']) ?>
                        <?php if ($o['review_note']): ?><br><small class="muted"><?= e($o['review_note']) ?></small><?php endif; ?>
                    </td>
                    <td>
                        <div class="actions">
                            <?php if ($o['verification_status'] !== 'approved'): ?>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="operator_id" value="<?= (int) $o['id'] ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button class="btn btn-sm btn-ok" type="submit">Approve</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($o['verification_status'] === 'pending'): ?>
                                <details>
                                    <summary class="btn btn-sm btn-danger">Reject</summary>
                                    <form method="post" style="margin-top:6px;min-width:200px">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="operator_id" value="<?= (int) $o['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="text" name="note" placeholder="Reason (optional)" maxlength="255" style="margin-bottom:6px">
                                        <button class="btn btn-sm btn-danger btn-block" type="submit">Confirm reject</button>
                                    </form>
                                </details>
                            <?php elseif ($o['verification_status'] === 'approved'): ?>
                                <details>
                                    <summary class="btn btn-sm btn-danger">Suspend</summary>
                                    <form method="post" style="margin-top:6px;min-width:200px">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="operator_id" value="<?= (int) $o['id'] ?>">
                                        <input type="hidden" name="action" value="suspend">
                                        <input type="text" name="note" placeholder="Reason" maxlength="255" style="margin-bottom:6px">
                                        <button class="btn btn-sm btn-danger btn-block" type="submit">Confirm suspend</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
