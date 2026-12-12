<?php
/* =====================================================================
 * tab_compras / control01.php
 * Helpers compartidos + vista principal + CRUD base de compras
 * Rutas: GET  /compras/inicio
 *        GET  /compras/listar
 *        POST /compras/crear
 *        POST /compras/editar
 *        POST /compras/eliminar
 * Convención: toda consulta filtra por neg_id y borrado_el IS NULL.
 * Respuesta JSON: {status:'ok', data:...} | {status:'error', msg:'...'}
 * ===================================================================== */

/* ---------- Helpers ---------- */

// neg_id del negocio de la sesión (viene de $administrador_actual del index)
if (!function_exists('compras_neg_id')) {
    function compras_neg_id() {
        global $administrador_actual;
        $neg_id = intval($administrador_actual['neg_id'] ?? 0);
        if ($neg_id <= 0) {
            throw new Exception('Sesión sin negocio activo', 403);
        }
        return $neg_id;
    }
}

// Lee el body JSON (axios) y, si no hay, los datos del request
if (!function_exists('compras_input')) {
    function compras_input() {
        $body = json_decode(Flight::request()->getBody(), true);
        if (is_array($body)) {
            return $body;
        }
        return Flight::request()->data->getData();
    }
}

// Respuesta de error uniforme
if (!function_exists('compras_fail')) {
    function compras_fail($e) {
        $code = (int)$e->getCode();
        if ($code < 400 || $code > 599) {
            $code = 500;
        }
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], $code);
    }
}

// Normaliza una fecha; si viene vacía/ inválida usa el momento actual
if (!function_exists('compras_fecha')) {
    function compras_fecha($valor) {
        $t = $valor ? strtotime($valor) : false;
        return $t ? date('Y-m-d H:i:s', $t) : date('Y-m-d H:i:s');
    }
}

// Valida que el proveedor exista, esté vivo y sea del negocio
if (!function_exists('compras_validar_proveedor')) {
    function compras_validar_proveedor($proveedor_id, $neg_id) {
        $proveedor_id = intval($proveedor_id);
        $ok = $proveedor_id > 0 ? DB::queryFirstField("
            SELECT proveedor_id FROM pos_proveedor
            WHERE proveedor_id = %i AND neg_id = %i AND borrado_el IS NULL
        ", $proveedor_id, $neg_id) : null;
        if (!$ok) {
            throw new Exception('Debe seleccionar un proveedor válido', 400);
        }
        return $proveedor_id;
    }
}

// Valida y normaliza los ítems de una compra
if (!function_exists('compras_items_validos')) {
    function compras_items_validos($items, $neg_id) {
        if (!is_array($items) || count($items) === 0) {
            throw new Exception('Debe agregar al menos un producto', 400);
        }
        $res = [];
        foreach ($items as $it) {
            $product_id = intval($it['product_id'] ?? 0);
            $cantidad   = intval($it['cantidad'] ?? 0);
            $costo      = round(floatval($it['costo_unitario'] ?? 0), 2);

            if ($product_id <= 0 || $cantidad <= 0 || $costo < 0) {
                throw new Exception('Hay ítems con producto, cantidad o costo inválido', 400);
            }
            $vivo = DB::queryFirstField("
                SELECT product_id FROM pos_product
                WHERE product_id = %i AND neg_id = %i AND borrado_el IS NULL
            ", $product_id, $neg_id);
            if (!$vivo) {
                throw new Exception('Producto no válido para este negocio', 400);
            }
            $res[] = [
                'product_id'     => $product_id,
                'cantidad'       => $cantidad,
                'costo_unitario' => $costo
            ];
        }
        return $res;
    }
}

/* Movimiento de inventario (siempre dentro de una transacción abierta).
 * - Crea la fila de pos_inventario si el producto aún no la tiene.
 * - Impide dejar el stock en negativo (stock_actual es unsigned).
 * - Devuelve el stock resultante.                                       */
if (!function_exists('registrar_movimiento_inventario')) {
    function registrar_movimiento_inventario(
        $product_id, $tipo, $origen, $cantidad, $precio_unitario,
        $referencia_id, $referencia_tabla, $neg_id
    ) {
        if (!in_array($tipo, ['ENTRADA', 'SALIDA'], true)) {
            throw new Exception('Tipo de movimiento inválido', 400);
        }

        $prod = DB::queryFirstRow("
            SELECT product_id, name FROM pos_product
            WHERE product_id = %i AND neg_id = %i
        ", $product_id, $neg_id);
        if (!$prod) {
            throw new Exception('Producto no válido para este negocio', 400);
        }

        // Fila de inventario (la de mayor id) bloqueada para la transacción
        $inv = DB::queryFirstRow("
            SELECT inventario_id, stock_actual
            FROM pos_inventario
            WHERE product_id = %i
            ORDER BY inventario_id DESC
            LIMIT 1
            FOR UPDATE
        ", $product_id);

        if ($inv) {
            $inventario_id = intval($inv['inventario_id']);
            $stock_actual  = intval($inv['stock_actual']);
        } else {
            DB::insert('pos_inventario', [
                'product_id'   => $product_id,
                'stock_actual' => 0,
                'stock_min'    => 0,
                'stock_max'    => 0,
                'neg_id'       => $neg_id
            ]);
            $inventario_id = DB::insertId();
            $stock_actual  = 0;
        }

        $nuevo_stock = ($tipo === 'ENTRADA')
            ? $stock_actual + $cantidad
            : $stock_actual - $cantidad;

        if ($nuevo_stock < 0) {
            throw new Exception(
                "Stock insuficiente de «{$prod['name']}»: disponible {$stock_actual}, se requieren {$cantidad}",
                400
            );
        }

        DB::insert('pos_inventario_movimiento', [
            'product_id'       => $product_id,
            'tipo'             => $tipo,
            'origen'           => $origen,
            'cantidad'         => $cantidad,
            'precio_unitario'  => $precio_unitario,
            'stock_resultante' => $nuevo_stock,
            'referencia_id'    => $referencia_id,
            'referencia_tabla' => $referencia_tabla,
            'fecha'            => date('Y-m-d H:i:s'),
            'neg_id'           => $neg_id
        ]);

        DB::update('pos_inventario', ['stock_actual' => $nuevo_stock], 'inventario_id=%i', $inventario_id);

        return $nuevo_stock;
    }
}

/* ---------- 1. Vista principal ---------- */
Flight::route('GET /compras/inicio', function () {
    include DEFINITION;
    autentificar_administrador();

    // neg_id del negocio de la sesión (se muestra en el título)
    global $administrador_actual;
    $neg_id = intval($administrador_actual['neg_id'] ?? 0);

    // $apphost / $varhost pueden venir de DEFINITION o del ámbito global
    $apphost = $apphost ?? ($GLOBALS['apphost'] ?? ($GLOBALS['varhost'] ?? ''));
    $varhost = $varhost ?? ($GLOBALS['varhost'] ?? '');
    $version = $GLOBALS['version'] ?? 1;

    // Librerías del core (orden importante: jQuery antes que los plugins)
    ob_start();
    perso::start();
    perso::favicon();
    perso::font_awesome();
    perso::jquery2();
    perso::js();
    perso::vuejs2();
    perso::apprise();
    perso::block_ui();
    perso::datatables();
    perso::vue_select();
    perso::perso($version);
    $libs_html = ob_get_clean();

    // Variables de entorno globales (apphost, varhost, dt_language, JWT)
    ob_start();
    perso::global_env($apphost, $varhost);
    $env_html = ob_get_clean();

    // Menú flotante (reemplaza al topnavbar fijo)
    $archivo_menu = VARPATH . '/public/admin/menu_flot.html';
    $menu_html = is_file($archivo_menu) ? file_get_contents($archivo_menu) : '';

    // Footer del sistema (si existe)
    $footer_html = '';
    $archivo_footer = VARPATH . '/public/admin/footer.php';
    if (is_file($archivo_footer)) {
        ob_start();
        include $archivo_footer;
        $footer_html = ob_get_clean();
    }

    // Parciales
    $dir_comp = __DIR__ . '/../comp_compras/';
    $nombres = [
        'head', 'tabla_compras', 'tabla_inventario', 'tabla_movimientos',
        'modal_crear', 'modal_editar', 'modal_detalle', 'modal_add_items',
        'modal_proveedor', 'modal_reporte_fechas',
        'modal_detalle_inv', 'modal_ajuste_inv', 'modal_limites_inv',
        'scripts'
    ];
    $partials = [];
    foreach ($nombres as $n) {
        $partials[$n] = file_get_contents($dir_comp . $n . '.html');
    }

    $template = file_get_contents(__DIR__ . '/../compras.html');
    $m = new Mustache();
    echo $m->render($template, [
        'neg_id'      => $neg_id,
        'libs_html'   => $libs_html,
        'env_html'    => $env_html,
        'menu_html'   => $menu_html,
        'footer_html' => $footer_html,
        'apphost'     => $apphost,
        'varhost'     => $varhost,
        'version'     => $version
    ], $partials);
});

/* ---------- 2. GET /compras/listar ---------- */
Flight::route('GET /compras/listar', function () {
    try {
        $neg_id = compras_neg_id();

        $rows = DB::query("
            SELECT
                c.compra_id,
                c.proveedor_id,
                p.nombre AS razon_social,
                c.fecha_creacion AS fecha_compra,
                c.total_compra AS total,
                c.observaciones
            FROM pos_compra c
            LEFT JOIN pos_proveedor p ON p.proveedor_id = c.proveedor_id
            WHERE c.neg_id = %i
              AND c.borrado_el IS NULL
            ORDER BY c.compra_id DESC
        ", $neg_id);

        Flight::json(['status' => 'ok', 'data' => $rows]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 3. POST /compras/crear ---------- */
Flight::route('POST /compras/crear', function () {
    try {
        $neg_id = compras_neg_id();
        $d = compras_input();

        $proveedor_id = compras_validar_proveedor($d['proveedor_id'] ?? 0, $neg_id);
        $items        = compras_items_validos($d['items'] ?? [], $neg_id);
        $fecha        = compras_fecha($d['fecha_compra'] ?? '');
        $obs          = mb_substr(trim((string)($d['observaciones'] ?? '')), 0, 500);

        DB::startTransaction();
        try {
            DB::insert('pos_compra', [
                'proveedor_id'   => $proveedor_id,
                'neg_id'         => $neg_id,
                'fecha_creacion' => $fecha,
                'observaciones'  => $obs,
                'total_compra'   => 0
            ]);
            $compra_id = DB::insertId();
            $total = 0;

            foreach ($items as $it) {
                $subtotal = round($it['cantidad'] * $it['costo_unitario'], 2);
                $total   += $subtotal;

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

            DB::update('pos_compra', ['total_compra' => round($total, 2)], 'compra_id=%i', $compra_id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        Flight::json(['status' => 'ok', 'compra_id' => $compra_id]);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 4. POST /compras/editar (cabecera) ---------- */
Flight::route('POST /compras/editar', function () {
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

        $upd = [
            'proveedor_id'  => compras_validar_proveedor($d['proveedor_id'] ?? 0, $neg_id),
            'observaciones' => mb_substr(trim((string)($d['observaciones'] ?? '')), 0, 500)
        ];
        if (!empty($d['fecha_compra'])) {
            $upd['fecha_creacion'] = compras_fecha($d['fecha_compra']);
        }

        DB::update('pos_compra', $upd, 'compra_id=%i AND neg_id=%i', $compra_id, $neg_id);
        Flight::json(['status' => 'ok']);
    } catch (Exception $e) {
        compras_fail($e);
    }
});

/* ---------- 5. POST /compras/eliminar ----------
 * Borrado lógico: revierte el stock (SALIDA/DEVOLUCION) y marca borrado_el. */
Flight::route('POST /compras/eliminar', function () {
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

        DB::startTransaction();
        try {
            $det = DB::query("
                SELECT product_id, cantidad, precio_unitario
                FROM pos_compra_detalle
                WHERE compra_id = %i AND borrado_el IS NULL
            ", $compra_id);

            foreach ($det as $it) {
                registrar_movimiento_inventario(
                    intval($it['product_id']), 'SALIDA', 'DEVOLUCION',
                    intval($it['cantidad']), floatval($it['precio_unitario']),
                    $compra_id, 'pos_compra', $neg_id
                );
            }

            $ahora = date('Y-m-d H:i:s');
            DB::update('pos_compra_detalle', ['borrado_el' => $ahora], 'compra_id=%i AND borrado_el IS NULL', $compra_id);
            DB::update('pos_compra', ['borrado_el' => $ahora], 'compra_id=%i', $compra_id);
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