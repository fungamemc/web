<?php
/**
 * includes/tienda_vistas.php — Piezas HTML reutilizables de la tienda (tarjetas, tablas de rangos,
 * Supreme, ofertas exclusivas, cantidades fijas). Solo imprime; no consulta la base de datos.
 */
require_once __DIR__ . '/../core/tienda.php';

/** Atributo style con las variables de color de un producto (--pc acento, --pt texto, --pk tinta del botón). */
function t_estilo(array $p): string
{
    $c = tienda_color_producto($p);
    return ' style="--pc:' . esc($c) . ';--pt:' . esc(tienda_color_texto($p)) . ';--pk:' . esc(tienda_tinta($c)) . '"';
}

// ── Detalle de producto (ventana «más info») ────────────────────────────────
function t_tpl(array $p): string
{
    $GLOBALS['t_tpls'][(int) $p['id']] = $p;
    return 'tpl-' . (int) $p['id'];
}

function t_tpls_html(): string
{
    $o = '';
    foreach ($GLOBALS['t_tpls'] ?? [] as $id => $p) {
        $ventajas = tienda_ventajas($p['ventajas'] ?? null);
        $o .= '<template id="tpl-' . (int) $id . '"><div class="t-modal-in"' . t_estilo($p) . '>';
        $o .= '<div class="t-modal-head"><div class="t-modal-media">' . tienda_thumb_html($p) . '</div><div class="t-modal-title">';
        $o .= '<h2 id="tModalTitle">' . esc($p['nombre']) . '</h2>' . t_tag($p) . t_precio($p) . '</div></div>';
        if (!empty($p['requiere_rango'])) {
            $o .= '<p class="t-req">' . tienda_icon('lock') . ' Requiere tener <strong>' . esc(tienda_rangos_todos()[$p['requiere_rango']] ?? ucfirst($p['requiere_rango'])) . ' permanente</strong> en tu nick.</p>';
        }
        if ($ventajas) {
            $o .= '<ul class="t-perks t-perks--full">';
            foreach ($ventajas as $v) $o .= '<li>' . tienda_icon('check') . '<span>' . esc($v) . '</span></li>';
            $o .= '</ul>';
        }
        // La descripción larga admite HTML (la escribe el admin): títulos, listas, imágenes, estilos…
        $detalle = trim((string) ($p['descripcion_larga'] ?? ''));
        $o .= '<div class="t-modal-desc">' . ($detalle !== '' ? $detalle : esc($p['descripcion'] ?? '')) . '</div>';
        $o .= '<div class="t-modal-actions">'
            . '<button type="button" class="t-btn t-btn--ghost t-btn--wide" data-add-cart="' . (int) $id . '">' . tienda_icon('cart') . ' Añadir al carrito</button>'
            . '<a class="t-btn t-btn--buy" href="/tienda/comprar/' . (int) $id . '">Comprar ahora</a></div>';
        $o .= '</div></template>';
    }
    return $o;
}

// ── Piezas pequeñas ─────────────────────────────────────────────────────────
function t_precio(array $p, string $sufijo = '', bool $sufijo_al_lado = false): string
{
    $precio = (float) $p['precio'];
    $ant    = !empty($p['precio_antiguo']) ? (float) $p['precio_antiguo'] : null;
    $h = '<div class="t-price' . ($sufijo !== '' && $sufijo_al_lado ? ' t-price--side' : '') . '"><div class="t-price-line">';
    if ($ant && $ant > $precio) $h .= '<s class="t-price-old">' . tienda_eur($ant) . '</s>';
    $h .= '<strong class="t-price-now">' . tienda_eur($precio) . '</strong></div>';
    if ($sufijo !== '') $h .= '<span class="t-price-suf">' . esc($sufijo) . '</span>';
    return $h . '</div>';
}

function t_tag(array $p): string
{
    $b = tienda_etiqueta_valida($p['badge'] ?? null);
    return $b ? '<span class="tag ' . tienda_etiqueta_clase($b) . '">' . esc($b) . '</span>' : '';
}

function t_perks(array $p, int $max = 3): string
{
    $v = array_slice(tienda_ventajas($p['ventajas'] ?? null), 0, $max);
    if (!$v) return '';
    $h = '<ul class="t-perks">';
    foreach ($v as $x) $h .= '<li>' . tienda_icon('check') . '<span>' . esc($x) . '</span></li>';
    return $h . '</ul>';
}

/** Botones: más info · añadir al carrito · comprar. */
function t_acciones(array $p, bool $con_comprar = true): string
{
    $id = (int) $p['id'];
    $h  = '<div class="t-actions">';
    $h .= '<button type="button" class="t-btn t-btn--ghost t-btn--icon" data-info="' . t_tpl($p) . '" aria-label="Más información sobre ' . esc($p['nombre']) . '" title="Más información">' . tienda_icon('info') . '</button>';
    $h .= '<button type="button" class="t-btn t-btn--ghost t-btn--icon" data-add-cart="' . $id . '" aria-label="Añadir ' . esc($p['nombre']) . ' al carrito" title="Añadir al carrito">' . tienda_icon('cart') . '</button>';
    if ($con_comprar) $h .= '<a class="t-btn t-btn--buy" href="/tienda/comprar/' . $id . '" data-buy="' . $id . '">Comprar</a>';
    return $h . '</div>';
}

function t_es_editable(array $p): bool
{
    return !in_array($p['tipo'] ?? '', tienda_tipos_cantidad_unica(), true);
}

// ── Cantidades fijas (llaves): ×1, ×5, ×10 ─────────────────────────────────
// Al elegir un pack se muestra, bajo el precio, el mensaje que el admin haya escrito para ese pack
// (productos.packs_mensajes). Sin mensaje = no se enseña nada. No hay etiquetas fijas tipo «Recomendado».
function t_cantidad(array $p): string
{
    $packs   = tienda_packs_parse($p['packs'] ?? null);
    $fijas   = tienda_cantidades_permitidas($p['packs'] ?? null);
    if (!$packs || !t_es_editable($p)) return '';
    $raw     = implode(',', array_map(fn($x) => $x[0] . ':' . $x[1], $packs));
    $msgs    = tienda_packs_mensajes($p['packs_mensajes'] ?? null, $p['packs'] ?? null);
    $h  = '<div class="t-qty" data-precio="' . number_format((float) $p['precio'], 2, '.', '') . '" data-packs="' . esc($raw) . '">';
    $h .= '<div class="t-qty-chips" role="group" aria-label="Cantidad">';
    foreach ($fijas as $k => $n) {
        $h .= '<button type="button" class="t-chip' . ($k === 0 ? ' is-on' : '') . '" data-q="' . $n . '" aria-pressed="' . ($k === 0 ? 'true' : 'false') . '">'
            . '<b>×' . $n . '</b></button>';
    }
    $h .= '</div>';
    $h .= '<div class="t-qty-total"><span class="t-qty-old" hidden></span><strong class="t-qty-now"></strong></div>';
    foreach ($msgs as $n => $html) {
        $h .= '<div class="t-qty-msg" data-msg-for="' . (int) $n . '" hidden>' . $html . '</div>';
    }
    return $h . '</div>';
}

// ── Tarjeta de producto ─────────────────────────────────────────────────────
function t_card(array $p): string
{
    $qty = t_cantidad($p);
    $h  = '<article class="t-card' . ($qty ? ' t-card--qty' : '') . '" data-id="' . (int) $p['id'] . '"' . t_estilo($p) . '>';
    $h .= t_tag($p);
    $h .= '<div class="t-card-media"><span class="t-glow"></span>' . tienda_thumb_html($p, 't-card-img') . '</div>';
    $h .= '<h3 class="t-card-name">' . esc($p['nombre']) . '</h3>';
    $h .= t_perks($p);
    $h .= $qty;
    $h .= '<div class="t-card-foot">' . ($qty ? '' : t_precio($p)) . t_acciones($p) . '</div>';
    return $h . '</article>';
}

// ── Oferta exclusiva (caja grande del inicio) ───────────────────────────────
function t_oferta(array $p): string
{
    $titulo = trim((string) ($p['oferta_titulo'] ?? '')) ?: 'Oferta exclusiva';
    $h  = '<article class="t-offer" data-id="' . (int) $p['id'] . '"' . t_estilo($p) . '>';
    $h .= t_tag($p);
    $h .= '<div class="t-offer-media"><span class="t-glow"></span>' . tienda_thumb_html($p, 't-offer-img') . '</div>';
    $h .= '<div class="t-offer-body"><p class="t-offer-kicker">' . tienda_icon('flame') . esc($titulo) . '</p>';
    $h .= '<h3 class="t-offer-name">' . esc($p['nombre']) . '</h3>';
    $h .= t_perks($p, 3);
    $h .= '<div class="t-offer-foot">' . t_precio($p) . t_acciones($p) . '</div></div>';
    return $h . '</article>';
}

// ── Tabla de rangos ─────────────────────────────────────────────────────────
function t_rango_col(string $slug, array $rango, ?array $p, ?array $base, string $corto): string
{
    $est = ' style="--pc:' . esc($rango['color']) . ';--pt:' . esc($rango['tint']) . ';--pk:' . esc(tienda_tinta($rango['color'])) . '"';
    $h  = '<article class="t-rank"' . $est . '>';
    $h .= '<div class="t-rank-top"><span class="t-glow"></span>' . ($p ? t_tag($p) : '')
        . '<div class="t-rank-media">' . tienda_thumb_html(['grupo' => $slug, 'icono_clave' => 'crown'], 't-rank-img') . '</div></div>';
    $h .= '<h3 class="t-rank-name">' . esc($rango['label']) . '</h3>';
    if (!$p) {
        return $h . '<p class="t-rank-na">No disponible en esta modalidad.</p></article>';
    }
    // En Advanced permanente «Para siempre» va justo al lado del precio; en el resto, debajo
    $al_lado = ($slug === 'advanced' && ($p['modalidad'] ?? '') === 'permanente');
    $h .= t_precio($p, $corto, $al_lado);
    $v = $p;
    if (empty(tienda_ventajas($p['ventajas'] ?? null)) && $base) $v['ventajas'] = $base['ventajas'];
    $h .= t_perks($v, 8);
    $h .= '<div class="t-rank-foot">' . t_acciones($p) . '</div>';
    return $h . '</article>';
}

/** Tarjeta de ascenso: «ADVANCED → ULTRA». El nombre va siempre en UNA línea (se ajusta al ancho) para que el precio quede a la par. */
function t_ascenso_card(array $p, array $de, array $a): string
{
    $est = ' style="--pc:' . esc($a['color']) . ';--pt:' . esc($a['tint']) . ';--pk:' . esc(tienda_tinta($a['color'])) . '"';
    $h  = '<article class="t-rank t-rank--up"' . $est . '>';
    $h .= '<div class="t-rank-top"><span class="t-glow"></span>' . t_tag($p) . '<div class="t-up-media">'
        . '<span class="t-up-from" style="color:' . esc($de['tint']) . '">' . esc($de['label']) . '</span>'
        . tienda_icon('upgrade', 't-up-arrow')
        . '<span class="t-up-to">' . esc($a['label']) . '</span></div></div>';
    $h .= '<h3 class="t-rank-name t-rank-name--up">' . esc($de['label']) . ' <span class="t-up-sep">→</span> ' . esc($a['label']) . '</h3>';
    $h .= t_precio($p, 'único pago');
    $h .= '<ul class="t-perks"><li>' . tienda_icon('lock') . '<span>Necesitas <b>' . esc($de['label']) . ' permanente</b></span></li>'
        . '<li>' . tienda_icon('check') . '<span>Pasas a <b>' . esc($a['label']) . ' permanente</b></span></li></ul>';
    $h .= '<div class="t-rank-foot">' . t_acciones($p) . '</div>';
    return $h . '</article>';
}

/** Caja grande de Supreme: escaparate + tabla de duraciones (1 mes, 3 meses, 6 meses, 1 año, permanente). */
function t_supreme(array $porModalidad): string
{
    $s    = tienda_rango_supreme();
    $dur  = tienda_supreme_duraciones();
    $req  = tienda_rangos_todos()[$s['requiere']] ?? 'Infinity';
    $ref  = reset($porModalidad);
    $est  = ' style="--pc:' . esc($s['color']) . ';--pt:' . esc($s['tint']) . ';--pk:' . esc(tienda_tinta($s['color'])) . '"';

    // «Mejor precio»: la duración con menor precio por mes
    $mejor = null; $mejorPm = INF;
    foreach ($dur as $k => $d) {
        if ($d['meses'] > 0 && isset($porModalidad[$k])) {
            $pm = (float) $porModalidad[$k]['precio'] / $d['meses'];
            if ($pm < $mejorPm) { $mejorPm = $pm; $mejor = $k; }
        }
    }

    $h  = '<section class="t-supreme"' . $est . ' aria-labelledby="supremeTitle">';
    $h .= '<div class="t-supreme-hero"><span class="t-glow t-glow--xl"></span>'
        . '<div class="t-supreme-media">' . tienda_thumb_html(['grupo' => 'supreme', 'icono_clave' => 'crown'], 't-supreme-img') . '</div>'
        . '<div class="t-supreme-intro"><p class="t-kicker">El rango definitivo</p>'
        . '<h2 id="supremeTitle" class="t-supreme-name">Supreme</h2>'
        . '<p class="t-req">' . tienda_icon('lock') . ' Requiere <strong>' . esc($req) . ' permanente</strong> en tu nick</p>';
    $vent = tienda_ventajas($ref['ventajas'] ?? null, 8);
    if ($vent) {
        $h .= '<ul class="t-perks t-perks--cols">';
        foreach ($vent as $x) $h .= '<li>' . tienda_icon('check') . '<span>' . esc($x) . '</span></li>';
        $h .= '</ul>';
    }
    $h .= '</div></div>';

    $h .= '<div class="t-sup-table" role="list">';
    foreach ($dur as $k => $d) {
        if (!isset($porModalidad[$k])) continue;
        $p  = $porModalidad[$k];
        $pm = $d['meses'] > 0 ? tienda_eur((float) $p['precio'] / $d['meses']) . ' / mes' : 'Pago único';
        $h .= '<div class="t-sup-cell' . ($k === $mejor ? ' is-best' : '') . '" role="listitem">';
        if ($k === $mejor) $h .= '<span class="t-sup-ribbon">Mejor precio</span>';
        $h .= '<h3 class="t-sup-dur">' . esc($d['label']) . '</h3>' . t_tag($p) . t_precio($p)
            . '<p class="t-sup-pm">' . esc($pm) . '</p>' . t_acciones($p) . '</div>';
    }
    $h .= '</div>';
    return $h . '</section>';
}


// ── Cuadro destacado del inicio (sustituye a compras recientes / MVP / más vendidos) ──
function t_cuadro_inicio(?array $c): string
{
    if (!$c) return '';
    $h  = '<section class="t-spot" aria-labelledby="spotTitle"><span class="t-spot-glow"></span>';
    $h .= '<span class="t-spot-ic">' . tienda_icon('megaphone') . '</span><div class="t-spot-body">';
    if ($c['etiqueta'] !== '') $h .= '<p class="t-kicker t-spot-kicker">' . esc($c['etiqueta']) . '</p>';
    if ($c['titulo']   !== '') $h .= '<h2 id="spotTitle" class="t-spot-title">' . esc($c['titulo']) . '</h2>';
    if ($c['texto']    !== '') $h .= '<div class="t-spot-text">' . $c['texto'] . '</div>';
    $h .= '</div>';
    if ($c['btn_texto'] !== '' && $c['btn_url']) {
        $ext = preg_match('#^https?://#i', $c['btn_url']) ? ' target="_blank" rel="noopener"' : '';
        $h .= '<a class="t-btn t-btn--buy t-spot-btn" href="' . esc($c['btn_url']) . '"' . $ext . '>' . esc($c['btn_texto']) . '</a>';
    }
    return $h . '</section>';
}

// ── Cartel «Únete al Discord» (final de la tienda) ──────────────────────────
// La imagen grande animada es opcional: basta con dejar el archivo en /public/img/tienda/ con uno de estos
// nombres y aparece sola: discord-banner.gif · .webp · .png · .jpg  (si no existe se ve el cartel sin imagen).
function t_discord_cartel(string $url): string
{
    $img = null;
    foreach (['gif', 'webp', 'png', 'jpg'] as $ext) {
        if ($img = tienda_media_url('discord-banner.' . $ext)) break;
    }
    $h  = '<section class="t-discord" aria-labelledby="discordTitle"><span class="t-spot-glow"></span>';
    $h .= '<div class="t-discord-body">';
    $h .= '<p class="t-discord-live" id="dcLive" hidden><span class="t-discord-dot"></span><b id="dcCount">0</b> conectados</p>';
    $h .= '<p class="t-kicker t-kicker--v">Discord</p>';
    $h .= '<h2 id="discordTitle" class="t-discord-title">Únete al Discord</h2>';
    $h .= '<p class="t-discord-text">Conecta con la comunidad de FunGameMC. Soporte rápido, sorteos exclusivos, eventos especiales y toda la info del servidor en un solo sitio.</p>';
    $h .= '<a class="t-btn t-btn--buy t-discord-btn" href="' . esc($url) . '" target="_blank" rel="noopener">' . tienda_icon('users') . ' Entrar al Discord</a>';
    $h .= '</div>';
    $h .= $img
        ? '<div class="t-discord-media"><img src="' . esc($img) . '" alt="" loading="lazy"></div>'
        : '<div class="t-discord-media t-discord-deco" aria-hidden="true">' . tienda_icon('users') . '</div>';
    return $h . '</section>';
}
