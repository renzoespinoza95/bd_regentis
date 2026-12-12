const appNeg = new Vue({
  el: '#appNeg',
  data: negState,
  computed: {
    resumenMesas() {
      const lista = Array.isArray(this.mesas) ? this.mesas : [];
      const porEstado = {};
      let activas = 0;

      lista.forEach(m => {
        if (m.estado) {
          const est = String(m.estado).toUpperCase();
          porEstado[est] = (porEstado[est] || 0) + 1;
        }
        if (parseInt(m.is_activo, 10) === 1) {
          activas++;
        }
      });

      return {
        total: lista.length,
        porEstado,
        activas
      };
    },
    resumenArbol() {
      const web = Array.isArray(this.arbolData.web) ? this.arbolData.web : [];
      const pos = Array.isArray(this.arbolData.pos) ? this.arbolData.pos : [];
      const sliders = Array.isArray(this.arbolData.sliders) ? this.arbolData.sliders : [];

      let itemsWeb = 0;
      web.forEach(c => {
        (c.subcategorias || []).forEach(s => {
          itemsWeb += Array.isArray(s.items) ? s.items.length : 0;
        });
      });

      let prodPos = 0;
      pos.forEach(c => {
        prodPos += Array.isArray(c.productos) ? c.productos.length : 0;
      });

      return {
        catWeb: web.length,
        itemsWeb,
        catPos: pos.length,
        prodPos,
        sliders: sliders.length
      };
    },
    resumenPosExport() {
      const pos = (this.posExportData && Array.isArray(this.posExportData.pos)) ? this.posExportData.pos : [];
      let subcategorias = 0;
      let productos = 0;
      let imagenes = 0;

      pos.forEach(c => {
        subcategorias += Array.isArray(c.subcategorias) ? c.subcategorias.length : 0;
        if (Array.isArray(c.productos)) {
          productos += c.productos.length;
          c.productos.forEach(p => {
            imagenes += Array.isArray(p.imagenes) ? p.imagenes.length : 0;
          });
        }
      });

      return {
        categorias: pos.length,
        subcategorias,
        productos,
        imagenes
      };
    }
  },
  methods: {
    ...uiHelpersMethods,
    ...negociosMethods,
    ...negociosLogoMethods,
    ...mercadosMethods,
    ...catMercadosMethods,
    ...propietariosMethods,
    ...mesasMethods,
    ...rubrosMethods,
    ...arbolMethods,
    ...posIOMethods
  },
  mounted() {
    this.listarNeg();
    this.cargarRubros();
    this.cargarMercados();
  },
  watch: {
    'nuevoNeg.nombre': function() {
      this.actualizarSlugNuevoNeg();
    }
  }
});