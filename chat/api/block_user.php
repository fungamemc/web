<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$data = json_decode(file_get_contents('php://input'), true);
$targetId = (int)($data['user_id'] ?? 0);
$action = ($data['action'] ?? '') === 'unblock' ? 'unblock' : 'block';

if (!$targetId || $targetId === $me['id']) {
    http_response_code(400);
    echo json_encode(['error' => 'Usuario inválido']);
    exit;
}

if ($action === 'block') {
    $stmt = $pdo->prepare("INSERT IGNORE INTO user_blocks (blocker_id, blocked_id) VALUES (?, ?)");
    $stmt->execute([$me['id'], $targetId]);
} else {
    $stmt = $pdo->prepare("DELETE FROM user_blocks WHERE blocker_id = ? AND blocked_id = ?");
    $stmt->execute([$me['id'], $targetId]);
}

echo json_encode(['ok' => true, 'action' => $action]);
