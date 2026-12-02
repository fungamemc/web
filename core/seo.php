<?php
// core/seo.php — Datos estructurados (JSON-LD) para buscadores

if (!function_exists('seo_base')) {
    function seo_base(): string {
        if (empty($_ENV['APP_URL'])) {
            require_once __DIR__ . '/../config/env.php';
        }
        return rtrim($_ENV['APP_URL'] ?? 'https://fungamemc.net', '/');
    }
}

if (!function_exists('seo_abs')) {
    /** Convierte una ruta (/img/x.png, img/x.png) en URL absoluta; deja intactas las que ya lo son. */
    function seo_abs(string $ruta): string {
        if (preg_match('#^https?://#i', $ruta)) return $ruta;
        return seo_base() . '/' . ltrim($ruta, '/');
    }
}

if (!function_exists('seo_organization')) {
    function seo_organization(): array {
        $base = seo_base();
        return [
            '@type'       => 'Organization',
            '@id'         => $base . '/#organization',
            'name'        => 'FunGameMC',
            'url'         => $base . '/',
            'logo'        => ['@type' => 'ImageObject', 'url' => $base . '/public/img/og-elogo.png', 'width' => 512, 'height' => 512],
            'description' => 'Servidor de Minecraft Survival Custom con rangos, eventos y comunidad.',
            'sameAs'      => [
                'https://discord.gg/DvBBepy2hR',
                'https://www.tiktok.com/@fungamemc',
                'https://www.youtube.com/@fungamemc',
                'https://www.instagram.com/fungamemc',
            ],
        ];
    }
}

if (!function_exists('seo_website')) {
    function seo_website(): array {
        $base = seo_base();
        return [
            '@type'       => 'WebSite',
            '@id'         => $base . '/#website',
            'url'         => $base . '/',
            'name'        => 'FunGameMC',
            'alternateName' => ['FunGame MC', 'Fun Game MC', 'FunGameMC.net'],
            'inLanguage'  => 'es-ES',
            'publisher'   => ['@id' => $base . '/#organization'],
        ];
    }
}

if (!function_exists('seo_breadcrumb_node')) {
    /** $items = [['Nombre', '/ruta'], …] sin la portada: "Inicio" se añade sola. */
    function seo_breadcrumb_node(array $items): array {
        $lista = [['Inicio', '/']];
        foreach ($items as $it) $lista[] = $it;
        $out = [];
        foreach ($lista as $i => $it) {
            $out[] = [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => (string) $it[0],
                'item'     => seo_abs((string) $it[1]),
            ];
        }
        return ['@type' => 'BreadcrumbList', 'itemListElement' => $out];
    }
}

if (!function_exists('seo_publisher')) {
    /** Editor para Article: autónomo (no depende de que la portada haya definido la organización). */
    function seo_publisher(): array {
        $o = seo_organization();
        return ['@type' => 'Organization', 'name' => $o['name'], 'url' => $o['url'], 'logo' => $o['logo']];
    }
}

if (!function_exists('seo_render')) {
    /** <script type="application/ld+json"> con todos los nodos; vacío si no hay ninguno. */
    function seo_render(array $nodos): string {
        if (!$nodos) return '';
        $json = json_encode(
            ['@context' => 'https://schema.org', '@graph' => array_values($nodos)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        );
        return $json ? '<script type="application/ld+json">' . $json . '</script>' . "\n" : '';
    }
}
