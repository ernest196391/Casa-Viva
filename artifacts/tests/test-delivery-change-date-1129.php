<?php
/** Adaptador real con dependencias de WordPress simuladas: no red ni datos productivos. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( (string) $v ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function wp_strip_all_tags( $v ) { return strip_tags( (string) $v ); }
function remove_accents( $v ) { return strtr( $v, array( 'ñ'=>'n','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U' ) ); }
function wp_timezone() { return new DateTimeZone( 'America/Havana' ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function number_format_i18n( $v, $n = 0 ) { return number_format( $v, $n ); }
function wp_next_scheduled( $hook, $args ) { return false; }
if ( ! function_exists( 'mb_substr' ) ) { function mb_substr( $v, $start, $len ) { return substr( $v, $start, $len ); } }
class WP_User { public int $ID = 93; public string $display_name = 'Gestora de prueba'; }
function get_userdata( $id ) { return 93 === (int) $id ? new WP_User() : false; }
function get_user_meta( $id, $key, $single = true ) { return 93 === $id && '_cvd_whatsapp' === $key ? '5350000000' : ''; }
class WP_REST_Request extends ArrayObject { public function get_param( $key ) { return $this[$key] ?? null; } }
class WP_REST_Response { public function __construct( public array $data ) {} public function header( $name, $value ) {} }
class WC_Order {
 public array $meta = array( '_cvd_owner_type'=>'gestora','_cvd_owner_user_id'=>93,'_cvd_fulfillment_type'=>'pickup','_cvd_operation_status'=>'ready' );
 public array $notes = array(); public int $saves = 0;
 public function get_id() { return 7102; }
 public function get_meta( $key, $single = true ) { return $this->meta[$key] ?? ''; }
 public function update_meta_data( $key, $value ) { $this->meta[$key] = $value; }
 public function delete_meta_data( $key ) { unset( $this->meta[$key] ); }
 public function get_status() { return 'on-hold'; }
 public function has_status( $statuses ) { return in_array( $this->get_status(), (array) $statuses, true ); }
 public function add_order_note( $note ) { $this->notes[] = $note; }
 public function save() { $this->saves++; }
 public function __call( $name, $args ) { if ( str_starts_with( $name, 'set_' ) ) { return; } throw new RuntimeException( $name ); }
}
class WC_Order_Refund extends WC_Order {}
function wc_get_order( $id ) { return 7102 === $id ? $GLOBALS['order'] : null; }
class CVD_Shipping_Rates {
 public const VERSION = 'fixture';
 public static function rates() { return array( array( 'active'=>true,'municipality'=>'Habana Vieja' ) ); }
 public static function localities() { return array( 'Habana Vieja'=>array( 'Zona de prueba' ) ); }
 public static function quote( $municipality, $zone ) { return array( 'status'=>'zone','fee'=>1900,'label'=>'Zona de prueba' ); }
}
class CVD_Delivery {
 public static array $snapshots = array();
 public static function is_test_order( $order ) { return false; }
 public static function status( $order ) { return $order->get_meta( '_cvd_delivery_status', true ) ?: 'unassigned'; }
 public static function dispatch_new_order( $id ) { self::$snapshots[] = $GLOBALS['order']->meta; $GLOBALS['order']->meta['_cvd_delivery_status'] = 'offered'; }
}
$root = dirname( __DIR__, 2 ) . '/wordpress/casa-viva-dropship-core/includes/';
require $root . 'class-cvd-delivery-when.php';
require $root . 'class-cvd-bot-delivery-change.php';
$runs = 0;
function check( $ok, $message ) { $GLOBALS['runs']++; if ( ! $ok ) { throw new RuntimeException( $message ); } }
function call_change( array $params ) {
 $GLOBALS['order'] = new WC_Order(); CVD_Delivery::$snapshots = array();
 return CVD_Bot_Delivery_Change::to_delivery( new WP_REST_Request( array_merge( array( 'id'=>7102,'phone'=>'5350000000','address'=>'Calle de prueba #477','municipality'=>'Habana Vieja','zone'=>'Zona de prueba' ), $params ) ) )->data;
}
$tomorrow = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'Y-m-d' );
$r = call_change( array( 'when'=>'mañana por la tarde' ) );
check( 'changed' === $r['result'], 'no cambió la modalidad' );
check( $tomorrow === $GLOBALS['order']->meta['_cvd_delivery_date'], 'no guardó mañana' );
check( 'afternoon' === $GLOBALS['order']->meta['_cvd_delivery_window'], 'no guardó franja' );
check( $tomorrow === CVD_Delivery::$snapshots[0]['_cvd_delivery_date'], 'repartió antes de guardar la fecha' );
check( $tomorrow === $GLOBALS['order']->meta['_billing_cvd_delivery_date'], 'formulario y pedido difieren' );
$r = call_change( array( 'when'=>'mañana','dry'=>true ) );
check( 'quote' === $r['result'] && $tomorrow === $r['deliveryWhen']['date'], 'la cotización no valida el día' );
check( 'pickup' === $GLOBALS['order']->meta['_cvd_fulfillment_type'] && 0 === $GLOBALS['order']->saves && ! CVD_Delivery::$snapshots, 'dry escribió o repartió' );
foreach ( array( 'ayer','1900-01-01','un día cualquiera','ayer por la tarde','1900-01-01 por la tarde','un día cualquiera por la tarde' ) as $invalid ) {
 $r = call_change( array( 'when'=>$invalid ) );
 check( 'invalid_when' === $r['result'], 'aceptó fecha inválida' );
 check( 0 === $GLOBALS['order']->saves && ! CVD_Delivery::$snapshots, 'fecha inválida cambió el pedido' );
}
$r = call_change( array( 'when'=>'mañana','phone'=>'5350000001' ) );
check( 'not_owner' === $r['result'] && ! CVD_Delivery::$snapshots, 'otra gestora modificó el pedido' );
$r = call_change( array() );
check( 'changed' === $r['result'] && ! isset( $GLOBALS['order']->meta['_cvd_delivery_date'] ), 'inventó fecha sin pedirla' );
$r = call_change( array( 'when'=>'por la mañana' ) );
check( 'changed' === $r['result'] && 'morning' === $GLOBALS['order']->meta['_cvd_delivery_window'], 'no aceptó solo franja' );
$r = call_change( array( 'when'=>$tomorrow . ' por la tarde' ) );
check( 'changed' === $r['result'] && $tomorrow === $GLOBALS['order']->meta['_cvd_delivery_date'] && 'afternoon' === $GLOBALS['order']->meta['_cvd_delivery_window'], 'no aceptó fecha explícita con franja' );
foreach ( array( 'mañana a las 9.12', 'mañana a las 9.30', 'mañana a las 9:30' ) as $when ) {
 $r = call_change( array( 'when'=>$when ) );
 check( 'changed' === $r['result'], 'rechazó la hora de mañana: ' . $when );
 check( $tomorrow === ( CVD_Delivery::$snapshots[0]['_cvd_delivery_date'] ?? '' ), 'despachó en día incorrecto: ' . $when );
}
$dot_date = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'j.n.Y' );
$r = call_change( array( 'when'=>$dot_date . ' a las 9.30' ) );
check( 'changed' === $r['result'] && $tomorrow === ( CVD_Delivery::$snapshots[0]['_cvd_delivery_date'] ?? '' ), 'perdió la fecha explícita con hora' );
$r = call_change( array( 'when'=>'1900-01-01 a las 9.30' ) );
check( 'invalid_when' === $r['result'] && 0 === $GLOBALS['order']->saves && ! CVD_Delivery::$snapshots, 'una hora ocultó la fecha inválida' );
echo 'OK: ' . $runs . ' comprobaciones de fecha y ausencia de efectos indebidos.' . PHP_EOL;
