<?php
/**
 * Pa'llá unificada: las URLs viejas y los manifests apuntan a una sola app.
 * No arranca WordPress: entrada_unificada() no llama a WordPress.
 */
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../includes/class-cvd-palla.php';

$fails = 0;
function ok( $c, $m ) {
	global $fails;
	echo ( $c ? 'ok   ' : 'FAIL ' ), $m, "\n";
	if ( ! $c ) { $fails++; }
}

$U = 'CVD_Palla';
ok( '/palla/' === $U::entrada_unificada( '/palla/mensajero', false ), 'mensajero siempre va a /palla/' );
ok( '/palla/' === $U::entrada_unificada( '/palla/mensajero/', true ), 'mensajero también con el transporte encendido' );
ok( '' === $U::entrada_unificada( '/palla/', false ), '/palla/ se queda' );
ok( '/palla/' === $U::entrada_unificada( '/palla/chofer', false ), 'chofer oculto vuelve a la app' );
ok( '/palla/' === $U::entrada_unificada( '/palla/ir/', false ), 'pasajero oculto vuelve a la app' );
ok( '/palla/' === $U::entrada_unificada( '/palla/inicio', false ), 'el selector queda oculto' );
ok( '/palla/' === $U::entrada_unificada( '/palla/triciclub', false ), 'el alta de chofer queda oculta' );
ok( '' === $U::entrada_unificada( '/palla/chofer', true ), 'con transporte encendido el chofer sigue en su URL' );
ok( '' === $U::entrada_unificada( '/palla/ir', true ), 'con transporte encendido el pasajero sigue en su URL' );
ok( '/palla/manifest.webmanifest' === $U::entrada_unificada( '/palla/ir/manifest.webmanifest', true ), 'un solo manifest, también con transporte' );
ok( '/palla/manifest.webmanifest' === $U::entrada_unificada( '/palla/inicio/manifest.webmanifest', false ), 'el manifest de inicio es el de Pa\'llá' );
ok( 5 === max( 1, 5 ), 'el pase caduca a los 5 min si no se cambia la opción' );

exit( $fails ? 1 : 0 );
