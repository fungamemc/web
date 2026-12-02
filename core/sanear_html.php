<?php
/**
 * core/sanear_html.php — Saneado del HTML que escriben los administradores
 * (contenido de noticias y de artículos de la wiki).
 *
 * Funciona por LISTA BLANCA: solo se conservan las etiquetas y atributos permitidos
 * más abajo; todo lo demás se elimina. Quita scripts, formularios, <svg>, <iframe>,
 * comentarios, atributos on*="" (onclick, onerror…), enlaces javascript:/data:, etc.
 *
 * Se aplica en DOS momentos:
 *   · al GUARDAR (admin/posts.php, admin/wiki.php): lo que llega a la base de datos ya va limpio;
 *   · al PINTAR (noticia.php, wiki.php): protege también el contenido que ya estaba guardado
 *     de antes y cualquier cambio hecho directamente en la base de datos.
 *
 * Es idempotente: sanear algo ya saneado devuelve lo mismo.
 */

/** Etiqueta => atributos propios permitidos (además de los globales). */
const SANEAR_ETIQUETAS = [
    'p' => [], 'br' => [], 'hr' => [], 'div' => [], 'span' => [],
    'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
    'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'del' => [], 'ins' => [],
    'small' => [], 'sub' => [], 'sup' => [], 'mark' => [], 'code' => [], 'pre' => [], 'kbd' => [],
    'blockquote' => [],
    'ul' => [], 'ol' => ['start', 'type'], 'li' => [],
    'a'   => ['href', 'target', 'rel'],
    'img' => ['src', 'alt', 'width', 'height', 'loading'],
    'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'caption' => [],
    'tr' => [], 'td' => ['colspan', 'rowspan', 'align'], 'th' => ['colspan', 'rowspan', 'align'],
    'figure' => [], 'figcaption' => [],
];

/** Atributos permitidos en cualquier etiqueta permitida. */
const SANEAR_ATRIBUTOS_GLOBALES = ['class', 'style', 'title'];

/** Etiquetas que se eliminan ENTERAS, con todo lo que llevan dentro. */
const SANEAR_ELIMINAR_CON_CONTENIDO = [
    'script', 'style', 'noscript', 'template', 'object', 'embed', 'applet', 'iframe', 'frame', 'frameset',
    'svg', 'math', 'form', 'textarea', 'select', 'option', 'button', 'input', 'link', 'meta', 'base',
    'title', 'head', 'audio', 'video', 'source', 'track', 'canvas', 'xmp', 'plaintext', 'noembed', 'noframes',
];

/** Propiedades CSS permitidas dentro de style="…" (nada de position, background-image, etc.). */
const SANEAR_CSS = [
    'color', 'background-color', 'font-weight', 'font-style', 'font-size', 'line-height',
    'text-align', 'text-decoration', 'vertical-align', 'float', 'width', 'max-width',
    'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
    'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
    'list-style-type',
];

/**
 * Valida una URL para href/src: solo http, https (y mailto/tel si $extra) o rutas relativas.
 * Devuelve la URL limpia o null si no es segura. Resiste los trucos clásicos
 * ("java\tscript:", espacios/saltos de línea, mayúsculas, entidades ya decodificadas…).
 */
function url_segura(string $url, array $esquemas = ['http', 'https']): ?string
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 2000) return null;

    // Para detectar el esquema se ignoran los caracteres de control y espacios que el navegador también ignora
    $compacta = preg_replace('/[\x00-\x20\x7F\x{00A0}\x{200B}-\x{200F}\x{2028}\x{2029}\x{FEFF}]+/u', '', $url);
    if ($compacta === null) return null;

    if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $compacta, $m)) {
        if (!in_array(strtolower($m[1]), $esquemas, true)) return null;
    }
    // Sin esquema: ruta relativa, ancla (#), consulta (?) o //dominio: se admite
    if (preg_match('/[<>"\'`\\\\]/', $url)) return null;   // comillas, ángulos, barras invertidas
    return $url;
}

/** Filtra el contenido de style="…" dejando solo declaraciones seguras. Devuelve '' si no queda nada. */
function sanear_estilo(string $css): string
{
    $limpias = [];
    foreach (explode(';', $css) as $decl) {
        if (strpos($decl, ':') === false) continue;
        [$prop, $valor] = array_map('trim', explode(':', $decl, 2));
        $prop = strtolower($prop);
        if (!in_array($prop, SANEAR_CSS, true)) continue;

        $v = strtolower($valor);
        if ($v === '' || strlen($v) > 80) continue;
        if (preg_match('/url\s*\(|expression|javascript|behavior|@|\\\\|!important/', $v)) continue;
        if (!preg_match('/^[#a-z0-9\s%.,()\-]+$/', $v)) continue;
        // Los paréntesis solo se permiten en rgb()/rgba()/hsl()/hsla() con números
        $sin_funciones = preg_replace('/(rgba?|hsla?)\([0-9\s.,%]*\)/', '', $v);
        if (strpos($sin_funciones, '(') !== false || strpos($sin_funciones, ')') !== false) continue;

        $limpias[] = $prop . ': ' . trim($valor);
    }
    return implode('; ', $limpias);
}

/** Limpia los atributos de un elemento permitido. */
function sanear_atributos(DOMElement $el, string $tag): void
{
    $propios  = SANEAR_ETIQUETAS[$tag] ?? [];
    $permitidos = array_merge(SANEAR_ATRIBUTOS_GLOBALES, $propios);

    foreach (iterator_to_array($el->attributes) as $attr) {
        $nombre = strtolower($attr->nodeName);
        $valor  = (string)$attr->nodeValue;

        if (!in_array($nombre, $permitidos, true)) { $el->removeAttribute($attr->nodeName); continue; }

        $nuevo = null;   // null = quitar el atributo
        switch ($nombre) {
            case 'class':
                $c = trim(preg_replace('/[^A-Za-z0-9 _\-]/', '', $valor));
                $nuevo = $c !== '' ? $c : null;
                break;
            case 'style':
                $c = sanear_estilo($valor);
                $nuevo = $c !== '' ? $c : null;
                break;
            case 'title':
            case 'alt':
                $nuevo = mb_substr($valor, 0, 300);
                break;
            case 'href':
                $nuevo = url_segura($valor, ['http', 'https', 'mailto', 'tel']);
                break;
            case 'src':
                $nuevo = url_segura($valor, ['http', 'https']);
                break;
            case 'width':
            case 'height':
                $nuevo = preg_match('/^\d{1,4}%?$/', trim($valor)) ? trim($valor) : null;
                break;
            case 'colspan':
            case 'rowspan':
                $nuevo = preg_match('/^\d{1,2}$/', trim($valor)) ? trim($valor) : null;
                break;
            case 'start':
                $nuevo = preg_match('/^\d{1,4}$/', trim($valor)) ? trim($valor) : null;
                break;
            case 'type':
                $nuevo = in_array($valor, ['1', 'a', 'A', 'i', 'I'], true) ? $valor : null;
                break;
            case 'align':
                $nuevo = in_array(strtolower(trim($valor)), ['left', 'right', 'center', 'justify'], true) ? strtolower(trim($valor)) : null;
                break;
            case 'loading':
                $nuevo = in_array(strtolower(trim($valor)), ['lazy', 'eager'], true) ? strtolower(trim($valor)) : null;
                break;
            case 'target':
                $nuevo = strtolower(trim($valor)) === '_blank' ? '_blank' : null;
                break;
            case 'rel':
                $nuevo = null;   // lo decidimos nosotros más abajo
                break;
        }

        if ($nuevo === null) $el->removeAttribute($attr->nodeName);
        else $el->setAttribute($attr->nodeName, $nuevo);
    }

    // Enlaces que se abren en pestaña nueva: impedir que la página destino controle esta
    if ($tag === 'a' && $el->getAttribute('target') === '_blank') {
        $el->setAttribute('rel', 'noopener noreferrer');
    }
    // Una imagen sin src válido no sirve para nada
    if ($tag === 'img' && !$el->hasAttribute('src')) {
        $el->parentNode?->removeChild($el);
    }
}

/** Recorre los hijos de $padre aplicando la lista blanca. */
function sanear_nodo(DOMNode $padre): void
{
    foreach (iterator_to_array($padre->childNodes) as $nodo) {
        if ($nodo instanceof DOMText) continue;   // el texto se serializa escapado

        if (!($nodo instanceof DOMElement)) {     // comentarios, CDATA, instrucciones de proceso…
            $padre->removeChild($nodo);
            continue;
        }

        $tag = strtolower($nodo->nodeName);

        if (in_array($tag, SANEAR_ELIMINAR_CON_CONTENIDO, true)) {
            $padre->removeChild($nodo);
            continue;
        }

        if (!array_key_exists($tag, SANEAR_ETIQUETAS)) {
            // Etiqueta desconocida e inofensiva: se quita la etiqueta pero se conserva su contenido (ya saneado)
            sanear_nodo($nodo);
            while ($nodo->firstChild) $padre->insertBefore($nodo->firstChild, $nodo);
            $padre->removeChild($nodo);
            continue;
        }

        sanear_atributos($nodo, $tag);
        if ($nodo->parentNode === null) continue;   // lo quitó sanear_atributos (img sin src)
        sanear_nodo($nodo);
    }
}

/**
 * Devuelve $html saneado, listo para imprimirse con echo.
 */
function sanear_html(?string $html): string
{
    $html = (string)$html;
    if (trim($html) === '') return '';

    // Sin la extensión DOM (poco habitual) no hay forma fiable de conservar atributos:
    // se dejan solo etiquetas de formato SIN atributos, que no pueden ejecutar nada.
    if (!class_exists('DOMDocument')) {
        $solo = strip_tags($html, '<p><br><ul><ol><li><strong><b><em><i><u><h2><h3><h4><code><pre><blockquote>');
        return preg_replace('/<(\w+)\b[^>]*>/', '<$1>', $solo) ?? '';
    }

    $previo = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $ok  = $dom->loadHTML(
        '<?xml encoding="utf-8"?><div>' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previo);

    $raiz = $ok ? $dom->getElementsByTagName('div')->item(0) : null;
    if (!$raiz) {
        return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    sanear_nodo($raiz);

    $salida = '';
    foreach ($raiz->childNodes as $hijo) {
        $salida .= $dom->saveHTML($hijo);
    }
    return trim($salida);
}
