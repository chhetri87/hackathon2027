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
    $clean = ltrim($path, '/');

    if ($clean !== '') {
        $hashPos = strpos($clean, '#');
        $hash = $hashPos !== false ? substr($clean, $hashPos) : '';
        $beforeHash = $hashPos !== false ? substr($clean, 0, $hashPos) : $clean;

        $qPos = strpos($beforeHash, '?');
        $query = $qPos !== false ? substr($beforeHash, $qPos) : '';
        $filePart = $qPos !== false ? substr($beforeHash, 0, $qPos) : $beforeHash;

        // Keep external OAuth / payment callbacks & installer with .php
        $keepPhp = (bool) preg_match(
            '#(?:^|/)(google_auth|install|khalti_callback|khalti_rental_callback|vehicle_slot_callback|rental_slot_callback|route_slot_callback)\.php$#i',
            $filePart
        );

        if (!$keepPhp && str_ends_with(strtolower($filePart), '.php')) {
            if (strtolower($filePart) === 'index.php') {
                $filePart = '';
            } elseif (preg_match('#^(.+/)index\.php$#i', $filePart, $m)) {
                $filePart = $m[1];
            } else {
                $filePart = substr($filePart, 0, -4);
            }
        }
        $clean = $filePart . $query . $hash;
    }

    return $base . '/' . $clean;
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
        'khalti_mode'           => 'sandbox',
        'khalti_secret_key'     => '',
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

function khalti_enabled(?array $operator = null): bool
{
    if ($operator && trim((string) ($operator['khalti_secret_key'] ?? '')) !== '') {
        return true;
    }
    return trim(setting('khalti_secret_key')) !== '';
}

function khalti_resolve_credentials(?array $operator = null): array
{
    if ($operator && trim((string) ($operator['khalti_secret_key'] ?? '')) !== '') {
        $mode = (($operator['khalti_mode'] ?? 'sandbox') === 'live') ? 'live' : 'sandbox';
        return [
            'secret' => trim((string) $operator['khalti_secret_key']),
            'mode'   => $mode,
            'source' => 'operator',
        ];
    }
    return [
        'secret' => trim(setting('khalti_secret_key')),
        'mode'   => setting('khalti_mode', 'sandbox') === 'live' ? 'live' : 'sandbox',
        'source' => 'platform',
    ];
}

function khalti_base_url(string $mode = ''): string
{
    $m = $mode !== '' ? $mode : setting('khalti_mode', 'sandbox');
    return $m === 'live'
        ? 'https://khalti.com/api/v2/epayment'
        : 'https://dev.khalti.com/api/v2/epayment';
}

/**
 * Performs a server-side POST request to Khalti ePayment v2 API.
 * Uses the booking operator's own Khalti key/mode when provided, falling back to platform settings.
 * Returns ['ok' => bool, 'http_code' => int, 'data' => array, 'error' => string].
 */
function khalti_api_post(string $endpoint, array $payload, ?array $operator = null): array
{
    $creds  = khalti_resolve_credentials($operator);
    $secret = trim((string) preg_replace('/^key\s+/i', '', $creds['secret']));
    if ($secret === '') {
        return ['ok' => false, 'http_code' => 0, 'data' => [], 'error' => 'Khalti Secret Key is not configured for this operator yet.'];
    }
    $url  = rtrim(khalti_base_url($creds['mode']), '/') . '/' . ltrim($endpoint, '/');
    $body = json_encode($payload);
    $headers = [
        'Authorization: Key ' . $secret,
        'Content-Type: application/json',
        'Accept: application/json',
    ];

    $raw  = false;
    $code = 0;
    $curlErr = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => $headers,
            // XAMPP on Windows sometimes lacks an updated CA bundle; keep SSL verify on when possible
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        // Retry once without CA bundle check ONLY if local XAMPP lacks cacert.pem (cURL error 60)
        if ($raw === false && str_contains($curlErr, 'SSL certificate problem')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $raw  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $headers) . "\r\n",
                'content'       => $body,
                'timeout'       => 20,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
    }

    if (!is_string($raw)) {
        return ['ok' => false, 'http_code' => $code, 'data' => [], 'error' => 'Could not reach Khalti API: ' . ($curlErr ?: 'network error')];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['ok' => false, 'http_code' => $code, 'data' => [], 'error' => 'Unexpected response from Khalti API (HTTP ' . $code . ').'];
    }
    $ok = ($code >= 200 && $code < 300);
    $errMsg = $data['detail'] ?? ($data['error_key'] ?? '');
    if ($code === 401 && stripos((string) $errMsg, 'Invalid token') !== false) {
        $errMsg .= ' (Check that Environment matches your key: test-admin.khalti.com = Sandbox, admin.khalti.com = Live.)';
    }
    if (!$ok && $errMsg === '') {
        foreach ($data as $k => $v) {
            if (is_array($v) && isset($v[0]) && is_string($v[0])) {
                $errMsg = "{$k}: {$v[0]}";
                break;
            }
        }
    }
    return ['ok' => $ok, 'http_code' => $code, 'data' => $data, 'error' => (string) $errMsg];
}

/* ------------------------------------------------------------------ */
/* EMVCo / NepalQR / Fonepay Dynamic Amount QR Helpers                */
/* ------------------------------------------------------------------ */

function emvco_crc16(string $data): string
{
    $crc = 0xFFFF;
    $len = strlen($data);
    for ($i = 0; $i < $len; $i++) {
        $crc ^= (ord($data[$i]) << 8);
        for ($j = 0; $j < 8; $j++) {
            if (($crc & 0x8000) !== 0) {
                $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
            } else {
                $crc = ($crc << 1) & 0xFFFF;
            }
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function emvco_parse_tlv(string $payload): ?array
{
    $payload = trim($payload);
    if (strlen($payload) < 12 || substr($payload, 0, 6) !== '000201') {
        return null;
    }
    $tags = [];
    $pos  = 0;
    $len  = strlen($payload);
    while ($pos + 4 <= $len) {
        $tag = substr($payload, $pos, 2);
        $lStr = substr($payload, $pos + 2, 2);
        if (!ctype_digit($tag) || !ctype_digit($lStr)) {
            return null;
        }
        $vLen = (int) $lStr;
        $pos += 4;
        if ($pos + $vLen > $len) {
            return null;
        }
        $val = substr($payload, $pos, $vLen);
        $pos += $vLen;
        $tags[$tag] = $val;
        if ($tag === '63') {
            break;
        }
    }
    return isset($tags['00']) ? $tags : null;
}

function emvco_is_valid(?string $payload): bool
{
    if (!$payload) {
        return false;
    }
    $tags = emvco_parse_tlv($payload);
    return $tags !== null && isset($tags['59']);
}

/**
 * Takes a static EMVCo / NepalQR / Fonepay / eSewa Merchant QR payload (000201...),
 * switches Point of Initiation (Tag 01) to 12 (Dynamic), injects Transaction Amount
 * (Tag 54), ensures NPR currency (Tag 53 = 524), and recomputes CRC-16/CCITT-FALSE (Tag 63).
 */
function emvco_with_amount(string $rawPayload, float $amount): ?string
{
    $tags = emvco_parse_tlv($rawPayload);
    if ($tags === null || $amount <= 0) {
        return null;
    }

    unset($tags['63']);
    $tags['01'] = '12'; // Dynamic QR (pre-filled amount)
    if (empty($tags['53'])) {
        $tags['53'] = '524'; // NPR
    }
    $tags['54'] = number_format($amount, 2, '.', '');

    // Preserve canonical EMVCo tag order (00, 01, ..., 53, 54, ..., 62) before 63
    ksort($tags, SORT_STRING);

    $out = '';
    foreach ($tags as $tag => $val) {
        $out .= $tag . str_pad((string) strlen($val), 2, '0', STR_PAD_LEFT) . $val;
    }
    $out .= '6304';
    return $out . emvco_crc16($out);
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

/**
 * Returns seat-grid metadata tailored to the vehicle type:
 *  - Jeep / Scorpio Jeep: 3-across cabin (no aisle), front co-driver seat + bench rows
 *  - Microbus: 2 + 1 layout (2 left, aisle, 1 right)
 *  - Bus (Standard / Deluxe / Tourist / AC Deluxe): 2 + 2 layout (2 left, aisle, 2 right)
 */
function vehicle_seat_layout_meta(string $busType): array
{
    $t = strtolower(trim($busType));
    if (str_contains($t, 'jeep') || str_contains($t, 'scorpio') || str_contains($t, 'sumo') || str_contains($t, 'bolero')) {
        return [
            'mode'      => 'jeep',
            'label'     => 'SUV / Jeep Cabin (3-Across)',
            'grid_css'  => 'repeat(3, 1fr)',
            'max_width' => '248px',
            'aisle_after' => 0,
        ];
    }
    if (str_contains($t, 'micro') || str_contains($t, 'hiace') || str_contains($t, 'van')) {
        return [
            'mode'      => 'microbus',
            'label'     => 'Microbus Layout (2 + 1)',
            'grid_css'  => 'repeat(2, 1fr) 20px 1fr',
            'max_width' => '272px',
            'aisle_after' => 2,
        ];
    }
    return [
        'mode'      => 'bus',
        'label'     => 'Bus Layout (2 + 2)',
        'grid_css'  => 'repeat(2, 1fr) 22px repeat(2, 1fr)',
        'max_width' => '310px',
        'aisle_after' => 2,
    ];
}

function seat_grid_col(int $seatCol, array $layoutMeta): int
{
    $aisle = (int) ($layoutMeta['aisle_after'] ?? 0);
    if ($aisle > 0 && $seatCol > $aisle) {
        return $seatCol + 1;
    }
    return $seatCol;
}

/** Generates realistic seat rows tailored to Bus (2+2), Microbus (2+1), or Jeep/Scorpio (3-across). */
function create_bus_seats(int $busId, int $capacity, string $busType = 'Standard'): void
{
    $meta = vehicle_seat_layout_meta($busType);
    $st = db()->prepare('INSERT INTO seats (bus_id, seat_number, seat_row, seat_col) VALUES (?,?,?,?)');

    if ($meta['mode'] === 'jeep') {
        // Front co-driver seat (F1) + 3-across middle/rear rows (M1..M3, R1..R3, B1..B3...)
        $rowPrefixes = ['M', 'R', 'B', 'C', 'D', 'E'];
        $created = 0;
        if ($capacity >= 1) {
            $st->execute([$busId, 'F1', 1, 1]);
            $created++;
        }
        $idx = 0;
        while ($created < $capacity) {
            $rIdx = intdiv($idx, 3);
            $col  = ($idx % 3) + 1;
            $pref = $rowPrefixes[$rIdx] ?? chr(65 + $rIdx);
            $st->execute([$busId, $pref . $col, $rIdx + 2, $col]);
            $idx++;
            $created++;
        }
        return;
    }

    if ($meta['mode'] === 'microbus') {
        // Front seat (F1) beside driver + 2+1 rows (A1,A2 | aisle | A3, B1,B2 | aisle | B3...)
        $created = 0;
        if ($capacity >= 1) {
            $st->execute([$busId, 'F1', 1, 1]);
            $created++;
        }
        $idx = 0;
        while ($created < $capacity) {
            $rIdx = intdiv($idx, 3);
            $col  = ($idx % 3) + 1;
            $st->execute([$busId, chr(65 + $rIdx) . $col, $rIdx + 2, $col]);
            $idx++;
            $created++;
        }
        return;
    }

    // Standard Bus 2 + 2 layout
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

/* ------------------------------------------------------------------ */
/* Promo codes & booking discounts                                     */
/* ------------------------------------------------------------------ */

function ensure_promo_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        db()->exec("CREATE TABLE IF NOT EXISTS promo_codes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            operator_id INT NULL,
            category ENUM('offer','discount') NOT NULL DEFAULT 'offer',
            code VARCHAR(40) NOT NULL UNIQUE,
            title VARCHAR(100) NOT NULL,
            description VARCHAR(255) NOT NULL DEFAULT '',
            discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
            discount_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            min_fare DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            max_discount DECIMAL(10,2) NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $ignored) {}

    foreach ([
        'ALTER TABLE promo_codes ADD COLUMN operator_id INT NULL AFTER id',
        "ALTER TABLE promo_codes ADD COLUMN category ENUM('offer','discount') NOT NULL DEFAULT 'offer' AFTER operator_id",
        'ALTER TABLE bookings ADD COLUMN subtotal_fare DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER total_fare',
        'ALTER TABLE bookings ADD COLUMN promo_code VARCHAR(40) NULL AFTER subtotal_fare',
        'ALTER TABLE bookings ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER promo_code',
    ] as $sql) {
        try {
            db()->exec($sql);
        } catch (Throwable $ignored) {}
    }
}

function passenger_used_promo_codes(?int $passengerId = null): array
{
    ensure_promo_schema();
    if ($passengerId === null) {
        $u = current_user();
        $passengerId = $u ? (int) $u['id'] : 0;
    }
    if ($passengerId <= 0) {
        return [];
    }
    $used = [];
    try {
        foreach (db_all("SELECT DISTINCT UPPER(promo_code) AS c FROM bookings WHERE passenger_id = ? AND promo_code IS NOT NULL AND promo_code <> '' AND status NOT IN ('cancelled','rejected','expired')", [$passengerId]) as $r) {
            $used[$r['c']] = true;
        }
    } catch (Throwable $ignored) {}
    try {
        foreach (db_all("SELECT DISTINCT UPPER(promo_code) AS c FROM rental_requests WHERE passenger_id = ? AND promo_code IS NOT NULL AND promo_code <> '' AND status <> 'rejected'", [$passengerId]) as $r) {
            $used[$r['c']] = true;
        }
    } catch (Throwable $ignored) {}
    return array_keys($used);
}

function active_promo_codes(?int $operatorId = null): array
{
    ensure_promo_schema();
    if ($operatorId !== null) {
        return db_all(
            "SELECT p.code, p.category, p.title, p.description, p.discount_type, p.discount_value, p.min_fare, p.max_discount, p.operator_id, o.organization_name
             FROM promo_codes p
             JOIN operators o ON o.id = p.operator_id
             WHERE p.active = 1
               AND o.verification_status = 'approved'
               AND (p.expires_at IS NULL OR p.expires_at > NOW())
               AND p.operator_id = ?
             ORDER BY p.id DESC",
            [$operatorId]
        );
    }
    return db_all(
        "SELECT p.id, p.code, p.category, p.title, p.description, p.discount_type, p.discount_value, p.min_fare, p.max_discount, p.expires_at, p.operator_id, o.organization_name
         FROM promo_codes p
         JOIN operators o ON o.id = p.operator_id
         WHERE p.active = 1
           AND o.verification_status = 'approved'
           AND (p.expires_at IS NULL OR p.expires_at > NOW())
         ORDER BY p.id DESC"
    );
}

/**
 * Evaluates a promo code against a booking subtotal on the server.
 * Enforces operator scope, minimum fare, and one-time use per passenger.
 * Returns ['ok', 'code', 'title', 'discount', 'final_total', 'message'].
 */
function evaluate_promo_code(string $rawCode, float $subtotal, ?int $operatorId = null, ?int $passengerId = null): array
{
    ensure_promo_schema();
    $code = strtoupper(trim($rawCode));
    $subtotal = max(0.0, round($subtotal, 2));

    if ($code === '') {
        return ['ok' => true, 'code' => null, 'title' => '', 'discount' => 0.0, 'final_total' => $subtotal, 'message' => ''];
    }

    $p = db_one(
        "SELECT * FROM promo_codes WHERE UPPER(code) = ? AND operator_id IS NOT NULL AND active = 1 AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1",
        [$code]
    );
    if (!$p) {
        return ['ok' => false, 'code' => null, 'title' => '', 'discount' => 0.0, 'final_total' => $subtotal, 'message' => "Promo code '{$code}' is invalid or expired."];
    }

    if ($operatorId !== null && (int) $p['operator_id'] !== $operatorId) {
        return ['ok' => false, 'code' => null, 'title' => '', 'discount' => 0.0, 'final_total' => $subtotal, 'message' => "Promo code '{$code}' is not valid for this Yatayat operator."];
    }

    $usedCodes = passenger_used_promo_codes($passengerId);
    if (in_array($code, $usedCodes, true)) {
        return ['ok' => false, 'code' => null, 'title' => $p['title'], 'discount' => 0.0, 'final_total' => $subtotal, 'message' => "You have already used promo code '{$code}'. Each promo code can only be used once per passenger."];
    }

    $minFare = (float) $p['min_fare'];
    if ($subtotal < $minFare) {
        return [
            'ok' => false,
            'code' => null,
            'title' => $p['title'],
            'discount' => 0.0,
            'final_total' => $subtotal,
            'message' => "Promo code {$p['code']} requires a minimum booking of " . npr($minFare) . '.',
        ];
    }

    if ($p['discount_type'] === 'percent') {
        $discount = round($subtotal * ((float) $p['discount_value'] / 100.0));
        if ($p['max_discount'] !== null && (float) $p['max_discount'] > 0) {
            $discount = min($discount, (float) $p['max_discount']);
        }
    } else {
        $discount = round((float) $p['discount_value']);
    }

    // Never drop payable total below Rs. 10 (Khalti minimum is Rs. 10)
    $maxAllowed = max(0.0, $subtotal - 10.0);
    $discount = min($discount, $maxAllowed);
    $finalTotal = max(10.0, round($subtotal - $discount, 2));

    return [
        'ok' => true,
        'code' => $p['code'],
        'title' => $p['title'],
        'discount' => $discount,
        'final_total' => $finalTotal,
        'message' => "{$p['code']} applied ({$p['title']}) — You saved " . npr($discount) . '!',
    ];
}

/* ------------------------------------------------------------------ */
/* Operator vehicle slot monthly subscription (2 free, Rs.1000/mo ea)  */
/* ------------------------------------------------------------------ */

const OPERATOR_FREE_VEHICLES = 2;
const VEHICLE_SLOT_MONTHLY_FEE = 8000;

const OPERATOR_PACKAGE_MODULES = [
    'vehicle' => ['label' => 'Vehicles & Routes', 'singular' => 'vehicle',        'url' => 'operator/buses.php'],
    'route'   => ['label' => 'Routes & Stops',    'singular' => 'route',          'url' => 'operator/routes.php'],
    'rental'  => ['label' => 'Rental Services',   'singular' => 'rental vehicle', 'url' => 'operator/rentals.php'],
];

function ensure_vehicle_subscription_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS operator_vehicle_subscriptions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            operator_id INT UNSIGNED NOT NULL,
            module_type VARCHAR(24) NOT NULL DEFAULT 'vehicle',
            slots_added TINYINT UNSIGNED NOT NULL DEFAULT 1,
            amount DECIMAL(10,2) NOT NULL DEFAULT 1000.00,
            payment_method VARCHAR(30) NOT NULL DEFAULT 'khalti',
            payment_status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
            approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            payment_ref VARCHAR(120) NULL,
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            valid_from DATETIME NULL,
            valid_until DATETIME NULL,
            created_at DATETIME NOT NULL,
            KEY idx_ovs_op (operator_id, module_type, payment_status, approval_status, valid_until)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $ignored) {}

    foreach ([
        "ALTER TABLE operator_vehicle_subscriptions ADD COLUMN module_type VARCHAR(24) NOT NULL DEFAULT 'vehicle' AFTER operator_id",
        "ALTER TABLE operator_vehicle_subscriptions ADD COLUMN approval_status ENUM('pending','approved','rejected','expired') NOT NULL DEFAULT 'pending' AFTER payment_status",
        "ALTER TABLE operator_vehicle_subscriptions MODIFY COLUMN approval_status ENUM('pending','approved','rejected','expired') NOT NULL DEFAULT 'pending'",
        "ALTER TABLE operator_vehicle_subscriptions ADD COLUMN reviewed_by INT UNSIGNED NULL AFTER payment_ref",
        "ALTER TABLE operator_vehicle_subscriptions ADD COLUMN reviewed_at DATETIME NULL AFTER reviewed_by",
    ] as $ddl) {
        try {
            db()->exec($ddl);
        } catch (Throwable $ignored) {}
    }
}

/**
 * Auto-terminates any approved monthly packages whose valid_until has passed,
 * and notifies the operator so they can renew/reactivate.
 */
function expire_vehicle_subscriptions(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    ensure_vehicle_subscription_schema();
    try {
        $due = db_all(
            "SELECT s.id, s.operator_id, s.module_type, s.slots_added, o.user_id AS op_user_id, o.organization_name
             FROM operator_vehicle_subscriptions s
             JOIN operators o ON o.id = s.operator_id
             WHERE s.payment_status = 'paid'
               AND s.approval_status = 'approved'
               AND s.valid_until IS NOT NULL
               AND s.valid_until <= NOW()"
        );
        foreach ($due as $d) {
            db_exec("UPDATE operator_vehicle_subscriptions SET approval_status = 'expired' WHERE id = ? AND approval_status = 'approved'", [(int) $d['id']]);
            $mKey = $d['module_type'] ?? 'vehicle';
            $mInf = OPERATOR_PACKAGE_MODULES[$mKey] ?? OPERATOR_PACKAGE_MODULES['vehicle'];
            notify(
                (int) $d['op_user_id'],
                'Monthly Package Expired (Auto-Terminated)',
                "Your 30-day {$mInf['label']} monthly package (+{$d['slots_added']} slot(s)) has expired and been auto-terminated. Renew via Khalti to reactivate extra slots.",
                'operator/vehicle_slot_payment.php?module=' . urlencode($mKey)
            );
            audit('vehicle_package_auto_expired', 'subscription', (int) $d['id'], "{$d['organization_name']} — {$mInf['label']} auto-terminated on expiry");
        }
    } catch (Throwable $ignored) {}
}

function operator_module_quota(int $operatorId, string $module = 'vehicle'): array
{
    expire_vehicle_subscriptions();
    if (!isset(OPERATOR_PACKAGE_MODULES[$module])) {
        $module = 'vehicle';
    }

    $used = 0;
    try {
        if ($module === 'vehicle') {
            $used = (int) db_val('SELECT COUNT(*) FROM buses WHERE operator_id = ?', [$operatorId]);
        } elseif ($module === 'route') {
            $used = (int) db_val('SELECT COUNT(*) FROM routes WHERE operator_id = ?', [$operatorId]);
        } elseif ($module === 'rental') {
            $used = (int) db_val('SELECT COUNT(*) FROM rental_vehicles WHERE operator_id = ?', [$operatorId]);
        }
    } catch (Throwable $ignored) {}

    $paidRow = db_one(
        "SELECT COALESCE(SUM(slots_added), 0) AS paid_slots, MAX(valid_until) AS max_expiry
         FROM operator_vehicle_subscriptions
         WHERE operator_id = ? AND module_type = ? AND payment_status = 'paid' AND approval_status = 'approved' AND valid_until > NOW()",
        [$operatorId, $module]
    );
    $pendingApproval = (int) db_val(
        "SELECT COALESCE(SUM(slots_added), 0) FROM operator_vehicle_subscriptions
         WHERE operator_id = ? AND module_type = ? AND payment_status = 'paid' AND approval_status = 'pending'",
        [$operatorId, $module]
    );
    $paidSlots  = (int) ($paidRow['paid_slots'] ?? 0);
    $maxAllowed = OPERATOR_FREE_VEHICLES + $paidSlots;
    return [
        'module'           => $module,
        'meta'             => OPERATOR_PACKAGE_MODULES[$module],
        'free_limit'       => OPERATOR_FREE_VEHICLES,
        'paid_slots'       => $paidSlots,
        'pending_approval' => $pendingApproval,
        'max_allowed'      => $maxAllowed,
        'used'             => $used,
        'remaining'        => max(0, $maxAllowed - $used),
        'max_expiry'       => $paidRow['max_expiry'] ?? null,
    ];
}

function operator_vehicle_quota(int $operatorId): array
{
    return operator_module_quota($operatorId, 'vehicle');
}
