<?php
require_once __DIR__ . '/../includes/auth.php';

if (current_user() && current_user()['is_admin']) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash']) || !$user['is_admin']) {
        $error = 'Credenciales inválidas o no eres administrador.';
    } else {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['is_admin'] = true;
        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin login</title>
<link rel="stylesheet" href="../assets/css/style.css?v=6">
</head>
<body class="auth-page">
  <div class="auth-card">
    <h1>Panel admin</h1>
    <?php if ($error): ?><div class="alert-error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="text" name="username" placeholder="Usuario admin" required>
      <input type="password" name="password" placeholder="Contraseña" required>
      <button type="submit">Entrar</button>
    </form>
  </div>
</body>
</html>
