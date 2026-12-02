<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$convId = (int)($_POST['conversation_id'] ?? 0);
$replyToId = !empty($_POST['reply_to_id']) ? (int)$_POST['reply_to_id'] : null;

$stmt = $pdo->prepare("SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?");
$stmt->execute([$convId, $me['id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'No perteneces a esta conversación']);
    exit;
}

$stmt = $pdo->prepare("SELECT type FROM conversations WHERE id = ?");
$stmt->execute([$convId]);
if ($stmt->fetchColumn() === 'direct') {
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

if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibió ninguna imagen válida']);
    exit;
}

$file = $_FILES['image'];
$allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
$mime = mime_content_type($file['tmp_name']);

if (!isset($allowedTypes[$mime])) {
    http_response_code(400);
    echo json_encode(['error' => 'Formato de imagen no permitido (solo JPG, PNG, WEBP, GIF)']);
    exit;
}
if ($file['size'] > 5 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(['error' => 'La imagen pesa demasiado (máx. 5MB)']);
    exit;
}

$ext = $allowedTypes[$mime];
$filename = 'img_' . $convId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$destDir = __DIR__ . '/../uploads/images/';
if (!is_dir($destDir)) mkdir($destDir, 0755, true);
$destPath = $destDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo guardar la imagen. Comprueba permisos de escritura en uploads/images/']);
    exit;
}

$relativePath = 'uploads/images/' . $filename;

if ($replyToId) {
    $stmt = $pdo->prepare("SELECT 1 FROM messages WHERE id = ? AND conversation_id = ?");
    $stmt->execute([$replyToId, $convId]);
    if (!$stmt->fetch()) $replyToId = null;
}

$stmt = $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, reply_to_id, body, message_type, image_path) VALUES (?, ?, ?, '', 'image', ?)");
$stmt->execute([$convId, $me['id'], $replyToId, $relativePath]);

echo json_encode(['ok' => true, 'id' => $pdo->lastInsertId(), 'image_path' => $relativePath]);
