const comprasState = {
  apphost: typeof apphost !== 'undefined' ? apphost : '',
  vista: 'compras',               // compras | inventario | movimientos

  // ---------- Compras ----------
  compras: [],
  proveedores: [],
  productos: [],
  nuevo: { proveedor: null, fecha_compra: '', observaciones: '', items: [] },
  lineaNueva: { producto: null, costo_unitario: 0, cantidad: 1 },
  form: { compra_id: null, proveedor: null, fecha_compra: '', hora_original: '', observaciones: '' },
  detalle: { cabecera: {}, detalle: [] },
  compraAdd: { compra_id: null, existentes: [], items_nuevos: [] },
  lineaAdd: { producto: null, costo_unitario: 0, cantidad: 1 },
  provForm: { nombre: '', ruc: '', telefono: '', direccion: '', email: '' },
  filtro: { fecha_ini: '', fecha_fin: '' },

  // ---------- Inventario ----------
  inventario: [],
  invSel: { product_id: null, producto: '', stock_actual: 0, stock_min: 0, stock_max: 0 },
  invMovs: [],
  ajuste: { product_id: null, producto: '', stock_actual: 0, stock_real: null },
  limites: { product_id: null, producto: '', stock_min: 0, stock_max: 0 },

  // ---------- Movimientos ----------
  movimientos: [],
  filtroMov: { producto: null, tipo: '', origen: '', fecha_ini: '', fecha_fin: '' },

  // DataTables
  dt: null,
  dtInv: null,
  dtMov: null
};