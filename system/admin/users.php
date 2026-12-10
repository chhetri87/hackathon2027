<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    csrf_verify();
    $action = input('action', 'toggle');
    $uid    = input_int('user_id');

    if ($uid === (int) $admin['id']) {
        flash('error', 'You cannot modify or remove your own admin account.');
        redirect('admin/users.php');
    }

    $u = db_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u) {
        flash('error', 'User not found.');
        redirect('admin/users.php');
    }

    if ($action === 'delete') {
        if ($u['role'] === 'admin') {
            flash('error', 'Admin accounts cannot be removed.');
            redirect('admin/users.php');
        }
        $pdo = db();
        try {
            $pdo->beginTransaction();

            // If user is an operator, remove all operator-owned fleet, routes, schedules, rentals, promos & subscriptions
            $opId = (int) db_val('SELECT id FROM operators WHERE user_id = ?', [$uid]);
            if ($opId > 0) {
                $schedIds = array_column(
                    db_all(
                        'SELECT DISTINCT s.id FROM schedules s
                         LEFT JOIN buses b ON b.id = s.bus_id
                         LEFT JOIN routes r ON r.id = s.route_id
                         WHERE b.operator_id = ? OR r.operator_id = ?',
                        [$opId, $opId]
                    ),
                    'id'
                );
                if ($schedIds) {
                    $in = implode(',', array_fill(0, count($schedIds), '?'));
                    db_exec("DELETE FROM bookings WHERE schedule_id IN ($in)", $schedIds);
                    db_exec("DELETE FROM schedules WHERE id IN ($in)", $schedIds);
                }
                foreach ([
                    ['DELETE FROM rental_bookings WHERE operator_id = ?', [$opId]],
                    ['DELETE FROM rental_vehicles WHERE operator_id = ?', [$opId]],
                    ['DELETE FROM promo_codes WHERE operator_id = ?', [$opId]],
                    ['DELETE FROM operator_vehicle_subscriptions WHERE operator_id = ?', [$opId]],
                ] as [$sql, $params]) {
                    try { db_exec($sql, $params); } catch (Throwable $ignored) {}
                }
                db_exec('DELETE FROM buses WHERE operator_id = ?', [$opId]);
                db_exec('DELETE FROM routes WHERE operator_id = ?', [$opId]);
                db_exec('DELETE FROM operators WHERE id = ?', [$opId]);
            }

            // Clean up user-owned records (passenger or operator) so FK constraints never block deletion
            foreach ([
                ['DELETE FROM rental_bookings WHERE passenger_id = ?', [$uid]],
                ['DELETE FROM bookings WHERE passenger_id = ?', [$uid]],
                ['DELETE FROM reviews WHERE passenger_id = ?', [$uid]],
                ['DELETE FROM complaint_updates WHERE actor_id = ?', [$uid]],
                ['DELETE FROM complaints WHERE passenger_id = ?', [$uid]],
                ['DELETE FROM lost_found_claims WHERE claimant_id = ?', [$uid]],
                ['DELETE FROM lost_found_reports WHERE reporter_id = ?', [$uid]],
                ['DELETE FROM notifications WHERE user_id = ?', [$uid]],
                ['UPDATE audit_logs SET actor_id = NULL WHERE actor_id = ?', [$uid]],
            ] as [$sql, $params]) {
                try { db_exec($sql, $params); } catch (Throwable $ignored) {}
            }

            db_exec('DELETE FROM users WHERE id = ?', [$uid]);
            $pdo->commit();

            audit('user_deleted', 'user', $uid, $u['email'] . ' (' . $u['role'] . ')');
            flash('success', "{$u['full_name']} ({$u['email']}) has been permanently removed from the database.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', 'Could not remove user: ' . $e->getMessage());
        }
        redirect('admin/users.php');
    }

    // Default: Suspend / Reactivate toggle
    $next = $u['status'] === 'active' ? 'suspended' : 'active';
    db_exec('UPDATE users SET status = ? WHERE id = ?', [$next, $uid]);
    audit('user_' . $next, 'user', $uid, $u['email']);
    flash('success', "{$u['full_name']} ({$u['email']}) is now {$next}.");
    redirect('admin/users.php');
}

$q    = trim(input('q'));
$role = input('role', 'all');
if (!in_array($role, ['all', 'passenger', 'operator', 'admin'], true)) {
    $role = 'all';
}

$where  = [];
$params = [];
if ($role !== 'all') {
    $where[]  = 'role = ?';
    $params[] = $role;
}
if ($q !== '') {
    $where[]  = '(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    $like     = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql = 'SELECT id, full_name, email, phone, role, status, created_at FROM users'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY created_at DESC, id DESC LIMIT 200';
$users = db_all($sql, $params);

$pageTitle  = 'User Management';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <div class="row between" style="flex-wrap:wrap;gap:12px;margin-bottom:14px;align-items:center">
        <h2 style="margin:0">Platform users (<?= count($users) ?>)</h2>
        <div class="row" style="gap:6px;flex-wrap:wrap">
            <?php foreach (['all' => 'All', 'passenger' => 'Passengers', 'operator' => 'Operators'] as $rk => $rl): ?>
                <a class="btn btn-sm <?= $role === $rk ? 'btn-primary' : 'btn-ghost' ?>"
                   href="<?= e(url('admin/users.php?role=' . $rk . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= $rl ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Name</th><th>Email &amp; phone</th><th>Role</th><th>Status</th><th>Joined</th><th style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php if (!$users): ?>
            <tr><td colspan="6" class="muted" style="text-align:center;padding:24px">No users found.</td></tr>
        <?php else: ?>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><strong><?= e($u['full_name']) ?></strong></td>
                <td><?= e($u['email']) ?><br><small><?= e($u['phone']) ?></small></td>
                <td><span class="tag"><?= e(ucfirst($u['role'])) ?></span></td>
                <td><?= status_badge($u['status']) ?></td>
                <td><small><?= e(fmt_date($u['created_at'])) ?></small></td>
                <td style="text-align:right;white-space:nowrap">
                    <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
                        <div class="row" style="gap:6px;justify-content:flex-end;flex-wrap:nowrap">
                            <form method="post" style="margin:0" data-confirm="<?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> <?= e($u['email']) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button class="btn btn-sm <?= $u['status'] === 'active' ? 'btn-warn' : 'btn-ok' ?>" type="submit">
                                    <?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
                                </button>
                            </form>
                            <?php if ($u['role'] !== 'admin'): ?>
                                <form method="post" style="margin:0" data-confirm="Permanently remove <?= e($u['full_name']) ?> (<?= e($u['email']) ?>)? This will delete their account and related records from the database.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn-sm btn-danger" type="submit">
                                        <i class="fa-regular fa-trash-can"></i> Remove
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <span class="muted">You</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
