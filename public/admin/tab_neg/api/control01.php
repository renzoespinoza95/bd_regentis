<?php
// =========================================================
// RENDERIZADO DE VISTA PRINCIPAL
// =========================================================
Flight::route('GET /neg/inicio', function () {
    include DEFINITION;
    autentificar_administrador();
    global $administrador_actual;
    $neg_id_actual = (int)($administrador_actual['neg_id'] ?? 0);
    
    ob_start();
    perso::start();
    perso::favicon();
    perso::jquery2();
    perso::jquery_ui();
    perso::vuejs2();
    perso::apprise();
    perso::vue_select();
    perso::font_awesome();
    perso::js();
    perso::block_ui();
    perso::perso();
    perso::datatables();
    perso::global_env($GLOBALS['apphost'], $GLOBALS['varhost']);
    $head_extra = ob_get_clean();

    $m = new Mustache();
    
    $template = file_get_contents(VARPATH . '/public/admin/tab_neg/neg.html');
    
    $partials = [
        'head'             => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/head.html'),
        'menu_flot'        => file_get_contents(VARPATH . '/public/admin/menu_flot.html'),
        'navbar_negocios'  => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/navbar_negocios.html'),
        'modal_negocio'    => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_negocio.html'),
        'modal_mercados'   => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_mercados.html'),
        'modal_cat_mercado'=> file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_cat_mercado.html'),
        'modal_propietario'=> file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_propietario.html'),
        'modal_rubros'     => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_rubros.html'),
        'modal_logo'       => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_logo.html'),
        'modal_mesas'      => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_mesas.html'),
        'modal_arbol'      => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_arbol.html'),
        'modal_pos_io'     => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_pos_io.html'),
        'modal_reiniciar'  => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/modal_reiniciar.html'),
        'scripts'          => file_get_contents(VARPATH . '/public/admin/tab_neg/comp_neg/scripts.html')
    ];

    ob_start();
    include VARPATH . "/public/admin/footer.php";
    $footer_html = ob_get_clean();

    // Obtenemos el título del sitio desde la variable global $varhost o definición
    $titulo_sitio = vari('titulo_sitio');

    echo $m->render($template, [
        'head_extra'    => $head_extra,
        'footer_html'   => $footer_html,
        'varhost'       => $varhost,
        'titulo_sitio'  => $titulo_sitio,
        'neg_id_actual' => $neg_id_actual
    ], $partials);
});

// =========================================================
// LISTAR NEGOCIOS
// =========================================================
Flight::route('GET /neg/listar', function () {
    autentificar_administrador();

    $negocios = DB::query("
        SELECT 
            n.neg_id,
            n.cod_neg,
            n.nombre,
            n.slug,
            n.puesto,
            n.celular_informes,
            n.direccion,
            n.img_logo,
            n.is_activo,
            n.fecha_creacion,
            n.fecha_fin_premium,
            n.mercado_id,
            m.nombre AS mercado_nombre,
            (SELECT COUNT(*) FROM reg_slider s WHERE s.neg_id = n.neg_id AND s.borrado_el IS NULL) AS total_sliders,
            (SELECT COUNT(*) FROM reg_cat_pag_web c WHERE c.neg_id = n.neg_id AND c.borrado_el IS NULL) AS total_cat_web,
            (SELECT COUNT(*) FROM reg_subcat_pag_web sc 
                INNER JOIN reg_cat_pag_web c2 ON sc.cat_pag_web_id = c2.cat_pag_web_id 
                WHERE c2.neg_id = n.neg_id AND sc.borrado_el IS NULL AND c2.borrado_el IS NULL) AS total_subcat_web,
            (SELECT COUNT(*) FROM reg_item_pag_web i 
                INNER JOIN reg_subcat_pag_web sc2 ON i.subcat_pag_web_id = sc2.subcat_pag_web_id 
                INNER JOIN reg_cat_pag_web c3 ON sc2.cat_pag_web_id = c3.cat_pag_web_id 
                WHERE c3.neg_id = n.neg_id AND i.borrado_el IS NULL AND sc2.borrado_el IS NULL AND c3.borrado_el IS NULL) AS total_items_web,
            (SELECT COUNT(*) FROM pos_category pc WHERE pc.neg_id = n.neg_id AND pc.borrado_el IS NULL) AS total_cat_pos,
            (SELECT COUNT(*) FROM pos_subcategoria psc WHERE psc.neg_id = n.neg_id AND psc.borrado_el IS NULL) AS total_subcat_pos,
            (SELECT COUNT(*) FROM pos_product pp WHERE pp.neg_id = n.neg_id AND pp.borrado_el IS NULL) AS total_items_pos
        FROM reg_neg n
        LEFT JOIN reg_mercado m ON n.mercado_id = m.mercado_id
        WHERE n.borrado_el IS NULL
        ORDER BY n.neg_id DESC
    ");

    foreach ($negocios as &$n) {
        $rubros = DB::query("
            SELECT r.rubro_id, r.nombre
            FROM reg_rubroxneg rx
            INNER JOIN reg_rubro r ON rx.rubro_id = r.rubro_id
            WHERE rx.neg_id = %i AND rx.is_activo = 1 AND rx.borrado_el IS NULL AND r.borrado_el IS NULL
        ", $n['neg_id']);

        $n['rubros_obj'] = $rubros;
        $n['rubros'] = !empty($rubros)
            ? implode(', ', array_column($rubros, 'nombre'))
            : '';

        $prop = DB::queryFirstRow("
            SELECT u.cod_usu, u.nombres_apellidos
            FROM reg_negxusu nx
            INNER JOIN reg_usu u ON nx.usu_id = u.usu_id
            WHERE nx.neg_id = %i AND nx.is_activo = 1 AND nx.borrado_el IS NULL AND u.borrado_el IS NULL
            ORDER BY nx.negxusu_id DESC
            LIMIT 1
        ", $n['neg_id']);

        $n['propietario'] = $prop ? ($prop['cod_usu'] . ' - ' . $prop['nombres_apellidos']) : null;
    }

    Flight::json([
        'status' => 'ok',
        'data'   => $negocios
    ]);
});

// =========================================================
// REINICIAR MÓDULOS SELECCIONADOS (POS, WEB, SLIDERS)
// =========================================================
Flight::route('POST /neg/reiniciar', function () {
    autentificar_administrador();

    $data    = json_decode(Flight::request()->getBody(), true) ?: $_POST;
    $neg_id  = intval($data['neg_id'] ?? 0);
    $doPos   = filter_var($data['pos'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $doWeb   = filter_var($data['web'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $doSlid  = filter_var($data['sliders'] ?? false, FILTER_VALIDATE_BOOLEAN);

    if ($neg_id <= 0) {
        Flight::json(['status' => 'error', 'msg' => 'neg_id inválido'], 400);
        return;
    }

    if (!$doPos && !$doWeb && !$doSlid) {
        Flight::json(['status' => 'error', 'msg' => 'Seleccione al menos una opción (POS, Web o Sliders)'], 400);
        return;
    }

    $neg = DB::queryFirstRow("SELECT neg_id FROM reg_neg WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
    if (!$neg) {
        Flight::json(['status' => 'error', 'msg' => 'Negocio no encontrado'], 404);
        return;
    }

    $modulosReiniciados = [];

    DB::startTransaction();
    try {
        // -----------------------------------------------------
        // 1. SOFT DELETE POS
        // -----------------------------------------------------
        if ($doPos) {
            DB::query("
                UPDATE pos_product_image pi
                INNER JOIN pos_product p ON pi.product_id = p.product_id
                SET pi.borrado_el = NOW()
                WHERE p.neg_id = %i AND pi.borrado_el IS NULL
            ", $neg_id);

            DB::query("
                UPDATE pos_product_category ppc
                INNER JOIN pos_product p ON ppc.product_id = p.product_id
                SET ppc.borrado_el = NOW()
                WHERE p.neg_id = %i AND ppc.borrado_el IS NULL
            ", $neg_id);

            DB::query("
                UPDATE pos_product_category ppc
                INNER JOIN pos_category c ON ppc.category_id = c.category_id
                SET ppc.borrado_el = NOW()
                WHERE c.neg_id = %i AND ppc.borrado_el IS NULL
            ", $neg_id);

            DB::query("UPDATE pos_product SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
            DB::query("UPDATE pos_subcategoria SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
            DB::query("UPDATE pos_category SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);

            DB::query("
                UPDATE pos_product_order_detail pod
                INNER JOIN pos_product_order po ON pod.product_order_id = po.product_order_id
                SET pod.borrado_el = NOW()
                WHERE po.neg_id = %i AND pod.borrado_el IS NULL
            ", $neg_id);

            DB::query("UPDATE pos_product_order SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
            DB::query("UPDATE pos_pago SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
            DB::query("UPDATE pos_por_pagar SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
            DB::query("UPDATE pos_venta_borrador SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);

            DB::query("
                UPDATE pos_compra_detalle cd
                INNER JOIN pos_compra c ON cd.compra_id = c.compra_id
                SET cd.borrado_el = NOW()
                WHERE c.neg_id = %i AND cd.borrado_el IS NULL
            ", $neg_id);

            DB::query("UPDATE pos_compra SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);
            DB::query("UPDATE pos_proveedor SET borrado_el = NOW() WHERE neg_id = %i AND borrado_el IS NULL", $neg_id);

            DB::query("
                UPDATE pos_cliente
                SET borrado_el = NOW()
                WHERE neg_id = %i AND (dni IS NULL OR dni != '0001') AND borrado_el IS NULL
            ", $neg_id);

            $clienteGeneralId = DB::queryFirstField("
                SELECT cliente_id
                FROM pos_cliente
                WHERE neg_id = %i AND dni = '0001'
                ORDER BY cliente_id ASC
                LIMIT 1
            ", $neg_id);

            if ($clienteGeneralId) {
                DB::update('pos_cliente', [
                    'nombres_apellidos' => 'PUBLICO GENERAL',
                    'is_activo'         => 1,
                    'borrado_el'        => null
                ], 'cliente_id = %i', $clienteGeneralId);
            } else {
                DB::insert('pos_cliente', [
                    'nombres_apellidos' => 'PUBLICO GENERAL',
                    'dni'               => '0001',
                    'is_activo'         => 1,
                    'neg_id'            => $neg_id
                ]);
            }

            DB::query("DELETE FROM pos_inventario_movimiento WHERE neg_id = %i", $neg_id);
            DB::query("DELETE FROM pos_inventario WHERE neg_id = %i", $neg_id);

            $modulosReiniciados[] = 'POS';
        }

        // -----------------------------------------------------
        // 2. SOFT DELETE WEB
        // -----------------------------------------------------
        if ($doWeb) {
            $colImgBorrado = DB::queryFirstField("
                SELECT COUNT(*)
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'reg_pag_item_img'
                  AND COLUMN_NAME = 'borrado_el'
            ");
            if ((int)$colImgBorrado > 0) {
                DB::query("
                    UPDATE reg_pag_item_img img
                    INNER JOIN reg_item_pag_web i ON img.item_pag_web_id = i.item_pag_web_id
                    INNER JOIN reg_subcat_pag_web sc ON i.subcat_pag_web_id = sc.subcat_pag_web_id
                    INNER JOIN reg_cat_pag_web c ON sc.cat_pag_web_id = c.cat_pag_web_id
                    SET img.borrado_el = NOW()
                    WHERE c.neg_id = %i AND img.borrado_el IS NULL
                ", $neg_id);
            }

            $colVidBorrado = DB::queryFirstField("
                SELECT COUNT(*)
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'reg_pag_item_vid'
                  AND COLUMN_NAME = 'borrado_el'
            ");
            if ((int)$colVidBorrado > 0) {
                DB::query("
                    UPDATE reg_pag_item_vid vid
                    INNER JOIN reg_item_pag_web i ON vid.item_pag_web_id = i.item_pag_web_id
                    INNER JOIN reg_subcat_pag_web sc ON i.subcat_pag_web_id = sc.subcat_pag_web_id
                    INNER JOIN reg_cat_pag_web c ON sc.cat_pag_web_id = c.cat_pag_web_id
                    SET vid.borrado_el = NOW()
                    WHERE c.neg_id = %i AND vid.borrado_el IS NULL
                ", $neg_id);
            }

            DB::query("
                UPDATE reg_item_pag_web i
                INNER JOIN reg_subcat_pag_web sc ON i.subcat_pag_web_id = sc.subcat_pag_web_id
                INNER JOIN reg_cat_pag_web c ON sc.cat_pag_web_id = c.cat_pag_web_id
                SET i.borrado_el = NOW()
                WHERE c.neg_id = %i AND i.borrado_el IS NULL
            ", $neg_id);

            DB::query("
                UPDATE reg_subcat_pag_web sc
                INNER JOIN reg_cat_pag_web c ON sc.cat_pag_web_id = c.cat_pag_web_id
                SET sc.borrado_el = NOW()
                WHERE c.neg_id = %i AND sc.borrado_el IS NULL
            ", $neg_id);

            DB::query("
                UPDATE reg_cat_pag_web
                SET borrado_el = NOW()
                WHERE neg_id = %i AND borrado_el IS NULL
            ", $neg_id);

            $modulosReiniciados[] = 'Web';
        }

        // -----------------------------------------------------
        // 3. SOFT DELETE SLIDERS
        // -----------------------------------------------------
        if ($doSlid) {
            DB::query("
                UPDATE reg_slider
                SET borrado_el = NOW()
                WHERE neg_id = %i AND borrado_el IS NULL
            ", $neg_id);

            $modulosReiniciados[] = 'Sliders';
        }

        DB::commit();
        Flight::json([
            'status' => 'ok',
            'msg'    => 'Reinicio aplicado correctamente en: ' . implode(', ', $modulosReiniciados)
        ]);
    } catch (Exception $e) {
        DB::rollback();
        Flight::json(['status' => 'error', 'msg' => 'Error al reiniciar: ' . $e->getMessage()], 500);
    }
});

// =========================================================
// CREAR NEGOCIO MANUAL
// =========================================================
Flight::route('POST /neg/crear', function () {
    autentificar_administrador();

    $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;

    $nombre           = trim($data['nombre'] ?? '');
    $puesto           = trim($data['puesto'] ?? '');
    $mercado_id       = intval($data['mercado_id'] ?? 0);
    $celular_informes = trim($data['celular_informes'] ?? '');
    $direccion        = trim($data['direccion'] ?? '');
    $img_logo         = trim($data['img_logo'] ?? '');
    $rubros           = $data['rubros'] ?? [];

    if ($nombre === '' || $puesto === '' || $mercado_id <= 0) {
        Flight::json(['status' => 'error', 'msg' => 'Nombre, puesto y mercado son obligatorios'], 400);
        return;
    }

    DB::startTransaction();
    try {
        do {
            $cod_neg = 'NEG' . strtoupper(substr(md5(uniqid('', true)), 0, 7));
            $existe_cod = DB::queryFirstField("
                SELECT neg_id
                FROM reg_neg
                WHERE cod_neg = %s
                LIMIT 1
            ", $cod_neg);
        } while ($existe_cod);

        DB::insert('reg_neg', [
            'cod_neg'          => $cod_neg,
            'nombre'           => $nombre,
            'puesto'           => $puesto,
            'mercado_id'       => $mercado_id,
            'celular_informes' => $celular_informes,
            'direccion'        => $direccion,
            'img_logo'         => $img_logo,
            'is_activo'        => 1,
            'fecha_creacion'   => date('Y-m-d H:i:s')
        ]);
        $neg_id = DB::insertId();

        if (is_array($rubros)) {
            foreach ($rubros as $r_id) {
                $r_id = intval($r_id);
                if ($r_id > 0) {
                    DB::insert('reg_rubroxneg', [
                        'neg_id'    => $neg_id,
                        'rubro_id'  => $r_id,
                        'is_activo' => 1
                    ]);
                }
            }
        }

        DB::commit();
        Flight::json(['status' => 'ok', 'msg' => 'Negocio creado', 'neg_id' => $neg_id, 'cod_neg' => $cod_neg]);
    } catch (Exception $e) {
        DB::rollback();
        Flight::json(['status' => 'error', 'msg' => 'Error al crear negocio: ' . $e->getMessage()], 500);
    }
});

// =========================================================
// EDITAR NEGOCIO
// =========================================================
Flight::route('POST /neg/editar', function () {
    autentificar_administrador();

    $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;

    $neg_id            = intval($data['neg_id'] ?? 0);
    $cod_neg           = trim($data['cod_neg'] ?? '');
    $nombre            = trim($data['nombre'] ?? '');
    $slug_raw          = trim($data['slug'] ?? '');
    $puesto            = trim($data['puesto'] ?? '');
    $mercado_id        = intval($data['mercado_id'] ?? 0);
    $celular_informes  = trim($data['celular_informes'] ?? '');
    $direccion         = trim($data['direccion'] ?? '');
    $img_logo          = trim($data['img_logo'] ?? '');
    $fecha_fin_premium = trim($data['fecha_fin_premium'] ?? '');
    $rubros            = $data['rubros'] ?? [];

    if ($neg_id <= 0 || $nombre === '') {
        Flight::json(['status' => 'error', 'msg' => 'Datos incompletos para editar'], 400);
        return;
    }

    if ($cod_neg === '' || $cod_neg === '0') {
        Flight::json(['status' => 'error', 'msg' => 'El código de negocio (cod_neg) es obligatorio'], 400);
        return;
    }

    $existeCod = DB::queryFirstField("
        SELECT neg_id
        FROM reg_neg
        WHERE cod_neg = %s AND neg_id != %i
        LIMIT 1
    ", $cod_neg, $neg_id);
    if ($existeCod) {
        Flight::json(['status' => 'error', 'msg' => 'El código de negocio (cod_neg) ya está en uso por otro negocio'], 400);
        return;
    }

    $slug = strtolower($slug_raw);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');

    if ($slug !== '') {
        $existeSlug = DB::queryFirstField("
            SELECT neg_id
            FROM reg_neg
            WHERE slug = %s AND neg_id != %i AND borrado_el IS NULL
            LIMIT 1
        ", $slug, $neg_id);
        if ($existeSlug) {
            Flight::json(['status' => 'error', 'msg' => 'El slug ya está en uso por otro negocio'], 400);
            return;
        }
    }

    $updateData = [
        'cod_neg'          => $cod_neg,
        'nombre'           => $nombre,
        'slug'             => $slug !== '' ? $slug : null,
        'puesto'           => $puesto,
        'mercado_id'       => $mercado_id > 0 ? $mercado_id : null,
        'celular_informes' => $celular_informes,
        'direccion'        => $direccion,
        'img_logo'         => $img_logo
    ];

    if ($fecha_fin_premium !== '') {
        $updateData['fecha_fin_premium'] = $fecha_fin_premium;
    }

    DB::startTransaction();
    try {
        DB::update('reg_neg', $updateData, 'neg_id = %i', $neg_id);

        DB::query("DELETE FROM reg_rubroxneg WHERE neg_id = %i", $neg_id);

        if (is_array($rubros)) {
            foreach ($rubros as $r_id) {
                $r_id = intval($r_id);
                if ($r_id > 0) {
                    DB::insert('reg_rubroxneg', [
                        'neg_id'    => $neg_id,
                        'rubro_id'  => $r_id,
                        'is_activo' => 1
                    ]);
                }
            }
        }

        DB::commit();
        Flight::json(['status' => 'ok', 'msg' => 'Negocio actualizado correctamente']);
    } catch (Exception $e) {
        DB::rollback();
        Flight::json(['status' => 'error', 'msg' => 'Error al actualizar: ' . $e->getMessage()], 500);
    }
});

// =========================================================
// ACTUALIZAR LOGO DE NEGOCIO
// =========================================================
Flight::route('POST /neg/logo/actualizar', function () {
    autentificar_administrador();

    $data     = json_decode(Flight::request()->getBody(), true) ?: $_POST;
    $neg_id   = intval($data['neg_id'] ?? 0);
    $img_logo = trim($data['img_logo'] ?? '');

    if ($neg_id <= 0 || $img_logo === '') {
        Flight::json(['status' => 'error', 'msg' => 'Parámetros inválidos'], 400);
        return;
    }

    DB::update('reg_neg', ['img_logo' => $img_logo], 'neg_id = %i', $neg_id);
    Flight::json(['status' => 'ok', 'msg' => 'Logo actualizado']);
});

// =========================================================
// ELIMINAR NEGOCIO (SOFT DELETE)
// =========================================================
Flight::route('POST /neg/eliminar', function () {
    autentificar_administrador();

    $data   = json_decode(Flight::request()->getBody(), true) ?: $_POST;
    $neg_id = intval($data['neg_id'] ?? 0);

    if ($neg_id <= 0) {
        Flight::json(['status' => 'error', 'msg' => 'neg_id inválido'], 400);
        return;
    }

    DB::startTransaction();
    try {
        DB::update('reg_neg', [
            'borrado_el' => date('Y-m-d H:i:s'),
            'is_activo'  => 0
        ], 'neg_id = %i', $neg_id);

        // Propietarios del negocio (asignaciones no borradas), antes de desactivarlas
        $propietarios = DB::queryFirstColumn("
            SELECT DISTINCT usu_id
            FROM reg_negxusu
            WHERE neg_id = %i AND borrado_el IS NULL
        ", $neg_id);

        DB::update('reg_negxusu', [
            'is_activo' => 0
        ], 'neg_id = %i', $neg_id);

        // Propietarios (tipoxusu_id = 2) pasan a Visitante (tipoxusu_id = 1),
        // salvo que sigan siendo propietarios de otro negocio activo
        $usuarios_actualizados = 0;
        foreach ($propietarios as $usu_id) {
            $usu_id = intval($usu_id);
            if ($usu_id <= 0) {
                continue;
            }

            $otro_negocio = DB::queryFirstField("
                SELECT nx.negxusu_id
                FROM reg_negxusu nx
                INNER JOIN reg_neg n ON n.neg_id = nx.neg_id
                WHERE nx.usu_id = %i
                  AND nx.neg_id != %i
                  AND nx.is_activo = 1
                  AND nx.borrado_el IS NULL
                  AND n.borrado_el IS NULL
                LIMIT 1
            ", $usu_id, $neg_id);

            if (!$otro_negocio) {
                DB::update('reg_usu', [
                    'tipoxusu_id' => 1
                ], 'usu_id = %i AND tipoxusu_id = %i', $usu_id, 2);
                $usuarios_actualizados += DB::affectedRows();
            }
        }

        DB::commit();
        Flight::json([
            'status' => 'ok',
            'msg' => 'Negocio eliminado correctamente',
            'usuarios_actualizados' => $usuarios_actualizados
        ]);
    } catch (Exception $e) {
        DB::rollback();
        Flight::json(['status' => 'error', 'msg' => 'Error al eliminar negocio: ' . $e->getMessage()], 500);
    }
});