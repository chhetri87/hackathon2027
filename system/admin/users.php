<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    csrf_verify();
    $uid = input_int('user_id');
    if ($uid === (int) $admin['id']) {
        flash('error', 'You cannot suspend your own admin account.');
    } else {
        $u = db_one('SELECT * FROM users WHERE id = ?', [$uid]);
        if ($u) {
            $next = $u['status'] === 'active' ? 'suspended' : 'active';
            db_exec('UPDATE users SET status = ? WHERE id = ?', [$next, $uid]);
            audit('user_' . $next, 'user', $uid, $u['email']);
            flash('success', "{$u['full_name']} ({$u['email']}) is now {$next}.");
        }
    }
    redirect('admin/users.php');
}

$users = db_all('SELECT id, full_name, email, phone, role, status, created_at FROM users ORDER BY created_at DESC LIMIT 200');

$pageTitle  = 'User Management';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>Platform users (<?= count($users) ?>)</h2>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Name</th><th>Email &amp; phone</th><th>Role</th><th>Status</th><th>Joined</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><strong><?= e($u['full_name']) ?></strong></td>
                <td><?= e($u['email']) ?><br><small><?= e($u['phone']) ?></small></td>
                <td><span class="tag"><?= e(ucfirst($u['role'])) ?></span></td>
                <td><?= status_badge($u['status']) ?></td>
                <td><small><?= e(fmt_date($u['created_at'])) ?></small></td>
                <td>
                    <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
                        <form method="post" style="margin:0" data-confirm="<?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> <?= e($u['email']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                            <button class="btn btn-sm <?= $u['status'] === 'active' ? 'btn-danger' : 'btn-ok' ?>" type="submit">
                                <?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <span class="muted">You</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
