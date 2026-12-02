<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../core/admin_log.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['role'] !== 'admin') {
    header("Location: /admin_login.php"); exit;
}
$stmt_auth = $conn->prepare("SELECT current_session_id FROM users WHERE id=:id");
$stmt_auth->execute(['id' => $_SESSION['user_id']]);
$auth_db = $stmt_auth->fetch();
if (!$auth_db || $auth_db['current_session_id'] !== session_id()) {
    session_destroy(); header("Location: /admin_login.php"); exit;
}

admin_log_asegurar_tabla($conn);

// ── Filtros (GET) ────────────────────────────────────────────────────────────
$f_user      = trim($_GET['usuario']   ?? '');
$f_seccion   = trim($_GET['seccion']   ?? '');
$f_resultado = $_GET['resultado'] ?? '';
$f_q         = trim($_GET['q']         ?? '');
$f_desde     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : '';
$f_hasta     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : '';
$pagina      = max(1, (int)($_GET['p'] ?? 1));
$por_pagina  = 50;

$where = []; $params = [];
if ($f_user !== '')    { $where[] = 'username LIKE ?'; $params[] = '%' . $f_user . '%'; }
if ($f_seccion !== '') { $where[] = 'seccion = ?';     $params[] = $f_seccion; }
if (in_array($f_resultado, ['ok', 'error'], true)) { $where[] = 'resultado = ?'; $params[] = $f_resultado; }
if ($f_q !== '')       { $where[] = '(accion LIKE ? OR objeto LIKE ? OR detalle LIKE ? OR ip LIKE ?)'; array_push($params, "%$f_q%", "%$f_q%", "%$f_q%", "%$f_q%"); }
if ($f_desde !== '')   { $where[] = 'created_at >= ?'; $params[] = $f_desde . ' 00:00:00'; }
if ($f_hasta !== '')   { $where[] = 'created_at <= ?'; $params[] = $f_hasta . ' 23:59:59'; }
$sql_where = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$error = '';
$logs = []; $total = 0; $secciones = [];
try {
    $st = $conn->prepare("SELECT COUNT(*) FROM admin_logs $sql_where");
    $st->execute($params);
    $total = (int)$st->fetchColumn();

    $paginas = max(1, (int)ceil($total / $por_pagina));
    $pagina  = min($pagina, $paginas);
    $offset  = ($pagina - 1) * $por_pagina;

    $st = $conn->prepare("SELECT * FROM admin_logs $sql_where ORDER BY id DESC LIMIT $por_pagina OFFSET $offset");
    $st->execute($params);
    $logs = $st->fetchAll();

    $secciones = $conn->query("SELECT DISTINCT seccion FROM admin_logs ORDER BY seccion")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    error_log('[registro] ' . $e->getMessage());
    $error = 'No se pudo leer el registro. ¿Existe la tabla admin_logs?';
    $paginas = 1;
}

// Enlace de paginación conservando los filtros
$qs = function (int $p) {
    $q = $_GET; $q['p'] = $p;
    return '?' . http_build_query($q);
};

$page_title   = "Registro de acciones — Admin";
$extra_css    = ['admin', 'pages/admin-registro'];
$current_page = 'registro';
include __DIR__ . '/../includes/header.php';
?>
<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">
            <div class="admin-header"><h1>🧾 Registro de acciones</h1></div>

            <?php if ($error): ?><div class="reg-error"><?= esc($error) ?></div><?php endif; ?>

            <div class="admin-panel-section">
                <form method="GET" class="reg-filtros">
                    <input type="text" name="usuario" value="<?= esc($f_user) ?>" placeholder="Usuario">
                    <select name="seccion">
                        <option value="">Todas las secciones</option>
                        <?php foreach ($secciones as $s): ?>
                            <option value="<?= esc($s) ?>" <?= $s === $f_seccion ? 'selected' : '' ?>><?= esc($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="resultado">
                        <option value="">Cualquier resultado</option>
                        <option value="ok"    <?= $f_resultado === 'ok'    ? 'selected' : '' ?>>Correcto</option>
                        <option value="error" <?= $f_resultado === 'error' ? 'selected' : '' ?>>Con error</option>
                    </select>
                    <input type="date" name="desde" value="<?= esc($f_desde) ?>" title="Desde">
                    <input type="date" name="hasta" value="<?= esc($f_hasta) ?>" title="Hasta">
                    <input type="text" name="q" value="<?= esc($f_q) ?>" placeholder="Buscar en acción, objeto, detalle o IP">
                    <button type="submit">Filtrar</button>
                    <a href="/admin/registro.php" class="reg-limpiar">Limpiar</a>
                </form>

                <p class="reg-total"><?= number_format($total, 0, ',', '.') ?> entradas<?= $total > $por_pagina ? " · página $pagina de $paginas" : '' ?></p>

                <table class="reg-tabla">
                    <thead><tr>
                        <th>Fecha</th><th>Usuario</th><th>Sección</th><th>Acción</th>
                        <th>Objeto</th><th>Resultado</th><th>IP</th><th class="reg-th-mas"></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td class="reg-nowrap"><?= esc(date('d/m/Y H:i:s', strtotime($l['created_at']))) ?></td>
                            <td><?= esc($l['username'] ?? '—') ?></td>
                            <td><span class="reg-seccion"><?= esc($l['seccion']) ?></span></td>
                            <td><?= esc($l['accion']) ?></td>
                            <td class="reg-objeto" title="<?= esc($l['objeto'] ?? '') ?>"><?= esc($l['objeto'] ?? '') ?></td>
                            <td><span class="reg-res reg-res--<?= esc($l['resultado']) ?>"><?= $l['resultado'] === 'ok' ? 'OK' : 'Error' ?></span></td>
                            <td class="reg-nowrap"><?= esc($l['ip'] ?? '') ?></td>
                            <td class="reg-td-mas">
                                <button type="button" class="reg-btn-mas"
                                    data-id="<?= (int)$l['id'] ?>"
                                    data-fecha="<?= esc(date('d/m/Y H:i:s', strtotime($l['created_at']))) ?>"
                                    data-usuario="<?= esc($l['username'] ?? '—') ?>"
                                    data-seccion="<?= esc($l['seccion']) ?>"
                                    data-accion="<?= esc($l['accion']) ?>"
                                    data-objeto="<?= esc($l['objeto'] ?? '') ?>"
                                    data-resultado="<?= esc($l['resultado']) ?>"
                                    data-ip="<?= esc($l['ip'] ?? '') ?>"
                                    data-detalle="<?= esc($l['detalle'] ?? '') ?>">Ver más</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="8" class="reg-vacio">No hay entradas con esos filtros.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>

                <?php if ($paginas > 1): ?>
                <div class="reg-paginas">
                    <?php if ($pagina > 1): ?><a href="<?= esc($qs($pagina - 1)) ?>">← Anterior</a><?php endif; ?>
                    <span>Página <?= $pagina ?> de <?= $paginas ?></span>
                    <?php if ($pagina < $paginas): ?><a href="<?= esc($qs($pagina + 1)) ?>">Siguiente →</a><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<!-- Ventana flotante «Ver más» (mismo estilo que las de noticias/actualizaciones) -->
<div id="regModal" class="reg-modal-overlay" aria-hidden="true">
    <div class="reg-modal-box" role="dialog" aria-modal="true" aria-labelledby="regModalTitulo">
        <button type="button" class="reg-modal-close" id="regModalClose" aria-label="Cerrar">✖</button>
        <span class="reg-modal-sub" id="regModalSub"></span>
        <h2 class="reg-modal-title" id="regModalTitulo">Detalle de la acción</h2>
        <dl class="reg-modal-datos" id="regModalDatos"></dl>
        <p class="reg-modal-label">Detalle</p>
        <div class="reg-modal-detalle" id="regModalDetalle"></div>
    </div>
</div>
<script src="/public/js/pages/admin-registro.js?v=<?= @filemtime(__DIR__ . '/../public/js/pages/admin-registro.js') ?: time() ?>" defer></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
