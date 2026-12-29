<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Oferta Grande «llave en mano» (modelo aprobado por Ernesto: 119 USD Grande / 49 USD Mini,
 * 2–3 cupos por semana, anticipo 50 %).
 * Rutas públicas: /llave-en-mano/ (landing), /llave-en-mano/reservar/ (calificación y reserva),
 * /llave-en-mano/listo/ (confirmación). REST: POST /wp-json/cvd/v1/turnkey/reserve.
 * Solicitudes en CPT privado cvd_turnkey_lead. No envía WhatsApp automáticamente. Marca blanca: 0 menciones a la plataforma.
 */
final class CVD_Seller_Turnkey {

	public const CPT          = 'cvd_turnkey_lead';
	private const NONCE       = 'cvd_turnkey_reserve_v1';
	private const VERSION     = '20261225a';
	private const PRICE_BIG   = 119.0;
	private const PRICE_MINI  = 49.0;
	private const WEEK_QUOTA  = 3;
	private const MAX_BYTES   = 5242880; // 5 MB por foto
	private const PRIVATE_DIR = 'cvd-turnkey-privado';

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), -2 );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'admin_init', array( __CLASS__, 'private_photo_gate' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'admin_column' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save_admin' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_photos' ) );
	}

	public static function register_cpt(): void {
		register_post_type( self::CPT, array(
			'labels'              => array(
				'name'          => 'Reservas llave en mano',
				'singular_name' => 'Reserva llave en mano',
				'menu_name'     => 'Llave en mano',
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => false,
			'show_in_nav_menus'   => false,
			'menu_icon'           => 'dashicons-store',
			'supports'            => array( 'title' ),
			'rewrite'             => false,
			'query_var'           => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		) );
	}

	public static function rewrites(): void {
		add_rewrite_rule( '^llave-en-mano/?$', 'index.php?cvd_turnkey=landing', 'top' );
		add_rewrite_rule( '^llave-en-mano/reservar/?$', 'index.php?cvd_turnkey=reservar', 'top' );
		add_rewrite_rule( '^llave-en-mano/listo/?$', 'index.php?cvd_turnkey=listo', 'top' );
		if ( self::VERSION !== (string) get_option( 'cvd_turnkey_rewrite_ver' ) ) {
			flush_rewrite_rules( false );
			update_option( 'cvd_turnkey_rewrite_ver', self::VERSION, false );
		}
	}

	public static function query_vars( array $vars ): array {
		$vars[] = 'cvd_turnkey';
		return $vars;
	}

	private static function request_path(): string {
		$path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home && '/' !== $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return trim( rawurldecode( $path ), '/' );
	}

	public static function route(): void {
		$path = self::request_path();
		if ( 'llave-en-mano' !== $path && 0 !== strpos( $path, 'llave-en-mano/' ) ) {
			return;
		}
		$view = 'landing';
		if ( 'llave-en-mano/reservar' === $path ) {
			$view = 'reservar';
		} elseif ( 'llave-en-mano/listo' === $path ) {
			$view = 'listo';
		} elseif ( 'llave-en-mano' !== $path ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		do_action( 'litespeed_control_set_nocache', 'llave-en-mano' );
		nocache_headers();
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) { $wp_query->is_404 = false; }
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		if ( 'landing' !== $view ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		if ( 'reservar' === $view ) {
			self::render_reserve();
		} elseif ( 'listo' === $view ) {
			self::render_done();
		} else {
			self::render_landing();
		}
		exit;
	}

	public static function rest(): void {
		register_rest_route( 'cvd/v1', '/turnkey/reserve', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_reserve' ),
			'permission_callback' => '__return_true',
		) );
	}

	/* ------------------------------------------------------------ datos */

	/** Tasa ElToque real del plugin (pago_cup = elToque del día, sin los +10 de la tasa de venta). */
	public static function eltoque_rate(): float {
		if ( class_exists( 'CVD_Daily_Rates' ) && method_exists( 'CVD_Daily_Rates', 'pay_rate' ) ) {
			$r = CVD_Daily_Rates::pay_rate();
			if ( $r && $r > 0 ) { return (float) $r; }
		}
		return 0.0;
	}

	public static function rate_time_label(): string {
		if ( class_exists( 'CVD_Daily_Rates' ) ) {
			$r = CVD_Daily_Rates::get();
			if ( ! empty( $r['updated_at'] ) ) {
				return wp_date( 'd/m/Y H:i', (int) $r['updated_at'], new DateTimeZone( 'America/Havana' ) );
			}
		}
		return '';
	}

	private static function packs(): array {
		return array(
			'grande' => array( 'label' => 'Oferta Grande · 25 prod.', 'total' => self::PRICE_BIG ),
			'mini'   => array( 'label' => 'Pack Mini · 10 prod.', 'total' => self::PRICE_MINI ),
		);
	}

	private static function amounts( string $pack, float $rate ): array {
		$packs = self::packs();
		$p     = $packs[ $pack ] ?? $packs['grande'];
		$adv   = round( $p['total'] * 0.5, 2 );
		return array(
			'pack'        => isset( $packs[ $pack ] ) ? $pack : 'grande',
			'packLabel'   => $p['label'],
			'totalUsd'    => $p['total'],
			'advanceUsd'  => $adv,
			'balanceUsd'  => round( $p['total'] - $adv, 2 ),
			'rate'        => $rate,
			'advanceCup'  => $rate > 0 ? (int) round( $adv * $rate ) : null,
			'totalCup'    => $rate > 0 ? (int) round( $p['total'] * $rate ) : null,
		);
	}

	/** Cupos de la semana (lunes a domingo, hora de Cuba) = 3 − reservas con anticipo confirmado. */
	public static function quota_left(): int {
		$now   = new DateTimeImmutable( 'now', new DateTimeZone( 'America/Havana' ) );
		$start = $now->modify( 'monday this week' )->setTime( 0, 0, 0 );
		$end   = $start->modify( '+7 days' );
		$ids   = get_posts( array(
			'post_type'      => self::CPT,
			'post_status'    => array( 'private', 'publish', 'draft' ),
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'meta_key'       => '_cvd_tk_advance',
			'meta_value'     => 'confirmado',
		) );
		$used = 0;
		foreach ( $ids as $id ) {
			$at = (int) get_post_meta( $id, '_cvd_tk_advance_at', true );
			if ( $at >= $start->getTimestamp() && $at < $end->getTimestamp() ) { $used++; }
		}
		return max( 0, self::WEEK_QUOTA - $used );
	}

	private static function attention_phone(): string {
		$p = preg_replace( '/\D+/', '', (string) get_option( 'cvd_central_whatsapp', '' ) );
		return $p ? (string) $p : '';
	}

	private static function asset_url( string $file ): string {
		$up = wp_upload_dir();
		return trailingslashit( $up['baseurl'] ) . 'llave-en-mano/' . $file;
	}

	private static function private_dir(): string {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . self::PRIVATE_DIR;
	}

	private static function client_ip(): string {
		return (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
	}

	/* ------------------------------------------------------------ REST */

	private static function fail( string $msg, int $status, string $field = '' ): WP_REST_Response {
		$r = new WP_REST_Response( array( 'ok' => false, 'error' => $msg, 'field' => $field ), $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	public static function rest_reserve( WP_REST_Request $req ) {
		// Honeypot
		if ( '' !== trim( (string) $req->get_param( 'website_url' ) ) ) {
			return self::fail( 'No se pudo procesar tu solicitud.', 400 );
		}
		$nonce = (string) $req->get_param( '_nonce' );
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return self::fail( 'La página caducó. Recárgala e inténtalo de nuevo.', 403 );
		}

		$ip    = self::client_ip();
		$ipkey = 'cvd_tk_ip_' . md5( $ip );
		$iph   = (int) get_transient( $ipkey );
		if ( $iph >= 6 ) {
			return self::fail( 'Demasiadas solicitudes desde esta conexión. Espera un rato y vuelve a probar.', 429 );
		}

		$name = trim( sanitize_text_field( (string) $req->get_param( 'business' ) ) );
		if ( mb_strlen( $name ) < 2 || mb_strlen( $name ) > 60 ) {
			return self::fail( 'Escribe el nombre de tu negocio (2 a 60 caracteres).', 422, 'business' );
		}
		$phone = preg_replace( '/\D+/', '', (string) $req->get_param( 'whatsapp' ) );
		if ( 10 === strlen( (string) $phone ) && 0 === strpos( (string) $phone, '53' ) ) {
			$phone = substr( (string) $phone, 2 );
		}
		if ( 8 !== strlen( (string) $phone ) || '5' !== $phone[0] ) {
			return self::fail( 'Revisa tu WhatsApp: 8 dígitos después de +53, empieza por 5.', 422, 'whatsapp' );
		}
		$wa = '+53' . $phone;

		$wakey = 'cvd_tk_wa_' . md5( $wa );
		$wah   = (int) get_transient( $wakey );
		if ( $wah >= 3 ) {
			return self::fail( 'Ya recibimos varias solicitudes de este WhatsApp. Te contactaremos pronto.', 429, 'whatsapp' );
		}

		$catalog = (string) $req->get_param( 'catalog' );
		if ( ! in_array( $catalog, array( '5-10', '11-25', '25+' ), true ) ) {
			return self::fail( 'Elige cuántos productos tienes.', 422, 'catalog' );
		}
		$sales = (string) $req->get_param( 'sales' );
		if ( ! in_array( $sales, array( '1-5', '6-20', '20+' ), true ) ) {
			return self::fail( 'Elige tus ventas por semana.', 422, 'sales' );
		}
		$pack = (string) $req->get_param( 'pack' );
		if ( ! in_array( $pack, array( 'grande', 'mini' ), true ) ) {
			return self::fail( 'Elige tu pack.', 422, 'pack' );
		}
		$pay = (string) $req->get_param( 'payment' );
		if ( ! in_array( $pay, array( 'usd', 'zelle', 'transfermovil' ), true ) ) {
			return self::fail( 'Elige cómo pagas el anticipo del 50 %.', 422, 'payment' );
		}

		$files = $req->get_file_params();
		$list  = array();
		if ( isset( $files['photos'] ) && is_array( $files['photos'] ) ) {
			$f = $files['photos'];
			if ( isset( $f['name'] ) && is_array( $f['name'] ) ) {
				foreach ( array_keys( $f['name'] ) as $i ) {
					$list[] = array(
						'name'     => (string) $f['name'][ $i ],
						'tmp_name' => (string) $f['tmp_name'][ $i ],
						'error'    => (int) $f['error'][ $i ],
						'size'     => (int) $f['size'][ $i ],
					);
				}
			} else {
				$list[] = $f;
			}
		}
		$list = array_values( array_filter( $list, static fn( $x ) => UPLOAD_ERR_NO_FILE !== (int) ( $x['error'] ?? UPLOAD_ERR_NO_FILE ) ) );
		if ( 3 !== count( $list ) ) {
			return self::fail( 'Sube exactamente 3 fotos de referencia.', 422, 'photos' );
		}
		$allowed = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		foreach ( $list as $f ) {
			if ( UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( (string) $f['tmp_name'] ) ) {
				return self::fail( 'No se pudo leer una de las fotos. Vuelve a subirla.', 422, 'photos' );
			}
			if ( (int) $f['size'] <= 0 || (int) $f['size'] > self::MAX_BYTES ) {
				return self::fail( 'Cada foto debe pesar 5 MB o menos.', 422, 'photos' );
			}
			$chk = wp_check_filetype_and_ext( (string) $f['tmp_name'], (string) $f['name'], $allowed );
			if ( empty( $chk['type'] ) || ! in_array( $chk['type'], array_values( $allowed ), true ) ) {
				return self::fail( 'Solo aceptamos fotos JPG, PNG o WebP.', 422, 'photos' );
			}
			$info = @getimagesize( (string) $f['tmp_name'] ); // phpcs:ignore
			if ( ! $info || empty( $info['mime'] ) || ! in_array( $info['mime'], array_values( $allowed ), true ) ) {
				return self::fail( 'Solo aceptamos fotos JPG, PNG o WebP.', 422, 'photos' );
			}
		}

		$dir = self::private_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		self::protect_dir( $dir );

		$lead_id = wp_insert_post( array(
			'post_type'   => self::CPT,
			'post_status' => 'private',
			'post_title'  => $name . ' · ' . $wa,
		), true );
		if ( is_wp_error( $lead_id ) || ! $lead_id ) {
			return self::fail( 'No se pudo guardar tu solicitud. Inténtalo de nuevo.', 500 );
		}
		$lead_id = (int) $lead_id;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$saved = array();
		foreach ( $list as $i => $f ) {
			$ext  = 'image/png' === (string) ( getimagesize( (string) $f['tmp_name'] )['mime'] ?? '' ) ? 'png' : ( 'image/webp' === (string) ( getimagesize( (string) $f['tmp_name'] )['mime'] ?? '' ) ? 'webp' : 'jpg' );
			$dest = $dir . '/' . $lead_id . '-' . ( $i + 1 ) . '-' . wp_generate_password( 20, false, false ) . '.' . $ext;
			if ( ! @move_uploaded_file( (string) $f['tmp_name'], $dest ) ) { // phpcs:ignore
				foreach ( $saved as $s ) { @unlink( $s ); } // phpcs:ignore
				wp_delete_post( $lead_id, true );
				return self::fail( 'No se pudieron guardar las fotos. Inténtalo de nuevo.', 500, 'photos' );
			}
			@chmod( $dest, 0640 ); // phpcs:ignore
			$saved[] = $dest;
		}

		$rate = self::eltoque_rate();
		$amt  = self::amounts( $pack, $rate );
		// Todas las opciones del formulario son ≥ 5 productos: calificado. Prioritario si catálogo mayor o ventas ≥ 6.
		$qual = 'calificado';
		$prio = in_array( $catalog, array( '11-25', '25+' ), true ) || in_array( $sales, array( '6-20', '20+' ), true );
		$token = wp_generate_password( 32, false, false );

		update_post_meta( $lead_id, '_cvd_tk_status', 'nuevo' );
		update_post_meta( $lead_id, '_cvd_tk_advance', 'pendiente' );
		update_post_meta( $lead_id, '_cvd_tk_business', $name );
		update_post_meta( $lead_id, '_cvd_tk_whatsapp', $wa );
		update_post_meta( $lead_id, '_cvd_tk_catalog', $catalog );
		update_post_meta( $lead_id, '_cvd_tk_sales', $sales );
		update_post_meta( $lead_id, '_cvd_tk_pack', $pack );
		update_post_meta( $lead_id, '_cvd_tk_payment', $pay );
		update_post_meta( $lead_id, '_cvd_tk_qualification', $qual );
		update_post_meta( $lead_id, '_cvd_tk_priority', $prio ? 'prioritario' : 'normal' );
		update_post_meta( $lead_id, '_cvd_tk_total_usd', $amt['totalUsd'] );
		update_post_meta( $lead_id, '_cvd_tk_advance_usd', $amt['advanceUsd'] );
		update_post_meta( $lead_id, '_cvd_tk_balance_usd', $amt['balanceUsd'] );
		update_post_meta( $lead_id, '_cvd_tk_rate', $rate );
		update_post_meta( $lead_id, '_cvd_tk_rate_at', self::rate_time_label() );
		update_post_meta( $lead_id, '_cvd_tk_advance_cup', null === $amt['advanceCup'] ? '' : $amt['advanceCup'] );
		update_post_meta( $lead_id, '_cvd_tk_photos', array_map( 'basename', $saved ) );
		update_post_meta( $lead_id, '_cvd_tk_token', hash( 'sha256', $token ) );
		update_post_meta( $lead_id, '_cvd_tk_ip_hash', md5( $ip . wp_salt() ) );
		update_post_meta( $lead_id, '_cvd_tk_created', wp_date( 'Y-m-d H:i:s', time(), new DateTimeZone( 'America/Havana' ) ) );
		wp_set_object_terms( $lead_id, array( 'nuevo', $qual ), 'cvd_tk_estado', false );

		set_transient( $ipkey, $iph + 1, HOUR_IN_SECONDS );
		set_transient( $wakey, $wah + 1, DAY_IN_SECONDS );

		$code = 'LM-' . $lead_id;
		$resp = new WP_REST_Response( array(
			'ok'        => true,
			'lead_id'   => $lead_id,
			'code'      => $code,
			'status'    => 'nuevo',
			'qualification' => $qual,
			'amounts'   => $amt,
			'payment'   => $pay,
			'rateLabel' => self::rate_time_label(),
			'waUrl'     => self::wa_url( $lead_id, $name, $pack, $amt ),
			'doneUrl'   => home_url( '/llave-en-mano/listo/?r=' . $lead_id . '&t=' . rawurlencode( $token ) ),
		), 201 );
		$resp->header( 'Cache-Control', 'no-store' );
		return $resp;
	}

	private static function wa_url( int $lead_id, string $name, string $pack, array $amt ): string {
		$packs = self::packs();
		$label = $packs[ $pack ]['label'] ?? $packs['grande']['label'];
		$text  = "Hola, reservé mi cupo llave en mano.\n"
			. 'Reserva: LM-' . $lead_id . "\n"
			. 'Negocio: ' . $name . "\n"
			. 'Pack: ' . $label . ' · ' . number_format( (float) $amt['totalUsd'], 0 ) . " USD\n"
			. 'Anticipo 50 %: ' . number_format( (float) $amt['advanceUsd'], 2, ',', '' ) . " USD\n"
			. 'Les envío mi catálogo: fotos, precios y existencias.';
		$phone = self::attention_phone();
		return 'https://wa.me/' . $phone . '?text=' . rawurlencode( $text );
	}

	private static function protect_dir( string $dir ): void {
		$ht = $dir . '/.htaccess';
		if ( ! file_exists( $ht ) ) {
			@file_put_contents( $ht, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		}
	}

	/** Fotos privadas visibles solo para administradores: ?cvd_tk_photo=ID&n=1 */
	public static function private_photo_gate(): void {
		if ( empty( $_GET['cvd_tk_photo'] ) ) { // phpcs:ignore
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin acceso.', 403 );
		}
		$id = absint( $_GET['cvd_tk_photo'] ); // phpcs:ignore
		$n  = max( 1, min( 3, absint( $_GET['n'] ?? 1 ) ) ); // phpcs:ignore
		$ph = (array) get_post_meta( $id, '_cvd_tk_photos', true );
		$file = isset( $ph[ $n - 1 ] ) ? self::private_dir() . '/' . basename( (string) $ph[ $n - 1 ] ) : '';
		if ( '' === $file || ! is_file( $file ) ) {
			wp_die( 'Foto no encontrada.', 404 );
		}
		$mime = (string) ( wp_check_filetype( $file )['type'] ?: 'image/jpeg' );
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Robots-Tag: noindex, nofollow' );
		readfile( $file ); // phpcs:ignore
		exit;
	}

	public static function delete_photos( $post_id ): void {
		if ( self::CPT !== get_post_type( $post_id ) ) { return; }
		foreach ( (array) get_post_meta( $post_id, '_cvd_tk_photos', true ) as $p ) {
			$f = self::private_dir() . '/' . basename( (string) $p );
			if ( is_file( $f ) ) { @unlink( $f ); } // phpcs:ignore
		}
	}

	/* ------------------------------------------------------------ admin */

	public static function admin_columns( array $cols ): array {
		return array(
			'cb'       => $cols['cb'] ?? '<input type="checkbox" />',
			'title'    => 'Negocio',
			'tk_wa'    => 'WhatsApp',
			'tk_pack'  => 'Pack',
			'tk_pay'   => 'Pago anticipo',
			'tk_qual'  => 'Calificación',
			'tk_state' => 'Estado',
			'date'     => 'Fecha',
		);
	}

	public static function admin_column( string $col, int $id ): void {
		$map = array(
			'tk_wa'    => '_cvd_tk_whatsapp',
			'tk_pack'  => '_cvd_tk_pack',
			'tk_pay'   => '_cvd_tk_payment',
			'tk_qual'  => '_cvd_tk_qualification',
			'tk_state' => '_cvd_tk_status',
		);
		if ( isset( $map[ $col ] ) ) {
			echo esc_html( (string) get_post_meta( $id, $map[ $col ], true ) );
			if ( 'tk_qual' === $col && 'prioritario' === get_post_meta( $id, '_cvd_tk_priority', true ) ) {
				echo ' · prioritario';
			}
		}
	}

	public static function meta_boxes(): void {
		add_meta_box( 'cvd_tk_detail', 'Detalle de la reserva', array( __CLASS__, 'meta_box' ), self::CPT, 'normal', 'high' );
	}

	public static function meta_box( WP_Post $post ): void {
		$id = $post->ID;
		wp_nonce_field( 'cvd_tk_admin_' . $id, 'cvd_tk_admin_nonce' );
		$rows = array(
			'Negocio' => '_cvd_tk_business', 'WhatsApp' => '_cvd_tk_whatsapp', 'Productos' => '_cvd_tk_catalog',
			'Ventas/semana' => '_cvd_tk_sales', 'Pack' => '_cvd_tk_pack', 'Forma de pago' => '_cvd_tk_payment',
			'Calificación' => '_cvd_tk_qualification', 'Prioridad' => '_cvd_tk_priority', 'Total USD' => '_cvd_tk_total_usd',
			'Anticipo USD' => '_cvd_tk_advance_usd', 'Saldo USD' => '_cvd_tk_balance_usd', 'Tasa ElToque' => '_cvd_tk_rate',
			'Hora de la tasa' => '_cvd_tk_rate_at', 'Anticipo CUP' => '_cvd_tk_advance_cup', 'Recibida' => '_cvd_tk_created',
		);
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $label => $key ) {
			echo '<tr><th style="width:180px">' . esc_html( $label ) . '</th><td>' . esc_html( (string) get_post_meta( $id, $key, true ) ) . '</td></tr>';
		}
		echo '</tbody></table><p><b>Fotos de referencia:</b><br>';
		foreach ( (array) get_post_meta( $id, '_cvd_tk_photos', true ) as $i => $p ) {
			$url = admin_url( '?cvd_tk_photo=' . $id . '&n=' . ( $i + 1 ) );
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="" style="width:120px;height:120px;object-fit:cover;border:1px solid #ddd;margin:4px"></a>';
		}
		echo '</p>';
		$status  = (string) get_post_meta( $id, '_cvd_tk_status', true );
		$advance = (string) get_post_meta( $id, '_cvd_tk_advance', true );
		echo '<p><label>Estado <select name="cvd_tk_status">';
		foreach ( array( 'nuevo', 'contactado', 'en_produccion', 'entregado', 'descartado' ) as $s ) {
			echo '<option value="' . esc_attr( $s ) . '"' . selected( $status, $s, false ) . '>' . esc_html( $s ) . '</option>';
		}
		echo '</select></label> &nbsp; <label>Anticipo <select name="cvd_tk_advance">';
		foreach ( array( 'pendiente', 'confirmado' ) as $s ) {
			echo '<option value="' . esc_attr( $s ) . '"' . selected( $advance, $s, false ) . '>' . esc_html( $s ) . '</option>';
		}
		echo '</select></label></p>';
	}

	public static function save_admin( int $id ): void {
		if ( ! isset( $_POST['cvd_tk_admin_nonce'] ) || ! wp_verify_nonce( (string) wp_unslash( $_POST['cvd_tk_admin_nonce'] ), 'cvd_tk_admin_' . $id ) ) { // phpcs:ignore
			return;
		}
		if ( ! current_user_can( 'edit_post', $id ) ) { return; }
		$st = sanitize_key( (string) wp_unslash( $_POST['cvd_tk_status'] ?? '' ) ); // phpcs:ignore
		if ( in_array( $st, array( 'nuevo', 'contactado', 'en_produccion', 'entregado', 'descartado' ), true ) ) {
			update_post_meta( $id, '_cvd_tk_status', $st );
		}
		$ad = sanitize_key( (string) wp_unslash( $_POST['cvd_tk_advance'] ?? '' ) ); // phpcs:ignore
		if ( in_array( $ad, array( 'pendiente', 'confirmado' ), true ) ) {
			$prev = (string) get_post_meta( $id, '_cvd_tk_advance', true );
			update_post_meta( $id, '_cvd_tk_advance', $ad );
			if ( 'confirmado' === $ad && 'confirmado' !== $prev ) {
				update_post_meta( $id, '_cvd_tk_advance_at', time() );
			}
		}
	}

	/* ------------------------------------------------------------ vistas */

	private static function money( float $v, bool $decimals = true ): string {
		return number_format( $v, $decimals ? 2 : 0, ',', '.' );
	}

	private static function cup( int $v ): string {
		return number_format( $v, 0, ',', '.' );
	}

	private static function head( string $title, string $desc, bool $index, string $canonical ): void {
		$og = self::asset_url( 'demo-nana-esencia.jpg' );
		?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#14453D">
<title><?php echo esc_html( $title ); ?></title>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
<meta name="robots" content="<?php echo $index ? 'index, follow' : 'noindex, nofollow'; ?>">
<link rel="canonical" href="<?php echo esc_url( $canonical ); ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="es_ES">
<meta property="og:site_name" content="Tiendas">
<meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
<meta property="og:url" content="<?php echo esc_url( $canonical ); ?>">
<meta property="og:image" content="<?php echo esc_url( $og ); ?>">
<meta name="twitter:card" content="summary_large_image">
<?php self::css(); ?>
</head>
<body>
<?php
	}

	private static function css(): void {
		?>
<style>
:root{--bg:#FFFFFF;--surf:#F8FAFC;--line:#E2E8F0;--ink:#0F172A;--muted:#64748B;--brand:#14453D;--brand-soft:#EAF2EF;--accent:#C97A2B;--err:#B91C1C}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.45 -apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;overflow-x:hidden}
a{color:inherit}
button,input{font:inherit}
button{cursor:pointer}
[hidden]{display:none!important}
.wrap{max-width:520px;margin:0 auto}
.hdr{background:#fff;border-bottom:1px solid var(--line)}
.hdr-in{max-width:520px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;padding:12px 18px;min-height:58px}
.logo{display:flex;align-items:center;gap:12px;text-decoration:none;font-weight:700;font-size:19px;letter-spacing:-.02em}
.logo-mark{width:34px;height:34px;border-radius:50%;border:1.5px solid var(--brand);color:var(--brand);display:flex;align-items:center;justify-content:center}
.logo-sep{width:1px;height:20px;background:#CBD5E1}
.hdr-link{color:var(--ink);font-weight:500;font-size:15px;text-decoration:underline;text-underline-offset:4px;padding:8px 2px}
.back{width:36px;height:36px;border:0;background:transparent;color:var(--ink);display:flex;align-items:center;justify-content:center;margin-left:-8px;text-decoration:none}
.hdr-title{font-weight:700;font-size:18px;letter-spacing:-.01em;flex:1;margin-left:6px}
.hdr-step{font-size:13px;color:var(--muted)}

/* Hero */
.hero{background:linear-gradient(165deg,#14453D 0%,#0F3A33 100%);color:#fff;padding:26px 18px 22px;overflow:hidden}
.hero-in{max-width:520px;margin:0 auto;display:grid;grid-template-columns:1.25fr .95fr;gap:10px;align-items:center}
.pill-cupo{display:inline-flex;align-items:center;border:1px solid rgba(255,255,255,.55);border-radius:999px;padding:5px 12px;font-size:12.5px;font-weight:500;color:#fff;margin-bottom:14px;white-space:nowrap}
.hero h1{margin:0;font-size:27px;line-height:1.12;font-weight:800;letter-spacing:-.025em}
.hero p{margin:14px 0 0;font-size:15px;line-height:1.4;color:#E2E8F0}
.phone-stage{display:flex;flex-direction:column;align-items:center;gap:6px}
.phone{display:block;width:100%;max-width:150px;border-radius:20px;border:4px solid #0B1220;background:#fff;overflow:hidden;box-shadow:0 14px 30px rgba(0,0,0,.35);transform:rotate(2deg);aspect-ratio:647/1180}
.phone img{display:block;width:100%;height:100%;object-fit:cover;object-position:top}
.demo-lbl{font-size:12px;color:#E2E8F0}
@media(max-width:350px){.hero h1{font-size:24px}.pill-cupo{font-size:11.5px}}

.sec{max-width:520px;margin:0 auto;padding:22px 18px 0}
.sec h2{margin:0 0 12px;font-size:21px;font-weight:800;letter-spacing:-.02em}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px}
.ba{display:grid;grid-template-columns:1fr 26px 1fr;gap:8px;align-items:center}
.ba figure{margin:0;background:var(--surf);border:1px solid var(--line);border-radius:14px;overflow:hidden}
.ba img{display:block;width:100%;height:auto;aspect-ratio:1/1;object-fit:contain;background:#fff}
.ba figcaption{background:#EEF2F6;text-align:center;font-size:13px;color:#334155;padding:7px 4px}
.ba .arrow{display:flex;justify-content:center;color:var(--brand)}
.inc{list-style:none;margin:0;padding:0;border:1px solid var(--line);border-radius:16px;overflow:hidden}
.inc li{display:flex;align-items:center;gap:12px;padding:11px 14px;border-bottom:1px solid var(--line);font-size:15px}
.inc li:last-child{border-bottom:0}
.chk{flex:none;width:22px;height:22px;border-radius:50%;background:var(--brand);color:#fff;display:flex;align-items:center;justify-content:center}
.price .k{font-size:13px;color:var(--muted)}
.price .big{font-size:38px;font-weight:800;letter-spacing:-.03em;line-height:1.05;margin:2px 0 4px}
.price .half{font-size:14.5px;color:#334155}
.price hr{border:0;border-top:1px solid var(--line);margin:12px 0}
.price .mini{font-size:13.5px;color:#334155}
.cta-bar{position:static;max-width:520px;margin:0 auto;padding:18px 18px 32px}
.cta-bar .wrap{max-width:484px}
.btn{display:flex;align-items:center;justify-content:center;width:100%;min-height:48px;border-radius:12px;border:0;background:var(--brand);color:#fff;font-weight:700;font-size:16px;text-decoration:none;letter-spacing:-.01em}
.btn:active{transform:scale(.99)}
.btn[disabled]{opacity:.55}

/* Reserva */
.rbody{background:var(--surf);min-height:100vh;padding-bottom:28px}
.form{max-width:520px;margin:0 auto;padding:14px 18px 0}
.cupo-line{display:inline-flex;align-items:center;gap:8px;font-size:13.5px;color:#334155;margin:2px 0 14px}
.dot{width:8px;height:8px;border-radius:50%;background:#16A34A}
.fld{margin:0 0 18px}
.fld>label,.lbl{display:block;font-weight:700;font-size:15px;margin:0 0 8px}
.inp{width:100%;min-height:48px;border:1px solid var(--line);border-radius:12px;background:#fff;padding:0 14px;font-size:15px;color:var(--ink);outline:none}
.inp:focus{border-color:var(--brand)}
.inp::placeholder{color:#94A3B8}
.wa{display:flex;border:1px solid var(--line);border-radius:12px;background:#fff;overflow:hidden}
.wa span{display:flex;align-items:center;padding:0 14px;font-weight:700;border-right:1px solid var(--line);background:#fff}
.wa input{flex:1;min-width:0;border:0;outline:none;min-height:48px;padding:0 14px;font-size:15px;letter-spacing:.04em}
.seg{display:grid;grid-template-columns:repeat(3,1fr);border:1px solid var(--line);border-radius:12px;overflow:hidden;background:#fff}
.seg button{min-height:46px;border:0;background:transparent;color:var(--ink);font-size:15px;border-right:1px solid var(--line)}
.seg button:last-child{border-right:0}
.seg button.on{background:var(--brand);color:#fff;font-weight:700}
.pack{display:flex;align-items:center;gap:10px;width:100%;text-align:left;border:1px solid var(--line);border-radius:14px;background:#fff;padding:12px 14px;margin-bottom:8px;color:var(--ink)}
.pack.on{border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand)}
.pack .pt{flex:1;min-width:0}
.pack b{display:block;font-size:15.5px}
.pack small{display:block;font-size:12.5px;color:var(--muted);margin-top:2px}
.pack .pp{font-weight:800;font-size:15px;white-space:nowrap}
.radio{flex:none;width:22px;height:22px;border-radius:50%;border:1.5px solid #CBD5E1;display:flex;align-items:center;justify-content:center;color:#fff}
.pack.on .radio,.pay label.on .radio{background:var(--brand);border-color:var(--brand)}
.photos{display:grid;grid-template-columns:1.15fr .8fr .8fr .8fr;gap:8px}
.drop{border:1.5px dashed #CBD5E1;border-radius:12px;background:#fff;min-height:92px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;color:#334155;font-size:13px;padding:6px}
.thumb{position:relative;border-radius:12px;overflow:hidden;background:#EEF2F6;min-height:92px;border:1px solid var(--line)}
.thumb img{display:block;width:100%;height:100%;object-fit:cover;aspect-ratio:1/1}
.thumb button{position:absolute;top:4px;right:4px;width:22px;height:22px;border-radius:50%;border:0;background:rgba(15,23,42,.75);color:#fff;font-size:13px;line-height:1}
.pay{border:1px solid var(--line);border-radius:14px;background:#fff;overflow:hidden}
.pay label{display:flex;align-items:center;gap:12px;padding:13px 14px;border-bottom:1px solid var(--line);font-size:15px;cursor:pointer}
.pay label:last-child{border-bottom:0}
.pay input{position:absolute;opacity:0;pointer-events:none}
.cupcalc{margin-top:8px;border:1px solid var(--line);border-radius:12px;background:#fff;padding:10px 14px;font-size:13.5px;color:#334155}
.cupcalc b{color:var(--ink)}
.err{color:var(--err);font-size:13px;margin:6px 0 0}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.submit{margin-top:6px}

/* Confirmación */
.done{max-width:520px;margin:0 auto;padding:34px 18px 30px}
.ok-ico{width:70px;height:70px;border-radius:50%;border:2.5px solid var(--brand);color:var(--brand);display:flex;align-items:center;justify-content:center;margin:0 auto 18px}
.done h1{margin:0;text-align:center;font-size:34px;font-weight:800;letter-spacing:-.03em}
.done .sub{margin:8px 0 24px;text-align:center;color:#475569;font-size:15px}
.summ{border:1px solid var(--line);border-radius:16px;background:var(--surf);padding:16px}
.summ h2{margin:0 0 10px;font-size:22px;font-weight:800;letter-spacing:-.02em}
.srow2{display:flex;justify-content:space-between;gap:10px;padding:9px 0;font-size:15px;border-bottom:1px solid var(--line)}
.srow2 b{font-weight:700;white-space:nowrap}
.srow2.total{border-top:1px solid var(--line)}
.note{margin:10px 0 0;font-size:13px;color:var(--muted)}
.cupline{margin:8px 0 0;font-size:13.5px;color:#334155}
.done .btn{margin-top:18px}
.back-end{margin-top:30px}
.back-end h2{margin:0 0 12px;font-size:22px;font-weight:800;letter-spacing:-.02em}
.bcard{display:flex;align-items:center;gap:14px;width:100%;text-align:left;border:1px solid var(--line);border-radius:14px;background:var(--surf);padding:12px 14px;margin-bottom:10px;color:var(--ink)}
.bico{flex:none;width:46px;height:46px;border-radius:12px;background:#fff;border:1px solid var(--line);display:flex;align-items:center;justify-content:center;color:var(--brand)}
.bcard b{display:block;font-size:15.5px}
.bcard small{display:block;font-size:13px;color:var(--muted);margin-top:2px}
.sheet-bk{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:50;display:flex;align-items:flex-end;justify-content:center}
.sheet{background:#fff;width:100%;max-width:520px;border-radius:18px 18px 0 0;padding:20px 18px calc(20px + env(safe-area-inset-bottom))}
.sheet h3{margin:0 0 8px;font-size:18px}
.sheet p{margin:0 0 16px;color:#475569;font-size:14.5px}
.btn-out{display:flex;align-items:center;justify-content:center;width:100%;min-height:46px;border-radius:12px;border:1px solid var(--line);background:#fff;color:var(--ink);font-weight:600}
</style>
		<?php
	}

	private static function header_brand(): void {
		?>
<header class="hdr"><div class="hdr-in">
  <a class="logo" href="<?php echo esc_url( home_url( '/llave-en-mano/' ) ); ?>">
    <span class="logo-mark" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/><path d="M10 20v-5h4v5"/></svg></span>
    <span class="logo-sep"></span><span>Tiendas</span>
  </a>
  <a class="hdr-link" href="<?php echo esc_url( home_url( '/crear-tienda/#entrar' ) ); ?>">Entrar</a>
</div></header>
		<?php
	}

	private static function render_landing(): void {
		$left = self::quota_left();
		$full = $left <= 0;
		self::head( 'Tiendas · Tu negocio listo para vender como marca grande en 48 h', 'Nosotros montamos tu tienda. Tú solo apruebas. Branding, 3 logos, hasta 25 fotos de estudio, variantes, pagos y envíos en 48 h.', true, home_url( '/llave-en-mano/' ) );
		self::header_brand();
		$check = '<span class="chk" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>';
		?>
<section class="hero"><div class="hero-in">
  <div>
    <span class="pill-cupo"><?php echo $full ? 'Cupos de esta semana completos' : 'Solo 2–3 cupos por semana'; ?></span>
    <h1>Tu negocio listo para vender como marca grande en 48 h</h1>
    <p>Nosotros montamos tu tienda.<br>Tú solo apruebas.</p>
  </div>
  <div class="phone-stage">
    <a class="phone" href="<?php echo esc_url( home_url( '/nana-esencia/' ) ); ?>" aria-label="Ver la demo real"><img src="<?php echo esc_url( self::asset_url( 'demo-nana-esencia.jpg' ) ); ?>" alt="Demo real de una tienda en el móvil" width="647" height="1180"></a>
    <span class="demo-lbl">Demo real</span>
  </div>
</div></section>

<section class="sec">
  <h2>Antes / Después</h2>
  <div class="card ba">
    <figure><img src="<?php echo esc_url( self::asset_url( 'antes-tinte-oggy.jpg' ) ) . '?v=2'; ?>" alt="Foto casera del tinte Oggy" width="900" height="900" loading="lazy"><figcaption>Foto casera</figcaption></figure>
    <div class="arrow" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="12" x2="20" y2="12"/><polyline points="14 6 20 12 14 18"/></svg></div>
    <figure><img src="<?php echo esc_url( self::asset_url( 'despues-tinte-oggy.jpg' ) ) . '?v=2'; ?>" alt="Foto de estudio del tinte Oggy sobre fondo blanco" width="900" height="900" loading="lazy"><figcaption>Estudio IA</figcaption></figure>
  </div>
</section>

<section class="sec">
  <h2>Qué incluye</h2>
  <ul class="inc">
    <?php foreach ( array( 'Branding y paleta', '3 propuestas de logo', 'Hasta 25 fotos de estudio', 'Variantes, pagos y envíos', 'Textos para Revolico y WhatsApp', 'Activación en la red de gestoras' ) as $it ) : ?>
      <li><?php echo $check; // phpcs:ignore ?><span><?php echo esc_html( $it ); ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="sec">
  <div class="card price">
    <div class="k">Pago único</div>
    <div class="big">119 USD</div>
    <div class="half">50 % al iniciar · 50 % al entregar</div>
    <hr>
    <div class="mini">Pack Mini · 10 productos · 49 USD, descontable en 14 días</div>
  </div>
</section>
<div class="cta-bar"><div class="wrap"><a class="btn" href="<?php echo esc_url( home_url( '/llave-en-mano/reservar/' ) ); ?>"><?php echo $full ? 'Apuntarme a la próxima semana' : 'Reservar mi cupo'; ?></a></div></div>
</body></html>
		<?php
	}

	private static function render_reserve(): void {
		$rate  = self::eltoque_rate();
		$left  = self::quota_left();
		$nonce = wp_create_nonce( self::NONCE );
		self::head( 'Reserva tu cupo · Tiendas', 'Reserva tu cupo llave en mano.', false, home_url( '/llave-en-mano/reservar/' ) );
		?>
<div class="rbody">
<header class="hdr"><div class="hdr-in">
  <a class="back" href="<?php echo esc_url( home_url( '/llave-en-mano/' ) ); ?>" aria-label="Volver"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg></a>
  <span class="hdr-title">Reserva tu cupo</span>
  <span class="hdr-step">Paso 1 de 1</span>
</div></header>
<form class="form" id="frm" novalidate enctype="multipart/form-data">
  <div class="cupo-line"><span class="dot"></span><?php echo $left <= 0 ? 'Cupos de esta semana completos · te apuntamos a la próxima' : 'Solo 2–3 cupos por semana'; ?></div>
  <input type="hidden" name="_nonce" value="<?php echo esc_attr( $nonce ); ?>">
  <div class="hp" aria-hidden="true"><label>Web<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>

  <div class="fld"><label for="business">Nombre del negocio</label>
    <input class="inp" id="business" name="business" maxlength="60" placeholder="Ej. Mi marca" autocomplete="organization">
    <p class="err" data-err="business" hidden></p></div>

  <div class="fld"><label for="whatsapp">WhatsApp</label>
    <div class="wa"><span>+53</span><input id="whatsapp" name="whatsapp" inputmode="numeric" maxlength="9" placeholder="5XXX XXXX" autocomplete="tel-national"></div>
    <p class="err" data-err="whatsapp" hidden></p></div>

  <div class="fld"><span class="lbl">¿Cuántos productos tienes?</span>
    <div class="seg" data-group="catalog">
      <button type="button" data-v="5-10">5–10</button><button type="button" data-v="11-25">11–25</button><button type="button" data-v="25+">25+</button>
    </div><p class="err" data-err="catalog" hidden></p></div>

  <div class="fld"><span class="lbl">Ventas por semana</span>
    <div class="seg" data-group="sales">
      <button type="button" data-v="1-5">1–5</button><button type="button" data-v="6-20">6–20</button><button type="button" data-v="20+">Más de 20</button>
    </div><p class="err" data-err="sales" hidden></p></div>

  <div class="fld"><span class="lbl">Elige tu pack</span>
    <button type="button" class="pack on" data-pack="grande"><span class="pt"><b>Oferta Grande · 25 prod.</b><small>50 % al iniciar · 50 % al entregar</small></span><span class="pp">119 USD</span><span class="radio"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span></button>
    <button type="button" class="pack" data-pack="mini"><span class="pt"><b>Pack Mini · 10 prod.</b><small>Descontable en 14 días</small></span><span class="pp">49 USD</span><span class="radio"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span></button>
  </div>

  <div class="fld"><span class="lbl">3 fotos de referencia</span>
    <div class="photos" id="photos">
      <label class="drop" for="fileInp"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><polyline points="7 9 12 4 17 9"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg><span id="dropTxt">Subir 3 fotos</span></label>
    </div>
    <input type="file" id="fileInp" accept="image/jpeg,image/png,image/webp" multiple hidden>
    <p class="err" data-err="photos" hidden></p></div>

  <div class="fld"><span class="lbl">Cómo pagas el anticipo del 50 %</span>
    <div class="pay" id="pay">
      <label><input type="radio" name="payment" value="usd"><span class="radio"></span><span>USD efectivo</span></label>
      <label><input type="radio" name="payment" value="zelle"><span class="radio"></span><span>Zelle</span></label>
      <label><input type="radio" name="payment" value="transfermovil"><span class="radio"></span><span>Transfermóvil · CUP a tasa ElToque</span></label>
    </div>
    <div class="cupcalc" id="cupcalc" hidden></div>
    <p class="err" data-err="payment" hidden></p></div>

  <p class="err" id="formErr" hidden></p>
  <button type="submit" class="btn submit" id="btnSend">Confirmar cupo y coordinar anticipo</button>
</form>
</div>
<script>
(function(){
  var RATE = <?php echo wp_json_encode( $rate ); ?>;
  var RATE_AT = <?php echo wp_json_encode( self::rate_time_label() ); ?>;
  var ENDPOINT = <?php echo wp_json_encode( rest_url( 'cvd/v1/turnkey/reserve' ) ); ?>;
  var state = { catalog:'', sales:'', pack:'grande', files:[] };
  var $ = function(id){ return document.getElementById(id); };
  function err(field, msg){ var e=document.querySelector('[data-err="'+field+'"]'); if(!e) return; e.textContent=msg||''; e.hidden=!msg; }
  function fmtCup(n){ return Math.round(n).toLocaleString('es-ES'); }
  function fmtUsd(n){ return n.toFixed(2).replace('.', ','); }
  document.querySelectorAll('.seg').forEach(function(g){
    g.addEventListener('click', function(e){ var b=e.target.closest('button'); if(!b) return;
      g.querySelectorAll('button').forEach(function(x){ x.classList.toggle('on', x===b); });
      state[g.getAttribute('data-group')] = b.getAttribute('data-v'); err(g.getAttribute('data-group'),''); });
  });
  document.querySelectorAll('.pack').forEach(function(p){
    p.addEventListener('click', function(){ state.pack = p.getAttribute('data-pack');
      document.querySelectorAll('.pack').forEach(function(x){ x.classList.toggle('on', x===p); }); updateCup(); });
  });
  function advance(){ return state.pack==='mini' ? 24.5 : 59.5; }
  function updateCup(){
    var pay = (document.querySelector('input[name=payment]:checked')||{}).value;
    document.querySelectorAll('#pay label').forEach(function(l){ l.classList.toggle('on', l.querySelector('input').checked); });
    var box = $('cupcalc');
    if(pay==='transfermovil'){
      var a = advance();
      box.hidden = false;
      box.innerHTML = RATE>0 ? 'Anticipo: <b>'+fmtUsd(a)+' USD</b> = <b>'+fmtCup(a*RATE)+' CUP</b><br>Tasa ElToque: 1 USD = '+fmtCup(RATE)+' CUP'+(RATE_AT?' · '+RATE_AT+' (hora de Cuba)':'')
        : 'Anticipo: <b>'+fmtUsd(a)+' USD</b>. El monto en CUP se confirma con la tasa ElToque del día.';
    } else if(pay) {
      box.hidden = false;
      box.innerHTML = 'Anticipo: <b>'+fmtUsd(advance())+' USD</b>';
    } else { box.hidden = true; }
  }
  $('pay').addEventListener('change', function(){ err('payment',''); updateCup(); });

  var inp = $('fileInp');
  function drawThumbs(){
    var box = $('photos');
    box.querySelectorAll('.thumb').forEach(function(t){ t.remove(); });
    state.files.forEach(function(f, i){
      var d = document.createElement('div'); d.className='thumb';
      var im = document.createElement('img'); im.alt='Foto '+(i+1); im.src = f.url; d.appendChild(im);
      var x = document.createElement('button'); x.type='button'; x.setAttribute('aria-label','Quitar foto'); x.textContent='×';
      x.onclick = function(){ URL.revokeObjectURL(f.url); state.files.splice(i,1); drawThumbs(); };
      d.appendChild(x); box.appendChild(d);
    });
    var drop = box.querySelector('.drop');
    drop.hidden = state.files.length>=3;
    $('dropTxt').textContent = state.files.length ? 'Añadir ('+state.files.length+'/3)' : 'Subir 3 fotos';
    box.style.gridTemplateColumns = state.files.length ? '' : '1.15fr .8fr .8fr .8fr';
  }
  inp.addEventListener('change', function(){
    var list = Array.prototype.slice.call(inp.files||[]);
    inp.value='';
    var msg='';
    list.forEach(function(f){
      if(state.files.length>=3){ msg='Solo se admiten 3 fotos.'; return; }
      if(['image/jpeg','image/png','image/webp'].indexOf(f.type)<0){ msg='Solo aceptamos fotos JPG, PNG o WebP.'; return; }
      if(f.size > 5*1024*1024){ msg='Cada foto debe pesar 5 MB o menos.'; return; }
      state.files.push({ file:f, url:URL.createObjectURL(f) });
    });
    err('photos', msg); drawThumbs();
  });

  $('frm').addEventListener('submit', function(e){
    e.preventDefault();
    var ok = true;
    var name = $('business').value.trim();
    if(name.length<2){ err('business','Escribe el nombre de tu negocio.'); ok=false; } else err('business','');
    var ph = $('whatsapp').value.replace(/\D+/g,'');
    if(ph.length===10 && ph.indexOf('53')===0) ph = ph.slice(2);
    if(ph.length!==8 || ph[0]!=='5'){ err('whatsapp','Revisa tu WhatsApp: 8 dígitos, empieza por 5.'); ok=false; } else err('whatsapp','');
    if(!state.catalog){ err('catalog','Elige cuántos productos tienes.'); ok=false; }
    if(!state.sales){ err('sales','Elige tus ventas por semana.'); ok=false; }
    if(state.files.length!==3){ err('photos','Sube exactamente 3 fotos de referencia.'); ok=false; }
    var pay = (document.querySelector('input[name=payment]:checked')||{}).value || '';
    if(!pay){ err('payment','Elige cómo pagas el anticipo.'); ok=false; }
    if(!ok){ var first=document.querySelector('.err:not([hidden])'); if(first) first.scrollIntoView({behavior:'smooth',block:'center'}); return; }
    var fd = new FormData();
    fd.append('_nonce', document.querySelector('input[name=_nonce]').value);
    fd.append('website_url', document.querySelector('input[name=website_url]').value);
    fd.append('business', name); fd.append('whatsapp', ph);
    fd.append('catalog', state.catalog); fd.append('sales', state.sales);
    fd.append('pack', state.pack); fd.append('payment', pay);
    state.files.forEach(function(f){ fd.append('photos[]', f.file, f.file.name); });
    var btn = $('btnSend'); btn.disabled = true; btn.textContent = 'Enviando…'; $('formErr').hidden = true;
    fetch(ENDPOINT, { method:'POST', body: fd, credentials:'same-origin' })
      .then(function(r){ return r.json().then(function(j){ return { s:r.status, j:j }; }); })
      .then(function(res){
        if(res.j && res.j.ok && res.j.doneUrl){
          try{ sessionStorage.setItem('cvd_tk_done', JSON.stringify(res.j)); }catch(_){}
          window.location.href = res.j.doneUrl; return;
        }
        var msg = (res.j && (res.j.error || res.j.message)) || 'No se pudo enviar. Inténtalo de nuevo.';
        if(res.j && res.j.field){ err(res.j.field, msg); } else { $('formErr').textContent = msg; $('formErr').hidden = false; }
        btn.disabled = false; btn.textContent = 'Confirmar cupo y coordinar anticipo';
      })
      .catch(function(){ $('formErr').textContent = 'Sin conexión. Revisa tu internet e inténtalo de nuevo.'; $('formErr').hidden = false; btn.disabled=false; btn.textContent='Confirmar cupo y coordinar anticipo'; });
  });
})();
</script>
</body></html>
		<?php
	}

	private static function render_done(): void {
		$id  = absint( $_GET['r'] ?? 0 ); // phpcs:ignore
		$tok = (string) wp_unslash( $_GET['t'] ?? '' ); // phpcs:ignore
		$post = $id ? get_post( $id ) : null;
		$hash = $id ? (string) get_post_meta( $id, '_cvd_tk_token', true ) : '';
		if ( ! $post || self::CPT !== $post->post_type || '' === $hash || ! hash_equals( $hash, hash( 'sha256', $tok ) ) ) {
			wp_safe_redirect( home_url( '/llave-en-mano/reservar/' ) );
			exit;
		}
		$pack = (string) get_post_meta( $id, '_cvd_tk_pack', true );
		$rate = (float) get_post_meta( $id, '_cvd_tk_rate', true );
		$amt  = self::amounts( $pack, $rate );
		$pay  = (string) get_post_meta( $id, '_cvd_tk_payment', true );
		$rate_at = (string) get_post_meta( $id, '_cvd_tk_rate_at', true );
		$name = (string) get_post_meta( $id, '_cvd_tk_business', true );
		$wa   = self::wa_url( $id, $name, $pack, $amt );
		self::head( 'Cupo reservado · Tiendas', 'Tu lugar queda apartado hasta coordinar el anticipo.', false, home_url( '/llave-en-mano/listo/' ) );
		self::header_brand();
		?>
<main class="done">
  <div class="ok-ico" aria-hidden="true"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></div>
  <h1>Cupo reservado</h1>
  <p class="sub">Tu lugar queda apartado hasta coordinar el anticipo.</p>

  <section class="summ">
    <h2>Anticipo 50 %</h2>
    <div class="srow2"><span><?php echo esc_html( $amt['packLabel'] ); ?></span><b><?php echo esc_html( self::money( $amt['totalUsd'], false ) ); ?> USD</b></div>
    <div class="srow2"><span>Anticipo al iniciar</span><b><?php echo esc_html( self::money( $amt['advanceUsd'] ) ); ?> USD</b></div>
    <div class="srow2"><span>Saldo al entregar</span><b><?php echo esc_html( self::money( $amt['balanceUsd'] ) ); ?> USD</b></div>
    <?php if ( 'transfermovil' === $pay && $rate > 0 && null !== $amt['advanceCup'] ) : ?>
      <p class="cupline">Transfermóvil: anticipo <b><?php echo esc_html( self::cup( (int) $amt['advanceCup'] ) ); ?> CUP</b> · tasa ElToque 1 USD = <?php echo esc_html( self::cup( (int) round( $rate ) ) ); ?> CUP<?php echo $rate_at ? ' · ' . esc_html( $rate_at ) . ' (hora de Cuba)' : ''; ?></p>
    <?php endif; ?>
    <p class="note">El reloj de 48 h arranca cuando recibimos tu catálogo.</p>
  </section>

  <a class="btn" id="btnWa" href="<?php echo esc_attr( $wa ); ?>" target="_blank" rel="noopener">Enviar catálogo por WhatsApp</a>

  <section class="back-end">
    <h2>Multiplica tus ventas sin cuota fija</h2>
    <button type="button" class="bcard" data-info="gestoras"><span class="bico"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3 20v-1a5 5 0 0 1 5-5h2a5 5 0 0 1 5 5v1"/><path d="M16 14a4 4 0 0 1 5 4v2"/></svg></span><span><b>Red de Gestoras</b><small>0 % fijo, solo por venta entregada</small></span></button>
    <button type="button" class="bcard" data-info="palla"><span class="bico"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6h13v10H1z"/><path d="M14 9h4l3 3v4h-7z"/><circle cx="5.5" cy="18" r="1.8"/><circle cx="17.5" cy="18" r="1.8"/><path d="M1 3h5M0 9h3"/></svg></span><span><b>Mensajería Pa'llá</b><small>Entregas coordinadas para tus pedidos</small></span></button>
    <button type="button" class="bcard" data-info="videos"><span class="bico"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="3"/><polygon points="10 9 15 12 10 15 10 9"/></svg></span><span><b>Paquetes de Videos IA</b><small>Prepago aparte</small></span></button>
  </section>
</main>
<div class="sheet-bk" id="sheet" hidden><div class="sheet" role="dialog" aria-modal="true">
  <h3 id="shT"></h3><p id="shP"></p>
  <button type="button" class="btn-out" id="shClose">Cerrar</button>
</div></div>
<script>
(function(){
  var info = {
    gestoras: ['Red de Gestoras', 'Vendedoras de la red comparten y venden tus productos. No hay cuota fija: solo se paga comisión por cada venta entregada. Nada se activa sin que tú lo pidas.'],
    palla: ['Mensajería Pa\'llá', 'Entregas coordinadas para los pedidos de tu tienda. Se coordina contigo cuando lo necesites.'],
    videos: ['Paquetes de Videos IA', 'Videos cortos de tus productos hechos con IA. Se contratan aparte, como paquete prepago.']
  };
  var sh = document.getElementById('sheet');
  document.querySelectorAll('[data-info]').forEach(function(b){
    b.addEventListener('click', function(){ var d = info[b.getAttribute('data-info')]; document.getElementById('shT').textContent = d[0]; document.getElementById('shP').textContent = d[1]; sh.hidden = false; });
  });
  document.getElementById('shClose').addEventListener('click', function(){ sh.hidden = true; });
  sh.addEventListener('click', function(e){ if(e.target===sh) sh.hidden = true; });
})();
</script>
</body></html>
		<?php
	}
}
