<?php
// api/sanciones_update.php
// Actualiza el discord_msg_id de una sanción ya registrada

header('Content-Type: application/json');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/env.php';

$webhook_secret = $_ENV['WEBHOOK_SECRET'] ?? '';
if (!$webhook_secret) {
    http_response_code(500);
    echo json_encode(['error' => 'Server misconfiguration']);
    exit;
}

$auth = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '';
if ($auth !== $webhook_secret) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true);
$id   = (int)($body['id'] ?? 0);
$mid  = trim($body['discord_msg_id'] ?? '');

if (!$id || !$mid) {
    http_response_code(400);
    echo json_encode(['error' => 'id y discord_msg_id requeridos']);
    exit;
}

try {
    $conn->prepare("UPDATE sanciones SET discord_msg_id = ? WHERE id = ?")
         ->execute([$mid, $id]);
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
