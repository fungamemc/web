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
require_once __DIR__ . '/../core/ingresos.php';
admin_log_post($conn, 'store');

$error = $success = '';

// ── Acciones POST ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['action'] ?? '';
    $cid = (int)($_POST['compra_id'] ?? 0);

    if ($act === 'delete' && $cid) {
        try {
            $conn->prepare("DELETE FROM compras WHERE id=?")->execute([$cid]);
            $success = "Compra #$cid eliminada.";
        } catch (PDOException $e) {
            $error = "Error al eliminar: " . $e->getMessage();
        }

    } elseif ($act === 'entregar_manual' && $cid) {
        // Obtener compra + producto
        $stmt = $conn->prepare("
            SELECT c.*, p.comando_entrega, p.nombre AS producto_nombre
            FROM compras c JOIN productos p ON c.producto_id = p.id
            WHERE c.id = ?
        ");
        $stmt->execute([$cid]);
        $compra = $stmt->fetch();

        if (!$compra) {
            $error = "Compra no encontrada.";
        } else {
            $nick    = $compra['minecraft_nick'];
            $comando = str_replace(['{nick}', '{player}'], $nick, $compra['comando_entrega']);

            try {
                $rcon = new Rcon(
                    $_ENV['RCON_HOST']     ?? '127.0.0.1',
                    (int)($_ENV['RCON_PORT']     ?? 25575),
                    $_ENV['RCON_PASSWORD'] ?? ''
                );
                $respuesta = $rcon->command($comando);
                $conn->prepare("UPDATE compras SET entregado=1, entrega_lock=0 WHERE id=?")->execute([$cid]);
                $success = "✅ Entrega manual exitosa para #$cid ({$nick}). Respuesta: " . ($respuesta ?: '(sin respuesta)');
            } catch (RuntimeException $e) {
                $error = "❌ Error RCON: " . $e->getMessage() . ". El servidor puede estar apagado.";
            }
        }

    } elseif ($act === 'marcar_entregado' && $cid) {
        $conn->prepare("UPDATE compras SET entregado=1 WHERE id=?")->execute([$cid]);
        $success = "Compra #$cid marcada como entregada manualmente.";

    } elseif ($act === 'marcar_pagado' && $cid) {
        $conn->prepare("UPDATE compras SET estado='pagado' WHERE id=?")->execute([$cid]);
        $success = "Compra #$cid marcada como pagada.";
    }

    if (!$error) {
        header("Location: store.php?msg=" . urlencode($success) . "&filtro=" . urlencode($_POST['filtro'] ?? '')); exit;
    }
}

if (isset($_GET['msg'])) $success = htmlspecialchars($_GET['msg']);

// ── Filtros ───────────────────────────────────────────────────────────────────
$filtro  = $_GET['filtro']  ?? 'todas';
$buscar  = trim($_GET['q']  ?? '');

$where   = [];
$params  = [];

if ($filtro === 'pagadas')     { $where[] = "c.estado='pagado'"; }
if ($filtro === 'pendientes')  { $where[] = "c.estado='pendiente'"; }
if ($filtro === 'no_entregadas') { $where[] = "c.estado='pagado' AND c.entregado=0"; }

if ($buscar) {
    $where[] = "(c.minecraft_nick LIKE ? OR u.username LIKE ? OR p.nombre LIKE ?)";
    $params  = array_merge($params, ["%$buscar%", "%$buscar%", "%$buscar%"]);
}

$sql = "
    SELECT c.*, u.username, p.nombre AS producto_nombre, p.precio AS producto_precio, p.comando_entrega
    FROM compras c
    LEFT JOIN users u ON c.user_id = u.id
    LEFT JOIN productos p ON c.producto_id = p.id
    " . ($where ? "WHERE " . implode(" AND ", $where) : "") . "
    ORDER BY c.created_at DESC
";

try {
    $stmt   = $conn->prepare($sql);
    $stmt->execute($params);
    $compras = $stmt->fetchAll();
} catch (PDOException $e) {
    $compras = [];
    $error   = "Error al cargar compras: " . $e->getMessage();
}

// Stats rápidas
$stats = $conn->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(estado='pagado'), 0) AS pagadas,
        COALESCE(SUM(estado='pendiente'), 0) AS pendientes,
        COALESCE(SUM(estado='pagado' AND entregado=0), 0) AS sin_entregar
    FROM compras
")->fetch();

// Ingresos: se calculan sobre las compras que existen ahora mismo (core/ingresos.php),
// igual que en el dashboard. Si borras una compra, deja de contar al instante.
$stats['ingresos'] = Ingresos::total($conn);

$page_title   = "Historial de Compras";
$extra_css    = ['admin', 'pages/admin-store'];
$current_page = 'compras';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">

            <div class="admin-header">
                <h1>📋 Gestión de Compras</h1>
            </div>

            <?php if ($success): ?><div class="admin-store-s1"><?= esc($success) ?></div><?php endif; ?>
            <?php if ($error):   ?><div class="admin-store-s2"><?= esc($error) ?></div><?php endif; ?>

            <div class="admin-store-s3">
                <?php
                $st = [
                    ['🛒', number_format($stats['total']),                        'Total',          '#df55ff'],
                    ['✅', number_format($stats['pagadas']),                       'Pagadas',        '#00d28a'],
                    ['⏳', number_format($stats['pendientes']),                    'Pendientes',     '#f59e0b'],
                    ['⚠️', number_format($stats['sin_entregar']),                 'Sin entregar',   '#ef4444'],
                    ['💰', number_format($stats['ingresos'], 2) . '€',            'Ingresos',       '#ffaa00'],
                ];
                foreach ($st as $s): ?>
                <div class="admin-store-s4" style="border-left:3px solid <?= $s[3] ?>">
                    <span class="admin-store-s5"><?= $s[0] ?></span>
                    <div>
                        <div class="admin-store-s6"><?= $s[1] ?></div>
                        <div class="admin-store-s7"><?= $s[2] ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="admin-store-s8">
                <?php
                $filtros = ['todas'=>'Todas','pagadas'=>'Pagadas','pendientes'=>'Pendientes','no_entregadas'=>'⚠️ Sin entregar'];
                foreach ($filtros as $fk => $fl): ?>
                <a href="?filtro=<?= $fk ?>&q=<?= urlencode($buscar) ?>"
                   class="admin-store-s9" style="background:<?= $filtro===$fk ? '#00a8ff' : '#1e222a' ?>;color:<?= $filtro===$fk ? '#111' : '#64748b' ?>;border:1px solid <?= $filtro===$fk ? '#00a8ff' : '#2a2e38' ?>">
                    <?= $fl ?>
                </a>
                <?php endforeach; ?>

                <form method="GET" class="admin-store-s10">
                    <input type="hidden" name="filtro" value="<?= esc($filtro) ?>">
                    <input type="text" name="q" value="<?= esc($buscar) ?>"
                           placeholder="Nick, usuario, producto…"
                           class="admin-store-s11">
                    <button type="submit" class="admin-store-s12">Buscar</button>
                </form>
            </div>

            <div class="admin-panel-section store-table-wrap">
                <table class="store-table">
                    <colgroup>
                        <col class="store-col-id"><col class="store-col-user"><col class="store-col-prod"><col class="store-col-price">
                        <col class="store-col-date"><col class="store-col-state"><col class="store-col-deliv"><col class="store-col-actions">
                    </colgroup>
                    <thead><tr>
                        <?php foreach (['#','Usuario','Producto','Precio','Fecha','Estado','Entrega','Acciones'] as $h): ?>
                        <th class="store-th"><?= $h ?></th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                    <?php if (!empty($compras)): foreach ($compras as $c):
                        $ec = $c['estado']==='pagado' ? '#2ecc71' : '#f1c40f';
                    ?>
                    <tr>
                        <td class="store-td store-td--id" data-label="ID">#<?= (int)$c['id'] ?></td>
                        <td class="store-td store-td--user" data-label="Usuario">
                            <span class="store-main"><?= esc($c['username'] ?? '—') ?></span>
                            <span class="store-sub" title="Nick de Minecraft">⛏ <?= esc($c['minecraft_nick']) ?></span>
                        </td>
                        <td class="store-td store-td--prod" data-label="Producto">
                            <span class="store-main store-main--prod" title="<?= esc($c['producto_nombre'] ?? '') ?>"><?= esc($c['producto_nombre'] ?? '—') ?></span>
                            <span class="store-sub" title="<?= esc($c['paypal_email'] ?? '') ?>"><?= esc($c['paypal_email'] ?? '—') ?></span>
                        </td>
                        <td class="store-td store-td--price" data-label="Precio"><?= number_format($c['producto_precio'] ?? 0, 2) ?>€</td>
                        <td class="store-td store-td--date" data-label="Fecha">
                            <span class="store-date-d"><?= date('d/m/y', strtotime($c['created_at'])) ?></span>
                            <span class="store-date-t"><?= date('H:i', strtotime($c['created_at'])) ?></span>
                        </td>
                        <td class="store-td store-td--state" data-label="Estado">
                            <span class="admin-store-s24" style="color:<?= $ec ?>;background:<?= $ec ?>15;border:1px solid <?= $ec ?>44">
                                <?= esc(ucfirst($c['estado'])) ?>
                            </span>
                        </td>
                        <td class="store-td store-td--deliv" data-label="Entregado">
                            <?= $c['entregado'] ? '✅' : '<span class="admin-store-s32">⏳</span>' ?>
                        </td>
                        <td class="store-td store-td--actions" data-label="Acciones">
                            <div class="store-actions">
                                <?php if ($c['estado']==='pagado' && !$c['entregado']): ?>
                                <form method="POST" onsubmit="return confirm('¿Ejecutar entrega RCON para <?= esc(addslashes($c['minecraft_nick'])) ?>?')">
                                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="entregar_manual">
                                    <input type="hidden" name="compra_id" value="<?= (int)$c['id'] ?>">
                                    <input type="hidden" name="filtro" value="<?= esc($filtro) ?>">
                                    <button type="submit" class="store-btn store-btn--rcon" title="Entregar por RCON" aria-label="Entregar por RCON"><span class="store-btn__ico">🔄</span><span class="store-btn__txt">RCON</span></button>
                                </form>
                                
                                <form method="POST" onsubmit="return confirm('¿Marcar como entregado sin ejecutar RCON?')">
                                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="marcar_entregado">
                                    <input type="hidden" name="compra_id" value="<?= (int)$c['id'] ?>">
                                    <input type="hidden" name="filtro" value="<?= esc($filtro) ?>">
                                    <button type="submit" class="store-btn store-btn--manual" title="Marcar como entregado (sin RCON)" aria-label="Marcar como entregado"><span class="store-btn__ico">✔</span><span class="store-btn__txt">Manual</span></button>
                                </form>
                                <?php endif; ?>

                                <?php if ($c['estado']==='pendiente'): ?>
                                <form method="POST" onsubmit="return confirm('¿Marcar como pagada?')">
                                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="marcar_pagado">
                                    <input type="hidden" name="compra_id" value="<?= (int)$c['id'] ?>">
                                    <input type="hidden" name="filtro" value="<?= esc($filtro) ?>">
                                    <button type="submit" class="store-btn store-btn--pay" title="Marcar como pagada" aria-label="Marcar como pagada"><span class="store-btn__ico">💳</span><span class="store-btn__txt">Pagar</span></button>
                                </form>
                                <?php endif; ?>

                                <form method="POST" onsubmit="return confirm('¿Eliminar compra #<?= (int)$c['id'] ?>?')">
                                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="compra_id" value="<?= (int)$c['id'] ?>">
                                    <input type="hidden" name="filtro" value="<?= esc($filtro) ?>">
                                    <button type="submit" class="store-btn store-btn--del" title="Eliminar compra" aria-label="Eliminar compra"><span class="store-btn__ico">🗑</span><span class="store-btn__txt">Eliminar</span></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr><td colspan="8" class="store-empty">No hay compras<?= $filtro!=='todas' ? ' para este filtro' : '' ?>.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </main>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
