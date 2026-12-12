<?php
/* ==========================================================
   CANCHAS DEPORTIVAS
   Tablas: srv_recurso (CANCHA), srv_tarifa (HORA con franjas),
           srv_reserva (CANCHA), srv_reserva_item, srv_tracking,
           pos_pago, pos_product_order (+detail)
   Serial de cobro: 'CA-...'
   Horario de atencion de cada cancha: srv_recurso.atributos_json
       {"apertura":8,"cierre":23}   (horas enteras, cierre hasta 24)
========================================================== */

function canchas_fail($msg, $code = 400, $rollback = false){

    if($rollback){
        DB::rollback();
    }

    Flight::json([
        'status' => 'error',
        'msg'    => $msg
    ], $code);

}

function canchas_body(){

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

/* 'HH:MM:SS' -> segundos */
function canchas_seg($t){

    $p = explode(':', (string)$t);

    return intval($p[0]) * 3600
        + intval($p[1] ?? 0) * 60
        + intval($p[2] ?? 0);

}

/* 'HH:MM:SS' -> hora entera (23:59:59 = 24) */
function canchas_hora($t){

    $s = canchas_seg($t);

    return $s >= 86399 ? 24 : (int) floor($s / 3600);

}

function canchas_hora_sql($h){

    $h = intval($h);

    return $h >= 24 ? '23:59:59' : str_pad($h, 2, '0', STR_PAD_LEFT) . ':00:00';

}

function canchas_dias_label($s){

    $s = trim((string)$s);

    if($s === '1,2,3,4,5') return 'SEMANA';
    if($s === '6,7')       return 'FINDE';

    return 'TODOS';

}

function canchas_dias_sql($label){

    if($label === 'SEMANA') return '1,2,3,4,5';
    if($label === 'FINDE')  return '6,7';

    return null;

}

/* Horario de atencion */
function canchas_cfg($atributos_json){

    $a = !empty($atributos_json)
        ? (json_decode($atributos_json, true) ?: [])
        : [];

    $ap = isset($a['apertura']) ? intval($a['apertura']) : 8;
    $ci = isset($a['cierre'])   ? intval($a['cierre'])   : 23;

    $ap = max(0, min(23, $ap));
    $ci = max($ap + 1, min(24, $ci));

    return ['apertura' => $ap, 'cierre' => $ci];

}

/* ======================================
   TARIFAS VIGENTES DEL NEGOCIO
====================================== */
function canchas_tarifas($neg_id){

    return DB::query("

        SELECT
            tarifa_id,
            recurso_id,
            subtipo,
            nombre,
            precio,
            dias_semana,
            hora_desde,
            hora_hasta,
            prioridad

        FROM srv_tarifa

        WHERE neg_id = %i
        AND tipo_recurso = 'CANCHA'
        AND unidad_cobro = 'HORA'
        AND is_activo = 1
        AND borrado_el IS NULL
        AND (vigente_desde IS NULL OR vigente_desde <= CURDATE())
        AND (vigente_hasta IS NULL OR vigente_hasta >= CURDATE())

        ORDER BY prioridad ASC, tarifa_id ASC

    ", $neg_id);

}

/* ======================================
   TARIFA DE UNA HORA CONCRETA
   Gana: tarifa propia de la cancha > generica,
         y luego mayor prioridad.
====================================== */
function canchas_precio($tarifas, $recurso_id, $subtipo, $ts){

    $dow = intval(date('N', $ts));

    $seg = intval(date('G', $ts)) * 3600
        + intval(date('i', $ts)) * 60;

    $mejor = null;

    foreach($tarifas as $t){

        $propia = $t['recurso_id'] !== null
            && intval($t['recurso_id']) === intval($recurso_id);

        $generica = $t['recurso_id'] === null
            && ($t['subtipo'] === null || $t['subtipo'] === '' || $t['subtipo'] === $subtipo);

        if(!$propia && !$generica){
            continue;
        }

        $dias = trim((string)$t['dias_semana']);

        if($dias !== ''){

            $lista = array_map('intval', explode(',', $dias));

            if(!in_array($dow, $lista)){
                continue;
            }

        }

        if($t['hora_desde'] !== null){

            $desde = canchas_seg($t['hora_desde']);

            $hasta = $t['hora_hasta'] !== null
                ? canchas_seg($t['hora_hasta'])
                : 86400;

            if($seg < $desde || $seg >= $hasta){
                continue;
            }

        }

        $rank = ($propia ? 1000 : 0) + intval($t['prioridad']);

        if($mejor === null || $rank > $mejor['rank']){

            $mejor = [
                'rank' => $rank,
                't'    => $t
            ];

        }

    }

    return $mejor ? $mejor['t'] : null;

}

/* ======================================
   CHOQUE DE HORARIOS
====================================== */
function canchas_conflicto($recurso_id, $inicio, $fin, $excluir = 0){

    $n = DB::queryFirstField("

        SELECT COUNT(*)

        FROM srv_reserva_item ri

        INNER JOIN srv_reserva rs
            ON rs.reserva_id = ri.reserva_id

        WHERE ri.recurso_id = %i
        AND ri.borrado_el IS NULL
        AND rs.borrado_el IS NULL
        AND rs.estado IN ('CONFIRMADA','EN_CURSO','FINALIZADA')
        AND rs.reserva_id <> %i
        AND ri.fecha_inicio < %s
        AND ri.fecha_fin > %s

    ", $recurso_id, $excluir, $fin, $inicio);

    return intval($n) > 0;

}

function canchas_pagado($reserva_id){

    return floatval(DB::queryFirstField("

        SELECT IFNULL(
            SUM(IF(concepto = 'DEVOLUCION', -monto, monto)),
            0
        )

        FROM pos_pago

        WHERE reserva_id = %i
        AND borrado_el IS NULL

    ", $reserva_id));

}

function canchas_tracking($neg_id, $reserva_id, $estado, $usu_id, $nota = null){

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
   GRILLA DEL DIA
========================================================== */
Flight::route('POST /CaG1/canchasGrilla', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id = intval($d['neg_id'] ?? 0);
    $fecha  = trim($d['fecha'] ?? date('Y-m-d'));

    if(!$neg_id){
        canchas_fail('neg_id requerido');
        return;
    }

    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)){
        canchas_fail('Fecha inválida');
        return;
    }

    try {

        $now_ts  = time();
        $dia_ini = $fecha . ' 00:00:00';
        $dia_fin = date('Y-m-d H:i:s', strtotime($fecha . ' +1 day'));

        $canchas = DB::query("

            SELECT
                recurso_id,
                codigo,
                nombre,
                subtipo,
                estado_operativo,
                atributos_json

            FROM srv_recurso

            WHERE neg_id = %i
            AND tipo = 'CANCHA'
            AND is_activo = 1
            AND borrado_el IS NULL

            ORDER BY LENGTH(codigo) ASC, codigo ASC

        ", $neg_id);

        $tarifas = canchas_tarifas($neg_id);

        /* RESERVAS DEL DIA */
        $items = DB::query("

            SELECT

                ri.recurso_id,
                ri.fecha_inicio,
                ri.fecha_fin,
                ri.subtotal,

                rs.reserva_id,
                rs.estado,
                rs.observacion,

                c.nombres_apellidos AS cliente_nombre,

                (
                    SELECT IFNULL(
                        SUM(IF(p.concepto = 'DEVOLUCION', -p.monto, p.monto)),
                        0
                    )
                    FROM pos_pago p
                    WHERE p.reserva_id = rs.reserva_id
                    AND p.borrado_el IS NULL
                ) AS pagado

            FROM srv_reserva_item ri

            INNER JOIN srv_reserva rs
                ON rs.reserva_id = ri.reserva_id

            LEFT JOIN pos_cliente c
                ON c.cliente_id = rs.cliente_id

            WHERE rs.neg_id = %i
            AND rs.tipo_servicio = 'CANCHA'
            AND rs.borrado_el IS NULL
            AND ri.borrado_el IS NULL
            AND rs.estado IN ('CONFIRMADA','EN_CURSO','FINALIZADA')
            AND ri.fecha_inicio < %s
            AND ri.fecha_fin > %s

        ", $neg_id, $dia_fin, $dia_ini);

        $porCancha = [];

        $resumen = [
            'reservas'  => 0,
            'horas'     => 0,
            'total'     => 0,
            'por_cobrar'=> 0
        ];

        foreach($items as $it){

            $porCancha[intval($it['recurso_id'])][] = $it;

            $horas = (strtotime($it['fecha_fin']) - strtotime($it['fecha_inicio'])) / 3600;

            $resumen['reservas']++;
            $resumen['horas']  += $horas;
            $resumen['total']  += floatval($it['subtotal']);

            if($it['estado'] !== 'FINALIZADA'){

                $resumen['por_cobrar'] += max(
                    0,
                    floatval($it['subtotal']) - floatval($it['pagado'])
                );

            }

        }

        foreach($canchas as &$c){

            $rid = intval($c['recurso_id']);

            $c['recurso_id'] = $rid;

            $cfg = canchas_cfg($c['atributos_json']);

            $c['apertura'] = $cfg['apertura'];
            $c['cierre']   = $cfg['cierre'];

            unset($c['atributos_json']);

            /* FRANJAS PROPIAS (para editar) */
            $c['tarifas'] = [];

            foreach($tarifas as $t){

                if($t['recurso_id'] !== null && intval($t['recurso_id']) === $rid){

                    $c['tarifas'][] = [

                        'tarifa_id' => intval($t['tarifa_id']),
                        'nombre'    => $t['nombre'],
                        'desde'     => $t['hora_desde'] !== null ? canchas_hora($t['hora_desde']) : 0,
                        'hasta'     => $t['hora_hasta'] !== null ? canchas_hora($t['hora_hasta']) : 24,
                        'dias'      => canchas_dias_label($t['dias_semana']),
                        'precio'    => floatval($t['precio'])

                    ];

                }

            }

            /* SLOTS */
            $its = $porCancha[$rid] ?? [];

            $c['slots'] = [];

            for($h = $cfg['apertura']; $h < $cfg['cierre']; $h++){

                $s_ts = strtotime($fecha . ' ' . str_pad($h, 2, '0', STR_PAD_LEFT) . ':00:00');
                $e_ts = $s_ts + 3600;

                $t = canchas_precio($tarifas, $rid, $c['subtipo'], $s_ts);

                $reserva = null;

                foreach($its as $it){

                    if(
                        strtotime($it['fecha_inicio']) < $e_ts
                        &&
                        strtotime($it['fecha_fin']) > $s_ts
                    ){

                        $reserva = [

                            'reserva_id'     => intval($it['reserva_id']),
                            'estado'         => $it['estado'],
                            'cliente_nombre' => $it['cliente_nombre'],
                            'observacion'    => $it['observacion'],
                            'total'          => floatval($it['subtotal']),
                            'pagado'         => floatval($it['pagado']),
                            'fecha_inicio'   => $it['fecha_inicio'],
                            'fecha_fin'      => $it['fecha_fin']

                        ];

                        break;

                    }

                }

                $c['slots'][] = [

                    'hora'    => $h,
                    'precio'  => $t ? floatval($t['precio']) : null,
                    'pasado'  => $e_ts <= $now_ts,
                    'reserva' => $reserva

                ];

            }

        }

        $resumen['total']      = round($resumen['total'], 2);
        $resumen['por_cobrar'] = round($resumen['por_cobrar'], 2);
        $resumen['horas']      = round($resumen['horas'], 1);

        Flight::json([
            'status'  => 'ok',
            'fecha'   => $fecha,
            'ahora'   => date('Y-m-d H:i:s', $now_ts),
            'resumen' => $resumen,
            'data'    => $canchas
        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   CREAR / EDITAR / ELIMINAR CANCHA (con sus franjas)
========================================================== */
Flight::route('POST /CaS2/canchasGuardar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id     = intval($d['neg_id'] ?? 0);
    $recurso_id = intval($d['recurso_id'] ?? 0);
    $codigo     = trim($d['codigo'] ?? '');
    $nombre     = trim($d['nombre'] ?? '');
    $subtipo    = strtoupper(trim($d['subtipo'] ?? ''));
    $apertura   = intval($d['apertura'] ?? 8);
    $cierre     = intval($d['cierre'] ?? 23);
    $estado     = strtoupper(trim($d['estado'] ?? 'DISPONIBLE'));
    $franjas    = is_array($d['tarifas'] ?? null) ? $d['tarifas'] : [];
    $eliminar   = !empty($d['eliminar']);

    if(!$neg_id){
        canchas_fail('neg_id requerido');
        return;
    }

    if(!in_array($estado, ['DISPONIBLE','MANTENIMIENTO'])){
        $estado = 'DISPONIBLE';
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        /* ======================================
           ELIMINAR
        ====================================== */
        if($eliminar){

            if(!$recurso_id){
                canchas_fail('recurso_id requerido', 400, true);
                return;
            }

            $c = DB::queryFirstRow("

                SELECT recurso_id, codigo

                FROM srv_recurso

                WHERE recurso_id = %i
                AND neg_id = %i
                AND borrado_el IS NULL

                LIMIT 1

            ", $recurso_id, $neg_id);

            if(!$c){
                canchas_fail('Cancha no encontrada', 404, true);
                return;
            }

            $futuras = DB::queryFirstField("

                SELECT COUNT(*)

                FROM srv_reserva_item ri

                INNER JOIN srv_reserva rs
                    ON rs.reserva_id = ri.reserva_id

                WHERE ri.recurso_id = %i
                AND ri.borrado_el IS NULL
                AND rs.borrado_el IS NULL
                AND rs.estado IN ('CONFIRMADA','EN_CURSO')
                AND ri.fecha_fin > %s

            ", $recurso_id, $now);

            if(intval($futuras) > 0){
                canchas_fail('La cancha tiene reservas pendientes', 400, true);
                return;
            }

            DB::update('srv_recurso', [

                'codigo'     => $c['codigo'] . '~' . $recurso_id,
                'is_activo'  => 0,
                'borrado_el' => $now

            ], "recurso_id=%i", $recurso_id);

            DB::update('srv_tarifa', [

                'is_activo' => 0

            ], "recurso_id=%i", $recurso_id);

            DB::commit();

            Flight::json(['status' => 'ok', 'msg' => 'Cancha eliminada']);

            return;

        }

        /* ======================================
           VALIDAR
        ====================================== */
        if($codigo === ''){
            canchas_fail('Ingrese el código de la cancha', 400, true);
            return;
        }

        if($nombre === ''){
            $nombre = 'Cancha ' . $codigo;
        }

        $apertura = max(0, min(23, $apertura));
        $cierre   = max($apertura + 1, min(24, $cierre));

        /* FRANJAS */
        $limpias = [];

        foreach($franjas as $f){

            $precio = floatval($f['precio'] ?? 0);

            if($precio <= 0){
                continue;
            }

            $desde = max(0, min(23, intval($f['desde'] ?? 0)));
            $hasta = max($desde + 1, min(24, intval($f['hasta'] ?? 24)));

            $limpias[] = [

                'tarifa_id' => intval($f['tarifa_id'] ?? 0),
                'nombre'    => trim($f['nombre'] ?? '') !== '' ? trim($f['nombre']) : 'Tarifa',
                'desde'     => $desde,
                'hasta'     => $hasta,
                'dias'      => canchas_dias_sql($f['dias'] ?? 'TODOS'),
                'precio'    => $precio

            ];

        }

        if(empty($limpias)){
            canchas_fail('Defina al menos una franja con precio', 400, true);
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
            canchas_fail('Ya existe una cancha con ese código', 400, true);
            return;
        }

        $atributos = json_encode([

            'apertura' => $apertura,
            'cierre'   => $cierre

        ]);

        /* ======================================
           INSERT / UPDATE
        ====================================== */
        if($recurso_id){

            DB::update('srv_recurso', [

                'codigo'           => $codigo,
                'nombre'           => $nombre,
                'subtipo'          => $subtipo,
                'estado_operativo' => $estado,
                'atributos_json'   => $atributos

            ], "recurso_id=%i AND neg_id=%i", $recurso_id, $neg_id);

        } else {

            DB::insert('srv_recurso', [

                'neg_id'           => $neg_id,
                'tipo'             => 'CANCHA',
                'codigo'           => $codigo,
                'nombre'           => $nombre,
                'subtipo'          => $subtipo,
                'capacidad'        => 1,
                'estado_operativo' => $estado,
                'atributos_json'   => $atributos,
                'is_activo'        => 1,
                'fecha_creacion'   => $now

            ]);

            $recurso_id = DB::insertId();

        }

        /* ======================================
           SINCRONIZAR FRANJAS
        ====================================== */
        $existentes = DB::query("

            SELECT tarifa_id

            FROM srv_tarifa

            WHERE recurso_id = %i
            AND tipo_recurso = 'CANCHA'
            AND unidad_cobro = 'HORA'
            AND is_activo = 1
            AND borrado_el IS NULL

        ", $recurso_id);

        $ids_existentes = array_map(function($x){
            return intval($x['tarifa_id']);
        }, $existentes);

        $conservar = [];

        foreach($limpias as $i => $f){

            $data = [

                'nombre'             => $f['nombre'],
                'subtipo'            => $subtipo !== '' ? $subtipo : null,
                'unidad_cobro'       => 'HORA',
                'duracion_min'       => 60,
                'minutos_tolerancia' => 0,
                'minimo_unidades'    => 1,
                'precio'             => $f['precio'],
                'dias_semana'        => $f['dias'],
                'hora_desde'         => canchas_hora_sql($f['desde']),
                'hora_hasta'         => canchas_hora_sql($f['hasta']),
                'prioridad'          => $i,
                'is_activo'          => 1

            ];

            if($f['tarifa_id'] && in_array($f['tarifa_id'], $ids_existentes)){

                DB::update('srv_tarifa', $data, "tarifa_id=%i", $f['tarifa_id']);

                $conservar[] = $f['tarifa_id'];

            } else {

                $data['neg_id']         = $neg_id;
                $data['recurso_id']     = $recurso_id;
                $data['tipo_recurso']   = 'CANCHA';
                $data['fecha_creacion'] = $now;

                DB::insert('srv_tarifa', $data);

                $conservar[] = DB::insertId();

            }

        }

        foreach($ids_existentes as $tid){

            if(!in_array($tid, $conservar)){

                DB::update('srv_tarifa', [

                    'is_activo'  => 0,
                    'borrado_el' => $now

                ], "tarifa_id=%i", $tid);

            }

        }

        DB::commit();

        Flight::json([
            'status'     => 'ok',
            'msg'        => 'Cancha guardada',
            'recurso_id' => $recurso_id
        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   RESERVAR (con repeticion semanal opcional)
========================================================== */
Flight::route('POST /CaR3/canchasReservar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor = intval($d['usu_id_vendedor'] ?? 0);
    $recurso_id      = intval($d['recurso_id'] ?? 0);
    $cliente_id      = intval($d['cliente_id'] ?? 0);
    $horas           = min(6, max(1, intval($d['horas'] ?? 1)));
    $repetir         = min(12, max(1, intval($d['repetir_semanas'] ?? 1)));
    $adelanto        = max(0, floatval($d['adelanto'] ?? 0));
    $tipo_pago       = strtoupper(trim($d['tipo_pago'] ?? 'EFECTIVO'));
    $observacion     = trim($d['observacion'] ?? '');
    $ts0             = strtotime($d['fecha_inicio'] ?? '');

    if(!$neg_id || !$usu_id_vendedor || !$recurso_id){
        canchas_fail('neg_id, usu_id_vendedor y recurso_id requeridos');
        return;
    }

    if(!$cliente_id){
        canchas_fail('Seleccione un cliente');
        return;
    }

    if(!$ts0 || date('i', $ts0) !== '00'){
        canchas_fail('La hora de inicio debe ser una hora exacta');
        return;
    }

    if(!in_array($tipo_pago, ['EFECTIVO','YAPE','PLIN','TRANFERENCIA'])){
        canchas_fail('tipo_pago inválido');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        /* CANCHA (bloqueada) */
        $cancha = DB::queryFirstRow("

            SELECT
                recurso_id,
                codigo,
                subtipo,
                estado_operativo,
                atributos_json

            FROM srv_recurso

            WHERE recurso_id = %i
            AND neg_id = %i
            AND tipo = 'CANCHA'
            AND is_activo = 1
            AND borrado_el IS NULL

            FOR UPDATE

        ", $recurso_id, $neg_id);

        if(!$cancha){
            canchas_fail('Cancha no encontrada', 404, true);
            return;
        }

        if($cancha['estado_operativo'] !== 'DISPONIBLE'){
            canchas_fail('La cancha no está disponible (' . $cancha['estado_operativo'] . ')', 400, true);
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
            canchas_fail('Cliente no encontrado', 404, true);
            return;
        }

        $cfg     = canchas_cfg($cancha['atributos_json']);
        $tarifas = canchas_tarifas($neg_id);

        $creados  = 0;
        $omitidos = [];
        $ids      = [];
        $primera_codigo = null;

        for($i = 0; $i < $repetir; $i++){

            $ts     = strtotime('+' . $i . ' week', $ts0);
            $fin_ts = $ts + $horas * 3600;

            $inicio = date('Y-m-d H:i:s', $ts);
            $fin    = date('Y-m-d H:i:s', $fin_ts);

            $etiqueta = date('d/m H:i', $ts);

            /* VALIDACIONES DE ESTA FECHA */
            $error = null;

            $ini_h = intval(date('G', $ts));

            if(date('Y-m-d', $fin_ts - 1) !== date('Y-m-d', $ts)){

                $error = 'cruza la medianoche';

            } elseif($ini_h < $cfg['apertura'] || ($ini_h + $horas) > $cfg['cierre']){

                $error = 'fuera del horario (' . $cfg['apertura'] . ':00 a ' . $cfg['cierre'] . ':00)';

            } elseif($fin_ts <= time()){

                $error = 'el horario ya pasó';

            }

            /* PRECIO HORA POR HORA */
            $total = 0;
            $tarifa_id = null;

            if($error === null){

                for($k = 0; $k < $horas; $k++){

                    $t = canchas_precio($tarifas, $recurso_id, $cancha['subtipo'], $ts + $k * 3600);

                    if(!$t){

                        $error = 'sin tarifa a las ' . date('H:i', $ts + $k * 3600);

                        break;

                    }

                    if($tarifa_id === null){
                        $tarifa_id = intval($t['tarifa_id']);
                    }

                    $total += floatval($t['precio']);

                }

            }

            if($error === null && canchas_conflicto($recurso_id, $inicio, $fin)){
                $error = 'horario ocupado';
            }

            if($error !== null){

                if($i === 0){
                    canchas_fail('No se puede reservar: ' . $error, 400, true);
                    return;
                }

                $omitidos[] = $etiqueta . ' (' . $error . ')';

                continue;

            }

            $total = round($total, 2);

            $pago = 0;

            if($creados === 0 && $adelanto > 0){

                if($adelanto > $total){
                    canchas_fail('El adelanto supera el total (S/ ' . number_format($total, 2) . ')', 400, true);
                    return;
                }

                $pago = $adelanto;

            }

            $codigo = 'C-'
                . date('ymd', $ts)
                . '-'
                . strtoupper(substr(md5(uniqid('', true)), 0, 4));

            DB::insert('srv_reserva', [

                'neg_id'          => $neg_id,
                'codigo'          => $codigo,
                'tipo_servicio'   => 'CANCHA',
                'cliente_id'      => $cliente_id,
                'fecha_inicio'    => $inicio,
                'fecha_fin'       => $fin,
                'nro_personas'    => 1,
                'estado'          => 'CONFIRMADA',
                'origen'          => 'MOSTRADOR',
                'total'           => $total,
                'observacion'     => $observacion !== '' ? $observacion : null,
                'usu_id_vendedor' => $usu_id_vendedor,
                'fecha_creacion'  => $now

            ]);

            $reserva_id = DB::insertId();

            DB::insert('srv_reserva_item', [

                'reserva_id'      => $reserva_id,
                'recurso_id'      => $recurso_id,
                'tarifa_id'       => $tarifa_id,
                'fecha_inicio'    => $inicio,
                'fecha_fin'       => $fin,
                'cantidad'        => 1,
                'precio_unitario' => round($total / $horas, 2),
                'subtotal'        => $total,
                'fecha_creacion'  => $now

            ]);

            if($pago > 0){

                DB::insert('pos_pago', [

                    'neg_id'     => $neg_id,
                    'reserva_id' => $reserva_id,
                    'concepto'   => 'ADELANTO',
                    'tipo_pago'  => $tipo_pago,
                    'monto'      => $pago,
                    'usu_id'     => $usu_id_vendedor,
                    'fecha'      => $now

                ]);

            }

            canchas_tracking($neg_id, $reserva_id, 'RESERVADA', $usu_id_vendedor, 'Cancha ' . $cancha['codigo']);

            if($primera_codigo === null){
                $primera_codigo = $codigo;
            }

            $creados++;
            $ids[] = $reserva_id;

        }

        DB::commit();

        Flight::json([
            'status'     => 'ok',
            'msg'        => $creados . ' reserva(s) registrada(s)'
                . (count($omitidos) ? ' · omitidas: ' . implode(', ', $omitidos) : ''),
            'creados'    => $creados,
            'omitidos'   => $omitidos,
            'ids'        => $ids,
            'codigo'     => $primera_codigo
        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   DETALLE DE UNA RESERVA
========================================================== */
Flight::route('POST /CaD4/canchasDetalle', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id     = intval($d['neg_id'] ?? 0);
    $reserva_id = intval($d['reserva_id'] ?? 0);

    if(!$neg_id || !$reserva_id){
        canchas_fail('neg_id y reserva_id requeridos');
        return;
    }

    try {

        $rs = DB::queryFirstRow("

            SELECT

                rs.reserva_id,
                rs.codigo,
                rs.estado,
                rs.fecha_inicio,
                rs.fecha_fin,
                rs.fecha_inicio_real,
                rs.fecha_fin_real,
                rs.observacion,
                rs.total,

                ri.subtotal,

                r.recurso_id,
                r.codigo AS cancha_codigo,
                r.nombre AS cancha_nombre,
                r.subtipo AS cancha_subtipo,

                c.cliente_id,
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
            AND rs.tipo_servicio = 'CANCHA'
            AND rs.borrado_el IS NULL

            LIMIT 1

        ", $reserva_id, $neg_id);

        if(!$rs){
            canchas_fail('Reserva no encontrada', 404);
            return;
        }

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

        $total  = floatval($rs['subtotal']);
        $pagado = canchas_pagado($reserva_id);

        $horas = (strtotime($rs['fecha_fin']) - strtotime($rs['fecha_inicio'])) / 3600;

        Flight::json([

            'status' => 'ok',

            'reserva' => [
                'reserva_id'        => intval($rs['reserva_id']),
                'codigo'            => $rs['codigo'],
                'estado'            => $rs['estado'],
                'fecha_inicio'      => $rs['fecha_inicio'],
                'fecha_fin'         => $rs['fecha_fin'],
                'fecha_inicio_real' => $rs['fecha_inicio_real'],
                'fecha_fin_real'    => $rs['fecha_fin_real'],
                'observacion'       => $rs['observacion'],
                'horas'             => $horas
            ],

            'cancha' => [
                'recurso_id' => intval($rs['recurso_id']),
                'codigo'     => $rs['cancha_codigo'],
                'nombre'     => $rs['cancha_nombre'],
                'subtipo'    => $rs['cancha_subtipo']
            ],

            'cliente' => [
                'cliente_id' => intval($rs['cliente_id']),
                'nombre'     => $rs['cliente_nombre'],
                'dni'        => $rs['cliente_dni'],
                'celular'    => $rs['cliente_celular']
            ],

            'pagos' => $pagos,

            'totales' => [
                'total'  => round($total, 2),
                'pagado' => round($pagado, 2),
                'saldo'  => round($total - $pagado, 2)
            ]

        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500);

    }

});

/* ==========================================================
   CAMBIAR ESTADO: INICIAR / NO_SHOW / CANCELAR
========================================================== */
Flight::route('POST /CaE5/canchasEstado', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id     = intval($d['neg_id'] ?? 0);
    $usu_id     = intval($d['usu_id'] ?? 0);
    $reserva_id = intval($d['reserva_id'] ?? 0);
    $accion     = strtoupper(trim($d['accion'] ?? ''));
    $devolver   = !empty($d['devolver_adelanto']);

    if(!$neg_id || !$reserva_id){
        canchas_fail('neg_id y reserva_id requeridos');
        return;
    }

    if(!in_array($accion, ['INICIAR','NO_SHOW','CANCELAR'])){
        canchas_fail('Acción inválida');
        return;
    }

    DB::startTransaction();

    try {

        $now = date('Y-m-d H:i:s');

        $rs = DB::queryFirstRow("

            SELECT reserva_id, estado

            FROM srv_reserva

            WHERE reserva_id = %i
            AND neg_id = %i
            AND tipo_servicio = 'CANCHA'
            AND borrado_el IS NULL

            LIMIT 1

            FOR UPDATE

        ", $reserva_id, $neg_id);

        if(!$rs){
            canchas_fail('Reserva no encontrada', 404, true);
            return;
        }

        if($accion === 'INICIAR'){

            if($rs['estado'] !== 'CONFIRMADA'){
                canchas_fail('Solo se puede iniciar una reserva confirmada', 400, true);
                return;
            }

            DB::update('srv_reserva', [

                'estado'            => 'EN_CURSO',
                'fecha_inicio_real' => $now

            ], "reserva_id=%i", $reserva_id);

            canchas_tracking($neg_id, $reserva_id, 'EN_JUEGO', $usu_id);

            $msg = 'Juego iniciado';

        } elseif($accion === 'NO_SHOW'){

            if($rs['estado'] !== 'CONFIRMADA'){
                canchas_fail('Solo se puede marcar una reserva confirmada', 400, true);
                return;
            }

            DB::update('srv_reserva', [

                'estado' => 'NO_SHOW'

            ], "reserva_id=%i", $reserva_id);

            canchas_tracking($neg_id, $reserva_id, 'NO_SHOW', $usu_id, 'Adelanto retenido');

            $msg = 'Marcada como no asistió';

        } else {

            if(!in_array($rs['estado'], ['CONFIRMADA','EN_CURSO'])){
                canchas_fail('La reserva no se puede cancelar', 400, true);
                return;
            }

            DB::update('srv_reserva', [

                'estado' => 'CANCELADA'

            ], "reserva_id=%i", $reserva_id);

            $pagado = canchas_pagado($reserva_id);

            if($devolver && $pagado > 0){

                DB::insert('pos_pago', [

                    'neg_id'     => $neg_id,
                    'reserva_id' => $reserva_id,
                    'concepto'   => 'DEVOLUCION',
                    'tipo_pago'  => 'EFECTIVO',
                    'monto'      => $pagado,
                    'usu_id'     => $usu_id ?: null,
                    'fecha'      => $now

                ]);

            }

            canchas_tracking($neg_id, $reserva_id, 'CANCELADA', $usu_id, $devolver ? 'Con devolución' : 'Sin devolución');

            $msg = 'Reserva cancelada';

        }

        DB::commit();

        Flight::json([
            'status' => 'ok',
            'msg'    => $msg
        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   ABONO PARCIAL
========================================================== */
Flight::route('POST /CaA6/canchasAbonar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id     = intval($d['neg_id'] ?? 0);
    $usu_id     = intval($d['usu_id'] ?? 0);
    $reserva_id = intval($d['reserva_id'] ?? 0);
    $monto      = round(floatval($d['monto'] ?? 0), 2);
    $tipo_pago  = strtoupper(trim($d['tipo_pago'] ?? 'EFECTIVO'));

    if(!$neg_id || !$reserva_id){
        canchas_fail('neg_id y reserva_id requeridos');
        return;
    }

    if($monto <= 0){
        canchas_fail('Monto inválido');
        return;
    }

    if(!in_array($tipo_pago, ['EFECTIVO','YAPE','PLIN','TRANFERENCIA'])){
        canchas_fail('tipo_pago inválido');
        return;
    }

    DB::startTransaction();

    try {

        $rs = DB::queryFirstRow("

            SELECT rs.reserva_id, rs.estado, ri.subtotal

            FROM srv_reserva rs

            INNER JOIN srv_reserva_item ri
                ON ri.reserva_id = rs.reserva_id
                AND ri.borrado_el IS NULL

            WHERE rs.reserva_id = %i
            AND rs.neg_id = %i
            AND rs.tipo_servicio = 'CANCHA'
            AND rs.borrado_el IS NULL

            LIMIT 1

            FOR UPDATE

        ", $reserva_id, $neg_id);

        if(!$rs || !in_array($rs['estado'], ['CONFIRMADA','EN_CURSO'])){
            canchas_fail('La reserva no admite abonos', 400, true);
            return;
        }

        $saldo = round(floatval($rs['subtotal']) - canchas_pagado($reserva_id), 2);

        if($monto > $saldo){
            canchas_fail('El abono supera el saldo (S/ ' . number_format($saldo, 2) . ')', 400, true);
            return;
        }

        DB::insert('pos_pago', [

            'neg_id'     => $neg_id,
            'reserva_id' => $reserva_id,
            'concepto'   => 'ADELANTO',
            'tipo_pago'  => $tipo_pago,
            'monto'      => $monto,
            'usu_id'     => $usu_id ?: null,
            'fecha'      => date('Y-m-d H:i:s')

        ]);

        DB::commit();

        Flight::json([
            'status' => 'ok',
            'msg'    => 'Abono registrado',
            'saldo'  => round($saldo - $monto, 2)
        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500, true);

    }

});

/* ==========================================================
   COBRAR SALDO Y FINALIZAR (con voucher)
========================================================== */
Flight::route('POST /CaC7/canchasCobrar', function(){

    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = canchas_body();

    $neg_id          = intval($d['neg_id'] ?? 0);
    $usu_id_vendedor = intval($d['usu_id_vendedor'] ?? 0);
    $reserva_id      = intval($d['reserva_id'] ?? 0);
    $tipo_pago       = strtoupper(trim($d['tipo_pago'] ?? 'EFECTIVO'));

    if(!$neg_id || !$usu_id_vendedor || !$reserva_id){
        canchas_fail('neg_id, usu_id_vendedor y reserva_id requeridos');
        return;
    }

    if(!in_array($tipo_pago, ['EFECTIVO','YAPE','PLIN','TRANFERENCIA'])){
        canchas_fail('tipo_pago inválido');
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
                rs.fecha_fin,
                rs.fecha_inicio_real,

                ri.reserva_item_id,
                ri.subtotal,

                r.codigo AS cancha_codigo

            FROM srv_reserva rs

            INNER JOIN srv_reserva_item ri
                ON ri.reserva_id = rs.reserva_id
                AND ri.borrado_el IS NULL

            INNER JOIN srv_recurso r
                ON r.recurso_id = ri.recurso_id

            WHERE rs.reserva_id = %i
            AND rs.neg_id = %i
            AND rs.tipo_servicio = 'CANCHA'
            AND rs.borrado_el IS NULL

            LIMIT 1

            FOR UPDATE

        ", $reserva_id, $neg_id);

        if(!$rs || !in_array($rs['estado'], ['CONFIRMADA','EN_CURSO'])){
            canchas_fail('La reserva no se puede cobrar', 400, true);
            return;
        }

        $total  = round(floatval($rs['subtotal']), 2);
        $pagado = canchas_pagado($reserva_id);
        $saldo  = round($total - $pagado, 2);

        $horas = (strtotime($rs['fecha_fin']) - strtotime($rs['fecha_inicio'])) / 3600;

        $detalle = 'Cancha ' . $rs['cancha_codigo']
            . ' ' . date('d/m/Y H:i', strtotime($rs['fecha_inicio']))
            . '-' . date('H:i', strtotime($rs['fecha_fin']))
            . ' (' . rtrim(rtrim(number_format($horas, 1), '0'), '.') . ' h)';

        /* ORDEN */
        $serial = 'CA-' . date('YmdHis') . '-' . rand(100, 999);

        DB::insert('pos_product_order', [

            'neg_id'          => $neg_id,
            'cliente_id'      => $rs['cliente_id'],
            'tipo_pago'       => $tipo_pago,
            'modo_order'      => 'SERVICIO',
            'usu_id_vendedor' => $usu_id_vendedor,
            'reserva_id'      => $reserva_id,
            'fecha_inicio'    => $rs['fecha_inicio'],
            'fecha_fin'       => $rs['fecha_fin'],
            'total_fees'      => $total,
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
            'product_name'     => $detalle,
            'amount'           => 1,
            'price_item'       => $total,
            'origen_tabla'     => 'srv_reserva',
            'origen_id'        => $reserva_id,
            'fecha_creacion'   => $now,
            'fecha_modificacion' => $now,
            'borrado_el'       => null

        ]);

        /* SALDO */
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

        }

        DB::update('srv_reserva', [

            'estado'            => 'FINALIZADA',
            'fecha_inicio_real' => $rs['fecha_inicio_real'] ?: $now,
            'fecha_fin_real'    => $now

        ], "reserva_id=%i", $reserva_id);

        canchas_tracking($neg_id, $reserva_id, 'PAGADA', $usu_id_vendedor, 'S/ ' . number_format($total, 2));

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
            'msg'              => 'Reserva cobrada',
            'product_order_id' => $product_order_id,
            'total'            => $total,
            'cobrado'          => max(0, $saldo),
            'url_pdf'          => $url_pdf
        ]);

    } catch(Exception $e){

        canchas_fail($e->getMessage(), 500, true);

    }

});