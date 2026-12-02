<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../core/rcon.php';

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
admin_log_post($conn, 'console');

$output  = '';
$error   = '';
$blocked = ['stop', 'restart', 'reload'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['command'])) {
    verify_csrf();
    $cmd       = trim($_POST['command']);
    $cmd_lower = strtolower(explode(' ', $cmd)[0]);

    if (in_array($cmd_lower, $blocked)) {
        $error = "Comando bloqueado por seguridad: $cmd_lower";
    } else {
        try {
            $rcon   = new Rcon($_ENV['RCON_HOST'], (int)$_ENV['RCON_PORT'], $_ENV['RCON_PASSWORD']);
            $output = $rcon->command($cmd) ?? '(sin respuesta del servidor)';
        } catch (Exception $e) {
            $error = "Error RCON: " . $e->getMessage();
        }
    }
}

$page_title   = "Consola RCON";
$extra_css    = ['admin', 'pages/admin-console'];
$current_page = 'console';
include __DIR__ . '/../includes/header.php';
?>
<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">
            <div class="admin-header">
                <div>
                    <h1>💻 Consola RCON</h1>
                    <p class="admin-console-s1">Ejecuta comandos directamente en el servidor Minecraft.</p>
                </div>
            </div>
            <div class="admin-panel-section">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                    <div class="admin-console-s2">
                        <input type="text" name="command" autofocus
                               value="<?= esc($_POST['command'] ?? '') ?>"
                               placeholder="Ej: lp user Steve parent add vip"
                               class="admin-console-s3">
                        <button type="submit" class="admin-console-s4">Ejecutar</button>
                    </div>
                </form>

                <?php if ($error): ?>
                    <div class="admin-console-s5"><?= esc($error) ?></div>
                <?php endif; ?>

                <?php if ($output !== ''): ?>
                    <div class="admin-console-s6">
                        <p class="admin-console-s7">Respuesta del servidor:</p>
                        <pre class="admin-console-s8"><?= esc($output) ?></pre>
                    </div>
                <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error): ?>
                    <div class="admin-console-s9">(sin respuesta)</div>
                <?php endif; ?>

                <div class="admin-console-s10">
                    <p class="admin-console-s11">⚠️ Comandos bloqueados por seguridad: <code><?= implode(', ', $blocked) ?></code></p>
                </div>
            </div>
        </main>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
