<?php
// QR del vale público: prefijo multi-comercio y carga útil sin token.
// php wordpress/casa-viva-dropship-core/tests/public-vale-qr.test.php
define( 'ABSPATH', __DIR__ . '/' );

$fails = 0;
$n     = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n;
	$n++;
	if ( $got !== $want ) {
		$fails++;
		echo "FALLA: {$name}\n  obtuve: " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  quería: " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n";
	}
}

$GLOBALS['cvd_qr_option'] = 'CV';
$GLOBALS['cvd_qr_filter'] = null;
function get_option( $key, $default = false ) {
	if ( 'cvd_order_qr_prefix' === $key ) {
		return $GLOBALS['cvd_qr_option'];
	}
	return $default;
}
function apply_filters( $tag, $value, $order = null ) {
	if ( 'cvd_order_qr_prefix' === $tag && null !== $GLOBALS['cvd_qr_filter'] ) {
		return $GLOBALS['cvd_qr_filter'];
	}
	return $value;
}

class WC_Order {
	public function __construct( private int $id ) {}
	public function get_id(): int { return $this->id; }
}

require_once __DIR__ . '/../includes/class-cvd-public-vale.php';

$order = new WC_Order( 2963 );

check( 'prefijo por defecto CV', CVD_Public_Vale::qr_prefix( $order ), 'CV' );
check( 'carga útil Casa Viva', CVD_Public_Vale::order_qr_payload( $order ), 'CV-PEDIDO-2963' );

$GLOBALS['cvd_qr_option'] = 'th';
check( 'opción en minúsculas se normaliza', CVD_Public_Vale::qr_prefix( $order ), 'TH' );
check( 'carga útil Todo Hogar', CVD_Public_Vale::order_qr_payload( $order ), 'TH-PEDIDO-2963' );

$GLOBALS['cvd_qr_filter'] = 'EH';
check( 'el filtro gana a la opción', CVD_Public_Vale::qr_prefix( $order ), 'EH' );
check( 'carga útil con filtro', CVD_Public_Vale::order_qr_payload( $order ), 'EH-PEDIDO-2963' );

$GLOBALS['cvd_qr_filter'] = 'X';
check( 'prefijo de 1 letra vuelve a CV', CVD_Public_Vale::qr_prefix( $order ), 'CV' );

$GLOBALS['cvd_qr_filter'] = 'TOOLONG';
check( 'prefijo de 7 letras vuelve a CV', CVD_Public_Vale::qr_prefix( $order ), 'CV' );

$GLOBALS['cvd_qr_filter'] = 'TH-1';
check( 'se quitan caracteres que no son letras', CVD_Public_Vale::qr_prefix( $order ), 'TH' );

$GLOBALS['cvd_qr_filter'] = null;
$GLOBALS['cvd_qr_option'] = '';
check( 'opción vacía usa CV', CVD_Public_Vale::qr_prefix( $order ), 'CV' );

$src = file_get_contents( __DIR__ . '/../includes/class-cvd-public-vale.php' );
check( 'el vale público no llama pickup_url', false !== strpos( $src, 'pickup_url' ), false );
check( 'el vale público no llama CVD_Delivery', false !== strpos( $src, 'CVD_Delivery' ), false );
check( 'el vale público no pinta cvd_delivery_pickup', false !== strpos( $src, 'cvd_delivery_pickup' ), false );
check( 'usa el filtro pedido', false !== strpos( $src, "apply_filters( 'cvd_order_qr_prefix'" ), true );
check( 'pinta Toca para ampliar', false !== strpos( $src, 'Toca para ampliar' ), true );
check( 'tiene botón Cerrar', false !== strpos( $src, '>Cerrar<' ), true );
check( 'tiene botón Atrás', false !== strpos( $src, '>Atrás<' ), true );
check( 'carga qr-code.js local', false !== strpos( $src, 'assets/qr-code.js' ), true );
check( 'no usa API externa de QR', (bool) preg_match( '/chart\\.googleapis|qrserver|api\\.qr/i', $src ), false );

$payload = CVD_Public_Vale::order_qr_payload( $order );
check( 'la carga útil no es URL', (bool) preg_match( '#^https?://#i', $payload ), false );
check( 'la carga útil no lleva query', false !== strpos( $payload, '?' ), false );

echo ( $fails ? "FALLAN {$fails} de {$n}\n" : "OK {$n}/{$n}\n" );
exit( $fails ? 1 : 0 );
