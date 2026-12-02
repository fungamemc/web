<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

$id = $_GET['id'] ?? null;

if (!$id || !is_numeric($id)) {
    echo '<div class="no-data-alert"><p>Producto no válido.</p></div>';
    exit;
}

$stmt = $conn->prepare("SELECT * FROM productos WHERE id = ? AND activo = 1");
$stmt->execute([(int)$id]);
$producto = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$producto) {
    echo '<div class="no-data-alert"><p>Producto no encontrado.</p></div>';
    exit;
}
?>
<div class="modal-product-header">
    <img src="<?= esc($producto['imagen'] ?? '/public/img/default-item.png') ?>"
         alt="<?= esc($producto['nombre']) ?>" class="modal-product-img">
    <h2 class="modal-product-title"><?= esc($producto['nombre']) ?></h2>
    <span class="modal-product-price">€<?= esc(number_format($producto['precio'], 2)) ?></span>
</div>

<div class="modal-product-body">
    <?= $producto['descripcion_larga'] ?? esc($producto['descripcion'] ?? '') ?>
</div>

<div class="modal-product-footer">
    <a href="/tienda/checkout.php?id=<?= (int)$producto['id'] ?>" class="btn-buy-large">Adquirir Paquete</a>
</div>
