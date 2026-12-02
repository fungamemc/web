<?php
/**
 * core/analitica.php — Analítica propia, sencilla y respetuosa con la privacidad.
 *
 *   · Sin cookies y sin guardar IPs ni user-agents: cada visitante del día es un hash con sal
 *     que cambia cada día (no se puede deshacer ni seguir de un día a otro).
 *   · Solo cuenta páginas públicas que responden 200 por GET. No cuenta admins, bots,
 *     /admin, /api ni peticiones de precarga.
 *   · Guarda contadores agregados: por día, por página y por origen (solo el dominio).
 *
 * Se llama desde includes/header.php. Si algo falla, la web sigue como si nada.
 */

function analitica_crear_tablas(PDO $conn): void {
    $conn->exec("CREATE TABLE IF NOT EXISTS `analytics_resumen` (
        `fecha`  DATE NOT NULL,
        `unicos` INT UNSIGNED NOT NULL DEFAULT 0,
        `vistas` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`fecha`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->exec("CREATE TABLE IF NOT EXISTS `analytics_dia` (
        `fecha`  DATE NOT NULL,
        `ruta`   VARCHAR(120) NOT NULL,
        `vistas` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`fecha`, `ruta`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->exec("CREATE TABLE IF NOT EXISTS `analytics_origen` (
        `fecha`  DATE NOT NULL,
        `origen` VARCHAR(80) NOT NULL,
        `visitas` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`fecha`, `origen`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->exec("CREATE TABLE IF NOT EXISTS `analytics_visitantes` (
        `fecha` DATE NOT NULL,
        `hash`  CHAR(16) NOT NULL,
        PRIMARY KEY (`fecha`, `hash`)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_general_ci");
}

/** Dominio de origen normalizado ("directo" si no hay o es la propia web). */
function analitica_origen(): string {
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref === '') return 'directo';
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host);
    if ($host === '') return 'directo';
    $propio = preg_replace('/^www\./', '', strtolower(parse_url($_ENV['APP_URL'] ?? '', PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === $propio || substr($host, -strlen($propio) - 1) === '.' . $propio) return 'directo';
    foreach (['google', 'bing', 'duckduckgo', 'yahoo', 'youtube', 'discord', 'facebook', 'instagram', 'reddit', 'tiktok', 'twitter', 'minecraft'] as $n) {
        if (preg_match('/(^|\.)' . $n . '\.[a-z.]+$/', $host)) return $n;
    }
    if ($host === 't.co' || $host === 'x.com') return 'twitter';
    return mb_substr($host, 0, 80);
}

function analitica_registrar(?PDO $conn): void {
    static $hecho = false;
    if ($hecho || !$conn) return;
    $hecho = true;

    if (PHP_SAPI === 'cli') return;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return;
    if (http_response_code() !== 200) return;                       // 404, 500, redirecciones…
    if (!empty($_SESSION['admin_logged_in'])) return;               // el equipo no cuenta
    $purpose = strtolower(($_SERVER['HTTP_PURPOSE'] ?? '') . ($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_X_MOZ'] ?? ''));
    if ($purpose !== '') return;                                    // precarga del navegador

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|headless|curl|wget|python|monitor|uptime|lighthouse|pingdom|gtmetrix|scan/i', $ua)) return;

    $ruta = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $ruta = strtolower($ruta === '' ? '/' : $ruta);
    if (strlen($ruta) > 1) $ruta = rtrim($ruta, '/');
    if (preg_match('#^/(admin|api|tienda/api|chat|logs|public|logout)(/|\.|$)#', $ruta)) return;
    $ruta = mb_substr($ruta, 0, 120);

    $hoy  = date('Y-m-d');
    $ip   = function_exists('client_ip') ? client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');
    $hash = substr(hash('sha256', $ip . '|' . $ua . '|' . $hoy . '|' . ($_ENV['DB_PASSWORD'] ?? 'fgmc')), 0, 16);

    for ($intento = 0; $intento < 2; $intento++) {
        try {
            $st = $conn->prepare("INSERT IGNORE INTO analytics_visitantes (fecha, hash) VALUES (?, ?)");
            $st->execute([$hoy, $hash]);
            $nuevo = $st->rowCount() === 1;

            $conn->prepare("INSERT INTO analytics_resumen (fecha, unicos, vistas) VALUES (?, ?, 1)
                            ON DUPLICATE KEY UPDATE vistas = vistas + 1, unicos = unicos + VALUES(unicos)")
                 ->execute([$hoy, $nuevo ? 1 : 0]);
            $conn->prepare("INSERT INTO analytics_dia (fecha, ruta, vistas) VALUES (?, ?, 1)
                            ON DUPLICATE KEY UPDATE vistas = vistas + 1")
                 ->execute([$hoy, $ruta]);
            if ($nuevo) {
                $conn->prepare("INSERT INTO analytics_origen (fecha, origen, visitas) VALUES (?, ?, 1)
                                ON DUPLICATE KEY UPDATE visitas = visitas + 1")
                     ->execute([$hoy, analitica_origen()]);
            }
            // Limpieza ocasional: los hashes solo hacen falta hoy; los contadores se guardan 2 años
            if (mt_rand(1, 300) === 1) {
                $conn->exec("DELETE FROM analytics_visitantes WHERE fecha < DATE_SUB(CURDATE(), INTERVAL 3 DAY)");
                $conn->exec("DELETE FROM analytics_dia    WHERE fecha < DATE_SUB(CURDATE(), INTERVAL 730 DAY)");
                $conn->exec("DELETE FROM analytics_origen WHERE fecha < DATE_SUB(CURDATE(), INTERVAL 730 DAY)");
            }
            return;
        } catch (Throwable $e) {
            // Tabla inexistente la primera vez: se crean y se reintenta una vez
            if ($intento === 0 && ($e->getCode() === '42S02' || stripos($e->getMessage(), "doesn't exist") !== false)) {
                try { analitica_crear_tablas($conn); } catch (Throwable $e2) { error_log('[analitica] ' . $e2->getMessage()); return; }
                continue;
            }
            error_log('[analitica] ' . $e->getMessage());
            return;
        }
    }
}
