<?php
if (!empty($ssa_id) && is_string($ssa_id)) {
	$tipo_admin = $administrador_actual['rol_nombre'];

	switch ($tipo_admin) {

	    case 'GLOBAL':	   
	    	require_once VARPATH."/classes/JWT.class.php";
			require_once VARPATH."/classes/Mustache.class.php";
	        require_once VARPATH."/public/admin/tab_vari/control.php";
			require_once VARPATH."/public/admin/mod_bot/bot.php";
			require_once VARPATH."/public/admin/tab_prod/control.php";
			require_once VARPATH."/public/admin/tab_order/control.php";
			require_once VARPATH."/public/admin/tab_proveedores/control.php";
			require_once VARPATH."/public/admin/tab_adm/control.php";
			require_once VARPATH."/public/admin/tab_menu/control.php";
			require_once VARPATH."/public/admin/tab_slider/control.php";
			require_once VARPATH."/public/admin/tab_cliente/control.php";			
			require_once VARPATH."/public/admin/tab_chat/control.php";
			require_once VARPATH."/public/admin/tab_neg/control.php";
			require_once VARPATH."/public/admin/tab_trabajador/control.php";
			require_once VARPATH."/public/admin/tab_usu/control.php";
			require_once VARPATH."/public/admin/tab_auto_msg/control.php";
			require_once VARPATH."/public/admin/tab_screen/control.php";		
			require_once VARPATH."/public/admin/tab_tema/control.php";			
			require_once VARPATH."/public/admin/tab_pag_web/control.php";
			require_once VARPATH."/public/admin/tab_compras/control.php";
	        break;	    

	    case 'CONSUMIDOR':
	        echo "Acceso básico";
	        break;

	    default:
	        echo "Rol no reconocido";
	        break;
	}
}	

require_once VARPATH."/public/ofer/usu.php";
require_once VARPATH."/public/ofer/neg.php";
require_once VARPATH."/public/ofer/prod.php";
require_once VARPATH."/public/ofer/order.php";
require_once VARPATH."/public/ofer/categoria.php";
require_once VARPATH."/public/ofer/login.php";
require_once VARPATH."/public/ofer/slider.php";
require_once VARPATH."/public/ofer/chat.php";
require_once VARPATH."/public/ofer/fav.php";
require_once VARPATH."/public/ofer/trabajador.php";
require_once VARPATH."/public/ofer/screen.php";
require_once VARPATH."/public/ofer/cliente.php";
require_once VARPATH."/public/ofer/hostales.php";
require_once VARPATH."/public/ofer/transporte.php";
require_once VARPATH."/public/ofer/canchas.php";
require_once VARPATH."/public/ofer/blog.php";
