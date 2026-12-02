<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$allowedColors = ['#3ba7a0', '#d97757', '#6a5acd', '#c9506b', '#4a90d9', '#e0a83e', '#5cb85c', '#8e7cc3'];

$data = json_decode(file_get_contents('php://input'), true);
$displayName = trim($data['display_name'] ?? '');
$status = trim($data['status'] ?? '');
$avatarColor = $data['avatar_color'] ?? '#3ba7a0';

if (mb_strlen($displayName) > 50) {
    http_response_code(400);
    echo json_encode(['error' => 'El nombre es demasiado largo']);
    exit;
}
if (mb_strlen($status) > 140) {
    http_response_code(400);
    echo json_encode(['error' => 'El estado es demasiado largo']);
    exit;
}
if (!in_array($avatarColor, $allowedColors, true)) {
    $avatarColor = '#3ba7a0';
}

$stmt = $pdo->prepare("UPDATE users SET display_name = ?, status = ?, avatar_color = ? WHERE id = ?");
$stmt->execute([$displayName !== '' ? $displayName : null, $status !== '' ? $status : null, $avatarColor, $me['id']]);

echo json_encode(['ok' => true]);
