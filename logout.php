<?php
/**
 * Created by PhpStorm.
 * User: pcsaini
 * Date: 12-11-2017
 * Time: 03:07 PM
 */

include_once 'db.php';
require_once __DIR__ . '/auth_cookie.php';
session_start();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
hotelms_clear_auth_cookie();
session_destroy();
header('Location:login.php');
exit;