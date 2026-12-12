<?php
/* =====================================================================
 * tab_compras / control03.php
 * Catálogo de productos, inventario y movimientos
 * Rutas: GET  /compras/productos
 *        GET  /compras/inventario/listar
 *        POST /compras/inventario/limites
 *        POST /compras/inventario/ajuste
 *        GET  /compras/movimientos
 * ===================================================================== */

/* ---------- 1. GET /compras/productos (combo de compras) ---------- */
Flight::route('GET /compras/productos', function () {
    try {
        $neg_id = compras_neg_id();

        // costo_sugerido = último costo comprado; si no hay, el precio base
        $rows = DB::query("
            SELECT
                p.product_id,
                p.name,
                p.price,
                IFNULL(i.stock_actual, 0) AS stock,
                IFNULL((
                    SELECT d.precio_unitario
                    FROM pos_compra_detalle d
                    INNER JOIN pos_compra c ON c.compra_id = d.compra_id
                    WHERE d.product_id = p.product_id
                      AND d.borrado_el IS NULL
                      AND c.borrado_el IS NULL
                      AND c.neg_id = %i
                    ORDER BY d.compra_detalle_id DESC
                    LIMIT 1
                ), p.price) AS costo_sugerido
            FROM pos_product p
            LEFT JOIN pos_inventario i
                   ON i.inventario_id = (
                        SELECT MAX(i2.inventario_id)
                        FROM pos_inventario i2
                        WHERE i2.product_id = p.product_id
                   )
            WHERE p.neg_id = %i AND p.borrado_el IS NULL
            ORDER BY p.name ASC
        ", $neg_id, $neg_id);

        Flight::json(['status' => 'ok', 'data' => $rows]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 2. GET /compras/inventario/listar ----------
 * Todos los productos vivos del negocio (sin fila de inventario = stock 0) */
Flight::route('GET /compras/inventario/listar', function () {
    try {
        $neg_id = compras_neg_id();

        $rows = DB::query("
            SELECT
                p.product_id,
                p.name AS producto,
                i.inventario_id,
                IFNULL(i.stock_actual, 0) AS stock_actual,
                IFNULL(i.stock_min, 0)    AS stock_min,
                IFNULL(i.stock_max, 0)    AS stock_max
            FROM pos_product p
            LEFT JOIN pos_inventario i
                   ON i.inventario_id = (
                        SELECT MAX(i2.inventario_id)
                        FROM pos_inventario i2
                        WHERE i2.product_id = p.product_id
                   )
            WHERE p.neg_id = %i AND p.borrado_el IS NULL
            ORDER BY p.name ASC
        ", $neg_id);

        Flight::json(['status' => 'ok', 'data' => $rows]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 3. POST /compras/inventario/limites ---------- */
Flight::route('POST /compras/inventario/limites', function () {
    try {
        $neg_id = compras_neg_id();
        $d = compras_input();

        $product_id = intval($d['product_id'] ?? 0);
        $min = intval($d['stock_min'] ?? 0);
        $max = intval($d['stock_max'] ?? 0);

        if ($min < 0 || $max < 0) {
            throw new Exception('Los límites no pueden ser negativos', 400);
        }
        if ($max > 0 && $min > $max) {
            throw new Exception('El stock mínimo no puede ser mayor al máximo', 400);
        }

        $prod = DB::queryFirstField("
            SELECT product_id FROM pos_product
            WHERE product_id = %i AND neg_id = %i AND borrado_el IS NULL
        ", $product_id, $neg_id);
        if (!$prod) {
            throw new Exception('Producto no válido', 400);
        }

        $inv_id = DB::queryFirstField("
            SELECT inventario_id FROM pos_inventario
            WHERE product_id = %i
            ORDER BY inventario_id DESC LIMIT 1
        ", $product_id);

        if ($inv_id) {
            DB::update('pos_inventario', ['stock_min' => $min, 'stock_max' => $max], 'inventario_id=%i', $inv_id);
        } else {
            DB::insert('pos_inventario', [
                'product_id'   => $product_id,
                'stock_actual' => 0,
                'stock_min'    => $min,
                'stock_max'    => $max,
                'neg_id'       => $neg_id
            ]);
        }

        Flight::json(['status' => 'ok']);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 4. POST /compras/inventario/ajuste ----------
 * El usuario envía el stock real (conteo físico); se registra la diferencia. */
Flight::route('POST /compras/inventario/ajuste', function () {
    try {
        $neg_id = compras_neg_id();
        $d = compras_input();

        $product_id = intval($d['product_id'] ?? 0);
        if ($product_id <= 0) {
            throw new Exception('Producto requerido', 400);
        }
        if (!isset($d['stock_real']) || !is_numeric($d['stock_real']) || intval($d['stock_real']) < 0) {
            throw new Exception('Ingrese un stock real válido (entero mayor o igual a 0)', 400);
        }
        $stock_real = intval($d['stock_real']);

        DB::startTransaction();
        try {
            $inv = DB::queryFirstRow("
                SELECT stock_actual FROM pos_inventario
                WHERE product_id = %i
                ORDER BY inventario_id DESC LIMIT 1
                FOR UPDATE
            ", $product_id);
            $stock_actual = $inv ? intval($inv['stock_actual']) : 0;
            $diferencia   = $stock_real - $stock_actual;

            if ($diferencia !== 0) {
                registrar_movimiento_inventario(
                    $product_id,
                    $diferencia > 0 ? 'ENTRADA' : 'SALIDA',
                    'AJUSTE',
                    abs($diferencia),
                    0,
                    null,
                    null,
                    $neg_id
                );
            }
            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        Flight::json([
            'status'         => 'ok',
            'stock_anterior' => $stock_actual,
            'stock_nuevo'    => $stock_real,
            'diferencia'     => $diferencia
        ]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 5. GET /compras/movimientos ----------
 * Filtros opcionales (query string): product_id, tipo, origen, ini, fin, limit */
Flight::route('GET /compras/movimientos', function () {
    try {
        $neg_id = compras_neg_id();

        $sql = "
            SELECT
                m.inventario_movimiento_id,
                m.fecha,
                m.product_id,
                p.name AS producto,
                m.tipo,
                m.origen,
                m.cantidad,
                m.precio_unitario,
                m.stock_resultante,
                m.referencia_id,
                m.referencia_tabla
            FROM pos_inventario_movimiento m
            INNER JOIN pos_product p ON p.product_id = m.product_id
            WHERE m.neg_id = %i";
        $params = [$neg_id];

        $product_id = intval($_GET['product_id'] ?? 0);
        if ($product_id > 0) {
            $sql .= " AND m.product_id = %i";
            $params[] = $product_id;
        }

        $tipo = $_GET['tipo'] ?? '';
        if (in_array($tipo, ['ENTRADA', 'SALIDA', 'AJUSTE'], true)) {
            $sql .= " AND m.tipo = %s";
            $params[] = $tipo;
        }

        $origen = $_GET['origen'] ?? '';
        if (in_array($origen, ['COMPRA', 'VENTA', 'AJUSTE', 'DEVOLUCION'], true)) {
            $sql .= " AND m.origen = %s";
            $params[] = $origen;
        }

        $ini = $_GET['ini'] ?? '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)) {
            $sql .= " AND m.fecha >= %s";
            $params[] = $ini . ' 00:00:00';
        }

        $fin = $_GET['fin'] ?? '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            $sql .= " AND m.fecha <= %s";
            $params[] = $fin . ' 23:59:59';
        }

        $limit = min(max(intval($_GET['limit'] ?? 1000), 1), 2000);
        $sql .= " ORDER BY m.fecha DESC, m.inventario_movimiento_id DESC LIMIT " . $limit;

        $rows = DB::query($sql, ...$params);

        Flight::json(['status' => 'ok', 'data' => $rows]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});