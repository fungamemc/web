<?php
/**
 * core/borradores.php — Ayudas comunes para borradores y vista previa.
 *
 * Los borradores (noticias, wiki, votaciones) nunca se muestran al público.
 * Un admin con la sesión iniciada puede verlos añadiendo ?preview=1 a la URL.
 */

/** ¿Hay un administrador con sesión iniciada en este navegador? */
function es_admin_sesion(): bool
{
    return !empty($_SESSION['admin_logged_in']) && ($_SESSION['role'] ?? '') === 'admin';
}

/** ¿Debe esta petición mostrar también los borradores? (solo admins, solo con ?preview=1) */
function vista_previa_admin(): bool
{
    return es_admin_sesion() && !empty($_GET['preview']);
}

/** Banner amarillo que se pinta arriba de una página en vista previa */
function banner_vista_previa(string $texto): string
{
    return '<div class="layout-s12">'
         . '👁 ' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</div>';
}
