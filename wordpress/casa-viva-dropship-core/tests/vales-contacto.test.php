<?php
// Pruebas de CVD_Vales_Contacto (cuentas puras). Se corre con: php tests/vales-contacto.test.php (código 1 si algo falla).
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../includes/class-cvd-vales-contacto.php';
$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got ) . "\n  quería: " . json_encode( $want ) . "\n"; }
}
$C = 'CVD_Vales_Contacto';
check( '8 dígitos → 53', $C::digits( '5555 0000' ), '5355550000' );
check( 'con 53', $C::digits( '+53 5555 0000' ), '5355550000' );
check( 'basura', $C::digits( 'abc' ), '' );
check( 'tel', $C::tel( '55550000' ), 'tel:+5355550000' );
check( 'tel vacío', $C::tel( '' ), '' );
check( 'wa', $C::wa( '55550000' ), 'https://wa.me/5355550000' );
check( 'wa texto', $C::wa( '55550000', 'hola a' ), 'https://wa.me/5355550000?text=hola%20a' );
check( 'wa sin número', $C::wa( '12' ), '' );
check( 'label', $C::label( '55550000' ), '+53 5555 0000' );
check( 'dinero CUP', $C::money( 3500, 'CUP' ), '3.500 CUP' );
check( 'dinero USD entero', $C::money( 36.0, 'USD' ), '36 USD' );
check( 'dinero USD decimales', $C::money( 41.4, 'USD' ), '41,40 USD' );
// Efectivo USD con mensajería
$b = $C::breakdown_calc( array( 'kind' => 'cash_usd', 'currency' => 'USD', 'amount' => 36.0, 'usd' => 36.0, 'fee' => 3500, 'earning' => 3500 ) );
check( 'usd cobra', $b['cobra'], '36 USD + 3.500 CUP' );
check( 'usd gana', $b['ganancia'], '3.500 CUP' );
check( 'usd tienda', $b['tienda'], '36 USD' );
// Efectivo CUP
$b = $C::breakdown_calc( array( 'kind' => 'cash_cup', 'currency' => 'CUP', 'amount' => 28260.0, 'usd' => 36.0, 'fee' => 3500 ) );
check( 'cup cobra', $b['cobra'], '28.260 CUP + 3.500 CUP' );
check( 'cup tienda', $b['tienda'], '28.260 CUP' );
// Transferencia: solo mensajería
$b = $C::breakdown_calc( array( 'kind' => 'transfer_cup', 'currency' => 'CUP', 'amount' => 33912.0, 'usd' => 36.0, 'fee' => 3500 ) );
check( 'transfer cobra', $b['cobra'], 'solo mensajería (3.500 CUP)' );
check( 'transfer tienda', $b['tienda'], 'nada de productos' );
check( 'transfer collects', $b['collects'], false );
// Zelle
$b = $C::breakdown_calc( array( 'kind' => 'zelle', 'currency' => 'USD', 'amount' => 36.0, 'usd' => 36.0, 'prepaid' => true, 'fee' => 3500 ) );
check( 'zelle tienda', $b['tienda'], 'nada de productos' );
// Sin forma de pago, sin tarifa, provisional
$b = $C::breakdown_calc( array( 'kind' => '', 'usd' => 10.0, 'fee' => 0, 'provisional' => 2800 ) );
check( 'prov cobra', $b['cobra'], '10 USD + ≈ 2.800 CUP (provisional)' );
check( 'prov gana', $b['ganancia'], '≈ 2.800 CUP (provisional)' );
$b = $C::breakdown_calc( array( 'kind' => '', 'usd' => 10.0, 'fee' => 0 ) );
check( 'sin tarifa cobra', $b['cobra'], '10 USD + mensajería por confirmar' );
check( 'sin tarifa gana', $b['ganancia'], 'por confirmar con la tienda' );
echo $fails ? "{$fails} de {$n} fallaron\n" : "OK: {$n} pruebas\n";
exit( $fails ? 1 : 0 );
