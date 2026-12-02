<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$data = json_decode(file_get_contents('php://input'), true);
$messageId = (int)($data['message_id'] ?? 0);
$scope = ($data['scope'] ?? 'me') === 'everyone' ? 'everyone' : 'me';

$stmt = $pdo->prepare("SELECT sender_id, conversation_id FROM messages WHERE id = ?");
$stmt->execute([$messageId]);
$msg = $stmt->fetch();

if (!$msg) {
    http_response_code(404);
    echo json_encode(['error' => 'Mensaje no encontrado']);
    exit;
}

// Comprobar que el usuario pertenece a la conversación del mensaje
$stmt = $pdo->prepare("SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?");
$stmt->execute([$msg['conversation_id'], $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

if ($scope === 'everyone') {
    if ((int)$msg['sender_id'] !== $me['id']) {
        http_response_code(403);
        echo json_encode(['error' => 'Solo puedes borrar tus propios mensajes para todos']);
        exit;
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("UPDATE messages SET is_deleted = 1, body = '', image_path = NULL WHERE id = ?");
    $stmt->execute([$messageId]);
    $stmt = $pdo->prepare("DELETE FROM message_reactions WHERE message_id = ?");
    $stmt->execute([$messageId]);
    $pdo->commit();
} else {
    // Borrar solo para mí: se guarda una marca, el mensaje sigue existiendo para los demás
    $stmt = $pdo->prepare("INSERT IGNORE INTO message_deletions (message_id, user_id) VALUES (?, ?)");
    $stmt->execute([$messageId, $me['id']]);
}

echo json_encode(['ok' => true, 'scope' => $scope]);
