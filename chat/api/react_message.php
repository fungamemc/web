<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$allowedEmojis = ['👍', '❤️', '😂', '😮', '😢', '🙏'];

$data = json_decode(file_get_contents('php://input'), true);
$messageId = (int)($data['message_id'] ?? 0);
$emoji = $data['emoji'] ?? '';

if (!in_array($emoji, $allowedEmojis, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Emoji no permitido']);
    exit;
}

// Verificar que el mensaje pertenece a una conversación del usuario
$stmt = $pdo->prepare("SELECT m.conversation_id FROM messages m
    INNER JOIN conversation_members cm ON cm.conversation_id = m.conversation_id
    WHERE m.id = ? AND cm.user_id = ?");
$stmt->execute([$messageId, $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

// ¿Ya reaccionó este usuario a este mensaje?
$stmt = $pdo->prepare("SELECT id, emoji FROM message_reactions WHERE message_id = ? AND user_id = ?");
$stmt->execute([$messageId, $me['id']]);
$existing = $stmt->fetch();

if ($existing && $existing['emoji'] === $emoji) {
    // Tocar la misma reacción de nuevo = quitarla
    $stmt = $pdo->prepare("DELETE FROM message_reactions WHERE id = ?");
    $stmt->execute([$existing['id']]);
    echo json_encode(['ok' => true, 'action' => 'removed']);
} elseif ($existing) {
    // Cambiar de emoji
    $stmt = $pdo->prepare("UPDATE message_reactions SET emoji = ?, created_at = NOW() WHERE id = ?");
    $stmt->execute([$emoji, $existing['id']]);
    echo json_encode(['ok' => true, 'action' => 'updated']);
} else {
    $stmt = $pdo->prepare("INSERT INTO message_reactions (message_id, user_id, emoji) VALUES (?, ?, ?)");
    $stmt->execute([$messageId, $me['id'], $emoji]);
    echo json_encode(['ok' => true, 'action' => 'added']);
}
