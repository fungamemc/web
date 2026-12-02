<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$stmt = $pdo->prepare("SELECT avatar_photo FROM users WHERE id = ?");
$stmt->execute([$me['id']]);
$old = $stmt->fetchColumn();

$stmt = $pdo->prepare("UPDATE users SET avatar_photo = NULL WHERE id = ?");
$stmt->execute([$me['id']]);

if ($old && file_exists(__DIR__ . '/../' . $old)) {
    @unlink(__DIR__ . '/../' . $old);
}

echo json_encode(['ok' => true]);
