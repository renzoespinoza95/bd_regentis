// tab_pag_web/js/04_categorias.js

const categoriaMethods = {
  abrirCrearCategoria() {
    this.catForm = { 
      titulo: '', 
      clave_txt: '', 
      url_img: '', 
      is_visible: 1, 
      texto01: '', 
      texto02: '' 
    };

    $('#modalCrearCategoria').modal('show');

    this.$nextTick(() => {
      if ($('#txtCatTexto01').next('.note-editor').length) $('#txtCatTexto01').summernote('destroy');
      if ($('#txtCatTexto02').next('.note-editor').length) $('#txtCatTexto02').summernote('destroy');

      $('#txtCatTexto01').summernote({ height: 120 }).summernote('code', '');
      $('#txtCatTexto02').summernote({ height: 120 }).summernote('code', '');
    });
  },

  guardarCategoria() {
    if (!this.catForm.titulo) {
      return apprise('Escribe el título');
    }

    this.catForm.texto01 = $('#txtCatTexto01').summernote('code');
    this.catForm.texto02 = $('#txtCatTexto02').summernote('code');

    bloquearUI('Guardando categoría...');
    axios.post(`${this.apphost}/xoxo/reg_cat/crear`, this.catForm)
      .then(res => {
        if (res.data && res.data.status === 'error') {
          apprise(res.data.msg || 'No se pudo guardar la categoría');
          return;
        }
        $('#modalCrearCategoria').modal('hide');
        this.cargarTodo();
      })
      .finally(() => desbloquearUI());
  },

  abrirEditarCategoria(row) {
    this.catForm = {
      cat_pag_web_id: row.cat_pag_web_id,
      titulo: row.titulo,
      clave_txt: row.clave_txt || '',
      url_img: row.url_img || '',
      is_visible: (row.is_visible !== undefined && row.is_visible !== null) ? Number(row.is_visible) : 1,
      texto01: row.texto01 || '',
      texto02: row.texto02 || ''
    };

    $('#modalEditarCategoria').modal('show');

    this.$nextTick(() => {
      if ($('#txtCatEditarTexto01').next('.note-editor').length) $('#txtCatEditarTexto01').summernote('destroy');
      if ($('#txtCatEditarTexto02').next('.note-editor').length) $('#txtCatEditarTexto02').summernote('destroy');

      $('#txtCatEditarTexto01').summernote({ height: 120 }).summernote('code', row.texto01 || '');
      $('#txtCatEditarTexto02').summernote({ height: 120 }).summernote('code', row.texto02 || '');
    });
  },

  actualizarCategoria() {
    if (!this.catForm.titulo) {
      return apprise('Escribe el título');
    }

    this.catForm.texto01 = $('#txtCatEditarTexto01').summernote('code');
    this.catForm.texto02 = $('#txtCatEditarTexto02').summernote('code');

    bloquearUI('Actualizando categoría...');
    axios.post(`${this.apphost}/xoxo/reg_cat/editar`, {
      cat_pag_web_id: this.catForm.cat_pag_web_id,
      titulo: this.catForm.titulo,
      clave_txt: this.catForm.clave_txt,
      url_img: this.catForm.url_img,
      is_visible: this.catForm.is_visible,
      texto01: this.catForm.texto01,
      texto02: this.catForm.texto02
    })
    .then(res => {
      if (res.data && res.data.status === 'error') {
        apprise(res.data.msg || 'No se pudo actualizar la categoría');
        return;
      }

      $('#modalEditarCategoria').modal('hide');

      // Mantiene al día la categoría seleccionada (título, clave, imagen, etc.)
      if (this.catSeleccionada && this.catSeleccionada.cat_pag_web_id == this.catForm.cat_pag_web_id) {
        this.catSeleccionada = Object.assign({}, this.catSeleccionada, {
          titulo: this.catForm.titulo,
          clave_txt: (res.data && res.data.clave_txt) || this.catForm.clave_txt,
          url_img: this.catForm.url_img,
          is_visible: this.catForm.is_visible,
          texto01: this.catForm.texto01,
          texto02: this.catForm.texto02
        });
      }

      this.cargarTodo();
    })
    .finally(() => desbloquearUI());
  },

  // Zona de peligro del modal "Editar Categoría"
  eliminarCategoriaDesdeEditar() {
    const id = this.catForm.cat_pag_web_id;
    if (!id) return;

    apprise('¿Eliminar definitivamente esta categoría? Esta acción no se puede deshacer.', { confirm: true }, ok => {
      if (!ok) return;
      bloquearUI('Eliminando categoría...');
      axios.post(`${this.apphost}/xoxo/reg_cat/eliminar`, { cat_pag_web_id: id })
        .then(() => {
          $('#modalEditarCategoria').modal('hide');

          // Si la categoría eliminada era la seleccionada, se limpia la selección
          if (this.catSeleccionada && this.catSeleccionada.cat_pag_web_id == id) {
            this.catSeleccionada = null;
            this.subcatSeleccionada = null;
            this.filtrarTablaPorSubcat();
          }

          this.cargarTodo();
        })
        .catch(() => apprise('Error al eliminar la categoría'))
        .finally(() => desbloquearUI());
    });
  }
};