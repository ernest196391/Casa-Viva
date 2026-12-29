<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Centro de Control marca blanca (Panel 2 · Revolut Pro × Shopify Horizon).
 * Se sirve en /<brand_slug>/panel/. 100 % marca blanca, 0 menciones a la plataforma.
 * 5 pestañas: Inicio · Pedidos (Pedidos/Mini-POS/CRM) · Catálogo · Clientes · Tienda.
 */
final class CVD_Seller_Panel {

	public const STATUSES = array(
		'nuevo'      => 'Nuevo',
		'confirmado' => 'Confirmado',
		'preparando' => 'Preparando',
		'en_camino'  => 'En camino',
		'entregado'  => 'Entregado',
		'cancelado'  => 'Cancelado',
	);
	private const FLOW = array(
		'nuevo'      => array( 'confirmado', 'cancelado' ),
		'confirmado' => array( 'preparando', 'cancelado' ),
		'preparando' => array( 'en_camino', 'cancelado' ),
		'en_camino'  => array( 'entregado', 'cancelado' ),
		'entregado'  => array(),
		'cancelado'  => array(),
	);
	private const SESSION_DAYS = 30;
	private const LOW_STOCK = 3;

	private static ?WP_User $seller = null;
	private static string $brand_slug = '';
	private static string $base = '';

	/* ====================================================================== entrada */

	public static function handle( WP_User $seller ): void {
		if ( ! class_exists( 'CVD_Seller_Storefront' ) && is_readable( __DIR__ . '/class-cvd-seller-storefront.php' ) ) {
			require_once __DIR__ . '/class-cvd-seller-storefront.php';
		}
		self::$seller     = $seller;
		self::$brand_slug = CVD_Seller_Store::brand_slug( $seller->ID );
		self::$base       = home_url( '/' . self::$brand_slug . '/panel/' );
		show_admin_bar( false );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: same-origin' );

		$authed = self::is_authed();
		$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
		$action = isset( $_REQUEST['cvd_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['cvd_action'] ) ) : ''; // phpcs:ignore

		if ( 'POST' === $method && 'login' === $action ) { self::login(); }
		if ( 'logout' === $action ) { self::clear_cookie(); wp_safe_redirect( self::$base ); exit; }

		if ( 'csv_export' === $action && $authed ) {
			if ( ! self::check_token() ) { status_header( 403 ); echo 'Token inválido.'; exit; }
			self::act_csv_export();
			exit;
		}

		if ( '' !== $action && 'login' !== $action ) {
			if ( ! $authed ) { self::json( array( 'ok' => false, 'error' => 'Sesión caducada. Vuelve a entrar con tu PIN.' ), 401 ); }
			if ( 'POST' !== $method ) { self::json( array( 'ok' => false, 'error' => 'Método no permitido.' ), 405 ); }
			if ( ! self::check_token() ) { self::json( array( 'ok' => false, 'error' => 'La página caducó. Recárgala.' ), 403 ); }
			try {
				self::dispatch( $action );
			} catch ( Throwable $e ) {
				self::json( array( 'ok' => false, 'error' => 'Error interno: ' . $e->getMessage() ), 500 );
			}
		}

		if ( ! $authed ) { self::render_login(); exit; }
		self::render_app();
		exit;
	}

	/* ====================================================================== acceso */

	private static function cookie_name( int $uid = 0 ): string {
		$id = $uid ?: ( self::$seller ? (int) self::$seller->ID : 0 );
		return 'cvd_sp_' . $id;
	}

	private static function pin_hash( int $uid = 0 ): string {
		$id = $uid ?: ( self::$seller ? (int) self::$seller->ID : 0 );
		return (string) get_user_meta( $id, '_cvd_seller_panel_pin_hash', true );
	}

	private static function sign( string $payload, int $uid = 0 ): string {
		return hash_hmac( 'sha256', 'cvd-seller-panel|' . $payload . '|' . self::pin_hash( $uid ), wp_salt( 'secure_auth' ) );
	}

	private static function cookie_valid(): bool {
		$raw = isset( $_COOKIE[ self::cookie_name() ] ) ? (string) wp_unslash( $_COOKIE[ self::cookie_name() ] ) : ''; // phpcs:ignore
		if ( '' === $raw || '' === self::pin_hash() ) { return false; }
		$parts = explode( '|', $raw );
		if ( 4 !== count( $parts ) ) { return false; }
		list( $uid, $exp, $nonce, $sig ) = $parts;
		if ( (int) $uid !== (int) self::$seller->ID || (int) $exp < time() ) { return false; }
		return hash_equals( self::sign( $uid . '|' . $exp . '|' . $nonce ), $sig );
	}

	private static function is_authed(): bool {
		if ( self::cookie_valid() ) { return true; }
		if ( is_user_logged_in() ) {
			$uid = get_current_user_id();
			if ( $uid === (int) self::$seller->ID || current_user_can( 'manage_options' ) ) { return true; }
		}
		return false;
	}

	/** Emite cookie HttpOnly para cualquier vendedor (usado también tras alta en /crear-tienda/). */
	public static function issue_session_cookie( int $uid ): void {
		if ( $uid <= 0 || '' === self::pin_hash( $uid ) ) { return; }
		$exp     = time() + self::SESSION_DAYS * DAY_IN_SECONDS;
		$nonce   = wp_generate_password( 12, false );
		$payload = $uid . '|' . $exp . '|' . $nonce;
		$value   = $payload . '|' . self::sign( $payload, $uid );
		setcookie( self::cookie_name( $uid ), $value, array(
			'expires'  => $exp,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
		$_COOKIE[ self::cookie_name( $uid ) ] = $value;
	}

	private static function set_cookie(): void {
		self::issue_session_cookie( (int) self::$seller->ID );
	}

	private static function clear_cookie(): void {
		setcookie( self::cookie_name(), '', array( 'expires' => time() - 3600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		unset( $_COOKIE[ self::cookie_name() ] );
	}

	private static function token(): string {
		$day = gmdate( 'Ymd' );
		return hash_hmac( 'sha256', 'cvd-sp-csrf|' . self::$seller->ID . '|' . $day, wp_salt( 'nonce' ) );
	}

	private static function check_token(): bool {
		$t = isset( $_REQUEST['_t'] ) ? (string) wp_unslash( $_REQUEST['_t'] ) : ''; // phpcs:ignore
		if ( '' === $t ) { return false; }
		$today = hash_hmac( 'sha256', 'cvd-sp-csrf|' . self::$seller->ID . '|' . gmdate( 'Ymd' ), wp_salt( 'nonce' ) );
		$yest  = hash_hmac( 'sha256', 'cvd-sp-csrf|' . self::$seller->ID . '|' . gmdate( 'Ymd', time() - DAY_IN_SECONDS ), wp_salt( 'nonce' ) );
		return hash_equals( $today, $t ) || hash_equals( $yest, $t );
	}

	private static function login(): void {
		$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$key = 'cvd_sp_try_' . md5( self::$seller->ID . '|' . $ip );
		$tries = (int) get_transient( $key );
		if ( $tries >= 5 ) {
			self::render_login( 'Demasiados intentos. Espera 15 minutos.' );
			exit;
		}
		$pin  = trim( (string) wp_unslash( $_POST['pin'] ?? '' ) ); // phpcs:ignore
		$hash = self::pin_hash();
		if ( '' === $hash ) {
			self::render_login( 'Este panel aún no tiene PIN configurado.' );
			exit;
		}
		if ( '' === $pin || ! wp_check_password( $pin, $hash ) ) {
			set_transient( $key, $tries + 1, 15 * MINUTE_IN_SECONDS );
			self::render_login( 'PIN incorrecto.' );
			exit;
		}
		delete_transient( $key );
		self::set_cookie();
		wp_safe_redirect( self::$base );
		exit;
	}

	/* ====================================================================== utilidades */

	private static function json( array $data, int $status = 200 ): void {
		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $data );
		exit;
	}

	private static function in( string $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default; // phpcs:ignore
	}

	private static function clean( string $text ): string {
		return CVD_Seller_Storefront::clean( $text );
	}

	private static function rate(): float {
		return CVD_Seller_Storefront::rate_for( self::$seller->ID );
	}

	private static function items(): array {
		return get_posts( array(
			'post_type'      => CVD_Seller_Store::ITEM,
			'post_status'    => array( 'publish', 'draft' ),
			'author'         => self::$seller->ID,
			'posts_per_page' => 2000,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
	}

	private static function own_item( int $id ): ?WP_Post {
		$p = $id > 0 ? get_post( $id ) : null;
		return ( $p && CVD_Seller_Store::ITEM === $p->post_type && (int) $p->post_author === (int) self::$seller->ID && 'trash' !== $p->post_status ) ? $p : null;
	}

	private static function own_order( int $id ): ?WP_Post {
		$p = $id > 0 ? get_post( $id ) : null;
		return ( $p && CVD_Seller_Store::SALE === $p->post_type && (int) $p->post_author === (int) self::$seller->ID ) ? $p : null;
	}

	private static function thumb( WP_Post $item ): string {
		$photos = (array) get_post_meta( $item->ID, '_cvd_si_photos', true );
		$pid = $photos ? absint( $photos[0] ) : 0;
		return $pid ? (string) wp_get_attachment_image_url( $pid, 'medium' ) : '';
	}

	/* ====================================================================== stock atómico */

	public static function stock_of( int $item_id ): ?int {
		$raw = get_post_meta( $item_id, '_cvd_si_stock', true );
		return '' === (string) $raw ? null : max( 0, (int) $raw );
	}

	public static function stock_take( int $item_id, int $qty, string $variant = '' ): bool {
		if ( $qty <= 0 ) { return true; }
		if ( '' !== $variant && class_exists( 'CVD_Seller_Storefront' ) && CVD_Seller_Storefront::has_variants( $item_id ) ) {
			$ok = CVD_Seller_Storefront::variant_take( $item_id, $variant, $qty );
			return true === $ok;
		}
		if ( null === self::stock_of( $item_id ) ) { return true; }
		global $wpdb;
		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) - %d
			 WHERE post_id = %d AND meta_key = '_cvd_si_stock' AND CAST(meta_value AS SIGNED) >= %d",
			$qty, $item_id, $qty
		) );
		if ( ! $updated ) { return false; }
		wp_cache_delete( $item_id, 'post_meta' );
		self::sync_wc( $item_id );
		return true;
	}

	public static function stock_give_back( int $item_id, int $qty, string $variant = '' ): void {
		if ( $qty <= 0 ) { return; }
		if ( '' !== $variant && class_exists( 'CVD_Seller_Storefront' ) && CVD_Seller_Storefront::has_variants( $item_id ) ) {
			CVD_Seller_Storefront::variant_give_back( $item_id, $variant, $qty );
			return;
		}
		if ( null === self::stock_of( $item_id ) ) { return; }
		global $wpdb;
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) + %d
			 WHERE post_id = %d AND meta_key = '_cvd_si_stock'",
			$qty, $item_id
		) );
		wp_cache_delete( $item_id, 'post_meta' );
		self::sync_wc( $item_id );
	}

	public static function sync_wc( int $item_id ): void {
		if ( ! function_exists( 'wc_get_product' ) ) { return; }
		$wc_id = absint( get_post_meta( $item_id, '_cvd_si_wc_product', true ) );
		if ( ! $wc_id ) { return; }
		$item = get_post( $item_id );
		$seller_id = $item ? (int) $item->post_author : ( self::$seller ? (int) self::$seller->ID : 0 );
		if ( class_exists( 'CVD_Seller_Storefront' ) && ! CVD_Seller_Storefront::wc_puede_tocar( $wc_id, $seller_id ) ) { return; }
		$prod = wc_get_product( $wc_id );
		if ( ! $prod ) { return; }
		$stock = self::stock_of( $item_id );
		if ( null !== $stock ) {
			$prod->set_manage_stock( true );
			$prod->set_stock_quantity( $stock );
			$prod->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );
			$prod->save();
		}
	}

	/* ====================================================================== pedidos y estados */

	private static function order_status( WP_Post $o ): string {
		if ( 'canceled' === (string) get_post_meta( $o->ID, '_cvd_ss_state', true ) ) { return 'cancelado'; }
		$s = (string) get_post_meta( $o->ID, '_cvd_ss_status', true );
		return isset( self::STATUSES[ $s ] ) ? $s : 'nuevo';
	}

	private static function orders( int $limit = 300 ): array {
		return get_posts( array(
			'post_type'      => CVD_Seller_Store::SALE,
			'post_status'    => 'publish',
			'author'         => self::$seller->ID,
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
	}

	private static function commission_pct(): float {
		$pct = CVD_Seller_Store::commission_pct( self::$seller->ID );
		return $pct > 0 ? $pct : 10.0;
	}

	private static function gestora_by_code( string $code ): ?WP_User {
		$code = strtoupper( trim( $code ) );
		if ( '' === $code ) { return null; }
		$ids = get_users( array( 'number' => 1, 'fields' => 'ids', 'meta_key' => '_cvd_referral_code', 'meta_value' => $code ) );
		return $ids ? ( get_userdata( (int) $ids[0] ) ?: null ) : null;
	}

	private static function order_data( WP_Post $o ): array {
		$rate   = (float) get_post_meta( $o->ID, '_cvd_ss_rate', true ) ?: self::rate();
		$status = self::order_status( $o );
		$total  = (float) get_post_meta( $o->ID, '_cvd_ss_total', true );
		$gid    = absint( get_post_meta( $o->ID, '_cvd_ss_gestora', true ) );
		$gu     = $gid ? get_userdata( $gid ) : null;
		$com    = (float) get_post_meta( $o->ID, '_cvd_ss_commission_usd', true );
		if ( $gid && $com <= 0 ) { $com = (float) get_post_meta( $o->ID, '_cvd_ss_gestora_usd', true ); }
		$cstate = (string) get_post_meta( $o->ID, '_cvd_ss_commission_state', true );
		if ( $gid && '' === $cstate ) { $cstate = 'entregado' === $status ? 'devengada' : 'pendiente'; }
		if ( 'cancelado' === $status ) { $cstate = $gid ? 'anulada' : ''; }
		$rid    = absint( get_post_meta( $o->ID, '_cvd_ss_receipt_id', true ) );
		$lines  = get_post_meta( $o->ID, '_cvd_ss_lines', true );
		if ( ! is_array( $lines ) || ! $lines ) {
			$lines = array( array(
				'item'   => absint( get_post_meta( $o->ID, '_cvd_ss_item', true ) ),
				'title'  => self::clean( $o->post_title ),
				'vlabel' => (string) get_post_meta( $o->ID, '_cvd_ss_variant_label', true ),
				'qty'    => max( 1, (int) get_post_meta( $o->ID, '_cvd_ss_qty', true ) ),
				'total'  => round( $total, 2 ),
			) );
		}
		$tok = (string) get_post_meta( $o->ID, '_cvd_ss_track_token', true );
		return array(
			'id'              => $o->ID,
			'date'            => get_post_time( 'Y-m-d H:i', false, $o ),
			'ts'              => (int) get_post_time( 'U', false, $o ),
			'item'            => absint( get_post_meta( $o->ID, '_cvd_ss_item', true ) ),
			'title'           => self::clean( $o->post_title ),
			'qty'             => max( 1, (int) get_post_meta( $o->ID, '_cvd_ss_qty', true ) ),
			'lines'           => $lines,
			'total'           => round( $total, 2 ),
			'totalCup'        => $rate > 0 ? (int) round( $total * $rate ) : null,
			'rate'            => $rate,
			'shippingUsd'     => round( (float) get_post_meta( $o->ID, '_cvd_ss_shipping_usd', true ), 2 ),
			'municipality'    => (string) get_post_meta( $o->ID, '_cvd_ss_shipping_municipality', true ),
			'address'         => (string) get_post_meta( $o->ID, '_cvd_ss_address', true ),
			'paymentMethod'   => (string) get_post_meta( $o->ID, '_cvd_ss_payment_method', true ) ?: 'efectivo',
			'receiptUrl'      => $rid ? (string) wp_get_attachment_url( $rid ) : '',
			'paymentVerified' => '1' === (string) get_post_meta( $o->ID, '_cvd_ss_payment_verified', true ),
			'channel'         => (string) get_post_meta( $o->ID, '_cvd_ss_channel', true ) ?: 'tienda',
			'trackUrl'        => $tok ? home_url( '/' . self::$brand_slug . '/pedido/' . $tok . '/' ) : '',
			'buyer'           => self::clean( (string) get_post_meta( $o->ID, '_cvd_ss_buyer', true ) ),
			'phone'           => (string) get_post_meta( $o->ID, '_cvd_ss_phone', true ),
			'status'          => $status,
			'statusLabel'     => self::STATUSES[ $status ],
			'next'            => self::FLOW[ $status ],
			'publicNote'      => (string) get_post_meta( $o->ID, '_cvd_ss_public_note', true ),
			'internalNote'    => (string) get_post_meta( $o->ID, '_cvd_ss_internal_note', true ),
			'gestoraId'       => $gid,
			'gestora'         => $gu ? self::clean( $gu->display_name ) : '',
			'gestoraCode'     => (string) get_post_meta( $o->ID, '_cvd_ss_ref', true ),
			'commissionUsd'   => round( $com, 2 ),
			'commissionState' => $cstate,
			'paidAt'          => (string) get_post_meta( $o->ID, '_cvd_ss_commission_paid_at', true ),
			'stockTaken'      => '1' === (string) get_post_meta( $o->ID, '_cvd_ss_stock_taken', true ),
			'variant'         => (string) get_post_meta( $o->ID, '_cvd_ss_variant_label', true ),
			'receipt'         => class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::public_order( self::$seller, $o ) : null,
		);
	}

	private static function set_status( WP_Post $o, string $to ) {
		$from = self::order_status( $o );
		if ( ! isset( self::STATUSES[ $to ] ) ) { return new WP_Error( 'estado', 'Estado no válido.' ); }
		if ( $from === $to ) { return true; }
		if ( ! in_array( $to, self::FLOW[ $from ], true ) ) {
			return new WP_Error( 'estado', 'No se puede pasar de «' . self::STATUSES[ $from ] . '» a «' . self::STATUSES[ $to ] . '».' );
		}
		if ( 'cancelado' === $to ) {
			update_post_meta( $o->ID, '_cvd_ss_status', 'cancelado' );
			update_post_meta( $o->ID, '_cvd_ss_state', 'canceled' );
			if ( '1' === (string) get_post_meta( $o->ID, '_cvd_ss_stock_taken', true ) && '1' !== (string) get_post_meta( $o->ID, '_cvd_ss_stock_returned', true ) ) {
				update_post_meta( $o->ID, '_cvd_ss_stock_returned', '1' );
				$lines = get_post_meta( $o->ID, '_cvd_ss_lines', true );
				if ( is_array( $lines ) && $lines ) {
					foreach ( $lines as $ln ) {
						self::stock_give_back( absint( $ln['item'] ?? 0 ), max( 1, (int) ( $ln['qty'] ?? 1 ) ), (string) ( $ln['variant'] ?? '' ) );
					}
				} else {
					self::stock_give_back( absint( get_post_meta( $o->ID, '_cvd_ss_item', true ) ), max( 1, (int) get_post_meta( $o->ID, '_cvd_ss_qty', true ) ), (string) get_post_meta( $o->ID, '_cvd_ss_variant', true ) );
				}
			}
			if ( absint( get_post_meta( $o->ID, '_cvd_ss_gestora', true ) ) && 'pagada' !== (string) get_post_meta( $o->ID, '_cvd_ss_commission_state', true ) ) {
				update_post_meta( $o->ID, '_cvd_ss_commission_state', 'anulada' );
			}
			return true;
		}
		update_post_meta( $o->ID, '_cvd_ss_status', $to );
		update_post_meta( $o->ID, '_cvd_ss_status_at_' . $to, current_time( 'mysql' ) );
		if ( 'entregado' === $to && absint( get_post_meta( $o->ID, '_cvd_ss_gestora', true ) ) && 'pagada' !== (string) get_post_meta( $o->ID, '_cvd_ss_commission_state', true ) ) {
			update_post_meta( $o->ID, '_cvd_ss_commission_state', 'devengada' );
			update_post_meta( $o->ID, '_cvd_ss_commission_earned_at', current_time( 'mysql' ) );
		}
		return true;
	}

	/** Crea pedido manual o Mini-POS (soporta 1 producto o múltiples líneas en $p['lines']). */
	public static function create_order( int $seller_id, array $p ) {
		if ( ! class_exists( 'CVD_Seller_Storefront' ) && is_readable( __DIR__ . '/class-cvd-seller-storefront.php' ) ) {
			require_once __DIR__ . '/class-cvd-seller-storefront.php';
		}
		$lines_in = ! empty( $p['lines'] ) && is_array( $p['lines'] )
			? $p['lines']
			: array( array( 'item' => absint( $p['item'] ?? 0 ), 'qty' => max( 1, (int) ( $p['qty'] ?? 1 ) ), 'variant' => (string) ( $p['variant'] ?? '' ), 'unit' => $p['unit'] ?? '' ) );

		$taken = array();
		$resolved = array();
		$total = 0.0;

		foreach ( $lines_in as $ln ) {
			$item = get_post( absint( $ln['item'] ?? 0 ) );
			if ( ! $item || CVD_Seller_Store::ITEM !== $item->post_type || (int) $item->post_author !== $seller_id || 'trash' === $item->post_status ) {
				foreach ( $taken as $tk ) { self::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
				return new WP_Error( 'item', 'Elige uno de tus productos.' );
			}
			$qty  = max( 1, min( 999, (int) ( $ln['qty'] ?? 1 ) ) );
			$vkey = sanitize_title( (string) ( $ln['variant'] ?? '' ) );
			$vlabel = '';
			$base = (float) get_post_meta( $item->ID, '_cvd_si_price', true );
			$vdata = CVD_Seller_Storefront::variants_of( $item->ID );
			if ( $vdata ) {
				$vo = '' !== $vkey ? CVD_Seller_Storefront::variant_find( $vdata, $vkey ) : null;
				if ( ! $vo ) {
					foreach ( $taken as $tk ) { self::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
					return new WP_Error( 'variante', 'Elige ' . mb_strtolower( $vdata['label'] ) . ' de ' . $item->post_title . '.' );
				}
				$vkey   = $vo['key'];
				$vlabel = $vdata['label'] . ' ' . $vo['label'];
				if ( isset( $vo['price'] ) && (float) $vo['price'] > 0 ) { $base = (float) $vo['price']; }
			} else {
				$vkey = '';
			}
			$unit = isset( $ln['unit'] ) && '' !== (string) $ln['unit']
				? round( (float) str_replace( ',', '.', (string) $ln['unit'] ), 2 )
				: $base;
			if ( $unit <= 0 ) { $unit = $base; }
			$tiers = get_post_meta( $item->ID, '_cvd_si_wholesale', true );
			if ( empty( $ln['unit'] ) && class_exists( 'CVD_Seller_Plans' ) && is_array( $tiers ) ) {
				$wc = CVD_Seller_Plans::apply_wholesale( $unit, $qty, $tiers );
				$unit = (float) $wc['unit'];
			}
			if ( ! self::stock_take( $item->ID, $qty, $vkey ) ) {
				foreach ( $taken as $tk ) { self::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
				return new WP_Error( 'stock', 'No hay suficiente stock de ' . $item->post_title . '.' );
			}
			$taken[] = array( 'id' => $item->ID, 'qty' => $qty, 'v' => $vkey );
			$ltot = round( $unit * $qty, 2 );
			$total += $ltot;
			$resolved[] = array( 'item' => $item->ID, 'title' => self::clean( $item->post_title ), 'variant' => $vkey, 'vlabel' => $vlabel, 'qty' => $qty, 'unit' => $unit, 'total' => $ltot );
		}

		$status = (string) ( $p['status'] ?? 'nuevo' );
		if ( ! isset( self::STATUSES[ $status ] ) || 'cancelado' === $status ) { $status = 'nuevo'; }
		$code = strtoupper( trim( sanitize_text_field( (string) ( $p['gestoraCode'] ?? '' ) ) ) );
		$g = 0;
		if ( '' !== $code ) {
			$gu = self::gestora_by_code( $code );
			if ( ! $gu ) {
				foreach ( $taken as $tk ) { self::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
				return new WP_Error( 'gestora', 'Ese código de gestora no existe.' );
			}
			$g = (int) $gu->ID;
		}

		$first = $resolved[0];
		$ptitle = count( $resolved ) > 1 ? $first['title'] . ' (+' . ( count( $resolved ) - 1 ) . ')' : $first['title'] . ( $first['vlabel'] ? ' (' . $first['vlabel'] . ')' : '' );
		$id = (int) wp_insert_post( array( 'post_type' => CVD_Seller_Store::SALE, 'post_status' => 'publish', 'post_title' => $ptitle, 'post_author' => $seller_id ), true );
		if ( ! $id ) {
			foreach ( $taken as $tk ) { self::stock_give_back( $tk['id'], $tk['qty'], $tk['v'] ); }
			return new WP_Error( 'guardar', 'No se pudo guardar el pedido.' );
		}

		$rate = CVD_Seller_Storefront::rate_for( $seller_id );
		$total = round( $total, 2 );
		$phone = preg_replace( '/\D+/', '', (string) ( $p['phone'] ?? '' ) );
		if ( 8 === strlen( $phone ) && '5' === $phone[0] ) { $phone = '53' . $phone; }
		$buyer = mb_substr( sanitize_text_field( (string) ( $p['buyer'] ?? '' ) ), 0, 80 );
		$channel = sanitize_key( (string) ( $p['channel'] ?? 'tienda' ) ) ?: 'tienda';
		$pm = sanitize_key( (string) ( $p['payment_method'] ?? 'efectivo' ) ) ?: 'efectivo';
		$pct = CVD_Seller_Store::commission_pct( $seller_id );
		$pct = $pct > 0 ? $pct : 10.0;
		$sp  = CVD_Seller_Store::split_commission( $total, $pct, $rate );

		$meta = array(
			'_cvd_ss_item' => $first['item'], '_cvd_ss_qty' => $first['qty'], '_cvd_ss_total' => $total,
			'_cvd_ss_variant' => $first['variant'], '_cvd_ss_variant_label' => $first['vlabel'],
			'_cvd_ss_lines' => $resolved,
			'_cvd_ss_buyer' => $buyer, '_cvd_ss_phone' => $phone,
			'_cvd_ss_gestora' => $g, '_cvd_ss_ref' => $g ? $code : '',
			'_cvd_ss_state' => 'ok', '_cvd_ss_status' => $status,
			'_cvd_ss_public_note' => mb_substr( sanitize_textarea_field( (string) ( $p['public_note'] ?? '' ) ), 0, 500 ),
			'_cvd_ss_internal_note' => mb_substr( sanitize_textarea_field( (string) ( $p['internal_note'] ?? '' ) ), 0, 500 ),
			'_cvd_ss_stock_taken' => '1',
			'_cvd_ss_payment_method' => $pm,
			'_cvd_ss_channel' => $channel,
			'_cvd_ss_track_token' => bin2hex( random_bytes( 12 ) ),
			'_cvd_ss_commission_pct' => $pct,
			'_cvd_ss_commission_usd' => $g ? $sp['commissionUsd'] : 0,
			'_cvd_ss_gestora_usd' => $g ? $sp['commissionUsd'] : 0,
			'_cvd_ss_owner_usd' => $g ? $sp['ownerUsd'] : $total,
			'_cvd_ss_rate' => $rate,
			'_cvd_ss_commission_state' => $g ? ( 'entregado' === $status ? 'devengada' : 'pendiente' ) : '',
		);
		foreach ( $meta as $k => $v ) { update_post_meta( $id, $k, $v ); }
		if ( $phone && class_exists( 'CVD_Seller_Plans' ) ) {
			CVD_Seller_Plans::crm_upsert( $seller_id, $phone, $buyer, 'compro', $total );
		}
		return $id;
	}

	/* ====================================================================== datos para la vista */

	private static function item_category( int $id ): string {
		foreach ( array( '_cvd_si_category', '_cvd_si_cat' ) as $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) { return (string) $value; }
		}
		if ( taxonomy_exists( 'product_cat' ) ) {
			$wc = absint( get_post_meta( $id, '_cvd_si_wc_product', true ) );
			foreach ( array_unique( array_filter( array( $id, $wc ) ) ) as $oid ) {
				$terms = wp_get_object_terms( (int) $oid, 'product_cat' );
				if ( ! is_wp_error( $terms ) && $terms ) {
					return html_entity_decode( (string) $terms[0]->name, ENT_QUOTES, 'UTF-8' );
				}
			}
		}
		return '';
	}

	private static function item_regular_price( int $id ): float {
		$price = round( (float) get_post_meta( $id, '_cvd_si_price', true ), 2 );
		$reg   = get_post_meta( $id, '_cvd_si_regular_price', true );
		if ( '' === (string) $reg ) { $reg = get_post_meta( $id, '_regular_price', true ); }
		if ( is_numeric( $reg ) && (float) $reg > $price && $price > 0 ) { return round( (float) $reg, 2 ); }
		$wc = absint( get_post_meta( $id, '_cvd_si_wc_product', true ) );
		if ( $wc ) {
			$wc_reg  = get_post_meta( $wc, '_regular_price', true );
			$wc_sale = get_post_meta( $wc, '_sale_price', true );
			if ( is_numeric( $wc_sale ) && (float) $wc_sale > 0 && is_numeric( $wc_reg ) && (float) $wc_reg > $price && $price > 0 ) {
				return round( (float) $wc_reg, 2 );
			}
		}
		return 0.0;
	}

	private static function change_item_category( int $id, string $old, string $new ): void {
		update_post_meta( $id, '_cvd_si_category', $new );
		update_post_meta( $id, '_cvd_si_cat', $new );
		if ( ! taxonomy_exists( 'product_cat' ) ) { return; }
		$wc = absint( get_post_meta( $id, '_cvd_si_wc_product', true ) );
		$target = '' !== $new ? get_term_by( 'name', $new, 'product_cat' ) : false;
		foreach ( array_unique( array_filter( array( $id, $wc ) ) ) as $oid ) {
			$terms = wp_get_object_terms( (int) $oid, 'product_cat' );
			if ( is_wp_error( $terms ) || ! $terms ) { continue; }
			$ids = array();
			if ( '' !== $new ) {
				foreach ( $terms as $term ) {
					$name = html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' );
					if ( $name !== $old ) { $ids[] = (int) $term->term_id; }
				}
				if ( $target ) { array_unshift( $ids, (int) $target->term_id ); }
			}
			wp_set_object_terms( (int) $oid, array_values( array_unique( $ids ) ), 'product_cat' );
		}
	}

	private static function change_item_offer( int $id, string $mode, float $price, float $reg ): void {
		if ( 'set' === $mode ) {
			update_post_meta( $id, '_cvd_si_regular_price', $reg );
		} elseif ( 'clear' === $mode ) {
			delete_post_meta( $id, '_cvd_si_regular_price' );
		} else {
			return;
		}
		$targets = array( $id => true );
		$direct = metadata_exists( 'post', $id, '_regular_price' ) || metadata_exists( 'post', $id, '_sale_price' );
		if ( ! $direct ) { unset( $targets[ $id ] ); }
		$wc = absint( get_post_meta( $id, '_cvd_si_wc_product', true ) );
		if ( $wc && 'product' === get_post_type( $wc ) ) {
			$wp = wc_get_product( $wc );
			if ( $wp && $wp->is_type( 'simple' ) && ( 'set' === $mode || '' !== (string) get_post_meta( $wc, '_sale_price', true ) ) ) {
				$targets[ $wc ] = true;
			}
		}
		foreach ( array_keys( $targets ) as $target ) {
			if ( 'set' === $mode ) {
				update_post_meta( $target, '_regular_price', number_format( $reg, 2, '.', '' ) );
				update_post_meta( $target, '_sale_price', number_format( $price, 2, '.', '' ) );
			} else {
				update_post_meta( $target, '_regular_price', number_format( $price, 2, '.', '' ) );
				delete_post_meta( $target, '_sale_price' );
			}
			if ( metadata_exists( 'post', $target, '_price' ) ) {
				update_post_meta( $target, '_price', number_format( $price, 2, '.', '' ) );
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) { wc_delete_product_transients( $target ); }
		}
	}

	private static function item_row( WP_Post $it ): array {
		$photos = array();
		foreach ( (array) get_post_meta( $it->ID, '_cvd_si_photos', true ) as $pid ) {
			$u = wp_get_attachment_image_url( (int) $pid, 'medium' );
			if ( $u ) { $photos[] = array( 'id' => (int) $pid, 'url' => (string) $u ); }
		}
		$is_draft = ( 'draft' === $it->post_status );
		$raw_vis  = (string) get_post_meta( $it->ID, '_cvd_si_visibility', true );
		$vis      = $is_draft ? 'borrador' : ( '' !== $raw_vis ? $raw_vis : 'activo' );
		$vis_lbl  = 'borrador' === $vis ? 'Borrador (no visible)' : ( 'pausado' === $vis ? 'Pausado' : ( 'agotado' === $vis ? 'Agotado' : 'Activo' ) );
		$price    = round( (float) get_post_meta( $it->ID, '_cvd_si_price', true ), 2 );
		$reg_price = self::item_regular_price( $it->ID );
		$tiers = get_post_meta( $it->ID, '_cvd_si_wholesale', true );
		return array(
			'id'              => $it->ID,
			'slug'            => $it->post_name ?: (string) $it->ID,
			'title'           => self::clean( $it->post_title ),
			'desc'            => trim( wp_strip_all_tags( (string) $it->post_content ) ),
			'price'           => $price,
			'regPrice'        => $reg_price,
			'stock'           => self::stock_of( $it->ID ),
			'active'          => 'activo' === $vis && ! $is_draft,
			'isDraft'         => $is_draft,
			'visibility'      => $vis,
			'visibilityLabel' => $vis_lbl,
			'category'   => self::item_category( $it->ID ),
			'thumb'      => self::thumb( $it ),
			'photos'     => $photos,
			'wholesale'  => is_array( $tiers ) ? array_values( $tiers ) : array(),
			'variants'   => CVD_Seller_Storefront::variants_of( $it->ID ),
			'consultas'  => (int) get_post_meta( $it->ID, '_cvd_si_consultas', true ),
		);
	}

	private static function gestoras(): array {
		$rows = array();
		foreach ( self::orders() as $o ) {
			$d = self::order_data( $o );
			if ( ! $d['gestoraId'] ) { continue; }
			$gid = $d['gestoraId'];
			if ( ! isset( $rows[ $gid ] ) ) {
				$rows[ $gid ] = array( 'id' => $gid, 'name' => $d['gestora'], 'code' => $d['gestoraCode'], 'sales' => 0, 'pendiente' => 0.0, 'devengada' => 0.0, 'pagada' => 0.0 );
			}
			if ( 'cancelado' === $d['status'] ) { continue; }
			$rows[ $gid ]['sales']++;
			if ( isset( $rows[ $gid ][ $d['commissionState'] ] ) ) {
				$rows[ $gid ][ $d['commissionState'] ] = round( $rows[ $gid ][ $d['commissionState'] ] + $d['commissionUsd'], 2 );
			}
		}
		foreach ( (array) get_user_meta( self::$seller->ID, '_cvd_sp_gestoras', true ) as $gid ) {
			$gid = absint( $gid );
			if ( ! $gid || isset( $rows[ $gid ] ) ) { continue; }
			$u = get_userdata( $gid );
			if ( ! $u ) { continue; }
			$rows[ $gid ] = array( 'id' => $gid, 'name' => self::clean( $u->display_name ), 'code' => (string) get_user_meta( $gid, '_cvd_referral_code', true ), 'sales' => 0, 'pendiente' => 0.0, 'devengada' => 0.0, 'pagada' => 0.0 );
		}
		return array_values( $rows );
	}

	private static function state(): array {
		$rate   = self::rate();
		$items  = array_map( array( __CLASS__, 'item_row' ), self::items() );
		$orders = array_map( array( __CLASS__, 'order_data' ), self::orders() );
		$today  = wp_date( 'Y-m-d' );
		$week_start = wp_date( 'Y-m-d', strtotime( 'monday this week', (int) current_time( 'timestamp' ) ) );
		$month  = wp_date( 'Y-m' );
		$sales  = array( 'today' => 0.0, 'week' => 0.0, 'month' => 0.0, 'todayN' => 0, 'weekN' => 0, 'monthN' => 0 );
		$active = 0;
		$counts = array_fill_keys( array_keys( self::STATUSES ), 0 );
		$spark  = array();
		for ( $i = 6; $i >= 0; $i-- ) {
			$d = wp_date( 'Y-m-d', strtotime( '-' . $i . ' days', (int) current_time( 'timestamp' ) ) );
			$spark[ $d ] = 0.0;
		}
		foreach ( $orders as $o ) {
			$counts[ $o['status'] ]++;
			if ( in_array( $o['status'], array( 'nuevo', 'confirmado', 'preparando', 'en_camino' ), true ) ) { $active++; }
			if ( 'cancelado' === $o['status'] ) { continue; }
			$day = substr( $o['date'], 0, 10 );
			if ( isset( $spark[ $day ] ) ) { $spark[ $day ] = round( $spark[ $day ] + $o['total'], 2 ); }
			if ( $day === $today ) { $sales['today'] += $o['total']; $sales['todayN']++; }
			if ( $day >= $week_start && $day <= $today ) { $sales['week'] += $o['total']; $sales['weekN']++; }
			if ( 0 === strpos( $day, $month ) ) { $sales['month'] += $o['total']; $sales['monthN']++; }
		}
		foreach ( array( 'today', 'week', 'month' ) as $k ) { $sales[ $k ] = round( $sales[ $k ], 2 ); }
		$low = array();
		foreach ( $items as $it ) {
			if ( 'activo' === $it['visibility'] && null !== $it['stock'] && $it['stock'] <= self::LOW_STOCK ) {
				$low[] = array( 'id' => $it['id'], 'title' => $it['title'], 'stock' => $it['stock'] );
			}
		}

		$analytics = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::analytics_summary( self::$seller->ID, 7 ) : array( 'visits' => 0, 'todayVisits' => 0, 'deltaPct' => 0, 'series' => array() );
		$conv = $analytics['visits'] > 0 ? round( ( $sales['weekN'] / $analytics['visits'] ) * 100, 1 ) : 0.0;
		$crm  = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::crm_list( self::$seller->ID ) : array( 'counts' => array( 'nuevo' => 0, 'cotizado' => 0, 'seguimiento' => 0, 'compro' => 0 ), 'customers' => array() );
		$brand = CVD_Seller_Storefront::brand( self::$seller );

		return array(
			'rate'         => $rate,
			'rateMode'     => (string) get_user_meta( self::$seller->ID, '_cvd_store_rate_mode', true ) ?: 'auto',
			'sales'        => $sales,
			'spark'        => array_values( $spark ),
			'analytics'    => array_merge( $analytics, array( 'conversion' => $conv ) ),
			'activeOrders' => $active,
			'counts'       => $counts,
			'lowStock'     => $low,
			'items'        => $items,
			'orders'       => $orders,
			'crm'          => $crm,
			'gestoras'     => self::gestoras(),
			'pct'          => self::commission_pct(),
			'brand'        => $brand,
			'categories'   => array_values( array_filter( array_map( 'strval', (array) get_user_meta( self::$seller->ID, '_cvd_seller_cats', true ) ) ) ),
			'payments'     => class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::payments_of( self::$seller->ID ) : array(),
			'shipping'     => class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::shipping_of( self::$seller->ID ) : array(),
			'hours'        => class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::hours_of( self::$seller->ID ) : array( 'configured' => false ),
			'addressInfo'  => class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::address_of( self::$seller->ID ) : array( 'address' => '', 'mapUrl' => '' ),
			'deliveryRules'=> class_exists( 'CVD_Seller_Receipt' ) ? CVD_Seller_Receipt::delivery_rules_of( self::$seller->ID ) : array(),
			'coupons'      => class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::coupons_of( self::$seller->ID ) : array(),
			'banner'       => class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::banner_of( self::$seller->ID ) : array(),
			'reviews'      => class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::reviews_of( self::$seller->ID, false ) : array(),
			'gemini'       => class_exists( 'CVD_Seller_Gemini' ) ? CVD_Seller_Gemini::status( self::$seller->ID ) : array( 'connected' => false, 'last4' => '' ),
			'settings'     => array(
				'name'     => $brand['name'],
				'slogan'   => $brand['slogan'],
				'color'    => $brand['color'],
				'accent'   => $brand['accent'],
				'whatsapp' => CVD_Seller_Store::client_phone( self::$seller ),
				'showCup'  => 'no' !== (string) get_user_meta( self::$seller->ID, '_cvd_seller_show_cup', true ),
				'indexable'=> 'yes' !== (string) get_user_meta( self::$seller->ID, '_cvd_store_noindex', true ),
				'verified' => $brand['verified'],
				'verifyReq'=> '1' === (string) get_user_meta( self::$seller->ID, '_cvd_store_verify_requested', true ),
			),
			'storeUrl'     => home_url( '/' . self::$brand_slug . '/' ),
			'plan'         => (string) ( get_user_meta( self::$seller->ID, '_cvd_store_plan', true ) ?: get_user_meta( self::$seller->ID, '_cvd_seller_plan', true ) ),
			'turnkeyUrl'   => home_url( '/llave-en-mano/' ),
		);
	}

	/* ====================================================================== acciones */

	private static function dispatch( string $action ): void {
		$res = null;
		$extra = array();
		switch ( $action ) {
			case 'state':
				break;
			case 'item_save':
				$res = self::act_item_save();
				if ( is_int( $res ) ) { $extra['itemId'] = $res; }
				break;
			case 'item_photo':
				$res = self::act_item_photo();
				if ( is_array( $res ) ) { self::json( array( 'ok' => true, 'photo' => $res ) ); }
				break;
			case 'item_delete':
				$res = self::act_item_delete();
				break;
			case 'visibility_set':
				$it = self::own_item( absint( self::in( 'id' ) ) );
				if ( ! $it ) { $res = new WP_Error( 'item', 'Producto no encontrado.' ); break; }
				$vis = sanitize_key( (string) self::in( 'visibility' ) );
				if ( ! in_array( $vis, array( 'activo', 'pausado', 'agotado' ), true ) ) { $res = new WP_Error( 'vis', 'Visibilidad no válida.' ); break; }
				update_post_meta( $it->ID, '_cvd_si_visibility', $vis );
				wp_update_post( array( 'ID' => $it->ID, 'post_status' => in_array( $vis, array( 'pausado', 'borrador' ), true ) ? 'draft' : 'publish' ) );
				break;
			case 'stock_set':
				$res = self::act_stock_set();
				break;
			case 'stock_adjust':
				$res = self::act_stock_adjust();
				break;
			case 'toggle':
				$res = self::act_toggle();
				break;
			case 'order_create':
				$res = self::act_order_create();
				if ( is_int( $res ) ) {
					$extra['orderId'] = $res;
					$op = get_post( $res );
					if ( $op && class_exists( 'CVD_Seller_Receipt' ) ) {
						$extra['receipt'] = CVD_Seller_Receipt::public_order( self::$seller, $op );
					}
				}
				break;
			case 'hours_save':
				$raw = json_decode( (string) self::in( 'payload' ), true );
				if ( is_array( $raw ) ) { update_user_meta( self::$seller->ID, '_cvd_store_hours', $raw ); }
				break;
			case 'store_info_save':
				$addr = trim( sanitize_text_field( (string) self::in( 'address' ) ) );
				$map  = trim( esc_url_raw( (string) self::in( 'map_url' ) ) );
				update_user_meta( self::$seller->ID, '_cvd_store_address', $addr );
				update_user_meta( self::$seller->ID, '_cvd_store_map_url', $map );
				$rraw = json_decode( (string) self::in( 'rules' ), true );
				if ( is_array( $rraw ) ) { update_user_meta( self::$seller->ID, '_cvd_delivery_rules', $rraw ); }
				break;
			case 'order_status':
				$o = self::own_order( absint( self::in( 'id' ) ) );
				if ( ! $o ) { $res = new WP_Error( 'pedido', 'Ese pedido no existe.' ); break; }
				$res = self::set_status( $o, sanitize_key( (string) self::in( 'status' ) ) );
				break;
			case 'order_notes':
				$o = self::own_order( absint( self::in( 'id' ) ) );
				if ( ! $o ) { $res = new WP_Error( 'pedido', 'Ese pedido no existe.' ); break; }
				update_post_meta( $o->ID, '_cvd_ss_public_note', mb_substr( sanitize_textarea_field( (string) self::in( 'public_note' ) ), 0, 500 ) );
				update_post_meta( $o->ID, '_cvd_ss_internal_note', mb_substr( sanitize_textarea_field( (string) self::in( 'internal_note' ) ), 0, 500 ) );
				break;
			case 'order_verify_payment':
				$o = self::own_order( absint( self::in( 'id' ) ) );
				if ( ! $o ) { $res = new WP_Error( 'pedido', 'Ese pedido no existe.' ); break; }
				$v = '1' === (string) self::in( 'verified' ) ? '1' : '0';
				update_post_meta( $o->ID, '_cvd_ss_payment_verified', $v );
				break;
			case 'crm_save':
				$res = self::act_crm_save();
				break;
			case 'commission_paid':
				$res = self::act_commission_paid();
				break;
			case 'gestora_add':
				$gu = self::gestora_by_code( sanitize_text_field( (string) self::in( 'code' ) ) );
				if ( ! $gu ) { $res = new WP_Error( 'gestora', 'No encontré ninguna gestora con ese código.' ); break; }
				$list = array_map( 'absint', (array) get_user_meta( self::$seller->ID, '_cvd_sp_gestoras', true ) );
				$list[] = (int) $gu->ID;
				update_user_meta( self::$seller->ID, '_cvd_sp_gestoras', array_values( array_unique( array_filter( $list ) ) ) );
				break;
			case 'gestora_pct':
				$pct = max( 0.0, min( 100.0, round( (float) self::in( 'pct' ), 1 ) ) );
				update_user_meta( self::$seller->ID, '_cvd_seller_commission_pct', $pct );
				break;
			case 'settings':
				$res = self::act_settings();
				break;
			case 'logo_upload':
				$res = self::act_logo_upload();
				break;
			case 'payments_save':
				$raw = json_decode( (string) self::in( 'payload' ), true );
				if ( is_array( $raw ) && 304 === (int) self::$seller->ID ) {
					if ( empty( $raw['methods'] ) || ! is_array( $raw['methods'] ) ) {
						self::json( array( 'ok' => false, 'error' => 'Métodos de pago inválidos.' ), 422 ); return;
					}
					foreach ( $raw['methods'] as &$pay_method ) {
						if ( ! is_array( $pay_method ) ) {
							unset( $pay_method );
							self::json( array( 'ok' => false, 'error' => 'Métodos de pago inválidos.' ), 422 ); return;
						}
						$pay_method['details'] = trim( sanitize_textarea_field( (string) ( is_scalar( $pay_method['details'] ?? '' ) ? ( $pay_method['details'] ?? '' ) : '' ) ) );
						if ( 'efectivo' !== ( $pay_method['key'] ?? '' ) && ! empty( $pay_method['active'] ) && '' === $pay_method['details'] ) {
							$pay_label = (string) ( $pay_method['label'] ?? 'este método' );
							unset( $pay_method );
							self::json( array( 'ok' => false, 'error' => 'Añade los datos de cobro de ' . $pay_label . ' para activarlo.' ), 422 ); return;
						}
					}
					unset( $pay_method );
				}
				if ( is_array( $raw ) ) { update_user_meta( self::$seller->ID, '_cvd_store_payments', $raw ); }
				break;
			case 'shipping_save':
				$raw = json_decode( (string) self::in( 'payload' ), true );
				if ( is_array( $raw ) ) { update_user_meta( self::$seller->ID, '_cvd_store_shipping', $raw ); }
				break;
			case 'coupons_save':
				$raw = json_decode( (string) self::in( 'payload' ), true );
				if ( is_array( $raw ) ) { update_user_meta( self::$seller->ID, '_cvd_store_coupons', array_values( $raw ) ); }
				break;
			case 'banner_save':
				update_user_meta( self::$seller->ID, '_cvd_store_banner', array(
					'active' => '1' === (string) self::in( 'active' ),
					'text'   => mb_substr( sanitize_text_field( (string) self::in( 'text' ) ), 0, 120 ),
				) );
				break;
			case 'review_moderate':
				global $wpdb;
				$rid = absint( self::in( 'id' ) );
				$st  = in_array( self::in( 'status' ), array( 'approved', 'hidden' ), true ) ? (string) self::in( 'status' ) : 'hidden';
				$wpdb->update( $wpdb->prefix . 'cvd_store_reviews', array( 'status' => $st ), array( 'id' => $rid, 'seller_id' => self::$seller->ID ) );
				break;
			case 'verify_request':
				update_user_meta( self::$seller->ID, '_cvd_store_verify_requested', '1' );
				break;
			case 'gemini_save':
				if ( class_exists( 'CVD_Seller_Gemini' ) ) { $res = CVD_Seller_Gemini::save_key( self::$seller->ID, (string) self::in( 'key' ) ); }
				break;
			case 'gemini_delete':
				if ( class_exists( 'CVD_Seller_Gemini' ) ) { CVD_Seller_Gemini::delete_key( self::$seller->ID ); }
				break;
			case 'gemini_studio':
				if ( class_exists( 'CVD_Seller_Gemini' ) ) {
					$res = CVD_Seller_Gemini::studio_photo( self::$seller->ID, absint( self::in( 'photo_id' ) ), sanitize_text_field( (string) self::in( 'title' ) ) );
					if ( is_array( $res ) ) { self::json( array( 'ok' => true, 'preview' => $res ) ); }
				}
				break;
			case 'revolico_export':
				$it = self::own_item( absint( self::in( 'id' ) ) );
				if ( ! $it ) { $res = new WP_Error( 'item', 'Producto no encontrado.' ); break; }
				$payload = class_exists( 'CVD_Seller_Export' ) ? CVD_Seller_Export::revolico_payload( $it, self::$seller, self::rate() ) : array();
				self::json( array( 'ok' => true, 'revolico' => $payload ) );
				break;
			case 'pin_change':
				$res = self::act_pin_change();
				break;
			default:
				self::json( array( 'ok' => false, 'error' => 'Acción desconocida.' ), 400 );
		}
		if ( is_wp_error( $res ) ) {
			$err_data = $res->get_error_data();
			$err_status = ( is_array( $err_data ) && isset( $err_data['status'] ) ) ? (int) $err_data['status'] : 422;
			self::json( array( 'ok' => false, 'error' => $res->get_error_message() ), $err_status );
		}
		self::json( array_merge( array( 'ok' => true, 'state' => self::state() ), $extra ) );
	}

	private static function act_item_save() {
		$id    = absint( self::in( 'id' ) );
		$title = trim( sanitize_text_field( (string) self::in( 'title' ) ) );
		$price = round( (float) str_replace( ',', '.', (string) self::in( 'price' ) ), 2 );
		$desc  = trim( sanitize_textarea_field( (string) self::in( 'desc' ) ) );
		$cat   = trim( sanitize_text_field( (string) self::in( 'category' ) ) );
		$vis   = sanitize_key( (string) self::in( 'visibility', 'activo' ) );
		if ( ! in_array( $vis, array( 'activo', 'pausado', 'agotado', 'borrador' ), true ) ) { $vis = 'activo'; }
		$reg_in = trim( (string) self::in( 'regular_price', '' ) );
		$reg_price = '' !== $reg_in ? round( (float) str_replace( ',', '.', $reg_in ), 2 ) : 0.0;
		$stock = max( 0, min( 99999, (int) self::in( 'stock', 1 ) ) );

		if ( '' === $title ) { return new WP_Error( 'item', 'Escribe el título del producto.' ); }
		if ( $price < CVD_Seller_Store::MIN_PRICE ) { return new WP_Error( 'item', 'Ponle el precio antes de guardarlo (mínimo USD 0.10).' ); }

		$was_existing = $id > 0;
		$old_cat = '';
		$old_reg = 0.0;
		$old_price = 0.0;
		if ( $was_existing ) {
			if ( ! self::own_item( $id ) ) { return new WP_Error( 'item', 'Ese producto no te pertenece.' ); }
			$old_cat   = self::item_category( $id );
			$old_reg   = self::item_regular_price( $id );
			$old_price = round( (float) get_post_meta( $id, '_cvd_si_price', true ), 2 );
		}
		$cat_explicit = '1' === (string) self::in( 'category_changed', '' );
		$cat_changed  = isset( $_POST['category'] ) && $cat !== $old_cat && ( '' !== $cat || $cat_explicit || ! $was_existing ); // phpcs:ignore

		$reg_explicit = '1' === (string) self::in( 'pricing_changed', '' );
		$reg_num      = str_replace( ',', '.', $reg_in );
		$reg_mode     = 'preserve';
		if ( $reg_explicit && '' === $reg_in ) {
			if ( $old_reg > 0 ) { $reg_mode = 'clear'; }
		} elseif ( '' !== $reg_in ) {
			if ( ! is_numeric( $reg_num ) || ! is_finite( $reg_price ) ) {
				return new WP_Error( 'item', 'Escribe un precio regular válido.' );
			}
			if ( $reg_explicit && 0.0 === $reg_price ) {
				if ( $old_reg > 0 ) { $reg_mode = 'clear'; }
			} elseif ( $reg_price <= $price ) {
				return new WP_Error( 'item', 'El precio de oferta debe ser menor que el precio regular.' );
			} elseif ( abs( $reg_price - $old_reg ) > 0.001 || abs( $price - $old_price ) > 0.001 ) {
				$reg_mode = 'set';
			}
		}
		if ( 'preserve' === $reg_mode && $old_reg > 0 ) {
			if ( $price >= $old_reg ) {
				if ( abs( $price - $old_price ) > 0.001 ) {
					return new WP_Error( 'item', 'El precio de oferta debe ser menor que el precio regular. Edita o quita la oferta.' );
				}
			} elseif ( abs( $price - $old_price ) > 0.001 ) {
				$reg_mode  = 'set';
				$reg_price = $old_reg;
			}
		}

		$vars_preview = json_decode( (string) self::in( 'variants', 'null' ), true );
		if ( is_array( $vars_preview ) && ! empty( $vars_preview['options'] ) && is_array( $vars_preview['options'] ) ) {
			if ( CVD_Seller_Storefront::wc_ids_ajenos( $vars_preview, (int) self::$seller->ID ) ) {
				return new WP_Error( 'permiso', 'Ese producto de WooCommerce no es de tu tienda.', array( 'status' => 403 ) );
			}
		}

		if ( $id > 0 ) {
			$existing = self::own_item( $id );
			if ( ! $existing ) { return new WP_Error( 'item', 'Ese producto no te pertenece.' ); }
			// Guardar un borrador no lo publica. Elegir Activo/Agotado en el editor sí es la activación explícita.
			$pedido  = in_array( $vis, array( 'pausado', 'borrador' ), true ) ? 'draft' : 'publish';
			$activar = isset( $_POST['visibility'] ) && in_array( $vis, array( 'activo', 'agotado' ), true ); // phpcs:ignore
			$next_status = CVD_Seller_Store::conservar_draft_al_editar( (string) $existing->post_status, $pedido, $activar );
			wp_update_post( array( 'ID' => $id, 'post_title' => $title, 'post_content' => $desc, 'post_status' => $next_status ) );
		} else {
			$limits = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::limits_of( self::$seller->ID ) : array( 'max_items' => 2000 );
			if ( count( self::items() ) >= (int) $limits['max_items'] ) {
				return new WP_Error( 'item', 'Alcanzaste el tope de productos permitidos.' );
			}
			$id = (int) wp_insert_post( array(
				'post_type'    => CVD_Seller_Store::ITEM,
				'post_status'  => in_array( $vis, array( 'pausado', 'borrador' ), true ) ? 'draft' : 'publish',
				'post_title'   => $title,
				'post_content' => $desc,
				'post_author'  => self::$seller->ID,
			), true );
			if ( ! $id ) { return new WP_Error( 'item', 'No se pudo crear el producto.' ); }
		}

		update_post_meta( $id, '_cvd_si_price', $price );
		self::change_item_offer( $id, $reg_mode, $price, $reg_price );
		update_post_meta( $id, '_cvd_si_visibility', $vis );
		if ( $cat_changed ) {
			self::change_item_category( $id, $old_cat, $cat );
		} elseif ( $was_existing && '' !== $old_cat && '' === (string) get_post_meta( $id, '_cvd_si_category', true ) ) {
			update_post_meta( $id, '_cvd_si_category', $old_cat );
		} elseif ( ! $was_existing ) {
			update_post_meta( $id, '_cvd_si_category', '' );
		}
		update_post_meta( $id, '_cvd_si_stock', $stock );
		update_post_meta( $id, '_cvd_si_review', 'approved' );

		$photos_raw = json_decode( (string) self::in( 'photos', '[]' ), true );
		if ( is_array( $photos_raw ) ) {
			$pids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $photos_raw ) ) ) ), 0, 12 );
			update_post_meta( $id, '_cvd_si_photos', $pids );
		}

		$vars_raw = json_decode( (string) self::in( 'variants', 'null' ), true );
		if ( is_array( $vars_raw ) && ! empty( $vars_raw['options'] ) ) {
			$clean_opts = array();
			$vsum = 0;
			foreach ( $vars_raw['options'] as $vo ) {
				$lbl = self::clean( (string) ( $vo['label'] ?? '' ) );
				if ( '' === $lbl ) { continue; }
				$st = max( 0, (int) ( $vo['stock'] ?? 0 ) );
				$vsum += $st;
				$clean_opts[] = array(
					'key'   => sanitize_title( (string) ( $vo['key'] ?? $lbl ) ),
					'label' => $lbl,
					'stock' => $st,
					'price' => isset( $vo['price'] ) && (float) $vo['price'] > 0 ? round( (float) $vo['price'], 2 ) : $price,
					'photo' => absint( $vo['photo'] ?? 0 ),
					'wc'    => absint( $vo['wc'] ?? 0 ),
				);
			}
			if ( $clean_opts ) {
				$pack = array(
					'label'   => self::clean( (string) ( $vars_raw['label'] ?? 'Opción' ) ) ?: 'Opción',
					'options' => $clean_opts,
				);
				if ( CVD_Seller_Storefront::wc_ids_ajenos( $pack, (int) self::$seller->ID ) ) {
					return new WP_Error( 'permiso', 'Ese producto de WooCommerce no es de tu tienda.', array( 'status' => 403 ) );
				}
				CVD_Seller_Storefront::variants_save( $id, $pack );
			} else {
				delete_post_meta( $id, '_cvd_si_variants' );
			}
		} elseif ( '[]' === trim( (string) self::in( 'variants' ) ) || 'null' === trim( (string) self::in( 'variants' ) ) ) {
			delete_post_meta( $id, '_cvd_si_variants' );
		}

		$wh_raw = json_decode( (string) self::in( 'wholesale', '[]' ), true );
		if ( is_array( $wh_raw ) ) {
			$clean_wh = array();
			foreach ( $wh_raw as $t ) {
				$mq = max( 2, (int) ( $t['min_qty'] ?? 0 ) );
				$val = round( (float) ( $t['value'] ?? 0 ), 2 );
				$tp = 'price' === ( $t['type'] ?? 'percent' ) ? 'price' : 'percent';
				if ( $val > 0 ) { $clean_wh[] = array( 'min_qty' => $mq, 'type' => $tp, 'value' => $val ); }
			}
			update_post_meta( $id, '_cvd_si_wholesale', $clean_wh );
		}

		self::sync_wc( $id );
		return $id;
	}

	private static function act_item_photo() {
		if ( empty( $_FILES['file']['tmp_name'] ) || UPLOAD_ERR_OK !== (int) ( $_FILES['file']['error'] ?? 1 ) ) { // phpcs:ignore
			return new WP_Error( 'foto', 'No se recibió la foto.' );
		}
		if ( (int) ( $_FILES['file']['size'] ?? 0 ) > 12 * 1024 * 1024 ) { // phpcs:ignore
			return new WP_Error( 'foto', 'La imagen supera los 12 MB.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$aid = media_handle_upload( 'file', 0 );
		if ( is_wp_error( $aid ) || ! $aid ) {
			return new WP_Error( 'foto', 'No se pudo subir la imagen.' );
		}
		return array( 'id' => (int) $aid, 'url' => (string) wp_get_attachment_image_url( (int) $aid, 'medium' ) );
	}

	private static function act_item_delete() {
		$it = self::own_item( absint( self::in( 'id' ) ) );
		if ( ! $it ) { return new WP_Error( 'item', 'Producto no encontrado.' ); }
		$has_orders = get_posts( array( 'post_type' => CVD_Seller_Store::SALE, 'author' => self::$seller->ID, 'meta_key' => '_cvd_ss_item', 'meta_value' => $it->ID, 'posts_per_page' => 1, 'fields' => 'ids' ) );
		if ( $has_orders ) {
			update_post_meta( $it->ID, '_cvd_si_visibility', 'pausado' );
			wp_update_post( array( 'ID' => $it->ID, 'post_status' => 'draft' ) );
		} else {
			wp_trash_post( $it->ID );
		}
		return true;
	}

	private static function act_stock_set() {
		$it = self::own_item( absint( self::in( 'id' ) ) );
		if ( ! $it ) { return new WP_Error( 'item', 'Ese producto no existe.' ); }
		$n = max( 0, min( 99999, (int) self::in( 'stock' ) ) );
		$v = sanitize_title( (string) self::in( 'variant' ) );
		if ( '' !== $v && CVD_Seller_Storefront::has_variants( $it->ID ) ) {
			if ( ! CVD_Seller_Storefront::variant_set( $it->ID, $v, $n ) ) { return new WP_Error( 'variante', 'Variante no encontrada.' ); }
			return true;
		}
		update_post_meta( $it->ID, '_cvd_si_stock', $n );
		self::sync_wc( $it->ID );
		return true;
	}

	private static function act_stock_adjust() {
		$it = self::own_item( absint( self::in( 'id' ) ) );
		if ( ! $it ) { return new WP_Error( 'item', 'Ese producto no existe.' ); }
		$delta = (int) self::in( 'delta' );
		if ( 0 === $delta ) { return true; }
		$v = sanitize_title( (string) self::in( 'variant' ) );
		if ( $delta > 0 ) {
			self::stock_give_back( $it->ID, $delta, $v );
		} else {
			if ( ! self::stock_take( $it->ID, abs( $delta ), $v ) ) {
				return new WP_Error( 'stock', 'No queda suficiente stock.' );
			}
		}
		return true;
	}

	private static function act_toggle() {
		$it = self::own_item( absint( self::in( 'id' ) ) );
		if ( ! $it ) { return new WP_Error( 'item', 'Ese producto no existe.' ); }
		$next = 'publish' === $it->post_status ? 'draft' : 'publish';
		update_post_meta( $it->ID, '_cvd_si_visibility', 'publish' === $next ? 'activo' : 'pausado' );
		wp_update_post( array( 'ID' => $it->ID, 'post_status' => $next ) );
		return true;
	}

	private static function act_order_create() {
		$lines = json_decode( (string) self::in( 'lines', '[]' ), true );
		return self::create_order( self::$seller->ID, array(
			'item'           => absint( self::in( 'item' ) ),
			'qty'            => absint( self::in( 'qty', 1 ) ),
			'variant'        => (string) self::in( 'variant' ),
			'lines'          => is_array( $lines ) && $lines ? $lines : null,
			'buyer'          => (string) self::in( 'buyer' ),
			'phone'          => (string) self::in( 'phone' ),
			'gestoraCode'    => (string) self::in( 'gestoraCode' ),
			'public_note'    => (string) self::in( 'public_note' ),
			'internal_note'  => (string) self::in( 'internal_note' ),
			'payment_method' => (string) self::in( 'payment_method', 'efectivo' ),
			'channel'        => (string) self::in( 'channel', 'pos' ),
			'status'         => (string) self::in( 'status', 'entregado' ),
		) );
	}

	private static function act_crm_save() {
		global $wpdb;
		$phone = (string) self::in( 'phone' );
		$name  = (string) self::in( 'name' );
		$stage = (string) self::in( 'stage' );
		$rem_h = (int) self::in( 'reminder_hours', 0 );
		$id = CVD_Seller_Plans::crm_upsert( self::$seller->ID, $phone, $name, $stage, 0.0 );
		if ( ! $id ) { return new WP_Error( 'crm', 'Escribe un número de WhatsApp válido.' ); }
		if ( $rem_h > 0 ) {
			$at = wp_date( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) + $rem_h * HOUR_IN_SECONDS );
			$wpdb->update( $wpdb->prefix . 'cvd_store_customers', array( 'reminder_at' => $at ), array( 'id' => $id, 'seller_id' => self::$seller->ID ) );
		}
		return true;
	}

	private static function act_commission_paid() {
		$gid = absint( self::in( 'gestoraId' ) );
		if ( ! $gid ) { return new WP_Error( 'gestora', 'Gestora no válida.' ); }
		foreach ( self::orders() as $o ) {
			if ( absint( get_post_meta( $o->ID, '_cvd_ss_gestora', true ) ) !== $gid ) { continue; }
			if ( 'devengada' === (string) get_post_meta( $o->ID, '_cvd_ss_commission_state', true ) ) {
				update_post_meta( $o->ID, '_cvd_ss_commission_state', 'pagada' );
				update_post_meta( $o->ID, '_cvd_ss_commission_paid_at', current_time( 'mysql' ) );
			}
		}
		return true;
	}

	private static function act_settings() {
		$name   = trim( sanitize_text_field( (string) self::in( 'name' ) ) );
		$slogan = trim( sanitize_text_field( (string) self::in( 'slogan' ) ) );
		$wa     = preg_replace( '/\D+/', '', (string) self::in( 'whatsapp' ) );
		$color  = trim( (string) self::in( 'color' ) );
		$accent = trim( (string) self::in( 'accent' ) );
		if ( '' !== $name ) { update_user_meta( self::$seller->ID, '_cvd_seller_name', mb_substr( $name, 0, 60 ) ); }
		update_user_meta( self::$seller->ID, '_cvd_seller_slogan', mb_substr( $slogan, 0, 90 ) );
		update_user_meta( self::$seller->ID, '_cvd_seller_brand_slogan', mb_substr( $slogan, 0, 90 ) );
		if ( strlen( $wa ) >= 8 ) {
			if ( 8 === strlen( $wa ) ) { $wa = '53' . $wa; }
			update_user_meta( self::$seller->ID, '_cvd_seller_whatsapp', $wa );
			update_user_meta( self::$seller->ID, '_cvd_store_owner_phone', $wa );
		}
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) { update_user_meta( self::$seller->ID, '_cvd_seller_color', strtoupper( $color ) ); update_user_meta( self::$seller->ID, '_cvd_seller_brand_color', strtoupper( $color ) ); }
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $accent ) ) { update_user_meta( self::$seller->ID, '_cvd_seller_brand_accent', strtoupper( $accent ) ); }
		if ( isset( $_POST['showCup'] ) ) { update_user_meta( self::$seller->ID, '_cvd_seller_show_cup', '1' === (string) self::in( 'showCup' ) ? 'yes' : 'no' ); } // phpcs:ignore
		if ( isset( $_POST['indexable'] ) ) { update_user_meta( self::$seller->ID, '_cvd_store_noindex', '1' === (string) self::in( 'indexable' ) ? 'no' : 'yes' ); } // phpcs:ignore
		if ( isset( $_POST['rateMode'] ) ) { // phpcs:ignore
			$rm = 'manual' === self::in( 'rateMode' ) ? 'manual' : 'auto';
			update_user_meta( self::$seller->ID, '_cvd_store_rate_mode', $rm );
			$rv = (float) self::in( 'rateManual' );
			if ( $rv > 0 ) { update_user_meta( self::$seller->ID, '_cvd_store_rate_manual', round( $rv, 2 ) ); }
		}
		return true;
	}

	private static function act_logo_upload() {
		$up = self::act_item_photo();
		if ( is_wp_error( $up ) ) { return $up; }
		update_user_meta( self::$seller->ID, '_cvd_seller_avatar_id', $up['id'] );
		update_user_meta( self::$seller->ID, '_cvd_seller_isotipo_id', $up['id'] );
		update_user_meta( self::$seller->ID, '_cvd_seller_logo_id', $up['id'] );
		update_user_meta( self::$seller->ID, '_cvd_seller_brand_avatar', $up['id'] );
		update_user_meta( self::$seller->ID, '_cvd_seller_brand_logo', $up['id'] );
		update_user_meta( self::$seller->ID, '_cvd_seller_brand_icon', $up['id'] );
		return true;
	}

	private static function act_pin_change() {
		$cur = trim( (string) self::in( 'current' ) );
		$n1  = trim( (string) self::in( 'new1' ) );
		$n2  = trim( (string) self::in( 'new2' ) );
		if ( '' !== self::pin_hash() && ! wp_check_password( $cur, self::pin_hash() ) ) { return new WP_Error( 'pin', 'El PIN actual no coincide.' ); }
		if ( ! preg_match( '/^\d{4,6}$/', $n1 ) ) { return new WP_Error( 'pin', 'El nuevo PIN debe tener entre 4 y 6 números.' ); }
		if ( $n1 !== $n2 ) { return new WP_Error( 'pin', 'Los PIN nuevos no coinciden.' ); }
		update_user_meta( self::$seller->ID, '_cvd_seller_panel_pin_hash', wp_hash_password( $n1 ) );
		self::set_cookie();
		return true;
	}

	private static function act_csv_export(): void {
		$type = sanitize_key( (string) ( $_REQUEST['type'] ?? 'pedidos' ) ); // phpcs:ignore
		$slug = self::$brand_slug ?: 'tienda';
		if ( 'productos' === $type ) {
			$rows = array();
			foreach ( self::items() as $p ) {
				$r = self::item_row( $p );
				$rows[] = array( $r['id'], $r['title'], $r['price'], $r['stock'] ?? '', $r['visibility'], $r['consultas'] );
			}
			CVD_Seller_Export::stream_csv( $slug . '-productos.csv', array( 'ID', 'Producto', 'Precio USD', 'Stock', 'Visibilidad', 'Consultas' ), $rows );
		}
		if ( 'clientes' === $type ) {
			$crm = CVD_Seller_Plans::crm_list( self::$seller->ID );
			$rows = array();
			foreach ( $crm['customers'] as $c ) {
				$rows[] = array( $c['name'], '+' . $c['phone'], $c['stage'], $c['orders'], $c['totalUsd'], $c['lastOrder'] );
			}
			CVD_Seller_Export::stream_csv( $slug . '-clientes.csv', array( 'Cliente', 'WhatsApp', 'Etapa', 'Pedidos', 'Total USD', 'Último pedido' ), $rows );
		}
		// pedidos (NUNCA exporta internal_note)
		$rows = array();
		foreach ( self::orders() as $o ) {
			$d = self::order_data( $o );
			$rows[] = array( '#' . $d['id'], $d['date'], $d['buyer'], $d['phone'], $d['title'], $d['total'], $d['totalCup'], $d['paymentMethod'], $d['statusLabel'], $d['channel'], $d['publicNote'] );
		}
		CVD_Seller_Export::stream_csv( $slug . '-pedidos.csv', array( 'Pedido', 'Fecha', 'Cliente', 'WhatsApp', 'Detalle', 'Total USD', 'Total CUP', 'Pago', 'Estado', 'Canal', 'Nota cliente' ), $rows );
	}

	/* ====================================================================== vistas */

	private static function render_login( string $error = '' ): void {
		$b = CVD_Seller_Storefront::brand( self::$seller );
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Panel · <?php echo esc_html( $b['name'] ); ?></title>
<style>
:root{--brand:<?php echo esc_attr( $b['color'] ); ?>}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#F7F8FA;color:#0F172A;font:15px/1.45 -apple-system,BlinkMacSystemFont,"Inter",sans-serif;padding:20px}
.box{width:100%;max-width:360px;background:#fff;border:1px solid #E5E7EB;border-radius:20px;padding:26px 20px;text-align:center;box-shadow:0 12px 32px rgba(15,23,42,.06)}
.av{width:56px;height:56px;border-radius:50%;margin:0 auto 10px;background:#EBF5F0;color:var(--brand);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:20px;overflow:hidden}
.av img{width:100%;height:100%;object-fit:cover}
h1{margin:0 0 4px;font-size:20px}
p{margin:0 0 18px;font-size:13px;color:#64748B}
input{width:100%;min-height:50px;border:1px solid #CBD5E1;border-radius:12px;text-align:center;font-size:22px;letter-spacing:.35em;margin-bottom:12px;outline:none}
input:focus{border-color:var(--brand)}
button{width:100%;min-height:48px;border:0;border-radius:999px;background:var(--brand);color:#fff;font-weight:700;font-size:15px;cursor:pointer}
.err{color:#B91C1C;font-size:13px;font-weight:600;margin-bottom:10px}
</style></head><body>
<form class="box" method="post" action="<?php echo esc_url( self::$base ); ?>">
  <input type="hidden" name="cvd_action" value="login">
  <div class="av"><?php echo $b['avatar'] ? '<img src="' . esc_url( $b['avatar'] ) . '" alt="">' : esc_html( strtoupper( mb_substr( $b['name'], 0, 2 ) ) ); ?></div>
  <h1><?php echo esc_html( $b['name'] ); ?></h1>
  <p>Ingresa tu PIN para abrir tu panel</p>
  <?php if ( '' !== $error ) : ?><div class="err"><?php echo esc_html( $error ); ?></div><?php endif; ?>
  <input type="password" name="pin" inputmode="numeric" maxlength="6" placeholder="••••" autofocus required>
  <button type="submit">Entrar</button>
</form>
</body></html>
		<?php
	}

	private static function render_app(): void {
		$state = self::state();
		$b     = $state['brand'];
		$tok   = self::token();
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#FFFFFF">
<title>Panel · <?php echo esc_html( $b['name'] ); ?></title>
<style>
:root{
  --brand:<?php echo esc_attr( $b['color'] ); ?>;--accent:<?php echo esc_attr( $b['accent'] ); ?>;
  --bg:#FFFFFF;--surf:#F7F8FA;--line:#E5E7EB;--ink:#0F172A;--muted:#64748B;
  --ok:#15803D;--ok-bg:#EAF6EF;--warn:#B45309;--warn-bg:#FEF3C7;--err:#B91C1C;
}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;background:var(--surf);color:var(--ink);font:14.5px/1.4 -apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;overflow-x:hidden}
button,input,select,textarea{font:inherit;color:inherit}
button{cursor:pointer}
[hidden]{display:none!important}
.app{max-width:540px;margin:0 auto;min-height:100vh;padding:12px 14px calc(86px + env(safe-area-inset-bottom))}

/* Top bar */
.hdr{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.av{width:42px;height:42px;border-radius:50%;background:#F1F5F9;color:var(--brand);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:15px;overflow:hidden;flex:none}
.st-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:8px 0 12px}
.st-btn{min-height:42px;padding:6px 4px;border-radius:10px;border:1px solid var(--line);background:#fff;color:var(--ink);font-size:12.5px;font-weight:600;text-align:center;line-height:1.15;white-space:nowrap}
.st-btn.on{background:var(--brand);border-color:var(--brand);color:#fff;font-weight:700}
.st-btn:disabled{opacity:.5;cursor:default}
.st-btn.on:disabled{opacity:1}
.od-hdr{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px}
.od-left{display:flex;align-items:center;gap:8px;min-width:0}
.od-back{background:none;border:0;font-size:18px;padding:4px 6px;color:var(--ink)}
.od-title{font-size:16px;font-weight:800;line-height:1.2}
.od-sub{font-size:12px;color:var(--muted)}
.od-pos-btn{border:1px solid var(--accent);background:#fff;color:var(--accent);border-radius:10px;padding:7px 10px;font-size:12px;font-weight:700;white-space:nowrap}
.od-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:13px 14px;margin-bottom:10px}
.od-card h4{margin:0 0 10px;font-size:14.5px;font-weight:800}
.od-cli{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px}
.od-wa-pill{display:inline-flex;align-items:center;gap:5px;border:1px solid #CBD5E1;background:#fff;color:var(--ink);border-radius:9px;padding:6px 10px;font-size:12.5px;font-weight:600;text-decoration:none}
.od-deliv{display:flex;align-items:flex-start;gap:8px;padding:8px 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line);margin-bottom:8px;font-size:13px}
.od-deliv svg{width:18px;height:18px;flex:none;color:var(--ink);margin-top:2px}
.od-line{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding:6px 0}
.od-line b{font-size:13.5px;display:block}
.od-line small{font-size:12px;color:var(--muted)}
.od-tot{display:flex;justify-content:space-between;align-items:baseline;padding-top:10px;margin-top:6px;border-top:1px solid var(--line);font-size:15px;font-weight:800}
.od-pay-btn{width:100%;min-height:44px;border-radius:10px;border:1px solid var(--accent);background:#fff;color:var(--accent);font-weight:700;font-size:13.5px;margin-top:10px}
.od-bar{position:sticky;bottom:0;background:#fff;border-top:1px solid var(--line);margin:12px -16px -20px;padding:10px 16px calc(12px + env(safe-area-inset-bottom));display:grid;grid-template-columns:1fr 1fr;gap:8px;z-index:5}
.od-bar .btn,.od-bar .btn-out{min-height:46px;font-size:13.5px;border-radius:12px;display:flex;align-items:center;justify-content:center;text-decoration:none}
.note-int-box{background:#FAF8F2;border:1px solid #E7DFC8;border-radius:10px;padding:8px 10px;margin-top:8px}
.pmid b{white-space:normal;line-height:1.25;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.av img{width:100%;height:100%;object-fit:cover}
.hdr-mid{min-width:0;flex:1}
.hdr-mid h1{margin:0;font-size:18px;font-weight:800;letter-spacing:-.02em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wl-pill{display:inline-flex;align-items:center;gap:5px;background:#EBF5F0;color:#14532D;border-radius:999px;padding:2px 9px;font-size:11px;font-weight:700;margin-top:2px}
.wl-dot{width:6px;height:6px;border-radius:50%;background:#22C55E}
.icon-btn{width:40px;height:40px;border-radius:12px;border:1px solid var(--line);background:#fff;display:flex;align-items:center;justify-content:center;color:var(--ink);flex:none}

/* Rate pill */
.rate-bar{width:100%;display:flex;align-items:center;justify-content:space-between;background:#fff;border:1px solid var(--line);border-radius:12px;padding:9px 13px;margin-bottom:12px;font-size:13px;font-weight:600}
.rate-bar span{display:inline-flex;align-items:center;gap:6px;font-weight:700}

/* Hero sales card (Revolut emerald) */
.hero-card{background:linear-gradient(135deg,#0B3B2E 0%,var(--brand) 100%);color:#fff;border-radius:18px;padding:18px 16px;margin-bottom:12px;display:flex;align-items:center;justify-content:space-between;gap:10px;box-shadow:0 10px 24px rgba(15,61,53,.2)}
.hero-card small{display:block;font-size:12.5px;opacity:.85}
.hero-card strong{display:block;font-size:30px;font-weight:800;letter-spacing:-.03em;line-height:1.15;margin:3px 0}
.hero-card span{font-size:13px;opacity:.85}
.spark{width:120px;height:52px;flex:none}

/* KPI 3 cards */
.kpi3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:14px}
.kpi{background:#fff;border:1px solid var(--line);border-radius:14px;padding:11px 10px}
.kpi small{display:block;font-size:11.5px;color:var(--muted);margin-bottom:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.kpi b{display:block;font-size:21px;font-weight:800;letter-spacing:-.02em}
.kpi em{display:block;font-style:normal;font-size:11px;font-weight:700;color:var(--ok);margin-top:2px}

/* 4 quick actions */
.qa4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-bottom:14px;text-align:center}
.qa{background:transparent;border:0;display:flex;flex-direction:column;align-items:center;gap:6px;padding:2px}
.qa-ico{width:48px;height:48px;border-radius:50%;background:#fff;border:1px solid var(--line);display:flex;align-items:center;justify-content:center;color:var(--ink)}
.qa span{font-size:11.5px;font-weight:600;color:#334155}

/* Alert + list cards */
.alert-card{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 13px;margin-bottom:14px;text-align:left}
.adot{width:9px;height:9px;border-radius:50%;background:var(--accent);flex:none}
.sec-h{display:flex;align-items:center;justify-content:space-between;margin:14px 0 8px}
.sec-h h2{margin:0;font-size:16px;font-weight:800}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px;margin-bottom:10px}
.orow{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 0;border-bottom:1px solid #F1F5F9;cursor:pointer}
.orow:last-child{border-bottom:0;padding-bottom:0}
.orow:first-child{padding-top:0}
.pill{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;white-space:nowrap}
.st-nuevo{background:#EFF6FF;color:#1D4ED8}
.st-confirmado{background:#EAF6EF;color:#15803D}
.st-preparando{background:#EBF5F0;color:#0F4C3A}
.st-en_camino{background:#FEF3C7;color:#B45309}
.st-entregado{background:#DCFCE7;color:#166534}
.st-cancelado{background:#FEE2E2;color:#B91C1C}

/* Segment control */
.seg{display:grid;grid-template-columns:repeat(3,1fr);background:#fff;border:1px solid var(--line);border-radius:12px;padding:3px;margin-bottom:12px}
.seg button{border:0;background:transparent;border-radius:9px;min-height:38px;font-size:12.5px;font-weight:700;color:#475569;display:flex;align-items:center;justify-content:center;gap:5px}
.seg button.on{background:var(--brand);color:#fff}

/* Pills & inputs */
.chips{display:flex;gap:6px;overflow-x:auto;margin-bottom:10px;padding-bottom:2px;scrollbar-width:none}
.chips::-webkit-scrollbar{display:none}
.chip{border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 11px;font-size:12px;font-weight:600;white-space:nowrap}
.chip.on{background:var(--brand);border-color:var(--brand);color:#fff}
.inp{width:100%;min-height:42px;border:1px solid #CBD5E1;border-radius:11px;padding:0 11px;background:#fff;font-size:14.5px;outline:none}
.inp:focus{border-color:var(--brand)}
.btn{min-height:44px;border-radius:999px;border:0;background:var(--brand);color:#fff;font-weight:700;font-size:14px;padding:0 16px;display:inline-flex;align-items:center;justify-content:center;gap:6px}
.btn-out{min-height:42px;border-radius:11px;border:1px solid #CBD5E1;background:#fff;color:var(--ink);font-weight:700;font-size:13.5px;padding:0 14px;display:inline-flex;align-items:center;justify-content:center;gap:6px;text-decoration:none}
.btn-ai{min-height:40px;border-radius:11px;border:1px solid #E5C9A0;background:#FFFBF4;color:var(--brand);font-weight:700;font-size:13px;padding:0 12px;display:inline-flex;align-items:center;justify-content:center;gap:6px;width:100%}

/* Product row */
.prow{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px;margin-bottom:8px}
.pimg{width:54px;height:54px;border-radius:10px;object-fit:cover;background:#F1F5F9;flex:none}
.pmid{min-width:0;flex:1}
.pmid b{display:block;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pmid small{color:var(--muted);font-size:12px}
.stepper{display:inline-flex;align-items:center;border:1px solid var(--line);border-radius:10px;overflow:hidden;background:#fff}
.stepper button{width:32px;height:32px;border:0;background:#F8FAFC;font-weight:800;font-size:15px}
.stepper span{min-width:30px;text-align:center;font-weight:700;font-size:13px}

/* Notes boxes (screen 04) */
.note-pub{background:#F3F4F6;border-radius:12px;padding:10px 12px;margin:8px 0;font-size:13px}
.note-int{background:#FEF6EC;border:1px solid #F5DEC0;border-radius:12px;padding:10px 12px;margin:8px 0;font-size:13px}

/* CRM funnel */
.crm4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;margin-bottom:10px}
.crmk{background:#fff;border:1px solid var(--line);border-radius:12px;padding:9px 8px;text-align:left}
.crmk.on{background:var(--brand);border-color:var(--brand);color:#fff}
.crmk small{display:block;font-size:10.5px;opacity:.8;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.crmk b{font-size:18px;font-weight:800}

/* Store settings banner (screen 05) */
.brand-banner{background:linear-gradient(135deg,#092D23,var(--brand));color:#fff;border-radius:16px;padding:16px;display:flex;align-items:center;gap:12px;margin-bottom:12px}
.bb-av{width:54px;height:54px;border-radius:50%;background:#FAF8F3;color:var(--brand);display:flex;align-items:center;justify-content:center;font-family:Georgia,serif;font-size:20px;font-weight:700;overflow:hidden;flex:none}
.bb-av img{width:100%;height:100%;object-fit:cover}
.pal-row{display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px 12px;margin-bottom:10px}
.swatches{display:flex;gap:7px}
.sw{width:28px;height:28px;border-radius:50%;border:2px solid transparent;padding:2px;background:#fff}
.sw.on{border-color:var(--accent)}
.sw span{display:block;width:100%;height:100%;border-radius:50%}
.srow{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:13px 12px;margin-bottom:8px;text-align:left}
.srow b{display:block;font-size:14.5px}
.srow small{display:block;font-size:12px;color:var(--muted)}

/* Bottom nav (unified 5 thin-line icons) */
.bnav{position:fixed;left:0;right:0;bottom:0;z-index:40;background:#fff;border-top:1px solid var(--line);display:grid;grid-template-columns:repeat(5,1fr);padding:6px 4px calc(6px + env(safe-area-inset-bottom))}
.bnav button{border:0;background:transparent;display:flex;flex-direction:column;align-items:center;gap:3px;padding:4px 2px;font-size:11px;font-weight:600;color:#64748B;position:relative}
.bnav button.on{color:var(--brand)}
.bnav button.on::after{content:"";position:absolute;bottom:-4px;width:28px;height:3px;border-radius:99px;background:var(--brand)}
.bnav svg{width:21px;height:21px}

/* Bottom sheet */
.bk{position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:60;display:flex;align-items:flex-end;justify-content:center}
.sh{background:#fff;width:100%;max-width:540px;max-height:92vh;overflow-y:auto;border-radius:20px 20px 0 0;padding:16px 15px calc(22px + env(safe-area-inset-bottom))}
.sh-h{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
.sh-h h3{margin:0;font-size:17px}
.fld{margin-bottom:10px}
.fld label{display:block;font-size:12px;font-weight:700;color:#475569;margin-bottom:4px}
.toast{position:fixed;left:50%;bottom:84px;transform:translateX(-50%);background:#0F172A;color:#fff;padding:9px 15px;border-radius:999px;font-size:13px;font-weight:600;z-index:90}
</style>
</head>
<body>
<div class="app" id="app"></div>

<nav class="bnav" id="bnav">
  <button type="button" data-tab="inicio" class="on"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg><span>Inicio</span></button>
  <button type="button" data-tab="pedidos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg><span>Pedidos</span></button>
  <button type="button" data-tab="catalogo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/></svg><span>Catálogo</span></button>
  <button type="button" data-tab="clientes"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg><span>Clientes</span></button>
  <button type="button" data-tab="tienda"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 9l1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/><path d="M10 20v-5h4v5"/></svg><span>Tienda</span></button>
</nav>

<div class="bk" id="sheetBk" hidden><div class="sh" id="sheetIn"></div></div>
<div class="toast" id="toast" hidden></div>
<?php if ( class_exists( 'CVD_Seller_Receipt' ) ) { echo CVD_Seller_Receipt::script_tags(); } ?>
<script>
(function(){
  var S = <?php echo wp_json_encode( $state ); ?>;
  var BASE = <?php echo wp_json_encode( self::$base ); ?>;
  var TOK  = <?php echo wp_json_encode( $tok ); ?>;
  var tab = 'inicio', pedSeg = 'pedidos', catFilter = 'all', catQ = '', ordFilter = 'all', crmStage = 'all', posCart = [];

  var $ = function(id){ return document.getElementById(id); };
  function esc(s){ return String(s||'').replace(/[&<>"']/g,function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];}); }
  function toast(m){ var t=$('toast'); t.textContent=m; t.hidden=false; clearTimeout(t._t); t._t=setTimeout(function(){t.hidden=true;},2400); }
  function post(action, data){
    var fd = (data instanceof FormData) ? data : new FormData();
    if(!(data instanceof FormData)){ Object.keys(data||{}).forEach(function(k){ fd.append(k, data[k]); }); }
    fd.append('cvd_action', action);
    fd.append('_t', TOK);
    return fetch(BASE, { method:'POST', body:fd, credentials:'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){ if(!d.ok){ throw new Error(d.error || 'Error'); } if(d.state){ S = d.state; } return d; });
  }
  function openSheet(html){ $('sheetIn').innerHTML = html; $('sheetBk').hidden = false; }
  function closeSheet(){ $('sheetBk').hidden = true; }
  $('sheetBk').addEventListener('click', function(e){ if(e.target===$('sheetBk')) closeSheet(); });

  function sparkSvg(arr){
    var vals = arr && arr.length ? arr : [0,0,0,0,0,0,0];
    var mx = Math.max.apply(null, vals.concat([1]));
    var pts = vals.map(function(v,i){
      var x = Math.round((i/(vals.length-1||1))*110)+5;
      var y = Math.round(44 - (v/mx)*34);
      return x+','+y;
    });
    var last = pts[pts.length-1].split(',');
    return '<svg class="spark" viewBox="0 0 120 52" fill="none"><polyline points="'+pts.join(' ')+'" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="'+last[0]+'" cy="'+last[1]+'" r="3.5" fill="#FFFFFF"/></svg>';
  }

  function setTab(t, sub){
    tab = t;
    if(sub) pedSeg = sub;
    $('bnav').querySelectorAll('button').forEach(function(b){ b.classList.toggle('on', b.getAttribute('data-tab')===tab); });
    render();
    window.scrollTo({top:0});
  }
  $('bnav').addEventListener('click', function(e){
    var b = e.target.closest('button[data-tab]'); if(!b) return;
    setTab(b.getAttribute('data-tab'));
  });

  function render(){
    if(tab==='inicio') renderInicio();
    else if(tab==='pedidos') renderPedidos();
    else if(tab==='catalogo') renderCatalogo();
    else if(tab==='clientes') renderClientes();
    else renderTienda();
  }


  /* Oferta llave en mano: tarjeta discreta solo para plan gratis con 5 o más productos */
  function isFreePlan(){ return String(S.plan||'').toLowerCase() === 'free'; }
  function turnkeyDismissed(){ try { var t = Number(localStorage.getItem('cvd_tk_hide_until')||0); return t > Date.now(); } catch(e){ return false; } }
  function turnkeyCardHtml(){
    if(!isFreePlan() || turnkeyDismissed()) return '';
    var n = (S.items||[]).filter(function(it){ return it.visibility === 'activo'; }).length;
    if(n < 5) return '';
    return '<div class="card" id="tkCard" style="margin-top:14px;border:1px solid #E2E8F0">'
      + '<b style="display:block;font-size:14.5px">¿Sin tiempo para dejarla como marca grande?</b>'
      + '<small style="display:block;color:var(--muted);margin:3px 0 10px">Te la montamos en 48 h. Solo 2–3 cupos por semana.</small>'
      + '<div style="display:flex;align-items:center;gap:12px"><a class="btn-out" style="min-height:38px;font-size:13px;text-decoration:none" href="'+esc(S.turnkeyUrl||'/llave-en-mano/')+'">Ver llave en mano</a>'
      + '<button type="button" id="tkHide" style="border:0;background:transparent;color:var(--muted);font-size:13px;text-decoration:underline">Ahora no</button></div></div>';
  }
  function bindTurnkeyCard(){
    var b = $('tkHide'); if(!b) return;
    b.onclick = function(){ try { localStorage.setItem('cvd_tk_hide_until', String(Date.now() + 14*24*3600*1000)); } catch(e){} var c=$('tkCard'); if(c) c.remove(); };
  }

  /* ==================== TAB 1: INICIO ==================== */
  function renderInicio(){
    var b = S.brand, rate = Number(S.rate||0), cup = Math.round(S.sales.today * rate);
    var av = b.avatar ? '<img src="'+esc(b.avatar)+'" alt="">' : esc(b.name.slice(0,2).toUpperCase());
    var h = '<header class="hdr"><div class="av">'+av+'</div><div class="hdr-mid"><h1>'+esc(b.name)+'</h1><div class="wl-pill"><span class="wl-dot"></span>Marca blanca · Activa</div></div>'
      + '<button type="button" class="icon-btn" id="btnQrTop" aria-label="Compartir y QR"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM17 17h4v4h-4z"/></svg></button></header>';

    h += '<button type="button" class="rate-bar" id="btnRate"><span>Tasa ElToque</span><span><span class="wl-dot"></span>1 USD = '+Math.round(rate)+' CUP</span></button>';

    h += '<div class="hero-card"><div><small>Ventas hoy</small><strong>USD '+Number(S.sales.today).toFixed(2)+'</strong><span>'+(rate>0?cup.toLocaleString('es-ES')+' CUP':'Solo USD')+'</span></div>'+sparkSvg(S.spark)+'</div>';

    h += '<div class="kpi3">'
      + '<div class="kpi"><small>Visitas en vivo</small><b>'+(S.analytics.visits||0)+'</b><em>'+(S.analytics.deltaPct>=0?'↗ +':'↘ ')+(S.analytics.deltaPct||0)+' %</em></div>'
      + '<div class="kpi"><small>Pedidos activos</small><b>'+(S.activeOrders||0)+'</b><em>Hoy: '+(S.sales.todayN||0)+'</em></div>'
      + '<div class="kpi"><small>Conversión</small><b>'+Number(S.analytics.conversion||0).toFixed(1).replace('.',',')+' %</b><em>7 días</em></div>'
      + '</div>';

    h += '<div class="qa4">'
      + '<button type="button" class="qa" id="qaPos"><span class="qa-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="11" x2="10" y2="11"/><line x1="14" y1="11" x2="16" y2="11"/><line x1="8" y1="15" x2="16" y2="15"/></svg></span><span>Venta POS</span></button>'
      + '<button type="button" class="qa" id="qaNew"><span class="qa-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></span><span>Nuevo producto</span></button>'
      + '<button type="button" class="qa" id="qaCsv"><span class="qa-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg></span><span>Exportar CSV</span></button>'
      + '<button type="button" class="qa" id="qaQr"><span class="qa-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM17 17h4v4h-4z"/></svg></span><span>Tarjeta QR</span></button>'
      + '</div>';

    if(S.lowStock && S.lowStock.length){
      var names = S.lowStock.slice(0,2).map(function(x){return x.title;}).join(' · ');
      h += '<button type="button" class="alert-card" id="btnLow"><div style="display:flex;align-items:center;gap:10px;min-width:0"><span class="adot"></span><div style="min-width:0"><b style="display:block;font-size:14px">'+S.lowStock.length+' producto'+(S.lowStock.length===1?'':'s')+' con stock bajo</b><small style="color:var(--muted);display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(names)+'</small></div></div><span style="color:var(--accent);font-weight:700;font-size:13px;flex:none">Revisar ›</span></button>';
    }

    h += '<div class="sec-h"><h2>Últimos pedidos</h2><button type="button" style="border:0;background:transparent;color:var(--brand);font-weight:700;font-size:13px" id="btnAllOrd">Ver todos</button></div>';
    h += '<div class="card">';
    if(!S.orders.length){
      h += '<div style="text-align:center;color:var(--muted);padding:14px 4px;font-size:13px">Aún no hay pedidos. Comparte tu tienda o registra una Venta POS.</div>';
    } else {
      h += S.orders.slice(0,5).map(function(o){
        return '<div class="orow" data-oid="'+o.id+'"><div style="min-width:0"><b>#'+o.id+' · '+esc(o.paymentMethod)+'</b><div style="font-size:12px;color:var(--muted)">'+esc(o.buyer||o.title)+'</div></div><div style="display:flex;align-items:center;gap:8px;flex:none"><b>USD '+Number(o.total).toFixed(2)+'</b><span class="pill st-'+esc(o.status)+'">'+esc(o.statusLabel)+'</span></div></div>';
      }).join('');
    }
    h += '</div>';

    h += turnkeyCardHtml();
    $('app').innerHTML = h;
    bindTurnkeyCard();
    $('btnQrTop').onclick = openShareSheet;
    $('qaQr').onclick = openShareSheet;
    $('btnRate').onclick = openRateSheet;
    $('qaPos').onclick = function(){ setTab('pedidos','pos'); };
    $('qaNew').onclick = function(){ setTab('catalogo'); openProductEditor(null); };
    $('qaCsv').onclick = openCsvSheet;
    if($('btnLow')) $('btnLow').onclick = function(){ catFilter='low'; setTab('catalogo'); };
    $('btnAllOrd').onclick = function(){ setTab('pedidos','pedidos'); };
    $('app').querySelectorAll('[data-oid]').forEach(function(r){ r.onclick=function(){ openOrderSheet(Number(r.getAttribute('data-oid'))); }; });
  }

  /* ==================== TAB 2: PEDIDOS / MINI-POS / CRM ==================== */
  function renderPedidos(){
    var h = '<div class="seg">'
      + '<button type="button" class="'+(pedSeg==='pedidos'?'on':'')+'" data-seg="pedidos">Pedidos</button>'
      + '<button type="button" class="'+(pedSeg==='pos'?'on':'')+'" data-seg="pos">Mini-POS</button>'
      + '<button type="button" class="'+(pedSeg==='crm'?'on':'')+'" data-seg="crm">Clientes CRM</button>'
      + '</div>';

    if(pedSeg==='crm'){
      $('app').innerHTML = h + buildCrmHtml();
      bindSeg(); bindCrm(); return;
    }

    if(pedSeg==='pos'){
      h += '<div class="card"><b style="display:block;margin-bottom:8px">Venta rápida (Mini-POS)</b>'
        + '<input class="inp" id="posQ" placeholder="Buscar producto para cobrar…" style="margin-bottom:8px">'
        + '<div id="posList" style="max-height:220px;overflow-y:auto"></div></div>';
      h += '<div class="card" id="posCartBox"></div>';
      $('app').innerHTML = h;
      bindSeg();
      drawPos();
      return;
    }

    // Pedidos — Todos aparte + cuadrícula 2x3 de los 6 estados estrictos
    var sts = [['nuevo','Nuevo'],['confirmado','Confirmado'],['preparando','Preparando'],['en_camino','En camino'],['entregado','Entregado'],['cancelado','Cancelado']];
    h += '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
      + '<button type="button" class="chip'+(ordFilter==='all'?' on':'')+'" data-of="all">Todos ('+S.orders.length+')</button>'
      + '<button type="button" class="od-pos-btn" id="btnQuickVale">+ Emitir vale rápido</button>'
      + '</div>';
    h += '<div class="st-grid">' + sts.map(function(s){
      var n = S.counts[s[0]]||0;
      return '<button type="button" class="st-btn'+(ordFilter===s[0]?' on':'')+'" data-of="'+s[0]+'">'+s[1]+(n>0?' ('+n+')':'')+'</button>';
    }).join('') + '</div>';

    var list = S.orders.filter(function(o){ return ordFilter==='all' || o.status===ordFilter; });
    if(!list.length){
      h += '<div class="card" style="text-align:center;color:var(--muted);padding:24px">No hay pedidos en este estado.</div>';
    } else {
      h += list.map(function(o){
        return '<div class="card" style="cursor:pointer" data-oid="'+o.id+'">'
          + '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><b>#'+o.id+' · '+esc(o.buyer||'Cliente')+'</b><span class="pill st-'+esc(o.status)+'">'+esc(o.statusLabel)+'</span></div>'
          + '<div style="font-size:13px;color:#334155">'+esc(o.title)+'</div>'
          + '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;font-size:12.5px;color:var(--muted)"><span>'+esc(o.paymentMethod)+(o.municipality?' · '+esc(o.municipality):'')+'</span><b style="color:var(--brand);font-size:14px">USD '+Number(o.total).toFixed(2)+'</b></div>'
          + '</div>';
      }).join('');
    }
    $('app').innerHTML = h;
    bindSeg();
    if($('btnQuickVale')) $('btnQuickVale').onclick = function(){ pedSeg='pos'; renderPedidos(); };
    $('app').querySelectorAll('[data-of]').forEach(function(b){ b.onclick=function(){ ordFilter=b.getAttribute('data-of'); renderPedidos(); }; });
    $('app').querySelectorAll('[data-oid]').forEach(function(c){ c.onclick=function(){ openOrderSheet(Number(c.getAttribute('data-oid'))); }; });
  }

  function bindSeg(){
    $('app').querySelectorAll('[data-seg]').forEach(function(b){ b.onclick=function(){ pedSeg=b.getAttribute('data-seg'); renderPedidos(); }; });
  }

  function drawPos(){
    var q = ($('posQ') && $('posQ').value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
    var list = S.items.filter(function(it){
      if(it.isDraft || it.visibility!=='activo') return false;
      if(it.stock!==null && it.stock<=0) return false;
      if(q && it.title.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').indexOf(q)<0) return false;
      return true;
    });
    $('posList').innerHTML = list.slice(0,25).map(function(it){
      return '<div class="orow" data-posadd="'+it.id+'"><div><b>'+esc(it.title)+'</b><div style="font-size:12px;color:var(--muted)">USD '+Number(it.price).toFixed(2)+(it.stock!==null?' · Stock '+it.stock:'')+'</div></div><span class="pill st-confirmado">+ Añadir</span></div>';
    }).join('') || '<div style="color:var(--muted);font-size:13px;padding:8px">Sin productos disponibles.</div>';
    $('posList').querySelectorAll('[data-posadd]').forEach(function(el){
      el.onclick = function(){
        var id = Number(el.getAttribute('data-posadd'));
        var it = S.items.find(function(x){return x.id===id;}); if(!it) return;
        var vkey = (it.variants && it.variants.options && it.variants.options[0]) ? it.variants.options[0].key : '';
        var ex = posCart.find(function(c){return c.item===id && c.variant===vkey;});
        if(ex) ex.qty++; else posCart.push({item:id, title:it.title, price:it.price, variant:vkey, qty:1});
        drawPosCart();
      };
    });
    if($('posQ')) $('posQ').oninput = drawPos;
    drawPosCart();
  }

  function drawPosCart(){
    var tot = posCart.reduce(function(a,c){return a+c.price*c.qty;},0);
    var h = '<b style="display:block;margin-bottom:8px">Ticket POS ('+posCart.length+')</b>';
    if(!posCart.length){ h += '<div style="font-size:13px;color:var(--muted)">Toca un producto arriba para añadirlo.</div>'; }
    else {
      h += posCart.map(function(c,i){
        return '<div class="orow"><span>'+esc(c.title)+' × '+c.qty+'</span><b>USD '+(c.price*c.qty).toFixed(2)+' <button type="button" data-posrm="'+i+'" style="border:0;background:transparent;color:#B91C1C;font-weight:800">×</button></b></div>';
      }).join('');
      h += '<div class="fld" style="margin-top:10px"><label>Cliente (opcional)</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:6px"><input class="inp" id="posBuyer" placeholder="Nombre"><input class="inp" id="posPhone" placeholder="51234567"></div></div>';
      h += '<div class="fld"><label>Pago</label><select class="inp" id="posPay"><option value="efectivo">Efectivo</option><option value="transfermovil">Transfermóvil</option><option value="enzona">EnZona</option><option value="zelle">Zelle</option></select></div>';
      h += '<button type="button" class="btn" style="width:100%" id="btnPosCharge">Cobrar · USD '+tot.toFixed(2)+'</button>';
    }
    $('posCartBox').innerHTML = h;
    $('posCartBox').querySelectorAll('[data-posrm]').forEach(function(b){ b.onclick=function(){ posCart.splice(Number(b.getAttribute('data-posrm')),1); drawPosCart(); }; });
    if($('btnPosCharge')) $('btnPosCharge').onclick = function(){
      var btn = this; btn.disabled=true; btn.textContent='Cobrando…';
      post('order_create', {
        lines: JSON.stringify(posCart),
        buyer: $('posBuyer').value,
        phone: $('posPhone').value,
        payment_method: $('posPay').value,
        channel: 'pos',
        status: 'entregado'
      }).then(function(){ posCart=[]; toast('Venta POS registrada'); pedSeg='pedidos'; renderPedidos(); })
        .catch(function(e){ btn.disabled=false; toast(e.message); });
    };
  }

  function fmtCupP(n){
    return String(Math.round(Number(n||0))).replace(/\B(?=(\d{3})+(?!\d))/g,'.') + ' CUP';
  }

  function openPaymentReviewSheet(o){
    var r = o.receipt || {};
    var h = '<div class="sh-h"><h3>Pago y captura · #'+o.id+'</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div class="od-card" style="background:#F8FAFC">'
      + '<div style="display:flex;justify-content:space-between;margin-bottom:6px"><span>Método</span><b>'+esc(r.paymentLabel || o.paymentMethod)+'</b></div>'
      + '<div style="display:flex;justify-content:space-between;margin-bottom:6px"><span>Importe esperado</span><b>USD '+Number(o.total).toFixed(2)+(o.totalCup?' ('+fmtCupP(o.totalCup)+')':'')+'</b></div>'
      + (o.rate>0 ? '<div style="display:flex;justify-content:space-between;font-size:12.5px;color:var(--muted)"><span>Tasa congelada</span><span>'+String(Math.round(o.rate)).replace(/\B(?=(\d{3})+(?!\d))/g,'.')+' CUP</span></div>' : '')
      + '</div>';
    if(o.receiptUrl){
      h += '<div style="margin:10px 0;text-align:center"><a href="'+esc(o.receiptUrl)+'" target="_blank" rel="noopener"><img src="'+esc(o.receiptUrl)+'" alt="Captura de pago" style="max-width:100%;max-height:280px;border-radius:12px;border:1px solid var(--line)"></a></div>';
    } else {
      h += '<div class="card" style="text-align:center;color:var(--muted);font-size:13px">Sin captura adjunta. Confirma el importe recibido antes de marcar pagado.</div>';
    }
    h += '<div style="display:grid;gap:8px;margin-top:10px">'
      + '<button type="button" class="btn" style="width:100%" id="prToggle">'+(o.paymentVerified?'Quitar marca de pagado':'Marcar pagado')+'</button>'
      + '<button type="button" class="btn-out" style="width:100%" id="prBack">Volver al pedido</button>'
      + '</div>';
    openSheet(h);
    $('shX').onclick = $('prBack').onclick = function(){ openOrderSheet(o.id); };
    $('prToggle').onclick = function(){
      post('order_verify_payment', { id: o.id, verified: o.paymentVerified ? '0' : '1' })
        .then(function(){ toast(o.paymentVerified ? 'Marca de pago retirada' : 'Pago marcado como pagado'); openOrderSheet(o.id); render(); })
        .catch(function(e){ toast(e.message); });
    };
  }

  function openOrderSheet(id){
    var o = S.orders.find(function(x){return x.id===id;}); if(!o) return;
    var r = o.receipt || {};
    var allSt = [['nuevo','Nuevo'],['confirmado','Confirmado'],['preparando','Preparando'],['en_camino','En camino'],['entregado','Entregado'],['cancelado','Cancelado']];

    var h = '<div class="od-hdr">'
      + '<div class="od-left"><button type="button" class="od-back" id="shX" aria-label="Cerrar">←</button>'
      + '<div><div class="od-title">Pedido #'+o.id+'</div><div class="od-sub">'+esc(r.dateShort || o.date)+'</div></div></div>'
      + '<button type="button" class="od-pos-btn" id="odQuickPos">+ Emitir vale rápido</button>'
      + '</div>';

    // 6 estados estrictos en cuadrícula 2x3 sin cortarse
    h += '<div class="st-grid">' + allSt.map(function(s){
      var isCur = o.status===s[0];
      var can = o.next && o.next.indexOf(s[0])>=0;
      return '<button type="button" class="st-btn'+(isCur?' on':'')+'" '+(can?'data-st="'+s[0]+'"':'disabled')+'>'+s[1]+'</button>';
    }).join('') + '</div>';

    // Resumen del pedido
    var delivTitle = r.deliveryLabel || (o.shippingUsd>0 ? ('Domicilio · USD '+Number(o.shippingUsd).toFixed(2)) : 'Recogida gratis');
    var delivSub = r.deliveryAddress || o.address || (S.addressInfo && S.addressInfo.address) || '';
    var delivIcon = (r.deliveryMode === 'envio')
      ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="1" y="3" width="15" height="13" rx="1"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>'
      : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 9l1-5h16l1 5"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/></svg>';

    h += '<div class="od-card"><h4>Resumen del pedido</h4>'
      + '<div class="od-cli"><b style="font-size:15px">'+esc(o.buyer||'Cliente')+'</b>'
      + (o.phone ? '<a class="od-wa-pill" href="https://wa.me/'+esc(o.phone)+'" target="_blank" rel="noopener">WhatsApp</a>' : '')
      + '</div>'
      + '<div class="od-deliv">'+delivIcon+'<div><b style="display:block;font-size:13px">'+esc(delivTitle)+'</b>'+(delivSub?'<span style="font-size:12px;color:var(--muted)">'+esc(delivSub)+'</span>':'')+'</div></div>';

    var linesShow = (r.lines && r.lines.length) ? r.lines : o.lines;
    h += linesShow.map(function(l){
      var v = (l.variant || (window.CVSellerReceipt ? window.CVSellerReceipt.cleanVariant(l.vlabel) : (l.vlabel||'')));
      return '<div class="od-line"><div><b>'+esc(l.title)+'</b><small>'+esc((v ? v + ' × ' : 'Cantidad: ') + (l.qty||1))+'</small></div><b style="white-space:nowrap">USD '+Number(l.total).toFixed(2)+'</b></div>';
    }).join('');

    if(Number(r.discount||0) > 0){
      h += '<div style="display:flex;justify-content:space-between;font-size:12.5px;color:#15803D;padding:4px 0"><span>Descuento'+(r.coupon?' ('+esc(r.coupon)+')':'')+'</span><b>−USD '+Number(r.discount).toFixed(2)+'</b></div>';
    }
    h += '<div class="od-tot"><span>Total</span><span>USD '+Number(o.total).toFixed(2)+(o.totalCup?' ('+fmtCupP(o.totalCup)+')':'')+'</span></div></div>';

    // Pago y captura
    var payBg = o.paymentVerified ? '#DCFCE7' : (o.status==='cancelado' ? '#FEE2E2' : '#FEF3C7');
    var payFg = o.paymentVerified ? '#15803D' : (o.status==='cancelado' ? '#B91C1C' : '#B45309');
    var payTxt = o.status==='cancelado' ? 'Cancelado' : (o.paymentVerified ? 'Pagado' : 'Pendiente');
    h += '<div class="od-card"><h4>Pago y captura</h4>'
      + '<div style="display:flex;justify-content:space-between;align-items:center">'
      + '<span style="font-size:14px">'+esc(r.paymentLabel || o.paymentMethod)+'</span>'
      + '<span class="pill" style="background:'+payBg+';color:'+payFg+'">'+payTxt+'</span>'
      + '</div>'
      + '<button type="button" class="od-pay-btn" id="btnPayRev">'+(o.paymentVerified ? 'Revisar pago' : 'Ver captura / Marcar pagado')+'</button>'
      + '</div>';

    // Notas estrictamente separadas
    h += '<div class="od-card">'
      + '<label style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px">Nota al cliente (visible en seguimiento)</label>'
      + '<textarea class="inp" id="oPub" rows="2" maxlength="500" style="padding:8px" placeholder="Visible para el cliente en su vale y seguimiento">'+esc(o.publicNote)+'</textarea>'
      + '<div class="note-int-box"><label style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px">🔒 Nota interna (solo tuya, nunca sale en el vale)</label>'
      + '<textarea class="inp" id="oInt" rows="2" maxlength="500" style="padding:8px;background:#FFFDF7" placeholder="Solo visible en tu panel">'+esc(o.internalNote)+'</textarea></div>'
      + '<button type="button" class="btn-out" style="width:100%;margin-top:8px;min-height:40px" id="btnSaveNotes">Guardar notas</button>'
      + '</div>';

    // Barra inferior fija: Descargar vale PNG + Factura WhatsApp
    h += '<div class="od-bar">'
      + '<button type="button" class="btn" id="btnOdPng">Descargar vale PNG</button>'
      + '<button type="button" class="btn-out" id="btnOdWa">Factura WhatsApp</button>'
      + '</div>';

    openSheet(h);
    $('shX').onclick = closeSheet;
    $('odQuickPos').onclick = function(){ closeSheet(); setTab('pedidos', 'pos'); };
    $('sheetIn').querySelectorAll('[data-st]').forEach(function(b){
      b.onclick = function(){
        var to = b.getAttribute('data-st');
        if(to==='cancelado' && !confirm('¿Cancelar este pedido y reponer el stock?')) return;
        post('order_status', { id: o.id, status: to }).then(function(){ toast('Estado actualizado'); openOrderSheet(o.id); render(); }).catch(function(e){ toast(e.message); });
      };
    });
    $('btnPayRev').onclick = function(){ openPaymentReviewSheet(o); };
    $('btnSaveNotes').onclick = function(){
      post('order_notes', { id: o.id, public_note: $('oPub').value, internal_note: $('oInt').value }).then(function(){ toast('Notas guardadas'); openOrderSheet(o.id); render(); });
    };
    $('btnOdPng').onclick = function(){
      var b = this;
      if(!o.receipt || !window.CVSellerReceipt){ toast('Comprobante no disponible'); return; }
      b.disabled = true; b.textContent = 'Generando…';
      window.CVSellerReceipt.downloadPng(o.receipt).then(function(){
        b.disabled = false; b.textContent = 'Descargar vale PNG'; toast('Vale PNG descargado');
      }).catch(function(){
        b.disabled = false; b.textContent = 'Descargar vale PNG'; toast('No se pudo generar el PNG');
      });
    };
    $('btnOdWa').onclick = function(){
      if(o.receipt && window.CVSellerReceipt){
        window.CVSellerReceipt.openWaSeller(o.receipt, o.phone);
      } else {
        toast('Comprobante no disponible');
      }
    };
  }

  /* ==================== TAB 3: CATÁLOGO ==================== */
  function renderCatalogo(){
    var h = '<div class="sec-h" style="margin-top:0"><h2>Catálogo ('+S.items.length+')</h2><button type="button" class="btn" style="min-height:38px;font-size:13px" id="btnNewProd">+ Nuevo</button></div>';
    h += '<input class="inp" id="catQ" value="'+esc(catQ)+'" placeholder="Buscar producto…" style="margin-bottom:8px">';
    var fls = [['all','Todos'],['activo','Activos'],['borrador','Borradores'],['pausado','Pausados'],['agotado','Agotados'],['low','Stock bajo']];
    h += '<div class="chips">' + fls.map(function(f){ return '<button type="button" class="chip'+(catFilter===f[0]?' on':'')+'" data-cf="'+f[0]+'">'+f[1]+'</button>'; }).join('') + '</div>';

    var list = S.items.filter(function(it){
      if(catFilter==='low' && !(it.visibility==='activo' && it.stock!==null && it.stock<=3)) return false;
      else if(catFilter!=='all' && catFilter!=='low' && it.visibility!==catFilter) return false;
      if(catQ && it.title.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').indexOf(catQ.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,''))<0) return false;
      return true;
    });

    if(!list.length){
      h += '<div class="card" style="text-align:center;color:var(--muted);padding:26px">No hay productos aquí. Toca «+ Nuevo» para subir el primero.</div>';
    } else {
      h += list.map(function(it){
        return '<div class="prow" data-edit="'+it.id+'">'
          + (it.thumb ? '<img class="pimg" src="'+esc(it.thumb)+'" alt="">' : '<div class="pimg" style="display:flex;align-items:center;justify-content:center;font-weight:800;color:var(--brand)">'+esc(it.title.slice(0,2).toUpperCase())+'</div>')
          + '<div class="pmid"><b>'+esc(it.title)+'</b><small>USD '+Number(it.price).toFixed(2)+(it.regPrice>it.price?' (antes '+Number(it.regPrice).toFixed(2)+')':'')+' · <span style="'+(it.isDraft?'color:#B45309;font-weight:700':'')+'">'+esc(it.visibilityLabel||it.visibility)+'</span>'+(it.variants?' · '+it.variants.options.length+' var.':'')+'</small></div>'
          + '<div class="stepper" data-stop="1"><button type="button" data-adj="-1" data-pid="'+it.id+'">−</button><span>'+(it.stock===null?'∞':it.stock)+'</span><button type="button" data-adj="1" data-pid="'+it.id+'">+</button></div>'
          + '</div>';
      }).join('');
    }
    $('app').innerHTML = h;
    $('btnNewProd').onclick = function(){ openProductEditor(null); };
    $('catQ').oninput = function(){ catQ = this.value; renderCatalogo(); };
    $('app').querySelectorAll('[data-cf]').forEach(function(b){ b.onclick=function(){ catFilter=b.getAttribute('data-cf'); renderCatalogo(); }; });
    $('app').querySelectorAll('[data-edit]').forEach(function(r){
      r.onclick = function(e){
        if(e.target.closest('[data-stop]')) return;
        var it = S.items.find(function(x){return x.id===Number(r.getAttribute('data-edit'));});
        if(it) openProductEditor(it);
      };
    });
    $('app').querySelectorAll('[data-adj]').forEach(function(b){
      b.onclick = function(e){
        e.stopPropagation();
        post('stock_adjust', { id: b.getAttribute('data-pid'), delta: b.getAttribute('data-adj') })
          .then(function(){ renderCatalogo(); })
          .catch(function(err){ toast(err.message); });
      };
    });
  }

  function openProductEditor(item){
    var ed = item ? JSON.parse(JSON.stringify(item)) : { id:0, title:'', price:'', desc:'', stock:10, visibility:'activo', photos:[], variants:null, wholesale:[] };
    var vars = (ed.variants && ed.variants.options) ? ed.variants.options : [];
    var varLbl = (ed.variants && ed.variants.label) ? ed.variants.label : 'Opción';
    var wh = ed.wholesale || [];
    var initialCategory = String(ed.category || '').trim();
    var hadOffer = Number(ed.regPrice || 0) > Number(ed.price || 0);
    var initialRegular = item ? String(hadOffer ? ed.regPrice : (ed.price || '')) : '';
    var initialOffer = item && hadOffer ? String(ed.price) : '';
    var regularVal = initialRegular, offerVal = initialOffer;
    var parseMoney = function(v){ return Number(String(v == null ? '' : v).trim().replace(',', '.')); };
    var sameMoney = function(a,b){
      if(String(a).trim()==='' || String(b).trim()==='') return String(a).trim()===String(b).trim();
      return parseMoney(a)===parseMoney(b);
    };

    function draw(){
      var mainPhoto = ed.photos[0] ? ed.photos[0].url : '';
      var h = '<div class="sh-h"><h3>'+(ed.id?'Editar producto':'Nuevo producto')+'</h3><button type="button" class="btn" style="min-height:34px;font-size:13px" id="edSave">Guardar</button></div>';
      h += '<div style="display:grid;grid-template-columns:120px 1fr;gap:10px;margin-bottom:10px">'
        + '<div style="width:120px;height:120px;border-radius:14px;border:1px solid var(--line);background:#F8FAFC;overflow:hidden;display:flex;align-items:center;justify-content:center">'+(mainPhoto?'<img src="'+esc(mainPhoto)+'" style="width:100%;height:100%;object-fit:cover">':'<span style="font-size:12px;color:var(--muted)">Sin foto</span>')+'</div>'
        + '<div><button type="button" class="btn-ai" id="btnAiPhoto" style="margin-bottom:8px">✨ Estudio IA (Tu Gemini)</button>'
        + '<div class="fld" style="margin:0"><label for="edTitle">Título del producto</label><input class="inp" id="edTitle" value="'+esc(ed.title)+'" placeholder="Ej. Sérum Facial 30 ml"></div></div></div>';

      var edCats = [];
      (S.categories || []).concat((S.items || []).map(function(it){return it.category || '';})).forEach(function(c){
        c=String(c || '').trim(); if(c && edCats.indexOf(c)<0) edCats.push(c);
      });
      h += '<div class="fld"><label for="edCategory">Categoría</label><input class="inp" id="edCategory" list="edCategoryList" maxlength="80" value="'+esc(ed.category || '')+'" placeholder="Elige o escribe una categoría"><datalist id="edCategoryList">'
        + edCats.map(function(c){return '<option value="'+esc(c)+'"></option>';}).join('')+'</datalist></div>';
      h += '<div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px;margin-bottom:12px">'
        + '<div class="fld" style="margin:0"><label for="edRegular">Precio regular (USD)</label><input class="inp" id="edRegular" type="number" min="0.01" step="0.01" value="'+esc(regularVal)+'" placeholder="12.00"></div>'
        + '<div class="fld" style="margin:0"><label for="edPrice">Precio de oferta (USD)</label><input class="inp" id="edPrice" type="number" min="0.01" step="0.01" value="'+esc(offerVal)+'" placeholder="Opcional"></div></div>';

      h += '<div style="display:flex;gap:6px;overflow-x:auto;margin-bottom:12px;padding-bottom:2px">'
        + ed.photos.map(function(ph,i){ return '<div style="position:relative;flex:none"><img src="'+esc(ph.url)+'" style="width:54px;height:54px;border-radius:10px;object-fit:cover;border:2px solid '+(i===0?'var(--brand)':'#E5E7EB')+'"><button type="button" data-rmph="'+i+'" style="position:absolute;top:-4px;right:-4px;width:18px;height:18px;border-radius:50%;border:0;background:#0F172A;color:#fff;font-size:11px;line-height:1">×</button></div>'; }).join('')
        + (ed.photos.length<12 ? '<label style="width:54px;height:54px;border-radius:10px;border:1px dashed #94A3B8;display:flex;align-items:center;justify-content:center;font-size:22px;color:var(--brand);cursor:pointer;flex:none">+<input type="file" id="edFile" accept="image/*" hidden></label>' : '')
        + '</div>';

      h += '<div class="card" style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 12px"><div><b style="font-size:13.5px">Visibilidad</b><small style="display:block;font-size:11px;color:var(--muted)">Mantiene tu enlace activo</small></div>'
        + '<div style="display:flex;gap:4px">' + ['activo','pausado','agotado'].map(function(v){
          return '<button type="button" class="chip'+(ed.visibility===v?' on':'')+'" data-vis="'+v+'" style="padding:5px 9px">'+v[0].toUpperCase()+v.slice(1)+'</button>';
        }).join('') + '</div></div>';

      h += '<div class="card" style="display:flex;align-items:center;justify-content:space-between;padding:10px 12px"><b style="font-size:13.5px">Stock</b><div class="stepper"><button type="button" id="edSM">−</button><span id="edSV">'+(ed.stock===null?0:ed.stock)+'</span><button type="button" id="edSP">+</button></div></div>';

      h += '<div class="card"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><b style="font-size:13.5px">Variantes</b><button type="button" class="chip" id="btnAddVar">+ Añadir</button></div>'
        + (vars.length ? vars.map(function(v,i){
          return '<div style="display:flex;justify-content:space-between;align-items:center;padding:5px 0;border-bottom:1px solid #F1F5F9;font-size:13px"><span>'+esc(v.label)+'</span><span>USD '+Number(v.price||ed.price||0).toFixed(2)+' · Stock '+v.stock+' <button type="button" data-rmv="'+i+'" style="border:0;background:transparent;color:#B91C1C;font-weight:800">×</button></span></div>';
        }).join('') : '<small style="color:var(--muted)">Opcional: tallas, tonos, tamaños con precio y stock propio.</small>') + '</div>';

      h += '<div class="card"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><b style="font-size:13.5px">Precio mayorista</b><button type="button" class="chip" id="btnAddWh">+ Añadir tramo</button></div>'
        + (wh.length ? wh.map(function(t,i){
          return '<div style="display:flex;justify-content:space-between;align-items:center;padding:5px 0;font-size:13px"><span>'+t.min_qty+'+ uds</span><span class="pill" style="background:#FEF3C7;color:#92400E">'+(t.type==='price'?'USD '+Number(t.value).toFixed(2):t.value+' % dto')+' <button type="button" data-rmw="'+i+'" style="border:0;background:transparent;color:#92400E;font-weight:800">×</button></span></div>';
        }).join('') : '<small style="color:var(--muted)">Ej. 3+ uds → 10 % dto.</small>') + '</div>';

      h += '<div class="fld"><label>Descripción</label><textarea class="inp" id="edDesc" rows="2" style="padding:8px">'+esc(ed.desc)+'</textarea></div>';

      if(ed.id){
        h += '<button type="button" class="btn-out" style="width:100%;border-color:var(--brand);color:var(--brand);margin-bottom:8px" id="btnRevOne">↗ Exportar 1-clic a Revolico</button>';
        h += '<button type="button" class="btn-out" style="width:100%;color:#B91C1C" id="btnDelProd">Eliminar producto</button>';
      }
      openSheet(h);

      $('edTitle').oninput = function(){ ed.title = this.value; };
      $('edRegular').oninput = function(){ regularVal = this.value; ed.price = String(offerVal).trim()!=='' ? offerVal : regularVal; };
      $('edPrice').oninput = function(){ offerVal = this.value; ed.price = String(offerVal).trim()!=='' ? offerVal : regularVal; };
      $('edCategory').oninput = function(){ ed.category = this.value; };
      $('edCategory').onchange = function(){ ed.category = this.value; };
      $('edDesc').oninput = function(){ ed.desc = this.value; };
      $('sheetIn').querySelectorAll('[data-vis]').forEach(function(b){ b.onclick=function(){ ed.visibility=b.getAttribute('data-vis'); draw(); }; });
      $('edSM').onclick = function(){ ed.stock = Math.max(0, Number(ed.stock||0)-1); $('edSV').textContent = ed.stock; };
      $('edSP').onclick = function(){ ed.stock = Number(ed.stock||0)+1; $('edSV').textContent = ed.stock; };
      $('sheetIn').querySelectorAll('[data-rmph]').forEach(function(b){ b.onclick=function(){ ed.photos.splice(Number(b.getAttribute('data-rmph')),1); draw(); }; });
      $('sheetIn').querySelectorAll('[data-rmv]').forEach(function(b){ b.onclick=function(){ vars.splice(Number(b.getAttribute('data-rmv')),1); draw(); }; });
      $('sheetIn').querySelectorAll('[data-rmw]').forEach(function(b){ b.onclick=function(){ wh.splice(Number(b.getAttribute('data-rmw')),1); draw(); }; });

      if($('edFile')) $('edFile').onchange = function(){
        var f = this.files && this.files[0]; if(!f) return;
        var fd = new FormData(); fd.append('file', f);
        toast('Subiendo foto…');
        post('item_photo', fd).then(function(r){ ed.photos.push(r.photo); draw(); toast('Foto añadida'); }).catch(function(e){ toast(e.message); });
      };
      $('btnAddVar').onclick = function(){
        var l = prompt('Nombre de la variante (ej. 50 ml, Rojo, Talla M):'); if(!l) return;
        var p = prompt('Precio USD de esta variante (deja vacío para usar el del producto):', ed.price||'');
        var st = prompt('Stock disponible:', '5');
        vars.push({ label: l.trim(), price: p ? Number(p) : Number(ed.price||0), stock: Math.max(0, parseInt(st||'0',10)) });
        draw();
      };
      $('btnAddWh').onclick = function(){
        var mq = parseInt(prompt('Cantidad mínima (ej. 3):', '3')||'0',10); if(mq<2) return;
        var dto = parseFloat(prompt('Porcentaje de descuento (ej. 10 para 10 %):', '10')||'0'); if(dto<=0||dto>90) return;
        wh.push({ min_qty: mq, type: 'percent', value: dto });
        draw();
      };
      $('btnAiPhoto').onclick = function(){
        if(!S.gemini || !S.gemini.connected){ openGeminiSheet(); return; }
        if(!ed.photos.length){ toast('Sube primero una foto del producto'); return; }
        var btn = this; btn.disabled=true; btn.textContent='Generando foto de estudio…';
        post('gemini_studio', { photo_id: ed.photos[0].id, title: ed.title })
          .then(function(r){
            btn.disabled=false; btn.textContent='✨ Estudio IA (Tu Gemini)';
            if(confirm('Foto de estudio generada. ¿Añadirla como portada del producto?')){
              ed.photos.unshift({ id: r.preview.id, url: r.preview.url });
              draw();
            }
          })
          .catch(function(e){ btn.disabled=false; btn.textContent='✨ Estudio IA (Tu Gemini)'; toast(e.message); });
      };
      $('edSave').onclick = function(){
        var regularChanged = !sameMoney(regularVal, initialRegular);
        var offerChanged = !sameMoney(offerVal, initialOffer);
        var priceChanged = !ed.id || regularChanged || offerChanged;
        var savePrice = ed.price;
        if(priceChanged){
          if(String(regularVal).trim()==='' || !isFinite(parseMoney(regularVal)) || parseMoney(regularVal)<=0){ toast('Escribe un precio regular válido.'); return; }
          if(String(offerVal).trim()!=='' && (!isFinite(parseMoney(offerVal)) || parseMoney(offerVal)<=0 || parseMoney(offerVal)>=parseMoney(regularVal))){ toast('El precio de oferta debe ser menor que el precio regular.'); return; }
          savePrice = String(offerVal).trim()!=='' ? offerVal : regularVal;
        }
        var payload = {
          id: ed.id, title: ed.title, price: savePrice, desc: ed.desc, stock: ed.stock||0, visibility: ed.visibility,
          photos: JSON.stringify(ed.photos.map(function(p){return p.id;})),
          variants: vars.length ? JSON.stringify({ label: varLbl, options: vars }) : 'null',
          wholesale: JSON.stringify(wh)
        };
        var categoryVal = String(ed.category || '').trim();
        if((!ed.id && categoryVal!=='') || (ed.id && categoryVal!==initialCategory)){
          payload.category = categoryVal;
          payload.category_changed = '1';
        }
        if(regularChanged || offerChanged){
          if(String(offerVal).trim()!==''){
            payload.regular_price = regularVal;
            payload.pricing_changed = '1';
          } else if(hadOffer){
            payload.regular_price = '';
            payload.pricing_changed = '1';
          }
        }
        var btn = this; btn.disabled=true; btn.textContent='Guardando…';
        post('item_save', payload).then(function(){ closeSheet(); toast('Producto guardado'); renderCatalogo(); })
          .catch(function(e){ btn.disabled=false; btn.textContent='Guardar'; toast(e.message); });
      };
      if($('btnRevOne')) $('btnRevOne').onclick = function(){ openRevolicoSheet(ed.id); };
      if($('btnDelProd')) $('btnDelProd').onclick = function(){
        if(!confirm('¿Eliminar este producto?')) return;
        post('item_delete', { id: ed.id }).then(function(){ closeSheet(); toast('Producto eliminado'); renderCatalogo(); });
      };
    }
    draw();
  }

  /* ==================== TAB 4: CLIENTES / MINI-CRM ==================== */
  function buildCrmHtml(){
    var c = (S.crm && S.crm.counts) || {nuevo:0,cotizado:0,seguimiento:0,compro:0};
    var list = ((S.crm && S.crm.customers) || []).filter(function(x){ return crmStage==='all' || x.stage===crmStage; });
    var h = '<div class="sec-h" style="margin-top:0"><h2>Mini-CRM WhatsApp</h2><button type="button" class="btn" style="min-height:36px;font-size:12.5px" id="btnAddCli">+ Cliente</button></div>';
    h += '<div class="crm4">'
      + [['nuevo','Nuevo',c.nuevo],['cotizado','Cotizado',c.cotizado],['seguimiento','Seguim. 24 h',c.seguimiento],['compro','Compró',c.compro]].map(function(k){
        return '<button type="button" class="crmk'+(crmStage===k[0]?' on':'')+'" data-crmst="'+k[0]+'"><small>'+k[1]+'</small><b>'+k[2]+'</b></button>';
      }).join('') + '</div>';
    if(!list.length){
      h += '<div class="card" style="text-align:center;color:var(--muted);padding:22px">Aún no hay clientes en esta etapa. Se guardan automáticamente al recibir pedidos.</div>';
    } else {
      h += list.map(function(cl){
        var msg = 'Hola ' + cl.name + ', te escribimos de ' + S.brand.name + ' para saber si necesitas ayuda con tu pedido.';
        return '<div class="card" style="display:flex;align-items:center;justify-content:space-between;gap:8px">'
          + '<div style="min-width:0"><b>'+esc(cl.name)+'</b><div style="font-size:12px;color:var(--muted)">+'+esc(cl.phone)+' · '+cl.orders+' ped. · USD '+Number(cl.totalUsd).toFixed(2)+'</div></div>'
          + '<a class="btn-out" style="min-height:34px;font-size:12px;flex:none" target="_blank" rel="noopener" href="https://wa.me/'+esc(cl.phone)+'?text='+encodeURIComponent(msg)+'">Rescatar chat</a>'
          + '</div>';
      }).join('');
    }
    return h;
  }

  function renderClientes(){
    $('app').innerHTML = buildCrmHtml();
    bindCrm();
  }

  function bindCrm(){
    $('app').querySelectorAll('[data-crmst]').forEach(function(b){
      b.onclick = function(){
        var st = b.getAttribute('data-crmst');
        crmStage = crmStage===st ? 'all' : st;
        render();
      };
    });
    if($('btnAddCli')) $('btnAddCli').onclick = function(){
      var nm = prompt('Nombre del cliente:'); if(!nm) return;
      var ph = prompt('WhatsApp (+53 5XXXXXXX):'); if(!ph) return;
      post('crm_save', { name: nm, phone: ph, stage: 'nuevo' }).then(function(){ toast('Cliente guardado'); render(); }).catch(function(e){ toast(e.message); });
    };
  }

  /* ==================== TAB 5: TU TIENDA ==================== */
  function renderTienda(){
    var b = S.brand, p = S.payments || {}, sh = S.shipping || {};
    var av = b.avatar ? '<img src="'+esc(b.avatar)+'" alt="">' : esc(b.name.slice(0,2).toUpperCase());
    var pals = ['#14453D','#C97A2B','#E091A3','#1E3A5F','#6D28D9'];
    var activePay = (p.methods||[]).filter(function(m){return m.active;}).map(function(m){return m.label;});

    var h = '<div class="sec-h" style="margin-top:0"><h2>Tu tienda</h2><a class="btn-out" style="min-height:34px;font-size:12.5px" href="'+esc(S.storeUrl)+'" target="_blank" rel="noopener">Ver tienda ↗</a></div>';
    h += '<div class="brand-banner"><div class="bb-av">'+av+'</div><div style="min-width:0"><b style="display:block;font-size:19px">'+esc(b.name)+'</b><span style="display:block;font-size:12px;opacity:.88">'+esc(b.slogan||'Tu catálogo online')+'</span><div class="wl-pill" style="background:rgba(255,255,255,.16);color:#fff;margin-top:6px">✓ Marca blanca 100 % activa</div></div></div>';

    h += '<div class="pal-row"><b style="font-size:13.5px">Paleta</b><div class="swatches">'
      + pals.map(function(hex){ return '<button type="button" class="sw'+(b.color.toUpperCase()===hex?' on':'')+'" data-hex="'+hex+'"><span style="background:'+hex+'"></span></button>'; }).join('')
      + '</div><label class="btn-out" style="min-height:34px;font-size:12px;padding:0 10px;cursor:pointer">↑ Subir logo<input type="file" id="logoInp" accept="image/*" hidden></label></div>';

    h += '<button type="button" class="srow" id="rowPay"><div><b>Pagos cubanos y USD</b><small>'+esc(activePay.join(' · ')||'Configurar métodos')+'</small></div><span>›</span></button>';
    h += '<button type="button" class="srow" id="rowShip"><div><b>Envíos por municipio / km</b><small>'+(sh.municipalities?sh.municipalities.length:0)+' municipios · '+(sh.per_km_cup||150)+' CUP/km</small></div><span>›</span></button>';
    h += '<button type="button" class="srow" id="rowGest"><div><b>Tus Gestoras</b><small>0 % comisión de plataforma · ?ref= · Ledger ('+S.gestoras.length+')</small></div><span>›</span></button>';
    h += '<button type="button" class="srow" id="rowPromo"><div><b>Cupones, Cintillo y Reseñas</b><small>'+S.coupons.length+' cupones · '+S.reviews.length+' reseñas</small></div><span>›</span></button>';
    h += '<button type="button" class="srow" id="rowGem"><div><b>Tu propio Gemini</b><small>Clave cifrada · Fotos de estudio IA</small></div><span class="pill" style="background:'+(S.gemini.connected?'#EAF6EF':'#F1F5F9')+';color:'+(S.gemini.connected?'#15803D':'#64748B')+'">'+(S.gemini.connected?'● Conectado':'Conectar')+'</span></button>';
    h += '<button type="button" class="srow" id="rowRev"><div><b>Exportador Revolico</b><small>Anuncio limpio listo en 1 clic</small></div><span>›</span></button>';
    h += '<button type="button" class="srow" id="rowKit"><div><b>Kit de Redes</b><small>Open Graph + imagen de post 1:1</small></div><span>›</span></button>';
    if (isFreePlan()) {
      h += '<a class="srow" id="rowTurnkey" href="'+esc(S.turnkeyUrl||'/llave-en-mano/')+'" style="text-decoration:none;color:inherit"><div><b>Llave en mano</b><small>¿Sin tiempo? Te la dejamos lista en 48 h</small></div><span>›</span></a>';
    }
    h += '<button type="button" class="srow" id="rowSec"><div><b>Marca, SEO y Seguridad (PIN)</b><small>Nombre, WhatsApp, Google indexable, PIN</small></div><span>›</span></button>';

    $('app').innerHTML = h;
    $('app').querySelectorAll('[data-hex]').forEach(function(sw){
      sw.onclick = function(){
        var hex = sw.getAttribute('data-hex');
        post('settings', { name: S.settings.name, slogan: S.settings.slogan, whatsapp: S.settings.whatsapp, color: hex })
          .then(function(){ document.documentElement.style.setProperty('--brand', hex); toast('Paleta actualizada'); renderTienda(); });
      };
    });
    $('logoInp').onchange = function(){
      var f = this.files && this.files[0]; if(!f) return;
      var fd = new FormData(); fd.append('file', f);
      toast('Subiendo logo…');
      post('logo_upload', fd).then(function(){ toast('Logo actualizado'); renderTienda(); }).catch(function(e){ toast(e.message); });
    };
    $('rowPay').onclick = openPaymentsSheet;
    $('rowShip').onclick = openShippingSheet;
    $('rowGest').onclick = openGestorasSheet;
    $('rowPromo').onclick = openPromoSheet;
    $('rowGem').onclick = openGeminiSheet;
    $('rowRev').onclick = function(){ if(S.items[0]) openRevolicoSheet(S.items[0].id); else toast('Crea primero un producto en Catálogo'); };
    $('rowKit').onclick = openSocialKitSheet;
    $('rowSec').onclick = openSecuritySheet;
  }

  /* ==================== HOJAS AUXILIARES ==================== */
  function openShareSheet(){
    var url = String(S.storeUrl || '');
    var paths = window.location.pathname.split('/').filter(Boolean);
    var panelAt = paths.lastIndexOf('panel');
    if(panelAt>0){ url = window.location.origin + '/' + paths.slice(0,panelAt).join('/') + '/'; }
    openSheet('<div class="sh-h"><h3>Compartir tienda</h3><button type="button" class="icon-btn" id="shX" aria-label="Cerrar">×</button></div>'
      + '<div class="card" style="text-align:center"><b style="display:block;margin-bottom:12px;font-size:17px">'+esc(S.brand.name)+'</b>'
      + '<canvas id="shQr" width="240" height="240" role="img" aria-label="Código QR de '+esc(S.brand.name)+'" style="display:none;width:240px;max-width:100%;height:auto;margin:0 auto 12px;background:#fff"></canvas>'
      + '<div id="shQrError" role="status" style="font-size:13px;color:var(--muted);margin-bottom:12px">Generando código QR…</div>'
      + '<div style="font-size:13px;word-break:break-all;margin-bottom:14px">'+esc(url)+'</div>'
      + '<button type="button" class="btn" style="width:100%;min-height:40px;font-weight:500;margin-bottom:8px" id="shDownload" disabled>Descargar QR (PNG)</button>'
      + '<button type="button" class="btn-out" style="width:100%;min-height:40px;margin-bottom:8px" id="shCopy">Copiar enlace</button>'
      + '<a class="btn-out" style="width:100%;min-height:40px;box-sizing:border-box" target="_blank" rel="noopener" href="https://wa.me/?text='+encodeURIComponent('Visita '+S.brand.name+': '+url)+'">Compartir por WhatsApp</a></div>');
    $('shX').onclick = closeSheet;
    var canvas = $('shQr'), download = $('shDownload'), status = $('shQrError');
    var failed = function(){ canvas.style.display='none'; status.hidden=false; status.textContent='No se pudo generar el código QR. Recarga el panel para volver a intentarlo.'; download.disabled=true; };
    try {
      var rendering;
      if(!url){ throw new Error('URL'); }
      if(window.CVSellerReceipt && window.CVSellerReceipt.renderQr && window.CVQRCode){
        rendering=window.CVSellerReceipt.renderQr(canvas,url,720);
      } else if(window.CVQRCode){
        rendering=window.CVQRCode.toCanvas(canvas,url,{width:720,margin:4,errorCorrectionLevel:'M'});
      } else { throw new Error('QR'); }
      Promise.resolve(rendering).then(function(){
        canvas.style.display='block'; status.hidden=true; download.disabled=false;
      }).catch(failed);
    } catch(e){ failed(); }
    download.onclick = function(){
      if(download.disabled) return;
      try {
        var a=document.createElement('a');
        var slug=(panelAt>0 ? paths[panelAt-1] : 'tienda').replace(/[^a-zA-Z0-9_-]/g,'');
        a.href=canvas.toDataURL('image/png');
        a.download='qr-'+(slug || 'tienda')+'.png';
        document.body.appendChild(a); a.click(); a.remove();
      } catch(e){ toast('No se pudo descargar el código QR.'); }
    };
    $('shCopy').onclick = function(){
      var fallback=function(){
        var t=document.createElement('textarea'); t.value=url; t.setAttribute('readonly','');
        t.style.position='fixed'; t.style.opacity='0'; document.body.appendChild(t); t.select();
        var ok=false; try { ok=document.execCommand('copy'); } catch(e){}
        t.remove(); toast(ok ? 'Enlace copiado' : url);
      };
      if(navigator.clipboard && navigator.clipboard.writeText){
        navigator.clipboard.writeText(url).then(function(){ toast('Enlace copiado'); }).catch(fallback);
      } else { fallback(); }
    };
  }

  function openRateSheet(){
    openSheet('<div class="sh-h"><h3>Tasa de cambio USD → CUP</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div class="fld"><label>Modo</label><select class="inp" id="rmSel"><option value="auto"'+(S.rateMode!=='manual'?' selected':'')+'>Automática (ElToque)</option><option value="manual"'+(S.rateMode==='manual'?' selected':'')+'>Manual</option></select></div>'
      + '<div class="fld"><label>Tasa manual (CUP por 1 USD)</label><input class="inp" id="rmVal" type="number" value="'+Math.round(S.rate||350)+'"></div>'
      + '<button type="button" class="btn" style="width:100%" id="rmSave">Guardar tasa</button>');
    $('shX').onclick = closeSheet;
    $('rmSave').onclick = function(){
      post('settings', { name:S.settings.name, slogan:S.settings.slogan, whatsapp:S.settings.whatsapp, rateMode:$('rmSel').value, rateManual:$('rmVal').value })
        .then(function(){ closeSheet(); toast('Tasa actualizada'); render(); });
    };
  }

  function openCsvSheet(){
    var mk = function(t){ return BASE + '?cvd_action=csv_export&_t=' + encodeURIComponent(TOK) + '&type=' + t; };
    openSheet('<div class="sh-h"><h3>Exportar CSV (Excel)</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div style="display:grid;gap:8px">'
      + '<a class="btn-out" href="'+mk('pedidos')+'">↓ Descargar pedidos (.csv)</a>'
      + '<a class="btn-out" href="'+mk('productos')+'">↓ Descargar productos (.csv)</a>'
      + '<a class="btn-out" href="'+mk('clientes')+'">↓ Descargar clientes CRM (.csv)</a>'
      + '</div>');
    $('shX').onclick = closeSheet;
  }

  function openPaymentsSheet(){
    var p = JSON.parse(JSON.stringify(S.payments || {enabled:true,require_receipt:false,methods:[]}));
    var h = '<div class="sh-h"><h3>Pagos cubanos y USD</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<label style="display:flex;align-items:center;gap:8px;margin-bottom:12px;font-size:13.5px"><input type="checkbox" id="pReq"'+(p.require_receipt?' checked':'')+'> Exigir captura de pago en transferencias</label>';
    p.methods.forEach(function(m,i){
      h += '<div class="card"><label style="display:flex;align-items:center;gap:8px;font-weight:700;margin-bottom:6px"><input type="checkbox" data-pma="'+i+'"'+(m.active?' checked':'')+'> '+esc(m.label)+'</label>'
        + '<input class="inp" data-pmd="'+i+'" value="'+esc(m.details||'')+'" placeholder="Tarjeta, teléfono o correo para cobrar"></div>';
    });
    h += '<button type="button" class="btn" style="width:100%" id="pSave">Guardar pagos</button>';
    openSheet(h);
    $('shX').onclick = closeSheet;
    if ((S.brand && S.brand.slug === 'todo-hogar') || /\/todo-hogar\/panel\/?$/.test(window.location.pathname)) {
      p.methods.forEach(function(m,i){
        if(['transfermovil','enzona','zelle','tropipay','qvapay','clasica'].indexOf(m.key)<0) return;
        var input=$('sheetIn').querySelector('[data-pmd="'+i+'"]');
        var check=$('sheetIn').querySelector('[data-pma="'+i+'"]');
        var wasEmpty=!String(m.details||'').trim();
        input.oninput=function(){
          if(wasEmpty && input.value.trim()!==''){ check.checked=true; wasEmpty=false; }
        };
      });
    }
    $('pSave').onclick = function(){
      if ((S.brand && S.brand.slug === 'todo-hogar') || /\/todo-hogar\/panel\/?$/.test(window.location.pathname)) {
        for(var pi=0;pi<p.methods.length;pi++){
          var pm=p.methods[pi];
          if(pm.key==='efectivo') continue;
          if($('sheetIn').querySelector('[data-pma="'+pi+'"]').checked && !$('sheetIn').querySelector('[data-pmd="'+pi+'"]').value.trim()){
            toast('Añade los datos de cobro de '+pm.label+' para activarlo.');
            $('sheetIn').querySelector('[data-pmd="'+pi+'"]').focus();
            return;
          }
        }
      }
      p.require_receipt = $('pReq').checked;
      p.methods.forEach(function(m,i){
        m.active = $('sheetIn').querySelector('[data-pma="'+i+'"]').checked;
        m.details = $('sheetIn').querySelector('[data-pmd="'+i+'"]').value;
      });
      post('payments_save', { payload: JSON.stringify(p) }).then(function(){ closeSheet(); toast('Pagos guardados'); renderTienda(); });
    };
  }

  function openShippingSheet(){
    var sh = JSON.parse(JSON.stringify(S.shipping || {}));
    var ai = S.addressInfo || {};
    var rl = S.deliveryRules || {};
    var h = '<div class="sh-h"><h3>Envíos, dirección y reglas</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div class="fld"><label>Modo de envío a domicilio</label><select class="inp" id="shMode">'
      + '<option value="aparte"'+(sh.mode==='aparte'||!sh.mode?' selected':'')+'>Mensajería aparte (se coordina · USD 0 en tienda)</option>'
      + '<option value="municipality"'+(sh.mode==='municipality'?' selected':'')+'>Precio fijo por municipio</option>'
      + '<option value="km"'+(sh.mode==='km'?' selected':'')+'>Por kilómetro (CUP/km)</option>'
      + '</select></div>'
      + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px"><div class="fld"><label>CUP por km</label><input class="inp" id="shKm" type="number" value="'+(sh.per_km_cup||150)+'"></div><div class="fld"><label>Envío gratis desde (USD)</label><input class="inp" id="shFree" type="number" step="0.5" value="'+(sh.free_over_usd||0)+'"></div></div>'
      + '<div class="fld"><label>Dirección de la tienda (portada y vale)</label><input class="inp" id="shAddr" value="'+esc(ai.address||'')+'" placeholder="Ej. Playa, La Habana · 7b e/ 60 y 46 #4619"></div>'
      + '<div class="fld"><label>Reglas de domicilio (una por línea)</label><textarea class="inp" id="shRlD" rows="3" style="padding:8px">'+esc((rl.delivery||[]).join('\n'))+'</textarea></div>'
      + '<div class="fld"><label>Reglas de recogida (una por línea)</label><textarea class="inp" id="shRlP" rows="2" style="padding:8px">'+esc((rl.pickup||[]).join('\n'))+'</textarea></div>'
      + '<button type="button" class="btn" style="width:100%" id="shSave">Guardar envíos y dirección</button>';
    openSheet(h);
    $('shX').onclick = closeSheet;
    $('shSave').onclick = function(){
      sh.mode = $('shMode').value; sh.per_km_cup = Number($('shKm').value||150); sh.free_over_usd = Number($('shFree').value||0);
      var newRules = {
        delivery: ($('shRlD').value||'').split(/\r?\n/).map(function(x){return x.trim();}).filter(Boolean),
        pickup: ($('shRlP').value||'').split(/\r?\n/).map(function(x){return x.trim();}).filter(Boolean),
        pickupHours: rl.pickupHours || '',
        receiptShort: rl.receiptShort || []
      };
      Promise.all([
        post('shipping_save', { payload: JSON.stringify(sh) }),
        post('store_info_save', { address: $('shAddr').value, map_url: ai.mapUrl||'', rules: JSON.stringify(newRules) })
      ]).then(function(){ closeSheet(); toast('Envíos y dirección guardados'); renderTienda(); });
    };
  }

  function openGestorasSheet(){
    var h = '<div class="sh-h"><h3>Tus Gestoras (0 % plataforma)</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div class="fld"><label>Comisión que pagas a tus gestoras (%)</label><div style="display:flex;gap:6px"><input class="inp" id="gPct" type="number" value="'+S.pct+'"><button type="button" class="btn" id="gPctSave">Fijar</button></div></div>'
      + '<div class="fld"><label>Añadir gestora por código</label><div style="display:flex;gap:6px"><input class="inp" id="gCode" placeholder="Código ?ref="><button type="button" class="btn-out" id="gAdd">Añadir</button></div></div>';
    if(!S.gestoras.length){ h += '<p style="font-size:13px;color:var(--muted)">Comparte enlaces <code>'+esc(S.storeUrl)+'?ref=CODIGO</code> para atribuir ventas al 0 % de comisión de plataforma.</p>'; }
    else {
      h += S.gestoras.map(function(g){
        return '<div class="card"><b>'+esc(g.name)+' ('+esc(g.code)+')</b><div style="font-size:12.5px;color:var(--muted)">Pendiente: USD '+g.pendiente+' · Devengada: USD '+g.devengada+' · Pagada: USD '+g.pagada+'</div>'
          + (g.devengada>0 ? '<button type="button" class="btn-out" style="margin-top:6px;min-height:34px;font-size:12px" data-gpay="'+g.id+'">Marcar pagada</button>' : '') + '</div>';
      }).join('');
    }
    openSheet(h);
    $('shX').onclick = closeSheet;
    $('gPctSave').onclick = function(){ post('gestora_pct', { pct: $('gPct').value }).then(function(){ toast('Comisión actualizada'); openGestorasSheet(); }); };
    $('gAdd').onclick = function(){ post('gestora_add', { code: $('gCode').value }).then(function(){ toast('Gestora añadida'); openGestorasSheet(); }).catch(function(e){ toast(e.message); }); };
    $('sheetIn').querySelectorAll('[data-gpay]').forEach(function(b){ b.onclick=function(){ post('commission_paid', { gestoraId: b.getAttribute('data-gpay') }).then(function(){ toast('Comisión marcada como pagada'); openGestorasSheet(); }); }; });
  }

  function openPromoSheet(){
    var bn = S.banner || {active:false,text:''};
    var h = '<div class="sh-h"><h3>Cintillo y Cupones</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div class="card"><b>Cintillo promocional</b><label style="display:flex;gap:8px;margin:8px 0"><input type="checkbox" id="bnOn"'+(bn.active?' checked':'')+'> Activo en la parte superior</label>'
      + '<input class="inp" id="bnTxt" value="'+esc(bn.text)+'" placeholder="Ej. Envío gratis hoy en pedidos desde USD 30">'
      + '<button type="button" class="btn" style="width:100%;margin-top:8px" id="bnSave">Guardar cintillo</button></div>'
      + '<div class="card"><b>Cupones activos ('+S.coupons.length+')</b><div style="margin:8px 0">'
      + S.coupons.map(function(c,i){ return '<div style="display:flex;justify-content:space-between;padding:4px 0"><span><b>'+esc(c.code)+'</b> · '+c.value+' % dto</span><button type="button" data-rmcp="'+i+'" style="border:0;background:transparent;color:#B91C1C">Quitar</button></div>'; }).join('')
      + '</div><button type="button" class="btn-out" style="width:100%" id="btnNewCp">+ Crear cupón</button></div>';
    openSheet(h);
    $('shX').onclick = closeSheet;
    $('bnSave').onclick = function(){ post('banner_save', { active: $('bnOn').checked?'1':'0', text: $('bnTxt').value }).then(function(){ toast('Cintillo guardado'); closeSheet(); renderTienda(); }); };
    $('btnNewCp').onclick = function(){
      var code = (prompt('Código del cupón (ej. BIENVENIDA):')||'').trim().toUpperCase(); if(!code) return;
      var val = parseFloat(prompt('Porcentaje de descuento (ej. 10):','10')||'0'); if(val<=0||val>90) return;
      var list = S.coupons.slice(); list.push({ code:code, type:'percent', value:val, min_usd:0, active:true });
      post('coupons_save', { payload: JSON.stringify(list) }).then(function(){ toast('Cupón creado'); openPromoSheet(); });
    };
    $('sheetIn').querySelectorAll('[data-rmcp]').forEach(function(b){
      b.onclick = function(){ var list = S.coupons.slice(); list.splice(Number(b.getAttribute('data-rmcp')),1); post('coupons_save',{payload:JSON.stringify(list)}).then(openPromoSheet); };
    });
  }

  function openGeminiSheet(){
    var g = S.gemini || {connected:false,last4:''};
    var h = '<div class="sh-h"><h3>Tu propio Gemini (BYOK)</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<p style="font-size:13px;color:var(--muted);margin-top:0">Conecta tu API Key gratuita de Google AI Studio. Se guarda cifrada en el servidor y funciona desde Cuba sin VPN.</p>'
      + '<div class="card" style="background:#F8FAFC;font-size:12.5px"><b>Cómo obtener tu clave gratis en 4 pasos:</b><ol style="margin:6px 0 0;padding-left:18px"><li>Entra en <b>aistudio.google.com/apikey</b></li><li>Inicia sesión con tu cuenta de Google</li><li>Toca <b>Create API Key</b></li><li>Copia la clave (empieza por AIza…) y pégala abajo</li></ol></div>'
      + (g.connected ? '<div class="card" style="border-color:#BBF7D0;background:#EAF6EF;font-size:13px"><b>● Conectado</b> (termina en ••••'+esc(g.last4)+')</div>' : '')
      + '<div class="fld"><label>Clave API de Gemini</label><input class="inp" id="gemKey" type="password" placeholder="AIza..."></div>'
      + '<button type="button" class="btn" style="width:100%;margin-bottom:8px" id="gemSave">Probar y guardar clave cifrada</button>'
      + (g.connected ? '<button type="button" class="btn-out" style="width:100%;color:#B91C1C" id="gemDel">Desconectar y borrar clave</button>' : '');
    openSheet(h);
    $('shX').onclick = closeSheet;
    $('gemSave').onclick = function(){
      var btn = this; btn.disabled=true; btn.textContent='Probando clave…';
      post('gemini_save', { key: $('gemKey').value }).then(function(){ toast('Gemini conectado y cifrado'); closeSheet(); renderTienda(); })
        .catch(function(e){ btn.disabled=false; btn.textContent='Probar y guardar clave cifrada'; toast(e.message); });
    };
    if($('gemDel')) $('gemDel').onclick = function(){ post('gemini_delete', {}).then(function(){ toast('Clave eliminada'); closeSheet(); renderTienda(); }); };
  }

  function openRevolicoSheet(itemId){
    post('revolico_export', { id: itemId }).then(function(r){
      var rv = r.revolico;
      var h = '<div class="sh-h"><h3>Exportar a Revolico</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
        + '<div class="fld"><label>Título listo (≤ 70 caracteres)</label><input class="inp" id="rvT" value="'+esc(rv.title)+'"></div>'
        + '<div class="fld"><label>Descripción limpia (sin enlaces bloqueados)</label><textarea class="inp" id="rvB" rows="6" style="padding:8px">'+esc(rv.body)+'</textarea></div>'
        + '<button type="button" class="btn" style="width:100%;margin-bottom:8px" id="rvCopy">Copiar título y texto</button>'
        + (rv.photos && rv.photos[0] ? '<a class="btn-out" style="width:100%" href="'+esc(rv.photos[0])+'" download target="_blank">↓ Descargar foto principal</a>' : '');
      openSheet(h);
      $('shX').onclick = closeSheet;
      $('rvCopy').onclick = function(){
        if(navigator.clipboard) navigator.clipboard.writeText($('rvT').value + '\n\n' + $('rvB').value);
        toast('Texto copiado para Revolico');
      };
    }).catch(function(e){ toast(e.message); });
  }

  function openSocialKitSheet(){
    openSheet('<div class="sh-h"><h3>Kit de Redes y Open Graph</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<p style="font-size:13px;color:var(--muted);margin-top:0">Tu tienda ya incluye etiquetas Open Graph marca blanca. Descarga tu tarjeta lista para Instagram/WhatsApp:</p>'
      + '<canvas id="kitCv" width="1080" height="1080" style="width:100%;border-radius:14px;border:1px solid var(--line);margin-bottom:10px"></canvas>'
      + '<button type="button" class="btn" style="width:100%" id="kitDl">↓ Descargar imagen 1:1 (PNG)</button>');
    $('shX').onclick = closeSheet;
    var cv = $('kitCv'), ctx = cv.getContext('2d');
    ctx.fillStyle = S.brand.color || '#14453D';
    ctx.fillRect(0,0,1080,1080);
    ctx.fillStyle = 'rgba(255,255,255,0.12)';
    ctx.beginPath(); ctx.arc(900,180,260,0,Math.PI*2); ctx.fill();
    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 76px -apple-system, sans-serif';
    ctx.fillText(S.brand.name, 80, 480);
    ctx.font = '38px -apple-system, sans-serif';
    ctx.fillStyle = 'rgba(255,255,255,0.88)';
    ctx.fillText(S.brand.slogan || 'Catálogo online disponible', 80, 560);
    ctx.font = 'bold 32px monospace';
    ctx.fillStyle = '#EBF5F0';
    ctx.fillText(S.storeUrl.replace(/^https?:\/\//,''), 80, 960);
    $('kitDl').onclick = function(){
      var a = document.createElement('a'); a.download = (S.brand.slug||'tienda') + '-post.png'; a.href = cv.toDataURL('image/png'); a.click();
    };
  }

  function openSecuritySheet(){
    var st = S.settings;
    openSheet('<div class="sh-h"><h3>Marca, SEO y Seguridad</h3><button type="button" class="icon-btn" id="shX">×</button></div>'
      + '<div class="fld"><label>Nombre de la tienda</label><input class="inp" id="sNm" value="'+esc(st.name)+'"></div>'
      + '<div class="fld"><label>Eslogan</label><input class="inp" id="sSg" value="'+esc(st.slogan)+'"></div>'
      + '<div class="fld"><label>WhatsApp (+53)</label><input class="inp" id="sWa" value="'+esc(st.whatsapp)+'"></div>'
      + '<label style="display:flex;gap:8px;margin:8px 0;font-size:13.5px"><input type="checkbox" id="sIdx"'+(st.indexable?' checked':'')+'> Tienda visible en Google (indexable)</label>'
      + '<button type="button" class="btn" style="width:100%;margin-bottom:14px" id="sSave">Guardar cambios</button>'
      + '<div class="card"><b>Cambiar PIN</b><div style="display:grid;gap:6px;margin-top:8px"><input class="inp" id="pCur" type="password" placeholder="PIN actual"><input class="inp" id="pN1" type="password" placeholder="Nuevo PIN (4-6 dígitos)"><input class="inp" id="pN2" type="password" placeholder="Repetir nuevo PIN"><button type="button" class="btn-out" id="pChg">Actualizar PIN</button></div></div>'
      + '<a class="btn-out" style="width:100%;color:#B91C1C" href="'+BASE+'?cvd_action=logout">Cerrar sesión</a>');
    $('shX').onclick = closeSheet;
    $('sSave').onclick = function(){
      post('settings', { name:$('sNm').value, slogan:$('sSg').value, whatsapp:$('sWa').value, indexable:$('sIdx').checked?'1':'0' })
        .then(function(){ toast('Guardado'); closeSheet(); render(); });
    };
    $('pChg').onclick = function(){
      post('pin_change', { current:$('pCur').value, new1:$('pN1').value, new2:$('pN2').value })
        .then(function(){ toast('PIN actualizado'); closeSheet(); })
        .catch(function(e){ toast(e.message); });
    };
  }

  render();
  // Refresco silencioso en vivo cada 30 s en Inicio
  setInterval(function(){
    if(tab==='inicio' && $('sheetBk').hidden){
      post('state', {}).then(function(){ if(tab==='inicio' && $('sheetBk').hidden) renderInicio(); }).catch(function(){});
    }
  }, 30000);
})();
</script>
</body></html>
		<?php
	}
}
