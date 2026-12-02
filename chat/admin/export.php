<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
$pdo = get_db();

$convId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT type, name FROM conversations WHERE id = ?");
$stmt->execute([$convId]);
$conv = $stmt->fetch();
if (!$conv) {
    die('Conversación no encontrada.');
}

$stmt = $pdo->prepare("SELECT u.username, u.display_name FROM conversation_members cm INNER JOIN users u ON u.id = cm.user_id WHERE cm.conversation_id = ?");
$stmt->execute([$convId]);
$memberRows = $stmt->fetchAll();
$members = array_map(fn($r) => $r['display_name'] ?: $r['username'], $memberRows);

$stmt = $pdo->prepare("SELECT m.id, u.username, u.display_name, m.body, m.message_type, m.image_path, m.is_deleted, m.created_at FROM messages m
    INNER JOIN users u ON u.id = m.sender_id
    WHERE m.conversation_id = ? ORDER BY m.id ASC");
$stmt->execute([$convId]);
$messages = $stmt->fetchAll();

// Reacciones agrupadas por mensaje
$stmt = $pdo->prepare("SELECT mr.message_id, mr.emoji, u.username FROM message_reactions mr
    INNER JOIN messages m ON m.id = mr.message_id
    INNER JOIN users u ON u.id = mr.user_id
    WHERE m.conversation_id = ?");
$stmt->execute([$convId]);
$reactionsByMessage = [];
foreach ($stmt->fetchAll() as $r) {
    $reactionsByMessage[$r['message_id']][] = $r['emoji'] . '(' . $r['username'] . ')';
}

$title = $conv['type'] === 'group' ? $conv['name'] : implode(' & ', $members);

$lines = [];
$lines[] = '=== Conversación: ' . $title . ' ===';
$lines[] = 'Participantes: ' . implode(', ', $members);
$lines[] = 'Exportado: ' . date('Y-m-d H:i:s');
$lines[] = str_repeat('-', 50);
foreach ($messages as $m) {
    $sender = $m['display_name'] ?: $m['username'];
    if ($m['is_deleted']) {
        $bodyText = '[mensaje eliminado]';
    } elseif ($m['message_type'] === 'image') {
        $bodyText = '[imagen: ' . $m['image_path'] . ']';
    } else {
        $bodyText = $m['body'];
    }
    $line = '[' . $m['created_at'] . '] ' . $sender . ': ' . $bodyText;
    if (!$m['is_deleted'] && !empty($reactionsByMessage[$m['id']])) {
        $line .= '  [reacciones: ' . implode(', ', $reactionsByMessage[$m['id']]) . ']';
    }
    $lines[] = $line;
}
$content = implode("\n", $lines);

$filename = 'chat_' . $convId . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $title) . '.txt';

header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($content));
echo $content;
