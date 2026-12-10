<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$msgTotal  = 0;
$msgUnread = 0;
$recentMessages = [];
try {
    $msgTotal  = (int) db_val('SELECT COUNT(*) FROM contact_messages');
    $msgUnread = (int) db_val('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');
    $recentMessages = db_all('SELECT id, full_name, email, subject, is_read, created_at FROM contact_messages ORDER BY created_at DESC LIMIT 5');
} catch (Throwable $ignored) {}

$stats = [
    'users'      => (int) db_val('SELECT COUNT(*) FROM users'),
    'users_new'  => (int) db_val('SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'),
    'passengers' => (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'passenger'"),
    'operators'  => (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'operator'"),
    'complaints' => (int) db_val('SELECT COUNT(*) FROM complaints'),
    'comp_open'  => (int) db_val("SELECT COUNT(*) FROM complaints WHERE status IN ('submitted','under_review')"),
    'messages'   => $msgTotal,
    'msg_unread' => $msgUnread,
];

// Passenger vs Operator Registration Growth with real dates before & after today
$rangeDays = (int) ($_GET['range'] ?? 14);
if (!in_array($rangeDays, [7, 14, 30], true)) {
    $rangeDays = 14;
}
$todayStr   = date('Y-m-d');
$daysBefore = $rangeDays === 7 ? 2 : ($rangeDays === 30 ? 10 : 4);
$daysAfter  = $rangeDays - 1 - $daysBefore;
$startDate  = date('Y-m-d', strtotime("-{$daysBefore} days"));
$endDate    = date('Y-m-d', strtotime("+{$daysAfter} days"));

$days = [];
$curTs = strtotime($startDate);
$endTs = strtotime($endDate);
while ($curTs <= $endTs) {
    $d = date('Y-m-d', $curTs);
    $days[$d] = [
        'date'           => $d,
        'label'          => date('M j', $curTs),
        'full_label'     => date('D, M j, Y', $curTs),
        'is_today'       => ($d === $todayStr),
        'is_future'      => ($d > $todayStr),
        'passengers'     => null,
        'operators'      => null,
        'new_passengers' => 0,
        'new_operators'  => 0,
    ];
    $curTs = strtotime('+1 day', $curTs);
}

// Seed running totals with accounts created before the selected window
$runP = (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'passenger' AND DATE(created_at) < ?", [$startDate]);
$runO = (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'operator' AND DATE(created_at) < ?", [$startDate]);

$dailyNew = [];
foreach (db_all("SELECT DATE(created_at) AS d, role, COUNT(*) AS c FROM users WHERE role IN ('passenger','operator') AND DATE(created_at) >= ? AND DATE(created_at) <= ? GROUP BY DATE(created_at), role", [$startDate, $todayStr]) as $row) {
    $dailyNew[$row['d']][$row['role']] = (int) $row['c'];
}
foreach ($days as $d => &$entry) {
    if ($entry['is_future']) {
        continue;
    }
    $newP = $dailyNew[$d]['passenger'] ?? 0;
    $newO = $dailyNew[$d]['operator'] ?? 0;
    $runP += $newP;
    $runO += $newO;
    $entry['passengers']     = $runP;
    $entry['operators']      = $runO;
    $entry['new_passengers'] = $newP;
    $entry['new_operators']  = $newO;
}
unset($entry);

$series = array_values($days);
$maxVal = max(4, ...array_map(fn($x) => max((int) ($x['passengers'] ?? 0), (int) ($x['operators'] ?? 0)), $series));
$dateRangeLabel = date('M j', strtotime($startDate)) . ' – ' . date('M j, Y', strtotime($endDate));

$pageTitle  = 'SuperAdmin Dashboard';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>SuperAdmin Dashboard</span></div>
    <h1>Platform Dashboard</h1>
    <p>Manage platform users, branding settings, contact messages, and safety complaints for <?= e(setting('site_name', APP_NAME)) ?>.</p>
</div>

<!-- 3 Clickable Gradient KPI Cards -->
<section class="gx-kpi-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;margin-bottom:20px">
    <a class="gx-kpi emerald" href="<?= e(url('admin/users.php')) ?>" style="text-decoration:none;color:#fff;transition:transform .16s ease,box-shadow .16s ease" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''">
        <div>
            <div class="gx-kpi-lbl">Total Users</div>
            <div class="gx-kpi-num"><?= number_format($stats['users']) ?></div>
            <div class="gx-kpi-sub">+<?= $stats['users_new'] ?> in last 30 days</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-users"></i></div>
    </a>
    <a class="gx-kpi teal" href="<?= e(url('admin/messages.php')) ?>" style="text-decoration:none;color:#fff;transition:transform .16s ease,box-shadow .16s ease" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''">
        <div>
            <div class="gx-kpi-lbl">Contact Messages</div>
            <div class="gx-kpi-num"><?= number_format($stats['messages']) ?></div>
            <div class="gx-kpi-sub"><?= $stats['msg_unread'] ?> unread inbox</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-regular fa-envelope"></i></div>
    </a>
    <a class="gx-kpi amber" href="<?= e(url('admin/complaints.php')) ?>" style="text-decoration:none;color:#fff;transition:transform .16s ease,box-shadow .16s ease" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform=''">
        <div>
            <div class="gx-kpi-lbl">Complaints</div>
            <div class="gx-kpi-num"><?= number_format($stats['complaints']) ?></div>
            <div class="gx-kpi-sub"><?= $stats['comp_open'] ?> open right now</div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-headset"></i></div>
    </a>
</section>

<!-- Row 1: Passengers vs Operators Growth Graph + Role Split Donut -->
<section style="display:grid;grid-template-columns:minmax(0,1.75fr) minmax(260px,1fr);gap:18px;margin-bottom:20px">
    <div class="card" style="margin-bottom:0">
        <div class="widget-head" style="flex-wrap:wrap;gap:10px">
            <div>
                <h2 style="margin-bottom:2px"><i class="fa-solid fa-chart-line" style="color:var(--brand);margin-right:6px"></i> Passengers vs Operators</h2>
                <div class="muted" style="font-size:.78rem"><i class="fa-regular fa-calendar" style="margin-right:4px"></i><?= e($dateRangeLabel) ?></div>
            </div>
            <div class="row" style="gap:10px;align-items:center;font-size:.8rem;flex-wrap:wrap">
                <span style="display:inline-flex;align-items:center;gap:5px;font-weight:600;color:#0f5c42">
                    <span style="width:10px;height:10px;border-radius:50%;background:#14966e;display:inline-block"></span> Passengers (<?= $stats['passengers'] ?>)
                </span>
                <span style="display:inline-flex;align-items:center;gap:5px;font-weight:600;color:#b45309">
                    <span style="width:10px;height:10px;border-radius:50%;background:#f59e0b;display:inline-block"></span> Operators (<?= $stats['operators'] ?>)
                </span>
                <div style="display:inline-flex;background:#f1f5f3;border-radius:8px;padding:2px;gap:2px">
                    <?php foreach ([7 => '7d', 14 => '14d', 30 => '30d'] as $rk => $rl): ?>
                        <a href="<?= e(url('admin/index.php?range=' . $rk)) ?>"
                           style="padding:3px 8px;border-radius:6px;font-size:.74rem;font-weight:700;text-decoration:none;<?= $rangeDays === $rk ? 'background:#14966e;color:#fff' : 'color:#475569' ?>"><?= $rl ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
        $w = 680; $h = 225; $padL = 34; $padR = 26; $padT = 20; $padB = 34;
        $cw = $w - $padL - $padR; $ch = $h - $padT - $padB;
        $n = count($series);
        $baseY = $padT + $ch;
        $allX = [];
        $ptsP = []; $ptsO = [];
        $todayX = null;
        foreach ($series as $idx => $pt) {
            $x = round($padL + ($n > 1 ? ($idx / ($n - 1)) * $cw : 0), 1);
            $allX[] = [$x, $pt['label'], $pt['full_label'], $pt['is_today'], $pt['is_future']];
            if ($pt['is_today']) {
                $todayX = $x;
            }
            if (!$pt['is_future']) {
                $yP = round($padT + $ch - ($pt['passengers'] / $maxVal) * $ch, 1);
                $yO = round($padT + $ch - ($pt['operators'] / $maxVal) * $ch, 1);
                $ptsP[] = [$x, $yP, $pt['label'], $pt['passengers'], $pt['full_label'], $pt['is_today'], $pt['new_passengers']];
                $ptsO[] = [$x, $yO, $pt['label'], $pt['operators'],  $pt['full_label'], $pt['is_today'], $pt['new_operators']];
            }
        }
        $lineP = implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $ptsP));
        $lineO = implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $ptsO));
        $lastX = $ptsP ? end($ptsP)[0] : $padL;
        $areaP = $padL . ',' . $baseY . ' ' . $lineP . ' ' . $lastX . ',' . $baseY;
        $areaO = $padL . ',' . $baseY . ' ' . $lineO . ' ' . $lastX . ',' . $baseY;
        $labelStep = $n <= 14 ? 1 : 3;
        $hitW = $n > 1 ? round($cw / ($n - 1), 1) : 120;
        ?>
        <div style="position:relative" id="adminGrowthChartWrap">
            <svg class="chart-svg" viewBox="0 0 <?= $w ?> <?= $h ?>" role="img" aria-label="Passengers vs Operators from <?= e($dateRangeLabel) ?>">
                <?php for ($g = 0; $g <= 4; $g++):
                    $gy = $padT + ($g / 4) * $ch;
                    $gv = (int) round($maxVal * (1 - $g / 4)); ?>
                    <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $w - $padR ?>" y2="<?= $gy ?>" stroke="<?= $g === 4 ? '#cbd5e1' : '#edf2ef' ?>" stroke-width="1"/>
                    <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="10" fill="#64748b"><?= $gv ?></text>
                <?php endfor; ?>

                <?php if ($todayX !== null): ?>
                    <line x1="<?= $todayX ?>" y1="<?= $padT ?>" x2="<?= $todayX ?>" y2="<?= $baseY ?>" stroke="#14966e" stroke-width="1" stroke-dasharray="3,3" opacity="0.45"/>
                <?php endif; ?>

                <?php if (count($ptsP) > 1): ?>
                    <polygon points="<?= $areaP ?>" fill="rgba(20, 150, 110, 0.13)"/>
                    <polygon points="<?= $areaO ?>" fill="rgba(245, 158, 11, 0.13)"/>
                    <polyline fill="none" stroke="#14966e" stroke-width="2.6" stroke-linejoin="round" points="<?= $lineP ?>"/>
                    <polyline fill="none" stroke="#f59e0b" stroke-width="2.6" stroke-linejoin="round" points="<?= $lineO ?>"/>
                <?php endif; ?>

                <?php foreach ($allX as $i => $ax):
                    $showLabel = ($labelStep === 1) || ($i % $labelStep === 0) || ($i === $n - 1) || $ax[3];
                    if ($labelStep > 1 && !$ax[3] && $i === $n - 2 && (($n - 1) % $labelStep !== 0)) {
                        $showLabel = false;
                    }
                    ?>
                    <line x1="<?= $ax[0] ?>" y1="<?= $baseY ?>" x2="<?= $ax[0] ?>" y2="<?= $baseY + 4 ?>" stroke="<?= $ax[3] ? '#14966e' : '#cbd5e1' ?>" stroke-width="1"/>
                    <?php if ($showLabel): ?>
                        <text x="<?= $ax[0] ?>" y="<?= $baseY + 18 ?>" text-anchor="middle" font-size="9.5"
                              font-weight="<?= $ax[3] ? '700' : '500' ?>"
                              fill="<?= $ax[3] ? '#0f5c42' : ($ax[4] ? '#94a3b8' : '#64748b') ?>"><?= e($ax[1]) ?></text>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php foreach ($ptsP as $i => $p):
                    $o = $ptsO[$i]; ?>
                    <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>" r="<?= $p[5] ? '4.5' : '3.5' ?>" fill="#14966e" stroke="#fff" stroke-width="1.3">
                        <title><?= e($p[4]) ?> · Passengers: <?= $p[3] ?>, Operators: <?= $o[3] ?></title>
                    </circle>
                    <circle cx="<?= $o[0] ?>" cy="<?= $o[1] ?>" r="<?= $o[5] ? '4.5' : '3.5' ?>" fill="#f59e0b" stroke="#fff" stroke-width="1.3">
                        <title><?= e($o[4]) ?> · Operators: <?= $o[3] ?>, Passengers: <?= $p[3] ?></title>
                    </circle>
                    <rect x="<?= round($p[0] - $hitW / 2, 1) ?>" y="<?= $padT ?>"
                          width="<?= $hitW ?>" height="<?= $ch ?>"
                          fill="transparent" style="cursor:pointer"
                          data-chart-tip="<?= e($p[4] . ($p[5] ? ' (Today)' : '')) ?>"
                          data-pax="<?= $p[3] ?>" data-op="<?= $o[3] ?>"
                          data-new-pax="<?= $p[6] ?>" data-new-op="<?= $o[6] ?>"/>
                <?php endforeach; ?>
            </svg>
            <div id="adminGrowthTip" style="display:none;position:absolute;pointer-events:none;background:#0f172a;color:#fff;padding:7px 11px;border-radius:8px;font-size:.76rem;line-height:1.45;box-shadow:0 8px 20px rgba(15,23,42,.22);z-index:10;white-space:nowrap"></div>
        </div>
        <script>
        (function(){
            var wrap = document.getElementById('adminGrowthChartWrap');
            var tip  = document.getElementById('adminGrowthTip');
            if (!wrap || !tip) return;
            wrap.querySelectorAll('[data-chart-tip]').forEach(function(el){
                el.addEventListener('mouseenter', function(){
                    var np = parseInt(el.getAttribute('data-new-pax') || '0', 10);
                    var no = parseInt(el.getAttribute('data-new-op') || '0', 10);
                    tip.innerHTML = '<div style="font-weight:700;margin-bottom:2px">' + el.getAttribute('data-chart-tip') + '</div>' +
                        '<div style="color:#6ee7b7">● Passengers: <strong>' + el.getAttribute('data-pax') + '</strong>' + (np > 0 ? ' <span style="opacity:.8">(+' + np + ' new)</span>' : '') + '</div>' +
                        '<div style="color:#fcd34d">● Operators: <strong>' + el.getAttribute('data-op') + '</strong>' + (no > 0 ? ' <span style="opacity:.8">(+' + no + ' new)</span>' : '') + '</div>';
                    tip.style.display = 'block';
                });
                el.addEventListener('mousemove', function(ev){
                    var r = wrap.getBoundingClientRect();
                    var left = ev.clientX - r.left + 12;
                    if (left + tip.offsetWidth > r.width - 8) left = ev.clientX - r.left - tip.offsetWidth - 12;
                    tip.style.left = Math.max(4, left) + 'px';
                    tip.style.top  = Math.max(4, ev.clientY - r.top - tip.offsetHeight - 10) + 'px';
                });
                el.addEventListener('mouseleave', function(){ tip.style.display = 'none'; });
            });
        })();
        </script>
    </div>

    <!-- Passenger vs Operator Distribution Donut -->
    <?php
    $roleSum = max(1, $stats['passengers'] + $stats['operators']);
    $paxPct  = (int) round(($stats['passengers'] / $roleSum) * 100);
    $opPct   = 100 - $paxPct;
    $circ    = 2 * M_PI * 52;
    $paxDash = round(($stats['passengers'] / $roleSum) * $circ, 2);
    $opDash  = round($circ - $paxDash, 2);
    ?>
    <div class="card" style="margin-bottom:0;display:flex;flex-direction:column;justify-content:space-between">
        <div class="widget-head" style="margin-bottom:8px">
            <h2><i class="fa-solid fa-chart-pie" style="color:var(--brand);margin-right:6px"></i> Role Breakdown</h2>
        </div>
        <div style="display:flex;align-items:center;justify-content:center;margin:6px 0 12px">
            <svg width="144" height="144" viewBox="0 0 144 144" role="img" aria-label="Passenger vs Operator ratio">
                <circle cx="72" cy="72" r="52" fill="none" stroke="#eef3f0" stroke-width="18"/>
                <circle cx="72" cy="72" r="52" fill="none" stroke="#14966e" stroke-width="18"
                        stroke-dasharray="<?= $paxDash ?> <?= $circ ?>" transform="rotate(-90 72 72)"/>
                <circle cx="72" cy="72" r="52" fill="none" stroke="#f59e0b" stroke-width="18"
                        stroke-dasharray="<?= $opDash ?> <?= $circ ?>" stroke-dashoffset="-<?= $paxDash ?>" transform="rotate(-90 72 72)"/>
                <text x="72" y="70" text-anchor="middle" font-size="22" font-weight="800" fill="#12261d"><?= $stats['passengers'] + $stats['operators'] ?></text>
                <text x="72" y="85" text-anchor="middle" font-size="8.5" font-weight="700" fill="#64748b" letter-spacing=".4">ACCOUNTS</text>
            </svg>
        </div>
        <div class="stack" style="gap:8px">
            <div class="row between" style="padding:8px 11px;border-radius:10px;background:#eef8f3;font-size:.84rem">
                <span style="font-weight:700;color:#0f5c42"><i class="fa-solid fa-user" style="margin-right:6px"></i>Passengers</span>
                <strong><?= $stats['passengers'] ?> <small class="muted">(<?= $paxPct ?>%)</small></strong>
            </div>
            <div class="row between" style="padding:8px 11px;border-radius:10px;background:#fffbeb;font-size:.84rem">
                <span style="font-weight:700;color:#b45309"><i class="fa-solid fa-bus" style="margin-right:6px"></i>Yatayat Operators</span>
                <strong><?= $stats['operators'] ?> <small class="muted">(<?= $opPct ?>%)</small></strong>
            </div>
        </div>
    </div>
</section>

<!-- Row 2: Recent Contact Messages -->
<section>
    <div class="card" style="margin-bottom:0">
        <div class="widget-head">
            <h2>Recent Contact Messages</h2>
            <a href="<?= e(url('admin/messages.php')) ?>">View all →</a>
        </div>
        <?php if (!$recentMessages): ?>
            <p class="muted">No contact messages yet.</p>
        <?php else: ?>
            <ul class="gx-list">
                <?php foreach ($recentMessages as $m):
                    $ini = mb_strtoupper(mb_substr((string) $m['full_name'], 0, 2)); ?>
                    <li>
                        <span class="gx-av"><?= e($ini) ?></span>
                        <div class="gx-list-mid">
                            <strong><?= e($m['full_name']) ?></strong>
                            <small><?= e($m['subject']) ?> · <?= e(time_ago($m['created_at'])) ?></small>
                        </div>
                        <div class="gx-list-end">
                            <span class="badge <?= $m['is_read'] ? 'badge-expired' : 'badge-approved' ?>"><?= $m['is_read'] ? 'Read' : 'New' ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
