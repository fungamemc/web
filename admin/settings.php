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
admin_log_post($conn, 'settings');

$error = $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_once __DIR__ . '/../core/sanear_html.php';
    // Solo se guardan estas claves (se crean si no existen)
    $claves = ['site_name', 'maintenance_mode', 'tienda_cuadro_activo', 'tienda_cuadro_etiqueta', 'tienda_cuadro_titulo',
               'tienda_cuadro_texto', 'tienda_cuadro_btn_texto', 'tienda_cuadro_btn_url'];
    $valores = [];
    foreach ($claves as $k) {
        if (!array_key_exists($k, $_POST)) continue;
        $v = trim((string) $_POST[$k]);
        if ($k === 'tienda_cuadro_texto') $v = sanear_html($v);   // el texto del cuadro admite HTML
        $valores[$k] = $v;
    }
    if (($valores['tienda_cuadro_btn_url'] ?? '') !== '' && url_segura($valores['tienda_cuadro_btn_url']) === null) {
        $error = "El enlace del botón no es válido (usa https://… o una ruta como /tienda/llaves).";
    } else {
        try {
            $conn->beginTransaction();
            $st = $conn->prepare("INSERT INTO settings (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
            foreach ($valores as $k => $v) $st->execute([$k, $v]);
            $conn->commit();
            $success = "Configuración guardada correctamente.";
        } catch (PDOException $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $error = "Error al guardar: " . $e->getMessage();
        }
    }
}

try {
    $settings = $conn->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $settings = [];
    $error = "Error al cargar configuración: " . $e->getMessage();
}

$page_title   = "Ajustes del Sistema";
$extra_css    = ['admin', 'pages/admin-settings'];
$current_page = 'settings';
include __DIR__ . '/../includes/header.php';
?>
<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">
            <div class="admin-header"><h1>⚙️ Configuración Global</h1></div>
            <div class="admin-panel-section">
                <?php if ($success): ?><div class="admin-settings-s1"><?= esc($success) ?></div><?php endif; ?>
                <?php if ($error):   ?><div class="admin-settings-s2"><?= esc($error) ?></div><?php endif; ?>

                <form method="POST" class="admin-settings-s3">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">

                    <div>
                        <label class="admin-settings-s4">Nombre del Sitio</label>
                        <input type="text" name="site_name" value="<?= esc($settings['site_name'] ?? 'FunGameMC') ?>" required
                               class="admin-settings-s5">
                    </div>

                    <div>
                        <label class="admin-settings-s4">Modo Mantenimiento</label>
                        <select name="maintenance_mode" class="admin-settings-s5">
                            <option value="0" <?= ($settings['maintenance_mode']??'0')==='0'?'selected':'' ?>>Desactivado — Sitio público</option>
                            <option value="1" <?= ($settings['maintenance_mode']??'0')==='1'?'selected':'' ?>>Activado — Solo administradores</option>
                        </select>
                    </div>

                    <fieldset class="admin-settings-box">
                        <legend>🛒 Cuadro destacado del inicio de la tienda</legend>
                        <p class="admin-settings-hint">Es el cuadro grande que sale arriba en <b>/tienda</b> (sustituye a «compras recientes», «MVP del mes» y «más vendidos»). Cámbialo cuando quieras: una oferta de Navidad, un evento, un aviso… Si dejas título y texto vacíos se ve un mensaje de bienvenida.</p>

                        <div>
                            <label class="admin-settings-s4">Mostrar el cuadro</label>
                            <select name="tienda_cuadro_activo" class="admin-settings-s5">
                                <option value="1" <?= ($settings['tienda_cuadro_activo'] ?? '1') !== '0' ? 'selected' : '' ?>>Sí — visible en el inicio</option>
                                <option value="0" <?= ($settings['tienda_cuadro_activo'] ?? '1') === '0' ? 'selected' : '' ?>>No — ocultarlo</option>
                            </select>
                        </div>
                        <div>
                            <label class="admin-settings-s4">Etiqueta pequeña (opcional)</label>
                            <input type="text" name="tienda_cuadro_etiqueta" maxlength="60" class="admin-settings-s5" placeholder="Oferta de Navidad"
                                   value="<?= esc($settings['tienda_cuadro_etiqueta'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="admin-settings-s4">Título</label>
                            <input type="text" name="tienda_cuadro_titulo" maxlength="120" class="admin-settings-s5" placeholder="¡-20% en todas las llaves!"
                                   value="<?= esc($settings['tienda_cuadro_titulo'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="admin-settings-s4">Texto (admite HTML)</label>
                            <textarea name="tienda_cuadro_texto" rows="4" class="admin-settings-s5" placeholder="&lt;p&gt;Solo hasta el 6 de enero. &lt;b&gt;¡No te lo pierdas!&lt;/b&gt;&lt;/p&gt;"><?= esc($settings['tienda_cuadro_texto'] ?? '') ?></textarea>
                            <span class="admin-settings-hint">Etiquetas permitidas: &lt;p&gt;, &lt;b&gt;, &lt;strong&gt;, &lt;em&gt;, &lt;br&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;a href="…"&gt;…</span>
                        </div>
                        <div class="admin-settings-row">
                            <div>
                                <label class="admin-settings-s4">Texto del botón (opcional)</label>
                                <input type="text" name="tienda_cuadro_btn_texto" maxlength="40" class="admin-settings-s5" placeholder="Ver ofertas"
                                       value="<?= esc($settings['tienda_cuadro_btn_texto'] ?? '') ?>">
                            </div>
                            <div>
                                <label class="admin-settings-s4">Enlace del botón</label>
                                <input type="text" name="tienda_cuadro_btn_url" maxlength="300" class="admin-settings-s5" placeholder="/tienda/survival_custom/llaves"
                                       value="<?= esc($settings['tienda_cuadro_btn_url'] ?? '') ?>">
                            </div>
                        </div>
                    </fieldset>

                    <button type="submit" class="admin-settings-s6">Guardar Cambios</button>
                </form>
            </div>
        </main>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
