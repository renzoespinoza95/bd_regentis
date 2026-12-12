const movimientosMethods = {
  limpiarFiltroMov() {
    this.filtroMov = {
      producto: null,
      tipo: '',
      origen: '',
      fecha_ini: this.haceDias(30),
      fecha_fin: this.fechaHoy()
    };
    this.buscarMovimientos();
  },

  buscarMovimientos() {
    const f = this.filtroMov;
    const params = {};
    if (f.producto && f.producto.product_id) params.product_id = f.producto.product_id;
    if (f.tipo) params.tipo = f.tipo;
    if (f.origen) params.origen = f.origen;
    if (f.fecha_ini) params.ini = f.fecha_ini;
    if (f.fecha_fin) params.fin = f.fecha_fin;

    axios.get(`${this.apphost}/compras/movimientos`, { params }).then(r => {
      this.movimientos = r.data.data || [];

      this.$nextTick(() => {
        if (!this.dtMov) {
          this.dtMov = $('#tablaMov').DataTable(this.opcionesDT({ order: [[0, 'desc']] }));
        }

        this.dtMov.clear();
        this.movimientos.forEach(m => {
          const signo = m.tipo === 'SALIDA' ? '-' : (m.tipo === 'ENTRADA' ? '+' : '');
          const fecha = `<span style="display:none">${this.esc(m.fecha)}</span>${this.formatearFechaHora(m.fecha)}`;

          this.dtMov.row.add([
            fecha,
            this.esc(m.producto),
            this.etiquetaTipo(m.tipo),
            this.esc(m.origen),
            `${signo}${m.cantidad}`,
            this.dinero(m.precio_unitario),
            m.stock_resultante,
            this.esc(this.referenciaTexto(m))
          ]);
        });
        this.dtMov.draw(false);
      });
    }).catch(this.mostrarError);
  }
};