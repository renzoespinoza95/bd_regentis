const comprasMethods = {
  /* ---------- Arranque y navegación ---------- */
  cargarTodo() {
    this.filtroMov.fecha_ini = this.haceDias(30);
    this.filtroMov.fecha_fin = this.fechaHoy();
    this.cargarProveedores();
    this.cargarProductos();
    this.listar();
  },

  cambiarVista(v) {
    this.vista = v;
    // Se recarga al mostrar, así el stock siempre está al día
    this.$nextTick(() => {
      if (v === 'inventario') this.listarInventario();
      if (v === 'movimientos') this.buscarMovimientos();
    });
  },

  /* ---------- Catálogos ---------- */
  cargarProveedores() {
    return axios.get(`${this.apphost}/compras/proveedores`)
      .then(r => { this.proveedores = r.data.data || []; })
      .catch(this.mostrarError);
  },

  cargarProductos() {
    return axios.get(`${this.apphost}/compras/productos`)
      .then(r => { this.productos = r.data.data || []; })
      .catch(this.mostrarError);
  },

  /* ---------- Listado de compras ----------
   * Columnas: 0 Acciones | 1 ID | 2 Proveedor | 3 Fecha | 4 Total */
  listar() {
    axios.get(`${this.apphost}/compras/listar`).then(r => {
      this.compras = r.data.data || [];

      this.$nextTick(() => {
        if (!this.dt) {
          this.dt = $('#tablaCompra').DataTable(this.opcionesDT({
            order: [[1, 'desc']],
            columnDefs: [{ orderable: false, searchable: false, targets: 0 }]
          }));

          const self = this;
          $('#tablaCompra tbody')
            .on('click', 'a.detalle', function (e) {
              e.preventDefault();
              self.abrirDetalle($(this).data('id'));
            })
            .on('click', 'a.editar', function (e) {
              e.preventDefault();
              const c = self.compras.find(x => x.compra_id == $(this).data('id'));
              if (c) self.abrirEditar(c);
            })
            .on('click', 'a.add-items', function (e) {
              e.preventDefault();
              const c = self.compras.find(x => x.compra_id == $(this).data('id'));
              if (c) self.abrirAgregarProductos(c);
            })
            .on('click', 'a.eliminar', function (e) {
              e.preventDefault();
              const c = self.compras.find(x => x.compra_id == $(this).data('id'));
              if (c) self.eliminarCompra(c);
            });
        }

        this.dt.clear();
        this.compras.forEach(c => {
          const acciones = `
            <div class="btn-group">
              <button class="btn btn-mini btn-turquesa dropdown-toggle" data-toggle="dropdown">
                <i class="fa fa-cog"></i> Opciones <span class="caret"></span>
              </button>
              <ul class="dropdown-menu">
                <li><a href="#" class="detalle" data-id="${c.compra_id}">Detalle</a></li>
                <li><a href="#" class="editar" data-id="${c.compra_id}">Editar</a></li>
                <li><a href="#" class="add-items" data-id="${c.compra_id}">Agregar productos</a></li>
                <li><a href="#" class="eliminar" data-id="${c.compra_id}">Eliminar</a></li>
              </ul>
            </div>`;

          // El span oculto permite ordenar por fecha real
          const fecha = `<span style="display:none">${this.esc(c.fecha_compra)}</span>${this.formatearFechaHora(c.fecha_compra)}`;

          this.dt.row.add([
            acciones,
            c.compra_id,
            this.esc(c.razon_social),
            fecha,
            this.dinero(c.total)
          ]);
        });
        this.dt.draw(false);
      });
    }).catch(this.mostrarError);
  },

  /* ---------- Crear ---------- */
  abrirModalCrear() {
    this.nuevo = { proveedor: null, fecha_compra: this.fechaHoy(), observaciones: '', items: [] };
    this.lineaNueva = { producto: null, costo_unitario: 0, cantidad: 1 };
    this.abrirModal('#modalCrearCompra');
  },

  crearCompra() {
    if (!this.nuevo.proveedor || !this.nuevo.proveedor.proveedor_id) {
      this.avisar('Debe seleccionar proveedor');
      return;
    }
    if (this.nuevo.items.length === 0) {
      this.avisar('Debe agregar al menos un producto');
      return;
    }

    const fecha = this.nuevo.fecha_compra || this.fechaHoy();

    this.bloquearUI('Guardando compra...');
    axios.post(`${this.apphost}/compras/crear`, {
      proveedor_id: Number(this.nuevo.proveedor.proveedor_id),
      fecha_compra: `${fecha} ${this.horaActual()}`,
      observaciones: this.nuevo.observaciones || '',
      items: this.nuevo.items.map(it => ({
        product_id: it.product_id,
        cantidad: it.cantidad,
        costo_unitario: it.costo_unitario
      }))
    }).then(() => {
      this.desbloquearUI();
      this.cerrarModal('#modalCrearCompra');
      this.listar();
      this.cargarProductos();
    }).catch(this.mostrarError);
  },

  /* ---------- Detalle ---------- */
  abrirDetalle(id) {
    axios.get(`${this.apphost}/compras/detalle/${id}`).then(r => {
      this.detalle = r.data.data;
      this.abrirModal('#modalDetalleCompra');
    }).catch(this.mostrarError);
  },

  /* ---------- Editar ---------- */
  abrirEditar(c) {
    let fechaSolo = '';
    let horaOriginal = '';
    if (c.fecha_compra) {
      const partes = c.fecha_compra.split(' ');
      fechaSolo = partes[0];
      horaOriginal = partes[1] || '';
    }

    const proveedorActual = this.proveedores.find(p => p.proveedor_id == c.proveedor_id) || null;

    this.form = {
      compra_id: c.compra_id,
      proveedor: proveedorActual,
      fecha_compra: fechaSolo,
      hora_original: horaOriginal,
      observaciones: c.observaciones || ''
    };
    this.abrirModal('#modalEditarCompra');
  },

  guardarEdicion() {
    if (!this.form.proveedor || !this.form.proveedor.proveedor_id) {
      this.avisar('Debe seleccionar proveedor');
      return;
    }

    const hora = this.form.hora_original || this.horaActual();
    const fechaFinal = this.form.fecha_compra ? `${this.form.fecha_compra} ${hora}` : '';

    axios.post(`${this.apphost}/compras/editar`, {
      compra_id: this.form.compra_id,
      proveedor_id: Number(this.form.proveedor.proveedor_id),
      fecha_compra: fechaFinal,
      observaciones: this.form.observaciones
    }).then(() => {
      this.cerrarModal('#modalEditarCompra');
      this.listar();
    }).catch(this.mostrarError);
  },

  /* ---------- Eliminar ---------- */
  eliminarCompra(c) {
    this.confirmar(
      `¿Eliminar la compra #${c.compra_id}? Se descontará del inventario lo que ingresó.`,
      () => {
        this.bloquearUI('Eliminando compra...');
        axios.post(`${this.apphost}/compras/eliminar`, { compra_id: c.compra_id })
          .then(() => {
            this.desbloquearUI();
            this.listar();
            this.cargarProductos();
          })
          .catch(this.mostrarError);
      }
    );
  },

  /* ---------- Proveedores ---------- */
  abrirModalProveedor() {
    this.provForm = { nombre: '', ruc: '', telefono: '', direccion: '', email: '' };
    this.abrirModal('#modalProveedor');
  },

  // Llena todos los campos del proveedor con datos aleatorios (para pruebas)
  llenarProveedorRandom() {
    const pick = arr => arr[Math.floor(Math.random() * arr.length)];
    const num = n => Array.from({ length: n }, () => Math.floor(Math.random() * 10)).join('');

    const rubro = pick(['Distribuidora', 'Comercial', 'Inversiones', 'Importaciones', 'Abarrotes', 'Representaciones', 'Corporación']);
    const marca = pick(['Norte', 'Andina', 'Pacífico', 'Del Sol', 'Los Olivos', 'Central', 'Lima Sur', 'Imperial']);
    const forma = pick(['SAC', 'EIRL', 'SRL']);

    const slug = (rubro + marca)
      .toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]/g, '');

    this.provForm = {
      nombre: `${rubro} ${marca} ${forma}`,
      ruc: '20' + num(9),
      telefono: '9' + num(8),
      direccion: `${pick(['Av.', 'Jr.', 'Calle'])} ${pick(['Los Pinos', 'Grau', 'Bolívar', 'Las Flores', 'San Martín', 'Túpac Amaru'])} ${Math.floor(Math.random() * 900) + 100}, ${pick(['Callao', 'Independencia', 'Los Olivos', 'San Miguel', 'Comas'])}`,
      email: `ventas@${slug}.com`
    };
  },

  guardarProveedor() {
    if (!this.provForm.nombre.trim()) {
      this.avisar('El nombre del proveedor es obligatorio');
      return;
    }
    axios.post(`${this.apphost}/compras/proveedor/crear`, this.provForm)
      .then(() => {
        this.cerrarModal('#modalProveedor');
        this.cargarProveedores();
      })
      .catch(this.mostrarError);
  }
};