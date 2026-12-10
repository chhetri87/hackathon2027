<?php
/**
 * Interactive Alerts / Notification Center for Passenger, Operator, and SuperAdmin.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$uid  = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    if ($action === 'mark_all_read') {
        db_exec('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $uid]);
        flash('success', 'All alerts marked as read.');
    } elseif ($action === 'mark_read') {
        $nid = input_int('id');
        db_exec('UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ?', [now(), $nid, $uid]);
    } elseif ($action === 'delete_one') {
        $nid = input_int('id');
        db_exec('DELETE FROM notifications WHERE id = ? AND user_id = ?', [$nid, $uid]);
        flash('info', 'Alert removed.');
    } elseif ($action === 'clear_read') {
        db_exec('DELETE FROM notifications WHERE user_id = ? AND read_at IS NOT NULL', [$uid]);
        flash('info', 'Cleared all read alerts.');
    }
    redirect('notifications.php');
}

$items = db_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100', [$uid]);
$unreadCount = 0;
foreach ($items as $it) {
    if (!$it['read_at']) {
        $unreadCount++;
    }
}

$classify = static function (array $n): array {
    $t = mb_strtolower($n['title'] . ' ' . $n['message']);
    if (str_contains($t, 'rental')) {
        return ['rental', 'fa-key', '#0369a1', '#e0f2fe', 'Rental'];
    }
    if (str_contains($t, 'refund') || str_contains($t, 'khalti') || str_contains($t, 'payment') || str_contains($t, 'esewa')) {
        return ['payment', 'fa-wallet', '#15803d', '#dcfce7', 'Payment'];
    }
    if (str_contains($t, 'lost') || str_contains($t, 'found') || str_contains($t, 'claim') || str_contains($t, 'comment')) {
        return ['lost_found', 'fa-suitcase', '#7e22ce', '#f3e8ff', 'Lost & Found'];
    }
    if (str_contains($t, 'cancel') || str_contains($t, 'reject') || str_contains($t, 'expired') || str_contains($t, 'complaint')) {
        return ['booking', 'fa-circle-exclamation', '#b91c1c', '#fee2e2', 'Alert'];
    }
    return ['booking', 'fa-ticket', '#0f5c41', '#dcfce7', 'Booking'];
};

$pageTitle      = 'Alerts';
$passengerShell = ($user['role'] === 'passenger');
$operatorShell  = ($user['role'] === 'operator');
$adminShell     = ($user['role'] === 'admin');
require __DIR__ . '/includes/header.php';
?>
<style>
.al-card {
    background: #fff;
    border: 1px solid #e4ece7;
    border-radius: 16px;
    padding: 16px 18px;
    display: flex;
    align-items: flex-start;
    gap: 14px;
    transition: transform .15s, box-shadow .15s, border-color .15s;
}
.al-card:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 22px rgba(15,23,42,.06);
    border-color: #b7d8c5;
}
.al-card.al-unread {
    background: #f6fcf8;
    border-color: #9fd4b6;
}
.al-ic {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}
.al-body { flex: 1; min-width: 0; }
.al-title { font-weight: 700; color: #0f172a; font-size: .96rem; text-decoration: none; }
.al-title:hover { color: var(--brand-dark); }
.al-msg { margin: 4px 0 6px; color: #475569; font-size: .88rem; line-height: 1.45; }
.al-actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
@media (max-width: 680px) {
    .al-card { flex-wrap: wrap; }
    .al-actions { width: 100%; justify-content: flex-end; }
}
</style>

<div class="dash-head row between" style="align-items:flex-end;flex-wrap:wrap;gap:12px">
    <div>
        <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Alerts</span></div>
        <h1>Alerts &amp; Notifications <?php if ($unreadCount): ?><span class="badge badge-approved" style="font-size:.82rem;vertical-align:middle"><?= $unreadCount ?> New</span><?php endif; ?></h1>
        <p>Stay updated on your bookings, payments, refunds, rentals, and Lost &amp; Found activity.</p>
    </div>
    <?php if ($items): ?>
        <div class="row" style="gap:8px;flex-wrap:wrap">
            <?php if ($unreadCount > 0): ?>
                <form method="post" style="margin:0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_all_read">
                    <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-check-double"></i> Mark All Read</button>
                </form>
            <?php endif; ?>
            <form method="post" style="margin:0" onsubmit="return confirm('Clear all read alerts?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="clear_read">
                <button class="btn btn-sm" type="submit"><i class="fa-regular fa-trash-can"></i> Clear Read</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- Interactive Filter & Search Bar -->
<section class="card" style="padding:14px 18px;margin-bottom:18px">
    <div class="row between" style="gap:12px;flex-wrap:wrap">
        <div class="row" style="gap:6px;flex-wrap:wrap" id="alFilterBar">
            <button type="button" class="btn btn-sm btn-primary" data-al-filter="all" style="border-radius:999px">All (<?= count($items) ?>)</button>
            <button type="button" class="btn btn-sm" data-al-filter="unread" style="border-radius:999px">Unread (<?= $unreadCount ?>)</button>
            <button type="button" class="btn btn-sm" data-al-filter="booking" style="border-radius:999px">Bookings</button>
            <button type="button" class="btn btn-sm" data-al-filter="rental" style="border-radius:999px">Rentals</button>
            <button type="button" class="btn btn-sm" data-al-filter="payment" style="border-radius:999px">Payments</button>
            <button type="button" class="btn btn-sm" data-al-filter="lost_found" style="border-radius:999px">Lost &amp; Found</button>
        </div>
        <div style="min-width:220px;flex:1;max-width:300px">
            <input type="search" id="alSearch" placeholder="Search alerts..." style="padding:7px 12px;font-size:.86rem;border-radius:999px">
        </div>
    </div>
</section>

<?php if (!$items): ?>
    <section class="card empty" style="padding:44px 20px">
        <i class="fa-regular fa-bell-slash" style="font-size:2.2rem;color:var(--brand);margin-bottom:10px;display:block"></i>
        <strong style="display:block;margin-bottom:4px">You're all caught up!</strong>
        <p class="muted" style="margin:0">No notifications right now. Booking, payment, and rental updates will appear here.</p>
    </section>
<?php else: ?>
    <div id="alList" class="stack" style="gap:12px">
        <?php foreach ($items as $n):
            [$cat, $icon, $fg, $bg, $catLbl] = $classify($n);
            $isUnread = empty($n['read_at']);
            $hay = mb_strtolower($n['title'] . ' ' . $n['message'] . ' ' . $catLbl);
        ?>
            <article class="al-card <?= $isUnread ? 'al-unread' : '' ?>" data-cat="<?= e($cat) ?>" data-unread="<?= $isUnread ? '1' : '0' ?>" data-hay="<?= e($hay) ?>">
                <span class="al-ic" style="background:<?= e($bg) ?>;color:<?= e($fg) ?>">
                    <i class="fa-solid <?= e($icon) ?>"></i>
                </span>
                <div class="al-body">
                    <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap">
                        <?php if ($n['link']): ?>
                            <a class="al-title" href="<?= e(url($n['link'])) ?>"><?= e($n['title']) ?></a>
                        <?php else: ?>
                            <span class="al-title"><?= e($n['title']) ?></span>
                        <?php endif; ?>
                        <span class="tag" style="font-size:.72rem;background:<?= e($bg) ?>;color:<?= e($fg) ?>"><?= e($catLbl) ?></span>
                        <?php if ($isUnread): ?>
                            <span class="badge badge-approved" style="font-size:.68rem">New</span>
                        <?php endif; ?>
                    </div>
                    <p class="al-msg"><?= e($n['message']) ?></p>
                    <small class="muted" style="font-size:.78rem"><i class="fa-regular fa-clock"></i> <?= e(time_ago($n['created_at'])) ?> · <?= e(fmt_datetime($n['created_at'])) ?></small>
                </div>
                <div class="al-actions">
                    <?php if ($n['link']): ?>
                        <a class="btn btn-sm btn-outline-pill" href="<?= e(url($n['link'])) ?>" style="text-decoration:none">Open →</a>
                    <?php endif; ?>
                    <?php if ($isUnread): ?>
                        <form method="post" style="margin:0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                            <button class="btn btn-sm" type="submit" title="Mark as read"><i class="fa-solid fa-check"></i></button>
                        </form>
                    <?php endif; ?>
                    <form method="post" style="margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_one">
                        <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                        <button class="btn btn-sm" type="submit" title="Delete alert" style="color:#94a3b8"><i class="fa-solid fa-xmark"></i></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <div id="alEmptyFilter" class="card empty" style="display:none;padding:30px 16px">
        <p class="muted" style="margin:0">No alerts match this filter.</p>
    </div>
<?php endif; ?>

<script>
(function () {
    var btns  = document.querySelectorAll('#alFilterBar [data-al-filter]');
    var inp   = document.getElementById('alSearch');
    var cards = document.querySelectorAll('#alList .al-card');
    var empty = document.getElementById('alEmptyFilter');
    var active = 'all';

    function apply() {
        var q = inp ? inp.value.trim().toLowerCase() : '';
        var shown = 0;
        cards.forEach(function (c) {
            var okFilter = (active === 'all')
                || (active === 'unread' && c.getAttribute('data-unread') === '1')
                || (c.getAttribute('data-cat') === active);
            var okSearch = (q === '' || (c.getAttribute('data-hay') || '').indexOf(q) !== -1);
            var vis = okFilter && okSearch;
            c.style.display = vis ? 'flex' : 'none';
            if (vis) shown++;
        });
        if (empty) empty.style.display = shown === 0 ? 'block' : 'none';
    }

    btns.forEach(function (b) {
        b.addEventListener('click', function () {
            active = b.getAttribute('data-al-filter');
            btns.forEach(function (x) { x.classList.remove('btn-primary'); });
            b.classList.add('btn-primary');
            apply();
        });
    });
    if (inp) inp.addEventListener('input', apply);
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
