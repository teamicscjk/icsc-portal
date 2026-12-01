<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400 * 7,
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
    return $_SESSION['user'] ?? null;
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
