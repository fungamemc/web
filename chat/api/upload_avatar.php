<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

if (empty($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibió ninguna imagen válida']);
    exit;
}

$file = $_FILES['photo'];
$allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$mime = mime_content_type($file['tmp_name']);

if (!isset($allowedTypes[$mime])) {
    http_response_code(400);
    echo json_encode(['error' => 'Formato no permitido (solo JPG, PNG, WEBP)']);
    exit;
}
if ($file['size'] > 3 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(['error' => 'La imagen pesa demasiado (máx. 3MB)']);
    exit;
}

$ext = $allowedTypes[$mime];
$filename = 'avatar_' . $me['id'] . '_' . time() . '.' . $ext;
$destDir = __DIR__ . '/../uploads/avatars/';
if (!is_dir($destDir)) mkdir($destDir, 0755, true);
$destPath = $destDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo guardar la imagen. Comprueba permisos de escritura en uploads/avatars/']);
    exit;
}

$relativePath = 'uploads/avatars/' . $filename;

// Borrar la foto anterior si existía, para no acumular archivos
$stmt = $pdo->prepare("SELECT avatar_photo FROM users WHERE id = ?");
$stmt->execute([$me['id']]);
$old = $stmt->fetchColumn();

$stmt = $pdo->prepare("UPDATE users SET avatar_photo = ? WHERE id = ?");
$stmt->execute([$relativePath, $me['id']]);

if ($old && file_exists(__DIR__ . '/../' . $old)) {
    @unlink(__DIR__ . '/../' . $old);
}

echo json_encode(['ok' => true, 'avatar_photo' => $relativePath]);
