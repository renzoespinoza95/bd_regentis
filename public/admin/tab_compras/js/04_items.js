const itemsMethods = {
  /* Agrega una línea (producto + costo + cantidad) a una lista de ítems */
  agregarLinea(lista, linea) {
    if (!linea.producto || !linea.producto.product_id) {
      this.avisar('Seleccione un producto');
      return;
    }
    const cantidad = parseInt(linea.cantidad, 10);
    const costo = parseFloat(linea.costo_unitario);

    if (!(cantidad > 0)) {
      this.avisar('Cantidad inválida');
      return;
    }
    if (isNaN(costo) || costo < 0) {
      this.avisar('Costo inválido');
      return;
    }

    lista.push({
      product_id: linea.producto.product_id,
      producto: linea.producto.name,
      cantidad: cantidad,
      costo_unitario: costo
    });

    linea.producto = null;
    linea.cantidad = 1;
    linea.costo_unitario = 0;
  },

  /* ---------- Nueva compra ---------- */
  agregarLineaNueva() {
    this.agregarLinea(this.nuevo.items, this.lineaNueva);
  },

  quitarLineaNueva(i) {
    this.nuevo.items.splice(i, 1);
  },

  /* ---------- Agregar productos a una compra existente ---------- */
  abrirAgregarProductos(c) {
    this.compraAdd = { compra_id: c.compra_id, existentes: [], items_nuevos: [] };
    this.lineaAdd = { producto: null, costo_unitario: 0, cantidad: 1 };

    axios.get(`${this.apphost}/compras/detalle/${c.compra_id}`).then(r => {
      this.compraAdd.existentes = r.data.data.detalle || [];
      this.abrirModal('#modalAddItems');
    }).catch(this.mostrarError);
  },

  agregarLineaAdd() {
    this.agregarLinea(this.compraAdd.items_nuevos, this.lineaAdd);
  },

  quitarLineaAdd(i) {
    this.compraAdd.items_nuevos.splice(i, 1);
  },

  guardarAddItems() {
    if (this.compraAdd.items_nuevos.length === 0) {
      this.avisar('Agregue al menos un producto');
      return;
    }

    this.bloquearUI('Guardando productos...');
    axios.post(`${this.apphost}/compras/agregar-items`, {
      compra_id: this.compraAdd.compra_id,
      items: this.compraAdd.items_nuevos.map(it => ({
        product_id: it.product_id,
        cantidad: it.cantidad,
        costo_unitario: it.costo_unitario
      }))
    }).then(() => {
      this.desbloquearUI();
      this.cerrarModal('#modalAddItems');
      this.listar();
      this.cargarProductos();
    }).catch(this.mostrarError);
  }
};