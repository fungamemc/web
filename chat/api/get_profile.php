<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$stmt = $pdo->prepare("SELECT username, display_name, status, avatar_color, avatar_photo FROM users WHERE id = ?");
$stmt->execute([$me['id']]);
$user = $stmt->fetch();
$user['initials'] = initials($user['display_name'] ?: $user['username']);

echo json_encode(['profile' => $user]);
