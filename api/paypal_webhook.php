<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../tienda/paypal_config.php';
require_once __DIR__ . '/../core/rcon.php';
require_once __DIR__ . '/../core/mailer.php';
require_once __DIR__ . '/../core/emails.php';
require_once __DIR__ . '/../core/discord.php';

$body    = file_get_contents("php://input");
$event   = json_decode($body, true);
$headers = getallheaders();

function getPayPalToken(): ?string
{
    $ch = curl_init(PAYPAL_API . "/v1/oauth2/token");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => PAYPAL_CLIENT_ID . ":" . PAYPAL_SECRET,
        CURLOPT_POSTFIELDS     => "grant_type=client_credentials",
        CURLOPT_HTTPHEADER     => ["Accept: application/json"]
    ]);
    $r = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return $r['access_token'] ?? null;
}

function verifyWebhook(array $headers, string $body): bool
{
    $token = getPayPalToken();
    if (!$token) return false;

    $data = [
        "auth_algo"         => $headers['PAYPAL-AUTH-ALGO']         ?? $headers['Paypal-Auth-Algo']         ?? '',
        "cert_url"          => $headers['PAYPAL-CERT-URL']          ?? $headers['Paypal-Cert-Url']          ?? '',
        "transmission_id"   => $headers['PAYPAL-TRANSMISSION-ID']   ?? $headers['Paypal-Transmission-Id']   ?? '',
        "transmission_sig"  => $headers['PAYPAL-TRANSMISSION-SIG']  ?? $headers['Paypal-Transmission-Sig']  ?? '',
        "transmission_time" => $headers['PAYPAL-TRANSMISSION-TIME'] ?? $headers['Paypal-Transmission-Time'] ?? '',
        "webhook_id"        => $_ENV['PAYPAL_WEBHOOK_ID'],
        "webhook_event"     => json_decode($body, true)
    ];

    $ch = curl_init(PAYPAL_API . "/v1/notifications/verify-webhook-signature");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ["Content-Type: application/json", "Authorization: Bearer " . $token],
        CURLOPT_POSTFIELDS     => json_encode($data)
    ]);
    $r = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return ($r['verification_status'] ?? '') === 'SUCCESS';
}

if (!$event || !isset($event['event_type'])) {
    http_response_code(400); exit("Evento inválido");
}

if (!verifyWebhook($headers, $body)) {
    http_response_code(403); exit("No verificado");
}

if ($event['event_type'] !== "PAYMENT.CAPTURE.COMPLETED") {
    http_response_code(200); exit("Ignorado");
}

$order_id    = $event['resource']['supplementary_data']['related_ids']['order_id'] ?? null;
$capture_id  = $event['resource']['id'] ?? null;
$payer_email = $event['resource']['payer']['email_address'] ?? 'desconocido';

if (!$order_id || !$capture_id) {
    http_response_code(400); exit("Datos incompletos");
}

$stmt = $conn->prepare("
    SELECT c.*, p.comando_entrega, p.duracion_dias, p.nombre AS producto_nombre, p.precio AS producto_precio
    FROM compras c
    JOIN productos p ON c.producto_id = p.id
    WHERE c.paypal_order_id = ?
");
$stmt->execute([$order_id]);
$compra = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$compra) {
    http_response_code(200); exit("Compra no encontrada");
}

// Anti-duplicados
$lock = $conn->prepare("
    UPDATE compras
    SET estado = 'pagado', paypal_capture_id = ?, paypal_email = ?, entrega_lock = 1
    WHERE id = ? AND entrega_lock = 0
");
$lock->execute([$capture_id, $payer_email, $compra['id']]);

if ($lock->rowCount() === 0) {
    http_response_code(200); exit("Ya procesado");
}

// RCON
$log = "[" . date('Y-m-d H:i:s') . "] WEBHOOK | Compra ID: " . $compra['id'] . " | Nick: " . $compra['minecraft_nick'] . PHP_EOL;

$entrega_ok = true;
$error_rcon  = '';
try {
    $rcon     = new Rcon($_ENV['RCON_HOST'], (int)$_ENV['RCON_PORT'], $_ENV['RCON_PASSWORD']);
    $comandos = explode("\n", $compra['comando_entrega']);

    foreach ($comandos as $cmd) {
        $cmd = trim($cmd);
        if ($cmd === "") continue;

        $cmd = str_replace(["{nick}", "{player}", "%player%"], $compra['minecraft_nick'], $cmd);

        if (!empty($compra['duracion_dias']) && strpos($cmd, "parent add") !== false) {
            preg_match('/parent add (\S+)/', $cmd, $m);
            if (!empty($m[1])) {
                $cmd = "lp user " . $compra['minecraft_nick'] . " parent addtemp " . $m[1] . " " . $compra['duracion_dias'] . "d";
            }
        }

        $resp = $rcon->command($cmd);
        $log .= "[CMD] " . $cmd . " | RESP: " . ($resp ?? 'sin respuesta') . PHP_EOL;
    }
} catch (Exception $e) {
    $log .= "[ERROR RCON] " . $e->getMessage() . PHP_EOL;
    $entrega_ok = false;
    $error_rcon = $e->getMessage();
}

// ── Entrega fallida: aviso inmediato al Discord del staff (el jugador ya ha pagado) ──
if (!$entrega_ok) {
    Discord::alertaStaff(
        '🚨 Entrega fallida · Compra #' . $compra['id'],
        'El pago está **confirmado** pero la entrega por RCON ha fallado. Revisa la compra en Admin → Compras (filtro «no entregadas») y entrégala a mano.',
        [
            'Compra'   => '#' . $compra['id'],
            'Jugador'  => $compra['minecraft_nick'],
            'Producto' => $compra['producto_nombre'] ?? '—',
            'Total'    => number_format((float) ($compra['producto_precio'] ?? 0), 2, ',', '.') . ' €',
            'Origen'   => 'Webhook de PayPal',
            'Error'    => $error_rcon ?: 'desconocido',
        ],
        'alta'
    );
}

// Solo se marca como entregada si los comandos se ejecutaron; si falló, queda pendiente en el panel admin
if ($entrega_ok) {
    $conn->prepare("UPDATE compras SET entregado = 1 WHERE id = ?")->execute([$compra['id']]);
}

$log_dir = __DIR__ . "/../tienda/logs/compras";
if (!is_dir($log_dir)) mkdir($log_dir, 0755, true);
file_put_contents($log_dir . "/compra_" . $compra['id'] . ".txt", $log);

// Email (plantilla común: core/emails.php)
$destino = Emails::destinatarioCompra($conn, $payer_email, (int) ($compra['user_id'] ?? 0));
if ($destino) {
    $precio = (float) ($compra['producto_precio'] ?? 0);
    Emails::enviarCompra($destino, [
        'nick'      => $compra['minecraft_nick'],
        'productos' => [$compra['producto_nombre'] ?? 'Producto de tu pedido'],
        'total'     => $precio,
        'ref'       => $compra['id'],
        'entregado' => $entrega_ok,
    ]);
}

http_response_code(200);
echo "OK";
