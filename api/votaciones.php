<?php
// api/votaciones.php — Endpoint JSON para canjear recompensas
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../libs/Rcon.php';

header('Content-Type: application/json; charset=utf-8');

function responder(array $data): void {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    responder(['ok' => false, 'error' => 'Debes iniciar sesión.']);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !is_array($input)) {
    responder(['ok' => false, 'error' => 'Petición inválida.']);
}

// Verificar CSRF
if (!isset($input['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $input['csrf_token'])) {
    responder(['ok' => false, 'error' => 'Token de seguridad inválido.']);
}

$action = $input['action'] ?? '';

if ($action === 'canjear') {
    $user_id       = (int)$_SESSION['user_id'];
    $recompensa_id = (int)($input['recompensa_id'] ?? 0);
    $nick          = trim($input['minecraft_nick'] ?? '');

    // Validar nick
    if (!$recompensa_id || !$nick || !preg_match('/^[a-zA-Z0-9_]{3,16}$/', $nick)) {
        responder(['ok' => false, 'error' => 'Datos inválidos. Comprueba tu nick.']);
    }

    try {
        $conn->beginTransaction();

        // Cargar recompensa
        $stmt = $conn->prepare("SELECT * FROM recompensas WHERE id = ? AND activa = 1 FOR UPDATE");
        $stmt->execute([$recompensa_id]);
        $recompensa = $stmt->fetch();

        if (!$recompensa) {
            $conn->rollBack();
            responder(['ok' => false, 'error' => 'Recompensa no encontrada o desactivada.']);
        }

        // Cargar puntos del usuario (con bloqueo)
        $stmt = $conn->prepare("SELECT puntos FROM user_puntos WHERE user_id = ? FOR UPDATE");
        $stmt->execute([$user_id]);
        $wallet = $stmt->fetch();
        $puntos_actuales = $wallet['puntos'] ?? 0;

        if ($puntos_actuales < $recompensa['coste_puntos']) {
            $conn->rollBack();
            responder(['ok' => false, 'error' => 'No tienes suficientes puntos.']);
        }

        // Descontar puntos
        $stmt = $conn->prepare("UPDATE user_puntos SET puntos = puntos - ?, puntos_gastados = puntos_gastados + ? WHERE user_id = ?");
        $stmt->execute([$recompensa['coste_puntos'], $recompensa['coste_puntos'], $user_id]);

        // Preparar comando RCON — reemplazar {nick}
        $comando = str_replace('{nick}', $nick, $recompensa['comando_rcon']);

        // Ejecutar RCON
        $rcon_ok       = false;
        $rcon_respuesta = '';

        try {
            $rcon_host = $_ENV['RCON_HOST'] ?? '127.0.0.1';
            $rcon_port = (int)($_ENV['RCON_PORT'] ?? 25575);
            $rcon_pass = $_ENV['RCON_PASSWORD'] ?? '';

            $rcon = new Rcon($rcon_host, $rcon_port, $rcon_pass, 5);
            $rcon_respuesta = $rcon->command($comando) ?? '';
            $rcon_ok = true;
        } catch (Exception $e) {
            $rcon_respuesta = 'RCON error: ' . $e->getMessage();
            error_log('[VOTACIONES CANJE] RCON falló: ' . $e->getMessage());
        }

        $estado = $rcon_ok ? 'entregado' : 'error';

        // Registrar canje
        $stmt = $conn->prepare("
            INSERT INTO recompensa_canjes (user_id, recompensa_id, minecraft_nick, puntos_gastados, estado, rcon_respuesta)
            VALUES (?,?,?,?,?,?)
        ");
        $stmt->execute([$user_id, $recompensa_id, $nick, $recompensa['coste_puntos'], $estado, $rcon_respuesta]);

        $conn->commit();

        // Puntos restantes
        $stmt = $conn->prepare("SELECT puntos FROM user_puntos WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $puntos_restantes = (int)($stmt->fetch()['puntos'] ?? 0);

        if ($rcon_ok) {
            responder([
                'ok'               => true,
                'mensaje'          => '¡Recompensa "' . $recompensa['nombre'] . '" entregada en el servidor!',
                'puntos_restantes' => $puntos_restantes
            ]);
        } else {
            responder([
                'ok'               => true,
                'mensaje'          => 'Canje registrado. Si no recibes la recompensa en 5 min contacta con soporte.',
                'puntos_restantes' => $puntos_restantes
            ]);
        }

    } catch (PDOException $e) {
        $conn->rollBack();
        error_log('[VOTACIONES CANJE] DB error: ' . $e->getMessage());
        responder(['ok' => false, 'error' => 'Error interno. Inténtalo de nuevo.']);
    }
}

responder(['ok' => false, 'error' => 'Acción desconocida.']);
