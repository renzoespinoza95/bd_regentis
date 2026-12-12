<?php
// control03.php - Productos fantasma (FlightPHP / MeekroDB)
// Crea 2 categorías; cada una con 2 productos directos y 2 subcategorías (cada una con 2 productos).
// Genera una compra (pos_compra + pos_compra_detalle) y los movimientos de inventario (ENTRADA / COMPRA)
// correspondientes para todos los productos creados.

Flight::route('POST /OO09/productosFantasma', function () {
    include DEFINITION;
    autentificar_administrador();
    global $administrador_actual;
    $neg_id = intval($administrador_actual['neg_id'] ?? 1);

    if (!class_exists('Lorem')) {
        Flight::json(['status' => 'error', 'msg' => 'La clase Lorem no está cargada'], 500);
        return;
    }

    $now = date('Y-m-d H:i:s');
    $img_cat_defecto  = 'https://barsi-img.b-cdn.net/regx/QthzRv.jpg';
    $img_sub_defecto  = 'https://barsi-img.b-cdn.net/regx/4GjSVb.jpg';
    $img_prod_defecto = 'https://barsi-img.b-cdn.net/recursos/6qz5.png';
    $colores = ['#27ae60', '#2980b9', '#8e44ad', '#d35400', '#16a085', '#c0392b'];

    $ucfirst = function ($txt) {
        return mb_strtoupper(mb_substr($txt, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($txt, 1, null, 'UTF-8');
    };

    $genClave = function () {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $res = '';
        for ($i = 0; $i < 6; $i++) {
            $res .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $res;
    };

    try {
        DB::startTransaction();

        // 1. Obtener un proveedor activo del negocio o crear uno fantasma si no existe
        $proveedor_id = intval(DB::queryFirstField(
            "SELECT proveedor_id FROM pos_proveedor WHERE neg_id = %i AND is_activo = 1 ORDER BY proveedor_id ASC LIMIT 1",
            $neg_id
        ));

        if ($proveedor_id <= 0) {
            DB::insert('pos_proveedor', [
                'nombre'    => 'Distribuidora ' . $ucfirst(Lorem::ipsum(2)) . ' SAC',
                'ruc'       => '20' . random_int(100000000, 999999999),
                'is_activo' => 1,
                'neg_id'    => $neg_id
            ]);
            $proveedor_id = intval(DB::insertId());
        }

        // 2. Crear la cabecera de compra (total_compra se actualiza al finalizar)
        DB::insert('pos_compra', [
            'proveedor_id'   => $proveedor_id,
            'neg_id'         => $neg_id,
            'fecha_creacion' => $now,
            'observaciones'  => 'Compra automática generada con productos fantasma',
            'total_compra'   => 0.00
        ]);
        $compra_id = intval(DB::insertId());
        $total_compra = 0.00;

        $crearProductoFantasma = function ($category_id, $subcategoria_id = null) use (
            $neg_id,
            $now,
            $img_prod_defecto,
            $ucfirst,
            $genClave,
            $compra_id,
            &$total_compra
        ) {
            $precio_venta    = (float)random_int(12, 95);
            $costo_unitario  = round($precio_venta * (random_int(50, 75) / 100), 2);
            $cantidad        = random_int(8, 30);
            $subtotal        = round($cantidad * $costo_unitario, 2);
            $stock_min       = random_int(2, 5);
            $stock_max       = $cantidad + random_int(15, 40);

            DB::insert('pos_product', [
                'cod_producto'      => 'FAN-' . $genClave(),
                'name'              => mb_substr($ucfirst(Lorem::ipsum(3)), 0, 120),
                'price'             => $precio_venta,
                'compra_total'      => $subtotal,
                'cantidad_comprada' => $cantidad,
                'description'       => $ucfirst(Lorem::ipsum(15)) . '.',
                'contenido01'       => '<p>' . $ucfirst(Lorem::ipsum(30)) . '.</p>',
                'contenido02'       => '<p>' . $ucfirst(Lorem::ipsum(30)) . '.</p>',
                'neg_id'            => $neg_id,
                'subcategoria_id'   => $subcategoria_id,
                'tipo_producto'     => 'ABARROTES',
                'marca_des'         => 'GENERICA',
                'is_visible'        => 1,
                'fecha_creacion'    => $now
            ]);
            $product_id = intval(DB::insertId());

            // Inventario inicial con el stock ingresado por la compra
            DB::insert('pos_inventario', [
                'product_id'   => $product_id,
                'stock_actual' => $cantidad,
                'stock_min'    => $stock_min,
                'stock_max'    => $stock_max,
                'neg_id'       => $neg_id
            ]);

            // Detalle de la compra
            DB::insert('pos_compra_detalle', [
                'compra_id'       => $compra_id,
                'product_id'      => $product_id,
                'cantidad'        => $cantidad,
                'precio_unitario' => $costo_unitario,
                'subtotal'        => $subtotal,
                'fecha_creacion'  => $now
            ]);

            // Movimiento de inventario: ENTRADA / COMPRA (stock inicial 0 + cantidad = cantidad)
            DB::insert('pos_inventario_movimiento', [
                'product_id'       => $product_id,
                'tipo'             => 'ENTRADA',
                'origen'           => 'COMPRA',
                'cantidad'         => $cantidad,
                'precio_unitario'  => $costo_unitario,
                'stock_resultante' => $cantidad,
                'referencia_id'    => $compra_id,
                'referencia_tabla' => 'pos_compra',
                'fecha'            => $now,
                'neg_id'           => $neg_id
            ]);

            DB::insert('pos_product_category', [
                'product_id'  => $product_id,
                'category_id' => $category_id,
                'neg_id'      => $neg_id
            ]);

            DB::insert('pos_product_image', [
                'product_id'     => $product_id,
                'img'            => $img_prod_defecto,
                'orden'          => 0,
                'is_visible'     => 1,
                'fecha_creacion' => $now
            ]);

            $total_compra = round($total_compra + $subtotal, 2);

            return $product_id;
        };

        $total_categorias    = 0;
        $total_subcategorias = 0;
        $total_productos     = 0;

        for ($c = 0; $c < 2; $c++) {
            DB::insert('pos_category', [
                'name'      => mb_substr($ucfirst(Lorem::ipsum(2)), 0, 50),
                'icon'      => '🏷️',
                'brief'     => mb_substr($ucfirst(Lorem::ipsum(5)), 0, 100),
                'clave_txt' => $genClave(),
                'color'     => $colores[array_rand($colores)],
                'img'       => $img_cat_defecto,
                'is_activo' => 1,
                'neg_id'    => $neg_id
            ]);
            $category_id = intval(DB::insertId());
            $total_categorias++;

            // 2 productos directos en la categoría
            for ($p = 0; $p < 2; $p++) {
                $crearProductoFantasma($category_id, null);
                $total_productos++;
            }

            // 2 subcategorías por categoría, cada una con 2 productos
            for ($s = 0; $s < 2; $s++) {
                DB::insert('pos_subcategoria', [
                    'category_id' => $category_id,
                    'nombre'      => mb_substr($ucfirst(Lorem::ipsum(2)), 0, 200),
                    'is_activo'   => 1,
                    'orden'       => $s + 1,
                    'img'         => $img_sub_defecto,
                    'is_visible'  => 1
                ]);
                $subcategoria_id = intval(DB::insertId());
                $total_subcategorias++;

                for ($sp = 0; $sp < 2; $sp++) {
                    $crearProductoFantasma($category_id, $subcategoria_id);
                    $total_productos++;
                }
            }
        }

        // 3. Actualizar el total_compra en la cabecera
        DB::update('pos_compra', [
            'total_compra' => $total_compra
        ], "compra_id = %i", $compra_id);

        DB::commit();
        Flight::json([
            'status' => 'ok',
            'msg'    => "Se crearon {$total_categorias} categorías, {$total_subcategorias} subcategorías, {$total_productos} productos fantasma, la compra #{$compra_id} (S/ " . number_format($total_compra, 2) . ") y sus movimientos de inventario 🚀"
        ]);
    } catch (Exception $e) {
        DB::rollback();
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()]);
    }
});