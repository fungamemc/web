<?php
require_once __DIR__ . '/env.php';

class Database {
    private static ?PDO $instance = null;

    private function __construct() {}

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            try {
                $host   = $_ENV['DB_HOST'] ?? '127.0.0.1';
                $port   = $_ENV['DB_PORT'] ?? '3306';
                $dbname = $_ENV['DB_NAME'] ?? '';
                $user   = $_ENV['DB_USER'] ?? '';
                $pass   = $_ENV['DB_PASSWORD'] ?? '';

                $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
                
                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_PERSISTENT         => true
                ];

                self::$instance = new PDO($dsn, $user, $pass, $options);
                
            } catch (PDOException $e) {
                require_once __DIR__ . '/../core/errores.php';
                fgmc_error_500($e);   // log con código + página 500 (sin enseñar datos de la BD)
                exit;
            }
        }
        return self::$instance;
    }
}

$conn = Database::getConnection();

/**
 * Determina si una sanción debe nacer como activa (1) o no (0) según su tipo.
 * - Ban, Mute            → SIEMPRE activa al crearse (son permanentes hasta que
 *                           alguien las revoque manualmente).
 * - TempBan, TempMute    → activa al crearse (se expirará sola más adelante
 *                           mediante expirar_sanciones_vencidas()).
 * - Warn, Kick           → NUNCA activas: son acciones puntuales, no un castigo
 *                           en curso, así que no deben contar como "activas".
 * Úsalo en cualquier punto donde se haga un INSERT INTO sanciones.
 */
function activa_inicial_para_tipo(string $tipo): int {
    return in_array($tipo, ['Warn', 'Kick'], true) ? 0 : 1;
}

/**
 * Pone en orden la columna `activa` de la tabla sanciones:
 *
 * 1) Warn y Kick jamás deben figurar como activas (son puntuales) — se corrige
 *    de forma retroactiva por si hay filas antiguas mal marcadas.
 * 2) Ban y Mute (permanentes, duracion = "Permanente") se dejan siempre activa = 1
 *    salvo que alguien las revoque a mano — esta función nunca las toca.
 * 3) TempBan y TempMute se marcan activa = 0 en cuanto su duración
 *    (created_at + duracion) ya ha vencido. Duraciones válidas: "<numero><unidad>"
 *    con unidad s/m/h/d/w (p.ej. "7d", "15m", "2h"). Si la duración no sigue ese
 *    formato (p.ej. "Permanente" puesto por error, o "Temporal") se ignora a
 *    propósito porque no se puede calcular su vencimiento de forma fiable.
 *
 * No se llama automáticamente en cada carga de página del sitio: hay que
 * invocarla explícitamente en las páginas que muestran/cuentan sanciones.
 */
function expirar_sanciones_vencidas(PDO $conn): void {
    // 1) Warn/Kick nunca activas (corrige también filas antiguas)
    $conn->exec("
        UPDATE sanciones
        SET activa = 0
        WHERE activa = 1
          AND tipo IN ('Warn', 'Kick')
    ");

    // 2) Ban/Mute permanentes: no se tocan aquí (se quedan como estén,
    //    activa = 1 hasta que se revoquen manualmente).

    // 3) TempBan/TempMute: expiran solas al pasar su duración
    $conn->exec("
        UPDATE sanciones
        SET activa = 0
        WHERE activa = 1
          AND tipo IN ('TempBan', 'TempMute')
          AND duracion REGEXP '^[0-9]+[smhdw]$'
          AND created_at + INTERVAL (
                CAST(SUBSTRING(duracion, 1, CHAR_LENGTH(duracion) - 1) AS UNSIGNED) *
                CASE RIGHT(duracion, 1)
                    WHEN 's' THEN 1
                    WHEN 'm' THEN 60
                    WHEN 'h' THEN 3600
                    WHEN 'd' THEN 86400
                    WHEN 'w' THEN 604800
                END
          ) SECOND < NOW()
    ");
}