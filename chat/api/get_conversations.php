<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$sql = "SELECT c.id, c.type, c.name,
        (SELECT body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body,
        (SELECT message_type FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_type,
        (SELECT is_deleted FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_deleted,
        (SELECT created_at FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_at
        FROM conversations c
        INNER JOIN conversation_members cm ON cm.conversation_id = c.id
        WHERE cm.user_id = ?
        ORDER BY last_at DESC, c.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$me['id']]);
$conversations = $stmt->fetchAll();

foreach ($conversations as &$conv) {
    if ($conv['last_at'] === null) {
        $conv['preview'] = null;
    } elseif ($conv['last_deleted']) {
        $conv['preview'] = 'Mensaje eliminado';
    } elseif ($conv['last_type'] === 'image') {
        $conv['preview'] = '📷 Foto';
    } else {
        $conv['preview'] = $conv['last_body'];
    }
}
unset($conv);

foreach ($conversations as &$conv) {
    if ($conv['type'] === 'direct') {
        // el "nombre" del chat directo es el otro usuario
        $stmt2 = $pdo->prepare("SELECT u.id, u.username, u.display_name, u.avatar_color, u.avatar_photo, u.last_seen_at FROM conversation_members cm
            INNER JOIN users u ON u.id = cm.user_id
            WHERE cm.conversation_id = ? AND cm.user_id != ?");
        $stmt2->execute([$conv['id'], $me['id']]);
        $other = $stmt2->fetch();
        $conv['display_name'] = $other ? ($other['display_name'] ?: $other['username']) : 'Usuario eliminado';
        $conv['avatar_color'] = $other ? $other['avatar_color'] : '#54606d';
        $conv['avatar_photo'] = $other ? $other['avatar_photo'] : null;
        $conv['other_user_id'] = $other ? (int)$other['id'] : null;
        $presence = $other ? presence_text($other['last_seen_at']) : null;
        $conv['online'] = $presence ? $presence['online'] : false;
    } else {
        $conv['display_name'] = $conv['name'];
        $conv['avatar_color'] = '#6a5acd';
        $conv['avatar_photo'] = null;
        $conv['other_user_id'] = null;
        $conv['online'] = false;
    }
    $conv['initials'] = initials($conv['display_name']);
}

echo json_encode(['conversations' => $conversations]);
