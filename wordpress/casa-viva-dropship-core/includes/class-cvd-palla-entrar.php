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
		add_action( 'parse_request', array( __CLASS__, 'panel_route' ), 0 );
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

	/** ¿Hay una pasarela de SMS viva? Solo si preguntó por la cola en los últimos 10 minutos. */
	public static function sms_activo(): bool {
		return ( time() - (int) get_option( 'cvd_pv_sms_visto', 0 ) ) < 10 * MINUTE_IN_SECONDS;
	}

	/** El enlace de entrada según quién sea: chofer de Pa'llá transporte → /palla/chofer/, mensajero → /palla/. */
	public static function enlace( int $uid ): string {
		$u = get_userdata( $uid );
		$chofer = $u && in_array( CVD_Triciclub_Alta::ROL, (array) $u->roles, true ) && ! in_array( 'cvd_messenger', (array) $u->roles, true );
		return $chofer ? home_url( '/palla/chofer/' ) . '#k=' . CVD_Palla::token_for( $uid ) : CVD_Palla::link_for( $uid );
	}

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function ip(): string { return substr( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 45 ); }

	// ------------------------------------------------------------------ palla-codigo-correo-1712 (Ernesto 17-dic): código al correo

	/** ¿Es un correo de verdad, al que se puede mandar algo? No los internos sintéticos (@gestoras.casaviva.company, @tienda.casaviva.company…). */
	public static function email_real( string $email ): bool {
		$email = trim( $email );
		if ( '' === $email || ! is_email( $email ) ) { return false; }
		$dom = strtolower( substr( strrchr( $email, '@' ), 1 ) );
		if ( 'casaviva.company' === $dom || str_ends_with( $dom, '.casaviva.company' ) ) { return false; }
		return ! in_array( $dom, array( 'example.com', 'example.org', 'localhost', 'invalid', 'noemail.local' ), true );
	}

	/** Correo real guardado del usuario, o ''. */
	public static function email_real_de( int $uid ): string {
		$u = $uid ? get_userdata( $uid ) : false;
		$e = $u ? trim( (string) $u->user_email ) : '';
		return self::email_real( $e ) ? $e : '';
	}

	/**
	 * Destino del código al correo en «Crea tu cuenta».
	 * Solo el email real ya guardado de ese mensajero/chofer, y solo si coincide con el que escribió.
	 * Un email arbitrario del request no recibe el código: así no se puede verificar un móvil ajeno.
	 */
	public static function email_para_codigo_cuenta( int $uid, string $email_pedido ): string {
		$guardado = self::email_real_de( $uid );
		if ( '' === $guardado ) { return ''; }
		$pedido = strtolower( trim( $email_pedido ) );
		return ( '' !== $pedido && strtolower( $guardado ) === $pedido ) ? $guardado : '';
	}

	/** «r***@gmail.com» */
	public static function email_oculto( string $email ): string {
		$at = strpos( $email, '@' );
		return false === $at ? '' : mb_substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}

	/**
	 * Crea un código de 4 cifras (canal «email»: ni la cola de WhatsApp ni la de SMS lo mandan), válido 30 min,
	 * con el mismo codigo_hash que CVD_Triciclub::comprobar_codigo y el mismo límite de 3 códigos por hora.
	 * Devuelve el código (solo para mandarlo por correo, nunca en la respuesta ni en logs) o 'limit'.
	 */
	private static function crear_codigo_email( string $tel, string $ip ): string {
		global $wpdb;
		$t = CVD_Triciclub_Db::t( 'codigos' );
		$hace1h = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$por_tel = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE telefono=%s AND created_at>%s AND app<>'pva'", $tel, $hace1h ) );
		$por_ip = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE ip=%s AND created_at>%s AND app<>'pva'", $ip, $hace1h ) );
		if ( $por_tel >= 3 || $por_ip >= 100 ) { return 'limit'; }
		$codigo = str_pad( (string) random_int( 0, 9999 ), 4, '0', STR_PAD_LEFT );
		$now = CVD_Triciclub_Db::now();
		$wpdb->insert( $t, array(
			'telefono'    => $tel,
			'codigo'      => '', // no hace falta guardarlo en claro: lo manda el correo, no una cola
			'codigo_hash' => hash_hmac( 'sha256', $tel . '|' . $codigo, wp_salt( 'auth' ) . '|cvd-tc' ),
			'canal'       => 'email',
			'app'         => 'pv',
			'ip'          => substr( $ip, 0, 45 ),
			'enviado_at'  => $now,
			'vence_at'    => gmdate( 'Y-m-d H:i:s', time() + 30 * MINUTE_IN_SECONDS ),
			'created_at'  => $now,
		) );
		return $wpdb->insert_id ? $codigo : 'limit';
	}

	/** Manda el código al correo. Devuelve lo que devuelve wp_mail(). Nunca escribe el código en logs. */
	public static function mandar_codigo_email( string $email, string $codigo ): bool {
		$asunto = 'Tu código para entrar en Pa\'llá';
		$cuerpo = "Hola,\n\nTu código para entrar en Pa'llá es:\n\n    " . $codigo . "\n\nVale 30 minutos. Escríbelo en la app, en la pantalla del código.\n\nSi no lo pediste tú, no hagas nada y no se lo des a nadie.\n\nCasa Viva · Pa'llá";
		$cab = array( 'Content-Type: text/plain; charset=UTF-8', 'From: Casa Viva · Pa\'llá <' . self::remitente() . '>' );
		return (bool) wp_mail( $email, $asunto, $cuerpo, $cab );
	}

	private static function remitente(): string {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = preg_replace( '/^www\./', '', $host );
		return 'no-reply@' . ( $host ?: 'casaviva.company' );
	}

	/** POST palla/entrar/codigo {telefono, canal: whatsapp|sms|email}. $email_cuenta: solo lo pasa «Crea tu cuenta» (ya validado). */
	public static function codigo( WP_REST_Request $request ): WP_REST_Response {
		return self::codigo_canal( $request, '' );
	}

	/** Desde «Crea tu cuenta»: el código al correo solo sale si ese email ya es el registrado de ese móvil. */
	public static function codigo_cuenta( WP_REST_Request $request, string $email_cuenta ): WP_REST_Response {
		return self::codigo_canal( $request, $email_cuenta );
	}

	private static function codigo_canal( WP_REST_Request $request, string $email_cuenta ): WP_REST_Response {
		$tel = CVD_Triciclub::telefono( (string) $request->get_param( 'telefono' ) );
		if ( '' === $tel ) { return self::out( array( 'ok' => false, 'code' => 'phone', 'message' => 'Escribe tu móvil: 8 números, empieza por 5.' ), 400 ); }
		// 3.14.179 (Ernesto 3-dic, app Chofer): un chofer nuevo entra igual que por WhatsApp (allí el bot le crea la cuenta);
		// aquí la cuenta se crea solo después de comprobar el código, o sea, de probar que el móvil es suyo.
		$uid = self::usuario( $tel );
		if ( ! $uid && ! self::es_chofer_app( $request ) ) {
			return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta como mensajero. Date de alta en la tienda o pide acceso al administrador.' ), 404 );
		}
		// El código al correo solo va al email real ya registrado de ese móvil. En «Crea tu cuenta» el email del request
		// tiene que coincidir con ese registro; si aún no hay correo, el alta se verifica por WhatsApp/SMS al móvil.
		$destino = '' !== $email_cuenta ? self::email_para_codigo_cuenta( $uid, $email_cuenta ) : self::email_real_de( $uid );
		$disp = '' !== $destino;
		$pedido = sanitize_key( (string) $request->get_param( 'canal' ) );

		if ( 'email' === $pedido ) {
			if ( ! $disp ) {
				$msg = '' !== $email_cuenta
					? 'El código al correo solo se manda al email ya registrado de ese móvil. Pídelo por WhatsApp para verificar que el móvil es tuyo.'
					: 'Tu cuenta no tiene un correo real guardado. Pídele el código a la tienda o entra con Google.';
				return self::out( array( 'ok' => false, 'code' => 'sin_email', 'email_disponible' => false, 'sms' => self::sms_activo(), 'message' => $msg ), 409 );
			}
			$codigo = self::crear_codigo_email( $tel, self::ip() );
			if ( 'limit' === $codigo ) { return self::out( array( 'ok' => false, 'code' => 'limit', 'email_disponible' => true, 'message' => 'Ya pediste 3 códigos. Espera una hora o pídeselo en la tienda.' ), 429 ); }
			if ( ! self::mandar_codigo_email( $destino, $codigo ) ) {
				return self::out( array( 'ok' => false, 'code' => 'correo', 'email_disponible' => true, 'message' => 'No se pudo mandar el correo ahora. Pídele el código a la tienda.' ), 502 );
			}
			return self::out( array( 'ok' => true, 'canal' => 'email', 'sms' => self::sms_activo(), 'email_disponible' => true, 'email' => self::email_oculto( $destino ) ) );
		}

		// 3.14.178: el bot no puede escribirse a su propio número: nada de esperar un código que no va a llegar.
		// palla-codigo-correo-1712: ahora puede pedirlo al correo (arriba) o en la tienda.
		if ( CVD_Palla::es_movil_del_bot( $tel ) && ! self::sms_activo() ) {
			$msg = $disp
				? 'Este móvil es el del bot de Casa Viva: el código no te puede llegar por WhatsApp. Toca «Mándamelo al correo» o pídeselo en la tienda.'
				: 'Este móvil es el del bot de Casa Viva: el código no te puede llegar por WhatsApp. Pídeselo en la tienda: te lo dan en persona.';
			return self::out( array( 'ok' => false, 'code' => 'admin', 'email_disponible' => $disp, 'sms' => false, 'message' => $msg ), 409 );
		}
		$canal = 'sms' === $pedido ? 'sms' : 'whatsapp';
		if ( 'sms' === $canal && ! self::sms_activo() ) {
			return self::out( array( 'ok' => false, 'code' => 'sin_sms', 'email_disponible' => $disp, 'message' => $disp ? 'Ahora mismo no mandamos SMS. Toca «Mándamelo al correo» o pídeselo en la tienda.' : 'Ahora mismo no mandamos SMS. Pídele el código en la tienda.' ), 409 );
		}
		if ( CVD_Palla::es_movil_del_bot( $tel ) ) { $canal = 'sms'; }
		$err = CVD_Triciclub::pedir_codigo( $tel, self::ip(), 4, $canal, 'pv' );
		if ( 'limit' === $err ) { return self::out( array( 'ok' => false, 'code' => 'limit', 'email_disponible' => $disp, 'message' => 'Ya pediste 3 códigos. Espera una hora o llama a Casa Viva.' ), 429 ); }
		if ( '' !== $err ) { return self::out( array( 'ok' => false, 'code' => $err, 'message' => 'Revisa el número.' ), 400 ); }
		return self::out( array( 'ok' => true, 'canal' => $canal, 'sms' => self::sms_activo(), 'email_disponible' => $disp ) );
	}

	/** POST palla/entrar {telefono, codigo} → {token, enlace} */
	public static function entrar( WP_REST_Request $request ): WP_REST_Response {
		$tel = CVD_Triciclub::telefono( (string) $request->get_param( 'telefono' ) );
		$uid = self::usuario( $tel );
		if ( ! $uid && ! self::es_chofer_app( $request ) ) { return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta como mensajero.' ), 404 ); }
		$err = CVD_Triciclub::comprobar_codigo( $tel, (string) $request->get_param( 'codigo' ) );
		if ( '' !== $err ) {
			$m = array( 'wrong' => 'Código mal. Mira otra vez el mensaje.', 'expired' => 'Ese código venció. Pide otro.', 'tries' => 'Demasiados intentos. Pide otro código.' );
			return self::out( array( 'ok' => false, 'code' => $err, 'message' => $m[ $err ] ?? 'Código mal.' ), 400 );
		}
		if ( ! $uid ) { // chofer nuevo con el móvil ya comprobado: la misma cuenta que crea el bot por WhatsApp
			$c = CVD_Triciclub_Alta::cuenta( $tel );
			$uid = (int) ( $c['user_id'] ?? 0 );
			if ( ! $uid ) { return self::out( array( 'ok' => false, 'code' => 'cuenta', 'message' => 'No se pudo crear tu cuenta. Prueba otra vez.' ), 500 ); }
		}
		return self::out( array( 'ok' => true, 'token' => CVD_Palla::token_for( $uid ), 'enlace' => self::enlace( $uid ) ) );
	}

	/** La petición viene de la pantalla de entrada de Pa'llá Chofer (app o web /palla/chofer/). */
	private static function es_chofer_app( WP_REST_Request $request ): bool {
		return 'chofer' === sanitize_key( (string) $request->get_param( 'app' ) );
	}

	/** GET palla/entrar/enlace?telefono=… (admin): el enlace personal para abrirlo en su móvil o enseñarlo como QR. */
	public static function enlace_admin( WP_REST_Request $request ): WP_REST_Response {
		$uid = self::usuario( (string) $request->get_param( 'telefono' ) );
		if ( ! $uid ) { return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta.' ), 404 ); }
		$u = get_userdata( $uid );
		return self::out( array( 'ok' => true, 'id' => $uid, 'nombre' => $u ? $u->display_name : '', 'enlace' => self::enlace( $uid ) ) );
	}
	// ------------------------------------------------------------------ Panel /palla/admin/entrar

	private const NONCE = 'cvd_palla_entrar_panel';

	public static function panel_route(): void {
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === strpos( $path, $base ) ) { $path = substr( $path, strlen( $base ) ); }
		if ( '/palla/admin/entrar' !== rtrim( $path, '/' ) ) { return; }
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá entrar: panel' );
		nocache_headers();
		if ( ! CVD_Triciclub_Alta::puede_panel() ) { wp_safe_redirect( wp_login_url( home_url( '/palla/admin/entrar/' ) ) ); exit; }
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$dado = null;
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && check_admin_referer( self::NONCE ) ) { $dado = self::dar_acceso( absint( $_POST['id'] ?? 0 ) ); }
		echo self::html( $dado, sanitize_text_field( wp_unslash( (string) ( $_GET['q'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado con esc_* abajo.
		exit;
	}

	/** Móvil (normalizado) de un usuario mensajero o chofer; '' si no tiene. */
	public static function movil_de( WP_User $u ): string {
		$tc = (string) get_user_meta( $u->ID, 'cvd_tc_telefono', true );
		if ( '' !== $tc ) { return CVD_Triciclub::telefono( $tc ); }
		return CVD_Triciclub::telefono( (string) ( get_user_meta( $u->ID, '_cvd_whatsapp', true ) ?: get_user_meta( $u->ID, 'billing_phone', true ) ) );
	}

	/** Código de 4 cifras de 30 min (canal «panel»: ninguna cola lo manda) + enlace; para dárselo en persona. */
	public static function dar_acceso( int $uid ): ?array {
		global $wpdb;
		$u = $uid ? get_userdata( $uid ) : false;
		if ( ! $u ) { return null; }
		$tel = self::movil_de( $u );
		if ( '' === $tel || self::usuario( $tel ) !== $uid ) { return array( 'error' => 'Esa persona no tiene un móvil válido guardado, o no está aprobada.', 'nombre' => $u->display_name ); }
		$codigo = str_pad( (string) random_int( 0, 9999 ), 4, '0', STR_PAD_LEFT );
		$wpdb->insert( CVD_Triciclub_Db::t( 'codigos' ), array(
			'telefono' => $tel, 'codigo' => $codigo, 'codigo_hash' => hash_hmac( 'sha256', $tel . '|' . $codigo, wp_salt( 'auth' ) . '|cvd-tc' ),
			'canal' => 'panel', 'app' => 'pv', 'ip' => '', 'enviado_at' => CVD_Triciclub_Db::now(),
			'vence_at' => gmdate( 'Y-m-d H:i:s', time() + 30 * MINUTE_IN_SECONDS ), 'created_at' => CVD_Triciclub_Db::now(),
		) );
		return array( 'nombre' => $u->display_name, 'tel' => $tel, 'codigo' => $codigo, 'enlace' => self::enlace( $uid ) );
	}

	/** @return array<int,array{id:int,nombre:string,tel:string,tipo:string}> */
	public static function gente( string $q ): array {
		$out = array();
		foreach ( get_users( array( 'role__in' => array( 'cvd_messenger', CVD_Triciclub_Alta::ROL ), 'number' => 400 ) ) as $u ) {
			$mens = in_array( 'cvd_messenger', (array) $u->roles, true );
			if ( $mens && 'approved' !== CVD_Registration::status_for( $u, 'mensajero' ) ) { continue; }
			$tel = self::movil_de( $u );
			if ( '' !== $q && false === stripos( $u->display_name . ' ' . $tel, $q ) ) { continue; }
			$out[] = array( 'id' => (int) $u->ID, 'nombre' => $u->display_name, 'tel' => $tel, 'tipo' => $mens ? 'Mensajero' : 'Chofer' );
		}
		usort( $out, static fn( array $a, array $b ): int => strcasecmp( $a['nombre'], $b['nombre'] ) );
		return array_slice( $out, 0, 60 );
	}

	private static function html( ?array $dado, string $q ): string {
		$n = wp_nonce_field( self::NONCE, '_wpnonce', true, false );
		$h = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pa\'llá · dar acceso</title><style>body{font:16px system-ui,sans-serif;margin:0;background:#f6f6f4;color:#111}main{max-width:560px;margin:0 auto;padding:16px}h1{font-size:22px}.c{background:#fff;border-radius:12px;padding:14px;margin:10px 0;box-shadow:0 1px 3px #0002}.k{font-size:56px;font-weight:800;letter-spacing:12px;text-align:center}button,input[type=search]{font:inherit;padding:10px 14px;border-radius:10px;border:1px solid #bbb}button{background:#ffc21a;border:0;font-weight:700}small{color:#555}.f{display:flex;justify-content:space-between;align-items:center;gap:8px}canvas{display:block;margin:8px auto}.e{color:#b00020}</style></head><body><main><h1>Pa\'llá · dar acceso en persona</h1>';
		$h .= '<form method="get"><input type="search" name="q" placeholder="Nombre o móvil" value="' . esc_attr( $q ) . '" style="width:70%"> <button>Buscar</button></form>';
		$h .= '<p><small>SMS: ' . ( self::sms_activo() ? 'pasarela activa' : 'sin pasarela (el código solo sale por WhatsApp o aquí)' ) . '. Enseña el QR con la cámara del móvil de la persona, o dile los 4 números.</small></p>';
		if ( $dado ) {
			if ( isset( $dado['error'] ) ) { $h .= '<div class="c e">' . esc_html( $dado['nombre'] . ': ' . $dado['error'] ) . '</div>'; }
			else {
				$h .= '<div class="c"><b>' . esc_html( $dado['nombre'] ) . '</b> · +' . esc_html( $dado['tel'] ) . '<div class="k">' . esc_html( $dado['codigo'] ) . '</div><small>Código válido 30 minutos. Se escribe en la app junto al móvil.</small>'
					. '<canvas id="qr" data-t="' . esc_attr( $dado['enlace'] ) . '"></canvas><small>El QR abre la app y entra directo (vale 30 días). No lo compartas por foto.</small></div>'
					. '<script src="' . esc_url( CVD_URL . 'assets/qr-code.js?v=' . CVD_VERSION ) . '"></script><script>var c=document.getElementById("qr");if(window.CVQRCode){window.CVQRCode.toCanvas(c,c.dataset.t,{width:240,margin:1});}</script>';
			}
		}
		foreach ( self::gente( $q ) as $g ) {
			$h .= '<form method="post" class="c f">' . $n . '<span><b>' . esc_html( $g['nombre'] ) . '</b><br><small>' . esc_html( $g['tipo'] ) . ' · ' . ( '' !== $g['tel'] ? '+' . esc_html( $g['tel'] ) : 'sin móvil' ) . '</small></span><input type="hidden" name="id" value="' . (int) $g['id'] . '"><button' . ( '' === $g['tel'] ? ' disabled' : '' ) . '>QR + código</button></form>';
		}
		return $h . '</main></body></html>';
	}
}
