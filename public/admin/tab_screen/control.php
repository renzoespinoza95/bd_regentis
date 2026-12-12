<?php

Flight::route('GET /screen/inicio', function () {

    include DEFINITION;

    autentificar_administrador();

    include VARPATH . '/public/admin/tab_screen/inicio.php';

});


/* =========================================
   SCREENS
========================================= */

Flight::route('GET /xoxo/frida/screen/listar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $rows = DB::query("

        SELECT 

            s.screen_id,
            s.nombre,
            s.titulo,
            s.explicacion,
            s.vue_route,
            s.img_url,
            s.tipoxusu_id,

            t.descripcion AS tipoxusu_descripcion,

            (
                SELECT COUNT(*)
                FROM deux_screenxrubro sxr
                WHERE sxr.screen_id = s.screen_id
            ) AS total_rubros

        FROM deux_screen s

        LEFT JOIN reg_tipoxusu t
            ON t.tipoxusu_id = s.tipoxusu_id

        ORDER BY s.screen_id DESC

    ");

    /* =========================================
       RUBROS POR SCREEN
    ========================================= */

    foreach($rows as &$r){

        $r['rubros'] = DB::query("

            SELECT 

                r.rubro_id,
                r.nombre,
                r.icono

            FROM deux_screenxrubro sxr

            INNER JOIN reg_rubro r
                ON r.rubro_id = sxr.rubro_id

            WHERE sxr.screen_id = %i

            ORDER BY r.nombre ASC

        ", $r['screen_id']);

    }

    Flight::json([
        'status'=>'ok',
        'data'=>$rows
    ]);

});



/* =========================================
   EXPORTAR SCREENS (JSON COMPLETO)
========================================= */

Flight::route('GET /xoxo/frida/screen/exportar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $rows = DB::query("

        SELECT 

            screen_id,
            nombre,
            titulo,
            explicacion,
            fecha_creacion,
            vue_route,
            img_url,
            tipoxusu_id,
            is_visible,
            borrado_el

        FROM deux_screen

        ORDER BY screen_id ASC

    ");

    foreach($rows as &$r){

        $r['rubros'] = DB::query("

            SELECT 

                sxr.rubro_id,
                r.nombre,
                r.icono

            FROM deux_screenxrubro sxr

            LEFT JOIN reg_rubro r
                ON r.rubro_id = sxr.rubro_id

            WHERE sxr.screen_id = %i

            ORDER BY sxr.rubro_id ASC

        ", $r['screen_id']);

    }

    Flight::json([
        'status'      => 'ok',
        'tabla'       => 'deux_screen',
        'exportado_el'=> date('Y-m-d H:i:s'),
        'total'       => count($rows),
        'data'        => $rows
    ]);

});



/* =========================================
   IMPORTAR SCREENS (TRUNCATE + INSERT)
========================================= */

Flight::route('POST /xoxo/frida/screen/importar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $payload = Flight::request()->data->getData();

    $items = [];

    if(isset($payload['data']) && is_array($payload['data'])){
        $items = $payload['data'];
    } elseif(is_array($payload)){
        $items = $payload;
    }

    if(empty($items)){
        Flight::json([
            'status' => 'error',
            'msg'    => 'El archivo JSON no contiene registros válidos.'
        ], 400);
        return;
    }

    /* IDs válidos existentes para respetar Foreign Keys */
    $tiposValidos = array_flip(
        DB::queryFirstColumn("SELECT tipoxusu_id FROM reg_tipoxusu") ?: []
    );

    $rubrosValidos = array_flip(
        DB::queryFirstColumn("SELECT rubro_id FROM reg_rubro") ?: []
    );

    try{

        DB::query("SET FOREIGN_KEY_CHECKS = 0");
        DB::query("TRUNCATE TABLE deux_screenxrubro");
        DB::query("TRUNCATE TABLE deux_screen");

        $insertados = 0;

        foreach($items as $item){

            if(!is_array($item)) continue;

            $nombre = trim($item['nombre'] ?? '');
            if($nombre === '') continue;

            $screen_id   = intval($item['screen_id'] ?? 0);
            $tipoxusu_id = intval($item['tipoxusu_id'] ?? 0);

            if($tipoxusu_id > 0 && !isset($tiposValidos[$tipoxusu_id])){
                $tipoxusu_id = 0;
            }

            $rowInsert = [
                'nombre'         => $nombre,
                'titulo'         => trim($item['titulo'] ?? ''),
                'explicacion'    => trim($item['explicacion'] ?? ''),
                'fecha_creacion' => !empty($item['fecha_creacion']) ? $item['fecha_creacion'] : date('Y-m-d H:i:s'),
                'vue_route'      => trim($item['vue_route'] ?? ''),
                'img_url'        => !empty($item['img_url']) ? trim($item['img_url']) : null,
                'tipoxusu_id'    => $tipoxusu_id ?: null,
                'is_visible'     => isset($item['is_visible']) ? intval($item['is_visible']) : 1,
                'borrado_el'     => !empty($item['borrado_el']) ? $item['borrado_el'] : null
            ];

            if($screen_id > 0){
                $rowInsert['screen_id'] = $screen_id;
            }

            DB::insert('deux_screen', $rowInsert);

            $nuevoScreenId = $screen_id > 0 ? $screen_id : DB::insertId();

            $rubros = $item['rubros'] ?? [];
            if(is_array($rubros)){
                foreach($rubros as $rub){
                    $rubro_id = is_array($rub)
                        ? intval($rub['rubro_id'] ?? 0)
                        : intval($rub);

                    if($rubro_id > 0 && isset($rubrosValidos[$rubro_id])){
                        DB::insertIgnore('deux_screenxrubro', [
                            'screen_id' => $nuevoScreenId,
                            'rubro_id'  => $rubro_id
                        ]);
                    }
                }
            }

            $insertados++;
        }

        DB::query("SET FOREIGN_KEY_CHECKS = 1");

        Flight::json([
            'status'     => 'ok',
            'insertados' => $insertados
        ]);

    }catch(Exception $e){

        DB::query("SET FOREIGN_KEY_CHECKS = 1");

        Flight::json([
            'status' => 'error',
            'msg'    => $e->getMessage()
        ], 500);

    }

});



/* =========================================
   CREAR SCREEN
========================================= */

Flight::route('POST /xoxo/frida/screen/crear', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $data = Flight::request()->data->getData();

    $nombre        = trim($data['nombre'] ?? '');

    $titulo        = trim($data['titulo'] ?? '');

    $explicacion   = trim($data['explicacion'] ?? '');

    $vue_route     = trim($data['vue_route'] ?? '');

    $img_url       = trim($data['img_url'] ?? '');

    $rubros        = $data['rubros'] ?? [];

    $tipoxusu_ids  = [];
    if(isset($data['tipoxusu_ids']) && is_array($data['tipoxusu_ids'])){
        foreach($data['tipoxusu_ids'] as $tid){
            $tid = intval($tid);
            if($tid > 0 && !in_array($tid, $tipoxusu_ids)){
                $tipoxusu_ids[] = $tid;
            }
        }
    } elseif(intval($data['tipoxusu_id'] ?? 0) > 0){
        $tipoxusu_ids[] = intval($data['tipoxusu_id']);
    }

    /* =========================================
       VALIDAR
    ========================================= */

    if($nombre==''){

        Flight::json([
            'status'=>'error',
            'msg'=>'nombre requerido'
        ],400);

        return;
    }

    DB::startTransaction();

    try{

        $destinos = !empty($tipoxusu_ids) ? $tipoxusu_ids : [null];
        $primerScreenId = null;

        foreach($destinos as $tid){

            DB::insert('deux_screen',[

                'nombre'        => $nombre,

                'titulo'        => $titulo,

                'explicacion'   => $explicacion,

                'vue_route'     => $vue_route,

                'img_url'       => $img_url ?: null,

                'tipoxusu_id'   => $tid

            ]);

            $screen_id = DB::insertId();
            if($primerScreenId === null){
                $primerScreenId = $screen_id;
            }

            if(is_array($rubros)){

                foreach($rubros as $rubro_id){

                    $rubro_id = intval($rubro_id);

                    if($rubro_id <= 0){
                        continue;
                    }

                    DB::insert('deux_screenxrubro',[

                        'screen_id' => $screen_id,

                        'rubro_id'  => $rubro_id

                    ]);

                }

            }

        }

        DB::commit();

        Flight::json([

            'status'=>'ok',

            'screen_id'=>$primerScreenId

        ]);

    }catch(Exception $e){

        DB::rollback();

        Flight::json([

            'status'=>'error',

            'msg'=>$e->getMessage()

        ],500);

    }

});



/* =========================================
   EDITAR SCREEN (SOPORTA MÚLTIPLES TIPOS USUARIO)
========================================= */

Flight::route('POST /xoxo/frida/screen/editar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $data = Flight::request()->data->getData();

    $screen_id     = intval($data['screen_id'] ?? 0);

    $screen_ids    = [];
    if(isset($data['screen_ids']) && is_array($data['screen_ids'])){
        foreach($data['screen_ids'] as $sid){
            $sid = intval($sid);
            if($sid > 0 && !in_array($sid, $screen_ids)){
                $screen_ids[] = $sid;
            }
        }
    }
    if($screen_id > 0 && !in_array($screen_id, $screen_ids)){
        $screen_ids[] = $screen_id;
    }

    $nombre        = trim($data['nombre'] ?? '');

    $titulo        = trim($data['titulo'] ?? '');

    $explicacion   = trim($data['explicacion'] ?? '');

    $vue_route     = trim($data['vue_route'] ?? '');

    $img_url       = trim($data['img_url'] ?? '');

    $rubros        = $data['rubros'] ?? [];

    $tipoxusu_ids  = [];
    if(isset($data['tipoxusu_ids']) && is_array($data['tipoxusu_ids'])){
        foreach($data['tipoxusu_ids'] as $tid){
            $tid = intval($tid);
            if($tid > 0 && !in_array($tid, $tipoxusu_ids)){
                $tipoxusu_ids[] = $tid;
            }
        }
    } elseif(intval($data['tipoxusu_id'] ?? 0) > 0){
        $tipoxusu_ids[] = intval($data['tipoxusu_id']);
    }

    /* =========================================
       VALIDAR
    ========================================= */

    if(empty($screen_ids)){

        Flight::json([
            'status'=>'error',
            'msg'=>'screen_id inválido'
        ],400);

        return;
    }

    if($nombre==''){

        Flight::json([
            'status'=>'error',
            'msg'=>'nombre requerido'
        ],400);

        return;
    }
    
    DB::startTransaction();

    try{

        $existentes = DB::query(
            "SELECT screen_id, tipoxusu_id FROM deux_screen WHERE screen_id IN %li ORDER BY screen_id ASC",
            $screen_ids
        );

        $porTipo = [];
        $sinTipo = [];

        foreach($existentes as $ex){
            $tidEx = intval($ex['tipoxusu_id'] ?? 0);
            if($tidEx > 0 && !isset($porTipo[$tidEx])){
                $porTipo[$tidEx] = intval($ex['screen_id']);
            } else {
                $sinTipo[] = intval($ex['screen_id']);
            }
        }

        $idsActivos = [];

        if(empty($tipoxusu_ids)){

            $targetId = !empty($existentes) ? intval($existentes[0]['screen_id']) : $screen_ids[0];

            DB::update('deux_screen',[
                'nombre'      => $nombre,
                'titulo'      => $titulo,
                'explicacion' => $explicacion,
                'vue_route'   => $vue_route,
                'img_url'     => $img_url ?: null,
                'tipoxusu_id' => null
            ],"screen_id=%i", $targetId);

            $idsActivos[] = $targetId;

        } else {

            foreach($tipoxusu_ids as $tid){

                if(isset($porTipo[$tid])){
                    $targetId = $porTipo[$tid];
                    unset($porTipo[$tid]);

                    DB::update('deux_screen',[
                        'nombre'      => $nombre,
                        'titulo'      => $titulo,
                        'explicacion' => $explicacion,
                        'vue_route'   => $vue_route,
                        'img_url'     => $img_url ?: null,
                        'tipoxusu_id' => $tid
                    ],"screen_id=%i", $targetId);

                    $idsActivos[] = $targetId;

                } elseif(!empty($sinTipo)){

                    $targetId = array_shift($sinTipo);

                    DB::update('deux_screen',[
                        'nombre'      => $nombre,
                        'titulo'      => $titulo,
                        'explicacion' => $explicacion,
                        'vue_route'   => $vue_route,
                        'img_url'     => $img_url ?: null,
                        'tipoxusu_id' => $tid
                    ],"screen_id=%i", $targetId);

                    $idsActivos[] = $targetId;

                } else {

                    DB::insert('deux_screen',[
                        'nombre'      => $nombre,
                        'titulo'      => $titulo,
                        'explicacion' => $explicacion,
                        'vue_route'   => $vue_route,
                        'img_url'     => $img_url ?: null,
                        'tipoxusu_id' => $tid
                    ]);

                    $idsActivos[] = DB::insertId();
                }

            }

        }

        /* Eliminar variantes sobrantes si se quitaron tipos de usuario */
        foreach($existentes as $ex){
            $sidEx = intval($ex['screen_id']);
            if(!in_array($sidEx, $idsActivos)){
                DB::delete('deux_screenxrubro', "screen_id=%i", $sidEx);
                DB::delete('deux_screen', "screen_id=%i", $sidEx);
            }
        }

        /* Sincronizar rubros en todos los screen_id activos */
        foreach($idsActivos as $sidAct){

            DB::delete('deux_screenxrubro', "screen_id=%i", $sidAct);

            if(is_array($rubros)){

                foreach($rubros as $rubro_id){

                    $rubro_id = intval($rubro_id);

                    if($rubro_id <= 0){
                        continue;
                    }

                    DB::insert('deux_screenxrubro',[
                        'screen_id' => $sidAct,
                        'rubro_id'  => $rubro_id
                    ]);

                }

            }

        }

        DB::commit();

        Flight::json([
            'status'=>'ok'
        ]);

    }catch(Exception $e){

        DB::rollback();

        Flight::json([

            'status'=>'error',

            'msg'=>$e->getMessage()

        ],500);

    }

});



/* =========================================
   ELIMINAR SCREEN (UNO O GRUPO)
========================================= */

Flight::route('POST /xoxo/frida/screen/eliminar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $data = Flight::request()->data->getData();

    $screen_id  = intval($data['screen_id'] ?? 0);
    $screen_ids = [];

    if(isset($data['screen_ids']) && is_array($data['screen_ids'])){
        foreach($data['screen_ids'] as $sid){
            $sid = intval($sid);
            if($sid > 0 && !in_array($sid, $screen_ids)){
                $screen_ids[] = $sid;
            }
        }
    }

    if($screen_id > 0 && !in_array($screen_id, $screen_ids)){
        $screen_ids[] = $screen_id;
    }

    if(empty($screen_ids)){

        Flight::json([
            'status'=>'error',
            'msg'=>'screen_id inválido'
        ],400);

        return;
    }

    DB::startTransaction();

    try{

        DB::delete(
            'deux_screenxrubro',
            "screen_id IN %li",
            $screen_ids
        );

        DB::delete(
            'deux_screen',
            "screen_id IN %li",
            $screen_ids
        );

        DB::commit();

        Flight::json([
            'status'=>'ok'
        ]);

    }catch(Exception $e){

        DB::rollback();

        Flight::json([

            'status'=>'error',

            'msg'=>$e->getMessage()

        ],500);

    }

});



/* =========================================
   TIPOS USUARIO
========================================= */

Flight::route('GET /xoxo/frida/tipoxusu/listar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $rows = DB::query("

        SELECT 

            tipoxusu_id,
            clave_txt,
            descripcion

        FROM reg_tipoxusu

        ORDER BY descripcion ASC

    ");

    Flight::json([
        'status'=>'ok',
        'data'=>$rows
    ]);

});



/* =========================================
   RUBROS
========================================= */

Flight::route('GET /xoxo/frida/rubro/listar', function(){

    include DEFINITION;

    autentificar_administrador();

    DB::query("SET NAMES 'utf8mb4'");

    $rows = DB::query("

        SELECT 

            rubro_id,
            nombre,
            icono,
            is_activo

        FROM reg_rubro

        WHERE is_activo = 1

        ORDER BY nombre ASC

    ");

    Flight::json([
        'status'=>'ok',
        'data'=>$rows
    ]);

});