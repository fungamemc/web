<?php
/**
 * core/tienda_avisos.php — Mensajes que ve el jugador cuando algo falla en la compra.
 *
 * Los scripts del pago (crear_orden.php, capturar_pago.php, checkout.php) redirigen a
 * /tienda?error=CODIGO&orden=ID. Aquí se traduce cada código a un mensaje claro.
 * Solo se muestran códigos de esta lista: nunca se imprime lo que venga en la URL.
 */

const TIENDA_DISCORD_URL = 'https://discord.gg/DvBBepy2hR';

/** Catálogo de avisos: código => [tipo, título, texto, ofrecer_ayuda] */
function tienda_avisos_catalogo(): array
{
    $conexion = ['error', 'No hemos podido conectar con PayPal',
        'Ha habido un problema de comunicación con PayPal y el pago no se ha completado. No se te ha cobrado nada. '
        . 'Si tus productos no están en el carrito, vuelve a añadirlos. Inténtalo de nuevo en unos minutos.', true];
    $rechazo  = ['error', 'PayPal no ha aceptado el pedido',
        'No hemos podido iniciar el pago. No se te ha cobrado nada y hemos dejado tus productos en el carrito. '
        . 'Inténtalo de nuevo; si el problema se repite, abre un ticket en Discord.', true];

    return [
        'paypal_auth'          => $conexion,
        'paypal_curl'          => $conexion,
        'paypal_curl_orden'    => $conexion,
        'paypal_orden'         => $rechazo,
        'paypal_sin_link'      => $rechazo,
        'bd_orden'             => ['error', 'Error al preparar tu pedido',
            'Ha ocurrido un error interno al preparar tu pedido. No se te ha cobrado nada. '
            . 'Vuelve a intentarlo desde el carrito; si continúa, abre un ticket en Discord.', true],
        'orden_no_encontrada'  => ['warn', 'No encontramos ese pedido',
            'Ese pedido no existe, ya se ha pagado o ha caducado. Revisa tus compras en tu perfil; '
            . 'si no aparece, vuelve a añadir los productos al carrito.', false],
        'pago_fallido'         => ['error', 'No hemos podido confirmar tu pago',
            'PayPal no ha confirmado el pago (por ejemplo, por falta de saldo o porque la tarjeta fue rechazada). '
            . 'Si en tu cuenta de PayPal NO aparece ningún cargo, puedes volver a intentarlo desde la tienda. '
            . 'Si SÍ aparece, no pagues otra vez: abre un ticket en Discord con la referencia de este mensaje y el staff te entregará la compra.', true],
        'producto_no_disponible' => ['warn', 'Ese producto ya no está disponible',
            'El producto que intentabas comprar se ha retirado de la tienda o está desactivado.', false],
        'pago_cancelado'       => ['info', 'Has cancelado el pago',
            'No se te ha cobrado nada.', false],
    ];
}

/** Aviso para un código, o null si no existe (los códigos desconocidos se ignoran) */
function tienda_aviso(mixed $codigo): ?array
{
    if (!is_string($codigo)) return null;
    $cat = tienda_avisos_catalogo();
    if (!isset($cat[$codigo])) return null;
    [$tipo, $titulo, $texto, $ayuda] = $cat[$codigo];
    return ['codigo' => $codigo, 'tipo' => $tipo, 'titulo' => $titulo, 'texto' => $texto, 'ayuda' => $ayuda];
}

/** Referencia de pedido que llega por la URL: solo números razonables, o null */
function tienda_aviso_orden(mixed $orden): ?int
{
    if (!is_string($orden) || !ctype_digit($orden) || strlen($orden) > 9) return null;
    $n = (int) $orden;
    return $n > 0 ? $n : null;
}

/** HTML del aviso, ya escapado. $extra es una frase opcional que se añade al texto. */
function tienda_aviso_html(array $a, ?int $orden = null, string $extra = ''): string
{
    $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $icono = ['error' => '⚠️', 'warn' => 'ℹ️', 'info' => '✅'][$a['tipo']] ?? 'ℹ️';

    $h  = '<div class="tienda-aviso tienda-aviso--' . $e($a['tipo']) . '" role="' . ($a['tipo'] === 'error' ? 'alert' : 'status') . '">';
    $h .= '<div class="tienda-aviso-ico">' . $icono . '</div><div class="tienda-aviso-cuerpo">';
    $h .= '<strong class="tienda-aviso-titulo">' . $e($a['titulo']) . '</strong>';
    $h .= '<p class="tienda-aviso-texto">' . $e($a['texto'] . ($extra !== '' ? ' ' . $extra : '')) . '</p>';
    if ($orden || $a['ayuda']) {
        $h .= '<p class="tienda-aviso-pie">';
        if ($orden) $h .= '<span class="tienda-aviso-ref">Referencia del pedido: <b>#' . (int) $orden . '</b></span>';
        if ($a['ayuda']) $h .= '<a class="tienda-aviso-ayuda" href="' . $e(TIENDA_DISCORD_URL) . '" target="_blank" rel="noopener noreferrer">Abrir ticket en Discord</a>';
        $h .= '</p>';
    }
    return $h . '</div></div>';
}
