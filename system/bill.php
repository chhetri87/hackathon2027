<?php
/**
 * Printable Payment Bill / Receipt for a paid or approved booking.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';

$user = require_login('passenger');

$ref = mb_substr(input('ref'), 0, 20);
$b = db_one(
    "SELECT bk.*, t.ticket_token, t.issued_at,
            s.travel_date, s.departure_time, s.fare AS schedule_fare,
            r.source, r.destination,
            bu.bus_name, bu.registration_number,
            o.organization_name, o.registration_number AS op_reg, o.address AS op_address, o.contact_phone AS op_phone
     FROM bookings bk
     LEFT JOIN tickets t ON t.booking_id = bk.id
     JOIN schedules s    ON s.id = bk.schedule_id
     JOIN routes r       ON r.id = s.route_id
     JOIN buses bu       ON bu.id = s.bus_id
     JOIN operators o    ON o.id = bu.operator_id
     WHERE bk.booking_reference = ? AND bk.passenger_id = ?",
    [$ref, $user['id']]
);

if (!$b || !in_array($b['status'], ['approved', 'completed'], true)) {
    http_response_code(404);
    render_error('Bill not available', 'A payment bill is generated once your booking is paid or approved.');
}

if (is_post() && input('action') === 'email_bill') {
    csrf_verify();
    $res = send_ticket_email((int) $b['id']);
    if ($res['ok']) {
        flash('success', 'Payment Bill & QR e-Ticket emailed to ' . $user['email'] . '!');
    } else {
        flash('error', 'Could not send email: ' . $res['error']);
    }
    redirect('bill.php?ref=' . urlencode($b['booking_reference']));
}

$seats     = booking_seat_labels((int) $b['id']);
$seatCount = max(1, count(array_filter(array_map('trim', explode(',', $seats)))));
$unitFare  = round(((float) $b['total_fare']) / $seatCount, 2);
$billNo    = 'INV-' . str_replace('GG-', '', $b['booking_reference']);
$board     = $b['boarding_point'] ?: $b['source'];
$drop      = $b['dropping_point'] ?: $b['destination'];
$isPaid    = ($b['payment_status'] ?? 'unpaid') === 'paid';
$payMethod = strtoupper((string) ($b['payment_method'] ?: 'counter'));
$paidAt    = $b['paid_at'] ?: ($b['issued_at'] ?: $b['created_at']);

$pageTitle      = 'Payment Bill ' . $billNo;
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="no-print row between" style="margin-bottom:14px;flex-wrap:wrap;gap:8px">
    <a class="btn btn-sm" href="<?= e(url('dashboard.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
    <div class="row" style="gap:8px">
        <a class="btn btn-sm" href="<?= e(url('ticket.php?ref=' . urlencode($b['booking_reference']))) ?>" style="text-decoration:none"><i class="fa-solid fa-qrcode"></i> View QR Ticket</a>
    </div>
</div>

<article class="card" style="max-width:780px;margin:0 auto;padding:0;overflow:hidden;border:1px solid #d1e7dd">
    <div style="background:linear-gradient(135deg,#0f5c41,#1a7a58);color:#fff;padding:22px 28px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px">
        <div class="row" style="gap:12px">
            <img src="<?= e(site_logo_url()) ?>" alt="<?= e(setting('site_name', APP_NAME)) ?>" style="height:40px;width:auto;max-width:155px;object-fit:contain;background:rgba(255,255,255,.96);padding:4px 10px;border-radius:8px;display:block">
            <div>
                <div style="font-size:1.1rem;font-weight:800;letter-spacing:-.01em">Payment Bill &amp; Receipt</div>
                <div style="font-size:.82rem;opacity:.9"><?= e($b['organization_name']) ?></div>
            </div>
        </div>
        <div style="text-align:right">
            <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.08em;opacity:.85">Bill Number</div>
            <div style="font-size:1.15rem;font-weight:800;font-family:monospace"><?= e($billNo) ?></div>
            <span style="display:inline-block;margin-top:4px;padding:2px 10px;border-radius:999px;font-size:.72rem;font-weight:700;background:<?= $isPaid ? '#dcfce7' : '#fef3c7' ?>;color:<?= $isPaid ? '#166534' : '#92400e' ?>">
                <?= $isPaid ? 'PAID · ' . e($payMethod) : 'APPROVED · PAY AT COUNTER' ?>
            </span>
        </div>
    </div>

    <div style="padding:24px 28px">
        <div class="grid grid-2" style="margin-bottom:20px">
            <div class="summary-box" style="margin:0">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-weight:700;margin-bottom:6px">Billed To (Passenger)</div>
                <strong style="display:block;font-size:1rem"><?= e($b['contact_name']) ?></strong>
                <div class="muted" style="font-size:.86rem"><?= e($b['contact_phone']) ?></div>
                <div class="muted" style="font-size:.86rem"><?= e($user['email']) ?></div>
            </div>
            <div class="summary-box" style="margin:0">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-weight:700;margin-bottom:6px">Issued By (Operator)</div>
                <strong style="display:block;font-size:1rem"><?= e($b['organization_name']) ?></strong>
                <div class="muted" style="font-size:.86rem">Reg: <?= e($b['op_reg']) ?> · <?= e($b['op_phone']) ?></div>
                <div class="muted" style="font-size:.86rem"><?= e($b['op_address']) ?></div>
            </div>
        </div>

        <div class="grid grid-3" style="margin-bottom:20px;font-size:.86rem">
            <div><span class="muted">Booking Ref:</span><br><strong class="ref"><?= e($b['booking_reference']) ?></strong></div>
            <div><span class="muted">Payment Date:</span><br><strong><?= e(fmt_datetime($paidAt)) ?></strong></div>
            <div><span class="muted">Transaction Ref:</span><br><strong><?= e($b['payment_ref'] ?: '—') ?></strong></div>
        </div>

        <table class="table" style="margin-bottom:18px">
            <thead>
                <tr>
                    <th>Trip &amp; Seat Description</th>
                    <th>Seats</th>
                    <th style="text-align:right">Unit Fare</th>
                    <th style="text-align:right">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $discAmt  = (float) ($b['discount_amount'] ?? 0);
                $subTotal = (float) ($b['subtotal_fare'] ?? 0);
                if ($subTotal <= 0) {
                    $subTotal = (float) $b['total_fare'] + $discAmt;
                }
                ?>
                <tr>
                    <td>
                        <strong><?= e($b['source']) ?> → <?= e($b['destination']) ?></strong><br>
                        <small class="muted">Boarding: <?= e($board) ?> → Drop: <?= e($drop) ?></small><br>
                        <small class="muted"><?= e(fmt_date($b['travel_date'])) ?> at <?= e(fmt_time($b['departure_time'])) ?> · <?= e($b['bus_name']) ?> (<?= e($b['registration_number']) ?>)</small>
                    </td>
                    <td><strong><?= e($seats) ?></strong><br><small class="muted"><?= $seatCount ?> seat<?= $seatCount > 1 ? 's' : '' ?></small></td>
                    <td style="text-align:right"><?= e(npr($unitFare)) ?></td>
                    <td style="text-align:right"><strong><?= e(npr($subTotal)) ?></strong></td>
                </tr>
                <?php if ($discAmt > 0): ?>
                <tr>
                    <td colspan="3" style="text-align:right;color:#15803d;font-weight:600">
                        <i class="fa-solid fa-tags"></i> Promo Discount (<?= e($b['promo_code'] ?: 'OFFER') ?>)
                    </td>
                    <td style="text-align:right;color:#15803d;font-weight:700">- <?= e(npr($discAmt)) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align:right;font-weight:700;font-size:1rem">Total <?= $isPaid ? 'Paid' : 'Payable' ?></td>
                    <td style="text-align:right;font-weight:800;font-size:1.15rem;color:var(--brand-dark)"><?= e(npr($b['total_fare'])) ?></td>
                </tr>
            </tfoot>
        </table>

        <div class="muted" style="font-size:.8rem;border-top:1px solid var(--line);padding-top:12px">
            This is a computer-generated payment receipt from <?= e(setting('site_name', APP_NAME)) ?> for <?= e($b['organization_name']) ?>. Keep your QR e-Ticket ready during boarding.
        </div>
    </div>
</article>

<div class="no-print row" style="justify-content:center;gap:12px;margin-top:18px;flex-wrap:wrap">
    <button class="btn btn-primary" type="button" data-print><i class="fa-solid fa-print"></i> Print / Save Bill PDF</button>
    <a class="btn" href="<?= e(url('ticket.php?ref=' . urlencode($b['booking_reference']))) ?>" style="text-decoration:none"><i class="fa-solid fa-qrcode"></i> View QR Ticket</a>
    <form method="post" style="margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="email_bill">
        <button class="btn" type="submit"><i class="fa-regular fa-envelope"></i> Email Bill &amp; Ticket to <?= e($user['email']) ?></button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
