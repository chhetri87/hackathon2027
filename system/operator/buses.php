<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_bus') {
        $name      = mb_substr(input('bus_name'), 0, 120);
        $reg       = mb_strtoupper(mb_substr(input('registration_number'), 0, 40));
        $capacity  = input_int('capacity');
        $type      = mb_substr(input('bus_type', 'Standard'), 0, 40);
        $amenities = mb_substr(input('amenities'), 0, 255);

        if (mb_strlen($name) < 2 || mb_strlen($reg) < 4) {
            flash('error', 'Enter a bus name and registration number.');
        } elseif ($capacity < 8 || $capacity > 60) {
            flash('error', 'Capacity must be between 8 and 60 seats.');
        } elseif (db_val('SELECT 1 FROM buses WHERE registration_number = ?', [$reg])) {
            flash('error', 'A bus with this registration number already exists.');
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                db_exec('INSERT INTO buses (operator_id, bus_name, registration_number, capacity, bus_type, amenities, created_at) VALUES (?,?,?,?,?,?,?)',
                    [$opId, $name, $reg, $capacity, $type ?: 'Standard', $amenities ?: null, now()]);
                $busId = (int) $pdo->lastInsertId();
                create_bus_seats($busId, $capacity);
                audit('bus_added', 'bus', $busId, "{$name} ({$reg})");
                $pdo->commit();
                flash('success', "Added bus {$name} with {$capacity} seats.");
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
        }
    } elseif ($action === 'toggle_bus') {
        $busId = input_int('bus_id');
        $bus = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ?', [$busId, $opId]);
        if ($bus) {
            $next = $bus['active'] ? 0 : 1;
            db_exec('UPDATE buses SET active = ? WHERE id = ?', [$next, $busId]);
            audit($next ? 'bus_activated' : 'bus_deactivated', 'bus', $busId, $bus['bus_name']);
            flash('success', $bus['bus_name'] . ($next ? ' activated.' : ' deactivated.'));
        }
    } elseif ($action === 'toggle_seat') {
        $seatId = input_int('seat_id');
        $seat = db_one(
            'SELECT st.*, b.id AS bus_id FROM seats st JOIN buses b ON b.id = st.bus_id WHERE st.id = ? AND b.operator_id = ?',
            [$seatId, $opId]
        );
        if ($seat) {
            $next = $seat['active'] ? 0 : 1;
            db_exec('UPDATE seats SET active = ? WHERE id = ?', [$next, $seatId]);
            flash('success', "Seat {$seat['seat_number']} " . ($next ? 'enabled.' : 'disabled.'));
            redirect('operator/buses.php?seats=' . (int) $seat['bus_id']);
        }
    }
    redirect('operator/buses.php');
}

$buses = db_all(
    'SELECT b.*, (SELECT COUNT(*) FROM seats st WHERE st.bus_id = b.id AND st.active = 1) AS active_seats
     FROM buses b WHERE b.operator_id = ? ORDER BY b.active DESC, b.id DESC',
    [$opId]
);

$viewBusId = input_int('seats');
$viewBus   = null;
$viewSeats = [];
if ($viewBusId) {
    $viewBus = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ?', [$viewBusId, $opId]);
    if ($viewBus) {
        $viewSeats = db_all('SELECT * FROM seats WHERE bus_id = ? ORDER BY seat_row, seat_col', [$viewBusId]);
    }
}

$pageTitle = 'Buses & seats';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/_nav.php';
?>
<div class="grid grid-side">
    <div>
        <section class="card">
            <h2>My buses</h2>
            <?php if (!$buses): ?>
                <div class="empty"><div class="icon">🚌</div><p>No buses yet. Add your first bus on the right.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Bus</th><th>Type</th><th>Seats</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($buses as $b): ?>
                        <tr>
                            <td><strong><?= e($b['bus_name']) ?></strong><br><small><?= e($b['registration_number']) ?></small>
                                <?php if ($b['amenities']): ?><br><small class="muted"><?= e($b['amenities']) ?></small><?php endif; ?></td>
                            <td><?= e($b['bus_type']) ?></td>
                            <td><?= (int) $b['active_seats'] ?> / <?= (int) $b['capacity'] ?></td>
                            <td><?= status_badge($b['active'] ? 'active' : 'suspended') ?></td>
                            <td class="actions">
                                <a class="btn btn-sm" href="<?= e(url('operator/buses.php?seats=' . $b['id'])) ?>">Seats</a>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_bus">
                                    <input type="hidden" name="bus_id" value="<?= (int) $b['id'] ?>">
                                    <button class="btn btn-sm" type="submit"><?= $b['active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($viewBus): ?>
        <section class="card">
            <div class="row between">
                <h2>Seat layout · <?= e($viewBus['bus_name']) ?></h2>
                <a class="btn btn-sm" href="<?= e(url('operator/buses.php')) ?>">Close</a>
            </div>
            <p class="hint">Click a seat to enable or disable it (e.g. broken or staff seat). Disabled seats will not be offered to passengers.</p>
            <div class="bus-shell">
                <div class="bus-front"><span>Door</span><span>🛞 Driver</span></div>
                <div class="seat-grid">
                    <?php foreach ($viewSeats as $st):
                        $col = (int) $st['seat_col'];
                        $gridCol = $col <= 2 ? $col : $col + 1; ?>
                        <form method="post" style="margin:0;grid-column:<?= $gridCol ?>;grid-row:<?= (int) $st['seat_row'] ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_seat">
                            <input type="hidden" name="seat_id" value="<?= (int) $st['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-block" style="<?= $st['active'] ? 'border-color:var(--brand)' : 'background:#e5e7eb;color:#9ca3af;text-decoration:line-through' ?>" title="Toggle seat <?= e($st['seat_number']) ?>">
                                <?= e($st['seat_number']) ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </div>

    <aside class="card">
        <h2>Add a bus</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_bus">
            <div class="field">
                <label for="bus_name">Bus name</label>
                <input type="text" id="bus_name" name="bus_name" required maxlength="120" placeholder="e.g. Mountain Express 3">
            </div>
            <div class="field">
                <label for="registration_number">Registration / plate number</label>
                <input type="text" id="registration_number" name="registration_number" required maxlength="40" placeholder="e.g. BA 2 KHA 9090">
            </div>
            <div class="grid grid-2">
                <div class="field">
                    <label for="capacity">Total seats</label>
                    <input type="number" id="capacity" name="capacity" required min="8" max="60" value="32">
                </div>
                <div class="field">
                    <label for="bus_type">Bus type</label>
                    <select id="bus_type" name="bus_type">
                        <option>Standard</option>
                        <option>Deluxe</option>
                        <option>Tourist</option>
                        <option>Microbus</option>
                        <option>AC Deluxe</option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="amenities">Amenities <span class="hint">(optional)</span></label>
                <input type="text" id="amenities" name="amenities" maxlength="255" placeholder="Luggage carrier, Phone charging">
            </div>
            <button class="btn btn-primary btn-block" type="submit">Add bus</button>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
