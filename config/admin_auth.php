<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$timeout = 1800; 

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout)) {
    session_unset();
    session_destroy();
    header("Location: /fungame/admin_login.php");
    exit;
}

$_SESSION['last_activity'] = time();

if (!isset($_SESSION['admin_auth']) || $_SESSION['admin_auth'] !== true) {
    header("Location: /fungame/admin_login.php");
    exit;
}
?>