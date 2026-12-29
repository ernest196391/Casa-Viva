<?php
/**
 * Panel de administrador de Pa'llá (/palla/admin).
 * v1 funcional (18-dic-2026): En vivo · Choferes · Caja · Tarifas + avisos Push y WhatsApp.
 * Seguridad: requiere usuario autenticado con manage_options (y X-WP-Nonce en REST).
 * palla-admin-login-1812: acceso propio dentro de /palla/admin (sin wp-login.php) y acceso tambien para el usuario de Pa'lla de Ernesto (161).
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Admin {
	public const REV = 'admin-efectivo-1812';
	private const OPEN_ORDER_STATUSES = array( 'pending', 'on-hold', 'processing' );
	private const CLOSED_DELIVERY_STATUSES = array( 'delivered', 'closed', 'cash_returned', 'cancelled', 'failed', 'returned' );

	/** Usuario de Pa'lla de Ernesto (cuenta de mensajero) autorizado a abrir el panel. */
	private const OWNER_USER_ID = 161;
	private const LOGIN_NONCE   = 'cvd_palla_admin_login';
	private const LOGOUT_NONCE  = 'cvd_palla_admin_logout';
	private const MAX_FAILS     = 8;

	public static function register(): void {
		// Prioridad -10: el panel viejo CVD_Pv_Panel (prioridad 0) tambien atiende /palla/admin y mandaba a wp-login.php.
		add_action( 'parse_request', array( __CLASS__, 'route' ), -10 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 999, 3 );
	}

	/** Si desde wp-login.php se pidio volver a /palla/admin, se respeta (no se desvia a operaciones). */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! self::user_can_admin( $user ) ) {
			return $redirect_to;
		}
		foreach ( array( (string) $requested, (string) $redirect_to ) as $cand ) {
			if ( '' === $cand ) { continue; }
			$safe = wp_validate_redirect( $cand, '' );
			if ( '' === $safe ) { continue; }
			$path = rtrim( (string) wp_parse_url( $safe, PHP_URL_PATH ), '/' );
			if ( '/palla/admin' === $path ) {
				return home_url( '/palla/admin/' );
			}
		}
		return $redirect_to;
	}

	private static function user_can_admin( WP_User $user ): bool {
		if ( ! $user->exists() ) { return false; }
		return user_can( $user, 'manage_options' ) || self::OWNER_USER_ID === (int) $user->ID;
	}

	// ------------------------------------------------------------------ Permisos

	public static function can_admin(): bool {
		if ( ! is_user_logged_in() ) { return false; }
		$user = wp_get_current_user();
		return $user instanceof WP_User && self::user_can_admin( $user );
	}

	private static function panel_url(): string {
		return home_url( '/palla/admin/' );
	}

	private static function logout_url(): string {
		return add_query_arg(
			array( 'palla_admin_salir' => '1', '_wpnonce' => wp_create_nonce( self::LOGOUT_NONCE ) ),
			self::panel_url()
		);
	}

	private static function fail_key(): string {
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		return 'cvd_pa_login_' . md5( $ip );
	}

	// ------------------------------------------------------------------ Ruta /palla/admin

	public static function route(): void {
		$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = rtrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		if ( '/palla/admin' !== $path ) {
			return;
		}
		self::nocache();
		$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );

		// Salir / Cambiar de cuenta.
		if ( isset( $_GET['palla_admin_salir'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( wp_verify_nonce( $nonce, self::LOGOUT_NONCE ) && is_user_logged_in() ) {
				wp_logout();
			}
			wp_safe_redirect( self::panel_url(), 303 );
			exit;
		}

		// Envio del formulario propio de acceso.
		if ( 'POST' === $method && isset( $_POST['palla_admin_login'] ) ) {
			self::handle_login();
			exit;
		}

		if ( ! is_user_logged_in() ) {
			self::render_login( 200, '' );
			exit;
		}
		if ( ! self::can_admin() ) {
			self::render_login( 403, 'sin_permiso' );
			exit;
		}
		self::render_app();
		exit;
	}

	private static function handle_login(): void {
		if ( is_user_logged_in() && self::can_admin() ) {
			wp_safe_redirect( self::panel_url(), 303 );
			exit;
		}
		$nonce = isset( $_POST['_cvnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_cvnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::LOGIN_NONCE ) ) {
			self::render_login( 403, 'caducado' );
			return;
		}
		$key   = self::fail_key();
		$fails = (int) get_transient( $key );
		if ( $fails >= self::MAX_FAILS ) {
			self::render_login( 429, 'bloqueado' );
			return;
		}
		$login = isset( $_POST['log'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['log'] ) ) ) : '';
		$pass  = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $login || '' === $pass ) {
			self::render_login( 401, 'vacio', $login );
			return;
		}
		if ( is_user_logged_in() ) {
			wp_logout(); // otra cuenta sin permiso: se cambia por la que entra ahora.
		}
		$user = wp_signon( array( 'user_login' => $login, 'user_password' => $pass, 'remember' => true ), is_ssl() );
		if ( is_wp_error( $user ) || ! $user instanceof WP_User ) {
			set_transient( $key, $fails + 1, 15 * MINUTE_IN_SECONDS );
			self::render_login( 401, 'incorrecto', $login );
			return;
		}
		if ( ! self::user_can_admin( $user ) ) {
			wp_clear_auth_cookie();
			wp_set_current_user( 0 );
			self::render_login( 403, 'sin_permiso_login', $login );
			return;
		}
		delete_transient( $key );
		wp_set_current_user( $user->ID );
		wp_safe_redirect( self::panel_url(), 303 );
	}

	private static function nocache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'palla-admin' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, private' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	private static function asset( string $file ): string {
		$base = defined( 'CVD_URL' ) ? CVD_URL . 'assets/palla/' : plugins_url( 'assets/palla/', dirname( __FILE__ ) );
		return $base . $file . '?v=' . rawurlencode( self::REV );
	}

	private static function render_login( int $code, string $estado, string $login = '' ): void {
		status_header( $code );
		header( 'Content-Type: text/html; charset=utf-8' );
		$tokens = esc_url( self::asset( 'tokens.css' ) );
		$font   = esc_url( self::asset( 'fonts/Figtree-var-latin.woff2' ) );
		$icon   = esc_url( self::asset( 'icon-192.png' ) );
		$msgs   = array(
			'incorrecto'       => 'El correo o la contraseña no coinciden. Revísalos e inténtalo otra vez.',
			'vacio'            => 'Escribe tu correo (o usuario) y tu contraseña.',
			'caducado'         => 'La página estuvo abierta mucho tiempo. Vuelve a escribir tus datos.',
			'bloqueado'        => 'Demasiados intentos fallidos. Espera 15 minutos y vuelve a probar.',
			'sin_permiso'      => 'Esta cuenta no tiene permiso para abrir el panel de Pa\'llá. Cambia de cuenta para entrar.',
			'sin_permiso_login' => 'Esa cuenta no tiene permiso para abrir el panel de Pa\'llá.',
		);
		$msg      = $msgs[ $estado ] ?? '';
		$sin_perm = 'sin_permiso' === $estado;
		$actual   = $sin_perm ? wp_get_current_user() : null;
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
			. '<meta name="theme-color" content="#F6F1E6">'
			. '<meta name="robots" content="noindex,nofollow">'
			. '<title>Pa\'llá · Acceso al panel</title>'
			. '<link rel="icon" href="' . $icon . '">'
			. '<link rel="preload" href="' . $font . '" as="font" type="font/woff2" crossorigin>'
			. '<link rel="stylesheet" href="' . $tokens . '">'
			. '<style>'
			. '@font-face{font-family:"Figtree";src:url("' . $font . '") format("woff2");font-weight:300 900;font-display:swap}'
			. '*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:grid;place-items:center;padding:calc(24px + env(safe-area-inset-top,0px)) 20px calc(24px + env(safe-area-inset-bottom,0px));background:var(--cv-crema);color:var(--cv-asfalto);font-family:var(--cv-fuente)}'
			. '.gate{width:100%;max-width:380px;background:var(--cv-blanco);border:1px solid var(--cv-separador);border-radius:20px;padding:28px 22px}'
			. '.gate-badge{display:inline-block;padding:4px 12px;border-radius:999px;background:var(--cv-amarillo);color:var(--cv-asfalto);font-weight:700;font-size:13px;margin-bottom:14px}'
			. '.gate h1{margin:0 0 6px;font-size:24px;line-height:30px;font-weight:600}'
			. '.gate .sub{margin:0 0 20px;color:var(--cv-gris);font-size:15px;line-height:22px}'
			. '.gate label{display:block;font-size:14px;font-weight:600;margin:0 0 6px}'
			. '.gate input[type=text],.gate input[type=password]{width:100%;height:48px;border:1px solid var(--cv-separador);border-radius:12px;padding:0 14px;font:inherit;font-size:16px;background:var(--cv-blanco);color:var(--cv-asfalto);margin:0 0 14px}'
			. '.gate input:focus{outline:2px solid var(--cv-asfalto);outline-offset:1px}'
			. '.gate button,.gate a.btn{display:flex;align-items:center;justify-content:center;width:100%;height:48px;border:0;border-radius:999px;background:var(--cv-asfalto);color:var(--cv-blanco);text-decoration:none;font:inherit;font-weight:600;font-size:16px;cursor:pointer;margin-top:4px}'
			. '.gate button:active,.gate a.btn:active{transform:scale(0.99)}'
			. '.gate .err{margin:0 0 16px;padding:10px 12px;border-radius:12px;background:#FBEAEA;color:#8A1C1C;font-size:14px;line-height:20px}'
			. '.gate .quien{margin:0 0 16px;font-size:14px;color:var(--cv-gris)}'
			. '</style></head><body><main class="gate">'
			. '<span class="gate-badge">Pa\'llá · Admin</span>'
			. '<h1>' . ( $sin_perm ? 'Sin permiso' : 'Panel de Pa\'llá' ) . '</h1>';
		if ( $sin_perm ) {
			echo '<p class="sub">' . esc_html( $msg ) . '</p>';
			if ( $actual instanceof WP_User && $actual->exists() ) {
				echo '<p class="quien">Ahora mismo estás dentro como <b>' . esc_html( $actual->display_name ) . '</b>.</p>';
			}
			echo '<a class="btn" href="' . esc_url( self::logout_url() ) . '">Cambiar de cuenta</a>';
		} else {
			echo '<p class="sub">Entra con tu correo y tu contraseña de Pa\'llá.</p>';
			if ( '' !== $msg ) {
				echo '<p class="err" role="alert">' . esc_html( $msg ) . '</p>';
			}
			echo '<form method="post" action="' . esc_url( self::panel_url() ) . '" autocomplete="on">'
				. '<input type="hidden" name="palla_admin_login" value="1">'
				. '<input type="hidden" name="_cvnonce" value="' . esc_attr( wp_create_nonce( self::LOGIN_NONCE ) ) . '">'
				. '<label for="pa-log">Correo o usuario</label>'
				. '<input id="pa-log" type="text" name="log" value="' . esc_attr( $login ) . '" autocomplete="username" autocapitalize="none" spellcheck="false" required>'
				. '<label for="pa-pwd">Contraseña</label>'
				. '<input id="pa-pwd" type="password" name="pwd" autocomplete="current-password" required>'
				. '<button type="submit">Entrar al panel</button>'
				. '</form>';
		}
		echo '</main></body></html>';
	}

	private static function render_app(): void {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		$user = wp_get_current_user();
		$cfg  = array(
			'api'      => esc_url_raw( rest_url( 'casa-viva/v1/palla-admin' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'vapidKey' => class_exists( 'CVD_Web_Push' ) ? CVD_Web_Push::public_key() : '',
			'swUrl'    => home_url( '/palla/sw.js' ),
			'userName' => $user ? (string) $user->display_name : 'Admin',
			'pallaUrl' => home_url( '/palla/' ),
			'logoutUrl' => self::logout_url(),
			'panelUrl'  => self::panel_url(),
			'cash'      => self::can_manage_cash(),
		);
		$font   = esc_url( self::asset( 'fonts/Figtree-var-latin.woff2' ) );
		$tokens = esc_url( self::asset( 'tokens.css' ) );
		$css    = esc_url( self::asset( 'admin.css' ) );
		$js     = esc_url( self::asset( 'admin.js' ) );
		$cash_css = esc_url( self::asset( 'parte-cash.css' ) );
		$cash_js = esc_url( self::asset( 'parte-cash.js' ) );
		$icon   = esc_url( self::asset( 'icon-192.png' ) );
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
			. '<meta name="theme-color" content="#F6F1E6">'
			. '<meta name="apple-mobile-web-app-capable" content="yes">'
			. '<meta name="robots" content="noindex,nofollow">'
			. '<title>Pa\'llá · Administración</title>'
			. '<link rel="icon" href="' . $icon . '">'
			. '<link rel="apple-touch-icon" href="' . $icon . '">'
			. '<link rel="preload" href="' . $font . '" as="font" type="font/woff2" crossorigin>'
			. '<link rel="stylesheet" href="' . $tokens . '">'
			. '<link rel="stylesheet" href="' . $css . '">'
			. ( $cfg['cash'] ? '<link rel="stylesheet" href="' . $cash_css . '">' : '' )
			. '</head><body>'
			. '<div id="palla-admin-root" class="pa-shell"><div class="pa-loading">Cargando panel de Pa\'llá…</div></div>'
			. '<script>window.PALLA_ADMIN=' . wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES ) . ';</script>'
			. ( $cfg['cash'] ? '<script defer src="' . $cash_js . '"></script>' : '' )
			. '<script defer src="' . $js . '"></script>'
			. '</body></html>';
	}

	// ------------------------------------------------------------------ REST API

	public static function routes(): void {
		$ns = 'casa-viva/v1';
		$perm = array( __CLASS__, 'can_admin' );

		register_rest_route( $ns, '/palla-admin/overview', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_overview' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/driver/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_driver_detail' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/driver/(?P<id>\d+)/action', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_driver_action' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/ride/(?P<id>\d+)/reassign', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_ride_reassign' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/ride/(?P<id>\d+)/cancel', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_ride_cancel' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/payment', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_record_payment' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/parte-cash', array(
			'methods' => 'GET, POST',
			'callback' => array( __CLASS__, 'rest_admin_cash' ),
			'permission_callback' => static fn( WP_REST_Request $r ) => self::can_manage_cash() && self::cash_nonce( $r ),
		) );
		register_rest_route( $ns, '/palla-store/parte-cash', array(
			'methods' => 'GET, POST',
			'callback' => array( __CLASS__, 'rest_store_cash' ),
			'permission_callback' => static fn( WP_REST_Request $r ) => self::can_receive_cash() && self::cash_nonce( $r ),
		) );
		register_rest_route( $ns, '/palla-admin/tariffs', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_save_tariffs' ),
			'permission_callback' => $perm,
		) );
		// admin-estado-sms-1812: receptor de SMS PAGOxMOVIL (clave secreta propia, sin sesión) + acciones del panel.
		register_rest_route( 'cvd/v1', '/palla/admin/sms-payment', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_sms_payment' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/palla-admin/sms/confirm', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_sms_confirm' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/sms/discard', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_sms_discard' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/sms/secret', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_sms_secret' ),
			'permission_callback' => $perm,
		) );
		register_rest_route( $ns, '/palla-admin/sms/test', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_sms_test' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/palla-admin/push/subscribe', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_push_subscribe' ),
			'permission_callback' => $perm,
		) );
	}

	private static function out( array $data, int $status = 200 ): WP_REST_Response {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store, private' );
		return $r;
	}

	// ------------------------------------------------------------------ Helpers de datos

	private static function havana_tz(): DateTimeZone {
		return new DateTimeZone( 'America/Havana' );
	}

	private static function fmt_time( int $ts ): string {
		if ( $ts <= 0 ) {
			return '';
		}
		return wp_date( 'd/m · g:i a', $ts, self::havana_tz() );
	}

	private static function driver_phone( int $uid ): string {
		$keys = array( 'billing_phone', 'cvd_tc_telefono', '_cvd_palla_movil', '_cvd_phone' );
		if ( class_exists( 'CVD_Palla_Cuenta' ) && defined( 'CVD_Palla_Cuenta::META_MOVIL' ) ) {
			array_unshift( $keys, CVD_Palla_Cuenta::META_MOVIL );
		}
		foreach ( array_unique( $keys ) as $k ) {
			$v = trim( (string) get_user_meta( $uid, $k, true ) );
			if ( '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	/** Calcula deudas (acumulado, pagado, pendiente) de todos los choferes en 1 consulta. */
	private static function all_debts(): array {
		$out = array();
		if ( ! class_exists( 'CVD_Palla_Parte' ) ) {
			return $out;
		}
		$desde = CVD_Palla_Parte::desde();
		$tope  = CVD_Palla_Parte::tope();
		if ( $desde > 0 && function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders( array(
				'limit'        => 2000,
				'type'         => 'shop_order',
				'date_created' => '>=' . $desde,
				'meta_key'     => '_cvd_messenger_user_id',
				'meta_compare' => 'EXISTS',
				'status'       => array_keys( wc_get_order_statuses() ),
			) );
			foreach ( $orders as $o ) {
				if ( ! $o instanceof WC_Order || ! CVD_Palla_Parte::cuenta( $o ) ) {
					continue;
				}
				$uid = absint( $o->get_meta( '_cvd_messenger_user_id', true ) );
				$cut = CVD_Palla_Parte::cut_of( $o );
				if ( ! $uid || $cut <= 0 ) {
					continue;
				}
				if ( ! isset( $out[ $uid ] ) ) {
					$out[ $uid ] = array( 'acumulado' => 0, 'pagado' => 0, 'pendiente' => 0, 'tope' => $tope, 'alTope' => false );
				}
				$out[ $uid ]['acumulado'] += $cut;
			}
		}
		foreach ( CVD_Palla_Parte::pagos() as $pago ) {
			$uid = (int) ( $pago['user'] ?? 0 );
			$amt = (int) ( $pago['amount'] ?? 0 );
			if ( ! $uid || $amt <= 0 ) {
				continue;
			}
			if ( ! isset( $out[ $uid ] ) ) {
				$out[ $uid ] = array( 'acumulado' => 0, 'pagado' => 0, 'pendiente' => 0, 'tope' => $tope, 'alTope' => false );
			}
			$out[ $uid ]['pagado'] += $amt;
		}
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) {
			foreach ( CVD_Palla_Parte_Ledger::cash_totals() as $uid => $paid ) {
				$out[ $uid ] = $out[ $uid ] ?? array( 'acumulado' => 0, 'pagado' => 0, 'pendiente' => 0, 'tope' => $tope, 'alTope' => false );
				$out[ $uid ]['pagado'] += $paid;
			}
		}
		foreach ( $out as $uid => $d ) {
			$pend = max( 0, $d['acumulado'] - $d['pagado'] );
			$out[ $uid ]['pendiente'] = $pend;
			$out[ $uid ]['alTope']    = $pend > $tope;
		}
		return $out;
	}

	/** Mapa user_id => fila de wp_cvd_tc_choferes (si la tabla existe). */
	private static function tc_choferes_map(): array {
		global $wpdb;
		$t = $wpdb->prefix . 'cvd_tc_choferes';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
			return array();
		}
		$rows = $wpdb->get_results( "SELECT * FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$map  = array();
		foreach ( (array) $rows as $r ) {
			$map[ (int) $r->user_id ] = $r;
		}
		return $map;
	}

	private static function vehicle_for( int $uid, ?object $ch ): array {
		$photos = array();
		$label  = '';
		$tipo   = '';
		$marca  = '';
		$color  = '';
		$chapa  = '';
		$estado = 'sin_registrar';

		if ( class_exists( 'CVD_Palla_Vehiculo' ) ) {
			$v = CVD_Palla_Vehiculo::datos( $uid );
			$tipo   = (string) ( $v['tipo'] ?? '' );
			$marca  = (string) ( $v['marca'] ?? '' );
			$color  = (string) ( $v['color'] ?? '' );
			$chapa  = (string) ( $v['chapa'] ?? '' );
			$estado = (string) ( $v['estado'] ?? 'sin_registrar' );
			if ( ! empty( $v['foto'] ) ) {
				$photos[] = array( 'label' => 'Vehículo', 'url' => (string) $v['foto'] );
			}
			$parts = array_filter( array( $v['tipo_nombre'] ?? '', $marca, $color ) );
			$label = implode( ' · ', $parts );
		}

		if ( $ch ) {
			if ( '' === $label ) {
				$tkey  = (string) ( $ch->tipo ?: $ch->vehiculo );
				$tnom  = ( class_exists( 'CVD_Triciclub_Alta' ) && isset( CVD_Triciclub_Alta::TIPOS[ $tkey ]['nombre'] ) )
					? (string) CVD_Triciclub_Alta::TIPOS[ $tkey ]['nombre']
					: str_replace( '_', ' ', $tkey );
				$parts = array_filter( array( $tnom, (string) $ch->color, (string) $ch->descripcion ) );
				$label = implode( ' · ', $parts );
			}
			if ( '' === $chapa && ! empty( $ch->chapa ) ) {
				$chapa = (string) $ch->chapa;
			}
			if ( class_exists( 'CVD_Triciclub_Alta' ) && ! empty( $ch->fotos ) ) {
				$labels = array(
					'triciclo' => 'Vehículo',
					'vehiculo' => 'Vehículo',
					'selfie'   => 'Selfie del chofer',
					'carne'    => 'Carné de identidad',
					'licencia' => 'Licencia',
				);
				$fotos = json_decode( (string) $ch->fotos, true );
				if ( is_array( $fotos ) ) {
					foreach ( $fotos as $cual => $fname ) {
						if ( '' === (string) $fname ) {
							continue;
						}
						$u = CVD_Triciclub_Alta::foto_url( $ch, (string) $cual, false );
						if ( '' !== $u ) {
							$photos[] = array( 'label' => $labels[ $cual ] ?? ucfirst( (string) $cual ), 'url' => $u );
						}
					}
				}
			}
		}

		if ( '' === $label ) {
			$fb = (string) get_user_meta( $uid, '_cvd_vehicle', true );
			$fb_map = array( 'moto' => 'Moto', 'bici' => 'Bicicleta', 'auto' => 'Auto', 'triciclo' => 'Triciclo' );
			$label = $fb_map[ $fb ] ?? ( '' !== $fb ? ucfirst( $fb ) : 'Sin vehículo registrado' );
		}

		return array(
			'label'  => $label,
			'tipo'   => $tipo,
			'marca'  => $marca,
			'color'  => $color,
			'chapa'  => $chapa,
			'estado' => $estado,
			'photos' => $photos,
		);
	}

	private static function driver_row( WP_User $u, ?object $ch, array $debts ): array {
		$uid = (int) $u->ID;
		$is_messenger = in_array( 'cvd_messenger', (array) $u->roles, true );
		$reg_status   = ( $is_messenger && class_exists( 'CVD_Registration' ) ) ? CVD_Registration::status_for( $u, 'mensajero' ) : '';
		$ch_status    = $ch ? (string) $ch->estado : '';

		// Estado unificado: pendiente | activo | pausado | rechazado
		$status = 'activo';
		$detail = 'Activo';
		if ( 'pending' === $reg_status || in_array( $ch_status, array( 'revision', 'pendiente', 'borrador' ), true ) ) {
			$status = 'pendiente';
			$detail = 'revision' === $ch_status ? 'En revisión' : 'Pendiente de aprobar';
		} elseif ( 'rejected' === $reg_status || 'rechazado' === $ch_status ) {
			$status = 'rechazado';
			$detail = 'Rechazado';
		} elseif ( 'suspended' === $reg_status || 'suspendido' === $ch_status ) {
			$status = 'pausado';
			$detail = 'Pausado';
		}

		$tope = class_exists( 'CVD_Palla_Parte' ) ? CVD_Palla_Parte::tope() : 3500;
		$debt = $debts[ $uid ] ?? array( 'acumulado' => 0, 'pagado' => 0, 'pendiente' => 0, 'tope' => $tope, 'alTope' => false );
		if ( 'activo' === $status && ! empty( $debt['alTope'] ) && class_exists( 'CVD_Palla_Parte' ) && CVD_Palla_Parte::pausa_on() ) {
			$status = 'pausado';
			$detail = 'Pausado por tope de deuda';
		}

		$veh = self::vehicle_for( $uid, $ch );
		if ( 'activo' === $status && 'pendiente' === $veh['estado'] ) {
			$detail = 'Activo · vehículo por revisar';
		}

		$avail = false;
		$until = '';
		$zones = array();
		if ( class_exists( 'CVD_Palla_Disponible' ) && 'activo' === $status ) {
			$dv    = CVD_Palla_Disponible::view( $uid );
			$avail = ! empty( $dv['on'] );
			$until = (string) ( $dv['untilText'] ?? '' );
			$zones = (array) ( $dv['zonas'] ?? array() );
		} elseif ( $ch && '1' === (string) $ch->disponible && 'activo' === $status ) {
			$avail = true;
		}

		$last_ts = max(
			absint( get_user_meta( $uid, '_cvd_last_delivery_accepted_at', true ) ),
			$ch && ! empty( $ch->ubicado_at ) ? (int) strtotime( (string) $ch->ubicado_at . ' UTC' ) : 0
		);

		$avatar = '';
		if ( class_exists( 'CVD_Palla_Perfil' ) && defined( 'CVD_Palla_Perfil::META_FOTO' ) ) {
			$pf = get_user_meta( $uid, CVD_Palla_Perfil::META_FOTO, true );
			if ( is_array( $pf ) && ! empty( $pf['url'] ) ) {
				$avatar = (string) $pf['url'];
			}
		}

		return array(
			'id'             => $uid,
			'name'           => (string) $u->display_name,
			'phone'          => self::driver_phone( $uid ),
			'email'          => (string) $u->user_email,
			'avatar'         => $avatar,
			'isMessenger'    => $is_messenger,
			'isChofer'       => null !== $ch,
			'status'         => $status,
			'statusDetail'   => $detail,
			'available'      => $avail,
			'availableUntil' => $until,
			'zones'          => $zones,
			'lastActivity'   => self::fmt_time( $last_ts ),
			'vehicle'        => $veh,
			'debt'           => $debt,
			'botNote'        => $ch ? (string) $ch->motivo : '',
		);
	}

	private static function all_drivers( ?array $debts = null ): array {
		$debts  = $debts ?? self::all_debts();
		$tc_map = self::tc_choferes_map();
		$users  = array();
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'number' => 250, 'orderby' => 'display_name' ) ) as $u ) {
			$users[ (int) $u->ID ] = $u;
		}
		foreach ( array_keys( $tc_map ) as $uid ) {
			if ( ! isset( $users[ $uid ] ) ) {
				$u = get_userdata( $uid );
				if ( $u instanceof WP_User ) {
					$users[ $uid ] = $u;
				}
			}
		}
		$list = array();
		foreach ( $users as $uid => $u ) {
			$list[] = self::driver_row( $u, $tc_map[ $uid ] ?? null, $debts );
		}
		$order = array( 'pendiente' => 0, 'activo' => 1, 'pausado' => 2, 'rechazado' => 3 );
		usort( $list, static function ( array $a, array $b ) use ( $order ): int {
			$oa = $order[ $a['status'] ] ?? 9;
			$ob = $order[ $b['status'] ] ?? 9;
			if ( $oa !== $ob ) {
				return $oa <=> $ob;
			}
			if ( $a['available'] !== $b['available'] ) {
				return $a['available'] ? -1 : 1;
			}
			return strcasecmp( $a['name'], $b['name'] );
		} );
		return $list;
	}

	private static function delivery_status_label( string $s ): string {
		$map = array(
			'unassigned'    => 'Sin asignar',
			'offered'       => 'Ofrecida',
			'assigned'      => 'Asignada',
			'accepted'      => 'Aceptada',
			'en_tienda'     => 'En la tienda',
			'picked_up'     => 'Recogida',
			'en_route'      => 'En camino',
			'handed_over'   => 'Entregada',
			'delivered'     => 'Entregada',
			'cash_returned' => 'Cerrada',
			'closed'        => 'Cerrada',
			'cancelled'     => 'Cancelada',
		);
		return $map[ $s ] ?? ( '' !== $s ? ucfirst( str_replace( '_', ' ', $s ) ) : 'Sin asignar' );
	}

	private static function ride_row( WC_Order $o ): array {
		$ds    = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $o ) : (string) $o->get_meta( '_cvd_delivery_status', true );
		$mid   = absint( $o->get_meta( '_cvd_messenger_user_id', true ) );
		$muser = $mid ? get_userdata( $mid ) : false;
		$zone  = class_exists( 'CVD_Delivery' ) ? (string) CVD_Delivery::destination_zone( $o ) : (string) $o->get_billing_city();
		$addr  = trim( implode( ', ', array_filter( array( $o->get_billing_address_1(), $o->get_billing_address_2(), $zone ) ) ) );
		$cname = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
		if ( '' === $cname ) {
			$cname = (string) $o->get_meta( '_cvd_buyer_name', true );
		}
		$fee = absint( $o->get_meta( '_cvd_shipping_fee_cup', true ) );
		$cut = class_exists( 'CVD_Palla_Parte' ) ? CVD_Palla_Parte::cut_of( $o ) : 0;
		$dt  = $o->get_date_created();
		return array(
			'id'            => $o->get_id(),
			'number'        => (string) $o->get_order_number(),
			'createdAt'     => $dt ? self::fmt_time( $dt->getTimestamp() ) : '',
			'orderStatus'   => $o->get_status(),
			'status'        => '' !== $ds ? $ds : 'unassigned',
			'statusLabel'   => self::delivery_status_label( $ds ),
			'zone'          => $zone ?: 'La Habana',
			'address'       => $addr ?: 'Sin dirección',
			'clientName'    => $cname ?: 'Cliente',
			'clientPhone'   => (string) $o->get_billing_phone(),
			'feeCup'        => $fee,
			'cutCup'        => $cut,
			'messengerId'   => $mid,
			'messengerName' => $muser ? (string) $muser->display_name : '',
			'total'         => (string) $o->get_total() . ' ' . $o->get_currency(),
		);
	}

	/**
	 * nb297 (26-dic-2026): «En vivo» no muestra carreras que todavía no pueden salir.
	 * - Bajo pedido (producto de proveedor, SKU MK-) sin confirmar: mismo criterio que CVD_Delivery::supplier_hold()
	 *   (sin meta _cvd_supplier_dispatch_ok), mientras ningún mensajero la tenga.
	 * - Programado para otro día: meta _cvd_scheduled_hold «hasta AAAA-MM-DD» o _cvd_delivery_date posterior a hoy (Cuba),
	 *   mientras ningún mensajero la tenga.
	 * Devuelve '' si se muestra, o el motivo si se oculta.
	 */
	public static function nb297_hidden_reason( WC_Order $o, string $ds = '' ): string {
		$mid = absint( $o->get_meta( '_cvd_messenger_user_id', true ) );
		if ( '' === $ds ) {
			$ds = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $o ) : (string) $o->get_meta( '_cvd_delivery_status', true );
		}
		$taken = $mid > 0 && in_array( $ds, array( 'assigned', 'accepted', 'to_store', 'en_tienda', 'picked_up', 'en_route', 'handed_over' ), true );
		if ( $taken ) {
			return '';
		}
		if ( class_exists( 'CVD_Market_Bridge' ) && CVD_Market_Bridge::order_has_market_items( $o ) ) {
			$ok_key = class_exists( 'CVD_Delivery' ) && defined( 'CVD_Delivery::SUPPLIER_DISPATCH_OK' ) ? CVD_Delivery::SUPPLIER_DISPATCH_OK : '_cvd_supplier_dispatch_ok';
			if ( '' === (string) $o->get_meta( $ok_key, true ) ) {
				return 'bajo_pedido_sin_confirmar';
			}
		}
		$today = ( new DateTimeImmutable( 'now', self::havana_tz() ) )->format( 'Y-m-d' );
		$hold  = (string) $o->get_meta( '_cvd_scheduled_hold', true );
		if ( '' !== $hold && preg_match( '/(\d{4}-\d{2}-\d{2})/', $hold, $m ) && $m[1] > $today ) {
			return 'programado_' . $m[1];
		}
		$day = trim( (string) $o->get_meta( '_cvd_delivery_date', true ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) && $day > $today ) {
			return 'programado_' . $day;
		}
		return '';
	}

	private static function active_rides(): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders( array(
			'limit'      => 80,
			'type'       => 'shop_order',
			'status'     => self::OPEN_ORDER_STATUSES,
			'orderby'    => 'date',
			'order'      => 'DESC',
			'meta_key'   => '_cvd_fulfillment_type',
			'meta_value' => 'delivery',
		) );
		$rows = array();
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			if ( class_exists( 'CVD_Delivery' ) && ( CVD_Delivery::is_test_order( $o ) || CVD_Delivery::looks_like_test_order( $o ) ) ) {
				continue;
			}
			$ds = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $o ) : (string) $o->get_meta( '_cvd_delivery_status', true );
			if ( in_array( $ds, self::CLOSED_DELIVERY_STATUSES, true ) ) {
				continue;
			}
			if ( '' !== self::nb297_hidden_reason( $o, $ds ) ) { // nb297: bajo pedido sin confirmar / programado para otro día
				continue;
			}
			$rows[] = self::ride_row( $o );
		}
		// Sin asignar primero
		usort( $rows, static function ( array $a, array $b ): int {
			$au = ( 0 === $a['messengerId'] ) ? 0 : 1;
			$bu = ( 0 === $b['messengerId'] ) ? 0 : 1;
			return $au !== $bu ? ( $au <=> $bu ) : ( $b['id'] <=> $a['id'] );
		} );
		return $rows;
	}

	private static function recent_payments(): array {
		if ( ! class_exists( 'CVD_Palla_Parte' ) ) {
			return array();
		}
		$all = array_reverse( CVD_Palla_Parte::pagos() );
		$out = array();
		foreach ( array_slice( $all, 0, 40 ) as $p ) {
			$uid = (int) ( $p['user'] ?? 0 );
			$u   = $uid ? get_userdata( $uid ) : false;
			$met = (string) ( $p['metodo'] ?? 'tienda' );
			$out[] = array(
				'id'         => (string) ( $p['id'] ?? '' ),
				'userId'     => $uid,
				'driverName' => $u ? (string) $u->display_name : 'Chofer #' . $uid,
				'amount'     => (int) ( $p['amount'] ?? 0 ),
				'metodo'     => $met,
				'metodoLabel'=> CVD_Palla_Parte::METODOS[ $met ] ?? $met,
				'nota'       => (string) ( $p['nota'] ?? '' ),
				'date'       => self::fmt_time( (int) ( $p['at'] ?? 0 ) ),
				'byName'     => (string) ( $p['byName'] ?? '' ),
			);
		}
		return $out;
	}

	private static function tariffs_payload(): array {
		$clases = array();
		if ( class_exists( 'CVD_Pv_Tarifa' ) ) {
			$tabla = CVD_Pv_Tarifa::tabla();
			foreach ( CVD_Pv_Tarifa::CLASES as $id => $meta ) {
				$t = $tabla[ $id ] ?? $meta['t'];
				$clases[] = array(
					'id'          => $id,
					'nombre'      => (string) $meta['largo'],
					'minimo'      => (int) $t[0],
					'kmIncluidos' => (float) $t[1],
					'cupKm'       => (int) $t[2],
				);
			}
		}
		$raw_phones = get_option( 'cvd_pv_alta_admin_phones', '' );
		if ( is_array( $raw_phones ) ) {
			$raw_phones = implode( ', ', $raw_phones );
		}
		$fallback_phones = get_option( 'cvd_payout_admin_phones', array( '5356885368' ) );
		if ( is_array( $fallback_phones ) ) {
			$fallback_phones = implode( ', ', $fallback_phones );
		}
		return array(
			'parteOn'        => 'no' !== get_option( 'cvd_palla_parte_on', 'yes' ),
			'partePausa'     => 'no' !== get_option( 'cvd_palla_parte_pausa', 'yes' ),
			'parteAvisoCup'  => absint( get_option( 'cvd_palla_parte_aviso_cup', 2000 ) ),
			'parteTopeCup'   => max( 1, absint( get_option( 'cvd_palla_parte_tope_cup', 3500 ) ) ),
			'cutOn'          => 'no' !== get_option( 'cvd_palla_cut_on', 'yes' ),
			'lejanaDesdeCup' => absint( get_option( 'cvd_palla_lejana_desde_cup', 3500 ) ),
			'cutCercanaCup'  => absint( get_option( 'cvd_palla_cut_cercana_cup', 250 ) ),
			'cutLejanaCup'   => absint( get_option( 'cvd_palla_cut_lejana_cup', 350 ) ),
			'ayudanteCup'    => class_exists( 'CVD_Pv_Tarifa' ) ? CVD_Pv_Tarifa::ayudante() : absint( get_option( 'cvd_pv_ayudante_cup', 500 ) ),
			'comidaTopeCup'  => absint( get_option( 'cvd_pv_comida_tope', 5000 ) ),
			'clases'         => $clases,
			'adminPhones'    => trim( (string) $raw_phones ),
			'fallbackPhones' => trim( (string) $fallback_phones ),
		);
	}

	private static function admin_push_status( int $uid ): array {
		global $wpdb;
		$key = class_exists( 'CVD_Web_Push' ) ? CVD_Web_Push::public_key() : '';
		$cnt = 0;
		if ( class_exists( 'CVD_Web_Push' ) ) {
			$t   = CVD_Web_Push::subscriptions_table();
			$cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE user_id = %d AND failure_count < 5", $uid ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return array(
			'supported'  => '' !== $key,
			'subscribed' => $cnt > 0,
			'subCount'   => $cnt,
		);
	}

	// ------------------------------------------------------------------ Callbacks REST

	public static function rest_overview(): WP_REST_Response {
		$debts   = self::all_debts();
		$drivers = self::all_drivers( $debts );
		$rides   = self::active_rides();
		$drivers = self::enrich_presence( $drivers, $rides ); // admin-estado-sms-1812
		$conn    = self::conn_counts( $drivers );

		$avail_now = 0;
		$pending   = 0;
		$total_debt = 0;
		$debt_cnt   = 0;
		foreach ( $drivers as $d ) {
			if ( $d['available'] ) {
				$avail_now++;
			}
			if ( 'pendiente' === $d['status'] ) {
				$pending++;
			}
			if ( (int) $d['debt']['pendiente'] > 0 ) {
				$total_debt += (int) $d['debt']['pendiente'];
				$debt_cnt++;
			}
		}

		return self::out( array(
			'ok'        => true,
			'updatedAt' => self::fmt_time( time() ),
			'summary'   => array(
				'availableNow'     => $avail_now,
				'onlineNow'        => $conn['online'],
				'inRide'           => $conn['inRide'],
				'offline'          => $conn['offline'],
				'registered'       => $conn['registered'],
				'approved'         => $conn['approved'],
				'blocked'          => $conn['blocked'],
				'withDebt'         => $conn['withDebt'],
				'pendingApprovals' => $pending,
				'activeRides'      => count( $rides ),
				'totalDebtCup'     => $total_debt,
				'debtCount'        => $debt_cnt,
			),
			'drivers'  => $drivers,
			'rides'    => $rides,
			'payments' => self::recent_payments(),
			'tariffs'  => self::tariffs_payload(),
			'push'     => self::admin_push_status( get_current_user_id() ),
			'sms'      => self::sms_payload(),
		) );
	}

	public static function rest_driver_detail( WP_REST_Request $request ): WP_REST_Response {
		$uid = absint( $request->get_param( 'id' ) );
		$u   = $uid ? get_userdata( $uid ) : false;
		if ( ! $u instanceof WP_User ) {
			return self::out( array( 'ok' => false, 'message' => 'Chofer no encontrado.' ), 404 );
		}
		$debts  = self::all_debts();
		$tc_map = self::tc_choferes_map();
		$driver = self::driver_row( $u, $tc_map[ $uid ] ?? null, $debts );
		$enr    = self::enrich_presence( array( $driver ), self::active_rides() );
		$driver = $enr[0];

		// Historial de carreras recientes (últimas 20)
		$history = array();
		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders( array(
				'limit'      => 20,
				'type'       => 'shop_order',
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_key'   => '_cvd_messenger_user_id',
				'meta_value' => $uid,
				'status'     => array_keys( wc_get_order_statuses() ),
			) );
			foreach ( $orders as $o ) {
				if ( ! $o instanceof WC_Order ) {
					continue;
				}
				$history[] = self::ride_row( $o );
			}
		}

		// Pagos recientes del chofer
		$pagos = array();
		if ( class_exists( 'CVD_Palla_Parte' ) ) {
			foreach ( array_reverse( CVD_Palla_Parte::pagos() ) as $p ) {
				if ( (int) ( $p['user'] ?? 0 ) !== $uid ) {
					continue;
				}
				$met = (string) ( $p['metodo'] ?? 'tienda' );
				$pagos[] = array(
					'id'          => (string) ( $p['id'] ?? '' ),
					'amount'      => (int) ( $p['amount'] ?? 0 ),
					'metodoLabel' => CVD_Palla_Parte::METODOS[ $met ] ?? $met,
					'nota'        => (string) ( $p['nota'] ?? '' ),
					'date'        => self::fmt_time( (int) ( $p['at'] ?? 0 ) ),
					'byName'      => (string) ( $p['byName'] ?? '' ),
				);
				if ( count( $pagos ) >= 15 ) {
					break;
				}
			}
		}

		return self::out( array(
			'ok'       => true,
			'driver'   => $driver,
			'history'  => $history,
			'payments' => $pagos,
		) );
	}

	public static function rest_driver_action( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$uid    = absint( $request->get_param( 'id' ) );
		$action = sanitize_key( (string) $request->get_param( 'action' ) );
		$reason = mb_substr( trim( sanitize_text_field( (string) $request->get_param( 'reason' ) ) ), 0, 200 );
		$u      = $uid ? get_userdata( $uid ) : false;
		if ( ! $u instanceof WP_User ) {
			return self::out( array( 'ok' => false, 'message' => 'Chofer no encontrado.' ), 404 );
		}
		if ( ! in_array( $action, array( 'approve', 'reject', 'pause', 'activate' ), true ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Acción no válida.' ), 400 );
		}

		$is_messenger = in_array( 'cvd_messenger', (array) $u->roles, true );
		if ( $is_messenger && class_exists( 'CVD_Registration' ) ) {
			$meta_key = CVD_Registration::status_key( $u, 'mensajero' );
			$map      = array(
				'approve'  => 'approved',
				'activate' => 'approved',
				'pause'    => 'suspended',
				'reject'   => 'rejected',
			);
			update_user_meta( $uid, $meta_key, $map[ $action ] );
			if ( '' !== $reason ) {
				update_user_meta( $uid, '_cvd_palla_admin_note', $reason );
			}
		}

		// También actualizar vehículo pendiente al aprobar chofer
		if ( 'approve' === $action && class_exists( 'CVD_Palla_Vehiculo' ) ) {
			$vraw = get_user_meta( $uid, CVD_Palla_Vehiculo::META, true );
			if ( is_array( $vraw ) && 'pendiente' === (string) ( $vraw['estado'] ?? '' ) ) {
				$vraw['estado']       = 'aprobado';
				$vraw['motivo']       = '';
				$vraw['revisado_at']  = gmdate( 'c' );
				$vraw['revisado_por'] = get_current_user_id();
				update_user_meta( $uid, CVD_Palla_Vehiculo::META, $vraw );
				delete_transient( 'cvd_palla_perfil_m_' . $uid );
			}
		}

		// También actualizar wp_cvd_tc_choferes si existe
		$tc_map = self::tc_choferes_map();
		if ( isset( $tc_map[ $uid ] ) ) {
			$t = $wpdb->prefix . 'cvd_tc_choferes';
			if ( 'approve' === $action || 'activate' === $action ) {
				if ( class_exists( 'CVD_Pv_Alta_Aviso' ) && 'approve' === $action ) {
					CVD_Pv_Alta_Aviso::aprobar( $uid );
				} else {
					$wpdb->update( $t, array( 'estado' => 'aprobado', 'updated_at' => current_time( 'mysql', true ) ), array( 'user_id' => $uid ), array( '%s', '%s' ), array( '%d' ) );
				}
			} elseif ( 'pause' === $action ) {
				$wpdb->update( $t, array( 'estado' => 'suspendido', 'disponible' => 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'user_id' => $uid ), array( '%s', '%d', '%s' ), array( '%d' ) );
			} elseif ( 'reject' === $action ) {
				if ( class_exists( 'CVD_Pv_Alta_Aviso' ) ) {
					CVD_Pv_Alta_Aviso::corregir( $uid, '' !== $reason ? $reason : 'Solicitud rechazada por administración.' );
				} else {
					$wpdb->update( $t, array( 'estado' => 'rechazado', 'motivo' => $reason, 'updated_at' => current_time( 'mysql', true ) ), array( 'user_id' => $uid ), array( '%s', '%s', '%s' ), array( '%d' ) );
				}
			}
		}

		$msgs = array(
			'approve'  => 'Chofer aprobado.',
			'activate' => 'Chofer activado de nuevo.',
			'pause'    => 'Chofer pausado.',
			'reject'   => 'Solicitud rechazada.',
		);
		return self::out( array( 'ok' => true, 'message' => $msgs[ $action ] ) );
	}

	public static function rest_ride_reassign( WP_REST_Request $request ): WP_REST_Response {
		$order_id = absint( $request->get_param( 'id' ) );
		$mid      = absint( $request->get_param( 'messenger_id' ) );
		$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		$m        = $mid ? get_userdata( $mid ) : false;

		if ( ! $order instanceof WC_Order ) {
			return self::out( array( 'ok' => false, 'message' => 'Carrera no encontrada.' ), 404 );
		}
		if ( ! $m instanceof WP_User || ! in_array( 'cvd_messenger', (array) $m->roles, true ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Elige un chofer válido.' ), 400 );
		}

		$prev_id   = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		$prev_user = $prev_id ? get_userdata( $prev_id ) : false;
		$admin     = wp_get_current_user();

		$order->update_meta_data( '_cvd_messenger_user_id', $m->ID );
		$order->delete_meta_data( '_cvd_palla_pase' );
		$order->delete_meta_data( '_cvd_palla_pase_to' );
		$cur_ds = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : (string) $order->get_meta( '_cvd_delivery_status', true );
		if ( '' === $cur_ds || 'unassigned' === $cur_ds || 'offered' === $cur_ds ) {
			$order->update_meta_data( '_cvd_delivery_status', 'assigned' );
		}
		$note = $prev_user
			? sprintf( 'Pa\'llá Admin (%s): carrera reasignada de %s a %s.', $admin->display_name, $prev_user->display_name, $m->display_name )
			: sprintf( 'Pa\'llá Admin (%s): carrera asignada a %s.', $admin->display_name, $m->display_name );
		$order->add_order_note( $note );
		$order->save();

		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) {
			CVD_Palla_Parte_Ledger::sync_order( $order );
		}
		if ( class_exists( 'CVD_Web_Push' ) ) {
			CVD_Web_Push::send_offer( $order, array( $m ) );
		}

		return self::out( array(
			'ok'      => true,
			'message' => 'Carrera asignada a ' . $m->display_name . '.',
		) );
	}

	public static function rest_ride_cancel( WP_REST_Request $request ): WP_REST_Response {
		$order_id = absint( $request->get_param( 'id' ) );
		$reason   = mb_substr( trim( sanitize_text_field( (string) $request->get_param( 'reason' ) ) ), 0, 200 );
		$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order ) {
			return self::out( array( 'ok' => false, 'message' => 'Carrera no encontrada.' ), 404 );
		}
		$admin = wp_get_current_user();
		$order->update_meta_data( '_cvd_delivery_status', 'cancelled' );
		$order->delete_meta_data( '_cvd_palla_pase' );
		$order->delete_meta_data( '_cvd_palla_pase_to' );
		$order->add_order_note(
			sprintf(
				'Pa\'llá Admin (%s): carrera cancelada%s.',
				$admin->display_name,
				'' !== $reason ? ' — ' . $reason : ''
			)
		);
		$order->set_status( 'cancelled', 'Cancelada desde Pa\'llá Admin.' );
		$order->save();

		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) {
			CVD_Palla_Parte_Ledger::sync_order( $order );
		}

		return self::out( array( 'ok' => true, 'message' => 'Carrera #' . $order->get_order_number() . ' cancelada.' ) );
	}

	private static function cash_user_roles(): array {
		$user = wp_get_current_user();
		$roles = (array) $user->roles;
		return $user->ID ? $roles : array();
	}

	private static function can_manage_cash(): bool {
		return (bool) self::cash_user_roles() && current_user_can( 'manage_options' );
	}

	public static function can_receive_cash(): bool {
		return (bool) array_intersect( array( 'administrator', 'shop_manager', 'cvd_clerk', 'cvd_operator' ), self::cash_user_roles() );
	}

	public static function store_cash_panel(): string {
		if ( ! self::can_receive_cash() ) { return ''; }
		wp_enqueue_script( 'cvd-palla-parte-cash', self::asset( 'parte-cash.js' ), array(), null, true );
		wp_enqueue_style( 'cvd-palla-parte-cash', self::asset( 'parte-cash.css' ), array(), null );
		return '<div data-palla-store-cash="' . esc_url( rest_url( 'casa-viva/v1/palla-store/parte-cash' ) )
			. '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"></div>';
	}

	private static function cash_nonce( WP_REST_Request $request ): bool {
		return is_user_logged_in() && (bool) wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' );
	}

	public static function rest_admin_cash( WP_REST_Request $request ) {
		return self::rest_cash( $request, true );
	}

	public static function rest_store_cash( WP_REST_Request $request ) {
		return self::rest_cash( $request, false );
	}

	private static function rest_cash( WP_REST_Request $request, bool $admin ) {
		if ( 'GET' === $request->get_method() ) {
			$data = CVD_Palla_Parte_Ledger::cash_rows( $admin );
			return is_wp_error( $data ) ? $data : self::out( $data );
		}
		$body = $request->get_json_params();
		$action = $body['action'] ?? '';
		if ( 'receive' !== $action && ( ! $admin || 'undo' !== $action ) ) {
			return new WP_Error( 'palla_cash_action', 'Acción no permitida.', array( 'status' => 403 ) );
		}
		$undo = 'undo' === $action;
		$id = $body['id'] ?? null;
		$revision = $body['revision'] ?? null;
		$user_id = $body['user'] ?? 0;
		$due = $body['due'] ?? 0;
		if ( ! is_int( $id ) || $id <= 0 || ! is_int( $revision ) || $revision < 0 || ( ! $undo && ( ! is_int( $user_id ) || $user_id <= 0 || ! is_int( $due ) || $due <= 0 ) ) ) {
			return new WP_Error( 'palla_cash_input', 'Los datos del cobro no son válidos.', array( 'status' => 400 ) );
		}
		$result = CVD_Palla_Parte_Ledger::change_cash( $id, $revision, $undo ? 0 : $user_id, $undo ? 0 : $due, $undo );
		return is_wp_error( $result ) ? $result : self::out( $result );
	}

	public static function rest_record_payment( WP_REST_Request $request ): WP_REST_Response {
		if ( ! class_exists( 'CVD_Palla_Parte' ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Módulo de caja no disponible.' ), 500 );
		}
		$uid    = absint( $request->get_param( 'user_id' ) );
		$amount = absint( preg_replace( '/[^\d]/', '', (string) $request->get_param( 'amount' ) ) );
		$metodo = sanitize_key( (string) $request->get_param( 'metodo' ) );
		$nota   = mb_substr( trim( sanitize_text_field( (string) $request->get_param( 'nota' ) ) ), 0, 180 );

		$u = $uid ? get_userdata( $uid ) : false;
		if ( ! $u instanceof WP_User ) {
			return self::out( array( 'ok' => false, 'message' => 'Chofer no encontrado.' ), 404 );
		}
		if ( $amount <= 0 ) {
			return self::out( array( 'ok' => false, 'message' => 'Escribe un importe mayor que 0.' ), 400 );
		}
		if ( ! isset( CVD_Palla_Parte::METODOS[ $metodo ] ) ) {
			$metodo = 'tienda';
		}

		// admin-estado-sms-1812: misma lógica compartida con el receptor de SMS.
		$rec = self::record_payment_core( $uid, $amount, $metodo, $nota, wp_get_current_user()->display_name );
		if ( empty( $rec['ok'] ) ) {
			return self::out( array( 'ok' => false, 'message' => (string) ( $rec['message'] ?? 'No se pudo registrar el pago.' ) ), 400 );
		}

		return self::out( array(
			'ok'      => true,
			'message' => 'Pago de ' . number_format( $amount, 0, ',', '.' ) . ' CUP registrado a ' . $u->display_name . '.',
		) );
	}

	public static function rest_save_tariffs( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Datos no válidos.' ), 400 );
		}

		if ( array_key_exists( 'parteOn', $body ) ) {
			update_option( 'cvd_palla_parte_on', ! empty( $body['parteOn'] ) ? 'yes' : 'no', false );
		}
		if ( array_key_exists( 'partePausa', $body ) ) {
			update_option( 'cvd_palla_parte_pausa', ! empty( $body['partePausa'] ) ? 'yes' : 'no', false );
		}
		if ( array_key_exists( 'parteAvisoCup', $body ) ) {
			update_option( 'cvd_palla_parte_aviso_cup', absint( $body['parteAvisoCup'] ), false );
		}
		if ( array_key_exists( 'parteTopeCup', $body ) ) {
			update_option( 'cvd_palla_parte_tope_cup', max( 100, absint( $body['parteTopeCup'] ) ), false );
		}
		if ( array_key_exists( 'cutOn', $body ) ) {
			update_option( 'cvd_palla_cut_on', ! empty( $body['cutOn'] ) ? 'yes' : 'no', false );
		}
		if ( array_key_exists( 'lejanaDesdeCup', $body ) ) {
			update_option( 'cvd_palla_lejana_desde_cup', max( 500, absint( $body['lejanaDesdeCup'] ) ), false );
		}
		if ( array_key_exists( 'cutCercanaCup', $body ) ) {
			update_option( 'cvd_palla_cut_cercana_cup', absint( $body['cutCercanaCup'] ), false );
		}
		if ( array_key_exists( 'cutLejanaCup', $body ) ) {
			update_option( 'cvd_palla_cut_lejana_cup', absint( $body['cutLejanaCup'] ), false );
		}
		if ( array_key_exists( 'ayudanteCup', $body ) ) {
			update_option( 'cvd_pv_ayudante_cup', min( 20000, absint( $body['ayudanteCup'] ) ), false );
		}
		if ( array_key_exists( 'comidaTopeCup', $body ) ) {
			update_option( 'cvd_pv_comida_tope', min( 50000, absint( $body['comidaTopeCup'] ) ), false );
		}
		if ( array_key_exists( 'adminPhones', $body ) ) {
			$clean = sanitize_text_field( (string) $body['adminPhones'] );
			update_option( 'cvd_pv_alta_admin_phones', $clean, false );
		}

		if ( isset( $body['clases'] ) && is_array( $body['clases'] ) && class_exists( 'CVD_Pv_Tarifa' ) ) {
			$tabla = CVD_Pv_Tarifa::tabla();
			foreach ( $body['clases'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
				if ( ! isset( CVD_Pv_Tarifa::CLASES[ $id ] ) ) {
					continue;
				}
				$min = max( 50, absint( $row['minimo'] ?? 0 ) );
				$km  = max( 0.0, min( 50.0, (float) ( $row['kmIncluidos'] ?? 0 ) ) );
				$ckm = max( 0, absint( $row['cupKm'] ?? 0 ) );
				$tabla[ $id ] = array( $min, $km, $ckm );
			}
			update_option( CVD_Pv_Tarifa::OPTION, wp_json_encode( $tabla ), false );
		}

		return self::out( array(
			'ok'      => true,
			'message' => 'Tarifas y comisiones guardadas.',
			'tariffs' => self::tariffs_payload(),
		) );
	}

	// ------------------------------------------------------------------ Avisos Push Admin + WhatsApp

	public static function rest_push_subscribe( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		if ( ! class_exists( 'CVD_Web_Push' ) || '' === CVD_Web_Push::public_key() ) {
			return self::out( array( 'ok' => false, 'message' => 'Los avisos push no están configurados en el servidor.' ), 400 );
		}
		$endpoint = esc_url_raw( (string) $request->get_param( 'endpoint' ) );
		if ( '' === $endpoint ) {
			return self::out( array( 'ok' => false, 'message' => 'Suscripción incompleta.' ), 400 );
		}
		$uid    = get_current_user_id();
		$token  = bin2hex( random_bytes( 24 ) );
		$prefix = defined( 'CVD_Web_Push::PALLA_DEVICE' ) ? CVD_Web_Push::PALLA_DEVICE : 'palla';
		$ua     = $prefix . '-admin|' . substr( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 0, 180 ); // phpcs:ignore
		$now    = current_time( 'mysql', true );

		$ok = $wpdb->replace(
			CVD_Web_Push::subscriptions_table(),
			array(
				'user_id'       => $uid,
				'endpoint_hash' => hash( 'sha256', $endpoint ),
				'endpoint'      => $endpoint,
				'device_token'  => $token,
				'user_agent'    => $ua,
				'failure_count' => 0,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		if ( false === $ok ) {
			return self::out( array( 'ok' => false, 'message' => 'No se pudo guardar la suscripción.' ), 500 );
		}

		// Cookie para que /palla/sw.js pueda pedir el último aviso del dispositivo
		setcookie( 'cvd_push_device', $token, array(
			'expires'  => time() + 180 * DAY_IN_SECONDS,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );

		return self::out( array(
			'ok'      => true,
			'message' => 'Avisos push activados en este móvil.',
			'push'    => self::admin_push_status( $uid ),
		) );
	}

	/** IDs de administradores a notificar por Web Push (incluye user 161 si tiene suscripción). */
	private static function admin_user_ids(): array {
		$ids = get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) );
		$ids = array_map( 'absint', (array) $ids );
		$ids[] = 161;
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/** Dispara Web Push a los administradores cuando se registra un chofer nuevo (el WhatsApp lo encola CVD_Pv_Alta_Aviso). */
	public static function notify_new_driver( int $uid, string $por = 'alta' ): void {
		if ( ! class_exists( 'CVD_Web_Push' ) ) {
			return;
		}
		$u = get_userdata( $uid );
		if ( ! $u instanceof WP_User ) {
			return;
		}
		$title = 'duda' === $por ? 'Pa\'llá · Revisar solicitud' : 'Pa\'llá · Nuevo chofer por aprobar';
		$msg   = $u->display_name . ' envió su registro en Pa\'llá. Toca para revisar y aprobar.';
		$url   = home_url( '/palla/admin/#choferes' );
		foreach ( self::admin_user_ids() as $admin_id ) {
			CVD_Web_Push::notify_palla( $admin_id, 0, 'palla_admin_alta', $title, $msg, $url );
		}
	}

	/** Alerta urgente (Push + WhatsApp) para carreras sin asignar o incidencias urgentes. */
	public static function notify_urgent_ride( WC_Order $order, string $reason = 'Carrera sin asignar' ): void {
		$title = 'Pa\'llá · Aviso urgente #' . $order->get_order_number();
		$msg   = $reason . ' · ' . ( class_exists( 'CVD_Delivery' ) ? CVD_Delivery::destination_zone( $order ) : '' );
		$url   = home_url( '/palla/admin/#envivo' );
		if ( class_exists( 'CVD_Web_Push' ) ) {
			foreach ( self::admin_user_ids() as $admin_id ) {
				CVD_Web_Push::notify_palla( $admin_id, $order->get_id(), 'palla_admin_urgente', $title, $msg, $url );
			}
		}
		if ( class_exists( 'CVD_Pv_Alta_Aviso' ) && class_exists( 'CVD_Payout_Avisos' ) ) {
			$body = "⚠️ Pa'llá · " . $title . "\n" . $msg . "\nAbrir panel: " . $url;
			$test = class_exists( 'CVD_Delivery' ) && CVD_Delivery::is_test_order( $order );
			foreach ( CVD_Pv_Alta_Aviso::phones() as $phone ) {
				CVD_Payout_Avisos::queue( 910000000 + $order->get_id(), 'pv_urg_' . $order->get_id(), 'admin', $phone, 'Ernesto', $body, $test );
			}
		}
	}
	// ==================================================================
	// admin-estado-sms-1812 · Estado real de cada chofer (conexión con la app)
	// ==================================================================

	private const LAST_SEEN_META = 'cvd_palla_last_seen';
	private const ONLINE_WINDOW  = 900; // 15 min
	private const IN_RIDE_STATUSES = array( 'assigned', 'accepted', 'to_store', 'picked_up', 'handed_over', 'incident' );

	/** «hace 1 min», «hace 3 h», «hace 2 d». */
	private static function ago( int $ts ): string {
		$d = max( 0, time() - $ts );
		if ( $d < 60 ) {
			return 'hace un momento';
		}
		if ( $d < 3600 ) {
			return 'hace ' . (int) floor( $d / 60 ) . ' min';
		}
		if ( $d < 86400 ) {
			return 'hace ' . (int) floor( $d / 3600 ) . ' h';
		}
		return 'hace ' . (int) floor( $d / 86400 ) . ' d';
	}

	/** Choferes con avisos push activos: web push de Pa'llá (no admin) o app Android (ntfy). → [uid => true] */
	private static function push_active_map(): array {
		global $wpdb;
		$out = array();
		if ( class_exists( 'CVD_Web_Push' ) ) {
			$t    = CVD_Web_Push::subscriptions_table();
			$rows = $wpdb->get_results( "SELECT user_id, user_agent FROM {$t} WHERE failure_count < 5" ); // phpcs:ignore WordPress.DB.PreparedSQL
			foreach ( (array) $rows as $r ) {
				$ua = (string) $r->user_agent;
				if ( 0 === strpos( $ua, 'palla|' ) && 0 !== strpos( $ua, 'palla|-admin|' ) ) {
					$out[ (int) $r->user_id ] = true;
				}
			}
		}
		foreach ( (array) $wpdb->get_col( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_cvd_palla_ntfy_topic' AND meta_value <> ''" ) as $uid ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$out[ (int) $uid ] = true;
		}
		return $out;
	}

	/** Añade a cada chofer su estado real: conn (en_carrera|en_linea|desconectado|por_aprobar|bloqueado|rechazado) + etiquetas. */
	private static function enrich_presence( array $drivers, array $rides ): array {
		$push   = self::push_active_map();
		$riding = array();
		foreach ( $rides as $r ) {
			$mid = (int) ( $r['messengerId'] ?? 0 );
			if ( $mid && in_array( (string) ( $r['status'] ?? '' ), self::IN_RIDE_STATUSES, true ) ) {
				$riding[ $mid ][] = (string) $r['number'];
			}
		}
		$now = time();
		foreach ( $drivers as &$d ) {
			$uid  = (int) $d['id'];
			$pulse = absint( get_user_meta( $uid, self::LAST_SEEN_META, true ) ); // solo la app del chofer
			$seen  = $pulse;
			$src  = 'app';
			if ( ! $seen ) {
				$seen = absint( get_user_meta( $uid, '_cvd_last_seen_at', true ) ); // histórico anterior al pulso
				$src  = $seen ? 'previo' : '';
			}
			$recent   = $pulse && ( $now - $pulse ) <= self::ONLINE_WINDOW; // admin-enlinea-1812: En línea = solo pulso de la app
			$has_push = ! empty( $push[ $uid ] );
			$avail    = ! empty( $d['available'] );
			$owed     = (int) ( $d['debt']['pendiente'] ?? 0 );
			$tope     = ! empty( $d['debt']['alTope'] );
	
			$seen_txt = $seen ? self::ago( $seen ) : 'Nunca abrió la app';
			$conn     = 'desconectado';
			$label    = 'Desconectado';
			$how      = '';
			if ( 'pendiente' === $d['status'] ) {
				$conn  = 'por_aprobar';
				$label = 'Por aprobar';
			} elseif ( 'rechazado' === $d['status'] ) {
				$conn  = 'rechazado';
				$label = 'Rechazado';
			} elseif ( 'pausado' === $d['status'] ) {
				$conn  = 'bloqueado';
				$label = false !== stripos( (string) $d['statusDetail'], 'tope' ) ? 'Bloqueado por tope' : 'Bloqueado';
			} elseif ( ! empty( $riding[ $uid ] ) ) {
				$conn  = 'en_carrera';
				$label = 'En carrera';
				$how   = '#' . implode( ', #', $riding[ $uid ] );
			} elseif ( $recent ) {
				$conn  = 'en_linea';
				$label = 'En línea';
				$how   = $avail ? 'App abierta' : 'App abierta · no disponible';
			} else {
				$conn  = 'desconectado';
				$label = $avail ? 'Desconectado' : 'No disponible';
				$how   = $recent ? 'App abierta' : '';
			}
			$d['conn']        = $conn;
			$d['connLabel']   = $label;
			$d['connHow']     = $how;
			$d['lastSeen']    = $seen;
			$d['lastSeenAgo'] = $seen_txt;
			$d['lastSeenSrc'] = $src;
			$d['appRecent']   = (bool) $recent;
			$d['pushActive']  = $has_push;
			$d['owes']        = $owed > 0;
			$d['atTope']      = $tope;
		}
		unset( $d );
		return $drivers;
	}

	private static function conn_counts( array $drivers ): array {
		$c = array( 'online' => 0, 'inRide' => 0, 'offline' => 0, 'pending' => 0, 'blocked' => 0, 'withDebt' => 0, 'registered' => count( $drivers ), 'approved' => 0 );
		foreach ( $drivers as $d ) {
			switch ( $d['conn'] ?? '' ) {
				case 'en_linea':
					$c['online']++;
					break;
				case 'en_carrera':
					$c['inRide']++;
					break;
				case 'desconectado':
					$c['offline']++;
					break;
				case 'por_aprobar':
					$c['pending']++;
					break;
				case 'bloqueado':
				case 'rechazado':
					$c['blocked']++;
					break;
			}
			if ( ! empty( $d['owes'] ) ) {
				$c['withDebt']++;
			}
			if ( 'por_aprobar' !== ( $d['conn'] ?? '' ) && 'rechazado' !== ( $d['conn'] ?? '' ) ) {
				$c['approved']++;
			}
		}
		return $c;
	}

	// ==================================================================
	// admin-estado-sms-1812 · Cobros automáticos por SMS PAGOxMOVIL (Transfermóvil)
	// ==================================================================

	private const SMS_SECRET_OPT = 'cvd_palla_sms_secret';
	private const SMS_LOG_OPT    = 'cvd_palla_sms_log';
	private const SMS_LOG_MAX    = 300;

	private static function sms_secret( bool $regenerate = false ): string {
		$s = (string) get_option( self::SMS_SECRET_OPT, '' );
		if ( $regenerate || strlen( $s ) < 24 ) {
			$s = wp_generate_password( 32, false );
			update_option( self::SMS_SECRET_OPT, $s, false );
		}
		return $s;
	}

	private static function sms_webhook_url(): string {
		return rest_url( 'cvd/v1/palla/admin/sms-payment' );
	}

	private static function sms_log(): array {
		$l = get_option( self::SMS_LOG_OPT, array() );
		return is_array( $l ) ? array_values( $l ) : array();
	}

	private static function sms_log_save( array $log ): void {
		if ( count( $log ) > self::SMS_LOG_MAX ) {
			// Conserva siempre los pendientes; recorta los resueltos más antiguos.
			$pending = array_values( array_filter( $log, static fn( $e ) => 'pending_review' === ( $e['status'] ?? '' ) ) );
			$done    = array_values( array_filter( $log, static fn( $e ) => 'pending_review' !== ( $e['status'] ?? '' ) ) );
			$done    = array_slice( $done, -max( 0, self::SMS_LOG_MAX - count( $pending ) ) );
			$log     = array_merge( $done, $pending );
			usort( $log, static fn( $a, $b ) => (int) ( $a['at'] ?? 0 ) <=> (int) ( $b['at'] ?? 0 ) );
		}
		update_option( self::SMS_LOG_OPT, array_values( $log ), false );
	}

	/** Convierte «1.250,00», «1,250.00», «250.00», «250,5», «1.250» a float. */
	private static function sms_amount( string $raw ): float {
		$s = preg_replace( '/[^\d.,]/', '', $raw );
		if ( '' === $s ) {
			return 0.0;
		}
		$ld = strrpos( $s, '.' );
		$lc = strrpos( $s, ',' );
		if ( false !== $ld && false !== $lc ) {
			$dec = max( $ld, $lc );
			$s   = preg_replace( '/[.,]/', '', substr( $s, 0, $dec ) ) . '.' . preg_replace( '/\D/', '', substr( $s, $dec + 1 ) );
		} elseif ( false !== $ld || false !== $lc ) {
			$sep   = false !== $ld ? '.' : ',';
			$pos   = false !== $ld ? $ld : $lc;
			$after = strlen( $s ) - $pos - 1;
			$cnt   = substr_count( $s, $sep );
			if ( 3 === $after || $cnt > 1 ) {
				$s = str_replace( $sep, '', $s ); // separador de miles
			} else {
				$s = substr( $s, 0, $pos ) . '.' . substr( $s, $pos + 1 );
			}
		}
		return round( (float) $s, 2 );
	}

	/** Lee un SMS de PAGOxMOVIL. → array con ok, sender8, senderLast4, amount, currency, txId, smsDate, masked, error. */
	public static function sms_parse( string $text ): array {
		$t = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		$out = array( 'ok' => false, 'sender8' => '', 'senderLast4' => '', 'amount' => 0.0, 'currency' => 'CUP', 'txId' => '', 'smsDate' => '', 'masked' => '', 'error' => '' );
		if ( '' === $t ) {
			$out['error'] = 'SMS vacío.';
			return $out;
		}
		$plain = remove_accents( $t );
		if ( ! preg_match( '/transferencia|pago\s*x\s*movil|pagoxmovil|transfermovil/i', $plain ) ) {
			$out['error'] = 'No parece un SMS de transferencia de PAGOxMOVIL.';
		}
		// Móvil del que paga: «titular del telefono 5353927963»
		if ( preg_match( '/titular\s+del\s+(?:telefono|movil|celular|numero)\s*:?\s*\+?\s*([\d\s-]{8,16})/iu', $plain, $m )
			|| preg_match( '/(?:telefono|movil)\s*:?\s*\+?\s*((?:53)?[\s-]*5[\d\s-]{7,10})/iu', $plain, $m ) ) {
			$digits = preg_replace( '/\D/', '', $m[1] );
			if ( strlen( $digits ) >= 8 ) {
				$out['sender8']     = substr( $digits, -8 );
				$out['senderLast4'] = substr( $digits, -4 );
			}
		}
		// Importe + moneda: «de 250.00 CUP»
		if ( preg_match( '/\bde\s+([\d][\d.,]*)\s*(CUP|USD|MLC|EUR)\b/iu', $plain, $m ) || preg_match( '/([\d][\d.,]*)\s*(CUP|USD|MLC|EUR)\b/iu', $plain, $m ) ) {
			$out['amount']   = self::sms_amount( $m[1] );
			$out['currency'] = strtoupper( $m[2] );
		}
		// Nº de transacción
		if ( preg_match( '/(?:N(?:ro|o|um|úmero|umero)?\.?\s*)?Transacc?i[oó]?n\s*(?:N(?:ro|o|um)\.?)?\s*[:#]?\s*([A-Z0-9_-]{4,40})/iu', $t, $m )
			|| preg_match( '/\bTx\.?\s*[:#]?\s*([A-Z0-9_-]{4,40})/u', $t, $m ) ) {
			$out['txId'] = strtoupper( $m[1] );
		}
		if ( preg_match( '/Fecha\s*:?\s*(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4})/iu', $plain, $m ) ) {
			$out['smsDate'] = $m[1];
		}
		// Enmascara la cuenta bancaria (y cualquier número largo que no sea el móvil) antes de guardar.
		$masked = preg_replace_callback(
			'/(cuenta\s*(?:nro\.?|numero|no\.?)?\s*:?\s*)([\d\s-]{6,})/iu',
			static function ( array $mm ): string {
				$d = preg_replace( '/\D/', '', $mm[2] );
				return $mm[1] . '****' . substr( $d, -4 ) . ( preg_match( '/\s$/', $mm[2] ) ? ' ' : '' );
			},
			$t
		);
		$sender8 = $out['sender8'];
		$masked  = preg_replace_callback(
			'/\d[\d\s-]{10,}\d/',
			static function ( array $mm ) use ( $sender8 ): string {
				$d = preg_replace( '/\D/', '', $mm[0] );
				if ( '' !== $sender8 && substr( $d, -8 ) === $sender8 && strlen( $d ) <= 12 ) {
					return $mm[0];
				}
				return '****' . substr( $d, -4 );
			},
			(string) $masked
		);
		$out['masked'] = mb_substr( (string) $masked, 0, 400 );
		$missing = array();
		if ( $out['amount'] <= 0 ) {
			$missing[] = 'importe';
		}
		if ( '' === $out['txId'] ) {
			$missing[] = 'número de transacción';
		}
		if ( $missing ) {
			$out['error'] = 'No se pudo leer: ' . implode( ' y ', $missing ) . '.';
			return $out;
		}
		$out['ok'] = true;
		return $out;
	}

	/** Móviles conocidos de un chofer (últimos 8 dígitos). */
	private static function driver_phone_keys( int $uid, ?object $ch = null ): array {
		$vals = array();
		foreach ( array( '_cvd_whatsapp', 'cvd_pv_movil', 'billing_phone', 'cvd_tc_telefono', '_cvd_palla_movil', '_cvd_phone', '_cvd_payout_phone' ) as $k ) {
			$vals[] = (string) get_user_meta( $uid, $k, true );
		}
		if ( $ch && isset( $ch->numero ) ) {
			$vals[] = (string) $ch->numero;
		}
		$out = array();
		foreach ( $vals as $v ) {
			$d = preg_replace( '/\D/', '', $v );
			if ( strlen( $d ) >= 8 ) {
				$out[ substr( $d, -8 ) ] = true;
			}
		}
		return array_keys( $out );
	}

	/** Choferes cuyo móvil coincide por los últimos 8 dígitos. → [uid, ...] */
	private static function drivers_by_phone8( string $p8, array $drivers ): array {
		if ( 8 !== strlen( $p8 ) ) {
			return array();
		}
		$tc  = self::tc_choferes_map();
		$hit = array();
		foreach ( $drivers as $d ) {
			$uid = (int) $d['id'];
			if ( in_array( $p8, self::driver_phone_keys( $uid, $tc[ $uid ] ?? null ), true ) ) {
				$hit[] = $uid;
			}
		}
		return array_values( array_unique( $hit ) );
	}

	/** Registra un pago con la misma lógica que Caja (rest_record_payment). */
	private static function record_payment_core( int $uid, int $amount, string $metodo, string $nota, string $by_name ): array {
		if ( ! class_exists( 'CVD_Palla_Parte' ) ) {
			return array( 'ok' => false, 'message' => 'Módulo de caja no disponible.' );
		}
		$u = $uid ? get_userdata( $uid ) : false;
		if ( ! $u instanceof WP_User ) {
			return array( 'ok' => false, 'message' => 'Chofer no encontrado.' );
		}
		if ( $amount <= 0 ) {
			return array( 'ok' => false, 'message' => 'Escribe un importe mayor que 0.' );
		}
		if ( ! isset( CVD_Palla_Parte::METODOS[ $metodo ] ) ) {
			$metodo = 'tienda';
		}
		$id    = substr( md5( uniqid( '', true ) ), 0, 10 );
		$all   = CVD_Palla_Parte::pagos();
		$all[] = array(
			'id'     => $id,
			'user'   => $uid,
			'amount' => $amount,
			'metodo' => $metodo,
			'nota'   => $nota,
			'at'     => time(),
			'by'     => get_current_user_id(),
			'byName' => $by_name,
		);
		update_option( CVD_Palla_Parte::PAGOS, $all, false );
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) {
			CVD_Palla_Parte_Ledger::sync_pagos();
		}
		if ( class_exists( 'CVD_Palla_Avisos' ) ) {
			CVD_Palla_Avisos::notificar_pago_manual( $uid, $amount, CVD_Palla_Parte::METODOS[ $metodo ] ?? $metodo );
		}
		return array( 'ok' => true, 'paymentId' => $id, 'name' => (string) $u->display_name );
	}

	private static function sms_lock(): bool {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( "SELECT GET_LOCK('cvd_palla_sms', 10)" );
	}

	private static function sms_unlock(): void {
		global $wpdb;
		$wpdb->query( "SELECT RELEASE_LOCK('cvd_palla_sms')" );
	}

	/** Decide qué hacer con un SMS ya leído (sin guardar si $dry). */
	private static function sms_decide( array $p ): array {
		$debts   = self::all_debts();
		$drivers = self::all_drivers( $debts );
		$by_id   = array();
		foreach ( $drivers as $d ) {
			$by_id[ (int) $d['id'] ] = $d;
		}
		$matches = self::drivers_by_phone8( (string) $p['sender8'], $drivers );
		$amount  = (float) $p['amount'];
		$res     = array( 'status' => 'pending_review', 'driverId' => 0, 'suggestedId' => 0, 'reason' => '', 'matches' => $matches );
		if ( 'CUP' !== $p['currency'] ) {
			$res['reason'] = 'Moneda ' . $p['currency'] . ': revísalo a mano.';
		} elseif ( 1 === count( $matches ) ) {
			$uid  = $matches[0];
			$owed = (int) ( $by_id[ $uid ]['debt']['pendiente'] ?? 0 );
			$res['suggestedId'] = $uid;
			if ( $owed <= 0 ) {
				$res['reason'] = ( $by_id[ $uid ]['name'] ?? 'El chofer' ) . ' no tiene saldo pendiente.';
			} elseif ( $amount > $owed + 1 ) {
				$res['reason'] = 'El importe supera lo que debe ' . ( $by_id[ $uid ]['name'] ?? '' ) . ' (' . number_format( $owed, 0, ',', '.' ) . ' CUP).';
			} else {
				$res['status']   = 'matched_auto';
				$res['driverId'] = $uid;
				$res['reason']   = 'Móvil e importe coinciden.';
			}
		} elseif ( count( $matches ) > 1 ) {
			$res['reason'] = 'Ese móvil coincide con varios choferes.';
		} else {
			$res['reason'] = '' === $p['sender8'] ? 'El SMS no trae el móvil del que pagó.' : 'El móvil que pagó no coincide con ningún chofer (¿pagó desde otro móvil?).';
		}
		if ( ! $res['suggestedId'] ) {
			// Preselecciona si hay exactamente un chofer con saldo pendiente igual al importe.
			$exact = array();
			foreach ( $drivers as $d ) {
				$owed = (int) ( $d['debt']['pendiente'] ?? 0 );
				if ( $owed > 0 && abs( $owed - $amount ) < 0.5 ) {
					$exact[] = (int) $d['id'];
				}
			}
			if ( 1 === count( $exact ) ) {
				$res['suggestedId'] = $exact[0];
			}
		}
		$res['byId'] = $by_id;
		return $res;
	}

	/** POST /cvd/v1/palla/admin/sms-payment (MacroDroid / SMS Forwarder). */
	public static function rest_sms_payment( WP_REST_Request $request ): WP_REST_Response {
		$secret = self::sms_secret();
		$given  = trim( (string) $request->get_header( 'x_palla_sms_secret' ) );
		if ( '' === $given ) {
			$given = trim( (string) $request->get_param( 'secret' ) );
		}
		if ( '' === $given || ! hash_equals( $secret, $given ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Clave del receptor SMS no válida.' ), '' === $given ? 401 : 403 );
		}
		$text = '';
		foreach ( array( 'text', 'message', 'body', 'sms', 'msg', 'content', 'sms_body' ) as $k ) {
			$v = $request->get_param( $k );
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				$text = $v;
				break;
			}
		}
		if ( '' === $text ) {
			$raw = trim( (string) $request->get_body() );
			if ( '' !== $raw && '{' !== $raw[0] ) {
				$text = $raw;
			}
		}
		$sender = '';
		foreach ( array( 'sender', 'from', 'number', 'phone' ) as $k ) {
			$v = $request->get_param( $k );
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				$sender = sanitize_text_field( $v );
				break;
			}
		}
		// Si el reenviador manda remitente + texto por separado y el texto no trae el móvil, se añade.
		$p = self::sms_parse( $text );
		if ( ! $p['ok'] && '' === trim( $text ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Falta el texto del SMS (campo text, message, body o sms).' ), 400 );
		}
		if ( ! $p['ok'] ) {
			// Se guarda igual para revisión si trae importe; si no, se ignora sin error grave.
			if ( $p['amount'] <= 0 ) {
				return self::out( array( 'ok' => false, 'ignored' => true, 'message' => $p['error'] ), 422 );
			}
		}
		$tx = '' !== $p['txId'] ? $p['txId'] : 'SIN-TX-' . strtoupper( substr( md5( $p['masked'] ), 0, 10 ) );

		self::sms_lock();
		try {
			wp_cache_delete( self::SMS_LOG_OPT, 'options' );
			$log = self::sms_log();
			foreach ( $log as $e ) {
				if ( strtoupper( (string) ( $e['tx'] ?? '' ) ) === $tx ) {
					return self::out( array( 'ok' => true, 'duplicate' => true, 'status' => (string) ( $e['status'] ?? '' ) ) );
				}
			}
			$dec   = self::sms_decide( $p );
			$entry = array(
				'id'          => substr( md5( uniqid( '', true ) ), 0, 10 ),
				'tx'          => $tx,
				'sender8'     => (string) $p['sender8'],
				'senderLast4' => (string) $p['senderLast4'],
				'amount'      => (float) $p['amount'],
				'currency'    => (string) $p['currency'],
				'smsDate'     => (string) $p['smsDate'],
				'raw'         => (string) $p['masked'],
				'smsSender'   => mb_substr( $sender, 0, 40 ),
				'status'      => $dec['status'],
				'driverId'    => (int) $dec['driverId'],
				'suggestedId' => (int) $dec['suggestedId'],
				'reason'      => (string) $dec['reason'],
				'at'          => time(),
				'paymentId'   => '',
			);
			if ( 'matched_auto' === $dec['status'] ) {
				$r = self::record_payment_core( (int) $dec['driverId'], (int) round( (float) $p['amount'] ), 'transferencia', 'Auto SMS PAGOxMOVIL · Tx ' . $tx, 'Auto SMS' );
				if ( empty( $r['ok'] ) ) {
					$entry['status'] = 'pending_review';
					$entry['reason'] = (string) ( $r['message'] ?? 'No se pudo registrar solo.' );
				} else {
					$entry['paymentId'] = (string) $r['paymentId'];
				}
			}
			$log[] = $entry;
			self::sms_log_save( $log );
		} finally {
			self::sms_unlock();
		}
		return self::out( array( 'ok' => true, 'duplicate' => false, 'status' => $entry['status'], 'tx' => $tx ) );
	}

	private static function sms_entry_view( array $e, array $names ): array {
		$did = (int) ( $e['driverId'] ?? 0 );
		$sid = (int) ( $e['suggestedId'] ?? 0 );
		return array(
			'id'          => (string) ( $e['id'] ?? '' ),
			'tx'          => (string) ( $e['tx'] ?? '' ),
			'amount'      => (float) ( $e['amount'] ?? 0 ),
			'currency'    => (string) ( $e['currency'] ?? 'CUP' ),
			'senderLast4' => (string) ( $e['senderLast4'] ?? '' ),
			'smsDate'     => (string) ( $e['smsDate'] ?? '' ),
			'status'      => (string) ( $e['status'] ?? '' ),
			'driverId'    => $did,
			'driverName'  => $did && isset( $names[ $did ] ) ? $names[ $did ] : '',
			'suggestedId' => $sid,
			'reason'      => (string) ( $e['reason'] ?? '' ),
			'date'        => self::fmt_time( (int) ( $e['at'] ?? 0 ) ),
			'at'          => (int) ( $e['at'] ?? 0 ),
		);
	}

	private static function sms_payload(): array {
		$names = array();
		foreach ( self::all_drivers( array() ) as $d ) {
			$names[ (int) $d['id'] ] = (string) $d['name'];
		}
		$pending = array();
		$auto    = array();
		$recent  = array();
		foreach ( array_reverse( self::sms_log() ) as $e ) {
			$v = self::sms_entry_view( $e, $names );
			if ( 'pending_review' === $v['status'] ) {
				$pending[] = $v;
			} elseif ( in_array( $v['status'], array( 'matched_auto', 'matched_manual' ), true ) && count( $auto ) < 8 ) {
				$auto[] = $v;
			}
			if ( count( $recent ) < 5 && 'pending_review' !== $v['status'] ) {
				$recent[] = $v;
			}
		}
		$last = 0;
		foreach ( self::sms_log() as $e ) {
			$last = max( $last, (int) ( $e['at'] ?? 0 ) );
		}
		return array(
			'pending'    => $pending,
			'applied'    => $auto,
			'lastAt'     => $last ? self::fmt_time( $last ) : '',
			'total'      => count( self::sms_log() ),
			'webhookUrl' => self::sms_webhook_url(),
			'secretMask' => '••••••••••••' . substr( self::sms_secret(), -4 ),
		);
	}

	public static function rest_sms_confirm( WP_REST_Request $request ): WP_REST_Response {
		$id  = sanitize_key( (string) $request->get_param( 'id' ) );
		$uid = absint( $request->get_param( 'user_id' ) );
		if ( ! $uid || ! get_userdata( $uid ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Elige el chofer que hizo la transferencia.' ), 400 );
		}
		self::sms_lock();
		try {
			wp_cache_delete( self::SMS_LOG_OPT, 'options' );
			$log   = self::sms_log();
			$found = false;
			foreach ( $log as $i => $e ) {
				if ( (string) ( $e['id'] ?? '' ) !== $id ) {
					continue;
				}
				$found = true;
				if ( 'pending_review' !== ( $e['status'] ?? '' ) ) {
					return self::out( array( 'ok' => false, 'message' => 'Esa transferencia SMS ya se resolvió.' ), 409 );
				}
				$amount = (int) round( (float) ( $e['amount'] ?? 0 ) );
				$r      = self::record_payment_core( $uid, $amount, 'transferencia', 'SMS PAGOxMOVIL confirmado · Tx ' . (string) ( $e['tx'] ?? '' ), wp_get_current_user()->display_name );
				if ( empty( $r['ok'] ) ) {
					return self::out( array( 'ok' => false, 'message' => (string) ( $r['message'] ?? 'No se pudo registrar.' ) ), 400 );
				}
				$log[ $i ]['status']     = 'matched_manual';
				$log[ $i ]['driverId']   = $uid;
				$log[ $i ]['paymentId']  = (string) $r['paymentId'];
				$log[ $i ]['resolvedAt'] = time();
				$log[ $i ]['resolvedBy'] = get_current_user_id();
				self::sms_log_save( $log );
				$name = (string) $r['name'];
				break;
			}
		} finally {
			self::sms_unlock();
		}
		if ( empty( $found ) ) {
			return self::out( array( 'ok' => false, 'message' => 'Transferencia SMS no encontrada.' ), 404 );
		}
		return self::out( array( 'ok' => true, 'message' => 'Pago de ' . number_format( $amount, 0, ',', '.' ) . ' CUP registrado a ' . $name . '.' ) );
	}

	public static function rest_sms_discard( WP_REST_Request $request ): WP_REST_Response {
		$id = sanitize_key( (string) $request->get_param( 'id' ) );
		self::sms_lock();
		try {
			wp_cache_delete( self::SMS_LOG_OPT, 'options' );
			$log   = self::sms_log();
			$found = false;
			foreach ( $log as $i => $e ) {
				if ( (string) ( $e['id'] ?? '' ) === $id ) {
					$found = true;
					if ( 'pending_review' !== ( $e['status'] ?? '' ) ) {
						return self::out( array( 'ok' => false, 'message' => 'Esa transferencia SMS ya se resolvió.' ), 409 );
					}
					$log[ $i ]['status']     = 'discarded';
					$log[ $i ]['resolvedAt'] = time();
					$log[ $i ]['resolvedBy'] = get_current_user_id();
					self::sms_log_save( $log );
					break;
				}
			}
		} finally {
			self::sms_unlock();
		}
		if ( ! $found ) {
			return self::out( array( 'ok' => false, 'message' => 'Transferencia SMS no encontrada.' ), 404 );
		}
		return self::out( array( 'ok' => true, 'message' => 'Transferencia SMS descartada. No se registró ningún pago.' ) );
	}

	/** Devuelve la clave solo al admin con sesión (para el botón Copiar). No se registra en ningún log. */
	public static function rest_sms_secret( WP_REST_Request $request ): WP_REST_Response {
		$regen = rest_sanitize_boolean( $request->get_param( 'regenerate' ) );
		$s     = self::sms_secret( (bool) $regen );
		return self::out( array( 'ok' => true, 'secret' => $s, 'webhookUrl' => self::sms_webhook_url(), 'regenerated' => (bool) $regen ) );
	}

	/** Prueba del lector de SMS: solo simula, no guarda nada ni registra pagos. */
	public static function rest_sms_test( WP_REST_Request $request ): WP_REST_Response {
		$text = (string) $request->get_param( 'text' );
		if ( '' === trim( $text ) ) {
			$text = 'El titular del telefono 5353927963 le ha realizado una transferencia a la cuenta 9224069999999999 de 250.00 CUP. Nro. Transaccion EJEMPLO1812. Fecha: 18/12/2026.';
		}
		$p   = self::sms_parse( $text );
		$dec = $p['ok'] ? self::sms_decide( $p ) : array( 'status' => 'no_leido', 'reason' => $p['error'], 'driverId' => 0, 'suggestedId' => 0, 'byId' => array() );
		$dup = false;
		if ( '' !== $p['txId'] ) {
			foreach ( self::sms_log() as $e ) {
				if ( strtoupper( (string) ( $e['tx'] ?? '' ) ) === $p['txId'] ) {
					$dup = true;
				}
			}
		}
		$name = static function ( int $id ) use ( $dec ): string {
			return $id && isset( $dec['byId'][ $id ] ) ? (string) $dec['byId'][ $id ]['name'] : '';
		};
		return self::out( array(
			'ok'      => true,
			'dryRun'  => true,
			'parsed'  => array(
				'read'        => (bool) $p['ok'],
				'senderLast4' => $p['senderLast4'],
				'amount'      => $p['amount'],
				'currency'    => $p['currency'],
				'tx'          => $p['txId'],
				'smsDate'     => $p['smsDate'],
				'masked'      => $p['masked'],
				'error'       => $p['error'],
			),
			'decision' => array(
				'status'        => $dup ? 'duplicate' : $dec['status'],
				'driverName'    => $name( (int) $dec['driverId'] ),
				'suggestedName' => $name( (int) $dec['suggestedId'] ),
				'reason'        => $dup ? 'Esa transacción ya se recibió antes: no se duplicaría.' : (string) $dec['reason'],
			),
		) );
	}

}
