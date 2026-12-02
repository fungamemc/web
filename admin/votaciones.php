<?php
// admin/votaciones.php — Gestión de votaciones y recompensas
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
admin_log_post($conn, 'votaciones');

$error = $success = '';

// ── Acciones POST ────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $accion = $_POST['accion'] ?? '';

    try {
        // ── CREAR / EDITAR VOTACIÓN ──────────────────────────────────────────
        if ($accion === 'guardar_votacion') {
            $vid         = (int)($_POST['votacion_id'] ?? 0);
            $titulo      = trim($_POST['titulo'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $puntos      = max(1, (int)($_POST['puntos'] ?? 10));
            $tipo        = in_array($_POST['tipo'] ?? '', ['opcion_multiple','verdadero_falso','texto_libre'])
                           ? $_POST['tipo'] : 'opcion_multiple';
            $estilo      = in_array($_POST['estilo'] ?? '', ['votacion','encuesta','sugerencia','evento','otro'])
                           ? $_POST['estilo'] : 'encuesta';
            $activa      = isset($_POST['activa']) ? 1 : 0;
            $orden       = (int)($_POST['orden'] ?? 0);

            // Fechas opcionales
            $fecha_inicio = trim($_POST['fecha_inicio'] ?? '');
            $fecha_fin    = trim($_POST['fecha_fin'] ?? '');
            $fecha_inicio = $fecha_inicio !== '' ? $fecha_inicio : null;
            $fecha_fin    = $fecha_fin    !== '' ? $fecha_fin    : null;

            // Validar que fin > inicio si ambas están definidas
            if ($fecha_inicio && $fecha_fin && strtotime($fecha_fin) <= strtotime($fecha_inicio)) {
                throw new Exception("La fecha de fin debe ser posterior a la de inicio.");
            }

            if (!$titulo) throw new Exception("El título es obligatorio.");

            // Estado previo y participaciones de la votación que se edita
            $estado_previo = null; $participaciones = 0; $tipo_previo = null;
            if ($vid) {
                $q = $conn->prepare("SELECT estado, tipo, (SELECT COUNT(*) FROM votacion_completadas vc WHERE vc.votacion_id = v.id) AS n FROM votaciones v WHERE v.id = ?");
                $q->execute([$vid]);
                if ($prev = $q->fetch()) {
                    $estado_previo = $prev['estado']; $tipo_previo = $prev['tipo']; $participaciones = (int)$prev['n'];
                } else { $vid = 0; }
            }

            // Estado en el que se guarda: lo decide el botón pulsado. Si no llega, se conserva el que tenía,
            // o borrador si es nueva: nunca se publica "sin querer".
            $guardar_como = $_POST['guardar_como'] ?? '';
            if (!in_array($guardar_como, ['publicado', 'borrador'], true)) {
                $guardar_como = $estado_previo ?: 'borrador';
            }

            // Con participaciones, las preguntas y el tipo quedan congelados: reescribirlos
            // dejaría huérfanas las respuestas ya recogidas.
            $congelada = $participaciones > 0;
            if ($congelada) $tipo = $tipo_previo;

            if ($guardar_como === 'borrador' && $congelada) {
                throw new Exception("Esta votación ya tiene $participaciones participación(es) y no puede volver a ser un borrador. Usa el botón de estado (Activa/Inactiva) para ocultarla.");
            }

            // Limpiar lo que llega del formulario
            $preguntas_ok = [];
            foreach (json_decode($_POST['preguntas_json'] ?? '[]', true) ?: [] as $pdata) {
                $ptxt = trim($pdata['texto'] ?? '');
                if ($ptxt === '') continue;
                $ops = array_values(array_filter(array_map(fn($o) => trim((string)$o), $pdata['opciones'] ?? []), fn($o) => $o !== ''));
                $preguntas_ok[] = ['texto' => $ptxt, 'imagen' => trim($pdata['imagen'] ?? ''), 'opciones' => $ops];
            }

            // Para PUBLICAR la votación tiene que poder responderse (un borrador puede estar a medias)
            if ($guardar_como === 'publicado' && !$congelada) {
                if (!$preguntas_ok) {
                    throw new Exception("No puedes publicar una votación sin preguntas. Guárdala como borrador si todavía la estás preparando.");
                }
                if ($tipo !== 'texto_libre') {
                    foreach ($preguntas_ok as $i => $pq) {
                        if (count($pq['opciones']) < 2) {
                            throw new Exception("La pregunta " . ($i + 1) . " necesita al menos 2 opciones para poder publicarse.");
                        }
                    }
                }
            }

            $conn->beginTransaction();

            if ($vid) {
                $conn->prepare("UPDATE votaciones SET titulo=?,descripcion=?,puntos=?,tipo=?,estilo=?,activa=?,estado=?,orden=?,fecha_inicio=?,fecha_fin=? WHERE id=?")
                     ->execute([$titulo,$descripcion,$puntos,$tipo,$estilo,$activa,$guardar_como,$orden,$fecha_inicio,$fecha_fin,$vid]);
            } else {
                $conn->prepare("INSERT INTO votaciones (titulo,descripcion,puntos,tipo,estilo,activa,estado,orden,fecha_inicio,fecha_fin) VALUES (?,?,?,?,?,?,?,?,?,?)")
                     ->execute([$titulo,$descripcion,$puntos,$tipo,$estilo,$activa,$guardar_como,$orden,$fecha_inicio,$fecha_fin]);
                $vid = (int)$conn->lastInsertId();
            }

            // Preguntas: borrar las existentes y reinsertar (solo si aún no hay participaciones)
            if (!$congelada) {
                $conn->prepare("DELETE FROM votacion_preguntas WHERE votacion_id = ?")->execute([$vid]);
                foreach ($preguntas_ok as $ord_p => $pq) {
                    $conn->prepare("INSERT INTO votacion_preguntas (votacion_id, pregunta, imagen, orden) VALUES (?,?,?,?)")
                         ->execute([$vid, $pq['texto'], $pq['imagen'] ?: null, $ord_p]);
                    $pregunta_id = (int)$conn->lastInsertId();
                    foreach ($pq['opciones'] as $oi => $otxt) {
                        $conn->prepare("INSERT INTO votacion_opciones (pregunta_id, texto, orden) VALUES (?,?,?)")
                             ->execute([$pregunta_id, $otxt, $oi]);
                    }
                }
            }

            $conn->commit();

            if ($guardar_como === 'borrador') {
                $success = ($estado_previo === 'publicado') ? "La votación vuelve a ser un borrador y ya no es visible." : "Borrador guardado. No es visible para los usuarios.";
            } else {
                $success = ($estado_previo === 'publicado') ? "Votación actualizada." : "¡Votación publicada!";
            }
            if ($congelada) $success .= " (Las preguntas no se han tocado: ya hay $participaciones participación(es).)";
        }

        // ── ELIMINAR VOTACIÓN ────────────────────────────────────────────────
        elseif ($accion === 'eliminar_votacion') {
            $vid = (int)($_POST['votacion_id'] ?? 0);
            $conn->prepare("DELETE FROM votaciones WHERE id=?")->execute([$vid]);
            $success = "Votación eliminada.";
        }

        // ── TOGGLE ACTIVA VOTACIÓN ───────────────────────────────────────────
        elseif ($accion === 'toggle_votacion') {
            $vid = (int)($_POST['votacion_id'] ?? 0);
            $q = $conn->prepare("SELECT estado FROM votaciones WHERE id=?");
            $q->execute([$vid]);
            if ($q->fetchColumn() === 'borrador') {
                throw new Exception("Es un borrador: publícala primero desde «Editar».");
            }
            $conn->prepare("UPDATE votaciones SET activa = 1 - activa WHERE id=?")->execute([$vid]);
            $success = "Estado actualizado.";
        }

        // ── GUARDAR RECOMPENSA ───────────────────────────────────────────────
        elseif ($accion === 'guardar_recompensa') {
            $rid     = (int)($_POST['recompensa_id'] ?? 0);
            $nombre  = trim($_POST['r_nombre'] ?? '');
            $desc    = trim($_POST['r_descripcion'] ?? '');
            $coste   = max(1, (int)($_POST['r_coste'] ?? 100));
            $comando = trim($_POST['r_comando'] ?? '');
            $icono   = trim($_POST['r_icono'] ?? '🎁');
            $color   = trim($_POST['r_color'] ?? '#38bdf8');
            $activa  = isset($_POST['r_activa']) ? 1 : 0;
            $orden   = (int)($_POST['r_orden'] ?? 0);

            if (!$nombre || !$comando) throw new Exception("Nombre y comando son obligatorios.");

            if ($rid) {
                $conn->prepare("UPDATE recompensas SET nombre=?,descripcion=?,coste_puntos=?,comando_rcon=?,icono=?,color=?,activa=?,orden=? WHERE id=?")
                     ->execute([$nombre,$desc,$coste,$comando,$icono,$color,$activa,$orden,$rid]);
                $success = "Recompensa actualizada.";
            } else {
                $conn->prepare("INSERT INTO recompensas (nombre,descripcion,coste_puntos,comando_rcon,icono,color,activa,orden) VALUES (?,?,?,?,?,?,?,?)")
                     ->execute([$nombre,$desc,$coste,$comando,$icono,$color,$activa,$orden]);
                $success = "Recompensa creada.";
            }
        }

        // ── ELIMINAR RECOMPENSA ──────────────────────────────────────────────
        elseif ($accion === 'eliminar_recompensa') {
            $rid = (int)($_POST['recompensa_id'] ?? 0);
            $conn->prepare("DELETE FROM recompensas WHERE id=?")->execute([$rid]);
            $success = "Recompensa eliminada.";
        }

    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $error = $e->getMessage();
    }

    if (!$error) {
        header('Location: /admin/votaciones.php?msg=' . urlencode($success)); exit;
    }
}

// ── Cargar datos ─────────────────────────────────────────────────────────────
$votaciones  = $conn->query("SELECT v.*, (SELECT COUNT(*) FROM votacion_completadas vc WHERE vc.votacion_id=v.id) AS total_votos FROM votaciones v ORDER BY v.orden ASC, v.id ASC")->fetchAll();
$conteo_est = ['todos' => count($votaciones), 'publicado' => 0, 'borrador' => 0];
foreach ($votaciones as $v) { if (isset($conteo_est[$v['estado']])) $conteo_est[$v['estado']]++; }
$f_est = in_array($_GET['estado'] ?? '', ['publicado', 'borrador'], true) ? $_GET['estado'] : 'todos';
if ($f_est !== 'todos') $votaciones = array_values(array_filter($votaciones, fn($v) => $v['estado'] === $f_est));
$recompensas = $conn->query("SELECT r.*, (SELECT COUNT(*) FROM recompensa_canjes rc WHERE rc.recompensa_id=r.id) AS total_canjes FROM recompensas r ORDER BY r.orden ASC, r.coste_puntos ASC")->fetchAll();

$canjes_recientes = $conn->query("
    SELECT rc.*, r.nombre AS r_nombre, r.icono, u.username
    FROM recompensa_canjes rc
    JOIN recompensas r ON r.id = rc.recompensa_id
    JOIN users u ON u.id = rc.user_id
    ORDER BY rc.created_at DESC
    LIMIT 15
")->fetchAll();

if (isset($_GET['msg'])) $success = htmlspecialchars($_GET['msg']);

// Estilos disponibles
$estilos_def = [
    'votacion'   => ['label' => '🗳️ Votación',    'color' => '#38bdf8', 'desc' => 'Para añadir algo al servidor'],
    'encuesta'   => ['label' => '📋 Encuesta',     'color' => '#a78bfa', 'desc' => 'Estado general / satisfacción'],
    'sugerencia' => ['label' => '💡 Sugerencia',   'color' => '#fbbf24', 'desc' => 'Ideas de la comunidad'],
    'evento'     => ['label' => '🎉 Evento',        'color' => '#f472b6', 'desc' => 'Relacionado con un evento'],
    'otro'       => ['label' => '📌 Otro',          'color' => '#94a3b8', 'desc' => 'Sin categoría específica'],
];

$page_title   = 'Admin — Votaciones';
$extra_css    = ['admin', 'pages/admin-votaciones'];
$current_page = 'votaciones';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-3">
<div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>
    <main class="admin-content">

        <div class="admin-header">
            <h1>🗳️ Votaciones & Recompensas</h1>
        </div>

        <?php if ($success): ?><div class="adm-alert adm-alert--ok"><?= esc($success) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="adm-alert adm-alert--err"><?= esc($error) ?></div><?php endif; ?>

        <div class="adm-tabs">
            <button class="adm-tab active" onclick="showTab('tab-votaciones',this)">📋 Votaciones</button>
            <button class="adm-tab" onclick="showTab('tab-recompensas',this)">🎁 Recompensas</button>
            <button class="adm-tab" onclick="showTab('tab-canjes',this)">📜 Canjes</button>
        </div>

        <div id="tab-votaciones" class="adm-tab-panel">

            <div class="admin-panel-section" id="form-votacion">
                <h2 class="adm-subh" id="form-vot-title">➕ Nueva votación</h2>
                <form method="POST" id="vot-admin-form">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="accion" value="guardar_votacion">
                    <input type="hidden" name="votacion_id" id="f-vot-id" value="0">
                    <input type="hidden" name="preguntas_json" id="f-preguntas-json" value="[]">

                    <div class="adm-form-grid">
                        <div class="adm-field">
                            <label>Título *</label>
                            <input type="text" name="titulo" id="f-titulo" required class="adm-input">
                        </div>
                        <div class="adm-field">
                            <label>Tipo de respuesta</label>
                            <select name="tipo" id="f-tipo" class="adm-input">
                                <option value="opcion_multiple">Opción múltiple</option>
                                <option value="verdadero_falso">Verdadero / Falso</option>
                                <option value="texto_libre">Texto libre</option>
                            </select>
                        </div>
                        <div class="adm-field">
                            <label>Estilo / Categoría</label>
                            <select name="estilo" id="f-estilo" class="adm-input" onchange="actualizarPreviewEstilo()">
                                <?php foreach ($estilos_def as $key => $ed): ?>
                                <option value="<?= $key ?>" data-color="<?= $ed['color'] ?>"><?= $ed['label'] ?> — <?= $ed['desc'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="adm-field">
                            <label>Puntos al completar</label>
                            <input type="number" name="puntos" id="f-puntos" value="10" min="1" class="adm-input">
                        </div>
                        <div class="adm-field">
                            <label>Orden</label>
                            <input type="number" name="orden" id="f-orden" value="0" class="adm-input">
                        </div>
                        <div class="adm-field adm-field--full">
                            <label>Descripción</label>
                            <textarea name="descripcion" id="f-descripcion" class="adm-input" rows="2"></textarea>
                        </div>

                        <div class="adm-field">
                            <label>📅 Fecha de inicio <small class="admin-votaciones-s1">(opcional)</small></label>
                            <input type="datetime-local" name="fecha_inicio" id="f-fecha-inicio" class="adm-input">
                            <small class="admin-votaciones-s1">Deja vacío para que empiece ya</small>
                        </div>
                        <div class="adm-field">
                            <label>⏰ Fecha de fin <small class="admin-votaciones-s1">(opcional)</small></label>
                            <input type="datetime-local" name="fecha_fin" id="f-fecha-fin" class="adm-input">
                            <small class="admin-votaciones-s1">Deja vacío para que no expire nunca</small>
                        </div>

                        <div class="adm-field adm-field--full">
                            <label>Activa</label>
                            <label class="admin-votaciones-s2">
                                <input type="checkbox" name="activa" id="f-activa" checked class="admin-votaciones-s3"> Sí, visible para los usuarios
                            </label>
                        </div>
                    </div>

                    <div id="estilo-preview" class="adm-estilo-preview">
                        <span id="estilo-preview-badge">🗳️ Votación</span>
                        <span id="estilo-preview-desc" class="admin-votaciones-s4">Para añadir algo al servidor</span>
                    </div>

                    <div class="adm-preguntas-wrap">
                        <div class="admin-votaciones-s5">
                            <h3 class="admin-votaciones-s6">Preguntas</h3>
                            <button type="button" class="adm-btn-sm" onclick="addPregunta()">+ Añadir pregunta</button>
                        </div>
                        <div id="preguntas-lista"></div>
                    </div>

                    <div id="aviso-bloqueo" class="adm-alert adm-alert--err admin-votaciones-s7" style="display:none"></div>

                    <?php /* Botón por defecto (Enter en un campo): siempre la opción segura, nunca publica un borrador */ ?>
                    <button type="submit" name="guardar_como" value="borrador" id="btn-default" class="est-hidden-default" tabindex="-1" aria-hidden="true" onclick="return prepararEnvio(this)">Guardar</button>
                    <div class="est-actions admin-votaciones-s8">
                        <button type="submit" name="guardar_como" value="borrador"  id="btn-borrador" class="est-btn est-btn--draft"   onclick="return prepararEnvio(this)">📝 Guardar borrador</button>
                        <button type="submit" name="guardar_como" value="publicado" id="btn-publicar" class="est-btn est-btn--publish" onclick="return prepararEnvio(this)">🚀 Publicar</button>
                        <button type="button" class="adm-btn-sec" onclick="resetFormVotacion()">✖ Cancelar</button>
                    </div>
                    <p id="nota-borrador" class="admin-votaciones-s9">Un borrador no lo ve nadie en la web. Para publicar, la votación necesita al menos una pregunta (y 2 opciones por pregunta si no es de texto libre).</p>
                </form>
            </div>

            <div class="admin-panel-section">
                <h2 class="adm-subh">Votaciones existentes</h2>
                <div class="est-tabs">
                    <?php foreach (['todos' => 'Todas', 'publicado' => '✅ Publicadas', 'borrador' => '📝 Borradores'] as $k => $lbl): ?>
                        <a class="est-tab<?= $f_est === $k ? ' is-active' : '' ?>" href="?<?= $k === 'todos' ? '' : 'estado=' . $k ?>">
                            <?= $lbl ?> <span class="est-tab-n"><?= (int)$conteo_est[$k] ?></span></a>
                    <?php endforeach; ?>
                </div>
                <?php if (empty($votaciones)): ?>
                    <p class="admin-votaciones-s1"><?= $conteo_est['todos'] ? 'No hay votaciones con este filtro.' : 'No hay votaciones creadas aún.' ?></p>
                <?php else: ?>
                <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead><tr>
                        <th>#</th><th>Título</th><th>Estilo</th><th>Tipo</th><th>Puntos</th><th>Votos</th><th>Periodo</th><th>Estado</th><th>Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($votaciones as $v):
                        $ed = $estilos_def[$v['estilo']] ?? $estilos_def['otro'];
                        $ahora = time();
                        $inicio_ts = $v['fecha_inicio'] ? strtotime($v['fecha_inicio']) : null;
                        $fin_ts    = $v['fecha_fin']    ? strtotime($v['fecha_fin'])    : null;
                        $temporal_info = '';
                        if ($inicio_ts || $fin_ts) {
                            $temporal_info = ($inicio_ts ? date('d/m/y H:i', $inicio_ts) : '∞')
                                           . ' → '
                                           . ($fin_ts ? date('d/m/y H:i', $fin_ts) : '∞');
                        }
                    ?>
                    <tr>
                        <td><?= (int)$v['id'] ?></td>
                        <td><?= esc($v['titulo']) ?></td>
                        <td><span class="adm-estilo-chip" style="border-color:<?= $ed['color'] ?>44;color:<?= $ed['color'] ?>"><?= $ed['label'] ?></span></td>
                        <td><?= esc($v['tipo']) ?></td>
                        <td><?= (int)$v['puntos'] ?></td>
                        <td><?= (int)$v['total_votos'] ?></td>
                        <td class="admin-votaciones-s10"><?= $temporal_info ?: '<span class="admin-votaciones-s18">Sin límite</span>' ?></td>
                        <td>
                            <?php if ($v['estado'] === 'borrador'): ?>
                                <span class="est-badge est-badge--draft">📝 Borrador</span>
                            <?php else: ?>
                            <form method="POST" class="admin-votaciones-s11">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="accion" value="toggle_votacion">
                                <input type="hidden" name="votacion_id" value="<?= (int)$v['id'] ?>">
                                <button type="submit" class="adm-badge <?= $v['activa'] ? 'adm-badge--green' : 'adm-badge--red' ?>">
                                    <?= $v['activa'] ? 'Activa' : 'Inactiva' ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                        <td class="admin-votaciones-s12">
                            <a class="adm-btn-sm admin-votaciones-s13" target="_blank" rel="noopener" href="/votacion.php?id=<?= (int)$v['id'] ?>&preview=1">👁 <?= $v['estado'] === 'borrador' ? 'Vista previa' : 'Ver' ?></a>
                            <button class="adm-btn-sm" onclick='editarVotacion(<?= htmlspecialchars(json_encode($v), ENT_QUOTES) ?>)'>✏️ Editar</button>
                            <form method="POST" class="admin-votaciones-s11" onsubmit="return confirm('¿Eliminar esta votación y todas sus respuestas?')">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="accion" value="eliminar_votacion">
                                <input type="hidden" name="votacion_id" value="<?= (int)$v['id'] ?>">
                                <button type="submit" class="adm-btn-sm adm-btn-sm--danger">🗑</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="tab-recompensas" class="adm-tab-panel" style="display:none">

            <div class="admin-panel-section">
                <h2 class="adm-subh" id="form-rec-title">➕ Nueva recompensa</h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="accion" value="guardar_recompensa">
                    <input type="hidden" name="recompensa_id" id="f-rec-id" value="0">

                    <div class="adm-form-grid">
                        <div class="adm-field">
                            <label>Nombre *</label>
                            <input type="text" name="r_nombre" id="f-r-nombre" required class="adm-input">
                        </div>
                        <div class="adm-field">
                            <label>Icono (emoji)</label>
                            <input type="text" name="r_icono" id="f-r-icono" value="🎁" class="adm-input admin-votaciones-s14">
                        </div>
                        <div class="adm-field">
                            <label>Coste en puntos *</label>
                            <input type="number" name="r_coste" id="f-r-coste" value="100" min="1" required class="adm-input">
                        </div>
                        <div class="adm-field">
                            <label>Color (hex)</label>
                            <input type="color" name="r_color" id="f-r-color" value="#38bdf8" class="adm-input admin-votaciones-s15">
                        </div>
                        <div class="adm-field">
                            <label>Orden</label>
                            <input type="number" name="r_orden" id="f-r-orden" value="0" class="adm-input">
                        </div>
                        <div class="adm-field adm-field--full">
                            <label>Descripción</label>
                            <textarea name="r_descripcion" id="f-r-descripcion" class="adm-input" rows="2"></textarea>
                        </div>
                        <div class="adm-field adm-field--full">
                            <label>Comando RCON * <small class="admin-votaciones-s1">— usa <code>{nick}</code> como placeholder del jugador</small></label>
                            <input type="text" name="r_comando" id="f-r-comando" required class="adm-input"
                                   placeholder="give {nick} diamond 10">
                            <small class="admin-votaciones-s1">Ejemplos: <code>give {nick} diamond 32</code> · <code>eco give {nick} 5000</code> · <code>lp user {nick} permission set fly.use true 1h</code></small>
                        </div>
                        <div class="adm-field">
                            <label>Activa</label>
                            <label class="admin-votaciones-s2">
                                <input type="checkbox" name="r_activa" id="f-r-activa" checked class="admin-votaciones-s3"> Visible para usuarios
                            </label>
                        </div>
                    </div>

                    <div class="admin-votaciones-s16">
                        <button type="submit" class="adm-btn-primary">💾 Guardar recompensa</button>
                        <button type="button" class="adm-btn-sec" onclick="resetFormRecompensa()">✖ Cancelar</button>
                    </div>
                </form>
            </div>

            <div class="admin-panel-section">
                <h2 class="adm-subh">Recompensas existentes</h2>
                <?php if (empty($recompensas)): ?>
                    <p class="admin-votaciones-s1">No hay recompensas creadas aún.</p>
                <?php else: ?>
                <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead><tr>
                        <th>Icono</th><th>Nombre</th><th>Coste</th><th>Canjes</th><th>Estado</th><th>Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($recompensas as $r): ?>
                    <tr>
                        <td class="admin-votaciones-s17"><?= esc($r['icono']) ?></td>
                        <td><?= esc($r['nombre']) ?></td>
                        <td><?= number_format((int)$r['coste_puntos']) ?> pts</td>
                        <td><?= (int)$r['total_canjes'] ?></td>
                        <td>
                            <span class="adm-badge <?= $r['activa'] ? 'adm-badge--green' : 'adm-badge--red' ?>">
                                <?= $r['activa'] ? 'Activa' : 'Inactiva' ?>
                            </span>
                        </td>
                        <td class="admin-votaciones-s12">
                            <button class="adm-btn-sm" onclick='editarRecompensa(<?= htmlspecialchars(json_encode($r), ENT_QUOTES) ?>)'>✏️ Editar</button>
                            <form method="POST" class="admin-votaciones-s11" onsubmit="return confirm('¿Eliminar esta recompensa?')">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="accion" value="eliminar_recompensa">
                                <input type="hidden" name="recompensa_id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="adm-btn-sm adm-btn-sm--danger">🗑</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="tab-canjes" class="adm-tab-panel" style="display:none">
            <div class="admin-panel-section">
                <h2 class="adm-subh">Últimos canjes</h2>
                <?php if (empty($canjes_recientes)): ?>
                    <p class="admin-votaciones-s1">No hay canjes registrados.</p>
                <?php else: ?>
                <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead><tr>
                        <th>Fecha</th><th>Usuario</th><th>Nick MC</th><th>Recompensa</th><th>Puntos</th><th>Estado</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($canjes_recientes as $c): ?>
                    <tr>
                        <td><?= date('d/m/y H:i', strtotime($c['created_at'])) ?></td>
                        <td><?= esc($c['username']) ?></td>
                        <td><?= esc($c['minecraft_nick']) ?></td>
                        <td><?= esc($c['icono']) ?> <?= esc($c['r_nombre']) ?></td>
                        <td><?= number_format((int)$c['puntos_gastados']) ?></td>
                        <td>
                            <span class="adm-badge <?= $c['estado']==='entregado' ? 'adm-badge--green' : ($c['estado']==='error' ? 'adm-badge--red' : 'adm-badge--yellow') ?>">
                                <?= ucfirst(esc($c['estado'])) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>
</div>

<script type="application/json" id="page-data"><?= json_encode(['estilos' => $estilos_def], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
<script src="/public/js/pages/admin-votaciones.js?v=<?= @filemtime(__DIR__ . '/../public/js/pages/admin-votaciones.js') ?: time() ?>" defer></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
