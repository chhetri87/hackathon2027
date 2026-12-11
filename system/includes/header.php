<?php
/**
 * Shared header.
 * Optional flags set by pages before including:
 *   $pageTitle      (string)
 *   $fullWidthPage  (bool) — landing page full-width hero
 *   $floatingHeader (bool) — transparent fixed navbar over sage canvas
 *   $authLayout     (bool) — centered minimal login/register screen
 *   $passengerShell (bool) — Passenger sidebar dashboard shell
 *   $operatorShell  (bool) — Yatayat Operator sidebar dashboard shell
 *   $adminShell     (bool) — SuperAdmin sidebar dashboard shell
 */
$user   = current_user();
$unread = $user ? unread_notifications((int) $user['id']) : 0;
$self   = $_SERVER['SCRIPT_NAME'] ?? '';
$fullWidthPage  = !empty($fullWidthPage);
$floatingHeader = !empty($floatingHeader) || $fullWidthPage;
$authLayout     = !empty($authLayout);
$passengerShell = !empty($passengerShell) && $user && $user['role'] === 'passenger';
$operatorShell  = !empty($operatorShell) && $user && $user['role'] === 'operator';
$adminShell     = !empty($adminShell) && $user && $user['role'] === 'admin';
$inSidebarShell = $passengerShell || $operatorShell || $adminShell;

$siteName   = setting('site_name', APP_NAME);
$siteNameNe = setting('site_name_ne', '');
$siteLogo   = site_logo_url();

$navActive = function (string $path) use ($self): string {
    return str_ends_with($self, $path) ? ' class="active"' : '';
};

$initials = '';
if ($user) {
    $parts = preg_split('/\s+/', trim($user['full_name']));
    $initials = mb_strtoupper(mb_substr($parts[0] ?? 'U', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
}

if ($adminShell) {
    $pendingOpsBadge = (int) db_val("SELECT COUNT(*) FROM operators WHERE verification_status = 'pending'");
    $openCompBadge   = (int) db_val("SELECT COUNT(*) FROM complaints WHERE status IN ('submitted','under_review')");
    try {
        $unreadMsgBadge = (int) db_val('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');
    } catch (Throwable $ignored) {
        $unreadMsgBadge = 0;
    }
}
if ($operatorShell) {
    $curOp = current_operator();
    $opPendingBadge = $curOp ? (int) db_val(
        "SELECT COUNT(*) FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN buses b ON b.id = s.bus_id WHERE b.operator_id = ? AND bk.status = 'pending'",
        [$curOp['id']]
    ) : 0;
    $opCompBadge = $curOp ? (int) db_val(
        "SELECT COUNT(*) FROM complaints WHERE operator_id = ? AND recipient_type = 'operator' AND status IN ('submitted','under_review')",
        [$curOp['id']]
    ) : 0;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(isset($pageTitle) ? $pageTitle . ' · ' . $siteName : $siteName) ?></title>
<meta name="description" content="<?= e($siteName) ?> – find vehicles, request seats and get digital tickets for rural routes in Nepal.">
<?php $favVer = @filemtime(__DIR__ . '/../assets/img/favicon.png') ?: 1; ?>
<link rel="icon" type="image/png" sizes="256x256" href="<?= e(url('assets/img/favicon.png')) ?>?v=<?= $favVer ?>">
<link rel="shortcut icon" type="image/png" href="<?= e(url('assets/img/favicon.png')) ?>?v=<?= $favVer ?>">
<link rel="apple-touch-icon" href="<?= e(url('assets/img/favicon.png')) ?>?v=<?= $favVer ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:ital,opsz,wght@0,8..60,600;1,8..60,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1 ?>">
<?php if ($fullWidthPage): ?>
<link rel="stylesheet" href="<?= e(url('assets/css/hero.css')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/css/hero.css') ?: 1 ?>">
<?php endif; ?>
<?php if (!empty($loadTurnstile)): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>
</head>
<body>

<?php if ($authLayout): ?>
<main class="auth-screen">
    <div class="auth-wrap">
<?php elseif ($inSidebarShell): ?>
<div class="app-shell">
    <aside class="app-sidebar" data-sidebar aria-label="Dashboard navigation">
        <a class="side-brand" href="<?= e(url($adminShell ? 'admin/index.php' : ($operatorShell ? 'operator/index.php' : 'dashboard.php'))) ?>">
            <img class="brand-logo side-logo" src="<?= e($siteLogo) ?>" alt="<?= e($siteName) ?>">
        </a>
        <nav class="side-nav">
            <?php if ($adminShell): ?>
                <div class="side-group">Dashboard</div>
                <a href="<?= e(url('admin/index.php')) ?>" title="Overview"<?= $navActive('/admin/index.php') ?>><span class="side-ic"><i class="fa-solid fa-table-cells-large"></i></span> <span class="side-lbl">Overview</span></a>

                <div class="side-group">Management</div>
                <a href="<?= e(url('admin/users.php')) ?>" title="Users"<?= $navActive('/admin/users.php') ?>><span class="side-ic"><i class="fa-solid fa-users"></i></span> <span class="side-lbl">Users</span></a>
                <a href="<?= e(url('admin/operators.php')) ?>" title="Operator Approvals"<?= $navActive('/admin/operators.php') ?>>
                    <span class="side-ic"><i class="fa-solid fa-user-check"></i></span> <span class="side-lbl">Operator Approvals</span><?php if ($pendingOpsBadge): ?><span class="side-badge"><?= $pendingOpsBadge ?></span><?php endif; ?>
                </a>
                <?php
                $pendingPkgBadge = 0;
                try {
                    ensure_vehicle_subscription_schema();
                    $pendingPkgBadge = (int) db_val("SELECT COUNT(*) FROM operator_vehicle_subscriptions WHERE payment_status = 'paid' AND approval_status = 'pending'");
                } catch (Throwable $ignored) {}
                ?>
                <a href="<?= e(url('admin/packages.php')) ?>" title="Vehicle Packages"<?= $navActive('/admin/packages.php') ?>>
                    <span class="side-ic"><i class="fa-solid fa-crown"></i></span> <span class="side-lbl">Vehicle Packages</span><?php if ($pendingPkgBadge): ?><span class="side-badge"><?= $pendingPkgBadge ?></span><?php endif; ?>
                </a>
                <a href="<?= e(url('admin/complaints.php')) ?>" title="Complaints"<?= $navActive('/admin/complaints.php') ?>>
                    <span class="side-ic"><i class="fa-solid fa-headset"></i></span> <span class="side-lbl">Complaints</span><?php if ($openCompBadge): ?><span class="side-badge"><?= $openCompBadge ?></span><?php endif; ?>
                </a>
                <a href="<?= e(url('admin/messages.php')) ?>" title="Messages"<?= $navActive('/admin/messages.php') ?>>
                    <span class="side-ic"><i class="fa-regular fa-envelope"></i></span> <span class="side-lbl">Messages</span><?php if ($unreadMsgBadge): ?><span class="side-badge"><?= $unreadMsgBadge ?></span><?php endif; ?>
                </a>

                <div class="side-group">System</div>
                <a href="<?= e(url('admin/settings.php')) ?>" title="Settings"<?= $navActive('/admin/settings.php') ?>><span class="side-ic"><i class="fa-solid fa-gear"></i></span> <span class="side-lbl">Settings</span></a>
            <?php elseif ($operatorShell): ?>
                <div class="side-group">Dashboard</div>
                <a href="<?= e(url('operator/index.php')) ?>" title="Overview"<?= $navActive('/operator/index.php') ?>><span class="side-ic"><i class="fa-solid fa-table-cells-large"></i></span> <span class="side-lbl">Overview</span></a>
                <a href="<?= e(url('operator/bookings.php')) ?>" title="Booking Requests"<?= $navActive('/operator/bookings.php') ?>>
                    <span class="side-ic"><i class="fa-solid fa-ticket"></i></span> <span class="side-lbl">Booking Requests</span><?php if ($opPendingBadge): ?><span class="side-badge"><?= $opPendingBadge ?></span><?php endif; ?>
                </a>
                <a href="<?= e(url('operator/verify.php')) ?>" title="Verify Ticket"<?= $navActive('/operator/verify.php') ?>><span class="side-ic"><i class="fa-solid fa-qrcode"></i></span> <span class="side-lbl">Verify Ticket</span></a>

                <div class="side-group">Fleet &amp; Routes</div>
                <a href="<?= e(url('operator/schedules.php')) ?>" title="Schedules & Fares"<?= $navActive('/operator/schedules.php') || $navActive('/operator/manifest.php') ? ' class="active"' : '' ?>><span class="side-ic"><i class="fa-regular fa-calendar-days"></i></span> <span class="side-lbl">Schedules &amp; Fares</span></a>
                <a href="<?= e(url('operator/buses.php')) ?>" title="Vehicles & Routes"<?= $navActive('/operator/buses.php') || $navActive('/operator/routes.php') ? ' class="active"' : '' ?>><span class="side-ic"><i class="fa-solid fa-bus"></i></span> <span class="side-lbl">Vehicles &amp; Routes</span></a>
                <a href="<?= e(url('operator/rentals.php')) ?>" title="Rental Services"<?= $navActive('/operator/rentals.php') ?>><span class="side-ic"><i class="fa-solid fa-key"></i></span> <span class="side-lbl">Rental Services</span></a>
                <a href="<?= e(url('operator/promos.php')) ?>" title="Offers & Promos"<?= $navActive('/operator/promos.php') ?>><span class="side-ic"><i class="fa-solid fa-tags"></i></span> <span class="side-lbl">Offers &amp; Promos</span></a>

                <div class="side-group">Support &amp; Account</div>
                <a href="<?= e(url('operator/tracking.php')) ?>" title="Live Tracking"<?= $navActive('/operator/tracking.php') ?>><span class="side-ic"><i class="fa-solid fa-location-dot"></i></span> <span class="side-lbl">Live Tracking</span></a>
                <a href="<?= e(url('operator/lost_found.php')) ?>" title="Lost & Found"<?= $navActive('/operator/lost_found.php') ?>><span class="side-ic"><i class="fa-solid fa-suitcase"></i></span> <span class="side-lbl">Lost &amp; Found</span></a>
                <a href="<?= e(url('operator/complaints.php')) ?>" title="Complaints"<?= $navActive('/operator/complaints.php') ?>>
                    <span class="side-ic"><i class="fa-solid fa-headset"></i></span> <span class="side-lbl">Complaints</span><?php if ($opCompBadge): ?><span class="side-badge"><?= $opCompBadge ?></span><?php endif; ?>
                </a>
            <?php else: ?>
                <div class="side-group">Travel</div>
                <a href="<?= e(url('dashboard.php')) ?>" title="Dashboard"<?= $navActive('/dashboard.php') ?>><span class="side-ic"><i class="fa-solid fa-table-cells-large"></i></span> <span class="side-lbl">Dashboard</span></a>
                <a href="<?= e(url('search.php')) ?>" title="Search Vehicles"<?= $navActive('/search.php') ?>><span class="side-ic"><i class="fa-solid fa-magnifying-glass"></i></span> <span class="side-lbl">Search Vehicles</span></a>
                <a href="<?= e(url('my_bookings.php')) ?>" title="My Bookings"<?= $navActive('/my_bookings.php') || $navActive('/booking.php') || $navActive('/ticket.php') ? ' class="active"' : '' ?>><span class="side-ic"><i class="fa-solid fa-ticket"></i></span> <span class="side-lbl">My Bookings</span></a>
                <a href="<?= e(url('tracking.php')) ?>" title="Live Tracking"<?= $navActive('/tracking.php') ?>><span class="side-ic"><i class="fa-solid fa-location-dot"></i></span> <span class="side-lbl">Live Tracking</span></a>
                <a href="<?= e(url('rentals.php')) ?>" title="Rental Services"<?= $navActive('/rentals.php') ?>><span class="side-ic"><i class="fa-solid fa-key"></i></span> <span class="side-lbl">Rental Services</span></a>

                <div class="side-group">Support &amp; Community</div>
                <a href="<?= e(url('lost_found.php')) ?>" title="Lost & Found"<?= $navActive('/lost_found.php') ?>><span class="side-ic"><i class="fa-solid fa-suitcase"></i></span> <span class="side-lbl">Lost &amp; Found</span></a>
                <a href="<?= e(url('complaints.php')) ?>" title="Complaints"<?= $navActive('/complaints.php') ?>><span class="side-ic"><i class="fa-solid fa-headset"></i></span> <span class="side-lbl">Complaints</span></a>
                <a href="<?= e(url('reviews.php')) ?>" title="Reviews & Ratings"<?= $navActive('/reviews.php') ?>><span class="side-ic"><i class="fa-solid fa-star"></i></span> <span class="side-lbl">Reviews &amp; Ratings</span></a>
            <?php endif; ?>
            <form method="post" action="<?= e(url('logout.php')) ?>" style="margin-top:auto;padding-top:12px">
                <?= csrf_field() ?>
                <button type="submit" class="side-btn" title="Logout"><span class="side-ic"><i class="fa-solid fa-right-from-bracket"></i></span> <span class="side-lbl">Logout</span></button>
            </form>
        </nav>
    </aside>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-left">
                <button class="side-toggle" type="button" aria-label="Toggle sidebar" aria-expanded="false" data-side-toggle><i class="fa-solid fa-bars"></i></button>
            </div>
            <div class="topbar-right">
                <?php if ($adminShell): ?>
                    <form class="topbar-search" method="get" action="<?= e(url('admin/users.php')) ?>">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="q" placeholder="Search platform users..." aria-label="Search users">
                    </form>
                <?php elseif (!$operatorShell): ?>
                    <form class="topbar-search" method="get" action="<?= e(url('search.php')) ?>">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="from" placeholder="Search vehicles by source (e.g. Dhading)..." value="<?= e(input('from')) ?>" aria-label="Search by source">
                    </form>
                <?php endif; ?>
                <a class="topbar-icon-btn bell-link" href="<?= e(url('notifications.php')) ?>" aria-label="Notifications">
                    <i class="fa-regular fa-bell"></i><?php if ($unread): ?><span class="bell-count"><?= $unread ?></span><?php endif; ?>
                </a>
                <a class="topbar-icon-btn" href="<?= e(url($adminShell ? 'admin/settings.php' : ($operatorShell ? 'operator/profile.php' : 'profile.php'))) ?>" title="Profile" aria-label="Profile">
                    <i class="fa-regular fa-user"></i>
                </a>
                <div class="user-chip" style="cursor:default">
                    <?php if (!empty($user['avatar'])): ?>
                        <img class="user-avatar-img" src="<?= e(url($user['avatar'])) ?>" alt="<?= e($user['full_name']) ?>">
                    <?php else: ?>
                        <span class="user-avatar<?= $adminShell ? ' admin-av' : '' ?>" aria-hidden="true"><?= $adminShell ? 'SA' : e($initials) ?></span>
                    <?php endif; ?>
                    <span class="user-chip-text">
                        <strong><?= e($user['full_name']) ?></strong>
                        <small><?= $adminShell ? 'SuperAdmin' : ($operatorShell ? 'Yatayat Operator' : 'Passenger') ?></small>
                    </span>
                </div>
            </div>
        </header>
        <main class="app-content">
<?php else: ?>
<header class="site-header<?= $floatingHeader ? ' landing-header' : '' ?>">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('index.php')) ?>">
            <img class="brand-logo" src="<?= e($siteLogo) ?>" alt="<?= e($siteName) ?>">
        </a>
        <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false" data-nav-toggle>☰</button>
        <nav class="main-nav" data-nav>
            <a href="<?= e(url('index.php')) ?>"<?= $navActive('/index.php') ?>>Home</a>
            <a href="<?= e(url('rentals.php')) ?>"<?= $navActive('/rentals.php') ?>>Rental Service</a>
            <a href="<?= e(url('offers.php')) ?>"<?= $navActive('/offers.php') ?>>Offers &amp; Discounts</a>
            <a href="<?= e(url('index.php#about')) ?>">About Us</a>
            <a href="<?= e(url('index.php#contact')) ?>">Contact</a>
            <?php if (!$user): ?>
                <a class="nav-cta" href="<?= e(url('login.php')) ?>">Get Started</a>
            <?php else: ?>
                <?php if ($user['role'] === 'passenger'): ?>
                    <a href="<?= e(url('dashboard.php')) ?>"<?= $navActive('/dashboard.php') ?>>Dashboard</a>
                <?php elseif ($user['role'] === 'operator'): ?>
                    <a href="<?= e(url('operator/index.php')) ?>"<?= str_contains($self, '/operator/') ? ' class="active"' : '' ?>>Operator</a>
                <?php elseif ($user['role'] === 'admin'): ?>
                    <a href="<?= e(url('admin/index.php')) ?>"<?= str_contains($self, '/admin/') ? ' class="active"' : '' ?>>Admin</a>
                <?php endif; ?>
                <a href="<?= e(url('notifications.php')) ?>"<?= $navActive('/notifications.php') ?>>Alerts<?php if ($unread): ?> <span class="pill"><?= $unread ?></span><?php endif; ?></a>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-btn" title="Logged in as <?= e($user['email']) ?>">Log out (<?= e(explode(' ', $user['full_name'])[0]) ?>)</button>
                </form>
            <?php endif; ?>
            <?php if ($fullWidthPage && str_ends_with($self, '/index.php')): ?>
            <button type="button" id="ggThemeToggle" class="gg-theme-toggle" aria-label="Toggle dark night mode" title="Toggle Day / Night Mode">
                <i class="fa-solid fa-moon" id="ggThemeIcon"></i>
            </button>
            <?php endif; ?>
        </nav>
    </div>
</header>
<?php if ($fullWidthPage && str_ends_with($self, '/index.php')): ?>
<script>
(function(){
    var root = document.documentElement;
    var btn  = document.getElementById('ggThemeToggle');
    var icon = document.getElementById('ggThemeIcon');
    function applyTheme(dark) {
        if (dark) {
            root.setAttribute('data-theme', 'dark');
            if (icon) icon.className = 'fa-solid fa-sun';
            if (btn) btn.title = 'Switch to Day Mode';
        } else {
            root.removeAttribute('data-theme');
            if (icon) icon.className = 'fa-solid fa-moon';
            if (btn) btn.title = 'Switch to Night Mode';
        }
        window.dispatchEvent(new CustomEvent('gg-theme-change', { detail: { dark: !!dark } }));
    }
    var saved = false;
    try { saved = localStorage.getItem('gg_theme') === 'dark'; } catch (_) {}
    applyTheme(saved);
    if (btn) {
        btn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') !== 'dark';
            try { localStorage.setItem('gg_theme', next ? 'dark' : 'light'); } catch (_) {}
            applyTheme(next);
        });
    }
})();
</script>
<?php endif; ?>
<?php if ($fullWidthPage): ?>
<main style="flex:1">
<?php elseif ($floatingHeader): ?>
<main class="sage-page">
    <div class="container">
<?php else: ?>
<main class="container page">
<?php endif; ?>
<?php endif; ?>
<?php foreach (take_flashes() as $f): ?>
<div data-flash-type="<?= e($f['type']) ?>" data-flash-msg="<?= e($f['message']) ?>" hidden></div>
<?php endforeach; ?>
