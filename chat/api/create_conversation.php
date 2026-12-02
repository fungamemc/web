<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$data = json_decode(file_get_contents('php://input'), true);
$type = $data['type'] ?? '';

if ($type === 'direct') {
    $otherId = (int)($data['user_id'] ?? 0);
    if (!$otherId || $otherId === $me['id']) {
        http_response_code(400);
        echo json_encode(['error' => 'Usuario inválido']);
        exit;
    }
    // ¿Ya existe una conversación directa entre estos dos?
    $stmt = $pdo->prepare("SELECT c.id FROM conversations c
        INNER JOIN conversation_members m1 ON m1.conversation_id = c.id AND m1.user_id = ?
        INNER JOIN conversation_members m2 ON m2.conversation_id = c.id AND m2.user_id = ?
        WHERE c.type = 'direct' LIMIT 1");
    $stmt->execute([$me['id'], $otherId]);
    $existing = $stmt->fetch();
    if ($existing) {
        echo json_encode(['conversation_id' => $existing['id']]);
        exit;
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO conversations (type, created_by) VALUES ('direct', ?)");
    $stmt->execute([$me['id']]);
    $convId = $pdo->lastInsertId();
    $stmt = $pdo->prepare("INSERT INTO conversation_members (conversation_id, user_id) VALUES (?, ?), (?, ?)");
    $stmt->execute([$convId, $me['id'], $convId, $otherId]);
    $pdo->commit();

    echo json_encode(['conversation_id' => $convId]);

} elseif ($type === 'group') {
    $name = trim($data['name'] ?? '');
    $userIds = $data['user_ids'] ?? [];
    if ($name === '' || !is_array($userIds) || count($userIds) < 1) {
        http_response_code(400);
        echo json_encode(['error' => 'Faltan datos del grupo']);
        exit;
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO conversations (type, name, created_by) VALUES ('group', ?, ?)");
    $stmt->execute([$name, $me['id']]);
    $convId = $pdo->lastInsertId();

    $stmt = $pdo->prepare("INSERT INTO conversation_members (conversation_id, user_id) VALUES (?, ?)");
    $stmt->execute([$convId, $me['id']]);
    foreach ($userIds as $uid) {
        $uid = (int)$uid;
        if ($uid && $uid !== $me['id']) {
            $stmt->execute([$convId, $uid]);
        }
    }
    $pdo->commit();

    echo json_encode(['conversation_id' => $convId]);
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Tipo inválido']);
}
