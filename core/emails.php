<?php
/**
 * core/emails.php — Emails transaccionales de FunGameMC (bienvenida y confirmación de compra).
 * Todos usan la plantilla común de Mailer::template(), así que tienen el mismo aspecto.
 * Los datos de conexión al servidor están en las constantes de abajo: se cambian en UN solo sitio.
 */
require_once __DIR__ . '/mailer.php';

class Emails
{
    const SERVER_IP = 'play.fungamemc.net';
    const MC_VERSION = 'Java 1.21.10';

    private static function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
    private static function eur(float $n): string { return number_format($n, 2, ',', '.') . ' €'; }

    /** Email al que enviar la compra: el de PayPal si es válido; si no, el de la cuenta web. */
    public static function destinatarioCompra(PDO $conn, ?string $payer_email, ?int $user_id): ?string
    {
        if ($payer_email && filter_var($payer_email, FILTER_VALIDATE_EMAIL)) return $payer_email;
        if ($user_id) {
            $st = $conn->prepare("SELECT email FROM users WHERE id = ?");
            $st->execute([$user_id]);
            $m = $st->fetchColumn();
            if ($m && filter_var($m, FILTER_VALIDATE_EMAIL)) return $m;
        }
        return null;
    }

    /**
     * Ejecuta $fn al terminar la petición (con la respuesta ya entregada si hay PHP-FPM),
     * para que enviar un email no retrase la página. Un fallo nunca rompe nada.
     */
    public static function despues(callable $fn): void
    {
        register_shutdown_function(function () use ($fn) {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            try { $fn(); }
            catch (Throwable $e) { error_log('[Emails] ' . $e->getMessage()); }
        });
    }

    /** Fecha, IP y dispositivo de la acción, para los avisos de seguridad. */
    private static function datosAcceso(): string
    {
        $ip  = function_exists('client_ip') ? client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '—');
        $fil = '<tr><td style="color:#64748b;font-size:11px;letter-spacing:1px;text-transform:uppercase;padding:2px 14px 2px 0">%s</td>'
             . '<td style="color:#e2e8f0">%s</td></tr>';
        return '<table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px">'
             . sprintf($fil, 'Fecha', self::e(date('d/m/Y H:i')))
             . sprintf($fil, 'IP', self::e((string)$ip))
             . '</table>';
    }

    /** n***@g***.com — para no enseñar el correo completo en un aviso. */
    public static function enmascarar(string $email): string
    {
        [$u, $d] = array_pad(explode('@', $email, 2), 2, '');
        if ($d === '') return '***';
        $parte = explode('.', $d, 2);
        return mb_substr($u, 0, 1) . '***@' . mb_substr($parte[0], 0, 1) . '***' . (isset($parte[1]) ? '.' . $parte[1] : '');
    }

    /**
     * Confirmación de registro + bienvenida (un solo email).
     * Confirma los datos con los que se creó la cuenta y explica cómo entrar al servidor.
     * Nunca incluye la contraseña.
     */
    public static function enviarBienvenida(string $email, string $username): bool
    {
        $base = Mailer::baseUrl();
        $u    = self::e($username);
        $ip   = self::e(self::SERVER_IP);
        $ver  = self::e(self::MC_VERSION);

        $fil = '<tr><td style="color:#64748b;font-size:11px;letter-spacing:1px;text-transform:uppercase;padding:3px 18px 3px 0">%s</td>'
             . '<td style="color:#e2e8f0;font-weight:600">%s</td></tr>';
        $datos = '<p style="margin:0 0 10px;color:#fff;font-weight:700">Datos de tu cuenta</p>'
               . '<table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px">'
               . sprintf($fil, 'Usuario', '<span style="color:#00a8ff">' . $u . '</span>')
               . sprintf($fil, 'Email', self::e($email))
               . sprintf($fil, 'Registro', self::e(date('d/m/Y H:i')))
               . '</table>';

        $pasos = '<p style="margin:0 0 10px;color:#fff;font-weight:700">Cómo entrar al servidor</p>'
               . '<p style="margin:0 0 6px"><b style="color:#00a8ff">1.</b> Abre Minecraft ' . $ver . '.</p>'
               . '<p style="margin:0 0 6px"><b style="color:#00a8ff">2.</b> Ve a Multijugador → Añadir servidor e introduce <b style="color:#fff">' . $ip . '</b>.</p>'
               . '<p style="margin:0"><b style="color:#00a8ff">3.</b> Dentro del juego, escribe en el chat <b style="color:#fff">/register contraseña contraseña</b> para crear tu cuenta de jugador.</p>';

        $cuerpo = '<p style="margin:0 0 16px;font-size:18px;color:#fff;font-weight:700">¡Registro confirmado, ' . $u . '! ✅</p>'
                . '<p style="margin:0 0 14px">Tu cuenta en <b style="color:#00a8ff">FunGameMC</b> se ha creado correctamente. Desde la web puedes comprar en la tienda, votar, canjear recompensas y consultar tu perfil.</p>'
                . Mailer::caja($datos)
                . Mailer::caja($pasos)
                . Mailer::boton($base . '/login', 'Iniciar sesión')
                . '<p style="margin:0 0 10px;font-size:13px;color:#94a3b8">Mientras llegas al servidor, echa un vistazo a la <a href="' . $base . '/wiki" style="color:#38bdf8">wiki</a> o pásate por nuestro <a href="https://discord.gg/DvBBepy2hR" style="color:#38bdf8">Discord</a>.</p>'
                . '<p style="margin:18px 0 0;font-size:12px;color:#64748b">🔒 Nunca te pediremos tu contraseña por email ni por Discord. <b>Si no has creado esta cuenta tú</b>, ignora este mensaje o avísanos en Discord para que la eliminemos.</p>';

        return Mailer::send(
            $email,
            '✅ Registro confirmado — ¡Bienvenido a FunGameMC, ' . $username . '!',
            Mailer::template('Registro confirmado', $cuerpo, 'Tu cuenta está creada. Así entras al servidor en 3 pasos.',
                             'Recibes este email porque se ha creado una cuenta en fungamemc.net con esta dirección.')
        );
    }

    /**
     * Aviso de que la contraseña de la cuenta ha cambiado.
     * @param string $via 'perfil' (desde Mi perfil) o 'recuperacion' (con el enlace del email)
     */
    public static function enviarCambioPassword(string $to, string $username, string $via = 'perfil'): bool
    {
        $base = Mailer::baseUrl();
        $u    = self::e($username);
        $como = $via === 'recuperacion' ? 'con el enlace de recuperación de contraseña' : 'desde tu perfil en la web';

        $cuerpo = '<p style="margin:0 0 16px;font-size:18px;color:#fff;font-weight:700">Tu contraseña ha cambiado 🔑</p>'
                . '<p style="margin:0 0 14px">Hola, <b style="color:#fff">' . $u . '</b>. Te avisamos de que la contraseña de tu cuenta de FunGameMC se ha cambiado ' . $como . '.</p>'
                . Mailer::caja(self::datosAcceso())
                . '<p style="margin:0 0 14px"><b style="color:#fff">Si has sido tú</b>, no tienes que hacer nada.</p>'
                . '<p style="margin:0 0 6px"><b style="color:#fbbf24">Si no has sido tú</b>, es posible que alguien tenga acceso a tu cuenta: '
                . 'recupera la contraseña ahora mismo y, si no puedes entrar, abre un ticket en Discord para que el staff te ayude.</p>'
                . Mailer::boton($base . '/recuperar-contrasena', 'Recuperar mi cuenta')
                . '<p style="margin:0;font-size:12px;color:#64748b">🔒 Nunca te pediremos tu contraseña por email ni por Discord.</p>';

        return Mailer::send(
            $to,
            '🔑 Tu contraseña de FunGameMC ha cambiado',
            Mailer::template('Aviso de seguridad', $cuerpo, 'La contraseña de tu cuenta se ha cambiado. Si no has sido tú, actúa ahora.',
                             'Recibes este email porque es un aviso de seguridad de tu cuenta de FunGameMC.')
        );
    }

    /**
     * Aviso de cambio de correo. Se envía a la dirección ANTIGUA (la alerta importante: si alguien
     * roba la cuenta, el dueño se entera aquí) y también a la NUEVA (para confirmarle el cambio).
     */
    public static function enviarCambioEmail(string $emailAntiguo, string $emailNuevo, string $username): void
    {
        $base = Mailer::baseUrl();
        $u    = self::e($username);

        // → dirección antigua
        $cuerpo = '<p style="margin:0 0 16px;font-size:18px;color:#fff;font-weight:700">El correo de tu cuenta ha cambiado ✉️</p>'
                . '<p style="margin:0 0 14px">Hola, <b style="color:#fff">' . $u . '</b>. El correo asociado a tu cuenta de FunGameMC se ha cambiado a '
                . '<b style="color:#fff">' . self::e(self::enmascarar($emailNuevo)) . '</b>. A partir de ahora los avisos y las recuperaciones de contraseña llegarán a esa dirección.</p>'
                . Mailer::caja(self::datosAcceso())
                . '<p style="margin:0 0 14px"><b style="color:#fff">Si has sido tú</b>, no tienes que hacer nada.</p>'
                . '<p style="margin:0"><b style="color:#fbbf24">Si no has sido tú</b>, alguien puede tener acceso a tu cuenta. '
                . 'Abre un ticket en Discord <b>cuanto antes</b> indicando tu usuario para que el staff la proteja.</p>'
                . Mailer::boton('https://discord.gg/DvBBepy2hR', 'Abrir un ticket');
        Mailer::send(
            $emailAntiguo,
            '✉️ El correo de tu cuenta de FunGameMC ha cambiado',
            Mailer::template('Aviso de seguridad', $cuerpo, 'El correo de tu cuenta se ha cambiado. Si no has sido tú, actúa ahora.',
                             'Recibes este email porque es un aviso de seguridad de tu cuenta de FunGameMC.')
        );

        // → dirección nueva
        $cuerpo2 = '<p style="margin:0 0 16px;font-size:18px;color:#fff;font-weight:700">Correo actualizado ✅</p>'
                 . '<p style="margin:0 0 14px">Hola, <b style="color:#fff">' . $u . '</b>. Esta dirección es ahora el correo de tu cuenta de FunGameMC. '
                 . 'Aquí recibirás los justificantes de compra y los avisos de seguridad.</p>'
                 . Mailer::boton($base . '/perfil', 'Ir a mi perfil')
                 . '<p style="margin:0;font-size:12px;color:#64748b">Si no reconoces este cambio, avísanos en Discord.</p>';
        Mailer::send(
            $emailNuevo,
            '✅ Correo actualizado en FunGameMC',
            Mailer::template('Correo actualizado', $cuerpo2, 'Esta dirección es ahora el correo de tu cuenta.',
                             'Recibes este email porque se ha asociado esta dirección a una cuenta de FunGameMC.')
        );
    }

    /**
     * Confirmación de compra.
     * @param array $d nick, productos (lista de textos), total, subtotal?, descuento?, ref, entregado (bool)
     */
    public static function enviarCompra(string $to, array $d): bool
    {
        $base  = Mailer::baseUrl();
        $nick  = self::e($d['nick']);
        $ref   = self::e((string)$d['ref']);
        $ok    = !empty($d['entregado']);

        $lista = '';
        foreach ($d['productos'] as $p) {
            $lista .= '<tr><td style="padding:6px 0;border-bottom:1px solid #1e293b;color:#e2e8f0">' . self::e($p) . '</td></tr>';
        }
        if ($lista === '') $lista = '<tr><td style="padding:6px 0;color:#e2e8f0">Productos de tu pedido</td></tr>';

        $precios = '';
        if (!empty($d['descuento']) && (float)$d['descuento'] > 0) {
            $precios .= '<tr><td style="color:#94a3b8">Subtotal</td><td align="right" style="color:#94a3b8">' . self::eur((float)$d['subtotal']) . '</td></tr>'
                      . '<tr><td style="color:#94a3b8">Descuento</td><td align="right" style="color:#94a3b8">−' . self::eur((float)$d['descuento']) . '</td></tr>';
        }
        $precios .= '<tr><td style="padding-top:8px;color:#fff;font-weight:800;font-size:16px">Total pagado</td>'
                  . '<td align="right" style="padding-top:8px;color:#00d28a;font-weight:800;font-size:18px">' . self::eur((float)$d['total']) . '</td></tr>';

        $resumen = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px">'
                 . '<tr><td style="color:#64748b;font-size:11px;letter-spacing:1px;text-transform:uppercase;padding-bottom:4px">Pedido</td>'
                 . '<td align="right" style="color:#fff;font-weight:700">#' . $ref . '</td></tr>'
                 . '<tr><td style="color:#64748b;font-size:11px;letter-spacing:1px;text-transform:uppercase;padding-bottom:10px">Jugador</td>'
                 . '<td align="right" style="color:#00a8ff;font-weight:700;padding-bottom:10px">' . $nick . '</td></tr>'
                 . '</table>'
                 . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin-bottom:12px">' . $lista . '</table>'
                 . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px">' . $precios . '</table>';

        if ($ok) {
            $intro = '<p style="margin:0 0 14px">Hemos recibido tu pago y <b style="color:#fff">tu pedido ya está entregado</b> en tu cuenta de Minecraft.</p>';
            $ayuda = '<p style="margin:0 0 6px">Conéctate a <b style="color:#fff">' . self::e(self::SERVER_IP) . '</b> para disfrutarlo. '
                   . 'Si algo no aparece, sal y vuelve a entrar al servidor y espera unos segundos.</p>';
            $asunto = '✅ Compra confirmada · Pedido #' . $d['ref'] . ' — FunGameMC';
            $pre    = 'Tu pedido #' . $d['ref'] . ' ya está entregado en el servidor.';
        } else {
            $intro = '<p style="margin:0 0 14px">Hemos recibido tu pago correctamente. '
                   . '<b style="color:#fbbf24">La entrega automática ha tenido un problema</b> y nuestro equipo la revisará lo antes posible.</p>';
            $ayuda = '<p style="margin:0 0 6px">No hace falta que vuelvas a pagar. Para agilizarlo, abre un ticket en Discord indicando tu pedido <b style="color:#fff">#' . $ref . '</b>.</p>';
            $asunto = 'Pago recibido · Pedido #' . $d['ref'] . ' — FunGameMC';
            $pre    = 'Hemos recibido tu pago. Estamos revisando la entrega de tu pedido.';
        }

        $cuerpo = '<p style="margin:0 0 16px;font-size:18px;color:#fff;font-weight:700">¡Gracias por apoyar FunGameMC, ' . $nick . '! 💙</p>'
                . $intro
                . Mailer::caja($resumen)
                . $ayuda
                . Mailer::boton('https://discord.gg/DvBBepy2hR', $ok ? 'Abrir Discord' : 'Abrir un ticket')
                . '<p style="margin:0;font-size:12px;color:#64748b">Guarda este correo como justificante de tu compra. Con tu apoyo mantenemos el servidor en marcha.</p>';

        return Mailer::send($to, $asunto, Mailer::template('Compra confirmada', $cuerpo, $pre,
                            'Recibes este email porque has realizado una compra en la tienda de FunGameMC.'));
    }
}
