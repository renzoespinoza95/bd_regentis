<?php
/* ================================================
   CRUD SUBMENUS Y API / FUNCION MENUS POR ROL
================================================ */

/* ================================
   LISTAR SUBMENUS
================================ */
Flight::route('GET /submenu/listar/@menu_id', function ($menu_id) {

    $rows = DB::query("
        SELECT * 
        FROM reg_submenu 
        WHERE menu_id=%i 
        ORDER BY orden
    ", $menu_id);

    Flight::json($rows);
});


/* ================================
   ACTUALIZAR ORDEN SUBMENUS
================================ */
Flight::route('POST /submenu/actualizar-orden', function () {

    $data = Flight::request()->data->getData();

    if (empty($data['orden']) || !is_array($data['orden'])) {
        Flight::json(['status'=>'error','msg'=>'Orden inválido'], 400);
        return;
    }

    DB::startTransaction();

    try {

        foreach ($data['orden'] as $row) {

            DB::update(
                'reg_submenu',
                ['orden' => intval($row['orden'])],
                "submenu_id=%i",
                intval($row['submenu_id'])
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
   GUARDAR SUBMENU
================================ */
Flight::route('POST /submenu/guardar', function () {

    $data = Flight::request()->data->getData();

    if (empty($data['menu_id']) || empty($data['titulo'])) {
        Flight::json(['status'=>'error','msg'=>'Datos incompletos'], 400);
        return;
    }

    if (!empty($data['submenu_id'])) {

        $submenu_id = intval($data['submenu_id']);
        $clave_txt  = DB::queryFirstField("SELECT clave_txt FROM reg_submenu WHERE submenu_id = %i", $submenu_id);

        $upd = [
            'titulo' => $data['titulo'],
            'url'    => $data['url'],
            'orden'  => intval($data['orden']),
            'target' => $data['target']
        ];

        if (empty($clave_txt)) {
            $upd['clave_txt'] = generar_clave_txt_unica('reg_submenu');
        }

        DB::update('reg_submenu', $upd, "submenu_id=%i", $submenu_id);

    } else {

        DB::insert('reg_submenu', [
            'clave_txt' => generar_clave_txt_unica('reg_submenu'),
            'menu_id'   => intval($data['menu_id']),
            'titulo'    => $data['titulo'],
            'url'       => $data['url'],
            'orden'     => intval($data['orden']),
            'target'    => $data['target']
        ]);
    }

    Flight::json(['status'=>'ok']);
});


/* ================================
   ELIMINAR SUBMENU
================================ */
Flight::route('POST /submenu/eliminar', function () {

    $data = Flight::request()->data->getData();

    DB::delete(
        'reg_submenu',
        "submenu_id=%i",
        intval($data['submenu_id'])
    );

    Flight::json(['status'=>'ok']);
});


/* ================================
   API MENUS POR ROL
================================ */
Flight::group('/api', function() {

  Flight::route('GET /menus/por-rol/@rol:[0-9]+', function($rol) {

    try {

      $rows = DB::query(
        "SELECT
           m.menu_id,
           m.titulo   AS menu_titulo,
           m.orden    AS menu_orden,
           s.submenu_id,
           s.titulo   AS submenu_titulo,
           s.url,
           s.target,
           s.orden    AS submenu_orden
         FROM reg_rolxmenu rm
         INNER JOIN reg_menu m ON m.menu_id = rm.menu_id
         LEFT JOIN reg_submenu s ON s.menu_id = m.menu_id
         WHERE rm.rol_id = %i
           AND rm.is_activo = 1
         ORDER BY m.orden, s.orden, s.submenu_id",
         $rol
      );

      $byMenu = [];

      foreach ($rows as $r) {

        $mid = (int)$r['menu_id'];

        if (!isset($byMenu[$mid])) {
          $byMenu[$mid] = [
            'menu_id' => $mid,
            'titulo'  => $r['menu_titulo'],
            'orden'   => (int)$r['menu_orden'],
            'lista_submenu' => []
          ];
        }

        if (!empty($r['submenu_id'])) {
          $byMenu[$mid]['lista_submenu'][] = [
            'submenu_id' => (int)$r['submenu_id'],
            'titulo'     => $r['submenu_titulo'],
            'url'        => $r['url'],
            'target'     => $r['target'],
            'orden'      => (int)$r['submenu_orden']
          ];
        }
      }

      Flight::json([
        'ok' => true,
        'menus' => array_values($byMenu)
      ]);

    } catch (Throwable $e) {

      Flight::json([
        'ok' => false,
        'error' => $e->getMessage()
      ], 500);
    }
  });

});


/* ================================
   FUNCION MENUS POR ROL
================================ */
function lista_menu_con_submenus_por_rol_id($rol_id)
{
    $res = DB::query("
        SELECT 
            m.menu_id,
            m.titulo,
            m.orden,
            s.submenu_id,
            s.titulo AS submenu_titulo,
            s.url,
            s.orden AS submenu_orden,
            s.target
        FROM reg_rolxmenu rm
        INNER JOIN reg_menu m
            ON m.menu_id = rm.menu_id
        LEFT JOIN reg_submenu s
            ON m.menu_id = s.menu_id
        WHERE rm.rol_id = %i
        AND rm.is_activo = 1
        ORDER BY m.orden, s.orden
    ", $rol_id);

    $menus = [];

    foreach ($res as $row) {

        $menu_id = $row['menu_id'];

        if (!isset($menus[$menu_id])) {
            $menus[$menu_id] = [
                'menu_id' => $row['menu_id'],
                'titulo' => $row['titulo'],
                'orden' => $row['orden'],
                'lista_submenu' => []
            ];
        }

        if (!empty($row['submenu_id'])) {
            $menus[$menu_id]['lista_submenu'][] = [
                'submenu_id' => $row['submenu_id'],
                'titulo' => $row['submenu_titulo'],
                'url' => $row['url'],
                'orden' => $row['submenu_orden'],
                'target' => $row['target']
            ];
        }
    }

    return array_values($menus);
}