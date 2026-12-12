<?php
/* ================================================
   CRUD ROLES, PERMISOS Y MENU DE INICIO
================================================ */

/* ================================
   LISTAR ROLES
================================ */
Flight::route('GET /rol/listar', function () {

    $rows = DB::query("
        SELECT *
        FROM reg_rol
        ORDER BY rol_id
    ");

    Flight::json($rows);
});


/* ================================
   GUARDAR ROL
================================ */
Flight::route('POST /rol/guardar', function () {

    $d = Flight::request()->data->getData();

    if (empty($d['rol_id'])) {

        $clave_txt = generar_clave_txt_unica('reg_rol');
        $nombre = !empty($d['nombre'])
            ? trim($d['nombre'])
            : strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', trim($d['descripcion']))) . '_' . strtoupper($clave_txt);

        DB::insert('reg_rol', [
            'clave_txt'   => $clave_txt,
            'nombre'      => substr($nombre, 0, 50),
            'descripcion' => $d['descripcion'],
            'is_activo'   => 1
        ]);

    } else {

        $rol_id    = intval($d['rol_id']);
        $clave_txt = DB::queryFirstField("SELECT clave_txt FROM reg_rol WHERE rol_id = %i", $rol_id);
        $upd       = ['descripcion' => $d['descripcion']];

        if (empty($clave_txt)) {
            $upd['clave_txt'] = generar_clave_txt_unica('reg_rol');
        }

        DB::update('reg_rol', $upd, "rol_id=%i", $rol_id);
    }

    Flight::json(['status'=>'ok']);
});


/* ================================
   ELIMINAR ROL
================================ */
Flight::route('POST /rol/eliminar', function () {

    $id = intval(Flight::request()->data->rol_id);

    DB::delete('reg_rolxmenu',"rol_id=%i",$id);
    DB::delete('reg_rol',"rol_id=%i",$id);

    Flight::json(['status'=>'ok']);
});


/* ================================
   GUARDAR MENUS POR ROL
================================ */
Flight::route('POST /rol/guardar-menus', function(){

  $data = Flight::request()->data->getData();

  $rol = intval($data['rol_id']);
  $menus = $data['menus'] ?? [];

  DB::startTransaction();

  DB::delete('reg_rolxmenu',"rol_id=%i", $rol);

  foreach($menus as $menu_id){

    DB::insert('reg_rolxmenu',[
      'rol_id'=>$rol,
      'menu_id'=>intval($menu_id),
      'is_activo'=>1
    ]);
  }

  DB::commit();

  Flight::json(['status'=>'ok']);
});


/* ================================
   MENUS DE UN ROL
================================ */
Flight::route('GET /rol/menus/@rol:[0-9]+', function($rol){

    try {

        $rows = DB::query("
            SELECT menu_id
            FROM reg_rolxmenu
            WHERE rol_id = %i
            AND is_activo = 1
            ORDER BY menu_id
        ", $rol);

        Flight::json($rows);

    } catch (Throwable $e) {

        Flight::json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }

});


/* ================================
   GUARDAR MENU INICIO POR ROL
================================ */
Flight::route('POST /rol/guardar-menu-inicio', function () {

    $data = Flight::request()->data->getData();

    $rol_id      = intval($data['rol_id']);
    $submenu_id  = intval($data['submenu_id']);

    DB::update('reg_rol', [
        'submenu_inicio' => $submenu_id
    ], "rol_id=%i", $rol_id);

    Flight::json(['status'=>'ok']);
});