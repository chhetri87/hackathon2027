<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();
expire_holds();

$stats = [
    'users'       => (int) db_val('SELECT COUNT(*) FROM users'),
    'users_new'   => (int) db_val('SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'),
    'ops_ok'      => (int) db_val("SELECT COUNT(*) FROM operators WHERE verification_status = 'approved'"),
    'ops_pending' => (int) db_val("SELECT COUNT(*) FROM operators WHERE verification_status = 'pending'"),
    'bookings'    => (int) db_val('SELECT COUNT(*) FROM bookings'),
    'bookings_ok' => (int) db_val("SELECT COUNT(*) FROM bookings WHERE status IN ('approved','completed')"),
    'complaints'  => (int) db_val('SELECT COUNT(*) FROM complaints'),
    'comp_open'   => (int) db_val("SELECT COUNT(*) FROM complaints WHERE status IN ('submitted','under_review')"),
];

// 14-day daily series for Platform Analytics
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $days[$d] = ['label' => date('M j', strtotime($d)), 'bookings' => 0, 'users' => 0];
}
foreach (db_all('SELECT DATE(created_at) AS d, COUNT(*) AS c FROM bookings WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at)') as $row) {
    if (isset($days[$row['d']])) {
        $days[$row['d']]['bookings'] = (int) $row['c'];
    }
}
foreach (db_all('SELECT DATE(created_at) AS d, COUNT(*) AS c FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at)') as $row) {
    if (isset($days[$row['d']])) {
        $days[$row['d']]['users'] = (int) $row['c'];
    }
}
$series = array_values($days);
$maxVal = max(4, ...array_map(fn($x) => max($x['bookings'], $x['users']), $series));

// Top routes
$topRoutes = db_all(
    "SELECT CONCAT(r.source, '–', r.destination) AS label,
            COUNT(bk.id) AS total_bookings,
            COUNT(DISTINCT s.id) AS total_schedules
     FROM routes r
     LEFT JOIN schedules s ON s.route_id = r.id
     LEFT JOIN bookings bk ON bk.schedule_id = s.id
     WHERE r.active = 1
     GROUP BY r.source, r.destination
     ORDER BY total_bookings DESC, total_schedules DESC
     LIMIT 4"
);
$useMetric = array_sum(array_column($topRoutes, 'total_bookings')) > 0 ? 'total_bookings' : 'total_schedules';
$maxRoute  = max(1, ...array_map(fn($r) => (int) $r[$useMetric], $topRoutes ?: [['total_bookings' => 1, 'total_schedules' => 1]]));

$recentBookings = db_all(
    "SELECT bk.booking_reference, bk.contact_name, bk.status, bk.total_fare, bk.created_at, r.source, r.destination
     FROM bookings bk JOIN schedules s ON s.id = bk.schedule_id JOIN routes r ON r.id = s.route_id
     ORDER BY bk.created_at DESC LIMIT 5"
);
$activities = db_all(
    'SELECT a.*, u.full_name FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id ORDER BY a.created_at DESC, a.id DESC LIMIT 5'
);

$actMeta = function (string $action): array {
    if (str_contains($action, 'complaint')) {
        return ['r', 'fa-headset'];
    }
    if (str_contains($action, 'operator')) {
        return ['b', 'fa-bus'];
    }
    if (str_contains($action, 'contact') || str_contains($action, 'rental')) {
        return ['a', 'fa-envelope'];
    }
    return ['g', 'fa-check'];
};

$pageTitle  = 'SuperAdmin Dashboard';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>SuperAdmin Dashboard</span></div>
    <h1>Dashboard</h1>
    <p>Welcome back! Here is your complete <?= e(setting('site_name', APP_NAME)) ?> platform overview.</p>
</div>

<!-- 4 Gradient KPI Cards -->
<section class="gx-kpi-grid">
    <div class="gx-kpi emerald">
        <div>
            <div class="gx-kpi-lbl">Total Users</div>
            <div class="gx-kpi-num"><?= number_format($stats['users']) ?></div>
            <div class="gx-kpi-sub">+<?= $stats['users_new'] ?> in last 30 days</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-users"></i></div>
    </div>
    <div class="gx-kpi teal">
        <div>
            <div class="gx-kpi-lbl">Approved Operators</div>
            <div class="gx-kpi-num"><?= number_format($stats['ops_ok']) ?></div>
            <div class="gx-kpi-sub"><?= $stats['ops_pending'] ?> pending approval</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-bus"></i></div>
    </div>
    <div class="gx-kpi amber">
        <div>
            <div class="gx-kpi-lbl">Total Bookings</div>
            <div class="gx-kpi-num"><?= number_format($stats['bookings']) ?></div>
            <div class="gx-kpi-sub"><?= $stats['bookings_ok'] ?> approved / completed</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-ticket"></i></div>
    </div>
    <div class="gx-kpi forest">
        <div>
            <div class="gx-kpi-lbl">Complaints</div>
            <div class="gx-kpi-num"><?= number_format($stats['complaints']) ?></div>
            <div class="gx-kpi-sub"><?= $stats['comp_open'] ?> open right now</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-headset"></i></div>
    </div>
</section>

<!-- Quick-Access Module Strip -->
<section class="gx-mod-grid">
    <a class="gx-mod" href="<?= e(url('admin/users.php')) ?>"><i class="fa-solid fa-users"></i><strong>Users</strong><span>Manage accounts</span></a>
    <a class="gx-mod" href="<?= e(url('admin/operators.php')) ?>"><i class="fa-solid fa-bus"></i><strong>Operators</strong><span>Approve &amp; monitor</span></a>
    <a class="gx-mod" href="<?= e(url('admin/messages.php')) ?>"><i class="fa-regular fa-envelope"></i><strong>Messages</strong><span>Contact &amp; rentals</span></a>
    <a class="gx-mod" href="<?= e(url('admin/settings.php')) ?>"><i class="fa-solid fa-gear"></i><strong>Settings</strong><span>Logo, keys &amp; branding</span></a>
</section>

<!-- Row 1: Analytics & Top Routes -->
<section class="admin-mid">
    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2><i class="fa-solid fa-chart-line" style="color:var(--brand);margin-right:6px"></i> Bookings &amp; User Growth</h2>
            <span class="tag">Last 14 Days</span>
        </div>
        <div class="chart-legend">
            <span><i style="background:#14966e"></i> Bookings</span>
            <span><i style="background:#f59e0b"></i> New Users</span>
        </div>
        <?php
        $w = 560; $h = 195; $padL = 34; $padR = 16; $padT = 12; $padB = 26;
        $cw = $w - $padL - $padR; $ch = $h - $padT - $padB;
        $n = count($series);
        $ptsB = []; $ptsU = [];
        foreach ($series as $idx => $pt) {
            $x = $padL + ($n > 1 ? ($idx / ($n - 1)) * $cw : 0);
            $yB = $padT + $ch - ($pt['bookings'] / $maxVal) * $ch;
            $yU = $padT + $ch - ($pt['users'] / $maxVal) * $ch;
            $ptsB[] = [round($x, 1), round($yB, 1), $pt['label'], $pt['bookings']];
            $ptsU[] = [round($x, 1), round($yU, 1), $pt['label'], $pt['users']];
        }
        $lineB = implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $ptsB));
        $lineU = implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $ptsU));
        ?>
        <svg class="chart-svg" viewBox="0 0 <?= $w ?> <?= $h ?>" role="img" aria-label="Bookings and new users over 14 days">
            <?php for ($g = 0; $g <= 4; $g++):
                $gy = $padT + ($g / 4) * $ch;
                $gv = (int) round($maxVal * (1 - $g / 4)); ?>
                <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $w - $padR ?>" y2="<?= $gy ?>" stroke="#edf2ef" stroke-width="1"/>
                <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="10" fill="#64748b"><?= $gv ?></text>
            <?php endfor; ?>
            <polyline fill="none" stroke="#14966e" stroke-width="2.6" stroke-linejoin="round" points="<?= $lineB ?>"/>
            <polyline fill="none" stroke="#f59e0b" stroke-width="2.4" stroke-linejoin="round" points="<?= $lineU ?>"/>
            <?php foreach ($ptsB as $i => $p): ?>
                <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>" r="3.4" fill="#14966e"><title><?= e($p[2]) ?>: <?= $p[3] ?> bookings</title></circle>
                <?php if ($i % 3 === 0 || $i === $n - 1): ?>
                    <text x="<?= $p[0] ?>" y="<?= $h - 5 ?>" text-anchor="middle" font-size="10" fill="#64748b"><?= e($p[2]) ?></text>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php foreach ($ptsU as $p): ?>
                <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>" r="3.2" fill="#f59e0b"><title><?= e($p[2]) ?>: <?= $p[3] ?> users</title></circle>
            <?php endforeach; ?>
        </svg>
    </div>

    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2><i class="fa-solid fa-chart-column" style="color:var(--brand);margin-right:6px"></i> Top Routes</h2>
            <a href="<?= e(url('admin/routes.php')) ?>">View all →</a>
        </div>
        <?php if (!$topRoutes): ?>
            <p class="muted">No active routes yet.</p>
        <?php else:
            $bw = 420; $bh = 195; $bPadL = 30; $bPadB = 34; $bPadT = 14;
            $bcw = $bw - $bPadL - 12; $bch = $bh - $bPadT - $bPadB;
            $countR = count($topRoutes);
            $slot = $bcw / $countR;
            $barW = min(52, $slot * 0.5); ?>
            <svg class="chart-svg" viewBox="0 0 <?= $bw ?> <?= $bh ?>" role="img" aria-label="Top routes chart">
                <?php for ($g = 0; $g <= 2; $g++):
                    $gy = $bPadT + ($g / 2) * $bch;
                    $gv = (int) round($maxRoute * (1 - $g / 2)); ?>
                    <line x1="<?= $bPadL ?>" y1="<?= $gy ?>" x2="<?= $bw - 12 ?>" y2="<?= $gy ?>" stroke="#edf2ef" stroke-width="1"/>
                    <text x="<?= $bPadL - 6 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="10" fill="#64748b"><?= $gv ?></text>
                <?php endfor; ?>
                <?php foreach ($topRoutes as $i => $r):
                    $val = (int) $r[$useMetric];
                    $barH = max(5, ($val / $maxRoute) * $bch);
                    $bx = $bPadL + $i * $slot + ($slot - $barW) / 2;
                    $by = $bPadT + $bch - $barH;
                    $short = mb_strlen($r['label']) > 15 ? mb_substr($r['label'], 0, 14) . '…' : $r['label']; ?>
                    <rect x="<?= round($bx, 1) ?>" y="<?= round($by, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($barH, 1) ?>" rx="7" fill="#14966e">
                        <title><?= e($r['label']) ?>: <?= $val ?></title>
                    </rect>
                    <text x="<?= round($bx + $barW / 2, 1) ?>" y="<?= $bh - 10 ?>" text-anchor="middle" font-size="10" fill="#334155"><?= e($short) ?></text>
                <?php endforeach; ?>
            </svg>
        <?php endif; ?>
    </div>
</section>

<!-- Row 2: Recent Bookings & Live Activity -->
<section class="grid grid-2">
    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Recent Bookings</h2>
            <a href="<?= e(url('admin/bookings.php')) ?>">View all →</a>
        </div>
        <?php if (!$recentBookings): ?>
            <p class="muted">No bookings yet.</p>
        <?php else: ?>
            <ul class="gx-list">
                <?php foreach ($recentBookings as $rb):
                    $p = preg_split('/\s+/', trim($rb['contact_name']));
                    $ini = mb_strtoupper(mb_substr($p[0] ?? 'P', 0, 1) . mb_substr($p[1] ?? '', 0, 1)); ?>
                    <li>
                        <span class="gx-av"><?= e($ini) ?></span>
                        <div class="gx-list-mid">
                            <strong><?= e($rb['contact_name']) ?></strong>
                            <small><?= e($rb['booking_reference']) ?> · <?= e($rb['source']) ?> → <?= e($rb['destination']) ?> · <?= e(time_ago($rb['created_at'])) ?></small>
                        </div>
                        <div class="gx-list-end">
                            <strong><?= e(npr($rb['total_fare'])) ?></strong>
                            <?= status_badge($rb['status']) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Live Activity</h2>
            <a href="<?= e(url('admin/audit.php')) ?>">View all →</a>
        </div>
        <?php if (!$activities): ?>
            <p class="muted">No activities recorded yet.</p>
        <?php else: ?>
            <ul class="act-list">
                <?php foreach ($activities as $a):
                    [$tone, $ic] = $actMeta($a['action']); ?>
                    <li>
                        <span class="act-ic <?= $tone ?>" aria-hidden="true"><i class="fa-solid <?= $ic ?>"></i></span>
                        <div class="act-body">
                            <strong><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?></strong>
                            <span><?= e($a['details'] ?: ($a['entity_type'] . ($a['entity_id'] ? ' #' . $a['entity_id'] : ''))) ?></span>
                        </div>
                        <span class="act-time"><?= e(time_ago($a['created_at'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
