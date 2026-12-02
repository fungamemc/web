<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$data = json_decode(file_get_contents('php://input'), true);
$convId = (int)($data['conversation_id'] ?? 0);
$body = trim($data['body'] ?? '');
$replyToId = !empty($data['reply_to_id']) ? (int)$data['reply_to_id'] : null;

if ($body === '' || mb_strlen($body) > 2000) {
    http_response_code(400);
    echo json_encode(['error' => 'Mensaje inválido']);
    exit;
}

$stmt = $pdo->prepare("SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?");
$stmt->execute([$convId, $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No perteneces a esta conversación']);
    exit;
}

// Si es un chat 1 a 1 y hay bloqueo en cualquier dirección, no se puede enviar
$stmt = $pdo->prepare("SELECT type FROM conversations WHERE id = ?");
$stmt->execute([$convId]);
$convType = $stmt->fetchColumn();
if ($convType === 'direct') {
    $stmt = $pdo->prepare("SELECT user_id FROM conversation_members WHERE conversation_id = ? AND user_id != ?");
    $stmt->execute([$convId, $me['id']]);
    $otherId = $stmt->fetchColumn();
    if ($otherId) {
        $bs = block_status($pdo, $me['id'], $otherId);
        if ($bs['i_blocked'] || $bs['blocked_by_other']) {
            http_response_code(403);
            echo json_encode(['error' => 'No puedes enviar mensajes a este usuario (bloqueo activo)']);
            exit;
        }
    }
}

// Si responde a un mensaje, comprobar que ese mensaje es de la misma conversación
if ($replyToId) {
    $stmt = $pdo->prepare("SELECT 1 FROM messages WHERE id = ? AND conversation_id = ?");
    $stmt->execute([$replyToId, $convId]);
    if (!$stmt->fetch()) $replyToId = null;
}

$stmt = $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, reply_to_id, body) VALUES (?, ?, ?, ?)");
$stmt->execute([$convId, $me['id'], $replyToId, $body]);

echo json_encode(['ok' => true, 'id' => $pdo->lastInsertId()]);
