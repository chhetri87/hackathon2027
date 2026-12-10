<?php
/**
 * Printable Payment Bill & Receipt for paid / advance-paid Vehicle Rental requests.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user  = require_login('passenger');
$reqId = input_int('id');

$rq = db_one(
    "SELECT rr.*, o.organization_name, o.registration_number AS op_reg, o.address AS op_address, o.contact_phone AS op_phone,
            rv.rate_per_day, rv.rate_per_hour
     FROM rental_requests rr
     LEFT JOIN operators o ON o.id = rr.operator_id
     LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
     WHERE rr.id = ? AND rr.passenger_id = ?",
    [$reqId, $user['id']]
);

if (!$rq || !in_array($rq['payment_status'] ?? 'unpaid', ['paid', 'partial'], true)) {
    http_response_code(404);
    render_error('Rental bill not available', 'A payment bill is generated once your Advance or Full payment is completed.');
}

$rD = (int) ($rq['days'] ?? 0);
$rH = (int) ($rq['hours'] ?? 0);
if ($rD === 0 && $rH === 0) {
    $rD = max(1, (int) ($rq['duration_value'] ?? 1));
}
$dp = [];
if ($rD > 0) $dp[] = $rD . ' day' . ($rD > 1 ? 's' : '');
if ($rH > 0) $dp[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
$durDisplay = implode(', ', $dp);

$totalAmt  = (float) $rq['total_amount'];
$paidAmt   = (float) $rq['paid_amount'];
$remAmt    = max(0, round($totalAmt - $paidAmt, 2));
$isFull    = ($rq['payment_status'] === 'paid');
$payMethod = strtoupper((string) ($rq['payment_method'] ?: 'KHALTI'));
$billNo    = 'INV-RENT-' . (int) $rq['id'];
$paidAt    = $rq['paid_at'] ?: $rq['created_at'];

$pageTitle      = 'Rental Bill ' . $billNo;
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="no-print row between" style="margin-bottom:14px;flex-wrap:wrap;gap:8px">
    <a class="btn btn-sm" href="<?= e(url('rentals.php#my-rental-requests')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to Rental Services</a>
</div>

<article class="card" style="max-width:780px;margin:0 auto;padding:0;overflow:hidden;border:1px solid #d1e7dd">
    <div style="background:linear-gradient(135deg,#0f5c41,#1a7a58);color:#fff;padding:22px 28px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px">
        <div class="row" style="gap:12px">
            <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>" style="height:40px;width:auto;max-width:155px;object-fit:contain;background:rgba(255,255,255,.96);padding:4px 10px;border-radius:8px;display:block">
            <div>
                <div style="font-size:1.1rem;font-weight:800;letter-spacing:-.01em">Rental Payment Bill &amp; Receipt</div>
                <div style="font-size:.82rem;opacity:.9"><?= e($rq['organization_name'] ?: 'Gantabya Partner') ?></div>
            </div>
        </div>
        <div style="text-align:right">
            <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.08em;opacity:.85">Bill Number</div>
            <div style="font-size:1.15rem;font-weight:800;font-family:monospace"><?= e($billNo) ?></div>
            <span style="display:inline-block;margin-top:4px;padding:2px 10px;border-radius:999px;font-size:.72rem;font-weight:700;background:<?= $isFull ? '#dcfce7' : '#e0f2fe' ?>;color:<?= $isFull ? '#166534' : '#0369a1' ?>">
                <?= $isFull ? 'FULL PAID · ' . e($payMethod) : 'ADVANCE PAID (25%) · ' . e($payMethod) ?>
            </span>
        </div>
    </div>

    <div style="padding:24px 28px">
        <div class="grid grid-2" style="margin-bottom:20px">
            <div class="summary-box" style="margin:0">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-weight:700;margin-bottom:6px">Billed To (Passenger)</div>
                <strong style="display:block;font-size:1rem"><?= e($rq['full_name']) ?></strong>
                <div class="muted" style="font-size:.86rem"><?= e($rq['phone']) ?></div>
                <div class="muted" style="font-size:.86rem"><?= e($user['email']) ?></div>
            </div>
            <div class="summary-box" style="margin:0">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-weight:700;margin-bottom:6px">Issued By (Operator)</div>
                <strong style="display:block;font-size:1rem"><?= e($rq['organization_name'] ?: 'Gantabya Partner') ?></strong>
                <?php if (!empty($rq['op_reg']) || !empty($rq['op_phone'])): ?>
                    <div class="muted" style="font-size:.86rem"><?= !empty($rq['op_reg']) ? 'Reg: ' . e($rq['op_reg']) . ' · ' : '' ?><?= e($rq['op_phone'] ?? '') ?></div>
                <?php endif; ?>
                <?php if (!empty($rq['op_address'])): ?>
                    <div class="muted" style="font-size:.86rem"><?= e($rq['op_address']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-3" style="margin-bottom:20px;font-size:.86rem">
            <div><span class="muted">Rental Ref:</span><br><strong class="ref">RENT-<?= (int) $rq['id'] ?></strong></div>
            <div><span class="muted">Payment Date:</span><br><strong><?= e(fmt_datetime($paidAt)) ?></strong></div>
            <div><span class="muted">Transaction Ref:</span><br><strong><?= e($rq['payment_ref'] ?: '—') ?></strong></div>
        </div>

        <table class="table" style="margin-bottom:18px">
            <thead>
                <tr>
                    <th>Vehicle &amp; Rental Trip Details</th>
                    <th>Driver Mode</th>
                    <th>Duration</th>
                    <th style="text-align:right">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $rDisc = (float) ($rq['discount_amount'] ?? 0);
                $rSub  = (float) ($rq['subtotal_amount'] ?? 0);
                if ($rSub <= 0) {
                    $rSub = $totalAmt + $rDisc;
                }
                ?>
                <tr>
                    <td>
                        <strong><?= e($rq['vehicle_type']) ?></strong><br>
                        <small class="muted">Route: <?= e($rq['pickup']) ?> → <?= e($rq['destination']) ?></small><br>
                        <small class="muted">Start Date: <?= e(fmt_date($rq['travel_date'])) ?></small>
                        <?php if (!empty($rq['notes'])): ?>
                            <br><small class="muted">Notes: <?= e($rq['notes']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><span class="tag"><?= e(($rq['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver') ?></span></td>
                    <td><strong><?= e($durDisplay) ?></strong></td>
                    <td style="text-align:right"><strong><?= e(npr($rSub)) ?></strong></td>
                </tr>
                <?php if ($rDisc > 0): ?>
                <tr>
                    <td colspan="3" style="text-align:right;color:#15803d;font-weight:600">
                        <i class="fa-solid fa-tags"></i> Promo Discount (<?= e($rq['promo_code'] ?: 'OFFER') ?>)
                    </td>
                    <td style="text-align:right;color:#15803d;font-weight:700">- <?= e(npr($rDisc)) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align:right;font-weight:600">Total Rental Cost</td>
                    <td style="text-align:right;font-weight:700"><?= e(npr($totalAmt)) ?></td>
                </tr>
                <tr>
                    <td colspan="3" style="text-align:right;font-weight:700;color:#15803d">Amount Paid via <?= e($payMethod) ?></td>
                    <td style="text-align:right;font-weight:800;font-size:1.1rem;color:#15803d"><?= e(npr($paidAmt)) ?></td>
                </tr>
                <tr>
                    <td colspan="3" style="text-align:right;font-weight:600;color:<?= $remAmt > 0 ? '#b45309' : '#64748b' ?>">Remaining Balance (Due on Trip Day)</td>
                    <td style="text-align:right;font-weight:700;color:<?= $remAmt > 0 ? '#b45309' : '#64748b' ?>"><?= e(npr($remAmt)) ?></td>
                </tr>
            </tfoot>
        </table>

        <div class="muted" style="font-size:.8rem;border-top:1px solid var(--line);padding-top:12px">
            This is a computer-generated rental payment receipt from <?= e(setting('site_name', APP_NAME)) ?> for <?= e($rq['organization_name'] ?: 'the operator') ?>. Show this receipt to the operator at vehicle pickup.
        </div>
    </div>
</article>

<div class="no-print row" style="justify-content:center;gap:12px;margin-top:18px;flex-wrap:wrap">
    <button class="btn btn-primary" type="button" data-print><i class="fa-solid fa-print"></i> Print / Download Bill PDF</button>
    <a class="btn" href="<?= e(url('rentals.php#my-rental-requests')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to Rentals</a>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
