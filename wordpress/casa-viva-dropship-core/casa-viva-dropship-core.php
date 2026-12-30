<?php
/**
 * Plugin Name: Casa Viva Dropship Core
 * Description: Atribución permanente, comisiones, proveedores y cierre de pedidos por WhatsApp para WooCommerce.
 * Version: 3.17.2
 * Author: Casa Viva
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * WC requires at least: 8.2
 * Text Domain: casa-viva-dropship
 */

defined( 'ABSPATH' ) || exit;

define( 'CVD_VERSION', '3.17.2' );
define( 'CVD_FILE', __FILE__ );
define( 'CVD_DIR', plugin_dir_path( __FILE__ ) );
define( 'CVD_URL', plugin_dir_url( __FILE__ ) );

require_once CVD_DIR . 'includes/class-cvd-plugin.php';
require_once CVD_DIR . 'includes/class-cvd-order-lines.php'; // 3.14.7: precio de cada producto en vales y tarjetas. 3.14.37: su foto y su color (Lennys)
require_once CVD_DIR . 'includes/class-cvd-customer-orders.php';
require_once CVD_DIR . 'includes/class-cvd-customer-order-support.php';
require_once CVD_DIR . 'includes/class-cvd-customer-navigation.php';
require_once CVD_DIR . 'includes/class-cvd-catalog-presentation.php';
require_once CVD_DIR . 'includes/class-cvd-curru-ai.php';
require_once CVD_DIR . 'includes/class-cvd-launch-polish.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-financial-view.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-price-integrity.php';
require_once CVD_DIR . 'includes/class-cvd-attribution-overrides.php';
require_once CVD_DIR . 'includes/class-cvd-staff-privacy.php';
require_once CVD_DIR . 'includes/class-cvd-inventory-integrity.php';
require_once CVD_DIR . 'includes/class-cvd-structured-incidents.php';
require_once CVD_DIR . 'includes/class-cvd-messenger-simplification.php';
require_once CVD_DIR . 'includes/class-cvd-messenger-feed-guard.php';
require_once CVD_DIR . 'includes/class-cvd-product-search.php';
require_once CVD_DIR . 'includes/class-cvd-contextual-assistant.php';
require_once CVD_DIR . 'includes/class-cvd-premium-storefront.php';
require_once CVD_DIR . 'includes/class-cvd-bot-bridge.php';
require_once CVD_DIR . 'includes/class-cvd-bot-delivery-change.php';
require_once CVD_DIR . 'includes/class-cvd-panel-bridge.php';
require_once CVD_DIR . 'includes/class-cvd-public-vale.php'; // vale-publico-2712: vale del cliente en casaviva.company/vale/<codigo>
require_once CVD_DIR . 'includes/class-cvd-clients.php';
require_once CVD_DIR . 'includes/class-cvd-site-privacy.php';
require_once CVD_DIR . 'includes/class-cvd-seo-auto.php'; // 3.14.191: SEO automático (bot Catálogo y SEO)
require_once CVD_DIR . 'includes/class-cvd-seo-tecnico-math.php'; // CV-SEO-TEC 11-dic
require_once CVD_DIR . 'includes/class-cvd-seo-tecnico.php';
require_once CVD_DIR . 'includes/class-cvd-alt-protegido.php'; // CV-ALT-CURRU 12-dic
require_once CVD_DIR . 'includes/class-cvd-market-bridge.php';
require_once CVD_DIR . 'includes/class-cvd-departments.php';
require_once CVD_DIR . 'includes/class-cvd-home-rails.php';
require_once CVD_DIR . 'includes/class-cvd-mobile-shop.php';
require_once CVD_DIR . 'includes/class-cvd-data-saver.php';
require_once CVD_DIR . 'includes/class-cvd-private-products.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-hub.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-app.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-inventario.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-push.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-busca.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-confianza.php';
require_once CVD_DIR . 'includes/class-cvd-datos-a-mano.php'; // 3.14.63: bajo pedido 24 h, quedan X, vuelve el día, tabla de mensajería (maratón 24-oct)
require_once CVD_DIR . 'includes/class-cvd-vale-chat.php'; // 3.14.67: «VALE» por chat, el bot hace el pedido por la gestora sin conexión (Ernesto 24-oct)
require_once CVD_DIR . 'includes/class-cvd-vale-check.php'; // 3.14.75: Pilar 4, validar teléfono y dirección al crear el vale (Ernesto 28-oct, #5604)
require_once CVD_DIR . 'includes/class-cvd-zona-dudosa.php'; // 11-dic-2026 (Pedri, #7411): aviso «la dirección dice X pero se cobró zona Y» (solo lectura)
require_once CVD_DIR . 'includes/class-cvd-nexo-busca.php'; // 3.14.28: NEXO Busca (búsquedas guardadas, vender por Casa Viva)
require_once CVD_DIR . 'includes/class-cvd-gestora-fotos.php';
require_once CVD_DIR . 'includes/class-cvd-estudio-core.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-estudio.php';
require_once CVD_DIR . 'includes/class-cvd-taller-core.php'; // 3.14.91: «Taller de fotos» (texto sin inventar)
require_once CVD_DIR . 'includes/class-cvd-gestora-taller.php';
require_once CVD_DIR . 'includes/class-cvd-content-studio.php';
require_once CVD_DIR . 'includes/class-cvd-inventory-zayri.php';
require_once CVD_DIR . 'includes/class-cvd-dudas-catalogo.php'; // panel v2: bandeja «Dudas del catálogo» (10-nov)
require_once CVD_DIR . 'includes/class-cvd-content-policy.php';
require_once CVD_DIR . 'includes/class-cvd-photo-ai.php';
CVD_Photo_AI::register();
require_once CVD_DIR . 'includes/class-cvd-seller-store.php';
require_once CVD_DIR . 'includes/class-cvd-seller-receipt.php'; // 29-dic-2026: Pack P0 vale PNG+QR y horario
require_once CVD_DIR . 'includes/class-cvd-seller-plans.php';
require_once CVD_DIR . 'includes/class-cvd-seller-gemini.php';
require_once CVD_DIR . 'includes/class-cvd-seller-export.php';
require_once CVD_DIR . 'includes/class-cvd-seller-signup.php';
require_once CVD_DIR . 'includes/class-cvd-seller-turnkey.php'; // 25-dic-2026: Oferta Grande llave en mano /llave-en-mano/
CVD_Seller_Turnkey::register();
require_once CVD_DIR . 'includes/class-cvd-gestora-contabilidad.php';
require_once CVD_DIR . 'includes/class-cvd-program-login.php';
require_once CVD_DIR . 'includes/class-cvd-daily-rates.php';
require_once CVD_DIR . 'includes/class-cvd-contabilidad-math.php';
require_once CVD_DIR . 'includes/class-cvd-contabilidad.php'; // 3.14.125: costo de cada línea al vender y /bot/contabilidad (D135)
require_once CVD_DIR . 'includes/class-cvd-delivery-when.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-stock.php';
require_once CVD_DIR . 'includes/class-cvd-ventana-yo-rules.php'; // 9-dic-2026 (Ernesto t95u): ventana de 10 s
require_once CVD_DIR . 'includes/class-cvd-ventana-yo.php';
require_once CVD_DIR . 'includes/class-cvd-self-assign-rules.php'; // 4-dic-2026 (#6991): autoasignación de un mensajero
require_once CVD_DIR . 'includes/class-cvd-direct-dispatch.php';
require_once CVD_DIR . 'includes/class-cvd-cadena-mensajeros.php'; // 3.14.160: cadena de mensajeros (1.º, 2.º, reloj 10/20, sin freno)
require_once CVD_DIR . 'includes/class-cvd-messenger-cash.php';
require_once CVD_DIR . 'includes/class-cvd-cash-day.php'; // 3.14.76: «¿Lo recibiste hoy?» con el dinero de entregas viejas (Ernesto 28-oct)
require_once CVD_DIR . "includes/class-cvd-cierre-math.php";
require_once CVD_DIR . "includes/class-cvd-cierre.php"; // Pilar 2: cierre de turno (29-oct)
require_once CVD_DIR . 'includes/class-cvd-tablero.php'; // 3.14.98: tablero único del móvil (D127)
require_once CVD_DIR . 'includes/class-cvd-fichas.php';
require_once CVD_DIR . 'includes/class-cvd-aprende.php';
require_once CVD_DIR . 'includes/class-cvd-order-edit.php';
require_once CVD_DIR . 'includes/class-cvd-gestora-pedidos.php'; // 3.14.116: la gestora cambia, cancela o recupera SUS pedidos (Ernesto 3-nov, #6062)
require_once CVD_DIR . 'includes/class-cvd-vale-edicion.php'; // 3.14.195 (Ernesto 11-dic): editar el vale con el pedido ya con el mensajero + solicitudes de cambio
require_once CVD_DIR . 'includes/class-cvd-reserva.php'; // 3.14.72: reserva de una recogida («guardar hasta mañana») dentro del pedido (Pilar 3, Ernesto 28-oct).
require_once CVD_DIR . 'includes/class-cvd-order-avisos.php';
require_once CVD_DIR . 'includes/class-cvd-costs.php';
require_once CVD_DIR . 'includes/class-cvd-ficha-estado.php'; // 3.14.40: ningún producto sin medidas ni características (Ernesto y Lennys, 18-oct)
require_once CVD_DIR . 'includes/class-cvd-supplier-split.php';
require_once CVD_DIR . 'includes/class-cvd-bajo-pedido-owner.php'; // NB-295 (Ernesto 26-dic): regla de comisión bajo pedido para Ernesto.
require_once CVD_DIR . 'includes/class-cvd-programa-calc.php';
require_once CVD_DIR . 'includes/class-cvd-programa.php';
require_once CVD_DIR . 'includes/class-cvd-encuesta-def.php'; // 3.14.35: encuesta anónima (preguntas y estadísticas, sin WordPress)
require_once CVD_DIR . 'includes/class-cvd-encuesta.php';
require_once CVD_DIR . 'includes/class-cvd-survey.php'; // 3.14.191: módulo genérico de encuestas con identidad (una respuesta por persona)
require_once CVD_DIR . 'includes/class-cvd-vales.php'; // 9-dic-2026 (Ernesto t100u): panel /vales/ (admin + gestoras, registro de cambios)
require_once CVD_DIR . 'includes/class-cvd-survey-mensajeros-def.php'; // encuesta «las reglas de Pa'llá las ponen los mensajeros» (Ernesto, 9-dic)
require_once CVD_DIR . 'includes/class-cvd-catalog-version.php'; // 3.14.41: el bot ve los cambios de productos al momento (Lennys, 20-oct)
require_once CVD_DIR . 'includes/class-cvd-caja-bridge.php'; // 3.14.42: la caja NEXO cobra pedidos web y cuadra el cajón (Ernesto 20-oct)
require_once CVD_DIR . 'includes/class-cvd-palla.php';
require_once CVD_DIR . 'includes/class-cvd-palla-admin.php'; // palla-admin-v1-1812: panel /palla/admin // 3.14.61: Pa'llá, la app del mensajero en /palla/ (Ernesto 23-oct). Nace apagada: cvd_palla = no.
require_once CVD_DIR . 'includes/class-cvd-palla-inicio.php'; // 3.14.183: una sola Pa'llá (elegir Viajar · Chofer · Mensajero)
require_once CVD_DIR . 'includes/class-cvd-pv-alta-aviso.php'; // 3.14.183: Ernesto aprueba choferes con un toque
require_once CVD_DIR . 'includes/class-cvd-palla-entrar.php'; // 3.14.178: entrar con móvil + código (sin pedir el enlace).
require_once CVD_DIR . 'includes/class-cvd-palla-cuenta.php'; // palla-entrada-1712: entrar con email/contraseña y Google (cuenta atada al móvil).
require_once CVD_DIR . 'includes/class-cvd-palla-api.php'; // 3.14.61: su API (casa-viva/v1/palla/…), aparte para llevarla a NEXO.
require_once CVD_DIR . 'includes/class-cvd-palla-push.php'; // 3.14.69.1: avisos push de Pa'llá (cvd_palla_push: no | prueba | si).
require_once CVD_DIR . 'includes/class-cvd-triciclub-db.php'; // 3.14.117: Triciclub (D129–D130), tablas wp_cvd_tc_*.
require_once CVD_DIR . 'includes/class-cvd-triciclub-precio.php'; // 3.14.117: el precio lo pone cada chofer, por franja horaria.
require_once CVD_DIR . 'includes/class-cvd-triciclub.php'; // 3.14.117: /triciclub/ (cliente) y /palla/triciclub (chofer). Nace apagado: cvd_tc = no.
require_once CVD_DIR . 'includes/class-cvd-triciclub-api.php'; // 3.14.117: casa-viva/v1/triciclub/…
require_once CVD_DIR . 'includes/class-cvd-triciclub-alta.php'; // 3.14.130: alta de choferes (cualquiera, se aprueba solo) y panel /triciclub/admin
require_once CVD_DIR . 'includes/class-cvd-resenas-bot.php'; // 3.14.141: /bot/resenas (reseñas reales pedidas por VivaBot, Ernesto 4-nov)
require_once CVD_DIR . 'includes/class-cvd-resena-seguimiento.php';
require_once CVD_DIR . 'includes/class-cvd-palla-parte.php'; // parte-app-1612: parte de Pa'llá por mensajero, pagos de la tienda y pausa al pasar del tope. // resenas-seguimiento-1612: reseña del cliente desde /seguimiento/ (nace apagado: cvd_resena_seguimiento = no).
require_once CVD_DIR . 'includes/class-cvd-palla-carne.php'; // carne-1712: carné del mensajero por delante y por detrás. Nace apagado: cvd_palla_carne_on = no.
require_once CVD_DIR . 'includes/class-cvd-palla-perfil.php';
require_once CVD_DIR . 'includes/class-cvd-palla-vehiculo.php';
require_once CVD_DIR . 'includes/class-cvd-palla-transferencias.php';
require_once CVD_DIR . 'includes/class-cvd-palla-historial.php';
require_once CVD_DIR . 'includes/class-cvd-palla-avisos.php'; // palla-avisos-1712: buzón de avisos del mensajero // palla-historial-1712: historial detallado de carreras del mensajero // palla-transferencias-1712: tarjetas receptoras y comprobantes de transferencia // palla-pantallas-perfil-1712: vehículo + admin + tarjeta cliente // palla-perfil-1712: pestaña «Perfil» del mensajero (GET /palla/perfil, POST /palla/perfil/foto).
require_once CVD_DIR . 'includes/class-cvd-palla-pago-aviso.php'; // aviso-pago-mensajero-2712: aviso en Pa'llá al liquidar/pagar a un mensajero desde CORE 2.0.
require_once CVD_DIR . 'includes/class-cvd-triciclub-geo.php'; // 3.14.118: direcciones como La Nave (GPS → «Calle 23 e/ L y M», sugerencias)
require_once CVD_DIR . 'includes/class-cvd-pv-cargar.php'; // 3.14.144: Pa'llá transporte (taxi + triciclo + moto + mensajero, precio mixto; D138–D141). Nace apagado: cvd_pv = no.
require_once CVD_DIR . 'includes/class-cvd-order-seq.php'; // 3.14.69.11: Nº propio del pedido que nunca salta (Lennys #581).
require_once CVD_DIR . 'includes/class-cvd-ficha-contesta.php'; // 3.14.65: «Ficha que contesta» — datos de la tienda y preguntas atadas al producto (D107, mejora 7 del diagnóstico)
require_once CVD_DIR . 'includes/class-cvd-catalogo-auto.php'; // 3.14.84: catálogo al estándar (D124): fichas del bot, candado de bajo pedido, fotos reales y revisión ✓/✗ de Lennys
require_once CVD_DIR . 'includes/class-cvd-variations-stock-fix.php'; // 10-dic-2026 (Ernesto t106u): desplegables de variaciones sin colores agotados

register_activation_hook( __FILE__, array( 'CVD_Plugin', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		CVD_Plugin::instance()->boot();
		if ( class_exists( 'WooCommerce' ) ) {
			CVD_Customer_Orders::register();
			CVD_Customer_Order_Support::register();
			CVD_Customer_Navigation::register();
			CVD_Catalog_Presentation::register();
			CVD_Launch_Polish::register();
			CVD_Gestora_Financial_View::register();
			CVD_Gestora_Price_Integrity::register();
			CVD_Attribution_Overrides::register();
			CVD_Staff_Privacy::register();
			CVD_Inventory_Integrity::register();
			CVD_Structured_Incidents::register();
			CVD_Messenger_Simplification::register();
			CVD_Messenger_Feed_Guard::register();
			CVD_Product_Search::register();
			CVD_Contextual_Assistant::register();
			CVD_Premium_Storefront::register();
			CVD_Bot_Bridge::register();
			CVD_Bot_Delivery_Change::register(); // 3.14.62: recogida → mensajería y «me lo asignó a mí» desde VivaBot (#4223, 20-oct)
			CVD_Panel_Bridge::register();
			if ( class_exists( 'CVD_Public_Vale' ) ) { CVD_Public_Vale::register(); } // vale-publico-2712
			CVD_Clients::register();
			CVD_Site_Privacy::register();
			CVD_SEO_Auto::register(); // 3.14.191
			CVD_SEO_Tecnico::register(); // CV-SEO-TEC 11-dic
			CVD_Alt_Protegido::register(); // CV-ALT-CURRU 12-dic
			CVD_Market_Bridge::register();
			CVD_Departments::register(); // 3.13.72: Tienda por departamentos (Lennys y Cely, 13-oct).
			CVD_Home_Rails::register(); // 3.13.83: portada que vende, filas de productos como Amazon o Temu (Ernesto, 13-oct).
			CVD_Mobile_Shop::register(); // 3.13.84–86: la tienda en el teléfono (auditoría de cliente, Ernesto 13-oct).
			CVD_Data_Saver::register(); // 3.13.91: menos datos en el teléfono (auditoría de cliente, punto 11).
			CVD_Private_Products::register(); // 3.13.95: los «Privado» no salen en la web, tampoco a administradores (Ernesto, 13-oct).
			CVD_Gestora_Hub::register();
			CVD_Gestora_App::register();
			if ( class_exists( 'CVD_Gestora_Inventario' ) ) { CVD_Gestora_Inventario::register(); }
			CVD_Gestora_Push::register();
			CVD_Gestora_Busca::register();
			CVD_Gestora_Confianza::register(); // 3.14.42: «¿Es de confianza este número?» (lista de sospechosos, Ernesto 20-oct).
			CVD_Nexo_Busca::register(); // 3.14.28: NEXO Busca — precio, proveedor, cliente, foto bonita y «Vender por Casa Viva» (Ernesto, 16-oct).
			CVD_Gestora_Fotos::register();
			CVD_Seller_Store::register();
			CVD_Seller_Plans::register();
			CVD_Seller_Signup::register(); // 3.14.87: la tienda propia de un vendedor (Daykel, Ernesto 29-oct)
			CVD_Gestora_Taller::register(); // 3.14.91: «Taller de fotos» (foto lista en el móvil + texto para publicar, Ernesto 29-oct).
			CVD_Content_Studio::register();
			CVD_Inventory_Zayri::register();
			CVD_Gestora_Estudio::register(); // 3.14.1: «Mi estudio de fotos» con la clave de Google de cada gestora (Ernesto, 14-oct).
			CVD_Program_Login::register();
			CVD_Gestora_Stock::register();
			CVD_Datos_A_Mano::register(); // 3.14.63: «Datos a mano» (maratón de ideas, Ernesto 24-oct).
			CVD_Vale_Chat::register(); // 3.14.67: /bot/vale/* para el «VALE» por chat de VivaBot.
			CVD_Vale_Check::register(); // 3.14.75: /bot/vale/revisar y /vale/revisar (Pilar 4).
			CVD_Direct_Dispatch::register();
			CVD_Cadena_Mensajeros::register(); // 3.14.160 (Ernesto 10-nov, caso #6411): un pedido no se queda esperando al mensajero asignado.
			CVD_Messenger_Cash::register();
			CVD_Fichas::register();
			CVD_Aprende::register(); // 3.13.77: «Aprende» (tutoriales) en el área de la gestora y del mensajero.
			CVD_Gestora_Pedidos::register(); // 3.14.116: /gestora/pedido/{id}/cambiar|cancelar|recuperar (nivel 1 del plan del Vigía, 3-nov).
			CVD_Vale_Edicion::register(); // 3.14.195: /sales/{id}/solicitud y /bot/vale-solicitudes
			CVD_Order_Edit::register(); // 3.13.97: cancelar con motivo y cambiar pedidos desde /ventas/ y el panel (Ernesto, 14-oct).
			CVD_Reserva::register(); // 3.14.72: reserva visible para la tienda, frena la cancelación y avisa una vez al vencer.
			CVD_Order_Avisos::register(); // 3.13.98: el bot avisa por WhatsApp al cancelar o cambiar un pedido (Ernesto, 14-oct).
			CVD_Costs::register(); // 3.14.0: costo de cada producto y precio mínimo (Ernesto, 14-oct).
			CVD_Ficha_Estado::register(); // 3.14.40: «Falta información» (medidas, material, datos técnicos) para gestoras y panel; /bot/fichas para el bot (Ernesto y Lennys, 18-oct).
			CVD_Supplier_Split::register();
			if ( class_exists( 'CVD_Bajo_Pedido_Owner' ) ) { CVD_Bajo_Pedido_Owner::register(); } // NB-295 // 3.14.14: reparto de la venta de proveedor apuntado en el pedido y sellado al cerrar (Ernesto, 14-oct, D69).
			CVD_Programa::register(); // 3.14.29: Programa de gestoras en modo sombra: piedras por ganancia, fondo 15 % (D53–D58). 3.14.30: red 1 % + 0,5 %, fondo sobre la ganancia neta y arrastre de devoluciones (D77). 3.14.32: alerta «cuenta_compartida», «revisar» agrupadas y el cierre espera a las alertas sin revisar (D79). 3.14.33: «Tus vales del mes» en Mi piedra (Dany).
			CVD_Tablero::register(); // 3.14.98: /tablero/ (solo lectura, enlace firmado; interruptor cvd_tablero; D127).
			CVD_Catalog_Version::register(); // 3.14.41: marca de cambios del catálogo para VivaBot (/bot/catalogo/cambios), Lennys 20-oct.
			CVD_Caja_Bridge::register(); // 3.14.42: /panel/caja/* (pedidos web en la caja, efectivo de Ventas para el cierre).
			CVD_Encuesta::register(); // 3.14.35: encuesta anónima en /encuesta/ (nace cerrada; Ernesto 16-oct).
			CVD_Survey_Mensajeros_Def::register(); CVD_Survey::register(); // encuesta de mensajeros en /encuesta-mensajeros/ (nace cerrada; admin: Casa Viva → Encuesta mensajeros).
			if ( class_exists( 'CVD_Vales' ) ) { CVD_Vales::register(); } // 9-dic-2026: panel /vales/
			CVD_Daily_Rates::register(); // 3.13.64: cada pedido nuevo guarda la tasa CUP del día de la venta (regla de Ernesto, 12-oct).
			CVD_Contabilidad::register(); // 3.14.125: costo de cada línea guardado al vender + /bot/contabilidad para el cierre diario (Ernesto 4-nov, D135).
			CVD_Palla::register();
			if ( class_exists( 'CVD_Palla_Admin' ) ) { CVD_Palla_Admin::register(); } // 3.14.61: Pa'llá (interruptor cvd_palla: no | prueba | si; testers en cvd_palla_testers).
			CVD_Palla_Entrar::register(); CVD_Palla_Cuenta::register(); CVD_Pv_Alta_Aviso::register(); CVD_Palla_Inicio::register(); CVD_Palla_Api::register(); // 3.14.61: GET hoy · POST cojo · POST carrera (mismos caminos que el «Yo» y la tarjeta de carrera).
			CVD_Palla_Push::register();
			if ( class_exists( 'CVD_Palla_Parte' ) ) { CVD_Palla_Parte::register(); } // parte-app-1612 // 3.14.69.3: avisos al teléfono; encendido solo «🛵 Carrera libre» (cvd_palla_push_tipos).
			if ( class_exists( 'CVD_Palla_Carne' ) ) { CVD_Palla_Carne::register(); } // carne-1712 (apagado: cvd_palla_carne_on = no).
			if ( class_exists( 'CVD_Palla_Perfil' ) ) { CVD_Palla_Perfil::register(); }
			if ( class_exists( 'CVD_Palla_Vehiculo' ) ) { CVD_Palla_Vehiculo::register(); }
			if ( class_exists( 'CVD_Palla_Transferencias' ) ) { CVD_Palla_Transferencias::register(); }
			if ( class_exists( 'CVD_Palla_Avisos' ) ) { CVD_Palla_Avisos::register(); } // palla-avisos-1712 // palla-transferencias-1712 // palla-perfil-1712
			if ( class_exists( 'CVD_Palla_Pago_Aviso' ) ) { CVD_Palla_Pago_Aviso::register(); } // aviso-pago-mensajero-2712
			CVD_Triciclub::register(); // 3.14.117: Triciclub (interruptor cvd_tc: no | prueba | si; D129–D130).
			CVD_Triciclub_Api::register();
			CVD_Triciclub_Alta::register();
			CVD_Resenas_Bot::register(); // 3.14.141: VivaBot pide UNA reseña real tras la entrega (solo clientes directos) y la guarda con permiso.
			CVD_Resena_Seguimiento::register(); // resenas-seguimiento-1612: POST/GET /seguimiento/{id}/resena (apagado hasta aprobar el diseño).
			CVD_Order_Seq::register(); // 3.14.69.11: «Nº 292 · 8.º de hoy» (el #número no cambia).
			CVD_Ficha_Contesta::register(); // 3.14.65: «Datos de la tienda» y «Preguntar a la tienda» en la ficha; la tienda contesta con enlace firmado (opción cvd_ficha_contesta = no|datos|si).
			CVD_Catalogo_Auto::register(); // 3.14.84 (D124)
		}
	}
);
