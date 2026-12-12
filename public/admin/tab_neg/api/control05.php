<?php
// =========================================================
// UTILIDADES DE SINCRONIZACIÓN POS (clave_txt Y CAMPOS)
// =========================================================

function neg_pos_imp_vacio($val) {
    return ($val === null || (is_string($val) && trim($val) === ''));
}

function neg_pos_imp_extraer_cod_neg($contenido) {
    if (!is_array($contenido)) {
        return '';
    }
    if (isset($contenido['cod_neg']) && !neg_pos_imp_vacio($contenido['cod_neg'])) {
        return trim((string)$contenido['cod_neg']);
    }
    if (isset($contenido['negocio']) && is_array($contenido['negocio']) && isset($contenido['negocio']['cod_neg']) && !neg_pos_imp_vacio($contenido['negocio']['cod_neg'])) {
        return trim((string)$contenido['negocio']['cod_neg']);
    }
    if (isset($contenido['contenido']) && is_array($contenido['contenido'])) {
        if (isset($contenido['contenido']['cod_neg']) && !neg_pos_imp_vacio($contenido['contenido']['cod_neg'])) {
            return trim((string)$contenido['contenido']['cod_neg']);
        }
        if (isset($contenido['contenido']['negocio']) && is_array($contenido['contenido']['negocio']) && isset($contenido['contenido']['negocio']['cod_neg']) && !neg_pos_imp_vacio($contenido['contenido']['negocio']['cod_neg'])) {
            return trim((string)$contenido['contenido']['negocio']['cod_neg']);
        }
    }
    return '';
}

function neg_pos_imp_campos($origen, $permitidos) {
    $salida = [];
    if (!is_array($origen)) {
        return $salida;
    }
    foreach ($permitidos as $campo) {
        if (array_key_exists($campo, $origen) && $origen[$campo] !== null) {
            $salida[$campo] = $origen[$campo];
        }
    }
    return $salida;
}

function neg_pos_imp_cfg_clave($tabla) {
    $cfg = [
        'pos_product_image' => ['product_id',  'product_image_id'],
        'pos_subcategoria'  => ['category_id', 'subcategoria_id'],
    ];
    if (!isset($cfg[$tabla])) {
        throw new Exception('Tabla no permitida para clave_txt POS: ' . $tabla);
    }
    return $cfg[$tabla];
}

function neg_pos_imp_clave_disponible($tabla, $alcance, $clave, $excluirId) {
    list($col, $pk) = neg_pos_imp_cfg_clave($tabla);
    $n = DB::queryFirstField(
        "SELECT COUNT(*) FROM `$tabla` WHERE `$col` = %i AND clave_txt = %s AND `$pk` <> %i",
        $alcance, $clave, (int)$excluirId
    );
    return ((int)$n === 0);
}

function neg_pos_imp_generar_clave($tabla, $alcance) {
    $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    for ($i = 0; $i < 50; $i++) {
        $c = '';
        for ($j = 0; $j < 6; $j++) {
            $c .= $chars[random_int(0, 35)];
        }
        if (neg_pos_imp_clave_disponible($tabla, $alcance, $c, 0)) {
            return $c;
        }
    }
    throw new Exception('No se pudo generar una clave_txt única en ' . $tabla);
}

function neg_pos_imp_buscar($tabla, $alcance, $claveJson, $campoRespaldo, $valorRespaldo) {
    list($col, $pk) = neg_pos_imp_cfg_clave($tabla);
    $row = null;
    if (!neg_pos_imp_vacio($claveJson)) {
        $row = DB::queryFirstRow(
            "SELECT * FROM `$tabla` WHERE `$col` = %i AND clave_txt = %s LIMIT 1",
            $alcance, $claveJson
        );
    }
    if (!$row && !neg_pos_imp_vacio($valorRespaldo)) {
        $row = DB::queryFirstRow(
            "SELECT * FROM `$tabla` WHERE `$col` = %i AND `$campoRespaldo` = %s LIMIT 1",
            $alcance, $valorRespaldo
        );
    }
    return $row;
}

function neg_pos_imp_clave_para_actualizar($tabla, $alcance, $claveJson, $row) {
    list($col, $pk) = neg_pos_imp_cfg_clave($tabla);
    $claveActual = isset($row['clave_txt']) ? (string)$row['clave_txt'] : '';

    if (neg_pos_imp_vacio($claveJson)) {
        return ($claveActual === '') ? neg_pos_imp_generar_clave($tabla, $alcance) : null;
    }
    if (strcasecmp($claveActual, $claveJson) === 0) {
        return null;
    }
    if (neg_pos_imp_clave_disponible($tabla, $alcance, $claveJson, $row[$pk])) {
        return $claveJson;
    }
    return null;
}

function neg_pos_imp_clave_nueva($tabla, $alcance, $claveJson) {
    if (!neg_pos_imp_vacio($claveJson)) {
        return $claveJson;
    }
    return neg_pos_imp_generar_clave($tabla, $alcance);
}

// =========================================================
// EXPORTAR JSON SOLO DE POS PARA UN NEGOCIO ESPECÍFICO
// =========================================================
Flight::route('POST /QQvN/pos/exportar', function () {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data        = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id      = intval($data['neg_id'] ?? 0);
        $cod_neg_req = trim((string)($data['cod_neg'] ?? ''));

        if ($neg_id <= 0) {
            Flight::json(['status' => 'error', 'msg' => 'neg_id inválido'], 400);
            return;
        }

        $neg = DB::queryFirstRow("
            SELECT neg_id, cod_neg, nombre, slug
            FROM reg_neg
            WHERE neg_id = %i AND borrado_el IS NULL
            LIMIT 1
        ", $neg_id);

        if (!$neg) {
            Flight::json(['status' => 'error', 'msg' => 'Negocio no encontrado'], 404);
            return;
        }

        $cod_neg_db = trim((string)($neg['cod_neg'] ?? ''));
        if ($cod_neg_db === '' || $cod_neg_db === '0') {
            Flight::json(['status' => 'error', 'msg' => 'El negocio no tiene un código de negocio (cod_neg) válido asignado'], 400);
            return;
        }

        if ($cod_neg_req !== '' && strcasecmp($cod_neg_req, $cod_neg_db) !== 0) {
            Flight::json([
                'status' => 'error',
                'msg'    => 'El cod_neg enviado (' . $cod_neg_req . ') no coincide con el del negocio (' . $cod_neg_db . ')'
            ], 400);
            return;
        }

        $categorias = DB::query("
            SELECT category_id, clave_txt, name, icon, brief, color, priority, img, is_activo
            FROM pos_category
            WHERE neg_id = %i AND borrado_el IS NULL
            ORDER BY priority ASC, category_id ASC
        ", $neg_id);

        $posArbol = [];
        $productosExportados = [];

        foreach ($categorias as $cat) {
            $catId = (int)$cat['category_id'];

            // Subcategorías de la categoría POS
            $subcatsRaw = DB::query("
                SELECT subcategoria_id, clave_txt, nombre, is_activo, orden
                FROM pos_subcategoria
                WHERE category_id = %i AND borrado_el IS NULL
                ORDER BY orden ASC, subcategoria_id ASC
            ", $catId);

            $subcatsSalida = [];
            $subcatClaveMap = [];
            foreach ($subcatsRaw as $sc) {
                $scId = (int)$sc['subcategoria_id'];
                $scClave = $sc['clave_txt'] ?? null;
                if ($scClave !== null && $scClave !== '') {
                    $subcatClaveMap[$scId] = $scClave;
                }
                $subcatsSalida[] = [
                    'subcategoria_id' => $scId,
                    'clave_txt'       => $scClave,
                    'nombre'          => $sc['nombre'],
                    'is_activo'       => (int)($sc['is_activo'] ?? 1),
                    'orden'           => (int)($sc['orden'] ?? 0)
                ];
            }

            // Productos vinculados a la categoría POS
            $prodsRaw = DB::query("
                SELECT p.product_id, p.cod_producto, p.name, p.price, p.marca_des,
                       p.description, p.is_visible, p.tipo_producto, p.variantes_json,
                       p.subcategoria_id
                FROM pos_product p
                INNER JOIN pos_product_category ppc ON ppc.product_id = p.product_id
                WHERE ppc.category_id = %i
                  AND ppc.borrado_el IS NULL
                  AND p.neg_id = %i
                  AND p.borrado_el IS NULL
                ORDER BY p.product_id ASC
            ", $catId, $neg_id);

            $prodsSalida = [];
            foreach ($prodsRaw as $prod) {
                $prodId = (int)$prod['product_id'];
                $productosExportados[$prodId] = true;

                $imgsRaw = DB::query("
                    SELECT product_image_id, clave_txt, cod_producto, img, orden, is_visible
                    FROM pos_product_image
                    WHERE product_id = %i AND borrado_el IS NULL
                    ORDER BY orden ASC, product_image_id ASC
                ", $prodId);

                $imgsSalida = [];
                foreach ($imgsRaw as $im) {
                    $imgsSalida[] = [
                        'product_image_id' => (int)$im['product_image_id'],
                        'clave_txt'        => $im['clave_txt'] ?? null,
                        'cod_producto'     => $im['cod_producto'] ?? $prod['cod_producto'],
                        'img'              => $im['img'],
                        'orden'            => (int)($im['orden'] ?? 0),
                        'is_visible'       => (int)($im['is_visible'] ?? 1)
                    ];
                }

                $variantes = null;
                if (!empty($prod['variantes_json'])) {
                    $decVar = json_decode($prod['variantes_json'], true);
                    $variantes = (json_last_error() === JSON_ERROR_NONE) ? $decVar : $prod['variantes_json'];
                }

                $subIdProd = !empty($prod['subcategoria_id']) ? (int)$prod['subcategoria_id'] : null;
                $subClaveProd = ($subIdProd && isset($subcatClaveMap[$subIdProd])) ? $subcatClaveMap[$subIdProd] : null;

                $prodsSalida[] = [
                    'product_id'             => $prodId,
                    'cod_producto'           => $prod['cod_producto'],
                    'name'                   => $prod['name'],
                    'price'                  => is_numeric($prod['price']) ? (float)$prod['price'] : 0,
                    'marca_des'              => $prod['marca_des'],
                    'description'            => $prod['description'],
                    'is_visible'             => (int)($prod['is_visible'] ?? 1),
                    'tipo_producto'          => $prod['tipo_producto'],
                    'variantes_json'         => $variantes,
                    'subcategoria_id'        => $subIdProd,
                    'subcategoria_clave_txt' => $subClaveProd,
                    'imagenes'               => $imgsSalida
                ];
            }

            $posArbol[] = [
                'category_id'   => $catId,
                'clave_txt'     => $cat['clave_txt'] ?? null,
                'name'          => $cat['name'],
                'icon'          => $cat['icon'] ?? null,
                'brief'         => $cat['brief'] ?? null,
                'color'         => $cat['color'] ?? null,
                'priority'      => (int)($cat['priority'] ?? 0),
                'img'           => $cat['img'] ?? null,
                'is_activo'     => (int)($cat['is_activo'] ?? 1),
                'subcategorias' => $subcatsSalida,
                'productos'     => $prodsSalida
            ];
        }

        // Productos POS activos sin categoría asignada (si existieran)
        $todosProds = DB::query("
            SELECT product_id, cod_producto, name, price, marca_des,
                   description, is_visible, tipo_producto, variantes_json,
                   subcategoria_id
            FROM pos_product
            WHERE neg_id = %i AND borrado_el IS NULL
            ORDER BY product_id ASC
        ", $neg_id);

        $huerfanosSalida = [];
        foreach ($todosProds as $prod) {
            $prodId = (int)$prod['product_id'];
            if (isset($productosExportados[$prodId])) {
                continue;
            }

            $imgsRaw = DB::query("
                SELECT product_image_id, clave_txt, cod_producto, img, orden, is_visible
                FROM pos_product_image
                WHERE product_id = %i AND borrado_el IS NULL
                ORDER BY orden ASC, product_image_id ASC
            ", $prodId);

            $imgsSalida = [];
            foreach ($imgsRaw as $im) {
                $imgsSalida[] = [
                    'product_image_id' => (int)$im['product_image_id'],
                    'clave_txt'        => $im['clave_txt'] ?? null,
                    'cod_producto'     => $im['cod_producto'] ?? $prod['cod_producto'],
                    'img'              => $im['img'],
                    'orden'            => (int)($im['orden'] ?? 0),
                    'is_visible'       => (int)($im['is_visible'] ?? 1)
                ];
            }

            $variantes = null;
            if (!empty($prod['variantes_json'])) {
                $decVar = json_decode($prod['variantes_json'], true);
                $variantes = (json_last_error() === JSON_ERROR_NONE) ? $decVar : $prod['variantes_json'];
            }

            $huerfanosSalida[] = [
                'product_id'             => $prodId,
                'cod_producto'           => $prod['cod_producto'],
                'name'                   => $prod['name'],
                'price'                  => is_numeric($prod['price']) ? (float)$prod['price'] : 0,
                'marca_des'              => $prod['marca_des'],
                'description'            => $prod['description'],
                'is_visible'             => (int)($prod['is_visible'] ?? 1),
                'tipo_producto'          => $prod['tipo_producto'],
                'variantes_json'         => $variantes,
                'subcategoria_id'        => !empty($prod['subcategoria_id']) ? (int)$prod['subcategoria_id'] : null,
                'subcategoria_clave_txt' => null,
                'imagenes'               => $imgsSalida
            ];
        }

        if (!empty($huerfanosSalida)) {
            $posArbol[] = [
                'category_id'   => 0,
                'clave_txt'     => null,
                'name'          => 'General',
                'icon'          => null,
                'brief'         => null,
                'color'         => null,
                'priority'      => 999,
                'img'           => null,
                'is_activo'     => 1,
                'subcategorias' => [],
                'productos'     => $huerfanosSalida
            ];
        }

        Flight::json([
            'status'       => 'ok',
            'cod_neg'      => $cod_neg_db,
            'negocio'      => $neg,
            'exportado_el' => date('Y-m-d H:i:s'),
            'tipo'         => 'pos',
            'pos'          => $posArbol
        ]);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => 'Error al exportar POS: ' . $e->getMessage()], 500);
    }
});

// =========================================================
// IMPORTAR JSON SOLO DE POS PARA UN NEGOCIO ESPECÍFICO
// (Si el JSON trae web, pos y sliders, ignora web y sliders)
// =========================================================
Flight::route('POST /QQvN/pos/importar', function () {
    $transaccion = false;
    try {
        autentificar_administrador();
        DB::query("SET NAMES 'utf8mb4'");

        $rawBody = json_decode(Flight::request()->getBody(), true);
        $data = is_array($rawBody) ? $rawBody : Flight::request()->data->getData();

        $neg_id = intval($data['neg_id'] ?? 0);
        if ($neg_id <= 0) {
            Flight::json(['status' => 'error', 'msg' => 'No se pudo determinar el negocio (neg_id)'], 400);
            return;
        }

        $negExiste = DB::queryFirstRow("
            SELECT neg_id, cod_neg, nombre
            FROM reg_neg
            WHERE neg_id = %i AND borrado_el IS NULL
            LIMIT 1
        ", $neg_id);
        if (!$negExiste) {
            Flight::json(['status' => 'error', 'msg' => 'El negocio seleccionado no existe'], 404);
            return;
        }

        $cod_neg_db = trim((string)($negExiste['cod_neg'] ?? ''));
        if ($cod_neg_db === '' || $cod_neg_db === '0') {
            Flight::json(['status' => 'error', 'msg' => 'El negocio destino no tiene un código de negocio (cod_neg) válido asignado'], 400);
            return;
        }

        $contenido = $data['contenido'] ?? null;

        if (is_string($contenido)) {
            $dec = json_decode($contenido, true);
            if (is_array($dec)) {
                $contenido = $dec;
            }
        }

        if (!$contenido && (isset($data['pos']) || isset($data['web']) || isset($data['sliders']))) {
            $contenido = $data;
        }

        if (!$contenido || !is_array($contenido)) {
            Flight::json(['status' => 'error', 'msg' => 'JSON inválido o vacío'], 400);
            return;
        }

        $cod_neg_json = neg_pos_imp_extraer_cod_neg($contenido);
        if ($cod_neg_json === '' || $cod_neg_json === '0') {
            Flight::json(['status' => 'error', 'msg' => 'El JSON a importar no contiene el identificador cod_neg'], 400);
            return;
        }

        if (strcasecmp($cod_neg_json, $cod_neg_db) !== 0) {
            Flight::json([
                'status' => 'error',
                'msg'    => 'El cod_neg del JSON (' . $cod_neg_json . ') no coincide con el cod_neg del negocio (' . $cod_neg_db . ')'
            ], 400);
            return;
        }

        // Extraer únicamente la parte de POS (soporta JSON completo o solo POS)
        $posLista = null;
        if (isset($contenido['pos']) && is_array($contenido['pos'])) {
            $posLista = $contenido['pos'];
        } elseif (isset($contenido['contenido']['pos']) && is_array($contenido['contenido']['pos'])) {
            $posLista = $contenido['contenido']['pos'];
        } elseif (array_keys($contenido) === range(0, count($contenido) - 1)) {
            // Arreglo raíz directo de categorías POS
            $posLista = $contenido;
        }

        if ($posLista === null || !is_array($posLista)) {
            Flight::json(['status' => 'error', 'msg' => 'El JSON no contiene una sección "pos" válida para importar'], 400);
            return;
        }

        $n = [];
        $cnt = function ($clave) use (&$n) {
            $n[$clave] = ($n[$clave] ?? 0) + 1;
        };

        $tiposProducto = ['ABARROTES', 'CUARTO_HOTEL', 'PLATO', 'ESTACIONAMIENTO', 'ELECTRODOMESTICO'];

        DB::startTransaction();
        $transaccion = true;

        $mapaSubcat = [];
        $mapaSubcatClave = [];

        foreach ($posLista as $pcatJson) {
            if (!is_array($pcatJson)) {
                continue;
            }

            $nombreCat = $pcatJson['name'] ?? ($pcatJson['nombre'] ?? '');
            $claveCat  = $pcatJson['clave_txt'] ?? '';

            if (neg_pos_imp_vacio($nombreCat) && neg_pos_imp_vacio($claveCat)) {
                continue;
            }

            $pcatDb = null;
            if (!neg_pos_imp_vacio($claveCat)) {
                $pcatDb = DB::queryFirstRow("SELECT * FROM pos_category WHERE neg_id = %i AND clave_txt = %s", $neg_id, $claveCat);
            }
            if (!$pcatDb && !neg_pos_imp_vacio($nombreCat)) {
                $pcatDb = DB::queryFirstRow("SELECT * FROM pos_category WHERE neg_id = %i AND name = %s", $neg_id, $nombreCat);
            }

            $camposPcat = neg_pos_imp_campos($pcatJson, ['name', 'icon', 'brief', 'color', 'priority', 'img', 'is_activo']);
            if (!isset($camposPcat['name']) && !neg_pos_imp_vacio($nombreCat)) {
                $camposPcat['name'] = $nombreCat;
            }

            if ($pcatDb) {
                $camposPcat['borrado_el'] = null;
                DB::update('pos_category', $camposPcat, "category_id = %i", $pcatDb['category_id']);
                $pcatId = (int)$pcatDb['category_id'];
                $cnt('pos_categorias_actualizadas');
            } else {
                $camposPcat['name']      = $nombreCat;
                $camposPcat['clave_txt'] = $claveCat;
                $camposPcat['neg_id']    = $neg_id;
                if (!isset($camposPcat['is_activo'])) {
                    $camposPcat['is_activo'] = 1;
                }
                DB::insert('pos_category', $camposPcat);
                $pcatId = (int)DB::insertId();
                $cnt('pos_categorias_nuevas');
            }

            // Subcategorías POS
            if (isset($pcatJson['subcategorias']) && is_array($pcatJson['subcategorias'])) {
                foreach ($pcatJson['subcategorias'] as $spJson) {
                    if (!is_array($spJson)) {
                        continue;
                    }
                    $nombreSub = $spJson['nombre'] ?? ($spJson['name'] ?? '');
                    $claveSub  = trim((string)($spJson['clave_txt'] ?? ''));
                    if (empty($nombreSub) && $claveSub === '') {
                        continue;
                    }

                    $spDb = neg_pos_imp_buscar('pos_subcategoria', $pcatId, $claveSub, 'nombre', $nombreSub);
                    $camposSp = neg_pos_imp_campos($spJson, ['nombre', 'is_activo', 'orden']);
                    if (!isset($camposSp['nombre']) && !empty($nombreSub)) {
                        $camposSp['nombre'] = $nombreSub;
                    }

                    if ($spDb) {
                        $nuevaClave = neg_pos_imp_clave_para_actualizar('pos_subcategoria', $pcatId, $claveSub, $spDb);
                        if ($nuevaClave !== null) {
                            $camposSp['clave_txt'] = $nuevaClave;
                        }
                        $camposSp['neg_id']     = $neg_id;
                        $camposSp['borrado_el'] = null;
                        DB::update('pos_subcategoria', $camposSp, "subcategoria_id = %i", $spDb['subcategoria_id']);
                        $spId = (int)$spDb['subcategoria_id'];
                        $claveFinalSub = $nuevaClave !== null ? $nuevaClave : ($spDb['clave_txt'] ?? '');
                        $cnt('pos_subcategorias_actualizadas');
                    } else {
                        if (empty($nombreSub)) {
                            continue;
                        }
                        $camposSp['category_id'] = $pcatId;
                        $camposSp['neg_id']      = $neg_id;
                        $camposSp['nombre']      = $nombreSub;
                        $camposSp['clave_txt']   = neg_pos_imp_clave_nueva('pos_subcategoria', $pcatId, $claveSub);
                        if (!isset($camposSp['is_activo'])) {
                            $camposSp['is_activo'] = 1;
                        }
                        DB::insert('pos_subcategoria', $camposSp);
                        $spId = (int)DB::insertId();
                        $claveFinalSub = $camposSp['clave_txt'];
                        $cnt('pos_subcategorias_nuevas');
                    }

                    if (isset($spJson['subcategoria_id'])) {
                        $mapaSubcat[$spJson['subcategoria_id']] = $spId;
                    }
                    if ($claveSub !== '') {
                        $mapaSubcatClave[$pcatId][strtolower($claveSub)] = $spId;
                    }
                    if (!neg_pos_imp_vacio($claveFinalSub)) {
                        $mapaSubcatClave[$pcatId][strtolower($claveFinalSub)] = $spId;
                    }
                }
            }

            // Productos POS
            if (isset($pcatJson['productos']) && is_array($pcatJson['productos'])) {
                foreach ($pcatJson['productos'] as $prodJson) {
                    if (!is_array($prodJson)) {
                        continue;
                    }
                    $nombreProd = $prodJson['name'] ?? ($prodJson['nombre'] ?? '');
                    $codProd    = $prodJson['cod_producto'] ?? '';

                    $prodDb = null;
                    if (!empty($codProd)) {
                        $prodDb = DB::queryFirstRow("SELECT * FROM pos_product WHERE neg_id = %i AND cod_producto = %s", $neg_id, $codProd);
                    }
                    if (!$prodDb && empty($codProd) && !empty($nombreProd)) {
                        $prodDb = DB::queryFirstRow("SELECT * FROM pos_product WHERE neg_id = %i AND name = %s", $neg_id, $nombreProd);
                    }

                    $camposProd = neg_pos_imp_campos($prodJson, ['name', 'price', 'marca_des', 'description', 'is_visible']);
                    if (!isset($camposProd['name']) && !empty($nombreProd)) {
                        $camposProd['name'] = $nombreProd;
                    }

                    if (isset($prodJson['tipo_producto']) && in_array($prodJson['tipo_producto'], $tiposProducto, true)) {
                        $camposProd['tipo_producto'] = $prodJson['tipo_producto'];
                    }

                    if (array_key_exists('variantes_json', $prodJson) && $prodJson['variantes_json'] !== null) {
                        $vj = $prodJson['variantes_json'];
                        if (is_array($vj)) {
                            $camposProd['variantes_json'] = json_encode($vj, JSON_UNESCAPED_UNICODE);
                        } elseif (is_string($vj) && $vj !== '' && json_decode($vj) !== null) {
                            $camposProd['variantes_json'] = $vj;
                        }
                    }

                    $subClaveProd = trim((string)($prodJson['subcategoria_clave_txt'] ?? ''));
                    if ($subClaveProd !== '') {
                        $spIdProd = $mapaSubcatClave[$pcatId][strtolower($subClaveProd)] ?? null;
                        if (!$spIdProd) {
                            $spFila = DB::queryFirstRow(
                                "SELECT subcategoria_id FROM pos_subcategoria WHERE category_id = %i AND clave_txt = %s AND borrado_el IS NULL LIMIT 1",
                                $pcatId, $subClaveProd
                            );
                            if ($spFila) {
                                $spIdProd = (int)$spFila['subcategoria_id'];
                            }
                        }
                        if ($spIdProd) {
                            $camposProd['subcategoria_id'] = $spIdProd;
                        }
                    } elseif (array_key_exists('subcategoria_id', $prodJson)) {
                        $sj = $prodJson['subcategoria_id'];
                        $camposProd['subcategoria_id'] = ($sj !== null && isset($mapaSubcat[$sj])) ? $mapaSubcat[$sj] : null;
                    }

                    $camposProd['fecha_modificacion'] = date('Y-m-d H:i:s');

                    if ($prodDb) {
                        $camposProd['borrado_el'] = null;
                        DB::update('pos_product', $camposProd, "product_id = %i", $prodDb['product_id']);
                        $prodId   = (int)$prodDb['product_id'];
                        $codFinal = $prodDb['cod_producto'];
                        $cnt('pos_productos_actualizados');
                    } else {
                        $codFinal = !empty($codProd) ? $codProd : 'AUTO_' . uniqid();
                        $camposProd['name']           = $nombreProd;
                        $camposProd['cod_producto']   = $codFinal;
                        $camposProd['neg_id']         = $neg_id;
                        $camposProd['fecha_creacion'] = date('Y-m-d H:i:s');
                        if (!isset($camposProd['price'])) {
                            $camposProd['price'] = 0;
                        }
                        if (!isset($camposProd['marca_des'])) {
                            $camposProd['marca_des'] = 'GENERICO';
                        }
                        if (!isset($camposProd['description'])) {
                            $camposProd['description'] = '';
                        }
                        if (!isset($camposProd['is_visible'])) {
                            $camposProd['is_visible'] = 1;
                        }
                        DB::insert('pos_product', $camposProd);
                        $prodId = (int)DB::insertId();
                        $cnt('pos_productos_nuevos');
                    }

                    // Relación pos_product_category
                    $relDb = DB::queryFirstRow("SELECT * FROM pos_product_category WHERE category_id = %i AND product_id = %i", $pcatId, $prodId);
                    if (!$relDb) {
                        DB::insert('pos_product_category', [
                            'category_id' => $pcatId,
                            'product_id'  => $prodId,
                            'is_visible'  => 1,
                            'neg_id'      => $neg_id
                        ]);
                    } else {
                        DB::update('pos_product_category', [
                            'is_visible' => 1,
                            'neg_id'     => $neg_id,
                            'borrado_el' => null
                        ], "category_id = %i AND product_id = %i", $pcatId, $prodId);
                    }

                    // Imágenes del producto POS
                    if (isset($prodJson['imagenes']) && is_array($prodJson['imagenes'])) {
                        foreach ($prodJson['imagenes'] as $pimJson) {
                            if (!is_array($pimJson)) {
                                continue;
                            }
                            $urlPim = $pimJson['img'] ?? '';
                            if (empty($urlPim)) {
                                continue;
                            }
                            $clavePim = trim((string)($pimJson['clave_txt'] ?? ''));

                            $pimDb = neg_pos_imp_buscar('pos_product_image', $prodId, $clavePim, 'img', $urlPim);
                            if ($pimDb) {
                                $upPim = [
                                    'img'        => $urlPim,
                                    'orden'      => $pimJson['orden'] ?? 0,
                                    'is_visible' => $pimJson['is_visible'] ?? 1,
                                    'borrado_el' => null
                                ];
                                $nuevaClave = neg_pos_imp_clave_para_actualizar('pos_product_image', $prodId, $clavePim, $pimDb);
                                if ($nuevaClave !== null) {
                                    $upPim['clave_txt'] = $nuevaClave;
                                }
                                DB::update('pos_product_image', $upPim, "product_image_id = %i", $pimDb['product_image_id']);
                                $cnt('pos_imagenes_actualizadas');
                            } else {
                                DB::insert('pos_product_image', [
                                    'clave_txt'    => neg_pos_imp_clave_nueva('pos_product_image', $prodId, $clavePim),
                                    'product_id'   => $prodId,
                                    'cod_producto' => $codFinal,
                                    'img'          => $urlPim,
                                    'orden'        => $pimJson['orden'] ?? 0,
                                    'is_visible'   => $pimJson['is_visible'] ?? 1
                                ]);
                                $cnt('pos_imagenes_nuevas');
                            }
                        }
                    }
                }
            }
        }

        DB::commit();
        $transaccion = false;

        Flight::json([
            'status'  => 'ok',
            'msg'     => 'Importación POS completada correctamente',
            'resumen' => $n
        ]);
    } catch (Throwable $e) {
        if ($transaccion) {
            try {
                DB::rollback();
            } catch (Throwable $e2) {
            }
        }
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});