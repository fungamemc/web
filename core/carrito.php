<?php
/**
 * core/carrito.php — Carrito de compra en sesión.
 *
 * El carrito solo guarda [producto_id => cantidad] en $_SESSION. El precio,
 * nombre, imagen, etc. SIEMPRE se leen frescos desde la tabla `productos` en
 * el momento de mostrar/cobrar, para que nadie pueda manipular precios desde
 * el cliente y para que los cambios de precio del admin se reflejen al momento
 * mientras el pedido no se haya pagado.
 */

require_once __DIR__ . '/tienda.php';

class Carrito
{
    const SESSION_KEY    = 'carrito';
    const SESSION_CODIGO = 'carrito_codigo';

    /** Máximo de unidades de una misma línea (evita pedidos absurdos por error o abuso) */
    const CANTIDAD_MAXIMA = 99;

    /** Tipos de producto que solo se compran de uno en uno: ver tienda_tipos_cantidad_unica() en core/tienda.php */

    private static function &raw(): array
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function add(int $producto_id, int $cantidad = 1): void
    {
        if ($producto_id <= 0) return;
        $items = &self::raw();
        $cantidad = max(1, $cantidad);
        $items[$producto_id] = min(self::CANTIDAD_MAXIMA, ($items[$producto_id] ?? 0) + $cantidad);
    }

    public static function updateQty(int $producto_id, int $cantidad): void
    {
        $items = &self::raw();
        if ($cantidad <= 0) {
            unset($items[$producto_id]);
        } else {
            $items[$producto_id] = min(self::CANTIDAD_MAXIMA, $cantidad);
        }
    }

    public static function remove(int $producto_id): void
    {
        $items = &self::raw();
        unset($items[$producto_id]);
    }

    public static function clear(): void
    {
        $_SESSION[self::SESSION_KEY] = [];
        unset($_SESSION[self::SESSION_CODIGO]);
    }

    public static function count(): int
    {
        return (int) array_sum(self::raw());
    }

    public static function isEmpty(): bool
    {
        return count(self::raw()) === 0;
    }

    /**
     * Devuelve las líneas del carrito con datos frescos desde BD.
     * Elimina en silencio cualquier producto que ya no exista o esté inactivo.
     */
    public static function items(PDO $conn): array
    {
        $raw = self::raw();
        if (empty($raw)) return [];

        $ids = array_map('intval', array_keys($raw));
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT * FROM productos WHERE id IN ($in) AND activo = 1");
        $stmt->execute($ids);
        $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $lineas = [];
        $idsValidos = [];

        $unicos = tienda_tipos_cantidad_unica();

        foreach ($productos as $p) {
            $cant = (int) ($raw[$p['id']] ?? 1);
            $editable = !in_array($p['tipo'], $unicos, true);
            if (!$editable) {
                $cant = 1;
            }
            $cant = max(1, min(self::CANTIDAD_MAXIMA, $cant));

            // Productos con packs (llaves): solo se venden las cantidades fijas 1, 5, 10…
            $permitidas = $editable ? tienda_cantidades_permitidas($p['packs'] ?? null) : [];
            $cant = tienda_ajustar_cantidad($cant, $permitidas);

            // Descuentos automáticos por cantidad («compra 5, paga 4»): solo en productos con cantidad editable
            $packs = $editable ? tienda_packs_parse($p['packs'] ?? null) : [];
            $calc  = tienda_precio_linea((float) $p['precio'], $cant, $packs);

            $lineas[] = [
                'producto_id'      => (int) $p['id'],
                'nombre'           => $p['nombre'],
                'icono'            => $p['icono'] ?? '📦',
                'icono_clave'      => tienda_icono_producto($p),
                'imagen'           => tienda_thumb_url($p),
                'precio'           => (float) $p['precio'],
                'precio_antiguo'   => !empty($p['precio_antiguo']) ? (float) $p['precio_antiguo'] : null,
                'cantidad'         => $cant,
                'cantidad_editable'=> $editable,
                'cantidades'       => $permitidas,
                'packs'            => array_map(fn($x) => ['lleva' => $x[0], 'paga' => $x[1]], $packs),
                'ahorro_pack'      => $calc['ahorro'],
                'unidades_gratis'  => $calc['gratis'],
                'subtotal'         => $calc['total'],
                'tipo'             => $p['tipo'],
                'categoria'        => $p['categoria'],
                'grupo'            => $p['grupo'] ?? null,
                'requiere_rango'   => $p['requiere_rango'] ?? null,
                'comando_entrega'  => $p['comando_entrega'],
                'duracion_dias'    => $p['duracion_dias'],
            ];
            $idsValidos[] = (int) $p['id'];
        }

        // Limpieza silenciosa: si algo del carrito ya no es válido, se retira
        foreach (array_keys($raw) as $id) {
            if (!in_array((int) $id, $idsValidos, true)) {
                self::remove((int) $id);
            }
        }

        return $lineas;
    }

    public static function subtotal(PDO $conn): float
    {
        $total = 0.0;
        foreach (self::items($conn) as $linea) {
            $total += $linea['subtotal'];
        }
        return round($total, 2);
    }

    public static function codigoActual(): ?string
    {
        return $_SESSION[self::SESSION_CODIGO] ?? null;
    }

    public static function fijarCodigo(?string $codigo): void
    {
        if ($codigo === null || $codigo === '') {
            unset($_SESSION[self::SESSION_CODIGO]);
        } else {
            $_SESSION[self::SESSION_CODIGO] = strtoupper($codigo);
        }
    }

    /**
     * Estado completo del carrito listo para JSON: líneas, subtotal, y el
     * descuento del código guardado en sesión (revalidado en cada llamada;
     * si el código ha dejado de ser válido —caducó, se agotó, ya no llega al
     * mínimo tras quitar un producto—, se retira automáticamente y se avisa).
     */
    public static function estado(PDO $conn, ?int $user_id): array
    {
        $lineas   = self::items($conn);
        $subtotal = 0.0;
        foreach ($lineas as $l) $subtotal += $l['subtotal'];
        $subtotal = round($subtotal, 2);
        $ahorro_packs = round(array_sum(array_column($lineas, 'ahorro_pack')), 2);

        $descuento     = 0.0;
        $codigo_info   = null;
        $codigo_activo = self::codigoActual();
        $aviso_codigo  = null;

        if ($codigo_activo && !empty($lineas)) {
            require_once __DIR__ . '/descuentos.php';
            if ($user_id) {
                $res = Descuentos::validar($conn, $codigo_activo, $user_id, $subtotal, $lineas);
                if ($res['ok']) {
                    $descuento   = $res['descuento'];
                    $codigo_info = $res['codigo'];
                } else {
                    $aviso_codigo = $res['mensaje'];
                    self::fijarCodigo(null);
                }
            } else {
                // Sin sesión de usuario no se puede validar límite por usuario
                self::fijarCodigo(null);
            }
        } elseif ($codigo_activo && empty($lineas)) {
            self::fijarCodigo(null);
        }

        $total = max(0, round($subtotal - $descuento, 2));

        return [
            'items'         => $lineas,
            'count'         => self::count(),
            'subtotal'      => $subtotal,
            'ahorro_packs'  => $ahorro_packs,
            'descuento'     => $descuento,
            'total'         => $total,
            'codigo'        => $codigo_info['codigo'] ?? null,
            'codigo_tipo'   => $codigo_info['tipo'] ?? null,
            'codigo_valor'  => $codigo_info ? (float) $codigo_info['valor'] : null,
            'aviso_codigo'  => $aviso_codigo,
        ];
    }

    /**
     * Devuelve al carrito los productos de una orden que no llegó a cobrarse (fallo de PayPal,
     * pago cancelado…). Solo actúa si el carrito está vacío, para no duplicar cantidades.
     * @param bool $conCodigo volver a poner también el código de descuento que llevaba la orden
     * @return bool true si se restauró algo
     */
    public static function restaurarDesdeOrden(PDO $conn, array $orden, bool $conCodigo = true): bool
    {
        if (!self::isEmpty() || empty($orden['id'])) return false;

        $q = $conn->prepare("SELECT producto_id, cantidad FROM compras WHERE orden_id = ?");
        $q->execute([(int) $orden['id']]);
        $hecho = false;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
            self::add((int) $l['producto_id'], max(1, (int) $l['cantidad']));
            $hecho = true;
        }
        if ($hecho && $conCodigo && !empty($orden['codigo_texto'])) {
            self::fijarCodigo($orden['codigo_texto']);   // estado() lo revalida al mostrar el carrito
        }
        return $hecho;
    }
}
