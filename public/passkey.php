<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json');

function b64u_encode(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64u_decode(string $str): string {
    $pad = strlen($str) % 4;
    if ($pad > 0) {
        $str .= str_repeat('=', 4 - $pad);
    }
    $out = base64_decode(strtr($str, '-_', '+/'), true);
    if ($out === false) {
        throw new RuntimeException('Invalid base64url encoding');
    }
    return $out;
}

function webauthn_rp_id(): string {
    $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    if (str_starts_with($host, '[')) {
        $end = strpos($host, ']');
        return $end !== false ? substr($host, 1, $end - 1) : 'localhost';
    }
    return explode(':', $host, 2)[0] ?: 'localhost';
}

function webauthn_allowed_origins(): array {
    $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $origins = [($isHttps ? 'https://' : 'http://') . $host];
    // Allow https variant when behind TLS-terminating reverse proxy
    if (!$isHttps) {
        $origins[] = 'https://' . $host;
    }
    return array_unique($origins);
}

/**
 * Minimal pure-PHP CBOR decoder for WebAuthn attestationObject & COSE keys.
 */
function cbor_decode_item(string $data, int &$offset) {
    if (!isset($data[$offset])) {
        throw new RuntimeException('Unexpected end of CBOR data');
    }
    $initial = ord($data[$offset++]);
    $major = $initial >> 5;
    $add = $initial & 0x1f;

    $readLen = static function (int $addInfo) use ($data, &$offset): int {
        if ($addInfo < 24) {
            return $addInfo;
        }
        if ($addInfo === 24) {
            $v = ord($data[$offset] ?? "\0");
            $offset += 1;
            return $v;
        }
        if ($addInfo === 25) {
            $u = unpack('n', substr($data, $offset, 2));
            $offset += 2;
            return (int)$u[1];
        }
        if ($addInfo === 26) {
            $u = unpack('N', substr($data, $offset, 4));
            $offset += 4;
            return (int)$u[1];
        }
        if ($addInfo === 27) {
            $u = unpack('J', substr($data, $offset, 8));
            $offset += 8;
            return (int)$u[1];
        }
        throw new RuntimeException('Unsupported CBOR length info: ' . $addInfo);
    };

    switch ($major) {
        case 0: // unsigned int
            return $readLen($add);
        case 1: // negative int (-1 - n)
            return -1 - $readLen($add);
        case 2: // byte string
            $len = $readLen($add);
            $val = substr($data, $offset, $len);
            $offset += $len;
            return $val;
        case 3: // text string
            $len = $readLen($add);
            $val = substr($data, $offset, $len);
            $offset += $len;
            return $val;
        case 4: // array
            $count = $readLen($add);
            $arr = [];
            for ($i = 0; $i < $count; $i++) {
                $arr[] = cbor_decode_item($data, $offset);
            }
            return $arr;
        case 5: // map
            $count = $readLen($add);
            $map = [];
            for ($i = 0; $i < $count; $i++) {
                $k = cbor_decode_item($data, $offset);
                $v = cbor_decode_item($data, $offset);
                $map[$k] = $v;
            }
            return $map;
        case 7: // simple / float
            if ($add === 20) return false;
            if ($add === 21) return true;
            if ($add === 22 || $add === 23) return null;
            throw new RuntimeException('Unsupported CBOR simple value');
        default:
            throw new RuntimeException('Unsupported CBOR major type: ' . $major);
    }
}

function der_len(int $len): string {
    if ($len < 128) {
        return chr($len);
    }
    $bytes = ltrim(pack('N', $len), "\x00");
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function der_tlv(int $tag, string $val): string {
    return chr($tag) . der_len(strlen($val)) . $val;
}

function der_int(string $bin): string {
    $bin = ltrim($bin, "\x00");
    if ($bin === '') {
        $bin = "\x00";
    }
    if (ord($bin[0]) & 0x80) {
        $bin = "\x00" . $bin;
    }
    return der_tlv(0x02, $bin);
}

function cose_key_to_pem(array $cose): array {
    $kty = (int)($cose[1] ?? 0);
    $alg = (int)($cose[3] ?? 0);

    // EC2 P-256 (ES256, alg -7)
    if ($kty === 2 && ($cose[-1] ?? 0) === 1) {
        $x = (string)($cose[-2] ?? '');
        $y = (string)($cose[-3] ?? '');
        if (strlen($x) !== 32 || strlen($y) !== 32) {
            throw new RuntimeException('Invalid EC2 P-256 coordinate length');
        }
        $header = hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004');
        $der = $header . $x . $y;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        return [$pem, $alg ?: -7];
    }

    // RSA (RS256, alg -257)
    if ($kty === 3) {
        $n = (string)($cose[-1] ?? '');
        $e = (string)($cose[-2] ?? '');
        if ($n === '' || $e === '') {
            throw new RuntimeException('Invalid RSA COSE key');
        }
        $rsaPub = der_tlv(0x30, der_int($n) . der_int($e));
        $bitStr = der_tlv(0x03, "\x00" . $rsaPub);
        $algId = hex2bin('300d06092a864886f70d0101010500');
        $der = der_tlv(0x30, $algId . $bitStr);
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        return [$pem, $alg ?: -257];
    }

    throw new RuntimeException("Unsupported passkey algorithm (kty={$kty}, alg={$alg})");
}

try {
    $db = get_db();
    ensure_passkeys_table($db);
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($action === 'list' && $method === 'GET') {
        $user = require_auth();
        $stmt = $db->prepare('SELECT id, label, created_at, last_used_at FROM user_passkeys WHERE user_id = :uid ORDER BY id DESC');
        $stmt->execute([':uid' => $user['id']]);
        echo json_encode(['ok' => true, 'passkeys' => $stmt->fetchAll()]);
        exit;
    }

    if ($action === 'register_options' && $method === 'POST') {
        $user = require_auth();
        $challenge = random_bytes(32);
        $_SESSION['webauthn_reg_challenge'] = b64u_encode($challenge);

        $stmt = $db->prepare('SELECT credential_id FROM user_passkeys WHERE user_id = :uid');
        $stmt->execute([':uid' => $user['id']]);
        $exclude = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['credential_id']], $stmt->fetchAll());

        echo json_encode([
            'ok' => true,
            'options' => [
                'challenge' => $_SESSION['webauthn_reg_challenge'],
                'rp' => [
                    'name' => 'ICSC / Three Lanterns Portal',
                    'id'   => webauthn_rp_id(),
                ],
                'user' => [
                    'id'          => b64u_encode('kds-user-' . $user['id']),
                    'name'        => $user['email'],
                    'displayName' => $user['name'],
                ],
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7],
                    ['type' => 'public-key', 'alg' => -257],
                ],
                'timeout' => 60000,
                'attestation' => 'none',
                'excludeCredentials' => $exclude,
                'authenticatorSelection' => [
                    'residentKey'        => 'required',
                    'requireResidentKey' => true,
                    'userVerification'   => 'preferred',
                ],
            ],
        ]);
        exit;
    }

    if ($action === 'register_verify' && $method === 'POST') {
        $user = require_auth();
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $expectedChallenge = (string)($_SESSION['webauthn_reg_challenge'] ?? '');
        unset($_SESSION['webauthn_reg_challenge']);
        if ($expectedChallenge === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Passkey registration session expired. Try again.']);
            exit;
        }

        $clientDataRaw = b64u_decode((string)($data['clientDataJSON'] ?? ''));
        $clientData = json_decode($clientDataRaw, true);
        if (!is_array($clientData)
            || ($clientData['type'] ?? '') !== 'webauthn.create'
            || ($clientData['challenge'] ?? '') !== $expectedChallenge
            || !in_array(($clientData['origin'] ?? ''), webauthn_allowed_origins(), true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid clientDataJSON origin or challenge']);
            exit;
        }

        $attBytes = b64u_decode((string)($data['attestationObject'] ?? ''));
        $off = 0;
        $attObj = cbor_decode_item($attBytes, $off);
        if (!is_array($attObj) || empty($attObj['authData'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid attestationObject']);
            exit;
        }
        $authData = (string)$attObj['authData'];
        if (strlen($authData) < 55) {
            http_response_code(400);
            echo json_encode(['error' => 'Authenticator data too short']);
            exit;
        }

        $rpIdHash = substr($authData, 0, 32);
        if (!hash_equals(hash('sha256', webauthn_rp_id(), true), $rpIdHash)) {
            http_response_code(400);
            echo json_encode(['error' => 'RP ID mismatch']);
            exit;
        }

        $flags = ord($authData[32]);
        if (($flags & 0x01) === 0 || ($flags & 0x40) === 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Passkey attestation missing user presence or credential data']);
            exit;
        }

        $signCount = unpack('N', substr($authData, 33, 4))[1];
        $credIdLen = unpack('n', substr($authData, 53, 2))[1];
        $credIdBin = substr($authData, 55, $credIdLen);
        $coseOffset = 55 + $credIdLen;
        $coseKey = cbor_decode_item($authData, $coseOffset);
        if (!is_array($coseKey)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid COSE public key']);
            exit;
        }

        [$pem, $alg] = cose_key_to_pem($coseKey);
        $credIdB64u = b64u_encode($credIdBin);
        $label = trim((string)($data['label'] ?? '')) ?: 'Passkey';
        $transports = is_array($data['transports'] ?? null) ? implode(',', array_map('strval', $data['transports'])) : '';

        $ins = $db->prepare('
            INSERT INTO user_passkeys (user_id, credential_id, public_key_pem, alg, sign_count, label, transports)
            VALUES (:uid, :cid, :pem, :alg, :cnt, :lbl, :tr)
        ');
        $ins->execute([
            ':uid' => $user['id'],
            ':cid' => $credIdB64u,
            ':pem' => $pem,
            ':alg' => $alg,
            ':cnt' => $signCount,
            ':lbl' => mb_substr($label, 0, 80),
            ':tr'  => $transports,
        ]);

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'delete' && $method === 'POST') {
        $user = require_auth();
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid passkey ID required']);
            exit;
        }
        $stmt = $db->prepare('DELETE FROM user_passkeys WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $id, ':uid' => $user['id']]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'login_options' && $method === 'POST') {
        $challenge = random_bytes(32);
        $_SESSION['webauthn_auth_challenge'] = b64u_encode($challenge);
        echo json_encode([
            'ok' => true,
            'options' => [
                'challenge'        => $_SESSION['webauthn_auth_challenge'],
                'rpId'             => webauthn_rp_id(),
                'timeout'          => 60000,
                'userVerification' => 'preferred',
            ],
        ]);
        exit;
    }

    if ($action === 'login_verify' && $method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $expectedChallenge = (string)($_SESSION['webauthn_auth_challenge'] ?? '');
        unset($_SESSION['webauthn_auth_challenge']);
        if ($expectedChallenge === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Passkey challenge expired. Please try again.']);
            exit;
        }

        $credId = (string)($data['id'] ?? '');
        $clientDataRaw = b64u_decode((string)($data['clientDataJSON'] ?? ''));
        $clientData = json_decode($clientDataRaw, true);
        if (!is_array($clientData)
            || ($clientData['type'] ?? '') !== 'webauthn.get'
            || ($clientData['challenge'] ?? '') !== $expectedChallenge
            || !in_array(($clientData['origin'] ?? ''), webauthn_allowed_origins(), true)) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid passkey challenge or origin']);
            exit;
        }

        $stmt = $db->prepare('
            SELECT pk.*, u.id AS u_id, u.email AS u_email, u.name AS u_name, u.role AS u_role, u.active AS u_active
            FROM user_passkeys pk
            JOIN users u ON u.id = pk.user_id
            WHERE pk.credential_id = :cid
            LIMIT 1
        ');
        $stmt->execute([':cid' => $credId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['u_active'] !== 1) {
            http_response_code(403);
            echo json_encode(['error' => 'Passkey not recognized or user access revoked']);
            exit;
        }

        $authData = b64u_decode((string)($data['authenticatorData'] ?? ''));
        $signature = b64u_decode((string)($data['signature'] ?? ''));
        if (strlen($authData) < 37) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid authenticatorData']);
            exit;
        }

        $rpIdHash = substr($authData, 0, 32);
        if (!hash_equals(hash('sha256', webauthn_rp_id(), true), $rpIdHash)) {
            http_response_code(401);
            echo json_encode(['error' => 'RP ID mismatch']);
            exit;
        }

        $flags = ord($authData[32]);
        if (($flags & 0x01) === 0) {
            http_response_code(401);
            echo json_encode(['error' => 'User presence check failed']);
            exit;
        }

        $signedPayload = $authData . hash('sha256', $clientDataRaw, true);
        $verified = openssl_verify($signedPayload, $signature, $row['public_key_pem'], OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            http_response_code(401);
            echo json_encode(['error' => 'Passkey signature verification failed']);
            exit;
        }

        $newCount = unpack('N', substr($authData, 33, 4))[1];
        $oldCount = (int)$row['sign_count'];
        if ($newCount > 0 && $oldCount > 0 && $newCount <= $oldCount) {
            http_response_code(401);
            echo json_encode(['error' => 'Passkey counter anomaly detected']);
            exit;
        }

        $db->prepare('UPDATE user_passkeys SET sign_count = :cnt, last_used_at = datetime("now") WHERE id = :id')
            ->execute([':cnt' => max($newCount, $oldCount), ':id' => $row['id']]);
        $db->prepare('UPDATE users SET last_login_at = datetime("now") WHERE id = :id')
            ->execute([':id' => $row['u_id']]);

        $staySignedIn = !empty($data['stay_signed_in']);
        $ttl = $staySignedIn ? STAY_SIGNED_IN_TTL : DEFAULT_SESSION_TTL;
        $expiresAt = time() + $ttl;
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int)$row['u_id'],
            'email' => $row['u_email'],
            'name'  => $row['u_name'],
            'role'  => $row['u_role'],
        ];
        $_SESSION['stay_signed_in'] = $staySignedIn;
        $_SESSION['expires_at'] = $expiresAt;
        setcookie(session_name(), session_id(), session_cookie_options($expiresAt));
        record_user_access($db, $_SESSION['user'], 'login');

        echo json_encode(['ok' => true, 'user' => $_SESSION['user']]);
        exit;
    }

    http_response_code(404);
    echo json_encode(['error' => 'Unknown passkey action']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
