<?php
Flight::route("POST /NsQm/crearCategoria", function () {
    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(Flight::request()->getBody(), true) ?: [];

    /* ======================================
       FIRMA
    ====================================== */

    $xin = trim($d["xin"] ?? "");

    $yuan = trim($d["yuan"] ?? "");

    firma($xin, $yuan);

    /* ======================================
       CAMPOS
    ====================================== */

    $editando = intval($d["editando"] ?? 0);

    $category_id = intval($d["category_id"] ?? 0);

    $neg_id = intval($d["neg_id"] ?? 0);

    $name = trim($d["name"] ?? "");

    $icon = trim($d["icon"] ?? "");

    $brief = trim($d["brief"] ?? "");

    $color = trim($d["color"] ?? "");

    $priority = intval($d["priority"] ?? 0);

    $categoria_global_id = intval($d["categoria_global_id"] ?? 0);

    $clave_txt = trim($d["clave_txt"] ?? "");

    $img = trim($d["img"] ?? "");

    /* ======================================
       VALIDAR
    ====================================== */

    if ($neg_id <= 0) {
        Flight::json(
            [
                "status" => "error",

                "msg" => "neg_id requerido",
            ],
            400
        );

        return;
    }

    if (!$name) {
        Flight::json(
            [
                "status" => "error",

                "msg" => "name requerido",
            ],
            400
        );

        return;
    }

    DB::startTransaction();

    try {
        /* ======================================
           NEGOCIO
        ====================================== */

        $negocio = DB::queryFirstRow(
            "

            SELECT neg_id

            FROM reg_neg

            WHERE neg_id = %i
            AND borrado_el IS NULL

            LIMIT 1

        ",
            $neg_id
        );

        if (!$negocio) {
            DB::rollback();

            Flight::json(
                [
                    "status" => "error",

                    "msg" => "Negocio no encontrado",
                ],
                404
            );

            return;
        }

        /* ======================================
           CATEGORIA GLOBAL
        ====================================== */

        if ($categoria_global_id > 0) {
            $categoria_global = DB::queryFirstRow(
                "

                SELECT
                    categoria_global_id,
                    nombre,
                    icono

                FROM reg_categoria_global

                WHERE categoria_global_id = %i
                AND borrado_el IS NULL
                AND is_activo = 1

                LIMIT 1

            ",
                $categoria_global_id
            );

            if (!$categoria_global) {
                DB::rollback();

                Flight::json(
                    [
                        "status" => "error",

                        "msg" => "categoria_global_id inválido",
                    ],
                    404
                );

                return;
            }

            if (!$icon) {
                $icon = $categoria_global["icono"];
            }
        }

        /* ======================================
           EDITAR
        ====================================== */

        if ($editando && $category_id > 0) {
            /* ======================================
               VALIDAR CATEGORIA
            ====================================== */

            $categoria = DB::queryFirstRow(
                "

                SELECT

                    category_id

                FROM pos_category

                WHERE category_id = %i

                AND neg_id = %i

                AND borrado_el IS NULL

                LIMIT 1

            ",
                $category_id,
                $neg_id
            );

            if (!$categoria) {
                DB::rollback();

                Flight::json(
                    [
                        "status" => "error",

                        "msg" => "Categoría no encontrada",
                    ],
                    404
                );

                return;
            }

            /* ======================================
               DUPLICADO
            ====================================== */

            $duplicado = DB::queryFirstRow(
                "

                SELECT category_id

                FROM pos_category

                WHERE neg_id = %i

                AND LOWER(name) = LOWER(%s)

                AND category_id != %i

                AND borrado_el IS NULL

                LIMIT 1

            ",
                $neg_id,
                $name,
                $category_id
            );

            if ($duplicado) {
                DB::rollback();

                Flight::json(
                    [
                        "status" => "error",

                        "msg" => "La categoría ya existe",
                    ],
                    400
                );

                return;
            }

            /* ======================================
               UPDATE
            ====================================== */

            DB::update(
                "pos_category",

                [
                    "name" => $name,

                    "icon" => $icon,

                    "brief" => $brief,

                    "color" => $color,

                    "priority" => $priority,

                    "categoria_global_id" =>
                        $categoria_global_id > 0 ? $categoria_global_id : null,

                    "clave_txt" => $clave_txt,

                    "img" => $img,
                ],

                "category_id=%i",

                $category_id
            );

            /* ======================================
               RESPONSE CATEGORY
            ====================================== */

            $cat = DB::queryFirstRow(
                "

                SELECT

                    category_id,
                    name,
                    icon,
                    brief,
                    color,
                    priority,
                    neg_id,
                    categoria_global_id,
                    is_activo,
                    clave_txt,
                    img

                FROM pos_category

                WHERE category_id = %i

                LIMIT 1

            ",
                $category_id
            );

            $cat["category_id"] = intval($cat["category_id"]);

            $cat["priority"] = intval($cat["priority"]);

            $cat["neg_id"] = intval($cat["neg_id"]);

            $cat["categoria_global_id"] = intval($cat["categoria_global_id"]);

            $cat["is_activo"] = intval($cat["is_activo"]);

            DB::commit();

            Flight::json([
                "status" => "ok",

                "msg" => "Categoría actualizada correctamente",

                "editando" => true,

                "category" => $cat,
            ]);

            return;
        }

        /* ======================================
           DUPLICADO
        ====================================== */

        $duplicado = DB::queryFirstRow(
            "

            SELECT category_id

            FROM pos_category

            WHERE neg_id = %i
            AND LOWER(name) = LOWER(%s)
            AND borrado_el IS NULL

            LIMIT 1

        ",
            $neg_id,
            $name
        );

        if ($duplicado) {
            DB::rollback();

            Flight::json(
                [
                    "status" => "error",

                    "msg" => "La categoría ya existe",
                ],
                400
            );

            return;
        }

        /* ======================================
           INSERT
        ====================================== */

        DB::insert(
            "pos_category",

            [
                "name" => $name,

                "icon" => $icon,

                "brief" => $brief,

                "color" => $color,

                "priority" => $priority,

                "neg_id" => $neg_id,

                "categoria_global_id" =>
                    $categoria_global_id > 0 ? $categoria_global_id : null,

                "is_activo" => 1,

                "clave_txt" => $clave_txt,

                "img" => $img,

                "borrado_el" => null,
            ]
        );

        $category_id = DB::insertId();

        /* ======================================
           RESPONSE CATEGORY
        ====================================== */

        $cat = DB::queryFirstRow(
            "

            SELECT

                category_id,
                name,
                icon,
                brief,
                color,
                priority,
                neg_id,
                categoria_global_id,
                is_activo,
                clave_txt,
                img

            FROM pos_category

            WHERE category_id = %i

            LIMIT 1

        ",
            $category_id
        );

        $cat["category_id"] = intval($cat["category_id"]);

        $cat["priority"] = intval($cat["priority"]);

        $cat["neg_id"] = intval($cat["neg_id"]);

        $cat["categoria_global_id"] = intval($cat["categoria_global_id"]);

        $cat["is_activo"] = intval($cat["is_activo"]);

        DB::commit();

        /* ======================================
           RESPONSE
        ====================================== */

        Flight::json([
            "status" => "ok",

            "msg" => "Categoría creada correctamente",

            "editando" => false,

            "category" => $cat,
        ]);
    } catch (Exception $e) {
        DB::rollback();

        Flight::json(
            [
                "status" => "error",

                "msg" => $e->getMessage(),
            ],
            500
        );
    }
});


/* =========================================
   CREAR / EDITAR SUBCATEGORIA
========================================= */
Flight::route("POST /K8mP2x/guardarSubcategoria", function () {
    try {
        include DEFINITION;

        DB::query("SET NAMES 'utf8mb4'");

        $data = json_decode(Flight::request()->getBody(), true) ?: [];

        $xin = $data["xin"] ?? "";
        $yuan = $data["yuan"] ?? "";

        firma($xin, $yuan);

        $editando = !empty($data["editando"]);
        $subcategoria_id = intval($data["subcategoria_id"] ?? 0);
        $category_id = intval($data["category_id"] ?? 0);
        $neg_id = intval($data["neg_id"] ?? 0);
        $nombre = trim((string) ($data["nombre"] ?? $data["descripcion"] ?? ""));
        $descripcion = trim((string) ($data["descripcion"] ?? $nombre));

        if ($nombre === "" || $category_id <= 0) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" => "Datos incompletos para subcategoría",
                ],
                400,
                JSON_UNESCAPED_UNICODE
            );
            return;
        }

        $colsRaw = DB::query("SHOW COLUMNS FROM pos_subcategorias");
        $cols = array_column($colsRaw, "Field");

        if ($editando && $subcategoria_id > 0) {
            $updateData = [];

            if (in_array("nombre", $cols, true)) {
                $updateData["nombre"] = $nombre;
            }
            if (in_array("descripcion", $cols, true)) {
                $updateData["descripcion"] = $descripcion;
            }
            if (in_array("category_id", $cols, true)) {
                $updateData["category_id"] = $category_id;
            }

            DB::update("pos_subcategorias", $updateData, "subcategoria_id = %i", $subcategoria_id);

            Flight::json(
                [
                    "status" => "ok",
                    "subcategoria_id" => $subcategoria_id,
                ],
                200,
                JSON_UNESCAPED_UNICODE
            );
            return;
        }

        $insertData = [
            "category_id" => $category_id,
            "is_activo" => 1,
        ];

        if (in_array("nombre", $cols, true)) {
            $insertData["nombre"] = $nombre;
        }
        if (in_array("descripcion", $cols, true)) {
            $insertData["descripcion"] = $descripcion;
        }
        if (in_array("neg_id", $cols, true) && $neg_id > 0) {
            $insertData["neg_id"] = $neg_id;
        }
        if (in_array("clave_txt", $cols, true)) {
            $chars = "0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ";
            $clave = "";
            for ($i = 0; $i < 6; $i++) {
                $clave .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $insertData["clave_txt"] = $clave;
        }

        DB::insert("pos_subcategorias", $insertData);
        $nuevoId = DB::insertId();

        Flight::json(
            [
                "status" => "ok",
                "subcategoria_id" => $nuevoId,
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
            500,
            JSON_UNESCAPED_UNICODE
        );
    }
});

/* =========================================
   ELIMINAR SUBCATEGORIA
========================================= */
Flight::route("POST /R4vN9q/eliminarSubcategoria", function () {
    try {
        include DEFINITION;

        DB::query("SET NAMES 'utf8mb4'");

        $data = json_decode(Flight::request()->getBody(), true) ?: [];

        $xin = $data["xin"] ?? "";
        $yuan = $data["yuan"] ?? "";

        firma($xin, $yuan);

        $subcategoria_id = intval($data["subcategoria_id"] ?? 0);

        if ($subcategoria_id <= 0) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" => "subcategoria_id inválido",
                ],
                400,
                JSON_UNESCAPED_UNICODE
            );
            return;
        }

        // Desvincular productos asignados a la subcategoría eliminada
        $prodColsRaw = DB::query("SHOW COLUMNS FROM pos_product");
        $prodCols = array_column($prodColsRaw, "Field");

        if (in_array("subcategoria_id", $prodCols, true)) {
            DB::update(
                "pos_product",
                ["subcategoria_id" => 0],
                "subcategoria_id = %i",
                $subcategoria_id
            );
        }

        $subColsRaw = DB::query("SHOW COLUMNS FROM pos_subcategorias");
        $subCols = array_column($subColsRaw, "Field");

        if (in_array("borrado_el", $subCols, true)) {
            DB::update(
                "pos_subcategorias",
                [
                    "is_activo" => 0,
                    "borrado_el" => date("Y-m-d H:i:s"),
                ],
                "subcategoria_id = %i",
                $subcategoria_id
            );
        } else {
            DB::delete("pos_subcategorias", "subcategoria_id = %i", $subcategoria_id);
        }

        Flight::json(
            [
                "status" => "ok",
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
            500,
            JSON_UNESCAPED_UNICODE
        );
    }
});