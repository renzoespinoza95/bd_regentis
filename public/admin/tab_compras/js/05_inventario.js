const inventarioMethods = {
  buscarInv(productId) {
    return this.inventario.find(x => x.product_id == productId);
  },

  listarInventario() {
    axios.get(`${this.apphost}/compras/inventario/listar`).then(r => {
      this.inventario = r.data.data || [];

      this.$nextTick(() => {
        if (!this.dtInv) {
          this.dtInv = $('#tablaInv').DataTable(this.opcionesDT({ order: [[0, 'asc']] }));

          const self = this;
          $('#tablaInv tbody')
            .on('click', 'a.detalle', function (e) {
              e.preventDefault();
              const it = self.buscarInv($(this).data('id'));
              if (it) self.abrirDetalleInv(it);
            })
            .on('click', 'a.ajuste', function (e) {
              e.preventDefault();
              const it = self.buscarInv($(this).data('id'));
              if (it) self.abrirAjuste(it);
            })
            .on('click', 'a.limites', function (e) {
              e.preventDefault();
              const it = self.buscarInv($(this).data('id'));
              if (it) self.abrirLimites(it);
            });
        }

        this.dtInv.clear();
        this.inventario.forEach(i => {
          const stock = parseInt(i.stock_actual, 10) || 0;
          const min = parseInt(i.stock_min, 10) || 0;

          const icono = stock > min
            ? '<i class="fa fa-thumbs-up" style="color:green"></i>'
            : '<i class="fa fa-thumbs-down" style="color:red"></i>';

          const acciones = `
            <div class="btn-group">
              <button class="btn btn-mini btn-primary dropdown-toggle" data-toggle="dropdown">
                Opciones <span class="caret"></span>
              </button>
              <ul class="dropdown-menu">
                <li><a href="#" class="detalle" data-id="${i.product_id}">Detalle y movimientos</a></li>
                <li><a href="#" class="ajuste" data-id="${i.product_id}">Ajustar stock</a></li>
                <li><a href="#" class="limites" data-id="${i.product_id}">Establecer límites</a></li>
              </ul>
            </div>`;

          this.dtInv.row.add([
            this.esc(i.producto),
            `${stock} &nbsp;${icono}`,
            min,
            i.stock_max,
            acciones
          ]);
        });
        this.dtInv.draw(false);
      });
    }).catch(this.mostrarError);
  },

  /* ---------- Detalle + movimientos del producto ---------- */
  abrirDetalleInv(it) {
    this.invSel = JSON.parse(JSON.stringify(it));
    this.invMovs = [];
    this.abrirModal('#modalDetalleInv');

    axios.get(`${this.apphost}/compras/movimientos`, {
      params: { product_id: it.product_id, limit: 300 }
    }).then(r => {
      this.invMovs = r.data.data || [];
    }).catch(this.mostrarError);
  },

  /* ---------- Ajuste por conteo físico ---------- */
  abrirAjuste(it) {
    this.ajuste = {
      product_id: it.product_id,
      producto: it.producto,
      stock_actual: parseInt(it.stock_actual, 10) || 0,
      stock_real: parseInt(it.stock_actual, 10) || 0
    };
    this.abrirModal('#modalAjusteInv');
  },

  guardarAjuste() {
    const real = this.ajuste.stock_real;
    if (real === null || real === '' || !Number.isInteger(Number(real)) || Number(real) < 0) {
      this.avisar('Ingrese un stock real válido (entero mayor o igual a 0)');
      return;
    }

    axios.post(`${this.apphost}/compras/inventario/ajuste`, {
      product_id: this.ajuste.product_id,
      stock_real: Number(real)
    }).then(() => {
      this.cerrarModal('#modalAjusteInv');
      this.listarInventario();
      this.cargarProductos();
    }).catch(this.mostrarError);
  },

  /* ---------- Límites ---------- */
  abrirLimites(it) {
    this.limites = {
      product_id: it.product_id,
      producto: it.producto,
      stock_min: parseInt(it.stock_min, 10) || 0,
      stock_max: parseInt(it.stock_max, 10) || 0
    };
    this.abrirModal('#modalLimitesInv');
  },

  guardarLimites() {
    axios.post(`${this.apphost}/compras/inventario/limites`, {
      product_id: this.limites.product_id,
      stock_min: Number(this.limites.stock_min) || 0,
      stock_max: Number(this.limites.stock_max) || 0
    }).then(() => {
      this.cerrarModal('#modalLimitesInv');
      this.listarInventario();
    }).catch(this.mostrarError);
  }
};