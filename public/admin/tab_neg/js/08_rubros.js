const rubrosMethods = {
  cargarRubros(){
    return axios.get(`${this.apphost}/rubro/listar`)
      .then(r=>{
        this.rubrosOptions = r.data.data || [];
        return this.rubrosOptions;
      })
      .catch(err=>{
        console.error('Error al cargar rubros:', err);
        this.rubrosOptions = [];
        return [];
      });
  },

  // ================================================================
  // CRUD MAESTRO DE RUBROS (reg_rubro)
  // ================================================================
  abrirModalRubrosMaestro(){
    this.listarRubrosMaestro().then(()=>{
      $('#modalRubrosMaestro').modal('show');
    });
  },
  listarRubrosMaestro(){
    this.bloquear('Cargando rubros...');
    return axios.get(`${this.apphost}/WEwr/rubro/listar`)
      .then(r=>{
        this.rubrosMaestro = r.data.data || [];
        this.$nextTick(()=>{
          if(!this.dtRubrosMaestro){
            this.dtRubrosMaestro = $('#tablaRubrosMaestro').DataTable({
              language: (typeof dt_language !== 'undefined' ? dt_language : undefined),
              scrollX: true,
              dom: 'frtip',
              order: [[4, 'asc'], [1, 'desc']],
              columnDefs: [
                { orderable: false, targets: [0, 5] }
              ]
            });
            const self = this;
            $('#tablaRubrosMaestro tbody')
              .on('click', 'a.editar-rubro-maestro', function(e){
                e.preventDefault();
                const id = $(this).data('id');
                const row = self.rubrosMaestro.find(x => parseInt(x.rubro_id, 10) === parseInt(id, 10));
                if(row){ self.abrirModalEditarRubroMaestro(row); }
              })
              .on('click', 'a.eliminar-rubro-maestro', function(e){
                e.preventDefault();
                const id = $(this).data('id');
                const row = self.rubrosMaestro.find(x => parseInt(x.rubro_id, 10) === parseInt(id, 10));
                if(row){ self.eliminarRubroMaestro(row); }
              })
              .on('change', '.toggle-activo-rubro-maestro', function(){
                const rubro_id = $(this).data('id');
                const is_activo = $(this).is(':checked') ? 1 : 0;
                axios.post(`${self.apphost}/WEwr/rubro/activo`, { rubro_id, is_activo })
                  .then(()=>{
                    apprise('Estado actualizado');
                    self.cargarRubros();
                  })
                  .catch(()=>{ apprise('Error al actualizar estado'); });
              });
          }
          this.dtRubrosMaestro.clear();
          this.rubrosMaestro.forEach(r=>{
            const acciones = `
              <div class="btn-group">
                <button class="btn btn-mini dropdown-toggle" data-toggle="dropdown" style="background-color: #17a2b8; border-color: #138496; color: #ffffff; text-shadow: none;">
                  <i class="icon-cog icon-white"></i> <span class="caret" style="border-top-color: #ffffff;"></span>
                </button>
                <ul class="dropdown-menu">
                  <li><a href="#" class="editar-rubro-maestro" data-id="${r.rubro_id}"><i class="icon-pencil"></i> Editar</a></li>
                  <li><a href="#" class="eliminar-rubro-maestro" data-id="${r.rubro_id}"><i class="icon-trash"></i> Eliminar</a></li>
                </ul>
              </div>
            `;
            const activo = `
              <label class="switch-mini">
                <input type="checkbox" class="toggle-activo-rubro-maestro" data-id="${r.rubro_id}" ${parseInt(r.is_activo, 10) ? 'checked' : ''}>
                <span></span>
              </label>
            `;
            const iconoHtml = `<span style="font-size:18px;">${r.icono || '📦'}</span>`;
            this.dtRubrosMaestro.row.add([
              acciones,
              r.rubro_id,
              iconoHtml,
              r.nombre || '',
              r.orden ?? 0,
              activo
            ]);
          });
          this.dtRubrosMaestro.draw(false);
        });
      })
      .catch(err=>{
        console.error(err);
        apprise('Error al cargar rubros');
      })
      .finally(()=>$.unblockUI());
  },
  abrirModalCrearRubroMaestro(){
    this.nuevoRubroMaestro = { nombre: '', icono: '📦', orden: 0, is_activo: 1 };
    $('#modalRubrosMaestro').modal('hide');
    setTimeout(()=>{ $('#modalCrearRubroMaestro').modal('show'); }, 250);
  },
  cerrarModalFormRubroMaestro(tipo){
    if(tipo === 'crear'){
      $('#modalCrearRubroMaestro').modal('hide');
    } else {
      $('#modalEditarRubroMaestro').modal('hide');
    }
    setTimeout(()=>{ $('#modalRubrosMaestro').modal('show'); }, 250);
  },
  crearRubroMaestro(){
    if(!this.nuevoRubroMaestro.nombre || !this.nuevoRubroMaestro.nombre.trim()){
      return apprise('Escribe el nombre del rubro');
    }
    const payload = {
      nombre: this.nuevoRubroMaestro.nombre.trim(),
      icono: (this.nuevoRubroMaestro.icono || '').trim(),
      orden: parseInt(this.nuevoRubroMaestro.orden, 10) || 0,
      is_activo: parseInt(this.nuevoRubroMaestro.is_activo, 10) ? 1 : 0
    };
    this.bloquear('Guardando rubro...');
    axios.post(`${this.apphost}/WEwr/rubro/crear`, payload)
      .then(r=>{
        if(r.data.status === 'ok'){
          $('#modalCrearRubroMaestro').modal('hide');
          apprise('¡Rubro creado!');
          this.cargarRubros();
        } else {
          apprise(r.data.msg || 'Error al crear rubro');
        }
      })
      .catch(err=>{
        const msg = err.response && err.response.data && err.response.data.msg ? err.response.data.msg : 'Error al crear rubro';
        apprise(msg);
      })
      .finally(()=>{
        $.unblockUI();
        this.listarRubrosMaestro().then(()=>{
          $('#modalRubrosMaestro').modal('show');
        });
      });
  },
  abrirModalEditarRubroMaestro(r){
    this.formRubroMaestro = {
      rubro_id: parseInt(r.rubro_id, 10),
      nombre: r.nombre || '',
      icono: r.icono || '',
      orden: parseInt(r.orden, 10) || 0,
      is_activo: parseInt(r.is_activo, 10) ? 1 : 0
    };
    $('#modalRubrosMaestro').modal('hide');
    setTimeout(()=>{ $('#modalEditarRubroMaestro').modal('show'); }, 250);
  },
  guardarRubroMaestro(){
    if(!this.formRubroMaestro.nombre || !this.formRubroMaestro.nombre.trim()){
      return apprise('Escribe el nombre del rubro');
    }
    const payload = {
      rubro_id: parseInt(this.formRubroMaestro.rubro_id, 10),
      nombre: this.formRubroMaestro.nombre.trim(),
      icono: (this.formRubroMaestro.icono || '').trim(),
      orden: parseInt(this.formRubroMaestro.orden, 10) || 0,
      is_activo: parseInt(this.formRubroMaestro.is_activo, 10) ? 1 : 0
    };
    this.bloquear('Actualizando rubro...');
    axios.post(`${this.apphost}/WEwr/rubro/editar`, payload)
      .then(r=>{
        if(r.data.status === 'ok'){
          $('#modalEditarRubroMaestro').modal('hide');
          apprise('¡Rubro actualizado!');
          this.cargarRubros();
          this.listarNeg();
        } else {
          apprise(r.data.msg || 'Error al actualizar rubro');
        }
      })
      .catch(err=>{
        const msg = err.response && err.response.data && err.response.data.msg ? err.response.data.msg : 'Error al actualizar rubro';
        apprise(msg);
      })
      .finally(()=>{
        $.unblockUI();
        this.listarRubrosMaestro().then(()=>{
          $('#modalRubrosMaestro').modal('show');
        });
      });
  },
  eliminarRubroMaestro(r){
    apprise(`¿Eliminar el rubro <b>${r.nombre}</b> (#${r.rubro_id})?`, { confirm: true }, ok=>{
      if(!ok) return;
      this.bloquear('Eliminando rubro...');
      axios.post(`${this.apphost}/WEwr/rubro/eliminar`, { rubro_id: r.rubro_id })
        .then(resp=>{
          if(resp.data.status === 'ok'){
            apprise('Rubro eliminado');
            this.cargarRubros();
            this.listarNeg();
          } else {
            apprise(resp.data.msg || 'Error al eliminar rubro');
          }
        })
        .catch(()=>{ apprise('Error al eliminar rubro'); })
        .finally(()=>{
          $.unblockUI();
          this.listarRubrosMaestro();
        });
    });
  },

  // ================================================================
  // MÉTODOS EXISTENTES DE RUBROS POR NEGOCIO
  // ================================================================
  abrirModalRubro(n){
    this.negRubro = {
      neg_id: parseInt(n.neg_id,10),
      nombre: n.nombre
    };
    this.listarRubrosNeg().then(()=>{
      $('#modalRubro').modal('show');
    });
  },
  listarRubrosNeg(){
    this.bloquear('Cargando rubros...');
    return axios.get(`${this.apphost}/rubroxneg/listar`, {
      params:{ neg_id:this.negRubro.neg_id }
    })
    .then(r=>{
      this.rubrosNeg = r.data.data || [];
      this.$nextTick(()=>{
        if(!this.dtRubro){
          this.dtRubro = $('#tablaRubros').DataTable({
            scrollX:true,
            destroy:true
          });
          const self = this;
          $('#tablaRubros tbody').on('click','a.eliminar-rubro',function(e){
            e.preventDefault();
            const id = $(this).data('id');
            self.eliminarRubro(id);
          });
        }
        this.dtRubro.clear();
        this.rubrosNeg.forEach(r=>{
          const btn = `
            <a href="#" class="eliminar-rubro" data-id="${r.rubroxneg_id}">
              <i class="fa fa-trash"></i>
            </a>
          `;
          this.dtRubro.row.add([r.rubro_id, r.nombre, btn]);
        });
        this.dtRubro.draw(false);
      });
    })
    .finally(()=>$.unblockUI());
  },
  abrirModalAgregarRubro(){
    this.nuevoRubro = { rubro_id:null };
    this.bloquear('Cargando rubros...');
    axios.get(`${this.apphost}/rubro/listar`)
      .then(r=>{
        this.rubrosOptions = r.data.data || [];
        $('#modalRubro').modal('hide');
        $('#modalAgregarRubro').modal('show');
      })
      .finally(()=>$.unblockUI());
  },
  guardarRubro(){
    if(!this.nuevoRubro.rubro_id){
      return apprise('Selecciona un rubro');
    }
    this.bloquear('Guardando...');
    axios.post(`${this.apphost}/rubroxneg/crear`,{
      neg_id:this.negRubro.neg_id,
      rubro_id: typeof this.nuevoRubro.rubro_id === 'object' ? parseInt(this.nuevoRubro.rubro_id.rubro_id) : parseInt(this.nuevoRubro.rubro_id)
    })
    .then(()=>{
      apprise('Rubro agregado');
      $('#modalAgregarRubro').modal('hide');
    })
    .finally(()=>{
      $.unblockUI();
      this.listarRubrosNeg().then(()=>{
        $('#modalRubro').modal('show');
      });
    });
  },
  eliminarRubro(id){
    apprise('¿Eliminar rubro?',{confirm:true}, ok=>{
      if(!ok) return;
      this.bloquear('Eliminando...');
      axios.post(`${this.apphost}/rubroxneg/eliminar`,{ rubroxneg_id:id })
        .then(()=>{ apprise('Eliminado'); })
        .finally(()=>{
          $.unblockUI();
          this.listarRubrosNeg();
        });
    });
  },
  abrirModalLogo(n){
    this.logoNeg = {
      neg_id: parseInt(n.neg_id, 10),
      preview: n.img_logo || '',
      file: null,
      nueva_preview: ''
    };
    $('#modalLogoNeg').modal('show');
  },
  onSelectLogo(e){
    const file = e.target.files[0];
    if(!file) return;
    this.logoNeg.file = file;
    this.logoNeg.nueva_preview = URL.createObjectURL(file);
  },
  subirLogo(){
    apprise('Todavía no implementado 😏');
  },
  logoDefecto(){
    this.bloquear('Actualizando logo...');
    axios.post(`${this.apphost}/QQvN/neg/logo/defecto`, { neg_id: this.logoNeg.neg_id })
      .then(r=>{
        if(r.data.status=='ok'){
          this.logoNeg.preview = r.data.img_logo;
          apprise('Logo actualizado');
        }
      })
      .finally(()=>{
        $.unblockUI();
        this.listarNeg();
      });
  },
  logoRandom(){
    this.bloquear('Generando logo random...');
    axios.post(`${this.apphost}/QQvN/neg/logo/random`, { neg_id: this.logoNeg.neg_id })
      .then(r=>{
        if(r.data.status=='ok'){
          this.logoNeg.preview = r.data.img_logo;
          apprise('Logo random aplicado');
        }
      })
      .finally(()=>{
        $.unblockUI();
        this.listarNeg();
      });
  }
};