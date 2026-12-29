<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Planes marca blanca (Oferta 1 Gratis de por vida, Oferta 2 Pro, Oferta 3 Premium),
 * límites antiabuso generosos, analíticas en vivo, clientes Mini-CRM, reseñas y configuración de tienda.
 * Marca blanca 100 % activa en TODOS los planes, incluido free.
 */
final class CVD_Seller_Plans {

	public const PLAN_FREE    = 'free';
	public const PLAN_PRO     = 'pro';
	public const PLAN_PREMIUM = 'premium';

	public const MAX_ITEMS_FREE  = 2000;
	public const MAX_PHOTOS_FREE = 12;

	private const SCHEMA_VER = '20261225_1';

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'ensure_role_and_schema' ), 5 );
	}

	public static function ensure_role_and_schema(): void {
		if ( ! get_role( 'cvd_store_owner' ) ) {
			add_role( 'cvd_store_owner', 'Dueño de tienda', array( 'read' => true ) );
		}
		if ( get_option( 'cvd_store_schema_v' ) !== self::SCHEMA_VER ) {
			self::install_tables();
			self::ensure_nana_pro();
			update_option( 'cvd_store_schema_v', self::SCHEMA_VER, false );
		}
	}

	public static function install_tables(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		$t_events = $wpdb->prefix . 'cvd_store_events';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t_events} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			seller_id BIGINT UNSIGNED NOT NULL,
			day DATE NOT NULL,
			event_type VARCHAR(24) NOT NULL DEFAULT 'visit',
			item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			channel VARCHAR(24) NOT NULL DEFAULT 'tienda',
			visitor_hash VARCHAR(40) NOT NULL DEFAULT '',
			qty INT UNSIGNED NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY seller_day (seller_id, day, event_type),
			KEY seller_item (seller_id, item_id)
		) {$charset};" );

		$t_crm = $wpdb->prefix . 'cvd_store_customers';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t_crm} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			seller_id BIGINT UNSIGNED NOT NULL,
			phone VARCHAR(24) NOT NULL,
			name VARCHAR(100) NOT NULL DEFAULT '',
			stage VARCHAR(24) NOT NULL DEFAULT 'nuevo',
			reminder_at DATETIME NULL,
			last_order_at DATETIME NULL,
			orders_count INT UNSIGNED NOT NULL DEFAULT 0,
			total_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			notes VARCHAR(500) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY seller_phone (seller_id, phone),
			KEY seller_stage (seller_id, stage)
		) {$charset};" );

		$t_reviews = $wpdb->prefix . 'cvd_store_reviews';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t_reviews} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			seller_id BIGINT UNSIGNED NOT NULL,
			item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			author VARCHAR(80) NOT NULL DEFAULT '',
			rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
			comment VARCHAR(500) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY seller_status (seller_id, status),
			UNIQUE KEY uniq_order (seller_id, order_id)
		) {$charset};" );
	}

	/** Asegura que Nana Esencia (#63) quede marcada como plan pro y marca blanca 100 %. */
	public static function ensure_nana_pro(): void {
		$nana = get_userdata( 63 );
		if ( $nana && 'nana-esencia' === (string) get_user_meta( 63, '_cvd_seller_brand_slug', true ) ) {
			if ( '' === (string) get_user_meta( 63, '_cvd_store_plan', true ) ) {
				update_user_meta( 63, '_cvd_store_plan', self::PLAN_PRO );
				update_user_meta( 63, '_cvd_seller_plan', self::PLAN_PRO );
			}
			update_user_meta( 63, '_cvd_store_whitelabel', '1' );
		}
	}

	public static function plan_of( int $seller_id ): string {
		$p = (string) get_user_meta( $seller_id, '_cvd_store_plan', true );
		if ( '' === $p ) {
			$p = (string) get_user_meta( $seller_id, '_cvd_seller_plan', true );
		}
		return in_array( $p, array( self::PLAN_FREE, self::PLAN_PRO, self::PLAN_PREMIUM ), true ) ? $p : self::PLAN_FREE;
	}

	public static function is_whitelabel( int $seller_id ): bool {
		// Decisión aprobada por Ernesto (25 dic 2026): marca blanca 100 % gratis en todos los planes.
		return true;
	}

	public static function is_verified( int $seller_id ): bool {
		return 'yes' === (string) get_user_meta( $seller_id, '_cvd_store_verified', true );
	}

	public static function limits_of( int $seller_id ): array {
		$plan = self::plan_of( $seller_id );
		return array(
			'plan'              => $plan,
			'whitelabel'        => true,
			'max_items'         => self::MAX_ITEMS_FREE,
			'max_photos'        => self::MAX_PHOTOS_FREE,
			'variants'          => true,
			'wholesale'         => true,
			'analytics'         => true,
			'mini_pos'          => true,
			'mini_crm'          => true,
			'own_gestoras_0pct' => true,
			'gemini_byok'       => true,
			'revolico_export'   => true,
			'social_kit'        => true,
			'custom_domain'     => self::PLAN_PREMIUM === $plan,
			'network_gestoras'  => self::PLAN_PREMIUM === $plan,
		);
	}

	/* ====================================================================== analíticas */

	public static function record_visit( int $seller_id, int $item_id = 0, string $channel = 'tienda' ): void {
		global $wpdb;
		if ( $seller_id <= 0 ) { return; }
		$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		if ( '' !== $ua && preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp/i', $ua ) ) {
			return;
		}
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$day = wp_date( 'Y-m-d' );
		$vhash = sha1( $seller_id . '|' . $day . '|' . $ip . '|' . substr( $ua, 0, 80 ) );
		$tkey = 'cvd_sv_' . substr( md5( $vhash . '|' . $item_id ), 0, 20 );
		if ( get_transient( $tkey ) ) { return; }
		set_transient( $tkey, 1, 15 * MINUTE_IN_SECONDS );

		$table = $wpdb->prefix . 'cvd_store_events';
		$wpdb->insert(
			$table,
			array(
				'seller_id'    => $seller_id,
				'day'          => $day,
				'event_type'   => $item_id > 0 ? 'item_view' : 'visit',
				'item_id'      => $item_id,
				'channel'      => sanitize_key( $channel ?: 'tienda' ),
				'visitor_hash' => $vhash,
				'qty'          => 1,
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	public static function analytics_summary( int $seller_id, int $days = 7 ): array {
		global $wpdb;
		$days = max( 1, min( 90, $days ) );
		$table = $wpdb->prefix . 'cvd_store_events';
		$today = wp_date( 'Y-m-d' );
		$since = wp_date( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days', (int) current_time( 'timestamp' ) ) );
		$prev_since = wp_date( 'Y-m-d', strtotime( '-' . ( $days * 2 - 1 ) . ' days', (int) current_time( 'timestamp' ) ) );
		$prev_until = wp_date( 'Y-m-d', strtotime( '-' . $days . ' days', (int) current_time( 'timestamp' ) ) );

		$visits = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE seller_id = %d AND event_type = 'visit' AND day BETWEEN %s AND %s",
			$seller_id, $since, $today
		) );
		$prev_visits = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE seller_id = %d AND event_type = 'visit' AND day BETWEEN %s AND %s",
			$seller_id, $prev_since, $prev_until
		) );
		$today_visits = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE seller_id = %d AND event_type = 'visit' AND day = %s",
			$seller_id, $today
		) );
		$unique = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT visitor_hash) FROM {$table} WHERE seller_id = %d AND day BETWEEN %s AND %s",
			$seller_id, $since, $today
		) );
		$by_day = $wpdb->get_results( $wpdb->prepare(
			"SELECT day, COUNT(*) AS c FROM {$table} WHERE seller_id = %d AND event_type = 'visit' AND day BETWEEN %s AND %s GROUP BY day ORDER BY day ASC",
			$seller_id, $since, $today
		), ARRAY_A );
		$delta = $prev_visits > 0 ? (int) round( ( ( $visits - $prev_visits ) / $prev_visits ) * 100 ) : ( $visits > 0 ? 100 : 0 );

		return array(
			'visits'      => $visits,
			'todayVisits' => $today_visits,
			'unique'      => $unique,
			'deltaPct'    => $delta,
			'series'      => is_array( $by_day ) ? $by_day : array(),
		);
	}

	/* ====================================================================== Mini-CRM clientes */

	public static function normalize_phone( string $phone ): string {
		$d = preg_replace( '/\D+/', '', $phone );
		if ( 8 === strlen( $d ) && '5' === $d[0] ) {
			$d = '53' . $d;
		}
		return substr( $d, 0, 20 );
	}

	public static function crm_upsert( int $seller_id, string $phone, string $name = '', string $stage = '', float $order_usd = 0.0 ): ?int {
		global $wpdb;
		$phone = self::normalize_phone( $phone );
		if ( strlen( $phone ) < 8 ) { return null; }
		$table = $wpdb->prefix . 'cvd_store_customers';
		$now   = current_time( 'mysql' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE seller_id = %d AND phone = %s", $seller_id, $phone ), ARRAY_A );
		$allowed = array( 'nuevo', 'cotizado', 'seguimiento', 'compro', 'perdido' );
		$stage = in_array( $stage, $allowed, true ) ? $stage : '';

		if ( $row ) {
			$upd = array( 'updated_at' => $now );
			if ( '' !== $name ) { $upd['name'] = mb_substr( sanitize_text_field( $name ), 0, 100 ); }
			if ( '' !== $stage ) { $upd['stage'] = $stage; }
			if ( $order_usd > 0 ) {
				$upd['orders_count']  = (int) $row['orders_count'] + 1;
				$upd['total_usd']     = round( (float) $row['total_usd'] + $order_usd, 2 );
				$upd['last_order_at'] = $now;
				$upd['stage']         = 'compro';
			}
			$wpdb->update( $table, $upd, array( 'id' => (int) $row['id'] ) );
			return (int) $row['id'];
		}

		$wpdb->insert(
			$table,
			array(
				'seller_id'     => $seller_id,
				'phone'         => $phone,
				'name'          => mb_substr( sanitize_text_field( $name ?: 'Cliente' ), 0, 100 ),
				'stage'         => $stage ?: ( $order_usd > 0 ? 'compro' : 'nuevo' ),
				'last_order_at' => $order_usd > 0 ? $now : null,
				'orders_count'  => $order_usd > 0 ? 1 : 0,
				'total_usd'     => round( max( 0, $order_usd ), 2 ),
				'created_at'    => $now,
				'updated_at'    => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function crm_list( int $seller_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'cvd_store_customers';
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, phone, name, stage, reminder_at, last_order_at, orders_count, total_usd, notes, updated_at
			 FROM {$table} WHERE seller_id = %d ORDER BY updated_at DESC LIMIT 300",
			$seller_id
		), ARRAY_A );
		$counts = array( 'nuevo' => 0, 'cotizado' => 0, 'seguimiento' => 0, 'compro' => 0 );
		$list = array();
		foreach ( (array) $rows as $r ) {
			$st = (string) ( $r['stage'] ?? 'nuevo' );
			if ( isset( $counts[ $st ] ) ) { $counts[ $st ]++; }
			$list[] = array(
				'id'         => (int) $r['id'],
				'phone'      => (string) $r['phone'],
				'name'       => (string) $r['name'],
				'stage'      => $st,
				'reminderAt' => (string) ( $r['reminder_at'] ?? '' ),
				'lastOrder'  => (string) ( $r['last_order_at'] ?? '' ),
				'orders'     => (int) $r['orders_count'],
				'totalUsd'   => round( (float) $r['total_usd'], 2 ),
				'notes'      => (string) ( $r['notes'] ?? '' ),
				'updatedAt'  => (string) ( $r['updated_at'] ?? '' ),
			);
		}
		return array( 'counts' => $counts, 'customers' => $list );
	}

	/* ====================================================================== reseñas */

	public static function reviews_of( int $seller_id, bool $only_approved = true ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'cvd_store_reviews';
		if ( $only_approved ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT id, item_id, order_id, author, rating, comment, status, created_at FROM {$table} WHERE seller_id = %d AND status = 'approved' ORDER BY created_at DESC LIMIT 100",
				$seller_id
			), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT id, item_id, order_id, author, rating, comment, status, created_at FROM {$table} WHERE seller_id = %d ORDER BY created_at DESC LIMIT 100",
				$seller_id
			), ARRAY_A );
		}
		return array_map( static fn( array $r ): array => array(
			'id'        => (int) $r['id'],
			'itemId'    => (int) $r['item_id'],
			'orderId'   => (int) $r['order_id'],
			'author'    => (string) $r['author'],
			'rating'    => max( 1, min( 5, (int) $r['rating'] ) ),
			'comment'   => (string) $r['comment'],
			'status'    => (string) $r['status'],
			'createdAt' => (string) $r['created_at'],
		), (array) $rows );
	}

	/* ====================================================================== configuración de tienda */

	public static function default_payments(): array {
		return array(
			'enabled' => true,
			'require_receipt' => false,
			'methods' => array(
				array( 'key' => 'transfermovil', 'label' => 'Transfermóvil', 'active' => true,  'details' => '' ),
				array( 'key' => 'enzona',        'label' => 'EnZona',        'active' => true,  'details' => '' ),
				array( 'key' => 'zelle',         'label' => 'Zelle',         'active' => true,  'details' => '' ),
				array( 'key' => 'tropipay',      'label' => 'TropiPay',      'active' => false, 'details' => '' ),
				array( 'key' => 'qvapay',        'label' => 'QvaPay',        'active' => false, 'details' => '' ),
				array( 'key' => 'clasica',       'label' => 'Tarjeta Clásica','active' => false, 'details' => '' ),
				array( 'key' => 'efectivo',      'label' => 'Efectivo',      'active' => true,  'details' => 'Pago contra entrega en USD o CUP' ),
			),
		);
	}

	public static function payments_of( int $seller_id ): array {
		$saved = get_user_meta( $seller_id, '_cvd_store_payments', true );
		$def   = self::default_payments();
		if ( ! is_array( $saved ) || empty( $saved['methods'] ) ) {
			return $def;
		}
		return array(
			'enabled'         => isset( $saved['enabled'] ) ? (bool) $saved['enabled'] : true,
			'require_receipt' => ! empty( $saved['require_receipt'] ),
			'methods'         => array_values( $saved['methods'] ),
		);
	}

	public static function default_shipping(): array {
		return array(
			'mode' => 'aparte', // aparte | municipality | km
			'pickup_enabled' => true,
			'pickup_address' => '',
			'free_over_usd' => 0.0,
			'per_km_cup' => 150,
			'municipalities' => array(
				array( 'name' => 'Plaza de la Revolución', 'usd' => 2.50, 'active' => true ),
				array( 'name' => 'Playa',                  'usd' => 3.00, 'active' => true ),
				array( 'name' => 'Centro Habana',          'usd' => 2.50, 'active' => true ),
				array( 'name' => 'Habana Vieja',           'usd' => 3.00, 'active' => true ),
				array( 'name' => 'Cerro',                  'usd' => 3.00, 'active' => true ),
				array( 'name' => 'Diez de Octubre',        'usd' => 3.50, 'active' => true ),
				array( 'name' => 'Marianao',               'usd' => 3.50, 'active' => true ),
				array( 'name' => 'Boyeros',                'usd' => 4.00, 'active' => true ),
				array( 'name' => 'La Lisa',                'usd' => 4.00, 'active' => true ),
				array( 'name' => 'Arroyo Naranjo',         'usd' => 4.50, 'active' => true ),
				array( 'name' => 'Guanabacoa',             'usd' => 4.50, 'active' => true ),
				array( 'name' => 'Habana del Este',        'usd' => 5.00, 'active' => true ),
			),
		);
	}

	public static function shipping_of( int $seller_id ): array {
		$saved = get_user_meta( $seller_id, '_cvd_store_shipping', true );
		$def   = self::default_shipping();
		if ( ! is_array( $saved ) ) { return $def; }
		return array(
			'mode'           => ( isset( $saved['mode'] ) && in_array( $saved['mode'], array( 'aparte', 'municipality', 'km' ), true ) ) ? (string) $saved['mode'] : 'aparte',
			'pickup_enabled' => isset( $saved['pickup_enabled'] ) ? (bool) $saved['pickup_enabled'] : true,
			'pickup_address' => sanitize_text_field( (string) ( $saved['pickup_address'] ?? '' ) ),
			'free_over_usd'  => max( 0.0, round( (float) ( $saved['free_over_usd'] ?? 0 ), 2 ) ),
			'per_km_cup'     => max( 0, (int) ( $saved['per_km_cup'] ?? 150 ) ),
			'municipalities' => ! empty( $saved['municipalities'] ) && is_array( $saved['municipalities'] ) ? array_values( $saved['municipalities'] ) : $def['municipalities'],
		);
	}

	public static function coupons_of( int $seller_id ): array {
		$saved = get_user_meta( $seller_id, '_cvd_store_coupons', true );
		return is_array( $saved ) ? array_values( $saved ) : array();
	}

	public static function banner_of( int $seller_id ): array {
		$saved = get_user_meta( $seller_id, '_cvd_store_banner', true );
		if ( ! is_array( $saved ) ) {
			return array( 'active' => false, 'text' => '', 'until' => '' );
		}
		return array(
			'active' => ! empty( $saved['active'] ) && '' !== trim( (string) ( $saved['text'] ?? '' ) ),
			'text'   => mb_substr( sanitize_text_field( (string) ( $saved['text'] ?? '' ) ), 0, 120 ),
			'until'  => sanitize_text_field( (string) ( $saved['until'] ?? '' ) ),
		);
	}

	/** Calcula el precio unitario aplicando tramos mayoristas si corresponden. */
	public static function apply_wholesale( float $base_price, int $qty, array $tiers ): array {
		$unit = $base_price;
		$applied = null;
		if ( $qty > 1 && $tiers ) {
			usort( $tiers, static fn( $a, $b ) => (int) ( $a['min_qty'] ?? 0 ) <=> (int) ( $b['min_qty'] ?? 0 ) );
			foreach ( $tiers as $t ) {
				$min = (int) ( $t['min_qty'] ?? 0 );
				if ( $min >= 2 && $qty >= $min ) {
					$type = (string) ( $t['type'] ?? 'percent' );
					$val  = (float) ( $t['value'] ?? 0 );
					if ( 'percent' === $type && $val > 0 && $val <= 90 ) {
						$unit = round( $base_price * ( 1 - $val / 100 ), 2 );
						$applied = $t;
					} elseif ( 'price' === $type && $val > 0 && $val < $base_price ) {
						$unit = round( $val, 2 );
						$applied = $t;
					}
				}
			}
		}
		return array( 'unit' => max( 0.01, $unit ), 'tier' => $applied );
	}
}
