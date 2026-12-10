<?php
/**
 * Server-side QR ticket verification for the operator.
 * Operators can scan a passenger's QR code (which opens ?t=<token>) or enter a booking reference.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

$token = trim(input('t'));
$ref   = mb_strtoupper(trim(input('ref')));

if (is_post() && input('action') === 'board') {
    csrf_verify();
    $ticketId = input_int('ticket_id');
    $t = db_one(
        "SELECT t.*, bk.booking_reference
         FROM tickets t
         JOIN bookings bk ON bk.id = t.booking_id
         JOIN schedules s ON s.id = bk.schedule_id
         JOIN buses b     ON b.id = s.bus_id
         WHERE t.id = ? AND b.operator_id = ?",
        [$ticketId, $opId]
    );
    if ($t && $t['status'] === 'valid') {
        db_exec("UPDATE tickets SET status = 'boarded', boarded_at = ? WHERE id = ? AND status = 'valid'", [now(), $ticketId]);
        audit('ticket_boarded', 'ticket', $ticketId, $t['booking_reference']);
        flash('success', "Ticket {$t['booking_reference']} marked as boarded.");
        redirect('operator/verify.php?t=' . urlencode($t['ticket_token']));
    }
    flash('error', 'Ticket could not be marked as boarded.');
    redirect('operator/verify.php');
}

$ticket = null;
$rentalTicket = null;
$searched = false;
if ($token !== '' || $ref !== '') {
    $searched = true;
    if ($token !== '') {
        $ticket = db_one(
            "SELECT t.*, bk.booking_reference, bk.status AS booking_status, bk.contact_name, bk.contact_phone, bk.boarding_point, bk.dropping_point, bk.total_fare, bk.id AS bk_id,
                    s.travel_date, s.departure_time, r.source, r.destination, b.bus_name, b.registration_number
             FROM tickets t
             JOIN bookings bk ON bk.id = t.booking_id
             JOIN schedules s ON s.id = bk.schedule_id
             JOIN buses b     ON b.id = s.bus_id
             JOIN routes r    ON r.id = s.route_id
             WHERE t.ticket_token = ? AND b.operator_id = ?",
            [$token, $opId]
        );
    } elseif (preg_match('/^RNT-0*(\d+)$/i', $ref, $m)) {
        $rId = (int) $m[1];
        try {
            $rentalTicket = db_one(
                "SELECT rr.*, rv.rate_per_day
                 FROM rental_requests rr
                 LEFT JOIN rental_vehicles rv ON rv.id = rr.rental_vehicle_id
                 WHERE rr.id = ? AND rr.operator_id = ?",
                [$rId, $opId]
            );
        } catch (Throwable $ignored) {}
    } else {
        $ticket = db_one(
            "SELECT t.*, bk.booking_reference, bk.status AS booking_status, bk.contact_name, bk.contact_phone, bk.boarding_point, bk.dropping_point, bk.total_fare, bk.id AS bk_id,
                    s.travel_date, s.departure_time, r.source, r.destination, b.bus_name, b.registration_number
             FROM tickets t
             JOIN bookings bk ON bk.id = t.booking_id
             JOIN schedules s ON s.id = bk.schedule_id
             JOIN buses b     ON b.id = s.bus_id
             JOIN routes r    ON r.id = s.route_id
             WHERE bk.booking_reference = ? AND b.operator_id = ?",
            [$ref, $opId]
        );
    }
}

$recentBoarded = db_all(
    "SELECT t.boarded_at, bk.booking_reference, bk.contact_name, r.source, r.destination, b.bus_name
     FROM tickets t
     JOIN bookings bk ON bk.id = t.booking_id
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN buses b     ON b.id = s.bus_id
     JOIN routes r    ON r.id = s.route_id
     WHERE b.operator_id = ? AND t.status = 'boarded'
     ORDER BY t.boarded_at DESC
     LIMIT 5",
    [$opId]
);

$pageTitle     = 'Verify Ticket';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<style>
.vf-grid {
    display: grid;
    grid-template-columns: minmax(320px, 1.05fr) minmax(320px, 1fr);
    gap: 20px;
    align-items: start;
}
@media (max-width: 920px) {
    .vf-grid { grid-template-columns: 1fr; }
}
.vf-card {
    background: #fff;
    border: 1px solid #e5ece8;
    border-radius: 20px;
    padding: 22px;
    box-shadow: 0 4px 18px rgba(15, 34, 24, .04);
}
.vf-card h2 {
    margin: 0 0 4px;
    font-size: 1.12rem;
    color: #12261d;
    display: flex;
    align-items: center;
    gap: 8px;
}
.vf-sub {
    margin: 0 0 16px;
    font-size: .85rem;
    color: #5f7268;
}
.vf-scanner-box {
    position: relative;
    width: 100%;
    aspect-ratio: 4 / 3;
    max-height: 310px;
    background: #0d1f18;
    border-radius: 16px;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 14px;
    border: 1px solid #1d3d30;
}
.vf-scanner-box video {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: none;
}
.vf-scanner-box.is-live video {
    display: block;
}
.vf-placeholder {
    text-align: center;
    color: #cde3d7;
    padding: 24px;
}
.vf-placeholder i {
    font-size: 2.5rem;
    color: #34d399;
    margin-bottom: 10px;
    display: block;
}
.vf-placeholder p {
    margin: 0;
    font-size: .88rem;
    color: #a9c6b7;
}
.vf-scanner-box.is-live .vf-placeholder {
    display: none;
}
.vf-frame {
    display: none;
    position: absolute;
    inset: 0;
    pointer-events: none;
    align-items: center;
    justify-content: center;
}
.vf-scanner-box.is-live .vf-frame {
    display: flex;
}
.vf-reticle {
    position: relative;
    width: 62%;
    max-width: 210px;
    aspect-ratio: 1 / 1;
    border-radius: 16px;
    box-shadow: 0 0 0 999px rgba(8, 22, 16, .42);
    border: 2px solid rgba(52, 211, 153, .85);
    overflow: hidden;
}
.vf-laser {
    position: absolute;
    left: 6%;
    right: 6%;
    height: 2px;
    background: linear-gradient(90deg, transparent, #34d399, transparent);
    box-shadow: 0 0 10px #34d399;
    animation: vfScan 2.2s ease-in-out infinite;
}
@keyframes vfScan {
    0%, 100% { top: 8%; }
    50% { top: 90%; }
}
.vf-cam-bar {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.vf-cam-bar .btn {
    border-radius: 10px;
}
.vf-status {
    font-size: .82rem;
    color: #4f665a;
    margin-bottom: 14px;
    min-height: 18px;
}
.vf-status.err { color: #b91c1c; font-weight: 600; }
.vf-status.ok  { color: #15803d; font-weight: 600; }
.vf-divider {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 14px 0;
    color: #7c9186;
    font-size: .76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .06em;
}
.vf-divider::before,
.vf-divider::after {
    content: "";
    flex: 1;
    height: 1px;
    background: #e6eee9;
}
.vf-manual-row {
    display: flex;
    gap: 8px;
}
.vf-manual-row input {
    flex: 1;
    border-radius: 12px;
    padding: 10px 14px;
    border: 1px solid #d5e0da;
    font-size: .92rem;
}
.vf-banner {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    border-radius: 14px;
    margin-bottom: 16px;
}
.vf-banner i {
    font-size: 1.35rem;
    margin-top: 2px;
}
.vf-banner.valid   { background: #e8f8ef; border: 1px solid #b6e9cc; color: #0f5c3a; }
.vf-banner.boarded { background: #eaf4ff; border: 1px solid #bddbff; color: #154d8a; }
.vf-banner.invalid { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
.vf-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 16px;
}
.vf-info-item {
    background: #f8fbf9;
    border: 1px solid #eaf1ed;
    border-radius: 12px;
    padding: 10px 12px;
}
.vf-info-item.full {
    grid-column: 1 / -1;
}
.vf-info-lbl {
    font-size: .72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #6a7f74;
    margin-bottom: 3px;
}
.vf-info-val {
    font-size: .92rem;
    font-weight: 600;
    color: #12261d;
}
.vf-recent-list {
    list-style: none;
    margin: 10px 0 0;
    padding: 0;
}
.vf-recent-list li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid #eef3f0;
    font-size: .85rem;
}
.vf-recent-list li:last-child {
    border-bottom: none;
}
</style>

<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-qrcode"></i> <span>/</span> <span>Verify Ticket</span></div>
    <h1>Verify Digital Ticket</h1>
    <p>Scan a passenger's QR code with your camera, upload a QR image, or enter their booking reference to board them.</p>
</div>

<div class="vf-grid">
    <!-- Left: Camera QR Scanner & Manual Lookup -->
    <section class="vf-card">
        <h2><i class="fa-solid fa-camera" style="color:var(--brand)"></i> QR Code Scanner</h2>
        <p class="vf-sub">Point your camera at the passenger's Gantabya digital ticket QR code.</p>

        <div class="vf-scanner-box" id="vf-scanner-box">
            <video id="vf-video" playsinline muted></video>
            <div class="vf-placeholder">
                <i class="fa-solid fa-qrcode"></i>
                <p>Click <strong>Start Camera Scan</strong> below to activate live QR scanning.</p>
            </div>
            <div class="vf-frame">
                <div class="vf-reticle"><div class="vf-laser"></div></div>
            </div>
        </div>
        <canvas id="vf-canvas" style="display:none"></canvas>

        <div class="vf-cam-bar">
            <button type="button" id="vf-start-btn" class="btn btn-primary" style="flex:1">
                <i class="fa-solid fa-video"></i> Start Camera Scan
            </button>
            <button type="button" id="vf-stop-btn" class="btn btn-danger" style="display:none;flex:1">
                <i class="fa-solid fa-stop"></i> Stop Camera
            </button>
            <button type="button" id="vf-flip-btn" class="btn" style="display:none" title="Switch Camera">
                <i class="fa-solid fa-camera-rotate"></i>
            </button>
            <label class="btn" style="margin:0;cursor:pointer" title="Scan QR from image file">
                <i class="fa-regular fa-image"></i> Upload QR
                <input type="file" id="vf-file-input" accept="image/*" style="display:none">
            </label>
        </div>

        <div id="vf-status" class="vf-status">Ready to scan. Only tickets belonging to your organisation are shown.</div>

        <div class="vf-divider">or enter booking reference</div>

        <form method="get" class="vf-manual-row">
            <input type="text" name="ref" placeholder="Reference (e.g. GG-7KQ2MX or RNT-0006)" value="<?= e($ref) ?>" autocomplete="off">
            <button class="btn btn-primary" type="submit" style="border-radius:12px;padding:0 18px"><i class="fa-solid fa-magnifying-glass"></i> Check</button>
        </form>
    </section>

    <!-- Right: Verification Result / Boarding Pass -->
    <section class="vf-card">
        <h2><i class="fa-solid fa-ticket" style="color:var(--brand)"></i> Ticket Details</h2>
        <p class="vf-sub">Real-time verification status for bus tickets and rental bookings.</p>

        <?php if ($searched && !$ticket && !$rentalTicket): ?>
            <div class="vf-banner invalid">
                <i class="fa-solid fa-circle-xmark"></i>
                <div>
                    <strong>Invalid or Unknown Ticket</strong><br>
                    <small>No matching seat or rental ticket was found for your organisation. Please double-check the QR code or booking reference.</small>
                </div>
            </div>
        <?php elseif ($rentalTicket):
            $rRef = 'RNT-' . str_pad((string) $rentalTicket['id'], 4, '0', STR_PAD_LEFT);
            $rD   = (int) ($rentalTicket['days'] ?? 0);
            $rH   = (int) ($rentalTicket['hours'] ?? 0);
            if ($rD === 0 && $rH === 0) $rD = max(1, (int) ($rentalTicket['duration_value'] ?? 1));
            $dp = [];
            if ($rD > 0) $dp[] = $rD . ' day' . ($rD > 1 ? 's' : '');
            if ($rH > 0) $dp[] = $rH . ' hour' . ($rH > 1 ? 's' : '');
            $rTot  = (float) ($rentalTicket['total_amount'] > 0 ? $rentalTicket['total_amount'] : ($rD * (int) ($rentalTicket['rate_per_day'] ?? 0)));
            $rPaid = (float) ($rentalTicket['paid_amount'] ?? 0);
            $rRem  = max(0.0, round($rTot - $rPaid, 2));
            $rPst  = $rentalTicket['payment_status'] ?? 'unpaid';
            $rSt   = $rentalTicket['status'] ?? 'pending';
            $rDrv  = ($rentalTicket['drive_option'] ?? 'with_driver') === 'self_drive' ? 'Self-Drive' : 'With Driver';
        ?>
            <?php if ($rSt === 'approved' && in_array($rPst, ['paid', 'partial'], true)): ?>
                <div class="vf-banner valid">
                    <i class="fa-solid fa-circle-check"></i>
                    <div>
                        <strong>Valid Rental Ticket — Confirmed for Pickup</strong><br>
                        <small><?= $rPst === 'paid' ? 'Full payment verified.' : ('Advance paid (' . e(npr($rPaid)) . '). Collect remaining ' . e(npr($rRem)) . ' on pickup.') ?></small>
                    </div>
                </div>
            <?php elseif ($rSt === 'pending'): ?>
                <div class="vf-banner boarded">
                    <i class="fa-regular fa-clock"></i>
                    <div>
                        <strong>Rental Booking Pending</strong><br>
                        <small>Payment status: <?= e(ucfirst($rPst)) ?> · Review in Rental Services to approve.</small>
                    </div>
                </div>
            <?php else: ?>
                <div class="vf-banner invalid">
                    <i class="fa-solid fa-ban"></i>
                    <div>
                        <strong>Rental Ticket Not Valid</strong><br>
                        <small>Status: <?= e(ucfirst($rSt)) ?> · Payment: <?= e(ucfirst($rPst)) ?></small>
                    </div>
                </div>
            <?php endif; ?>

            <div class="vf-info-grid">
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Rental Reference</div>
                    <div class="vf-info-val" style="font-family:ui-monospace,monospace;color:var(--brand)"><?= e($rRef) ?></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Status</div>
                    <div class="vf-info-val"><?= status_badge($rSt) ?></div>
                </div>
                <div class="vf-info-item full">
                    <div class="vf-info-lbl">Passenger</div>
                    <div class="vf-info-val"><?= e($rentalTicket['full_name']) ?> · <span style="color:#5f7268;font-weight:500"><?= e($rentalTicket['phone']) ?></span></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Vehicle</div>
                    <div class="vf-info-val"><?= e($rentalTicket['vehicle_type']) ?></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Driver Option</div>
                    <div class="vf-info-val"><span class="tag"><?= e($rDrv) ?></span></div>
                </div>
                <div class="vf-info-item full">
                    <div class="vf-info-lbl">Route &amp; Schedule</div>
                    <div class="vf-info-val"><?= e($rentalTicket['pickup']) ?> → <?= e($rentalTicket['destination']) ?><br><small class="muted"><?= e(fmt_date($rentalTicket['travel_date'])) ?> · <?= e(implode(', ', $dp)) ?></small></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Total / Paid</div>
                    <div class="vf-info-val"><?= e(npr($rTot)) ?><br><small style="color:#15803d;font-weight:600">Paid: <?= e(npr($rPaid)) ?></small></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Remaining Due</div>
                    <div class="vf-info-val" style="color:<?= $rRem > 0 ? '#b45309' : '#15803d' ?>"><?= e(npr($rRem)) ?></div>
                </div>
            </div>
            <a class="btn btn-sm" href="<?= e(url('operator/rentals.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-key"></i> Open in Rental Services →</a>
        <?php elseif ($ticket): ?>
            <?php if ($ticket['status'] === 'valid' && $ticket['booking_status'] === 'approved'): ?>
                <div class="vf-banner valid">
                    <i class="fa-solid fa-circle-check"></i>
                    <div>
                        <strong>Valid Ticket — Ready to Board</strong><br>
                        <small>Passenger is confirmed for this departure.</small>
                    </div>
                </div>
            <?php elseif ($ticket['status'] === 'boarded'): ?>
                <div class="vf-banner boarded">
                    <i class="fa-solid fa-user-check"></i>
                    <div>
                        <strong>Already Boarded</strong><br>
                        <small>Checked in at <?= e(fmt_datetime($ticket['boarded_at'])) ?>.</small>
                    </div>
                </div>
            <?php else: ?>
                <div class="vf-banner invalid">
                    <i class="fa-solid fa-ban"></i>
                    <div>
                        <strong>Ticket Not Valid for Boarding</strong><br>
                        <small>Booking status: <?= e(ucfirst($ticket['booking_status'])) ?> · Ticket status: <?= e(ucfirst($ticket['status'])) ?></small>
                    </div>
                </div>
            <?php endif; ?>

            <div class="vf-info-grid">
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Booking Reference</div>
                    <div class="vf-info-val" style="font-family:ui-monospace,monospace;color:var(--brand)"><?= e($ticket['booking_reference']) ?></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Status</div>
                    <div class="vf-info-val"><?= status_badge($ticket['status']) ?></div>
                </div>
                <div class="vf-info-item full">
                    <div class="vf-info-lbl">Passenger</div>
                    <div class="vf-info-val"><?= e($ticket['contact_name']) ?> · <span style="color:#5f7268;font-weight:500"><?= e($ticket['contact_phone']) ?></span></div>
                </div>
                <div class="vf-info-item full">
                    <div class="vf-info-lbl">Route &amp; Stops</div>
                    <div class="vf-info-val">
                        <?= e($ticket['source']) ?> → <?= e($ticket['destination']) ?>
                        <div style="font-size:.8rem;font-weight:500;color:#5f7268;margin-top:2px">
                            Board: <strong><?= e($ticket['boarding_point'] ?: $ticket['source']) ?></strong>
                            <?php if (!empty($ticket['dropping_point'])): ?>
                                · Drop: <strong><?= e($ticket['dropping_point']) ?></strong>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Departure</div>
                    <div class="vf-info-val"><?= e(fmt_date($ticket['travel_date'])) ?><br><small class="muted"><?= e(fmt_time($ticket['departure_time'])) ?></small></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Vehicle</div>
                    <div class="vf-info-val"><?= e($ticket['bus_name']) ?><br><small class="muted"><?= e($ticket['registration_number']) ?></small></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Seats</div>
                    <div class="vf-info-val" style="color:var(--brand)"><?= e(booking_seat_labels((int) $ticket['bk_id'])) ?></div>
                </div>
                <div class="vf-info-item">
                    <div class="vf-info-lbl">Total Fare</div>
                    <div class="vf-info-val"><?= e(npr($ticket['total_fare'])) ?></div>
                </div>
            </div>

            <?php if ($ticket['status'] === 'valid' && $ticket['booking_status'] === 'approved'): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="board">
                    <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                    <button class="btn btn-ok btn-block" type="submit" style="padding:12px;border-radius:12px;font-size:.95rem">
                        <i class="fa-solid fa-check-double"></i> Mark Passenger Boarded
                    </button>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <div style="text-align:center;padding:24px 12px;background:#f8fbf9;border:1px dashed #d5e3db;border-radius:14px;margin-bottom:16px">
                <i class="fa-solid fa-shield-halved" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
                <strong style="display:block;color:#14281f;margin-bottom:4px">Waiting for Ticket Scan</strong>
                <p class="muted" style="margin:0;font-size:.84rem">Scan a QR code on the left or enter a booking reference to view passenger details and confirm boarding.</p>
            </div>

            <?php if ($recentBoarded): ?>
                <div style="margin-top:8px">
                    <div style="font-size:.76rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6a7f74">Recently Boarded</div>
                    <ul class="vf-recent-list">
                        <?php foreach ($recentBoarded as $rb): ?>
                            <li>
                                <div>
                                    <strong><?= e($rb['contact_name']) ?></strong>
                                    <span style="font-family:ui-monospace,monospace;font-size:.78rem;color:var(--brand);margin-left:6px"><?= e($rb['booking_reference']) ?></span>
                                    <div class="muted" style="font-size:.76rem"><?= e($rb['source']) ?> → <?= e($rb['destination']) ?> · <?= e($rb['bus_name']) ?></div>
                                </div>
                                <small class="muted" style="white-space:nowrap"><?= e(fmt_datetime($rb['boarded_at'])) ?></small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script>
(function () {
    var box      = document.getElementById('vf-scanner-box');
    var video    = document.getElementById('vf-video');
    var canvas   = document.getElementById('vf-canvas');
    var ctx      = canvas ? canvas.getContext('2d', { willReadFrequently: true }) : null;
    var startBtn = document.getElementById('vf-start-btn');
    var stopBtn  = document.getElementById('vf-stop-btn');
    var flipBtn  = document.getElementById('vf-flip-btn');
    var fileInp  = document.getElementById('vf-file-input');
    var statusEl = document.getElementById('vf-status');
    var verifyBase = <?= json_encode(url('operator/verify.php')) ?>;

    var stream = null;
    var rafId = null;
    var facingMode = 'environment';
    var scanning = false;

    function setStatus(msg, cls) {
        if (!statusEl) return;
        statusEl.textContent = msg;
        statusEl.className = 'vf-status' + (cls ? ' ' + cls : '');
    }

    function beep() {
        try {
            var ac = new (window.AudioContext || window.webkitAudioContext)();
            var osc = ac.createOscillator();
            var gain = ac.createGain();
            osc.type = 'sine';
            osc.frequency.value = 880;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ac.destination);
            osc.start();
            osc.stop(ac.currentTime + 0.12);
        } catch (e) {}
    }

    function handleQrPayload(raw) {
        var text = (raw || '').trim();
        if (!text) return;
        stopCamera();
        beep();
        setStatus('QR detected! Verifying ticket...', 'ok');

        // 1) URL containing ?t=... or ?ref=...
        try {
            if (/^https?:\/\//i.test(text)) {
                var u = new URL(text);
                var t = u.searchParams.get('t');
                var r = u.searchParams.get('ref');
                if (t) { window.location.href = verifyBase + '?t=' + encodeURIComponent(t); return; }
                if (r) { window.location.href = verifyBase + '?ref=' + encodeURIComponent(r); return; }
            }
        } catch (e) {}

        // 2) Direct booking or rental reference (e.g. GG-7KQ2MX or RNT-0006)
        var refMatch = text.match(/\b(?:GG-[A-Z0-9]{4,12}|RNT-\d{1,8})\b/i);
        if (refMatch) {
            window.location.href = verifyBase + '?ref=' + encodeURIComponent(refMatch[0].toUpperCase());
            return;
        }

        // 3) Fallback: treat payload as ticket token
        window.location.href = verifyBase + '?t=' + encodeURIComponent(text);
    }

    function stopCamera() {
        scanning = false;
        if (rafId) { cancelAnimationFrame(rafId); rafId = null; }
        if (stream) {
            stream.getTracks().forEach(function (tr) { tr.stop(); });
            stream = null;
        }
        if (video) video.srcObject = null;
        if (box) box.classList.remove('is-live');
        if (startBtn) startBtn.style.display = '';
        if (stopBtn) stopBtn.style.display = 'none';
        if (flipBtn) flipBtn.style.display = 'none';
    }

    function scanLoop() {
        if (!scanning || !video || !ctx) return;
        if (video.readyState === video.HAVE_ENOUGH_DATA && video.videoWidth > 0) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            if (typeof window.jsQR === 'function') {
                var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                var code = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
                if (code && code.data) {
                    handleQrPayload(code.data);
                    return;
                }
            }
        }
        rafId = requestAnimationFrame(scanLoop);
    }

    async function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setStatus('Camera access is not supported in this browser. Use Upload QR or enter the booking reference.', 'err');
            return;
        }
        if (typeof window.jsQR !== 'function') {
            setStatus('QR decoder library did not load (check internet connection), or enter the booking reference manually.', 'err');
            return;
        }
        stopCamera();
        setStatus('Requesting camera permission...');
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: facingMode }, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false
            });
            video.srcObject = stream;
            await video.play();
            box.classList.add('is-live');
            startBtn.style.display = 'none';
            stopBtn.style.display = '';
            flipBtn.style.display = '';
            scanning = true;
            setStatus('Camera active — align the passenger QR code inside the green frame.', 'ok');
            scanLoop();
        } catch (err) {
            setStatus('Could not access camera (' + (err.name || 'permission denied') + '). Allow camera permission or use Upload QR.', 'err');
        }
    }

    if (startBtn) startBtn.addEventListener('click', startCamera);
    if (stopBtn) stopBtn.addEventListener('click', function () {
        stopCamera();
        setStatus('Camera stopped.');
    });
    if (flipBtn) flipBtn.addEventListener('click', function () {
        facingMode = (facingMode === 'environment') ? 'user' : 'environment';
        startCamera();
    });

    if (fileInp) {
        fileInp.addEventListener('change', function () {
            var file = fileInp.files && fileInp.files[0];
            if (!file) return;
            if (typeof window.jsQR !== 'function') {
                setStatus('QR decoder library did not load. Please enter the booking reference manually.', 'err');
                return;
            }
            var reader = new FileReader();
            reader.onload = function (ev) {
                var img = new Image();
                img.onload = function () {
                    canvas.width = img.width;
                    canvas.height = img.height;
                    ctx.drawImage(img, 0, 0);
                    var data = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    var code = window.jsQR(data.data, data.width, data.height, { inversionAttempts: 'attemptBoth' });
                    if (code && code.data) {
                        handleQrPayload(code.data);
                    } else {
                        setStatus('No QR code found in the selected image. Try a clearer image or enter the reference manually.', 'err');
                    }
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
            fileInp.value = '';
        });
    }

    window.addEventListener('beforeunload', stopCamera);
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
