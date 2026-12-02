<?php
// api/sanciones.php
// Recibe sanciones de Minecraft (via AdvancedBan webhook plugin) y del bot de Discord
// Guarda en BD y notifica al bot de Discord si la sanción viene de Minecraft

header('Content-Type: application/json');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/env.php';

// Logger interno
function sanc_log(string $level, string $msg, array $ctx = []): void {
    $line = '[' . date('Y-m-d H:i:s') . '] [sanciones-api] [' . strtoupper($level) . '] ' . $msg;
    if ($ctx) $line .= ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE);
    error_log($line . PHP_EOL, 3, __DIR__ . '/../logs/php_errors.log');
}

$webhook_secret = $_ENV['WEBHOOK_SECRET'] ?? '';
if (!$webhook_secret) {
    sanc_log('error', 'WEBHOOK_SECRET no configurado en .env');
    http_response_code(500);
    echo json_encode(['error' => 'Server misconfiguration']);
    exit;
}
define('WEBHOOK_SECRET', $webhook_secret);

// Verificar secret SOLO por header HTTP (nunca por GET — quedaría en logs del servidor)
$auth = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '';
if ($auth !== WEBHOOK_SECRET) {
    sanc_log('warn', 'Intento con secret incorrecto', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '?', 'secret_recibido' => substr($auth, 0, 6) . '…']);
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);

if (!$body) {
    sanc_log('error', 'JSON inválido o cuerpo vacío', ['raw' => substr($raw ?? '', 0, 200)]);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

$origen   = in_array($body['origen'] ?? '', ['minecraft', 'discord']) ? $body['origen'] : 'minecraft';
$tipo     = $body['tipo']     ?? 'Warn';
$jugador  = trim($body['jugador'] ?? '');
$staff    = trim($body['staff']   ?? 'Desconocido');
$motivo   = trim($body['motivo']  ?? 'Sin motivo');
$duracion = trim($body['duracion'] ?? 'Permanente');
$servidor = trim($body['servidor'] ?? '');

// Normalizar tipo
$tipos_validos = ['Ban', 'TempBan', 'Mute', 'TempMute', 'Warn', 'Kick'];
if (!in_array($tipo, $tipos_validos)) {
    sanc_log('warn', 'Tipo inválido recibido, usando Warn', ['tipo_recibido' => $tipo]);
    $tipo = 'Warn';
}

if (!$jugador) {
    sanc_log('error', 'Campo jugador vacío', ['body' => $body]);
    http_response_code(400);
    echo json_encode(['error' => 'Jugador requerido']);
    exit;
}

// Guardar en BD
try {
    $activa = activa_inicial_para_tipo($tipo);
    $stmt = $conn->prepare("
        INSERT INTO sanciones (origen, tipo, jugador, staff, motivo, duracion, servidor, activa)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$origen, $tipo, $jugador, $staff, $motivo, $duracion, $servidor, $activa]);
    $sancion_id = $conn->lastInsertId();
    sanc_log('info', 'Sanción insertada correctamente', ['id' => $sancion_id, 'jugador' => $jugador, 'tipo' => $tipo, 'origen' => $origen]);
} catch (Exception $e) {
    sanc_log('error', 'Error al insertar sanción en BD', ['error' => $e->getMessage(), 'jugador' => $jugador]);
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
    exit;
}

// Si viene de Minecraft, notificar al bot de Discord
if ($origen === 'minecraft') {
    $bot_url    = $_ENV['BOT_WEBHOOK_URL'] ?? '';
    $bot_secret = $_ENV['BOT_WEBHOOK_SECRET'] ?? WEBHOOK_SECRET;

    if ($bot_url) {
        $payload = json_encode([
            'tipo'       => $tipo,
            'jugador'    => $jugador,
            'staff'      => $staff,
            'motivo'     => $motivo,
            'duracion'   => $duracion,
            'servidor'   => $servidor,
            'sancion_id' => $sancion_id,
        ]);

        $ch = curl_init($bot_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Webhook-Secret: ' . $bot_secret,
            ],
            CURLOPT_TIMEOUT => 5,
        ]);
        $bot_response = curl_exec($ch);
        $bot_error    = curl_error($ch);
        curl_close($ch);

        if ($bot_error) {
            sanc_log('warn', 'No se pudo notificar al bot de Discord', ['error' => $bot_error, 'url' => $bot_url]);
        } else {
            sanc_log('info', 'Bot de Discord notificado', ['response' => substr($bot_response, 0, 100)]);
        }
    } else {
        sanc_log('warn', 'BOT_WEBHOOK_URL no configurado, no se notificó a Discord');
    }
}

http_response_code(200);
echo json_encode(['success' => true, 'id' => $sancion_id]);