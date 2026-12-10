<?php
/**
 * Passenger complaints: submit and track. Recipient is either a registered operator
 * or a "Traffic Police report" which is only RECORDED on the platform (no official integration).
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login('passenger');

$myBookings = db_all(
    "SELECT bk.id, bk.booking_reference, r.source, r.destination, s.travel_date, bu.operator_id, o.organization_name
     FROM bookings bk
     JOIN schedules s ON s.id = bk.schedule_id
     JOIN routes r    ON r.id = s.route_id
     JOIN buses bu    ON bu.id = s.bus_id
     JOIN operators o ON o.id = bu.operator_id
     WHERE bk.passenger_id = ?
     ORDER BY s.travel_date DESC
     LIMIT 30",
    [$user['id']]
);
// Only operators where this passenger has actually boarded/completed travel
$operators = db_all(
    "SELECT DISTINCT o.id, o.organization_name
     FROM operators o
     WHERE o.verification_status = 'approved'
       AND (
           EXISTS (
               SELECT 1 FROM bookings bk
               LEFT JOIN tickets t ON t.booking_id = bk.id
               JOIN schedules s    ON s.id = bk.schedule_id
               JOIN buses bu       ON bu.id = s.bus_id
               WHERE bk.passenger_id = ?
                 AND bu.operator_id = o.id
                 AND (t.status = 'boarded' OR t.boarded_at IS NOT NULL OR bk.status = 'completed')
           )
           OR EXISTS (
               SELECT 1 FROM rental_requests rr
               WHERE rr.passenger_id = ?
                 AND rr.operator_id = o.id
                 AND rr.status = 'approved'
                 AND rr.travel_date <= CURDATE()
           )
       )
     ORDER BY o.organization_name",
    [$user['id'], $user['id']]
);

if (is_post()) {
    csrf_verify();
    $action = input('action', 'submit');

    if ($action === 'delete') {
        $cid = input_int('complaint_id');
        $own = db_one('SELECT id, reference_number FROM complaints WHERE id = ? AND passenger_id = ?', [$cid, $user['id']]);
        if (!$own) {
            flash('error', 'Complaint not found in your account.');
        } else {
            db_exec('DELETE FROM complaint_updates WHERE complaint_id = ?', [$cid]);
            db_exec('DELETE FROM complaints WHERE id = ? AND passenger_id = ?', [$cid, $user['id']]);
            audit('complaint_deleted', 'complaint', $cid, $own['reference_number']);
            flash('success', "Complaint {$own['reference_number']} deleted.");
        }
        redirect('complaints.php');
    }

    $recipient    = input('recipient_type') === 'traffic_police' ? 'traffic_police' : 'operator';
    $categoryRaw  = trim(input('category'));
    $desc         = mb_substr(input('description'), 0, 3000);
    $bookingRef   = strtoupper(trim(input('booking_ref')));
    $operatorText = trim(input('operator_search'));
    $operatorId   = input_int('operator_id');

    $booking = null;
    if ($bookingRef !== '') {
        foreach ($myBookings as $mb) {
            if (strtoupper($mb['booking_reference']) === $bookingRef) {
                $booking = $mb;
                break;
            }
        }
    }
    if ($booking && $recipient === 'operator') {
        $operatorId = (int) $booking['operator_id'];
    }
    if ($operatorId === 0 && $operatorText !== '') {
        $needle = mb_strtolower($operatorText);
        foreach ($operators as $o) {
            $ol = mb_strtolower($o['organization_name']);
            if ($ol === $needle || strpos($ol, $needle) === 0) {
                $operatorId = (int) $o['id'];
                break;
            }
        }
    }

    // Match category case-insensitively against COMPLAINT_CATEGORIES or accept typed value
    $category = '';
    foreach (COMPLAINT_CATEGORIES as $cat) {
        if (mb_strtolower($cat) === mb_strtolower($categoryRaw)) {
            $category = $cat;
            break;
        }
    }
    if ($category === '' && mb_strlen($categoryRaw) >= 3) {
        $category = mb_substr($categoryRaw, 0, 80);
    }

    $errors = [];
    if ($category === '') {
        $errors[] = 'Enter or select a complaint category.';
    }
    if (mb_strlen($desc) < 15) {
        $errors[] = 'Please describe what happened (at least 15 characters).';
    }
    if ($recipient === 'operator' && !in_array($operatorId, array_map('intval', array_column($operators, 'id')), true)) {
        $errors[] = 'You can only submit a complaint against an operator you have travelled with.';
    }

    if ($errors) {
        foreach ($errors as $er) {
            flash('error', $er);
        }
    } else {
        $ref = unique_reference('CMP', 'complaints', 'reference_number');
        db_exec('INSERT INTO complaints (reference_number, passenger_id, recipient_type, operator_id, booking_id, category, description, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$ref, $user['id'], $recipient, $recipient === 'operator' ? $operatorId : ($booking['operator_id'] ?? null),
             $booking['id'] ?? null, $category, $desc, 'submitted', now(), now()]);
        $cid = (int) db()->lastInsertId();

        if ($recipient === 'operator') {
            $opUser = (int) db_val('SELECT user_id FROM operators WHERE id = ?', [$operatorId]);
            if ($opUser) {
                notify($opUser, 'New complaint received', "{$ref}: {$category}", 'operator/complaints.php');
            }
        } else {
            foreach (db_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) {
                notify((int) $a['id'], 'New authority report recorded', "{$ref}: {$category}", 'admin/complaints.php');
            }
        }
        audit('complaint_submitted', 'complaint', $cid, $ref);
        flash('success', "Complaint {$ref} submitted. You can track its status below.");
        redirect('complaints.php');
    }
    redirect('complaints.php' . ($bookingRef ? '?booking=' . urlencode($bookingRef) : ''));
}

$complaints = db_all(
    'SELECT c.*, o.organization_name FROM complaints c LEFT JOIN operators o ON o.id = c.operator_id
     WHERE c.passenger_id = ? ORDER BY c.created_at DESC',
    [$user['id']]
);
$updates = [];
if ($complaints) {
    $ids = array_map('intval', array_column($complaints, 'id'));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT cu.*, u.full_name, u.role FROM complaint_updates cu JOIN users u ON u.id = cu.actor_id WHERE cu.complaint_id IN ($in) ORDER BY cu.created_at", $ids) as $u) {
        $updates[(int) $u['complaint_id']][] = $u;
    }
}

$prefBooking = input('booking');
$pageTitle = 'Complaints';
$passengerShell = true;
require __DIR__ . '/includes/header.php';
?>
<div class="dash-head">
    <div class="dash-crumb"><i class="fa-solid fa-house"></i> <span>/</span> <span>Complaints</span></div>
    <h1>Complaints &amp; Safety Reports</h1>
    <p>Report an issue to a bus operator or record a traffic safety complaint, and manage your submitted complaints below.</p>
</div>

<!-- Top Full-Width Horizontal Submit Form -->
<section class="card" style="margin-bottom:20px">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="submit">

        <div class="row between" style="margin-bottom:14px;flex-wrap:wrap;gap:12px">
            <div>
                <h2 style="margin:0 0 2px">Submit a complaint</h2>
                <div class="hint">Gantabya is <strong>not</strong> officially integrated with Nepal Traffic Police; authority reports are reviewed by the SuperAdmin. For emergencies call 100.</div>
            </div>
            <div class="radio-cards" style="margin:0;min-width:290px">
                <label><input type="radio" name="recipient_type" value="operator" checked> Operator</label>
                <label><input type="radio" name="recipient_type" value="traffic_police"> Traffic Police report</label>
            </div>
        </div>

        <!-- Traffic Police Direct 103 Helpline Panel (shown when Traffic Police report is selected) -->
        <div id="trafficPolicePanel" style="display:none;background:#fef2f2;border:1.5px solid #fecaca;border-radius:16px;padding:28px 24px;text-align:center;margin-top:8px">
            <span style="width:58px;height:58px;border-radius:50%;background:#fee2e2;color:#b91c1c;display:inline-flex;align-items:center;justify-content:center;font-size:1.5rem;margin-bottom:10px">
                <i class="fa-solid fa-phone-volume"></i>
            </span>
            <div style="font-size:.82rem;text-transform:uppercase;letter-spacing:.08em;color:#991b1b;font-weight:700">Nepal Traffic Police Helpline</div>
            <div style="font-size:2.6rem;font-weight:900;color:#b91c1c;letter-spacing:.04em;margin:4px 0 12px;line-height:1">103</div>
            <p class="muted" style="max-width:440px;margin:0 auto 16px;font-size:.9rem">For traffic violations, overcharging, reckless driving, or road emergencies in Nepal, call Nepal Traffic Police directly on <strong>103</strong>.</p>
            <a href="tel:103" class="btn btn-solid-pill" style="background:#b91c1c;border-color:#b91c1c;padding:11px 28px;text-decoration:none;font-size:1rem">
                <i class="fa-solid fa-phone"></i> Call 103 Now
            </a>
        </div>

        <div id="operatorComplaintFields">
        <div class="grid grid-3" style="margin-bottom:6px">
            <div class="field" style="position:relative">
                <label for="booking_ref">Related booking <span class="hint">(optional · type to search)</span></label>
                <input type="text" id="booking_ref" name="booking_ref" autocomplete="off" maxlength="20" value="<?= e($prefBooking) ?>" placeholder="Type booking ref (e.g. GG-...)...">
                <div id="bkSuggestBox" style="display:none;position:absolute;top:100%;left:0;right:0;z-index:30;margin-top:4px;background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:0 10px 24px rgba(15,23,42,.12);max-height:200px;overflow-y:auto"></div>
            </div>
            <div class="field">
                <label for="operator_id">Operator <span class="hint">(operators you travelled with)</span></label>
                <select id="operator_id" name="operator_id" required <?= !$operators ? 'disabled' : '' ?>>
                    <?php if (!$operators): ?>
                        <option value="0">— No travelled operators yet —</option>
                    <?php else: ?>
                        <option value="0">— Select operator —</option>
                        <?php foreach ($operators as $o): ?>
                            <option value="<?= (int) $o['id'] ?>"><?= e($o['organization_name']) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="field">
                <label for="category">Category</label>
                <select id="category" name="category" required>
                    <option value="">— Select category —</option>
                    <?php foreach (COMPLAINT_CATEGORIES as $cat): ?>
                        <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="field" style="margin-bottom:0">
            <label for="description">What happened?</label>
            <textarea id="description" name="description" required minlength="15" maxlength="3000" rows="3" style="min-height:84px;resize:none;overflow:hidden" placeholder="Date, time, bus number and what happened..."></textarea>
        </div>

        <div class="row between" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line);align-items:center;gap:10px;flex-wrap:wrap">
            <?php if (!$operators): ?>
                <span class="hint" style="margin:0;color:#b45309"><i class="fa-solid fa-circle-info"></i> You can submit an operator complaint after booking/travelling with an operator.</span>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
            <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px" <?= !$operators ? 'disabled' : '' ?>><i class="fa-regular fa-paper-plane"></i> Submit complaint</button>
        </div>
        </div>
    </form>
</section>

<!-- Bottom Full-Width My Complaints List -->
<section class="card">
    <div class="widget-head" style="margin-bottom:14px">
        <h2 style="margin:0">My complaints (<?= count($complaints) ?>)</h2>
    </div>
    <?php if (!$complaints): ?>
        <div class="empty"><i class="fa-regular fa-note-sticky" style="font-size:1.8rem;color:var(--brand);margin-bottom:8px"></i><p>You have not submitted any complaints.</p></div>
    <?php else: ?>
        <?php foreach ($complaints as $c): ?>
            <article class="summary-box" style="margin-bottom:12px">
                <div class="row between" style="gap:10px;flex-wrap:wrap">
                    <div><span class="ref"><?= e($c['reference_number']) ?></span> · <strong><?= e($c['category']) ?></strong></div>
                    <div class="row" style="gap:8px;align-items:center">
                        <?= status_badge($c['status']) ?>
                        <form method="post" style="margin:0" onsubmit="return confirm('Delete complaint <?= e($c['reference_number']) ?>?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="complaint_id" value="<?= (int) $c['id'] ?>">
                            <button class="btn btn-sm" type="submit" style="color:#b91c1c;border-color:#fecaca"><i class="fa-regular fa-trash-can"></i> Delete</button>
                        </form>
                    </div>
                </div>
                <div class="muted" style="font-size:.86rem;margin-top:4px">
                    <?php if ($c['recipient_type'] === 'operator'): ?>
                        Sent to operator: <?= e($c['organization_name'] ?? '—') ?>
                    <?php else: ?>
                        Traffic Police report — <em>recorded on Gantabya and reviewed by the SuperAdmin; not officially delivered to Nepal Traffic Police.</em>
                    <?php endif; ?>
                    · <?= e(fmt_datetime($c['created_at'])) ?>
                </div>
                <p style="white-space:pre-line;margin:8px 0 0"><?= e($c['description']) ?></p>
                <?php foreach ($updates[(int) $c['id']] ?? [] as $u): ?>
                    <div style="border-left:3px solid var(--brand);padding-left:10px;margin-top:10px">
                        <small><strong><?= e($u['role'] === 'admin' ? 'Gantabya Admin' : ($u['role'] === 'operator' ? 'Operator' : 'You')) ?></strong> · <?= e(fmt_datetime($u['created_at'])) ?> · <?= e(STATUS_LABELS[$u['status']][0] ?? $u['status']) ?></small>
                        <div style="white-space:pre-line"><?= e($u['message']) ?></div>
                    </div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<script>
(function () {
    var bookings   = <?= json_encode(array_map(fn($b) => ['ref' => $b['booking_reference'], 'label' => $b['booking_reference'] . ' · ' . $b['source'] . ' → ' . $b['destination'] . ' (' . $b['travel_date'] . ')', 'op_id' => (int) $b['operator_id'], 'op_name' => $b['organization_name'], 'source' => $b['source']], $myBookings), JSON_UNESCAPED_UNICODE) ?>;
    var operators  = <?= json_encode(array_map(fn($o) => ['id' => (int) $o['id'], 'name' => $o['organization_name']], $operators), JSON_UNESCAPED_UNICODE) ?>;
    var categories = <?= json_encode(array_values(COMPLAINT_CATEGORIES), JSON_UNESCAPED_UNICODE) ?>;

    function bindTypeahead(inputId, boxId, items, iconClass, getLabel, matchFn, onPick) {
        var inp = document.getElementById(inputId);
        var box = document.getElementById(boxId);
        if (!inp || !box) return;

        function render(q) {
            var term = (q || '').trim().toLowerCase();
            if (term === '') {
                box.style.display = 'none';
                box.innerHTML = '';
                return;
            }
            var matches = items.filter(function (it) { return matchFn(it, term); }).slice(0, 8);
            if (!matches.length) {
                box.style.display = 'none';
                box.innerHTML = '';
                return;
            }
            box.innerHTML = '';
            matches.forEach(function (it) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.style.cssText = 'display:flex;align-items:center;gap:8px;width:100%;text-align:left;padding:9px 12px;border:0;border-bottom:1px solid #f1f5f9;background:#fff;color:#0f172a;font-size:.86rem;cursor:pointer';
                btn.innerHTML = '<i class="' + iconClass + '" style="color:#2e7d5b;font-size:.82rem"></i> <span>' + getLabel(it).replace(/</g, '&lt;') + '</span>';
                btn.addEventListener('mouseenter', function () { btn.style.background = '#f0fdf4'; });
                btn.addEventListener('mouseleave', function () { btn.style.background = '#fff'; });
                btn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    onPick(it, inp);
                    box.style.display = 'none';
                });
                box.appendChild(btn);
            });
            box.style.display = 'block';
        }

        inp.addEventListener('input', function () { render(inp.value); });
        inp.addEventListener('blur', function () {
            setTimeout(function () { box.style.display = 'none'; }, 120);
        });
    }

    bindTypeahead(
        'booking_ref', 'bkSuggestBox', bookings, 'fa-solid fa-ticket',
        function (b) { return b.label; },
        function (b, t) { return b.ref.toLowerCase().indexOf(t) === 0 || b.source.toLowerCase().indexOf(t) === 0; },
        function (b, inp) {
            inp.value = b.ref;
            var opSel = document.getElementById('operator_id');
            if (opSel) opSel.value = String(b.op_id);
        }
    );

    // Toggle between Operator complaint form and Traffic Police 103 helpline
    var opFields = document.getElementById('operatorComplaintFields');
    var tpPanel  = document.getElementById('trafficPolicePanel');
    function syncRecipient() {
        var sel = document.querySelector('input[name="recipient_type"]:checked');
        var isPolice = sel && sel.value === 'traffic_police';
        if (opFields) opFields.style.display = isPolice ? 'none' : 'block';
        if (tpPanel)  tpPanel.style.display  = isPolice ? 'block' : 'none';
    }
    document.querySelectorAll('input[name="recipient_type"]').forEach(function (r) {
        r.addEventListener('change', syncRecipient);
    });
    syncRecipient();

    // Auto-grow textarea with text length (no manual resize handle)
    var descTa = document.getElementById('description');
    if (descTa) {
        function autoGrow() {
            descTa.style.height = 'auto';
            descTa.style.height = Math.max(84, descTa.scrollHeight) + 'px';
        }
        descTa.addEventListener('input', autoGrow);
        autoGrow();
    }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
