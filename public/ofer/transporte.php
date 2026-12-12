<?php
/* ==========================================================
   TRANSPORTE INTERPROVINCIAL
   Tablas: srv_lugar, srv_vehiculo, srv_ruta, srv_programacion (VIAJE),
           srv_programacion_zona, srv_programacion_asiento, srv_ticket,
           srv_tracking, pos_product_order (+detail), pos_pago
   Serial de venta de pasajes: 'TK-...'
========================================================== */

function trans_fail($msg, $code = 400, $rollback = false){

    if($rollback){
        DB::rollback();
    }

    Flight::json([
        'status' => 'error',
        'msg'    => $msg
    ], $code);

}

function trans_body(){

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    return $d;

}

/* ======================================
   SELECT BASE DE VIAJES
====================================== */
function trans_viaje_sql(){

    return "

        SELECT

            p.programacion_id,
            p.codigo,
            p.nombre,
            p.estado,
            p.fecha_inicio,
            p.fecha_fin,
            p.aforo_total,
            p.ruta_id,
            p.vehiculo_id,
            p.lugar_id,
            p.lugar_destino_id,

            COALESCE(NULLIF(lo.ciudad,''), lo.nombre) AS origen,
            COALESCE(NULLIF(ld.ciudad,''), ld.nombre) AS destino,

            v.placa,
            v.marca,

            (
                SELECT COUNT(*)
                FROM srv_ticket t
                WHERE t.programacion_id = p.programacion_id
                AND t.estado IN ('RESERVADO','PAGADO','USADO')
                AND t.borrado_el IS NULL
            ) AS vendidos,

            (
                SELECT COUNT(*)
                FROM srv_ticket t
                WHERE t.programacion_id = p.programacion_id
                AND t.estado = 'USADO'
                AND t.borrado_el IS NULL
            ) AS abordados,

            (
                SELECT IFNULL(SUM(t.precio), 0)
                FROM srv_ticket t
                WHERE t.programacion_id = p.programacion_id
                AND t.estado IN ('PAGADO','USADO')
                AND t.borrado_el IS NULL
            ) AS recaudo,

            (
                SELECT MIN(z.precio)
                FROM srv_programacion_zona z
                WHERE z.programacion_id = p.programacion_id
                AND z.borrado_el IS NULL
            ) AS precio_desde

        FROM srv_programacion p

        LEFT JOIN srv_lugar lo
            ON lo.lugar_id = p.lugar_id

        LEFT JOIN srv_lugar ld
            ON ld.lugar_id = p.lugar_destino_id

        LEFT JOIN srv_vehiculo v
            ON v.vehiculo_id = p.vehiculo_id

    ";

}

function trans_viaje_norm($v){

    $v['programacion_id'] = intval($v['programacion_id']);
    $v['aforo_total']     = intval($v['aforo_total']);
    $v['vendidos']        = intval($v['vendidos']);
    $v['abordados']       = intval($v['abordados']);
    $v['recaudo']         = floatval($v['recaudo']);
    $v['precio_desde']    = floatval($v['precio_desde']);

    return $v;

}

function trans_viaje($neg_id, $programacion_id){

    $v = DB::queryFirstRow(

        trans_viaje_sql() . "

        WHERE p.programacion_id = %i
        AND p.neg_id = %i
        AND p.tipo = 'VIAJE'
        AND p.borrado_el IS NULL

        LIMIT 1

        ", $programacion_id, $neg_id

    );

    return $v ? trans_viaje_norm($v) : null;

}

function trans_tracking($neg_id, $entidad, $entidad_id, $estado, $usu_id, $nota = null){

    DB::insert('srv_tracking', [

        'neg_id'     => $neg_id,
        'entidad'    => $entidad,
        'entidad_id' => $entidad_id,
        'estado'     => $estado,
        'usu_id'     => $usu_id ?: null,
        'nota'       => $nota,
        'fecha'      => date('Y-m-d H:i:s')

    ]);

}

/* ==========================================================
   CATALOGOS (terminales, buses, rutas)
========================================================== */
Flight::route('POST /TrL1/transCatalogos', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id = intval($d['neg_id'] ?? 0);

    if(!$neg_id){
        trans_fail('neg_id requerido');
        return;
    }

    try {

        $lugares = DB::query("

            SELECT
                lugar_id,
                neg_id,
                tipo,
                nombre,
                direccion,
                ciudad

            FROM srv_lugar

            WHERE (neg_id = %i OR neg_id IS NULL)
            AND is_activo = 1
            AND borrado_el IS NULL

            ORDER BY ciudad ASC, nombre ASC

        ", $neg_id);

        foreach($lugares as &$l){
            $l['lugar_id'] = intval($l['lugar_id']);
        }

        $vehiculos = DB::query("

            SELECT
                vehiculo_id,
                placa,
                marca,
                modelo,
                nro_asientos,
                nro_pisos

            FROM srv_vehiculo

            WHERE neg_id = %i
            AND es_flota = 1
            AND is_activo = 1
            AND borrado_el IS NULL

            ORDER BY placa ASC

        ", $neg_id);

        foreach($vehiculos as &$v){
            $v['vehiculo_id']  = intval($v['vehiculo_id']);
            $v['nro_asientos'] = intval($v['nro_asientos']);
            $v['nro_pisos']    = max(1, intval($v['nro_pisos']));
        }

        $rutas = DB::query("

            SELECT
                r.ruta_id,
                r.nombre,
                r.lugar_origen_id,
                r.lugar_destino_id,
                r.duracion_est_min,
                r.distancia_km,

                COALESCE(NULLIF(lo.ciudad,''), lo.nombre) AS origen,
                COALESCE(NULLIF(ld.ciudad,''), ld.nombre) AS destino

            FROM srv_ruta r

            INNER JOIN srv_lugar lo
                ON lo.lugar_id = r.lugar_origen_id

            INNER JOIN srv_lugar ld
                ON ld.lugar_id = r.lugar_destino_id

            WHERE r.neg_id = %i
            AND r.is_activo = 1
            AND r.borrado_el IS NULL

            ORDER BY r.nombre ASC

        ", $neg_id);

        foreach($rutas as &$r){
            $r['ruta_id']          = intval($r['ruta_id']);
            $r['lugar_origen_id']  = intval($r['lugar_origen_id']);
            $r['lugar_destino_id'] = intval($r['lugar_destino_id']);
            $r['duracion_est_min'] = intval($r['duracion_est_min']);
            $r['distancia_km']     = floatval($r['distancia_km']);
        }

        Flight::json([
            'status'    => 'ok',
            'lugares'   => $lugares,
            'vehiculos' => $vehiculos,
            'rutas'     => $rutas
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   GUARDAR / ELIMINAR TERMINAL
========================================================== */
Flight::route('POST /TrG2/transGuardarLugar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id    = intval($d['neg_id'] ?? 0);
    $lugar_id  = intval($d['lugar_id'] ?? 0);
    $tipo      = strtoupper(trim($d['tipo'] ?? 'TERMINAL'));
    $nombre    = trim($d['nombre'] ?? '');
    $ciudad    = trim($d['ciudad'] ?? '');
    $direccion = trim($d['direccion'] ?? '');
    $eliminar  = !empty($d['eliminar']);

    if(!$neg_id){
        trans_fail('neg_id requerido');
        return;
    }

    if(!in_array($tipo, ['TERMINAL','AGENCIA','CIUDAD','OTRO'])){
        $tipo = 'TERMINAL';
    }

    try {

        $now = date('Y-m-d H:i:s');

        if($eliminar){

            if(!$lugar_id){
                trans_fail('lugar_id requerido');
                return;
            }

            $usado = DB::queryFirstField("

                SELECT COUNT(*)

                FROM srv_ruta

                WHERE (lugar_origen_id = %i OR lugar_destino_id = %i)
                AND is_activo = 1
                AND borrado_el IS NULL

            ", $lugar_id, $lugar_id);

            if(intval($usado) > 0){
                trans_fail('El terminal se usa en una ruta activa');
                return;
            }

            DB::update('srv_lugar', [

                'is_activo'  => 0,
                'borrado_el' => $now

            ], "lugar_id=%i AND neg_id=%i", $lugar_id, $neg_id);

            Flight::json(['status' => 'ok', 'msg' => 'Terminal eliminado']);

            return;

        }

        if($nombre === ''){
            trans_fail('Ingrese el nombre');
            return;
        }

        if($ciudad === ''){
            trans_fail('Ingrese la ciudad');
            return;
        }

        $data = [

            'tipo'      => $tipo,
            'nombre'    => $nombre,
            'ciudad'    => $ciudad,
            'direccion' => $direccion !== '' ? $direccion : null

        ];

        if($lugar_id){

            DB::update('srv_lugar', $data, "lugar_id=%i AND neg_id=%i", $lugar_id, $neg_id);

        } else {

            $data['neg_id']         = $neg_id;
            $data['is_activo']      = 1;
            $data['fecha_creacion'] = $now;

            DB::insert('srv_lugar', $data);

            $lugar_id = DB::insertId();

        }

        Flight::json([
            'status'   => 'ok',
            'msg'      => 'Terminal guardado',
            'lugar_id' => $lugar_id
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   GUARDAR / ELIMINAR BUS
========================================================== */
Flight::route('POST /TrG3/transGuardarVehiculo', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id      = intval($d['neg_id'] ?? 0);
    $vehiculo_id = intval($d['vehiculo_id'] ?? 0);
    $placa       = strtoupper(trim($d['placa'] ?? ''));
    $marca       = trim($d['marca'] ?? '');
    $modelo      = trim($d['modelo'] ?? '');
    $asientos    = intval($d['nro_asientos'] ?? 0);
    $pisos       = intval($d['nro_pisos'] ?? 1);
    $eliminar    = !empty($d['eliminar']);

    if(!$neg_id){
        trans_fail('neg_id requerido');
        return;
    }

    try {

        $now = date('Y-m-d H:i:s');

        if($eliminar){

            if(!$vehiculo_id){
                trans_fail('vehiculo_id requerido');
                return;
            }

            $viajes = DB::queryFirstField("

                SELECT COUNT(*)

                FROM srv_programacion

                WHERE vehiculo_id = %i
                AND tipo = 'VIAJE'
                AND estado NOT IN ('CANCELADO','FINALIZADO')
                AND borrado_el IS NULL

            ", $vehiculo_id);

            if(intval($viajes) > 0){
                trans_fail('El bus tiene viajes programados');
                return;
            }

            DB::update('srv_vehiculo', [

                'placa'      => substr($placa . '~' . $vehiculo_id, 0, 15),
                'is_activo'  => 0,
                'borrado_el' => $now

            ], "vehiculo_id=%i AND neg_id=%i", $vehiculo_id, $neg_id);

            Flight::json(['status' => 'ok', 'msg' => 'Bus eliminado']);

            return;

        }

        if($placa === ''){
            trans_fail('Ingrese la placa');
            return;
        }

        if($asientos < 1 || $asientos > 90){
            trans_fail('Asientos inválidos (1 a 90)');
            return;
        }

        $pisos = $pisos === 2 ? 2 : 1;

        $dup = DB::queryFirstRow("

            SELECT vehiculo_id

            FROM srv_vehiculo

            WHERE neg_id = %i
            AND placa = %s
            AND vehiculo_id <> %i

            LIMIT 1

        ", $neg_id, $placa, $vehiculo_id);

        if($dup){
            trans_fail('Ya existe un bus con esa placa');
            return;
        }

        $data = [

            'placa'        => $placa,
            'tipo'         => 'BUS',
            'marca'        => $marca !== '' ? $marca : null,
            'modelo'       => $modelo !== '' ? $modelo : null,
            'es_flota'     => 1,
            'nro_asientos' => $asientos,
            'nro_pisos'    => $pisos

        ];

        if($vehiculo_id){

            DB::update('srv_vehiculo', $data, "vehiculo_id=%i AND neg_id=%i", $vehiculo_id, $neg_id);

        } else {

            $data['neg_id']         = $neg_id;
            $data['is_activo']      = 1;
            $data['fecha_creacion'] = $now;

            DB::insert('srv_vehiculo', $data);

            $vehiculo_id = DB::insertId();

        }

        Flight::json([
            'status'      => 'ok',
            'msg'         => 'Bus guardado',
            'vehiculo_id' => $vehiculo_id
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   GUARDAR / ELIMINAR RUTA
========================================================== */
Flight::route('POST /TrG4/transGuardarRuta', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id     = intval($d['neg_id'] ?? 0);
    $ruta_id    = intval($d['ruta_id'] ?? 0);
    $origen_id  = intval($d['lugar_origen_id'] ?? 0);
    $destino_id = intval($d['lugar_destino_id'] ?? 0);
    $duracion   = max(0, intval($d['duracion_est_min'] ?? 0));
    $distancia  = max(0, floatval($d['distancia_km'] ?? 0));
    $nombre     = trim($d['nombre'] ?? '');
    $eliminar   = !empty($d['eliminar']);

    if(!$neg_id){
        trans_fail('neg_id requerido');
        return;
    }

    try {

        if($eliminar){

            if(!$ruta_id){
                trans_fail('ruta_id requerido');
                return;
            }

            $viajes = DB::queryFirstField("

                SELECT COUNT(*)

                FROM srv_programacion

                WHERE ruta_id = %i
                AND tipo = 'VIAJE'
                AND estado NOT IN ('CANCELADO','FINALIZADO')
                AND borrado_el IS NULL

            ", $ruta_id);

            if(intval($viajes) > 0){
                trans_fail('La ruta tiene viajes programados');
                return;
            }

            DB::update('srv_ruta', [

                'is_activo'  => 0,
                'borrado_el' => date('Y-m-d H:i:s')

            ], "ruta_id=%i AND neg_id=%i", $ruta_id, $neg_id);

            Flight::json(['status' => 'ok', 'msg' => 'Ruta eliminada']);

            return;

        }

        if(!$origen_id || !$destino_id){
            trans_fail('Seleccione origen y destino');
            return;
        }

        if($origen_id === $destino_id){
            trans_fail('El origen y el destino deben ser distintos');
            return;
        }

        if($nombre === ''){

            $o = DB::queryFirstRow("SELECT COALESCE(NULLIF(ciudad,''), nombre) AS n FROM srv_lugar WHERE lugar_id = %i", $origen_id);
            $t = DB::queryFirstRow("SELECT COALESCE(NULLIF(ciudad,''), nombre) AS n FROM srv_lugar WHERE lugar_id = %i", $destino_id);

            $nombre = ($o['n'] ?? 'Origen') . ' - ' . ($t['n'] ?? 'Destino');

        }

        $data = [

            'nombre'           => $nombre,
            'lugar_origen_id'  => $origen_id,
            'lugar_destino_id' => $destino_id,
            'duracion_est_min' => $duracion ?: null,
            'distancia_km'     => $distancia ?: null

        ];

        if($ruta_id){

            DB::update('srv_ruta', $data, "ruta_id=%i AND neg_id=%i", $ruta_id, $neg_id);

        } else {

            $data['neg_id']    = $neg_id;
            $data['is_activo'] = 1;

            DB::insert('srv_ruta', $data);

            $ruta_id = DB::insertId();

        }

        Flight::json([
            'status'  => 'ok',
            'msg'     => 'Ruta guardada',
            'ruta_id' => $ruta_id
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   PROGRAMAR VIAJE(S)
   Crea la programacion, sus zonas (pisos) y todos los asientos.
   repetir_dias > 1 crea un viaje por dia.
========================================================== */
Flight::route('POST /TrP5/transProgramar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id      = intval($d['neg_id'] ?? 0);
    $ruta_id     = intval($d['ruta_id'] ?? 0);
    $vehiculo_id = intval($d['vehiculo_id'] ?? 0);
    $repetir     = min(30, max(1, intval($d['repetir_dias'] ?? 1)));
    $zonas       = is_array($d['zonas'] ?? null) ? $d['zonas'] : [];
    $ts0         = strtotime($d['fecha_inicio'] ?? '');

    if(!$neg_id || !$ruta_id || !$vehiculo_id){
        trans_fail('neg_id, ruta_id y vehiculo_id requeridos');
        return;
    }

    if(!$ts0){
        trans_fail('Fecha de salida inválida');
        return;
    }

    if($ts0 < time() - 3600){
        trans_fail('La fecha de salida ya pasó');
        return;
    }

    if(empty($zonas)){
        trans_fail('Defina al menos una zona con precio');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $ruta = DB::queryFirstRow("

            SELECT
                r.ruta_id,
                r.lugar_origen_id,
                r.lugar_destino_id,
                r.duracion_est_min,

                COALESCE(NULLIF(lo.ciudad,''), lo.nombre) AS origen,
                COALESCE(NULLIF(ld.ciudad,''), ld.nombre) AS destino

            FROM srv_ruta r

            INNER JOIN srv_lugar lo
                ON lo.lugar_id = r.lugar_origen_id

            INNER JOIN srv_lugar ld
                ON ld.lugar_id = r.lugar_destino_id

            WHERE r.ruta_id = %i
            AND r.neg_id = %i
            AND r.is_activo = 1
            AND r.borrado_el IS NULL

            LIMIT 1

        ", $ruta_id, $neg_id);

        if(!$ruta){
            trans_fail('Ruta no encontrada', 404, true);
            return;
        }

        $bus = DB::queryFirstRow("

            SELECT vehiculo_id, placa, nro_asientos

            FROM srv_vehiculo

            WHERE vehiculo_id = %i
            AND neg_id = %i
            AND is_activo = 1
            AND borrado_el IS NULL

            LIMIT 1

        ", $vehiculo_id, $neg_id);

        if(!$bus){
            trans_fail('Bus no encontrado', 404, true);
            return;
        }

        /* VALIDAR ZONAS */
        $aforo = 0;

        foreach($zonas as $z){

            $cap = intval($z['capacidad'] ?? 0);
            $pre = floatval($z['precio'] ?? 0);

            if($cap < 1){
                trans_fail('Cada zona debe tener al menos 1 asiento', 400, true);
                return;
            }

            if($pre <= 0){
                trans_fail('Defina el precio de cada zona', 400, true);
                return;
            }

            $aforo += $cap;

        }

        if($aforo > intval($bus['nro_asientos'])){
            trans_fail('Los asientos superan la capacidad del bus (' . $bus['nro_asientos'] . ')', 400, true);
            return;
        }

        $dur = intval($ruta['duracion_est_min']) ?: 480;

        $creados  = 0;
        $omitidos = [];
        $ids      = [];

        for($i = 0; $i < $repetir; $i++){

            $ts     = strtotime('+' . $i . ' day', $ts0);
            $inicio = date('Y-m-d H:i:s', $ts);
            $fin    = date('Y-m-d H:i:s', $ts + $dur * 60);

            /* BUS OCUPADO */
            $choque = DB::queryFirstField("

                SELECT COUNT(*)

                FROM srv_programacion

                WHERE vehiculo_id = %i
                AND tipo = 'VIAJE'
                AND estado NOT IN ('CANCELADO','FINALIZADO')
                AND borrado_el IS NULL
                AND fecha_inicio < %s
                AND COALESCE(fecha_fin, fecha_inicio) > %s

            ", $vehiculo_id, $fin, $inicio);

            if(intval($choque) > 0){
                $omitidos[] = date('d/m/Y H:i', $ts);
                continue;
            }

            $codigo = 'V-'
                . date('ymd', $ts)
                . '-'
                . strtoupper(substr(md5(uniqid('', true)), 0, 4));

            DB::insert('srv_programacion', [

                'neg_id'           => $neg_id,
                'tipo'             => 'VIAJE',
                'codigo'           => $codigo,
                'nombre'           => $ruta['origen'] . ' - ' . $ruta['destino'] . ' ' . date('H:i', $ts),
                'ruta_id'          => $ruta_id,
                'lugar_id'         => $ruta['lugar_origen_id'],
                'lugar_destino_id' => $ruta['lugar_destino_id'],
                'vehiculo_id'      => $vehiculo_id,
                'fecha_inicio'     => $inicio,
                'fecha_fin'        => $fin,
                'aforo_total'      => $aforo,
                'estado'           => 'VENTA_ABIERTA',
                'is_visible'       => 1,
                'fecha_creacion'   => $now

            ]);

            $programacion_id = DB::insertId();

            foreach($zonas as $zi => $z){

                $cap = intval($z['capacidad']);

                DB::insert('srv_programacion_zona', [

                    'programacion_id' => $programacion_id,
                    'nombre'          => trim($z['nombre'] ?? ('Zona ' . ($zi + 1))),
                    'precio'          => floatval($z['precio']),
                    'capacidad'       => $cap,
                    'es_numerada'     => 1,
                    'orden'           => $zi + 1

                ]);

                $zona_id = DB::insertId();

                $filas = [];

                for($n = 1; $n <= $cap; $n++){

                    $filas[] = [

                        'programacion_id' => $programacion_id,
                        'zona_id'         => $zona_id,
                        'codigo'          => ($zi + 1) . '-' . str_pad($n, 2, '0', STR_PAD_LEFT),
                        'fila'            => (string)($zi + 1),
                        'estado'          => 'DISPONIBLE'

                    ];

                }

                DB::insert('srv_programacion_asiento', $filas);

            }

            $creados++;
            $ids[] = $programacion_id;

        }

        if($creados === 0){
            trans_fail('El bus ya tiene viajes en ese horario', 400, true);
            return;
        }

        DB::commit();

        Flight::json([
            'status'   => 'ok',
            'msg'      => $creados . ' viaje(s) programado(s)'
                . (count($omitidos) ? ' · omitidos por choque: ' . implode(', ', $omitidos) : ''),
            'creados'  => $creados,
            'omitidos' => $omitidos,
            'ids'      => $ids
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   LISTA DE VIAJES
========================================================== */
Flight::route('POST /TrV6/transViajes', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id = intval($d['neg_id'] ?? 0);
    $desde  = trim($d['desde'] ?? '');
    $hasta  = trim($d['hasta'] ?? '');

    if(!$neg_id){
        trans_fail('neg_id requerido');
        return;
    }

    if(
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)
        ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)
    ){
        trans_fail('Rango de fechas inválido');
        return;
    }

    try {

        $rows = DB::query(

            trans_viaje_sql() . "

            WHERE p.neg_id = %i
            AND p.tipo = 'VIAJE'
            AND p.borrado_el IS NULL
            AND p.fecha_inicio >= %s
            AND p.fecha_inicio < DATE_ADD(%s, INTERVAL 1 DAY)

            ORDER BY p.fecha_inicio ASC

            ", $neg_id, $desde, $hasta

        );

        foreach($rows as &$r){
            $r = trans_viaje_norm($r);
        }

        Flight::json([
            'status' => 'ok',
            'data'   => $rows
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   MAPA DE ASIENTOS + MANIFIESTO
========================================================== */
Flight::route('POST /TrM7/transMapa', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id          = intval($d['neg_id'] ?? 0);
    $programacion_id = intval($d['programacion_id'] ?? 0);

    if(!$neg_id || !$programacion_id){
        trans_fail('neg_id y programacion_id requeridos');
        return;
    }

    try {

        $viaje = trans_viaje($neg_id, $programacion_id);

        if(!$viaje){
            trans_fail('Viaje no encontrado', 404);
            return;
        }

        $zonas = DB::query("

            SELECT zona_id, nombre, precio, capacidad

            FROM srv_programacion_zona

            WHERE programacion_id = %i
            AND borrado_el IS NULL

            ORDER BY orden ASC, zona_id ASC

        ", $programacion_id);

        $seats = DB::query("

            SELECT

                a.asiento_id,
                a.zona_id,
                a.codigo,
                a.estado,

                t.ticket_id,
                t.pasajero_nombre,
                t.pasajero_doc,
                t.pasajero_tipo_doc,
                t.estado AS ticket_estado,
                t.codigo_qr,
                t.precio

            FROM srv_programacion_asiento a

            LEFT JOIN srv_ticket t
                ON t.asiento_id = a.asiento_id
                AND t.programacion_id = a.programacion_id
                AND t.estado IN ('RESERVADO','PAGADO','USADO')
                AND t.borrado_el IS NULL

            WHERE a.programacion_id = %i

            ORDER BY a.zona_id ASC, a.asiento_id ASC

        ", $programacion_id);

        $porZona = [];
        $manifiesto = [];

        foreach($seats as $s){

            $item = [

                'asiento_id' => intval($s['asiento_id']),
                'codigo'     => $s['codigo'],
                'estado'     => $s['estado'],
                'ticket'     => null

            ];

            if($s['ticket_id']){

                $item['ticket'] = [

                    'ticket_id'       => intval($s['ticket_id']),
                    'pasajero_nombre' => $s['pasajero_nombre'],
                    'pasajero_doc'    => $s['pasajero_doc'],
                    'tipo_doc'        => $s['pasajero_tipo_doc'],
                    'estado'          => $s['ticket_estado'],
                    'codigo_qr'       => $s['codigo_qr'],
                    'precio'          => floatval($s['precio'])

                ];

                $manifiesto[] = array_merge(
                    $item['ticket'],
                    ['asiento' => $s['codigo']]
                );

            }

            $porZona[intval($s['zona_id'])][] = $item;

        }

        foreach($zonas as &$z){

            $z['zona_id']   = intval($z['zona_id']);
            $z['precio']    = floatval($z['precio']);
            $z['capacidad'] = intval($z['capacidad']);
            $z['asientos']  = $porZona[$z['zona_id']] ?? [];

        }

        Flight::json([
            'status'     => 'ok',
            'viaje'      => $viaje,
            'zonas'      => $zonas,
            'manifiesto' => $manifiesto
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   VENDER PASAJES
   pasajeros: [{asiento_id, tipo_doc, doc, nombre}]
========================================================== */
Flight::route('POST /TrT8/transVender', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor = intval($d['usu_id_vendedor'] ?? 0);
    $programacion_id = intval($d['programacion_id'] ?? 0);
    $cliente_id      = intval($d['cliente_id'] ?? 0);
    $tipo_pago       = strtoupper(trim($d['tipo_pago'] ?? 'EFECTIVO'));
    $pasajeros       = is_array($d['pasajeros'] ?? null) ? $d['pasajeros'] : [];

    if(!$neg_id || !$usu_id_vendedor || !$programacion_id){
        trans_fail('neg_id, usu_id_vendedor y programacion_id requeridos');
        return;
    }

    if(!$cliente_id){
        trans_fail('Seleccione un cliente');
        return;
    }

    if(!in_array($tipo_pago, ['EFECTIVO','YAPE','PLIN','TRANFERENCIA'])){
        trans_fail('tipo_pago inválido');
        return;
    }

    if(empty($pasajeros) || count($pasajeros) > 10){
        trans_fail('Seleccione entre 1 y 10 asientos');
        return;
    }

    /* VALIDAR PASAJEROS */
    $vistos = [];

    foreach($pasajeros as $p){

        $aid  = intval($p['asiento_id'] ?? 0);
        $tipo = strtoupper(trim($p['tipo_doc'] ?? 'DNI'));
        $doc  = trim($p['doc'] ?? '');
        $nom  = trim($p['nombre'] ?? '');

        if(!$aid || isset($vistos[$aid])){
            trans_fail('Asientos inválidos o repetidos');
            return;
        }

        $vistos[$aid] = true;

        if($nom === '' || $doc === ''){
            trans_fail('Complete documento y nombre de cada pasajero');
            return;
        }

        if($tipo === 'DNI' && !preg_match('/^\d{8}$/', $doc)){
            trans_fail('El DNI de ' . $nom . ' debe tener 8 dígitos');
            return;
        }

    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $viaje = trans_viaje($neg_id, $programacion_id);

        if(!$viaje){
            trans_fail('Viaje no encontrado', 404, true);
            return;
        }

        if($viaje['estado'] !== 'VENTA_ABIERTA'){
            trans_fail('La venta de este viaje no está abierta', 400, true);
            return;
        }

        $cli = DB::queryFirstRow("

            SELECT cliente_id

            FROM pos_cliente

            WHERE cliente_id = %i
            AND borrado_el IS NULL

            LIMIT 1

        ", $cliente_id);

        if(!$cli){
            trans_fail('Cliente no encontrado', 404, true);
            return;
        }

        /* ASIENTOS + PRECIOS */
        $lineas = [];
        $total  = 0;

        foreach($pasajeros as $p){

            $aid = intval($p['asiento_id']);

            $a = DB::queryFirstRow("

                SELECT
                    a.asiento_id,
                    a.zona_id,
                    a.codigo,
                    z.precio

                FROM srv_programacion_asiento a

                INNER JOIN srv_programacion_zona z
                    ON z.zona_id = a.zona_id

                WHERE a.asiento_id = %i
                AND a.programacion_id = %i

                LIMIT 1

            ", $aid, $programacion_id);

            if(!$a){
                trans_fail('Asiento no pertenece al viaje', 400, true);
                return;
            }

            /* RESERVA ATOMICA DEL ASIENTO */
            DB::query("

                UPDATE srv_programacion_asiento

                SET estado = 'VENDIDO',
                    bloqueado_hasta = NULL

                WHERE asiento_id = %i
                AND programacion_id = %i
                AND estado = 'DISPONIBLE'

            ", $aid, $programacion_id);

            if(DB::affectedRows() !== 1){
                trans_fail('El asiento ' . $a['codigo'] . ' ya fue vendido', 409, true);
                return;
            }

            $a['precio'] = floatval($a['precio']);
            $total += $a['precio'];

            $lineas[] = [
                'asiento' => $a,
                'pasajero' => $p
            ];

        }

        /* ORDEN */
        $serial = 'TK-' . date('YmdHis') . '-' . rand(100, 999);

        DB::insert('pos_product_order', [

            'neg_id'          => $neg_id,
            'cliente_id'      => $cliente_id,
            'tipo_pago'       => $tipo_pago,
            'modo_order'      => 'SERVICIO',
            'usu_id_vendedor' => $usu_id_vendedor,
            'fecha_inicio'    => $viaje['fecha_inicio'],
            'fecha_fin'       => $viaje['fecha_fin'],
            'total_fees'      => $total,
            'tax'             => 0,
            'serial'          => $serial,
            'fecha_creacion'  => $now,
            'fecha_modificacion' => $now,
            'borrado_el'      => null

        ]);

        $product_order_id = DB::insertId();

        /* TICKETS */
        $tickets = [];

        $fecha_txt = date('d/m H:i', strtotime($viaje['fecha_inicio']));

        foreach($lineas as $ln){

            $a = $ln['asiento'];
            $p = $ln['pasajero'];

            $qr = strtoupper(bin2hex(random_bytes(8)));

            DB::insert('srv_ticket', [

                'neg_id'            => $neg_id,
                'programacion_id'   => $programacion_id,
                'zona_id'           => $a['zona_id'],
                'asiento_id'        => $a['asiento_id'],
                'asiento_codigo'    => $a['codigo'],
                'cliente_id'        => $cliente_id,
                'pasajero_tipo_doc' => strtoupper(trim($p['tipo_doc'] ?? 'DNI')),
                'pasajero_doc'      => trim($p['doc']),
                'pasajero_nombre'   => trim($p['nombre']),
                'lugar_subida_id'   => $viaje['lugar_id'],
                'lugar_bajada_id'   => $viaje['lugar_destino_id'],
                'codigo_qr'         => $qr,
                'precio'            => $a['precio'],
                'estado'            => 'PAGADO',
                'usu_id_vendedor'   => $usu_id_vendedor,
                'product_order_id'  => $product_order_id,
                'fecha_creacion'    => $now

            ]);

            $ticket_id = DB::insertId();

            DB::insert('pos_product_order_detail', [

                'product_order_id' => $product_order_id,
                'product_id'       => null,
                'product_name'     => 'Pasaje ' . $viaje['origen'] . '-' . $viaje['destino']
                    . ' ' . $fecha_txt . ' · Asiento ' . $a['codigo']
                    . ' · ' . trim($p['nombre']),
                'amount'           => 1,
                'price_item'       => $a['precio'],
                'origen_tabla'     => 'srv_ticket',
                'origen_id'        => $ticket_id,
                'fecha_creacion'   => $now,
                'fecha_modificacion' => $now,
                'borrado_el'       => null

            ]);

            trans_tracking($neg_id, 'TICKET', $ticket_id, 'VENDIDO', $usu_id_vendedor, 'Asiento ' . $a['codigo']);

            $tickets[] = [
                'ticket_id'       => $ticket_id,
                'codigo_qr'       => $qr,
                'asiento'         => $a['codigo'],
                'pasajero_nombre' => trim($p['nombre'])
            ];

        }

        /* PAGO */
        DB::insert('pos_pago', [

            'neg_id'           => $neg_id,
            'product_order_id' => $product_order_id,
            'concepto'         => 'PAGO',
            'tipo_pago'        => $tipo_pago,
            'monto'            => $total,
            'usu_id'           => $usu_id_vendedor,
            'fecha'            => $now

        ]);

        DB::commit();

        /* VOUCHER */
        $url_pdf = null;

        try {
            $url_pdf = imprimir_recibo_venta_directa($product_order_id);
        } catch(Throwable $t){
            $url_pdf = null;
        }

        Flight::json([
            'status'           => 'ok',
            'msg'              => count($tickets) . ' pasaje(s) vendido(s)',
            'product_order_id' => $product_order_id,
            'total'            => $total,
            'tickets'          => $tickets,
            'url_pdf'          => $url_pdf
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   ANULAR PASAJE
========================================================== */
Flight::route('POST /TrA1/transAnular', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id    = intval($d['neg_id'] ?? 0);
    $usu_id    = intval($d['usu_id'] ?? 0);
    $ticket_id = intval($d['ticket_id'] ?? 0);
    $devolver  = !empty($d['devolver']);

    if(!$neg_id || !$ticket_id){
        trans_fail('neg_id y ticket_id requeridos');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $t = DB::queryFirstRow("

            SELECT
                t.ticket_id,
                t.estado,
                t.precio,
                t.asiento_id,
                t.programacion_id,
                t.product_order_id,
                p.estado AS viaje_estado

            FROM srv_ticket t

            INNER JOIN srv_programacion p
                ON p.programacion_id = t.programacion_id

            WHERE t.ticket_id = %i
            AND t.neg_id = %i
            AND t.borrado_el IS NULL

            LIMIT 1

            FOR UPDATE

        ", $ticket_id, $neg_id);

        if(!$t){
            trans_fail('Pasaje no encontrado', 404, true);
            return;
        }

        if(!in_array($t['estado'], ['RESERVADO','PAGADO'])){
            trans_fail('El pasaje no se puede anular (estado: ' . $t['estado'] . ')', 400, true);
            return;
        }

        if(!in_array($t['viaje_estado'], ['PROGRAMADO','VENTA_ABIERTA','CERRADO'])){
            trans_fail('El viaje ya salió o terminó', 400, true);
            return;
        }

        DB::update('srv_ticket', [

            'estado' => 'ANULADO'

        ], "ticket_id=%i", $ticket_id);

        if($t['asiento_id']){

            DB::update('srv_programacion_asiento', [

                'estado'          => 'DISPONIBLE',
                'bloqueado_hasta' => null

            ], "asiento_id=%i", $t['asiento_id']);

        }

        if($devolver && $t['product_order_id'] && floatval($t['precio']) > 0){

            DB::insert('pos_pago', [

                'neg_id'           => $neg_id,
                'product_order_id' => $t['product_order_id'],
                'concepto'         => 'DEVOLUCION',
                'tipo_pago'        => 'EFECTIVO',
                'monto'            => floatval($t['precio']),
                'usu_id'           => $usu_id ?: null,
                'fecha'            => $now

            ]);

        }

        trans_tracking($neg_id, 'TICKET', $ticket_id, 'ANULADO', $usu_id, $devolver ? 'Con devolución' : 'Sin devolución');

        DB::commit();

        Flight::json([
            'status' => 'ok',
            'msg'    => 'Pasaje anulado'
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   CAMBIAR ESTADO DEL VIAJE
========================================================== */
Flight::route('POST /TrE2/transEstadoViaje', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id          = intval($d['usu_id'] ?? 0);
    $programacion_id = intval($d['programacion_id'] ?? 0);
    $estado          = strtoupper(trim($d['estado'] ?? ''));

    if(!$neg_id || !$programacion_id){
        trans_fail('neg_id y programacion_id requeridos');
        return;
    }

    if(!in_array($estado, ['VENTA_ABIERTA','CERRADO','EN_RUTA','FINALIZADO','CANCELADO'])){
        trans_fail('Estado inválido');
        return;
    }

    try {

        $viaje = trans_viaje($neg_id, $programacion_id);

        if(!$viaje){
            trans_fail('Viaje no encontrado', 404);
            return;
        }

        if(in_array($viaje['estado'], ['FINALIZADO','CANCELADO'])){
            trans_fail('El viaje ya está ' . strtolower($viaje['estado']));
            return;
        }

        if($estado === 'CANCELADO' && $viaje['vendidos'] > 0){
            trans_fail('Anule los pasajes vendidos antes de cancelar el viaje');
            return;
        }

        DB::update('srv_programacion', [

            'estado' => $estado

        ], "programacion_id=%i AND neg_id=%i", $programacion_id, $neg_id);

        trans_tracking($neg_id, 'PROGRAMACION', $programacion_id, $estado, $usu_id);

        Flight::json([
            'status' => 'ok',
            'msg'    => 'Viaje actualizado',
            'estado' => $estado
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   ABORDAJE (QR o DNI)
========================================================== */
Flight::route('POST /TrX3/transAbordar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = trans_body();

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id          = intval($d['usu_id'] ?? 0);
    $programacion_id = intval($d['programacion_id'] ?? 0);
    $codigo          = trim($d['codigo'] ?? '');

    if(!$neg_id || !$programacion_id || $codigo === ''){
        trans_fail('Ingrese el código o DNI del pasajero');
        return;
    }

    DB::startTransaction();

    try {

        $viaje = trans_viaje($neg_id, $programacion_id);

        if(!$viaje){
            trans_fail('Viaje no encontrado', 404, true);
            return;
        }

        if(in_array($viaje['estado'], ['CANCELADO','FINALIZADO'])){
            trans_fail('El viaje está ' . strtolower($viaje['estado']), 400, true);
            return;
        }

        $t = DB::queryFirstRow("

            SELECT
                ticket_id,
                estado,
                asiento_codigo,
                pasajero_nombre,
                pasajero_doc,
                fecha_uso

            FROM srv_ticket

            WHERE programacion_id = %i
            AND borrado_el IS NULL
            AND (codigo_qr = %s OR pasajero_doc = %s)

            ORDER BY (estado = 'PAGADO') DESC, ticket_id DESC

            LIMIT 1

            FOR UPDATE

        ", $programacion_id, strtoupper($codigo), $codigo);

        if(!$t){
            trans_fail('Pasaje no encontrado en este viaje', 404, true);
            return;
        }

        if($t['estado'] === 'USADO'){
            trans_fail($t['pasajero_nombre'] . ' ya abordó (' . $t['fecha_uso'] . ')', 400, true);
            return;
        }

        if($t['estado'] !== 'PAGADO'){
            trans_fail('Pasaje no válido (estado: ' . $t['estado'] . ')', 400, true);
            return;
        }

        DB::update('srv_ticket', [

            'estado'           => 'USADO',
            'fecha_uso'        => date('Y-m-d H:i:s'),
            'usu_id_validador' => $usu_id ?: null

        ], "ticket_id=%i", $t['ticket_id']);

        trans_tracking($neg_id, 'TICKET', $t['ticket_id'], 'ABORDO', $usu_id, 'Asiento ' . $t['asiento_codigo']);

        DB::commit();

        $v = trans_viaje($neg_id, $programacion_id);

        Flight::json([
            'status'          => 'ok',
            'msg'             => 'Abordó ' . $t['pasajero_nombre'],
            'pasajero_nombre' => $t['pasajero_nombre'],
            'asiento'         => $t['asiento_codigo'],
            'abordados'       => $v['abordados'],
            'vendidos'        => $v['vendidos']
        ]);

    } catch(Exception $e){

        trans_fail($e->getMessage(), 500, true);

    }

});