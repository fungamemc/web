<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
$pdo = get_db();

$sql = "SELECT c.id, c.type, c.name, c.created_at,
        (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id) AS msg_count,
        GROUP_CONCAT(COALESCE(u.display_name, u.username) SEPARATOR ', ') AS members
        FROM conversations c
        INNER JOIN conversation_members cm ON cm.conversation_id = c.id
        INNER JOIN users u ON u.id = cm.user_id
        GROUP BY c.id
        ORDER BY c.created_at DESC";
$conversations = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin - <?= h(APP_NAME) ?></title>
<link rel="stylesheet" href="../assets/css/style.css?v=6">
</head>
<body class="admin-page">
  <div class="admin-header">
    <h1>Panel de administración</h1>
    <a href="users.php" class="admin-link">Usuarios y bloqueos</a>
    <a href="../index.php" class="admin-link">← Volver a la app</a>
    <a href="logout.php" class="admin-link">Salir del admin</a>
  </div>

  <table class="admin-table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Tipo</th>
        <th>Nombre / Participantes</th>
        <th>Mensajes</th>
        <th>Creado</th>
        <th>Exportar</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($conversations as $c): ?>
      <tr>
        <td><?= (int)$c['id'] ?></td>
        <td><?= $c['type'] === 'group' ? 'Grupo' : '1 a 1' ?></td>
        <td><?= $c['type'] === 'group' ? h($c['name']) . ' — ' . h($c['members']) : h($c['members']) ?></td>
        <td><?= (int)$c['msg_count'] ?></td>
        <td><?= h($c['created_at']) ?></td>
        <td><a href="export.php?id=<?= (int)$c['id'] ?>" class="export-btn">Descargar .txt</a></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$conversations): ?>
      <tr><td colspan="6">No hay conversaciones todavía.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
