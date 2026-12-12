const usuariosExtrasMixin = {
  methods: {
    toggleFlechasScroll() {
      this.ocultarFlechasScroll = !this.ocultarFlechasScroll;
      this.actualizarFlechasScroll();
    },
    actualizarFlechasScroll() {
      const $wrapper = $('#tablaUsuarios_wrapper');
      if ($wrapper.length) {
        $wrapper.children().not('.dataTables_filter, .dataTables_scroll, .dataTables_info, .dataTables_paginate, .dataTables_processing').attr('data-scroll-arrow', '1');
        $wrapper.find('.dataTables_scroll').children().not('.dataTables_scrollHead, .dataTables_scrollBody, .dataTables_scrollFoot').attr('data-scroll-arrow', '1');
      }
      $('button, a, div').filter(function() {
        const $el = $(this);
        if ($el.closest('.dataTables_paginate, .navbar, .modal, #tablaUsuarios').length) return false;
        const txt = $el.text().trim();
        return (txt === '<' || txt === '>' || txt === '‹' || txt === '›') && $el.children().length === 0;
      }).attr('data-scroll-arrow', '1');

      $('body').toggleClass('ocultar-flechas-scroll', this.ocultarFlechasScroll);
    },
    async crearPin(u){
      bloquearUI('Generando PIN y Clave...');
      const response = await axios.post(this.apphost + '/KdB0/crearPin', { usu_id: u.usu_id });
      desbloquearUI();
      
      if(response.data.status === 'ok'){
        u.pin_code = response.data.pin_code;
        u.clavel = response.data.clavel;
        this.obtenerUsuarios();
        apprise('Código de Usuario: ' + response.data.cod_usu + '\nPIN: ' + response.data.pin_code + '\nClave: ' + response.data.clavel);
      } else {
        apprise(response.data.msg || 'No se pudo generar el PIN');
      }
    },
    reiniciarUsuario(u){
      apprise('¿Deseas reiniciar este usuario?', { 'verify': true }, async (r) => {
        if(!r) return;
        const response = await axios.post(this.apphost + '/usuario/reiniciar', { usu_id: u.usu_id });
        if(response.data.status === 'ok'){
          apprise('Usuario reiniciado correctamente');
          this.obtenerUsuarios();
        } else {
          apprise(response.data.msg || 'No se pudo reiniciar');
        }
      });
    },
    toggleFantasma(u) {
      axios.post(this.apphost + '/IS54/toggleIsFantasma', { usu_id: u.usu_id }).then(res => {
        if (res.data.res === 'ok') {
          u.is_fantasma = parseInt(res.data.is_fantasma);
          apprise(res.data.msg);
        }
      });
    },
    toggleIsActivo(u) {
      axios.post(this.apphost + '/IS54/toggleIsActivo', { usu_id: u.usu_id }).then(res => {
        if (res.data.res === 'ok') {
          u.is_activo = parseInt(res.data.is_activo);
          apprise(res.data.msg);
        }
      });
    },
    crearUsuarioAutomatico(){
      bloquearUI('Creando usuario automático...');
      axios.post(this.apphost + '/NTol/usuarioAutomatico').then(r => {
        desbloquearUI();
        if(r.data.success && r.data.usuario){
          const nuevoUsuario = r.data.usuario;

          // 1. Destruimos DataTables primero para evitar interferencia en el renderizado del DOM de Vue
          if ($.fn.DataTable.isDataTable('#tablaUsuarios')) {
            $('#tablaUsuarios').DataTable().destroy();
          }

          // 2. Agregamos el objeto al inicio de la matriz en Vue
          this.usuarios.unshift(nuevoUsuario);

          // 3. Volvemos a inicializar DataTables sobre el DOM actualizado
          this.$nextTick(() => {
            this.initDataTable('#tablaUsuarios');
          });

          // 4. Preguntar si desea iniciar sesión con el usuario recién creado
          apprise(`Usuario automático creado 🚀<br>¿Deseas iniciar sesión con <b>${nuevoUsuario.nombres_apellidos}</b>?`, { 'verify': true }, async (confirmar) => {
            if(!confirmar) return;
            await this.ejecutarLoginUsuario(nuevoUsuario.usu_id);
          });
        } else {
          this.obtenerUsuarios();
        }
      }).catch(() => desbloquearUI());
    },
    clave12(u){
      apprise('¿Asignar clave 12qw12 a este usuario?', { 'verify': true }, async (r) => {
        if(!r) return;
        const res = await axios.post(this.apphost + '/usuario/clave12', { usu_id: u.usu_id });
        if(res.data.status === 'ok'){
          apprise('Clave actualizada correctamente');
        }
      });
    },
    nuevoNegocio(u){
      apprise('¿Enviar botón de nuevo negocio a este usuario?', { 'verify': true }, async (r) => {
        if(!r) return;
        const res = await axios.post(this.apphost + '/usuario/nuevoNegocio', { usu_id: u.usu_id });
        if(res.data.status === 'ok'){
          apprise('Botón enviado correctamente');
        }
      });
    },
    iniciarSesionUsuario(u){
      $('.btn-group').removeClass('open');
      const nombreUsuario = u.nombres_apellidos || u.sobrenombre || ('ID ' + u.usu_id);
      setTimeout(() => {
        apprise(`¿Deseas iniciar sesión con <b>${nombreUsuario}</b>?`, { 'verify': true }, async (confirmar) => {
          if(!confirmar) return;
          await this.ejecutarLoginUsuario(u.usu_id);
        });
      }, 50);
    },
    async ejecutarLoginUsuario(usuId){
      bloquearUI('Iniciando sesión...');
      try {
        const res = await axios.post(this.apphost + '/YfrW/loginNeg', { usu_id: parseInt(usuId, 10) });
        desbloquearUI();
        const data = typeof res.data === 'string' ? JSON.parse(res.data) : res.data;
        if(data && (data.res === 'ok' || data.status === 'ok')){
          window.location.href = this.apphost + '/neg/inicio';
        } else {
          apprise((data && data.msg) || 'No se pudo iniciar sesión');
        }
      } catch (err) {
        desbloquearUI();
        apprise('Error al iniciar sesión');
      }
    }
  }
};