<?php
/**
 * palla-entrada-1712 (Ernesto 17-dic, diseños aprobados «entrar», «entrar-email», «crear-cuenta»):
 * entrar en Pa'llá también con email (o usuario) + contraseña y con Google, sin tocar la entrada por móvil + código.
 *
 * Una cuenta por mensajero, atada a SU móvil (1 a 1):
 *  - Crear cuenta = nombre + móvil + email + contraseña → código de 4 cifras por WhatsApp al móvil (el mismo de siempre,
 *    CVD_Palla_Entrar::codigo) → con el código bien se pone email y contraseña al MISMO usuario de WordPress que ya tiene
 *    ese móvil (CVD_Palla_Entrar::usuario). Nadie puede atarse a un móvil que no es suyo.
 *  - Marca en wp_usermeta: cvd_pv_movil (móvil comprobado) y cvd_pv_cuenta (fecha). Solo esas cuentas entran con
 *    contraseña aquí (un cliente o un administrador con contraseña de WordPress NO entra por esta puerta).
 *  - Google: cvd_pv_google_sub. Se ata solo si el email de Google (verificado) es el de una cuenta ya creada aquí.
 *
 * Google OAuth se activa con las constantes CVD_GOOGLE_CLIENT_ID / CVD_GOOGLE_CLIENT_SECRET (wp-config.php) o las
 * opciones cvd_google_client_id / cvd_google_client_secret. Sin ellas, el botón no sale y nada se rompe.
 * URI de redirección que hay que dar de alta en Google Cloud: rest_url( 'casa-viva/v1/palla/google/vuelta' ).
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Cuenta {
	private const NS          = 'casa-viva/v1';
	public const META_MOVIL   = 'cvd_pv_movil';
	public const META_CUENTA  = 'cvd_pv_cuenta';
	public const META_GOOGLE  = 'cvd_pv_google_sub';
	private const CLAVE_MIN   = 8;
	private const FALLOS_MAX  = 5;

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$pub = static fn(): bool => true;
		register_rest_route( self::NS, '/palla/entrar/clave', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'entrar_clave' ), 'permission_callback' => $pub ) );
		register_rest_route( self::NS, '/palla/cuenta/codigo', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'cuenta_codigo' ), 'permission_callback' => $pub ) );
		register_rest_route( self::NS, '/palla/cuenta/crear', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'cuenta_crear' ), 'permission_callback' => $pub ) );
		register_rest_route( self::NS, '/palla/google/inicio', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'google_inicio' ), 'permission_callback' => $pub ) );
		register_rest_route( self::NS, '/palla/google/vuelta', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'google_vuelta' ), 'permission_callback' => $pub ) );
		register_rest_route( self::NS, '/palla/google/estado', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'google_estado' ), 'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ) ) );
	}

	// ------------------------------------------------------------------ utilidades

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function ip(): string { return substr( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 45 ); }

	/** Cuentas que se gestionan desde el panel de WordPress: nunca se les pone contraseña ni se entra con ellas aquí. */
	public static function privilegiado( int $uid ): bool {
		return user_can( $uid, 'manage_options' ) || user_can( $uid, 'manage_woocommerce' ) || user_can( $uid, 'edit_others_posts' );
	}

	/** Valida los datos del formulario «Crea tu cuenta». '' = bien; si no, el texto para la persona. */
	public static function validar( string $nombre, string $tel, string $email, string $clave ): string {
		if ( mb_strlen( trim( $nombre ) ) < 2 ) { return 'Escribe tu nombre.'; }
		if ( '' === $tel ) { return 'Escribe tu móvil: 8 números, empieza por 5.'; }
		if ( ! is_email( $email ) ) { return 'Revisa el email.'; }
		if ( strlen( $clave ) < self::CLAVE_MIN ) { return 'La contraseña necesita 8 letras o números como mínimo.'; }
		return '';
	}

	/** ¿El email lo usa OTRA persona? */
	private static function email_de_otro( string $email, int $uid ): bool {
		$otro = email_exists( $email );
		return $otro && (int) $otro !== $uid;
	}

	private static function fallos_clave( string $quien ): string { return 'cvd_pv_clave_f_' . md5( strtolower( $quien ) . '|' . self::ip() ); }

	/** Usuario de una cuenta creada aquí, por email o nombre de usuario. 0 si no hay. */
	public static function usuario_de( string $login ): int {
		$login = trim( $login );
		if ( '' === $login ) { return 0; }
		$u = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		if ( ! $u && ! is_email( $login ) ) { // también vale el móvil escrito como usuario
			$tel = CVD_Triciclub::telefono( $login );
			$uid = '' !== $tel ? CVD_Palla_Entrar::usuario( $tel ) : 0;
			$u = $uid ? get_userdata( $uid ) : false;
		}
		if ( ! $u instanceof WP_User || ! get_user_meta( $u->ID, self::META_CUENTA, true ) ) { return 0; }
		return (int) $u->ID;
	}

	/** El móvil comprobado de la cuenta sigue siendo de esa persona (1 a 1): si no, no entra. */
	private static function sigue_atada( int $uid ): bool {
		$tel = (string) get_user_meta( $uid, self::META_MOVIL, true );
		return '' !== $tel && CVD_Palla_Entrar::usuario( $tel ) === $uid;
	}

	private static function dentro( int $uid ): array {
		return array( 'ok' => true, 'token' => CVD_Palla::token_for( $uid ), 'enlace' => CVD_Palla_Entrar::enlace( $uid ) );
	}

	// ------------------------------------------------------------------ email/usuario + contraseña

	/** POST palla/entrar/clave {usuario, clave} → {token, enlace} */
	public static function entrar_clave( WP_REST_Request $request ): WP_REST_Response {
		$login = trim( (string) $request->get_param( 'usuario' ) );
		$clave = (string) $request->get_param( 'clave' );
		if ( '' === $login || '' === $clave ) { return self::out( array( 'ok' => false, 'code' => 'vacio', 'message' => 'Escribe tu email y tu contraseña.' ), 400 ); }
		$k = self::fallos_clave( $login );
		$fallos = (int) get_transient( $k );
		if ( $fallos >= self::FALLOS_MAX ) { return self::out( array( 'ok' => false, 'code' => 'limit', 'message' => 'Demasiados intentos. Espera 15 minutos o entra con tu móvil.' ), 429 ); }
		$uid = self::usuario_de( $login );
		$u = $uid ? get_userdata( $uid ) : false;
		if ( ! $u || self::privilegiado( $uid ) || ! wp_check_password( $clave, $u->user_pass, $uid ) ) {
			set_transient( $k, $fallos + 1, 15 * MINUTE_IN_SECONDS );
			return self::out( array( 'ok' => false, 'code' => 'mal', 'message' => 'Email o contraseña mal. Prueba otra vez.' ), 400 );
		}
		if ( ! self::sigue_atada( $uid ) ) { return self::out( array( 'ok' => false, 'code' => 'movil', 'message' => 'Tu cuenta ya no está atada a tu móvil. Entra con tu móvil y el código.' ), 409 ); }
		delete_transient( $k );
		return self::out( self::dentro( $uid ) );
	}

	// ------------------------------------------------------------------ crear cuenta (atada al móvil)

	/** Quién sería el dueño de la cuenta, o la respuesta de error. */
	private static function dueno( WP_REST_Request $request, string $tel, string $email ) {
		$uid = CVD_Palla_Entrar::usuario( $tel );
		$chofer = 'chofer' === sanitize_key( (string) $request->get_param( 'app' ) );
		if ( ! $uid && ! $chofer ) { return self::out( array( 'ok' => false, 'code' => 'nuevo', 'message' => 'Ese móvil no está dado de alta como mensajero. Date de alta en la tienda o pide acceso al administrador.' ), 404 ); }
		if ( $uid && self::privilegiado( $uid ) ) { return self::out( array( 'ok' => false, 'code' => 'panel', 'message' => 'Esa cuenta se gestiona desde el panel. Entra con tu móvil y el código.' ), 409 ); }
		if ( self::email_de_otro( $email, $uid ) ) { return self::out( array( 'ok' => false, 'code' => 'email', 'message' => 'Ese email ya lo usa otra cuenta. Escribe otro.' ), 409 ); }
		return $uid;
	}

	/** POST palla/cuenta/codigo {nombre, telefono, email, clave, app?} → manda el código al móvil (mismo camino que «Envíame mi código»). */
	public static function cuenta_codigo( WP_REST_Request $request ): WP_REST_Response {
		$tel = CVD_Triciclub::telefono( (string) $request->get_param( 'telefono' ) );
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$err = self::validar( (string) $request->get_param( 'nombre' ), $tel, $email, (string) $request->get_param( 'clave' ) );
		if ( '' !== $err ) { return self::out( array( 'ok' => false, 'code' => 'datos', 'message' => $err ), 400 ); }
		$d = self::dueno( $request, $tel, $email );
		if ( $d instanceof WP_REST_Response ) { return $d; }
		$r = new WP_REST_Request( 'POST', '/' . self::NS . '/palla/entrar/codigo' );
		$r->set_param( 'telefono', $tel );
		$r->set_param( 'canal', (string) $request->get_param( 'canal' ) );
		$r->set_param( 'app', (string) $request->get_param( 'app' ) );
		// canal=email: el código solo sale si ese email ya es el de la cuenta de ese móvil. Si no, hay que verificar por WhatsApp/SMS.
		return CVD_Palla_Entrar::codigo_cuenta( $r, $email );
	}

	/** POST palla/cuenta/crear {nombre, telefono, email, clave, codigo, app?} → {token, enlace} */
	public static function cuenta_crear( WP_REST_Request $request ): WP_REST_Response {
		$tel = CVD_Triciclub::telefono( (string) $request->get_param( 'telefono' ) );
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$nombre = sanitize_text_field( (string) $request->get_param( 'nombre' ) );
		$clave = (string) $request->get_param( 'clave' );
		$err = self::validar( $nombre, $tel, $email, $clave );
		if ( '' !== $err ) { return self::out( array( 'ok' => false, 'code' => 'datos', 'message' => $err ), 400 ); }
		$d = self::dueno( $request, $tel, $email );
		if ( $d instanceof WP_REST_Response ) { return $d; }
		$uid = (int) $d;
		$e = CVD_Triciclub::comprobar_codigo( $tel, (string) $request->get_param( 'codigo' ) );
		if ( '' !== $e ) {
			$m = array( 'wrong' => 'Código mal. Mira otra vez el mensaje.', 'expired' => 'Ese código venció. Pide otro.', 'tries' => 'Demasiados intentos. Pide otro código.' );
			return self::out( array( 'ok' => false, 'code' => $e, 'message' => $m[ $e ] ?? 'Código mal.' ), 400 );
		}
		if ( ! $uid ) { // chofer nuevo de Pa'llá con el móvil ya comprobado: la misma cuenta que crea el bot por WhatsApp
			$c = CVD_Triciclub_Alta::cuenta( $tel );
			$uid = (int) ( $c['user_id'] ?? 0 );
			if ( ! $uid ) { return self::out( array( 'ok' => false, 'code' => 'cuenta', 'message' => 'No se pudo crear tu cuenta. Prueba otra vez.' ), 500 ); }
		}
		$u = get_userdata( $uid );
		$datos = array( 'ID' => $uid, 'user_email' => $email );
		if ( $u && ( '' === trim( (string) $u->display_name ) || preg_match( '/^[\d+\s]+$/', (string) $u->display_name ) ) ) { $datos['display_name'] = $nombre; }
		$r = wp_update_user( $datos );
		if ( is_wp_error( $r ) ) { return self::out( array( 'ok' => false, 'code' => 'cuenta', 'message' => 'No se pudo guardar tu cuenta. Prueba otra vez.' ), 500 ); }
		if ( '' === (string) get_user_meta( $uid, 'first_name', true ) ) { update_user_meta( $uid, 'first_name', $nombre ); }
		wp_set_password( $clave, $uid ); // solo la contraseña de WordPress; los enlaces de Pa'llá (firma con época) siguen valiendo
		update_user_meta( $uid, self::META_MOVIL, $tel );
		update_user_meta( $uid, self::META_CUENTA, time() );
		return self::out( self::dentro( $uid ) );
	}

	// ------------------------------------------------------------------ Google

	public static function google_id(): string {
		return defined( 'CVD_GOOGLE_CLIENT_ID' ) ? (string) CVD_GOOGLE_CLIENT_ID : (string) get_option( 'cvd_google_client_id', '' );
	}

	private static function google_secreto(): string {
		return defined( 'CVD_GOOGLE_CLIENT_SECRET' ) ? (string) CVD_GOOGLE_CLIENT_SECRET : (string) get_option( 'cvd_google_client_secret', '' );
	}

	public static function google_on(): bool { return '' !== self::google_id() && '' !== self::google_secreto(); }

	public static function google_vuelta_url(): string { return rest_url( self::NS . '/palla/google/vuelta' ); }

	private static function a_la_app( string $app, array $q = array(), string $hash = '' ): WP_REST_Response {
		$base = 'chofer' === $app ? home_url( '/palla/chofer/' ) : home_url( '/palla/' );
		$url = ( $q ? add_query_arg( array_map( 'rawurlencode', $q ), $base ) : $base ) . $hash;
		$r = new WP_REST_Response( null, 302 );
		$r->header( 'Location', $url );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Referrer-Policy', 'no-referrer' );
		return $r;
	}

	/** GET palla/google/inicio?app= → a Google. Sin credenciales, vuelve a la app con google=apagado. */
	public static function google_inicio( WP_REST_Request $request ): WP_REST_Response {
		$app = 'chofer' === sanitize_key( (string) $request->get_param( 'app' ) ) ? 'chofer' : 'palla';
		if ( ! self::google_on() ) { return self::a_la_app( $app, array( 'google' => 'apagado' ), '#entrar' ); }
		$state = wp_generate_password( 32, false, false );
		set_transient( 'cvd_pv_g_' . $state, $app, 10 * MINUTE_IN_SECONDS );
		$url = add_query_arg( array(
			'client_id'     => rawurlencode( self::google_id() ),
			'redirect_uri'  => rawurlencode( self::google_vuelta_url() ),
			'response_type' => 'code',
			'scope'         => rawurlencode( 'openid email profile' ),
			'state'         => $state,
			'prompt'        => 'select_account',
		), 'https://accounts.google.com/o/oauth2/v2/auth' );
		$r = new WP_REST_Response( null, 302 );
		$r->header( 'Location', $url );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** Lo que dice el id_token (recibido directo de Google por TLS: no hace falta comprobar la firma, OIDC §3.1.3.7). */
	public static function leer_id_token( string $jwt ): array {
		$p = explode( '.', $jwt );
		if ( 3 !== count( $p ) ) { return array(); }
		$j = json_decode( (string) base64_decode( strtr( $p[1], '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $p[1] ) % 4 ) % 4 ) ), true );
		return is_array( $j ) ? $j : array();
	}

	/** GET palla/google/vuelta?code&state → entra (#k=) o vuelve a la app con el motivo. */
	public static function google_vuelta( WP_REST_Request $request ): WP_REST_Response {
		$state = preg_replace( '/[^A-Za-z0-9]/', '', (string) $request->get_param( 'state' ) );
		$app = $state ? (string) get_transient( 'cvd_pv_g_' . $state ) : '';
		if ( '' === $app ) { return self::a_la_app( 'palla', array( 'google' => 'caducado' ), '#entrar' ); }
		delete_transient( 'cvd_pv_g_' . $state );
		$code = (string) $request->get_param( 'code' );
		if ( '' === $code || ! self::google_on() ) { return self::a_la_app( $app, array( 'google' => 'cancelado' ), '#entrar' ); }
		$res = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 15, 'body' => array(
			'code' => $code, 'client_id' => self::google_id(), 'client_secret' => self::google_secreto(),
			'redirect_uri' => self::google_vuelta_url(), 'grant_type' => 'authorization_code',
		) ) );
		$body = is_wp_error( $res ) ? array() : (array) json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$c = self::leer_id_token( (string) ( $body['id_token'] ?? '' ) );
		$ok = $c && ( $c['aud'] ?? '' ) === self::google_id() && in_array( $c['iss'] ?? '', array( 'https://accounts.google.com', 'accounts.google.com' ), true )
			&& (int) ( $c['exp'] ?? 0 ) > time() && ! empty( $c['email_verified'] ) && ! empty( $c['sub'] );
		if ( ! $ok ) { return self::a_la_app( $app, array( 'google' => 'error' ), '#entrar' ); }
		$sub = (string) $c['sub'];
		$email = sanitize_email( (string) ( $c['email'] ?? '' ) );
		$ids = get_users( array( 'meta_key' => self::META_GOOGLE, 'meta_value' => $sub, 'fields' => 'ID', 'number' => 1 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- solo al entrar.
		$uid = $ids ? (int) $ids[0] : 0;
		if ( ! $uid && $email ) {
			$u = get_user_by( 'email', $email );
			if ( $u && get_user_meta( $u->ID, self::META_CUENTA, true ) ) { $uid = (int) $u->ID; update_user_meta( $uid, self::META_GOOGLE, $sub ); }
		}
		if ( ! $uid ) { return self::a_la_app( $app, array( 'google' => 'nuevo', 'email' => $email ), '#crear-cuenta' ); }
		if ( self::privilegiado( $uid ) || ! self::sigue_atada( $uid ) ) { return self::a_la_app( $app, array( 'google' => 'movil' ), '#entrar' ); }
		return self::a_la_app( $app, array(), '#k=' . CVD_Palla::token_for( $uid ) );
	}

	/** GET palla/google/estado (admin): qué falta para encender «Continuar con Google». */
	public static function google_estado(): WP_REST_Response {
		return self::out( array( 'ok' => true, 'activo' => self::google_on(), 'client_id' => '' !== self::google_id(), 'secreto' => '' !== self::google_secreto(), 'redirect_uri' => self::google_vuelta_url(), 'origen' => home_url() ) );
	}
}
