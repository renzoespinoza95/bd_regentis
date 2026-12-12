new Vue({
  el: '#appPagWeb',
  data: Object.assign({}, pagWebState, {
    // Lista de archivos JSON adjuntados para importar
    // Cada elemento: { nombre, cod_neg, contenido, valido, estado: 'pendiente'|'importando'|'ok'|'error', msg }
    archivosJson: []
  }),
  computed: {
    // true solo si hay un neg_id válido (mayor que 0)
    negocioDefinido() {
      const n = Number(this.negId);
      return !isNaN(n) && n > 0;
    },
    // true solo si el negocio actual tiene un cod_neg válido
    codNegDefinido() {
      const c = (this.codNeg || '').trim();
      return c !== '' && c !== '0';
    },
    // Cantidad de archivos válidos aún por importar
    archivosPendientes() {
      return this.archivosJson.filter(a => a.valido && a.estado !== 'ok').length;
    },
    categoriasConTodos() {
      return [{ cat_pag_web_id: 'todos', titulo: 'Todos', clave_txt: '', url_img: '', is_visible: 1 }, ...this.categorias];
    },
    subcatsVisibles() {
      if (!this.catSeleccionada) return [];
      if (this.catSeleccionada.cat_pag_web_id === 'todos') {
        return [
          { subcat_pag_web_id: 'todos', titulo: 'Todos', is_visible: 1 },
          { subcat_pag_web_id: 'videos', titulo: 'Videos', is_visible: 1 }
        ];
      }
      return this.subcategorias.filter(s => s.cat_pag_web_id == this.catSeleccionada.cat_pag_web_id);
    },
    subcatsFiltradas() {
      if (!this.itemForm.cat) return [];
      return this.subcategorias.filter(s => s.cat_pag_web_id == this.itemForm.cat.cat_pag_web_id);
    },
    arbolJsonLimpio() {
      const limpiarObjeto = (obj) => {
        if (Array.isArray(obj)) {
          return obj.map(item => limpiarObjeto(item));
        } else if (obj !== null && typeof obj === 'object') {
          let limpio = {};
          for (let key in obj) {
            if (!key.endsWith('_id') && key !== 'id') {
              limpio[key] = limpiarObjeto(obj[key]);
            }
          }
          return limpio;
        }
        return obj;
      };

      const codNegActual = (this.codNeg || '').trim();
      const webLimpio = limpiarObjeto(this.arbolWeb);
      const posLimpio = limpiarObjeto(this.arbolPos);
      const slidersLimpio = limpiarObjeto(this.arbolSliders);

      const salida = {};
      if (codNegActual) {
        salida.cod_neg = codNegActual;
      }
      salida.negocio = {
        cod_neg: codNegActual,
        nombre: this.nombreNegocio || '',
        slug: this.slugNegocio || ''
      };
      salida.web = webLimpio;
      salida.pos = posLimpio;
      salida.sliders = slidersLimpio;

      return JSON.stringify(salida, null, 2);
    }
  },
  methods: {
    ...itemMethods,
    ...categoriaMethods,
    ...subcategoriaMethods,
    ...imagenMethods,
    ...videoMethods,

    generarSlugArbol(texto) {
      return String(texto || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s-]/g, '')
        .trim()
        .replace(/[\s-]+/g, '-')
        .replace(/^-+|-+$/g, '');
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

    abrirArbolContenido() {
      this.limpiarArchivosJson();
      this.cargarArbolCompleto();
      $('#modalArbolContenido').modal('show');
    },

    cargarArbolCompleto() {
      bloquearUI('Cargando árbol de contenido...');
      axios.get(`${this.apphost}/xoxo/arbol_contenido/obtener`)
        .then(res => {
          if (res.data && res.data.status === 'ok') {
            this.arbolWeb = res.data.web || [];
            this.arbolPos = res.data.pos || [];
            this.arbolSliders = res.data.sliders || [];
            if (res.data.cod_neg) {
              this.codNeg = String(res.data.cod_neg).trim();
            } else if (res.data.negocio && res.data.negocio.cod_neg) {
              this.codNeg = String(res.data.negocio.cod_neg).trim();
            }
            if (res.data.negocio) {
              if (res.data.negocio.nombre) this.nombreNegocio = res.data.negocio.nombre;
              if (res.data.negocio.slug) this.slugNegocio = res.data.negocio.slug;
            }
          } else {
            apprise('No se pudo cargar el árbol de contenido');
          }
        })
        .catch(() => apprise('Error de conexión al cargar árbol'))
        .finally(() => desbloquearUI());
    },

    copiarJsonArbol() {
      if (!this.codNegDefinido) {
        return apprise('El negocio actual no tiene un cod_neg válido asignado.');
      }
      navigator.clipboard.writeText(this.arbolJsonLimpio)
        .then(() => apprise('¡JSON limpio copiado al portapapeles!'))
        .catch(() => apprise('No se pudo copiar el JSON'));
    },

    descargarJsonArbol() {
      if (!this.codNegDefinido) {
        return apprise('El negocio actual no tiene un cod_neg válido asignado. No se puede descargar el JSON.');
      }

      const codNegActual = (this.codNeg || '').trim();
      const slugNeg = this.generarSlugArbol(this.slugNegocio || this.nombreNegocio) || 'sin-slug';
      const filename = `${codNegActual}_${slugNeg}_contenido.json`;

      const blob = new Blob([this.arbolJsonLimpio], { type: 'application/json;charset=utf-8' });
      const link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      URL.revokeObjectURL(link.href);
    },

    // Vacía la lista de archivos y el input file
    limpiarArchivosJson() {
      this.archivosJson = [];
      const input = this.$refs.archivoJsonInput;
      if (input) input.value = '';
    },

    // Quita un archivo de la lista
    quitarArchivoJson(idx) {
      this.archivosJson.splice(idx, 1);
      if (this.archivosJson.length === 0) {
        const input = this.$refs.archivoJsonInput;
        if (input) input.value = '';
      }
    },

    // Lee un archivo, valida que tenga cod_neg y que coincida con el cod_neg del negocio actual
    leerArchivoJson(file) {
      const codNegActual = (this.codNeg || '').trim();
      return new Promise(resolve => {
        const reader = new FileReader();
        reader.onload = (e) => {
          try {
            const contenido = JSON.parse(e.target.result);
            const codNegJson = this.extraerCodNegJson(contenido);

            if (!codNegActual || codNegActual === '0') {
              resolve({ nombre: file.name, cod_neg: codNegJson, contenido: null, valido: false, estado: 'error', msg: 'El negocio actual no tiene cod_neg asignado' });
              return;
            }
            if (!codNegJson || codNegJson === '0') {
              resolve({ nombre: file.name, cod_neg: '', contenido: null, valido: false, estado: 'error', msg: 'El JSON no contiene el campo cod_neg' });
              return;
            }
            if (codNegJson.toUpperCase() !== codNegActual.toUpperCase()) {
              resolve({
                nombre: file.name,
                cod_neg: codNegJson,
                contenido: null,
                valido: false,
                estado: 'error',
                msg: `El cod_neg del JSON (${codNegJson}) no coincide con el del negocio actual (${codNegActual})`
              });
              return;
            }

            resolve({ nombre: file.name, cod_neg: codNegJson, contenido: contenido, valido: true, estado: 'pendiente', msg: '' });
          } catch (err) {
            resolve({ nombre: file.name, cod_neg: '', contenido: null, valido: false, estado: 'error', msg: 'No es un JSON válido' });
          }
        };
        reader.onerror = () => {
          resolve({ nombre: file.name, cod_neg: '', contenido: null, valido: false, estado: 'error', msg: 'No se pudo leer el archivo' });
        };
        reader.readAsText(file, 'UTF-8');
      });
    },

    onFileSelected(event) {
      if (!this.negocioDefinido || !this.codNegDefinido) {
        apprise('El negocio actual no tiene un cod_neg válido asignado.');
        event.target.value = '';
        this.archivosJson = [];
        return;
      }

      const files = Array.from(event.target.files || []);
      if (files.length === 0) {
        this.archivosJson = [];
        return;
      }

      Promise.all(files.map(f => this.leerArchivoJson(f))).then(lista => {
        this.archivosJson = lista;
        const validos = lista.filter(a => a.valido).length;
        const invalidos = lista.length - validos;
        if (invalidos > 0) {
          apprise(`${validos} archivo(s) válido(s), ${invalidos} rechazado(s) por error o discrepancia de cod_neg.`);
        } else {
          apprise(`${validos} archivo(s) JSON validado(s) correctamente.`);
        }
      });
    },

    procesarImportacionJson() {
      if (!this.negocioDefinido || !this.codNegDefinido) {
        apprise('El negocio actual no tiene un cod_neg válido asignado.');
        return;
      }

      const codNegActual = (this.codNeg || '').trim();
      const pendientes = this.archivosJson.filter(a => a.valido && a.estado !== 'ok');
      if (pendientes.length === 0) {
        apprise('No hay archivos JSON válidos para procesar.');
        return;
      }

      let correctos = 0;
      let fallidos = 0;

      bloquearUI('Sincronizando e importando contenido...');

      // Se importan uno tras otro para respetar el orden de los archivos
      let cadena = Promise.resolve();
      pendientes.forEach(a => {
        cadena = cadena.then(() => {
          const codNegArchivo = this.extraerCodNegJson(a.contenido);
          if (!codNegArchivo || codNegArchivo.toUpperCase() !== codNegActual.toUpperCase()) {
            a.estado = 'error';
            a.msg = `El cod_neg del JSON (${codNegArchivo || 'vacío'}) no coincide con ${codNegActual}`;
            fallidos++;
            return Promise.resolve();
          }

          a.estado = 'importando';
          return axios.post(`${this.apphost}/xoxo/arbol_contenido/importar`, {
            cod_neg: codNegActual,
            contenido: a.contenido
          })
          .then(res => {
            if (res.data && res.data.status === 'ok') {
              a.estado = 'ok';
              a.msg = '';
              correctos++;
            } else {
              a.estado = 'error';
              a.msg = (res.data && res.data.msg) ? res.data.msg : 'Error desconocido';
              fallidos++;
            }
          })
          .catch(() => {
            a.estado = 'error';
            a.msg = 'Error de conexión';
            fallidos++;
          });
        });
      });

      cadena.then(() => {
        desbloquearUI();
        if (correctos > 0) {
          this.cargarArbolCompleto();
          this.cargarTodo();
        }
        if (fallidos === 0) {
          apprise(`¡Importación completada con éxito! (${correctos} archivo(s))`);
        } else {
          apprise(`Importación terminada: ${correctos} correcto(s), ${fallidos} con error. Revisa la lista de archivos.`);
        }
      });
    }
  },
  watch: {
    'itemForm.cat'() {
      if (this.itemForm.subcat && this.itemForm.cat && this.itemForm.subcat.cat_pag_web_id != this.itemForm.cat.cat_pag_web_id) {
        this.itemForm.subcat = null;
      }
    }
  },
  mounted() {
    this.cargarTodo();
  }
});