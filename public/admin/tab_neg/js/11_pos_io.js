const posIOMethods = {
  abrirModalPosIO(n) {
    this.negPosIO = {
      neg_id: parseInt(n.neg_id, 10),
      cod_neg: (n.cod_neg || '').trim(),
      nombre: n.nombre || '',
      slug: n.slug || ''
    };
    this.posIOTab = 'exportar';
    this.posExportValido = false;
    this.posExportError = '';
    this.posExportData = null;
    this.posExportTexto = '';
    this.limpiarImportPos();

    this.cargarExportPos().then(() => {
      $('#modalPosExportImport').modal('show');
    });
  },

  extraerCodNegJson(obj) {
    if (!obj || typeof obj !== 'object') return '';
    if (obj.cod_neg !== undefined && obj.cod_neg !== null && String(obj.cod_neg).trim() !== '') {
      return String(obj.cod_neg).trim();
    }
    if (obj.negocio && typeof obj.negocio === 'object' && obj.negocio.cod_neg !== undefined && obj.negocio.cod_neg !== null && String(obj.negocio.cod_neg).trim() !== '') {
      return String(obj.negocio.cod_neg).trim();
    }
    if (obj.contenido && typeof obj.contenido === 'object') {
      if (obj.contenido.cod_neg !== undefined && obj.contenido.cod_neg !== null && String(obj.contenido.cod_neg).trim() !== '') {
        return String(obj.contenido.cod_neg).trim();
      }
      if (obj.contenido.negocio && typeof obj.contenido.negocio === 'object' && obj.contenido.negocio.cod_neg !== undefined && obj.contenido.negocio.cod_neg !== null && String(obj.contenido.negocio.cod_neg).trim() !== '') {
        return String(obj.contenido.negocio.cod_neg).trim();
      }
    }
    return '';
  },

  cargarExportPos() {
    if (!this.negPosIO || !this.negPosIO.neg_id) return Promise.resolve();

    this.posExportValido = false;
    const codNegActual = (this.negPosIO.cod_neg || '').trim();
    if (!codNegActual || codNegActual === '0') {
      this.posExportData = null;
      this.posExportTexto = '';
      this.posExportError = 'El negocio actual no tiene un código de negocio (cod_neg) válido. Edita el negocio y asigna un cod_neg antes de exportar.';
      return Promise.resolve();
    }

    this.posExportCargando = true;
    this.posExportError = '';
    this.bloquear('Generando JSON POS...');

    return axios.post(`${this.apphost}/QQvN/pos/exportar`, {
      neg_id: this.negPosIO.neg_id,
      cod_neg: codNegActual
    })
      .then(r => {
        if (r.data && r.data.status === 'ok') {
          const codNegRespuesta = this.extraerCodNegJson(r.data);
          if (!codNegRespuesta || codNegRespuesta === '0' || codNegRespuesta.toUpperCase() !== codNegActual.toUpperCase()) {
            this.posExportData = null;
            this.posExportTexto = '';
            this.posExportValido = false;
            this.posExportError = `El código de negocio devuelto (${codNegRespuesta || 'vacío'}) no coincide con el del negocio seleccionado (${codNegActual}).`;
            return;
          }

          const negocioBase = (r.data.negocio && typeof r.data.negocio === 'object')
            ? Object.assign({}, r.data.negocio, { cod_neg: codNegActual })
            : {
                neg_id: this.negPosIO.neg_id,
                cod_neg: codNegActual,
                nombre: this.negPosIO.nombre,
                slug: this.negPosIO.slug
              };

          const payload = {
            cod_neg: codNegActual,
            negocio: negocioBase,
            exportado_el: r.data.exportado_el || '',
            tipo: 'pos',
            pos: Array.isArray(r.data.pos) ? r.data.pos : []
          };
          this.posExportData = payload;
          this.posExportTexto = JSON.stringify(payload, null, 2);
          this.posExportValido = true;
        } else {
          this.posExportError = (r.data && r.data.msg) || 'No se pudo exportar los datos POS';
        }
      })
      .catch(err => {
        console.error('Error al exportar POS:', err);
        this.posExportError = (err.response && err.response.data && err.response.data.msg)
          ? err.response.data.msg
          : 'Error de conexión al exportar POS';
      })
      .finally(() => {
        this.posExportCargando = false;
        $.unblockUI();
      });
  },

  descargarJsonPos() {
    if (!this.posExportTexto || !this.posExportData || !this.posExportValido) {
      return apprise('No hay contenido JSON POS válido para descargar');
    }

    const codNegActual = (this.negPosIO.cod_neg || '').trim();
    const codNegJson = this.extraerCodNegJson(this.posExportData);
    if (!codNegActual || codNegActual === '0' || !codNegJson || codNegJson.toUpperCase() !== codNegActual.toUpperCase()) {
      return apprise(`No se puede descargar: el cod_neg del JSON (${codNegJson || 'vacío'}) no coincide con el del negocio (${codNegActual || 'vacío'}).`);
    }

    const negInfo = (this.posExportData && this.posExportData.negocio) ? this.posExportData.negocio : this.negPosIO;
    const slugRaw = (negInfo.slug || this.negPosIO.slug || '').trim();
    const slugNeg = slugRaw
      ? this.generarSlug(slugRaw)
      : (this.generarSlug(negInfo.nombre || this.negPosIO.nombre) || 'sin-slug');
    const nombreArchivo = `${codNegActual}_${slugNeg}_pos.json`;

    const blob = new Blob([this.posExportTexto], { type: 'application/json;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = nombreArchivo;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  },

  copiarJsonPos() {
    if (!this.posExportTexto || !this.posExportData || !this.posExportValido) {
      return apprise('No hay contenido JSON POS válido para copiar');
    }

    const codNegActual = (this.negPosIO.cod_neg || '').trim();
    const codNegJson = this.extraerCodNegJson(this.posExportData);
    if (!codNegActual || codNegActual === '0' || !codNegJson || codNegJson.toUpperCase() !== codNegActual.toUpperCase()) {
      return apprise(`No se puede copiar: el cod_neg del JSON (${codNegJson || 'vacío'}) no coincide con el del negocio (${codNegActual || 'vacío'}).`);
    }

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(this.posExportTexto)
        .then(() => apprise('JSON POS copiado al portapapeles'))
        .catch(() => apprise('No se pudo copiar automáticamente'));
    } else {
      const ta = document.createElement('textarea');
      ta.value = this.posExportTexto;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      document.body.removeChild(ta);
      apprise('JSON POS copiado al portapapeles');
    }
  },

  onFileChangePosImport(e) {
    const file = e.target && e.target.files ? e.target.files[0] : null;
    if (!file) return;

    this.posImportNombreArchivo = file.name;
    this.posImportResumen = null;

    const reader = new FileReader();
    reader.onload = (evt) => {
      this.posImportTexto = String(evt.target.result || '');
      this.analizarJsonPosImport();
    };
    reader.onerror = () => {
      this.posImportError = 'No se pudo leer el archivo seleccionado';
    };
    reader.readAsText(file, 'UTF-8');
  },

  limpiarImportPos() {
    this.posImportTexto = '';
    this.posImportNombreArchivo = '';
    this.posImportError = '';
    this.posImportParsed = null;
    this.posImportResumen = null;
    this.posImportInfo = {
      valido: false,
      cod_neg: '',
      coincideCodNeg: false,
      esCompleto: false,
      categorias: 0,
      subcategorias: 0,
      productos: 0,
      imagenes: 0
    };
    if (this.$refs && this.$refs.inputArchivoPosImport) {
      this.$refs.inputArchivoPosImport.value = '';
    }
  },

  analizarJsonPosImport() {
    this.posImportError = '';
    this.posImportParsed = null;
    this.posImportInfo = {
      valido: false,
      cod_neg: '',
      coincideCodNeg: false,
      esCompleto: false,
      categorias: 0,
      subcategorias: 0,
      productos: 0,
      imagenes: 0
    };

    const raw = (this.posImportTexto || '').trim();
    if (!raw) return;

    let obj = null;
    try {
      obj = JSON.parse(raw);
    } catch (e) {
      this.posImportError = 'El texto ingresado no es un JSON válido: ' + e.message;
      return;
    }

    if (!obj || typeof obj !== 'object') {
      this.posImportError = 'Estructura JSON no válida';
      return;
    }

    const codNegActual = (this.negPosIO && this.negPosIO.cod_neg ? this.negPosIO.cod_neg : '').trim();
    if (!codNegActual || codNegActual === '0') {
      this.posImportError = 'El negocio actual no tiene un código de negocio (cod_neg) válido asignado.';
      return;
    }

    const codNegJson = this.extraerCodNegJson(obj);
    if (!codNegJson || codNegJson === '0') {
      this.posImportError = 'El JSON no contiene el campo identificador "cod_neg" (en la raíz ni en "negocio.cod_neg").';
      return;
    }

    if (codNegJson.toUpperCase() !== codNegActual.toUpperCase()) {
      this.posImportError = `El cod_neg del JSON (${codNegJson}) no coincide con el cod_neg del negocio actual (${codNegActual}).`;
      return;
    }

    let posLista = null;
    let esCompleto = false;

    if (Array.isArray(obj.pos)) {
      posLista = obj.pos;
      esCompleto = !!(obj.web || obj.sliders);
    } else if (obj.contenido && Array.isArray(obj.contenido.pos)) {
      posLista = obj.contenido.pos;
      esCompleto = !!(obj.contenido.web || obj.contenido.sliders);
    } else if (Array.isArray(obj)) {
      posLista = obj;
    }

    if (!Array.isArray(posLista)) {
      this.posImportError = 'El JSON no contiene el nodo "pos" (arreglo de categorías POS).';
      return;
    }

    let subcategorias = 0;
    let productos = 0;
    let imagenes = 0;

    posLista.forEach(cat => {
      if (!cat || typeof cat !== 'object') return;
      if (Array.isArray(cat.subcategorias)) {
        subcategorias += cat.subcategorias.length;
      }
      if (Array.isArray(cat.productos)) {
        productos += cat.productos.length;
        cat.productos.forEach(prod => {
          if (prod && Array.isArray(prod.imagenes)) {
            imagenes += prod.imagenes.length;
          }
        });
      }
    });

    const negocioJson = (obj.negocio && typeof obj.negocio === 'object')
      ? obj.negocio
      : (obj.contenido && obj.contenido.negocio && typeof obj.contenido.negocio === 'object' ? obj.contenido.negocio : null);

    this.posImportParsed = {
      cod_neg: codNegJson,
      negocio: negocioJson,
      pos: posLista
    };
    this.posImportInfo = {
      valido: true,
      cod_neg: codNegJson,
      coincideCodNeg: true,
      esCompleto: esCompleto,
      categorias: posLista.length,
      subcategorias: subcategorias,
      productos: productos,
      imagenes: imagenes
    };
  },

  importarJsonPos() {
    if (!this.posImportInfo.valido || !this.posImportInfo.coincideCodNeg || !this.posImportParsed) {
      return apprise('Selecciona o pega un JSON POS válido cuyo cod_neg coincida con el negocio actual');
    }

    const codNegActual = (this.negPosIO && this.negPosIO.cod_neg ? this.negPosIO.cod_neg : '').trim();
    const codNegJson = this.extraerCodNegJson(this.posImportParsed);
    if (!codNegActual || codNegActual === '0' || !codNegJson || codNegJson.toUpperCase() !== codNegActual.toUpperCase()) {
      return apprise(`Error de validación: el cod_neg del JSON (${codNegJson || 'vacío'}) no coincide con el negocio actual (${codNegActual || 'vacío'}).`);
    }

    const msgConfirm = `¿Importar datos POS en el negocio <b>${this.negPosIO.nombre}</b> (<code>${codNegActual}</code>)?<br><br>` +
      `Categorías POS: <b>${this.posImportInfo.categorias}</b> | ` +
      `Subcategorías: <b>${this.posImportInfo.subcategorias}</b> | ` +
      `Productos: <b>${this.posImportInfo.productos}</b>`;

    apprise(msgConfirm, { verify: true }, (ok) => {
      if (!ok) return;

      this.posImportError = '';
      this.posImportResumen = null;
      this.bloquear('Importando datos POS...');

      axios.post(`${this.apphost}/QQvN/pos/importar`, {
        neg_id: this.negPosIO.neg_id,
        cod_neg: codNegActual,
        contenido: this.posImportParsed
      })
        .then(r => {
          $.unblockUI();
          if (r.data && r.data.status === 'ok') {
            this.posImportResumen = r.data.resumen || {};
            apprise(r.data.msg || 'Importación POS completada correctamente');
            this.listarNeg();
            this.cargarExportPos();
          } else {
            this.posImportError = (r.data && r.data.msg) || 'No se pudo completar la importación POS';
          }
        })
        .catch(err => {
          $.unblockUI();
          const msg = (err.response && err.response.data && err.response.data.msg)
            ? err.response.data.msg
            : 'Error de conexión al importar POS';
          this.posImportError = msg;
        });
    });
  }
};