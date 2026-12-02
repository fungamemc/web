<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$convId = (int)($_GET['conversation_id'] ?? 0);
$sinceId = (int)($_GET['since_id'] ?? 0);

// Verificar que el usuario pertenece a la conversación
$stmt = $pdo->prepare("SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?");
$stmt->execute([$convId, $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No perteneces a esta conversación']);
    exit;
}

// Info del chat (para el título y mini perfil)
$stmt = $pdo->prepare("SELECT type, name FROM conversations WHERE id = ?");
$stmt->execute([$convId]);
$conv = $stmt->fetch();
$displayName = $conv['name'];
$otherProfile = null;
$headerSubtitle = null;
$blockStatus = ['i_blocked' => false, 'blocked_by_other' => false];
$otherMemberIds = [];

if ($conv['type'] === 'direct') {
    $stmt = $pdo->prepare("SELECT u.id, u.username, u.display_name, u.status, u.avatar_color, u.avatar_photo, u.last_seen_at
        FROM conversation_members cm INNER JOIN users u ON u.id = cm.user_id
        WHERE cm.conversation_id = ? AND cm.user_id != ?");
    $stmt->execute([$convId, $me['id']]);
    $other = $stmt->fetch();
    if ($other) {
        $displayName = $other['display_name'] ?: $other['username'];
        $presence = presence_text($other['last_seen_at']);
        $otherProfile = [
            'id' => (int)$other['id'],
            'username' => $other['username'],
            'display_name' => $displayName,
            'status' => $other['status'],
            'avatar_color' => $other['avatar_color'],
            'avatar_photo' => $other['avatar_photo'],
            'initials' => initials($displayName),
            'presence' => $presence,
        ];
        $otherMemberIds = [(int)$other['id']];
        $blockStatus = block_status($pdo, $me['id'], $other['id']);
        $headerSubtitle = $presence ? $presence['text'] : ($other['status'] ?: null);
    } else {
        $displayName = 'Usuario eliminado';
    }
} else {
    // Grupo: mostramos el número de participantes y sus nombres como subtítulo
    $stmt = $pdo->prepare("SELECT u.id, COALESCE(u.display_name, u.username) AS name FROM conversation_members cm
        INNER JOIN users u ON u.id = cm.user_id WHERE cm.conversation_id = ?");
    $stmt->execute([$convId]);
    $memberRows = $stmt->fetchAll();
    $memberNames = array_column($memberRows, 'name');
    $otherMemberIds = array_values(array_filter(array_map('intval', array_column($memberRows, 'id')), fn($id) => $id !== $me['id']));
    $headerSubtitle = count($memberNames) . ' participantes: ' . implode(', ', $memberNames);
}

$stmt = $pdo->prepare("SELECT m.id, m.sender_id, m.reply_to_id, u.username AS sender_username, u.display_name AS sender_display_name,
    u.avatar_color AS sender_avatar_color, u.avatar_photo AS sender_avatar_photo,
    m.body, m.message_type, m.image_path, m.is_deleted, m.created_at
    FROM messages m INNER JOIN users u ON u.id = m.sender_id
    LEFT JOIN message_deletions md ON md.message_id = m.id AND md.user_id = ?
    WHERE m.conversation_id = ? AND m.id > ? AND md.message_id IS NULL
    ORDER BY m.id ASC LIMIT 200");
$stmt->execute([$me['id'], $convId, $sinceId]);
$messages = $stmt->fetchAll();

$messageIds = array_column($messages, 'id');

// Marcar como leídos (por mí) todos los mensajes de otros que aún no tenía marcados
$unreadMineToMark = array_column(array_filter($messages, fn($m) => (int)$m['sender_id'] !== $me['id']), 'id');
if ($unreadMineToMark) {
    $stmt = $pdo->prepare("INSERT IGNORE INTO message_reads (message_id, user_id) VALUES (?, ?)");
    foreach ($unreadMineToMark as $mid) {
        $stmt->execute([$mid, $me['id']]);
    }
}

// Datos de los mensajes citados (reply)
$replyIds = array_filter(array_column($messages, 'reply_to_id'));
$replyMap = [];
if ($replyIds) {
    $placeholders = implode(',', array_fill(0, count($replyIds), '?'));
    $stmt = $pdo->prepare("SELECT m.id, m.body, m.is_deleted, m.message_type, u.username, u.display_name
        FROM messages m INNER JOIN users u ON u.id = m.sender_id
        WHERE m.id IN ($placeholders)");
    $stmt->execute(array_values($replyIds));
    foreach ($stmt->fetchAll() as $r) {
        $replyMap[$r['id']] = [
            'sender_name' => $r['display_name'] ?: $r['username'],
            'body' => $r['is_deleted'] ? null : ($r['message_type'] === 'image' ? '📷 Foto' : mb_substr($r['body'], 0, 80)),
            'is_deleted' => (bool)$r['is_deleted'],
        ];
    }
}

// Reacciones de TODOS los mensajes de esta conversación (agrupadas)
$stmt = $pdo->prepare("SELECT mr.message_id, mr.emoji, mr.user_id, u.username
    FROM message_reactions mr
    INNER JOIN messages m ON m.id = mr.message_id
    INNER JOIN users u ON u.id = mr.user_id
    WHERE m.conversation_id = ?");
$stmt->execute([$convId]);
$reactionRows = $stmt->fetchAll();

$reactionsByMessage = [];
foreach ($reactionRows as $r) {
    $mid = $r['message_id'];
    if (!isset($reactionsByMessage[$mid])) $reactionsByMessage[$mid] = [];
    if (!isset($reactionsByMessage[$mid][$r['emoji']])) {
        $reactionsByMessage[$mid][$r['emoji']] = ['emoji' => $r['emoji'], 'count' => 0, 'me' => false, 'users' => []];
    }
    $reactionsByMessage[$mid][$r['emoji']]['count']++;
    $reactionsByMessage[$mid][$r['emoji']]['users'][] = $r['username'];
    if ((int)$r['user_id'] === $me['id']) $reactionsByMessage[$mid][$r['emoji']]['me'] = true;
}

// Estado de lectura: para mensajes MÍOS, ¿los han leído todos los demás miembros?
$readByMessage = [];
if ($messageIds && $otherMemberIds) {
    $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
    $stmt = $pdo->prepare("SELECT message_id, user_id FROM message_reads WHERE message_id IN ($placeholders)");
    $stmt->execute($messageIds);
    foreach ($stmt->fetchAll() as $r) {
        $readByMessage[$r['message_id']][] = (int)$r['user_id'];
    }
}

foreach ($messages as &$m) {
    $m['sender_name'] = $m['sender_display_name'] ?: $m['sender_username'];
    $m['sender_initials'] = initials($m['sender_name']);
    $m['sender_avatar_photo'] = $m['sender_avatar_photo'];
    $m['reactions'] = isset($reactionsByMessage[$m['id']]) ? array_values($reactionsByMessage[$m['id']]) : [];
    $m['reply_to'] = $m['reply_to_id'] && isset($replyMap[$m['reply_to_id']]) ? $replyMap[$m['reply_to_id']] : null;
    $m['is_deleted'] = (bool)$m['is_deleted'];
    if ((int)$m['sender_id'] === $me['id'] && $otherMemberIds) {
        $readers = $readByMessage[$m['id']] ?? [];
        $missing = array_diff($otherMemberIds, $readers);
        $m['read_status'] = empty($missing) ? 'read' : 'sent';
    } else {
        $m['read_status'] = null; // no aplica a mensajes que no son míos
    }
}
unset($m);

// Eventos de captura recientes (últimos 15s) de otros usuarios en esta conversación
$stmt = $pdo->prepare("SELECT se.id, se.confidence, u.username FROM screenshot_events se
    INNER JOIN users u ON u.id = se.user_id
    WHERE se.conversation_id = ? AND se.user_id != ? AND se.created_at >= (NOW() - INTERVAL 15 SECOND)
    ORDER BY se.id DESC LIMIT 5");
$stmt->execute([$convId, $me['id']]);
$screenshotEvents = $stmt->fetchAll();

// ¿Alguien más está escribiendo ahora mismo? (últimos 5s)
$stmt = $pdo->prepare("SELECT u.username, COALESCE(u.display_name, u.username) AS name FROM typing_status ts
    INNER JOIN users u ON u.id = ts.user_id
    WHERE ts.conversation_id = ? AND ts.user_id != ? AND ts.updated_at >= (NOW() - INTERVAL 5 SECOND)");
$stmt->execute([$convId, $me['id']]);
$typingUsers = array_column($stmt->fetchAll(), 'name');

echo json_encode([
    'display_name' => $displayName,
    'header_subtitle' => $headerSubtitle,
    'other_profile' => $otherProfile,
    'conversation_type' => $conv['type'],
    'block_status' => $blockStatus,
    'typing_users' => $typingUsers,
    'messages' => $messages,
    'screenshot_events' => $screenshotEvents,
]);
