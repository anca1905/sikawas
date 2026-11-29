<?php
// Set session lifetime to 1 year for persistent app login
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', 31536000); // 1 year
    ini_set('session.cookie_lifetime', 31536000); // 1 year
    session_set_cookie_params([
        'lifetime' => 31536000,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

define('ROOT_PATH', dirname(__DIR__) . '/');
define('BASE_URL', '/');

require_once ROOT_PATH . 'config/database.php';
require_once ROOT_PATH . 'config/functions.php';
