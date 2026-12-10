<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/qrcode.php';

$user = require_login('passenger');
$id   = input_int('id');

$rq = db_one(
    "SELECT rr.*, o.organization_name, o.contact_phone AS operator_phone, rv.rate_per_day
     FROM rental_requests rr
     LEFT JOIN operators o ON o.id = rr.operator_id
     LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
     WHERE rr.id = ? AND rr.passenger_id = ?",
    [$id, $user['id']]
);

if (!$rq) {
    http_response_code(404);
    render_error('Rental ticket not found', 'This rental booking does not exist or does not belong to your account.');
}

$refCode  = 'RNT-' . str_pad((string) $rq['id'], 4, '0', STR_PAD_LEFT);
$rD       = (int) ($rq['days'] ?? 0);
$rH       = (int) ($rq['hours'] ?? 0);
if ($rD === 0 && $rH === 0) {
    $rD = max(1, (int) ($rq['duration_value'] ?? 1));
}
$durParts = [];
if ($rD > 0) $durParts[] = $rD . ' day' . ($rD > 1 ? 's' : '');
if ($rH > 0) $durParts[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
$durDisplay = implode(', ', $durParts);

$totalAmt  = (float) ($rq['total_amount'] > 0 ? $rq['total_amount'] : ($rD * (int) ($rq['rate_per_day'] ?? 0)));
$paidAmt   = (float) ($rq['paid_amount'] ?? 0);
$remAmt    = max(0.0, round($totalAmt - $paidAmt, 2));
$pSt       = $rq['payment_status'] ?? 'unpaid';
$driveTxt  = ($rq['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver';
$payLabel  = $pSt === 'paid' ? 'Full Paid' : ($pSt === 'partial' ? ('Advance Paid (' . npr($paidAmt) . ')') : 'Unpaid');

$qrPayload = absolute_url('rental_bill.php?id=' . (int) $rq['id'] . '&ref=' . $refCode);
$qrSvg     = QrCode::svg($qrPayload, 175);
$qrPngUri  = 'data:image/png;base64,' . base64_encode(QrCode::png($qrPayload, 8));

$pageTitle      = 'Rental Ticket ' . $refCode;
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="no-print row between" style="margin-bottom:16px;flex-wrap:wrap;gap:10px;align-items:center">
    <a class="btn btn-sm" href="<?= e(url('my_bookings.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to My Bookings</a>
    <?php if ($pSt === 'partial' && $remAmt > 0): ?>
        <a class="btn btn-sm btn-primary" href="<?= e(url('rental_payment.php?id=' . (int) $rq['id'] . '&mode=remaining')) ?>" style="text-decoration:none"><i class="fa-solid fa-wallet"></i> Pay Remaining (<?= e(npr($remAmt)) ?>) →</a>
    <?php elseif ($pSt === 'unpaid'): ?>
        <a class="btn btn-sm btn-primary" href="<?= e(url('rental_payment.php?id=' . (int) $rq['id'])) ?>" style="text-decoration:none"><i class="fa-solid fa-wallet"></i> Pay Now →</a>
    <?php endif; ?>
</div>

<article class="ticket">
    <div class="ticket-head">
        <div class="row" style="gap:12px">
            <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>" style="height:38px;width:auto;max-width:150px;object-fit:contain;background:rgba(255,255,255,.95);padding:4px 10px;border-radius:8px;display:block">
            <div>
                <strong style="font-size:1.05rem">Rental e-Ticket</strong><br>
                <small><?= e($rq['organization_name'] ?: 'Gantabya Partner') ?></small>
            </div>
        </div>
        <div style="text-align:right">
            <small>Rental Reference</small><br>
            <span class="ref"><strong><?= e($refCode) ?></strong></span>
        </div>
    </div>
    <div class="ticket-body">
        <dl>
            <dt>Vehicle</dt><dd><strong><?= e($rq['vehicle_type']) ?></strong></dd>
            <dt>Driver Option</dt><dd><span class="tag"><?= e($driveTxt) ?></span></dd>
            <dt>Route</dt><dd><?= e($rq['pickup']) ?> → <?= e($rq['destination']) ?></dd>
            <dt>Start Date</dt><dd><?= e(fmt_date($rq['travel_date'])) ?></dd>
            <dt>Duration</dt><dd><?= e($durDisplay) ?></dd>
            <dt>Passenger</dt><dd><?= e($rq['full_name']) ?> · <?= e($rq['phone']) ?></dd>
            <?php if (!empty($rq['promo_code']) && (float) ($rq['discount_amount'] ?? 0) > 0): ?>
                <dt>Promo Applied</dt><dd style="color:#15803d;font-weight:700"><?= e($rq['promo_code']) ?> (-<?= e(npr((float) $rq['discount_amount'])) ?>)</dd>
            <?php endif; ?>
            <dt>Total Fare</dt><dd><strong><?= e(npr($totalAmt)) ?></strong> <span class="hint">(<?= e($payLabel) ?>)</span></dd>
            <?php if ($remAmt > 0 && $pSt === 'partial'): ?>
                <dt>Remaining Due</dt><dd style="color:#b45309;font-weight:700"><?= e(npr($remAmt)) ?></dd>
            <?php endif; ?>
            <dt>Status</dt><dd><?= status_badge($rq['status'] ?? 'pending') ?></dd>
            <?php if (!empty($rq['notes'])): ?>
                <dt>Notes</dt><dd><?= e($rq['notes']) ?></dd>
            <?php endif; ?>
        </dl>
        <div class="qr">
            <?= $qrSvg ?>
            <div class="hint">Show QR at vehicle pickup</div>
        </div>
    </div>
    <div class="ticket-foot">
        Booked <?= e(fmt_datetime($rq['created_at'])) ?>
        <?php if (!empty($rq['operator_phone'])): ?> · Operator contact: <?= e($rq['operator_phone']) ?><?php endif; ?><br>
        Present this digital rental ticket and QR code to the Yatayat operator when picking up your vehicle.
    </div>
</article>

<div class="no-print row" style="justify-content:center;gap:12px;margin-top:18px;flex-wrap:wrap">
    <button class="btn btn-primary" type="button" id="save-rental-jpg"><i class="fa-regular fa-image"></i> Save as JPG</button>
    <?php if (in_array($pSt, ['paid', 'partial'], true)): ?>
        <a class="btn" href="<?= e(url('rental_bill.php?id=' . (int) $rq['id'])) ?>" style="text-decoration:none"><i class="fa-solid fa-file-invoice"></i> View Payment Bill</a>
    <?php endif; ?>
</div>

<script>
(function () {
    var btn = document.getElementById('save-rental-jpg');
    if (!btn) return;
    var data = <?= json_encode([
        'logoUrl'   => site_logo_url(),
        'orgName'   => $rq['organization_name'] ?: 'Gantabya Partner',
        'ref'       => $refCode,
        'vehicle'   => $rq['vehicle_type'],
        'driver'    => $driveTxt,
        'route'     => $rq['pickup'] . ' → ' . $rq['destination'],
        'date'      => fmt_date($rq['travel_date']),
        'duration'  => $durDisplay,
        'passenger' => $rq['full_name'] . ' · ' . $rq['phone'],
        'fare'      => npr($totalAmt) . ' (' . $payLabel . ')',
        'status'    => ucfirst($rq['status'] ?? 'pending'),
        'issued'    => 'Booked ' . fmt_datetime($rq['created_at']) . (!empty($rq['operator_phone']) ? ' · Operator: ' . $rq['operator_phone'] : ''),
        'qrPng'     => $qrPngUri,
    ], JSON_UNESCAPED_UNICODE) ?>;

    function loadImg(src) {
        return new Promise(function (resolve) {
            if (!src) { resolve(null); return; }
            var img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = function () { resolve(img); };
            img.onerror = function () { resolve(null); };
            img.src = src;
        });
    }
    function roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    btn.addEventListener('click', async function () {
        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving JPG...';
        try {
            var W = 1200, H = 740;
            var canvas = document.createElement('canvas');
            canvas.width = W; canvas.height = H;
            var ctx = canvas.getContext('2d');

            ctx.fillStyle = '#f3f7f5';
            ctx.fillRect(0, 0, W, H);

            var cx = 44, cy = 36, cw = W - 88, ch = H - 72;
            ctx.save();
            ctx.shadowColor = 'rgba(15, 34, 24, 0.12)';
            ctx.shadowBlur = 24;
            ctx.shadowOffsetY = 8;
            roundRect(ctx, cx, cy, cw, ch, 24);
            ctx.fillStyle = '#ffffff';
            ctx.fill();
            ctx.restore();

            ctx.save();
            roundRect(ctx, cx, cy, cw, ch, 24);
            ctx.clip();

            var hh = 124;
            ctx.fillStyle = '#0f5c42';
            ctx.fillRect(cx, cy, cw, hh);

            var logoImg = await loadImg(data.logoUrl);
            var textX = cx + 36;
            if (logoImg) {
                var pw = 166, ph = 62, px = cx + 32, py = cy + 31;
                roundRect(ctx, px, py, pw, ph, 12);
                ctx.fillStyle = 'rgba(255,255,255,0.96)';
                ctx.fill();
                var ratio = Math.min((pw - 20) / logoImg.width, (ph - 12) / logoImg.height);
                var lw = logoImg.width * ratio, lh = logoImg.height * ratio;
                ctx.drawImage(logoImg, px + (pw - lw) / 2, py + (ph - lh) / 2, lw, lh);
                textX = px + pw + 22;
            }

            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 28px "Segoe UI", Arial, sans-serif';
            ctx.fillText('Rental e-Ticket', textX, cy + 56);
            ctx.fillStyle = 'rgba(255,255,255,0.88)';
            ctx.font = '500 19px "Segoe UI", Arial, sans-serif';
            ctx.fillText(data.orgName, textX, cy + 88);

            ctx.textAlign = 'right';
            ctx.fillStyle = 'rgba(255,255,255,0.78)';
            ctx.font = '500 16px "Segoe UI", Arial, sans-serif';
            ctx.fillText('RENTAL REF', cx + cw - 36, cy + 48);
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 28px Consolas, "Courier New", monospace';
            ctx.fillText(data.ref, cx + cw - 36, cy + 86);
            ctx.textAlign = 'left';

            var rows = [
                ['Vehicle',   data.vehicle],
                ['Option',    data.driver],
                ['Route',     data.route],
                ['Date',      data.date],
                ['Duration',  data.duration],
                ['Passenger', data.passenger],
                ['Total',     data.fare],
                ['Status',    data.status]
            ];
            var startY = cy + hh + 48;
            rows.forEach(function (pair, i) {
                var y = startY + i * 48;
                ctx.fillStyle = '#64796e';
                ctx.font = '600 18px "Segoe UI", Arial, sans-serif';
                ctx.fillText(pair[0], cx + 40, y);
                ctx.fillStyle = pair[0] === 'Vehicle' ? '#0f5c42' : '#12261d';
                ctx.font = (pair[0] === 'Vehicle' ? 'bold 22px' : '600 19px') + ' "Segoe UI", Arial, sans-serif';
                ctx.fillText(String(pair[1]), cx + 195, y);
            });

            var qrImg = await loadImg(data.qrPng);
            var qrSize = 264, qrX = cx + cw - qrSize - 64, qrY = cy + hh + 56;
            if (qrImg) {
                roundRect(ctx, qrX - 16, qrY - 16, qrSize + 32, qrSize + 32, 16);
                ctx.fillStyle = '#ffffff';
                ctx.fill();
                ctx.strokeStyle = '#dce7e1';
                ctx.lineWidth = 2;
                ctx.stroke();
                ctx.imageSmoothingEnabled = false;
                ctx.drawImage(qrImg, qrX, qrY, qrSize, qrSize);
                ctx.imageSmoothingEnabled = true;
            }
            ctx.textAlign = 'center';
            ctx.fillStyle = '#5c7065';
            ctx.font = '500 16px "Segoe UI", Arial, sans-serif';
            ctx.fillText('Show QR at vehicle pickup', qrX + qrSize / 2, qrY + qrSize + 44);
            ctx.textAlign = 'left';

            var footY = cy + ch - 76;
            ctx.strokeStyle = '#e5eee9';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.moveTo(cx + 36, footY);
            ctx.lineTo(cx + cw - 36, footY);
            ctx.stroke();

            ctx.fillStyle = '#5f7268';
            ctx.font = '500 15px "Segoe UI", Arial, sans-serif';
            ctx.fillText(data.issued, cx + 40, footY + 34);
            ctx.restore();

            var a = document.createElement('a');
            a.download = 'Gantabya-Rental-' + data.ref + '.jpg';
            a.href = canvas.toDataURL('image/jpeg', 0.95);
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        } finally {
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
