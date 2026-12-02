<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../core/descuentos.php';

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
admin_log_post($conn, 'descuentos');

// Secciones de la tienda a las que se puede restringir un código (mismos slugs que productos.categoria)
$categorias = ['' => '— Todo el carrito —'] + Descuentos::categorias();

$estados_lista = [
    'todos'      => 'Todos',
    'activo'     => '✅ Activos',
    'programado' => '🕒 Programados',
    'caducado'   => '⌛ Caducados',
    'agotado'    => '🚫 Agotados',
    'inactivo'   => '❌ Desactivados',
];

// ── Filtros de la lista (GET) ────────────────────────────────────────────────
$f_q      = trim($_GET['q'] ?? '');
$f_estado = isset($estados_lista[$_GET['estado'] ?? '']) ? $_GET['estado'] : 'todos';
$f_tipo   = in_array($_GET['tipo'] ?? '', ['porcentaje', 'fijo'], true) ? $_GET['tipo'] : '';
$f_cat    = $_GET['cat'] ?? '';
if ($f_cat !== '' && $f_cat !== 'ninguna' && !isset($categorias[$f_cat])) $f_cat = '';

/** URL de la lista conservando los filtros; $cambios sobrescribe alguno (null lo quita) */
function descuentos_url(array $cambios = []): string
{
    global $f_q, $f_estado, $f_tipo, $f_cat;
    $p = array_merge(['q' => $f_q, 'estado' => $f_estado === 'todos' ? '' : $f_estado, 'tipo' => $f_tipo, 'cat' => $f_cat], $cambios);
    $p = array_filter($p, fn($v) => $v !== '' && $v !== null);
    return '/admin/descuentos.php' . ($p ? '?' . http_build_query($p) : '');
}

/** Post/Redirect/Get: evita que F5 repita la acción; el mensaje viaja en sesión */
function descuentos_volver(string $mensaje): void
{
    $_SESSION['desc_flash'] = $mensaje;
    header('Location: ' . descuentos_url()); exit;
}

$action  = $_GET['action'] ?? 'list';
$error   = '';
$success = $_SESSION['desc_flash'] ?? '';
unset($_SESSION['desc_flash']);
$form = null;   // datos tecleados, para no perderlos si el guardado falla

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['action'] ?? '';

    if ($act === 'save') {
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $form = [
            'id'                    => $id,
            'codigo'                => strtoupper(trim($_POST['codigo'] ?? '')),
            'descripcion'           => trim($_POST['descripcion'] ?? ''),
            'tipo'                  => ($_POST['tipo'] ?? 'porcentaje') === 'fijo' ? 'fijo' : 'porcentaje',
            'valor'                 => trim($_POST['valor'] ?? ''),
            'compra_minima'         => trim($_POST['compra_minima'] ?? ''),
            'categoria_restringida' => Descuentos::normalizarCategoria($_POST['categoria_restringida'] ?? '') ?? '',
            'usos_maximos'          => trim($_POST['usos_maximos'] ?? ''),
            'usos_por_usuario'      => trim($_POST['usos_por_usuario'] ?? ''),
            'fecha_inicio'          => trim($_POST['fecha_inicio'] ?? ''),
            'fecha_fin'             => trim($_POST['fecha_fin'] ?? ''),
            'activo'                => isset($_POST['activo']) ? 1 : 0,
        ];

        // ── Validación ──
        $errores = [];
        $valor = (float) str_replace(',', '.', $form['valor']);
        $min   = $form['compra_minima'] === '' ? 0.0 : (float) str_replace(',', '.', $form['compra_minima']);

        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $form['codigo'])) {
            $errores[] = "El código debe tener entre 3 y 40 caracteres: letras sin tildes, números, guion (-) y guion bajo (_), sin espacios.";
        }
        if ($valor <= 0) {
            $errores[] = "El valor del descuento debe ser mayor que 0.";
        } elseif ($form['tipo'] === 'porcentaje' && $valor > 100) {
            $errores[] = "Un descuento por porcentaje no puede superar el 100%.";
        } elseif ($form['tipo'] === 'fijo' && $valor > 9999) {
            $errores[] = "La cantidad fija no puede superar 9.999 €.";
        }
        if ($min < 0) {
            $errores[] = "La compra mínima no puede ser negativa.";
        }
        if ($form['categoria_restringida'] !== '' && !isset(Descuentos::CATEGORIAS[$form['categoria_restringida']])) {
            $errores[] = "La sección elegida no existe.";
        }

        $usos_maximos = null;
        if ($form['usos_maximos'] !== '') {
            if (!ctype_digit($form['usos_maximos']) || (int) $form['usos_maximos'] < 1) {
                $errores[] = "Los usos máximos totales deben ser un número entero de 1 o más (o déjalo vacío para ilimitado).";
            } else {
                $usos_maximos = (int) $form['usos_maximos'];
            }
        }

        $usos_por_usuario = 1;
        if (!ctype_digit($form['usos_por_usuario']) || (int) $form['usos_por_usuario'] < 1) {
            $errores[] = "Los usos por usuario deben ser un número entero de 1 o más.";
        } else {
            $usos_por_usuario = (int) $form['usos_por_usuario'];
        }

        $fechas = [];
        foreach (['fecha_inicio' => 'inicio', 'fecha_fin' => 'fin'] as $campo => $nombre) {
            $fechas[$campo] = null;
            if ($form[$campo] === '') continue;
            $d = DateTime::createFromFormat('Y-m-d\TH:i', $form[$campo]);
            if (!$d || $d->format('Y-m-d\TH:i') !== $form[$campo]) {
                $errores[] = "La fecha de $nombre no es válida.";
            } else {
                $fechas[$campo] = $d;
            }
        }
        if ($fechas['fecha_inicio'] && $fechas['fecha_fin'] && $fechas['fecha_fin'] <= $fechas['fecha_inicio']) {
            $errores[] = "La fecha de fin debe ser posterior a la de inicio.";
        }

        if ($errores) {
            $error = implode("\n", $errores);
        } else {
            $db_inicio = $fechas['fecha_inicio'] ? $fechas['fecha_inicio']->format('Y-m-d H:i:00') : null;
            $db_fin    = $fechas['fecha_fin']    ? $fechas['fecha_fin']->format('Y-m-d H:i:00')    : null;
            $descripcion = $form['descripcion'] !== '' ? mb_substr($form['descripcion'], 0, 255) : null;
            $restr = $form['categoria_restringida'] !== '' ? $form['categoria_restringida'] : null;

            try {
                $aviso = '';
                if ($id) {
                    $conn->prepare("
                        UPDATE codigos_descuento SET
                            codigo=?, descripcion=?, tipo=?, valor=?, compra_minima=?,
                            categoria_restringida=?, usos_maximos=?, usos_por_usuario=?,
                            fecha_inicio=?, fecha_fin=?, activo=?
                        WHERE id=?
                    ")->execute([$form['codigo'], $descripcion, $form['tipo'], $valor, $min,
                        $restr, $usos_maximos, $usos_por_usuario,
                        $db_inicio, $db_fin, $form['activo'], $id]);

                    $q = $conn->prepare("SELECT usos_actuales FROM codigos_descuento WHERE id=?");
                    $q->execute([$id]);
                    $gastados = (int) $q->fetchColumn();
                    if ($usos_maximos !== null && $gastados >= $usos_maximos) {
                        $aviso = " Ojo: ya lleva $gastados uso(s), así que figura como agotado.";
                    }
                    $msg = "Código actualizado." . $aviso;
                } else {
                    $conn->prepare("
                        INSERT INTO codigos_descuento
                            (codigo, descripcion, tipo, valor, compra_minima, categoria_restringida,
                             usos_maximos, usos_por_usuario, fecha_inicio, fecha_fin, activo)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?)
                    ")->execute([$form['codigo'], $descripcion, $form['tipo'], $valor, $min,
                        $restr, $usos_maximos, $usos_por_usuario,
                        $db_inicio, $db_fin, $form['activo']]);
                    $msg = "Código creado con éxito.";
                }
                descuentos_volver($msg);
            } catch (PDOException $e) {
                $error = $e->getCode() === '23000'
                    ? "Ya existe un código con ese nombre."
                    : "Error BD: " . $e->getMessage();
            }
        }
    } elseif ($act === 'delete') {
        $did = (int) ($_POST['id'] ?? 0);
        try {
            $u = $conn->prepare("SELECT COUNT(*) FROM codigo_descuento_usos WHERE codigo_id = ?");
            $u->execute([$did]);
            $n_usos = (int) $u->fetchColumn();
            if ($n_usos > 0) {
                // Borrarlo arrastraría también su historial de usos (ON DELETE CASCADE)
                $error = "No se puede eliminar: ya se ha usado $n_usos vez/veces y borrarlo destruiría ese historial. Desactívalo en su lugar.";
            } else {
                $conn->prepare("DELETE FROM codigos_descuento WHERE id=?")->execute([$did]);
                descuentos_volver("Código eliminado.");
            }
        } catch (PDOException $e) { $error = "Error: " . $e->getMessage(); }
    } elseif ($act === 'toggle') {
        $conn->prepare("UPDATE codigos_descuento SET activo = NOT activo WHERE id=?")->execute([(int) ($_POST['id'] ?? 0)]);
        descuentos_volver("Estado actualizado.");
    }
}

$codigo_edit = null;
$duplicando  = null;   // código original, si se está duplicando
if (($action === 'edit' || $action === 'duplicate') && isset($_GET['id'])) {
    $s = $conn->prepare("SELECT * FROM codigos_descuento WHERE id=?");
    $s->execute([(int) $_GET['id']]);
    $codigo_edit = $s->fetch();
    if (!$codigo_edit) {
        $action = 'list';
    } elseif ($action === 'duplicate') {
        // Mismo formulario de "Nuevo código" con los ajustes del original ya rellenados.
        // El código queda vacío (debe ser único) y no se arrastra nada de sus usos.
        $duplicando = $codigo_edit['codigo'];
        $codigo_edit['id']             = null;
        $codigo_edit['codigo']         = '';
        $codigo_edit['usos_actuales']  = 0;
    }
}

/** Valor de un campo del formulario: lo tecleado si el guardado falló, o lo guardado en BD */
$val = function (string $campo, $defecto = '') use (&$form, &$codigo_edit) {
    if ($form !== null) return $form[$campo] ?? $defecto;
    return $codigo_edit[$campo] ?? $defecto;
};
$val_fecha = function (string $campo) use (&$form, &$codigo_edit) {
    if ($form !== null) return $form[$campo] ?? '';
    return !empty($codigo_edit[$campo]) ? date('Y-m-d\TH:i', strtotime($codigo_edit[$campo])) : '';
};

$usos_por_codigo = [];
$codigos = [];
$conteo  = array_fill_keys(array_keys($estados_lista), 0);
if ($action === 'list') {
    try {
        $todos = $conn->query("SELECT * FROM codigos_descuento ORDER BY created_at DESC")->fetchAll();
        foreach ($todos as $c) {
            $c['_estado'] = Descuentos::estado($c);
            $conteo['todos']++;
            $conteo[$c['_estado']['clave']]++;

            // Los contadores de las pestañas ignoran el filtro de estado; el resto de filtros sí cuentan
            if ($f_q !== '' && stripos($c['codigo'] . ' ' . ($c['descripcion'] ?? ''), $f_q) === false) continue;
            if ($f_tipo !== '' && $c['tipo'] !== $f_tipo) continue;
            $restr_c = Descuentos::normalizarCategoria($c['categoria_restringida']);
            if ($f_cat === 'ninguna' && $restr_c !== null) continue;
            if ($f_cat !== '' && $f_cat !== 'ninguna' && $restr_c !== $f_cat) continue;
            if ($f_estado !== 'todos' && $c['_estado']['clave'] !== $f_estado) continue;
            $codigos[] = $c;
        }
    } catch (PDOException $e) { $codigos = []; $error = "Error cargando códigos."; }
} elseif ($action === 'usos' && isset($_GET['id'])) {
    $cid = (int) $_GET['id'];
    $s = $conn->prepare("SELECT * FROM codigos_descuento WHERE id=?");
    $s->execute([$cid]);
    $codigo_edit = $s->fetch();
    if (!$codigo_edit) { $action = 'list'; }
    else {
        $su = $conn->prepare("
            SELECT cdu.created_at, u.username, o.total, o.descuento, o.minecraft_nick
            FROM codigo_descuento_usos cdu
            JOIN users u ON u.id = cdu.user_id
            JOIN ordenes o ON o.id = cdu.orden_id
            WHERE cdu.codigo_id = ?
            ORDER BY cdu.created_at DESC
        ");
        $su->execute([$cid]);
        $usos_por_codigo = $su->fetchAll();
    }
}

$current_page = 'descuentos';
$page_title   = "Códigos de Descuento — Admin";
$extra_css    = ['admin', 'pages/admin-descuentos'];
include __DIR__ . '/../includes/header.php';

?>

<div class="container py-3">
<div class="admin-layout">
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="admin-content">
    <div class="admin-header">
        <h1>🏷️ Códigos de Descuento</h1>
        <?php if ($action === 'list'): ?>
            <a href="?action=create" class="admin-descuentos-s1">+ Nuevo Código</a>
        <?php else: ?>
            <a href="<?= esc(descuentos_url()) ?>" class="admin-descuentos-s2">← Volver</a>
        <?php endif; ?>
    </div>

    <?php if ($success): ?><div class="admin-descuentos-s3"><?= esc($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="admin-descuentos-s4"><?= nl2br(esc($error)) ?></div><?php endif; ?>

    <?php if ($action === 'list'): ?>

    <div class="dc-tabs">
        <?php foreach ($estados_lista as $clave => $etiqueta): ?>
            <a href="<?= esc(descuentos_url(['estado' => $clave === 'todos' ? '' : $clave])) ?>"
               class="dc-tab<?= $f_estado === $clave ? ' is-active' : '' ?>">
                <?= esc($etiqueta) ?> <span class="dc-tab-n"><?= (int) $conteo[$clave] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="GET" class="dc-filters">
        <?php if ($f_estado !== 'todos'): ?><input type="hidden" name="estado" value="<?= esc($f_estado) ?>"><?php endif; ?>
        <input type="search" name="q" class="fi" value="<?= esc($f_q) ?>" placeholder="Buscar por código o descripción…">
        <select name="tipo" class="fi">
            <option value="">Todos los tipos</option>
            <option value="porcentaje" <?= $f_tipo === 'porcentaje' ? 'selected' : '' ?>>Porcentaje (%)</option>
            <option value="fijo" <?= $f_tipo === 'fijo' ? 'selected' : '' ?>>Cantidad fija (€)</option>
        </select>
        <select name="cat" class="fi">
            <option value="">Cualquier restricción</option>
            <option value="ninguna" <?= $f_cat === 'ninguna' ? 'selected' : '' ?>>Sin restricción (todo el carrito)</option>
            <?php foreach (Descuentos::categorias() as $slug => $label): ?>
                <option value="<?= esc($slug) ?>" <?= $f_cat === $slug ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="dc-btn">Filtrar</button>
        <?php if ($f_q !== '' || $f_tipo !== '' || $f_cat !== '' || $f_estado !== 'todos'): ?>
            <a href="/admin/descuentos.php" class="dc-clear">✕ Limpiar</a>
        <?php endif; ?>
    </form>

    <div class="admin-panel-section">
        <table class="admin-descuentos-s5">
            <thead><tr>
                <th class="admin-descuentos-s6">Código</th>
                <th class="admin-descuentos-s6">Tipo</th>
                <th class="admin-descuentos-s6">Valor</th>
                <th class="admin-descuentos-s6">Restricción</th>
                <th class="admin-descuentos-s6">Usos</th>
                <th class="admin-descuentos-s6">Vigencia</th>
                <th class="admin-descuentos-s6">Estado</th>
                <th class="admin-descuentos-s6">Acciones</th>
            </tr></thead>
            <tbody>
            <?php foreach ($codigos as $c):
                $est   = $c['_estado'];
                $restr = Descuentos::normalizarCategoria($c['categoria_restringida']);
                $pct   = ($c['usos_maximos'] !== null && (int) $c['usos_maximos'] > 0)
                    ? min(100, round((int) $c['usos_actuales'] * 100 / (int) $c['usos_maximos'])) : null;
            ?>
            <tr>
                <td class="admin-descuentos-s7">
                    <span class="code-pill"><?= esc($c['codigo']) ?></span>
                    <?php if (!empty($c['descripcion'])): ?><div class="admin-descuentos-s8"><?= esc($c['descripcion']) ?></div><?php endif; ?>
                </td>
                <td class="admin-descuentos-s7"><span class="type-pill type-<?= $c['tipo'] === 'fijo' ? 'fijo' : 'porcentaje' ?>"><?= $c['tipo'] === 'porcentaje' ? 'Porcentaje' : 'Fijo' ?></span></td>
                <td class="admin-descuentos-s9">
                    <?= $c['tipo'] === 'porcentaje' ? number_format($c['valor'], 0) . '%' : number_format($c['valor'], 2) . '€' ?>
                    <?php if ($c['compra_minima'] > 0): ?><div class="admin-descuentos-s10">mín. <?= number_format($c['compra_minima'], 2) ?>€</div><?php endif; ?>
                </td>
                <td class="admin-descuentos-s11"><?= $restr ? esc($categorias[$restr] ?? $restr) : 'Todo el carrito' ?></td>
                <td class="admin-descuentos-s11">
                    <a href="?action=usos&id=<?= (int) $c['id'] ?>" class="admin-descuentos-s12"><?= (int) $c['usos_actuales'] ?><?= $c['usos_maximos'] !== null ? ' / ' . (int) $c['usos_maximos'] : '' ?></a>
                    <?php if ($pct !== null): ?><div class="dc-bar"><span class="dc-bar-fill<?= $pct >= 100 ? ' is-full' : '' ?>" style="width:<?= $pct ?>%"></span></div><?php endif; ?>
                    <div class="admin-descuentos-s13">máx <?= (int) $c['usos_por_usuario'] ?>/usuario</div>
                </td>
                <td class="admin-descuentos-s14">
                    <span class="dc-vig"><?= $c['fecha_inicio'] ? esc(date('d/m/Y H:i', strtotime($c['fecha_inicio']))) : '—' ?></span>
                    <span class="dc-vig">→ <?= $c['fecha_fin'] ? esc(date('d/m/Y H:i', strtotime($c['fecha_fin']))) : 'sin fin' ?></span>
                </td>
                <td class="admin-descuentos-s7">
                    <div class="admin-descuentos-s15" style="color:<?= $est['color'] ?>"><?= $est['etiqueta'] ?></div>
                    <form method="POST" class="admin-descuentos-s16">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="admin-descuentos-s17">
                            <?= $c['activo'] ? 'Desactivar' : 'Activar' ?>
                        </button>
                    </form>
                </td>
                <td class="admin-descuentos-s18">
                    <div class="dc-acciones">
                    <a href="?action=edit&id=<?= (int) $c['id'] ?>" class="admin-descuentos-s19">Editar</a>
                    <a href="?action=duplicate&id=<?= (int) $c['id'] ?>" class="admin-descuentos-s19" title="Crear un código nuevo con estos mismos ajustes">Duplicar</a>
                    <form method="POST" class="admin-descuentos-s16" onsubmit="return confirm('¿Eliminar este código?')">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="admin-descuentos-s20">Eliminar</button>
                    </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($codigos)): ?>
                <tr><td colspan="8" class="admin-descuentos-s21">
                    <?= $conteo['todos'] > 0 ? 'Ningún código coincide con los filtros.' : 'Sin códigos todavía.' ?>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php elseif ($action === 'usos'): ?>
    <?php $suma_desc = array_sum(array_map(fn($u) => (float) $u['descuento'], $usos_por_codigo)); ?>
    <div class="admin-panel-section">
        <h3 class="admin-descuentos-s22">📜 Historial de usos — <span class="code-pill"><?= esc($codigo_edit['codigo']) ?></span></h3>
        <?php if ($usos_por_codigo): ?>
            <p class="admin-descuentos-s23"><?= count($usos_por_codigo) ?> uso(s) · <?= number_format($suma_desc, 2) ?> € descontados en total</p>
        <?php endif; ?>
        <table class="admin-descuentos-s5">
            <thead><tr>
                <th class="admin-descuentos-s6">Usuario</th>
                <th class="admin-descuentos-s6">Nick Minecraft</th>
                <th class="admin-descuentos-s6">Total orden</th>
                <th class="admin-descuentos-s6">Descuento</th>
                <th class="admin-descuentos-s6">Fecha</th>
            </tr></thead>
            <tbody>
            <?php foreach ($usos_por_codigo as $u): ?>
            <tr>
                <td class="admin-descuentos-s24"><?= esc($u['username']) ?></td>
                <td class="admin-descuentos-s25"><?= esc($u['minecraft_nick']) ?></td>
                <td class="admin-descuentos-s9"><?= number_format($u['total'], 2) ?>€</td>
                <td class="admin-descuentos-s26">−<?= number_format($u['descuento'], 2) ?>€</td>
                <td class="admin-descuentos-s11"><?= esc(date('d/m/Y H:i', strtotime($u['created_at']))) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($usos_por_codigo)): ?><tr><td colspan="5" class="admin-descuentos-s21">Este código todavía no se ha usado.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php else: ?>
    <?php
        $editando_id = $form !== null ? ($form['id'] ?? null) : ($codigo_edit['id'] ?? null);
        $cat_form    = Descuentos::normalizarCategoria($val('categoria_restringida')) ?? '';
        $tipo_form   = $val('tipo', 'porcentaje');
        $activo_form = $form !== null ? !empty($form['activo']) : (bool) ($codigo_edit['activo'] ?? 1);
    ?>
    <div class="admin-panel-section">
        <h3 class="admin-descuentos-s27"><?= $editando_id ? '✏️ Editando: ' . esc($val('codigo')) : ($duplicando !== null ? '📄 Duplicando: ' . esc($duplicando) : '➕ Nuevo Código') ?></h3>
        <?php if ($duplicando !== null): ?>
            <p class="hint">Se han copiado los ajustes de <strong><?= esc($duplicando) ?></strong> (valor, restricción, usos, fechas…). Escribe un código nuevo y cambia lo que haga falta; los usos empiezan en 0.</p>
        <?php endif; ?>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="save">
            <?php if ($editando_id): ?><input type="hidden" name="id" value="<?= (int) $editando_id ?>"><?php endif; ?>

            <div class="g2">
                <div class="fg"><label>Código *</label>
                    <input type="text" name="codigo" class="fi admin-descuentos-s28" <?= $duplicando !== null ? 'autofocus' : '' ?> required minlength="3" maxlength="40" pattern="[A-Za-z0-9_\-]{3,40}"
                          
                           value="<?= esc($val('codigo')) ?>" placeholder="BIENVENIDO10">
                    <span class="hint">3–40 caracteres: letras sin tildes, números, - y _. Se guarda en mayúsculas; el jugador lo escribirá tal cual en el carrito.</span></div>
                <div class="fg"><label>Descripción interna</label>
                    <input type="text" name="descripcion" class="fi" maxlength="255" value="<?= esc($val('descripcion')) ?>" placeholder="Ej: promo verano Discord"></div>
            </div>

            <div class="g3">
                <div class="fg"><label>Tipo de descuento</label>
                    <select name="tipo" class="fi">
                        <option value="porcentaje" <?= $tipo_form === 'porcentaje' ? 'selected' : '' ?>>Porcentaje (%)</option>
                        <option value="fijo" <?= $tipo_form === 'fijo' ? 'selected' : '' ?>>Cantidad fija (€)</option>
                    </select></div>
                <div class="fg"><label>Valor *</label>
                    <input type="number" name="valor" class="fi" step="0.01" min="0.01" max="9999" required value="<?= esc($val('valor')) ?>">
                    <span class="hint">El pedido nunca baja de 0,01 €: PayPal no admite pagos de 0 €.</span></div>
                <div class="fg"><label>Compra mínima (€)</label>
                    <input type="number" name="compra_minima" class="fi" step="0.01" min="0" value="<?= esc($val('compra_minima', 0)) ?>"></div>
            </div>

            <div class="g2">
                <div class="fg"><label>Restringir a una sección de la tienda</label>
                    <select name="categoria_restringida" class="fi">
                        <?php foreach ($categorias as $slug => $label): ?>
                            <option value="<?= esc($slug) ?>" <?= $cat_form === $slug ? 'selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hint">Si eliges una sección, el descuento solo se calcula sobre los productos de esa sección presentes en el carrito.</span></div>
                <div class="fg"><label>Usos máximos por usuario</label>
                    <input type="number" name="usos_por_usuario" class="fi" min="1" step="1" required value="<?= esc($val('usos_por_usuario', 1)) ?>"></div>
            </div>

            <div class="g3">
                <div class="fg"><label>Usos máximos totales (vacío = ilimitado)</label>
                    <input type="number" name="usos_maximos" class="fi" min="1" step="1" value="<?= esc($val('usos_maximos')) ?>"></div>
                <div class="fg"><label>Fecha de inicio (opcional)</label>
                    <input type="datetime-local" name="fecha_inicio" class="fi" value="<?= esc($val_fecha('fecha_inicio')) ?>"></div>
                <div class="fg"><label>Fecha de fin (opcional)</label>
                    <input type="datetime-local" name="fecha_fin" class="fi" value="<?= esc($val_fecha('fecha_fin')) ?>"></div>
            </div>

            <div class="fg admin-descuentos-s29">
                <input type="checkbox" name="activo" id="chk-activo" value="1" <?= $activo_form ? 'checked' : '' ?> class="admin-descuentos-s30">
                <label for="chk-activo" class="admin-descuentos-s31">Código activo — utilizable en la tienda</label>
            </div>

            <button type="submit" class="admin-descuentos-s32">
                <?= $editando_id ? '💾 Guardar Cambios' : '✅ Crear Código' ?>
            </button>
        </form>
    </div>
    <?php endif; ?>
</main>
</div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
