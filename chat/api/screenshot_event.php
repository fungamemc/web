<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$data = json_decode(file_get_contents('php://input'), true);
$convId = (int)($data['conversation_id'] ?? 0);
$confidence = ($data['confidence'] ?? 'low') === 'high' ? 'high' : 'low';

$stmt = $pdo->prepare("SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?");
$stmt->execute([$convId, $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No perteneces a esta conversación']);
    exit;
}

$stmt = $pdo->prepare("INSERT INTO screenshot_events (conversation_id, user_id, confidence) VALUES (?, ?, ?)");
$stmt->execute([$convId, $me['id'], $confidence]);

echo json_encode(['ok' => true]);
