<?php
/**
 * core/discord.php — Avisos internos al Discord del staff / de los administradores.
 *
 * La web NO habla con Discord directamente: le pasa el aviso al bot (bot/index.js), que
 * ya está conectado y publica el embed en el canal. Es el mismo camino que usan las sanciones.
 *
 *   Discord::alertaStaff('Entrega fallida', 'Descripción…', ['Pedido' => '#12'], 'alta');
 *   Discord::alertaAdmin('Acceso al panel', '…', [], 'info');
 *
 * Variables del .env de la web (opcionales):
 *   BOT_WEBHOOK_URL      URL del bot para sanciones (ya existente, p. ej. http://127.0.0.1:3000/sancion)
 *   BOT_ALERTAS_URL      URL del endpoint de avisos; si no existe se deduce de BOT_WEBHOOK_URL
 *   BOT_WEBHOOK_SECRET   secreto compartido (si no existe, se usa WEBHOOK_SECRET)
 *
 * Nunca lanza excepciones ni retrasa la web más de 3 s: un fallo de Discord no puede romper un pago.
 */
require_once __DIR__ . '/../config/env.php';

class Discord
{
    /** Aviso al canal del staff (entregas fallidas, problemas de la tienda…). */
    public static function alertaStaff(string $titulo, string $descripcion, array $campos = [], string $nivel = 'media'): bool
    {
        return self::enviar('staff', $titulo, $descripcion, $campos, $nivel);
    }

    /** Aviso al chat de administradores (accesos al panel, intentos fallidos…). */
    public static function alertaAdmin(string $titulo, string $descripcion, array $campos = [], string $nivel = 'media'): bool
    {
        return self::enviar('admin', $titulo, $descripcion, $campos, $nivel);
    }

    /** @param string $nivel info | media | alta  (alta menciona al rol de staff) */
    private static function enviar(string $canal, string $titulo, string $descripcion, array $campos, string $nivel): bool
    {
        try {
            $url = trim((string)($_ENV['BOT_ALERTAS_URL'] ?? ''));
            if ($url === '') {
                $base = trim((string)($_ENV['BOT_WEBHOOK_URL'] ?? ''));
                if ($base === '') {
                    error_log('[Discord] BOT_WEBHOOK_URL / BOT_ALERTAS_URL no configurado: aviso no enviado (' . $titulo . ')');
                    return false;
                }
                $url = preg_replace('#/[^/]*$#', '/staff-alerta', $base);
            }
            $secreto = (string)($_ENV['BOT_WEBHOOK_SECRET'] ?? $_ENV['WEBHOOK_SECRET'] ?? '');

            // Discord limita los campos: se recortan valores y se descarta lo que sobre
            $lista = [];
            foreach ($campos as $nombre => $valor) {
                $lista[] = ['nombre' => mb_substr((string)$nombre, 0, 60), 'valor' => mb_substr((string)$valor, 0, 300)];
                if (count($lista) >= 10) break;
            }

            $payload = json_encode([
                'canal'       => $canal === 'admin' ? 'admin' : 'staff',
                'nivel'       => in_array($nivel, ['info', 'media', 'alta'], true) ? $nivel : 'media',
                'titulo'      => mb_substr($titulo, 0, 200),
                'descripcion' => mb_substr($descripcion, 0, 1500),
                'campos'      => $lista,
            ], JSON_UNESCAPED_UNICODE);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-Webhook-Secret: ' . $secreto],
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => 3,
            ]);
            curl_exec($ch);
            $err  = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($err || $code >= 400) {
                error_log('[Discord] Aviso no entregado al bot (' . ($err ?: "HTTP $code") . '): ' . $titulo);
                return false;
            }
            return true;
        } catch (Throwable $e) {
            error_log('[Discord] ' . $e->getMessage());
            return false;
        }
    }
}
