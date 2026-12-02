<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$data = json_decode(file_get_contents('php://input'), true);
$convId = (int)($data['conversation_id'] ?? 0);

$stmt = $pdo->prepare("SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?");
$stmt->execute([$convId, $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$stmt = $pdo->prepare("INSERT INTO typing_status (conversation_id, user_id, updated_at) VALUES (?, ?, NOW())
    ON DUPLICATE KEY UPDATE updated_at = NOW()");
$stmt->execute([$convId, $me['id']]);

echo json_encode(['ok' => true]);
