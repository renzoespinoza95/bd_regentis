<?php

Flight::route("POST /WAsQ/usuario/screens", function () {
    try {
        include DEFINITION;

        DB::query("SET NAMES 'utf8mb4'");

        $data = json_decode(Flight::request()->getBody(), true) ?: [];

        /* =========================================
           FIRMA
        ========================================= */

        $xin = $data["xin"] ?? "";
        $yuan = $data["yuan"] ?? "";

        firma($xin, $yuan);

        /* =========================================
           usu_id
        ========================================= */

        if (!isset($data["usu_id"])) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" => "Payload incompleto",
                ],
                400
            );

            return;
        }

        $usu_id = intval($data["usu_id"]);

        if ($usu_id <= 0) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" => "Usuario inválido",
                ],
                400
            );

            return;
        }

        /* =========================================
           TRAER USUARIO
        ========================================= */

        $row = DB::queryFirstRow(
            "

            SELECT

                u.tipoxusu_id,

                nxu.neg_id

            FROM reg_usu u

            LEFT JOIN reg_negxusu nxu
                ON u.usu_id = nxu.usu_id
                AND nxu.is_activo = 1
                AND nxu.borrado_el IS NULL

            WHERE u.usu_id = %i

            LIMIT 1

        ",
            $usu_id
        );

        if (!$row) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" => "Usuario no encontrado",
                ],
                404
            );

            return;
        }

        /* =========================================
           SCREENS
        ========================================= */

        $screens = [];

        if (!empty($row["tipoxusu_id"]) && !empty($row["neg_id"])) {
            $screens = DB::query(
                "

                SELECT DISTINCT

                    s.screen_id,
                    s.nombre,
                    s.titulo,
                    s.explicacion,
                    s.vue_route,
                    s.img_url,
                    s.tipoxusu_id

                FROM deux_screen s

                INNER JOIN deux_screenxrubro sxr
                    ON sxr.screen_id = s.screen_id

                INNER JOIN reg_rubroxneg rxn
                    ON rxn.rubro_id = sxr.rubro_id
                    AND rxn.neg_id = %i
                    AND rxn.is_activo = 1
                    AND rxn.borrado_el IS NULL

                WHERE s.tipoxusu_id = %i
                AND s.is_visible = 1

                ORDER BY s.screen_id ASC

            ",
                $row["neg_id"],
                $row["tipoxusu_id"]
            );

            /* =========================================
               RUBROS DE CADA SCREEN
            ========================================= */

            foreach ($screens as &$s) {
                $s["rubros"] = DB::query(
                    "

                    SELECT

                        r.rubro_id,
                        r.nombre,
                        r.icono

                    FROM deux_screenxrubro sxr

                    INNER JOIN reg_rubro r
                        ON r.rubro_id = sxr.rubro_id

                    WHERE sxr.screen_id = %i
                    AND r.is_activo = 1
                    AND r.borrado_el IS NULL

                    ORDER BY r.nombre ASC

                ",
                    $s["screen_id"]
                );
            }
        }

        /* =========================================
           MEMBRESIA
        ========================================= */

        $membresia = veri_membresia($usu_id);

        /* =========================================
           RESPONSE
        ========================================= */

        Flight::json(
            [
                "status" => "ok",

                "membresia" => $membresia,

                "screens" => $screens,
            ],
            200,
            JSON_UNESCAPED_UNICODE
        );
    } catch (Throwable $e) {
        Flight::json(
            [
                "status" => "error",

                "msg" => $e->getMessage(),

                "line" => $e->getLine(),

                "file" => $e->getFile(),
            ],
            500
        );
    }
});

function obtenerScreens($tipoxusu_id, $neg_id)
{
    return DB::query(
        "
        SELECT
            s.screen_id,
            s.nombre,
            s.titulo,
            s.vue_route,
            s.img_url,
            s.rubro_id,
            s.tipoxusu_id,
            r.nombre AS rubro_nombre,

            IFNULL(noti.badge, 0) AS badge

        FROM deux_screen s

        INNER JOIN deux_rubroxneg rxn
            ON rxn.rubro_id = s.rubro_id

        LEFT JOIN deux_rubro r
            ON r.rubro_id = s.rubro_id

        LEFT JOIN reg_noti noti
            ON noti.screen_id = s.screen_id
            AND noti.neg_id = %i

        WHERE 
            s.tipoxusu_id = %i
            AND rxn.neg_id = %i

        ORDER BY s.screen_id ASC
    ",
        $neg_id, // join noti
        $tipoxusu_id, // filtro tipo usuario
        $neg_id // filtro negocio
    );
}