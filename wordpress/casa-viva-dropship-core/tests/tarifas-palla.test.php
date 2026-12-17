<?php
// tarifas-1612 (Ernesto 16-dic-2026 22:59): parte de Pa'llá por carrera y nombre corto del mensajero en el seguimiento.
// Se corre con: php tests/tarifas-palla.test.php (código 1 si algo falla).
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function absint( $v ) { return abs( (int) $v ); }
require_once __DIR__ . '/../includes/class-cvd-delivery.php';
require_once __DIR__ . '/../includes/class-cvd-live-tracking.php';
$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  quería: " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}
$D = 'CVD_Delivery';
// Cercana (antes 1.600 → ahora 2.100): 250 para Pa'llá, el mensajero gana 1.850 (antes 1.600: +250).
check( 'cercana 2100', array( $D::palla_nivel( 2100 ), $D::palla_cut( 2100 ) ), array( 'cercana', 250 ) );
check( 'cercana tope 3499', array( $D::palla_nivel( 3499 ), $D::palla_cut( 3499 ) ), array( 'cercana', 250 ) );
// Lejana (antes 3.500 → ahora 4.250): 350 para Pa'llá, el mensajero gana 3.900 (antes 3.500: +400).
check( 'lejana 4250', array( $D::palla_nivel( 4250 ), $D::palla_cut( 4250 ) ), array( 'lejana', 350 ) );
check( 'lejana desde 3500', $D::palla_nivel( 3500 ), 'lejana' );
check( 'mensajero cercana +250', ( 1600 + 500 ) - $D::palla_cut( 1600 + 500 ) - 1600, 250 );
check( 'mensajero lejana +400', ( 3000 + 750 ) - $D::palla_cut( 3000 + 750 ) - 3000, 400 );
check( 'sin tarifa: 0', $D::palla_cut( 0 ), 0 );
check( 'nunca más que la tarifa', $D::palla_cut( 100 ), 100 );
$GLOBALS['opts']['cvd_palla_cut_on'] = 'no';
check( 'apagado: 0', $D::palla_cut( 4250 ), 0 );
$GLOBALS['opts'] = array( 'cvd_palla_cut_lejana_cup' => 400 );
check( 'opción lejana', $D::palla_cut( 4250 ), 400 );
// Toda la tabla nueva: cada fila cae en su nivel y la parte de Pa'llá es 250 o 350.
$GLOBALS['opts'] = array();
foreach ( array_map( 'str_getcsv', file( __DIR__ . '/../data/shipping-rates.csv', FILE_IGNORE_NEW_LINES ) ) as $i => $r ) {
	if ( 0 === $i || count( $r ) < 5 ) { continue; }
	$want = false !== strpos( $r[4], '(lejana)' ) ? 350 : 250;
	if ( $D::palla_cut( (int) $r[2] ) !== $want ) { check( 'fila ' . $r[0] . ' / ' . $r[1], $D::palla_cut( (int) $r[2] ), $want ); }
}
// Seguimiento: solo el nombre corto del mensajero.
$L = 'CVD_Live_Tracking';
check( 'nombre corto', $L::short_name( 'Yoel Martínez Pérez' ), 'Yoel M.' );
check( 'nombre con tilde', $L::short_name( 'Ángel Álvarez' ), 'Ángel Á.' );
check( 'un nombre', $L::short_name( 'Dayana' ), 'Dayana' );
check( 'vacío', $L::short_name( '  ' ), '' );
echo $fails ? "FALLARON {$fails} de {$n}\n" : "OK: {$n} pruebas\n";
exit( $fails ? 1 : 0 );
