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

$rows = db_all(
    "SELECT s.*, o.organization_name, o.contact_phone
     FROM operator_vehicle_subscriptions s
     JOIN operators o ON o.id = s.operator_id
     WHERE s.payment_status = 'paid'
     ORDER BY FIELD(s.approval_status, 'pending', 'approved', 'expired', 'rejected'), s.created_at DESC
     LIMIT 100"
);

$pageTitle  = 'Vehicle Packages';
$adminShell = true;
require __DIR__ . '/../includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-crown"></i> <span>/</span> <span>Vehicle Packages</span></div>
    <h1>Monthly Vehicle Package Approvals</h1>
    <p>Review paid Khalti monthly package requests (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month per extra vehicle or rental) from Yatayat operators and approve them to unlock slots.</p>
</div>

<section class="card">
    <h2 style="margin-top:0">Paid Package Requests (<?= count($rows) ?>)</h2>
    <?php if (!$rows): ?>
        <div class="empty" style="padding:36px 12px">
            <i class="fa-solid fa-crown" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
            <p style="margin:0">No paid monthly vehicle package requests yet.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Operator</th>
                        <th>Package</th>
                        <th>Khalti Payment</th>
                        <th>Approval Status</th>
                        <th>Validity</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $appSt = $r['approval_status'] ?? 'pending';
                ?>
                    <tr>
                        <td>
                            <strong><?= e($r['organization_name']) ?></strong><br>
                            <small class="muted"><?= e($r['contact_phone']) ?></small>
                        </td>
                        <td>
                            <?php $rm = OPERATOR_PACKAGE_MODULES[$r['module_type'] ?? 'vehicle'] ?? OPERATOR_PACKAGE_MODULES['vehicle']; ?>
                            <span class="tag" style="font-size:.72rem;background:#eef7f2;color:#0f5c42;margin-bottom:4px;display:inline-block"><?= e($rm['label']) ?></span><br>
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
<?php require __DIR__ . '/../includes/footer.php'; ?>
