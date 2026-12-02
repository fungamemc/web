<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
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

    if ($user && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $minutes = ceil((strtotime($user['locked_until']) - time()) / 60);
        $error = "Demasiados intentos fallidos. Prueba de nuevo en $minutes minuto(s).";
    } elseif (!$user || !password_verify($password, $user['password_hash'])) {
        if ($user) {
            $attempts = (int)$user['failed_login_attempts'] + 1;
            if ($attempts >= 5) {
                $stmt = $pdo->prepare("UPDATE users SET failed_login_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = ?");
                $stmt->execute([$user['id']]);
                $error = 'Demasiados intentos fallidos. Cuenta bloqueada 10 minutos.';
            } else {
                $stmt = $pdo->prepare("UPDATE users SET failed_login_attempts = ? WHERE id = ?");
                $stmt->execute([$attempts, $user['id']]);
                $error = 'Usuario o contraseña incorrectos.';
            }
        } else {
            $error = 'Usuario o contraseña incorrectos.';
        }
    } else {
        $stmt = $pdo->prepare("UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_seen_at = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['is_admin'] = (bool)$user['is_admin'];
        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<title>Iniciar sesión</title>
<link rel="stylesheet" href="assets/css/style.css?v=6">
</head>
<body class="auth-page">
  <div class="auth-card">
    <h1><?= h(APP_NAME) ?></h1>
    <?php if ($error): ?><div class="alert-error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="text" name="username" placeholder="Usuario" required autocomplete="username" value="<?= h($_POST['username'] ?? '') ?>">
      <input type="password" name="password" placeholder="Contraseña" required autocomplete="current-password">
      <button type="submit">Entrar</button>
    </form>
    <p class="auth-switch">¿No tienes cuenta? <a href="register.php">Regístrate</a></p>
  </div>
</body>
</html>
