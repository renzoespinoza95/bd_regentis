const mesasMethods = {
  abrirModalMesas(n) {
    this.negMesas = {
      neg_id: parseInt(n.neg_id, 10),
      nombre: n.nombre || ''
    };
    this.nuevaMesaBatch = {
      cantidad: 5,
      prefijo: 'Mesa',
      capacidad: 4
    };
    this.listarMesas().then(() => {
      $('#modalMesas').modal('show');
    });
  },

  badgeEstadoMesaClass(estado) {
    const est = String(estado || '').toUpperCase();
    if (est === 'LIBRE' || est === 'DISPONIBLE') return 'label label-success';
    if (est === 'OCUPADA' || est === 'OCUPADO') return 'label label-important';
    if (est === 'RESERVADA' || est === 'RESERVADO') return 'label label-warning';
    return 'label';
  },

  listarMesas() {
    if (!this.negMesas || !this.negMesas.neg_id) return Promise.resolve();
    this.bloquear('Cargando mesas...');
    return axios.post(`${this.apphost}/QQvN/mesas/listar`, { neg_id: this.negMesas.neg_id })
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          this.mesas = r.data.rows || [];
          if (Array.isArray(r.data.estados) && r.data.estados.length > 0) {
            this.mesasEstados = r.data.estados;
          }
          if (r.data.has_cols) {
            this.mesasHasCols = Object.assign({}, this.mesasHasCols, r.data.has_cols);
          }
          this.$nextTick(() => {
            this.renderTablaMesas();
          });
        } else {
          apprise((r.data && r.data.msg) || 'Error al cargar mesas');
        }
      })
      .catch(err => {
        console.error(err);
        const msg = err.response && err.response.data && err.response.data.msg
          ? err.response.data.msg
          : 'Error al cargar mesas';
        apprise(msg);
      })
      .finally(() => {
        $.unblockUI();
      });
  },

  renderTablaMesas() {
    if (!this.dtMesas) {
      this.dtMesas = $('#tablaMesas').DataTable({
        language: (typeof dt_language !== 'undefined' ? dt_language : undefined),
        scrollX: true,
        destroy: true,
        pageLength: 25,
        order: [[1, 'asc']],
        columnDefs: [
          { orderable: false, targets: [0, 4, 5] }
        ]
      });

      const self = this;
      $('#tablaMesas tbody')
        .on('click', 'a.editar-mesa', function (e) {
          e.preventDefault();
          const id = parseInt($(this).data('id'), 10);
          const row = self.mesas.find(x => parseInt(x.mesa_id, 10) === id);
          if (row) self.abrirModalEditarMesa(row);
        })
        .on('click', 'a.eliminar-mesa', function (e) {
          e.preventDefault();
          const id = parseInt($(this).data('id'), 10);
          const row = self.mesas.find(x => parseInt(x.mesa_id, 10) === id);
          if (row) self.eliminarMesa(row);
        })
        .on('change', '.select-estado-mesa', function () {
          const mesa_id = parseInt($(this).data('id'), 10);
          const estado = $(this).val();
          self.cambiarEstadoMesa(mesa_id, estado);
        })
        .on('change', '.toggle-activo-mesa', function () {
          const mesa_id = parseInt($(this).data('id'), 10);
          const is_activo = $(this).is(':checked') ? 1 : 0;
          self.toggleActivoMesa(mesa_id, is_activo);
        });
    }

    this.dtMesas.clear();

    this.mesas.forEach(m => {
      const acciones = `
        <div class="btn-group">
          <button class="btn btn-mini dropdown-toggle" data-toggle="dropdown" style="background-color: #17a2b8; border-color: #138496; color: #ffffff; text-shadow: none;">
            <i class="icon-cog icon-white"></i> <span class="caret" style="border-top-color: #ffffff;"></span>
          </button>
          <ul class="dropdown-menu">
            <li><a href="#" class="editar-mesa" data-id="${m.mesa_id}"><i class="icon-pencil"></i> Editar</a></li>
            <li><a href="#" class="eliminar-mesa" data-id="${m.mesa_id}" style="color:#b94a48;"><i class="icon-trash"></i> Eliminar</a></li>
          </ul>
        </div>
      `;

      const tituloMesa = m.nombre
        ? `<b>${m.nombre}</b>${m.numero ? ` <small class="muted">(N° ${m.numero})</small>` : ''}`
        : (m.numero ? `<b>Mesa ${m.numero}</b>` : `<b>Mesa #${m.mesa_id}</b>`);
      const subDetalle = (m.ubicacion || m.descripcion)
        ? `<div style="font-size:11px; color:#666;">${m.ubicacion || m.descripcion}</div>`
        : '';

      const capHtml = (m.capacidad !== undefined && m.capacidad !== null)
        ? `<span class="badge badge-info">${m.capacidad} pers.</span>`
        : '<span class="muted">-</span>';

      let estadoHtml = '<span class="muted">-</span>';
      if (m.estado !== undefined && m.estado !== null) {
        const badgeCls = this.badgeEstadoMesaClass(m.estado);
        const optionsHtml = this.mesasEstados.map(est => {
          const sel = String(est).toUpperCase() === String(m.estado).toUpperCase() ? 'selected' : '';
          return `<option value="${est}" ${sel}>${est}</option>`;
        }).join('');
        estadoHtml = `
          <div style="display:flex; align-items:center; gap:6px;">
            <span class="${badgeCls}">${m.estado}</span>
            <select class="select-estado-mesa input-small" data-id="${m.mesa_id}" style="margin:0; height:24px; font-size:11px;">
              ${optionsHtml}
            </select>
          </div>
        `;
      }

      const activoHtml = (m.is_activo !== undefined && m.is_activo !== null)
        ? `
          <label class="switch-mini">
            <input type="checkbox" class="toggle-activo-mesa" data-id="${m.mesa_id}" ${parseInt(m.is_activo, 10) === 1 ? 'checked' : ''}>
            <span></span>
          </label>
        `
        : '<span class="muted">-</span>';

      const fechaHtml = m.fecha_creacion ? String(m.fecha_creacion) : '-';

      this.dtMesas.row.add([
        acciones,
        m.mesa_id,
        tituloMesa + subDetalle,
        capHtml,
        estadoHtml,
        activoHtml,
        fechaHtml
      ]);
    });

    this.dtMesas.draw(false);
  },

  crearMesasCantidad() {
    const cantidad = parseInt(this.nuevaMesaBatch.cantidad, 10) || 0;
    if (cantidad <= 0 || cantidad > 100) {
      return apprise('Ingresa una cantidad válida de mesas (entre 1 y 100)');
    }

    const payload = {
      neg_id: this.negMesas.neg_id,
      cantidad: cantidad,
      prefijo: (this.nuevaMesaBatch.prefijo || 'Mesa').trim() || 'Mesa',
      capacidad: parseInt(this.nuevaMesaBatch.capacidad, 10) || 4
    };

    this.bloquear(`Creando ${cantidad} mesa(s)...`);
    axios.post(`${this.apphost}/QQvN/mesas/crear_cantidad`, payload)
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          apprise(r.data.msg || 'Mesas creadas correctamente');
          this.listarMesas();
        } else {
          $.unblockUI();
          apprise((r.data && r.data.msg) || 'No se pudieron crear las mesas');
        }
      })
      .catch(err => {
        $.unblockUI();
        const msg = err.response && err.response.data && err.response.data.msg
          ? err.response.data.msg
          : 'Error al crear mesas';
        apprise(msg);
      });
  },

  cambiarEstadoMesa(mesa_id, estado) {
    axios.post(`${this.apphost}/QQvN/mesas/estado`, {
      neg_id: this.negMesas.neg_id,
      mesa_id: mesa_id,
      estado: estado
    })
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          const item = this.mesas.find(x => parseInt(x.mesa_id, 10) === parseInt(mesa_id, 10));
          if (item) item.estado = estado;
          this.renderTablaMesas();
        } else {
          apprise((r.data && r.data.msg) || 'Error al actualizar estado de la mesa');
          this.listarMesas();
        }
      })
      .catch(() => {
        apprise('Error de conexión al cambiar estado');
        this.listarMesas();
      });
  },

  toggleActivoMesa(mesa_id, is_activo) {
    axios.post(`${this.apphost}/QQvN/mesas/activo`, {
      neg_id: this.negMesas.neg_id,
      mesa_id: mesa_id,
      is_activo: is_activo
    })
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          const item = this.mesas.find(x => parseInt(x.mesa_id, 10) === parseInt(mesa_id, 10));
          if (item) item.is_activo = is_activo;
        } else {
          apprise((r.data && r.data.msg) || 'Error al actualizar estado activo');
          this.listarMesas();
        }
      })
      .catch(() => {
        apprise('Error de conexión al actualizar estado');
        this.listarMesas();
      });
  },

  abrirModalEditarMesa(m) {
    this.formMesa = {
      mesa_id: parseInt(m.mesa_id, 10),
      numero: m.numero !== undefined && m.numero !== null ? parseInt(m.numero, 10) : 1,
      nombre: m.nombre || '',
      capacidad: m.capacidad !== undefined && m.capacidad !== null ? parseInt(m.capacidad, 10) : 4,
      estado: m.estado || (this.mesasEstados[0] || 'LIBRE'),
      ubicacion: m.ubicacion || '',
      descripcion: m.descripcion || '',
      is_activo: m.is_activo !== undefined && m.is_activo !== null ? parseInt(m.is_activo, 10) : 1
    };
    $('#modalMesas').modal('hide');
    setTimeout(() => { $('#modalEditarMesa').modal('show'); }, 250);
  },

  cerrarModalEditarMesa() {
    $('#modalEditarMesa').modal('hide');
    setTimeout(() => { $('#modalMesas').modal('show'); }, 250);
  },

  guardarEdicionMesa() {
    const payload = {
      neg_id: this.negMesas.neg_id,
      mesa_id: parseInt(this.formMesa.mesa_id, 10),
      numero: parseInt(this.formMesa.numero, 10) || 0,
      nombre: (this.formMesa.nombre || '').trim(),
      capacidad: parseInt(this.formMesa.capacidad, 10) || 4,
      estado: this.formMesa.estado,
      ubicacion: (this.formMesa.ubicacion || '').trim(),
      descripcion: (this.formMesa.descripcion || '').trim(),
      is_activo: parseInt(this.formMesa.is_activo, 10) ? 1 : 0
    };

    this.bloquear('Guardando cambios...');
    axios.post(`${this.apphost}/QQvN/mesas/editar`, payload)
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          $('#modalEditarMesa').modal('hide');
          apprise('Mesa actualizada correctamente');
        } else {
          apprise((r.data && r.data.msg) || 'Error al actualizar mesa');
        }
      })
      .catch(err => {
        const msg = err.response && err.response.data && err.response.data.msg
          ? err.response.data.msg
          : 'Error al guardar cambios de la mesa';
        apprise(msg);
      })
      .finally(() => {
        $.unblockUI();
        this.listarMesas().then(() => {
          $('#modalMesas').modal('show');
        });
      });
  },

  eliminarMesa(m) {
    const labelMesa = m.nombre || `Mesa #${m.mesa_id}`;
    apprise(`¿Eliminar <b>${labelMesa}</b>?`, { confirm: true }, ok => {
      if (!ok) return;
      this.bloquear('Eliminando mesa...');
      axios.post(`${this.apphost}/QQvN/mesas/eliminar`, {
        neg_id: this.negMesas.neg_id,
        mesa_id: m.mesa_id
      })
        .then(r => {
          if (r.data && r.data.status === 'ok') {
            apprise('Mesa eliminada');
            this.listarMesas();
          } else {
            $.unblockUI();
            apprise((r.data && r.data.msg) || 'Error al eliminar mesa');
          }
        })
        .catch(() => {
          $.unblockUI();
          apprise('Error de conexión al eliminar mesa');
        });
    });
  }
};