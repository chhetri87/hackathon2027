<?php
/** @var string|null $pageTitle */
$user  = current_user();
$unread = $user ? unread_notifications((int) $user['id']) : 0;
$self  = $_SERVER['SCRIPT_NAME'] ?? '';
$navActive = function (string $path) use ($self): string {
    return str_ends_with($self, $path) ? ' class="active"' : '';
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(isset($pageTitle) ? $pageTitle . ' · ' . APP_NAME : APP_NAME) ?></title>
<meta name="description" content="GaunGadi – find buses, request seats and get digital tickets for rural routes in Nepal.">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<?php if (DEMO_MODE): ?>
<div class="demo-banner" role="note">Demo data · नमुना डाटा — operators, fares, schedules and seats shown are illustrative only. No real payments are processed.</div>
<?php endif; ?>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark" aria-hidden="true">🚌</span>
            <span><strong>GaunGadi</strong><small>गाउँगाडी</small></span>
        </a>
        <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false" data-nav-toggle>☰</button>
        <nav class="main-nav" data-nav>
            <a href="<?= e(url('search.php')) ?>"<?= $navActive('/search.php') ?>>Find bus</a>
            <?php if (!$user): ?>
                <a href="<?= e(url('login.php')) ?>"<?= $navActive('/login.php') ?>>Log in</a>
                <a class="btn btn-sm btn-primary" href="<?= e(url('register.php')) ?>">Register</a>
            <?php else: ?>
                <?php if ($user['role'] === 'passenger'): ?>
                    <a href="<?= e(url('my_bookings.php')) ?>"<?= $navActive('/my_bookings.php') ?>>My bookings</a>
                    <a href="<?= e(url('complaints.php')) ?>"<?= $navActive('/complaints.php') ?>>Complaints</a>
                <?php elseif ($user['role'] === 'operator'): ?>
                    <a href="<?= e(url('operator/index.php')) ?>"<?= str_contains($self, '/operator/') ? ' class="active"' : '' ?>>Operator dashboard</a>
                <?php elseif ($user['role'] === 'admin'): ?>
                    <a href="<?= e(url('admin/index.php')) ?>"<?= str_contains($self, '/admin/') ? ' class="active"' : '' ?>>Admin dashboard</a>
                <?php endif; ?>
                <a href="<?= e(url('notifications.php')) ?>"<?= $navActive('/notifications.php') ?>>Alerts<?php if ($unread): ?> <span class="pill"><?= $unread ?></span><?php endif; ?></a>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-btn" title="Logged in as <?= e($user['email']) ?>">Log out (<?= e(explode(' ', $user['full_name'])[0]) ?>)</button>
                </form>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="container page">
<?php foreach (take_flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
<?php endforeach; ?>
