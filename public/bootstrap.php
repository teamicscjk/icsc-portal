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
