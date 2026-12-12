<?php
/* =====================================================================
 * tab_compras / control04.php
 * Reportes de compras por rango de fechas
 * Rutas: GET /compras/reporte/imprimir  (HTML listo para imprimir / guardar PDF)
 *        GET /compras/reporte/excel     (tabla HTML con cabeceras de Excel)
 * ===================================================================== */

// Valida ?ini=AAAA-MM-DD&fin=AAAA-MM-DD y devuelve [ini, fin, filas]
if (!function_exists('compras_reporte_datos')) {
    function compras_reporte_datos($neg_id) {
        $ini = trim($_GET['ini'] ?? '');
        $fin = trim($_GET['fin'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new Exception('Debe enviar las fechas ini y fin (AAAA-MM-DD)', 400);
        }
        if ($ini > $fin) {
            throw new Exception('La fecha inicial no puede ser mayor a la final', 400);
        }

        $rows = DB::query("
            SELECT
                c.compra_id,
                p.nombre AS proveedor,
                c.fecha_creacion,
                c.total_compra
            FROM pos_compra c
            LEFT JOIN pos_proveedor p ON p.proveedor_id = c.proveedor_id
            WHERE c.neg_id = %i
              AND c.borrado_el IS NULL
              AND c.fecha_creacion BETWEEN %s AND %s
            ORDER BY c.fecha_creacion ASC
        ", $neg_id, $ini . ' 00:00:00', $fin . ' 23:59:59');

        return [$ini, $fin, $rows];
    }
}

if (!function_exists('compras_h')) {
    function compras_h($texto) {
        return htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');
    }
}

/* ---------- 1. GET /compras/reporte/imprimir ---------- */
Flight::route('GET /compras/reporte/imprimir', function () {
    include DEFINITION;
    autentificar_administrador();

    try {
        $neg_id = compras_neg_id();
        list($ini, $fin, $rows) = compras_reporte_datos($neg_id);
    } catch (Exception $e) {
        $code = (int)$e->getCode();
        Flight::halt(($code >= 400 && $code <= 599) ? $code : 500, compras_h($e->getMessage()));
        return;
    }

    global $administrador_actual;
    $negocio = $administrador_actual['negocio_nombre'] ?? '';
    $total_general = 0;

    $filas = '';
    $i = 1;
    foreach ($rows as $r) {
        $total_general += floatval($r['total_compra']);
        $filas .= '<tr>'
            . '<td class="c">' . $i++ . '</td>'
            . '<td class="c">' . intval($r['compra_id']) . '</td>'
            . '<td>' . compras_h($r['proveedor']) . '</td>'
            . '<td class="c">' . date('d/m/Y H:i', strtotime($r['fecha_creacion'])) . '</td>'
            . '<td class="r">' . number_format($r['total_compra'], 2) . '</td>'
            . '</tr>';
    }
    if ($filas === '') {
        $filas = '<tr><td colspan="5" class="c">Sin compras en el rango seleccionado</td></tr>';
    }

    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
        . '<title>Reporte de compras</title>'
        . '<style>'
        . 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:20px;color:#222}'
        . 'h2{margin:0 0 4px}h3{margin:0 0 14px;font-weight:normal}'
        . 'table{width:100%;border-collapse:collapse}'
        . 'th,td{border:1px solid #999;padding:5px 7px}th{background:#eee}'
        . '.c{text-align:center}.r{text-align:right}'
        . '@media print{.no-print{display:none}}'
        . '</style></head><body>'
        . '<div class="no-print" style="margin-bottom:10px"><button onclick="window.print()">Imprimir</button></div>'
        . '<h2>' . compras_h($negocio) . '</h2>'
        . '<h3>REPORTE DE COMPRAS DEL ' . date('d/m/Y', strtotime($ini)) . ' AL ' . date('d/m/Y', strtotime($fin))
        . ' &nbsp;|&nbsp; Emitido: ' . date('d/m/Y H:i') . '</h3>'
        . '<table><thead><tr><th>#</th><th>ID</th><th>Proveedor</th><th>Fecha</th><th>Total (S/)</th></tr></thead>'
        . '<tbody>' . $filas . '</tbody>'
        . '<tfoot><tr><th colspan="4" class="r">TOTAL GENERAL</th><th class="r">' . number_format($total_general, 2) . '</th></tr></tfoot>'
        . '</table>'
        . '<script>window.onload=function(){window.print();};</script>'
        . '</body></html>';
});

/* ---------- 2. GET /compras/reporte/excel ---------- */
Flight::route('GET /compras/reporte/excel', function () {
    include DEFINITION;
    autentificar_administrador();

    try {
        $neg_id = compras_neg_id();
        list($ini, $fin, $rows) = compras_reporte_datos($neg_id);
    } catch (Exception $e) {
        $code = (int)$e->getCode();
        Flight::halt(($code >= 400 && $code <= 599) ? $code : 500, compras_h($e->getMessage()));
        return;
    }

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=compras_' . $ini . '_' . $fin . '.xls');

    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="utf-8"></head><body>';
    echo "<table border='1'>";
    echo '<tr><th>ID</th><th>Proveedor</th><th>Fecha</th><th>Total</th></tr>';
    foreach ($rows as $r) {
        echo '<tr>'
            . '<td>' . intval($r['compra_id']) . '</td>'
            . '<td>' . compras_h($r['proveedor']) . '</td>'
            . '<td>' . compras_h($r['fecha_creacion']) . '</td>'
            . '<td>' . number_format($r['total_compra'], 2, '.', '') . '</td>'
            . '</tr>';
    }
    echo '</table></body></html>';
});