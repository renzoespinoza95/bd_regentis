<?php
/* =====================================================================
 * tab_compras / control02.php
 * Detalle de compra, agregar ítems y proveedores
 * Rutas: GET  /compras/detalle/@id
 *        POST /compras/agregar-items
 *        GET  /compras/proveedores
 *        POST /compras/proveedor/crear
 * ===================================================================== */

/* ---------- 1. GET /compras/detalle/@id ---------- */
Flight::route('GET /compras/detalle/@id', function ($id) {
    try {
        $neg_id    = compras_neg_id();
        $compra_id = intval($id);

        $cab = DB::queryFirstRow("
            SELECT
                c.compra_id,
                c.proveedor_id,
                p.nombre AS razon_social,
                p.ruc,
                c.fecha_creacion AS fecha_compra,
                c.total_compra AS total,
                c.observaciones
            FROM pos_compra c
            LEFT JOIN pos_proveedor p ON p.proveedor_id = c.proveedor_id
            WHERE c.compra_id = %i AND c.neg_id = %i AND c.borrado_el IS NULL
        ", $compra_id, $neg_id);

        if (!$cab) {
            throw new Exception('Compra no encontrada', 404);
        }

        $det = DB::query("
            SELECT
                d.compra_detalle_id,
                d.product_id,
                pr.name AS producto,
                d.cantidad,
                d.precio_unitario AS costo_unitario,
                d.subtotal
            FROM pos_compra_detalle d
            INNER JOIN pos_product pr ON pr.product_id = d.product_id
            WHERE d.compra_id = %i AND d.borrado_el IS NULL
            ORDER BY d.compra_detalle_id ASC
        ", $compra_id);

        Flight::json(['status' => 'ok', 'data' => ['cabecera' => $cab, 'detalle' => $det]]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 2. POST /compras/agregar-items ---------- */
Flight::route('POST /compras/agregar-items', function () {
    try {
        $neg_id = compras_neg_id();
        $d = compras_input();
        $compra_id = intval($d['compra_id'] ?? 0);

        $existe = DB::queryFirstField("
            SELECT compra_id FROM pos_compra
            WHERE compra_id = %i AND neg_id = %i AND borrado_el IS NULL
        ", $compra_id, $neg_id);
        if (!$existe) {
            throw new Exception('Compra no encontrada', 404);
        }

        $items = compras_items_validos($d['items'] ?? [], $neg_id);

        DB::startTransaction();
        try {
            foreach ($items as $it) {
                $subtotal = round($it['cantidad'] * $it['costo_unitario'], 2);

                DB::insert('pos_compra_detalle', [
                    'compra_id'       => $compra_id,
                    'product_id'      => $it['product_id'],
                    'cantidad'        => $it['cantidad'],
                    'precio_unitario' => $it['costo_unitario'],
                    'subtotal'        => $subtotal
                ]);

                registrar_movimiento_inventario(
                    $it['product_id'], 'ENTRADA', 'COMPRA',
                    $it['cantidad'], $it['costo_unitario'],
                    $compra_id, 'pos_compra', $neg_id
                );
            }

            // Total = suma de los detalles vigentes
            $total = DB::queryFirstField("
                SELECT IFNULL(SUM(subtotal), 0)
                FROM pos_compra_detalle
                WHERE compra_id = %i AND borrado_el IS NULL
            ", $compra_id);
            DB::update('pos_compra', ['total_compra' => $total], 'compra_id=%i', $compra_id);

            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        Flight::json(['status' => 'ok']);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 3. GET /compras/proveedores ---------- */
Flight::route('GET /compras/proveedores', function () {
    try {
        $neg_id = compras_neg_id();

        $rows = DB::query("
            SELECT proveedor_id, nombre, ruc
            FROM pos_proveedor
            WHERE neg_id = %i AND borrado_el IS NULL AND is_activo = 1
            ORDER BY nombre ASC
        ", $neg_id);

        Flight::json(['status' => 'ok', 'data' => $rows]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 4. POST /compras/proveedor/crear ---------- */
Flight::route('POST /compras/proveedor/crear', function () {
    try {
        $neg_id = compras_neg_id();
        $d = compras_input();

        $nombre = mb_substr(trim((string)($d['nombre'] ?? '')), 0, 200);
        if ($nombre === '') {
            throw new Exception('El nombre del proveedor es obligatorio', 400);
        }

        DB::insert('pos_proveedor', [
            'nombre'    => $nombre,
            'ruc'       => mb_substr(trim((string)($d['ruc'] ?? '')), 0, 20),
            'direccion' => mb_substr(trim((string)($d['direccion'] ?? '')), 0, 300),
            'telefono'  => mb_substr(trim((string)($d['telefono'] ?? '')), 0, 50),
            'email'     => mb_substr(trim((string)($d['email'] ?? '')), 0, 100),
            'is_activo' => 1,
            'neg_id'    => $neg_id
        ]);

        Flight::json(['status' => 'ok', 'proveedor_id' => DB::insertId()]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});