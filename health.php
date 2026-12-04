<?php

define('HOTELMS_ALLOW_UNCONFIGURED_DB', true);
include_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

$connected = ($connection instanceof mysqli);
echo json_encode([
    'status' => 'ok',
    'php' => PHP_VERSION,
    'db' => $connected ? 'connected' : 'not_configured',
    'error' => $connected ? null : $hotelms_db_error,
]);
