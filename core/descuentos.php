<?php
/**
 * core/descuentos.php — Validación y consumo de códigos de descuento.
 *
 * Importante: validar() NUNCA modifica usos_actuales ni inserta en
 * codigo_descuento_usos — solo comprueba si el código es aplicable ahora
 * mismo. El consumo real (consumir()) solo debe llamarse cuando el pago se
 * ha confirmado de verdad, para que nadie pueda "gastar" usos de un código
 * simplemente escribiéndolo en el carrito sin llegar a pagar.
 *
 * Las reglas de "¿se puede usar ahora?" viven SOLO en estado(): el panel admin
 * y la tienda leen de ahí, así que nunca pueden contradecirse.
 */

class Descuentos
{
    /** Lo mínimo que puede costar un pedido (PayPal no acepta importes de 0,00 €) */
    const TOTAL_MINIMO = 0.01;

    /** Secciones de la tienda a las que se puede restringir un código (slug = productos.categoria) */
    const CATEGORIAS = [
        'rangos_premium'  => 'Rangos Premium',
        'survival_custom' => 'Survival Custom',
        'funcoins'        => 'FunCoins',
        'otros'           => 'Otros',
    ];

    /** Slugs que el panel guardaba antes de unificarlos con los de la tienda */
    const CATEGORIAS_ANTIGUAS = [
        'rangos'   => 'rangos_premium',
        'survival' => 'survival_custom',
    ];

    public static function categorias(): array
    {
        return self::CATEGORIAS;
    }

    /** '' → null, y los slugs antiguos ('rangos', 'survival') → los actuales */
    public static function normalizarCategoria(?string $c): ?string
    {
        $c = trim((string) $c);
        if ($c === '') return null;
        return self::CATEGORIAS_ANTIGUAS[$c] ?? $c;
    }

    /**
     * Estado REAL de un código ahora mismo (no solo la casilla "activo").
     * @return array{clave:string, etiqueta:string, color:string, utilizable:bool}
     */
    public static function estado(array $c): array
    {
        $ahora = new DateTime();

        if (empty($c['activo'])) {
            return ['clave' => 'inactivo', 'etiqueta' => '❌ Desactivado', 'color' => '#ef4444', 'utilizable' => false];
        }
        if (!empty($c['fecha_inicio']) && $ahora < new DateTime($c['fecha_inicio'])) {
            return ['clave' => 'programado', 'etiqueta' => '🕒 Programado', 'color' => '#00a8ff', 'utilizable' => false];
        }
        if (!empty($c['fecha_fin']) && $ahora > new DateTime($c['fecha_fin'])) {
            return ['clave' => 'caducado', 'etiqueta' => '⌛ Caducado', 'color' => '#f59e0b', 'utilizable' => false];
        }
        if ($c['usos_maximos'] !== null && (int) $c['usos_actuales'] >= (int) $c['usos_maximos']) {
            return ['clave' => 'agotado', 'etiqueta' => '🚫 Agotado', 'color' => '#f59e0b', 'utilizable' => false];
        }
        return ['clave' => 'activo', 'etiqueta' => '✅ Activo', 'color' => '#2ecc71', 'utilizable' => true];
    }

    /** Mensaje para el jugador cuando el código no se puede usar por su estado */
    private static function mensajeEstado(string $clave): string
    {
        return match ($clave) {
            'programado' => 'Ese código todavía no está disponible.',
            'caducado'   => 'Ese código ha caducado.',
            'agotado'    => 'Ese código ha alcanzado su límite de usos.',
            default      => 'Ese código no existe o no está activo.',
        };
    }

    private static function fallo(string $mensaje): array
    {
        return ['ok' => false, 'mensaje' => $mensaje, 'codigo' => null, 'descuento' => 0.0];
    }

    private static function usosDelUsuario(PDO $conn, int $codigo_id, int $user_id): int
    {
        $s = $conn->prepare("SELECT COUNT(*) FROM codigo_descuento_usos WHERE codigo_id = ? AND user_id = ?");
        $s->execute([$codigo_id, $user_id]);
        return (int) $s->fetchColumn();
    }

    /**
     * @param array $lineas_carrito Líneas devueltas por Carrito::items()
     * @return array{ok:bool, mensaje:string, codigo:?array, descuento:float}
     */
    public static function validar(PDO $conn, string $codigo, int $user_id, float $subtotal, array $lineas_carrito): array
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            return self::fallo('Introduce un código.');
        }

        $stmt = $conn->prepare("SELECT * FROM codigos_descuento WHERE codigo = ?");
        $stmt->execute([$codigo]);
        $c = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$c) {
            return self::fallo(self::mensajeEstado('inexistente'));
        }

        $est = self::estado($c);
        if (!$est['utilizable']) {
            return self::fallo(self::mensajeEstado($est['clave']));
        }

        if ($subtotal < (float) $c['compra_minima']) {
            return self::fallo('La compra mínima para este código es ' . number_format((float) $c['compra_minima'], 2, ',', '.') . ' €.');
        }

        if (!empty($c['usos_por_usuario']) && self::usosDelUsuario($conn, (int) $c['id'], $user_id) >= (int) $c['usos_por_usuario']) {
            return self::fallo('Ya has usado este código el máximo de veces permitido.');
        }

        // Base sobre la que se calcula el descuento: todo el carrito, o solo
        // las líneas de la categoría restringida si el código la tiene.
        $base = $subtotal;
        $restringida = self::normalizarCategoria($c['categoria_restringida']);
        if ($restringida !== null) {
            $base = 0.0;
            foreach ($lineas_carrito as $l) {
                if (self::normalizarCategoria($l['categoria'] ?? null) === $restringida) {
                    $base += $l['subtotal'];
                }
            }
            if ($base <= 0) {
                return self::fallo('Este código solo aplica a productos de "' . (self::CATEGORIAS[$restringida] ?? $restringida) . '".');
            }
        }

        $descuento = $c['tipo'] === 'porcentaje'
            ? round($base * ((float) $c['valor'] / 100), 2)
            : min((float) $c['valor'], $base);

        // Nunca dejar el pedido en 0 €: PayPal rechaza importes de 0,00 y la orden quedaría colgada
        $descuento = min($descuento, round($subtotal - self::TOTAL_MINIMO, 2));
        if ($descuento <= 0) {
            return self::fallo('Este código no se puede aplicar a tu carrito.');
        }

        return ['ok' => true, 'mensaje' => '¡Código aplicado correctamente!', 'codigo' => $c, 'descuento' => $descuento];
    }

    /**
     * Segunda comprobación justo antes de mandar al jugador a PayPal: entre que se
     * creó la orden y se paga, el código puede haber caducado, agotarse o haberse
     * usado ya en otra orden. No recalcula el importe, solo mira si sigue siendo usable.
     *
     * @param array $orden Fila de `ordenes`
     * @return array{ok:bool, mensaje:string}
     */
    public static function revalidarOrden(PDO $conn, array $orden): array
    {
        if (empty($orden['codigo_descuento_id'])) {
            return ['ok' => true, 'mensaje' => ''];
        }

        $s = $conn->prepare("SELECT * FROM codigos_descuento WHERE id = ?");
        $s->execute([(int) $orden['codigo_descuento_id']]);
        $c = $s->fetch(PDO::FETCH_ASSOC);

        if (!$c) {
            return ['ok' => false, 'mensaje' => 'Ese código ya no existe.'];
        }
        $est = self::estado($c);
        if (!$est['utilizable']) {
            return ['ok' => false, 'mensaje' => self::mensajeEstado($est['clave'])];
        }
        if (!empty($c['usos_por_usuario']) && self::usosDelUsuario($conn, (int) $c['id'], (int) $orden['user_id']) >= (int) $c['usos_por_usuario']) {
            return ['ok' => false, 'mensaje' => 'Ya has usado este código el máximo de veces permitido.'];
        }
        return ['ok' => true, 'mensaje' => ''];
    }

    /**
     * Se llama SOLO en el momento en que el pago se confirma como COMPLETED.
     * Todo o nada: o se suma el uso Y se registra, o no se hace ninguna de las dos cosas.
     * Si el pago ya está cobrado nunca se rechaza el descuento, pero si dos pagos
     * simultáneos superan el límite, queda anotado en el log.
     */
    public static function consumir(PDO $conn, int $codigo_id, int $user_id, int $orden_id): bool
    {
        $propia = !$conn->inTransaction();
        try {
            if ($propia) $conn->beginTransaction();

            // Idempotente: si esta orden ya consumió el código, no se cuenta dos veces
            $ya = $conn->prepare("SELECT 1 FROM codigo_descuento_usos WHERE codigo_id = ? AND orden_id = ?");
            $ya->execute([$codigo_id, $orden_id]);
            if ($ya->fetchColumn()) {
                if ($propia) $conn->commit();
                return true;
            }

            $up = $conn->prepare("UPDATE codigos_descuento SET usos_actuales = usos_actuales + 1 WHERE id = ?");
            $up->execute([$codigo_id]);
            if ($up->rowCount() === 0) {
                throw new RuntimeException('el código ya no existe');
            }
            $conn->prepare("INSERT INTO codigo_descuento_usos (codigo_id, user_id, orden_id) VALUES (?, ?, ?)")
                 ->execute([$codigo_id, $user_id, $orden_id]);

            $chk = $conn->prepare("SELECT codigo, usos_actuales, usos_maximos FROM codigos_descuento WHERE id = ?");
            $chk->execute([$codigo_id]);
            $r = $chk->fetch(PDO::FETCH_ASSOC);
            if ($r && $r['usos_maximos'] !== null && (int) $r['usos_actuales'] > (int) $r['usos_maximos']) {
                error_log("[Descuentos] {$r['codigo']} superó su límite ({$r['usos_actuales']}/{$r['usos_maximos']}) por pagos simultáneos; orden #$orden_id");
            }

            if ($propia) $conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($propia && $conn->inTransaction()) $conn->rollBack();
            error_log("[Descuentos] No se pudo consumir el código #$codigo_id (orden #$orden_id): " . $e->getMessage());
            return false;
        }
    }
}
