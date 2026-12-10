<?php
/**
 * Pure-PHP Gmail SMTP Mailer & Digital e-Ticket Emailer.
 * Supports Gmail STARTTLS (port 587) and SSL (port 465) with AUTH LOGIN,
 * UTF-8 HTML + plain-text multipart, and inline CID PNG QR attachment.
 */
declare(strict_types=1);

require_once __DIR__ . '/qrcode.php';

function smtp_config(): array
{
    return [
        'host'      => trim(setting('smtp_host', 'smtp.gmail.com')) ?: 'smtp.gmail.com',
        'port'      => (int) (setting('smtp_port', '587') ?: 587),
        'username'  => trim(setting('smtp_username', '')),
        'password'  => preg_replace('/\s+/', '', trim(setting('smtp_password', ''))),
        'from_name' => trim(setting('smtp_from_name', setting('site_name', APP_NAME) . ' e-Ticketing')),
    ];
}

function smtp_is_configured(): bool
{
    $c = smtp_config();
    return $c['username'] !== '' && $c['password'] !== '';
}

function smtp_read_response($sock): array
{
    $lines = '';
    $code  = 0;
    while (!feof($sock)) {
        $line = fgets($sock, 515);
        if ($line === false) {
            break;
        }
        $lines .= $line;
        if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
            $code = (int) $m[1];
            if ($m[2] === ' ') {
                break;
            }
        }
    }
    return [$code, trim($lines)];
}

function smtp_cmd($sock, string $cmd, array $expectedCodes): array
{
    fwrite($sock, $cmd . "\r\n");
    [$code, $resp] = smtp_read_response($sock);
    if (!in_array($code, $expectedCodes, true)) {
        return [false, "SMTP error ({$code}): {$resp}"];
    }
    return [true, $resp];
}

/**
 * Test SMTP host, TLS/SSL handshake, and Gmail AUTH LOGIN without sending an email.
 * @return array{ok:bool, message:string}
 */
function smtp_test_connection(string $host, int $port, string $username, string $password): array
{
    $host     = trim($host) ?: 'smtp.gmail.com';
    $port     = $port > 0 ? $port : 587;
    $username = trim($username);
    $password = preg_replace('/\s+/', '', trim($password));

    if ($username === '' || $password === '') {
        return ['ok' => false, 'message' => 'Enter both Gmail Address and 16-character App Password first.'];
    }
    if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Enter a valid Gmail address (e.g. yourname@gmail.com).'];
    }

    $useSsl = ($port === 465);
    $remote = ($useSsl ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create([
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true],
    ]);

    $errno = 0;
    $errstr = '';
    $sock = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) {
        return ['ok' => false, 'message' => "Cannot connect to {$host}:{$port} ({$errstr})."];
    }
    stream_set_timeout($sock, 12);

    [$code, $resp] = smtp_read_response($sock);
    if ($code !== 220) {
        fclose($sock);
        return ['ok' => false, 'message' => "Server greeting failed ({$code}): {$resp}"];
    }

    $heloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    [$ok, $err] = smtp_cmd($sock, "EHLO {$heloHost}", [250]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'message' => $err];
    }

    if (!$useSsl) {
        [$ok, $err] = smtp_cmd($sock, 'STARTTLS', [220]);
        if (!$ok) {
            fclose($sock);
            return ['ok' => false, 'message' => $err];
        }
        if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($sock);
            return ['ok' => false, 'message' => 'TLS encryption handshake failed.'];
        }
        [$ok, $err] = smtp_cmd($sock, "EHLO {$heloHost}", [250]);
        if (!$ok) {
            fclose($sock);
            return ['ok' => false, 'message' => $err];
        }
    }

    [$ok, $err] = smtp_cmd($sock, 'AUTH LOGIN', [334]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'message' => $err];
    }
    [$ok, $err] = smtp_cmd($sock, base64_encode($username), [334]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'message' => $err];
    }
    [$ok, $err] = smtp_cmd($sock, base64_encode($password), [235]);
    smtp_cmd($sock, 'QUIT', [221]);
    fclose($sock);

    if (!$ok) {
        return ['ok' => false, 'message' => 'Authentication failed. Check your @gmail.com address and 16-character Google App Password.'];
    }
    return ['ok' => true, 'message' => "Connected! Gmail SMTP authenticated for {$username} ({$host}:{$port})."];
}

/**
 * Send an HTML + Plain-Text email via SMTP (Gmail STARTTLS / SSL).
 * @param array<int, array{cid:string, mime:string, filename:string, data:string}> $inlineImages
 * @return array{ok:bool, error:string}
 */
function smtp_send_email(
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $plainBody = '',
    array $inlineImages = []
): array {
    $cfg = smtp_config();
    if ($cfg['username'] === '' || $cfg['password'] === '') {
        return ['ok' => false, 'error' => 'Gmail SMTP is not configured in SuperAdmin Settings.'];
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Invalid recipient email address.'];
    }

    $host   = $cfg['host'];
    $port   = $cfg['port'] > 0 ? $cfg['port'] : 587;
    $useSsl = ($port === 465);
    $remote = ($useSsl ? 'ssl://' : 'tcp://') . $host . ':' . $port;

    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ]);

    $errno = 0;
    $errstr = '';
    $sock = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) {
        return ['ok' => false, 'error' => "Could not connect to {$host}:{$port} ({$errstr})."];
    }
    stream_set_timeout($sock, 15);

    [$code, $resp] = smtp_read_response($sock);
    if ($code !== 220) {
        fclose($sock);
        return ['ok' => false, 'error' => "SMTP greeting failed ({$code}): {$resp}"];
    }

    $heloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    [$ok, $err] = smtp_cmd($sock, "EHLO {$heloHost}", [250]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => $err];
    }

    if (!$useSsl) {
        [$ok, $err] = smtp_cmd($sock, 'STARTTLS', [220]);
        if (!$ok) {
            fclose($sock);
            return ['ok' => false, 'error' => $err];
        }
        $cryptoOk = @stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if (!$cryptoOk) {
            fclose($sock);
            return ['ok' => false, 'error' => 'TLS encryption handshake with Gmail failed.'];
        }
        [$ok, $err] = smtp_cmd($sock, "EHLO {$heloHost}", [250]);
        if (!$ok) {
            fclose($sock);
            return ['ok' => false, 'error' => $err];
        }
    }

    [$ok, $err] = smtp_cmd($sock, 'AUTH LOGIN', [334]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => $err];
    }
    [$ok, $err] = smtp_cmd($sock, base64_encode($cfg['username']), [334]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => $err];
    }
    [$ok, $err] = smtp_cmd($sock, base64_encode($cfg['password']), [235]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => 'Gmail authentication failed. Use a 16-character Google App Password (not your regular Gmail password).'];
    }

    [$ok, $err] = smtp_cmd($sock, 'MAIL FROM:<' . $cfg['username'] . '>', [250]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => $err];
    }
    [$ok, $err] = smtp_cmd($sock, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => $err];
    }
    [$ok, $err] = smtp_cmd($sock, 'DATA', [354]);
    if (!$ok) {
        fclose($sock);
        return ['ok' => false, 'error' => $err];
    }

    $encHeader = static function (string $str): string {
        $str = str_replace(["\r", "\n"], '', $str);
        return '=?UTF-8?B?' . base64_encode($str) . '?=';
    };

    $plainBody = $plainBody !== '' ? $plainBody : trim(strip_tags(str_replace(['<br>', '<br/>', '</p>', '</tr>'], "\n", $htmlBody)));
    $bRel = 'rel_' . bin2hex(random_bytes(8));
    $bAlt = 'alt_' . bin2hex(random_bytes(8));

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $encHeader($cfg['from_name']) . ' <' . $cfg['username'] . '>',
        'To: ' . ($toName !== '' ? $encHeader($toName) . ' ' : '') . '<' . $toEmail . '>',
        'Subject: ' . $encHeader($subject),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $heloHost . '>',
        'MIME-Version: 1.0',
    ];

    if ($inlineImages) {
        $headers[] = 'Content-Type: multipart/related; boundary="' . $bRel . '"';
        $body  = "--{$bRel}\r\n";
        $body .= "Content-Type: multipart/alternative; boundary=\"{$bAlt}\"\r\n\r\n";
        $body .= "--{$bAlt}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($plainBody)) . "\r\n";
        $body .= "--{$bAlt}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
        $body .= "--{$bAlt}--\r\n";
        foreach ($inlineImages as $img) {
            $body .= "--{$bRel}\r\n";
            $body .= "Content-Type: {$img['mime']}; name=\"{$img['filename']}\"\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n";
            $body .= "Content-ID: <{$img['cid']}>\r\n";
            $body .= "Content-Disposition: inline; filename=\"{$img['filename']}\"\r\n\r\n";
            $body .= chunk_split(base64_encode($img['data'])) . "\r\n";
        }
        $body .= "--{$bRel}--\r\n";
    } else {
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $bAlt . '"';
        $body  = "--{$bAlt}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($plainBody)) . "\r\n";
        $body .= "--{$bAlt}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
        $body .= "--{$bAlt}--\r\n";
    }

    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    // Dot-stuffing per RFC 5321
    $message = preg_replace('/^\./m', '..', $message);
    fwrite($sock, $message . "\r\n.\r\n");

    [$code, $resp] = smtp_read_response($sock);
    smtp_cmd($sock, 'QUIT', [221]);
    fclose($sock);

    if ($code !== 250) {
        return ['ok' => false, 'error' => "SMTP send rejected ({$code}): {$resp}"];
    }
    return ['ok' => true, 'error' => ''];
}

/**
 * Email the approved QR e-Ticket to the passenger's registered email address.
 * @return array{ok:bool, skipped?:bool, error:string}
 */
function send_ticket_email(int $bookingId): array
{
    if (!smtp_is_configured()) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Gmail SMTP not configured.'];
    }

    $t = db_one(
        "SELECT bk.*, u.email AS passenger_email, u.full_name AS passenger_name,
                t.ticket_token, t.issued_at,
                s.travel_date, s.departure_time,
                r.source, r.destination,
                bu.bus_name, bu.registration_number,
                o.organization_name, o.contact_phone AS operator_phone
         FROM bookings bk
         JOIN users u     ON u.id = bk.passenger_id
         JOIN tickets t   ON t.booking_id = bk.id
         JOIN schedules s ON s.id = bk.schedule_id
         JOIN routes r    ON r.id = s.route_id
         JOIN buses bu    ON bu.id = s.bus_id
         JOIN operators o ON o.id = bu.operator_id
         WHERE bk.id = ?",
        [$bookingId]
    );
    if (!$t || empty($t['passenger_email'])) {
        return ['ok' => false, 'error' => 'Ticket or passenger email not found.'];
    }

    $siteName  = setting('site_name', APP_NAME);
    $seats     = booking_seat_labels($bookingId);
    $seatCount = max(1, count(array_filter(array_map('trim', explode(',', $seats)))));
    $unitFare  = round(((float) $t['total_fare']) / $seatCount, 2);
    $billNo    = 'INV-' . str_replace('GG-', '', $t['booking_reference']);
    $board     = $t['boarding_point'] ?: $t['source'];
    $drop      = $t['dropping_point'] ?: $t['destination'];
    $verifyUrl = absolute_url('operator/verify.php?t=' . $t['ticket_token']);
    $ticketUrl = absolute_url('ticket.php?ref=' . urlencode($t['booking_reference']));
    $billUrl   = absolute_url('bill.php?ref=' . urlencode($t['booking_reference']));
    $isPaid    = ($t['payment_status'] ?? 'unpaid') === 'paid';
    $payLabel  = $isPaid
        ? 'Paid via ' . strtoupper((string) ($t['payment_method'] ?? 'online'))
        : 'Pay operator at counter / bus';
    $paidAt    = $t['paid_at'] ?: $t['issued_at'];

    $inlineImages = [];
    try {
        $qrPng = QrCode::png($verifyUrl, 6);
        $inlineImages[] = [
            'cid'      => 'ticketqr',
            'mime'     => 'image/png',
            'filename' => 'ticket-' . $t['booking_reference'] . '.png',
            'data'     => $qrPng,
        ];
    } catch (Throwable $ignored) {}

    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $subject = "{$siteName} Bill & e-Ticket {$t['booking_reference']} — {$t['source']} to {$t['destination']}";

    $qrHtml = $inlineImages
        ? '<img src="cid:ticketqr" alt="Ticket QR Code" width="168" height="168" style="display:block;margin:0 auto;border:1px solid #e2e8f0;border-radius:10px;padding:6px;background:#ffffff">'
        : '';

    $html = '<!doctype html><html><body style="margin:0;padding:24px;background:#f4f7f5;font-family:Inter,Segoe UI,Arial,sans-serif;color:#111827">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb">'
        . '<tr><td style="background:#0f5c41;padding:20px 24px;color:#ffffff">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
        . '<td><div style="font-size:20px;font-weight:800;letter-spacing:-0.01em">' . $e($siteName) . ' e-Ticket</div>'
        . '<div style="font-size:13px;opacity:.9;margin-top:2px">' . $e($t['organization_name']) . '</div></td>'
        . '<td style="text-align:right"><div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.85">Reference</div>'
        . '<div style="font-size:18px;font-weight:800;font-family:monospace">' . $e($t['booking_reference']) . '</div></td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:24px">'
        . '<p style="margin:0 0 16px;font-size:15px">Hi <strong>' . $e($t['contact_name']) . '</strong>, your bus booking is confirmed! Show this e-Ticket and QR code to the conductor when boarding.</p>'
        . ($qrHtml ? '<div style="text-align:center;margin:16px 0 20px">' . $qrHtml . '<div style="font-size:12px;color:#6b7280;margin-top:6px">Scan to verify with ' . $e($t['organization_name']) . '</div></div>' : '')
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;font-size:14px;border-top:1px solid #e5e7eb">'
        . '<tr><td style="color:#6b7280;width:36%;border-bottom:1px solid #f1f5f9">Route</td><td style="font-weight:700;border-bottom:1px solid #f1f5f9">' . $e($t['source']) . ' &rarr; ' . $e($t['destination']) . '</td></tr>'
        . '<tr><td style="color:#6b7280;border-bottom:1px solid #f1f5f9">Boarding &rarr; Drop</td><td style="font-weight:600;border-bottom:1px solid #f1f5f9">' . $e($board) . ' &rarr; ' . $e($drop) . '</td></tr>'
        . '<tr><td style="color:#6b7280;border-bottom:1px solid #f1f5f9">Date &amp; Departure</td><td style="font-weight:600;border-bottom:1px solid #f1f5f9">' . $e(fmt_date($t['travel_date'])) . ' at ' . $e(fmt_time($t['departure_time'])) . '</td></tr>'
        . '<tr><td style="color:#6b7280;border-bottom:1px solid #f1f5f9">Bus</td><td style="border-bottom:1px solid #f1f5f9">' . $e($t['bus_name']) . ' &middot; ' . $e($t['registration_number']) . '</td></tr>'
        . '<tr><td style="color:#6b7280;border-bottom:1px solid #f1f5f9">Seat(s)</td><td style="font-size:16px;font-weight:800;color:#0f5c41;border-bottom:1px solid #f1f5f9">' . $e($seats) . '</td></tr>'
        . '<tr><td style="color:#6b7280;border-bottom:1px solid #f1f5f9">Fare</td><td style="font-weight:700;border-bottom:1px solid #f1f5f9">' . $e(npr($t['total_fare'])) . ' <span style="font-weight:400;color:#6b7280">(' . $e($payLabel) . ')</span></td></tr>'
        . '<tr><td style="color:#6b7280">Operator Contact</td><td>' . $e($t['operator_phone']) . '</td></tr>'
        . '</table>'
        . '<div style="margin-top:18px;padding:14px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px">'
        . '<div style="font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#0f5c41;font-weight:700;margin-bottom:8px">Payment Bill &amp; Receipt (' . $e($billNo) . ')</div>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="4" style="font-size:13px">'
        . '<tr><td style="color:#6b7280">Payment Status</td><td style="text-align:right;font-weight:700;color:' . ($isPaid ? '#15803d' : '#b45309') . '">' . $e($payLabel) . '</td></tr>'
        . '<tr><td style="color:#6b7280">Transaction Ref</td><td style="text-align:right;font-family:monospace">' . $e((string) ($t['payment_ref'] ?: '—')) . '</td></tr>'
        . '<tr><td style="color:#6b7280">Fare Breakdown</td><td style="text-align:right">' . $seatCount . ' seat(s) &times; ' . $e(npr($unitFare)) . '</td></tr>'
        . '<tr><td style="color:#6b7280">Paid / Issued At</td><td style="text-align:right">' . $e(fmt_datetime($paidAt)) . '</td></tr>'
        . '<tr><td style="font-weight:700;border-top:1px solid #e2e8f0;padding-top:8px">Total ' . ($isPaid ? 'Paid' : 'Payable') . '</td><td style="text-align:right;font-size:16px;font-weight:800;color:#0f5c41;border-top:1px solid #e2e8f0;padding-top:8px">' . $e(npr($t['total_fare'])) . '</td></tr>'
        . '</table></div>'
        . '<div style="text-align:center;margin-top:22px">'
        . '<a href="' . $e($ticketUrl) . '" style="display:inline-block;background:#2e7d5b;color:#ffffff;text-decoration:none;font-weight:700;padding:11px 22px;border-radius:999px;font-size:14px;margin:4px">Open QR Ticket</a>'
        . '<a href="' . $e($billUrl) . '" style="display:inline-block;background:#ffffff;color:#0f5c41;border:1.5px solid #2e7d5b;text-decoration:none;font-weight:700;padding:10px 20px;border-radius:999px;font-size:14px;margin:4px">View Payment Bill</a>'
        . '</div>'
        . '</td></tr>'
        . '<tr><td style="background:#f9fafb;padding:14px 24px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb">'
        . 'Issued ' . $e(fmt_datetime($t['issued_at'])) . ' &middot; ' . $e($siteName) . ' Smart Rural E-Ticketing'
        . '</td></tr></table></body></html>';

    $plain = "{$siteName} e-Ticket\n"
        . "Reference: {$t['booking_reference']}\n"
        . "Operator: {$t['organization_name']} ({$t['operator_phone']})\n"
        . "Route: {$t['source']} -> {$t['destination']}\n"
        . "Boarding -> Drop: {$board} -> {$drop}\n"
        . "Date & Time: " . fmt_date($t['travel_date']) . " at " . fmt_time($t['departure_time']) . "\n"
        . "Bus: {$t['bus_name']} ({$t['registration_number']})\n"
        . "Seat(s): {$seats}\n"
        . "Passenger: {$t['contact_name']}\n"
        . "Fare: " . npr($t['total_fare']) . " ({$payLabel})\n"
        . "Ticket Link: {$ticketUrl}\n";

    $res = smtp_send_email($t['passenger_email'], (string) $t['contact_name'], $subject, $html, $plain, $inlineImages);
    if ($res['ok']) {
        audit('ticket_email_sent', 'booking', $bookingId, "Sent e-Ticket {$t['booking_reference']} to {$t['passenger_email']}");
    } else {
        audit('ticket_email_failed', 'booking', $bookingId, $res['error']);
    }
    return $res;
}
