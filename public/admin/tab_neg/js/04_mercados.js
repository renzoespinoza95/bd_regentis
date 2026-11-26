const mercadosMethods = {
  cargarMercados(){
    return axios.get(`${this.apphost}/mercado/listar`)
      .then(r=>{
        this.mercados = r.data.data || [];
        this.mercadosOptions = this.mercados.map(m=>({
          mercado_id: parseInt(m.mercado_id, 10),
          nombre: m.nombre
        }));
        return this.mercados;
      })
      .catch(err=>{
        console.error('Error al cargar mercados:', err);
        return [];
      });
  },
  abrirModalMercados(){
    this.listarMercados().then(()=>{
      $('#modalMercados').modal('show');
    });
  },
  listarMercados(){
    this.bloquear('Cargando mercados...');
    return axios.get(`${this.apphost}/mercado/listar`)
      .then(r=>{
        this.mercados = r.data.data || [];
        this.mercadosOptions = this.mercados.map(m=>({
          mercado_id: parseInt(m.mercado_id, 10),
          nombre: m.nombre
        }));

        this.$nextTick(()=>{
          if(!this.dtMerc){
            this.dtMerc = $('#tablaMercados').DataTable({
              language: (typeof dt_language !== 'undefined' ? dt_language : undefined),
              scrollX: true,
              dom: 'frtip',
              order: [[1, 'desc']],
              columnDefs: [
                { orderable: false, targets: [0, 5, 6] }
              ]
            });

            const self = this;
            $('#tablaMercados tbody')
              .on('click', 'a.editar-mercado', function(e){
                e.preventDefault();
                const id = $(this).data('id');
                const row = self.mercados.find(x => parseInt(x.mercado_id, 10) === parseInt(id, 10));
                if(row) self.abrirModalEditarMercado(row);
              })
              .on('click', 'a.eliminar-mercado', function(e){
                e.preventDefault();
                const id = $(this).data('id');
                const row = self.mercados.find(x => parseInt(x.mercado_id, 10) === parseInt(id, 10));
                if(row) self.eliminarMercado(row);
              })
              .on('change', '.toggle-activo-mercado', function(){
                const mercado_id = $(this).data('id');
                const is_activo = $(this).is(':checked') ? 1 : 0;
                axios.post(`${self.apphost}/WEwr/mercado/activo`, { mercado_id, is_activo })
                  .then(()=>apprise('Estado actualizado'))
                  .catch(()=>apprise('Error al actualizar estado'));
              });
          }

          this.dtMerc.clear();
          this.mercados.forEach(m=>{
            const acciones = `
              <div class="btn-group">
                <button class="btn btn-mini dropdown-toggle" data-toggle="dropdown" style="background-color: #17a2b8; border-color: #138496; color: #ffffff; text-shadow: none;">
                  <i class="icon-cog icon-white"></i> <span class="caret" style="border-top-color: #ffffff;"></span>
                </button>
                <ul class="dropdown-menu">
                  <li><a href="#" class="editar-mercado" data-id="${m.mercado_id}"><i class="icon-pencil"></i> Editar</a></li>
                  <li><a href="#" class="eliminar-mercado" data-id="${m.mercado_id}" style="color:#b94a48;"><i class="icon-trash"></i> Eliminar</a></li>
                </ul>
              </div>
            `;

            const catNombre = m.cat_mercado_nombre
              ? `<span class="label label-info">${m.cat_mercado_nombre}</span>`
              : `<span class="muted">-</span>`;

            const logoHtml = m.logo
              ? `<img src="${m.logo}" style="width:36px;height:36px;object-fit:cover;border-radius:4px;border:1px solid #ddd;">`
              : `<span class="muted">-</span>`;

            const activo = `
              <label class="switch-mini">
                <input type="checkbox" class="toggle-activo-mercado" data-id="${m.mercado_id}" ${parseInt(m.is_activo, 10) ? 'checked' : ''}>
                <span></span>
              </label>
            `;

            this.dtMerc.row.add([
              acciones,
              m.mercado_id,
              m.nombre || '',
              catNombre,
              m.direccion || '',
              logoHtml,
              activo
            ]);
          });

          this.dtMerc.draw(false);
        });
      })
      .catch(err=>{
        console.error(err);
        apprise('Error al cargar mercados');
      })
      .finally(()=>$.unblockUI());
  },
  abrirModalCrearMercado(){
    this.nuevoMercado = { nombre: '', direccion: '', is_activo: 1 };
    $('#modalMercados').modal('hide');
    setTimeout(()=>{ $('#modalCrearMercado').modal('show'); }, 250);
  },
  crearMercado(){
    if(!this.nuevoMercado.nombre || !this.nuevoMercado.nombre.trim()){
      return apprise('Escribe el nombre del mercado');
    }
    this.bloquear('Guardando mercado...');
    axios.post(`${this.apphost}/mercado/crear`, {
      nombre: this.nuevoMercado.nombre.trim(),
      direccion: (this.nuevoMercado.direccion || '').trim(),
      is_activo: parseInt(this.nuevoMercado.is_activo, 10) ? 1 : 0
    })
    .then(r=>{
      if(r.data.status === 'ok'){
        $('#modalCrearMercado').modal('hide');
        apprise('¡Mercado creado!');
      } else {
        apprise(r.data.msg || 'Error al crear mercado');
      }
    })
    .finally(()=>{
      $.unblockUI();
      this.listarMercados().then(()=>{
        $('#modalMercados').modal('show');
      });
    });
  },
  abrirModalEditarMercado(m){
    this.bloquear('Cargando categorías...');
    axios.get(`${this.apphost}/WEwr/catmercado/listar`)
      .then(r=>{
        this.catMercadoOptions = r.data.data || [];
        const catSel = this.catMercadoOptions.find(c => parseInt(c.cat_mercado_id, 10) === parseInt(m.cat_mercado_id, 10)) || null;
        this.formMercado = {
          mercado_id: parseInt(m.mercado_id, 10),
          cat_mercado: catSel,
          nombre: m.nombre || '',
          direccion: m.direccion || '',
          is_activo: parseInt(m.is_activo, 10) ? 1 : 0,
          logo: m.logo || '',
          topnavbar_color: m.topnavbar_color || '',
          patron_fondo: m.patron_fondo || ''
        };
        $('#modalMercados').modal('hide');
        setTimeout(()=>{ $('#modalEditarMercado').modal('show'); }, 250);
      })
      .finally(()=>$.unblockUI());
  },
  cerrarModalEditarMercado(){
    $('#modalEditarMercado').modal('hide');
    setTimeout(()=>{ $('#modalMercados').modal('show'); }, 250);
  },
  guardarMercado(){
    if(!this.formMercado.nombre || !this.formMercado.nombre.trim()){
      return apprise('Escribe el nombre del mercado');
    }
    const payload = {
      mercado_id: parseInt(this.formMercado.mercado_id, 10),
      cat_mercado_id: this.formMercado.cat_mercado ? parseInt(this.formMercado.cat_mercado.cat_mercado_id, 10) : null,
      nombre: this.formMercado.nombre.trim(),
      direccion: (this.formMercado.direccion || '').trim(),
      is_activo: parseInt(this.formMercado.is_activo, 10) ? 1 : 0,
      logo: (this.formMercado.logo || '').trim(),
      topnavbar_color: this.formMercado.topnavbar_color || '',
      patron_fondo: this.formMercado.patron_fondo || ''
    };
    this.bloquear('Guardando cambios...');
    axios.post(`${this.apphost}/mercado/editar`, payload)
      .then(r=>{
        if(r.data.status === 'ok'){
          $('#modalEditarMercado').modal('hide');
          apprise('¡Mercado actualizado!');
          this.listarNeg();
        } else {
          apprise(r.data.msg || 'Error al actualizar mercado');
        }
      })
      .finally(()=>{
        $.unblockUI();
        this.listarMercados().then(()=>{
          $('#modalMercados').modal('show');
        });
      });
  },
  eliminarMercado(m){
    apprise(`¿Eliminar el mercado <b>${m.nombre}</b>?`, { confirm: true }, ok=>{
      if(!ok) return;
      this.bloquear('Eliminando...');
      axios.post(`${this.apphost}/mercado/eliminar`, { mercado_id: m.mercado_id })
        .then(r=>{
          if(r.data.status === 'ok'){
            apprise('Mercado eliminado');
            this.listarNeg();
          } else {
            apprise(r.data.msg || 'Error al eliminar mercado');
          }
        })
        .finally(()=>{
          $.unblockUI();
          this.listarMercados();
        });
    });
  }
};