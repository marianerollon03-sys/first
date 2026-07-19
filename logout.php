<?php
// logout.php — place in ROOT directory (same level as login.php)
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$was_admin = isset($_SESSION['admin_id']);

// Destroy session data
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}
session_destroy();

// Redirect to login with correct mode
header($was_admin
    ? 'Location: login.php?logged_out=1&mode=admin'
    : 'Location: login.php?logged_out=1'
);
exit();