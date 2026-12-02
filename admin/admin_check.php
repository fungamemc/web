<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin' || empty($_SESSION['admin_logged_in'])) {
    header("Location: /admin_login.php"); exit;
}

$stmt = $conn->prepare("SELECT current_session_id FROM users WHERE id = :id");
$stmt->execute(['id' => $_SESSION['user_id']]);
$user_db = $stmt->fetch();

if (!$user_db || $user_db['current_session_id'] !== session_id()) {
    session_destroy();
    header("Location: /admin_login.php"); exit;
}
