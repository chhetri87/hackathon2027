<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_login('admin');
expire_vehicle_subscriptions();

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $subId  = input_int('sub_id');

    $sub = db_one(
        "SELECT s.*, o.organization_name, o.user_id AS op_user_id
         FROM operator_vehicle_subscriptions s
         JOIN operators o ON o.id = s.operator_id
         WHERE s.id = ?",
        [$subId]
    );

    if ($sub && $sub['payment_status'] === 'paid') {
        $curSt  = $sub['approval_status'] ?? 'pending';
        $modKey = $sub['module_type'] ?? 'vehicle';
        $modInf = OPERATOR_PACKAGE_MODULES[$modKey] ?? OPERATOR_PACKAGE_MODULES['vehicle'];
        if (($action === 'approve' && $curSt === 'pending') || ($action === 'reactivate' && in_array($curSt, ['expired', 'rejected'], true))) {
            $validFrom  = now();
            $validUntil = date('Y-m-d H:i:s', strtotime('+30 days'));
            db_exec(
                "UPDATE operator_vehicle_subscriptions
                 SET approval_status = 'approved', reviewed_by = ?, reviewed_at = ?, valid_from = ?, valid_until = ?
                 WHERE id = ?",
                [$admin['id'], now(), $validFrom, $validUntil, $subId]
            );
            $verb = $action === 'reactivate' ? 'Reactivated' : 'Approved';
            notify((int) $sub['op_user_id'], "Monthly Package {$verb}!",
                "SuperAdmin {$verb} your +{$sub['slots_added']} {$modInf['label']} monthly slot package (" . npr((float) $sub['amount']) . "). Active until " . fmt_date($validUntil) . '.',
                $modInf['url']);
            audit('vehicle_package_' . $action, 'subscription', $subId, "{$sub['organization_name']} — {$modInf['label']} (+{$sub['slots_added']} slot(s) till {$validUntil})");
            flash('success', "{$verb} +{$sub['slots_added']} {$modInf['label']} slot(s) for {$sub['organization_name']} (valid 30 days).");
        } elseif ($action === 'reject' && $curSt === 'pending') {
            db_exec(
                "UPDATE operator_vehicle_subscriptions
                 SET approval_status = 'rejected', reviewed_by = ?, reviewed_at = ?
                 WHERE id = ?",
                [$admin['id'], now(), $subId]
            );
            notify((int) $sub['op_user_id'], 'Monthly Package Rejected',
                "Your +{$sub['slots_added']} {$modInf['label']} monthly package request (" . npr((float) $sub['amount']) . ") was declined by SuperAdmin. Please contact support for assistance.",
                'operator/vehicle_slot_payment.php?module=' . urlencode($modKey));
            audit('vehicle_package_rejected', 'subscription', $subId, "{$sub['organization_name']} — {$modInf['label']}");
            flash('warn', "Rejected {$modInf['label']} package request for {$sub['organization_name']}.");
        } elseif ($action === 'terminate' && $curSt === 'approved') {
            db_exec(
                "UPDATE operator_vehicle_subscriptions
                 SET approval_status = 'expired', valid_until = ?, reviewed_by = ?, reviewed_at = ?
                 WHERE id = ?",
                [now(), $admin['id'], now(), $subId]
            );
            notify((int) $sub['op_user_id'], 'Monthly Package Terminated',
                "Your {$modInf['label']} monthly package (+{$sub['slots_added']} slot(s)) has been terminated. Please renew/reactivate to continue using extra slots.",
                'operator/vehicle_slot_payment.php?module=' . urlencode($modKey));
            audit('vehicle_package_terminated', 'subscription', $subId, "{$sub['organization_name']} — {$modInf['label']}");
            flash('warn', "Terminated {$modInf['label']} package for {$sub['organization_name']}. Operator must reactivate/renew.");
        }
    }
    redirect('admin/packages.php');
}

$modFilter = input('module', 'all');
if (!in_array($modFilter, ['all', 'vehicle', 'rental', 'route'], true)) {
    $modFilter = 'all';
}

$allRows = db_all(
    "SELECT s.*, o.organization_name, o.contact_phone
     FROM operator_vehicle_subscriptions s
     JOIN operators o ON o.id = s.operator_id
     WHERE s.payment_status = 'paid'
     ORDER BY FIELD(s.approval_status, 'pending', 'approved', 'expired', 'rejected'), s.created_at DESC
     LIMIT 150"
);

$modCounts = ['all' => count($allRows), 'vehicle' => 0, 'rental' => 0, 'route' => 0];
$modSlots  = ['vehicle' => 0, 'rental' => 0, 'route' => 0];
foreach ($allRows as $ar) {
    $mk = $ar['module_type'] ?? 'vehicle';
    if (!isset($modCounts[$mk])) $mk = 'vehicle';
    $modCounts[$mk]++;
    if (($ar['approval_status'] ?? '') === 'approved') {
        $modSlots[$mk] += (int) $ar['slots_added'];
    }
}

$rows = $modFilter === 'all'
    ? $allRows
    : array_values(array_filter($allRows, fn($r) => ($r['module_type'] ?? 'vehicle') === $modFilter));

// Live slot overview per approved operator (Vehicles, Rentals, Routes)
$opOverview = [];
foreach (db_all("SELECT id, organization_name, contact_phone FROM operators WHERE verification_status = 'approved' ORDER BY organization_name ASC") as $opRow) {
    $oid = (int) $opRow['id'];
    $opOverview[] = [
        'name'    => $opRow['organization_name'],
        'phone'   => $opRow['contact_phone'],
        'vehicle' => operator_module_quota($oid, 'vehicle'),
        'rental'  => operator_module_quota($oid, 'rental'),
        'route'   => operator_module_quota($oid, 'route'),
    ];
}

$pageTitle  = 'Operator Slot Packages';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-crown"></i> <span>/</span> <span>Slot Packages</span></div>
    <h1>Purchased Operator Slot Packages</h1>
    <p>Review and manage monthly slot packages (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month per extra Vehicle, Rental, or Route) purchased by Yatayat operators via Khalti.</p>
</div>

<!-- Purchased Slot Category Summary -->
<section class="gx-kpi-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:20px">
    <a class="gx-kpi emerald" href="<?= e(url('admin/packages.php?module=vehicle')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Vehicle Slots Purchased</div>
            <div class="gx-kpi-num"><?= $modCounts['vehicle'] ?></div>
            <div class="gx-kpi-sub"><?= $modSlots['vehicle'] ?> active paid slot<?= $modSlots['vehicle'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-bus"></i></div>
    </a>
    <a class="gx-kpi teal" href="<?= e(url('admin/packages.php?module=rental')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Rental Slots Purchased</div>
            <div class="gx-kpi-num"><?= $modCounts['rental'] ?></div>
            <div class="gx-kpi-sub"><?= $modSlots['rental'] ?> active paid slot<?= $modSlots['rental'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-key"></i></div>
    </a>
    <a class="gx-kpi amber" href="<?= e(url('admin/packages.php?module=route')) ?>" style="text-decoration:none;color:#fff">
        <div>
            <div class="gx-kpi-lbl">Route Slots Purchased</div>
            <div class="gx-kpi-num"><?= $modCounts['route'] ?></div>
            <div class="gx-kpi-sub"><?= $modSlots['route'] ?> active paid slot<?= $modSlots['route'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="gx-kpi-ic" aria-hidden="true"><i class="fa-solid fa-route"></i></div>
    </a>
</section>

<section class="card" style="margin-bottom:20px">
    <div class="row between" style="flex-wrap:wrap;gap:12px;margin-bottom:14px;align-items:center">
        <h2 style="margin:0">Purchased Slot Requests (<?= count($rows) ?>)</h2>
        <div class="row" style="gap:6px;flex-wrap:wrap">
            <?php foreach (['all' => 'All', 'vehicle' => 'Vehicles', 'rental' => 'Rentals', 'route' => 'Routes'] as $fk => $fl): ?>
                <a class="btn btn-sm <?= $modFilter === $fk ? 'btn-primary' : 'btn-ghost' ?>"
                   href="<?= e(url('admin/packages.php?module=' . $fk)) ?>">
                    <?= $fl ?> (<?= $modCounts[$fk] ?>)
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$rows): ?>
        <div class="empty" style="padding:32px 12px">
            <i class="fa-solid fa-crown" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
            <p style="margin:0;font-weight:600">No purchased <?= $modFilter === 'all' ? 'vehicle, rental, or route' : e($modFilter) ?> slot packages yet.</p>
            <small class="muted">When an operator buys an extra slot (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month via Khalti), it will appear here for approval.</small>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Operator</th>
                        <th>Slot Category</th>
                        <th>Khalti Payment</th>
                        <th>Approval Status</th>
                        <th>Validity</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $appSt = $r['approval_status'] ?? 'pending';
                    $mk = $r['module_type'] ?? 'vehicle';
                    $rm = OPERATOR_PACKAGE_MODULES[$mk] ?? OPERATOR_PACKAGE_MODULES['vehicle'];
                    $mIcon = $mk === 'rental' ? 'fa-key' : ($mk === 'route' ? 'fa-route' : 'fa-bus');
                    $mBg   = $mk === 'rental' ? '#e0f2fe;color:#0369a1' : ($mk === 'route' ? '#fef3c7;color:#b45309' : '#eef7f2;color:#0f5c42');
                ?>
                    <tr>
                        <td>
                            <strong><?= e($r['organization_name']) ?></strong><br>
                            <small class="muted"><?= e($r['contact_phone']) ?></small>
                        </td>
                        <td>
                            <span class="tag" style="font-size:.74rem;background:<?= $mBg ?>;font-weight:700;margin-bottom:4px;display:inline-flex;align-items:center;gap:5px">
                                <i class="fa-solid <?= $mIcon ?>"></i> <?= e($rm['label']) ?>
                            </span><br>
                            <strong>+<?= (int) $r['slots_added'] ?> Slot<?= (int) $r['slots_added'] > 1 ? 's' : '' ?></strong> · <small class="muted">30-day monthly</small>
                        </td>
                        <td>
                            <strong><?= e(npr((float) $r['amount'])) ?></strong> <span class="badge badge-ok" style="font-size:.7rem">Paid</span><br>
                            <?php if (!empty($r['payment_ref'])): ?>
                                <small class="muted" style="font-family:ui-monospace,monospace">Ref: <?= e($r['payment_ref']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($appSt === 'expired'): ?>
                                <span class="badge badge-muted">Auto-Terminated</span>
                            <?php else: ?>
                                <?= status_badge($appSt) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($appSt === 'approved' && !empty($r['valid_until'])):
                                $daysLeft = max(0, (int) ceil((strtotime($r['valid_until']) - time()) / 86400));
                            ?>
                                Until <strong><?= e(fmt_date($r['valid_until'])) ?></strong><br>
                                <small style="color:var(--brand);font-weight:600"><?= $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?> left (auto-terminates)</small>
                            <?php elseif ($appSt === 'expired'): ?>
                                <span class="muted">Ended <?= !empty($r['valid_until']) ? e(fmt_date($r['valid_until'])) : '' ?></span>
                            <?php else: ?>
                                <span class="muted">Starts on approval</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($appSt === 'pending'): ?>
                                <div class="row" style="gap:6px;flex-wrap:nowrap">
                                    <form method="post" style="margin:0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="sub_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-ok"><i class="fa-solid fa-check"></i> Approve</button>
                                    </form>
                                    <form method="post" style="margin:0" data-confirm="Reject this paid package request?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="sub_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                                    </form>
                                </div>
                            <?php elseif ($appSt === 'approved'): ?>
                                <form method="post" style="margin:0" data-confirm="Terminate this active package now? Operator will need to reactivate.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="terminate">
                                    <input type="hidden" name="sub_id" value="<?= (int) $r['id'] ?>">
                                    <button type="submit" class="btn btn-sm" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca"><i class="fa-solid fa-power-off"></i> Terminate</button>
                                </form>
                            <?php elseif (in_array($appSt, ['expired', 'rejected'], true)): ?>
                                <form method="post" style="margin:0" data-confirm="Reactivate this package for another 30 days?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reactivate">
                                    <input type="hidden" name="sub_id" value="<?= (int) $r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-primary"><i class="fa-solid fa-rotate-right"></i> Reactivate (30d)</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Live Operator Slot Usage & Purchased Capacity Overview -->
<?php if ($opOverview): ?>
<section class="card">
    <h2 style="margin-top:0">Operator Slot Capacity Overview</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Operator</th>
                    <th><i class="fa-solid fa-bus"></i> Vehicles</th>
                    <th><i class="fa-solid fa-key"></i> Rentals</th>
                    <th><i class="fa-solid fa-route"></i> Routes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($opOverview as $ov): ?>
                <tr>
                    <td>
                        <strong><?= e($ov['name']) ?></strong><br>
                        <small class="muted"><?= e($ov['phone']) ?></small>
                    </td>
                    <?php foreach (['vehicle', 'rental', 'route'] as $mk): $q = $ov[$mk]; ?>
                        <td>
                            <strong><?= $q['used'] ?> / <?= $q['max_allowed'] ?></strong> used<br>
                            <small class="muted">
                                <?= $q['free_limit'] ?> Free<?= $q['paid_slots'] > 0 ? (' + <strong style="color:#0f5c42">' . $q['paid_slots'] . ' Paid</strong>') : '' ?>
                                <?php if (!empty($q['pending_approval'])): ?>
                                    · <span style="color:#b45309;font-weight:700"><?= (int) $q['pending_approval'] ?> pending</span>
                                <?php endif; ?>
                            </small>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
