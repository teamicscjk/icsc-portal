<?php
declare(strict_types=1);

const DEFAULT_SESSION_TTL = 8 * 3600;       // 8 hours
const STAY_SIGNED_IN_TTL  = 30 * 86400;     // 30 days

function session_cookie_options(int $expires = 0): array {
    return [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

if (session_status() === PHP_SESSION_NONE) {
    $sessionDir = __DIR__ . '/../data/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    ini_set('session.gc_maxlifetime', (string)STAY_SIGNED_IN_TTL);
    ini_set('session.cookie_lifetime', (string)DEFAULT_SESSION_TTL);
    session_set_cookie_params([
        'lifetime' => DEFAULT_SESSION_TTL,
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function load_env(string $path): array {
    if (!file_exists($path)) {
        return [];
    }
    $vars = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $vars[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
    }
    return $vars;
}

$ENV = load_env(__DIR__ . '/../.env');

function get_db(): PDO {
    global $ENV;
    static $pdo = null;
    if ($pdo === null) {
        $customPath = trim($ENV['DB_PATH'] ?? '');
        $dbPath = $customPath !== '' ? $customPath : (__DIR__ . '/../data/portal.sqlite');
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON;');
    }
    return $pdo;
}

function get_portal_version(): array {
    static $info = null;
    if ($info !== null) {
        return $info;
    }
    $repoDir = escapeshellarg(realpath(__DIR__ . '/..') ?: (__DIR__ . '/..'));
    $out = [];
    $code = 1;
    @exec("git -C {$repoDir} log -1 --format=%h\\|%cI 2>/dev/null", $out, $code);
    if ($code === 0 && !empty($out[0]) && str_contains($out[0], '|')) {
        [$hash, $iso] = explode('|', trim($out[0]), 2);
        $info = ['version' => $hash, 'updated_at' => $iso];
        return $info;
    }
    $mtime = @filemtime(__DIR__ . '/index.php') ?: time();
    $info = ['version' => 'local', 'updated_at' => gmdate('c', $mtime)];
    return $info;
}

function current_user(): ?array {
    $user = $_SESSION['user'] ?? null;
    if (!$user) {
        return null;
    }
    $now = time();
    $expiresAt = isset($_SESSION['expires_at']) ? (int)$_SESSION['expires_at'] : 0;
    if ($expiresAt > 0 && $now > $expiresAt) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            setcookie(session_name(), '', session_cookie_options($now - 3600));
            @session_destroy();
        }
        return null;
    }
    if (!empty($_SESSION['stay_signed_in'])) {
        if ($expiresAt === 0 || ($expiresAt - $now) < (STAY_SIGNED_IN_TTL - 3600)) {
            $newExp = $now + STAY_SIGNED_IN_TTL;
            $_SESSION['expires_at'] = $newExp;
            if (!headers_sent()) {
                setcookie(session_name(), session_id(), session_cookie_options($newExp));
            }
        }
    }
    return $user;
}

function require_auth(?array $allowedRoles = null): array {
    $user = current_user();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }
    if ($allowedRoles !== null && !in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        echo json_encode(['error' => 'Insufficient permissions']);
        exit;
    }
    return $user;
}

function ensure_access_logs_table(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS access_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            email TEXT NOT NULL,
            name TEXT NOT NULL DEFAULT '',
            role TEXT NOT NULL DEFAULT '',
            event_type TEXT NOT NULL DEFAULT 'visit',
            ip_address TEXT NOT NULL DEFAULT '',
            location TEXT NOT NULL DEFAULT '',
            user_agent TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");
}

function ensure_passkeys_table(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS user_passkeys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            credential_id TEXT NOT NULL UNIQUE,
            public_key_pem TEXT NOT NULL,
            alg INTEGER NOT NULL DEFAULT -7,
            sign_count INTEGER NOT NULL DEFAULT 0,
            label TEXT NOT NULL DEFAULT 'Passkey',
            transports TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            last_used_at TEXT NULL
        )
    ");
}

function get_client_ip(): string {
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = trim($part);
        }
    }
    if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_X_REAL_IP']);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim((string)$_SERVER['REMOTE_ADDR']);
    }
    foreach ($candidates as $ip) {
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '';
}

function resolve_ip_location(string $ip, PDO $db): string {
    $cfParts = array_filter([
        trim((string)($_SERVER['HTTP_CF_IPCITY'] ?? '')),
        trim((string)($_SERVER['HTTP_CF_REGION'] ?? '')),
        trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')),
    ]);
    if (!empty($cfParts)) {
        return implode(', ', $cfParts);
    }
    if ($ip === '') {
        return '';
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return 'Local / Private Network';
    }
    try {
        $stmt = $db->prepare("
            SELECT location FROM access_logs
            WHERE ip_address = :ip AND location != '' AND created_at >= datetime('now', '-24 hours')
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([':ip' => $ip]);
        $cached = $stmt->fetchColumn();
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
    } catch (Throwable $e) {
        // Ignore cache lookup failure
    }
    $ctx = stream_context_create(['http' => ['timeout' => 1.5, 'ignore_errors' => true]]);
    $raw = @file_get_contents('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,city,regionName,countryCode,isp', false, $ctx);
    if (!$raw) {
        return '';
    }
    $geo = json_decode($raw, true);
    if (!is_array($geo) || ($geo['status'] ?? '') !== 'success') {
        return '';
    }
    $parts = array_filter([
        trim((string)($geo['city'] ?? '')),
        trim((string)($geo['regionName'] ?? '')),
        trim((string)($geo['countryCode'] ?? '')),
    ]);
    $loc = implode(', ', $parts);
    $isp = trim((string)($geo['isp'] ?? ''));
    if ($loc !== '' && $isp !== '') {
        return "{$loc} ({$isp})";
    }
    return $loc !== '' ? $loc : $isp;
}

function record_user_access(PDO $db, array $user, string $eventType = 'visit'): void {
    try {
        ensure_access_logs_table($db);
        $ip = get_client_ip();
        $email = strtolower(trim((string)($user['email'] ?? '')));
        if ($email === '') {
            return;
        }
        if ($eventType === 'visit') {
            $recent = $db->prepare("
                SELECT id FROM access_logs
                WHERE email = :email AND ip_address = :ip AND created_at >= datetime('now', '-15 minutes')
                ORDER BY id DESC LIMIT 1
            ");
            $recent->execute([':email' => $email, ':ip' => $ip]);
            if ($recent->fetchColumn()) {
                return;
            }
        }
        $location = resolve_ip_location($ip, $db);
        $ua = substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500);
        $ins = $db->prepare("
            INSERT INTO access_logs (user_id, email, name, role, event_type, ip_address, location, user_agent)
            VALUES (:uid, :email, :name, :role, :etype, :ip, :loc, :ua)
        ");
        $ins->execute([
            ':uid'   => isset($user['id']) ? (int)$user['id'] : null,
            ':email' => $email,
            ':name'  => (string)($user['name'] ?? ''),
            ':role'  => (string)($user['role'] ?? ''),
            ':etype' => $eventType,
            ':ip'    => $ip,
            ':loc'   => $location,
            ':ua'    => $ua,
        ]);
    } catch (Throwable $e) {
        // Never block auth or dashboard load if access logging fails
    }
}

function get_portal_url(): string {
    global $ENV;
    $configured = trim((string)($ENV['PORTAL_URL'] ?? ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '') {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        return ($isHttps ? 'https' : 'http') . '://' . $host;
    }
    return '';
}

function notify_log(string $status, string $to, string $subject, string $detail = ''): void {
    try {
        $logDir = __DIR__ . '/../data';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . '/notify.log';
        $ts = gmdate('Y-m-d H:i:s');
        $cleanSubj = str_replace(["\r", "\n", '"'], [' ', ' ', "'"], $subject);
        $cleanDetail = str_replace(["\r", "\n"], [' ', ' '], $detail);
        $line = sprintf("[%s UTC] [%s] to=%s subject=\"%s\"%s\n",
            $ts,
            strtoupper($status),
            $to !== '' ? $to : '-',
            $cleanSubj,
            $cleanDetail !== '' ? ' ' . $cleanDetail : ''
        );
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        // Never let logging failure affect API execution
    }
}

function smtp_read_response($fp): array {
    $lines = [];
    $code = 0;
    while (!feof($fp)) {
        $line = fgets($fp, 4096);
        if ($line === false) {
            break;
        }
        $line = rtrim($line, "\r\n");
        $lines[] = $line;
        if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
            $code = (int)$m[1];
            if ($m[2] === ' ') {
                break;
            }
        } else {
            break;
        }
    }
    return [$code, implode("\n", $lines)];
}

function smtp_command($fp, string $cmd, array $expectedCodes): string {
    if (@fwrite($fp, $cmd . "\r\n") === false) {
        throw new RuntimeException('Failed to write to SMTP socket');
    }
    [$code, $resp] = smtp_read_response($fp);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException("SMTP error after command (" . strtok($cmd, " \r\n") . "): [{$code}] {$resp}");
    }
    return $resp;
}

function smtp_encode_header(string $text): string {
    $clean = str_replace(["\r", "\n"], ' ', $text);
    if (preg_match('/[^\x20-\x7E]/', $clean)) {
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }
    return $clean;
}

function send_smtp_mail(string|array $to, string $subject, string $textBody, ?string $htmlBody = null, array $attachments = []): array {
    global $ENV;
    $rawList = is_array($to) ? $to : explode(',', $to);
    $recipients = [];
    foreach ($rawList as $addr) {
        $addr = strtolower(trim((string)$addr));
        if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
            $recipients[$addr] = $addr;
        }
    }
    $recipients = array_values($recipients);
    $toLabel = implode(', ', $recipients);

    if (empty($recipients)) {
        notify_log('SKIPPED', '', $subject, 'No valid recipients');
        return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => 'No valid recipients', 'recipients' => []];
    }

    $host = trim((string)($ENV['SMTP_HOST'] ?? 'smtp.gmail.com'));
    if ($host === '') {
        $host = 'smtp.gmail.com';
    }
    $port = (int)($ENV['SMTP_PORT'] ?? 587);
    if ($port <= 0) {
        $port = 587;
    }
    $user = trim((string)($ENV['SMTP_USER'] ?? ($ENV['GMAIL_IMAP_USER'] ?? '')));
    $pass = (string)($ENV['SMTP_PASSWORD'] ?? ($ENV['GMAIL_IMAP_APP_PASSWORD'] ?? ''));
    $fromEmail = trim((string)($ENV['SMTP_FROM_EMAIL'] ?? $user));
    $fromName = trim((string)($ENV['SMTP_FROM_NAME'] ?? 'ICSC / Three Lanterns Portal'));

    if ($user === '' || $pass === '' || str_starts_with($pass, 'your_') || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $err = 'SMTP credentials not configured in .env';
        notify_log('SKIPPED', $toLabel, $subject, $err);
        return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => $err, 'recipients' => $recipients];
    }

    $validAttachments = [];
    foreach ($attachments as $att) {
        if (!is_array($att)) {
            continue;
        }
        $attName = trim((string)($att['filename'] ?? ''));
        $attContent = (string)($att['content'] ?? '');
        if ($attName === '' || $attContent === '') {
            continue;
        }
        $attMime = trim((string)($att['mime'] ?? 'application/pdf')) ?: 'application/pdf';
        $safeName = str_replace(["\r", "\n", '"'], ['', '', ''], basename($attName));
        $validAttachments[] = [
            'filename' => $safeName,
            'mime'     => $attMime,
            'content'  => $attContent,
        ];
    }

    $fp = null;
    try {
        $transport = ($port === 465) ? 'ssl' : 'tcp';
        $errno = 0;
        $errstr = '';
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
            ],
        ]);
        $fp = @stream_socket_client("{$transport}://{$host}:{$port}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new RuntimeException("SMTP connect failed ({$host}:{$port}): [{$errno}] {$errstr}");
        }
        stream_set_timeout($fp, 15);

        [$greetCode, $greetResp] = smtp_read_response($fp);
        if ($greetCode !== 220) {
            throw new RuntimeException("SMTP greeting failed: [{$greetCode}] {$greetResp}");
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        smtp_command($fp, "EHLO {$ehloHost}", [250]);

        if ($port !== 465) {
            smtp_command($fp, 'STARTTLS', [220]);
            $cryptoMethods = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethods |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (!@stream_socket_enable_crypto($fp, true, $cryptoMethods)) {
                throw new RuntimeException('SMTP STARTTLS negotiation failed');
            }
            smtp_command($fp, "EHLO {$ehloHost}", [250]);
        }

        smtp_command($fp, 'AUTH LOGIN', [334]);
        smtp_command($fp, base64_encode($user), [334]);
        smtp_command($fp, base64_encode($pass), [235]);

        smtp_command($fp, "MAIL FROM:<{$fromEmail}>", [250]);
        foreach ($recipients as $rcpt) {
            smtp_command($fp, "RCPT TO:<{$rcpt}>", [250, 251]);
        }
        smtp_command($fp, 'DATA', [354]);

        $encodedFromName = smtp_encode_header($fromName);
        $encodedSubject = smtp_encode_header($subject);
        $msgId = sprintf('<%s.%s@%s>', bin2hex(random_bytes(8)), (string)time(), $ehloHost);
        $headers = [
            'Date: ' . gmdate('r'),
            "From: {$encodedFromName} <{$fromEmail}>",
            'To: ' . implode(', ', array_map(fn($r) => "<{$r}>", $recipients)),
            "Subject: {$encodedSubject}",
            "Message-ID: {$msgId}",
            'MIME-Version: 1.0',
        ];

        $normText = str_replace(["\r\n", "\r"], "\n", $textBody);
        $normText = str_replace("\n", "\r\n", $normText);
        $hasHtml = ($htmlBody !== null && trim($htmlBody) !== '');

        if (!empty($validAttachments)) {
            $mixedBoundary = 'm_' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/mixed; boundary=\"{$mixedBoundary}\"";
            $body = "--{$mixedBoundary}\r\n";

            if ($hasHtml) {
                $altBoundary = 'b_' . bin2hex(random_bytes(12));
                $normHtml = str_replace(["\r\n", "\r"], "\n", $htmlBody);
                $normHtml = str_replace("\n", "\r\n", $normHtml);

                $body .= "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"\r\n\r\n";
                $body .= "--{$altBoundary}\r\n";
                $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
                $body .= chunk_split(base64_encode($normText), 76, "\r\n") . "\r\n";
                $body .= "--{$altBoundary}\r\n";
                $body .= "Content-Type: text/html; charset=UTF-8\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
                $body .= chunk_split(base64_encode($normHtml), 76, "\r\n") . "\r\n";
                $body .= "--{$altBoundary}--\r\n";
            } else {
                $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
                $body .= chunk_split(base64_encode($normText), 76, "\r\n") . "\r\n";
            }

            foreach ($validAttachments as $att) {
                $body .= "--{$mixedBoundary}\r\n";
                $body .= "Content-Type: {$att['mime']}; name=\"{$att['filename']}\"\r\n";
                $body .= "Content-Disposition: attachment; filename=\"{$att['filename']}\"\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
                $body .= chunk_split(base64_encode($att['content']), 76, "\r\n") . "\r\n";
            }
            $body .= "--{$mixedBoundary}--\r\n";
        } elseif ($hasHtml) {
            $boundary = 'b_' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundary}\"";
            $normHtml = str_replace(["\r\n", "\r"], "\n", $htmlBody);
            $normHtml = str_replace("\n", "\r\n", $normHtml);

            $body  = "--{$boundary}\r\n";
            $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $body .= chunk_split(base64_encode($normText), 76, "\r\n") . "\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $body .= chunk_split(base64_encode($normHtml), 76, "\r\n") . "\r\n";
            $body .= "--{$boundary}--\r\n";
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($normText), 76, "\r\n");
        }

        $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $rawMessage = preg_replace('/^\./m', '..', $rawMessage);
        if (!str_ends_with($rawMessage, "\r\n")) {
            $rawMessage .= "\r\n";
        }

        if (@fwrite($fp, $rawMessage . ".\r\n") === false) {
            throw new RuntimeException('Failed to send SMTP DATA payload');
        }
        [$dataCode, $dataResp] = smtp_read_response($fp);
        if ($dataCode !== 250) {
            throw new RuntimeException("SMTP DATA rejected: [{$dataCode}] {$dataResp}");
        }

        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        $fp = null;

        notify_log('SENT', $toLabel, $subject, "via {$host}:{$port}");
        return ['ok' => true, 'sent' => true, 'skipped' => false, 'error' => '', 'recipients' => $recipients];
    } catch (Throwable $e) {
        if (is_resource($fp)) {
            @fclose($fp);
        }
        $err = $e->getMessage();
        notify_log('FAILED', $toLabel, $subject, $err);
        return ['ok' => false, 'sent' => false, 'skipped' => false, 'error' => $err, 'recipients' => $recipients];
    }
}
