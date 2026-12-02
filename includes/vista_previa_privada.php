<?php
// includes/vista_previa_privada.php — Lo que ven los bots de vista previa en páginas que exigen sesión.
// Entradas: $og_title, $og_description y, opcionalmente, $og_image / $og_image_w / $og_image_h.
// Muestra una página mínima con las etiquetas de vista previa y termina la ejecución.

$page_title = $og_title;
$extra_css  = ['pages/acceso-restringido'];
include __DIR__ . '/header.php';
?>

<section class="restringido">
    <div class="restringido-card">
        <div class="restringido-icon">🔒</div>
        <h1 class="restringido-title">Inicia sesión para continuar</h1>
        <p class="restringido-text">Esta página es solo para jugadores con cuenta en FunGameMC.</p>
        <a class="restringido-btn" href="/login">Iniciar sesión</a>
    </div>
</section>

<?php
include __DIR__ . '/footer.php';
exit;
