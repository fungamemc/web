<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';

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
admin_log_post($conn, 'sanciones');

expirar_sanciones_vencidas($conn);


$error = $success = '';

// Eliminar sanción
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    verify_csrf();
    $conn->prepare("DELETE FROM sanciones WHERE id = ?")->execute([(int)$_POST['delete_id']]);
    $success = "Sanción eliminada.";
}

// Crear sanción manual
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear'])) {
    verify_csrf();
    $tipo_creado = $_POST['tipo'] ?? 'Warn';
    $stmt = $conn->prepare("INSERT INTO sanciones (origen, tipo, jugador, staff, motivo, duracion, servidor, activa) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $_POST['origen']   ?? 'minecraft',
        $tipo_creado,
        trim($_POST['jugador']  ?? ''),
        trim($_POST['staff']    ?? $_SESSION['username']),
        trim($_POST['motivo']   ?? ''),
        trim($_POST['duracion'] ?? 'Permanente'),
        trim($_POST['servidor'] ?? ''),
        activa_inicial_para_tipo($tipo_creado),
    ]);
    $success = "Sanción creada.";
}

try {
    $sanciones = $conn->query("SELECT * FROM sanciones ORDER BY created_at DESC")->fetchAll();
} catch (PDOException $e) {
    $sanciones = [];
    $error = "Error: " . $e->getMessage();
}

$page_title = "Sanciones — Admin";
$extra_css  = ['admin', 'pages/admin-sanciones'];
$current_page = 'sanciones';
        include __DIR__ . "/../includes/header.php";
?>
<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">
            <div class="admin-header"><h1>⚖️ Gestión de Sanciones</h1></div>

            <?php if ($success): ?><div class="admin-sanciones-s1"><?= esc($success) ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="admin-sanciones-s2"><?= esc($error) ?></div><?php endif; ?>

            <div class="admin-panel-section admin-sanciones-s3">
                <h3 class="admin-sanciones-s4">➕ Añadir Sanción Manual</h3>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="crear" value="1">
                    <div class="admin-sanciones-s5">
                        <div>
                            <label class="admin-sanciones-s6">Origen</label>
                            <select name="origen" class="fi admin-sanciones-s7">
                                <option value="minecraft">⛏️ Minecraft</option>
                                <option value="discord">💬 Discord</option>
                            </select>
                        </div>
                        <div>
                            <label class="admin-sanciones-s6">Tipo</label>
                            <select name="tipo" class="admin-sanciones-s7">
                                <?php foreach (['Ban','TempBan','Mute','TempMute','Warn','Kick'] as $t): ?>
                                    <option value="<?= $t ?>"><?= $t ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div><label class="admin-sanciones-s6">Jugador / Usuario</label>
                            <input type="text" name="jugador" required placeholder="Nick" class="admin-sanciones-s7"></div>
                        <div><label class="admin-sanciones-s6">Staff que sanciona</label>
                            <input type="text" name="staff" value="<?= esc($_SESSION['username']) ?>" class="admin-sanciones-s7"></div>
                        <div><label class="admin-sanciones-s6">Motivo</label>
                            <input type="text" name="motivo" required placeholder="Motivo de la sanción" class="admin-sanciones-s7"></div>
                        <div><label class="admin-sanciones-s6">Duración</label>
                            <input type="text" name="duracion" value="Permanente" placeholder="Ej: 7d, 30d, Permanente" class="admin-sanciones-s7"></div>
                        <div><label class="admin-sanciones-s6">Servidor</label>
                            <input type="text" name="servidor" placeholder="survival, discord…" class="admin-sanciones-s7"></div>
                    </div>
                    <button type="submit" class="admin-sanciones-s8">Crear Sanción</button>
                </form>
            </div>

            <div class="admin-panel-section">
                <h3 class="admin-sanciones-s4">📋 Historial (<?= count($sanciones) ?>)</h3>
                <table class="admin-sanciones-s9">
                    <thead><tr>
                        <th class="admin-sanciones-s10">Origen</th>
                        <th class="admin-sanciones-s10">Tipo</th>
                        <th class="admin-sanciones-s10">Jugador</th>
                        <th class="admin-sanciones-s10">Staff</th>
                        <th class="admin-sanciones-s10">Motivo</th>
                        <th class="admin-sanciones-s10">Duración</th>
                        <th class="admin-sanciones-s10">Fecha</th>
                        <th class="admin-sanciones-s10">Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($sanciones as $s): ?>
                    <tr>
                        <td class="admin-sanciones-s11"><?= $s['origen'] === 'discord' ? '💬' : '⛏️' ?> <?= esc(ucfirst($s['origen'])) ?></td>
                        <td class="admin-sanciones-s11"><span class="sancion-badge badge-<?= esc($s['tipo']) ?>"><?= esc($s['tipo']) ?></span></td>
                        <td class="admin-sanciones-s12"><?= esc($s['jugador']) ?></td>
                        <td class="admin-sanciones-s13"><?= esc($s['staff']) ?></td>
                        <td class="admin-sanciones-s14"><?= esc($s['motivo']) ?></td>
                        <td class="admin-sanciones-s15"><?= esc($s['duracion']) ?></td>
                        <td class="admin-sanciones-s16"><?= date('d/m/Y H:i', strtotime($s['created_at'])) ?></td>
                        <td class="admin-sanciones-s11">
                            <form method="POST" class="admin-sanciones-s17" onsubmit="return confirm('¿Eliminar?')">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="delete_id" value="<?= (int)$s['id'] ?>">
                                <button type="submit" class="admin-sanciones-s18">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($sanciones)): ?>
                    <tr><td colspan="8" class="admin-sanciones-s19">Sin sanciones registradas.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
