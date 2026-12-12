<?php
/* ==========================================================
   HOSTALES
   Tablas: srv_recurso (CUARTO), srv_tarifa, srv_reserva,
           srv_reserva_item, srv_reserva_huesped, srv_tracking,
           pos_pago, pos_product_order (+detail)
   Convenciones:
     - consumos a la habitación  -> serial 'HC-...'
     - cobro de la estadía       -> serial 'HS-...'
========================================================== */

function hostal_fail($msg, $code = 400, $rollback = false){

    if($rollback){
        DB::rollback();
    }

    Flight::json([
        'status' => 'error',
        'msg'    => $msg
    ], $code);

}

/* ======================================
   TARIFA APLICABLE A UNA HABITACION
====================================== */
function hostal_tarifa($neg_id, $recurso_id, $subtipo, $unidad){

    return DB::queryFirstRow("

        SELECT t.*

        FROM srv_tarifa t

        WHERE t.neg_id = %i
        AND t.is_activo = 1
        AND t.borrado_el IS NULL
        AND t.unidad_cobro = %s

        AND (
            t.recurso_id = %i
            OR (
                t.recurso_id IS NULL
                AND t.tipo_recurso = 'CUARTO'
                AND (t.subtipo IS NULL OR t.subtipo = %s)
            )
        )

        AND (t.vigente_desde IS NULL OR t.vigente_desde <= CURDATE())
        AND (t.vigente_hasta IS NULL OR t.vigente_hasta >= CURDATE())

        ORDER BY
            (t.recurso_id IS NULL) ASC,
            t.prioridad DESC,
            t.tarifa_id DESC

        LIMIT 1

    ", $neg_id, $unidad, $recurso_id, (string)$subtipo);

}

/* ======================================
   MONTO SEGUN TIEMPO REAL
   NOCHE: noches por fecha; si sale despues
          de las 12:00 (+tolerancia) cobra otra.
   HORA : unidades = ceil((minutos - tolerancia) / duracion)
====================================== */
function hostal_calcular_monto($tarifa, $inicio, $fin){

    $ini = strtotime($inicio);
    $end = strtotime($fin);

    if($end < $ini){
        $end = $ini;
    }

    $tol = intval($tarifa['minutos_tolerancia']);
    $min = max(1, intval($tarifa['minimo_unidades']));

    if($tarifa['unidad_cobro'] === 'NOCHE'){

        $noches = (int) round(
            (
                strtotime(date('Y-m-d', $end))
                -
                strtotime(date('Y-m-d', $ini))
            ) / 86400
        );

        $limite = strtotime(
            date('Y-m-d', $end) . ' 12:00:00'
        ) + ($tol * 60);

        if($end > $limite){
            $noches++;
        }

        $unidades = max($min, $noches);

    } else {

        $dur = max(1, intval($tarifa['duracion_min']));

        $minutos = max(
            0,
            floor(($end - $ini) / 60) - $tol
        );

        $unidades = max(
            $min,
            (int) ceil($minutos / $dur)
        );

    }

    return [
        'unidades' => $unidades,
        'monto'    => round($unidades * floatval($tarifa['precio']), 2)
    ];

}

/* ======================================
   FIN PLANIFICADO
====================================== */
function hostal_fin_planificado($unidad, $inicio, $cantidad){

    $ts = strtotime($inicio);

    if($unidad === 'NOCHE'){

        return date(
            'Y-m-d',
            strtotime(
                '+' . intval($cantidad) . ' day',
                strtotime(date('Y-m-d', $ts))
            )
        ) . ' 12:00:00';

    }

    return date(
        'Y-m-d H:i:s',
        strtotime('+' . intval($cantidad) . ' hour', $ts)
    );

}

/* ======================================
   CHOQUE DE HORARIOS
====================================== */
function hostal_hay_choque($recurso_id, $inicio, $fin, $excluir = 0){

    $n = DB::queryFirstField("

        SELECT COUNT(*)

        FROM srv_reserva_item ri

        INNER JOIN srv_reserva rs
            ON rs.reserva_id = ri.reserva_id

        WHERE ri.recurso_id = %i
        AND ri.borrado_el IS NULL
        AND rs.borrado_el IS NULL
        AND rs.estado IN ('CONFIRMADA','EN_CURSO')
        AND rs.reserva_id <> %i
        AND ri.fecha_inicio < %s
        AND COALESCE(ri.fecha_fin,'9999-12-31 00:00:00') > %s

    ", $recurso_id, $excluir, $fin, $inicio);

    return intval($n) > 0;

}

/* ======================================
   TOTAL PAGADO DE UNA RESERVA
====================================== */
function hostal_pagado($reserva_id){

    return floatval(DB::queryFirstField("

        SELECT IFNULL(
            SUM(
                IF(concepto = 'DEVOLUCION', -monto, monto)
            ), 0
        )

        FROM pos_pago

        WHERE reserva_id = %i
        AND borrado_el IS NULL

    ", $reserva_id));

}

/* ======================================
   TRACKING
====================================== */
function hostal_tracking($neg_id, $reserva_id, $estado, $usu_id, $nota = null){

    DB::insert('srv_tracking', [

        'neg_id'     => $neg_id,
        'entidad'    => 'RESERVA',
        'entidad_id' => $reserva_id,
        'estado'     => $estado,
        'usu_id'     => $usu_id ?: null,
        'nota'       => $nota,
        'fecha'      => date('Y-m-d H:i:s')

    ]);

}

/* ==========================================================
   PANEL DE HABITACIONES
========================================================== */
Flight::route('POST /HoP1/hostalPanel', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id = intval($d['neg_id'] ?? 0);

    if(!$neg_id){
        hostal_fail('neg_id requerido');
        return;
    }

    try {

        $now = date('Y-m-d H:i:s');

        $rooms = DB::query("

            SELECT
                recurso_id,
                codigo,
                nombre,
                subtipo,
                capacidad,
                estado_operativo,
                atributos_json

            FROM srv_recurso

            WHERE neg_id = %i
            AND tipo = 'CUARTO'
            AND is_activo = 1
            AND borrado_el IS NULL

            ORDER BY LENGTH(codigo) ASC, codigo ASC

        ", $neg_id);

        foreach($rooms as &$r){

            $r['recurso_id'] = intval($r['recurso_id']);
            $r['capacidad']  = intval($r['capacidad']);

            /* PISO */
            $attr = !empty($r['atributos_json'])
                ? json_decode($r['atributos_json'], true)
                : [];

            $r['piso'] = $attr['piso'] ?? '';

            unset($r['atributos_json']);

            /* TARIFAS */
            $tn = hostal_tarifa($neg_id, $r['recurso_id'], $r['subtipo'], 'NOCHE');
            $th = hostal_tarifa($neg_id, $r['recurso_id'], $r['subtipo'], 'HORA');

            $r['precio_noche']  = $tn ? floatval($tn['precio']) : 0;
            $r['precio_hora']   = $th ? floatval($th['precio']) : 0;
            $r['minimo_horas']  = $th ? intval($th['minimo_unidades']) : 1;

            /* ESTADIA ACTUAL */
            $est = DB::queryFirstRow("

                SELECT
                    rs.reserva_id,
                    rs.codigo,
                    rs.cliente_id,
                    rs.nro_personas,
                    c.nombres_apellidos AS cliente_nombre,
                    ri.fecha_inicio,
                    ri.fecha_fin,
                    ri.subtotal,
                    t.unidad_cobro AS unidad

                FROM srv_reserva_item ri

                INNER JOIN srv_reserva rs
                    ON rs.reserva_id = ri.reserva_id

                LEFT JOIN pos_cliente c
                    ON c.cliente_id = rs.cliente_id

                LEFT JOIN srv_tarifa t
                    ON t.tarifa_id = ri.tarifa_id

                WHERE ri.recurso_id = %i
                AND ri.borrado_el IS NULL
                AND rs.borrado_el IS NULL
                AND rs.estado = 'EN_CURSO'

                ORDER BY rs.reserva_id DESC

                LIMIT 1

            ", $r['recurso_id']);

            if($est){

                $restantes = floor(
                    (strtotime($est['fecha_fin']) - time()) / 60
                );

                $est['reserva_id'] = intval($est['reserva_id']);
                $est['cliente_id'] = intval($est['cliente_id']);
                $est['total']      = floatval($est['subtotal']);
                $est['pagado']     = hostal_pagado($est['reserva_id']);
                $est['minutos_restantes'] = $restantes;
                $est['vencida']    = $restantes < 0;

                unset($est['subtotal']);

            }

            $r['estadia'] = $est ?: null;

            /* PROXIMA RESERVA */
            $prox = DB::queryFirstRow("

                SELECT
                    rs.reserva_id,
                    c.nombres_apellidos AS cliente_nombre,
                    ri.fecha_inicio,
                    ri.fecha_fin

                FROM srv_reserva_item ri

                INNER JOIN srv_reserva rs
                    ON rs.reserva_id = ri.reserva_id

                LEFT JOIN pos_cliente c
                    ON c.cliente_id = rs.cliente_id

                WHERE ri.recurso_id = %i
                AND ri.borrado_el IS NULL
                AND rs.borrado_el IS NULL
                AND rs.estado = 'CONFIRMADA'
                AND ri.fecha_fin > %s

                ORDER BY ri.fecha_inicio ASC

                LIMIT 1

            ", $r['recurso_id'], $now);

            if($prox){
                $prox['reserva_id'] = intval($prox['reserva_id']);
            }

            $r['proxima'] = $prox ?: null;

        }

        Flight::json([
            'status' => 'ok',
            'ahora'  => $now,
            'data'   => $rooms
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   CREAR / EDITAR / ELIMINAR HABITACION
========================================================== */
Flight::route('POST /HoG2/hostalGuardarHabitacion', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id       = intval($d['neg_id'] ?? 0);
    $recurso_id   = intval($d['recurso_id'] ?? 0);
    $codigo       = trim($d['codigo'] ?? '');
    $nombre       = trim($d['nombre'] ?? '');
    $subtipo      = strtoupper(trim($d['subtipo'] ?? ''));
    $capacidad    = max(1, intval($d['capacidad'] ?? 1));
    $precio_noche = max(0, floatval($d['precio_noche'] ?? 0));
    $precio_hora  = max(0, floatval($d['precio_hora'] ?? 0));
    $minimo_horas = max(1, intval($d['minimo_horas'] ?? 1));
    $piso         = trim($d['piso'] ?? '');
    $eliminar     = !empty($d['eliminar']);

    if(!$neg_id){
        hostal_fail('neg_id requerido');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        /* ======================================
           ELIMINAR
        ====================================== */
        if($eliminar){

            if(!$recurso_id){
                hostal_fail('recurso_id requerido', 400, true);
                return;
            }

            $room = DB::queryFirstRow("

                SELECT recurso_id, codigo

                FROM srv_recurso

                WHERE recurso_id = %i
                AND neg_id = %i
                AND borrado_el IS NULL

                LIMIT 1

            ", $recurso_id, $neg_id);

            if(!$room){
                hostal_fail('Habitación no encontrada', 404, true);
                return;
            }

            $activas = DB::queryFirstField("

                SELECT COUNT(*)

                FROM srv_reserva_item ri

                INNER JOIN srv_reserva rs
                    ON rs.reserva_id = ri.reserva_id

                WHERE ri.recurso_id = %i
                AND ri.borrado_el IS NULL
                AND rs.borrado_el IS NULL
                AND rs.estado IN ('CONFIRMADA','EN_CURSO')

            ", $recurso_id);

            if(intval($activas) > 0){
                hostal_fail('La habitación tiene estadías o reservas activas', 400, true);
                return;
            }

            DB::update('srv_recurso', [

                'codigo'     => $room['codigo'] . '~' . $recurso_id,
                'is_activo'  => 0,
                'borrado_el' => $now

            ], "recurso_id=%i", $recurso_id);

            DB::update('srv_tarifa', [

                'is_activo' => 0

            ], "recurso_id=%i", $recurso_id);

            DB::commit();

            Flight::json([
                'status' => 'ok',
                'msg'    => 'Habitación eliminada'
            ]);

            return;

        }

        /* ======================================
           VALIDAR
        ====================================== */
        if($codigo === ''){
            hostal_fail('Ingrese el código de la habitación', 400, true);
            return;
        }

        if($nombre === ''){
            $nombre = 'Habitación ' . $codigo;
        }

        if($precio_noche <= 0 && $precio_hora <= 0){
            hostal_fail('Defina al menos un precio (noche u hora)', 400, true);
            return;
        }

        $dup = DB::queryFirstRow("

            SELECT recurso_id

            FROM srv_recurso

            WHERE neg_id = %i
            AND codigo = %s
            AND recurso_id <> %i

            LIMIT 1

        ", $neg_id, $codigo, $recurso_id);

        if($dup){
            hostal_fail('Ya existe una habitación con ese código', 400, true);
            return;
        }

        $atributos = $piso !== ''
            ? json_encode(['piso' => $piso], JSON_UNESCAPED_UNICODE)
            : null;

        /* ======================================
           INSERT / UPDATE
        ====================================== */
        if($recurso_id){

            DB::update('srv_recurso', [

                'codigo'         => $codigo,
                'nombre'         => $nombre,
                'subtipo'        => $subtipo,
                'capacidad'      => $capacidad,
                'atributos_json' => $atributos

            ], "recurso_id=%i AND neg_id=%i", $recurso_id, $neg_id);

        } else {

            DB::insert('srv_recurso', [

                'neg_id'           => $neg_id,
                'tipo'             => 'CUARTO',
                'codigo'           => $codigo,
                'nombre'           => $nombre,
                'subtipo'          => $subtipo,
                'capacidad'        => $capacidad,
                'estado_operativo' => 'DISPONIBLE',
                'atributos_json'   => $atributos,
                'is_activo'        => 1,
                'fecha_creacion'   => $now

            ]);

            $recurso_id = DB::insertId();

        }

        /* ======================================
           TARIFAS (NOCHE / HORA)
        ====================================== */
        $defs = [

            'NOCHE' => [
                'precio' => $precio_noche,
                'dur'    => 1440,
                'tol'    => 60,
                'min'    => 1,
                'nombre' => 'Por noche'
            ],

            'HORA' => [
                'precio' => $precio_hora,
                'dur'    => 60,
                'tol'    => 10,
                'min'    => $minimo_horas,
                'nombre' => 'Por horas'
            ]

        ];

        foreach($defs as $unidad => $t){

            $existe = DB::queryFirstRow("

                SELECT tarifa_id

                FROM srv_tarifa

                WHERE recurso_id = %i
                AND unidad_cobro = %s
                AND borrado_el IS NULL

                LIMIT 1

            ", $recurso_id, $unidad);

            if($t['precio'] > 0){

                $data = [

                    'precio'          => $t['precio'],
                    'duracion_min'    => $t['dur'],
                    'minutos_tolerancia' => $t['tol'],
                    'minimo_unidades' => $t['min'],
                    'subtipo'         => $subtipo !== '' ? $subtipo : null,
                    'is_activo'       => 1

                ];

                if($existe){

                    DB::update(
                        'srv_tarifa',
                        $data,
                        "tarifa_id=%i",
                        $existe['tarifa_id']
                    );

                } else {

                    $data['neg_id']       = $neg_id;
                    $data['recurso_id']   = $recurso_id;
                    $data['tipo_recurso'] = 'CUARTO';
                    $data['nombre']       = $t['nombre'] . ' - ' . $codigo;
                    $data['unidad_cobro'] = $unidad;
                    $data['fecha_creacion'] = $now;

                    DB::insert('srv_tarifa', $data);

                }

            } elseif($existe){

                DB::update('srv_tarifa', [

                    'is_activo' => 0

                ], "tarifa_id=%i", $existe['tarifa_id']);

            }

        }

        DB::commit();

        Flight::json([
            'status'     => 'ok',
            'msg'        => 'Habitación guardada',
            'recurso_id' => $recurso_id
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   CHECK-IN / RESERVA
   - Con reserva_id: inicia una reserva CONFIRMADA
   - Sin reserva_id: crea estadía (ahora) o reserva (fecha futura)
========================================================== */
Flight::route('POST /HoI3/hostalCheckIn', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor = intval($d['usu_id_vendedor'] ?? 0);
    $reserva_exist   = intval($d['reserva_id'] ?? 0);
    $recurso_id      = intval($d['recurso_id'] ?? 0);
    $cliente_id      = intval($d['cliente_id'] ?? 0);
    $unidad          = strtoupper(trim($d['unidad'] ?? 'HORA'));
    $cantidad        = max(1, intval($d['cantidad'] ?? 1));
    $personas        = max(1, intval($d['nro_personas'] ?? 1));
    $adelanto        = max(0, floatval($d['adelanto'] ?? 0));
    $tipo_pago       = strtoupper(trim($d['tipo_pago'] ?? 'EFECTIVO'));
    $fecha_inicio    = trim($d['fecha_inicio'] ?? '');
    $observacion     = trim($d['observacion'] ?? '');
    $huespedes       = is_array($d['huespedes'] ?? null) ? $d['huespedes'] : [];

    if(!$neg_id || !$usu_id_vendedor){
        hostal_fail('neg_id y usu_id_vendedor requeridos');
        return;
    }

    if(!in_array($tipo_pago, ['EFECTIVO','YAPE','PLIN','TRANFERENCIA'])){
        hostal_fail('tipo_pago inválido');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        /* ======================================
           INICIAR RESERVA EXISTENTE
        ====================================== */
        if($reserva_exist){

            $rs = DB::queryFirstRow("

                SELECT
                    rs.reserva_id,
                    rs.estado,
                    ri.recurso_id

                FROM srv_reserva rs

                INNER JOIN srv_reserva_item ri
                    ON ri.reserva_id = rs.reserva_id
                    AND ri.borrado_el IS NULL

                WHERE rs.reserva_id = %i
                AND rs.neg_id = %i
                AND rs.tipo_servicio = 'HOSPEDAJE'
                AND rs.borrado_el IS NULL

                LIMIT 1

            ", $reserva_exist, $neg_id);

            if(!$rs || !in_array($rs['estado'], ['PENDIENTE','CONFIRMADA'])){
                hostal_fail('La reserva no se puede iniciar', 400, true);
                return;
            }

            $room = DB::queryFirstRow("

                SELECT recurso_id, codigo, estado_operativo

                FROM srv_recurso

                WHERE recurso_id = %i
                FOR UPDATE

            ", $rs['recurso_id']);

            if(!$room || $room['estado_operativo'] !== 'DISPONIBLE'){
                hostal_fail('La habitación no está disponible (estado: ' . ($room['estado_operativo'] ?? '-') . ')', 400, true);
                return;
            }

            DB::update('srv_reserva', [

                'estado'            => 'EN_CURSO',
                'fecha_inicio_real' => $now

            ], "reserva_id=%i", $reserva_exist);

            DB::update('srv_recurso', [

                'estado_operativo' => 'OCUPADO'

            ], "recurso_id=%i", $room['recurso_id']);

            hostal_tracking($neg_id, $reserva_exist, 'CHECK_IN', $usu_id_vendedor, 'Inicio de reserva');

            DB::commit();

            Flight::json([
                'status'     => 'ok',
                'msg'        => 'Estadía iniciada',
                'reserva_id' => $reserva_exist,
                'estado'     => 'EN_CURSO'
            ]);

            return;

        }

        /* ======================================
           NUEVA ESTADIA / RESERVA
        ====================================== */
        if(!$recurso_id){
            hostal_fail('Seleccione una habitación', 400, true);
            return;
        }

        if(!$cliente_id){
            hostal_fail('Seleccione un cliente', 400, true);
            return;
        }

        if(!in_array($unidad, ['HORA','NOCHE'])){
            hostal_fail('unidad inválida', 400, true);
            return;
        }

        /* HABITACION (bloqueada) */
        $room = DB::queryFirstRow("

            SELECT recurso_id, codigo, subtipo, estado_operativo

            FROM srv_recurso

            WHERE recurso_id = %i
            AND neg_id = %i
            AND tipo = 'CUARTO'
            AND is_activo = 1
            AND borrado_el IS NULL

            FOR UPDATE

        ", $recurso_id, $neg_id);

        if(!$room){
            hostal_fail('Habitación no encontrada', 404, true);
            return;
        }

        /* CLIENTE */
        $cli = DB::queryFirstRow("

            SELECT cliente_id

            FROM pos_cliente

            WHERE cliente_id = %i
            AND borrado_el IS NULL

            LIMIT 1

        ", $cliente_id);

        if(!$cli){
            hostal_fail('Cliente no encontrado', 404, true);
            return;
        }

        /* INICIO: ahora o futuro */
        $es_reserva = false;
        $inicio = $now;

        if($fecha_inicio !== ''){

            $ts = strtotime($fecha_inicio);

            if(!$ts){
                hostal_fail('fecha_inicio inválida', 400, true);
                return;
            }

            if($ts > time() + 300){
                $es_reserva = true;
                $inicio = date('Y-m-d H:i:s', $ts);
            }

        }

        if(!$es_reserva && $room['estado_operativo'] !== 'DISPONIBLE'){
            hostal_fail('La habitación no está disponible (estado: ' . $room['estado_operativo'] . ')', 400, true);
            return;
        }

        if($room['estado_operativo'] === 'FUERA_SERVICIO'){
            hostal_fail('La habitación está fuera de servicio', 400, true);
            return;
        }

        /* TARIFA */
        $tarifa = hostal_tarifa($neg_id, $recurso_id, $room['subtipo'], $unidad);

        if(!$tarifa){
            hostal_fail('La habitación no tiene tarifa por ' . ($unidad === 'HORA' ? 'hora' : 'noche'), 400, true);
            return;
        }

        $unidades = max($cantidad, intval($tarifa['minimo_unidades']));
        $fin      = hostal_fin_planificado($unidad, $inicio, $unidades);
        $monto    = round($unidades * floatval($tarifa['precio']), 2);

        /* CHOQUE */
        if(hostal_hay_choque($recurso_id, $inicio, $fin)){
            hostal_fail('La habitación ya tiene una estadía o reserva en ese horario', 400, true);
            return;
        }

        if($adelanto > $monto){
            hostal_fail('El adelanto no puede superar el total (S/ ' . number_format($monto, 2) . ')', 400, true);
            return;
        }

        $estado = $es_reserva ? 'CONFIRMADA' : 'EN_CURSO';

        $codigo = 'H-'
            . date('ymd')
            . '-'
            . strtoupper(substr(md5(uniqid('', true)), 0, 4));

        /* RESERVA */
        DB::insert('srv_reserva', [

            'neg_id'            => $neg_id,
            'codigo'            => $codigo,
            'tipo_servicio'     => 'HOSPEDAJE',
            'cliente_id'        => $cliente_id,
            'fecha_inicio'      => $inicio,
            'fecha_fin'         => $fin,
            'fecha_inicio_real' => $es_reserva ? null : $now,
            'nro_personas'      => $personas,
            'estado'            => $estado,
            'origen'            => 'MOSTRADOR',
            'total'             => $monto,
            'observacion'       => $observacion !== '' ? $observacion : null,
            'usu_id_vendedor'   => $usu_id_vendedor,
            'fecha_creacion'    => $now

        ]);

        $reserva_id = DB::insertId();

        /* ITEM */
        DB::insert('srv_reserva_item', [

            'reserva_id'      => $reserva_id,
            'recurso_id'      => $recurso_id,
            'tarifa_id'       => $tarifa['tarifa_id'],
            'fecha_inicio'    => $inicio,
            'fecha_fin'       => $fin,
            'cantidad'        => 1,
            'precio_unitario' => $tarifa['precio'],
            'subtotal'        => $monto,
            'fecha_creacion'  => $now

        ]);

        $item_id = DB::insertId();

        /* HUESPEDES */
        DB::insert('srv_reserva_huesped', [

            'reserva_item_id' => $item_id,
            'cliente_id'      => $cliente_id,
            'es_titular'      => 1

        ]);

        foreach($huespedes as $hid){

            $hid = intval($hid);

            if($hid && $hid !== $cliente_id){

                DB::insertIgnore('srv_reserva_huesped', [

                    'reserva_item_id' => $item_id,
                    'cliente_id'      => $hid,
                    'es_titular'      => 0

                ]);

            }

        }

        /* ADELANTO */
        if($adelanto > 0){

            DB::insert('pos_pago', [

                'neg_id'     => $neg_id,
                'reserva_id' => $reserva_id,
                'concepto'   => 'ADELANTO',
                'tipo_pago'  => $tipo_pago,
                'monto'      => $adelanto,
                'usu_id'     => $usu_id_vendedor,
                'fecha'      => $now

            ]);

        }

        /* HABITACION */
        if(!$es_reserva){

            DB::update('srv_recurso', [

                'estado_operativo' => 'OCUPADO'

            ], "recurso_id=%i", $recurso_id);

        }

        hostal_tracking(
            $neg_id,
            $reserva_id,
            $es_reserva ? 'RESERVADA' : 'CHECK_IN',
            $usu_id_vendedor,
            'Hab. ' . $room['codigo']
        );

        DB::commit();

        Flight::json([
            'status'       => 'ok',
            'msg'          => $es_reserva
                ? 'Reserva registrada'
                : 'Check-in realizado',
            'reserva_id'   => $reserva_id,
            'codigo'       => $codigo,
            'estado'       => $estado,
            'fecha_inicio' => $inicio,
            'fecha_fin'    => $fin,
            'total'        => $monto
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   ESTADO DE CUENTA
========================================================== */
Flight::route('POST /HoC4/hostalCuenta', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id     = intval($d['neg_id'] ?? 0);
    $reserva_id = intval($d['reserva_id'] ?? 0);

    if(!$neg_id || !$reserva_id){
        hostal_fail('neg_id y reserva_id requeridos');
        return;
    }

    try {

        $now = date('Y-m-d H:i:s');

        $rs = DB::queryFirstRow("

            SELECT
                rs.reserva_id,
                rs.codigo,
                rs.estado,
                rs.cliente_id,
                rs.fecha_inicio,
                rs.fecha_fin,
                rs.fecha_inicio_real,
                rs.nro_personas,
                rs.observacion,

                ri.reserva_item_id,
                ri.recurso_id,
                ri.tarifa_id,
                ri.subtotal,

                r.codigo AS hab_codigo,
                r.nombre AS hab_nombre,
                r.subtipo AS hab_subtipo,

                c.nombres_apellidos AS cliente_nombre,
                c.dni AS cliente_dni,
                c.celular AS cliente_celular

            FROM srv_reserva rs

            INNER JOIN srv_reserva_item ri
                ON ri.reserva_id = rs.reserva_id
                AND ri.borrado_el IS NULL

            INNER JOIN srv_recurso r
                ON r.recurso_id = ri.recurso_id

            LEFT JOIN pos_cliente c
                ON c.cliente_id = rs.cliente_id

            WHERE rs.reserva_id = %i
            AND rs.neg_id = %i
            AND rs.borrado_el IS NULL

            LIMIT 1

        ", $reserva_id, $neg_id);

        if(!$rs){
            hostal_fail('Reserva no encontrada', 404);
            return;
        }

        $tarifa = $rs['tarifa_id']
            ? DB::queryFirstRow("SELECT * FROM srv_tarifa WHERE tarifa_id = %i", $rs['tarifa_id'])
            : null;

        $inicio_real = $rs['fecha_inicio_real'] ?: $rs['fecha_inicio'];
        $planificado = floatval($rs['subtotal']);

        if($rs['estado'] === 'EN_CURSO' && $tarifa){

            $calc = hostal_calcular_monto($tarifa, $inicio_real, $now);

        } else {

            $calc = [
                'unidades' => 1,
                'monto'    => $planificado
            ];

        }

        $hospedaje = max($calc['monto'], $planificado);

        $precio = $tarifa ? floatval($tarifa['precio']) : 0;

        $unidades_cobradas = $precio > 0
            ? (int) round($hospedaje / $precio)
            : $calc['unidades'];

        /* CONSUMOS */
        $consumos = DB::query("

            SELECT
                product_order_id,
                serial,
                total_fees,
                fecha_creacion

            FROM pos_product_order

            WHERE reserva_id = %i
            AND LEFT(serial, 3) = 'HC-'
            AND borrado_el IS NULL

            ORDER BY product_order_id ASC

        ", $reserva_id);

        $total_consumos = 0;

        foreach($consumos as &$c){

            $c['product_order_id'] = intval($c['product_order_id']);
            $c['total']            = floatval($c['total_fees']);
            $c['fecha']            = $c['fecha_creacion'];

            unset($c['total_fees'], $c['fecha_creacion']);

            $total_consumos += $c['total'];

            $c['detalles'] = DB::query("

                SELECT
                    product_name,
                    amount,
                    price_item

                FROM pos_product_order_detail

                WHERE product_order_id = %i
                AND borrado_el IS NULL

                ORDER BY product_order_detail_id ASC

            ", $c['product_order_id']);

            foreach($c['detalles'] as &$det){
                $det['amount']     = intval($det['amount']);
                $det['price_item'] = floatval($det['price_item']);
            }

        }

        /* PAGOS */
        $pagos = DB::query("

            SELECT
                pago_id,
                concepto,
                tipo_pago,
                monto,
                fecha

            FROM pos_pago

            WHERE reserva_id = %i
            AND borrado_el IS NULL

            ORDER BY pago_id ASC

        ", $reserva_id);

        foreach($pagos as &$p){
            $p['monto'] = floatval($p['monto']);
        }

        $pagado = hostal_pagado($reserva_id);

        $minutos = floor((time() - strtotime($inicio_real)) / 60);
        $restan  = floor((strtotime($rs['fecha_fin']) - time()) / 60);

        Flight::json([

            'status' => 'ok',
            'ahora'  => $now,

            'reserva' => [
                'reserva_id'        => intval($rs['reserva_id']),
                'codigo'            => $rs['codigo'],
                'estado'            => $rs['estado'],
                'fecha_inicio'      => $rs['fecha_inicio'],
                'fecha_fin'         => $rs['fecha_fin'],
                'fecha_inicio_real' => $rs['fecha_inicio_real'],
                'nro_personas'      => intval($rs['nro_personas']),
                'observacion'       => $rs['observacion']
            ],

            'habitacion' => [
                'recurso_id' => intval($rs['recurso_id']),
                'codigo'     => $rs['hab_codigo'],
                'nombre'     => $rs['hab_nombre'],
                'subtipo'    => $rs['hab_subtipo']
            ],

            'cliente' => [
                'cliente_id' => intval($rs['cliente_id']),
                'nombre'     => $rs['cliente_nombre'],
                'dni'        => $rs['cliente_dni'],
                'celular'    => $rs['cliente_celular']
            ],

            'hospedaje' => [
                'unidad'      => $tarifa ? $tarifa['unidad_cobro'] : 'HORA',
                'precio'      => $precio,
                'unidades'    => $unidades_cobradas,
                'monto'       => $hospedaje,
                'planificado' => $planificado
            ],

            'tiempo' => [
                'minutos'           => $minutos,
                'minutos_restantes' => $restan
            ],

            'consumos' => $consumos,

            'pagos' => $pagos,

            'totales' => [
                'hospedaje' => round($hospedaje, 2),
                'consumos'  => round($total_consumos, 2),
                'pagado'    => round($pagado, 2),
                'saldo'     => round($hospedaje + $total_consumos - $pagado, 2)
            ]

        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   CARGAR CONSUMO A LA HABITACION
========================================================== */
Flight::route('POST /HoK5/hostalConsumo', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor = intval($d['usu_id_vendedor'] ?? 0);
    $reserva_id      = intval($d['reserva_id'] ?? 0);
    $items           = is_array($d['items'] ?? null) ? $d['items'] : [];

    if(!$neg_id || !$usu_id_vendedor || !$reserva_id){
        hostal_fail('neg_id, usu_id_vendedor y reserva_id requeridos');
        return;
    }

    if(empty($items)){
        hostal_fail('Debe enviar productos');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $rs = DB::queryFirstRow("

            SELECT reserva_id, cliente_id, estado

            FROM srv_reserva

            WHERE reserva_id = %i
            AND neg_id = %i
            AND tipo_servicio = 'HOSPEDAJE'
            AND borrado_el IS NULL

            LIMIT 1

        ", $reserva_id, $neg_id);

        if(!$rs || $rs['estado'] !== 'EN_CURSO'){
            hostal_fail('La estadía no está en curso', 400, true);
            return;
        }

        /* TOTAL */
        $total = 0;

        foreach($items as $it){
            $total += floatval($it['precio'] ?? 0) * intval($it['cantidad'] ?? 0);
        }

        if($total <= 0){
            hostal_fail('Total inválido', 400, true);
            return;
        }

        $serial = 'HC-' . date('YmdHis') . '-' . rand(100, 999);

        DB::insert('pos_product_order', [

            'neg_id'          => $neg_id,
            'cliente_id'      => $rs['cliente_id'],
            'tipo_pago'       => 'POR_PAGAR',
            'modo_order'      => 'SERVICIO',
            'usu_id_vendedor' => $usu_id_vendedor,
            'reserva_id'      => $reserva_id,
            'total_fees'      => $total,
            'tax'             => 0,
            'serial'          => $serial,
            'fecha_creacion'  => $now,
            'fecha_modificacion' => $now,
            'borrado_el'      => null

        ]);

        $product_order_id = DB::insertId();

        foreach($items as $it){

            $product_id = intval($it['product_id'] ?? 0);
            $amount     = intval($it['cantidad'] ?? 0);
            $price      = floatval($it['precio'] ?? 0);

            if(!$product_id || $amount <= 0){
                continue;
            }

            $producto = DB::queryFirstRow("

                SELECT product_id, name

                FROM pos_product

                WHERE product_id = %i
                AND borrado_el IS NULL

                LIMIT 1

            ", $product_id);

            if(!$producto){
                hostal_fail('Producto no encontrado', 404, true);
                return;
            }

            /* STOCK */
            $inv = DB::queryFirstRow("

                SELECT stock_actual

                FROM pos_inventario

                WHERE product_id = %i

                LIMIT 1

            ", $product_id);

            if($inv && intval($inv['stock_actual']) < $amount){
                hostal_fail('Stock insuficiente: ' . $producto['name'], 400, true);
                return;
            }

            DB::insert('pos_product_order_detail', [

                'product_order_id' => $product_order_id,
                'product_id'       => $product_id,
                'product_name'     => $producto['name'],
                'amount'           => $amount,
                'price_item'       => $price,
                'origen_tabla'     => 'srv_reserva',
                'origen_id'        => $reserva_id,
                'fecha_creacion'   => $now,
                'fecha_modificacion' => $now,
                'borrado_el'       => null

            ]);

            if($inv){

                $nuevo = intval($inv['stock_actual']) - $amount;

                DB::insert('pos_inventario_movimiento', [

                    'product_id'       => $product_id,
                    'tipo'             => 'SALIDA',
                    'origen'           => 'VENTA',
                    'cantidad'         => $amount,
                    'precio_unitario'  => $price,
                    'fecha'            => $now,
                    'stock_resultante' => $nuevo,
                    'neg_id'           => $neg_id

                ]);

                DB::query("

                    UPDATE pos_inventario

                    SET stock_actual = stock_actual - %i

                    WHERE product_id = %i

                ", $amount, $product_id);

            }

        }

        /* DEUDA (queda cargado a la habitacion) */
        $deuda = deuda_movimiento(

            $product_order_id,
            $rs['cliente_id'],
            $neg_id,
            'DEUDA_INICIAL',
            0,
            'POR_PAGAR',
            'Consumo cargado a habitación'

        );

        if(empty($deuda['ok'])){
            hostal_fail('Error creando deuda: ' . $deuda['msg'], 500, true);
            return;
        }

        DB::commit();

        Flight::json([
            'status'           => 'ok',
            'msg'              => 'Consumo cargado a la habitación',
            'product_order_id' => $product_order_id,
            'total'            => $total
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   CHECK-OUT Y COBRO
========================================================== */
Flight::route('POST /HoO6/hostalCheckOut', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor = intval($d['usu_id_vendedor'] ?? 0);
    $reserva_id      = intval($d['reserva_id'] ?? 0);
    $tipo_pago       = strtoupper(trim($d['tipo_pago'] ?? 'EFECTIVO'));

    if(!$neg_id || !$usu_id_vendedor || !$reserva_id){
        hostal_fail('neg_id, usu_id_vendedor y reserva_id requeridos');
        return;
    }

    if(!in_array($tipo_pago, ['EFECTIVO','YAPE','PLIN','TRANFERENCIA'])){
        hostal_fail('tipo_pago inválido');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $rs = DB::queryFirstRow("

            SELECT
                rs.reserva_id,
                rs.estado,
                rs.cliente_id,
                rs.fecha_inicio,
                rs.fecha_inicio_real,

                ri.reserva_item_id,
                ri.recurso_id,
                ri.tarifa_id,
                ri.subtotal,

                r.codigo AS hab_codigo

            FROM srv_reserva rs

            INNER JOIN srv_reserva_item ri
                ON ri.reserva_id = rs.reserva_id
                AND ri.borrado_el IS NULL

            INNER JOIN srv_recurso r
                ON r.recurso_id = ri.recurso_id

            WHERE rs.reserva_id = %i
            AND rs.neg_id = %i
            AND rs.tipo_servicio = 'HOSPEDAJE'
            AND rs.borrado_el IS NULL

            LIMIT 1

            FOR UPDATE

        ", $reserva_id, $neg_id);

        if(!$rs || $rs['estado'] !== 'EN_CURSO'){
            hostal_fail('La estadía no está en curso', 400, true);
            return;
        }

        /* HOSPEDAJE FINAL */
        $tarifa = $rs['tarifa_id']
            ? DB::queryFirstRow("SELECT * FROM srv_tarifa WHERE tarifa_id = %i", $rs['tarifa_id'])
            : null;

        $inicio_real = $rs['fecha_inicio_real'] ?: $rs['fecha_inicio'];
        $planificado = floatval($rs['subtotal']);

        $calc = $tarifa
            ? hostal_calcular_monto($tarifa, $inicio_real, $now)
            : ['unidades' => 1, 'monto' => $planificado];

        $hospedaje = round(max($calc['monto'], $planificado), 2);

        $precio = $tarifa ? floatval($tarifa['precio']) : 0;

        $unidades = $precio > 0
            ? (int) round($hospedaje / $precio)
            : 1;

        $unidad_txt = ($tarifa && $tarifa['unidad_cobro'] === 'NOCHE')
            ? 'noche(s)'
            : 'hora(s)';

        /* CONSUMOS */
        $consumos = DB::query("

            SELECT product_order_id, total_fees

            FROM pos_product_order

            WHERE reserva_id = %i
            AND LEFT(serial, 3) = 'HC-'
            AND borrado_el IS NULL

        ", $reserva_id);

        $total_consumos = 0;

        foreach($consumos as $c){

            $total_consumos += floatval($c['total_fees']);

            $ultimo = DB::queryFirstRow("

                SELECT monto_restante

                FROM pos_por_pagar

                WHERE product_order_id = %i
                AND borrado_el IS NULL

                ORDER BY por_pagar_id DESC

                LIMIT 1

            ", $c['product_order_id']);

            if($ultimo && floatval($ultimo['monto_restante']) > 0){

                $mov = deuda_movimiento(

                    $c['product_order_id'],
                    $rs['cliente_id'],
                    $neg_id,
                    'PAGO',
                    floatval($ultimo['monto_restante']),
                    $tipo_pago,
                    'Cobro en check-out'

                );

                if(empty($mov['ok'])){
                    hostal_fail('Error cobrando consumo: ' . $mov['msg'], 500, true);
                    return;
                }

            }

        }

        /* SALDO */
        $pagado_prev = hostal_pagado($reserva_id);

        $saldo = round(
            $hospedaje + $total_consumos - $pagado_prev,
            2
        );

        /* ORDEN DE LA ESTADIA */
        $serial = 'HS-' . date('YmdHis') . '-' . rand(100, 999);

        DB::insert('pos_product_order', [

            'neg_id'          => $neg_id,
            'cliente_id'      => $rs['cliente_id'],
            'tipo_pago'       => $tipo_pago,
            'modo_order'      => 'SERVICIO',
            'usu_id_vendedor' => $usu_id_vendedor,
            'reserva_id'      => $reserva_id,
            'fecha_inicio'    => $inicio_real,
            'fecha_fin'       => $now,
            'total_fees'      => $hospedaje,
            'tax'             => 0,
            'serial'          => $serial,
            'fecha_creacion'  => $now,
            'fecha_modificacion' => $now,
            'borrado_el'      => null

        ]);

        $product_order_id = DB::insertId();

        DB::insert('pos_product_order_detail', [

            'product_order_id' => $product_order_id,
            'product_id'       => null,
            'product_name'     => 'Hospedaje hab. ' . $rs['hab_codigo'] . ' (' . $unidades . ' ' . $unidad_txt . ')',
            'amount'           => 1,
            'price_item'       => $hospedaje,
            'origen_tabla'     => 'srv_reserva',
            'origen_id'        => $reserva_id,
            'fecha_creacion'   => $now,
            'fecha_modificacion' => $now,
            'borrado_el'       => null

        ]);

        /* PAGO DEL SALDO / DEVOLUCION */
        if($saldo > 0){

            DB::insert('pos_pago', [

                'neg_id'           => $neg_id,
                'product_order_id' => $product_order_id,
                'reserva_id'       => $reserva_id,
                'concepto'         => 'SALDO',
                'tipo_pago'        => $tipo_pago,
                'monto'            => $saldo,
                'usu_id'           => $usu_id_vendedor,
                'fecha'            => $now

            ]);

        } elseif($saldo < 0){

            DB::insert('pos_pago', [

                'neg_id'           => $neg_id,
                'product_order_id' => $product_order_id,
                'reserva_id'       => $reserva_id,
                'concepto'         => 'DEVOLUCION',
                'tipo_pago'        => 'EFECTIVO',
                'monto'            => abs($saldo),
                'usu_id'           => $usu_id_vendedor,
                'fecha'            => $now

            ]);

        }

        /* CIERRE */
        DB::update('srv_reserva_item', [

            'fecha_fin'       => $now,
            'precio_unitario' => $precio,
            'subtotal'        => $hospedaje

        ], "reserva_item_id=%i", $rs['reserva_item_id']);

        DB::update('srv_reserva', [

            'estado'          => 'FINALIZADA',
            'fecha_fin'       => $now,
            'fecha_fin_real'  => $now,
            'total'           => $hospedaje + $total_consumos

        ], "reserva_id=%i", $reserva_id);

        DB::update('srv_recurso', [

            'estado_operativo' => 'LIMPIEZA'

        ], "recurso_id=%i", $rs['recurso_id']);

        hostal_tracking($neg_id, $reserva_id, 'CHECK_OUT', $usu_id_vendedor, 'Total S/ ' . number_format($hospedaje + $total_consumos, 2));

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
            'msg'              => 'Check-out realizado',
            'product_order_id' => $product_order_id,
            'hospedaje'        => $hospedaje,
            'consumos'         => $total_consumos,
            'cobrado'          => $saldo,
            'url_pdf'          => $url_pdf
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   CAMBIAR ESTADO DE HABITACION
   (limpieza -> disponible, mantenimiento, etc.)
========================================================== */
Flight::route('POST /HoE7/hostalEstadoHabitacion', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id     = intval($d['neg_id'] ?? 0);
    $recurso_id = intval($d['recurso_id'] ?? 0);
    $estado     = strtoupper(trim($d['estado'] ?? ''));

    if(!$neg_id || !$recurso_id){
        hostal_fail('neg_id y recurso_id requeridos');
        return;
    }

    if(!in_array($estado, ['DISPONIBLE','LIMPIEZA','MANTENIMIENTO','FUERA_SERVICIO'])){
        hostal_fail('Estado inválido');
        return;
    }

    try {

        $enCurso = DB::queryFirstField("

            SELECT COUNT(*)

            FROM srv_reserva_item ri

            INNER JOIN srv_reserva rs
                ON rs.reserva_id = ri.reserva_id

            WHERE ri.recurso_id = %i
            AND ri.borrado_el IS NULL
            AND rs.borrado_el IS NULL
            AND rs.estado = 'EN_CURSO'

        ", $recurso_id);

        if(intval($enCurso) > 0){
            hostal_fail('La habitación tiene una estadía en curso');
            return;
        }

        DB::update('srv_recurso', [

            'estado_operativo' => $estado

        ], "recurso_id=%i AND neg_id=%i", $recurso_id, $neg_id);

        Flight::json([
            'status' => 'ok',
            'msg'    => 'Estado actualizado',
            'estado' => $estado
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   ANULAR ESTADIA / RESERVA
========================================================== */
Flight::route('POST /HoA8/hostalAnular', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(
        Flight::request()->getBody(),
        true
    ) ?: [];

    firma(
        trim($d['xin'] ?? ''),
        trim($d['yuan'] ?? '')
    );

    $neg_id           = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor  = intval($d['usu_id_vendedor'] ?? 0);
    $reserva_id       = intval($d['reserva_id'] ?? 0);
    $motivo           = trim($d['motivo'] ?? '');
    $devolver         = !empty($d['devolver_adelanto']);

    if(!$neg_id || !$reserva_id){
        hostal_fail('neg_id y reserva_id requeridos');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $rs = DB::queryFirstRow("

            SELECT
                rs.reserva_id,
                rs.estado,
                ri.recurso_id

            FROM srv_reserva rs

            INNER JOIN srv_reserva_item ri
                ON ri.reserva_id = rs.reserva_id
                AND ri.borrado_el IS NULL

            WHERE rs.reserva_id = %i
            AND rs.neg_id = %i
            AND rs.borrado_el IS NULL

            LIMIT 1

            FOR UPDATE

        ", $reserva_id, $neg_id);

        if(!$rs || !in_array($rs['estado'], ['PENDIENTE','CONFIRMADA','EN_CURSO'])){
            hostal_fail('La reserva no se puede anular', 400, true);
            return;
        }

        $consumos = DB::queryFirstField("

            SELECT COUNT(*)

            FROM pos_product_order

            WHERE reserva_id = %i
            AND LEFT(serial, 3) = 'HC-'
            AND borrado_el IS NULL

        ", $reserva_id);

        if(intval($consumos) > 0){
            hostal_fail('Tiene consumos cargados: cóbrelos con el check-out', 400, true);
            return;
        }

        DB::update('srv_reserva', [

            'estado'      => 'CANCELADA',
            'observacion' => $motivo !== '' ? $motivo : null

        ], "reserva_id=%i", $reserva_id);

        if($rs['estado'] === 'EN_CURSO'){

            DB::update('srv_recurso', [

                'estado_operativo' => 'DISPONIBLE'

            ], "recurso_id=%i", $rs['recurso_id']);

        }

        $pagado = hostal_pagado($reserva_id);

        if($devolver && $pagado > 0){

            DB::insert('pos_pago', [

                'neg_id'     => $neg_id,
                'reserva_id' => $reserva_id,
                'concepto'   => 'DEVOLUCION',
                'tipo_pago'  => 'EFECTIVO',
                'monto'      => $pagado,
                'usu_id'     => $usu_id_vendedor ?: null,
                'fecha'      => $now

            ]);

        }

        hostal_tracking($neg_id, $reserva_id, 'ANULADA', $usu_id_vendedor, $motivo);

        DB::commit();

        Flight::json([
            'status' => 'ok',
            'msg'    => 'Estadía anulada'
        ]);

    } catch(Exception $e){

        hostal_fail($e->getMessage(), 500, true);

    }

}); 
