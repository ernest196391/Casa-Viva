<?php
// Pruebas de CVD_Zona_Dudosa::check (cuentas puras, con la tabla oficial data/shipping-rates.csv).
// Se corre con: php tests/zona-dudosa.test.php (código 1 si algo falla).
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../includes/class-cvd-zona-dudosa.php';
$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  quería: " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}
$rates = array();
foreach ( array_map( 'str_getcsv', file( __DIR__ . '/../data/shipping-rates.csv', FILE_IGNORE_NEW_LINES ) ) as $i => $r ) {
	if ( 0 === $i || count( $r ) < 4 ) { continue; }
	$rates[] = array( 'municipality' => $r[0], 'zone' => $r[1], 'fee' => (int) $r[2], 'active' => 'yes' === $r[3] );
}
$C = 'CVD_Zona_Dudosa';
function codes( array $w ): array { return array_column( $w, 'code' ); }

// El caso real #7411
$w = $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Miraflores Viejos', 'fee' => 2800, 'address' => 'Calle 2da #6107 A entre A y B Miraflores nuevos' ), $rates );
check( '#7411 avisa variante', codes( $w ), array( 'variante' ) );
check( '#7411 texto', $w[0]['text'], 'La dirección dice «Miraflores nuevos» pero se cobró «Miraflores Viejos» (2.800 CUP)' );
// Coincide: no avisa
check( 'Miraflores viejos bien', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Miraflores Viejos', 'fee' => 2800, 'address' => 'Calle 2da #6107 Miraflores viejos' ), $rates ), array() );
check( 'sin nombre de reparto', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Miraflores Viejos', 'fee' => 2800, 'address' => 'Calle 2da #6107 A entre A y B' ), $rates ), array() );
// Otro reparto con tarifa mayor
$w = $C::check( array( 'municipality' => 'Diez de Octubre', 'zone' => 'Mónaco', 'fee' => 1650, 'address' => 'Aranguren 259 e/ Parque y Nueva, Sevillano' ), $rates );
check( 'otro reparto mayor', codes( $w ), array( 'otro_reparto' ) );
check( 'otro reparto delta', $w[0]['delta'], 650 ); // tarifas-1612: cercana +500 y lejana +750
// Es una calle («entre … y Aldabó»): no avisa
check( 'calle no cuenta', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Altahabana', 'fee' => 1900, 'address' => 'Calle 10 E/7ma y Aldabó' ), $rates ), array() );
// Tarifa menor o igual: no avisa (la gestora no abarató nada)
check( 'tarifa menor no avisa', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Aldabó', 'fee' => 2000, 'address' => 'Centro Comercial Altahabana, Aldabó' ), $rates ), array() );
// El reparto cobrado también está en la dirección: no avisa
check( 'cobrado nombrado', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Aldabó', 'fee' => 2000, 'address' => 'Aldabó cerca de Wajay' ), $rates ), array() );
// El nombre del municipio no cuenta como reparto
check( 'municipio no cuenta', $C::check( array( 'municipality' => 'Playa', 'zone' => 'Almendares', 'fee' => 1600, 'address' => 'Calle 25 entre 44 y 46. Playa #4409' ), $rates ), array() );
check( 'Plaza dentro de Plaza de la Revolución no cuenta', $C::check( array( 'municipality' => 'Plaza de la Revolución', 'zone' => 'El Vedado', 'fee' => 1500, 'address' => 'Calzada 452 e/ E y F. Vedado. Plaza de la Revolución' ), $rates ), array() );
check( 'El Náutico vs Náutico es el mismo sitio', $C::check( array( 'municipality' => 'Playa', 'zone' => 'El Náutico', 'fee' => 2000, 'address' => 'Calle 5 Náutico Playa' ), array( array( 'municipality' => 'Playa', 'zone' => 'El Náutico', 'fee' => 2000, 'active' => true ), array( 'municipality' => 'Playa', 'zone' => 'Náutico', 'fee' => 2100, 'active' => true ) ) ), array() );
// Vacíos
check( 'sin zona', $C::check( array( 'municipality' => 'Boyeros', 'zone' => '', 'address' => 'Miraflores nuevos' ), $rates ), array() );
check( 'sin dirección', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Miraflores Viejos', 'address' => '' ), $rates ), array() );
check( 'sin tabla', $C::check( array( 'municipality' => 'Boyeros', 'zone' => 'Miraflores Viejos', 'address' => 'Miraflores nuevos' ), array() ), array() );
check( 'municipio sin tabla', $C::check( array( 'municipality' => 'Narnia', 'zone' => 'X', 'address' => 'Miraflores nuevos' ), $rates ), array() );
check( 'fold acentos', $C::fold( 'Párraga, Ñ-Ü #3' ), 'parraga n u 3' );
echo $fails ? "FALLARON {$fails} de {$n}\n" : "OK: {$n} pruebas\n";
exit( $fails ? 1 : 0 );
