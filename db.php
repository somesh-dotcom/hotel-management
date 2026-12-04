<?php

if (defined('HOTELMS_DB_BOOTSTRAPPED')) {
    return;
}
define('HOTELMS_DB_BOOTSTRAPPED', true);

require_once __DIR__ . '/session_handler.php';
require_once __DIR__ . '/db_helpers.php';

$hotelmsConfig = hotelms_resolve_db_config();
$connection = null;
$hotelms_db_error = null;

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
    @mysqli_query($connection, "SET SESSION sql_mode = ''");
    hotelms_bootstrap_schema_if_empty($connection);
    hotelms_ensure_admin_user($connection);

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
