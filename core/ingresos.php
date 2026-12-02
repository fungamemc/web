<?php
/**
 * core/ingresos.php — ÚNICA fuente de verdad de los ingresos de la tienda.
 *
 * Los ingresos se calculan SIEMPRE a partir de las líneas de `compras` que existen ahora mismo.
 * Así, si borras una compra desde el panel, deja de contar en cualquier parte (dashboard y
 * página de Compras) en el mismo instante. Antes la página de Compras sumaba el total guardado
 * en `ordenes`, que sigue ahí aunque se borren sus líneas, y por eso seguía mostrando dinero
 * de compras ya eliminadas.
 *
 * Cada línea vale  precio_unitario × cantidad − descuento_pack  (descuento_pack = ahorro por
 * «compra N, paga M»; si es una compra antigua sin precio guardado, el precio actual del producto)
 * y, si pertenece a una orden con código de descuento, se
 * le aplica la proporción  total / subtotal  de esa orden.
 */
class Ingresos
{
    /** Expresión SQL con lo que aporta cada línea (usa los alias c, p y o de desde()). */
    private static function lineaSql(): string
    {
        return '(COALESCE(c.precio_unitario, p.precio, 0) * COALESCE(c.cantidad, 1) - COALESCE(c.descuento_pack, 0))'
             . ' * IF(o.subtotal > 0, o.total / o.subtotal, 1)';
    }

    /** FROM + filtros comunes: solo líneas pagadas (y cuya orden, si la tienen, también lo esté). */
    private static function desde(): string
    {
        return ' FROM compras c'
             . ' LEFT JOIN productos p ON p.id = c.producto_id'
             . ' LEFT JOIN ordenes   o ON o.id = c.orden_id'
             . " WHERE c.estado = 'pagado' AND (c.orden_id IS NULL OR o.estado = 'pagado')";
    }

    /** Total cobrado (€). */
    public static function total(PDO $conn): float
    {
        return (float) $conn->query('SELECT COALESCE(SUM(' . self::lineaSql() . '), 0)' . self::desde())->fetchColumn();
    }

    /** Ingresos por mes de los últimos $meses meses: [mes, mes_label, total]. */
    public static function porMes(PDO $conn, int $meses = 6): array
    {
        $meses = max(1, min(60, $meses));
        return $conn->query(
            "SELECT DATE_FORMAT(c.created_at, '%Y-%m') AS mes,
                    DATE_FORMAT(c.created_at, '%b %Y')  AS mes_label,
                    COALESCE(SUM(" . self::lineaSql() . "), 0) AS total"
            . self::desde()
            . " AND c.created_at >= DATE_SUB(NOW(), INTERVAL $meses MONTH)
                GROUP BY mes, mes_label
                ORDER BY mes ASC"
        )->fetchAll();
    }

    /** Productos más vendidos: [nombre, ventas, total]. */
    public static function topProductos(PDO $conn, int $limite = 5): array
    {
        $limite = max(1, min(50, $limite));
        return $conn->query(
            'SELECT p.nombre, SUM(COALESCE(c.cantidad, 1)) AS ventas,
                    COALESCE(SUM(' . self::lineaSql() . '), 0) AS total'
            . self::desde()
            . " GROUP BY p.id, p.nombre
                ORDER BY ventas DESC LIMIT $limite"
        )->fetchAll();
    }
}
