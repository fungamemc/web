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
admin_log_post($conn, 'equipo');

$roles_disponibles = [
    'owner'     => 'Owner',
    'dev'       => 'Desarrollador',
    'manager'   => 'Manager',
    'headadmin' => 'Head Admin',
    'admin'     => 'Admin',
    'mod'       => 'Moderador',
    'helper'    => 'Helper',
];

$rol_colors = [
    'owner'     => '#ff5555',
    'dev'       => '#00aaaa',
    'manager'   => '#aa00aa',
    'headadmin' => '#ffaa00',
    'admin'     => '#ff8800',
    'mod'       => '#55ff55',
    'helper'    => '#ffff55',
];

$action  = $_GET['action'] ?? 'list';
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['action'] ?? '';

    if ($act === 'save') {
        $id          = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $nombre      = trim($_POST['nombre']      ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $rol         = $_POST['rol'] ?? 'helper';
        $rol_label   = trim($_POST['rol_label']   ?? '');
        $avatar      = trim($_POST['avatar']      ?? '');
        $activo      = isset($_POST['activo']) ? 1 : 0;
        $orden       = (int)($_POST['orden']      ?? 0);

        if (!array_key_exists($rol, $roles_disponibles)) $rol = 'helper';
        if ($rol_label === '') $rol_label = $roles_disponibles[$rol];

        if ($nombre === '') {
            $error = "El nombre es obligatorio.";
        } else {
            try {
                if ($id) {
                    $conn->prepare("UPDATE staff SET nombre=?,descripcion=?,rol=?,rol_label=?,avatar=?,activo=?,orden=? WHERE id=?")
                         ->execute([$nombre, $descripcion ?: null, $rol, $rol_label, $avatar ?: null, $activo, $orden, $id]);
                    $success = "Miembro actualizado correctamente.";
                } else {
                    $conn->prepare("INSERT INTO staff (nombre,descripcion,rol,rol_label,avatar,activo,orden) VALUES (?,?,?,?,?,?,?)")
                         ->execute([$nombre, $descripcion ?: null, $rol, $rol_label, $avatar ?: null, $activo, $orden]);
                    $success = "Miembro añadido correctamente.";
                }
                $action = 'list';
            } catch (PDOException $e) {
                $error = "Error BD: " . $e->getMessage();
            }
        }
    } elseif ($act === 'delete') {
        try {
            $conn->prepare("DELETE FROM staff WHERE id=?")->execute([(int)$_POST['id']]);
            $success = "Miembro eliminado.";
        } catch (PDOException $e) {
            $error = "Error al eliminar: " . $e->getMessage();
        }
        $action = 'list';
    } elseif ($act === 'toggle') {
        $conn->prepare("UPDATE staff SET activo = NOT activo WHERE id=?")->execute([(int)$_POST['id']]);
        $action = 'list';
    }
}

$member_edit = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $s = $conn->prepare("SELECT * FROM staff WHERE id=?");
    $s->execute([(int)$_GET['id']]);
    $member_edit = $s->fetch();
    if (!$member_edit) $action = 'list';
}

try {
    $all_staff = $conn->query("SELECT * FROM staff ORDER BY orden ASC, id ASC")->fetchAll();
} catch (PDOException $e) {
    $all_staff = [];
    $error = "Error cargando el equipo.";
}

$page_title   = "Gestión del Equipo";
$extra_css    = ['admin', 'pages/admin-equipo'];
$current_page = 'equipo';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">

            <div class="admin-header">
                <h1>🧑‍💼 Gestión del Equipo</h1>
                <?php if ($action === 'list'): ?>
                    <a href="?action=new" class="admin-equipo-s1">+ Añadir miembro</a>
                <?php else: ?>
                    <a href="?" class="admin-equipo-s2">← Lista</a>
                <?php endif; ?>
            </div>

            <?php if ($success): ?>
                <div class="admin-equipo-s3"><?= esc($success) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="admin-equipo-s4"><?= esc($error) ?></div>
            <?php endif; ?>

            <?php if ($action === 'list'): ?>

            <div class="admin-panel-section">
                <?php if (empty($all_staff)): ?>
                    <p class="admin-equipo-s5">No hay ningún miembro en el equipo todavía.</p>
                <?php else: ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Miembro</th>
                            <th>Rol</th>
                            <th class="admin-equipo-s6">Orden</th>
                            <th class="admin-equipo-s6">Activo</th>
                            <th class="admin-equipo-s6">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($all_staff as $m):
                        $color  = $rol_colors[$m['rol']] ?? '#aaa';
                        $avatar = !empty($m['avatar']) ? esc($m['avatar']) : 'https://minotar.net/helm/' . urlencode($m['nombre']) . '/120.png';
                    ?>
                    <tr>
                        <td>
                            <img src="<?= $avatar ?>" class="preview-avatar" alt="">
                            <?= esc($m['nombre']) ?>
                        </td>
                        <td>
                            <span class="rol-badge" style="color:<?= $color ?>;background:<?= $color ?>22;border:1px solid <?= $color ?>44;">
                                <?= esc($m['rol_label']) ?>
                            </span>
                        </td>
                        <td class="admin-equipo-s7"><?= (int)$m['orden'] ?></td>
                        <td class="admin-equipo-s6">
                            <form method="POST" class="admin-equipo-s8">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="admin-equipo-s9" title="<?= $m['activo'] ? 'Desactivar' : 'Activar' ?>">
                                    <?= $m['activo'] ? '✅' : '⭕' ?>
                                </button>
                            </form>
                        </td>
                        <td class="admin-equipo-s6">
                            <a href="?action=edit&id=<?= (int)$m['id'] ?>" class="admin-equipo-s10">✏️ Editar</a>
                            <form method="POST" class="admin-equipo-s8" onsubmit="return confirm('¿Eliminar a <?= esc(addslashes($m['nombre'])) ?>?')">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="admin-equipo-s11">🗑️ Eliminar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <?php else: // 'edit' o 'new'
                $m = $member_edit ?? [];
            ?>

            <div class="admin-panel-section admin-equipo-s12">
                <h3 class="admin-equipo-s13"><?= $member_edit ? '✏️ Editar: ' . esc($member_edit['nombre']) : '➕ Nuevo miembro' ?></h3>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save">
                    <?php if ($member_edit): ?>
                        <input type="hidden" name="id" value="<?= (int)$member_edit['id'] ?>">
                    <?php endif; ?>

                    <div class="fg">
                        <label>Nombre / Nick de Minecraft *</label>
                        <input type="text" name="nombre" class="fi" required maxlength="100" value="<?= esc($m['nombre'] ?? '') ?>">
                        <small class="admin-equipo-s14">Si no pones avatar, se usará la skin de Minecraft de este nick.</small>
                    </div>

                    <div class="admin-equipo-s15">
                        <div class="fg">
                            <label>Rol (interno)</label>
                            <select name="rol" class="fi" id="rol-select" onchange="syncLabel()">
                                <?php foreach ($roles_disponibles as $key => $lbl): ?>
                                    <option value="<?= $key ?>" <?= ($m['rol'] ?? 'helper') === $key ? 'selected' : '' ?>>
                                        <?= esc($lbl) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="fg">
                            <label>Etiqueta visible del rol</label>
                            <input type="text" name="rol_label" id="rol-label" class="fi" maxlength="80"
                                   value="<?= esc($m['rol_label'] ?? '') ?>"
                                   placeholder="Ej: Fundador & Owner">
                            <small class="admin-equipo-s14">Vacío = nombre del rol por defecto.</small>
                        </div>
                    </div>

                    <div class="fg">
                        <label>Descripción</label>
                        <textarea name="descripcion" class="fi" rows="3" maxlength="500"><?= esc($m['descripcion'] ?? '') ?></textarea>
                    </div>

                    <div class="fg">
                        <label>Avatar — URL de imagen (opcional)</label>
                        <input type="url" name="avatar" class="fi" maxlength="255"
                               value="<?= esc($m['avatar'] ?? '') ?>"
                               placeholder="https://... (vacío = skin de Minecraft automática)">
                    </div>

                    <div class="admin-equipo-s15">
                        <div class="fg">
                            <label>Orden de aparición</label>
                            <input type="number" name="orden" class="fi" min="0" value="<?= (int)($m['orden'] ?? 0) ?>">
                            <small class="admin-equipo-s14">Número menor = aparece antes.</small>
                        </div>
                        <div class="fg admin-equipo-s16">
                            <input type="checkbox" name="activo" id="activo" value="1"
                                   <?= ($m['activo'] ?? 1) ? 'checked' : '' ?>
                                   class="admin-equipo-s17">
                            <label for="activo" class="admin-equipo-s18">Visible en la web</label>
                        </div>
                    </div>

                    <button type="submit" class="admin-equipo-s19">
                        <?= $member_edit ? '💾 Guardar Cambios' : '✅ Añadir al Equipo' ?>
                    </button>
                </form>
            </div>

<script type="application/json" id="page-data"><?= json_encode(['roleDefaults' => $roles_disponibles], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
<script src="/public/js/pages/admin-equipo.js?v=<?= @filemtime(__DIR__ . '/../public/js/pages/admin-equipo.js') ?: time() ?>" defer></script>

            <?php endif; ?>

        </main>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
