<?php
// Pruebas de las reglas puras de CVD_Resena_Seguimiento (sin WordPress): php tests/resena-seguimiento.test.php
define( 'ABSPATH', __DIR__ );
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
require __DIR__ . '/../includes/class-cvd-resena-seguimiento.php';
$ok = 0; $fail = 0;
function t( $name, $cond ) { global $ok, $fail; if ( $cond ) { $ok++; } else { $fail++; echo "FALLA: $name\n"; } }
t( 'estrellas 5', 5 === CVD_Resena_Seguimiento::stars( '5' ) );
t( 'estrellas 0 no vale', null === CVD_Resena_Seguimiento::stars( 0 ) );
t( 'estrellas 6 no vale', null === CVD_Resena_Seguimiento::stars( 6 ) );
t( 'estrellas 3.5 no vale', null === CVD_Resena_Seguimiento::stars( '3.5' ) );
t( 'estrellas vacías', null === CVD_Resena_Seguimiento::stars( '' ) );
t( 'permiso si', 'si' === CVD_Resena_Seguimiento::permission( 'sí' ) );
t( 'permiso no', 'no' === CVD_Resena_Seguimiento::permission( false ) );
t( 'permiso sin preguntar', 'no_preguntado' === CVD_Resena_Seguimiento::permission( null ) );
t( 'permiso dudoso', 'no_claro' === CVD_Resena_Seguimiento::permission( 'quizás' ) );
$c = CVD_Resena_Seguimiento::clean( array( 'estrellas_producto' => 5, 'comentario_producto' => '<b>Muy buena</b>', 'permiso_publicar' => 'si', 'estrellas_mensajero' => 4 ) );
t( 'limpia bien', is_array( $c ) && 5 === $c['estrellas_producto'] && 'Muy buena' === $c['comentario_producto'] && 'si' === $c['permiso_publicar'] && false === $c['queja'] );
$c = CVD_Resena_Seguimiento::clean( array( 'estrellas_mensajero' => 2 ) );
t( 'nota baja = queja', is_array( $c ) && true === $c['queja'] );
t( 'vacío', 'vacio' === CVD_Resena_Seguimiento::clean( array( 'permiso_publicar' => 'si' ) ) );
t( 'estrellas malas', 'estrellas' === CVD_Resena_Seguimiento::clean( array( 'estrellas_producto' => 9 ) ) );
$c = CVD_Resena_Seguimiento::clean( array( 'comentario_producto' => str_repeat( 'a', 900 ) ) );
t( 'comentario cortado a 600', is_array( $c ) && 600 === mb_strlen( $c['comentario_producto'] ) );
$P = 'CVD_Resena_Seguimiento';
t( 'R2 con 5 y 4', 'r2' === $P::pantalla( array( 'estrellas_producto' => 5, 'estrellas_mensajero' => 4 ) ) );
t( 'R3 si producto 3', 'r3' === $P::pantalla( array( 'estrellas_producto' => 3, 'estrellas_mensajero' => 5 ) ) );
t( 'R3 si mensajero 1', 'r3' === $P::pantalla( array( 'estrellas_producto' => 5, 'estrellas_mensajero' => 1 ) ) );
t( 'R2 con 4 y 4', 'r2' === $P::pantalla( array( 'estrellas_producto' => 4, 'estrellas_mensajero' => 4 ) ) );
t( 'enlace Trustpilot', 'https://www.trustpilot.com/evaluate/casaviva.company' === $P::TRUSTPILOT );
echo "$ok bien, $fail mal\n";
exit( $fail ? 1 : 0 );
