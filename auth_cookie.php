<?php

/**
 * Derive the HMAC signing key for stateless session cookies.
 */
function hotelms_auth_secret(): string
{
    $envSecret = getenv('SESSION_SECRET');
    if ($envSecret !== false && $envSecret !== '') {
        return $envSecret;
    }
    return hash('sha256', 'hotelms-php-session-key-v1|' . __DIR__);
}

function hotelms_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

/**
 * Issue an HttpOnly HMAC-SHA256 signed auth cookie so logins survive container restarts.
 */
function hotelms_set_auth_cookie(int $userId, string $username, int $ttlSeconds = 604800): void
{
    $exp = time() + $ttlSeconds;
    $payload = base64_encode(json_encode([
        'uid' => $userId,
        'usr' => $username,
        'exp' => $exp,
    ]));
    $sig = hash_hmac('sha256', $payload, hotelms_auth_secret());
    $value = $payload . '.' . $sig;
    $secure = hotelms_is_https();

    if (PHP_VERSION_ID >= 70300) {
        setcookie('hotelms_auth', $value, [
            'expires' => $exp,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        setcookie('hotelms_auth', $value, $exp, '/; samesite=Lax', '', $secure, true);
    }
}

/**
 * Clear the signed auth cookie on logout.
 */
function hotelms_clear_auth_cookie(): void
{
    $secure = hotelms_is_https();
    if (PHP_VERSION_ID >= 70300) {
        setcookie('hotelms_auth', '', [
            'expires' => time() - 42000,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        setcookie('hotelms_auth', '', time() - 42000, '/', '', $secure, true);
    }
    unset($_COOKIE['hotelms_auth']);
}

/**
 * Restore $_SESSION from the signed auth cookie when a fresh container instance handles the request.
 */
function hotelms_restore_session_from_cookie(?mysqli $conn): bool
{
    if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
        return true;
    }
    if (empty($_COOKIE['hotelms_auth']) || !is_string($_COOKIE['hotelms_auth'])) {
        return false;
    }

    $parts = explode('.', $_COOKIE['hotelms_auth'], 2);
    if (count($parts) !== 2) {
        return false;
    }
    [$payload, $sig] = $parts;
    $expected = hash_hmac('sha256', $payload, hotelms_auth_secret());
    if (!hash_equals($expected, $sig)) {
        return false;
    }

    $decoded = json_decode((string) base64_decode($payload, true), true);
    if (!is_array($decoded) || empty($decoded['uid']) || empty($decoded['exp']) || (int) $decoded['exp'] < time()) {
        return false;
    }

    $uid = (int) $decoded['uid'];
    $username = (string) ($decoded['usr'] ?? '');

    if ($conn instanceof mysqli) {
        $stmt = @mysqli_prepare($conn, "SELECT id, username FROM `user` WHERE `id` = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $uid);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_bind_result($stmt, $dbId, $dbUser);
            $found = mysqli_stmt_fetch($stmt);
            mysqli_stmt_close($stmt);
            if (!$found) {
                return false;
            }
            $uid = (int) $dbId;
            $username = (string) $dbUser;
        }
    }

    $_SESSION['user_id'] = $uid;
    $_SESSION['username'] = $username;
    return true;
}
