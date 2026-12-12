if (typeof bloquear !== 'function') {
    window.bloquear = function (msg) {
        if ($.blockUI) {
            $.blockUI({ message: '<h4>' + (msg || 'Cargando...') + '</h4>' });
        }
    };
}

const negociosMethods = {
    abrirModalCrearNeg() {
        return this.abrirModalCrearNegocio();
    },

    abrirModalCrearNegocio() {
        this.nuevoNeg = {
            nombre: '',
            slug: '',
            celular_yape: '',
            puesto: '',
            mercado_id: null,
            celular_informes: '',
            direccion: '',
            img_logo: '',
            rubros: []
        };
        this.adminTieneNegocio = false;
        this.adminNegocioNombre = '';
        this.verificandoAdminNegocio = true;

        $('#modalCrearNeg').modal('show');

        axios.post(apphost + '/QQvN/verificarNegocioAdmin', {})
            .then(r => {
                if (r.data && r.data.tiene_negocio) {
                    this.adminTieneNegocio = true;
                    this.adminNegocioNombre = r.data.negocio_nombre || '';
                }
            })
            .catch(() => {})
            .finally(() => {
                this.verificandoAdminNegocio = false;
            });
    },

    generarSlug(texto) {
        return (texto || '')
            .toString()
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    },

    actualizarSlugNuevoNeg() {
        this.nuevoNeg.slug = this.generarSlug(this.nuevoNeg.nombre);
    },

    formatearSlugEditarNeg() {
        this.formNeg.slug = (this.formNeg.slug || '')
            .toString()
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9-]+/g, '-')
            .replace(/-+/g, '-')
            .replace(/^-+/, '');
    },

    limpiarSlugEditarNeg() {
        this.formNeg.slug = this.generarSlug(this.formNeg.slug);
    },

    actualizarSlugEditarNeg() {
        this.formNeg.slug = this.generarSlug(this.formNeg.nombre);
    },

    llenarRandomEditarNegocio() {
        const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        let rand = '';
        for (let i = 0; i < 6; i++) {
            rand += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        this.formNeg.nombre = rand;
        this.formNeg.slug = rand;
    },

    llenarRandomNegocio() {
        const prefijos = ['Bodega', 'Minimarket', 'Tienda', 'Comercial', 'Inversiones', 'Distribuidora', 'Mercado', 'Abastos'];
        const nombres = ['San Martín', 'El Sol', 'Santa Rosa', 'La Esquina', 'Don Pepe', 'Los Andes', 'Mi Perú', 'La Familia', 'El Progreso', 'Buena Vista'];
        const pref = prefijos[Math.floor(Math.random() * prefijos.length)];
        const nom = nombres[Math.floor(Math.random() * nombres.length)];
        const num = Math.floor(100 + Math.random() * 900);
        const full = `${pref} ${nom} ${num}`;

        const slug = this.generarSlug(full);
        const cel = '9' + Math.floor(10000000 + Math.random() * 90000000);

        this.nuevoNeg.nombre = full;
        this.nuevoNeg.slug = slug;
        this.nuevoNeg.celular_yape = cel;
    },

    crearNeg() {
        return this.crearNegocio();
    },

    crearNegocio() {
        if (this.adminTieneNegocio) {
            apprise('Ya administras un negocio activo.');
            return;
        }
        if (!this.nuevoNeg.nombre || !this.nuevoNeg.nombre.trim()) {
            apprise('Ingrese el nombre del negocio');
            return;
        }

        bloquear('Creando negocio automático...');
        axios.post(apphost + '/SubhVF/negocioAutomatico', {
            nombre_negocio: this.nuevoNeg.nombre.trim(),
            slug: this.nuevoNeg.slug,
            celular_yape: this.nuevoNeg.celular_yape
        })
            .then(r => {
                if ($.unblockUI) $.unblockUI();
                if (r.data && r.data.status === 'ok') {
                    $('#modalCrearNeg').modal('hide');
                    apprise(r.data.msg || 'Negocio creado correctamente');
                    this.listarNeg();
                } else {
                    apprise(r.data.msg || 'No se pudo crear el negocio');
                }
            })
            .catch(err => {
                if ($.unblockUI) $.unblockUI();
                const msg = (err.response && err.response.data && err.response.data.msg)
                    ? err.response.data.msg
                    : 'Error al crear negocio automático';
                apprise(msg);
            });
    },

    listarNeg() {
        bloquear('Cargando negocios...');
        axios.get(apphost + '/neg/listar')
            .then(r => {
                if ($.unblockUI) $.unblockUI();
                if (r.data && r.data.status === 'ok') {
                    this.negocios = r.data.data || [];
                    this.$nextTick(() => {
                        this.renderTablaNeg();
                    });
                } else {
                    apprise(r.data.msg || 'Error al listar negocios');
                }
            })
            .catch(() => {
                if ($.unblockUI) $.unblockUI();
                apprise('Error de conexión al listar negocios');
            });
    },

    renderTablaNeg() {
        if (this.dtNeg) {
            this.dtNeg.destroy();
            this.dtNeg = null;
        }

        if (!document.getElementById('estiloDtNeg')) {
            const st = document.createElement('style');
            st.id = 'estiloDtNeg';
            st.textContent = `
                #tablaNeg_wrapper .dataTables_filter { float: left !important; clear: both; text-align: left !important; margin: 0 0 10px 0; }
                #tablaNeg_wrapper .dataTables_filter input { margin-left: 6px; }
                #tablaNeg_wrapper table#tablaNeg { clear: both; }
                #tablaNeg_wrapper .dataTables_info { float: left !important; clear: both; text-align: left !important; }
                #tablaNeg_wrapper .dataTables_paginate { float: left !important; clear: both; text-align: left !important; margin-top: 6px; }
            `;
            document.head.appendChild(st);
        }

        const self = this;
        this.dtNeg = $('#tablaNeg').DataTable({
            data: this.negocios,
            destroy: true,
            lengthChange: false,
            dom: 'frtip',
            order: [[1, 'desc']],
            language: typeof dt_language !== 'undefined' ? dt_language : {
                url: '//cdn.datatables.net/plug-ins/1.10.25/i18n/Spanish.json'
            },
            columns: [
                {
                    data: null,
                    orderable: false,
                    render: function (d, type, row) {
                        return `
                            <div class="btn-group">
                                <button class="btn btn-mini dropdown-toggle" data-toggle="dropdown" style="background-color: #17a2b8; border-color: #138496; color: #ffffff; text-shadow: none;">
                                    <i class="icon-cog icon-white"></i> <span class="caret" style="border-top-color: #ffffff;"></span>
                                </button>
                                <ul class="dropdown-menu">
                                    <li><a href="javascript:void(0)" class="btn-editar-neg" data-id="${row.neg_id}"><i class="icon-pencil"></i> Editar</a></li>
                                    <li><a href="javascript:void(0)" class="btn-logo-neg" data-id="${row.neg_id}"><i class="icon-picture"></i> Cambiar Logo</a></li>
                                    <li><a href="javascript:void(0)" class="btn-prop-neg" data-id="${row.neg_id}"><i class="icon-user"></i> Propietario</a></li>
                                    <li><a href="javascript:void(0)" class="btn-mesas-neg" data-id="${row.neg_id}"><i class="icon-th"></i> Mesas</a></li>
                                    <li><a href="javascript:void(0)" class="btn-arbol-neg" data-id="${row.neg_id}"><i class="fa fa-sitemap"></i> Árbol</a></li>
                                    <li><a href="javascript:void(0)" class="btn-pos-io-neg" data-id="${row.neg_id}"><i class="fa fa-exchange"></i> Datos JSON</a></li>
                                    <li class="divider"></li>
                                    <li><a href="javascript:void(0)" class="btn-reiniciar-neg" data-id="${row.neg_id}"><i class="icon-refresh"></i> Reiniciar</a></li>
                                    <li><a href="javascript:void(0)" class="btn-eliminar-neg text-error" data-id="${row.neg_id}"><i class="icon-trash"></i> Eliminar</a></li>
                                </ul>
                            </div>
                        `;
                    }
                },
                {
                    data: 'neg_id',
                    render: function (d) {
                        return `<span style="color:#000;">${d}</span>`;
                    }
                },
                {
                    data: 'img_logo',
                    orderable: false,
                    render: function (d) {
                        const url = d || 'https://barsi-img.b-cdn.net/recursos/logo-regentis.png';
                        return `<img src="${url}" style="width:40px;height:40px;object-fit:cover;border-radius:4px;border:1px solid #ddd;">`;
                    }
                },
                {
                    data: 'nombre',
                    render: function (d, type, row) {
                        const catPos = parseInt(row.total_cat_pos, 10) || 0;
                        const subPos = parseInt(row.total_subcat_pos, 10) || 0;
                        const prodPos = parseInt(row.total_items_pos, 10) || 0;
                        const sinPos = catPos === 0 && subPos === 0 && prodPos === 0;

                        const nombreHtml = sinPos
                            ? `<span class="badge badge-success" style="background-color: #28a745; color: #ffffff; font-size: 12px; padding: 3px 8px; text-shadow: none;">${d || '-'}</span>`
                            : `<strong style="color:#000;">${d || '-'}</strong>`;

                        const webInfo = `Web: Cat(${row.total_cat_web || 0}) | Sub(${row.total_subcat_web || 0}) | Ítems(${row.total_items_web || 0}) | Sliders(${row.total_sliders || 0})`;
                        const posInfo = `POS: Cat(${catPos}) | Sub(${subPos}) | Prod(${prodPos})`;
                        return `
                            <div style="color:#000;">${nombreHtml} <small style="color:#000;">(${row.cod_neg || ''})</small></div>
                            <div style="font-size:11px;color:#000;">Puesto: ${row.puesto || '-'} | Cel: ${row.celular_informes || '-'}</div>
                            <div style="margin-top:3px;">
                                <span class="badge badge-info" style="font-size:10px;">${webInfo}</span>
                                <span class="badge badge-warning" style="font-size:10px;">${posInfo}</span>
                            </div>
                        `;
                    }
                },
                {
                    data: 'propietario',
                    render: function (d) {
                        return d ? `<span class="label label-success">${d}</span>` : '<span style="color:#000;">Sin asignar</span>';
                    }
                },
                {
                    data: 'mercado_nombre',
                    render: function (d) {
                        return `<span style="color:#000;">${d || '-'}</span>`;
                    }
                },
                {
                    data: 'fecha_fin_premium',
                    render: function (d, type) {
                        if (!d) return type === 'display' ? '<span style="color:#000;">Sin fecha</span>' : '';
                        const fechaRaw = String(d).split(' ')[0];
                        const partes = fechaRaw.split('-');
                        const fechaStr = partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : fechaRaw;

                        if (type === 'filter') return `${fechaStr} ${d}`;
                        if (type !== 'display') return d;

                        const fin = new Date(String(d).replace(' ', 'T'));
                        const hoy = new Date();
                        const diffMs = fin - hoy;
                        const diffDias = Math.ceil(diffMs / (1000 * 60 * 60 * 24));

                        if (diffDias < 0) {
                            return `<div style="color:#000;">${fechaStr}</div><span class="label label-important">Vencido (${Math.abs(diffDias)}d)</span>`;
                        } else if (diffDias <= 15) {
                            return `<div style="color:#000;">${fechaStr}</div><span class="label label-warning">Por vencer (${diffDias}d)</span>`;
                        } else {
                            return `<div style="color:#000;">${fechaStr}</div><span class="label label-success">${diffDias} días</span>`;
                        }
                    }
                },
                {
                    data: null,
                    render: function (d, type, row) {
                        const listaRubros = Array.isArray(row.rubros)
                            ? row.rubros
                            : (Array.isArray(row.rubros_obj) ? row.rubros_obj : []);
                        if (listaRubros.length === 0) return '<span style="color:#000;">-</span>';
                        return listaRubros.map(r => `<span class="label label-info" style="margin-right:2px;">${r.nombre}</span>`).join(' ');
                    }
                },
                {
                    data: 'is_activo',
                    render: function (d, type, row) {
                        const checked = parseInt(d) === 1 ? 'checked' : '';
                        return `<input type="checkbox" class="chk-activo-neg" data-id="${row.neg_id}" ${checked}>`;
                    }
                }
            ]
        });

        $('#tablaNeg').off('click', '.btn-editar-neg').on('click', '.btn-editar-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg) self.abrirModalEditar(neg);
        });

        $('#tablaNeg').off('click', '.btn-logo-neg').on('click', '.btn-logo-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg) self.abrirModalLogo(neg);
        });

        $('#tablaNeg').off('click', '.btn-prop-neg').on('click', '.btn-prop-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg) self.abrirModalPropietario(neg);
        });

        $('#tablaNeg').off('click', '.btn-mesas-neg').on('click', '.btn-mesas-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg && typeof self.abrirModalMesas === 'function') self.abrirModalMesas(neg);
        });

        $('#tablaNeg').off('click', '.btn-arbol-neg').on('click', '.btn-arbol-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg && typeof self.abrirModalArbol === 'function') self.abrirModalArbol(neg);
        });

        $('#tablaNeg').off('click', '.btn-pos-io-neg').on('click', '.btn-pos-io-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg && typeof self.abrirModalPosIO === 'function') self.abrirModalPosIO(neg);
        });

        $('#tablaNeg').off('click', '.btn-reiniciar-neg').on('click', '.btn-reiniciar-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg) self.reiniciarNegocio(neg);
        });

        $('#tablaNeg').off('click', '.btn-eliminar-neg').on('click', '.btn-eliminar-neg', function () {
            const id = parseInt($(this).data('id'));
            const neg = self.negocios.find(x => parseInt(x.neg_id) === id);
            if (neg) self.eliminarNegocio(neg);
        });

        $('#tablaNeg').off('change', '.chk-activo-neg').on('change', '.chk-activo-neg', function () {
            const id = parseInt($(this).data('id'));
            const val = $(this).is(':checked') ? 1 : 0;
            self.toggleActivoNeg(id, val);
        });
    },

    async abrirModalEditar(n) {
        if ((!this.rubrosOptions || this.rubrosOptions.length === 0) && typeof this.cargarRubros === 'function') {
            await this.cargarRubros();
        }
        if ((!this.mercadosOptions || this.mercadosOptions.length === 0) && typeof this.cargarMercados === 'function') {
            await this.cargarMercados();
        }

        const listaRubrosRaw = Array.isArray(n.rubros)
            ? n.rubros
            : (Array.isArray(n.rubros_obj) ? n.rubros_obj : []);

        const rubrosSeleccionados = listaRubrosRaw.map(r => {
            const rId = parseInt(r.rubro_id, 10);
            const encontrado = (this.rubrosOptions || []).find(opt => parseInt(opt.rubro_id, 10) === rId);
            return encontrado || { rubro_id: rId, nombre: r.nombre };
        });

        let mercadoSeleccionado = null;
        if (n.mercado_id) {
            const mId = parseInt(n.mercado_id, 10);
            mercadoSeleccionado = (this.mercadosOptions || []).find(opt => parseInt(opt.mercado_id, 10) === mId) || null;
        }

        let fechaPrem = '';
        if (n.fecha_fin_premium) {
            fechaPrem = String(n.fecha_fin_premium).split(' ')[0];
        }

        this.formNeg = {
            neg_id: parseInt(n.neg_id, 10),
            cod_neg: n.cod_neg || '',
            nombre: n.nombre || '',
            slug: n.slug || '',
            puesto: n.puesto || '',
            mercado_id: mercadoSeleccionado,
            celular_informes: n.celular_informes || '',
            direccion: n.direccion || '',
            img_logo: n.img_logo || '',
            fecha_fin_premium: fechaPrem,
            rubros: rubrosSeleccionados
        };

        $('#modalEditarNeg').modal('show');
    },

    guardarNeg() {
        return this.guardarEdicionNegocio();
    },

    guardarEdicionNegocio() {
        const codNegLimpio = (this.formNeg.cod_neg || '').trim();
        if (!codNegLimpio || codNegLimpio === '0') {
            apprise('El código de negocio (cod_neg) es obligatorio y no puede ser 0');
            return;
        }

        if (!this.formNeg.nombre || !this.formNeg.nombre.trim()) {
            apprise('El nombre del negocio es obligatorio');
            return;
        }

        this.limpiarSlugEditarNeg();

        const mercadoId = (this.formNeg.mercado_id && typeof this.formNeg.mercado_id === 'object')
            ? parseInt(this.formNeg.mercado_id.mercado_id, 10)
            : (parseInt(this.formNeg.mercado_id, 10) || 0);

        const rubrosIds = Array.isArray(this.formNeg.rubros)
            ? this.formNeg.rubros.map(r => (typeof r === 'object' ? parseInt(r.rubro_id, 10) : parseInt(r, 10))).filter(id => id > 0)
            : [];

        const payload = {
            neg_id: parseInt(this.formNeg.neg_id, 10),
            cod_neg: codNegLimpio,
            nombre: this.formNeg.nombre.trim(),
            slug: this.formNeg.slug || '',
            puesto: this.formNeg.puesto || '',
            mercado_id: mercadoId,
            celular_informes: this.formNeg.celular_informes || '',
            direccion: this.formNeg.direccion || '',
            img_logo: this.formNeg.img_logo || '',
            fecha_fin_premium: this.formNeg.fecha_fin_premium || '',
            rubros: rubrosIds
        };

        bloquear('Guardando cambios...');
        axios.post(apphost + '/neg/editar', payload)
            .then(r => {
                if ($.unblockUI) $.unblockUI();
                if (r.data && r.data.status === 'ok') {
                    $('#modalEditarNeg').modal('hide');
                    apprise(r.data.msg || 'Negocio actualizado correctamente');
                    this.listarNeg();
                } else {
                    apprise(r.data.msg || 'Error al editar negocio');
                }
            })
            .catch(err => {
                if ($.unblockUI) $.unblockUI();
                const msg = (err.response && err.response.data && err.response.data.msg)
                    ? err.response.data.msg
                    : 'Error de conexión al guardar';
                apprise(msg);
            });
    },

    toggleActivoNeg(neg_id, is_activo) {
        axios.post(apphost + '/neg/activo', { neg_id, is_activo })
            .then(r => {
                if (!r.data || r.data.status !== 'ok') {
                    apprise(r.data.msg || 'Error al actualizar estado');
                    this.listarNeg();
                }
            })
            .catch(() => {
                apprise('Error al cambiar estado');
                this.listarNeg();
            });
    },

    reiniciarNegocio(n) {
        this.negReiniciar = {
            neg_id: parseInt(n.neg_id, 10) || 0,
            nombre: n.nombre || '',
            total_cat_pos: parseInt(n.total_cat_pos, 10) || 0,
            total_subcat_pos: parseInt(n.total_subcat_pos, 10) || 0,
            total_items_pos: parseInt(n.total_items_pos, 10) || 0,
            total_cat_web: parseInt(n.total_cat_web, 10) || 0,
            total_subcat_web: parseInt(n.total_subcat_web, 10) || 0,
            total_items_web: parseInt(n.total_items_web, 10) || 0,
            total_sliders: parseInt(n.total_sliders, 10) || 0
        };
        this.reiniciarForm = {
            pos: false,
            web: false,
            sliders: false
        };
        $('#modalReiniciarNeg').modal('show');
    },

    seleccionarTodosReiniciar(estado) {
        const val = !!estado;
        this.reiniciarForm.pos = val;
        this.reiniciarForm.web = val;
        this.reiniciarForm.sliders = val;
    },

    confirmarReiniciarNegocio() {
        const seleccionados = [];
        if (this.reiniciarForm.pos) seleccionados.push('POS');
        if (this.reiniciarForm.web) seleccionados.push('Web');
        if (this.reiniciarForm.sliders) seleccionados.push('Sliders');

        if (seleccionados.length === 0) {
            apprise('Seleccione al menos una opción para reiniciar.');
            return;
        }

        const modulosTxt = seleccionados.join(', ');
        apprise(`¿Está seguro de aplicar soft delete en <b>${modulosTxt}</b> del negocio "${this.negReiniciar.nombre}"?`, { verify: true }, (r) => {
            if (!r) return;
            bloquear('Reiniciando módulos seleccionados...');
            axios.post(apphost + '/neg/reiniciar', {
                neg_id: this.negReiniciar.neg_id,
                pos: this.reiniciarForm.pos ? 1 : 0,
                web: this.reiniciarForm.web ? 1 : 0,
                sliders: this.reiniciarForm.sliders ? 1 : 0
            })
                .then(res => {
                    if ($.unblockUI) $.unblockUI();
                    if (res.data && res.data.status === 'ok') {
                        $('#modalReiniciarNeg').modal('hide');
                        apprise(res.data.msg || 'Reinicio completado correctamente');
                        this.listarNeg();
                    } else {
                        apprise(res.data.msg || 'No se pudo reiniciar');
                    }
                })
                .catch(err => {
                    if ($.unblockUI) $.unblockUI();
                    const msg = (err.response && err.response.data && err.response.data.msg)
                        ? err.response.data.msg
                        : 'Error de conexión al reiniciar';
                    apprise(msg);
                });
        });
    },

    eliminarNegocio(n) {
        apprise(`¿Desea eliminar el negocio "${n.nombre}"?`, { verify: true }, (r) => {
            if (!r) return;
            bloquear('Eliminando negocio...');
            axios.post(apphost + '/neg/eliminar', { neg_id: n.neg_id })
                .then(res => {
                    if ($.unblockUI) $.unblockUI();
                    if (res.data && res.data.status === 'ok') {
                        this.listarNeg();
                    } else {
                        apprise(res.data.msg || 'Error al eliminar');
                    }
                })
                .catch(() => {
                    if ($.unblockUI) $.unblockUI();
                    apprise('Error de conexión al eliminar');
                });
        });
    }
};