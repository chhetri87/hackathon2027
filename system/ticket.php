<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/qrcode.php';
require_once __DIR__ . '/includes/mailer.php';

$user = require_login('passenger');

// Load ALL issued digital tickets for this passenger so they can switch between any of them
$allTickets = db_all(
    "SELECT bk.booking_reference, bk.status, s.travel_date, s.departure_time, r.source, r.destination, o.organization_name
     FROM bookings bk
     JOIN tickets t   ON t.booking_id = bk.id
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.passenger_id = ? AND bk.status IN ('approved','completed')
     ORDER BY bk.created_at DESC",
    [$user['id']]
);

$ref = mb_substr(input('ref'), 0, 20);

if (!$allTickets) {
    $pageTitle = 'Digital Tickets';
    $passengerShell = true;
    require __DIR__ . '/includes/header.php';
    echo '<div class="dash-head"><div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Digital Tickets</span></div><h1>My Digital Tickets</h1></div>';
    echo '<section class="card empty" style="padding:36px 20px"><i class="fa-solid fa-qrcode" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i><p>You do not have any issued digital tickets yet.</p><a class="btn btn-solid-pill" href="' . e(url('search.php')) . '" style="text-decoration:none">Search Vehicles</a></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

if ($ref === '') {
    $pageTitle = 'Digital Tickets';
    $passengerShell = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="dash-head">
        <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Digital Tickets</span></div>
        <h1>Select Digital Ticket</h1>
        <p>Choose one of your confirmed bookings below and click <strong>Get Ticket</strong> to view your QR e-Ticket.</p>
    </div>
    <section class="card" style="max-width:680px">
        <form method="get" action="<?= e(url('ticket.php')) ?>">
            <div class="field">
                <label for="ticketSelect">Your Issued Tickets (<?= count($allTickets) ?>)</label>
                <select id="ticketSelect" name="ref" required>
                    <option value="">— Choose a ticket —</option>
                    <?php foreach ($allTickets as $tk): ?>
                        <option value="<?= e($tk['booking_reference']) ?>">
                            <?= e($tk['booking_reference'] . ' · ' . $tk['source'] . ' → ' . $tk['destination'] . ' · ' . fmt_date($tk['travel_date']) . ' (' . $tk['organization_name'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row between" style="align-items:center;gap:10px">
                <a class="btn btn-sm" href="<?= e(url('dashboard.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back</a>
                <button class="btn btn-solid-pill" type="submit" style="padding:10px 24px"><i class="fa-solid fa-qrcode"></i> Get Ticket</button>
            </div>
        </form>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}
$t = db_one(
    "SELECT bk.*, t.ticket_token, t.status AS ticket_status, t.issued_at, t.boarded_at,
            s.travel_date, s.departure_time, s.arrival_time,
            r.source, r.destination, bu.bus_name, bu.registration_number, o.organization_name, o.contact_phone AS operator_phone
     FROM bookings bk
     JOIN tickets t    ON t.booking_id = bk.id
     JOIN schedules s  ON s.id = bk.schedule_id
     JOIN routes r     ON r.id = s.route_id
     JOIN buses bu     ON bu.id = s.bus_id
     JOIN operators o  ON o.id = bu.operator_id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);
if (!$t || !in_array($t['status'], ['approved', 'completed'], true)) {
    http_response_code(404);
    render_error('Ticket not available', 'A digital ticket is only issued after the operator approves your booking request.');
}

if (is_post() && input('action') === 'email_ticket') {
    csrf_verify();
    $res = send_ticket_email((int) $t['id']);
    if ($res['ok']) {
        flash('success', 'e-Ticket sent to ' . $user['email'] . '!');
    } else {
        flash('error', 'Could not email ticket: ' . $res['error']);
    }
    redirect('ticket.php?ref=' . urlencode($t['booking_reference']));
}

// The QR code only carries a random, non-guessable token. Validity is always checked against the server.
$verifyUrl = absolute_url('operator/verify.php?t=' . $t['ticket_token']);
$qrSvg = QrCode::svg($verifyUrl, 170);
$qrPngDataUri = 'data:image/png;base64,' . base64_encode(QrCode::png($verifyUrl, 8));
$seats = booking_seat_labels((int) $t['id']);

$pageTitle = 'Ticket ' . $t['booking_reference'];
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="no-print row between" style="margin-bottom:16px;flex-wrap:wrap;gap:10px;align-items:center">
    <a class="btn btn-sm" href="<?= e(url('dashboard.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back</a>
    <?php if (count($allTickets) > 1): ?>
        <form method="get" action="<?= e(url('ticket.php')) ?>" class="row" style="gap:8px;align-items:center;margin:0;flex-wrap:wrap">
            <select name="ref" required style="min-width:290px;max-width:440px;padding:7px 12px;font-size:.86rem">
                <?php foreach ($allTickets as $tk): ?>
                    <option value="<?= e($tk['booking_reference']) ?>" <?= $tk['booking_reference'] === $t['booking_reference'] ? 'selected' : '' ?>>
                        <?= e($tk['booking_reference'] . ' · ' . $tk['source'] . ' → ' . $tk['destination'] . ' · ' . fmt_date($tk['travel_date'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-qrcode"></i> Get Ticket</button>
        </form>
    <?php endif; ?>
</div>

<article class="ticket">
    <div class="ticket-head">
        <div class="row" style="gap:12px">
            <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>" style="height:38px;width:auto;max-width:150px;object-fit:contain;background:rgba(255,255,255,.95);padding:4px 10px;border-radius:8px;display:block">
            <div>
                <strong style="font-size:1.05rem">e-Ticket</strong><br>
                <small><?= e($t['organization_name']) ?></small>
            </div>
        </div>
        <div style="text-align:right">
            <small>Reference</small><br>
            <span class="ref"><strong><?= e($t['booking_reference']) ?></strong></span>
        </div>
    </div>
    <div class="ticket-body">
        <dl>
            <dt>Route</dt><dd><?= e($t['source']) ?> → <?= e($t['destination']) ?></dd>
            <dt>Boarding</dt><dd><?= e($t['boarding_point'] ?: $t['source']) ?></dd>
            <dt>Dropping</dt><dd><?= e($t['dropping_point'] ?: $t['destination']) ?></dd>
            <dt>Date</dt><dd><?= e(fmt_date($t['travel_date'])) ?></dd>
            <dt>Departure</dt><dd><?= e(fmt_time($t['departure_time'])) ?> from <?= e($t['source']) ?></dd>
            <dt>Bus</dt><dd><?= e($t['bus_name']) ?> · <?= e($t['registration_number']) ?></dd>
            <dt>Seat(s)</dt><dd style="font-size:1.2rem"><?= e($seats) ?></dd>
            <dt>Passenger</dt><dd><?= e($t['contact_name']) ?></dd>
            <dt>Fare</dt><dd><?= e(npr($t['total_fare'])) ?> <span class="hint">(<?= ($t['payment_status'] ?? 'unpaid') === 'paid' ? 'Paid via ' . e(strtoupper((string) ($t['payment_method'] ?? 'online'))) : 'Pay operator' ?>)</span></dd>
            <dt>Status</dt><dd><?= status_badge($t['ticket_status'] === 'valid' ? $t['status'] : $t['ticket_status']) ?></dd>
        </dl>
        <div class="qr">
            <?= $qrSvg ?>
            <div class="hint">Scan to verify with the operator</div>
        </div>
    </div>
    <div class="ticket-foot">
        Issued <?= e(fmt_datetime($t['issued_at'])) ?> · Operator contact: <?= e($t['operator_phone']) ?><br>
        This ticket is valid only if the operator's verification shows it as valid. A screenshot of the QR alone is not proof of validity.
        <?php if (DEMO_MODE): ?><br><strong>Demo ticket — sample data for hackathon demonstration.</strong><?php endif; ?>
    </div>
</article>

<div class="no-print row" style="justify-content:center;gap:12px;margin-top:18px;flex-wrap:wrap">
    <button class="btn btn-primary" type="button" id="save-ticket-jpg"><i class="fa-regular fa-image"></i> Save as JPG</button>
    <a class="btn" href="<?= e(url('bill.php?ref=' . urlencode($t['booking_reference']))) ?>" style="text-decoration:none"><i class="fa-solid fa-file-invoice"></i> View Payment Bill</a>
    <form method="post" style="margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="email_ticket">
        <button class="btn" type="submit"><i class="fa-regular fa-envelope"></i> Email Bill &amp; Ticket to <?= e($user['email']) ?></button>
    </form>
</div>

<script>
(function () {
    var btn = document.getElementById('save-ticket-jpg');
    if (!btn) return;

    var ticketData = <?= json_encode([
        'siteName'   => setting('site_name', APP_NAME),
        'logoUrl'    => site_logo_url(),
        'orgName'    => $t['organization_name'],
        'ref'        => $t['booking_reference'],
        'route'      => $t['source'] . ' → ' . $t['destination'],
        'boarding'   => $t['boarding_point'] ?: $t['source'],
        'dropping'   => $t['dropping_point'] ?: $t['destination'],
        'date'       => fmt_date($t['travel_date']),
        'departure'  => fmt_time($t['departure_time']) . ' from ' . $t['source'],
        'bus'        => $t['bus_name'] . ' · ' . $t['registration_number'],
        'seats'      => $seats,
        'passenger'  => $t['contact_name'],
        'fare'       => npr($t['total_fare']) . ' (' . (($t['payment_status'] ?? 'unpaid') === 'paid' ? 'Paid via ' . strtoupper((string) ($t['payment_method'] ?? 'online')) : 'Pay operator') . ')',
        'status'     => ucfirst($t['ticket_status'] === 'valid' ? $t['status'] : $t['ticket_status']),
        'issued'     => 'Issued ' . fmt_datetime($t['issued_at']) . ' · Operator contact: ' . $t['operator_phone'],
        'qrPng'      => $qrPngDataUri,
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
        var origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving JPG...';

        try {
            var W = 1200, H = 780;
            var canvas = document.createElement('canvas');
            canvas.width = W;
            canvas.height = H;
            var ctx = canvas.getContext('2d');

            // Outer clean background
            ctx.fillStyle = '#f3f7f5';
            ctx.fillRect(0, 0, W, H);

            // Card container
            var cx = 44, cy = 36, cw = W - 88, ch = H - 72;
            ctx.save();
            ctx.shadowColor = 'rgba(15, 34, 24, 0.12)';
            ctx.shadowBlur = 24;
            ctx.shadowOffsetY = 8;
            roundRect(ctx, cx, cy, cw, ch, 24);
            ctx.fillStyle = '#ffffff';
            ctx.fill();
            ctx.restore();

            // Clip inside rounded card
            ctx.save();
            roundRect(ctx, cx, cy, cw, ch, 24);
            ctx.clip();

            // Green Header
            var hh = 126;
            ctx.fillStyle = '#0f5c42';
            ctx.fillRect(cx, cy, cw, hh);

            // Logo pill in header
            var logoImg = await loadImg(ticketData.logoUrl);
            var textStartX = cx + 36;
            if (logoImg) {
                var pillW = 166, pillH = 62, pillX = cx + 32, pillY = cy + 32;
                roundRect(ctx, pillX, pillY, pillW, pillH, 12);
                ctx.fillStyle = 'rgba(255,255,255,0.96)';
                ctx.fill();
                var ratio = Math.min((pillW - 20) / logoImg.width, (pillH - 12) / logoImg.height);
                var lw = logoImg.width * ratio, lh = logoImg.height * ratio;
                ctx.drawImage(logoImg, pillX + (pillW - lw) / 2, pillY + (pillH - lh) / 2, lw, lh);
                textStartX = pillX + pillW + 22;
            }

            // Header title & org
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 28px "Segoe UI", Arial, sans-serif';
            ctx.fillText('e-Ticket', textStartX, cy + 58);
            ctx.fillStyle = 'rgba(255,255,255,0.88)';
            ctx.font = '500 19px "Segoe UI", Arial, sans-serif';
            ctx.fillText(ticketData.orgName, textStartX, cy + 90);

            // Header Reference (right aligned)
            ctx.textAlign = 'right';
            ctx.fillStyle = 'rgba(255,255,255,0.78)';
            ctx.font = '500 16px "Segoe UI", Arial, sans-serif';
            ctx.fillText('REFERENCE', cx + cw - 36, cy + 48);
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 28px Consolas, "Courier New", monospace';
            ctx.fillText(ticketData.ref, cx + cw - 36, cy + 86);
            ctx.textAlign = 'left';

            // Left details table
            var rows = [
                ['Route',     ticketData.route],
                ['Boarding',  ticketData.boarding],
                ['Dropping',  ticketData.dropping],
                ['Date',      ticketData.date],
                ['Departure', ticketData.departure],
                ['Vehicle',   ticketData.bus],
                ['Seat(s)',   ticketData.seats],
                ['Passenger', ticketData.passenger],
                ['Fare',      ticketData.fare],
                ['Status',    ticketData.status]
            ];

            var startY = cy + hh + 42;
            var rowH = 44;
            rows.forEach(function (pair, i) {
                var y = startY + i * rowH;
                ctx.fillStyle = '#64796e';
                ctx.font = '600 18px "Segoe UI", Arial, sans-serif';
                ctx.fillText(pair[0], cx + 40, y);

                if (pair[0] === 'Seat(s)') {
                    ctx.fillStyle = '#0f5c42';
                    ctx.font = 'bold 24px "Segoe UI", Arial, sans-serif';
                } else {
                    ctx.fillStyle = '#12261d';
                    ctx.font = '600 19px "Segoe UI", Arial, sans-serif';
                }
                ctx.fillText(String(pair[1]), cx + 195, y);
            });

            // Right QR code panel
            var qrImg = await loadImg(ticketData.qrPng);
            var qrSize = 270;
            var qrX = cx + cw - qrSize - 64;
            var qrY = cy + hh + 62;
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
            ctx.fillText('Scan to verify with the operator', qrX + qrSize / 2, qrY + qrSize + 44);
            ctx.textAlign = 'left';

            // Footer divider & legal line
            var footY = cy + ch - 84;
            ctx.strokeStyle = '#e5eee9';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.moveTo(cx + 36, footY);
            ctx.lineTo(cx + cw - 36, footY);
            ctx.stroke();

            ctx.fillStyle = '#5f7268';
            ctx.font = '500 15px "Segoe UI", Arial, sans-serif';
            ctx.fillText(ticketData.issued, cx + 40, footY + 30);
            ctx.fillStyle = '#7c8f84';
            ctx.font = '400 14px "Segoe UI", Arial, sans-serif';
            ctx.fillText('Valid only when verified on the Gantabya operator portal.', cx + 40, footY + 56);

            ctx.restore();

            // Trigger JPG download
            var link = document.createElement('a');
            link.download = 'Gantabya-Ticket-' + ticketData.ref + '.jpg';
            link.href = canvas.toDataURL('image/jpeg', 0.95);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
