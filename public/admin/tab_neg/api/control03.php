<?php
Flight::route('GET /negxusu/obtener', function() {
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $neg_id = isset(Flight::request()->query['neg_id']) ? intval(Flight::request()->query['neg_id']) : 0;
        if ($neg_id <= 0) { Flight::json(['status'=>'error','msg'=>'neg_id inválido'],400); return; }

        $row = DB::queryFirstRow("
            SELECT nx.negxusu_id, nx.neg_id, nx.usu_id, u.dni, u.nombres_apellidos, u.is_activo
            FROM reg_negxusu nx
            INNER JOIN reg_usu u ON u.usu_id = nx.usu_id
            WHERE nx.neg_id = %i AND nx.is_activo = 1
            ORDER BY nx.negxusu_id DESC
            LIMIT 1
        ",$neg_id);
        Flight::json(['status'=>'ok','data'=>$row ? $row : null]);
    } catch (Exception $e) {
        Flight::json(['status'=>'error','msg'=>$e->getMessage()],500);
    }
});

Flight::route('POST /negxusu/eliminar', function() {
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = Flight::request()->data->getData();
        $negxusu_id = intval($data['negxusu_id'] ?? 0);
        if ($negxusu_id <= 0) { Flight::json(['status'=>'error','msg'=>'negxusu_id inválido'],400); return; }

        DB::delete('reg_negxusu',"negxusu_id=%i",$negxusu_id);
        Flight::json(['status'=>'ok']);
    } catch (Exception $e) {
        Flight::json(['status'=>'error','msg'=>$e->getMessage()],500);
    }
});

Flight::route('POST /usu/buscar-dni', function() {
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = Flight::request()->data->getData();
        $dni = trim($data['dni'] ?? '');
        $neg_id = intval($data['neg_id'] ?? 0);

        if ($dni === '') { Flight::json(['status'=>'error','msg'=>'DNI requerido'],400); return; }
        if ($neg_id <= 0) { Flight::json(['status'=>'error','msg'=>'neg_id inválido'],400); return; }

        $asig = DB::queryFirstRow("
            SELECT nx.negxusu_id, nx.neg_id, nx.usu_id, u.dni, u.nombres_apellidos, u.is_activo
            FROM reg_negxusu nx
            INNER JOIN reg_usu u ON u.usu_id = nx.usu_id
            WHERE nx.neg_id = %i AND nx.is_activo = 1
            ORDER BY nx.negxusu_id DESC
            LIMIT 1
        ",$neg_id);

        if ($asig) { Flight::json(['status'=>'ok','data'=>$asig]); return; }

        $u = DB::queryFirstRow("
            SELECT usu_id, dni, nombres_apellidos, is_activo
            FROM reg_usu
            WHERE dni = %s
            LIMIT 1
        ",$dni);

        if (!$u) { Flight::json(['status'=>'ok','data'=>null]); return; }
        $u['negxusu_id'] = 0;
        Flight::json(['status'=>'ok','data'=>$u]);
    } catch (Exception $e) {
        Flight::json(['status'=>'error','msg'=>$e->getMessage()],500);
    }
});

Flight::route('POST /negxusu/asignar', function() {
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = Flight::request()->data->getData();
        $neg_id = intval($data['neg_id'] ?? 0);
        $usu_id = intval($data['usu_id'] ?? 0);

        if($neg_id <= 0){ Flight::json(['status' => 'error', 'msg' => 'neg_id inválido']); return; }
        if($usu_id <= 0){ Flight::json(['status' => 'error', 'msg' => 'usu_id inválido']); return; }

        $negocio = DB::queryFirstRow("SELECT * FROM reg_neg WHERE neg_id = %i AND borrado_el IS NULL LIMIT 1", $neg_id);
        if(!$negocio){ Flight::json(['status' => 'error', 'msg' => 'Negocio no existe']); return; }

        $usuario = DB::queryFirstRow("SELECT * FROM reg_usu WHERE usu_id = %i AND borrado_el IS NULL LIMIT 1", $usu_id);
        if(!$usuario){ Flight::json(['status' => 'error', 'msg' => 'Usuario no existe']); return; }

        $relacion = DB::queryFirstRow("SELECT negxusu_id FROM reg_negxusu WHERE neg_id = %i AND usu_id = %i AND borrado_el IS NULL LIMIT 1", $neg_id, $usu_id);
        if($relacion){ Flight::json(['status' => 'error', 'msg' => 'El usuario ya está asociado a este negocio']); return; }

        DB::startTransaction();
        try {
            DB::insert('reg_negxusu', [
                'neg_id' => $neg_id,
                'usu_id' => $usu_id,
                'is_activo' => 1,
                'fecha_creacion' => date('Y-m-d H:i:s')
            ]);
            $negxusu_id = DB::insertId();

            DB::update('reg_usu', ['tipoxusu_id' => 2], 'usu_id = %i', $usu_id);            
            DB::commit();
        } catch(Exception $e){
            DB::rollback();
            throw $e;
        }
        Flight::json([
            'status' => 'ok',
            'negxusu_id' => $negxusu_id,
            'neg_id' => $neg_id,
            'usu_id' => $usu_id
        ]);
    } catch(Exception $e){
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()]);
    }
});

Flight::route('GET /rubro/listar', function(){
    DB::query("SET NAMES 'utf8mb4'");
    $rows = DB::query("
        SELECT rubro_id, nombre, icono, is_activo
        FROM reg_rubro
        WHERE is_activo = 1
        ORDER BY nombre ASC
    ");
    Flight::json(['status'=>'ok', 'data'=>$rows]);
});


Flight::route('POST /SubhVF/negocioAutomatico', function(){
    include DEFINITION;
    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(Flight::request()->getBody(), true) ?: [];

    $usu_id = intval($administrador_actual['usu_id'] ?? 0);
    $nombre_negocio = trim($d['nombre_negocio'] ?? '');
    $slug = trim($d['slug'] ?? '');
    $mercado_id = 3;
    $celular_yape = trim($d['celular_yape'] ?? '');

    if($usu_id <= 0){
        Flight::json([
            'status' => 'error',
            'msg' => 'No se pudo identificar el usuario autenticado (usu_id inválido)'
        ], 400);
        return;
    }

    if(!$nombre_negocio){
        Flight::json([
            'status' => 'error',
            'msg' => 'nombre_negocio requerido'
        ], 400);
        return;
    }

    if($mercado_id <= 0){
        Flight::json([
            'status' => 'error',
            'msg' => 'mercado_id requerido'
        ], 400);
        return;
    }

    $existe_neg_usuario = DB::queryFirstField("
        SELECT nx.negxusu_id 
        FROM reg_negxusu nx 
        INNER JOIN reg_neg n ON n.neg_id = nx.neg_id 
        WHERE nx.usu_id = %i AND nx.is_activo = 1 AND nx.borrado_el IS NULL AND (n.borrado_el IS NULL)
        LIMIT 1
    ", $usu_id);

    if($existe_neg_usuario){
        Flight::json([
            'status' => 'error',
            'msg' => 'Esta cuenta ya administra un negocio'
        ], 400);
        return;
    }

    DB::startTransaction();

    try {
        $now = date('Y-m-d H:i:s');
        $fecha_fin_premium = date('Y-m-d', strtotime('+1 year'));

        $usuario = DB::queryFirstRow("
            SELECT usu_id
            FROM reg_usu
            WHERE usu_id = %i
            LIMIT 1
        ", $usu_id);

        if(!$usuario){
            throw new Exception('Usuario no encontrado');
        }

        $rubro = [
            'rubro_id' => 1
        ];

        do {
            $cod_neg = 'NEG' . strtoupper(substr(md5(uniqid()), 0, 7));
            $existe_cod = DB::queryFirstField("
                SELECT neg_id
                FROM reg_neg
                WHERE cod_neg=%s
                LIMIT 1
            ", $cod_neg);
        } while($existe_cod);

        DB::insert('reg_neg', [
            'cod_neg' => $cod_neg,
            'nombre' => $nombre_negocio,
            'descripcion' => ucfirst(Lorem::ipsum(rand(8, 12))),
            'mercado_id' => $mercado_id,
            'puesto' => 'P-' . rand(1, 999),
            'ciudad' => 'Lima',
            'provincia' => 'Lima',
            'slug' => $slug,
            'departamento' => 'Lima',
            'direccion' => 'Mercado Regentis',
            'celular_informes' => $celular_yape,
            'img_logo' => 'https://barsi-img.b-cdn.net/recursos/logo-regentis.png',
            'lista_yape' => json_encode([$celular_yape], JSON_UNESCAPED_UNICODE),
            'is_activo' => 1,
            'is_validado' => 1,
            'fecha_fin_premium' => $fecha_fin_premium,
            'fecha_creacion' => $now
        ]);

        $neg_id = DB::insertId();

        DB::insert('pos_cliente', [
            'nombres_apellidos' => 'PUBLICO GENERAL',
            'dni' => '0001',
            'is_activo' => 1,
            'neg_id' => $neg_id
        ]);

        DB::insert('reg_rubroxneg', [
            'neg_id' => $neg_id,
            'rubro_id' => $rubro['rubro_id'],
            'is_activo' => 1
        ]);

        DB::insert('reg_negxusu', [
            'usu_id' => $usu_id,
            'neg_id' => $neg_id,
            'is_activo' => 1,
            'fecha_creacion' => $now
        ]);

        $tipoxusu_id = DB::queryFirstField("
            SELECT tipoxusu_id
            FROM reg_tipoxusu
            WHERE LOWER(clave_txt) LIKE '%propietario%'
            LIMIT 1
        ");

        if(!$tipoxusu_id){
            $tipoxusu_id = 2;
        }

        DB::update('reg_usu', [
            'tipoxusu_id' => $tipoxusu_id
        ], "usu_id=%i", $usu_id);

        DB::commit();

        Flight::json([
            'status' => 'ok',
            'msg' => 'Tienda creada correctamente',
            'neg_id' => $neg_id
        ]);

    } catch(Throwable $e){
        DB::rollback();

        Flight::json([
            'status' => 'error',
            'msg' => $e->getMessage(),
            'line' => $e->getLine(),
            'file' => $e->getFile()
        ], 500);
    }
});

// ================================================================
// GESTIÓN DE MESAS POR NEGOCIO (resto_mesa)
// ================================================================
function get_resto_mesa_schema_info() {
    $colsRaw = DB::query("SHOW COLUMNS FROM resto_mesa");
    $cols = [];
    $estados = ['LIBRE', 'OCUPADA', 'RESERVADA', 'MANTENIMIENTO'];
    $defaultEstado = 'LIBRE';

    foreach ($colsRaw as $c) {
        $field = $c['Field'];
        $cols[$field] = $c;
        if ($field === 'estado') {
            $type = $c['Type'] ?? '';
            if (preg_match("/^enum\((.*)\)$/i", $type, $m)) {
                preg_match_all("/'([^']*)'/", $m[1], $vals);
                if (!empty($vals[1])) {
                    $estados = $vals[1];
                    $defaultEstado = !empty($c['Default']) ? $c['Default'] : $estados[0];
                }
            } elseif (!empty($c['Default'])) {
                $defaultEstado = $c['Default'];
                if (!in_array($defaultEstado, $estados, true)) {
                    array_unshift($estados, $defaultEstado);
                }
            }
        }
    }

    return [
        'cols' => $cols,
        'estados' => $estados,
        'default_estado' => $defaultEstado,
        'has_cols' => [
            'numero' => isset($cols['numero']),
            'nombre' => isset($cols['nombre']),
            'capacidad' => isset($cols['capacidad']),
            'estado' => isset($cols['estado']),
            'is_activo' => isset($cols['is_activo']),
            'ubicacion' => isset($cols['ubicacion']),
            'descripcion' => isset($cols['descripcion']),
            'fecha_creacion' => isset($cols['fecha_creacion'])
        ]
    ];
}

Flight::route('POST /QQvN/mesas/listar', function() {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id = intval($data['neg_id'] ?? 0);

        if ($neg_id <= 0) {
            Flight::json(['status' => 'error', 'msg' => 'neg_id inválido'], 400);
            return;
        }

        $schema = get_resto_mesa_schema_info();
        $cols = $schema['cols'];
        $whereSoft = isset($cols['borrado_el']) ? " AND borrado_el IS NULL" : "";
        $orderBy = isset($cols['numero']) ? "numero ASC, mesa_id ASC" : "mesa_id ASC";

        $rows = DB::query("
            SELECT *
            FROM resto_mesa
            WHERE neg_id = %i {$whereSoft}
            ORDER BY {$orderBy}
        ", $neg_id);

        Flight::json([
            'status' => 'ok',
            'rows' => $rows,
            'estados' => $schema['estados'],
            'has_cols' => $schema['has_cols']
        ]);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});

Flight::route('POST /QQvN/mesas/crear_cantidad', function() {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id = intval($data['neg_id'] ?? 0);
        $cantidad = intval($data['cantidad'] ?? 0);
        $prefijo = trim($data['prefijo'] ?? 'Mesa');
        $capacidad = intval($data['capacidad'] ?? 4);

        if ($neg_id <= 0) {
            Flight::json(['status' => 'error', 'msg' => 'neg_id inválido'], 400);
            return;
        }
        if ($cantidad <= 0 || $cantidad > 100) {
            Flight::json(['status' => 'error', 'msg' => 'Cantidad inválida (1 a 100)'], 400);
            return;
        }
        if ($prefijo === '') {
            $prefijo = 'Mesa';
        }
        if ($capacidad <= 0) {
            $capacidad = 4;
        }

        $schema = get_resto_mesa_schema_info();
        $cols = $schema['cols'];
        $whereSoft = isset($cols['borrado_el']) ? " AND borrado_el IS NULL" : "";

        if (isset($cols['numero'])) {
            $baseNum = intval(DB::queryFirstField("
                SELECT COALESCE(MAX(numero), 0)
                FROM resto_mesa
                WHERE neg_id = %i {$whereSoft}
            ", $neg_id));
        } else {
            $baseNum = intval(DB::queryFirstField("
                SELECT COUNT(*)
                FROM resto_mesa
                WHERE neg_id = %i {$whereSoft}
            ", $neg_id));
        }

        DB::startTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            for ($i = 1; $i <= $cantidad; $i++) {
                $numActual = $baseNum + $i;
                $insertData = [
                    'neg_id' => $neg_id
                ];

                if (isset($cols['numero'])) {
                    $insertData['numero'] = $numActual;
                }
                if (isset($cols['nombre'])) {
                    $insertData['nombre'] = $prefijo . ' ' . $numActual;
                }
                if (isset($cols['capacidad'])) {
                    $insertData['capacidad'] = $capacidad;
                }
                if (isset($cols['estado'])) {
                    $insertData['estado'] = $schema['default_estado'];
                }
                if (isset($cols['is_activo'])) {
                    $insertData['is_activo'] = 1;
                }
                if (isset($cols['fecha_creacion'])) {
                    $insertData['fecha_creacion'] = $now;
                }

                DB::insert('resto_mesa', $insertData);
            }
            DB::commit();
        } catch (Throwable $ex) {
            DB::rollback();
            throw $ex;
        }

        Flight::json([
            'status' => 'ok',
            'msg' => $cantidad . ' mesa(s) creada(s) correctamente'
        ]);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});

Flight::route('POST /QQvN/mesas/editar', function() {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id = intval($data['neg_id'] ?? 0);
        $mesa_id = intval($data['mesa_id'] ?? 0);

        if ($neg_id <= 0 || $mesa_id <= 0) {
            Flight::json(['status' => 'error', 'msg' => 'Parámetros inválidos'], 400);
            return;
        }

        $schema = get_resto_mesa_schema_info();
        $cols = $schema['cols'];
        $updateData = [];

        if (isset($cols['numero']) && isset($data['numero'])) {
            $updateData['numero'] = intval($data['numero']);
        }
        if (isset($cols['nombre']) && isset($data['nombre'])) {
            $nombre = trim($data['nombre']);
            if ($nombre === '') {
                Flight::json(['status' => 'error', 'msg' => 'El nombre de la mesa es obligatorio'], 400);
                return;
            }
            $updateData['nombre'] = $nombre;
        }
        if (isset($cols['capacidad']) && isset($data['capacidad'])) {
            $updateData['capacidad'] = max(1, intval($data['capacidad']));
        }
        if (isset($cols['estado']) && isset($data['estado'])) {
            $updateData['estado'] = trim($data['estado']);
        }
        if (isset($cols['ubicacion']) && isset($data['ubicacion'])) {
            $updateData['ubicacion'] = trim($data['ubicacion']);
        }
        if (isset($cols['descripcion']) && isset($data['descripcion'])) {
            $updateData['descripcion'] = trim($data['descripcion']);
        }
        if (isset($cols['is_activo']) && isset($data['is_activo'])) {
            $updateData['is_activo'] = intval($data['is_activo']) ? 1 : 0;
        }

        if (!empty($updateData)) {
            DB::update('resto_mesa', $updateData, 'mesa_id = %i AND neg_id = %i', $mesa_id, $neg_id);
        }

        Flight::json(['status' => 'ok', 'msg' => 'Mesa actualizada']);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});

Flight::route('POST /QQvN/mesas/estado', function() {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id = intval($data['neg_id'] ?? 0);
        $mesa_id = intval($data['mesa_id'] ?? 0);
        $estado = trim($data['estado'] ?? '');

        if ($neg_id <= 0 || $mesa_id <= 0 || $estado === '') {
            Flight::json(['status' => 'error', 'msg' => 'Parámetros inválidos'], 400);
            return;
        }

        DB::update('resto_mesa', ['estado' => $estado], 'mesa_id = %i AND neg_id = %i', $mesa_id, $neg_id);
        Flight::json(['status' => 'ok']);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});

Flight::route('POST /QQvN/mesas/activo', function() {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id = intval($data['neg_id'] ?? 0);
        $mesa_id = intval($data['mesa_id'] ?? 0);
        $is_activo = intval($data['is_activo'] ?? -1);

        if ($neg_id <= 0 || $mesa_id <= 0 || ($is_activo !== 0 && $is_activo !== 1)) {
            Flight::json(['status' => 'error', 'msg' => 'Parámetros inválidos'], 400);
            return;
        }

        DB::update('resto_mesa', ['is_activo' => $is_activo], 'mesa_id = %i AND neg_id = %i', $mesa_id, $neg_id);
        Flight::json(['status' => 'ok']);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});

Flight::route('POST /QQvN/mesas/eliminar', function() {
    autentificar_administrador();
    try {
        DB::query("SET NAMES 'utf8mb4'");
        $data = json_decode(Flight::request()->getBody(), true) ?: $_POST;
        $neg_id = intval($data['neg_id'] ?? 0);
        $mesa_id = intval($data['mesa_id'] ?? 0);

        if ($neg_id <= 0 || $mesa_id <= 0) {
            Flight::json(['status' => 'error', 'msg' => 'Parámetros inválidos'], 400);
            return;
        }

        $schema = get_resto_mesa_schema_info();
        $cols = $schema['cols'];

        if (isset($cols['borrado_el'])) {
            $upd = ['borrado_el' => date('Y-m-d H:i:s')];
            if (isset($cols['is_activo'])) {
                $upd['is_activo'] = 0;
            }
            DB::update('resto_mesa', $upd, 'mesa_id = %i AND neg_id = %i', $mesa_id, $neg_id);
        } else {
            DB::delete('resto_mesa', 'mesa_id = %i AND neg_id = %i', $mesa_id, $neg_id);
        }

        Flight::json(['status' => 'ok', 'msg' => 'Mesa eliminada']);
    } catch (Throwable $e) {
        Flight::json(['status' => 'error', 'msg' => $e->getMessage()], 500);
    }
});