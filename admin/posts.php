<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../core/noticias_helpers.php';
require_once __DIR__ . '/../core/busqueda.php';
require_once __DIR__ . '/../core/sanear_html.php';
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['role'] !== 'admin') {
    header("Location: /admin_login.php"); exit;
}
$s = $conn->prepare("SELECT current_session_id FROM users WHERE id=:id");
$s->execute(['id' => $_SESSION['user_id']]);
$db = $s->fetch();
if (!$db || $db['current_session_id'] !== session_id()) { session_destroy(); header("Location: /admin_login.php"); exit; }
require_once __DIR__ . '/../core/admin_log.php';
admin_log_post($conn, 'posts');

$action = $_GET['action'] ?? 'list';
$error = $success = '';
$form_err = null;   // lo tecleado, para no perderlo si el guardado falla

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['action'] ?? '';

    if ($act === 'save') {
        $id        = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $titulo    = trim($_POST['titulo']    ?? '');
        $subtitulo = trim($_POST['subtitulo'] ?? '');
        $imagen    = trim($_POST['imagen']    ?? '');
        $contenido_raw = $_POST['contenido']  ?? '';
        // Se guarda ya saneado (lista blanca): sin scripts, formularios, onclick="", javascript:…
        $contenido = sanear_html($contenido_raw);
        $destacado = isset($_POST['destacado']) ? 1 : 0;

        // Estado en el que se guarda: lo decide el botón pulsado. Si no llega (formulario
        // antiguo en caché), se conserva el que tenía, o borrador si es nueva: nunca se publica "sin querer".
        $estado_previo = null;
        if ($id) {
            $q = $conn->prepare("SELECT estado FROM posts WHERE id=?");
            $q->execute([$id]);
            $estado_previo = $q->fetchColumn() ?: null;
        }
        $guardar_como = $_POST['guardar_como'] ?? '';
        if (!in_array($guardar_como, ['publicado', 'borrador'], true)) {
            $guardar_como = $estado_previo ?: 'borrador';
        }

        $form_err = ['titulo' => $titulo, 'subtitulo' => $subtitulo, 'imagen' => $imagen,
                     'contenido' => $contenido_raw, 'destacado' => $destacado];   // lo tecleado, para no perderlo si falla

        if ($titulo === '') {
            $error = "El título es obligatorio.";
        } elseif ($imagen !== '' && url_segura($imagen) === null) {
            $error = "La imagen de portada debe ser una dirección http(s):// o una ruta del sitio que empiece por /.";
        } elseif ($guardar_como === 'publicado' && trim(strip_tags($contenido, '<img>')) === '') {
            $error = "No puedes publicar una noticia sin contenido. Guárdala como borrador si todavía la estás escribiendo.";
        } else {
            try {
                if ($id) {
                    $sets   = "titulo=?,subtitulo=?,imagen=?,contenido=?,estado=?,destacado=?";
                    // Al publicar un borrador, la fecha de la noticia pasa a ser la de publicación
                    // (el orden y la fecha pública salen de created_at)
                    if ($estado_previo === 'borrador' && $guardar_como === 'publicado') $sets .= ",created_at=NOW()";
                    $conn->prepare("UPDATE posts SET $sets WHERE id=?")
                         ->execute([$titulo,$subtitulo,$imagen,$contenido,$guardar_como,$destacado,$id]);
                } else {
                    $conn->prepare("INSERT INTO posts (titulo,subtitulo,imagen,contenido,estado,destacado) VALUES (?,?,?,?,?,?)")
                         ->execute([$titulo,$subtitulo,$imagen,$contenido,$guardar_como,$destacado]);
                }
                if ($guardar_como === 'borrador') {
                    $success = ($estado_previo === 'publicado') ? "La noticia vuelve a ser un borrador y ya no es pública." : "Borrador guardado. No es visible para el público.";
                } else {
                    $success = ($estado_previo === 'publicado') ? "Cambios guardados." : "¡Noticia publicada!";
                }
                $action    = 'list';
                $form_err  = null;
            } catch (PDOException $e) {
                $error = "Error BD: " . $e->getMessage();
            }
        }
    } elseif ($act === 'delete') {
        try {
            $conn->prepare("DELETE FROM posts WHERE id=?")->execute([(int)$_POST['id']]);
            $success = "Publicación eliminada.";
        } catch (PDOException $e) {
            $error = "Error al eliminar: " . $e->getMessage();
        }
        $action = 'list';
    }
}

$post_edit = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $s = $conn->prepare("SELECT * FROM posts WHERE id=?");
    $s->execute([(int)$_GET['id']]);
    $post_edit = $s->fetch();
    if (!$post_edit) $action = 'list';
}
// Valores que pinta el formulario: lo tecleado si falló el guardado, o lo guardado en BD
$pf = array_merge($post_edit ?: [], $form_err ?: []);

try { $posts = $conn->query("SELECT * FROM posts ORDER BY created_at DESC")->fetchAll(); }
catch (PDOException $e) { $posts = []; $error = "Error cargando posts."; }

$total_posts = count($posts);   // sin filtrar: para distinguir "no hay nada" de "nada coincide"

// Buscador por palabras del título. Los contadores de las pestañas reflejan la búsqueda,
// pero no la pestaña elegida, para que "Borradores 2" signifique 2 resultados de verdad.
$q        = texto_busqueda();
$palabras = palabras_busqueda($q);
if ($palabras) $posts = array_values(array_filter($posts, fn($p) => titulo_coincide($p['titulo'], $palabras)));

$conteo_est = ['todos' => count($posts), 'publicado' => 0, 'borrador' => 0];
foreach ($posts as $p) { if (isset($conteo_est[$p['estado']])) $conteo_est[$p['estado']]++; }
$f_est = in_array($_GET['estado'] ?? '', ['publicado', 'borrador'], true) ? $_GET['estado'] : 'todos';
if ($f_est !== 'todos') $posts = array_values(array_filter($posts, fn($p) => $p['estado'] === $f_est));

/** URL de la lista conservando búsqueda y pestaña; $cambios sobrescribe alguno ('' lo quita) */
function posts_admin_url(array $cambios = []): string {
    global $q, $f_est;
    $p = array_merge(['q' => $q, 'estado' => $f_est === 'todos' ? '' : $f_est], $cambios);
    $p = array_filter($p, fn($v) => $v !== '');
    return '?' . http_build_query($p);
}

$page_title   = "Gestión de Noticias";
$extra_css    = ['admin', 'pages/admin-posts'];
$current_page = 'posts';
include __DIR__ . '/../includes/header.php';
?>
<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">
            <div class="admin-header">
                <h1>📰 Gestión de Noticias</h1>
                <?php if ($action === 'list'): ?>
                    <a href="?action=create" class="admin-posts-s1">+ Nueva Publicación</a>
                <?php else: ?>
                    <a href="?action=list" class="admin-posts-s2">← Lista</a>
                <?php endif; ?>
            </div>

            <?php if ($success): ?><div class="admin-posts-s3"><?= esc($success) ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="admin-posts-s4"><?= esc($error) ?></div><?php endif; ?>

            <?php if ($action === 'list'): ?>
            <form method="GET" class="buscador-admin">
                <?php if ($f_est !== 'todos'): ?><input type="hidden" name="estado" value="<?= esc($f_est) ?>"><?php endif; ?>
                <input type="search" name="q" value="<?= esc($q) ?>" placeholder="🔍 Buscar por palabras del título…" maxlength="100" aria-label="Buscar por título">
                <button type="submit">Buscar</button>
                <?php if ($q !== ''): ?><a href="<?= esc(posts_admin_url(['q' => ''])) ?>" class="buscador-limpiar">✕ Limpiar</a><?php endif; ?>
            </form>
            <?php if ($q !== ''): ?>
                <p class="buscador-resumen"><?= (int)$conteo_est['todos'] ?> resultado(s) para «<?= esc($q) ?>» entre <?= (int)$total_posts ?> publicaciones</p>
            <?php endif; ?>
            <div class="est-tabs">
                <?php foreach (['todos' => 'Todas', 'publicado' => '✅ Publicadas', 'borrador' => '📝 Borradores'] as $k => $lbl): ?>
                    <a class="est-tab<?= $f_est === $k ? ' is-active' : '' ?>" href="<?= esc(posts_admin_url(['estado' => $k === 'todos' ? '' : $k])) ?>">
                        <?= $lbl ?> <span class="est-tab-n"><?= (int)$conteo_est[$k] ?></span></a>
                <?php endforeach; ?>
            </div>
            <div class="admin-panel-section">
                <table class="admin-posts-s5">
                    <thead><tr>
                        <th class="admin-posts-s6">ID</th>
                        <th class="admin-posts-s6">Título</th>
                        <th class="admin-posts-s6">Estado</th>
                        <th class="admin-posts-s6">Destacado</th>
                        <th class="admin-posts-s6">Fecha</th>
                        <th class="admin-posts-s6">Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($posts as $p): ?>
                    <tr>
                        <td class="admin-posts-s7"><?= (int)$p['id'] ?></td>
                        <td class="admin-posts-s8"><?= esc($p['titulo']) ?></td>
                        <td class="admin-posts-s9">
                            <span class="est-badge <?= $p['estado']==='publicado' ? 'est-badge--pub' : 'est-badge--draft' ?>"><?= $p['estado']==='publicado' ? 'Publicado' : '📝 Borrador' ?></span>
                        </td>
                        <td class="admin-posts-s9"><?= $p['destacado']?'⭐':'—' ?></td>
                        <td class="admin-posts-s10"><?= date('d/m/Y H:i',strtotime($p['created_at'])) ?></td>
                        <td class="admin-posts-s9">
                            <a href="?action=edit&id=<?= (int)$p['id'] ?>" class="admin-posts-s11">Editar</a>
                            <?php if ($p['estado'] === 'publicado'): ?>
                                <a href="<?= esc(post_path((int)$p['id'], $p['titulo'])) ?>" target="_blank" rel="noopener" class="post-action-view">Ver</a>
                                <button type="button" class="post-action-copy" data-copy-url="<?= esc(post_url((int)$p['id'], $p['titulo'])) ?>">🔗 Copiar enlace</button>
                            <?php else: ?>
                                <a href="/noticia.php?id=<?= (int)$p['id'] ?>&preview=1" target="_blank" rel="noopener" class="post-action-view">👁 Vista previa</a>
                            <?php endif; ?>
                            <form method="POST" class="admin-posts-s12" onsubmit="return confirm('¿Eliminar?')">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="admin-posts-s13">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($posts)): ?>
                    <tr><td colspan="6" class="admin-posts-s14"><?= $total_posts ? 'Ninguna publicación coincide con la búsqueda o el filtro.' : 'Sin publicaciones todavía.' ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php else: ?>
            <div class="admin-panel-section">
                <h3 class="admin-posts-s15"><?= $post_edit ? '✏️ Editar: '.esc($post_edit['titulo']) : '➕ Nueva Publicación' ?></h3>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save">
                    <?php if ($post_edit): ?><input type="hidden" name="id" value="<?= (int)$post_edit['id'] ?>"><?php endif; ?>

                    <div class="fg"><label>Título *</label>
                        <input type="text" name="titulo" class="fi" required value="<?= esc($pf['titulo'] ?? '') ?>"></div>

                    <div class="fg"><label>Subtítulo / Extracto</label>
                        <input type="text" name="subtitulo" class="fi" value="<?= esc($pf['subtitulo'] ?? '') ?>"></div>

                    <div class="fg admin-posts-s16">
                        <input type="checkbox" name="destacado" id="dest" value="1" <?= !empty($pf['destacado'])?'checked':'' ?> class="admin-posts-s17">
                        <label for="dest" class="admin-posts-s18">⭐ Destacado en inicio</label>
                        <?php if ($post_edit): ?>
                            <span class="est-badge <?= $post_edit['estado']==='publicado' ? 'est-badge--pub' : 'est-badge--draft' ?> admin-posts-s19">
                                Ahora: <?= $post_edit['estado']==='publicado' ? 'Publicado' : '📝 Borrador' ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="fg"><label>Imagen de portada (URL) — 800×450px recomendado</label>
                        <input type="text" name="imagen" class="fi" value="<?= esc($pf['imagen'] ?? '') ?>" placeholder="/public/img/noticias/portada.jpg"></div>

                    <div class="fg"><label>Contenido — HTML permitido (&lt;p&gt;, &lt;img&gt;, &lt;ul&gt;, &lt;a&gt;, &lt;table&gt;…). Los scripts, formularios, iframes y atributos como onclick se eliminan al guardar.</label>
                        <textarea name="contenido" class="fi admin-posts-s20"><?= esc($pf['contenido'] ?? '') ?></textarea></div>

                    <?php $es_pub = $post_edit && $post_edit['estado'] === 'publicado'; ?>
                    <?php /* Botón por defecto (Enter en un campo): siempre la opción segura, nunca publica un borrador */ ?>
                    <button type="submit" name="guardar_como" value="<?= $es_pub ? 'publicado' : 'borrador' ?>" class="est-hidden-default" tabindex="-1" aria-hidden="true">Guardar</button>
                    <div class="est-actions">
                        <?php if ($es_pub): ?>
                            <button type="submit" name="guardar_como" value="borrador" class="est-btn est-btn--draft"
                                    onclick="return confirm('La noticia dejará de ser pública y volverá a ser un borrador. ¿Continuar?')">📥 Pasar a borrador</button>
                            <button type="submit" name="guardar_como" value="publicado" class="est-btn est-btn--publish">💾 Guardar cambios</button>
                        <?php else: ?>
                            <button type="submit" name="guardar_como" value="borrador" class="est-btn est-btn--draft">📝 Guardar borrador</button>
                            <button type="submit" name="guardar_como" value="publicado" class="est-btn est-btn--publish">🚀 Publicar<?= $post_edit ? '' : ' noticia' ?></button>
                        <?php endif; ?>
                    </div>
                    <?php if (!$es_pub): ?><p class="admin-posts-s21">Un borrador no se ve en la web ni en el sitemap. Al publicarlo, la fecha de la noticia será la de ese momento.</p><?php endif; ?>
                </form>
            </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<script src="/public/js/share.js?v=<?= @filemtime(__DIR__ . '/../public/js/share.js') ?: time() ?>" defer></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
