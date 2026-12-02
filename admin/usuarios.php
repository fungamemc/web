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
admin_log_post($conn, 'usuarios');

$error = $success = '';
$view  = $_GET['view'] ?? 'list'; // list | detail
$uid   = isset($_GET['uid']) ? (int)$_GET['uid'] : 0;

// ── Acciones POST ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act    = $_POST['action'] ?? '';
    $target = (int)($_POST['user_id'] ?? 0);

    if ($target === (int)$_SESSION['user_id'] && in_array($act, ['ban','delete','set_role'])) {
        $error = "No puedes modificar tu propia cuenta.";
    } else {
        try {
            switch ($act) {
                case 'ban':
                    $conn->prepare("UPDATE users SET role='banned' WHERE id=?")->execute([$target]);
                    $success = "Usuario baneado.";
                    break;
                case 'unban':
                    $conn->prepare("UPDATE users SET role='user' WHERE id=?")->execute([$target]);
                    $success = "Usuario desbaneado.";
                    break;
                case 'set_role':
                    $new_role = in_array($_POST['role'] ?? '', ['user','admin','banned']) ? $_POST['role'] : 'user';
                    $conn->prepare("UPDATE users SET role=? WHERE id=?")->execute([$new_role, $target]);
                    $success = "Rol actualizado.";
                    break;
                case 'edit_user':
                    $new_username = trim($_POST['username'] ?? '');
                    $new_email    = trim($_POST['email']    ?? '');
                    if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $new_username)) {
                        $error = "Nombre de usuario inválido.";
                        break;
                    }
                    if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
                        $error = "Email inválido.";
                        break;
                    }
                    // Check duplicates
                    $chk = $conn->prepare("SELECT id FROM users WHERE (username=? OR email=?) AND id!=?");
                    $chk->execute([$new_username, $new_email, $target]);
                    if ($chk->fetch()) { $error = "Ese usuario o email ya está en uso."; break; }
                    $conn->prepare("UPDATE users SET username=?, email=? WHERE id=?")->execute([$new_username, $new_email, $target]);
                    $success = "Datos actualizados.";
                    break;
                case 'reset_password':
                    $new_pass = $_POST['new_password'] ?? '';
                    if (strlen($new_pass) < 8) { $error = "Mínimo 8 caracteres."; break; }
                    $conn->prepare("UPDATE users SET password=?, reset_token=NULL, reset_expires=NULL, current_session_id=NULL WHERE id=?")
                         ->execute([password_hash($new_pass, PASSWORD_DEFAULT), $target]);
                    $success = "Contraseña restablecida. Se ha cerrado la sesión del usuario.";
                    break;
                case 'delete':
                    $conn->prepare("DELETE FROM users WHERE id=?")->execute([$target]);
                    $success = "Usuario eliminado.";
                    $view = 'list';
                    break;
                case 'ajustar_puntos':
                    $pts = (int)($_POST['puntos'] ?? 0);
                    $conn->prepare("INSERT INTO user_puntos (user_id, puntos) VALUES (?,?)
                                    ON DUPLICATE KEY UPDATE puntos = GREATEST(0, puntos + ?)")
                         ->execute([$target, max(0, $pts), $pts]);
                    $success = "Puntos ajustados.";
                    break;
            }
        } catch (PDOException $e) {
            $error = "Error BD: " . $e->getMessage();
        }
    }
    // Redirect to avoid resubmit, keep view/uid
    $qs = $view === 'detail' && $uid ? "?view=detail&uid={$uid}" : '';
    if (!$error) {
        header("Location: usuarios.php{$qs}&msg=" . urlencode($success)); exit;
    }
}

if (isset($_GET['msg'])) $success = htmlspecialchars($_GET['msg']);

// ── Búsqueda ─────────────────────────────────────────────────────────────────
$q = trim($_GET['q'] ?? '');

// ── Vista detalle de un usuario ───────────────────────────────────────────────
$user_detail = null;
$user_compras = [];
$user_puntos  = null;
$user_sanciones = [];

if ($view === 'detail' && $uid) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$uid]);
    $user_detail = $stmt->fetch();

    if (!$user_detail) { $view = 'list'; $uid = 0; }
    else {
        $stmt = $conn->prepare("
            SELECT c.*, p.nombre AS producto_nombre, p.precio AS producto_precio
            FROM compras c LEFT JOIN productos p ON c.producto_id = p.id
            WHERE c.user_id = ? ORDER BY c.created_at DESC
        ");
        $stmt->execute([$uid]);
        $user_compras = $stmt->fetchAll();

        $stmt = $conn->prepare("SELECT puntos, puntos_gastados FROM user_puntos WHERE user_id=?");
        $stmt->execute([$uid]);
        $user_puntos = $stmt->fetch() ?: ['puntos' => 0, 'puntos_gastados' => 0];

        $stmt = $conn->prepare("SELECT * FROM sanciones WHERE jugador=? ORDER BY created_at DESC");
        $stmt->execute([$user_detail['username']]);
        $user_sanciones = $stmt->fetchAll();
    }
}

// ── Lista de usuarios ─────────────────────────────────────────────────────────
$users = [];
if ($view === 'list') {
    if ($q) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE username LIKE ? OR email LIKE ? ORDER BY id DESC");
        $stmt->execute(["%$q%", "%$q%"]);
    } else {
        $stmt = $conn->query("SELECT * FROM users ORDER BY id DESC");
    }
    $users = $stmt->fetchAll();
}

$page_title   = "Gestión de Usuarios";
$extra_css    = ['admin', 'pages/admin-usuarios'];
$current_page = 'usuarios';
include __DIR__ . '/../includes/header.php';
?>


<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">

            <div class="admin-header">
                <h1>👥 <?= $view === 'detail' && $user_detail ? 'Usuario: ' . esc($user_detail['username']) : 'Usuarios Registrados' ?></h1>
                <?php if ($view === 'detail'): ?>
                    <a href="usuarios.php" class="admin-usuarios-s1">← Volver a la lista</a>
                <?php endif; ?>
            </div>

            <?php if ($success): ?><div class="admin-usuarios-s2"><?= esc($success) ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="admin-usuarios-s3"><?= esc($error) ?></div><?php endif; ?>

            <?php if ($view === 'list'): ?>
            
            <div class="admin-panel-section">
                
                <form method="GET" class="admin-usuarios-s4">
                    <input type="text" name="q" value="<?= esc($q) ?>" placeholder="Buscar por nombre o email…"
                           class="admin-usuarios-s5">
                    <button type="submit" class="admin-usuarios-s6">Buscar</button>
                    <?php if ($q): ?>
                        <a href="usuarios.php" class="admin-usuarios-s7">✕</a>
                    <?php endif; ?>
                </form>
                <?php if ($q): ?>
                    <p class="admin-usuarios-s8"><?= count($users) ?> resultado(s) para "<strong class="admin-usuarios-s9"><?= esc($q) ?></strong>"</p>
                <?php endif; ?>

                <div class="admin-usuarios-s10">
                <table class="admin-usuarios-s11">
                    <colgroup>
                        <col class="uc-id"><col class="uc-user"><col class="uc-mail"><col class="uc-rol">
                        <col class="uc-fecha"><col class="uc-acceso"><col class="uc-acc">
                    </colgroup>
                    <thead><tr>
                        <th class="admin-usuarios-s12">ID</th>
                        <th class="admin-usuarios-s12">Usuario</th>
                        <th class="admin-usuarios-s12">Email</th>
                        <th class="admin-usuarios-s12">Rol</th>
                        <th class="admin-usuarios-s12">Registrado</th>
                        <th class="admin-usuarios-s12">Último acceso</th>
                        <th class="admin-usuarios-s13">Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($users as $u):
                        $role_color = $u['role']==='admin' ? '#ef4444' : ($u['role']==='banned' ? '#555' : '#00a8ff');
                        $role_bg    = $u['role']==='admin' ? 'rgba(239,68,68,.12)' : ($u['role']==='banned' ? 'rgba(100,100,100,.15)' : 'rgba(0,168,255,.1)');
                    ?>
                    <tr>
                        <td class="admin-usuarios-s14">#<?= (int)$u['id'] ?></td>
                        <td class="admin-usuarios-s15">
                            <img src="https://minotar.net/helm/<?= urlencode($u['username']) ?>/24.png" alt="" class="admin-usuarios-s16">
                            <?= esc($u['username']) ?>
                        </td>
                        <td class="admin-usuarios-s17" title="<?= esc($u['email']) ?>"><?= esc($u['email']) ?></td>
                        <td class="admin-usuarios-s18">
                            <span class="usr-badge" style="color:<?= $role_color ?>;background:<?= $role_bg ?>;border:1px solid <?= $role_color ?>44">
                                <?= esc(strtoupper($u['role'])) ?>
                            </span>
                        </td>
                        <td class="admin-usuarios-s19"><?= date('d/m/Y', strtotime($u['created_at'])) ?></td>
                        <td class="admin-usuarios-s19"><?= $u['last_login'] ? date('d/m/Y H:i', strtotime($u['last_login'])) : '—' ?></td>
                        <td class="admin-usuarios-s20">
                            <a href="?view=detail&uid=<?= (int)$u['id'] ?>"
                               class="admin-usuarios-s21">
                                Ver detalles →
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($users)): ?>
                    <tr><td colspan="7" class="admin-usuarios-s22">Sin usuarios<?= $q ? ' para esa búsqueda' : '' ?>.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </div>

            <?php elseif ($view === 'detail' && $user_detail): ?>

            
            <div class="admin-usuarios-s23">
                <?php
                $total_compras_u  = count($user_compras);
                $total_gastado_u  = array_sum(array_column($user_compras, 'producto_precio'));
                $compras_pagadas  = count(array_filter($user_compras, fn($c) => $c['estado']==='pagado'));
                $stats_u = [
                    ['🛒', $total_compras_u,                         'Compras',   '#df55ff'],
                    ['✅', $compras_pagadas,                         'Pagadas',   '#00d28a'],
                    ['💰', number_format($total_gastado_u, 2) . '€', 'Gastado',   '#ffaa00'],
                    ['⭐', number_format($user_puntos['puntos']),    'Puntos',    '#fbbf24'],
                    ['⚠️', count($user_sanciones),                  'Sanciones', '#ef4444'],
                ];
                foreach ($stats_u as $s): ?>
                <div class="stat-mini" style="border-left:3px solid <?= $s[3] ?>">
                    <span class="admin-usuarios-s24"><?= $s[0] ?></span>
                    <div><div class="sm-val"><?= $s[1] ?></div><div class="sm-lbl"><?= $s[2] ?></div></div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="detail-grid">

                <div class="admin-usuarios-s25">

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s26">📋 Datos de la cuenta</h3>
                        <div class="admin-usuarios-s27">
                            <img src="https://minotar.net/helm/<?= urlencode($user_detail['username']) ?>/64.png"
                                 alt="" class="admin-usuarios-s28">
                            <div>
                                <div class="admin-usuarios-s29"><?= esc($user_detail['username']) ?></div>
                                <div class="admin-usuarios-s30"><?= esc($user_detail['email']) ?></div>
                                <div class="admin-usuarios-s31">
                                    <?php
                                    $rc = $user_detail['role']==='admin' ? '#ef4444' : ($user_detail['role']==='banned' ? '#555' : '#00a8ff');
                                    ?>
                                    <span class="usr-badge" style="color:<?= $rc ?>;background:<?= $rc ?>15;border:1px solid <?= $rc ?>44">
                                        <?= esc(strtoupper($user_detail['role'])) ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="admin-usuarios-s32">
                            <div>Registrado: <span class="admin-usuarios-s9"><?= date('d/m/Y H:i', strtotime($user_detail['created_at'])) ?></span></div>
                            <div>Último acceso: <span class="admin-usuarios-s9"><?= $user_detail['last_login'] ? date('d/m/Y H:i', strtotime($user_detail['last_login'])) : '—' ?></span></div>
                            <div>IP: <span class="admin-usuarios-s33"><?= esc($user_detail['last_ip'] ?? '—') ?></span></div>
                        </div>
                    </div>

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s26">✏️ Editar datos</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="edit_user">
                            <input type="hidden" name="user_id" value="<?= (int)$user_detail['id'] ?>">
                            <div class="fg"><label>Usuario</label>
                                <input type="text" name="username" class="fi" value="<?= esc($user_detail['username']) ?>" required></div>
                            <div class="fg"><label>Email</label>
                                <input type="email" name="email" class="fi" value="<?= esc($user_detail['email']) ?>" required></div>
                            <button type="submit" class="admin-usuarios-s34">Guardar cambios</button>
                        </form>
                    </div>

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s26">🔑 Rol y acceso</h3>
                        <form method="POST" class="admin-usuarios-s35">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="set_role">
                            <input type="hidden" name="user_id" value="<?= (int)$user_detail['id'] ?>">
                            <select name="role" class="fi admin-usuarios-s36">
                                <?php foreach (['user'=>'Usuario','admin'=>'Administrador','banned'=>'Baneado'] as $r => $l): ?>
                                <option value="<?= $r ?>" <?= $user_detail['role']===$r?'selected':'' ?>><?= $l ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="admin-usuarios-s37">Cambiar rol</button>
                        </form>
                    </div>

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s26">🔒 Nueva contraseña</h3>
                        <form method="POST" class="admin-usuarios-s35">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="reset_password">
                            <input type="hidden" name="user_id" value="<?= (int)$user_detail['id'] ?>">
                            <input type="password" name="new_password" class="fi admin-usuarios-s36" placeholder="Mínimo 8 caracteres" required>
                            <button type="submit" onclick="return confirm('¿Resetear contraseña?')"
                                    class="admin-usuarios-s38">Resetear</button>
                        </form>
                        <p class="admin-usuarios-s39">Se cerrará la sesión activa del usuario.</p>
                    </div>

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s40">⭐ Puntos</h3>
                        <p class="admin-usuarios-s8">
                            Actuales: <strong class="admin-usuarios-s41"><?= number_format($user_puntos['puntos']) ?></strong> ·
                            Gastados: <strong class="admin-usuarios-s9"><?= number_format($user_puntos['puntos_gastados']) ?></strong>
                        </p>
                        <form method="POST" class="admin-usuarios-s42">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="ajustar_puntos">
                            <input type="hidden" name="user_id" value="<?= (int)$user_detail['id'] ?>">
                            <input type="number" name="puntos" class="fi admin-usuarios-s36" placeholder="Ej: 50 o -50">
                            <button type="submit" class="admin-usuarios-s43">Aplicar</button>
                        </form>
                        <p class="admin-usuarios-s44">Usa número negativo para restar puntos.</p>
                    </div>

                    <div class="admin-panel-section admin-usuarios-s45">
                        <h3 class="admin-usuarios-s46">⛔ Zona peligrosa</h3>
                        <form method="POST" onsubmit="return confirm('¿ELIMINAR permanentemente a <?= esc(addslashes($user_detail['username'])) ?>? Esta acción no se puede deshacer.')">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="user_id" value="<?= (int)$user_detail['id'] ?>">
                            <button type="submit" class="admin-usuarios-s47">
                                🗑️ Eliminar cuenta permanentemente
                            </button>
                        </form>
                    </div>
                </div>

                <div class="admin-usuarios-s25">

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s26">🛒 Historial de compras</h3>
                        <?php if (empty($user_compras)): ?>
                            <p class="admin-usuarios-s48">Sin compras registradas.</p>
                        <?php else: ?>
                        <div class="admin-usuarios-s49">
                            <?php foreach ($user_compras as $c):
                                $ec = $c['estado']==='pagado' ? '#2ecc71' : '#f1c40f';
                            ?>
                            <div class="admin-usuarios-s50">
                                <div class="admin-usuarios-s51">
                                    <div class="admin-usuarios-s52"><?= esc($c['producto_nombre'] ?? '—') ?></div>
                                    <div class="admin-usuarios-s53"><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?> · Nick: <?= esc($c['minecraft_nick']) ?></div>
                                </div>
                                <div class="admin-usuarios-s54">
                                    <div class="admin-usuarios-s55"><?= number_format($c['producto_precio'] ?? 0, 2) ?>€</div>
                                    <span class="admin-usuarios-s56" style="color:<?= $ec ?>;background:<?= $ec ?>15;border:1px solid <?= $ec ?>44">
                                        <?= esc(ucfirst($c['estado'])) ?>
                                    </span>
                                    <?= $c['entregado'] ? ' ✅' : ' ⏳' ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="admin-panel-section">
                        <h3 class="admin-usuarios-s26">⚠️ Sanciones</h3>
                        <?php if (empty($user_sanciones)): ?>
                            <p class="admin-usuarios-s48">Sin sanciones registradas.</p>
                        <?php else: ?>
                        <div class="admin-usuarios-s49">
                            <?php foreach ($user_sanciones as $s):
                                $sc = $s['activa'] ? '#ef4444' : '#475569';
                            ?>
                            <div class="admin-usuarios-s57" style="border:1px solid <?= $sc ?>33">
                                <div class="admin-usuarios-s58">
                                    <span class="admin-usuarios-s59" style="color:<?= $sc ?>"><?= esc($s['tipo']) ?></span>
                                    <span class="admin-usuarios-s60"><?= date('d/m/Y', strtotime($s['created_at'])) ?></span>
                                </div>
                                <div class="admin-usuarios-s61">Motivo: <?= esc($s['motivo']) ?></div>
                                <div class="admin-usuarios-s62">Staff: <?= esc($s['staff']) ?> · Duración: <?= esc($s['duracion']) ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
            <?php endif; ?>

        </main>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
