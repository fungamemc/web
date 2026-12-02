<?php
// core/wiki_helpers.php — Enlaces y metadatos de los artículos de la wiki

require_once __DIR__ . '/noticias_helpers.php';

if (!function_exists('wiki_extraer_subtitulo')) {
    /** Separa el subtítulo guardado al principio del contenido. Devuelve ['subtitulo' => , 'contenido' => ]. */
    function wiki_extraer_subtitulo(string $contenido): array {
        if (preg_match('#^<p class="wiki-subtitle-stored">(.*?)</p>\s*#s', $contenido, $m)) {
            return [
                'subtitulo' => html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'),
                'contenido' => preg_replace('#^<p class="wiki-subtitle-stored">.*?</p>\s*#s', '', $contenido),
            ];
        }
        return ['subtitulo' => '', 'contenido' => $contenido];
    }
}

if (!function_exists('wiki_path')) {
    /** Ruta limpia de un artículo: /wiki/12-titulo-del-articulo */
    function wiki_path(int $id, string $titulo): string {
        $slug = post_slug($titulo);
        return '/wiki/' . $id . ($slug !== '' ? '-' . $slug : '');
    }
}

if (!function_exists('wiki_url')) {
    function wiki_url(int $id, string $titulo): string {
        return site_base_url() . wiki_path($id, $titulo);
    }
}

if (!function_exists('wiki_description')) {
    /** Subtítulo del artículo; si no tiene, un extracto del contenido. */
    function wiki_description(array $articulo, int $max = 200): string {
        $p   = wiki_extraer_subtitulo((string)($articulo['contenido'] ?? ''));
        $sub = trim($p['subtitulo']);
        if ($sub !== '') return mb_strimwidth($sub, 0, $max, '…', 'UTF-8');
        $txt = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($p['contenido'], ENT_QUOTES, 'UTF-8'))));
        return mb_strimwidth($txt, 0, $max, '…', 'UTF-8');
    }
}
