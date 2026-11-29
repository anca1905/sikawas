<?php
require_once 'config/init.php';
clearRememberMe();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_unset();
    session_destroy();
}
redirect(BASE_URL . 'login.php');
