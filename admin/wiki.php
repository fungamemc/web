<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../core/busqueda.php';
require_once __DIR__ . '/../core/sanear_html.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['role'] !== 'admin') {
    header("Location: /admin_login.php"); exit;
}
$stmt_auth = $conn->prepare("SELECT current_session_id FROM users WHERE id = :id");
$stmt_auth->execute(['id' => $_SESSION['user_id']]);
$auth_db = $stmt_auth->fetch();
if (!$auth_db || $auth_db['current_session_id'] !== session_id()) {
    session_destroy(); header("Location: /admin_login.php"); exit;
}
require_once __DIR__ . '/../core/admin_log.php';
admin_log_post($conn, 'wiki');

$error = $success = '';
$form_err = null;   // lo tecleado si el guardado falla

// ── Categorías disponibles (deben coincidir con la wiki pública) ──────────────
$categorias = [
    'Información General',
    'Comandos Útiles',
    'Crafteos Custom',
    'Items Especiales',
    'Rangos y Beneficios',
    'Eventos del Servidor',
    'Sistemas y Mecánicas',
    'Guías y Tutoriales',
];

// ── Acciones POST ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $accion = $_POST['accion'] ?? '';

    try {
        // Guardar (crear o editar)
        if ($accion === 'guardar') {
            $id           = (int)($_POST['articulo_id'] ?? 0);
            $titulo       = trim($_POST['titulo']    ?? '');
            $subtitulo    = trim($_POST['subtitulo'] ?? '');
            $contenido_raw = $_POST['contenido'] ?? '';   // Permitimos HTML básico
            $categoria    = trim($_POST['categoria'] ?? '');
            $autor_id     = (int)$_SESSION['user_id'];

            // Estado en el que se guarda: lo decide el botón pulsado. Si no llega (formulario antiguo
            // en caché) se conserva el que tenía, o borrador si es nuevo: nunca se publica "sin querer".
            $estado_previo = null;
            if ($id) {
                $q = $conn->prepare("SELECT estado FROM wiki_articles WHERE id = ?");
                $q->execute([$id]);
                $estado_previo = $q->fetchColumn() ?: null;
            }
            $guardar_como = $_POST['guardar_como'] ?? '';
            if (!in_array($guardar_como, ['publicado', 'borrador'], true)) {
                $guardar_como = $estado_previo ?: 'borrador';
            }

            // Lo tecleado, para no perderlo si algo falla
            $form_err = ['titulo' => $titulo, 'categoria' => $categoria, 'subtitulo' => $subtitulo, 'contenido' => $contenido_raw];

            if (!$titulo)    throw new Exception("El título es obligatorio.");
            if (!$categoria || !in_array($categoria, $categorias, true)) throw new Exception("Selecciona una categoría.");

            // Se guarda ya saneado (lista blanca): sin scripts, formularios, onclick="", javascript:…
            $contenido = sanear_html($contenido_raw);

            if ($guardar_como === 'publicado' && trim(strip_tags($contenido, '<img>')) === '') {
                throw new Exception("No puedes publicar un artículo sin contenido. Guárdalo como borrador si todavía lo estás escribiendo.");
            }

            // El subtítulo se guarda como primer párrafo del contenido (la tabla no tiene columna propia)
            $contenido_final = $subtitulo
                ? '<p class="wiki-subtitle-stored">' . htmlspecialchars($subtitulo) . '</p>' . "\n" . $contenido
                : $contenido;

            if ($id) {
                $conn->prepare("UPDATE wiki_articles SET titulo=?, contenido=?, categoria=?, estado=?, autor_id=? WHERE id=?")
                     ->execute([$titulo, $contenido_final, $categoria, $guardar_como, $autor_id, $id]);
            } else {
                $conn->prepare("INSERT INTO wiki_articles (titulo, contenido, categoria, estado, autor_id) VALUES (?,?,?,?,?)")
                     ->execute([$titulo, $contenido_final, $categoria, $guardar_como, $autor_id]);
            }

            if ($guardar_como === 'borrador') {
                $success = ($estado_previo === 'publicado')
                    ? "El artículo vuelve a ser un borrador y ya no aparece en la wiki pública."
                    : "Borrador guardado. No es visible para el público.";
            } else {
                $success = ($estado_previo === 'publicado') ? "Artículo actualizado correctamente." : "¡Artículo publicado!";
            }
        }

        // Eliminar
        elseif ($accion === 'eliminar') {
            $id = (int)($_POST['articulo_id'] ?? 0);
            $conn->prepare("DELETE FROM wiki_articles WHERE id=?")->execute([$id]);
            $success = "Artículo eliminado.";
        }

    } catch (Exception $e) {
        $error = $e->getMessage();
    }

    if (!$error) {
        $conservar = array_filter(array_intersect_key($_GET, array_flip(['q', 'cat', 'estado'])), fn($v) => is_string($v) && $v !== '');
        header("Location: wiki.php?" . http_build_query($conservar + ['msg' => $success])); exit;
    }
}

// Mensaje que llega tras guardar/eliminar (se escapa al pintarlo)
if (isset($_GET['msg']) && is_string($_GET['msg'])) $success = mb_substr($_GET['msg'], 0, 300);

// ── Cargar artículos ──────────────────────────────────────────────────────────
$filtro_cat = trim($_GET['cat'] ?? '');
$f_est      = in_array($_GET['estado'] ?? '', ['publicado', 'borrador'], true) ? $_GET['estado'] : 'todos';

$todos_art = $conn->query("SELECT wa.*, u.username AS autor FROM wiki_articles wa LEFT JOIN users u ON u.id = wa.autor_id ORDER BY wa.categoria ASC, wa.updated_at DESC")->fetchAll();

$total = count($todos_art);   // sin filtrar: para distinguir "no hay nada" de "nada coincide"

// Buscador por palabras del título. Los contadores de las pestañas reflejan la búsqueda y la
// categoría, pero no la pestaña elegida, para que "Borradores 2" signifique 2 resultados de verdad.
$q        = texto_busqueda();
$palabras = palabras_busqueda($q);
$candidatos = array_values(array_filter($todos_art, fn($a) =>
    ($filtro_cat === '' || $a['categoria'] === $filtro_cat) &&
    titulo_coincide($a['titulo'], $palabras)
));

$conteo_est = ['todos' => count($candidatos), 'publicado' => 0, 'borrador' => 0];
foreach ($candidatos as $a) { if (isset($conteo_est[$a['estado']])) $conteo_est[$a['estado']]++; }

$articulos = array_values(array_filter($candidatos, fn($a) => $f_est === 'todos' || $a['estado'] === $f_est));

/** URL de la lista conservando los filtros; $cambios sobrescribe alguno ('' lo quita) */
function wiki_admin_url(array $cambios = []): string {
    global $filtro_cat, $f_est, $q;
    $p = array_merge(['q' => $q, 'cat' => $filtro_cat, 'estado' => $f_est === 'todos' ? '' : $f_est], $cambios);
    $p = array_filter($p, fn($v) => $v !== '');
    return 'wiki.php' . ($p ? '?' . http_build_query($p) : '');
}

/** Mismo identificador de ancla que usa la wiki pública (para enlazar a un artículo) */
function wikiSlug(int $id, string $titulo): string {
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-',
        iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo)), '-'));
    return 'art-' . $id . '-' . $slug;
}

// ── Artículo a editar ─────────────────────────────────────────────────────────
$editar = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM wiki_articles WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editar = $stmt->fetch();
}

// Extraer subtítulo del contenido almacenado
function extraerSubtitulo(string $contenido): array {
    if (preg_match('#^<p class="wiki-subtitle-stored">(.*?)</p>\s*#s', $contenido, $m)) {
        return [
            'subtitulo' => html_entity_decode($m[1], ENT_QUOTES),
            'contenido' => preg_replace('#^<p class="wiki-subtitle-stored">.*?</p>\s*#s', '', $contenido),
        ];
    }
    return ['subtitulo' => '', 'contenido' => $contenido];
}

$edit_sub = $edit_cont = '';
if ($editar) {
    $parsed    = extraerSubtitulo($editar['contenido']);
    $edit_sub  = $parsed['subtitulo'];
    $edit_cont = $parsed['contenido'];
}
// Valores que pinta el formulario: lo tecleado si falló el guardado, o lo guardado en BD
$fv = ['titulo' => $editar['titulo'] ?? '', 'categoria' => $editar['categoria'] ?? '', 'subtitulo' => $edit_sub, 'contenido' => $edit_cont];
if ($form_err) {
    $fv = $form_err;
    $edit_sub  = $form_err['subtitulo'];
    $edit_cont = $form_err['contenido'];
}

// Agrupar por categoría, en el mismo orden que la wiki pública (no alfabético)
$por_categoria = [];
foreach ($categorias as $c) {
    foreach ($articulos as $a) { if ($a['categoria'] === $c) $por_categoria[$c][] = $a; }
}
foreach ($articulos as $a) {   // por si quedara algún artículo con una categoría que ya no existe
    if (!in_array($a['categoria'], $categorias, true)) $por_categoria[$a['categoria'] ?: 'Sin categoría'][] = $a;
}

// Icono y color de cada sección (mismos iconos que la wiki pública)
$cat_estilo = [
    'Información General'  => ['📋', '#38bdf8'],
    'Comandos Útiles'      => ['⌨️', '#a78bfa'],
    'Crafteos Custom'      => ['🔨', '#f59e0b'],
    'Items Especiales'     => ['✨', '#ec4899'],
    'Rangos y Beneficios'  => ['👑', '#eab308'],
    'Eventos del Servidor' => ['🎉', '#22c55e'],
    'Sistemas y Mecánicas' => ['⚙️', '#94a3b8'],
    'Guías y Tutoriales'   => ['📖', '#14b8a6'],
];

// ¿Formulario (crear/editar) o lista? Igual que en Noticias: el formulario solo aparece al pedirlo
$modo_form = $editar || (($_GET['action'] ?? '') === 'create') || $form_err;

$page_title   = "Wiki — Admin";
$extra_css    = ['admin', 'pages/admin-wiki'];
$current_page = 'wiki';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-3">
<div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>
    <main class="admin-content">

        <div class="admin-header">
            <h1>📖 Gestión de la Wiki</h1>
            <div class="wk-header-right">
                <span class="wk-total"><?= $total ?> artículo<?= $total !== 1 ? 's' : '' ?> en total</span>
                <?php if (!$modo_form): ?>
                    <a href="<?= esc(wiki_admin_url(['action' => 'create'])) ?>" class="wk-btn-nuevo">+ Nuevo Artículo</a>
                <?php else: ?>
                    <a href="<?= esc(wiki_admin_url()) ?>" class="wk-btn-volver">← Lista</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($success): ?><div class="wk-aviso wk-aviso--ok"><?= esc($success) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="wk-aviso wk-aviso--err"><?= esc($error) ?></div><?php endif; ?>

        <?php if ($modo_form): ?>
        <!-- ═══ FORMULARIO (crear / editar) ═══ -->
        <div class="admin-panel-section" id="form-wiki">
            <h2 class="wk-form-title">
                <?= $editar ? '✏️ Editando: <em>' . esc($editar['titulo']) . '</em>' : '➕ Nuevo artículo' ?>
            </h2>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="articulo_id" value="<?= $editar ? (int)$editar['id'] : 0 ?>">

                <div class="wk-form-grid">

                    <div class="wk-field">
                        <label>Título *</label>
                        <input type="text" name="titulo" class="wk-input" required
                               value="<?= esc($fv['titulo']) ?>"
                               placeholder="Ej: Comandos de Economía">
                    </div>

                    <div class="wk-field">
                        <label>Categoría *</label>
                        <select name="categoria" class="wk-input" required>
                            <option value="">— Selecciona una —</option>
                            <?php foreach ($categorias as $cat): ?>
                            <option value="<?= esc($cat) ?>" <?= $fv['categoria'] === $cat ? 'selected' : '' ?>>
                                <?= esc($cat) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="wk-field wk-full">
                        <label>Subtítulo <small class="wk-opc">(opcional, se muestra en gris bajo el título)</small></label>
                        <input type="text" name="subtitulo" class="wk-input"
                               value="<?= esc($edit_sub) ?>"
                               placeholder="Ej: Lista completa de comandos disponibles para todos los jugadores">
                    </div>

                    <div class="wk-field wk-full">
                        <label>Contenido <small class="wk-opc">(obligatorio para publicar; en un borrador puede estar vacío)</small></label>
                        <textarea name="contenido" class="wk-input wk-textarea"
                                  placeholder="Puedes usar HTML básico: <p>, <ul><li>, <strong>, <code>, <span class=&quot;command&quot;>/comando</span>, etc."><?= esc($edit_cont) ?></textarea>
                        <p class="wk-hint">
                            Etiquetas permitidas: <code>&lt;p&gt;</code> <code>&lt;br&gt;</code> <code>&lt;strong&gt;</code> <code>&lt;em&gt;</code>
                            <code>&lt;ul&gt;&lt;li&gt;</code> <code>&lt;ol&gt;&lt;li&gt;</code> <code>&lt;h3&gt;</code> <code>&lt;code&gt;</code> <code>&lt;pre&gt;</code> <code>&lt;a&gt;</code> <code>&lt;img&gt;</code> —
                            Para comandos usa: <code>&lt;span class="command"&gt;/spawn&lt;/span&gt;</code>
                        <br>Los scripts, formularios, iframes y atributos como <code>onclick</code> se eliminan automáticamente al guardar.</p>
                    </div>
                </div>

                <?php $es_pub = $editar && ($editar['estado'] ?? '') === 'publicado'; ?>
                <?php /* Botón por defecto (Enter en un campo): siempre la opción segura, nunca publica un borrador */ ?>
                <button type="submit" name="guardar_como" value="<?= $es_pub ? 'publicado' : 'borrador' ?>" class="est-hidden-default" tabindex="-1" aria-hidden="true">Guardar</button>
                <div class="est-actions admin-wiki-s1">
                    <?php if ($es_pub): ?>
                        <button type="submit" name="guardar_como" value="borrador" class="est-btn est-btn--draft"
                                onclick="return confirm('El artículo desaparecerá de la wiki pública y volverá a ser un borrador. ¿Continuar?')">📥 Pasar a borrador</button>
                        <button type="submit" name="guardar_como" value="publicado" class="est-btn est-btn--publish">💾 Guardar cambios</button>
                    <?php else: ?>
                        <button type="submit" name="guardar_como" value="borrador" class="est-btn est-btn--draft">📝 Guardar borrador</button>
                        <button type="submit" name="guardar_como" value="publicado" class="est-btn est-btn--publish">🚀 Publicar<?= $editar ? '' : ' artículo' ?></button>
                    <?php endif; ?>
                    <a href="<?= esc(wiki_admin_url()) ?>" class="wk-btn-sec">✖ Cancelar</a>
                    <a href="/wiki.php" target="_blank" rel="noopener" class="wk-link-publica">Ver wiki pública →</a>
                </div>
                <?php if (!$es_pub): ?><p class="wk-hint admin-wiki-s2">Un borrador no aparece en la wiki pública ni en el sitemap. Puedes revisarlo con «Vista previa» desde la lista.</p><?php endif; ?>
            </form>
        </div>

        <?php else: ?>
        <!-- ═══ LISTA ═══ -->
        <div class="wk-filtros">
            <form method="GET" class="buscador-admin">
                <?php if ($filtro_cat !== ''): ?><input type="hidden" name="cat" value="<?= esc($filtro_cat) ?>"><?php endif; ?>
                <?php if ($f_est !== 'todos'): ?><input type="hidden" name="estado" value="<?= esc($f_est) ?>"><?php endif; ?>
                <input type="search" name="q" value="<?= esc($q) ?>" placeholder="🔍 Buscar por palabras del título…" maxlength="100" aria-label="Buscar por título">
                <button type="submit">Buscar</button>
                <?php if ($filtro_cat || $f_est !== 'todos' || $q !== ''): ?>
                    <a href="wiki.php" class="buscador-limpiar">✕ Quitar filtros</a>
                <?php endif; ?>
            </form>
            <?php if ($q !== ''): ?>
                <p class="buscador-resumen"><?= (int)$conteo_est['todos'] ?> resultado(s) para «<?= esc($q) ?>» entre <?= (int)$total ?> artículos</p>
            <?php endif; ?>

            <div class="est-tabs">
                <?php foreach (['todos' => 'Todos', 'publicado' => '✅ Publicados', 'borrador' => '📝 Borradores'] as $k => $lbl): ?>
                    <a class="est-tab<?= $f_est === $k ? ' is-active' : '' ?>" href="<?= esc(wiki_admin_url(['estado' => $k === 'todos' ? '' : $k])) ?>">
                        <?= $lbl ?> <span class="est-tab-n"><?= (int)$conteo_est[$k] ?></span></a>
                <?php endforeach; ?>
            </div>

            <div class="wk-cat-filter">
                <a href="<?= esc(wiki_admin_url(['cat' => ''])) ?>" class="wk-cat-chip <?= !$filtro_cat ? 'active' : '' ?>">Todas las secciones</a>
                <?php foreach ($categorias as $cat): ?>
                <a href="<?= esc(wiki_admin_url(['cat' => $cat])) ?>" class="wk-cat-chip <?= $filtro_cat === $cat ? 'active' : '' ?>">
                    <?= esc(($cat_estilo[$cat][0] ?? '') . ' ' . $cat) ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (empty($articulos)): ?>
            <div class="admin-panel-section wk-vacio">
                <p class="wk-vacio-ico">📝</p>
                <p><?= $total ? 'Ningún artículo coincide con los filtros.' : 'No hay artículos todavía. ¡Crea el primero!' ?></p>
            </div>
        <?php else: ?>
            <div class="wk-secciones">
            <?php foreach ($por_categoria as $cat => $arts):
                [$icono, $color] = $cat_estilo[$cat] ?? ['📄', '#64748b'];
            ?>
            <section class="wk-sec" style="--sec: <?= esc($color) ?>">
                <header class="wk-sec-head">
                    <span class="wk-sec-icon"><?= $icono ?></span>
                    <h3><?= esc($cat) ?></h3>
                    <span class="wk-sec-count"><?= count($arts) ?> artículo<?= count($arts) !== 1 ? 's' : '' ?></span>
                </header>

                <div class="wk-sec-body">
                <?php foreach ($arts as $a):
                    $parsed       = extraerSubtitulo($a['contenido']);
                    $preview_sub  = $parsed['subtitulo'];
                    $preview_body = trim(strip_tags($parsed['contenido']));
                    $preview_body = mb_strlen($preview_body) > 160 ? mb_substr($preview_body, 0, 160) . '…' : $preview_body;
                    $es_borrador  = $a['estado'] === 'borrador';
                    $slug         = wikiSlug((int)$a['id'], $a['titulo']);
                ?>
                <article class="wk-art <?= $es_borrador ? 'wk-art--borrador' : 'wk-art--publicado' ?>">
                    <div class="wk-art-main">
                        <div class="wk-art-top">
                            <h4 class="wk-art-title"><?= esc($a['titulo']) ?></h4>
                            <span class="est-badge <?= $es_borrador ? 'est-badge--draft' : 'est-badge--pub' ?>"><?= $es_borrador ? '📝 Borrador' : 'Publicado' ?></span>
                        </div>
                        <?php if ($preview_sub): ?><p class="wk-art-sub"><?= esc($preview_sub) ?></p><?php endif; ?>
                        <?php if ($preview_body): ?><p class="wk-art-body"><?= esc($preview_body) ?></p>
                        <?php else: ?><p class="wk-art-body wk-art-body--vacio">Sin contenido todavía</p><?php endif; ?>
                        <div class="wk-art-meta">
                            <span>#<?= (int)$a['id'] ?></span>
                            <span>Editado <?= date('d/m/Y H:i', strtotime($a['updated_at'])) ?></span>
                            <?php if ($a['autor']): ?><span>por <?= esc($a['autor']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="wk-art-actions">
                        <a href="<?= esc(wiki_admin_url(['edit' => (string)(int)$a['id']])) ?>" class="wk-btn-edit">✏️ Editar</a>
                        <?php if ($es_borrador): ?>
                            <a href="/wiki.php?preview=1#<?= esc($slug) ?>" target="_blank" rel="noopener" class="wk-btn-sec">👁 Vista previa</a>
                        <?php else: ?>
                            <a href="/wiki.php#<?= esc($slug) ?>" target="_blank" rel="noopener" class="wk-btn-sec">Ver</a>
                        <?php endif; ?>
                        <form method="POST" onsubmit="return confirm(<?= esc(json_encode('¿Eliminar «' . $a['titulo'] . '»?', JSON_UNESCAPED_UNICODE)) ?>)">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="articulo_id" value="<?= (int)$a['id'] ?>">
                            <button type="submit" class="wk-btn-danger" title="Eliminar">🗑</button>
                        </form>
                    </div>
                </article>
                <?php endforeach; ?>
                </div>
            </section>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php endif; ?>

    </main>
</div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
