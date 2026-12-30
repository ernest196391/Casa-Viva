<?php
/**
 * Cobros dinámicos para Sistema: GET/POST /casa-viva/v1/bot/payment-info (y alias cvd/v1).
 * php wordpress/casa-viva-dropship-core/tests/payment-info-bot.test.php
 */
define( 'ABSPATH', __DIR__ );

$fails = 0;
function ok( $c, $m ) {
	global $fails;
	echo ( $c ? 'ok   ' : 'FAIL ' ), $m, "\n";
	if ( ! $c ) { $fails++; }
}

/* ---- Dobles mínimos de WordPress ---- */
$GLOBALS['opts'] = array();
$GLOBALS['routes'] = array();
$GLOBALS['logged_in'] = false;
$GLOBALS['caps'] = array();
const HOUR_IN_SECONDS = 3600;

function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $ns . $route . ' ' . $args['methods'] ] = $args; return true; }
function rest_ensure_response( $d ) { return $d instanceof WP_REST_Response ? $d : new WP_REST_Response( $d ); }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function is_user_logged_in() { return (bool) $GLOBALS['logged_in']; }
function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['caps'], true ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { $v = strip_tags( (string) $v ); $v = preg_replace( '/[\r\n\t ]+/', ' ', $v ); return trim( $v ); }
function sanitize_email( $v ) { return preg_replace( '/[^a-z0-9+_@.\-]/i', '', (string) $v ); }
function is_email( $v ) { return (bool) filter_var( $v, FILTER_VALIDATE_EMAIL ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
}
class WP_REST_Response {
	public $data; public $headers = array();
	public function __construct( $data = null ) { $this->data = $data; }
	public function header( $k, $v ) { $this->headers[ $k ] = $v; }
	public function get_data() { return $this->data; }
}
class WP_REST_Request {
	private $headers = array(); private $json = null; private $body = array();
	public function __construct( $json = null, array $headers = array() ) { $this->json = $json; $this->headers = array_change_key_case( $headers ); }
	public function get_header( $k ) { $k = str_replace( '-', '_', strtolower( $k ) ); foreach ( $this->headers as $h => $v ) { if ( str_replace( '-', '_', $h ) === $k ) { return $v; } } return ''; }
	public function get_json_params() { return $this->json; }
	public function get_body_params() { return $this->body; }
}
class CVD_Contextual_Assistant {
	public static function vivabot_key_matches( string $key ): bool { return 'clave-bot-prueba' === $key; }
}

require_once __DIR__ . '/../includes/class-cvd-daily-rates.php';
require_once __DIR__ . '/../includes/class-cvd-gestora-hub.php';
require_once __DIR__ . '/../includes/class-cvd-bot-bridge.php';

function bot( $json = null ) { return new WP_REST_Request( $json, array( 'X-Vivabot-Key' => 'clave-bot-prueba' ) ); }
function data( $r ) { return $r instanceof WP_REST_Response ? $r->get_data() : $r; }

/* ---- Rutas ---- */
CVD_Bot_Bridge::routes();
foreach ( array( 'casa-viva/v1', 'cvd/v1' ) as $ns ) {
	ok( isset( $GLOBALS['routes'][ $ns . '/bot/payment-info GET' ] ), "ruta GET /$ns/bot/payment-info registrada" );
	ok( isset( $GLOBALS['routes'][ $ns . '/bot/payment-info POST' ] ), "ruta POST /$ns/bot/payment-info registrada" );
	ok( array( 'CVD_Bot_Bridge', 'payment_info_authorized' ) === ( $GLOBALS['routes'][ $ns . '/bot/payment-info POST' ]['permission_callback'] ?? null ), "POST /$ns usa payment_info_authorized" );
}
ok( isset( $GLOBALS['routes']['casa-viva/v1/bot/rates POST'] ), 'POST /bot/rates sigue registrado' );

/* ---- Autenticación ---- */
ok( true === CVD_Bot_Bridge::payment_info_authorized( bot() ), 'auth: clave X-Vivabot-Key correcta' );
ok( false === CVD_Bot_Bridge::payment_info_authorized( new WP_REST_Request( null, array( 'X-Vivabot-Key' => 'mala' ) ) ), 'auth: clave incorrecta rechazada' );
ok( false === CVD_Bot_Bridge::payment_info_authorized( new WP_REST_Request() ), 'auth: sin clave ni sesión rechazada' );
$GLOBALS['logged_in'] = true; $GLOBALS['caps'] = array( 'read' );
ok( false === CVD_Bot_Bridge::payment_info_authorized( new WP_REST_Request() ), 'auth: gestora/dependienta con sesión rechazada' );
$GLOBALS['caps'] = array( 'manage_woocommerce' );
ok( true === CVD_Bot_Bridge::payment_info_authorized( new WP_REST_Request() ), 'auth: administración (manage_woocommerce) aceptada' );
$GLOBALS['caps'] = array( 'manage_options' );
ok( true === CVD_Bot_Bridge::payment_info_authorized( new WP_REST_Request() ), 'auth: dueña/administrator aceptada' );
$GLOBALS['logged_in'] = false; $GLOBALS['caps'] = array();

/* ---- GET por defecto ---- */
$g = data( CVD_Bot_Bridge::payment_info_get( bot() ) );
ok( isset( $g['payment_info']['cup_cards'], $g['payment_info']['other_cards'], $g['payment_info']['zelle'], $g['payment_info']['paypal'] ), 'GET: payment_info con cup_cards, other_cards, zelle, paypal' );
ok( 4 === count( $g['payment_info']['cup_cards'] ), 'GET: 4 tarjetas CUP por defecto' );
ok( 1.2 === $g['transfer_factor'], 'GET: factor de transferencia por defecto 1.2' );
ok( isset( $g['rates']['cupTransferFactor'] ) && array_key_exists( 'cup', $g['rates'] ), 'GET: rates = public_data()' );
ok( 'no-store' === CVD_Bot_Bridge::payment_info_get( bot() )->headers['Cache-Control'], 'GET: sin caché' );

/* ---- POST tarjetas + sanitización ---- */
$r = data( CVD_Bot_Bridge::payment_info_save( bot( array( 'payment_info' => array(
	'cup_cards' => array(
		array( 'label' => '<b>MN Metro</b>', 'bank' => "Banco\nMetropolitano · CUP", 'number' => '9227 9598 7703 9359', 'holder' => 'Lennys <script>x</script>' ),
		array( 'label' => 'Nueva', 'bank' => 'BANDEC', 'number' => '9212-0699-9168-5538', 'holder' => 'Lennys' ),
	),
) ) ) ) );
ok( is_array( $r ) && true === $r['ok'] && array( 'payment_info' ) === $r['updated'], 'POST: guarda payment_info' );
$saved = get_option( 'cvd_gestora_payment_info' );
ok( 2 === count( $saved['cup_cards'] ), 'POST: reemplaza la lista cup_cards' );
ok( 'MN Metro' === $saved['cup_cards'][0]['label'], 'sanitiza: quita HTML de label' );
ok( 'Banco Metropolitano · CUP' === $saved['cup_cards'][0]['bank'], 'sanitiza: saltos de línea fuera de bank' );
ok( '9227959877039359' === $saved['cup_cards'][0]['number'], 'sanitiza: número solo dígitos' );
ok( '9212069991685538' === $saved['cup_cards'][1]['number'], 'sanitiza: guiones fuera del número' );
ok( false === strpos( $saved['cup_cards'][0]['holder'], '<' ), 'sanitiza: holder sin etiquetas' );
ok( 2 === count( $saved['other_cards'] ) && '9760039003982690' === $saved['other_cards'][0]['number'], 'POST parcial: other_cards se conserva' );
ok( '+1 (737) 529-0122' === $saved['zelle']['phone'], 'POST parcial: zelle se conserva' );
ok( CVD_Gestora_Hub::payment_info() === $r['payment_info'], 'POST: respuesta devuelve lo que lee el Área de Gestoras' );

/* ---- POST en la raíz: Zelle, PayPal ---- */
$r = data( CVD_Bot_Bridge::payment_info_save( bot( array(
	'zelle'  => array( 'phone' => '+1 305 555 0100' ),
	'paypal' => array( 'email' => 'cobros@example.com', 'holder' => 'Casa Viva' ),
) ) ) );
$saved = get_option( 'cvd_gestora_payment_info' );
ok( '+1 305 555 0100' === $saved['zelle']['phone'] && 'Marlon Goydes Piloto' === $saved['zelle']['holder'], 'POST raíz: cambia zelle.phone y conserva holder' );
ok( 'cobros@example.com' === $saved['paypal']['email'] && 'Casa Viva' === $saved['paypal']['holder'], 'POST raíz: cambia paypal' );
ok( 2 === count( $saved['cup_cards'] ), 'POST raíz: tarjetas anteriores siguen' );

/* ---- Factor de transferencia ---- */
$r = data( CVD_Bot_Bridge::payment_info_save( bot( array( 'transfer_factor' => '1,25' ) ) ) );
ok( 1.25 === (float) get_option( 'cvd_cup_transfer_factor' ) && 1.25 === $r['transfer_factor'], 'POST: factor 1,25 guardado' );
ok( array( 'transfer_factor' ) === $r['updated'], 'POST: updated = transfer_factor' );
$before = get_option( 'cvd_cup_transfer_factor' );
foreach ( array( 0.9, 2.5, 'abc', array( 1.2 ) ) as $bad ) {
	$e = CVD_Bot_Bridge::payment_info_save( bot( array( 'transfer_factor' => $bad ) ) );
	ok( is_wp_error( $e ) && 422 === $e->data['status'], 'POST: factor inválido ' . json_encode( $bad ) . ' → 422' );
}
ok( $before === get_option( 'cvd_cup_transfer_factor' ), 'POST: factor inválido no cambia lo guardado' );

/* ---- Tasas delegadas a CVD_Daily_Rates::save ---- */
$r = data( CVD_Bot_Bridge::payment_info_save( bot( array( 'rates' => array( 'cup' => 450, 'clasica' => 1.15, 'zelle' => 1.04 ) ) ) ) );
ok( is_array( $r ) && 450.0 === (float) $r['rates']['cup'] && 1.15 === (float) $r['rates']['clasica'], 'POST: rates guardadas vía CVD_Daily_Rates::save' );
ok( 'sistema' === $r['rates']['source'], 'POST: rates con source sistema' );
$e = CVD_Bot_Bridge::payment_info_save( bot( array( 'rates' => array( 'cup' => 3 ) ) ) );
ok( is_wp_error( $e ), 'POST: tasa fuera de rango rechazada' );
ok( 450.0 === (float) CVD_Daily_Rates::get()['cup'], 'POST: tasa inválida no pisa la buena' );

/* ---- Validaciones que no escriben nada ---- */
$snapshot = $GLOBALS['opts'];
$bad_cases = array(
	'número corto'        => array( 'cup_cards' => array( array( 'number' => '1234' ) ) ),
	'lista vacía'         => array( 'cup_cards' => array() ),
	'tarjeta no objeto'   => array( 'other_cards' => array( '9760039003982690' ) ),
	'zelle teléfono malo' => array( 'zelle' => array( 'phone' => 'llámame <b>' ) ),
	'paypal correo malo'  => array( 'paypal' => array( 'email' => 'no-es-correo' ) ),
	'payment_info vacío'  => array( 'payment_info' => array( 'otra' => 1 ) ),
	'cuerpo vacío'        => array(),
);
foreach ( $bad_cases as $name => $body ) {
	$e = CVD_Bot_Bridge::payment_info_save( bot( $body ) );
	ok( is_wp_error( $e ) && 422 === ( $e->data['status'] ?? 0 ), "POST: $name → 422" );
}
$e = CVD_Bot_Bridge::payment_info_save( bot( array( 'cup_cards' => array( array( 'number' => '12' ) ), 'transfer_factor' => 1.3 ) ) );
ok( is_wp_error( $e ), 'POST: tarjeta inválida + factor válido → error' );
ok( $snapshot === $GLOBALS['opts'], 'POST: ningún caso inválido escribió opciones' );

/* ---- Todo junto ---- */
$r = data( CVD_Bot_Bridge::payment_info_save( bot( array(
	'payment_info'    => array( 'other_cards' => array( array( 'label' => 'Clásica', 'bank' => 'Clásica USD', 'number' => '9760 0390 0398 1111', 'holder' => 'Lennys' ) ) ),
	'transfer_factor' => 1.18,
	'rates'           => array( 'cup' => 460 ),
) ) ) );
ok( array( 'rates', 'payment_info', 'transfer_factor' ) === $r['updated'], 'POST combinado: updated con los 3 bloques' );
ok( '9760039003981111' === $r['payment_info']['other_cards'][0]['number'] && 1.18 === $r['transfer_factor'] && 460.0 === (float) $r['rates']['cup'], 'POST combinado: todo persistido' );

echo $fails ? "\n$fails fallos\n" : "\nTodo OK\n";
exit( $fails ? 1 : 0 );
