<?php
// core/noticias_helpers.php — Enlaces y metadatos de las publicaciones (noticias)

if (!function_exists('site_base_url')) {
    function site_base_url(): string {
        if (empty($_ENV['APP_URL'])) {
            require_once __DIR__ . '/../config/env.php';
        }
        return rtrim($_ENV['APP_URL'] ?? 'https://fungamemc.net', '/');
    }
}

if (!function_exists('post_slug')) {
    /** "¡Nuevo parche 1.21!" → "nuevo-parche-1-21" */
    function post_slug(string $titulo): string {
        $t = mb_strtolower(trim($titulo), 'UTF-8');
        $t = strtr($t, [
            'á'=>'a','à'=>'a','ä'=>'a','â'=>'a','é'=>'e','è'=>'e','ë'=>'e','ê'=>'e',
            'í'=>'i','ì'=>'i','ï'=>'i','î'=>'i','ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o',
            'ú'=>'u','ù'=>'u','ü'=>'u','û'=>'u','ñ'=>'n','ç'=>'c',
        ]);
        $t = trim(preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        if (strlen($t) > 60) {
            $t = rtrim(substr($t, 0, 60), '-');
        }
        return $t;
    }
}

if (!function_exists('post_path')) {
    /** Ruta limpia de una publicación: /actualizaciones/12-titulo-de-la-publicacion */
    function post_path(int $id, string $titulo): string {
        $slug = post_slug($titulo);
        return '/actualizaciones/' . $id . ($slug !== '' ? '-' . $slug : '');
    }
}

if (!function_exists('post_url')) {
    function post_url(int $id, string $titulo): string {
        return site_base_url() . post_path($id, $titulo);
    }
}

if (!function_exists('post_og_image')) {
    /**
     * Imagen de la publicación lista para Open Graph.
     * Devuelve ['url' => absoluta, 'w' => ancho|null, 'h' => alto|null] o null si no hay imagen.
     */
    function post_og_image(?string $imagen): ?array {
        $imagen = trim((string)$imagen);
        if ($imagen === '') return null;

        if (preg_match('#^https?://#i', $imagen)) {
            return ['url' => $imagen, 'w' => null, 'h' => null];
        }

        $rel  = '/' . ltrim($imagen, '/');
        $root = realpath(__DIR__ . '/..');
        $file = realpath($root . $rel);
        $w = $h = null;
        // Solo se leen medidas de archivos locales dentro de /public
        if ($file && $root && strpos($file, $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR) === 0) {
            $info = @getimagesize($file);
            if ($info) { $w = (int)$info[0]; $h = (int)$info[1]; }
        }
        return ['url' => site_base_url() . $rel, 'w' => $w, 'h' => $h];
    }
}

if (!function_exists('post_description')) {
    /** Subtítulo de la publicación; si está vacío, un extracto del contenido. */
    function post_description(array $post, int $max = 200): string {
        $sub = trim((string)($post['subtitulo'] ?? ''));
        if ($sub !== '') return $sub;
        $txt = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string)($post['contenido'] ?? ''), ENT_QUOTES, 'UTF-8'))));
        return mb_strimwidth($txt, 0, $max, '…', 'UTF-8');
    }
}
