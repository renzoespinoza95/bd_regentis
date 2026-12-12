<?php
/* ================================================
   HELPERS CLAVE_TXT, VISTA PRINCIPAL Y CRUD MENUS
================================================ */

function generar_clave_txt_unica($tabla)
{
    $tablasPermitidas = ['reg_menu', 'reg_submenu', 'reg_rol'];
    if (!in_array($tabla, $tablasPermitidas, true)) {
        throw new InvalidArgumentException('Tabla no permitida para clave_txt');
    }

    $chars  = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $maxIdx = strlen($chars) - 1;

    do {
        $clave = '';
        for ($i = 0; $i < 6; $i++) {
            $clave .= $chars[random_int(0, $maxIdx)];
        }
        $existe = DB::queryFirstField(
            "SELECT COUNT(*) FROM `{$tabla}` WHERE BINARY `clave_txt` = %s",
            $clave
        );
    } while (intval($existe) > 0);

    return $clave;
}

function resolver_clave_txt_import($claveRaw, $tabla, $pkCol = '', $ignorarId = 0)
{
    $clave = trim((string)$claveRaw);

    if (preg_match('/^[0-9A-Za-z]{6}$/', $clave)) {
        if ($ignorarId > 0 && $pkCol !== '') {
            $ocupado = DB::queryFirstField(
                "SELECT COUNT(*) FROM `{$tabla}` WHERE BINARY `clave_txt` = %s AND `{$pkCol}` != %i",
                $clave,
                $ignorarId
            );
        } else {
            $ocupado = DB::queryFirstField(
                "SELECT COUNT(*) FROM `{$tabla}` WHERE BINARY `clave_txt` = %s",
                $clave
            );
        }

        if (intval($ocupado) === 0) {
            return $clave;
        }
    }

    return generar_clave_txt_unica($tabla);
}


/* ================================
   VISTA PRINCIPAL MENU
================================ */
Flight::route('GET /menu', function () {

    include DEFINITION;
    autentificar_administrador();

    include VARPATH . '/public/admin/tab_menu/inicio.php';
});


/* ================================
   LISTAR MENUS
================================ */
Flight::route('GET /menu/listar', function () {

    $rows = DB::query("
        SELECT 
            m.menu_id,
            m.clave_txt,
            m.titulo,
            m.orden,
            (
                SELECT GROUP_CONCAT(r.descripcion ORDER BY r.rol_id ASC SEPARATOR ', ')
                FROM reg_rolxmenu rm
                INNER JOIN reg_rol r
                    ON r.rol_id = rm.rol_id
                WHERE rm.menu_id = m.menu_id
                AND rm.is_activo = 1
            ) AS roles,
            (
                SELECT GROUP_CONCAT(rm.rol_id ORDER BY rm.rol_id ASC SEPARATOR ',')
                FROM reg_rolxmenu rm
                WHERE rm.menu_id = m.menu_id
                AND rm.is_activo = 1
            ) AS roles_ids,
            (
                SELECT COUNT(*) 
                FROM reg_submenu s 
                WHERE s.menu_id = m.menu_id
            ) AS total_submenus
        FROM reg_menu m
        ORDER BY m.orden ASC
    ");

    Flight::json($rows);
});


/* ================================
   CAMBIAR ORDEN MENU
================================ */
Flight::route('POST /menu/cambiar-orden', function () {

    $id    = intval(Flight::request()->data->menu_id);
    $delta = intval(Flight::request()->data->delta);

    DB::query("
        UPDATE reg_menu 
        SET orden = orden + %i 
        WHERE menu_id = %i
    ", $delta, $id);

    Flight::json(['status'=>'ok']);
});


/* ================================
   GUARDAR MENU
================================ */
Flight::route('POST /menu/guardar', function () {

    $d = Flight::request()->data->getData();
    if (empty($d)) {
        $d = json_decode(Flight::request()->getBody(), true) ?: [];
    }

    DB::startTransaction();

    try {

        if (empty($d['menu_id'])) {

            $orden = !empty($d['orden'])
                ? intval($d['orden'])
                : (int)DB::queryFirstField("SELECT COALESCE(MAX(orden), 0) + 1 FROM reg_menu");

            $clave_txt = generar_clave_txt_unica('reg_menu');

            DB::insert('reg_menu', [
                'clave_txt' => $clave_txt,
                'titulo'    => $d['titulo'],
                'orden'     => $orden
            ]);

            $menu_id = intval(DB::insertId());

        } else {

            $menu_id = intval($d['menu_id']);

            $clave_txt = DB::queryFirstField("SELECT clave_txt FROM reg_menu WHERE menu_id = %i", $menu_id);
            $upd = ['titulo' => $d['titulo']];

            if (empty($clave_txt)) {
                $clave_txt = generar_clave_txt_unica('reg_menu');
                $upd['clave_txt'] = $clave_txt;
            }

            DB::update('reg_menu', $upd, "menu_id=%i", $menu_id);
        }

        if (isset($d['roles_ids']) && is_array($d['roles_ids'])) {
            DB::delete('reg_rolxmenu', "menu_id=%i", $menu_id);

            $roles_unicos = array_unique(array_map('intval', $d['roles_ids']));
            foreach ($roles_unicos as $rol_id) {
                if ($rol_id > 0) {
                    DB::insert('reg_rolxmenu', [
                        'rol_id'    => $rol_id,
                        'menu_id'   => $menu_id,
                        'is_activo' => 1
                    ]);
                }
            }
        }

        DB::commit();

        Flight::json([
            'status'    => 'ok',
            'menu_id'   => $menu_id,
            'clave_txt' => $clave_txt
        ]);

    } catch (Throwable $e) {

        DB::rollback();

        Flight::json([
            'status'=>'error',
            'msg'=>$e->getMessage()
        ], 500);
    }
});


/* ================================
   ACTUALIZAR ORDEN MENUS
================================ */
Flight::route('POST /menu/actualizar-orden', function () {

    $data = Flight::request()->data->getData();

    if (empty($data['orden']) || !is_array($data['orden'])) {
        Flight::json(['status'=>'error','msg'=>'Orden inválido'], 400);
        return;
    }

    DB::startTransaction();

    try {

        foreach ($data['orden'] as $row) {

            DB::update(
                'reg_menu',
                ['orden' => intval($row['orden'])],
                "menu_id=%i",
                intval($row['menu_id'])
            );
        }

        DB::commit();

        Flight::json(['status'=>'ok']);

    } catch (Exception $e) {

        DB::rollback();

        Flight::json([
            'status'=>'error',
            'msg'=>$e->getMessage()
        ], 500);
    }
});


/* ================================
   ELIMINAR MENU
================================ */
Flight::route('POST /menu/eliminar', function () {

    $id = intval(Flight::request()->data->menu_id);

    DB::delete('reg_rolxmenu', "menu_id=%i", $id);
    DB::delete('reg_submenu', "menu_id=%i", $id);
    DB::delete('reg_menu', "menu_id=%i", $id);

    Flight::json(['status'=>'ok']);
});