<?php

if (defined('HOTELMS_DB_BOOTSTRAPPED')) {
    return;
}
define('HOTELMS_DB_BOOTSTRAPPED', true);

require_once __DIR__ . '/session_handler.php';

/**
 * Return the first non-empty environment variable value from a candidate list.
 */
function hotelms_env(array $keys, $default = '')
{
    foreach ($keys as $key) {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
    }
    return $default;
}

/**
 * Resolve MySQL connection settings from URL or discrete environment variables.
 */
function hotelms_resolve_db_config(): array
{
    $url = hotelms_env(['DATABASE_URL', 'MYSQL_URL', 'JAWSDB_URL', 'CLEARDB_DATABASE_URL']);
    if ($url !== '') {
        $parts = parse_url($url);
        if (is_array($parts) && !empty($parts['host'])) {
            $query = [];
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $query);
            }
            $sslFlag = hotelms_env(['DB_SSL'], '');
            $useSsl = in_array(strtolower($sslFlag), ['1', 'true', 'yes', 'required'], true)
                || (isset($query['ssl-mode']) && strtoupper((string) $query['ssl-mode']) !== 'DISABLED')
                || (isset($query['sslmode']) && strtolower((string) $query['sslmode']) !== 'disable');

            return [
                'configured' => true,
                'host' => $parts['host'],
                'port' => isset($parts['port']) ? (int) $parts['port'] : 3306,
                'user' => isset($parts['user']) ? urldecode($parts['user']) : 'root',
                'pass' => isset($parts['pass']) ? urldecode($parts['pass']) : '',
                'name' => isset($parts['path']) ? ltrim($parts['path'], '/') : 'hotelms',
                'ssl' => $useSsl,
            ];
        }
    }

    $host = hotelms_env(['DB_HOST', 'MYSQL_HOST', 'MYSQLHOST']);
    if ($host !== '') {
        $sslFlag = hotelms_env(['DB_SSL', 'MYSQL_SSL'], '');
        return [
            'configured' => true,
            'host' => $host,
            'port' => (int) hotelms_env(['DB_PORT', 'MYSQL_PORT', 'MYSQLPORT'], '3306'),
            'user' => hotelms_env(['DB_USER', 'MYSQL_USER', 'MYSQLUSER'], 'root'),
            'pass' => hotelms_env(['DB_PASS', 'DB_PASSWORD', 'MYSQL_PASSWORD', 'MYSQLPASSWORD'], ''),
            'name' => hotelms_env(['DB_NAME', 'MYSQL_DATABASE', 'MYSQLDATABASE'], 'hotelms'),
            'ssl' => in_array(strtolower($sslFlag), ['1', 'true', 'yes', 'required'], true),
        ];
    }

    return [
        'configured' => false,
        'host' => 'localhost',
        'port' => 3306,
        'user' => 'root',
        'pass' => '',
        'name' => 'hotelms',
        'ssl' => false,
    ];
}

/**
 * Render a clean 503 setup notice when running in a stateless container without DB config.
 */
function hotelms_render_db_setup_error(string $message, bool $isMissingConfig): void
{
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
    }
    $title = $isMissingConfig ? 'MySQL Database Configuration Required' : 'Database Connection Error';
    $safeMsg = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><meta name='viewport' content='width=device-width, initial-scale=1'>"
        . "<title>{$title} - HotelMS</title>"
        . "<link href='css/bootstrap.min.css' rel='stylesheet'></head><body style='background:#f4f6f9;padding:40px 15px;'>"
        . "<div class='container' style='max-width:680px;background:#fff;border-radius:6px;padding:30px;box-shadow:0 2px 8px rgba(0,0,0,0.08);'>"
        . "<h2 style='margin-top:0;color:#2c3e50;'>{$title}</h2>"
        . "<p class='text-muted'>HotelMS-PHP is running, but cannot reach a MySQL database yet.</p>"
        . "<div class='alert alert-warning'>{$safeMsg}</div>"
        . "<h4>How to finish setup on Vercel</h4>"
        . "<ol>"
        . "<li>Provision a MySQL database (e.g. Aiven, TiDB Cloud, Railway, or AWS RDS).</li>"
        . "<li>In Vercel Project Settings &rarr; Environment Variables, set either <code>DATABASE_URL</code> (e.g. <code>mysql://user:pass@host:port/hotelms</code>) or <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_USER</code>, <code>DB_PASS</code>, <code>DB_NAME</code> (and <code>DB_SSL=true</code> if your provider requires TLS).</li>"
        . "<li>Redeploy. The schema and seed data from <code>DATABASE FILE/hotelms.sql</code> will import automatically on the first request.</li>"
        . "</ol></div></body></html>";
    exit;
}

/**
 * Import initial schema and seed data when connecting to an empty MySQL database.
 */
function hotelms_bootstrap_schema_if_empty(mysqli $conn): void
{
    $check = @mysqli_query($conn, "SHOW TABLES LIKE 'user'");
    if ($check && mysqli_num_rows($check) > 0) {
        mysqli_free_result($check);
        return;
    }
    if ($check) {
        mysqli_free_result($check);
    }

    $sqlPath = __DIR__ . '/DATABASE FILE/hotelms.sql';
    if (!is_readable($sqlPath)) {
        return;
    }
    $sql = file_get_contents($sqlPath);
    if ($sql === false || trim($sql) === '') {
        return;
    }

    if (@mysqli_multi_query($conn, $sql)) {
        do {
            if ($res = mysqli_store_result($conn)) {
                mysqli_free_result($res);
            }
        } while (mysqli_more_results($conn) && mysqli_next_result($conn));
    }
}

$hotelmsConfig = hotelms_resolve_db_config();
$isVercelEnv = (hotelms_env(['VERCEL', 'VERCEL_ENV']) !== '');
$connection = null;
$hotelms_db_error = null;

if (!$hotelmsConfig['configured'] && $isVercelEnv) {
    $hotelms_db_error = 'No MySQL environment variables (DATABASE_URL or DB_HOST) are configured.';
    if (!defined('HOTELMS_ALLOW_UNCONFIGURED_DB')) {
        hotelms_render_db_setup_error($hotelms_db_error, true);
    }
} else {
    $mysqli = mysqli_init();
    mysqli_options($mysqli, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $flags = 0;
    if ($hotelmsConfig['ssl']) {
        if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
            mysqli_options($mysqli, MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
        }
        mysqli_ssl_set($mysqli, null, null, null, null, null);
        $flags = MYSQLI_CLIENT_SSL;
    }

    $connected = @mysqli_real_connect(
        $mysqli,
        $hotelmsConfig['host'],
        $hotelmsConfig['user'],
        $hotelmsConfig['pass'],
        $hotelmsConfig['name'],
        $hotelmsConfig['port'],
        null,
        $flags
    );

    if ($connected) {
        $connection = $mysqli;
        mysqli_set_charset($connection, 'utf8mb4');
        hotelms_bootstrap_schema_if_empty($connection);

        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_httponly', '1');
            ini_set('session.use_strict_mode', '1');
            if (PHP_VERSION_ID >= 70300) {
                ini_set('session.cookie_samesite', 'Lax');
            }
            $handler = new HotelMsDbSessionHandler($connection);
            session_set_save_handler($handler, true);
        }
    } else {
        $hotelms_db_error = mysqli_connect_error() ?: 'Unable to connect to MySQL.';
        if (!defined('HOTELMS_ALLOW_UNCONFIGURED_DB')) {
            hotelms_render_db_setup_error($hotelms_db_error, !$hotelmsConfig['configured']);
        }
    }
}
