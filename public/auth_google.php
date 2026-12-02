<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = $input['action'] ?? 'google';

if ($action === 'logout') {
    $_SESSION = [];
    setcookie(session_name(), '', session_cookie_options(time() - 3600));
    session_destroy();
    echo json_encode(['ok' => true]);
    exit;
}

$staySignedIn = !empty($input['stay_signed_in']);
$sessionTtl = $staySignedIn ? STAY_SIGNED_IN_TTL : DEFAULT_SESSION_TTL;

$db = get_db();

if ($action === 'dev_login' && ($ENV['ALLOW_DEV_LOGIN'] ?? '0') === '1') {
    $email = strtolower(trim($input['email'] ?? ''));
    $stmt = $db->prepare('SELECT * FROM users WHERE email = :email AND active = 1 LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();
    if (!$user) {
        http_response_code(403);
        echo json_encode(['error' => 'User not found or inactive']);
        exit;
    }
    session_regenerate_id(true);
    $expiresAt = time() + $sessionTtl;
    $_SESSION['user'] = [
        'id'    => (int)$user['id'],
        'email' => $user['email'],
        'name'  => $user['name'],
        'role'  => $user['role'],
    ];
    $_SESSION['stay_signed_in'] = $staySignedIn;
    $_SESSION['expires_at'] = $expiresAt;
    setcookie(session_name(), session_id(), session_cookie_options($expiresAt));
    $db->prepare('UPDATE users SET last_login_at = datetime("now") WHERE id = :id')->execute([':id' => $user['id']]);
    record_user_access($db, $_SESSION['user'], 'login');
    echo json_encode(['ok' => true, 'user' => $_SESSION['user']]);
    exit;
}

$clientId = $ENV['GOOGLE_CLIENT_ID'] ?? '';
$idToken = $input['credential'] ?? '';

if (!$idToken || !$clientId) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing Google credential or GOOGLE_CLIENT_ID']);
    exit;
}

$verifyUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
$ctx = stream_context_create(['http' => ['timeout' => 8]]);
$resp = @file_get_contents($verifyUrl, false, $ctx);
$payload = $resp ? json_decode($resp, true) : null;

if (!$payload || ($payload['aud'] ?? '') !== $clientId || ($payload['email_verified'] ?? '') !== 'true') {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid or expired Google token']);
    exit;
}

$email = strtolower(trim($payload['email']));
$stmt = $db->prepare('SELECT * FROM users WHERE email = :email AND active = 1 LIMIT 1');
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(403);
    echo json_encode(['error' => "Access denied for {$email}. Ask Jonathan to grant portal access."]);
    exit;
}

$displayName = trim($payload['name'] ?? '') ?: $user['name'];
$upd = $db->prepare('UPDATE users SET google_sub = :sub, avatar_url = :pic, name = :name, last_login_at = datetime("now") WHERE id = :id');
$upd->execute([
    ':sub'  => $payload['sub'] ?? null,
    ':pic'  => $payload['picture'] ?? null,
    ':name' => $displayName,
    ':id'   => $user['id'],
]);

session_regenerate_id(true);
$expiresAt = time() + $sessionTtl;
$_SESSION['user'] = [
    'id'         => (int)$user['id'],
    'email'      => $user['email'],
    'name'       => $displayName,
    'role'       => $user['role'],
    'avatar_url' => $payload['picture'] ?? $user['avatar_url'],
];
$_SESSION['stay_signed_in'] = $staySignedIn;
$_SESSION['expires_at'] = $expiresAt;
setcookie(session_name(), session_id(), session_cookie_options($expiresAt));
record_user_access($db, $_SESSION['user'], 'login');

echo json_encode(['ok' => true, 'user' => $_SESSION['user']]);
