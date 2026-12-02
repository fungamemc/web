<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_ENV['APP_URL'])) {
    require_once __DIR__ . '/../config/env.php';
}

require_once __DIR__ . '/../core/carrito.php';
require_once __DIR__ . '/../core/seo.php';
$header_carrito_count = Carrito::count();

// ── Analítica propia (sin cookies ni IPs guardadas; ver core/analitica.php) ──
require_once __DIR__ . '/../core/analitica.php';
analitica_registrar($conn ?? null);

$base_url = rtrim($_ENV['APP_URL'] ?? 'https://fungamemc.net', '/');

$final_title = 'Inicio | FunGameMC';
if (isset($page_title)) {
    if (strpos($page_title, 'FunGameMC') !== false) {
        $final_title = htmlspecialchars($page_title);
    } else {
        $final_title = htmlspecialchars($page_title) . ' | FunGameMC';
    }
}

// ── Open Graph / Twitter Card ────────────────────────────────────────────────
// Las páginas pueden definir estas variables antes de incluir el header:
//   $og_title       → título del enlace (por defecto, el título de la pestaña)
//   $og_description → descripción personalizada
//   $og_image       → URL absoluta de imagen personalizada
//   $og_image_w / $og_image_h → medidas reales de esa imagen (si se conocen)
//   $og_image_alt   → texto alternativo de la imagen
//   $og_type        → 'website' (default) | 'article' | 'product'
//   $og_published   → fecha ISO 8601 (solo para 'article')
//   $og_card        → 'summary' (miniatura a la derecha) | 'summary_large_image' (imagen grande debajo)
//   $og_url         → URL canónica (por defecto, la de la petición)
//
// Sin imagen propia se usa el logo como miniatura a la derecha del título y la descripción.

$og_title       = $og_title       ?? html_entity_decode($final_title, ENT_QUOTES, 'UTF-8');
$og_description = $og_description ?? 'Servidor de Minecraft Survival Custom · Rangos, eventos y comunidad. ¡Conéctate ahora en play.fungamemc.net!';
$og_type        = $og_type        ?? 'website';
$og_url         = $og_url         ?? $base_url . strtok($_SERVER['REQUEST_URI'] ?? '/', '?');

if (empty($og_image)) {
    $og_image     = $base_url . '/public/img/og-elogo.png';
    $og_image_w   = 512;
    $og_image_h   = 512;
    $og_image_alt = $og_image_alt ?? 'Logo de FunGameMC';
    $og_card      = $og_card ?? 'summary';
} else {
    $og_image_w   = $og_image_w   ?? null;
    $og_image_h   = $og_image_h   ?? null;
    $og_image_alt = $og_image_alt ?? $og_title;
    $og_card      = $og_card ?? 'summary_large_image';
}
$og_published   = $og_published   ?? null;

// ── Indexación ───────────────────────────────────────────────────────────────
// Cuenta, compra y utilidades internas no deben salir en Google. Una página puede
// forzarlo con $noindex = true/false antes de incluir el header.
if (!isset($noindex)) {
    $ruta_actual = preg_replace('/\.php$/', '', strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
    $noindex = (bool)preg_match(
        '#^/(logout|registro|register|recuperar-contrasena|forgot_password|restablecer-contrasena|reset_passwd'
        . '|perfil|votaciones|votacion|guia-css|exito|admin|admin_login|tienda/(carrito|comprar|gracias|checkout))(/|$)#',
        $ruta_actual
    );
}

// ── Datos estructurados (JSON-LD) ────────────────────────────────────────────
// Las páginas pueden definir antes del header:
//   $breadcrumbs  → [['Wiki', '/wiki'], …]  (la portada se añade sola)
//   $jsonld_extra → lista de nodos schema.org extra (Article, Product…)
// Nunca se emiten en páginas noindex.
$seo_nodes = [];
if (!$noindex) {
    $seo_ruta = trim((string) parse_url($og_url, PHP_URL_PATH), '/');
    if ($seo_ruta === '') {                         // solo la portada declara la organización y la web
        $seo_nodes[] = seo_organization();
        $seo_nodes[] = seo_website();
    }
    if (!empty($breadcrumbs)) $seo_nodes[] = seo_breadcrumb_node($breadcrumbs);
    foreach (($jsonld_extra ?? []) as $nodo) $seo_nodes[] = $nodo;
}

// Puntos del usuario para mostrar en el header (solo si está logueado)
$header_puntos = null;
if (isset($_SESSION['user_id']) && isset($conn)) {
    $stmt_hp = $conn->prepare("SELECT puntos FROM user_puntos WHERE user_id = ?");
    $stmt_hp->execute([$_SESSION['user_id']]);
    $header_puntos = $stmt_hp->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $final_title ?></title>

    <meta name="description" content="<?= htmlspecialchars($og_description) ?>">
    <link rel="canonical" href="<?= htmlspecialchars($og_url) ?>">
    <?php if ($noindex): ?>
    <meta name="robots" content="noindex, nofollow">
    <?php else: ?>
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1">
    <?php endif; ?>

    <meta name="theme-color" content="#00a8ff">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <meta property="og:type"        content="<?= htmlspecialchars($og_type) ?>">
    <meta property="og:url"         content="<?= htmlspecialchars($og_url) ?>">
    <meta property="og:title"       content="<?= htmlspecialchars($og_title) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($og_description) ?>">
    <meta property="og:image"       content="<?= htmlspecialchars($og_image) ?>">
    <?php if ($og_image_w && $og_image_h): ?>
    <meta property="og:image:width"  content="<?= (int)$og_image_w ?>">
    <meta property="og:image:height" content="<?= (int)$og_image_h ?>">
    <?php endif; ?>
    <meta property="og:image:alt"   content="<?= htmlspecialchars($og_image_alt) ?>">
    <meta property="og:locale"      content="es_ES">
    <meta property="og:site_name"   content="FunGameMC">
    <?php if ($og_type === 'article' && $og_published): ?>
    <meta property="article:published_time" content="<?= htmlspecialchars($og_published) ?>">
    <?php endif; ?>

    <meta name="twitter:card"        content="<?= htmlspecialchars($og_card) ?>">
    <meta name="twitter:title"       content="<?= htmlspecialchars($og_title) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($og_description) ?>">
    <meta name="twitter:image"       content="<?= htmlspecialchars($og_image) ?>">
    <meta name="twitter:image:alt"   content="<?= htmlspecialchars($og_image_alt) ?>">

    <link rel="icon"             type="image/png" sizes="32x32" href="/public/img/logo.png">
    <link rel="apple-touch-icon"                               href="/public/img/logo.png">

    <link rel="stylesheet" href="/public/css/main.css?v=<?= filemtime(__DIR__ . '/../public/css/main.css') ?>">
    <link rel="stylesheet" href="/public/css/pages/layout.css?v=<?= @filemtime(__DIR__ . '/../public/css/pages/layout.css') ?: time() ?>">

    <?php if (isset($extra_css)): foreach ($extra_css as $css): ?>
        <link rel="stylesheet" href="/public/css/<?= htmlspecialchars($css) ?>.css?v=<?= @filemtime(__DIR__ . '/../public/css/' . $css . '.css') ?: time() ?>">
    <?php endforeach; endif; ?>
    <?php // Capa común de diseño (tarjetas, botones, formularios…). Va la última y NO se carga en el panel admin.
    if (strpos((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/admin') !== 0): ?>
    <link rel="stylesheet" href="/public/css/ui.css?v=<?= @filemtime(__DIR__ . '/../public/css/ui.css') ?: time() ?>">
    <?php endif; ?>

    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800&family=Open+Sans:wght@400;600&family=Bungee&family=Rajdhani:wght@500;600;700&family=Chakra+Petch:wght@600;700&display=swap" rel="stylesheet">
    <?= seo_render($seo_nodes) ?>
</head>
<body>
    <header class="main-header">
        <div class="header-container">
            <div class="logo-box">
                <a href="<?= $base_url ?>/" class="layout-s9">
                    <img src="<?= $base_url ?>/public/img/fungamemc2.png" alt="Logo FunGameMC" class="imagen-logo">
                    <span class="logo-name">FunGame<span class="logo-accent">MC</span></span>
                </a>
            </div>

            <nav class="header-center">
                <a href="<?= $base_url ?>/">Inicio</a>
                <a href="<?= $base_url ?>/actualizaciones">Actualizaciones</a>
                <a href="<?= $base_url ?>/wiki">Wiki</a>
                <a href="<?= $base_url ?>/equipo">Equipo</a>
            </nav>

            <div class="header-right">
                <a href="<?= $base_url ?>/tienda" class="btn-tienda">🛒 Tienda</a>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <?php if ($header_puntos !== false && $header_puntos !== null): ?>
                    <a href="<?= $base_url ?>/votaciones" class="btn-puntos" title="Mis puntos y recompensas">
                        ⭐ <?= number_format((int)$header_puntos) ?>
                    </a>
                    <?php endif; ?>
                    <a href="<?= $base_url ?>/perfil" class="btn-register">👤 Mi Perfil</a>
                    <a href="<?= $base_url ?>/logout" class="btn-salir">Salir</a>
                <?php else: ?>
                    <a href="<?= $base_url ?>/login" class="btn-register">👤 Iniciar sesión</a>
                <?php endif; ?>
            </div>

            <button class="menu-toggle" id="menuToggle" aria-label="Abrir menú" aria-expanded="false">
                <span class="bar"></span>
                <span class="bar"></span>
                <span class="bar"></span>
            </button>
        </div>

        <nav class="mobile-nav" id="mobile-nav" aria-hidden="true">
            <a href="<?= $base_url ?>/">🏠 Inicio</a>
            <a href="<?= $base_url ?>/actualizaciones">📰 Actualizaciones</a>
            <a href="<?= $base_url ?>/wiki">📖 Wiki</a>
            <a href="<?= $base_url ?>/equipo">👥 Equipo</a>
            <a href="<?= $base_url ?>/tienda" class="mobile-nav-tienda">🛒 Tienda</a>
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ($header_puntos !== false && $header_puntos !== null): ?>
                <a href="<?= $base_url ?>/votaciones">⭐ Puntos (<?= number_format((int)$header_puntos) ?>)</a>
                <?php endif; ?>
                <a href="<?= $base_url ?>/perfil">👤 Mi Perfil</a>
                <a href="<?= $base_url ?>/logout" class="layout-s10">↩ Salir</a>
            <?php else: ?>
                <a href="<?= $base_url ?>/login">👤 Iniciar sesión</a>
            <?php endif; ?>
        </nav>
    </header>
    <main class="main-content">

