<?php
// Pruebas CV-ALT-CURRU (12-dic-2026): alt no vacío no se pisa desde la API REST; alt de Curru. php tests/alt-protegido.test.php
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../includes/class-cvd-alt-protegido.php';
$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got ) . "\n  quería: " . json_encode( $want ) . "\n"; }
}
$G = 'CVD_Alt_Protegido';
$cv02 = 'Soporte magnético con un iPhone y la lista de compatibilidad';
check( 'REST: retoque Kevin no pisa el alt de CV-02', $G::should_keep( true, $cv02, 'Soporte Magnético MagSafe para Automóvil con Montaje Versátil' ), true );
check( 'REST: «nombre – foto N» tampoco pisa', $G::should_keep( true, 'Soporte magnético pequeño para auto', 'Soporte Magnético – foto 2' ), true );
check( 'REST: alt vacío se rellena', $G::should_keep( true, '', 'Soporte Magnético' ), false );
check( 'REST: alt solo espacios cuenta como vacío', $G::should_keep( true, '   ', 'Algo' ), false );
check( 'REST: mismo alt no es pisar', $G::should_keep( true, $cv02, $cv02 ), false );
check( 'fuera de REST (wp-admin, scripts CV-02) se puede cambiar', $G::should_keep( false, $cv02, 'Otro alt' ), false );

// El filtro real con REST_REQUEST.
$GLOBALS['meta'] = array( 8127 => $cv02, 8130 => '' );
function get_post_meta( $id, $key, $single = false ) { return '_wp_attachment_image_alt' === $key ? ( $GLOBALS['meta'][ $id ] ?? '' ) : ''; }
define( 'REST_REQUEST', true );
check( 'filtro: conserva alt existente', $G::keep( null, 8127, '_wp_attachment_image_alt', 'Nombre – foto 2' ), true );
check( 'filtro: deja rellenar alt vacío', $G::keep( null, 8130, '_wp_attachment_image_alt', 'Nombre – foto 2' ), null );
check( 'filtro: otra meta no se toca', $G::keep( null, 8127, '_thumbnail_id', '5' ), null );
check( 'filtro: respeta decisión previa', $G::keep( false, 8127, '_wp_attachment_image_alt', 'x' ), false );

// Curru: las dos fotos del asistente llevan el alt fijo.
$src = file_get_contents( __DIR__ . '/../includes/class-cvd-contextual-assistant.php' );
check( 'Curru: alt fijo en la plantilla', substr_count( $src, "esc_attr( 'Curru, asistente de Casa Viva' )" ), 1 );
check( 'Curru: ya no hay alt="" en la foto pública', (bool) preg_match( '/cvd-curru-photo[^>]*alt=""/', $src ), false );
check( 'Curru: la foto se usa 2 veces (botón y cabecera)', substr_count( $src, "\$photo( 'cvd-curru-photo' )" ), 2 );

echo ( $fails ? "FALLAN {$fails} de {$n}\n" : "OK {$n}/{$n}\n" );
exit( $fails ? 1 : 0 );
