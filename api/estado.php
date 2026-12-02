<?php
/**
 * api/estado.php — Estado del servidor de Minecraft (público, solo lectura).
 *
 * Devuelve: {"estado":"online|offline|desconocido","jugadores":12,"max":100,"actualizado":1700000000}
 *
 * Cómo evita ralentizar la web:
 *   · El resultado se guarda 5 minutos. Dentro de ese tiempo NO se consulta nada fuera.
 *   · Si la consulta falla, también se apunta el fallo y no se reintenta hasta 2 minutos después.
 *   · Cuando el dato caduca, el visitante recibe AL MOMENTO el último dato guardado y la
 *     actualización se hace después, con la conexión ya cerrada. Solo la primerísima vez
 *     (sin nada guardado) se espera a la consulta, con un máximo de 2 s.
 *   · Un bloqueo evita que varias visitas consulten a la vez.
 *   · "offline" = la API contestó y el servidor está apagado. "desconocido" = no se pudo
 *     comprobar (no se afirma que esté caído).
 *
 * Opcional en el .env:  MC_SERVER_HOST=play.fungamemc.net
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=300');
header('X-Robots-Tag: noindex');

if (!array_key_exists('APP_URL', $_ENV)) {
    require_once __DIR__ . '/../config/env.php';
}

const ESTADO_TTL        = 300;  // 5 min: cada cuánto se refresca el dato
const ESTADO_REINTENTO  = 120;  // 2 min: espera tras una consulta fallida
const ESTADO_MAX_VIEJO  = 900;  // 15 min: pasado esto, un dato guardado ya no se enseña

$host  = $_ENV['MC_SERVER_HOST'] ?? 'play.fungamemc.net';
$cache = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fgmc_estado_' . md5($host) . '.json';

$guardado = null;
if (is_file($cache)) {
    $d = json_decode((string)@file_get_contents($cache), true);
    if (is_array($d) && isset($d['estado'], $d['actualizado'])) $guardado = $d;
}

$desconocido = ['estado' => 'desconocido', 'jugadores' => 0, 'max' => 0, 'actualizado' => time()];
$salida = function (?array $d) use ($desconocido): array {
    if ($d && (time() - $d['actualizado']) < ESTADO_MAX_VIEJO) {
        return ['estado' => $d['estado'], 'jugadores' => (int)$d['jugadores'], 'max' => (int)$d['max'], 'actualizado' => (int)$d['actualizado']];
    }
    return $desconocido;
};

// 1) Dato vigente: respuesta inmediata, sin consultar nada
if ($guardado && time() < (int)($guardado['proximo'] ?? 0)) {
    echo json_encode($salida($guardado));
    exit;
}

// 2) Otra visita ya está actualizando: se sirve lo que haya
$lock = @fopen($cache . '.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
    echo json_encode($salida($guardado));
    exit;
}

// 3) Hay dato antiguo: se responde YA y se actualiza con la conexión cerrada
if ($guardado) {
    ignore_user_abort(true);
    $cuerpo = json_encode($salida($guardado));
    header('Content-Length: ' . strlen($cuerpo));
    header('Connection: close');
    echo $cuerpo;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }
    $ya_respondido = true;
} else {
    $ya_respondido = false;
}

// ── Consulta a la API externa (tiempo límite corto) ──────────────────────────
$url  = 'https://api.mcsrvstat.us/3/' . rawurlencode($host);
$json = false;
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 2,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_USERAGENT      => 'FunGameMC-web/1.0 (+https://fungamemc.net)',
    ]);
    $json = curl_exec($ch);
    if ((int)curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $json = false;
    curl_close($ch);
} else {
    $ctx  = stream_context_create(['http' => ['timeout' => 2, 'header' => "User-Agent: FunGameMC-web/1.0\r\n"]]);
    $json = @file_get_contents($url, false, $ctx);
}
$d = $json ? json_decode($json, true) : null;

if (is_array($d) && array_key_exists('online', $d)) {
    $nuevo = [
        'estado'      => $d['online'] ? 'online' : 'offline',
        'jugadores'   => $d['online'] ? (int)($d['players']['online'] ?? 0) : 0,
        'max'         => $d['online'] ? (int)($d['players']['max'] ?? 0)    : 0,
        'actualizado' => time(),
        'proximo'     => time() + ESTADO_TTL,
    ];
} else {
    // Fallo: se conserva el último dato bueno y se apunta cuándo reintentar
    error_log('[estado] No se pudo consultar ' . $url);
    $nuevo = $guardado ?: $desconocido;
    $nuevo['proximo'] = time() + ESTADO_REINTENTO;
}
@file_put_contents($cache, json_encode($nuevo), LOCK_EX);

if ($lock) { flock($lock, LOCK_UN); fclose($lock); }

if (!$ya_respondido) {
    echo json_encode($salida($nuevo));
}
