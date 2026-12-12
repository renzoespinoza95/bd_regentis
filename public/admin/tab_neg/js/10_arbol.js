const arbolMethods = {
  abrirModalArbol(n) {
    this.negArbol = {
      neg_id: parseInt(n.neg_id, 10),
      nombre: n.nombre || ''
    };
    this.arbolFiltro = '';
    this.arbolError = '';
    this.arbolNodoSeleccionado = null;
    this.arbolExpandidos = {
      root_web: true,
      root_pos: true,
      root_sliders: true
    };
    this.cargarArbolContenido().then(() => {
      $('#modalArbolContenido').modal('show');
    });
  },

  cargarArbolContenido() {
    if (!this.negArbol || !this.negArbol.neg_id) return Promise.resolve();
    this.arbolCargando = true;
    this.arbolError = '';
    this.bloquear('Cargando árbol de contenido...');

    return axios.get(`${this.apphost}/xoxo/arbol_contenido/obtener`, {
      params: { neg_id: this.negArbol.neg_id }
    })
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          this.arbolData = {
            negocio: r.data.negocio || null,
            web: Array.isArray(r.data.web) ? r.data.web : [],
            pos: Array.isArray(r.data.pos) ? r.data.pos : [],
            sliders: Array.isArray(r.data.sliders) ? r.data.sliders : []
          };
          this.expandirPrimerNivelArbol();
        } else {
          this.arbolError = (r.data && r.data.msg) || 'No se pudo obtener el árbol de contenido';
        }
      })
      .catch(err => {
        console.error('Error al obtener árbol:', err);
        this.arbolError = (err.response && err.response.data && err.response.data.msg)
          ? err.response.data.msg
          : 'Error de conexión al consultar /xoxo/arbol_contenido/obtener';
      })
      .finally(() => {
        this.arbolCargando = false;
        $.unblockUI();
      });
  },

  expandirPrimerNivelArbol() {
    const exp = {
      root_web: true,
      root_pos: true,
      root_sliders: true
    };
    (this.arbolData.web || []).forEach((cat, cIdx) => {
      exp['wcat_' + cIdx] = true;
    });
    (this.arbolData.pos || []).forEach((pcat, pIdx) => {
      exp['pcat_' + pIdx] = true;
    });
    this.arbolExpandidos = exp;
  },

  expandirTodoArbol() {
    const exp = {
      root_web: true,
      root_pos: true,
      root_sliders: true
    };
    (this.arbolData.web || []).forEach((cat, cIdx) => {
      exp['wcat_' + cIdx] = true;
      (cat.subcategorias || []).forEach((sub, sIdx) => {
        exp['wsub_' + cIdx + '_' + sIdx] = true;
        (sub.items || []).forEach((it, iIdx) => {
          exp['wit_' + cIdx + '_' + sIdx + '_' + iIdx] = true;
        });
      });
    });
    (this.arbolData.pos || []).forEach((pcat, pIdx) => {
      exp['pcat_' + pIdx] = true;
      exp['psubs_' + pIdx] = true;
      (pcat.productos || []).forEach((prod, prIdx) => {
        exp['pprod_' + pIdx + '_' + prIdx] = true;
      });
    });
    this.arbolExpandidos = exp;
  },

  contraerTodoArbol() {
    this.arbolExpandidos = {
      root_web: false,
      root_pos: false,
      root_sliders: false
    };
  },

  toggleNodoArbol(key) {
    const actual = !!this.arbolExpandidos[key];
    this.$set(this.arbolExpandidos, key, !actual);
  },

  estaNodoExpandido(key) {
    if (this.arbolFiltro && this.arbolFiltro.trim() !== '') {
      return true;
    }
    return !!this.arbolExpandidos[key];
  },

  coincideFiltroArbol(nodo) {
    const q = (this.arbolFiltro || '').trim().toLowerCase();
    if (!q) return true;
    try {
      return JSON.stringify(nodo).toLowerCase().includes(q);
    } catch (e) {
      return true;
    }
  },

  seleccionarNodoArbol(tipo, titulo, datos) {
    let imagenUrl = '';
    if (datos && typeof datos === 'object') {
      imagenUrl = datos.img_logo || datos.url || datos.img_url || datos.image_url || datos.imagen || '';
    }
    this.arbolNodoSeleccionado = {
      tipo: tipo,
      titulo: titulo,
      imagenUrl: imagenUrl,
      datos: datos
    };
  },

  formatearJsonNodo(obj) {
    try {
      return JSON.stringify(obj, null, 2);
    } catch (e) {
      return String(obj || '');
    }
  }
};