<?php
/* =========================================================
   BLOG (reg_cat_pag_web: txt_meta_cat -> reg_subcat_pag_web: txt_blog)
   Items en reg_item_pag_web
========================================================= */

if (!function_exists("blog_subcat_id")) {
    /* subcat_pag_web_id de txt_blog dentro de txt_meta_cat del negocio */
    function blog_subcat_id($neg_id)
    {
        $id = DB::queryFirstField(
            "
            SELECT s.subcat_pag_web_id
            FROM reg_subcat_pag_web s
            INNER JOIN reg_cat_pag_web c
                ON c.cat_pag_web_id = s.cat_pag_web_id
            WHERE c.neg_id = %i
              AND c.clave_txt = %s
              AND c.borrado_el IS NULL
              AND s.clave_txt = %s
              AND s.borrado_el IS NULL
            LIMIT 1
        ",
            $neg_id,
            "txt_meta_cat",
            "txt_blog"
        );

        return $id ? intval($id) : 0;
    }
}

if (!function_exists("blog_slug")) {
    function blog_slug($txt)
    {
        $txt = trim((string) $txt);

        if (function_exists("iconv")) {
            $t = @iconv("UTF-8", "ASCII//TRANSLIT//IGNORE", $txt);
            if ($t !== false) {
                $txt = $t;
            }
        }

        $txt = strtolower($txt);
        $txt = preg_replace("/[^a-z0-9]+/", "-", $txt);
        $txt = trim($txt, "-");

        return substr($txt, 0, 190);
    }
}

/* =========================================================
   LISTAR
========================================================= */

Flight::route("POST /Bl3k/blogListar", function () {
    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(Flight::request()->getBody(), true) ?: [];

    $neg_id = intval($d["neg_id"] ?? 0);
    $xin = trim($d["xin"] ?? "");
    $yuan = trim($d["yuan"] ?? "");

    firma($xin, $yuan);

    if (!$neg_id) {
        Flight::json(
            ["status" => "error", "msg" => "neg_id requerido"],
            400
        );
        return;
    }

    try {
        $subcat_id = blog_subcat_id($neg_id);

        if (!$subcat_id) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" =>
                        "Este negocio no tiene la subcategoría txt_blog en txt_meta_cat",
                ],
                404
            );
            return;
        }

        $items = DB::query(
            "
            SELECT
                item_pag_web_id,
                clave_txt,
                titulo,
                url_amigable,
                LEFT(subtitulo_detalle, 300) AS subtitulo_detalle,
                orden,
                fecha_creacion,
                fecha_publicacion,
                is_visible
            FROM reg_item_pag_web
            WHERE subcat_pag_web_id = %i
              AND borrado_el IS NULL
            ORDER BY orden DESC, item_pag_web_id DESC
        ",
            $subcat_id
        );

        Flight::json([
            "status" => "ok",
            "subcat_pag_web_id" => $subcat_id,
            "data" => $items,
        ]);
    } catch (Exception $e) {
        Flight::json(["status" => "error", "msg" => $e->getMessage()], 500);
    }
});

/* =========================================================
   DETALLE (para editar)
========================================================= */

Flight::route("POST /Bl4m/blogDetalle", function () {
    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(Flight::request()->getBody(), true) ?: [];

    $item_id = intval($d["item_pag_web_id"] ?? 0);
    $neg_id = intval($d["neg_id"] ?? 0);
    $xin = trim($d["xin"] ?? "");
    $yuan = trim($d["yuan"] ?? "");

    firma($xin, $yuan);

    if (!$item_id || !$neg_id) {
        Flight::json(
            ["status" => "error", "msg" => "Datos incompletos"],
            400
        );
        return;
    }

    try {
        $subcat_id = blog_subcat_id($neg_id);

        $item = $subcat_id
            ? DB::queryFirstRow(
                "
                SELECT
                    item_pag_web_id,
                    clave_txt,
                    titulo,
                    url_amigable,
                    contenido,
                    subtitulo_detalle,
                    orden,
                    fecha_publicacion,
                    is_visible
                FROM reg_item_pag_web
                WHERE item_pag_web_id = %i
                  AND subcat_pag_web_id = %i
                  AND borrado_el IS NULL
                LIMIT 1
            ",
                $item_id,
                $subcat_id
            )
            : null;

        if (!$item) {
            Flight::json(
                ["status" => "error", "msg" => "Entrada no encontrada"],
                404
            );
            return;
        }

        Flight::json(["status" => "ok", "data" => $item]);
    } catch (Exception $e) {
        Flight::json(["status" => "error", "msg" => $e->getMessage()], 500);
    }
});

/* =========================================================
   GUARDAR (crear / editar)
========================================================= */

Flight::route("POST /Bl5n/blogGuardar", function () {
    include DEFINITION;

    DB::query("SET NAMES 'utf8mb4'");

    $d = json_decode(Flight::request()->getBody(), true) ?: [];

    $item_id = intval($d["item_pag_web_id"] ?? 0);
    $neg_id = intval($d["neg_id"] ?? 0);
    $titulo = trim($d["titulo"] ?? "");
    $slug = trim($d["url_amigable"] ?? "");
    $resumen = trim($d["subtitulo_detalle"] ?? "");
    $contenido = (string) ($d["contenido"] ?? "");
    $fecha = trim($d["fecha_publicacion"] ?? "");
    $is_visible = !empty($d["is_visible"]) ? 1 : 0;
    $xin = trim($d["xin"] ?? "");
    $yuan = trim($d["yuan"] ?? "");

    firma($xin, $yuan);

    /* ======================================
       VALIDAR
    ====================================== */

    if (!$neg_id) {
        Flight::json(
            ["status" => "error", "msg" => "neg_id requerido"],
            400
        );
        return;
    }

    if ($titulo === "") {
        Flight::json(
            ["status" => "error", "msg" => "El título es requerido"],
            400
        );
        return;
    }

    if (mb_strlen($titulo) > 200) {
        Flight::json(
            [
                "status" => "error",
                "msg" => "El título no puede pasar de 200 caracteres",
            ],
            400
        );
        return;
    }

    $slug = blog_slug($slug !== "" ? $slug : $titulo);

    if ($slug === "") {
        Flight::json(
            ["status" => "error", "msg" => "URL amigable inválida"],
            400
        );
        return;
    }

    $dt = DateTime::createFromFormat("Y-m-d", $fecha);
    $fecha =
        $dt && $dt->format("Y-m-d") === $fecha ? $fecha : null;

    try {
        $subcat_id = blog_subcat_id($neg_id);

        if (!$subcat_id) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" =>
                        "Este negocio no tiene la subcategoría txt_blog en txt_meta_cat",
                ],
                404
            );
            return;
        }

        /* ======================================
           SLUG ÚNICO DENTRO DEL BLOG
        ====================================== */

        $dup = DB::queryFirstField(
            "
            SELECT item_pag_web_id
            FROM reg_item_pag_web
            WHERE subcat_pag_web_id = %i
              AND url_amigable = %s
              AND borrado_el IS NULL
              AND item_pag_web_id <> %i
            LIMIT 1
        ",
            $subcat_id,
            $slug,
            $item_id
        );

        if ($dup) {
            Flight::json(
                [
                    "status" => "error",
                    "msg" => "Ya existe otra entrada con esa URL amigable",
                ],
                409
            );
            return;
        }

        /* ======================================
           EDITAR
        ====================================== */

        if ($item_id) {
            $existe = DB::queryFirstField(
                "
                SELECT item_pag_web_id
                FROM reg_item_pag_web
                WHERE item_pag_web_id = %i
                  AND subcat_pag_web_id = %i
                  AND borrado_el IS NULL
                LIMIT 1
            ",
                $item_id,
                $subcat_id
            );

            if (!$existe) {
                Flight::json(
                    ["status" => "error", "msg" => "Entrada no encontrada"],
                    404
                );
                return;
            }

            DB::update(
                "reg_item_pag_web",
                [
                    "titulo" => $titulo,
                    "url_amigable" => $slug,
                    "subtitulo_detalle" => $resumen,
                    "contenido" => $contenido,
                    "fecha_publicacion" => $fecha,
                    "is_visible" => $is_visible,
                ],
                "item_pag_web_id=%i",
                $item_id
            );

            Flight::json([
                "status" => "ok",
                "msg" => "Entrada actualizada",
                "item_pag_web_id" => $item_id,
            ]);
            return;
        }

        /* ======================================
           NUEVO
           clave_txt = txt_blog_N (N = max + 1)
        ====================================== */

        $claves = DB::query(
            "
            SELECT clave_txt
            FROM reg_item_pag_web
            WHERE subcat_pag_web_id = %i
        ",
            $subcat_id
        );

        $max = 0;

        foreach ($claves as $c) {
            if (preg_match("/^txt_blog_(\d+)$/", $c["clave_txt"] ?? "", $m)) {
                $max = max($max, intval($m[1]));
            }
        }

        $max_orden = intval(
            DB::queryFirstField(
                "SELECT MAX(orden) FROM reg_item_pag_web WHERE subcat_pag_web_id = %i",
                $subcat_id
            )
        );

        DB::insert("reg_item_pag_web", [
            "clave_txt" => "txt_blog_" . ($max + 1),
            "titulo" => $titulo,
            "url_amigable" => $slug,
            "subtitulo_detalle" => $resumen,
            "contenido" => $contenido,
            "precio" => 0,
            "stock" => 0,
            "orden" => $max_orden + 1,
            "fecha_publicacion" => $fecha,
            "subcat_pag_web_id" => $subcat_id,
            "is_visible" => $is_visible,
        ]);

        Flight::json([
            "status" => "ok",
            "msg" => "Entrada creada",
            "item_pag_web_id" => DB::insertId(),
        ]);
    } catch (Exception $e) {
        Flight::json(["status" => "error", "msg" => $e->getMessage()], 500);
    }
}); 
