<?php
/**
 * api/discord.php — Usuarios conectados en el Discord (público, solo lectura).
 *
 * Devuelve: {"ok":true,"online":123}   o   {"ok":false}
 *
 * Lo consulta el cartel «Únete al Discord» de la tienda. Se hace desde el servidor (y no desde el
 * navegador) porque la política de seguridad de la web (CSP, config/security.php) solo permite
 * conexiones a 'self'. Para no ralentizar nada:
 *   · El dato se guarda 5 minutos; dentro de ese tiempo no se consulta a Discord.
 *   · Si la consulta falla, se sirve el último dato bueno (hasta 1 hora) y se reintenta a los 2 min.
 *   · Tiempo límite de 2 s por consulta.
 *
 * El código de invitación se saca de TIENDA_DISCORD_URL (core/tienda_avisos.php).
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=300');
header('X-Robots-Tag: noindex');

require_once __DIR__ . '/../core/tienda_avisos.php';

const DISCORD_TTL       = 300;    // 5 min
const DISCORD_REINTENTO = 120;    // 2 min tras un fallo
const DISCORD_MAX_VIEJO = 3600;   // 1 h: pasado esto, un dato guardado ya no se enseña

$codigo = basename((string) parse_url(TIENDA_DISCORD_URL, PHP_URL_PATH));
if (!preg_match('/^[A-Za-z0-9-]{2,32}$/', $codigo)) {
    echo json_encode(['ok' => false]);
    exit;
}

$cache = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fgmc_discord_' . md5($codigo) . '.json';
$guardado = null;
if (is_file($cache)) {
    $d = json_decode((string) @file_get_contents($cache), true);
    if (is_array($d) && isset($d['online'], $d['actualizado'])) $guardado = $d;
}

$salida = function (?array $d): array {
    if ($d && (time() - (int) $d['actualizado']) < DISCORD_MAX_VIEJO) {
        return ['ok' => true, 'online' => (int) $d['online']];
    }
    return ['ok' => false];
};

// Dato vigente: respuesta inmediata
if ($guardado && time() < (int) ($guardado['proximo'] ?? 0)) {
    echo json_encode($salida($guardado));
    exit;
}

// Otra visita ya está actualizando: se sirve lo que haya
$lock = @fopen($cache . '.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
    echo json_encode($salida($guardado));
    exit;
}

$url  = 'https://discord.com/api/v10/invites/' . rawurlencode($codigo) . '?with_counts=true';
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
    if ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $json = false;
    curl_close($ch);
} else {
    $ctx  = stream_context_create(['http' => ['timeout' => 2, 'header' => "User-Agent: FunGameMC-web/1.0\r\n"]]);
    $json = @file_get_contents($url, false, $ctx);
}
$d = $json ? json_decode($json, true) : null;

if (is_array($d) && isset($d['approximate_presence_count'])) {
    $nuevo = [
        'online'      => max(0, (int) $d['approximate_presence_count']),
        'actualizado' => time(),
        'proximo'     => time() + DISCORD_TTL,
    ];
} else {
    error_log('[discord] No se pudo consultar la invitación ' . $codigo);
    $nuevo = $guardado ?: ['online' => 0, 'actualizado' => 0];
    $nuevo['proximo'] = time() + DISCORD_REINTENTO;
}
@file_put_contents($cache, json_encode($nuevo), LOCK_EX);
if ($lock) { flock($lock, LOCK_UN); fclose($lock); }

echo json_encode($salida($nuevo));
