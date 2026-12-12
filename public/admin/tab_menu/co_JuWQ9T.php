<?php
/* ================================================
   EXPORTAR E IMPORTAR JSON DE MENUS
================================================ */

/* ================================
   EXPORTAR JSON DE MENUS
================================ */
Flight::route('GET /menu/exportar-json', function () {

    try {

        $roles = DB::query("
            SELECT 
                r.rol_id,
                r.clave_txt,
                r.nombre,
                r.descripcion,
                r.is_activo,
                r.submenu_inicio,
                s.clave_txt AS submenu_inicio_clave_txt
            FROM reg_rol r
            LEFT JOIN reg_submenu s ON s.submenu_id = r.submenu_inicio
            ORDER BY r.rol_id ASC
        ");

        $rolesFormateados = [];
        foreach ($roles as $r) {
            $rolesFormateados[] = [
                'clave_txt'                => $r['clave_txt'],
                'rol_id'                   => (int)$r['rol_id'],
                'nombre'                   => $r['nombre'],
                'descripcion'              => $r['descripcion'],
                'is_activo'                => (int)$r['is_activo'],
                'submenu_inicio'           => (int)$r['submenu_inicio'],
                'submenu_inicio_clave_txt' => $r['submenu_inicio_clave_txt'] ?: null
            ];
        }

        $menus = DB::query("
            SELECT menu_id, clave_txt, titulo, orden
            FROM reg_menu
            ORDER BY orden ASC, menu_id ASC
        ");

        $arbolMenus = [];

        foreach ($menus as $m) {
            $menu_id = (int)$m['menu_id'];

            $rolesMenu = DB::query("
                SELECT r.rol_id, r.clave_txt, r.nombre, r.descripcion
                FROM reg_rolxmenu rm
                INNER JOIN reg_rol r ON r.rol_id = rm.rol_id
                WHERE rm.menu_id = %i
                AND rm.is_activo = 1
                ORDER BY r.rol_id ASC
            ", $menu_id);

            $listaRolesMenu = [];
            foreach ($rolesMenu as $rm) {
                $listaRolesMenu[] = [
                    'clave_txt'   => $rm['clave_txt'],
                    'rol_id'      => (int)$rm['rol_id'],
                    'nombre'      => $rm['nombre'],
                    'descripcion' => $rm['descripcion']
                ];
            }

            $submenus = DB::query("
                SELECT submenu_id, clave_txt, titulo, url, orden, target
                FROM reg_submenu
                WHERE menu_id = %i
                ORDER BY orden ASC, submenu_id ASC
            ", $menu_id);

            $listaSubmenus = [];
            foreach ($submenus as $s) {
                $listaSubmenus[] = [
                    'clave_txt'  => $s['clave_txt'],
                    'submenu_id' => (int)$s['submenu_id'],
                    'titulo'     => $s['titulo'],
                    'url'        => $s['url'],
                    'orden'      => (int)$s['orden'],
                    'target'     => $s['target']
                ];
            }

            $arbolMenus[] = [
                'clave_txt' => $m['clave_txt'],
                'menu_id'   => $menu_id,
                'titulo'    => $m['titulo'],
                'orden'     => (int)$m['orden'],
                'roles'     => $listaRolesMenu,
                'submenus'  => $listaSubmenus
            ];
        }

        Flight::json([
            'exportado_el' => date('Y-m-d H:i:s'),
            'roles'        => $rolesFormateados,
            'menus'        => $arbolMenus
        ]);

    } catch (Throwable $e) {

        Flight::json([
            'status' => 'error',
            'msg'    => $e->getMessage()
        ], 500);
    }
});


/* ================================
   IMPORTAR JSON DE MENUS
================================ */
Flight::route('POST /menu/importar-json', function () {

    $data = Flight::request()->data->getData();
    if (empty($data)) {
        $data = json_decode(Flight::request()->getBody(), true) ?: [];
    }

    if (empty($data['menus']) || !is_array($data['menus'])) {
        Flight::json(['status' => 'error', 'msg' => 'El archivo JSON no contiene una lista válida de menús'], 400);
        return;
    }

    DB::startTransaction();

    try {

        $mapaRolesPorClave     = [];
        $mapaRolesPorNombre    = [];
        $mapaRolesPorId        = [];
        $rolesInicioPendientes = [];

        if (!empty($data['roles']) && is_array($data['roles'])) {
            foreach ($data['roles'] as $r) {
                $claveRol   = trim($r['clave_txt'] ?? '');
                $origRolId  = intval($r['rol_id'] ?? 0);
                $nombreRol  = trim($r['nombre'] ?? '');
                $descRol    = trim($r['descripcion'] ?? $nombreRol);
                $isActivo   = isset($r['is_activo']) ? intval($r['is_activo']) : 1;
                $subInicio  = isset($r['submenu_inicio']) ? intval($r['submenu_inicio']) : 1;
                $subIniClv  = trim($r['submenu_inicio_clave_txt'] ?? '');

                if ($claveRol === '' && $nombreRol === '' && $descRol === '') {
                    continue;
                }

                $rolExistente = null;
                if ($claveRol !== '') {
                    $rolExistente = DB::queryFirstRow(
                        "SELECT rol_id, clave_txt FROM reg_rol WHERE BINARY clave_txt = %s LIMIT 1",
                        $claveRol
                    );
                }
                if (!$rolExistente && $nombreRol !== '') {
                    $rolExistente = DB::queryFirstRow(
                        "SELECT rol_id, clave_txt FROM reg_rol WHERE LOWER(TRIM(nombre)) = LOWER(%s) LIMIT 1",
                        $nombreRol
                    );
                }
                if (!$rolExistente && $claveRol === '' && $origRolId > 0) {
                    $rolExistente = DB::queryFirstRow(
                        "SELECT rol_id, clave_txt FROM reg_rol WHERE rol_id = %i LIMIT 1",
                        $origRolId
                    );
                }

                if ($rolExistente) {
                    $realRolId = intval($rolExistente['rol_id']);
                    $claveFinalRol = !empty($rolExistente['clave_txt'])
                        ? $rolExistente['clave_txt']
                        : resolver_clave_txt_import($claveRol, 'reg_rol', 'rol_id', $realRolId);

                    $upd = [
                        'clave_txt'      => $claveFinalRol,
                        'descripcion'    => $descRol,
                        'is_activo'      => $isActivo,
                        'submenu_inicio' => $subInicio > 0 ? $subInicio : 1
                    ];

                    if ($nombreRol !== '') {
                        $colision = DB::queryFirstField(
                            "SELECT rol_id FROM reg_rol WHERE LOWER(TRIM(nombre)) = LOWER(%s) AND rol_id != %i LIMIT 1",
                            $nombreRol,
                            $realRolId
                        );
                        if (!$colision) {
                            $upd['nombre'] = $nombreRol;
                        }
                    }

                    DB::update('reg_rol', $upd, "rol_id=%i", $realRolId);
                } else {
                    if ($nombreRol === '') {
                        $nombreRol = 'ROL_' . strtoupper(substr(md5(uniqid('', true)), 0, 6));
                    }
                    $claveFinalRol = resolver_clave_txt_import($claveRol, 'reg_rol');

                    DB::insert('reg_rol', [
                        'clave_txt'      => $claveFinalRol,
                        'nombre'         => $nombreRol,
                        'descripcion'    => $descRol,
                        'is_activo'      => $isActivo,
                        'submenu_inicio' => $subInicio > 0 ? $subInicio : 1
                    ]);
                    $realRolId = intval(DB::insertId());
                }

                $mapaRolesPorClave[$claveFinalRol] = $realRolId;
                if ($claveRol !== '') {
                    $mapaRolesPorClave[$claveRol] = $realRolId;
                }
                if ($nombreRol !== '') {
                    $mapaRolesPorNombre[strtolower($nombreRol)] = $realRolId;
                }
                if ($origRolId > 0) {
                    $mapaRolesPorId[$origRolId] = $realRolId;
                }
                if ($subIniClv !== '') {
                    $rolesInicioPendientes[$realRolId] = $subIniClv;
                }
            }
        }

        $menusActualizados    = 0;
        $menusCreados         = 0;
        $submenusActualizados = 0;
        $submenusCreados      = 0;

        foreach ($data['menus'] as $idx => $m) {
            $titulo = trim($m['titulo'] ?? '');
            if ($titulo === '') {
                continue;
            }

            $orden     = isset($m['orden']) ? intval($m['orden']) : ($idx + 1);
            $claveMenu = trim($m['clave_txt'] ?? '');

            $menuExistente = null;
            if ($claveMenu !== '') {
                $menuExistente = DB::queryFirstRow(
                    "SELECT menu_id, clave_txt FROM reg_menu WHERE BINARY clave_txt = %s LIMIT 1",
                    $claveMenu
                );
            }
            if (!$menuExistente) {
                $menuExistente = DB::queryFirstRow(
                    "SELECT menu_id, clave_txt FROM reg_menu WHERE LOWER(TRIM(titulo)) = LOWER(%s) LIMIT 1",
                    $titulo
                );
            }

            if ($menuExistente) {
                $menu_id = intval($menuExistente['menu_id']);
                $claveFinalMenu = $claveMenu !== ''
                    ? resolver_clave_txt_import($claveMenu, 'reg_menu', 'menu_id', $menu_id)
                    : (!empty($menuExistente['clave_txt']) ? $menuExistente['clave_txt'] : generar_clave_txt_unica('reg_menu'));

                DB::update('reg_menu', [
                    'clave_txt' => $claveFinalMenu,
                    'titulo'    => $titulo,
                    'orden'     => $orden
                ], "menu_id=%i", $menu_id);

                $menusActualizados++;
            } else {
                $claveFinalMenu = resolver_clave_txt_import($claveMenu, 'reg_menu');

                DB::insert('reg_menu', [
                    'clave_txt' => $claveFinalMenu,
                    'titulo'    => $titulo,
                    'orden'     => $orden
                ]);

                $menu_id = intval(DB::insertId());
                $menusCreados++;
            }

            if (isset($m['submenus']) && is_array($m['submenus'])) {
                $keptSubmenuIds = [];

                foreach ($m['submenus'] as $sIdx => $s) {
                    $subTitulo = trim($s['titulo'] ?? '');
                    if ($subTitulo === '') {
                        continue;
                    }

                    $subUrl    = trim($s['url'] ?? '');
                    $subOrden  = isset($s['orden']) ? intval($s['orden']) : ($sIdx + 1);
                    $subTarget = !empty($s['target']) ? trim($s['target']) : '_self';
                    $claveSub  = trim($s['clave_txt'] ?? '');

                    $subExistente = null;
                    if ($claveSub !== '') {
                        $subExistente = DB::queryFirstRow(
                            "SELECT submenu_id, clave_txt FROM reg_submenu WHERE BINARY clave_txt = %s LIMIT 1",
                            $claveSub
                        );
                    }
                    if (!$subExistente) {
                        $subExistente = DB::queryFirstRow(
                            "SELECT submenu_id, clave_txt FROM reg_submenu WHERE menu_id = %i AND LOWER(TRIM(titulo)) = LOWER(%s) LIMIT 1",
                            $menu_id,
                            $subTitulo
                        );
                    }

                    if ($subExistente) {
                        $submenu_id = intval($subExistente['submenu_id']);
                        $claveFinalSub = $claveSub !== ''
                            ? resolver_clave_txt_import($claveSub, 'reg_submenu', 'submenu_id', $submenu_id)
                            : (!empty($subExistente['clave_txt']) ? $subExistente['clave_txt'] : generar_clave_txt_unica('reg_submenu'));

                        DB::update('reg_submenu', [
                            'clave_txt' => $claveFinalSub,
                            'menu_id'   => $menu_id,
                            'titulo'    => $subTitulo,
                            'url'       => $subUrl,
                            'orden'     => $subOrden,
                            'target'    => $subTarget
                        ], "submenu_id=%i", $submenu_id);

                        $submenusActualizados++;
                    } else {
                        $claveFinalSub = resolver_clave_txt_import($claveSub, 'reg_submenu');

                        DB::insert('reg_submenu', [
                            'clave_txt' => $claveFinalSub,
                            'menu_id'   => $menu_id,
                            'titulo'    => $subTitulo,
                            'url'       => $subUrl,
                            'orden'     => $subOrden,
                            'target'    => $subTarget
                        ]);

                        $submenu_id = intval(DB::insertId());
                        $submenusCreados++;
                    }

                    $keptSubmenuIds[] = $submenu_id;
                }

                if (!empty($keptSubmenuIds)) {
                    DB::query("DELETE FROM reg_submenu WHERE menu_id = %i AND submenu_id NOT IN %li", $menu_id, $keptSubmenuIds);
                } else {
                    DB::delete('reg_submenu', "menu_id=%i", $menu_id);
                }
            }

            if (isset($m['roles']) && is_array($m['roles'])) {
                DB::delete('reg_rolxmenu', "menu_id=%i", $menu_id);
                $rolesAsignadosMenu = [];

                foreach ($m['roles'] as $rm) {
                    $targetRolId = 0;

                    if (is_array($rm)) {
                        $rClave = trim($rm['clave_txt'] ?? '');
                        $rId    = intval($rm['rol_id'] ?? 0);
                        $rNom   = trim($rm['nombre'] ?? '');
                        $rDes   = trim($rm['descripcion'] ?? $rNom);

                        if ($rClave !== '' && isset($mapaRolesPorClave[$rClave])) {
                            $targetRolId = $mapaRolesPorClave[$rClave];
                        } elseif ($rClave !== '') {
                            $existeR = DB::queryFirstField(
                                "SELECT rol_id FROM reg_rol WHERE BINARY clave_txt = %s LIMIT 1",
                                $rClave
                            );
                            if ($existeR) {
                                $targetRolId = intval($existeR);
                                $mapaRolesPorClave[$rClave] = $targetRolId;
                            }
                        }

                        if ($targetRolId === 0 && $rNom !== '' && isset($mapaRolesPorNombre[strtolower($rNom)])) {
                            $targetRolId = $mapaRolesPorNombre[strtolower($rNom)];
                        } elseif ($targetRolId === 0 && $rNom !== '') {
                            $existeR = DB::queryFirstField(
                                "SELECT rol_id FROM reg_rol WHERE LOWER(TRIM(nombre)) = LOWER(%s) LIMIT 1",
                                $rNom
                            );
                            if ($existeR) {
                                $targetRolId = intval($existeR);
                                $mapaRolesPorNombre[strtolower($rNom)] = $targetRolId;
                            }
                        }

                        if ($targetRolId === 0 && $rClave === '' && $rId > 0) {
                            if (isset($mapaRolesPorId[$rId])) {
                                $targetRolId = $mapaRolesPorId[$rId];
                            } else {
                                $existeR = DB::queryFirstField("SELECT rol_id FROM reg_rol WHERE rol_id = %i LIMIT 1", $rId);
                                if ($existeR) {
                                    $targetRolId = intval($existeR);
                                }
                            }
                        }

                        if ($targetRolId === 0 && ($rNom !== '' || $rClave !== '')) {
                            $nuevoNombreRol = $rNom !== '' ? $rNom : ('ROL_' . strtoupper($rClave));
                            $nuevaClaveRol  = resolver_clave_txt_import($rClave, 'reg_rol');

                            DB::insert('reg_rol', [
                                'clave_txt'      => $nuevaClaveRol,
                                'nombre'         => $nuevoNombreRol,
                                'descripcion'    => $rDes !== '' ? $rDes : $nuevoNombreRol,
                                'is_activo'      => 1,
                                'submenu_inicio' => 1
                            ]);
                            $targetRolId = intval(DB::insertId());
                            $mapaRolesPorClave[$nuevaClaveRol] = $targetRolId;
                            $mapaRolesPorNombre[strtolower($nuevoNombreRol)] = $targetRolId;
                        }
                    } else {
                        $rVal = trim((string)$rm);
                        if (isset($mapaRolesPorClave[$rVal])) {
                            $targetRolId = $mapaRolesPorClave[$rVal];
                        } else {
                            $existeR = DB::queryFirstField(
                                "SELECT rol_id FROM reg_rol WHERE BINARY clave_txt = %s LIMIT 1",
                                $rVal
                            );
                            if ($existeR) {
                                $targetRolId = intval($existeR);
                            } elseif (ctype_digit($rVal) && intval($rVal) > 0) {
                                $rId = intval($rVal);
                                $targetRolId = $mapaRolesPorId[$rId]
                                    ?? intval(DB::queryFirstField("SELECT rol_id FROM reg_rol WHERE rol_id = %i LIMIT 1", $rId));
                            }
                        }
                    }

                    if ($targetRolId > 0 && !in_array($targetRolId, $rolesAsignadosMenu, true)) {
                        DB::insert('reg_rolxmenu', [
                            'rol_id'    => $targetRolId,
                            'menu_id'   => $menu_id,
                            'is_activo' => 1
                        ]);
                        $rolesAsignadosMenu[] = $targetRolId;
                    }
                }
            }
        }

        foreach ($rolesInicioPendientes as $realRolId => $subIniClave) {
            $subIniId = DB::queryFirstField(
                "SELECT submenu_id FROM reg_submenu WHERE BINARY clave_txt = %s LIMIT 1",
                $subIniClave
            );
            if ($subIniId) {
                DB::update('reg_rol', ['submenu_inicio' => intval($subIniId)], "rol_id=%i", $realRolId);
            }
        }

        DB::commit();

        $msg = "Importación completada:<br>"
             . "• Menús creados: <b>{$menusCreados}</b> | reemplazados: <b>{$menusActualizados}</b><br>"
             . "• Submenús creados: <b>{$submenusCreados}</b> | reemplazados: <b>{$submenusActualizados}</b>";

        Flight::json([
            'status' => 'ok',
            'msg'    => $msg
        ]);

    } catch (Throwable $e) {

        DB::rollback();

        Flight::json([
            'status' => 'error',
            'msg'    => $e->getMessage()
        ], 500);
    }
});