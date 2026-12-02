<?php
$isLocal = ($_SERVER['HTTP_HOST'] === 'localhost' || $_SERVER['HTTP_HOST'] === '127.0.0.1');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', 1);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => $isLocal ? '' : '.fungamemc.net',
        'secure'   => !$isLocal,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// ── Cabeceras de seguridad (única fuente: este archivo) ───────────────────────
if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");

    // HSTS: el navegador recordará usar siempre HTTPS durante 1 año.
    // Sin includeSubDomains ni preload a propósito: no afecta a otros subdominios.
    if (!$isLocal) {
        header("Strict-Transport-Security: max-age=31536000");
    }

    // Content-Security-Policy
    $csp = [
        "default-src 'self'",
        // 'unsafe-inline' sigue en script-src por los onclick="" que aún quedan en el HTML.
        // Cuando se pasen a archivos JS, se puede quitar.
        "script-src 'self' 'unsafe-inline'",
        // 'unsafe-inline' sigue en style-src por los style="" que aún quedan en el HTML.
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        "img-src 'self' data: https:",
        "connect-src 'self' https://api.mcsrvstat.us",
        "object-src 'none'",
        "base-uri 'self'",
        "frame-ancestors 'self'",
    ];
    header("Content-Security-Policy: " . implode('; ', $csp) . ';');
}

if (!function_exists('esc')) {
    function esc(?string $string): string {
        return htmlspecialchars($string ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('generate_csrf')) {
    function generate_csrf(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token'] ?? generate_csrf(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
                header("HTTP/1.1 403 Forbidden");
                die("CSRF Token Invalid");
            }
        }
    }
}

if (!function_exists('ip_en_rango')) {
    /**
     * Comprueba si una IP está dentro de un rango CIDR. Funciona con IPv4 e IPv6.
     */
    function ip_en_rango(string $ip, string $cidr): bool {
        [$subnet, $bits] = array_pad(explode('/', $cidr), 2, null);
        $bits = $bits === null ? (strpos($subnet, ':') !== false ? 128 : 32) : (int)$bits;

        $ip_bin     = @inet_pton($ip);
        $subnet_bin = @inet_pton($subnet);
        if ($ip_bin === false || $subnet_bin === false || strlen($ip_bin) !== strlen($subnet_bin)) {
            return false;
        }

        $bytes = intdiv($bits, 8);
        $rembits = $bits % 8;

        if ($bytes > 0 && substr($ip_bin, 0, $bytes) !== substr($subnet_bin, 0, $bytes)) {
            return false;
        }
        if ($rembits === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $rembits)) & 0xFF);
        return (substr($ip_bin, $bytes, 1) & $mask) === (substr($subnet_bin, $bytes, 1) & $mask);
    }
}

if (!function_exists('client_ip')) {
    /**
     * Devuelve la IP real del visitante.
     *
     * FunGameMC está detrás de Cloudflare, así que solo confiamos en la cabecera
     * CF-Connecting-IP (la que pone Cloudflare con la IP real del visitante)
     * cuando la petición viene realmente de un rango oficial de Cloudflare
     * (REMOTE_ADDR). Si alguien intenta saltarse Cloudflare y pegar directo al
     * servidor falseando esa cabecera, no cuela: usamos REMOTE_ADDR tal cual.
     *
     * Rangos oficiales: https://www.cloudflare.com/ips/ (revisar de vez en cuando
     * por si Cloudflare añade alguno nuevo).
     */
    function client_ip(): string {
        static $cloudflare_ranges = [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ];

        $remote_addr = $_SERVER['REMOTE_ADDR'] ?? '';
        $cf_ip       = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';

        if ($cf_ip && $remote_addr) {
            foreach ($cloudflare_ranges as $range) {
                if (ip_en_rango($remote_addr, $range)) {
                    return $cf_ip;
                }
            }
        }

        return $remote_addr ?: 'unknown';
    }
}

if (!function_exists('check_rate_limit')) {
    /**
     * Rate limiting basado en APCu (preferido) o sesión (fallback).
     * Devuelve true si la petición está dentro del límite, false si lo supera.
     *
     * @param string $action      Identificador único de la acción (ej: 'login_usuario')
     * @param int    $max_requests Número máximo de intentos permitidos
     * @param int    $time_window  Ventana de tiempo en segundos
     */
    function check_rate_limit(string $action, int $max_requests, int $time_window): bool {
        // Clave única por IP real + acción para evitar colisiones entre usuarios
        $ip  = client_ip();
        $key = 'rl_' . $action . '_' . md5($ip);

        if (function_exists('apcu_fetch')) {
            // ── APCu (más eficiente, no depende de sesión) ──────────────────
            $data = apcu_fetch($key, $success);
            if (!$success) {
                apcu_store($key, ['count' => 1, 'start' => time()], $time_window);
                return true;
            }
            if (time() - $data['start'] > $time_window) {
                apcu_store($key, ['count' => 1, 'start' => time()], $time_window);
                return true;
            }
            if ($data['count'] >= $max_requests) {
                return false;
            }
            $data['count']++;
            apcu_store($key, $data, $time_window - (time() - $data['start']));
            return true;
        } else {
            // ── Fallback: sesión ─────────────────────────────────────────────
            if (!isset($_SESSION['rate_limits'][$key])) {
                $_SESSION['rate_limits'][$key] = ['count' => 1, 'start' => time()];
                return true;
            }
            $rl = &$_SESSION['rate_limits'][$key];
            if (time() - $rl['start'] > $time_window) {
                $rl = ['count' => 1, 'start' => time()];
                return true;
            }
            if ($rl['count'] >= $max_requests) {
                return false;
            }
            $rl['count']++;
            return true;
        }
    }
}

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

// ── Errores no controlados → página 500 (sin enseñar nada técnico al visitante) ──
require_once __DIR__ . '/../core/errores.php';
set_exception_handler('fgmc_error_500');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        fgmc_error_500('Fatal: ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    }
});

generate_csrf();