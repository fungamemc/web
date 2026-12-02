<?php
/**
 * core/tienda.php — Catálogo, iconos, rangos y utilidades de la tienda.
 *
 * Es la ÚNICA fuente de verdad de:
 *   · el menú lateral (categorías y subcategorías)
 *   · la escalera de rangos (de peor a mejor) y las modalidades de compra
 *   · las etiquetas permitidas (NUEVO, POPULAR, LIMITADO y los descuentos -5% … -75%)
 *   · el juego de iconos SVG (sustituye a los emojis)
 *   · los descuentos automáticos por cantidad («compra 5, paga 4»)
 *
 * La tienda pública, el panel de productos, el carrito y el sitemap leen de aquí.
 */

// ── Etiquetas ───────────────────────────────────────────────────────────────
const TIENDA_ETIQUETAS_TEXTO      = ['NUEVO', 'POPULAR', 'LIMITADO'];
const TIENDA_ETIQUETAS_DESCUENTO  = ['-5%', '-10%', '-15%', '-20%', '-25%', '-30%', '-50%', '-60%', '-70%', '-75%'];

/** Etiquetas antiguas que ya no existen (se limpian en la migración SQL). */
const TIENDA_ETIQUETAS_ELIMINADAS = ['OFERTA', 'RECOMENDADO', 'DESCUENTO', 'VIP', 'EXCLUSIVO'];

/** Clase CSS de una etiqueta (nuevo, popular, limitado o porcentaje). */
function tienda_etiqueta_clase(?string $badge): string
{
    $b = trim((string) $badge);
    if ($b === '') return '';
    if ($b[0] === '-') return 'tag--desc';
    return match (strtoupper($b)) {
        'NUEVO'    => 'tag--nuevo',
        'POPULAR'  => 'tag--popular',
        'LIMITADO' => 'tag--limitado',
        default    => 'tag--gen',
    };
}

/** Solo se pintan etiquetas de la lista actual; así una etiqueta eliminada nunca reaparece. */
function tienda_etiqueta_valida(?string $badge): ?string
{
    $b = trim((string) $badge);
    if (in_array($b, TIENDA_ETIQUETAS_DESCUENTO, true)) return $b;
    if (in_array(strtoupper($b), TIENDA_ETIQUETAS_TEXTO, true)) return strtoupper($b);
    return null;
}

/** Porcentaje real de descuento entre precio antiguo y nuevo (0 si no hay oferta). */
function tienda_descuento_real(float $precio, ?float $antiguo): int
{
    if (!$antiguo || $antiguo <= 0 || $antiguo <= $precio) return 0;
    return (int) round((1 - $precio / $antiguo) * 100);
}

// ── Menú lateral ────────────────────────────────────────────────────────────
// 'icono' es la clave del sprite SVG. La imagen PNG opcional del menú se busca en
// /public/img/tienda/nav/<slug>.png y, si existe, sustituye al icono.
function tienda_menu(): array
{
    return [
        'inicio' => ['label' => 'Inicio', 'icono' => 'home'],
        'rangos_premium' => ['label' => 'Rangos Premium', 'icono' => 'crown'],
        'survival_custom' => [
            'label' => 'Survival Custom', 'icono' => 'cube',
            'children' => [
                'kits_premium' => ['label' => 'Kits Premium', 'icono' => 'backpack'],
                'spawners'     => ['label' => 'Spawners',     'icono' => 'spawner'],
                'protecciones' => ['label' => 'Protecciones', 'icono' => 'shield'],
                'dinero'       => ['label' => 'Dinero',       'icono' => 'banknote'],
                'llaves'       => ['label' => 'Llaves',       'icono' => 'key'],
                'comandos'     => ['label' => 'Comandos',     'icono' => 'terminal'],
                'recolectores' => ['label' => 'Recolectores', 'icono' => 'magnet'],
            ],
        ],
        'funcoins' => ['label' => 'FunCoins', 'icono' => 'coin'],
        'otros'    => ['label' => 'Otros',    'icono' => 'package'],
    ];
}

/** Árbol para el panel admin: ['cat' => ['label' => .., 'subs' => ['sub' => 'Label']]] */
function tienda_arbol_admin(): array
{
    $out = [];
    foreach (tienda_menu() as $slug => $it) {
        if ($slug === 'inicio') continue;
        $subs = [];
        foreach ($it['children'] ?? [] as $s => $c) $subs[$s] = $c['label'];
        $out[$slug] = ['label' => $it['label'], 'subs' => $subs];
    }
    return $out;
}

// ── Rangos ──────────────────────────────────────────────────────────────────
/** De peor a mejor. 'color' = color oficial del rango; 'tint' = versión legible sobre fondo oscuro (texto). */
function tienda_rangos(): array
{
    return [
        'advanced' => ['label' => 'Advanced', 'color' => '#805000', 'tint' => '#e09a2b'],
        'ultra'    => ['label' => 'Ultra',    'color' => '#00FF00', 'tint' => '#00FF00'],
        'elite'    => ['label' => 'Élite',    'color' => '#FFAA00', 'tint' => '#FFAA00'],
        'nova'     => ['label' => 'Nova',     'color' => '#00FFFF', 'tint' => '#00FFFF'],
        'infinity' => ['label' => 'Infinity', 'color' => '#FF3D81', 'tint' => '#FF3D81'],   // color no indicado: provisional
    ];
}

/** Supreme: tabla aparte; exige Infinity permanente. */
function tienda_rango_supreme(): array
{
    return ['slug' => 'supreme', 'label' => 'Supreme', 'color' => '#FFF200', 'tint' => '#FFF200', 'requiere' => 'infinity'];
}

/** Duraciones de Supreme (modalidad => etiqueta, meses para calcular el precio por mes; 0 = permanente). */
function tienda_supreme_duraciones(): array
{
    return [
        'supreme_1_mes'    => ['label' => '1 mes',      'meses' => 1],
        'supreme_3_meses'  => ['label' => '3 meses',    'meses' => 3],
        'supreme_6_meses'  => ['label' => '6 meses',    'meses' => 6],
        'supreme_1_anio'   => ['label' => '1 año',      'meses' => 12],
        'supreme_perm'     => ['label' => 'Permanente', 'meses' => 0],
    ];
}

/** Color de texto (oscuro o blanco) legible sobre un fondo hexadecimal. */
function tienda_tinta(string $hex): string
{
    $h = ltrim($hex, '#');
    if (strlen($h) !== 6 || !ctype_xdigit($h)) return '#04210f';
    [$r, $g, $b] = array_map(fn($x) => hexdec($x) / 255, str_split($h, 2));
    $lin = fn($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    $l = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    return $l > 0.35 ? '#04120a' : '#ffffff';
}

/** Color de acento de un producto: el del admin, el de su rango o uno por sección. */
function tienda_color_producto(array $p): string
{
    $c = (string) ($p['color'] ?? '');
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $c)) return strtolower($c);
    $g = $p['grupo'] ?? '';
    if (isset(tienda_rangos()[$g])) return strtolower(tienda_rangos()[$g]['color']);
    if ($g === 'supreme') return '#fff200';
    $por_sub = ['kits_premium' => '#38bdf8', 'spawners' => '#a855f7', 'protecciones' => '#22c55e', 'dinero' => '#fbbf24',
                'llaves' => '#f59e0b', 'comandos' => '#06b6d4', 'recolectores' => '#84cc16'];
    $por_cat = ['funcoins' => '#fbbf24', 'otros' => '#8b5cf6', 'rangos_premium' => '#00cc5c'];
    return $por_sub[$p['subcategoria'] ?? ''] ?? ($por_cat[$p['categoria'] ?? ''] ?? '#00cc5c');
}

/** Color legible como TEXTO sobre fondo oscuro (aclara los colores muy oscuros como el de Advanced). */
function tienda_color_texto(array $p): string
{
    $g = $p['grupo'] ?? '';
    if (isset(tienda_rangos()[$g])) return tienda_rangos()[$g]['tint'];
    return tienda_color_producto($p);
}

/** Todos los grupos de rango válidos (incluido Supreme), slug => etiqueta. */
function tienda_rangos_todos(): array
{
    $o = [];
    foreach (tienda_rangos() as $s => $r) $o[$s] = $r['label'];
    $o['supreme'] = 'Supreme';
    return $o;
}

/** Modalidades de compra de un rango, en el orden de las pestañas. */
function tienda_modalidades(): array
{
    return [
        'permanente' => ['label' => 'Rangos permanentes', 'icono' => 'infinity', 'corto' => 'Para siempre'],
        '3_meses'    => ['label' => 'Temporales · 3 meses', 'icono' => 'clock', 'corto' => '90 días'],
        '1_mes'      => ['label' => 'Temporales · 1 mes',   'icono' => 'clock', 'corto' => '30 días'],
        'ascenso'    => ['label' => 'Ascender de rango',    'icono' => 'upgrade', 'corto' => 'Sube de rango'],
    ];
}

/** Modalidades que se pueden elegir en el panel admin. */
function tienda_modalidades_admin(): array
{
    return ['permanente' => 'Permanente', '3_meses' => 'Temporal · 3 meses', '1_mes' => 'Temporal · 1 mes',
            'ascenso' => 'Ascenso de rango', 'supreme_1_mes' => 'Supreme · 1 mes', 'supreme_3_meses' => 'Supreme · 3 meses',
            'supreme_6_meses' => 'Supreme · 6 meses', 'supreme_1_anio' => 'Supreme · 1 año', 'supreme_perm' => 'Supreme · permanente'];
}

/** Tipos internos del producto (controlan si se puede comprar en cantidad). */
function tienda_tipos(): array
{
    return [
        'rango'      => 'Rango',
        'ascenso'    => 'Ascenso de rango',
        'kit'        => 'Kit premium',
        'spawner'    => 'Spawner',
        'proteccion' => 'Protección',
        'dinero'     => 'Dinero del juego',
        'llave'      => 'Llave',
        'comando'    => 'Comando',
        'recolector' => 'Recolector',
        'funcoins'   => 'FunCoins',
        'prefijo'    => 'Prefijo custom',
        'servicio'   => 'Servicio (desbaneos…)',
        'otro'       => 'Otro',
    ];
}

/** Tipos que solo se compran de uno en uno. El resto admite cantidad. */
function tienda_tipos_cantidad_unica(): array
{
    return ['rango', 'ascenso', 'kit', 'comando', 'prefijo', 'servicio'];
}

// ── Iconos SVG (sprite) ─────────────────────────────────────────────────────
function tienda_iconos_svg(): array
{
    return [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'crown'    => '<path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5L3 8z"/>',
        'cube'     => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M12 12l8-4.5M12 12v9M12 12L4 7.5"/>',
        'backpack' => '<path d="M8 8a4 4 0 018 0"/><rect x="5" y="8" width="14" height="13" rx="3"/><path d="M9 14h6M9 17h6"/>',
        'spawner'  => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 9.5h16M4 14.5h16M9.5 4v16M14.5 4v16"/>',
        'shield'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
        'banknote' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3M14 9l2 2"/>',
        'terminal' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 10l3 2-3 2M12.5 15H17"/>',
        'magnet'   => '<path d="M5 3v8a7 7 0 0014 0V3h-4v8a3 3 0 01-6 0V3H5z"/><path d="M5 7h4M15 7h4"/>',
        'coin'     => '<circle cx="12" cy="12" r="9"/><path d="M14.7 9.3c-.6-.8-1.6-1.3-2.7-1.3-1.8 0-3 1.4-3 4s1.2 4 3 4c1.1 0 2.1-.5 2.7-1.3"/><path d="M8 11h5M8 13h5"/>',
        'package'  => '<path d="M12 3l8 4v10l-8 4-8-4V7l8-4z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
        'tag'      => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'upgrade'  => '<path d="M12 19V5"/><path d="M5 12l7-7 7 7"/>',
        'infinity' => '<path d="M6 8a4 4 0 100 8c4 0 6-8 12-8a4 4 0 110 8c-6 0-8-8-12-8z"/>',
        'star'     => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3z"/>',
        'check'    => '<path d="M5 12.5l4.5 4.5L19 7"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
        'cart'     => '<path d="M3 4h2.5l2 11h10l2-8H7"/><circle cx="9.5" cy="19.5" r="1.3"/><circle cx="17" cy="19.5" r="1.3"/>',
        'bolt'     => '<path d="M13 3L5 13h6l-1 8 8-10h-6l1-8z"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
        'unlock'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 017.5-2"/>',
        'heart'    => '<path d="M12 20s-8-5-8-11a4.5 4.5 0 018-2.5A4.5 4.5 0 0120 9c0 6-8 11-8 11z"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6"/><circle cx="17.5" cy="9" r="2.5"/><path d="M17 14c2.5 0 4 1.5 4.5 5"/>',
        'gift'     => '<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M12 9v12M3 13h18"/><path d="M12 9c-2-4-6-4-6-1.5S10 9 12 9zM12 9c2-4 6-4 6-1.5S14 9 12 9z"/>',
        'plane'    => '<path d="M21 3L3 11l7 3 3 7 8-18z"/><path d="M10 14l11-11"/>',
        'hammer'   => '<path d="M14 6l4 4-8 8-4-4 8-8z"/><path d="M3 21l4-4M13 4l3-1 5 5-1 3"/>',
        'anchor'   => '<circle cx="12" cy="5" r="2"/><path d="M12 7v14M8.5 11h7"/><path d="M4 14a8 7 0 0016 0M4 14H2M20 14h2"/>',
        'sword'    => '<path d="M20.5 3.5l-11 11"/><path d="M15 3h5.5V8.5"/><path d="M7 13l4 4M5 19l-2 2M8 16l-3 3"/>',
        'sparkles' => '<path d="M11 3l1.8 4.7L17.5 9.5l-4.7 1.8L11 16l-1.8-4.7L4.5 9.5l4.7-1.8L11 3z"/><path d="M18.5 14l.8 2.2L21.5 17l-2.2.8-.8 2.2-.8-2.2L15.5 17l2.2-.8.8-2.2z"/>',
        'type'     => '<path d="M5 7V4h14v3M9 20h6M12 4v16"/>',
        'grid'     => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 12h16M12 4v16"/>',
        'skull'    => '<path d="M12 3a8 8 0 00-5 14v3h10v-3a8 8 0 00-5-14z"/><circle cx="9" cy="11" r="1.5"/><circle cx="15" cy="11" r="1.5"/><path d="M10 17v3M14 17v3"/>',
        'eye'      => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'layers'   => '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.7-4.5 4-7 8-7s7.3 2.5 8 7"/>',
        'card'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'flame'    => '<path d="M12 3c1 4 5 5 5 10a5 5 0 01-10 0c0-2 1-3 2-4 0 2 1 3 2 3 0-3-1-5 1-9z"/>',
        'percent'  => '<path d="M19 5L5 19"/><circle cx="7" cy="7" r="2"/><circle cx="17" cy="17" r="2"/>',
        'headset'  => '<path d="M4 14v-2a8 8 0 0116 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20c0 1.5-2 2-5 2"/>',
        'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
        'chevron'  => '<path d="M6 9l6 6 6-6"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5"/>',
        'megaphone'=> '<path d="M3 11v2a1 1 0 001 1h3l8 4V6L7 10H4a1 1 0 00-1 1z"/><path d="M19 9a4.5 4.5 0 010 6"/><path d="M7 14l1.5 6h2.5l-1.2-5"/>',
        'minus'    => '<path d="M5 12h14"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
    ];
}

/** Claves de icono para elegir en el panel admin: clave => nombre. */
function tienda_iconos_disponibles(): array
{
    $n = [
        'crown' => 'Corona', 'cube' => 'Bloque', 'backpack' => 'Mochila (kit)', 'spawner' => 'Spawner', 'shield' => 'Escudo (protección)',
        'banknote' => 'Billete (dinero)', 'key' => 'Llave', 'terminal' => 'Terminal (comando)', 'magnet' => 'Imán (recolector)',
        'coin' => 'Moneda (FunCoins)', 'package' => 'Paquete', 'tag' => 'Etiqueta', 'clock' => 'Reloj', 'upgrade' => 'Flecha arriba',
        'infinity' => 'Infinito', 'star' => 'Estrella', 'bolt' => 'Rayo', 'lock' => 'Candado', 'unlock' => 'Candado abierto',
        'heart' => 'Corazón', 'gift' => 'Regalo', 'plane' => 'Avión (vuelo)', 'hammer' => 'Martillo', 'anchor' => 'Ancla',
        'sword' => 'Espada', 'sparkles' => 'Destellos', 'type' => 'Texto (prefijo)', 'grid' => 'Mesa de crafteo', 'skull' => 'Calavera',
        'eye' => 'Ojo', 'layers' => 'Capas', 'user' => 'Usuario', 'flame' => 'Llama',
    ];
    return $n;
}

/** Icono de un producto: el elegido en el admin o uno razonable según su sección. */
function tienda_icono_producto(array $p): string
{
    $k = (string) ($p['icono_clave'] ?? '');
    if ($k !== '' && isset(tienda_iconos_svg()[$k])) return $k;
    $por_sub = ['kits_premium' => 'backpack', 'spawners' => 'spawner', 'protecciones' => 'shield', 'dinero' => 'banknote',
                'llaves' => 'key', 'comandos' => 'terminal', 'recolectores' => 'magnet'];
    $por_cat = ['rangos_premium' => 'crown', 'funcoins' => 'coin', 'otros' => 'package', 'survival_custom' => 'cube'];
    return $por_sub[$p['subcategoria'] ?? ''] ?? ($por_cat[$p['categoria'] ?? ''] ?? 'package');
}

/** Sprite con todos los iconos; se imprime una sola vez por página. */
function tienda_sprite(): string
{
    static $hecho = false;
    if ($hecho) return '';
    $hecho = true;
    $o = '<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>';
    foreach (tienda_iconos_svg() as $id => $paths) {
        $o .= '<symbol id="i-' . $id . '" viewBox="0 0 24 24">' . $paths . '</symbol>';
    }
    return $o . '</defs></svg>';
}

/** <svg> de un icono del sprite (necesita tienda_sprite() impreso en la página). */
function tienda_icon(string $clave, string $clase = ''): string
{
    $clave = isset(tienda_iconos_svg()[$clave]) ? $clave : 'package';
    return '<svg class="ic' . ($clase !== '' ? ' ' . htmlspecialchars($clase, ENT_QUOTES) : '') . '" aria-hidden="true" focusable="false"><use href="#i-' . $clave . '"/></svg>';
}

// ── Imágenes (PNG opcionales) ───────────────────────────────────────────────
/**
 * Convención de carpetas — basta con dejar el PNG con el nombre indicado y aparece solo:
 *   /public/img/tienda/nav/<slug-del-menú>.png        icono pequeño del menú lateral
 *   /public/img/tienda/rangos/<rango>.png             miniatura del rango (advanced, ultra, elite, nova, infinity, supreme)
 *   /public/img/tienda/productos/<slug-producto>.png  miniatura de cualquier producto
 * Si el producto tiene una URL en «Imagen» (panel admin), esa tiene prioridad.
 */
function tienda_media_url(string $rel): ?string
{
    static $cache = [];
    if (array_key_exists($rel, $cache)) return $cache[$rel];
    $rel = ltrim(str_replace(['..', '\\'], '', $rel), '/');
    $ruta = dirname(__DIR__) . '/public/img/tienda/' . $rel;
    return $cache[$rel] = (is_file($ruta) ? '/public/img/tienda/' . $rel : null);
}

/** URL de la miniatura de un producto, o null si no hay imagen. */
function tienda_thumb_url(array $p): ?string
{
    if (!empty($p['imagen'])) return $p['imagen'];
    if (!empty($p['slug']) && preg_match('/^[a-z0-9_-]+$/', $p['slug'])) {
        if ($u = tienda_media_url('productos/' . $p['slug'] . '.png')) return $u;
    }
    if (!empty($p['grupo']) && preg_match('/^[a-z0-9_-]+$/', $p['grupo'])) {
        if ($u = tienda_media_url('rangos/' . $p['grupo'] . '.png')) return $u;
    }
    return null;
}

/** Miniatura (img) o, si no la hay, su icono SVG. */
function tienda_thumb_html(array $p, string $clase = ''): string
{
    if ($u = tienda_thumb_url($p)) {
        return '<img class="' . htmlspecialchars($clase, ENT_QUOTES) . '" src="' . htmlspecialchars($u, ENT_QUOTES) . '" alt="" loading="lazy">';
    }
    return tienda_icon(tienda_icono_producto($p), $clase);
}

/** Icono del menú: PNG de /nav/ si existe; si no, el SVG. */
function tienda_nav_icon(string $slug, string $icono): string
{
    if ($u = tienda_media_url('nav/' . $slug . '.png')) {
        return '<img class="t-navimg" src="' . htmlspecialchars($u, ENT_QUOTES) . '" alt="" loading="lazy">';
    }
    return tienda_icon($icono, 't-navic');
}

// ── Textos y precios ────────────────────────────────────────────────────────
function tienda_eur(float $n): string
{
    return number_format($n, 2, ',', '.') . ' €';
}

/** «Ventajas» del producto: una por línea, máx. $max. */
function tienda_ventajas(?string $txt, int $max = 12): array
{
    $o = [];
    foreach (preg_split('/\R/u', (string) $txt) as $l) {
        $l = trim($l, " \t-•*");
        if ($l !== '') $o[] = $l;
        if (count($o) >= $max) break;
    }
    return $o;
}

// ── Descuentos automáticos por cantidad ─────────────────────────────────────
/**
 * Formato en la BD (campo productos.packs): «5:4,10:8» = «compra 5, paga 4» y «compra 10, paga 8».
 * @return array<int,array{0:int,1:int}> pares [lleva, paga] de mayor a menor
 */
function tienda_packs_parse(?string $s): array
{
    $o = [];
    foreach (explode(',', (string) $s) as $par) {
        if (!preg_match('/^\s*(\d{1,3})\s*:\s*(\d{1,3})\s*$/', $par, $m)) continue;
        $lleva = (int) $m[1];
        $paga  = (int) $m[2];
        if ($lleva < 2 || $paga < 1 || $paga >= $lleva) continue;
        $o[$lleva] = [$lleva, $paga];
    }
    krsort($o);
    return array_values($o);
}

/**
 * Importe de una línea aplicando los packs de forma voraz (el mayor primero).
 * Ej. con 5:4 y 10:8, 12 unidades = 1 pack de 10 (8) + 2 sueltas = 10 unidades de pago.
 * @return array{total:float, lista:float, ahorro:float, gratis:int}
 */
function tienda_precio_linea(float $precio, int $cantidad, array $packs): array
{
    $cantidad = max(1, $cantidad);
    $resto    = $cantidad;
    $pagadas  = 0;
    foreach ($packs as [$lleva, $paga]) {
        $grupos   = intdiv($resto, $lleva);
        $pagadas += $grupos * $paga;
        $resto   -= $grupos * $lleva;
    }
    $pagadas += $resto;
    $total = round($precio * $pagadas, 2);
    $lista = round($precio * $cantidad, 2);
    return ['total' => $total, 'lista' => $lista, 'ahorro' => round($lista - $total, 2), 'gratis' => $cantidad - $pagadas];
}

/**
 * Cantidades que se pueden comprar de un producto con descuentos por cantidad: 1 y las de cada pack (p. ej. 1, 5, 10).
 * Vacío = el producto no tiene packs (cantidad libre o única según su tipo).
 */
function tienda_cantidades_permitidas(?string $packs): array
{
    $p = tienda_packs_parse($packs);
    if (!$p) return [];
    $o = [1];
    foreach (array_reverse($p) as [$lleva]) $o[] = $lleva;
    return $o;
}

/** Ajusta una cantidad a la mayor permitida que no la supere (7 → 5, 4 → 1). */
function tienda_ajustar_cantidad(int $cant, array $permitidas): int
{
    if (!$permitidas) return $cant;
    $r = 1;
    foreach ($permitidas as $x) if ($x <= $cant) $r = max($r, $x);
    return $r;
}

// ── Mensajes por pack (llaves): «¡Oferta de Navidad -20%!», «Compras 10, te llevas 9»… ──
/**
 * Formato en la BD (productos.packs_mensajes): JSON {"5":"<html>","10":"<html>"}; la clave es la cantidad
 * del pack (el «lleva» de packs). Un pack sin mensaje (o vacío) no muestra nada.
 * @return array<int,string> cantidad => HTML ya saneado
 */
function tienda_packs_mensajes(?string $json, ?string $packs = null): array
{
    if (trim((string) $json) === '') return [];
    $d = json_decode((string) $json, true);
    if (!is_array($d)) return [];
    require_once __DIR__ . '/sanear_html.php';
    $validos = $packs !== null ? array_map(fn($x) => $x[0], tienda_packs_parse($packs)) : null;
    $o = [];
    foreach ($d as $n => $html) {
        $n = (int) $n;
        if ($n < 2 || !is_string($html)) continue;
        if ($validos !== null && !in_array($n, $validos, true)) continue;   // el pack ya no existe
        $html = sanear_html($html);
        if (trim(strip_tags($html)) === '' && stripos($html, '<img') === false) continue;
        $o[$n] = $html;
    }
    return $o;
}

// ── Cuadro destacado del inicio (editable en Admin → Ajustes) ───────────────
/**
 * Lee de la tabla settings las claves tienda_cuadro_*. Devuelve null si está desactivado.
 * Si el admin no ha escrito nada, se usa un texto de bienvenida por defecto.
 * @return array{etiqueta:string,titulo:string,texto:string,btn_texto:string,btn_url:?string}|null
 */
function tienda_cuadro_inicio(PDO $conn): ?array
{
    try {
        $r = $conn->query("SELECT key_name, value FROM settings WHERE key_name LIKE 'tienda\\_cuadro\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $e) {
        $r = [];
    }
    if (($r['tienda_cuadro_activo'] ?? '1') === '0') return null;

    require_once __DIR__ . '/sanear_html.php';
    $titulo = trim((string) ($r['tienda_cuadro_titulo'] ?? ''));
    $texto  = trim((string) ($r['tienda_cuadro_texto']  ?? ''));
    if ($titulo === '' && $texto === '') {
        $titulo = '¡Bienvenido a la tienda!';
        $texto  = '<p>Rangos, kits y ventajas para tu aventura. Cada compra ayuda a mantener y mejorar el servidor.</p>';
    }
    return [
        'etiqueta'  => trim((string) ($r['tienda_cuadro_etiqueta'] ?? '')),
        'titulo'    => $titulo,
        'texto'     => sanear_html($texto),
        'btn_texto' => trim((string) ($r['tienda_cuadro_btn_texto'] ?? '')),
        'btn_url'   => url_segura((string) ($r['tienda_cuadro_btn_url'] ?? '')),
    ];
}

// ── Ascensos: comprobar que el jugador ya tiene el rango anterior PERMANENTE ─
/**
 * Pregunta a LuckPerms por RCON (lp user <nick> parent info) y comprueba que el jugador
 * tiene el grupo $grupo y que NO es temporal. Se puede desactivar con TIENDA_VERIFICAR_ASCENSO=0 en .env.
 *
 * @return array{ok:bool, mensaje:string}
 */
function tienda_verificar_rango_permanente(string $nick, string $grupo): array
{
    if (($_ENV['TIENDA_VERIFICAR_ASCENSO'] ?? '1') === '0') return ['ok' => true, 'mensaje' => ''];

    $nombre = tienda_rangos_todos()[$grupo] ?? ucfirst($grupo);
    try {
        require_once __DIR__ . '/rcon.php';
        $rcon = new Rcon($_ENV['RCON_HOST'], (int) $_ENV['RCON_PORT'], $_ENV['RCON_PASSWORD']);
        $resp = (string) $rcon->command('lp user ' . $nick . ' parent info');
    } catch (Throwable $e) {
        error_log('[tienda] No se pudo verificar el rango de ' . $nick . ': ' . $e->getMessage());
        return ['ok' => false, 'mensaje' => 'Ahora mismo no podemos comprobar tu rango actual porque el servidor no responde. '
            . 'Inténtalo de nuevo en unos minutos o abre un ticket en Discord.'];
    }

    $resp = preg_replace('/§./u', '', $resp);
    foreach (preg_split('/\R/u', $resp) as $linea) {
        if (!preg_match('/(?<![\w-])' . preg_quote($grupo, '/') . '(?![\w-])/i', $linea)) continue;
        if (preg_match('/expire|expira|temporar|temporal/i', $linea)) {
            return ['ok' => false, 'mensaje' => 'Tu rango ' . $nombre . ' es temporal. Para ascender necesitas tenerlo permanente.'];
        }
        return ['ok' => true, 'mensaje' => ''];
    }
    return ['ok' => false, 'mensaje' => 'Para comprar este producto necesitas tener el rango ' . $nombre . ' permanente en el nick «' . $nick . '».'];
}
