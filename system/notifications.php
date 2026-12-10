<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

$items = db_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100', [$user['id']]);
db_exec('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $user['id']]);

$pageTitle = 'Alerts';
$passengerShell = ($user['role'] === 'passenger');
$operatorShell  = ($user['role'] === 'operator');
$adminShell     = ($user['role'] === 'admin');
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow" style="max-width:760px">
    <h1>Alerts</h1>
    <?php if (!$items): ?>
        <div class="empty"><div class="icon">🔔</div><p>No alerts yet.</p></div>
    <?php endif; ?>
    <?php foreach ($items as $n): ?>
        <div class="notif <?= $n['read_at'] ? '' : 'unread' ?>">
            <span class="dot" aria-hidden="true"></span>
            <div>
                <div><?= $n['link'] ? '<a href="' . e(url($n['link'])) . '">' . e($n['title']) . '</a>' : e($n['title']) ?></div>
                <div class="muted" style="font-weight:normal"><?= e($n['message']) ?></div>
                <small><?= e(fmt_datetime($n['created_at'])) ?></small>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
