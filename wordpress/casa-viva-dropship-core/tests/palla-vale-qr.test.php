<?php
/**
 * Pa'llá 3.17.4: el vale lleva structured_items, qr_url y el pulido visual.
 * No arranca WordPress.
 */
define( 'ABSPATH', __DIR__ );
if ( ! defined( 'CVD_VERSION' ) ) {
	define( 'CVD_VERSION', '3.17.4' );
}
if ( ! defined( 'CVD_URL' ) ) {
	define( 'CVD_URL', 'https://example.test/wp-content/plugins/casa-viva-dropship-core/' );
}
require_once __DIR__ . '/../includes/class-cvd-palla.php';

$fails = 0;
function ok( $c, $m ) {
	global $fails;
	echo ( $c ? 'ok   ' : 'FAIL ' ), $m, "\n";
	if ( ! $c ) {
		$fails++;
	}
}

$U = 'CVD_Palla';
ok( 'CV-PEDIDO-9001' === $U::vale_qr_url( '', '', 9001 ), 'sin URL propia ni recogida: CV-PEDIDO-<id>' );
ok( 'https://todohogar.test/qr/12' === $U::vale_qr_url( 'https://todohogar.test/qr/12', 'https://casaviva.test/pickup', 12 ), 'la URL del comercio gana' );
ok( 'https://casaviva.test/pickup' === $U::vale_qr_url( '', 'https://casaviva.test/pickup', 12 ), 'si no hay URL propia, usa la recogida firmada' );
ok( 'CV-PEDIDO-7' === $U::vale_qr_url( '   ', '', 7 ), 'espacios no cuentan como URL propia' );
ok( 'TH-PEDIDO-12' === $U::vale_qr_url( '', '', 12, 'TH-PEDIDO-12' ), 'sin URL propia usa el prefijo del comercio' );
ok( str_contains( $U::qr_asset(), 'assets/qr-code.js' ), 'el shell apunta al qr-code.js del Core' );

$api = file_get_contents( __DIR__ . '/../includes/class-cvd-palla-api.php' );
ok( str_contains( $api, "'structured_items' => self::structured_items( \$order )" ), 'card() añade structured_items' );
ok( str_contains( $api, "'qr_url'   => self::qr_url( \$order )" ), 'card() añade qr_url' );
ok( str_contains( $api, "'mensajero_nombre' => (string) \$me->display_name" ), 'card() añade mensajero_nombre' );
ok( str_contains( $api, "'items'    => CVD_Order_Lines::texts( \$order )" ), 'card() conserva items de texto' );
ok( str_contains( $api, 'CVD_Order_Lines::photo_url' ) && str_contains( $api, 'CVD_Order_Lines::variation_text' ), 'structured_items reutiliza foto y variación de Order_Lines' );
ok( str_contains( $api, 'CVD_Delivery::pickup_url' ), 'qr_url usa la recogida firmada de Casa Viva' );
ok( str_contains( $api, 'CVD_Public_Vale::order_qr_payload' ), 'qr_url cae al prefijo multi-comercio del vale público' );

$shell = file_get_contents( __DIR__ . '/../includes/class-cvd-palla.php' );
ok( str_contains( $shell, "CACHE='palla-3.17.5'" ), 'caché SW palla-3.17.5' );
ok( str_contains( $shell, 'self::qr_asset()' ), 'el shell y el SW cargan qr-code.js' );
ok( str_contains( $shell, "/assets/qr-code.js" ), 'el SW guarda qr-code.js para usarlo sin red' );

$core = file_get_contents( __DIR__ . '/../casa-viva-dropship-core.php' );
ok( str_contains( $core, "CVD_VERSION', '3.17.4'" ), 'Core 3.17.4' );

$extra = file_get_contents( __DIR__ . '/../assets/palla/extra.js' );
ok( ! str_contains( $extra, 'Revisar en tienda' ), 'el Vale ya no repite Revisar en tienda' );
ok( str_contains( $extra, 'bx-foto-lb' ) && str_contains( $extra, 'vale-foto' ), 'el Vale abre el lightbox de la foto' );
ok( str_contains( $extra, 'Para la tienda' ) && str_contains( $extra, 'No cobrar' ), 'el cobro queda en Para la tienda o No cobrar' );
ok( str_contains( $extra, 'Producto pagado ($0)' ) && str_contains( $extra, 'Solo mensajería:' ), 'el Vale CORE 2.0 pinta la reposición $0' );

$css = file_get_contents( __DIR__ . '/../assets/palla/bici.css' );
ok( str_contains( $css, '.bici-vale-page' ) && str_contains( $css, '#F7F7F8' ), 'el Vale usa lienzo y tarjetas CORE 2.0' );
ok( str_contains( $css, 'z-index: 9999' ) && str_contains( $css, 'rgba(15, 15, 16, 0.94)' ), 'el lightbox cubre la pantalla' );

exit( $fails ? 1 : 0 );
