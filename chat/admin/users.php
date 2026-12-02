<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
$pdo = get_db();

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'unlock_login') {
        $uid = (int)$_POST['user_id'];
        $stmt = $pdo->prepare("UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id = ?");
        $stmt->execute([$uid]);
        $msg = 'Cuenta desbloqueada (inicio de sesión).';
    } elseif ($action === 'unblock_pair') {
        $blockerId = (int)$_POST['blocker_id'];
        $blockedId = (int)$_POST['blocked_id'];
        $stmt = $pdo->prepare("DELETE FROM user_blocks WHERE blocker_id = ? AND blocked_id = ?");
        $stmt->execute([$blockerId, $blockedId]);
        $msg = 'Bloqueo entre usuarios eliminado.';
    }
}

$users = $pdo->query("SELECT id, username, display_name, is_admin, failed_login_attempts, locked_until, last_seen_at, created_at FROM users ORDER BY created_at DESC")->fetchAll();

$blocks = $pdo->query("SELECT ub.blocker_id, ub.blocked_id, ub.created_at,
        b1.username AS blocker_username, COALESCE(b1.display_name, b1.username) AS blocker_name,
        b2.username AS blocked_username, COALESCE(b2.display_name, b2.username) AS blocked_name
        FROM user_blocks ub
        INNER JOIN users b1 ON b1.id = ub.blocker_id
        INNER JOIN users b2 ON b2.id = ub.blocked_id
        ORDER BY ub.created_at DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin · Usuarios - <?= h(APP_NAME) ?></title>
<link rel="stylesheet" href="../assets/css/style.css?v=6">
</head>
<body class="admin-page">
  <div class="admin-header">
    <h1>Usuarios y bloqueos</h1>
    <a href="index.php" class="admin-link">Conversaciones</a>
    <a href="../index.php" class="admin-link">← Volver a la app</a>
    <a href="logout.php" class="admin-link">Salir del admin</a>
  </div>

  <?php if ($msg): ?><div class="alert-error chat-s2"><?= h($msg) ?></div><?php endif; ?>

  <h2 class="admin-subtitle">Cuentas de usuario</h2>
  <table class="admin-table">
    <thead>
      <tr><th>ID</th><th>Usuario</th><th>Nombre</th><th>Admin</th><th>Últ. conexión</th><th>Estado de acceso</th><th>Acción</th></tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): $locked = $u['locked_until'] && strtotime($u['locked_until']) > time(); ?>
      <tr>
        <td><?= (int)$u['id'] ?></td>
        <td><?= h($u['username']) ?></td>
        <td><?= h($u['display_name'] ?: '—') ?></td>
        <td><?= $u['is_admin'] ? 'Sí' : 'No' ?></td>
        <td><?= h($u['last_seen_at'] ?: '—') ?></td>
        <td><?= $locked ? '🔒 Bloqueada hasta ' . h($u['locked_until']) : '✅ OK' ?></td>
        <td>
          <?php if ($locked || $u['failed_login_attempts'] > 0): ?>
          <form method="post" class="chat-s3">
            <input type="hidden" name="action" value="unlock_login">
            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button type="submit" class="export-btn">Desbloquear acceso</button>
          </form>
          <?php else: ?>—<?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <h2 class="admin-subtitle">Bloqueos entre usuarios</h2>
  <table class="admin-table">
    <thead>
      <tr><th>Quién bloquea</th><th>A quién</th><th>Desde</th><th>Acción</th></tr>
    </thead>
    <tbody>
      <?php foreach ($blocks as $b): ?>
      <tr>
        <td><?= h($b['blocker_name']) ?> (@<?= h($b['blocker_username']) ?>)</td>
        <td><?= h($b['blocked_name']) ?> (@<?= h($b['blocked_username']) ?>)</td>
        <td><?= h($b['created_at']) ?></td>
        <td>
          <form method="post" class="chat-s3">
            <input type="hidden" name="action" value="unblock_pair">
            <input type="hidden" name="blocker_id" value="<?= (int)$b['blocker_id'] ?>">
            <input type="hidden" name="blocked_id" value="<?= (int)$b['blocked_id'] ?>">
            <button type="submit" class="export-btn">Desbloquear</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$blocks): ?><tr><td colspan="4">No hay bloqueos activos.</td></tr><?php endif; ?>
    </tbody>
  </table>
</body>
</html>
