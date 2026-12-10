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
        $quotaCheck = operator_vehicle_quota($opId);
        if ($quotaCheck['remaining'] <= 0) {
            flash('warn', 'Your first ' . OPERATOR_FREE_VEHICLES . ' vehicles are free. Pay ' . npr(VEHICLE_SLOT_MONTHLY_FEE) . '/month per additional vehicle to unlock a new slot.');
            redirect('operator/vehicle_slot_payment.php');
        }
        $name       = mb_substr(input('bus_name'), 0, 120);
        $reg        = mb_strtoupper(mb_substr(input('registration_number'), 0, 40));
        $capacity   = input_int('capacity');
        $type       = mb_substr(input('bus_type', 'Standard'), 0, 40);
        $amenities  = mb_substr(input('amenities'), 0, 255);
        $desc       = mb_substr(input('description'), 0, 2000);
        $driverName = mb_substr(input('driver_name'), 0, 120);

        if (mb_strlen($name) < 2 || mb_strlen($reg) < 4) {
            flash('error', 'Enter a vehicle name and registration number.');
        } elseif ($capacity < 4 || $capacity > 60) {
            flash('error', 'Capacity must be between 4 and 60 seats.');
        } elseif (db_val('SELECT 1 FROM buses WHERE registration_number = ?', [$reg])) {
            flash('error', 'A vehicle with this registration number already exists.');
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
                    create_bus_seats($busId, $capacity, $type ?: 'Standard');
                    audit('bus_added', 'bus', $busId, "{$name} ({$reg})");

                    $extraMsg = '';
                    if (input('publish_route_schedule') === '1') {
                        $rSrc  = trim(mb_substr(input('route_source'), 0, 80));
                        $rDst  = trim(mb_substr(input('route_destination'), 0, 80));
                        $rDur  = max(15, min(2880, input_int('route_duration', 240)));
                        $sDate = trim(input('sched_date'));
                        $sTime = trim(input('sched_time'));
                        $sFare = (float) input('sched_fare');
                        $dObj  = DateTime::createFromFormat('Y-m-d', $sDate);
                        $tObj  = DateTime::createFromFormat('H:i', $sTime);

                        if (mb_strlen($rSrc) < 2 || mb_strlen($rDst) < 2 || mb_strtolower($rSrc) === mb_strtolower($rDst)) {
                            throw new DomainException('Enter valid, different Source and Destination to publish a route with this vehicle.');
                        }
                        if (!$dObj || $dObj->format('Y-m-d') !== $sDate || $sDate < date('Y-m-d')) {
                            throw new DomainException('Choose today or a future travel date for the initial schedule.');
                        }
                        if (!$tObj) {
                            throw new DomainException('Enter a valid departure time for the initial schedule.');
                        }
                        if ($sFare < 20 || $sFare > 50000) {
                            throw new DomainException('Fare must be between Rs. 20 and Rs. 50,000.');
                        }

                        $rRow = db_one(
                            'SELECT * FROM routes WHERE operator_id = ? AND LOWER(source) = LOWER(?) AND LOWER(destination) = LOWER(?) ORDER BY active DESC, id ASC LIMIT 1',
                            [$opId, $rSrc, $rDst]
                        );
                        if ($rRow) {
                            $routeId = (int) $rRow['id'];
                            if (!(int) $rRow['active']) {
                                db_exec('UPDATE routes SET active = 1 WHERE id = ?', [$routeId]);
                            }
                            $rDur = (int) ($rRow['estimated_duration_min'] ?: $rDur);
                        } else {
                            db_exec(
                                'INSERT INTO routes (operator_id, source, destination, estimated_duration_min, created_at) VALUES (?,?,?,?,?)',
                                [$opId, $rSrc, $rDst, $rDur, now()]
                            );
                            $routeId = (int) $pdo->lastInsertId();
                            $stopsRaw = trim(input('route_stops'));
                            if ($stopsRaw !== '') {
                                $sOrder = 1;
                                foreach (preg_split('/\r?\n/', $stopsRaw) as $sLine) {
                                    $sLine = trim($sLine);
                                    if ($sLine === '') continue;
                                    $sp = array_map('trim', explode(',', $sLine, 2));
                                    $sNm = mb_substr($sp[0], 0, 80);
                                    $sMin = isset($sp[1]) && is_numeric($sp[1]) ? max(0, (int) $sp[1]) : 0;
                                    if ($sNm !== '') {
                                        db_exec('INSERT INTO route_stops (route_id, stop_name, stop_order, minutes_from_start) VALUES (?,?,?,?)',
                                            [$routeId, $sNm, $sOrder++, $sMin]);
                                    }
                                }
                            }
                            audit('route_added', 'route', $routeId, "{$rSrc} → {$rDst} (published with vehicle {$name})");
                        }

                        $depFull = $tObj->format('H:i:00');
                        $arrFull = date('H:i:s', strtotime($depFull) + $rDur * 60);
                        db_exec(
                            'INSERT INTO schedules (bus_id, route_id, travel_date, departure_time, arrival_time, fare, created_at) VALUES (?,?,?,?,?,?,?)',
                            [$busId, $routeId, $sDate, $depFull, $arrFull, $sFare, now()]
                        );
                        $sid = (int) $pdo->lastInsertId();
                        audit('schedule_added', 'schedule', $sid, "{$rSrc} → {$rDst} on {$sDate} {$depFull} (published with vehicle {$name})");
                        $extraMsg = " Published route {$rSrc} → {$rDst} and initial schedule on " . fmt_date($sDate) . '.';
                    }

                    $pdo->commit();
                    flash('success', "Added vehicle {$name} ({$type}) with {$capacity} seats." . $extraMsg);
                } catch (Throwable $t) {
                    $pdo->rollBack();
                    throw $t;
                }
            } catch (DomainException $ex) {
                flash('error', $ex->getMessage());
            }
        }
    } elseif ($action === 'edit_bus') {
        $busId      = input_int('bus_id');
        $existing   = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ?', [$busId, $opId]);
        $name       = mb_substr(input('bus_name'), 0, 120);
        $reg        = mb_strtoupper(mb_substr(input('registration_number'), 0, 40));
        $type       = mb_substr(input('bus_type', 'Standard'), 0, 40);
        $amenities  = mb_substr(input('amenities'), 0, 255);
        $desc       = mb_substr(input('description'), 0, 2000);
        $driverName = mb_substr(input('driver_name'), 0, 120);

        if (!$existing) {
            flash('error', 'Vehicle not found in your fleet.');
        } elseif (mb_strlen($name) < 2 || mb_strlen($reg) < 4) {
            flash('error', 'Enter a vehicle name and registration number.');
        } elseif (db_val('SELECT 1 FROM buses WHERE registration_number = ? AND id <> ?', [$reg, $busId])) {
            flash('error', 'Another vehicle already uses that registration number.');
        } else {
            $imgMimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            $docMimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
            try {
                $newPhotos = [];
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
                        if ($saved) $newPhotos[] = $saved;
                    }
                }
                $photosJson  = $newPhotos ? json_encode($newPhotos) : ($existing['bus_photos'] ?? null);
                $docPath     = (!empty($_FILES['bus_document']) ? save_bus_upload($_FILES['bus_document'], 'doc', $docMimes, 5 * 1024 * 1024) : null) ?: ($existing['bus_document'] ?? null);
                $driverPhoto = (!empty($_FILES['driver_photo']) ? save_bus_upload($_FILES['driver_photo'], 'driver', $imgMimes, 3 * 1024 * 1024) : null) ?: ($existing['driver_photo'] ?? null);

                db_exec(
                    'UPDATE buses
                     SET bus_name = ?, registration_number = ?, bus_type = ?, amenities = ?, description = ?,
                         bus_photos = ?, bus_document = ?, driver_name = ?, driver_photo = ?
                     WHERE id = ? AND operator_id = ?',
                    [$name, $reg, $type ?: 'Standard', $amenities ?: null, $desc ?: null, $photosJson, $docPath, $driverName ?: null, $driverPhoto, $busId, $opId]
                );
                audit('bus_updated', 'bus', $busId, "{$name} ({$reg})");

                $extraMsg = '';
                if (input('publish_route_schedule') === '1') {
                    $rSrc  = trim(mb_substr(input('route_source'), 0, 80));
                    $rDst  = trim(mb_substr(input('route_destination'), 0, 80));
                    $rDur  = max(15, min(2880, input_int('route_duration', 240)));
                    $sDate = trim(input('sched_date'));
                    $sTime = trim(input('sched_time'));
                    $sFare = (float) input('sched_fare');
                    $dObj  = DateTime::createFromFormat('Y-m-d', $sDate);
                    $tObj  = DateTime::createFromFormat('H:i', $sTime);

                    if (mb_strlen($rSrc) < 2 || mb_strlen($rDst) < 2) {
                        throw new DomainException('Enter both Route From (Start) and Route To (End) to publish a route.');
                    }
                    if (mb_strtolower($rSrc) === mb_strtolower($rDst)) {
                        throw new DomainException('Route start and end must be different.');
                    }
                    if (!$dObj || $dObj->format('Y-m-d') !== $sDate || $sDate < date('Y-m-d')) {
                        throw new DomainException('Choose today or a future travel date for the schedule.');
                    }
                    if (!$tObj) {
                        throw new DomainException('Choose a valid departure time.');
                    }
                    if ($sFare < 20 || $sFare > 50000) {
                        throw new DomainException('Fare per seat must be between NPR 20 and NPR 50,000.');
                    }

                    $pdo = db();
                    $existingRoute = db_one(
                        'SELECT id FROM routes WHERE operator_id = ? AND LOWER(source) = LOWER(?) AND LOWER(destination) = LOWER(?) LIMIT 1',
                        [$opId, $rSrc, $rDst]
                    );
                    if ($existingRoute) {
                        $routeId = (int) $existingRoute['id'];
                        db_exec('UPDATE routes SET active = 1, estimated_duration_min = ? WHERE id = ?', [$rDur, $routeId]);
                    } else {
                        $rq = operator_module_quota($opId, 'route');
                        if ($rq['remaining'] <= 0) {
                            flash('warn', 'Vehicle updated! Your first ' . OPERATOR_FREE_VEHICLES . ' routes are free — pay ' . npr(VEHICLE_SLOT_MONTHLY_FEE) . '/month to unlock an extra route slot.');
                            redirect('operator/vehicle_slot_payment.php?module=route');
                        }
                        db_exec(
                            'INSERT INTO routes (operator_id, source, destination, estimated_duration_min, active, created_at) VALUES (?,?,?,?,1,?)',
                            [$opId, $rSrc, $rDst, $rDur, now()]
                        );
                        $routeId = (int) $pdo->lastInsertId();
                        $stopsRaw = trim(input('route_stops'));
                        if ($stopsRaw !== '') {
                            $sOrder = 1;
                            foreach (preg_split('/\r?\n/', $stopsRaw) as $sLine) {
                                $sLine = trim($sLine);
                                if ($sLine === '') continue;
                                $sp = array_map('trim', explode(',', $sLine, 2));
                                $sNm = mb_substr($sp[0], 0, 80);
                                $sMin = isset($sp[1]) && is_numeric($sp[1]) ? max(0, (int) $sp[1]) : 0;
                                if ($sNm !== '') {
                                    db_exec('INSERT INTO route_stops (route_id, stop_name, stop_order, minutes_from_start) VALUES (?,?,?,?)',
                                        [$routeId, $sNm, $sOrder++, $sMin]);
                                }
                            }
                        }
                        audit('route_added', 'route', $routeId, "{$rSrc} → {$rDst} (published while editing vehicle {$name})");
                    }

                    $depFull = $tObj->format('H:i:00');
                    $arrFull = date('H:i:s', strtotime($depFull) + $rDur * 60);
                    db_exec(
                        'INSERT INTO schedules (bus_id, route_id, travel_date, departure_time, arrival_time, fare, created_at) VALUES (?,?,?,?,?,?,?)',
                        [$busId, $routeId, $sDate, $depFull, $arrFull, $sFare, now()]
                    );
                    $sid = (int) $pdo->lastInsertId();
                    audit('schedule_added', 'schedule', $sid, "{$rSrc} → {$rDst} on {$sDate} {$depFull} (published while editing vehicle {$name})");
                    $extraMsg = " Published route {$rSrc} → {$rDst} and schedule on " . fmt_date($sDate) . '.';
                }

                flash('success', "Updated vehicle {$name}!" . $extraMsg);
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
    } elseif ($action === 'delete_bus') {
        $busId = input_int('bus_id');
        $bus = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ?', [$busId, $opId]);
        if ($bus) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $schedIds = array_map('intval', array_column(db_all('SELECT id FROM schedules WHERE bus_id = ?', [$busId]), 'id'));
                if ($schedIds) {
                    $sph = implode(',', array_fill(0, count($schedIds), '?'));
                    $bkIds = array_map('intval', array_column(db_all("SELECT id FROM bookings WHERE schedule_id IN ({$sph})", $schedIds), 'id'));
                    db_exec("DELETE FROM booking_seats WHERE schedule_id IN ({$sph})", $schedIds);
                    if ($bkIds) {
                        $bph = implode(',', array_fill(0, count($bkIds), '?'));
                        db_exec("DELETE FROM tickets WHERE booking_id IN ({$bph})", $bkIds);
                        foreach (['complaints', 'lost_found_reports', 'reviews'] as $refTbl) {
                            try { db_exec("UPDATE {$refTbl} SET booking_id = NULL WHERE booking_id IN ({$bph})", $bkIds); } catch (Throwable $ignored) {}
                        }
                        db_exec("DELETE FROM bookings WHERE id IN ({$bph})", $bkIds);
                    }
                    try { db_exec("DELETE FROM trips WHERE schedule_id IN ({$sph})", $schedIds); } catch (Throwable $ignored) {}
                    db_exec("DELETE FROM schedules WHERE id IN ({$sph})", $schedIds);
                }
                try { db_exec('DELETE FROM bus_locations WHERE bus_id = ?', [$busId]); } catch (Throwable $ignored) {}
                db_exec('DELETE FROM seats WHERE bus_id = ?', [$busId]);
                db_exec('DELETE FROM buses WHERE id = ? AND operator_id = ?', [$busId, $opId]);
                audit('bus_deleted', 'bus', $busId, "{$bus['bus_name']} ({$bus['registration_number']})");
                $pdo->commit();
                flash('success', "Deleted vehicle {$bus['bus_name']} ({$bus['registration_number']}).");
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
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
    } elseif ($action === 'toggle_route') {
        $routeId = input_int('route_id');
        $r = db_one('SELECT * FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
        if ($r) {
            $next = $r['active'] ? 0 : 1;
            db_exec('UPDATE routes SET active = ? WHERE id = ?', [$next, $routeId]);
            audit($next ? 'route_unblocked' : 'route_blocked', 'route', $routeId, "{$r['source']} → {$r['destination']}");
            flash('success', "Route {$r['source']} → {$r['destination']} " . ($next ? 'unblocked.' : 'blocked.'));
        }
    } elseif ($action === 'delete_route') {
        $routeId = input_int('route_id');
        $r = db_one('SELECT * FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
        if ($r) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $schedIds = array_map('intval', array_column(db_all('SELECT id FROM schedules WHERE route_id = ?', [$routeId]), 'id'));
                if ($schedIds) {
                    $sph = implode(',', array_fill(0, count($schedIds), '?'));
                    $bkIds = array_map('intval', array_column(db_all("SELECT id FROM bookings WHERE schedule_id IN ({$sph})", $schedIds), 'id'));
                    db_exec("DELETE FROM booking_seats WHERE schedule_id IN ({$sph})", $schedIds);
                    if ($bkIds) {
                        $bph = implode(',', array_fill(0, count($bkIds), '?'));
                        db_exec("DELETE FROM tickets WHERE booking_id IN ({$bph})", $bkIds);
                        foreach (['complaints', 'lost_found_reports', 'reviews'] as $refTbl) {
                            try { db_exec("UPDATE {$refTbl} SET booking_id = NULL WHERE booking_id IN ({$bph})", $bkIds); } catch (Throwable $ignored) {}
                        }
                        db_exec("DELETE FROM bookings WHERE id IN ({$bph})", $bkIds);
                    }
                    try { db_exec("DELETE FROM trips WHERE schedule_id IN ({$sph})", $schedIds); } catch (Throwable $ignored) {}
                    db_exec("DELETE FROM schedules WHERE id IN ({$sph})", $schedIds);
                }
                db_exec('DELETE FROM route_stops WHERE route_id = ?', [$routeId]);
                db_exec('DELETE FROM routes WHERE id = ? AND operator_id = ?', [$routeId, $opId]);
                audit('route_deleted', 'route', $routeId, "{$r['source']} → {$r['destination']}");
                $pdo->commit();
                flash('success', "Deleted route {$r['source']} → {$r['destination']}.");
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
        }
    }
    redirect('operator/buses.php');
}

$buses = db_all(
    "SELECT b.*,
            (SELECT COUNT(*) FROM seats st WHERE st.bus_id = b.id AND st.active = 1) AS active_seats,
            (SELECT COUNT(*) FROM booking_seats bs JOIN schedules s ON s.id = bs.schedule_id WHERE s.bus_id = b.id AND s.status = 'scheduled' AND s.travel_date >= CURDATE() AND bs.is_active = 1) AS booked_seats,
            (SELECT COUNT(*) FROM bookings bk JOIN tickets t ON t.booking_id = bk.id JOIN schedules s ON s.id = bk.schedule_id WHERE s.bus_id = b.id AND bk.status IN ('approved','completed')) AS ticketed_count
     FROM buses b WHERE b.operator_id = ? ORDER BY b.active DESC, b.id DESC",
    [$opId]
);

$opRoutes = db_all('SELECT * FROM routes WHERE operator_id = ? ORDER BY active DESC, id DESC', [$opId]);
$opStopsByRoute = [];
if ($opRoutes) {
    $rIds = array_map('intval', array_column($opRoutes, 'id'));
    $rIn  = implode(',', array_fill(0, count($rIds), '?'));
    foreach (db_all("SELECT * FROM route_stops WHERE route_id IN ({$rIn}) ORDER BY route_id, stop_order", $rIds) as $rst) {
        $opStopsByRoute[(int) $rst['route_id']][] = $rst;
    }
}

$viewBusId = input_int('seats');
$viewBus   = null;
$viewSeats = [];
$viewSchedules = [];
$activeSchedId = input_int('schedule_id');
$bookedSeatMap = [];
if ($viewBusId) {
    expire_holds();
    $viewBus = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ?', [$viewBusId, $opId]);
    if ($viewBus) {
        $viewSeats = db_all('SELECT * FROM seats WHERE bus_id = ? ORDER BY seat_row, seat_col', [$viewBusId]);
        $viewSchedules = db_all(
            "SELECT s.id, s.travel_date, s.departure_time, r.source, r.destination,
                    (SELECT COUNT(*) FROM booking_seats bs WHERE bs.schedule_id = s.id AND bs.is_active = 1) AS booked_cnt
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             WHERE s.bus_id = ? AND s.status = 'scheduled' AND s.travel_date >= CURDATE()
             ORDER BY s.travel_date ASC, s.departure_time ASC
             LIMIT 30",
            [$viewBusId]
        );
        if (!$activeSchedId && $viewSchedules) {
            // Prefer the first upcoming schedule that has bookings, else the very next schedule
            foreach ($viewSchedules as $vs) {
                if ((int) $vs['booked_cnt'] > 0) {
                    $activeSchedId = (int) $vs['id'];
                    break;
                }
            }
            if (!$activeSchedId) {
                $activeSchedId = (int) $viewSchedules[0]['id'];
            }
        }
        if ($activeSchedId > 0) {
            $bRows = db_all(
                "SELECT bs.seat_id, st.seat_number, bk.booking_reference, bk.contact_name, bk.contact_phone, bk.status AS booking_status, bk.boarding_point, bk.dropping_point
                 FROM booking_seats bs
                 JOIN seats st    ON st.id = bs.seat_id
                 JOIN bookings bk ON bk.id = bs.booking_id
                 WHERE bs.schedule_id = ? AND bs.is_active = 1
                 ORDER BY st.seat_row, st.seat_col",
                [$activeSchedId]
            );
            foreach ($bRows as $br) {
                $bookedSeatMap[(int) $br['seat_id']] = $br;
            }
        }
    }
}

$paxBusId   = input_int('view');
$paxBus     = null;
$paxTickets = [];
if ($paxBusId > 0) {
    $paxBus = db_one('SELECT * FROM buses WHERE id = ? AND operator_id = ?', [$paxBusId, $opId]);
    if ($paxBus) {
        $paxTickets = db_all(
            "SELECT bk.id AS bk_id, bk.booking_reference, bk.contact_name, bk.contact_phone, bk.boarding_point, bk.dropping_point,
                    bk.total_fare, bk.payment_method, bk.payment_status, bk.status AS booking_status, bk.created_at,
                    t.status AS ticket_status, t.issued_at, t.boarded_at,
                    s.travel_date, s.departure_time, r.source, r.destination, u.email AS passenger_email
             FROM bookings bk
             JOIN tickets t    ON t.booking_id = bk.id
             JOIN schedules s  ON s.id = bk.schedule_id
             JOIN routes r     ON r.id = s.route_id
             LEFT JOIN users u ON u.id = bk.passenger_id
             WHERE s.bus_id = ? AND bk.status IN ('approved', 'completed')
             ORDER BY s.travel_date DESC, s.departure_time DESC, bk.created_at DESC",
            [$paxBusId]
        );
    }
}

$editBusId = input_int('edit');
$editBus   = null;
if ($editBusId > 0) {
    foreach ($buses as $bRow) {
        if ((int) $bRow['id'] === $editBusId) {
            $editBus = $bRow;
            break;
        }
    }
}

$quota = operator_vehicle_quota($opId);

$pageTitle     = $paxBus ? ('Passengers · ' . $paxBus['bus_name']) : 'Vehicles & Routes';
$operatorShell = true;
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$paxBus): ?>
<section class="card">
    <div class="row between" style="margin-bottom:12px;flex-wrap:wrap;gap:10px;align-items:center">
        <div>
            <h2 style="margin:0"><?= $editBus ? 'Edit vehicle: ' . e($editBus['bus_name']) : 'Add a vehicle (Bus / Jeep / Microbus)' ?></h2>
            <small class="muted">
                Fleet slots: <strong><?= $quota['used'] ?> / <?= $quota['max_allowed'] ?></strong>
                (<?= $quota['free_limit'] ?> Free<?= $quota['paid_slots'] > 0 ? (' + ' . $quota['paid_slots'] . ' Paid Monthly') : '' ?>)
                <?php if (!empty($quota['pending_approval'])): ?>
                    · <strong style="color:#b45309"><?= (int) $quota['pending_approval'] ?> slot(s) awaiting SuperAdmin approval</strong>
                <?php endif; ?>
                · Extra vehicles: <strong><?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/month each</strong>
            </small>
        </div>
        <div class="row" style="gap:8px;align-items:center">
            <?php if ($editBus): ?>
                <a class="btn btn-sm" href="<?= e(url('operator/buses.php')) ?>" style="text-decoration:none">Cancel Edit</a>
            <?php else: ?>
                <a class="btn btn-sm" href="<?= e(url('operator/vehicle_slot_payment.php')) ?>" style="text-decoration:none;border-color:#fde68a;background:#fffbeb;color:#92400e;font-weight:600">
                    <i class="fa-solid fa-crown"></i> Monthly Package (<?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?>/mo)
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$editBus && $quota['remaining'] <= 0): ?>
        <div style="background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%);border:1px solid #fcd34d;border-radius:16px;padding:22px 24px;display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap">
            <div style="max-width:600px">
                <div style="font-weight:800;font-size:1.05rem;color:#78350f;margin-bottom:4px">
                    <i class="fa-solid fa-lock" style="margin-right:6px"></i> Free Vehicle Limit Reached (<?= $quota['used'] ?> / <?= $quota['max_allowed'] ?> Slots Used)
                </div>
                <p style="margin:0;color:#92400e;font-size:.88rem;line-height:1.45">
                    Your first <strong><?= OPERATOR_FREE_VEHICLES ?> vehicles</strong> are included for free. To register another vehicle, pay the <strong><?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?> / month</strong> package per extra vehicle via Khalti.
                </p>
            </div>
            <a class="btn btn-primary" href="<?= e(url('operator/vehicle_slot_payment.php')) ?>" style="text-decoration:none;border-radius:12px;padding:11px 22px;background:#5c2d91;border-color:#5c2d91;white-space:nowrap">
                <i class="fa-solid fa-wallet"></i> Pay <?= e(npr(VEHICLE_SLOT_MONTHLY_FEE)) ?> / Month via Khalti →
            </a>
        </div>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editBus ? 'edit_bus' : 'add_bus' ?>">
        <?php if ($editBus): ?>
            <input type="hidden" name="bus_id" value="<?= (int) $editBus['id'] ?>">
        <?php endif; ?>
        <div class="grid grid-4">
            <div class="field">
                <label for="bus_name">Vehicle name</label>
                <input type="text" id="bus_name" name="bus_name" required maxlength="120" value="<?= e($editBus['bus_name'] ?? '') ?>" placeholder="e.g. Mountain Express / Bolero Jeep">
            </div>
            <div class="field">
                <label for="registration_number">Registration / plate number</label>
                <input type="text" id="registration_number" name="registration_number" required maxlength="40" value="<?= e($editBus['registration_number'] ?? '') ?>" placeholder="e.g. BA 2 KHA 9090">
            </div>
            <div class="field">
                <label for="capacity">Total seats <?= $editBus ? '<span class="hint">(fixed)</span>' : '' ?></label>
                <input type="number" id="capacity" name="capacity" required min="4" max="60" value="<?= e((string) ($editBus['capacity'] ?? 32)) ?>" <?= $editBus ? 'disabled' : '' ?>>
            </div>
            <div class="field">
                <label for="bus_type">Vehicle type</label>
                <?php $curType = $editBus['bus_type'] ?? 'Standard'; ?>
                <select id="bus_type" name="bus_type">
                    <option value="Standard" <?= $curType === 'Standard' ? 'selected' : '' ?>>Standard Bus</option>
                    <option value="Deluxe" <?= $curType === 'Deluxe' ? 'selected' : '' ?>>Deluxe Bus</option>
                    <option value="Tourist" <?= $curType === 'Tourist' ? 'selected' : '' ?>>Tourist Bus</option>
                    <option value="AC Deluxe" <?= $curType === 'AC Deluxe' ? 'selected' : '' ?>>AC Deluxe Bus</option>
                    <option value="Microbus" <?= $curType === 'Microbus' ? 'selected' : '' ?>>Microbus (HiAce / EV)</option>
                    <option value="Jeep" <?= $curType === 'Jeep' ? 'selected' : '' ?>>Jeep (4x4 / Bolero)</option>
                    <option value="Scorpio Jeep" <?= $curType === 'Scorpio Jeep' ? 'selected' : '' ?>>Scorpio / Sumo Jeep</option>
                </select>
            </div>
        </div>

        <div class="grid grid-3">
            <div class="field">
                <label for="amenities">Amenities <span class="hint">(optional)</span></label>
                <input type="text" id="amenities" name="amenities" maxlength="255" value="<?= e($editBus['amenities'] ?? '') ?>" placeholder="4x4, AC, Luggage carrier, Charging">
            </div>
            <div class="field">
                <label for="driver_name">Driver name</label>
                <input type="text" id="driver_name" name="driver_name" maxlength="120" value="<?= e($editBus['driver_name'] ?? '') ?>" placeholder="e.g. Hari Bahadur Thapa">
            </div>
            <div class="field">
                <label for="description">Vehicle description</label>
                <input type="text" id="description" name="description" maxlength="2000" value="<?= e($editBus['description'] ?? '') ?>" placeholder="Condition, seating comfort, hill/off-road capability...">
            </div>
        </div>

        <div class="grid grid-3">
            <div class="field">
                <label>Vehicle photos <span class="hint">(up to 5 · PNG/JPG/WEBP)</span></label>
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

        <div style="margin:12px 0 14px;padding:15px 17px;border-radius:14px;background:#f7fbf8;border:1px solid #d9eae0">
            <label style="display:flex;align-items:center;gap:9px;cursor:pointer;font-weight:700;color:#123829;margin:0">
                <input type="checkbox" id="pub_rs_toggle" name="publish_route_schedule" value="1" <?= $editBus ? '' : 'checked' ?> style="width:17px;height:17px;accent-color:var(--brand)">
                <span><i class="fa-solid fa-route" style="color:var(--brand);margin-right:4px"></i> <?= $editBus ? 'Add / Publish a Route &amp; Initial Schedule for this vehicle' : 'Publish 1 Route &amp; Initial Schedule together with this vehicle' ?> <small class="muted" style="font-weight:500">(with Pick on Map)</small></span>
            </label>
            <div id="pub_rs_fields" style="margin-top:14px<?= $editBus ? ';display:none' : '' ?>">
                <div class="grid grid-3" style="gap:12px;margin-bottom:10px">
                    <div class="field" style="margin:0">
                        <label for="route_source" style="display:flex;justify-content:space-between;align-items:center;gap:6px">
                            <span>Route From (Start)</span>
                            <button type="button" class="link-btn" style="font-size:.74rem;font-weight:700;color:var(--brand)" onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#route_source',toInput:'#route_destination',startMode:'A'})"><i class="fa-solid fa-map-pin"></i> Pick on Map</button>
                        </label>
                        <input type="text" id="route_source" name="route_source" maxlength="80" placeholder="e.g. Kathmandu">
                    </div>
                    <div class="field" style="margin:0">
                        <label for="route_destination" style="display:flex;justify-content:space-between;align-items:center;gap:6px">
                            <span>Route To (End)</span>
                            <button type="button" class="link-btn" style="font-size:.74rem;font-weight:700;color:#dc2626" onclick="GantabyaGeoapify.openPicker({apiKey:<?= e(json_encode((string) setting('geoapify_api_key', ''))) ?>,mapStyle:<?= e(json_encode((string) setting('geoapify_map_style', 'osm-bright'))) ?>,fromInput:'#route_source',toInput:'#route_destination',startMode:'B'})"><i class="fa-solid fa-location-dot"></i> Pick on Map</button>
                        </label>
                        <input type="text" id="route_destination" name="route_destination" maxlength="80" placeholder="e.g. Pokhara">
                    </div>
                    <div class="field" style="margin:0">
                        <label for="route_duration">Est. Duration (minutes)</label>
                        <input type="number" id="route_duration" name="route_duration" min="15" max="2880" value="240">
                    </div>
                </div>
                <?php if (empty($GLOBALS['__gg_geoapify_assets'])): $GLOBALS['__gg_geoapify_assets'] = true; ?>
                    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
                    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
                    <script src="<?= e(url('assets/js/geoapify-route.js')) ?>?v=2"></script>
                <?php endif; ?>
                <div class="grid grid-3" style="gap:12px;margin-bottom:10px">
                    <div class="field" style="margin:0">
                        <label for="sched_date">Initial Travel Date</label>
                        <input type="date" id="sched_date" name="sched_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
                    </div>
                    <div class="field" style="margin:0">
                        <label for="sched_time">Departure Time</label>
                        <input type="time" id="sched_time" name="sched_time" value="07:00">
                    </div>
                    <div class="field" style="margin:0">
                        <label for="sched_fare">Fare per Seat (NPR)</label>
                        <input type="number" id="sched_fare" name="sched_fare" min="20" max="50000" value="650">
                    </div>
                </div>
                <div class="field" style="margin:0">
                    <label for="route_stops">Intermediate Stops <span class="hint">(optional, one per line: <code>Stop Name, minutes</code>)</span></label>
                    <textarea id="route_stops" name="route_stops" rows="2" placeholder="Malekhu, 70&#10;Mugling, 120" style="min-height:60px;resize:none"></textarea>
                </div>
            </div>
        </div>
        <script>
        (function () {
            var chk = document.getElementById('pub_rs_toggle');
            var box = document.getElementById('pub_rs_fields');
            if (!chk || !box) return;
            var reqIds = ['route_source', 'route_destination', 'sched_date', 'sched_time', 'sched_fare'];
            function sync() {
                box.style.display = chk.checked ? 'block' : 'none';
                reqIds.forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el) el.required = chk.checked;
                });
            }
            chk.addEventListener('change', sync);
            sync();
        })();
        </script>

        <div class="row" style="justify-content:flex-end;gap:10px;margin-top:4px">
            <?php if ($editBus): ?>
                <a class="btn" href="<?= e(url('operator/buses.php')) ?>" style="text-decoration:none">Cancel</a>
            <?php endif; ?>
            <button class="btn btn-solid-pill" type="submit" style="padding:10px 26px"><i class="fa-solid <?= $editBus ? 'fa-check' : 'fa-plus' ?>"></i> <?= $editBus ? 'Save Vehicle Changes' : 'Add Vehicle' ?></button>
        </div>
    </form>
    <?php endif; ?>
</section>

<?php if ($viewBus):
    $bookedCnt = count(array_filter($bookedSeatMap, fn($x) => in_array($x['booking_status'], ['approved', 'completed'], true)));
    $heldCnt   = count($bookedSeatMap) - $bookedCnt;
    $disCnt    = count(array_filter($viewSeats, fn($x) => !(int) $x['active']));
    $availCnt  = max(0, count($viewSeats) - $disCnt - count($bookedSeatMap));
    $seatMeta  = vehicle_seat_layout_meta((string) ($viewBus['bus_type'] ?? 'Standard'));
?>
<section class="card" id="seat-layout-card" style="border:1.5px solid #cde5d8">
    <div class="row between" style="align-items:flex-start;gap:12px;flex-wrap:nowrap;margin-bottom:12px">
        <div style="min-width:0">
            <h2 style="margin:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <span>Seat Layout &amp; Live Occupancy · <?= e($viewBus['bus_name']) ?></span>
                <span class="tag" style="font-size:.73rem;background:#eef7f2;color:#0f5c42"><?= e($seatMeta['label']) ?></span>
            </h2>
            <small class="muted">Booked seats update automatically when passengers reserve tickets. Click an available or disabled seat to toggle it.</small>
        </div>
        <a class="btn btn-sm" href="<?= e(url('operator/buses.php')) ?>" style="text-decoration:none;flex-shrink:0;height:34px;padding:0 14px;border-radius:9px;display:inline-flex;align-items:center;gap:5px"><i class="fa-solid fa-xmark"></i> Close</a>
    </div>

    <?php if ($viewSchedules): ?>
        <div style="margin-bottom:14px">
            <select onchange="window.location='<?= e(url('operator/buses.php?seats=' . (int) $viewBus['id'] . '&schedule_id=')) ?>'+this.value+'#seat-layout-card'" style="padding:8px 14px;border-radius:10px;border:1px solid #d5e0da;font-size:.84rem;background:#fff;max-width:100%;min-width:300px">
                <?php foreach ($viewSchedules as $vs): ?>
                    <option value="<?= (int) $vs['id'] ?>" <?= (int) $vs['id'] === $activeSchedId ? 'selected' : '' ?>>
                        <?= e(fmt_date($vs['travel_date']) . ' · ' . fmt_time($vs['departure_time']) . ' (' . $vs['source'] . ' → ' . $vs['destination'] . ') — ' . (int) $vs['booked_cnt'] . ' booked') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>

    <div class="row" style="gap:14px;flex-wrap:wrap;margin-bottom:14px;font-size:.8rem">
        <span style="display:inline-flex;align-items:center;gap:6px"><span style="width:14px;height:14px;border-radius:4px;border:1.5px solid var(--brand);background:#fff;display:inline-block"></span> Available (<?= $availCnt ?>)</span>
        <span style="display:inline-flex;align-items:center;gap:6px"><span style="width:14px;height:14px;border-radius:4px;background:#0f5c42;display:inline-block"></span> Booked (<?= $bookedCnt ?>)</span>
        <?php if ($heldCnt > 0): ?>
            <span style="display:inline-flex;align-items:center;gap:6px"><span style="width:14px;height:14px;border-radius:4px;background:#f59e0b;display:inline-block"></span> On Hold (<?= $heldCnt ?>)</span>
        <?php endif; ?>
        <span style="display:inline-flex;align-items:center;gap:6px"><span style="width:14px;height:14px;border-radius:4px;background:#e5e7eb;display:inline-block"></span> Disabled (<?= $disCnt ?>)</span>
    </div>

    <div class="grid grid-2" style="gap:24px;align-items:start">
        <div class="bus-shell" style="margin:0;max-width:<?= e($seatMeta['max_width']) ?>">
            <div class="bus-front">
                <span><?= $seatMeta['mode'] === 'jeep' ? 'Front Cabin' : 'Door' ?></span>
                <span>🛞 Driver</span>
            </div>
            <div class="seat-grid" style="grid-template-columns:<?= e($seatMeta['grid_css']) ?>">
                <?php foreach ($viewSeats as $st):
                    $sid = (int) $st['id'];
                    $col = (int) $st['seat_col'];
                    $gridCol = seat_grid_col($col, $seatMeta);
                    $bkInfo = $bookedSeatMap[$sid] ?? null;
                ?>
                    <?php if ($bkInfo):
                        $isHeld = ($bkInfo['booking_status'] === 'pending');
                        $bg = $isHeld ? '#f59e0b' : '#0f5c42';
                        $tip = ($isHeld ? 'On Hold' : 'Booked') . ' by ' . $bkInfo['contact_name'] . ' (' . $bkInfo['booking_reference'] . ')';
                    ?>
                        <div style="grid-column:<?= $gridCol ?>;grid-row:<?= (int) $st['seat_row'] ?>">
                            <button type="button" class="btn btn-sm btn-block" disabled title="<?= e($tip) ?>"
                                style="background:<?= $bg ?>;border-color:<?= $bg ?>;color:#fff;font-weight:700;opacity:1;cursor:default">
                                <?= e($st['seat_number']) ?>
                            </button>
                        </div>
                    <?php else: ?>
                        <form method="post" style="margin:0;grid-column:<?= $gridCol ?>;grid-row:<?= (int) $st['seat_row'] ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_seat">
                            <input type="hidden" name="seat_id" value="<?= $sid ?>">
                            <button type="submit" class="btn btn-sm btn-block" style="<?= $st['active'] ? 'border-color:var(--brand);background:#fff;color:#12261d' : 'background:#e5e7eb;color:#9ca3af;text-decoration:line-through' ?>" title="Click to <?= $st['active'] ? 'disable' : 'enable' ?> seat <?= e($st['seat_number']) ?>">
                                <?= e($st['seat_number']) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div style="background:#f8fbf9;border:1px solid #e2ede6;border-radius:16px;padding:16px 18px">
            <h3 style="margin:0 0 10px;font-size:.98rem;color:#12261d"><i class="fa-solid fa-users" style="color:var(--brand);margin-right:6px"></i> Booked Seats on Selected Departure</h3>
            <?php if (!$bookedSeatMap): ?>
                <p class="muted" style="margin:0;font-size:.86rem">No seats booked yet for this departure. When passengers book seats, they will turn green on the seat map and appear here.</p>
            <?php else:
                $groupedByBooking = [];
                foreach ($bookedSeatMap as $bkInfo) {
                    $refKey = $bkInfo['booking_reference'];
                    if (!isset($groupedByBooking[$refKey])) {
                        $groupedByBooking[$refKey] = $bkInfo;
                        $groupedByBooking[$refKey]['seat_list'] = [];
                    }
                    $groupedByBooking[$refKey]['seat_list'][] = $bkInfo['seat_number'];
                }
            ?>
                <div class="stack" style="gap:8px">
                    <?php foreach ($groupedByBooking as $bkInfo): ?>
                        <div class="row between" style="background:#fff;border:1px solid #e5eee9;border-radius:10px;padding:10px 12px;gap:10px;align-items:center">
                            <div>
                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:3px">
                                    <span style="display:inline-block;font-weight:800;font-size:.8rem;color:#fff;background:<?= $bkInfo['booking_status'] === 'pending' ? '#f59e0b' : '#0f5c42' ?>;padding:2px 8px;border-radius:6px"><?= e(implode(', ', $bkInfo['seat_list'])) ?></span>
                                    <strong><?= e($bkInfo['contact_name']) ?></strong>
                                </div>
                                <div class="muted" style="font-size:.77rem">
                                    <?= e($bkInfo['booking_reference']) ?> · <?= e($bkInfo['contact_phone']) ?>
                                    <?php if (!empty($bkInfo['boarding_point'])): ?>
                                        · <?= e($bkInfo['boarding_point']) ?> → <?= e($bkInfo['dropping_point'] ?: 'End') ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?= status_badge($bkInfo['booking_status']) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="card">
    <h2>My vehicles (<?= count($buses) ?>)</h2>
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
                    <td>
                        <?php
                        $actSeats = (int) $b['active_seats'];
                        $capSeats = (int) $b['capacity'];
                        $bkSeats  = (int) ($b['booked_seats'] ?? 0);
                        $availNow = max(0, $actSeats - $bkSeats);
                        $disabledSeats = max(0, $capSeats - $actSeats);
                        ?>
                        <strong><?= $availNow ?> / <?= $capSeats ?></strong> <small class="muted">available</small>
                        <?php if ($bkSeats > 0): ?>
                            <br><small style="color:#0f5c42;font-weight:700"><i class="fa-solid fa-circle-check"></i> <?= $bkSeats ?> booked</small>
                        <?php else: ?>
                            <br><small class="muted">0 booked</small>
                        <?php endif; ?>
                        <?php if ($disabledSeats > 0): ?>
                            <br><small style="color:#b45309"><?= $disabledSeats ?> disabled</small>
                        <?php endif; ?>
                    </td>
                    <td><?= status_badge($b['active'] ? 'active' : 'suspended') ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:nowrap">
                            <a class="btn btn-sm" href="<?= e(url('operator/buses.php?view=' . $b['id'])) ?>" style="text-decoration:none;height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;background:#eef7f2;color:#0f5c42;border:1px solid #bfe0ce;white-space:nowrap">
                                <i class="fa-regular fa-eye"></i> View
                            </a>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('operator/buses.php?edit=' . $b['id'])) ?>" style="text-decoration:none;height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap">
                                <i class="fa-regular fa-pen-to-square"></i> Edit
                            </a>
                            <a class="btn btn-sm" href="<?= e(url('operator/buses.php?seats=' . $b['id'])) ?>" style="text-decoration:none;height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;background:#f8fafc;color:#334155;border:1px solid #d7e2dc;white-space:nowrap">
                                <i class="fa-solid fa-chair"></i> Seats
                            </a>
                            <form method="post" style="margin:0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_bus">
                                <input type="hidden" name="bus_id" value="<?= (int) $b['id'] ?>">
                                <button class="btn btn-sm" type="submit" style="height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap;<?= $b['active'] ? 'background:#fffbeb;color:#b45309;border:1px solid #fde68a' : 'background:#eef7f2;color:#0f5c42;border:1px solid #bfe0ce' ?>">
                                    <i class="fa-solid <?= $b['active'] ? 'fa-ban' : 'fa-check' ?>"></i> <?= $b['active'] ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                            <form method="post" style="margin:0" data-confirm="Permanently delete vehicle <?= e($b['bus_name']) ?> and its schedules?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_bus">
                                <input type="hidden" name="bus_id" value="<?= (int) $b['id'] ?>">
                                <button class="btn btn-sm" type="submit" style="height:34px;padding:0 11px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca" title="Delete vehicle">
                                    <i class="fa-regular fa-trash-can"></i> Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>

<!-- Integrated My Routes Section -->
<section class="card" id="my-routes" style="margin-top:18px">
    <div class="row between" style="align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
        <div class="row" style="align-items:center;gap:10px">
            <h2 style="margin:0"><i class="fa-solid fa-route" style="color:var(--brand);margin-right:6px"></i> My Routes (<?= count($opRoutes) ?>)</h2>
        </div>
    </div>
    <?php if (!$opRoutes): ?>
        <div class="empty" style="padding:26px 12px">
            <p style="margin:0">No routes yet. Add a vehicle above with its route enabled to publish your route automatically.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Route</th>
                        <th>Duration</th>
                        <th>Intermediate Stops</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($opRoutes as $rt):
                    $stList = $opStopsByRoute[(int) $rt['id']] ?? [];
                ?>
                    <tr>
                        <td style="white-space:nowrap"><strong><?= e($rt['source']) ?> → <?= e($rt['destination']) ?></strong></td>
                        <td style="white-space:nowrap"><span class="tag" style="background:#eef7f2;color:#0f5c42;font-weight:700"><i class="fa-regular fa-clock"></i> <?= e(fmt_duration((int) $rt['estimated_duration_min'])) ?></span></td>
                        <td>
                            <?php if ($stList): ?>
                                <?php foreach ($stList as $x): ?>
                                    <span class="tag" style="margin:2px 4px 2px 0;font-size:.75rem"><?= e($x['stop_name']) ?><?= $x['minutes_from_start'] ? ' (+' . (int) $x['minutes_from_start'] . 'm)' : '' ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="muted">Direct (no stops)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($rt['active']): ?>
                                <span class="badge badge-ok">Active</span>
                            <?php else: ?>
                                <span class="badge badge-bad">Blocked</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:nowrap">
                                <a class="btn btn-sm btn-primary" href="<?= e(url('operator/routes.php?edit=' . (int) $rt['id'])) ?>" style="text-decoration:none;height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap">
                                    <i class="fa-regular fa-pen-to-square"></i> Edit
                                </a>
                                <form method="post" style="margin:0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_route">
                                    <input type="hidden" name="route_id" value="<?= (int) $rt['id'] ?>">
                                    <button class="btn btn-sm" type="submit" style="height:34px;padding:0 12px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap;<?= $rt['active'] ? 'background:#fffbeb;color:#b45309;border:1px solid #fde68a' : 'background:#eef7f2;color:#0f5c42;border:1px solid #bfe0ce' ?>">
                                        <i class="fa-solid <?= $rt['active'] ? 'fa-ban' : 'fa-check' ?>"></i> <?= $rt['active'] ? 'Block Route' : 'Unblock Route' ?>
                                    </button>
                                </form>
                                <form method="post" style="margin:0" data-confirm="Permanently delete route <?= e($rt['source'] . ' → ' . $rt['destination']) ?> and its schedules?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_route">
                                    <input type="hidden" name="route_id" value="<?= (int) $rt['id'] ?>">
                                    <button class="btn btn-sm" type="submit" style="height:34px;padding:0 11px;border-radius:9px;display:inline-flex;align-items:center;gap:5px;font-size:.8rem;font-weight:600;white-space:nowrap;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca">
                                        <i class="fa-regular fa-trash-can"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php else: ?>
<?php
$tripFilters = [];
foreach ($paxTickets as $pt) {
    $tkKey = $pt['travel_date'] . '|' . $pt['departure_time'] . '|' . $pt['source'] . ' → ' . $pt['destination'];
    if (!isset($tripFilters[$tkKey])) {
        $tripFilters[$tkKey] = [
            'label' => fmt_date($pt['travel_date']) . ' · ' . fmt_time($pt['departure_time']) . ' (' . $pt['source'] . ' → ' . $pt['destination'] . ')',
            'count' => 0,
        ];
    }
    $tripFilters[$tkKey]['count']++;
}
$tripKeys = array_keys($tripFilters);
$defaultTripKey = $tripKeys[0] ?? '';
?>
<div class="dash-head row between" style="align-items:flex-end;flex-wrap:wrap;gap:12px">
    <div>
        <div class="dash-crumb"><i class="fa-solid fa-bus"></i> <span>/</span> <a href="<?= e(url('operator/buses.php')) ?>" style="color:inherit;text-decoration:none">Vehicles &amp; Seats</a> <span>/</span> <span><?= e($paxBus['bus_name']) ?></span></div>
        <h1><?= e($paxBus['bus_name']) ?> <span class="tag" style="font-size:.82rem;vertical-align:middle;margin-left:6px"><?= e($paxBus['registration_number']) ?></span></h1>
        <p>Select a departure below to view only the passengers booked on that specific trip.</p>
    </div>
    <a class="btn btn-sm" href="<?= e(url('operator/buses.php')) ?>" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Back to My Vehicles</a>
</div>

<section class="card" id="vehicle-passengers">
    <div class="row between" style="align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px">
        <h2 style="margin:0;font-size:1.06rem;display:flex;align-items:center;gap:8px;white-space:nowrap">
            <i class="fa-solid fa-users" style="color:var(--brand)"></i>
            Ticketed Passengers (<span id="vp-visible-count"><?= $defaultTripKey ? (int) $tripFilters[$defaultTripKey]['count'] : 0 ?></span>)
        </h2>
        <?php if ($paxTickets): ?>
        <div class="row" style="gap:8px;align-items:center;flex-wrap:nowrap">
            <select id="vp-trip-filter" style="padding:7px 12px;border-radius:999px;border:1px solid #d5e0da;font-size:.83rem;background:#fff;max-width:340px">
                <?php foreach ($tripFilters as $k => $info): ?>
                    <option value="<?= e($k) ?>" <?= $k === $defaultTripKey ? 'selected' : '' ?>>
                        <?= e($info['label']) ?> · <?= (int) $info['count'] ?> booking<?= $info['count'] === 1 ? '' : 's' ?>
                    </option>
                <?php endforeach; ?>
                <?php if (count($tripFilters) > 1): ?>
                    <option value="">All departures (<?= count($paxTickets) ?> bookings)</option>
                <?php endif; ?>
            </select>
            <input type="search" id="vp-search" placeholder="Search name, phone, seat..." style="padding:7px 14px;border-radius:999px;border:1px solid #d5e0da;font-size:.84rem;width:210px">
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$paxTickets): ?>
        <div class="empty" style="padding:40px 12px">
            <i class="fa-solid fa-ticket" style="font-size:2rem;color:var(--brand);margin-bottom:8px;display:block"></i>
            <p style="margin:0;font-weight:600;color:#14281f">No ticketed passengers yet for <?= e($paxBus['bus_name']) ?>.</p>
            <small class="muted">Confirmed bookings with issued tickets on this vehicle will appear here automatically.</small>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table" id="vp-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Passenger</th>
                        <th>Journey &amp; Stops</th>
                        <th>Seat(s)</th>
                        <th>Fare &amp; Payment</th>
                        <th>Ticket Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($paxTickets as $pt):
                    $seatLabels = booking_seat_labels((int) $pt['bk_id']);
                    $tripKey = $pt['travel_date'] . '|' . $pt['departure_time'] . '|' . $pt['source'] . ' → ' . $pt['destination'];
                    $hay = strtolower(
                        $pt['booking_reference'] . ' ' .
                        $pt['contact_name'] . ' ' .
                        $pt['contact_phone'] . ' ' .
                        ($pt['passenger_email'] ?? '') . ' ' .
                        $seatLabels . ' ' .
                        $pt['source'] . ' ' .
                        $pt['destination']
                    );
                ?>
                    <tr data-search="<?= e($hay) ?>" data-trip="<?= e($tripKey) ?>">
                        <td>
                            <span style="font-family:ui-monospace,Consolas,monospace;font-weight:700;background:#eef5f1;color:#163327;padding:3px 8px;border-radius:7px;font-size:.83rem;white-space:nowrap"><?= e($pt['booking_reference']) ?></span><br>
                            <small class="muted">Issued <?= e(fmt_datetime($pt['issued_at'])) ?></small>
                        </td>
                        <td>
                            <strong><?= e($pt['contact_name']) ?></strong><br>
                            <a href="tel:<?= e($pt['contact_phone']) ?>" style="font-size:.82rem;color:var(--brand);text-decoration:none;font-weight:600"><i class="fa-solid fa-phone"></i> <?= e($pt['contact_phone']) ?></a>
                            <?php if (!empty($pt['passenger_email'])): ?>
                                <br><small class="muted"><?= e($pt['passenger_email']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($pt['source']) ?> → <?= e($pt['destination']) ?></strong><br>
                            <small><?= e(fmt_date($pt['travel_date'])) ?> · <?= e(fmt_time($pt['departure_time'])) ?></small><br>
                            <small class="muted">
                                Board: <strong><?= e($pt['boarding_point'] ?: $pt['source']) ?></strong>
                                <?php if (!empty($pt['dropping_point'])): ?>
                                    · Drop: <strong><?= e($pt['dropping_point']) ?></strong>
                                <?php endif; ?>
                            </small>
                        </td>
                        <td>
                            <span style="display:inline-block;font-weight:700;font-size:.84rem;color:#0f5c42;background:#e9f6f0;padding:3px 9px;border-radius:7px"><?= e($seatLabels) ?></span>
                        </td>
                        <td>
                            <strong><?= e(npr((float) $pt['total_fare'])) ?></strong><br>
                            <?php if (($pt['payment_status'] ?? '') === 'paid'): ?>
                                <small style="color:#15803d;font-weight:600"><i class="fa-solid fa-circle-check"></i> <?= e(strtoupper(str_replace('_', ' ', (string) ($pt['payment_method'] ?: 'Paid')))) ?></small>
                            <?php else: ?>
                                <small class="muted">Pay operator</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= status_badge($pt['ticket_status'] === 'valid' ? $pt['booking_status'] : $pt['ticket_status']) ?>
                            <?php if (!empty($pt['boarded_at'])): ?>
                                <br><small class="muted">Boarded <?= e(fmt_datetime($pt['boarded_at'])) ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <script>
        (function () {
            var inp = document.getElementById('vp-search');
            var tripSel = document.getElementById('vp-trip-filter');
            var cntEl = document.getElementById('vp-visible-count');
            var rows = document.querySelectorAll('#vp-table tbody tr');
            if (!rows.length) return;
            function applyFilters() {
                var q = inp ? inp.value.trim().toLowerCase() : '';
                var t = tripSel ? tripSel.value : '';
                var shown = 0;
                rows.forEach(function (tr) {
                    var hay = tr.getAttribute('data-search') || '';
                    var tk = tr.getAttribute('data-trip') || '';
                    var ok = (!q || hay.indexOf(q) !== -1) && (!t || tk === t);
                    tr.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });
                if (cntEl) cntEl.textContent = String(shown);
            }
            if (inp) inp.addEventListener('input', applyFilters);
            if (tripSel) tripSel.addEventListener('change', applyFilters);
            applyFilters();
        })();
        </script>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
<script>
(function () {
    var typeSel = document.getElementById('bus_type');
    var capInp  = document.getElementById('capacity');
    if (!typeSel || !capInp) return;
    var defaults = { 'Jeep': 9, 'Scorpio Jeep': 7, 'Microbus': 14, 'Standard': 32, 'Deluxe': 32, 'Tourist': 32, 'AC Deluxe': 32 };
    typeSel.addEventListener('change', function () {
        if (defaults[typeSel.value]) {
            capInp.value = String(defaults[typeSel.value]);
        }
    });
})();
</script>
