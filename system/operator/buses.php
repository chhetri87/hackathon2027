<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$op   = require_operator();
$opId = (int) $op['id'];

// Auto-add media/document/driver columns on existing databases
foreach ([
    'ALTER TABLE buses ADD COLUMN description TEXT NULL AFTER amenities',
    'ALTER TABLE buses ADD COLUMN bus_photos TEXT NULL AFTER description',
    'ALTER TABLE buses ADD COLUMN bus_document VARCHAR(255) NULL AFTER bus_photos',
    'ALTER TABLE buses ADD COLUMN driver_name VARCHAR(120) NULL AFTER bus_document',
    'ALTER TABLE buses ADD COLUMN driver_photo VARCHAR(255) NULL AFTER driver_name',
] as $ddl) {
    try {
        db()->exec($ddl);
    } catch (PDOException $ignored) {}
}

function save_bus_upload(array $file, string $prefix, array $allowedMimes, int $maxBytes): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > $maxBytes) {
        throw new DomainException('Uploaded file is too large or failed to upload.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime])) {
        throw new DomainException('Unsupported file format uploaded.');
    }
    $dir = __DIR__ . '/../assets/uploads/buses';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $fname = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
        throw new DomainException('Could not save uploaded file.');
    }
    return 'assets/uploads/buses/' . $fname;
}

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'add_bus') {
        $name       = mb_substr(input('bus_name'), 0, 120);
        $reg        = mb_strtoupper(mb_substr(input('registration_number'), 0, 40));
        $capacity   = input_int('capacity');
        $type       = mb_substr(input('bus_type', 'Standard'), 0, 40);
        $amenities  = mb_substr(input('amenities'), 0, 255);
        $desc       = mb_substr(input('description'), 0, 2000);
        $driverName = mb_substr(input('driver_name'), 0, 120);

        if (mb_strlen($name) < 2 || mb_strlen($reg) < 4) {
            flash('error', 'Enter a bus name and registration number.');
        } elseif ($capacity < 8 || $capacity > 60) {
            flash('error', 'Capacity must be between 8 and 60 seats.');
        } elseif (db_val('SELECT 1 FROM buses WHERE registration_number = ?', [$reg])) {
            flash('error', 'A bus with this registration number already exists.');
        } else {
            $imgMimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            $docMimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

            try {
                // Multiple bus photos (up to 5)
                $busPhotos = [];
                if (!empty($_FILES['bus_photos']['name']) && is_array($_FILES['bus_photos']['name'])) {
                    $totalFiles = min(5, count($_FILES['bus_photos']['name']));
                    for ($i = 0; $i < $totalFiles; $i++) {
                        $single = [
                            'name'     => $_FILES['bus_photos']['name'][$i] ?? '',
                            'tmp_name' => $_FILES['bus_photos']['tmp_name'][$i] ?? '',
                            'error'    => $_FILES['bus_photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                            'size'     => $_FILES['bus_photos']['size'][$i] ?? 0,
                        ];
                        $saved = save_bus_upload($single, 'bus', $imgMimes, 3 * 1024 * 1024);
                        if ($saved) {
                            $busPhotos[] = $saved;
                        }
                    }
                }

                // Bus document (bluebook / permit / insurance)
                $docPath = !empty($_FILES['bus_document'])
                    ? save_bus_upload($_FILES['bus_document'], 'doc', $docMimes, 5 * 1024 * 1024)
                    : null;

                // Driver photo
                $driverPhoto = !empty($_FILES['driver_photo'])
                    ? save_bus_upload($_FILES['driver_photo'], 'driver', $imgMimes, 3 * 1024 * 1024)
                    : null;

                $pdo = db();
                $pdo->beginTransaction();
                try {
                    db_exec(
                        'INSERT INTO buses (operator_id, bus_name, registration_number, capacity, bus_type, amenities, description, bus_photos, bus_document, driver_name, driver_photo, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                        [
                            $opId, $name, $reg, $capacity, $type ?: 'Standard',
                            $amenities ?: null, $desc ?: null,
                            $busPhotos ? json_encode($busPhotos) : null,
                            $docPath, $driverName ?: null, $driverPhoto, now(),
                        ]
                    );
                    $busId = (int) $pdo->lastInsertId();
                    create_bus_seats($busId, $capacity);
                    audit('bus_added', 'bus', $busId, "{$name} ({$reg})");
                    $pdo->commit();
                    flash('success', "Added bus {$name} with {$capacity} seats.");
                } catch (Throwable $t) {
                    $pdo->rollBack();
                    throw $t;
                }
            } catch (DomainException $ex) {
                flash('error', $ex->getMessage());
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

$pageTitle     = 'Buses & seats';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
    <h2>Add a bus</h2>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_bus">
        <div class="grid grid-4">
            <div class="field">
                <label for="bus_name">Bus name</label>
                <input type="text" id="bus_name" name="bus_name" required maxlength="120" placeholder="e.g. Mountain Express 3">
            </div>
            <div class="field">
                <label for="registration_number">Registration / plate number</label>
                <input type="text" id="registration_number" name="registration_number" required maxlength="40" placeholder="e.g. BA 2 KHA 9090">
            </div>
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

        <div class="grid grid-3">
            <div class="field">
                <label for="amenities">Amenities <span class="hint">(optional)</span></label>
                <input type="text" id="amenities" name="amenities" maxlength="255" placeholder="Luggage carrier, Phone charging">
            </div>
            <div class="field">
                <label for="driver_name">Driver name</label>
                <input type="text" id="driver_name" name="driver_name" maxlength="120" placeholder="e.g. Hari Bahadur Thapa">
            </div>
            <div class="field">
                <label for="description">Bus description</label>
                <input type="text" id="description" name="description" maxlength="2000" placeholder="Condition, seating comfort, luggage space...">
            </div>
        </div>

        <div class="grid grid-3">
            <div class="field">
                <label>Bus photos <span class="hint">(up to 5 · PNG/JPG/WEBP)</span></label>
                <div class="multi-uploader" data-bus-uploader data-max="5">
                    <input type="file" id="bus_photos" name="bus_photos[]" multiple accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden>
                    <input type="file" data-bus-picker accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden>
                    <div class="photo-previews" data-photo-previews></div>
                    <button type="button" class="upload-zone-btn" data-add-photo>
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <span data-add-label>Upload Bus Photo</span>
                    </button>
                </div>
            </div>
            <div class="field">
                <label for="bus_document">Bus documents <span class="hint">(Bluebook / Permit / PDF)</span></label>
                <label class="file-picker-box" for="bus_document">
                    <i class="fa-regular fa-file-lines"></i>
                    <span data-file-name="bus_document">Choose document (PDF / Image)</span>
                </label>
                <input type="file" id="bus_document" name="bus_document" accept=".pdf,.png,.jpg,.jpeg,.webp,application/pdf,image/png,image/jpeg,image/webp" hidden data-pretty-file>
            </div>
            <div class="field">
                <label for="driver_photo">Driver photo <span class="hint">(PNG/JPG/WEBP)</span></label>
                <label class="file-picker-box" for="driver_photo">
                    <i class="fa-regular fa-id-badge"></i>
                    <span data-file-name="driver_photo">Choose driver photo</span>
                </label>
                <input type="file" id="driver_photo" name="driver_photo" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden data-pretty-file>
            </div>
        </div>

        <div class="row" style="justify-content:flex-end;margin-top:4px">
            <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px"><i class="fa-solid fa-plus"></i> Add Bus</button>
        </div>
    </form>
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

<section class="card">
    <h2>My buses (<?= count($buses) ?>)</h2>
    <?php if (!$buses): ?>
        <div class="empty"><div class="icon">🚌</div><p>No buses yet. Use the form above to add your first bus.</p></div>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Bus &amp; Media</th><th>Driver &amp; Docs</th><th>Seats</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($buses as $b):
                $photos = $b['bus_photos'] ? (json_decode($b['bus_photos'], true) ?: []) : []; ?>
                <tr>
                    <td>
                        <div class="row" style="align-items:flex-start;flex-wrap:nowrap">
                            <?php if ($photos): ?>
                                <img src="<?= e(url($photos[0])) ?>" alt="<?= e($b['bus_name']) ?>" style="width:62px;height:46px;object-fit:cover;border-radius:8px;border:1px solid var(--line);flex:none">
                            <?php endif; ?>
                            <div>
                                <strong><?= e($b['bus_name']) ?></strong> <span class="tag"><?= e($b['bus_type']) ?></span><br>
                                <small><?= e($b['registration_number']) ?></small>
                                <?php if ($b['description']): ?><br><small class="muted"><?= e(mb_strimwidth($b['description'], 0, 90, '…')) ?></small><?php endif; ?>
                                <?php if ($b['amenities']): ?><br><small class="muted"><?= e($b['amenities']) ?></small><?php endif; ?>
                                <?php if (count($photos) > 1): ?><br><small style="color:var(--brand)"><?= count($photos) ?> photos</small><?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td>
                        <?php if ($b['driver_photo'] || $b['driver_name']): ?>
                            <div class="row" style="gap:8px;margin-bottom:4px">
                                <?php if ($b['driver_photo']): ?>
                                    <img src="<?= e(url($b['driver_photo'])) ?>" alt="Driver" style="width:30px;height:30px;border-radius:50%;object-fit:cover;border:1px solid var(--brand)">
                                <?php endif; ?>
                                <small><strong><?= e($b['driver_name'] ?: 'Driver assigned') ?></strong></small>
                            </div>
                        <?php else: ?>
                            <small class="muted">No driver photo</small><br>
                        <?php endif; ?>
                        <?php if ($b['bus_document']): ?>
                            <a href="<?= e(url($b['bus_document'])) ?>" target="_blank" rel="noopener" style="font-size:.8rem"><i class="fa-regular fa-file-lines"></i> View document</a>
                        <?php else: ?>
                            <small class="muted">No document</small>
                        <?php endif; ?>
                    </td>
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
<?php require __DIR__ . '/../includes/footer.php'; ?>
