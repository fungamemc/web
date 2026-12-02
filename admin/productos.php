<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['role'] !== 'admin') {
    header("Location: /admin_login.php"); exit;
}
$stmt_auth = $conn->prepare("SELECT current_session_id FROM users WHERE id=:id");
$stmt_auth->execute(['id' => $_SESSION['user_id']]);
$auth_db = $stmt_auth->fetch();
if (!$auth_db || $auth_db['current_session_id'] !== session_id()) {
    session_destroy(); header("Location: /admin_login.php"); exit;
}
require_once __DIR__ . '/../core/admin_log.php';
admin_log_post($conn, 'productos');

require_once __DIR__ . '/../core/tienda.php';
require_once __DIR__ . '/../core/sanear_html.php';

$cat_tree = tienda_arbol_admin();
$badges   = array_merge(TIENDA_ETIQUETAS_TEXTO, TIENDA_ETIQUETAS_DESCUENTO);
$tipos    = tienda_tipos();
$iconos   = tienda_iconos_disponibles();
$rangos_g = tienda_rangos_todos();
$modal_ad = tienda_modalidades_admin();

$action  = $_GET['action'] ?? 'list';
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['action'] ?? '';

    if ($act === 'save') {
        $id               = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $nombre           = trim($_POST['nombre']           ?? '');
        $slug             = strtolower(trim($_POST['slug']  ?? '')) ?: null;
        $descripcion      = trim($_POST['descripcion']      ?? '');
        $desc_larga       = $_POST['descripcion_larga']     ?? '';
        $ventajas         = trim($_POST['ventajas']         ?? '') ?: null;
        $precio           = floatval($_POST['precio']       ?? 0);
        $precio_ant       = floatval($_POST['precio_antiguo'] ?? 0);
        $tipo             = isset($tipos[$_POST['tipo'] ?? '']) ? $_POST['tipo'] : 'otro';
        // Sección opcional: vacía = el producto no está en ninguna sección y solo se ve en «Ofertas exclusivas» del inicio
        $cat_post         = (string)($_POST['categoria'] ?? '');
        $categoria        = $cat_post === '' ? null : (isset($cat_tree[$cat_post]) ? $cat_post : 'otros');
        $subcategoria     = trim($_POST['subcategoria']     ?? '') ?: null;
        if ($subcategoria !== null && ($categoria === null || !isset($cat_tree[$categoria]['subs'][$subcategoria]))) $subcategoria = null;
        $grupo            = isset($rangos_g[$_POST['grupo'] ?? '']) && $categoria === 'rangos_premium' ? $_POST['grupo'] : null;
        $modalidad        = isset($modal_ad[$_POST['modalidad'] ?? '']) && $categoria === 'rangos_premium' ? $_POST['modalidad'] : null;
        $requiere         = isset($rangos_g[$_POST['requiere_rango'] ?? '']) ? $_POST['requiere_rango'] : null;
        $duracion_dias    = !empty($_POST['duracion_dias']) ? (int)$_POST['duracion_dias'] : null;
        $comando          = trim($_POST['comando_entrega']  ?? '');
        $icono_clave      = isset($iconos[$_POST['icono_clave'] ?? '']) ? $_POST['icono_clave'] : null;
        $imagen           = trim($_POST['imagen']           ?? '') ?: null;
        $color            = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? strtolower($_POST['color']) : null;
        $badge_label      = tienda_etiqueta_valida($_POST['badge'] ?? null);
        $badge_color      = $badge_label ? tienda_etiqueta_clase($badge_label) : null;
        $packs_txt        = trim($_POST['packs'] ?? '');
        $packs            = $packs_txt !== '' ? implode(',', array_map(fn($x) => $x[0] . ':' . $x[1], tienda_packs_parse($packs_txt))) : null;
        // Mensajes por pack (se ven bajo el precio al elegir ×5, ×10…). HTML saneado; vacío = no se muestra nada.
        $msgs_post        = is_array($_POST['pack_msg'] ?? null) ? $_POST['pack_msg'] : [];
        $packs_msgs       = [];
        foreach (tienda_packs_parse($packs_txt) as [$lleva]) {
            $m = trim((string)($msgs_post[$lleva] ?? ''));
            if ($m === '') continue;
            $m = sanear_html($m);
            if (trim(strip_tags($m)) !== '') $packs_msgs[$lleva] = $m;
        }
        $packs_mensajes   = $packs_msgs ? json_encode($packs_msgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $oferta           = isset($_POST['oferta_especial']) ? 1 : 0;
        $oferta_titulo    = trim($_POST['oferta_titulo'] ?? '') ?: null;
        $activo           = isset($_POST['activo']) ? 1 : 0;
        $orden            = (int)($_POST['orden'] ?? 0);

        if ($slug !== null && !preg_match('/^[a-z0-9_-]{1,80}$/', $slug)) {
            $error = "El identificador (slug) solo admite minúsculas, números, guiones y guion bajo.";
        } elseif ($packs_txt !== '' && !$packs) {
            $error = "Descuentos por cantidad no válidos. Formato: 5:4,10:8 (lleva:paga, pagando menos de lo que llevas).";
        } elseif ($categoria === null && !$oferta) {
            $error = "Un producto sin sección solo se ve en «Ofertas exclusivas»: marca esa casilla o elige una sección.";
        } elseif (!$nombre || !$comando || $precio <= 0) {
            $error = "Nombre, comando de entrega y precio son obligatorios.";
        } else {
            try {
                $campos = [$nombre,$slug,$descripcion,$desc_larga,$ventajas,$precio,$precio_ant?:null,$tipo,$categoria,$subcategoria,
                           $grupo,$modalidad,$requiere,$duracion_dias,$comando,$icono_clave,$imagen,$badge_label,$badge_color,
                           $packs,$packs_mensajes,$oferta,$oferta_titulo,$activo,$orden,$color];
                $cols = "nombre,slug,descripcion,descripcion_larga,ventajas,precio,precio_antiguo,tipo,categoria,subcategoria,
                         grupo,modalidad,requiere_rango,duracion_dias,comando_entrega,icono_clave,imagen,badge,badge_color,
                         packs,packs_mensajes,oferta_especial,oferta_titulo,activo,orden,color";
                if ($id) {
                    $set = implode(',', array_map(fn($c) => trim($c) . '=?', explode(',', $cols)));
                    $conn->prepare("UPDATE productos SET $set, sub_subcategoria=NULL WHERE id=?")->execute([...$campos, $id]);
                } else {
                    $ph = implode(',', array_fill(0, count($campos), '?'));
                    $conn->prepare("INSERT INTO productos ($cols) VALUES ($ph)")->execute($campos);
                }
                $success = $id ? "Producto actualizado." : "Producto creado con éxito.";
                $action  = 'list';
            } catch (PDOException $e) {
                $error = (str_contains($e->getMessage(), 'uq_productos_slug') ? "Ya existe otro producto con ese identificador (slug)." : "Error BD: " . $e->getMessage());
            }
        }
    } elseif ($act === 'delete') {
        try {
            $conn->prepare("DELETE FROM productos WHERE id=?")->execute([(int)$_POST['id']]);
            $success = "Producto eliminado.";
        } catch (PDOException $e) { $error = "Error: " . $e->getMessage(); }
        $action = 'list';
    } elseif ($act === 'toggle') {
        $conn->prepare("UPDATE productos SET activo = NOT activo WHERE id=?")->execute([(int)$_POST['id']]);
        $success = "Estado actualizado."; $action = 'list';
    }
}

$producto_edit = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $s = $conn->prepare("SELECT * FROM productos WHERE id=?");
    $s->execute([(int)$_GET['id']]);
    $producto_edit = $s->fetch();
    if (!$producto_edit) $action = 'list';
}

try {
    $productos = $conn->query("SELECT * FROM productos ORDER BY categoria,subcategoria,grupo,modalidad,orden,id")->fetchAll();
} catch (PDOException $e) { $productos = []; $error = "Error cargando productos."; }

function get_cat_label(array $tree, ?string $cat, ?string $sub, array $p = []): string {
    if ($cat === null || $cat === '') return '⭐ Solo ofertas exclusivas (sin sección)';
    $l = $tree[$cat]['label'] ?? ucfirst($cat);
    if ($sub) { $l .= ' › ' . ($tree[$cat]['subs'][$sub] ?? ucfirst($sub)); }
    if (!empty($p['grupo'])) { $l .= ' › ' . (tienda_rangos_todos()[$p['grupo']] ?? $p['grupo']) . ' · ' . (tienda_modalidades_admin()[$p['modalidad'] ?? ''] ?? ''); }
    return $l;
}

$current_page = 'productos';
$page_title   = "Productos — Admin";
$extra_css    = ['admin', 'pages/admin-productos'];
include __DIR__ . '/../includes/header.php';
$cat_tree_js = json_encode($cat_tree);
?>

<div class="container py-3">
<div class="admin-layout">
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="admin-content">
    <div class="admin-header">
        <h1>🛒 Gestión de Productos</h1>
        <?php if ($action==='list'): ?>
            <a href="?action=create" class="admin-productos-s1">+ Nuevo Producto</a>
        <?php else: ?>
            <a href="?action=list" class="admin-productos-s2">← Volver</a>
        <?php endif; ?>
    </div>

    <?php if($success):?><div class="admin-productos-s3"><?=esc($success)?></div><?php endif;?>
    <?php if($error):?><div class="admin-productos-s4"><?=esc($error)?></div><?php endif;?>

    <?php if($action==='list'): ?>
    <div class="admin-panel-section">
        <table class="admin-productos-s5">
            <thead><tr>
                <th class="admin-productos-s6">Slug</th>
                <th class="admin-productos-s6">Nombre</th>
                <th class="admin-productos-s6">Ubicación</th>
                <th class="admin-productos-s6">Precio</th>
                <th class="admin-productos-s6">Badge</th>
                <th class="admin-productos-s6">Estado</th>
                <th class="admin-productos-s6">Acciones</th>
            </tr></thead>
            <tbody>
            <?php foreach($productos as $p): ?>
            <tr>
                <td class="admin-productos-s7"><?=esc($p['slug']??'—')?></td>
                <td class="admin-productos-s8"><?=esc($p['nombre'])?></td>
                <td class="admin-productos-s9"><?=esc(get_cat_label($cat_tree,$p['categoria'],$p['subcategoria']??null,$p))?></td>
                <td class="admin-productos-s10">
                    <?php if(!empty($p['precio_antiguo'])&&$p['precio_antiguo']>0):?><span class="admin-productos-s11"><?=number_format($p['precio_antiguo'],2)?>€</span><?php endif;?>
                    <?=number_format($p['precio'],2)?>€
                </td>
                <td class="admin-productos-s12">
                    <?php if(!empty($p['badge'])):?><span class="badge-pill"><?=esc($p['badge'])?></span><?php else:?><span class="admin-productos-s13">—</span><?php endif;?>
                </td>
                <td class="admin-productos-s12">
                    <form method="POST" class="admin-productos-s14">
                        <input type="hidden" name="csrf_token" value="<?=$_SESSION['csrf_token']?>">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?=(int)$p['id']?>">
                        <button type="submit" class="admin-productos-s15" style="color:<?=$p['activo']?'#2ecc71':'#ef4444'?>">
                            <?=$p['activo']?'✅ Activo':'❌ Inactivo'?>
                        </button>
                    </form>
                </td>
                <td class="admin-productos-s16">
                    <a href="?action=edit&id=<?=(int)$p['id']?>" class="admin-productos-s17">Editar</a>
                    <form method="POST" class="admin-productos-s14" onsubmit="return confirm('¿Eliminar este producto?')">
                        <input type="hidden" name="csrf_token" value="<?=$_SESSION['csrf_token']?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?=(int)$p['id']?>">
                        <button type="submit" class="admin-productos-s18">Eliminar</button>
                    </form>
                </td>
            </tr>
            <?php endforeach;?>
            <?php if(empty($productos)):?><tr><td colspan="7" class="admin-productos-s19">Sin productos todavía.</td></tr><?php endif;?>
            </tbody>
        </table>
    </div>

    <?php else: ?>
    <div class="admin-panel-section">
        <h3 class="admin-productos-s20"><?=$producto_edit?'✏️ Editando: '.esc($producto_edit['nombre']):'➕ Nuevo Producto'?></h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?=$_SESSION['csrf_token']?>">
            <input type="hidden" name="action" value="save">
            <?php if($producto_edit):?><input type="hidden" name="id" value="<?=(int)$producto_edit['id']?>"><?php endif;?>

            <div class="g2">
                <div class="fg"><label>Nombre *</label>
                    <input type="text" name="nombre" class="fi" required value="<?=esc($producto_edit['nombre']??'')?>"></div>
                <div class="fg"><label>Identificador (slug)</label>
                    <input type="text" name="slug" class="fi" maxlength="80" placeholder="kit-aereo" value="<?=esc($producto_edit['slug']??'')?>">
                    <span class="hint">También es el nombre de su miniatura: /public/img/tienda/productos/<b>slug</b>.png</span></div>
            </div>

            <div class="fg"><label>Descripción corta (en la tarjeta)</label>
                <input type="text" name="descripcion" class="fi" value="<?=esc($producto_edit['descripcion']??'')?>"></div>

            <div class="fg"><label>Ventajas resumidas — una por línea (se ven bajo el nombre, antes del precio)</label>
                <textarea name="ventajas" class="fi" rows="4"><?=esc($producto_edit['ventajas']??'')?></textarea></div>

            <div class="fg"><label>Descripción larga (se ve en el icono «i») — admite HTML (títulos, listas, imágenes, estilos; clases: t-box, t-box--warn, t-pill, t-cols)</label>
                <textarea name="descripcion_larga" class="fi admin-productos-s21"><?=$producto_edit['descripcion_larga']??''?></textarea>
                <span class="hint">Usa &lt;p&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;img src="..."&gt;, &lt;h3&gt;, &lt;strong&gt;…</span></div>

            <div class="g3">
                <div class="fg"><label>Precio (€) *</label>
                    <input type="number" name="precio" class="fi" step="0.01" min="0.01" required value="<?=esc($producto_edit['precio']??'')?>"></div>
                <div class="fg"><label>Precio anterior (€) tachado</label>
                    <input type="number" name="precio_antiguo" class="fi" step="0.01" min="0" value="<?=esc($producto_edit['precio_antiguo']??'')?>"></div>
                <div class="fg"><label>Duración (días) — vacío = permanente</label>
                    <input type="number" name="duracion_dias" class="fi" min="1" value="<?=esc($producto_edit['duracion_dias']??'')?>"></div>
            </div>

            <fieldset class="cat-box">
                <legend>Ubicación en la tienda</legend>
                <div class="g2 admin-productos-s22">
                    <div class="fg"><label>Sección</label>
                        <?php $cat_sel = $producto_edit ? ($producto_edit['categoria'] ?? '') : 'otros'; ?>
                        <select name="categoria" id="sel-cat" class="fi">
                            <option value="" <?=$cat_sel===''?'selected':''?>>— Sin sección (solo ofertas exclusivas) —</option>
                            <?php foreach($cat_tree as $slug=>$c):?>
                                <option value="<?=$slug?>" <?=$cat_sel===$slug?'selected':''?>><?=esc($c['label'])?></option>
                            <?php endforeach;?>
                        </select>
                        <span class="hint">Si eliges «Sin sección», marca abajo «Mostrar en Ofertas exclusivas»: solo saldrá en el inicio de la tienda.</span></div>
                    <div class="fg" id="fg-sub"><label>Subcategoría</label>
                        <select name="subcategoria" id="sel-sub" class="fi"><option value="">— Ninguna —</option></select></div>
                </div>
                <div id="box-rango">
                    <div class="g3">
                        <div class="fg"><label>Rango que da</label>
                            <select name="grupo" class="fi"><option value="">—</option>
                                <?php foreach($rangos_g as $k=>$l):?><option value="<?=$k?>" <?=($producto_edit['grupo']??'')===$k?'selected':''?>><?=esc($l)?></option><?php endforeach;?></select></div>
                        <div class="fg"><label>Modalidad</label>
                            <select name="modalidad" class="fi"><option value="">—</option>
                                <?php foreach($modal_ad as $k=>$l):?><option value="<?=$k?>" <?=($producto_edit['modalidad']??'')===$k?'selected':''?>><?=esc($l)?></option><?php endforeach;?></select></div>
                        <div class="fg"><label>Requiere tener PERMANENTE</label>
                            <select name="requiere_rango" class="fi"><option value="">— Nada —</option>
                                <?php foreach($rangos_g as $k=>$l):?><option value="<?=$k?>" <?=($producto_edit['requiere_rango']??'')===$k?'selected':''?>><?=esc($l)?></option><?php endforeach;?></select></div>
                    </div>
                    <span class="hint">Ascenso «Advanced → Ultra»: rango que da = Ultra, modalidad = Ascenso, requiere = Advanced. Supreme: modalidad Supreme, requiere Infinity. Los temporales llevan duración en días.</span>
                </div>
            </fieldset>

            <div class="g3">
                <div class="fg"><label>Etiqueta</label>
                    <select name="badge" class="fi">
                        <option value="">Sin etiqueta</option>
                        <?php foreach($badges as $b):?><option value="<?=$b?>" <?=($producto_edit['badge']??'')===$b?'selected':''?>><?=$b?></option><?php endforeach;?>
                    </select>
                    <span class="hint" id="hint-desc">El descuento sale de «precio anterior» y «precio». Elige la etiqueta que más se parezca.</span></div>
                <div class="fg"><label>Tipo</label>
                    <select name="tipo" class="fi"><?php foreach($tipos as $k=>$l):?><option value="<?=$k?>" <?=($producto_edit['tipo']??'otro')===$k?'selected':''?>><?=esc($l)?></option><?php endforeach;?></select>
                    <span class="hint">Rango, ascenso, kit, comando, prefijo y servicio se compran de uno en uno.</span></div>
                <div class="fg"><label>Orden (menor = primero)</label>
                    <input type="number" name="orden" class="fi" min="0" value="<?=esc($producto_edit['orden']??0)?>"></div>
            </div>

            <div class="g2">
                <div class="fg"><label>Icono (si no hay miniatura)</label>
                    <select name="icono_clave" class="fi"><option value="">Automático según la sección</option>
                        <?php foreach($iconos as $k=>$l):?><option value="<?=$k?>" <?=($producto_edit['icono_clave']??'')===$k?'selected':''?>><?=esc($l)?></option><?php endforeach;?></select></div>
                <div class="fg"><label>Color de la tarjeta</label>
                    <input type="color" name="color" class="fi" value="<?=esc($producto_edit['color']??'#00cc5c')?>">
                    <span class="hint">Acento de la tarjeta (kits, llaves…). Los rangos usan el color de su rango.</span></div>
                <div class="fg"><label>Imagen (URL) — opcional</label>
                    <input type="text" name="imagen" class="fi" value="<?=esc($producto_edit['imagen']??'')?>" placeholder="Vacío = /public/img/tienda/productos/slug.png si existe"></div>
            </div>

            <div class="g2">
                <div class="fg"><label>Descuentos por cantidad (llaves…)</label>
                    <input type="text" name="packs" class="fi" value="<?=esc($producto_edit['packs']??'')?>" placeholder="5:4,10:8">
                    <span class="hint">«lleva:paga» separados por comas. 5:4 = compra 5 y paga 4; 10:8 = compra 10 y paga 8.</span></div>
                <div class="fg"><label>Oferta exclusiva (caja grande del inicio)</label>
                    <label class="admin-productos-s27"><input type="checkbox" name="oferta_especial" value="1" <?=!empty($producto_edit['oferta_especial'])?'checked':''?>> Mostrar en «Ofertas exclusivas» (máx. 4 en el inicio)</label>
                    <input type="text" name="oferta_titulo" class="fi" maxlength="80" value="<?=esc($producto_edit['oferta_titulo']??'')?>" placeholder="Pack de inicio, Rango especial…"></div>
            </div>

            <?php $msgs_edit = tienda_packs_mensajes($producto_edit['packs_mensajes'] ?? null); ?>
            <fieldset class="cat-box" id="box-pack-msgs">
                <legend>Mensaje bajo el precio al elegir cada pack (llaves)</legend>
                <p class="hint pack-msgs-help">Se escribe en HTML y se ve debajo del precio cuando el jugador pulsa ×5, ×10… Déjalo vacío y no se muestra nada. Ejemplos: <code>¡Oferta de Navidad, -20%!</code> · <code>Compras 10, te llevas 9</code> · <code>&lt;b&gt;¡Solo este mes!&lt;/b&gt;</code>. Los campos salen según los «Descuentos por cantidad» de arriba.</p>
                <div id="pack-msgs">
                    <?php foreach (array_reverse(tienda_packs_parse($producto_edit['packs'] ?? null)) as [$lleva]): ?>
                        <div class="fg pack-msg-row" data-n="<?=(int)$lleva?>"><label>Mensaje del pack ×<?=(int)$lleva?></label>
                            <textarea name="pack_msg[<?=(int)$lleva?>]" class="fi" rows="2" maxlength="600"><?=esc($msgs_edit[$lleva] ?? '')?></textarea></div>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div class="fg"><label>Comando(s) RCON * — uno por línea — usa {nick}</label>
                <textarea name="comando_entrega" class="fi admin-productos-s23" required placeholder="lp user {nick} parent add vip"><?=esc($producto_edit['comando_entrega']??'')?></textarea>
                <span class="hint">Variables: <code class="admin-productos-s24">{nick}</code> = nick del comprador. Temporales: basta «parent add rango» + duración en días. Una línea que empieza por # = entrega manual (avisa al staff por Discord).</span></div>

            <div class="fg admin-productos-s25">
                <input type="checkbox" name="activo" id="chk-activo" value="1" <?=($producto_edit['activo']??1)?'checked':''?> class="admin-productos-s26">
                <label for="chk-activo" class="admin-productos-s27">Producto activo — visible en la tienda</label>
            </div>

            <button type="submit" class="admin-productos-s28">
                <?=$producto_edit?'💾 Guardar Cambios':'✅ Crear Producto'?>
            </button>
        </form>
    </div>
    <?php endif;?>
</main>
</div>
</div>

<script type="application/json" id="page-data"><?= json_encode(['catTree' => $cat_tree, 'curCat' => $producto_edit['categoria'] ?? '', 'curSub' => $producto_edit['subcategoria'] ?? ''], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
<script src="/public/js/pages/admin-productos.js?v=<?= @filemtime(__DIR__ . '/../public/js/pages/admin-productos.js') ?: time() ?>" defer></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>