<?php
/**
 * core/errores.php — Página de error 500 y registro del fallo con un código de referencia.
 *
 * El visitante NUNCA ve el mensaje técnico (rutas, consultas, claves). Solo ve la página 500
 * con un código tipo ERR-A1B2C3; ese mismo código queda en logs/php_errors.log junto al
 * detalle real, para localizar el fallo cuando alguien lo comunique. En localhost sí se
 * muestra el detalle, para depurar.
 */

/** ¿La petición espera JSON (API / fetch)? Entonces no se devuelve HTML. */
function fgmc_es_peticion_api(): bool {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return strpos($uri, '/api/') !== false
        || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

/** @param Throwable|string|null $e Excepción, o texto con el error (p. ej. un fatal). */
function fgmc_error_500($e = null): void {
    static $en_curso = false;
    if ($en_curso) return;          // evita bucles si el propio aviso falla
    $en_curso = true;

    $error_ref = strtoupper(bin2hex(random_bytes(3)));
    if ($e instanceof Throwable) {
        $msg = get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
    } else {
        $msg = $e ? (string)$e : 'error desconocido';
    }
    error_log("[ERR-$error_ref] $msg · " . ($_SERVER['REQUEST_URI'] ?? 'CLI'));

    if (PHP_SAPI === 'cli') return;

    // Si ya se envió contenido no se puede cambiar el código HTTP: aviso mínimo y listo
    if (headers_sent()) {
        echo '<p style="font-family:sans-serif;text-align:center;margin:40px">Ha ocurrido un error inesperado. Código: ERR-' . $error_ref . '</p>';
        return;
    }

    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(500);

    if (fgmc_es_peticion_api()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => 'Error interno del servidor', 'ref' => "ERR-$error_ref"]);
        return;
    }

    $error_detalle = $msg;          // lo lee 500.php (solo lo enseña en localhost)
    require __DIR__ . '/../500.php';
}
