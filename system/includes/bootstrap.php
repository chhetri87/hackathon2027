<?php
/**
 * Common bootstrap: config, session, database, security helpers, auth and domain helpers.
 * Every page includes this file first.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

date_default_timezone_set(APP_TIMEZONE);
mb_internal_encoding('UTF-8');

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('gantabya_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

/* ------------------------------------------------------------------ */
/* URLs                                                                */
/* ------------------------------------------------------------------ */

function app_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    if (BASE_PATH !== null) {
        return $base = rtrim((string) BASE_PATH, '/');
    }
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appDir  = realpath(__DIR__ . '/..') ?: '';
    $docRoot = str_replace('\\', '/', $docRoot);
    $appDir  = str_replace('\\', '/', $appDir);
    if ($docRoot !== '' && stripos($appDir, $docRoot) === 0) {
        $base = substr($appDir, strlen($docRoot));
    } else {
        $base = '';
    }
    return $base = '/' . trim($base, '/');
}

function url(string $path = ''): string
{
    $base = rtrim(app_base_path(), '/');
    return $base . '/' . ltrim($path, '/');
}

function absolute_url(string $path = ''): string
{
    $https  = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}

function redirect(string $path): void
{
    $target = preg_match('#^https?://#', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/* ------------------------------------------------------------------ */
/* Database                                                            */
/* ------------------------------------------------------------------ */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+05:45'");
    } catch (PDOException $ex) {
        http_response_code(503);
        $install = e(url('install.php'));
        echo '<!doctype html><meta charset="utf-8"><title>Database unavailable</title>'
           . '<div style="font-family:sans-serif;max-width:560px;margin:60px auto;padding:24px;border:1px solid #ddd;border-radius:12px">'
           . '<h2>Gantabya database is not ready</h2>'
           . '<p>Make sure MySQL is running in the XAMPP Control Panel, then run the '
           . '<a href="' . $install . '">installer</a> to create the database and demo data.</p>'
           . '<p style="color:#888;font-size:13px">' . e($ex->getMessage()) . '</p></div>';
        exit;
    }
    return $pdo;
}

function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function db_val(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/* ------------------------------------------------------------------ */
/* Dynamic site settings (editable by SuperAdmin)                      */
/* ------------------------------------------------------------------ */

function default_site_settings(): array
{
    return [
        'site_name'             => APP_NAME,
        'site_name_ne'          => '',
        'site_tagline'          => APP_TAGLINE,
        'site_eyebrow'          => 'Smart Rural E-Ticketing',
        'hero_title'            => 'Travel Smart Across Nepal',
        'hero_subtitle'         => 'Book your bus tickets easily with ' . APP_NAME,
        'support_email'         => 'support@gantabya.com.np',
        'support_phone'         => '9800000000',
        'footer_note'           => 'Hackathon MVP. Payment is collected offline by the operator. Live GPS tracking is not part of this release.',
        'site_logo'             => 'assets/img/logo.svg',
        'seat_hold_minutes'     => (string) SEAT_HOLD_MINUTES,
        'max_seats_per_booking' => (string) MAX_SEATS_PER_BOOKING,
        'demo_banner'           => DEMO_MODE ? '1' : '0',
        'turnstile_site_key'    => '',
        'turnstile_secret_key'  => '',
    ];
}

function site_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $defaults = default_site_settings();
    try {
        $rows = db_all('SELECT setting_key, setting_value FROM site_settings');
    } catch (PDOException $ex) {
        // Auto-create site_settings on existing databases without requiring a full reinstall.
        try {
            db()->exec('CREATE TABLE IF NOT EXISTS site_settings (
                setting_key VARCHAR(60) PRIMARY KEY,
                setting_value TEXT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $rows = [];
        } catch (Throwable $ignored) {
            return $cache = $defaults;
        }
    }
    foreach ($rows as $r) {
        if ($r['setting_value'] !== null) {
            $defaults[$r['setting_key']] = (string) $r['setting_value'];
        }
    }
    return $cache = $defaults;
}

function setting(string $key, string $fallback = ''): string
{
    $all = site_settings();
    return $all[$key] ?? $fallback;
}

function save_setting(string $key, string $value): void
{
    db_exec(
        'INSERT INTO site_settings (setting_key, setting_value, updated_at) VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)',
        [$key, $value, now()]
    );
}

function site_logo_url(): string
{
    $logo = setting('site_logo', 'assets/img/logo.svg');
    return url($logo !== '' ? $logo : 'assets/img/logo.svg');
}

function turnstile_enabled(): bool
{
    return trim(setting('turnstile_site_key')) !== '' && trim(setting('turnstile_secret_key')) !== '';
}

function turnstile_verify(string $token): bool
{
    $secret = trim(setting('turnstile_secret_key'));
    if ($secret === '') {
        return true;
    }
    if (trim($token) === '') {
        return false;
    }
    $payload = http_build_query([
        'secret'   => $secret,
        'response' => $token,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
    $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $payload,
                'timeout' => 8,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
    }
    if (!is_string($raw)) {
        return false;
    }
    $data = json_decode($raw, true);
    return is_array($data) && !empty($data['success']);
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $diff = time() - strtotime($datetime);
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        $m = intdiv($diff, 60);
        return $m . ' min' . ($m === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400) {
        $h = intdiv($diff, 3600);
        return $h . ' hr' . ($h === 1 ? '' : 's') . ' ago';
    }
    return date('j M', strtotime($datetime));
}

/* ------------------------------------------------------------------ */
/* Output, input, CSRF, flash                                          */
/* ------------------------------------------------------------------ */

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function input_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $_GET[$key] ?? null;
    return (is_string($v) && preg_match('/^-?\d+$/', trim($v))) ? (int) $v : $default;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        flash('error', 'Your session expired or the form was invalid. Please try again.');
        $back = $_SERVER['HTTP_REFERER'] ?? url('index.php');
        header('Location: ' . $back);
        exit;
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ------------------------------------------------------------------ */
/* Authentication & authorization (server-side enforcement)            */
/* ------------------------------------------------------------------ */

function current_user(): ?array
{
    static $user = false;
    static $forUid = null;
    $uid = $_SESSION['uid'] ?? null;
    if ($user !== false && $forUid === $uid) {
        return $user;
    }
    $forUid = $uid;
    if (!$uid) {
        return $user = null;
    }
    try {
        $row = db_one('SELECT id, full_name, email, phone, role, status, avatar FROM users WHERE id = ?', [$uid]);
    } catch (PDOException $ex) {
        try {
            db()->exec('ALTER TABLE users ADD COLUMN avatar VARCHAR(255) NULL AFTER status');
        } catch (PDOException $ignored) {}
        $row = db_one('SELECT id, full_name, email, phone, role, status, avatar FROM users WHERE id = ?', [$uid]);
    }
    if (!$row || $row['status'] !== 'active') {
        unset($_SESSION['uid']);
        return $user = null;
    }
    return $user = $row;
}

function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function require_login(?string $role = null): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? url('index.php');
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    if ($role !== null && $user['role'] !== $role) {
        http_response_code(403);
        render_error('Access denied', 'You do not have permission to view this page.');
    }
    return $user;
}

/** Returns the operator organisation for the logged-in operator user. */
function current_operator(): ?array
{
    static $op = false;
    static $forUser = null;
    $user = current_user();
    $uid  = $user['id'] ?? null;
    if ($op !== false && $forUser === $uid) {
        return $op;
    }
    $forUser = $uid;
    if (!$user || $user['role'] !== 'operator') {
        return $op = null;
    }
    return $op = db_one('SELECT * FROM operators WHERE user_id = ?', [$user['id']]);
}

/** Requires an operator account. When $approved is true, the organisation must be approved. */
function require_operator(bool $approved = true): array
{
    require_login('operator');
    $op = current_operator();
    if (!$op) {
        render_error('Operator profile missing', 'No operator organisation is linked to this account.');
    }
    if ($approved && $op['verification_status'] !== 'approved') {
        redirect('operator/index.php');
    }
    return $op;
}

function require_admin(): array
{
    return require_login('admin');
}

function render_error(string $title, string $message): void
{
    $pageTitle = $title;
    require __DIR__ . '/header.php';
    echo '<section class="card narrow"><h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
       . '<p><a class="btn" href="' . e(url('index.php')) . '">Go home</a></p></section>';
    require __DIR__ . '/footer.php';
    exit;
}

/* ------------------------------------------------------------------ */
/* Audit log & notifications                                           */
/* ------------------------------------------------------------------ */

function audit(string $action, string $entityType, ?int $entityId = null, string $details = ''): void
{
    $user = current_user();
    db_exec(
        'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, details, ip_address, created_at) VALUES (?,?,?,?,?,?,?)',
        [$user['id'] ?? null, $action, $entityType, $entityId, mb_substr($details, 0, 500), $_SERVER['REMOTE_ADDR'] ?? null, now()]
    );
}

function notify(int $userId, string $title, string $message, ?string $link = null): void
{
    db_exec(
        'INSERT INTO notifications (user_id, title, message, link, created_at) VALUES (?,?,?,?,?)',
        [$userId, $title, mb_substr($message, 0, 500), $link, now()]
    );
}

function unread_notifications(int $userId): int
{
    return (int) db_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
}

/* ------------------------------------------------------------------ */
/* Domain helpers                                                      */
/* ------------------------------------------------------------------ */

function random_code(int $length): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I confusion
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $out;
}

/** Unique human-readable reference, e.g. GG-7KQ2MX or CMP-4HT9PA. */
function unique_reference(string $prefix, string $table, string $column): string
{
    do {
        $ref = $prefix . '-' . random_code(6);
        $exists = db_val("SELECT 1 FROM {$table} WHERE {$column} = ?", [$ref]);
    } while ($exists);
    return $ref;
}

function ticket_token(): string
{
    return bin2hex(random_bytes(16)); // 128-bit, non-guessable
}

/** Generates seat rows in a 2 + 2 layout (aisle between columns 2 and 3). */
function create_bus_seats(int $busId, int $capacity): void
{
    $st = db()->prepare('INSERT INTO seats (bus_id, seat_number, seat_row, seat_col) VALUES (?,?,?,?)');
    for ($i = 0; $i < $capacity; $i++) {
        $row = intdiv($i, 4);
        $col = ($i % 4) + 1;
        $st->execute([$busId, chr(65 + $row) . $col, $row + 1, $col]);
    }
}

/**
 * Releases seats of pending booking requests whose hold time has passed.
 * Called on pages that read or change seat availability.
 */
function expire_holds(): void
{
    $pdo = db();
    $expired = db_all("SELECT id, passenger_id, booking_reference FROM bookings WHERE status = 'pending' AND hold_expires_at < ?", [now()]);
    if (!$expired) {
        return;
    }
    $pdo->beginTransaction();
    try {
        foreach ($expired as $b) {
            $n = db_exec("UPDATE bookings SET status = 'expired', decided_at = ? WHERE id = ? AND status = 'pending'", [now(), $b['id']]);
            if ($n === 1) {
                db_exec('UPDATE booking_seats SET is_active = NULL WHERE booking_id = ?', [$b['id']]);
                notify((int) $b['passenger_id'], 'Booking request expired',
                    "Your request {$b['booking_reference']} was not answered in time and its seats were released.",
                    'booking.php?ref=' . $b['booking_reference']);
            }
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
}

/** Releases seats and voids the ticket of a booking (used by reject/cancel). */
function release_booking(int $bookingId): void
{
    db_exec('UPDATE booking_seats SET is_active = NULL WHERE booking_id = ?', [$bookingId]);
    db_exec("UPDATE tickets SET status = 'void' WHERE booking_id = ?", [$bookingId]);
}

function booking_seat_labels(int $bookingId): string
{
    $rows = db_all('SELECT s.seat_number FROM booking_seats bs JOIN seats s ON s.id = bs.seat_id WHERE bs.booking_id = ? ORDER BY s.seat_row, s.seat_col', [$bookingId]);
    return implode(', ', array_column($rows, 'seat_number'));
}

/** Ordered list of place names for a route: source, intermediate stops, destination. */
function route_points(array $route, array $stops): array
{
    $points = [$route['source']];
    foreach ($stops as $s) {
        $points[] = $s['stop_name'];
    }
    $points[] = $route['destination'];
    return $points;
}

function route_stops_for(int $routeId): array
{
    return db_all('SELECT * FROM route_stops WHERE route_id = ? ORDER BY stop_order', [$routeId]);
}

/**
 * Returns associative map [stop_name => minutes_from_start] for all route points
 * (source = 0, intermediate stops, destination = estimated_duration_min).
 */
function route_point_minutes(array $route, array $stops): array
{
    $points = route_points($route, $stops);
    $total  = max(1, (int) ($route['estimated_duration_min'] ?? 60));
    $count  = count($points);
    $map    = [];
    foreach ($points as $i => $name) {
        if ($i === 0) {
            $map[$name] = 0;
        } elseif ($i === $count - 1) {
            $map[$name] = $total;
        } else {
            $m = (int) ($stops[$i - 1]['minutes_from_start'] ?? 0);
            $map[$name] = $m > 0 ? min($total, $m) : (int) round(($i / ($count - 1)) * $total);
        }
    }
    return $map;
}

/**
 * Calculates per-seat fare proportional to the boarding -> dropping segment.
 * Full route returns exact $fullFare; shorter segments round cleanly to nearest Rs. 10.
 */
function segment_fare(float $fullFare, array $route, array $stops, string $boarding, string $dropping): float
{
    $points = route_points($route, $stops);
    $iBoard = place_index($points, $boarding);
    $iDrop  = place_index($points, $dropping);
    if ($iBoard < 0) {
        $iBoard = 0;
    }
    if ($iDrop <= $iBoard) {
        $iDrop = count($points) - 1;
    }
    if ($iBoard === 0 && $iDrop === count($points) - 1) {
        return $fullFare;
    }
    $mins  = route_point_minutes($route, $stops);
    $total = max(1, (int) ($route['estimated_duration_min'] ?? 60));
    $tA    = $mins[$points[$iBoard]] ?? 0;
    $tB    = $mins[$points[$iDrop]] ?? $total;
    $ratio = max(0.25, min(1.0, ($tB - $tA) / $total));
    $calc  = round(($fullFare * $ratio) / 10) * 10;
    return (float) min($fullFare, max(50, $calc));
}

function seats_available(int $scheduleId, int $busId): int
{
    $total = (int) db_val('SELECT COUNT(*) FROM seats WHERE bus_id = ? AND active = 1', [$busId]);
    $taken = (int) db_val('SELECT COUNT(*) FROM booking_seats WHERE schedule_id = ? AND is_active = 1', [$scheduleId]);
    return max(0, $total - $taken);
}

/** All place names served by publicly listed routes (for search suggestions). */
function known_places(): array
{
    $rows = db_all("SELECT r.source AS p FROM routes r JOIN operators o ON o.id = r.operator_id WHERE r.active = 1 AND o.verification_status = 'approved'
                    UNION SELECT r.destination FROM routes r JOIN operators o ON o.id = r.operator_id WHERE r.active = 1 AND o.verification_status = 'approved'
                    UNION SELECT rs.stop_name FROM route_stops rs JOIN routes r ON r.id = rs.route_id JOIN operators o ON o.id = r.operator_id
                          WHERE r.active = 1 AND o.verification_status = 'approved'
                    ORDER BY p");
    return array_column($rows, 'p');
}

function place_index(array $points, string $place): int
{
    $needle = mb_strtolower(trim($place));
    if ($needle === '') {
        return -1;
    }
    $aliases = [
        'ktm'     => 'kathmandu',
        'pkr'     => 'pokhara',
        'bkt'     => 'bhaktapur',
        'dhading' => 'dhading besi',
    ];
    $expanded = $aliases[$needle] ?? $needle;

    // 1. Exact match first
    foreach ($points as $i => $p) {
        $cand = mb_strtolower(trim($p));
        if ($cand === $needle || $cand === $expanded) {
            return $i;
        }
    }
    // 2. Partial / manual typing match (e.g. "Dhading" -> "Dhading Besi", "Kath" -> "Kathmandu")
    if (mb_strlen($expanded) >= 2) {
        foreach ($points as $i => $p) {
            $cand = mb_strtolower(trim($p));
            if (str_contains($cand, $expanded) || str_contains($expanded, $cand)) {
                return $i;
            }
        }
    }
    return -1;
}

function has_departed(string $date, string $time): bool
{
    return strtotime($date . ' ' . $time) <= time();
}

/* ------------------------------------------------------------------ */
/* Formatting                                                          */
/* ------------------------------------------------------------------ */

function npr($amount): string
{
    return 'Rs. ' . number_format((float) $amount, 0);
}

function fmt_date(?string $date): string
{
    return $date ? date('D, j M Y', strtotime($date)) : '';
}

function fmt_time(?string $time): string
{
    return $time ? date('g:i A', strtotime($time)) : '—';
}

function fmt_datetime(?string $dt): string
{
    return $dt ? date('j M Y, g:i A', strtotime($dt)) : '—';
}

function fmt_duration(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return ($h ? $h . 'h ' : '') . ($m ? $m . 'm' : ($h ? '' : '0m'));
}

const STATUS_LABELS = [
    'pending'      => ['Pending', 'विचाराधीन', 'warn'],
    'approved'     => ['Approved', 'स्वीकृत', 'ok'],
    'rejected'     => ['Rejected', 'अस्वीकृत', 'bad'],
    'cancelled'    => ['Cancelled', 'रद्द', 'muted'],
    'completed'    => ['Completed', 'सम्पन्न', 'info'],
    'expired'      => ['Expired', 'म्याद सकियो', 'muted'],
    'suspended'    => ['Suspended', 'निलम्बित', 'bad'],
    'active'       => ['Active', 'सक्रिय', 'ok'],
    'scheduled'    => ['Scheduled', 'तालिका', 'ok'],
    'valid'        => ['Valid', 'मान्य', 'ok'],
    'void'         => ['Void', 'अमान्य', 'bad'],
    'boarded'      => ['Boarded', 'चढिसकेको', 'info'],
    'submitted'    => ['Submitted', 'पेश गरिएको', 'warn'],
    'under_review' => ['Under review', 'समीक्षामा', 'info'],
    'resolved'     => ['Resolved', 'समाधान', 'ok'],
    'closed'       => ['Closed', 'बन्द', 'muted'],
    'found'        => ['Item found', '', 'info'],
    'ready_for_claim' => ['Ready for claim', '', 'ok'],
    'returned'     => ['Returned', '', 'ok'],
];

function status_badge(string $status, bool $nepali = false): string
{
    [$en, , $tone] = STATUS_LABELS[$status] ?? [ucfirst($status), '', 'muted'];
    return '<span class="badge badge-' . $tone . '">' . e($en) . '</span>';
}

const COMPLAINT_CATEGORIES = [
    'Overcharging', 'Rude behaviour', 'Reckless driving', 'Delay or no-show',
    'Overcrowding', 'Cleanliness', 'Safety concern', 'Booking issue', 'Other',
];
