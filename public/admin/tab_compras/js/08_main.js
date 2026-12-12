new Vue({
  el: '#appCompra',
  delimiters: ['[[', ']]'],   // evita el choque con las llaves dobles de Mustache
  data: comprasState,

  computed: {
    totalNuevo() {
      return this.nuevo.items.reduce((s, it) => s + (Number(it.cantidad) * Number(it.costo_unitario)), 0);
    },
    totalAdd() {
      return this.compraAdd.items_nuevos.reduce((s, it) => s + (Number(it.cantidad) * Number(it.costo_unitario)), 0);
    },
    diferencia() {
      if (this.ajuste.stock_real === null || this.ajuste.stock_real === '') return 0;
      return Number(this.ajuste.stock_real) - Number(this.ajuste.stock_actual);
    },
    // Opciones de los v-select de producto
    productosSelect() {
      return this.productos.map(p => ({
        product_id: p.product_id,
        name: p.name,
        costo_sugerido: parseFloat(p.costo_sugerido || p.price || 0),
        stock: p.stock,
        label: `${p.name} (stock ${p.stock})`
      }));
    }
  },

  methods: {
    ...comprasUiHelpers,
    ...comprasMethods,
    ...itemsMethods,
    ...inventarioMethods,
    ...movimientosMethods,
    ...reportesMethods
  },

  watch: {
    // Al elegir producto se sugiere el último costo de compra
    'lineaNueva.producto'(p) {
      this.lineaNueva.costo_unitario = p ? (Number(p.costo_sugerido) || 0) : 0;
    },
    'lineaAdd.producto'(p) {
      this.lineaAdd.costo_unitario = p ? (Number(p.costo_sugerido) || 0) : 0;
    }
  },

  mounted() {
    this.cargarTodo();
  }
});