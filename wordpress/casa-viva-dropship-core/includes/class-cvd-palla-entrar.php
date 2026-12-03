<?php
/**
 * 3.14.178 (Ernesto 3-dic, auditoría de usabilidad): entrar a Pa'llá SIN pedir el enlace a mano.
 * El mensajero (Casa Viva) o el chofer (Pa'llá transporte) escribe su móvil en la app → le llega un código de 4 cifras
 * (WhatsApp por la cola del bot; SMS si lo pide) → lo escribe y entra. El mismo token de 30 días que el enlace personal.
 * Antes: escribir «Pa'llá» al WhatsApp, esperar al bot, tocar el enlace (y si el móvil ES el del bot, no llegaba nunca).
 * Administración: GET palla/entrar/enlace?telefono=… (solo admin) da el enlace para abrirlo o enseñarlo como QR.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Entrar {
	private const NS = 'casa-viva/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route( self::NS, '/palla/entrar/codigo', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'codigo' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/palla/entrar', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'entrar' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/palla/entrar/enlace', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'enlace_admin' ), 'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) );
	}

	/** Usuario (mensajero aprobado de Casa Viva o chofer de Pa'llá) con ese móvil, o 0. */
	public static function usuario( string $telefono ): int {
		$tel = CVD_Triciclub::telefono( $telefono );
		if ( '' === $tel ) { return 0; }
		$m = class_exists( 'CVD_Bot_Bridge' ) ? CVD_Bot_Bridge::messenger_by_phone( $tel ) : null;
		if ( $m ) { return (int) $m->ID; }
		$ids = get_users( array( 'meta_key' => 'cvd_tc_telefono', 'meta_value' => $tel, 'fields' => 'ID', 'number' => 1 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- solo al entrar.
		return $ids ? (int) $ids[0] : 0;
	}

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function ip(): string { return substr( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 45 ); }

	/** POST palla/entrar/codigo {telefono, canal: whatsapp|sms} */
	public static function codigo( WP_REST_Request $request ): WP_REST_Response {
		$tel = CVD_Triciclub::telefono( (string) $request->get_param( 'telefono' ) );
		if ( '' === $tel ) { return self::out( array( 'ok' => false, 'code' => 'phone', 'message' => 'Escribe tu móvil: 8 números, empieza por 5.' ), 400 ); }
		if ( ! self::usuario( $tel ) ) {
			return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta todavía.' ), 404 );
		}
		$canal = 'sms' === sanitize_key( (string) $request->get_param( 'canal' ) ) ? 'sms' : 'whatsapp';
		$err = CVD_Triciclub::pedir_codigo( $tel, self::ip(), 4, $canal, 'pv' );
		if ( 'limit' === $err ) { return self::out( array( 'ok' => false, 'code' => 'limit', 'message' => 'Ya pediste 3 códigos. Espera una hora o llama a Casa Viva.' ), 429 ); }
		if ( '' !== $err ) { return self::out( array( 'ok' => false, 'code' => $err, 'message' => 'Revisa el número.' ), 400 ); }
		return self::out( array( 'ok' => true, 'canal' => $canal ) );
	}

	/** POST palla/entrar {telefono, codigo} → {token, enlace} */
	public static function entrar( WP_REST_Request $request ): WP_REST_Response {
		$tel = CVD_Triciclub::telefono( (string) $request->get_param( 'telefono' ) );
		$uid = self::usuario( $tel );
		if ( ! $uid ) { return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta todavía.' ), 404 ); }
		$err = CVD_Triciclub::comprobar_codigo( $tel, (string) $request->get_param( 'codigo' ) );
		if ( '' !== $err ) {
			$m = array( 'wrong' => 'Código mal. Mira otra vez el mensaje.', 'expired' => 'Ese código venció. Pide otro.', 'tries' => 'Demasiados intentos. Pide otro código.' );
			return self::out( array( 'ok' => false, 'code' => $err, 'message' => $m[ $err ] ?? 'Código mal.' ), 400 );
		}
		return self::out( array( 'ok' => true, 'token' => CVD_Palla::token_for( $uid ), 'enlace' => CVD_Palla::link_for( $uid ) ) );
	}

	/** GET palla/entrar/enlace?telefono=… (admin): el enlace personal para abrirlo en su móvil o enseñarlo como QR. */
	public static function enlace_admin( WP_REST_Request $request ): WP_REST_Response {
		$uid = self::usuario( (string) $request->get_param( 'telefono' ) );
		if ( ! $uid ) { return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta.' ), 404 ); }
		$u = get_userdata( $uid );
		return self::out( array( 'ok' => true, 'id' => $uid, 'nombre' => $u ? $u->display_name : '', 'enlace' => CVD_Palla::link_for( $uid ) ) );
	}
}
