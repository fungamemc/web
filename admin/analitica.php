<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../core/analitica.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['role'] !== 'admin') {
    header("Location: /admin_login.php"); exit;
}
$stmt_auth = $conn->prepare("SELECT current_session_id FROM users WHERE id=:id");
$stmt_auth->execute(['id' => $_SESSION['user_id']]);
$auth_db = $stmt_auth->fetch();
if (!$auth_db || $auth_db['current_session_id'] !== session_id()) {
    session_destroy(); header("Location: /admin_login.php"); exit;
}

$dias = in_array((int)($_GET['d'] ?? 30), [7, 30, 90], true) ? (int)$_GET['d'] : 30;
$hoy        = new DateTime('today');
$desde      = (clone $hoy)->modify('-' . ($dias - 1) . ' days');
$prev_hasta = (clone $desde)->modify('-1 day');
$prev_desde = (clone $prev_hasta)->modify('-' . ($dias - 1) . ' days');

$error = '';
$serie = []; $top_paginas = []; $top_origenes = [];
$tot = ['unicos' => 0, 'vistas' => 0]; $prev = ['unicos' => 0, 'vistas' => 0];
$hoy_datos = ['unicos' => 0, 'vistas' => 0];

try {
    analitica_crear_tablas($conn);   // idempotente (CREATE TABLE IF NOT EXISTS)

    $st = $conn->prepare("SELECT fecha, unicos, vistas FROM analytics_resumen WHERE fecha BETWEEN ? AND ?");
    $st->execute([$desde->format('Y-m-d'), $hoy->format('Y-m-d')]);
    $por_fecha = [];
    foreach ($st->fetchAll() as $r) $por_fecha[$r['fecha']] = $r;

    for ($d = clone $desde; $d <= $hoy; $d->modify('+1 day')) {
        $k = $d->format('Y-m-d');
        $u = (int)($por_fecha[$k]['unicos'] ?? 0);
        $v = (int)($por_fecha[$k]['vistas'] ?? 0);
        $serie[] = ['fecha' => $k, 'unicos' => $u, 'vistas' => $v];
        $tot['unicos'] += $u; $tot['vistas'] += $v;
    }
    $hoy_datos = ['unicos' => end($serie)['unicos'], 'vistas' => end($serie)['vistas']];

    $st = $conn->prepare("SELECT COALESCE(SUM(unicos),0) u, COALESCE(SUM(vistas),0) v FROM analytics_resumen WHERE fecha BETWEEN ? AND ?");
    $st->execute([$prev_desde->format('Y-m-d'), $prev_hasta->format('Y-m-d')]);
    $p = $st->fetch();
    $prev = ['unicos' => (int)$p['u'], 'vistas' => (int)$p['v']];

    $st = $conn->prepare("SELECT ruta, SUM(vistas) AS vistas FROM analytics_dia WHERE fecha BETWEEN ? AND ?
                          GROUP BY ruta ORDER BY vistas DESC LIMIT 15");
    $st->execute([$desde->format('Y-m-d'), $hoy->format('Y-m-d')]);
    $top_paginas = $st->fetchAll();

    $st = $conn->prepare("SELECT origen, SUM(visitas) AS visitas FROM analytics_origen WHERE fecha BETWEEN ? AND ?
                          GROUP BY origen ORDER BY visitas DESC LIMIT 10");
    $st->execute([$desde->format('Y-m-d'), $hoy->format('Y-m-d')]);
    $top_origenes = $st->fetchAll();
} catch (Throwable $e) {
    error_log('[analitica admin] ' . $e->getMessage());
    $error = 'No se pudieron leer los datos de analítica.';
}

function ana_delta(int $ahora, int $antes): string {
    if ($antes <= 0) return $ahora > 0 ? '<span class="ana-delta ana-delta--up">nuevo</span>' : '';
    $pct = round((($ahora - $antes) / $antes) * 100);
    if ($pct === 0) return '<span class="ana-delta">= que el periodo anterior</span>';
    $cl = $pct > 0 ? 'up' : 'down';
    return '<span class="ana-delta ana-delta--' . $cl . '">' . ($pct > 0 ? '▲ +' : '▼ ') . $pct . '% vs periodo anterior</span>';
}
$max_v = max(1, ...array_column($serie ?: [['vistas' => 1]], 'vistas'));
$total_paginas = array_sum(array_column($top_paginas, 'vistas')) ?: 1;

$page_title   = "Analítica — Admin";
$extra_css    = ['admin', 'pages/admin-analitica'];
$current_page = 'analitica';
include __DIR__ . '/../includes/header.php';
?>
<div class="container py-3">
    <div class="admin-layout">
        <?php include __DIR__ . '/_sidebar.php'; ?>
        <main class="admin-content">
            <div class="admin-header">
                <h1>📈 Analítica</h1>
                <div class="ana-periodo">
                    <?php foreach ([7, 30, 90] as $o): ?>
                        <a href="?d=<?= $o ?>" class="<?= $o === $dias ? 'activo' : '' ?>"><?= $o ?> días</a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($error): ?><div class="ana-error"><?= esc($error) ?></div><?php endif; ?>

            <div class="ana-kpis">
                <div class="ana-kpi">
                    <div class="ana-kpi-num"><?= number_format($hoy_datos['unicos'], 0, ',', '.') ?></div>
                    <div class="ana-kpi-lbl">Visitantes hoy</div>
                    <span class="ana-delta"><?= number_format($hoy_datos['vistas'], 0, ',', '.') ?> páginas vistas</span>
                </div>
                <div class="ana-kpi">
                    <div class="ana-kpi-num"><?= number_format($tot['unicos'], 0, ',', '.') ?></div>
                    <div class="ana-kpi-lbl">Visitantes (<?= $dias ?> días)</div>
                    <?= ana_delta($tot['unicos'], $prev['unicos']) ?>
                </div>
                <div class="ana-kpi">
                    <div class="ana-kpi-num"><?= number_format($tot['vistas'], 0, ',', '.') ?></div>
                    <div class="ana-kpi-lbl">Páginas vistas (<?= $dias ?> días)</div>
                    <?= ana_delta($tot['vistas'], $prev['vistas']) ?>
                </div>
                <div class="ana-kpi">
                    <div class="ana-kpi-num"><?= $tot['unicos'] > 0 ? number_format($tot['vistas'] / $tot['unicos'], 1, ',', '.') : '—' ?></div>
                    <div class="ana-kpi-lbl">Páginas por visitante</div>
                </div>
            </div>

            <div class="admin-panel-section">
                <h2 class="ana-h2">Visitas por día</h2>
                <div class="ana-chart">
                    <?php foreach ($serie as $s):
                        $hv = $s['vistas'] > 0 ? max(3, round($s['vistas'] / $max_v * 100)) : 0;
                        $hu = $s['unicos'] > 0 ? max(3, round($s['unicos'] / $max_v * 100)) : 0;
                        $tip = date('d/m/Y', strtotime($s['fecha'])) . ' — ' . $s['unicos'] . ' visitantes · ' . $s['vistas'] . ' vistas';
                    ?>
                    <div class="ana-col" title="<?= esc($tip) ?>">
                        <div class="ana-bar ana-bar--vistas"  style="height:<?= $hv ?>%"></div>
                        <div class="ana-bar ana-bar--unicos"  style="height:<?= $hu ?>%"></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="ana-chart-leyenda">
                    <span><?= date('d/m', strtotime($serie[0]['fecha'] ?? 'today')) ?></span>
                    <span><i class="ana-dot ana-dot--vistas"></i> Páginas vistas &nbsp; <i class="ana-dot ana-dot--unicos"></i> Visitantes</span>
                    <span><?= date('d/m', strtotime(end($serie)['fecha'] ?? 'today')) ?></span>
                </div>
            </div>

            <div class="ana-dos">
                <div class="admin-panel-section">
                    <h2 class="ana-h2">Páginas más vistas</h2>
                    <?php if (!$top_paginas): ?>
                        <p class="ana-vacio">Aún no hay datos. Empezarán a aparecer en cuanto entren visitas a la web.</p>
                    <?php else: foreach ($top_paginas as $p):
                        $pct = round($p['vistas'] / $top_paginas[0]['vistas'] * 100); ?>
                        <div class="ana-fila">
                            <div class="ana-fila-top"><span class="ana-ruta"><?= esc($p['ruta']) ?></span><b><?= number_format($p['vistas'], 0, ',', '.') ?></b></div>
                            <div class="ana-barra"><div style="width:<?= $pct ?>%"></div></div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>

                <div class="admin-panel-section">
                    <h2 class="ana-h2">De dónde llegan</h2>
                    <?php if (!$top_origenes): ?>
                        <p class="ana-vacio">Sin datos todavía.</p>
                    <?php else: foreach ($top_origenes as $o):
                        $pct = round($o['visitas'] / $top_origenes[0]['visitas'] * 100); ?>
                        <div class="ana-fila">
                            <div class="ana-fila-top"><span class="ana-ruta"><?= esc($o['origen']) ?></span><b><?= number_format($o['visitas'], 0, ',', '.') ?></b></div>
                            <div class="ana-barra"><div style="width:<?= $pct ?>%"></div></div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>

            <p class="ana-nota">
                Analítica propia sin cookies: no se guardan IPs ni datos personales, solo contadores. Un "visitante" es un navegador distinto en un mismo día
                (el total de varios días suma los visitantes de cada día). No cuenta administradores, bots ni errores.
            </p>
        </main>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
