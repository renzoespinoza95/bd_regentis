<div class="row-fluid" id="appScreen">
  <div class="span12">

    <!-- ================= TITULO ================= -->
    <div class="titulo-fijo clearfix" style="margin-bottom:15px;">
      <div style="float:left;">
        <h2 style="margin:0;">Screens</h2>
      </div>

      <div class="btn-group pull-right">
        <button class="btn btn-info dropdown-toggle" data-toggle="dropdown">
          <i class="fa fa-bars"></i> Acciones <span class="caret"></span>
        </button>
        <ul class="dropdown-menu pull-right">
          <li>
            <a href="#" @click.prevent="abrirModalCrearScreen">
              <i class="fa fa-plus"></i> Nuevo screen
            </a>
          </li>
          <li class="divider"></li>
          <li>
            <a href="#" @click.prevent="exportarScreens">
              <i class="fa fa-download"></i> Exportar
            </a>
          </li>
          <li>
            <a href="#" @click.prevent="abrirModalImportar">
              <i class="fa fa-upload"></i> Importar
            </a>
          </li>
        </ul>
      </div>
    </div>

    <!-- ================= LAYOUT 3 COLUMNAS ================= -->
    <div class="row-fluid">

      <!-- COLUMNA 1: SIDEBAR IZQUIERDO DE SCREENS -->
      <div class="span4" style="border:1px solid #ddd; border-radius:6px; background:#fff; padding:10px;">
        
        <!-- Buscador -->
        <div style="margin-bottom:10px; position:relative;">
          <div class="input-prepend" style="width:100%; margin-bottom:0; display:flex;">
            <span class="add-on"><i class="fa fa-search"></i></span>
            <input
              type="text"
              v-model="filtroScreen"
              @keydown.esc="filtroScreen = ''"
              placeholder="Buscar por título, nombre o ruta... (ESC limpia)"
              style="flex:1; width:100%; box-sizing:border-box; height:30px;">
            <button
              v-if="filtroScreen"
              type="button"
              class="btn"
              title="Limpiar (ESC)"
              @click="filtroScreen = ''">
              <i class="fa fa-times"></i>
            </button>
          </div>
        </div>

        <!-- Lista con Scrollbar Vertical -->
        <div style="max-height:70vh; overflow-y:auto; padding-right:4px;">
          <div
            v-if="screensFiltrados.length === 0"
            class="muted"
            style="text-align:center; padding:25px 10px;">
            No se encontraron screens
          </div>

          <div
            v-for="s in screensFiltrados"
            :key="s.group_key"
            @click="seleccionarScreen(s)"
            :style="{
              border: (screenSeleccionado && screenSeleccionado.group_key == s.group_key) ? '1px solid #17a2b8' : '1px solid #e5e5e5',
              background: (screenSeleccionado && screenSeleccionado.group_key == s.group_key) ? '#e8f7fa' : '#fafafa',
              borderRadius: '5px',
              padding: '8px 10px',
              marginBottom: '8px',
              cursor: 'pointer',
              display: 'flex',
              alignItems: 'flex-start',
              gap: '10px',
              transition: 'all 0.15s ease'
            }">

            <!-- Botón de lápiz para editar el screen -->
            <button
              type="button"
              class="btn btn-mini"
              title="Editar screen"
              @click.stop="editarScreen(s)"
              style="flex-shrink:0; margin-top:2px; background:#17a2b8; background-image:none; border-color:#138496; color:#ffffff; text-shadow:none;">
              <i class="fa fa-pencil" style="color:#ffffff;"></i>
            </button>

            <!-- Miniatura de img_url -->
            <div style="flex-shrink:0; width:46px; height:46px; border-radius:4px; border:1px solid #ddd; background:#fff; display:flex; align-items:center; justify-content:center; overflow:hidden; margin-top:2px;">
              <img
                v-if="s.img_url"
                :src="s.img_url"
                :alt="s.titulo || s.nombre"
                style="width:100%; height:100%; object-fit:cover;">
              <i v-else class="fa fa-picture-o muted" style="font-size:18px; opacity:0.45;"></i>
            </div>

            <!-- Título, Nombre, Ruta y Tipos de Usuario -->
            <div style="flex:1; min-width:0; word-break:break-word;">
              <div style="font-weight:bold; font-size:14px; color:#222; line-height:1.3;">
                {{ s.titulo || '(Sin título)' }}
              </div>
              <div style="font-size:12px; color:#555; margin-top:2px;">
                <i class="fa fa-desktop muted"></i> {{ s.nombre }}
              </div>
              <div style="font-size:12px; color:#138496; font-family:monospace; margin-top:2px;">
                {{ s.vue_route || '/' }}
              </div>

              <!-- Tipos de usuario asignados en el sidebar -->
              <div v-if="s.tipos_usuario && s.tipos_usuario.length > 0" style="display:flex; flex-wrap:wrap; gap:4px; margin-top:6px;">
                <span
                  v-for="tu in s.tipos_usuario"
                  :key="tu.screen_id"
                  style="display:inline-flex; align-items:center; gap:4px; background:#2c3e50; color:#ffffff; padding:2px 8px; border-radius:999px; font-size:11px; line-height:1.4;">
                  <i class="fa fa-user" style="font-size:10px;"></i>
                  <span>{{ tu.descripcion }}</span>
                </span>
              </div>
            </div>

          </div>
        </div>
      </div>

      <!-- COLUMNA 2: RUBROS ASIGNADOS (PILLS) -->
      <div class="span5" style="border:1px solid #ddd; border-radius:6px; background:#fff; padding:12px; min-height:220px;">
        <h4 style="margin-top:0; border-bottom:1px solid #eee; padding-bottom:8px;">
          <i class="fa fa-tags" style="color:#17a2b8;"></i> Rubros asignados
          <span v-if="screenSeleccionado" class="muted" style="font-size:12px; font-weight:normal;">
            — {{ screenSeleccionado.titulo || screenSeleccionado.nombre }}
          </span>
        </h4>

        <div v-if="!screenSeleccionado" class="muted" style="padding:20px 0;">
          Selecciona un screen del panel izquierdo.
        </div>

        <div v-else>
          <div v-if="!screenSeleccionado.rubros || screenSeleccionado.rubros.length === 0" class="muted" style="padding:10px 0;">
            Este screen no tiene rubros asignados.
          </div>

          <div v-else style="display:flex; flex-wrap:wrap; gap:8px; padding-top:4px;">
            <span
              v-for="r in screenSeleccionado.rubros"
              :key="r.rubro_id"
              style="display:inline-flex; align-items:center; gap:6px; background:#17a2b8; color:#ffffff; padding:6px 14px; border-radius:999px; font-size:13px; font-weight:500;">
              <span>{{ r.icono || '' }}</span>
              <span>{{ r.nombre }}</span>
            </span>
          </div>
        </div>
      </div>

      <!-- COLUMNA 3: TIPOS DE USUARIO ASIGNADOS -->
      <div class="span3" style="border:1px solid #ddd; border-radius:6px; background:#fff; padding:12px; min-height:220px;">
        <h4 style="margin-top:0; border-bottom:1px solid #eee; padding-bottom:8px;">
          <i class="fa fa-users" style="color:#17a2b8;"></i> Tipos de Usuario
        </h4>

        <div v-if="!screenSeleccionado" class="muted" style="padding:20px 0;">
          Selecciona un screen del panel izquierdo.
        </div>

        <div v-else style="padding-top:4px;">
          <div v-if="screenSeleccionado.tipos_usuario && screenSeleccionado.tipos_usuario.length > 0" style="display:flex; flex-direction:column; gap:8px;">
            <div
              v-for="tu in screenSeleccionado.tipos_usuario"
              :key="tu.screen_id"
              style="display:flex; align-items:center; justify-content:space-between; gap:6px;">
              <span style="display:inline-flex; align-items:center; gap:6px; background:#2c3e50; color:#ffffff; padding:6px 14px; border-radius:999px; font-size:13px; font-weight:500;">
                <i class="fa fa-id-badge"></i>
                <span>{{ tu.descripcion }}</span>
              </span>
              <span class="muted" style="font-size:11px;">#{{ tu.screen_id }}</span>
            </div>
          </div>
          <div v-else class="muted" style="padding:10px 0;">
            Sin definir
          </div>

          <div v-if="screenSeleccionado.img_url" style="margin-top:16px; border-top:1px solid #eee; padding-top:12px;">
            <div style="font-size:12px; color:#666; margin-bottom:6px;">Imagen asociada:</div>
            <img
              :src="screenSeleccionado.img_url"
              alt="Screen"
              style="max-width:100%; max-height:140px; border-radius:4px; border:1px solid #ddd; object-fit:contain;">
          </div>
        </div>
      </div>

    </div>

    <!-- ================= MODAL SCREEN ================= -->
    <div id="modalScreen" class="modal hide fade fullscreen">
      <div class="modal-header">
        <button class="close" data-dismiss="modal">×</button>
        <h3>{{ modoScreen=='crear' ? 'Nuevo Screen' : 'Editar Screen' }}</h3>
      </div>

      <div class="modal-body">

        <div class="control-group">
          <label>Título</label>
          <input v-model="formScreen.titulo" class="input-xxlarge">
        </div>

        <div class="control-group">
          <label>Nombre</label>
          <input v-model="formScreen.nombre" @input="generarRutaVue" class="input-xxlarge">
        </div>

        <div class="control-group">
          <label>Ruta Vue</label>
          <input v-model="formScreen.vue_route" class="input-xxlarge" readonly>
        </div>

        <div class="control-group">
          <label>Rubro</label>
          <v-select
            multiple
            :options="rubrosOptions"
            label="nombre"
            v-model="formScreen.rubros">
          </v-select>
        </div>

        <div class="control-group">
          <label>Tipos de Usuarios</label>
          <v-select
            multiple
            :options="tiposUsuOptions"
            label="descripcion"
            v-model="formScreen.tipos_usu_objs">
          </v-select>
        </div>

        <div class="control-group" v-if="modoScreen=='editar'">
          <label>Imagen (Arrastra aquí la URL de una imagen)</label>
          <div
            @dragover.prevent="dragOverImg = true"
            @dragleave.prevent="dragOverImg = false"
            @drop.prevent="onDropImagen"
            :style="{
              border: dragOverImg ? '2px dashed #17a2b8' : '2px dashed #cccccc',
              background: dragOverImg ? '#e8f7fa' : '#fafafa',
              borderRadius: '6px',
              padding: '15px',
              textAlign: 'center',
              maxWidth: '530px',
              transition: 'all 0.15s ease'
            }">

            <div v-if="formScreen.img_url" style="margin-bottom:10px;">
              <img
                :src="formScreen.img_url"
                alt="Vista previa"
                style="max-height:140px; max-width:100%; border-radius:4px; border:1px solid #ddd; object-fit:contain;">
            </div>

            <div style="color:#666; font-size:13px; margin-bottom:8px;">
              <i class="fa fa-cloud-upload"></i> Arrastra y suelta una imagen o URL desde el navegador aquí
            </div>

            <div class="input-append" style="margin-bottom:0;">
              <input
                type="text"
                v-model="formScreen.img_url"
                placeholder="https://..."
                class="input-xlarge">
              <button
                v-if="formScreen.img_url"
                type="button"
                class="btn btn-danger"
                @click="formScreen.img_url = ''">
                <i class="fa fa-times"></i>
              </button>
            </div>
          </div>
        </div>

      </div>

      <div class="modal-footer" style="text-align:left;">
        <button class="btn btn-primary" @click="guardarScreen">Guardar</button>
        <button class="btn" data-dismiss="modal">Cancelar</button>
        <button
          v-if="modoScreen=='editar'"
          type="button"
          class="btn btn-danger"
          @click="eliminarScreen(formScreen)">
          <i class="fa fa-trash"></i> Eliminar
        </button>
      </div>
    </div>

    <!-- ================= MODAL IMPORTAR JSON ================= -->
    <div id="modalImportarScreen" class="modal hide fade">
      <div class="modal-header">
        <button class="close" data-dismiss="modal">×</button>
        <h3><i class="fa fa-upload"></i> Importar Screens (JSON)</h3>
      </div>

      <div class="modal-body">
        <div class="alert alert-warning" style="margin-bottom:12px;">
          <strong>Atención:</strong> Al importar se ejecutará un <code>TRUNCATE</code> en la tabla <code>deux_screen</code> (y sus rubros asociados) reemplazando todos los registros actuales por los del archivo JSON.
        </div>

        <div class="control-group">
          <label>Selecciona el archivo JSON (<code>screens_regentis.json</code>):</label>
          <input
            ref="inputArchivoJson"
            type="file"
            accept=".json,application/json"
            @change="onSeleccionarArchivoJson">
        </div>

        <div v-if="importError" class="alert alert-error" style="margin-top:10px; margin-bottom:0;">
          {{ importError }}
        </div>

        <div v-if="importData && importData.length > 0" class="alert alert-info" style="margin-top:10px; margin-bottom:0;">
          <i class="fa fa-check-circle"></i> Archivo válido: <strong>{{ importData.length }}</strong> registros listos para importar.
        </div>
      </div>

      <div class="modal-footer">
        <button
          class="btn btn-primary"
          :disabled="!importData || importData.length === 0"
          @click="confirmarImportarScreens">
          <i class="fa fa-upload"></i> Importar y Reemplazar
        </button>
        <button class="btn" data-dismiss="modal">Cancelar</button>
      </div>
    </div>

  </div>
</div>

<script>
Vue.component('v-select', VueSelect.VueSelect);

const appScreen = new Vue({
  el:'#appScreen',

  data:{
    apphost:(typeof apphost!=='undefined'?apphost:''),

    screensRaw:[],
    filtroScreen:'',
    screenSeleccionado:null,

    rubrosOptions:[],
    tiposUsuOptions:[],

    dragOverImg:false,

    importData:null,
    importError:'',

    modoScreen:'crear',
    formScreen:{
      screen_id:null,
      screen_ids:[],
      nombre:'',
      titulo:'',
      vue_route:'',
      img_url:'',
      rubros:[],
      tipos_usu_objs:[]
    }
  },

  computed:{
    screensAgrupados(){
      const mapa = new Map();

      (this.screensRaw || []).forEach(row => {
        const rutaNorm = (row.vue_route || '').trim().toLowerCase();
        const key = rutaNorm ? `route:${rutaNorm}` : `id:${row.screen_id}`;

        if(!mapa.has(key)){
          mapa.set(key, {
            group_key: key,
            screen_id: row.screen_id,
            screen_ids: [row.screen_id],
            nombre: row.nombre || '',
            titulo: row.titulo || '',
            vue_route: row.vue_route || '',
            img_url: row.img_url || '',
            rubros: [],
            tipos_usuario: []
          });
        } else {
          const g = mapa.get(key);
          g.screen_ids.push(row.screen_id);
          if(!g.img_url && row.img_url){
            g.img_url = row.img_url;
          }
          if(row.titulo && g.titulo && !g.titulo.split(' / ').includes(row.titulo)){
            g.titulo = `${g.titulo} / ${row.titulo}`;
          }
        }

        const grupo = mapa.get(key);

        if(row.tipoxusu_id && row.tipoxusu_descripcion){
          const yaExisteTipo = grupo.tipos_usuario.some(t => t.tipoxusu_id == row.tipoxusu_id);
          if(!yaExisteTipo){
            grupo.tipos_usuario.push({
              screen_id: row.screen_id,
              tipoxusu_id: row.tipoxusu_id,
              descripcion: row.tipoxusu_descripcion
            });
          }
        }

        (row.rubros || []).forEach(r => {
          const yaExisteRubro = grupo.rubros.some(x => x.rubro_id == r.rubro_id);
          if(!yaExisteRubro){
            grupo.rubros.push(r);
          }
        });
      });

      return Array.from(mapa.values());
    },

    screensFiltrados(){
      const q = (this.filtroScreen || '').toLowerCase().trim();
      if(!q) return this.screensAgrupados;

      return this.screensAgrupados.filter(s => {
        const titulo = (s.titulo || '').toLowerCase();
        const nombre = (s.nombre || '').toLowerCase();
        const ruta   = (s.vue_route || '').toLowerCase();
        const tipos  = (s.tipos_usuario || []).map(t => (t.descripcion || '').toLowerCase()).join(' ');
        return titulo.includes(q) || nombre.includes(q) || ruta.includes(q) || tipos.includes(q);
      });
    }
  },

  methods:{

    bloquear(msg){
      $.blockUI({message:`<h4>${msg}</h4>`});
    },

    seleccionarScreen(s){
      this.screenSeleccionado = s;
    },

    /* ================= LISTAR ================= */
    listarScreen(){

      const keyPrevio = this.screenSeleccionado ? this.screenSeleccionado.group_key : null;

      this.bloquear('Cargando...');

      axios.get(`${this.apphost}/xoxo/frida/screen/listar`)
      .then(r=>{

        this.screensRaw = r.data.data || [];

        const agrupados = this.screensAgrupados;

        if(agrupados.length > 0){
          const encontrado = keyPrevio ? agrupados.find(x => x.group_key === keyPrevio) : null;
          this.screenSeleccionado = encontrado || agrupados[0];
        } else {
          this.screenSeleccionado = null;
        }

      })
      .finally(()=>$.unblockUI());
    },

    /* ================= EXPORTAR JSON ================= */
    exportarScreens(){

      this.bloquear('Exportando...');

      axios.get(`${this.apphost}/xoxo/frida/screen/exportar`)
      .then(r=>{

        const jsonStr = JSON.stringify(r.data, null, 2);
        const blob = new Blob([jsonStr], { type: 'application/json;charset=utf-8' });
        const url = URL.createObjectURL(blob);

        const a = document.createElement('a');
        a.href = url;
        a.download = 'screens_regentis.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);

      })
      .catch(()=>{
        apprise('Error al exportar los screens.');
      })
      .finally(()=>$.unblockUI());

    },

    /* ================= IMPORTAR JSON ================= */
    abrirModalImportar(){
      this.importData = null;
      this.importError = '';
      if(this.$refs.inputArchivoJson){
        this.$refs.inputArchivoJson.value = '';
      }
      $('#modalImportarScreen').modal('show');
    },

    onSeleccionarArchivoJson(e){
      this.importData = null;
      this.importError = '';

      const file = e.target.files && e.target.files[0];
      if(!file) return;

      const reader = new FileReader();
      reader.onload = (ev) => {
        try{
          const parsed = JSON.parse(ev.target.result);
          const lista = Array.isArray(parsed)
            ? parsed
            : (Array.isArray(parsed.data) ? parsed.data : null);

          if(!lista || lista.length === 0){
            this.importError = 'El archivo JSON no contiene registros de screens.';
            return;
          }

          this.importData = lista;
        }catch(err){
          this.importError = 'Archivo JSON inválido: ' + err.message;
        }
      };
      reader.readAsText(file, 'UTF-8');
    },

    confirmarImportarScreens(){
      if(!this.importData || this.importData.length === 0) return;

      this.bloquear('Importando...');

      axios.post(`${this.apphost}/xoxo/frida/screen/importar`, {
        data: this.importData
      })
      .then(r=>{
        $('#modalImportarScreen').modal('hide');
        const total = r.data?.insertados ?? this.importData.length;
        apprise(`Importación completada (${total} registros).`);
      })
      .catch(err=>{
        const msg = err.response?.data?.msg || 'Error al importar el archivo JSON.';
        apprise(msg);
      })
      .finally(()=>{
        $.unblockUI();
        this.screenSeleccionado = null;
        this.listarScreen();
      });
    },

    cargarRubros(){
      return axios.get(`${this.apphost}/xoxo/frida/rubro/listar`)
      .then(r=>{
        this.rubrosOptions = r.data.data || [];
      });
    },

    cargarTiposUsuario(){
      return axios.get(`${this.apphost}/xoxo/frida/tipoxusu/listar`)
      .then(r=>{
        this.tiposUsuOptions = r.data.data || [];
      });
    },

    abrirModalCrearScreen(){
      this.modoScreen='crear';
      this.dragOverImg=false;
      this.formScreen={
        screen_id:null,
        screen_ids:[],
        nombre:'',
        titulo:'',
        vue_route:'',
        img_url:'',
        rubros:[],
        tipos_usu_objs:[]
      };
      Promise.all([this.cargarRubros(), this.cargarTiposUsuario()])
      .then(()=>{
        $('#modalScreen').modal('show');
      });
    },

    editarScreen(s){
      if(!s) return;

      this.screenSeleccionado = s;
      this.modoScreen='editar';
      this.dragOverImg=false;

      const tituloBase = (s.titulo || '').split(' / ')[0];

      this.formScreen={
        screen_id:s.screen_id,
        screen_ids:[...(s.screen_ids || [s.screen_id])],
        nombre:s.nombre,
        titulo:tituloBase,
        vue_route:s.vue_route,
        img_url:s.img_url || '',
        rubros:[],
        tipos_usu_objs:[]
      };

      Promise.all([this.cargarRubros(), this.cargarTiposUsuario()])
      .then(()=>{

        this.formScreen.rubros = [...(s.rubros || [])];

        const idsTipos = (s.tipos_usuario || []).map(t => String(t.tipoxusu_id));
        this.formScreen.tipos_usu_objs = this.tiposUsuOptions.filter(
          t => idsTipos.includes(String(t.tipoxusu_id))
        );

        $('#modalScreen').modal('show');

      });

    },

    onDropImagen(e){
      this.dragOverImg = false;
      const dt = e.dataTransfer;
      if(!dt) return;

      let url = '';

      const htmlData = dt.getData('text/html');
      if(htmlData){
        const match = htmlData.match(/<img[^>]+src=["']([^"']+)["']/i);
        if(match && match[1]){
          url = match[1].trim();
        }
      }

      if(!url){
        const uriList = dt.getData('text/uri-list');
        if(uriList){
          const firstUri = uriList.split('\n').map(l => l.trim()).find(l => l && !l.startsWith('#'));
          if(firstUri) url = firstUri;
        }
      }

      if(!url){
        const plain = dt.getData('text/plain');
        if(plain) url = plain.trim();
      }

      if(url){
        this.formScreen.img_url = url;
      }
    },

    guardarScreen(){

      this.bloquear('Guardando...');

      const url = this.modoScreen=='crear'
        ?'/xoxo/frida/screen/crear'
        :'/xoxo/frida/screen/editar';

      const rutaNorm = (this.formScreen.vue_route || '').trim().toLowerCase();
      const nextKey = rutaNorm ? `route:${rutaNorm}` : null;

      axios.post(this.apphost+url,{

        screen_id:this.formScreen.screen_id,

        screen_ids:this.formScreen.screen_ids,

        nombre:this.formScreen.nombre,

        titulo:this.formScreen.titulo,

        vue_route:this.formScreen.vue_route,

        img_url:this.formScreen.img_url,

        tipoxusu_ids:(this.formScreen.tipos_usu_objs || [])
          .map(t=>t.tipoxusu_id),

        rubros:(this.formScreen.rubros || [])
          .map(r=>r.rubro_id)

      })
      .then(()=>{

        if(nextKey){
          this.screenSeleccionado = { group_key: nextKey };
        }

        $('#modalScreen').modal('hide');

        apprise('Guardado');

      })
      .finally(()=>{

        $.unblockUI();

        this.listarScreen();

      });

    },

    eliminarScreen(s){
      apprise('¿Eliminar?',{confirm:true},ok=>{
        if(!ok)return;

        $('#modalScreen').modal('hide');
        this.bloquear('Eliminando...');
        axios.post(`${this.apphost}/xoxo/frida/screen/eliminar`,{
          screen_id: s.screen_id,
          screen_ids: s.screen_ids || [s.screen_id]
        })
        .finally(()=>{
          $.unblockUI();
          this.listarScreen();
        });
      });
    },

    generarRutaVue(){

      if(!this.formScreen.nombre){
        this.formScreen.vue_route='';
        return;
      }

      let ruta = this.formScreen.nombre
        .toLowerCase()
        .trim()
        .replace(/\s+/g,'_')
        .replace(/[^a-z0-9_]/g,'');

      this.formScreen.vue_route = '/' + ruta;

    }

  },

  mounted(){
    this.listarScreen();
  }

});
</script>