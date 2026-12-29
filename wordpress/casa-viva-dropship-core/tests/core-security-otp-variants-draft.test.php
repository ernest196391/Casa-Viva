<?php
/**
 * Core: OTP de alta Pa'llá, variantes Woo ajenas y edición de borrador.
 * WordPress simulado. Correr: php tests/core-security-otp-variants-draft.test.php
 */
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

function absint( $v ) { return abs( (int) $v ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function sanitize_title( $s ) { return strtolower( trim( (string) $s ) ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }

$GLOBALS['users'] = array(
	10 => (object) array( 'ID' => 10, 'user_email' => 'mensajero@correo.cu' ),
	11 => (object) array( 'ID' => 11, 'user_email' => 'tc5355550001@tienda.casaviva.company' ),
);
function get_userdata( $id ) {
	return $GLOBALS['users'][ (int) $id ] ?? false;
}

$GLOBALS['posts'] = array(
	100 => (object) array( 'ID' => 100, 'post_type' => 'product', 'post_author' => 7, 'post_parent' => 0 ),
	101 => (object) array( 'ID' => 101, 'post_type' => 'product_variation', 'post_author' => 0, 'post_parent' => 100 ),
	200 => (object) array( 'ID' => 200, 'post_type' => 'product', 'post_author' => 8, 'post_parent' => 0 ),
	201 => (object) array( 'ID' => 201, 'post_type' => 'product_variation', 'post_author' => 0, 'post_parent' => 200 ),
	300 => (object) array( 'ID' => 300, 'post_type' => 'cvd_seller_item', 'post_author' => 7, 'post_parent' => 0 ),
);
function get_post( $id ) {
	return $GLOBALS['posts'][ (int) $id ] ?? null;
}
function get_post_meta( $id, $key, $single = false ) {
	return '';
}
$GLOBALS['admin'] = false;
function current_user_can( $cap ) {
	return ! empty( $GLOBALS['admin'] ) && in_array( $cap, array( 'manage_options', 'manage_woocommerce' ), true );
}

require_once __DIR__ . '/../includes/class-cvd-palla-entrar.php';
require_once __DIR__ . '/../includes/class-cvd-seller-storefront.php';
require_once __DIR__ . '/../includes/class-cvd-seller-store.php';

// ---- 1. OTP: email ajeno no recibe el código de un móvil
check( 'email registrado coincide', CVD_Palla_Entrar::email_para_codigo_cuenta( 10, 'mensajero@correo.cu' ), 'mensajero@correo.cu' );
check( 'email registrado no distingue mayúsculas', CVD_Palla_Entrar::email_para_codigo_cuenta( 10, 'Mensajero@Correo.cu' ), 'mensajero@correo.cu' );
check( 'intento OTP con email ajeno', CVD_Palla_Entrar::email_para_codigo_cuenta( 10, 'atacante@correo.cu' ), '' );
check( 'móvil sin correo real: no manda a email del request', CVD_Palla_Entrar::email_para_codigo_cuenta( 11, 'atacante@correo.cu' ), '' );
check( 'uid 0 (chofer nuevo): no manda a email del request', CVD_Palla_Entrar::email_para_codigo_cuenta( 0, 'nuevo@correo.cu' ), '' );
check( 'email interno sintético no es destino', CVD_Palla_Entrar::email_real_de( 11 ), '' );

$entrar = file_get_contents( __DIR__ . '/../includes/class-cvd-palla-entrar.php' );
$cuenta = file_get_contents( __DIR__ . '/../includes/class-cvd-palla-cuenta.php' );
check( 'codigo_canal ya no usa el email del request como destino', false !== strpos( $entrar, 'email_para_codigo_cuenta( $uid, $email_cuenta )' ), true );
check( 'codigo_canal no asigna destino = email_cuenta', false === strpos( $entrar, 'self::email_real( $email_cuenta ) ? $email_cuenta' ), true );
check( 'cuenta_codigo ya no afirma que el email del request es de esta persona', false === strpos( $cuenta, 'ya validado y de esta persona' ), true );

// ---- 2. Variantes: vendedor no toca ID/stock de producto ajeno
$seller = 7;
check( 'wc 0 no bloquea', CVD_Seller_Storefront::wc_puede_tocar( 0, $seller ), true );
check( 'producto propio', CVD_Seller_Storefront::wc_puede_tocar( 100, $seller ), true );
check( 'variación propia (autor del padre)', CVD_Seller_Storefront::wc_puede_tocar( 101, $seller ), true );
check( 'producto ajeno', CVD_Seller_Storefront::wc_puede_tocar( 200, $seller ), false );
check( 'variación ajena', CVD_Seller_Storefront::wc_puede_tocar( 201, $seller ), false );
check( 'artículo de vendedor no es producto Woo', CVD_Seller_Storefront::wc_puede_tocar( 300, $seller ), false );
check( 'ID inexistente', CVD_Seller_Storefront::wc_puede_tocar( 999, $seller ), false );

$intento = array( 'options' => array( array( 'label' => 'Rojo', 'wc' => 200, 'stock' => 0 ) ) );
check( 'intento de vendedor tocando ID ajeno', CVD_Seller_Storefront::wc_ids_ajenos( $intento, $seller ), array( 200 ) );
$propio = array( 'options' => array( array( 'label' => 'Rojo', 'wc' => 101, 'stock' => 3 ) ) );
check( 'variante propia se acepta', CVD_Seller_Storefront::wc_ids_ajenos( $propio, $seller ), array() );
$mixto = array( 'options' => array( array( 'wc' => 101 ), array( 'wc' => 201 ) ) );
check( 'hijo ajeno en el mismo guardado', CVD_Seller_Storefront::wc_ids_ajenos( $mixto, $seller ), array( 201 ) );

$GLOBALS['admin'] = true;
check( 'admin puede tocar producto ajeno', CVD_Seller_Storefront::wc_puede_tocar( 200, $seller ), true );
check( 'admin: lista de ajenos vacía', CVD_Seller_Storefront::wc_ids_ajenos( $intento, $seller ), array() );
$GLOBALS['admin'] = false;

$panel = file_get_contents( __DIR__ . '/../includes/class-cvd-seller-panel.php' );
$front = file_get_contents( __DIR__ . '/../includes/class-cvd-seller-storefront.php' );
check( 'item_save rechaza ID ajeno con 403', false !== strpos( $panel, "'status' => 403" ) && false !== strpos( $panel, 'wc_ids_ajenos' ), true );
check( 'sync de variantes comprueba titularidad', false !== strpos( $front, 'self::wc_puede_tocar( (int) $o[\'wc\'], $seller_id )' ), true );
check( 'sync del padre comprueba titularidad', false !== strpos( $panel, 'CVD_Seller_Storefront::wc_puede_tocar( $wc_id, $seller_id )' ), true );

// ---- 3. Editar un borrador lo mantiene en draft
check( 'edición de draft mantiene draft aunque pidan publish', CVD_Seller_Store::conservar_draft_al_editar( 'draft', 'publish' ), 'draft' );
check( 'edición de draft sigue draft si piden draft', CVD_Seller_Store::conservar_draft_al_editar( 'draft', 'draft' ), 'draft' );
check( 'activar explícito sí publica el borrador', CVD_Seller_Store::conservar_draft_al_editar( 'draft', 'publish', true ), 'publish' );
check( 'publicado puede pasar a draft al pausar', CVD_Seller_Store::conservar_draft_al_editar( 'publish', 'draft' ), 'draft' );
check( 'publicado sigue publish si no se pausa', CVD_Seller_Store::conservar_draft_al_editar( 'publish', 'publish' ), 'publish' );

$store = file_get_contents( __DIR__ . '/../includes/class-cvd-seller-store.php' );
check( 'panel: guardar usa conservar_draft_al_editar', false !== strpos( $panel, 'conservar_draft_al_editar' ), true );
check( 'tienda: guardar usa conservar_draft_al_editar', false !== strpos( $store, 'conservar_draft_al_editar' ), true );
check( 'panel: ya no publica un borrador con vis distinto de pausado', false === strpos( $panel, "'post_status' => 'pausado' === \$vis ? 'draft' : 'publish'" ), true );

echo ( $fails ? "FALLAN {$fails} de {$n}\n" : "OK {$n}/{$n}\n" );
exit( $fails ? 1 : 0 );
