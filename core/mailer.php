<?php
// core/mailer.php — Envío via PHPMailer + Gmail SMTP
require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = $_ENV['MAIL_GMAIL_USER'] ?? '';
            $mail->Password   = $_ENV['MAIL_GMAIL_APP_PASS'] ?? '';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->CharSet    = 'UTF-8';
            $mail->Timeout    = 8;   // sin esto, un SMTP lento podría colgar la web hasta 5 min

            // El From visible será no-reply@fungamemc.net (tu alias de Gmail)
            $mail->setFrom(
                $_ENV['MAIL_FROM']      ?? 'no-reply@fungamemc.net',
                $_ENV['MAIL_FROM_NAME'] ?? 'FunGameMC'
            );
            $mail->addAddress($to);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->AltBody = self::textoPlano($body);

            $mail->send();
            return true;

        } catch (Exception $e) {
            error_log('[Mailer] Error enviando a ' . $to . ': ' . $mail->ErrorInfo);
            return false;
        }
    }

    /** Versión en texto plano del email (para clientes que no muestran HTML). */
    public static function textoPlano(string $html): string
    {
        $t = preg_replace('#<(style|head|title|script)[^>]*>.*?</\1>#is', '', $html);
        $t = preg_replace('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $t);
        $t = preg_replace('#<br\s*/?>|</p>|</tr>|</h[1-6]>|</li>#i', "\n", $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
        $t = preg_replace("/[ \t]+/", ' ', $t);
        return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", $t));
    }

    /** URL base para enlaces e imágenes del email (nunca localhost: no se vería en el correo). */
    public static function baseUrl(): string
    {
        $u = rtrim($_ENV['APP_URL'] ?? 'https://fungamemc.net', '/');
        return (stripos($u, 'localhost') !== false || strpos($u, '127.0.0.1') !== false) ? 'https://fungamemc.net' : $u;
    }

    /** Botón a prueba de Outlook. */
    public static function boton(string $url, string $texto): string
    {
        $url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:28px auto">'
             . '<tr><td bgcolor="#00a8ff" style="border-radius:50px">'
             . '<a href="' . $url . '" style="display:inline-block;padding:14px 34px;color:#0f172a;text-decoration:none;'
             . 'font-weight:800;font-size:14px;letter-spacing:.5px;text-transform:uppercase;border-radius:50px">'
             . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</a></td></tr></table>';
    }

    /** Caja destacada (datos del pedido, pasos, avisos…). El contenido ya debe venir escapado. */
    public static function caja(string $contenidoHtml): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0">'
             . '<tr><td bgcolor="#0b1220" style="background:#0b1220;border:1px solid #1e293b;border-radius:10px;padding:18px 22px;'
             . 'color:#cbd5e1;font-size:14px;line-height:1.7">' . $contenidoHtml . '</td></tr></table>';
    }

    /**
     * Plantilla común de todos los emails de FunGameMC.
     * @param string $titulo    Texto bajo el logo (también <title>).
     * @param string $contenido HTML del cuerpo (ya escapado por quien llama).
     * @param string $preheader Frase corta que algunos clientes muestran junto al asunto.
     * @param string $motivo    Por qué se recibe este email (pie).
     */
    public static function template(string $titulo, string $contenido, string $preheader = '', string $motivo = 'Recibes este email porque tienes una cuenta o has hecho una compra en FunGameMC.'): string
    {
        $base  = self::baseUrl();
        $t     = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $pre   = htmlspecialchars($preheader, ENT_QUOTES, 'UTF-8');
        $mot   = htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8');
        $anio  = date('Y');

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="dark light">
<title>{$t}</title>
</head>
<body style="margin:0;padding:0;background:#0a0d14;font-family:'Segoe UI','Open Sans',Arial,sans-serif;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">{$pre}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#0a0d14" style="background:#0a0d14;padding:32px 12px">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#0f172a" style="max-width:600px;background:#0f172a;border-radius:14px;border:1px solid #1e293b;border-top:4px solid #00a8ff;overflow:hidden">
      <tr>
        <td align="center" style="padding:30px 30px 22px;border-bottom:1px solid #1e293b;background:#0b1424">
          <a href="{$base}/" style="text-decoration:none">
            <img src="{$base}/public/img/fungamemc2.png" alt="FunGameMC" height="52" style="height:52px;width:auto;border:0;display:block;margin:0 auto 10px">
            <span style="font-size:26px;font-weight:900;color:#ffffff;letter-spacing:2px;text-transform:uppercase">FunGame<span style="color:#00a8ff">MC</span></span>
          </a>
          <p style="margin:8px 0 0;font-size:12px;color:#64748b;letter-spacing:3px;text-transform:uppercase">{$t}</p>
        </td>
      </tr>
      <tr>
        <td style="padding:34px 38px;color:#cbd5e1;font-size:15px;line-height:1.7">
          {$contenido}
        </td>
      </tr>
      <tr>
        <td align="center" bgcolor="#080c14" style="background:#080c14;padding:22px 30px;border-top:1px solid #1e293b">
          <p style="margin:0 0 10px;font-size:12px">
            <a href="{$base}/" style="color:#38bdf8;text-decoration:none">Web</a> &nbsp;·&nbsp;
            <a href="{$base}/tienda" style="color:#38bdf8;text-decoration:none">Tienda</a> &nbsp;·&nbsp;
            <a href="{$base}/wiki" style="color:#38bdf8;text-decoration:none">Wiki</a> &nbsp;·&nbsp;
            <a href="https://discord.gg/DvBBepy2hR" style="color:#38bdf8;text-decoration:none">Discord</a>
          </p>
          <p style="margin:0;font-size:11px;color:#475569;line-height:1.6">
            {$mot}<br>
            Este es un mensaje automático: no respondas a este correo. Si necesitas ayuda, abre un ticket en Discord.<br>
            &copy; {$anio} FunGameMC · No estamos afiliados a Mojang AB ni a Microsoft.
          </p>
        </td>
      </tr>
    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
    }
}
