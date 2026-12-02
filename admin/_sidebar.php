<?php
// admin/_sidebar.php — Sidebar unificado del panel admin
$current_page = $current_page ?? '';
?>
<aside class="admin-sidebar">
    <div class="admin-brand">
        <h2>Panel<span>Admin</span></h2>
    </div>
    <nav class="admin-nav">
        <a href="/admin.php"            class="admin-nav-btn <?= $current_page === 'dashboard'  ? 'active' : '' ?>">📊 Dashboard</a>
        <a href="/admin/usuarios.php"   class="admin-nav-btn <?= $current_page === 'usuarios'   ? 'active' : '' ?>">👥 Usuarios</a>
        <a href="/admin/productos.php"  class="admin-nav-btn <?= $current_page === 'productos'  ? 'active' : '' ?>">🛒 Productos</a>
        <a href="/admin/store.php"      class="admin-nav-btn <?= $current_page === 'compras'    ? 'active' : '' ?>">📋 Compras</a>
        <a href="/admin/descuentos.php" class="admin-nav-btn <?= $current_page === 'descuentos' ? 'active' : '' ?>">🏷️ Códigos Descuento</a>
        <a href="/admin/posts.php"      class="admin-nav-btn <?= $current_page === 'posts'      ? 'active' : '' ?>">📰 Noticias</a>
        <a href="/admin/wiki.php"       class="admin-nav-btn <?= $current_page === 'wiki'       ? 'active' : '' ?>">📖 Wiki</a>
        <a href="/admin/equipo.php"     class="admin-nav-btn <?= $current_page === 'equipo'     ? 'active' : '' ?>">🧑‍💼 Equipo</a>
        <a href="/admin/sanciones.php"  class="admin-nav-btn <?= $current_page === 'sanciones'  ? 'active' : '' ?>">⚖️ Sanciones</a>
        <a href="/admin/votaciones.php" class="admin-nav-btn <?= $current_page === 'votaciones' ? 'active' : '' ?>">🗳️ Votaciones</a>
        <a href="/admin/console.php"    class="admin-nav-btn <?= $current_page === 'console'    ? 'active' : '' ?>">💻 Consola RCON</a>
        <a href="/admin/analitica.php"  class="admin-nav-btn <?= $current_page === 'analitica'  ? 'active' : '' ?>">📈 Analítica</a>
        <a href="/admin/registro.php"   class="admin-nav-btn <?= $current_page === 'registro'   ? 'active' : '' ?>">🧾 Registro de acciones</a>
        <a href="/admin/settings.php"   class="admin-nav-btn <?= $current_page === 'settings'   ? 'active' : '' ?>">⚙️ Ajustes</a>
        <a href="/" class="admin-nav-btn layout-s11">⬅️ Volver a la web</a>
    </nav>
</aside>
<script src="/public/js/admin-sidebar.js?v=<?= @filemtime(__DIR__ . '/../public/js/admin-sidebar.js') ?: time() ?>" defer></script>
