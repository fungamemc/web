<?php
/**
 * core/admin_log.php — Registro de acciones del panel de administración.
 *
 *   admin_log_post($conn, 'usuarios');   // al principio de cada página admin, tras el control de acceso
 *   admin_log_event($conn, 'login', ...) // eventos sueltos (inicio de sesión, intentos fallidos…)
 *
 * admin_log_post() apunta TODA petición POST de la página: qué acción, sobre qué registro, los
 * campos enviados (sin contraseñas ni tokens, recortados) y si terminó bien o con error.
 * Nunca rompe el panel: si la tabla no existe o falla el INSERT, solo se anota en el error_log.
 */
require_once __DIR__ . '/../config/security.php';

/** Crea la tabla si no existe (1 vez por petición). Hay también un .sql de respaldo. */
function admin_log_asegurar_tabla(PDO $conn): void {
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS `admin_logs` (
            `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id`    INT UNSIGNED NULL DEFAULT NULL,
            `username`   VARCHAR(60)  NULL DEFAULT NULL,
            `seccion`    VARCHAR(40)  NOT NULL,
            `accion`     VARCHAR(60)  NOT NULL,
            `objeto`     VARCHAR(60)  NULL DEFAULT NULL,
            `detalle`    TEXT NULL DEFAULT NULL,
            `resultado`  ENUM('ok','error') NOT NULL DEFAULT 'ok',
            `ip`         VARCHAR(45)  NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (`id`),
            INDEX `idx_fecha`   (`created_at`),
            INDEX `idx_usuario` (`user_id`),
            INDEX `idx_seccion` (`seccion`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('[admin_log] No se pudo crear la tabla: ' . $e->getMessage());
    }
}

/** Inserta una entrada. Devuelve false (sin lanzar nada) si falla. */
function admin_log_event(PDO $conn, string $seccion, string $accion, string $detalle = '',
                         ?string $objeto = null, string $resultado = 'ok',
                         ?int $user_id = null, ?string $username = null): bool {
    try {
        admin_log_asegurar_tabla($conn);
        $user_id  = $user_id  ?? (isset($_SESSION['user_id'])  ? (int)$_SESSION['user_id']  : null);
        $username = $username ?? ($_SESSION['username'] ?? null);
        $ip = function_exists('client_ip') ? client_ip() : ($_SERVER['REMOTE_ADDR'] ?? null);
        $conn->prepare("INSERT INTO admin_logs (user_id, username, seccion, accion, objeto, detalle, resultado, ip)
                        VALUES (?,?,?,?,?,?,?,?)")
             ->execute([
                 $user_id,
                 $username !== null ? mb_substr($username, 0, 60) : null,
                 mb_substr($seccion, 0, 40),
                 mb_substr($accion, 0, 60),
                 $objeto !== null ? mb_substr($objeto, 0, 60) : null,
                 $detalle !== '' ? mb_substr($detalle, 0, 2000) : null,
                 $resultado === 'error' ? 'error' : 'ok',
                 $ip,
             ]);
        return true;
    } catch (Throwable $e) {
        error_log('[admin_log] ' . $e->getMessage());
        return false;
    }
}

/** Resume un POST: acción, objeto afectado y campos (sin datos sensibles). */
function admin_log_resumir_post(string $seccion): array {
    $p = $_POST;

    // Acción: el nombre que use cada página
    $accion = '';
    foreach (['action', 'accion', 'act'] as $k) {
        if (!empty($p[$k]) && is_string($p[$k])) { $accion = $p[$k]; break; }
    }
    if ($accion === '') {
        if (isset($p['delete_id']))    $accion = 'eliminar';
        elseif (isset($p['crear']))    $accion = 'crear';
        elseif (isset($p['command']))  $accion = 'comando_rcon';
        elseif ($seccion === 'settings') $accion = 'guardar_ajustes';
        else                           $accion = 'enviar_formulario';
    }

    // Objeto afectado: el primer identificador que llegue
    $objeto = null;
    foreach (['user_id', 'delete_id', 'articulo_id', 'post_id', 'producto_id', 'compra_id', 'codigo_id', 'votacion_id', 'miembro_id', 'id'] as $k) {
        if (isset($p[$k]) && $p[$k] !== '' && is_scalar($p[$k])) { $objeto = $k . '=' . $p[$k]; break; }
    }

    // Detalle
    if ($seccion === 'settings') {
        // Los ajustes pueden contener claves: se anotan SOLO los nombres de lo enviado
        $claves = array_diff(array_keys($p), ['csrf_token']);
        $detalle = 'Ajustes enviados: ' . implode(', ', $claves);
    } elseif ($seccion === 'console') {
        $cmd = trim((string)($p['command'] ?? ''));
        // Si el comando pudiera llevar contraseñas, solo se guarda la primera palabra
        if (preg_match('/pass|authme|register|login|2fa/i', $cmd)) {
            $detalle = explode(' ', $cmd)[0] . ' [argumentos ocultos]';
        } else {
            $detalle = $cmd;
        }
    } else {
        $partes = [];
        foreach ($p as $k => $v) {
            if (in_array($k, ['action', 'accion', 'act', 'csrf_token'], true)) continue;
            if (preg_match('/pass|csrf|token|secret|clave/i', (string)$k)) continue;
            if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
            $v = preg_replace('/\s+/', ' ', trim((string)$v));
            if ($v === '') continue;
            $partes[] = $k . '=' . (mb_strlen($v) > 80 ? mb_substr($v, 0, 80) . '…' : $v);
            if (count($partes) >= 15) { $partes[] = '…'; break; }
        }
        $detalle = implode(' | ', $partes);
    }

    return [$accion, $objeto, $detalle];
}

/**
 * Llamar al principio de una página admin (después del control de acceso).
 * Si la petición es un POST, deja programado el registro para cuando termine la página,
 * de modo que se sepa si acabó bien o con error ($error vacío o no).
 */
function admin_log_post(PDO $conn, string $seccion): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
    if (empty($_SESSION['admin_logged_in'])) return;

    // Se captura ahora (la sesión puede destruirse antes de acabar la página)
    $user_id  = (int)($_SESSION['user_id'] ?? 0) ?: null;
    $username = $_SESSION['username'] ?? null;
    [$accion, $objeto, $detalle] = admin_log_resumir_post($seccion);

    register_shutdown_function(function () use ($conn, $seccion, $accion, $objeto, $detalle, $user_id, $username) {
        $fallo = !empty($GLOBALS['error']);     // las páginas admin usan $error para avisar de fallos
        $err   = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) $fallo = true;
        admin_log_event($conn, $seccion, $accion, $detalle, $objeto, $fallo ? 'error' : 'ok', $user_id, $username);
    });
}
