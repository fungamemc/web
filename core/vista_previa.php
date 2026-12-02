<?php
// core/vista_previa.php — Detección de los bots que generan vistas previas de enlaces

if (!function_exists('es_bot_vista_previa')) {
    /**
     * true si quien pide la página es un bot que solo quiere leer el título,
     * la descripción y la imagen (Discord, WhatsApp, Telegram, X, Facebook, Slack, buscadores…).
     *
     * Estos bots no tienen sesión, así que en las páginas que exigen login se les
     * enseña una versión mínima con su vista previa en lugar de redirigirlos al login.
     * No se expone ningún dato privado: solo el título y la descripción de la página.
     */
    function es_bot_vista_previa(): bool {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if ($ua === '') {
            return false;
        }
        return (bool)preg_match(
            '/Discordbot|WhatsApp|TelegramBot|Twitterbot|facebookexternalhit|Facebot|Slackbot|Slack-ImgProxy|LinkedInBot|'
            . 'SkypeUriPreview|Pinterest|redditbot|Applebot|vkShare|Embedly|Iframely|Mastodon|Signal|Viber|Googlebot|bingbot/i',
            $ua
        );
    }
}
