<div class="row-fluid" id="appMenu">
	<div class="span12">

		<h2>Lista de Menu</h2>

		<div class="form-actions">
			<button class="btn btn-success" @click="nuevoMenu">
				<i class="icon-plus icon-white"></i> Agregar
			</button>

			<button class="btn btn-info" @click="abrirModalRoles">
				<i class="icon-user icon-white"></i> Roles
			</button>

			<div class="btn-group">
				<button class="btn btn-primary dropdown-toggle" data-toggle="dropdown">
					<i class="icon-folder-open icon-white"></i> Datos <span class="caret"></span>
				</button>
				<ul class="dropdown-menu">
					<li><a href="#" @click.prevent="exportarJson"><i class="icon-download"></i> Exportar</a></li>
					<li><a href="#" @click.prevent="abrirModalImportar"><i class="icon-upload"></i> Importar</a></li>
				</ul>
			</div>
		</div>

		<table class="table table-bordered table-striped">

			<thead>
				<tr>
					<th></th>
					<th>ID</th>
					<th>Título</th>
					<th>Orden</th>
					<th>Roles</th>
					<th>Submenús</th>
				</tr>
			</thead>

			<tbody ref="tbodyMenu">

				<tr v-for="m in menus" :key="m.menu_id" :data-id="m.menu_id">

					<td>
						<div class="btn-group">
							<button class="btn btn-mini btn-info dropdown-toggle" data-toggle="dropdown" style="color:#fff;">
								<i class="icon-cog icon-white"></i> <span class="caret"></span>
							</button>

							<ul class="dropdown-menu">
								<li><a href="#" @click.prevent="editarMenu(m)">Editar</a></li>
								<li><a href="#" @click.prevent="eliminarMenu(m)">Eliminar</a></li>
							</ul>

						</div>
					</td>

					<td>{{ m.menu_id }}</td>
					<td>{{ m.titulo }}</td>

					<td style="cursor:move">
						<span class="label label-info">⇅</span>
					</td>

					<td>{{ m.roles }}</td>

					<td>
						<button class="btn btn-mini btn-primary" @click="abrirSubmenus(m)">
							☰ ({{ m.total_submenus }})
						</button>
					</td>

				</tr>

			</tbody>
		</table>


<!-- ===========================
MODAL MENU
=========================== -->

<div class="modal hide fade" id="modalMenu">

	<div class="modal-header">
		<h3>{{ form.menu_id ? 'Editar Menú' : 'Nuevo Menú' }}</h3>
	</div>

	<div class="modal-body">

		<label>Título</label>
		<input class="input-xxlarge" v-model="form.titulo">

		<label style="margin-top:10px">Roles</label>
		<select class="input-xxlarge" v-model="form.roles_ids" multiple style="height:110px">
			<option v-for="t in tipos" :key="t.rol_id" :value="Number(t.rol_id)">
				{{ t.descripcion }} ({{ t.nombre }})
			</option>
		</select>
		<span class="help-block" style="font-size:11px;margin-top:3px">Mantenga presionado Ctrl para seleccionar uno o varios roles.</span>

	</div>

	<div class="modal-footer">

		<button class="btn btn-primary" @click="guardarMenu">Guardar</button>

		<button class="btn" data-dismiss="modal">Cancelar</button>

	</div>

</div>


<!-- ===========================
MODAL IMPORTAR JSON
=========================== -->

<div class="modal hide fade" id="modalImportar">

	<div class="modal-header">
		<button type="button" class="close" data-dismiss="modal">×</button>
		<h3>Importar Menús (JSON)</h3>
	</div>

	<div class="modal-body">

		<input type="file" ref="inputImportJson" accept=".json,application/json" @change="onFileImportarChange" style="display:none;">

		<button type="button" class="btn btn-info" @click="$refs.inputImportJson.click()">
			<i class="icon-folder-open icon-white"></i> Seleccionar archivo JSON
		</button>

		<span v-if="importFileName" style="margin-left:10px;font-weight:bold;">
			{{ importFileName }}
		</span>

		<div v-if="importResumen" class="alert alert-info" style="margin-top:12px;margin-bottom:0;">
			<div><strong>Archivo listo para importar:</strong></div>
			<div>• Menús detectados: <strong>{{ importResumen.totalMenus }}</strong></div>
			<div>• Submenús detectados: <strong>{{ importResumen.totalSubmenus }}</strong></div>
			<div>• Roles detectados: <strong>{{ importResumen.totalRoles }}</strong></div>
		</div>

	</div>

	<div class="modal-footer">

		<button class="btn btn-success" :disabled="!importData" @click="importarJson">
			<i class="icon-upload icon-white"></i> Importar
		</button>

		<button class="btn" data-dismiss="modal">Cancelar</button>

	</div>

</div>


<!-- ===========================
MODAL SUBMENUS
=========================== -->

<div class="modal hide fade" id="modalSubmenus">

	<div class="modal-header">
		<h3>Submenús de {{ menuActual.titulo }}</h3>
	</div>

	<div class="modal-body">

		<button class="btn btn-success btn-mini" @click="nuevoSubmenu">
			<i class="icon-plus icon-white"></i> Agregar Submenú
		</button>

		<table class="table table-bordered table-striped" style="margin-top:10px">

			<thead>
				<tr>
					<th>Título</th>
					<th>URL</th>
					<th>Orden</th>
					<th>Target</th>
					<th>Acciones</th>
				</tr>
			</thead>

			<tbody ref="tbodySubmenu">

				<tr v-for="s in submenus" :key="s.submenu_id" :data-id="s.submenu_id">

					<td>{{ s.titulo }}</td>
					<td>{{ s.url }}</td>

					<td class="drag-handle" style="cursor:move;text-align:center">
						<span class="label label-info">⇅</span>
					</td>

					<td>{{ s.target }}</td>

					<td>
						<button class="btn btn-mini" @click="editarSubmenu(s)">Editar</button>
						<button class="btn btn-mini btn-danger" @click="eliminarSubmenu(s)">Eliminar</button>
					</td>

				</tr>

			</tbody>
		</table>

	</div>

	<div class="modal-footer">
		<button class="btn" data-dismiss="modal">Cerrar</button>
	</div>

</div>


<!-- ===========================
MODAL SUBMENU FORM
=========================== -->

<div class="modal hide fade" id="modalSubmenuForm">

	<div class="modal-header">
		<h3>{{ formSub.submenu_id ? 'Editar Submenú' : 'Nuevo Submenú' }}</h3>
	</div>

	<div class="modal-body">

		<label>Título</label>
		<input class="input-xlarge" v-model="formSub.titulo">

		<label>URL</label>
		<input class="input-xlarge" v-model="formSub.url">

		<label>Orden</label>
		<input class="input-mini" v-model="formSub.orden">

		<label>Target</label>
		<input class="input-mini" v-model="formSub.target">

	</div>

	<div class="modal-footer">

		<button class="btn btn-primary" @click="guardarSubmenu">Guardar</button>

		<button class="btn" data-dismiss="modal">Cancelar</button>

	</div>

</div>


<!-- ===========================
MODAL ROLES
=========================== -->

<div class="modal hide fade" id="modalRoles">

	<div class="modal-header">
		<h3>Roles</h3>
	</div>

	<div class="modal-body">

		<button class="btn btn-success btn-mini" @click="nuevoRol">
			<i class="icon-plus icon-white"></i> Agregar
		</button>

		<table class="table table-bordered table-striped" style="margin-top:10px">

			<thead>
				<tr>
					<th>ID</th>
					<th>Descripción</th>
					<th>Acciones</th>
				</tr>
			</thead>

			<tbody>

				<tr v-for="t in tipos" :key="t.rol_id">

					<td>{{ t.rol_id }}</td>
					<td>{{ t.nombre }}</td>
					<td>{{ t.descripcion }}</td>

					<td>

						<div class="btn-group">

							<button class="btn btn-mini dropdown-toggle" data-toggle="dropdown">
								⚙ <span class="caret"></span>
							</button>

							<ul class="dropdown-menu">

								<li><a href="#" @click.prevent="editarRol(t)">Editar</a></li>
								<li><a href="#" @click.prevent="eliminarRol(t)">Eliminar</a></li>
								<li><a href="#" @click.prevent="abrirPermisos(t)">Permisos</a></li>
								<li><a href="#" @click.prevent="abrirMenuInicio(t)">Menu inicio</a></li>

							</ul>

						</div>

					</td>

				</tr>

			</tbody>
		</table>

	</div>

	<div class="modal-footer">
		<button class="btn" data-dismiss="modal">Cerrar</button>
	</div>

</div>


<!-- ===========================
MODAL ROL FORM
=========================== -->

<div class="modal hide fade" id="modalRolForm">

	<div class="modal-header">
		<h3>{{ formTipo.rol_id ? 'Editar Rol' : 'Nuevo Rol' }}</h3>
	</div>

	<div class="modal-body">

		<label>Descripción</label>
		<input class="input-xlarge" v-model="formTipo.descripcion">

	</div>

	<div class="modal-footer">

		<button class="btn btn-primary" @click="guardarRol">Guardar</button>
		<button class="btn" data-dismiss="modal">Cancelar</button>

	</div>

</div>

<!-- ===========================
MODAL MENU INICIO
=========================== -->

<div class="modal hide fade" id="modalMenuInicio">

    <div class="modal-header">
        <h3>Menú Inicio - {{ tipoActual.descripcion }}</h3>
    </div>

    <div class="modal-body">

        <label>Menú</label>
        <select v-model="menuSeleccionado" @change="cargarSubmenusMenu">
            <option value="">Seleccione</option>
            <option v-for="m in menus" :value="m.menu_id">
                {{ m.titulo }}
            </option>
        </select>

        <label style="margin-top:10px">Submenú</label>
        <select v-model="submenuSeleccionado">
            <option value="">Seleccione</option>
            <option v-for="s in submenusMenuInicio" :value="s.submenu_id">
                {{ s.titulo }}
            </option>
        </select>

    </div>

    <div class="modal-footer">

        <button class="btn btn-primary" @click="guardarMenuInicio">
            Guardar
        </button>

        <button class="btn" data-dismiss="modal">Cancelar</button>

    </div>

</div>


<!-- ===========================
MODAL PERMISOS
=========================== -->

<div class="modal hide fade" id="modalPermisos">

	<div class="modal-header">
		<h3>Permisos - {{ tipoActual.descripcion }}</h3>
	</div>

	<div class="modal-body">

		<label v-for="m in menus" style="display:block">

			<input type="checkbox"
			:value="m.menu_id"
			v-model="menusAsignados">

			{{ m.titulo }}

		</label>

	</div>

	<div class="modal-footer">

		<button class="btn btn-primary" @click="guardarPermisos">Guardar</button>

		<button class="btn" data-dismiss="modal">Cerrar</button>

	</div>

</div>

</div>
</div>


<script>

	new Vue({

		el:'#appMenu',

		data:{

			apphost:apphost,
			menuSeleccionado:'',
			submenuSeleccionado:'',
			submenusMenuInicio:[],
			menus:[],
			tipos:[],
			submenus:[],

			menuActual:{},

			form:{ titulo:'', roles_ids:[] },
			formSub:{},

			formTipo:{},

			tipoActual:{},

			menusAsignados:[],

			importData:null,
			importFileName:'',
			importResumen:null

		},

		methods:{

			listarMenus(){

				axios.get(this.apphost+'/menu/listar')
				.then(r=>this.menus=r.data);

			},

			cargarTipos(){

				axios.get(this.apphost+'/rol/listar')
				.then(r=>this.tipos=r.data);

			},

			nuevoMenu(){

				this.form={ titulo:'', roles_ids:[] };

				$('#modalMenu').modal('show');

			},

			editarMenu(m){

				const copia = JSON.parse(JSON.stringify(m));
				copia.roles_ids = m.roles_ids
					? String(m.roles_ids).split(',').map(x => Number(x)).filter(x => x > 0)
					: [];

				this.form = copia;

				$('#modalMenu').modal('show');

			},

			guardarMenu(){

				axios.post(this.apphost+'/menu/guardar',this.form)
				.then(()=>{
					$('#modalMenu').modal('hide');
					this.listarMenus();
				});

			},

			eliminarMenu(m){

				apprise(`¿Está seguro de eliminar el menú "${m.titulo}"?`, { verify: true }, (r) => {
					if(!r) return;

					axios.post(this.apphost+'/menu/eliminar',{ menu_id:m.menu_id })
					.then(()=>this.listarMenus());
				});

			},

			exportarJson(){

				axios.get(this.apphost+'/menu/exportar-json')
				.then(r => {
					const jsonStr = JSON.stringify(r.data, null, 2);
					const blob = new Blob([jsonStr], { type: 'application/json;charset=utf-8' });
					const url = URL.createObjectURL(blob);
					const a = document.createElement('a');
					a.href = url;
					a.download = 'menu_regentis.json';
					document.body.appendChild(a);
					a.click();
					document.body.removeChild(a);
					URL.revokeObjectURL(url);
				})
				.catch(() => {
					apprise('Error al exportar el archivo JSON');
				});

			},

			abrirModalImportar(){

				this.importData = null;
				this.importFileName = '';
				this.importResumen = null;

				if (this.$refs.inputImportJson) {
					this.$refs.inputImportJson.value = '';
				}

				$('#modalImportar').modal('show');

			},

			onFileImportarChange(e){

				const file = e.target.files[0];
				if (!file) return;

				this.importFileName = file.name;

				const reader = new FileReader();
				reader.onload = (evt) => {
					try {
						const parsed = JSON.parse(evt.target.result);
						if (!parsed || !Array.isArray(parsed.menus)) {
							this.importData = null;
							this.importResumen = null;
							apprise('El archivo JSON no tiene una estructura válida de menús.');
							return;
						}

						let totalSubmenus = 0;
						parsed.menus.forEach(m => {
							if (Array.isArray(m.submenus)) {
								totalSubmenus += m.submenus.length;
							}
						});

						this.importData = parsed;
						this.importResumen = {
							totalMenus: parsed.menus.length,
							totalSubmenus: totalSubmenus,
							totalRoles: Array.isArray(parsed.roles) ? parsed.roles.length : 0
						};
					} catch (err) {
						this.importData = null;
						this.importResumen = null;
						apprise('Error al leer el archivo JSON. Verifique su formato.');
					}
				};
				reader.readAsText(file, 'UTF-8');

			},

			importarJson(){

				if (!this.importData) {
					apprise('Seleccione un archivo JSON válido primero.');
					return;
				}

				axios.post(this.apphost+'/menu/importar-json', this.importData)
				.then(r => {
					if (r.data && r.data.status === 'ok') {
						$('#modalImportar').modal('hide');
						this.listarMenus();
						this.cargarTipos();
						apprise(r.data.msg || 'Menús importados correctamente.');
					} else {
						apprise((r.data && r.data.msg) || 'No se pudo importar el archivo JSON.');
					}
				})
				.catch(err => {
					const msg = (err.response && err.response.data && err.response.data.msg)
						? err.response.data.msg
						: 'Error al importar el archivo JSON.';
					apprise(msg);
				});

			},

			abrirModalRoles(){

				this.cargarTipos();

				$('#modalRoles').modal('show');

			},

			nuevoRol(){

				$('#modalRoles').modal('hide');

				this.formTipo={ descripcion:'' };

				$('#modalRolForm').modal('show');

			},

			editarRol(t){

				$('#modalRoles').modal('hide');

				this.formTipo=JSON.parse(JSON.stringify(t));

				$('#modalRolForm').modal('show');

			},

			guardarRol(){

				axios.post(this.apphost+'/rol/guardar',this.formTipo)
				.then(()=>{
					$('#modalRolForm').modal('hide');
					this.cargarTipos();
					$('#modalRoles').modal('show');
				});

			},

			eliminarRol(t){

				if(!confirm('¿Eliminar rol?')) return;

				axios.post(this.apphost+'/rol/eliminar',{
					rol_id:t.rol_id
				}).then(()=>this.cargarTipos());

			},

			abrirPermisos(t){

				$('#modalRoles').modal('hide');

				this.tipoActual=t;

				this.menusAsignados=[];

				axios.get(this.apphost+'/rol/menus/'+t.rol_id)
				.then(r=>{

					this.menusAsignados=r.data.map(x=>x.menu_id);

					$('#modalPermisos').modal('show');

				});

			},

			guardarPermisos(){

				axios.post(this.apphost+'/rol/guardar-menus',{

					rol_id:this.tipoActual.rol_id,
					menus:this.menusAsignados

				}).then(()=>{

					$('#modalPermisos').modal('hide');

					$('#modalRoles').modal('show');

				});

			},

			abrirSubmenus(m){

				this.menuActual=m;

				axios.get(this.apphost+'/submenu/listar/'+m.menu_id)
				.then(r=>{

					this.submenus=r.data;

					this.$nextTick(()=>{
						this.activarDragSubmenus();
						$('#modalSubmenus').modal('show');
					});

				});

			},
			activarDragMenus(){

			  const vm = this;

			  $(this.$refs.tbodyMenu).sortable({

			    handle: '.label', // 🔥 SOLO ARRASTRA DESDE EL ICONO

			    update: function(){

			      let orden = [];

			      $(vm.$refs.tbodyMenu).find('tr').each(function(index){

			        orden.push({
			          menu_id: $(this).data('id'),
			          orden: index + 1
			        });

			      });

			      // 🔥 GUARDAR EN BACKEND
			      axios.post(vm.apphost + '/menu/actualizar-orden', {
			        orden
			      })
			      .then(()=>{
			        vm.listarMenus();
			      });

			    }

			  });

			},			

			abrirMenuInicio(t){

			    $('#modalRoles').modal('hide');

			    this.tipoActual = t;

			    this.menuSeleccionado = '';
			    this.submenuSeleccionado = '';
			    this.submenusMenuInicio = [];

			    $('#modalMenuInicio').modal('show');

			},

			cargarSubmenusMenu(){

			    if(!this.menuSeleccionado){
			        this.submenusMenuInicio = [];
			        return;
			    }

			    axios.get(this.apphost + '/submenu/listar/' + this.menuSeleccionado)
			    .then(r=>{
			        this.submenusMenuInicio = r.data;
			    });

			},

			guardarMenuInicio(){

			    if(!this.submenuSeleccionado){
			        alert('Selecciona un submenú');
			        return;
			    }

			    axios.post(this.apphost + '/rol/guardar-menu-inicio', {
			        rol_id: this.tipoActual.rol_id,
			        submenu_id: this.submenuSeleccionado
			    })
			    .then(()=>{

			        $('#modalMenuInicio').modal('hide');
			        $('#modalRoles').modal('show');

			    });

			},
			activarDragSubmenus(){

			  const vm = this;

			  $(this.$refs.tbodySubmenu).sortable({

			    handle: '.drag-handle',

			    update: function(){

			      let orden = [];

			      $(vm.$refs.tbodySubmenu).find('tr').each(function(index){

			        orden.push({
			          submenu_id: $(this).data('id'),
			          orden: index + 1
			        });

			      });

			      axios.post(vm.apphost + '/submenu/actualizar-orden', {
			        orden
			      })
			      .then(()=>{
			        vm.abrirSubmenus(vm.menuActual);
			      });

			    }

			  });

			},

			nuevoSubmenu(){

				this.formSub={
					menu_id:this.menuActual.menu_id,
					orden:1,
					target:'_self'
				};

				$('#modalSubmenuForm').modal('show');

			},

			editarSubmenu(s){

				this.formSub=JSON.parse(JSON.stringify(s));

				$('#modalSubmenuForm').modal('show');

			},

			guardarSubmenu(){

				axios.post(this.apphost+'/submenu/guardar',this.formSub)
				.then(()=>{
					$('#modalSubmenuForm').modal('hide');
					this.abrirSubmenus(this.menuActual);
				});

			},

			eliminarSubmenu(s){

				if(!confirm('¿Eliminar submenú?')) return;

				axios.post(this.apphost+'/submenu/eliminar',{ submenu_id:s.submenu_id })
				.then(()=>this.abrirSubmenus(this.menuActual));

			}

		},

		mounted(){

			this.cargarTipos();
			this.listarMenus();
			this.activarDragMenus();

		}

	});

</script>