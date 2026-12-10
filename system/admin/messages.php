<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

// Ensure contact_messages table & is_read column exist on existing DBs
db()->exec('CREATE TABLE IF NOT EXISTS contact_messages (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name  VARCHAR(120) NOT NULL,
    email      VARCHAR(160) NOT NULL,
    phone      VARCHAR(20)  NULL,
    subject    VARCHAR(140) NOT NULL,
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

try {
    db()->exec('ALTER TABLE contact_messages ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0');
} catch (PDOException $ignored) {
    // Column already exists
}

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $mid    = input_int('message_id');

    if ($action === 'mark_read' && $mid > 0) {
        db_exec('UPDATE contact_messages SET is_read = 1 WHERE id = ?', [$mid]);
        flash('success', 'Message marked as read.');
    } elseif ($action === 'mark_all_read') {
        db_exec('UPDATE contact_messages SET is_read = 1 WHERE is_read = 0');
        flash('success', 'All messages marked as read.');
    } elseif ($action === 'delete' && $mid > 0) {
        db_exec('DELETE FROM contact_messages WHERE id = ?', [$mid]);
        audit('contact_message_deleted', 'contact', $mid);
        flash('success', 'Message deleted.');
    }
    redirect('admin/messages.php');
}

$messages = db_all('SELECT * FROM contact_messages ORDER BY is_read ASC, created_at DESC LIMIT 150');
$unreadCount = count(array_filter($messages, fn($m) => !(int) $m['is_read']));

$pageTitle  = 'Contact Messages';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <div class="row between" style="margin-bottom:14px">
        <div>
            <h2 style="margin-bottom:2px">Contact Messages (<?= count($messages) ?>)</h2>
            <small class="muted"><?= $unreadCount ?> unread message<?= $unreadCount === 1 ? '' : 's' ?> submitted from the website contact form.</small>
        </div>
        <?php if ($unreadCount > 0): ?>
            <form method="post" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button class="btn btn-sm" type="submit">Mark all read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$messages): ?>
        <div class="empty"><div class="icon">✉️</div><p>No contact messages yet.</p></div>
    <?php else: ?>
        <?php foreach ($messages as $m):
            $unread = !(int) $m['is_read']; ?>
            <article class="summary-box" style="margin-bottom:12px;<?= $unread ? 'border-color:var(--brand);background:#f3faf6' : '' ?>">
                <div class="row between">
                    <div>
                        <?php if ($unread): ?><span class="badge badge-ok" style="margin-right:6px">New</span><?php endif; ?>
                        <strong><?= e($m['subject']) ?></strong>
                    </div>
                    <small class="muted"><?= e(fmt_datetime($m['created_at'])) ?></small>
                </div>
                <div class="muted" style="font-size:.86rem;margin:4px 0 8px">
                    From <strong><?= e($m['full_name']) ?></strong> ·
                    <a href="mailto:<?= e($m['email']) ?>" style="text-decoration:none"><?= e($m['email']) ?></a>
                    <?php if ($m['phone']): ?> · <a href="tel:<?= e($m['phone']) ?>" style="text-decoration:none"><?= e($m['phone']) ?></a><?php endif; ?>
                </div>
                <p style="margin:0 0 12px;white-space:pre-line"><?= e($m['message']) ?></p>
                <div class="actions">
                    <a class="btn btn-sm btn-primary" href="mailto:<?= e($m['email']) ?>?subject=<?= urlencode('Re: ' . $m['subject']) ?>">Reply via Email</a>
                    <?php if ($unread): ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                            <button class="btn btn-sm" type="submit">Mark read</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" data-confirm="Delete this message?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                        <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
