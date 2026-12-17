<?php
// Pruebas de «zona mal puesta» (reporte del mensajero, cierre, regla de pago, registro de ajustes) y de las tarifas de Miraflores,
// con WordPress/WooCommerce simulados. Se corre con: php tests/zona-reporte.test.php (código 1 si algo falla).
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  quería: " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}
$OPTIONS = array(); $ORDERS = array();
function get_option( $k, $d = false ) { global $OPTIONS; return $OPTIONS[ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { global $OPTIONS; $OPTIONS[ $k ] = $v; return true; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $s ) ); }
function remove_accents( $s ) { return strtr( $s, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'ñ' => 'n' ) ); }
function absint( $v ) { return abs( (int) $v ); }
function wc_get_order( $id ) { global $ORDERS; return $ORDERS[ $id ] ?? false; }
function wc_get_orders( $args ) { global $ORDERS; $out = array();
	foreach ( $ORDERS as $o ) { $ok = true; foreach ( $args['meta_query'] ?? array() as $mq ) { if ( is_array( $mq ) && isset( $mq['key'] ) && (string) $o->get_meta( $mq['key'], true ) !== (string) $mq['value'] ) { $ok = false; } } if ( in_array( $o->get_id(), $args['exclude'] ?? array(), true ) ) { $ok = false; } if ( $ok ) { $out[] = $o->get_id(); } } return $out; }
class WC_Order { public $m = array(); public $notes = array(); public $saved = 0; function __construct( public int $id, array $meta = array(), public string $city = 'Boyeros' ) { $this->m = $meta; }
	function get_id() { return $this->id; } function get_billing_city() { return $this->city; } function get_meta( $k, $s = true ) { return $this->m[ $k ] ?? ''; }
	function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } function delete_meta_data( $k ) { unset( $this->m[ $k ] ); } function add_order_note( $t ) { $this->notes[] = $t; } function save() { $this->saved++; } }
class WP_REST_Response { function __construct( public $data = null ) {} }
class WP_Error { function __construct( public $code = '', public $message = '', public $d = array() ) {} }
class WP_REST_Request implements ArrayAccess { function __construct( public array $p = array() ) {} function offsetExists( $k ): bool { return isset( $this->p[ $k ] ); } function offsetGet( $k ): mixed { return $this->p[ $k ] ?? null; } function offsetSet( $k, $v ): void { $this->p[ $k ] = $v; } function offsetUnset( $k ): void { unset( $this->p[ $k ] ); } }
class WP_User { function __construct( public int $ID, public string $display_name ) {} }
require_once __DIR__ . '/../includes/class-cvd-zona-dudosa.php';
require_once __DIR__ . '/../includes/class-cvd-shipping-rates.php';
// Tabla real (CSV) en la opción de tarifas
$rates = array();
foreach ( array_map( 'str_getcsv', file( __DIR__ . '/../data/shipping-rates.csv', FILE_IGNORE_NEW_LINES ) ) as $i => $r ) { if ( 0 === $i || count( $r ) < 4 ) { continue; } $rates[] = array( 'municipality' => $r[0], 'zone' => $r[1], 'fee' => (int) $r[2], 'active' => 'yes' === $r[3] ); }
$OPTIONS['cvd_shipping_rates'] = $rates;

// --- Miraflores: «nuevos» ya no se convierte en «viejos»
$q = CVD_Shipping_Rates::quote( 'Boyeros', 'Miraflores nuevos' );
check( 'Miraflores nuevos → su fila', array( $q['label'], $q['fee'], $q['status'] ), array( 'Miraflores Nuevos', 4250, 'zone' ) );
$q = CVD_Shipping_Rates::quote( 'Boyeros', 'Miraflores Nuevos' );
check( 'Miraflores Nuevos exacto, sin «typed»', isset( $q['typed'] ), false );
$q = CVD_Shipping_Rates::quote( 'Boyeros', 'miraflores nuevo' );
check( 'miraflores nuevo (errata) → Nuevos', array( $q['label'], $q['fee'] ), array( 'Miraflores Nuevos', 4250 ) ); // tarifas-1612
$q = CVD_Shipping_Rates::quote( 'Boyeros', 'Miraflores Viejos' );
check( 'Miraflores Viejos intacto', array( $q['label'], $q['fee'] ), array( 'Miraflores Viejos', 3300 ) );
$q = CVD_Shipping_Rates::quote( 'Boyeros', 'Miraflores viejo' );
check( 'alias «miraflores viejo» sigue', array( $q['label'], $q['fee'] ), array( 'Miraflores Viejos', 3300 ) );
check( 'alias de «nuevos» eliminado', array_key_exists( 'miraflores nuevos', CVD_Shipping_Rates::ZONE_ALIASES['boyeros'] ), false );

// --- Aviso con Miraflores Nuevos cobrado bien: ya no avisa
check( 'nuevos cobrado como nuevos: sin aviso', CVD_Zona_Dudosa::check( array( 'municipality' => 'Boyeros', 'zone' => 'Miraflores Nuevos', 'fee' => 3500, 'address' => 'Calle 2da #6107 Miraflores nuevos' ), $rates ), array() );

// --- Reporte del mensajero
$pedri = new WP_User( 44, 'Pedri' );
$o = new WC_Order( 7411, array( '_cvd_locality' => 'Miraflores Viejos', '_cvd_shipping_fee_cup' => 2800, '_cvd_owner_user_id' => 225, '_cvd_owner_type' => 'gestora' ) ); $ORDERS[7411] = $o;
check( 'reporte sin zona real', CVD_Zona_Dudosa::report( $o, $pedri, ' a ', '' ), 'empty' );
check( 'reporte ok', CVD_Zona_Dudosa::report( $o, $pedri, 'Miraflores Nuevos', 'queda lejos' ), 'ok' );
check( 'reporte abierto marcado', $o->get_meta( '_cvd_zona_reporte_abierto' ), '1' );
check( 'reporte guarda lo cobrado', array( $o->m['_cvd_zona_reporte'][0]['charged_zone'], $o->m['_cvd_zona_reporte'][0]['charged_fee'], $o->m['_cvd_zona_reporte'][0]['notified'] ), array( 'Miraflores Viejos', 2800, 0 ) );
check( 'NO cambia la tarifa ni el reparto', array( $o->get_meta( '_cvd_shipping_fee_cup' ), $o->get_meta( '_cvd_locality' ) ), array( 2800, 'Miraflores Viejos' ) );
check( 'nota en el pedido', count( $o->notes ), 1 );
check( 'segundo reporte = ya', CVD_Zona_Dudosa::report( $o, $pedri, 'Otra', '' ), 'already' );
check( 'open_report', CVD_Zona_Dudosa::open_report( $o )['real_zone'], 'Miraflores Nuevos' );
// pendientes para el cron: fee real y diferencia
$pend = CVD_Zona_Dudosa::pending_request()->data['reports'];
check( 'pendiente: diferencia +1450 (tarifas-1612)', array( $pend[0]['order'], $pend[0]['real_fee'], $pend[0]['delta'], $pend[0]['previous_confirmed'] ), array( 7411, 4250, 1450, 0 ) );
check( 'regla primera vez', CVD_Zona_Dudosa::rule_text( 0 ), 'Regla: el mensajero cobra la zona real; primera vez de esta gestora → Casa Viva cubre la diferencia.' );
check( 'regla repite', str_contains( CVD_Zona_Dudosa::rule_text( 1 ), 'se le descuenta la diferencia de su comisión' ), true );
// done: ya escalado, no se repite
$r = CVD_Zona_Dudosa::done_request( new WP_REST_Request( array( 'id' => 7411 ) ) );
check( 'done ok', $r->data, array( 'ok' => true ) );
check( 'ya no sale pendiente', CVD_Zona_Dudosa::pending_request()->data['reports'], array() );
check( 'sigue abierto (falta revisar)', CVD_Zona_Dudosa::open_report( $o ) !== null, true );
check( 'done de pedido inexistente → error', CVD_Zona_Dudosa::done_request( new WP_REST_Request( array( 'id' => 1 ) ) ) instanceof WP_Error, true );
// Operaciones revisa: confirmada
$r = CVD_Zona_Dudosa::review_request( new WP_REST_Request( array( 'id' => 7411, 'confirmada' => true, 'nota' => 'Pedri tiene razón', 'por' => 'operaciones' ) ) );
check( 'revisado ok', $r->data, array( 'ok' => true ) );
check( 'estado confirmado', $o->m['_cvd_zona_reporte'][0]['status'], 'confirmado' );
check( 'sin reporte abierto', array( CVD_Zona_Dudosa::open_report( $o ), $o->get_meta( '_cvd_zona_reporte_abierto' ) ), array( null, '' ) );
check( 'marca confirmada para «repite»', $o->get_meta( '_cvd_zona_mal_confirmada' ), '1' );
check( 'revisar otra vez = false', CVD_Zona_Dudosa::close_report( $o, 'x', true ), false );
check( 'tarifa intacta tras revisar', $o->get_meta( '_cvd_shipping_fee_cup' ), 2800 );
// Misma gestora, otro pedido: ya repite
$o2 = new WC_Order( 7500, array( '_cvd_owner_user_id' => 225, '_cvd_owner_type' => 'gestora' ) ); $ORDERS[7500] = $o2;
check( 'previous_confirmed = 1 para la misma gestora', CVD_Zona_Dudosa::previous_confirmed( $o2 ), 1 );
check( 'otra gestora = 0', CVD_Zona_Dudosa::previous_confirmed( new WC_Order( 7501, array( '_cvd_owner_user_id' => 999, '_cvd_owner_type' => 'gestora' ) ) ), 0 );
// Registro de ajuste: solo anotación
$o->m['_cvd_shipping_courier_amount_cup'] = '2800.00';
$e = CVD_Zona_Dudosa::log_adjustment( 7411, 44, 700, 'Miraflores Nuevos 3.500 en vez de 2.800', 'operaciones' );
check( 'ajuste: no mueve dinero', array( $e['amount_cup'], $e['moves_money'], $e['status'] ), array( 700, false, 'registrado' ) );
check( 'ajuste en el registro', count( get_option( 'cvd_ajustes_mensajeros' ) ), 1 );
check( 'ajuste no cambia la ganancia del pedido', $o->get_meta( '_cvd_shipping_courier_amount_cup' ), '2800.00' );
check( 'ajuste anotado en el pedido', count( $o->m['_cvd_ajustes_mensajero'] ), 1 );
check( 'ajuste con nota «sin mover dinero»', str_contains( end( $o->notes ), 'sin mover dinero' ), true );
// Botón en la tarjeta de carrera
require_once __DIR__ . '/../includes/class-cvd-tarjeta-carrera.php';
foreach ( array( 'pickup', 'route', 'delivered', 'incident' ) as $st ) { check( "zona permitida en $st", CVD_Tarjeta_Carrera::allowed( $st, 'zona' ), true ); }
foreach ( array( 'other', 'closed', 'cancelled', 'failed' ) as $st ) { check( "zona NO permitida en $st", CVD_Tarjeta_Carrera::allowed( $st, 'zona' ), false ); }
// Regla configurable
update_option( 'cvd_zona_pago_regla', array( 'ventana_dias' => 30 ) );
check( 'regla personalizable', CVD_Zona_Dudosa::rule()['ventana_dias'], 30 );
echo $fails ? "FALLARON {$fails} de {$n}\n" : "OK: {$n} pruebas\n";
exit( $fails ? 1 : 0 );
