const propietariosMethods = {
  initEventosModalPropietario(){
    if(this._eventosPropInicializados) return;
    this._eventosPropInicializados = true;
    const self = this;

    $(document)
      .on('click', '#btn_modal_buscar_usu', function(){
        self.buscarUsuarioPorCodigo();
      })
      .on('keyup', '#modal_cod_usu', function(e){
        if(e.key === 'Enter' || e.keyCode === 13){
          e.preventDefault();
          self.buscarUsuarioPorCodigo();
        }
      })
      .on('click', '#btn_modal_asignar_usu', function(){
        const usuId = $(this).data('usu-id') || (self.propietario.usuario && self.propietario.usuario.usu_id);
        if(usuId) self.asignarPropietario(usuId);
      })
      .on('click', '#btn_asignar_usuario_actual', function(){
        self.asignarAdminActual();
      })
      .on('click', '.btn-quitar-prop', function(e){
        e.preventDefault();
        const negxusu_id = $(this).data('id');
        const nombre = $(this).data('nombre') || 'este usuario';
        self.eliminarPropietarioNeg({ negxusu_id, nombres_apellidos: nombre });
      })
      .on('click', '.btn-login-prop', function(e){
        e.preventDefault();
        const usu_id = $(this).data('usu-id');
        const nombre = $(this).data('nombre') || 'este propietario';
        self.loginComoPropietario({ usu_id, nombres_apellidos: nombre });
      });
  },
  abrirModalPropietario(n){
    this.initEventosModalPropietario();
    this.negProp = {
      neg_id: parseInt(n.neg_id, 10),
      nombre: n.nombre || '',
      celular_informes: n.celular_informes || ''
    };
    this.propietario = { cod_usu: '', usuario: null };
    this.listaPropietarios = [];

    $('#modal_neg_nombre').text(this.negProp.nombre || '-');
    $('#modal_neg_id').html(this.negProp.neg_id ? `<span class="label label-inverse">#${this.negProp.neg_id}</span>` : '');
    $('#modal_neg_celular').html(this.negProp.celular_informes ? `<small style="margin-left:6px;"><i class="icon-phone"></i> ${this.negProp.celular_informes}</small>` : '');
    $('#modal_cod_usu').val('');
    $('#modal_card_usuario').hide();
    $('#btn_asignar_usuario_actual').hide();
    $('#modal_lista_propietarios').html('<div class="alert alert-info">Cargando propietarios...</div>');

    $('#modalPropietario').modal('show');
    this.cargarPropietariosNeg();
  },
  cargarPropietariosNeg(){
    if(!this.negProp || !this.negProp.neg_id) return;
    this.bloquear('Cargando propietarios...');
    axios.post(`${this.apphost}/QQvN/neg/propietarios`, { neg_id: this.negProp.neg_id })
      .then(r=>{
        if(r.data.status === 'ok'){
          this.listaPropietarios = r.data.rows || r.data.data || [];
          this.currentAdminUsuId = parseInt(r.data.current_usu_id || 0, 10);

          const yaAsignadoAdmin = this.currentAdminUsuId && this.listaPropietarios.some(p => parseInt(p.usu_id, 10) === this.currentAdminUsuId);
          if(this.currentAdminUsuId && !yaAsignadoAdmin){
            $('#btn_asignar_usuario_actual').show();
          } else {
            $('#btn_asignar_usuario_actual').hide();
          }

          this.renderListaPropietariosHTML();
        } else {
          apprise(r.data.msg || 'No se pudieron cargar los propietarios');
        }
      })
      .catch(err=>{
        console.error(err);
        apprise('Error al cargar propietarios');
      })
      .finally(()=>$.unblockUI());
  },
  renderListaPropietariosHTML(){
    const $cont = $('#modal_lista_propietarios');
    if(!this.listaPropietarios || this.listaPropietarios.length === 0){
      $cont.html('<div class="alert">No hay propietarios asignados</div>');
      return;
    }

    let html = `
      <table class="table table-bordered table-striped table-condensed" style="margin-bottom:0;">
        <thead>
          <tr>
            <th style="width:45px;">Foto</th>
            <th>Usuario</th>
            <th>Contacto</th>
            <th style="width:145px;">Acciones</th>
          </tr>
        </thead>
        <tbody>
    `;

    this.listaPropietarios.forEach(p => {
      const img = (p.img_perfil && p.img_perfil !== '7pyi.jpg')
        ? p.img_perfil
        : 'https://barsi-img.b-cdn.net/regx/lUT1EQ.jpg';
      const cod = p.cod_usu ? `<span class="label">${p.cod_usu}</span>` : '';
      const nick = p.sobrenombre ? ` <small class="muted">(${p.sobrenombre})</small>` : '';
      const cel = p.celular ? `<div><small><i class="icon-phone"></i> ${p.celular}</small></div>` : '';
      const email = p.email ? `<div><small class="muted">${p.email}</small></div>` : '';

      html += `
        <tr>
          <td style="text-align:center;">
            <img src="${img}" style="width:36px; height:36px; border-radius:50%; object-fit:cover; border:1px solid #ddd;">
          </td>
          <td>
            <div><b>${p.nombres_apellidos || '-'}</b></div>
            ${cod}${nick}
          </td>
          <td>${cel}${email}</td>
          <td style="text-align:center;">
            <button type="button" class="btn btn-mini btn-primary btn-login-prop" data-usu-id="${p.usu_id}" data-nombre="${p.nombres_apellidos || ''}">
              <i class="icon-share-alt icon-white"></i> Ingresar
            </button>
            <button type="button" class="btn btn-mini btn-danger btn-quitar-prop" data-id="${p.negxusu_id}" data-nombre="${p.nombres_apellidos || ''}">
              <i class="icon-trash icon-white"></i>
            </button>
          </td>
        </tr>
      `;
    });

    html += `</tbody></table>`;
    $cont.html(html);
  },
  buscarUsuarioPorCodigo(){
    const cod = ($('#modal_cod_usu').val() || this.propietario.cod_usu || '').trim();
    if(!cod){
      return apprise('Ingresa el código del usuario');
    }
    this.propietario.cod_usu = cod;
    this.propietario.usuario = null;
    $('#modal_card_usuario').hide();

    this.bloquear('Buscando usuario...');
    axios.post(`${this.apphost}/QQvN/buscarUsuarioCodUsu`, { cod_usu: cod })
      .then(r=>{
        if(r.data.status === 'ok' && r.data.usuario){
          const u = r.data.usuario;
          this.propietario.usuario = u;
          const img = (u.img_perfil && u.img_perfil !== '7pyi.jpg')
            ? u.img_perfil
            : 'https://barsi-img.b-cdn.net/regx/lUT1EQ.jpg';

          $('#modal_usu_img').attr('src', img);
          $('#modal_usu_nombre').text(u.nombres_apellidos || '-');
          $('#modal_usu_sobrenombre').text(u.sobrenombre ? `Usuario: ${u.sobrenombre}` : '');
          $('#modal_usu_cod').text(u.cod_usu ? `Código: ${u.cod_usu}` : '');
          $('#modal_usu_cel').text(u.celular ? `Celular: ${u.celular}` : '');
          $('#modal_usu_email').text(u.email ? `Email: ${u.email}` : '');
          $('#btn_modal_asignar_usu').data('usu-id', u.usu_id);
          $('#modal_card_usuario').show();
        } else {
          apprise(r.data.msg || 'Usuario no encontrado');
        }
      })
      .catch(err=>{
        const msg = err.response && err.response.data && err.response.data.msg ? err.response.data.msg : 'Usuario no encontrado';
        apprise(msg);
      })
      .finally(()=>$.unblockUI());
  },
  asignarAdminActual(){
    if(!this.currentAdminUsuId){
      return apprise('No se pudo identificar al usuario administrador actual');
    }

    this.bloquear('Verificando si el usuario ya tiene negocio...');
    axios.post(`${this.apphost}/QQvN/verificarNegocioAdmin`)
      .then(r => {
        $.unblockUI();
        if(r.data.status === 'ok'){
          this.adminTieneNegocio = !!r.data.tiene_negocio;
          if(this.adminTieneNegocio){
            const negNombre = r.data.negocio && r.data.negocio.nombre ? ` (<b>${r.data.negocio.nombre}</b>)` : '';
            apprise(`El usuario actual ya tiene un negocio asignado${negNombre}. No se puede asignar nuevamente.`);
            return;
          }
          this.asignarPropietario(this.currentAdminUsuId);
        } else {
          apprise(r.data.msg || 'No se pudo verificar si el usuario tiene negocio');
        }
      })
      .catch(err => {
        $.unblockUI();
        console.error('Error al verificar negocio del administrador:', err);
        const msg = err.response && err.response.data && err.response.data.msg
          ? err.response.data.msg
          : 'Error al verificar si el usuario actual tiene negocio';
        apprise(msg);
      });
  },
  asignarPropietario(usu_id){
    const uid = parseInt(usu_id, 10);
    if(!uid || !this.negProp.neg_id){
      return apprise('Datos inválidos para asignar propietario');
    }
    this.bloquear('Asignando propietario...');
    axios.post(`${this.apphost}/negxusu/asignar`, {
      neg_id: this.negProp.neg_id,
      usu_id: uid
    })
      .then(r=>{
        if(r.data.status === 'ok'){
          apprise('Propietario asignado correctamente');
          this.propietario = { cod_usu: '', usuario: null };
          $('#modal_cod_usu').val('');
          $('#modal_card_usuario').hide();
          this.cargarPropietariosNeg();
          this.listarNeg();
        } else {
          apprise(r.data.msg || 'No se pudo asignar el propietario');
        }
      })
      .catch(err=>{
        const msg = err.response && err.response.data && err.response.data.msg ? err.response.data.msg : 'Error al asignar propietario';
        apprise(msg);
      })
      .finally(()=>$.unblockUI());
  },
  eliminarPropietarioNeg(p){
    apprise(`¿Quitar a <b>${p.nombres_apellidos}</b> como propietario de este negocio?`, { confirm: true }, ok=>{
      if(!ok) return;
      this.bloquear('Eliminando asignación...');
      axios.post(`${this.apphost}/QQvN/neg/propietario/eliminar`, { negxusu_id: p.negxusu_id })
        .then(r=>{
          if(r.data.status === 'ok'){
            apprise('Propietario removido');
            this.cargarPropietariosNeg();
            this.listarNeg();
          } else {
            apprise(r.data.msg || 'Error al quitar propietario');
          }
        })
        .catch(()=>{ apprise('Error al quitar propietario'); })
        .finally(()=>$.unblockUI());
    });
  },
  loginComoPropietario(p){
    apprise(`¿Ingresar al panel del negocio como <b>${p.nombres_apellidos}</b>?`, { confirm: true }, ok=>{
      if(!ok) return;
      this.bloquear('Iniciando sesión...');
      axios.post(`${this.apphost}/YfrW/loginNeg`, {
        neg_id: this.negProp.neg_id,
        usu_id: p.usu_id
      })
        .then(r=>{
          if(r.data && (r.data.res === 'ok' || r.data.status === 'ok')){
            window.location.href = `${this.apphost}/admin/dash`;
          } else {
            apprise(r.data.msg || 'No se pudo iniciar sesión');
          }
        })
        .catch(err=>{
          const msg = err.response && err.response.data && err.response.data.msg ? err.response.data.msg : 'Error al iniciar sesión como propietario';
          apprise(msg);
        })
        .finally(()=>$.unblockUI());
    });
  }
};