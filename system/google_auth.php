<?php
/**
 * Google Sign-In / Sign-Up (OAuth 2.0 authorization-code flow).
 * Needs Client ID + Secret saved in SuperAdmin → Settings → Google Sign-In.
 * Authorized redirect URI to add in Google Cloud Console = this file's absolute URL.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$clientId     = trim((string) setting('google_client_id', ''));
$clientSecret = trim((string) setting('google_client_secret', ''));
$redirectUri  = absolute_url('google_auth.php');
$back         = input('from') === 'register' ? 'register.php' : 'login.php';

if ($clientId === '' || $clientSecret === '') {
    flash('warn', 'Google Sign-In is not set up yet. Ask the SuperAdmin to add the Google Client ID & Secret in Settings.');
    redirect($back);
}

// Step 1: send the user to Google
if (!isset($_GET['code']) && !isset($_GET['error'])) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_back']  = $back;
    $params = http_build_query([
        'client_id'     => $clientId,
        'redirect_uri'  => $redirectUri,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ]);
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
    exit;
}

// Step 2: Google redirected back
$back = $_SESSION['google_oauth_back'] ?? 'login.php';
if (isset($_GET['error'])) {
    flash('error', 'Google sign-in was cancelled.');
    redirect($back);
}
if (!hash_equals((string) ($_SESSION['google_oauth_state'] ?? ''), (string) ($_GET['state'] ?? ''))) {
    flash('error', 'Google sign-in session expired. Please try again.');
    redirect($back);
}
unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_back']);

function google_http(string $url, ?array $post = null, ?string $bearer = null): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    if ($bearer) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $bearer]);
    }
    $raw = curl_exec($ch);
    curl_close($ch);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($json) ? $json : null;
}

$token = google_http('https://oauth2.googleapis.com/token', [
    'code'          => (string) $_GET['code'],
    'client_id'     => $clientId,
    'client_secret' => $clientSecret,
    'redirect_uri'  => $redirectUri,
    'grant_type'    => 'authorization_code',
]);
if (!$token || empty($token['access_token'])) {
    flash('error', 'Could not verify your Google account. Please try again.');
    redirect($back);
}

$info = google_http('https://openidconnect.googleapis.com/v1/userinfo', null, $token['access_token']);
$gmail = mb_strtolower((string) ($info['email'] ?? ''));
if (!$info || $gmail === '' || empty($info['email_verified'])) {
    flash('error', 'Your Google email could not be verified.');
    redirect($back);
}

$user = db_one('SELECT * FROM users WHERE email = ?', [$gmail]);
if ($user) {
    if ($user['status'] !== 'active') {
        flash('error', 'This account is suspended. Please contact Gantabya support.');
        redirect('login.php');
    }
} else {
    $name = mb_substr(trim((string) ($info['name'] ?? '')) ?: explode('@', $gmail)[0], 0, 120);
    db_exec(
        'INSERT INTO users (full_name, email, phone, password_hash, role, created_at) VALUES (?,?,?,?,?,?)',
        [$name, $gmail, '', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'passenger', now()]
    );
    $user = db_one('SELECT * FROM users WHERE email = ?', [$gmail]);
}

login_user((int) $user['id']);
flash('success', 'Welcome, ' . $user['full_name'] . '!');
if ($user['role'] === 'operator') {
    redirect('operator/index.php');
}
if ($user['role'] === 'admin') {
    redirect('admin/index.php');
}
$after = $_SESSION['after_login'] ?? null;
unset($_SESSION['after_login']);
if ($after && str_starts_with($after, app_base_path())) {
    header('Location: ' . $after);
    exit;
}
redirect('dashboard.php');
