<?php

defined( 'ABSPATH' ) || exit;

/**
 * Hub operativo del Área de Gestoras v3.16.0 (Ronda 5 · Cierre para jubilar los 5 grupos de WhatsApp).
 * Provee:
 *  - Datos para cobrar (tarjetas CUP/Clásica/MLC de Lennys, Zelle, PayPal, tasa del día, dirección y horario)
 *  - Bandeja de avisos + comunicados globales
 *  - Buscador en vivo de todo el catálogo con stock real y vídeos
 *  - Solicitudes de disponibilidad / cotización bajo pedido (Por encargo)
 *  - Rastreo en vivo de mensajería Pa'llá en las tarjetas de pedidos
 */
final class CVD_Gestora_Hub {

	public const OPT_PAYMENT_INFO  = 'cvd_gestora_payment_info';
	public const OPT_PICKUP_HOURS  = 'cvd_pickup_hours';
	public const OPT_ANNOUNCEMENTS = 'cvd_gestora_announcements';
	public const OPT_BAJO_PEDIDO   = 'cvd_bajo_pedido_requests';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function can_access(): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return false;
		}
		if ( class_exists( 'CVD_Registration' ) && CVD_Registration::is_approved_gestora( $user ) ) {
			return true;
		}
		return (bool) array_intersect( array( 'administrator', 'shop_manager', 'cvd_clerk', 'cvd_operator' ), (array) $user->roles );
	}

	public static function register_routes(): void {
		register_rest_route( 'cvd/v1', '/gestora/notifications/read', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_notifications_read' ),
			'permission_callback' => array( __CLASS__, 'can_access' ),
		) );

		register_rest_route( 'cvd/v1', '/gestora/catalog', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_catalog' ),
			'permission_callback' => array( __CLASS__, 'can_access' ),
		) );

		// 3.16.1: Mis precios busca en todo el catálogo publicado y disponible.
		register_rest_route( 'cvd/v1', '/gestora/prices', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_prices' ),
			'permission_callback' => array( __CLASS__, 'can_access' ),
		) );

		register_rest_route( 'cvd/v1', '/gestora/bajo-pedido', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_bajo_pedido_list' ),
				'permission_callback' => array( __CLASS__, 'can_access' ),
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_bajo_pedido_create' ),
				'permission_callback' => array( __CLASS__, 'can_access' ),
			),
		) );

		register_rest_route( 'cvd/v1', '/gestora/orders-live', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_orders_live' ),
			'permission_callback' => array( __CLASS__, 'can_access' ),
		) );
	}

	/* =========================================================================
	 * 1. DATOS PARA COBRAR Y RECOGIDA EN TIENDA
	 * ========================================================================= */

	public static function default_payment_info(): array {
		return array(
			'cup_cards' => array(
				array( 'label' => 'MN Metro',     'bank' => 'Banco Metropolitano · CUP', 'number' => '9227959877039359', 'holder' => 'Lennys' ),
				array( 'label' => 'TCP Bandec',   'bank' => 'BANDEC · CUP',              'number' => '9212069991685538', 'holder' => 'Lennys' ),
				array( 'label' => 'MN BPA',       'bank' => 'BPA · CUP',                 'number' => '9205129974762677', 'holder' => 'Lennys' ),
				array( 'label' => 'Marita Metro', 'bank' => 'Banco Metropolitano · CUP', 'number' => '9224959874204223', 'holder' => 'Casa Viva' ),
			),
			'other_cards' => array(
				array( 'label' => 'Clásica',      'bank' => 'Tarjeta Clásica · USD',     'number' => '9760039003982690', 'holder' => 'Lennys' ),
				array( 'label' => 'MLC',          'bank' => 'MLC',                       'number' => '9235959873321884', 'holder' => 'Lennys' ),
			),
			'zelle' => array(
				'phone'  => '+1 (737) 529-0122',
				'holder' => 'Marlon Goydes Piloto',
			),
			'paypal' => array(
				'email'  => 'williammanuelmr@gmail.com',
				'holder' => 'Willian Meriño Rondón',
			),
		);
	}

	public static function payment_info(): array {
		$saved = get_option( self::OPT_PAYMENT_INFO, array() );
		if ( ! is_array( $saved ) || empty( $saved ) ) {
			return self::default_payment_info();
		}
		return wp_parse_args( $saved, self::default_payment_info() );
	}

	public static function format_card( string $raw ): string {
		$d = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $d ) || '' === $d ) {
			return $raw;
		}
		return trim( chunk_split( $d, 4, ' ' ) );
	}

	public static function pickup_info(): array {
		$address = trim( (string) get_option( 'cvd_pickup_address', '' ) );
		$hours   = trim( (string) get_option( self::OPT_PICKUP_HOURS, '10:00 AM a 5:00 PM' ) );
		if ( '' === $hours ) {
			$hours = '10:00 AM a 5:00 PM';
		}
		$lines = array( '📍 Recogida en tienda Casa Viva' );
		if ( '' !== $address ) {
			$lines[] = 'Dirección: ' . $address;
		}
		$lines[] = 'Horario: ' . $hours;
		$lines[] = 'Te esperamos.';
		return array(
			'address'   => $address,
			'hours'     => $hours,
			'copy_text' => implode( "\n", $lines ),
		);
	}

	/* =========================================================================
	 * 2. BANDEJA DE AVISOS + COMUNICADOS GLOBALES
	 * ========================================================================= */

	public static function relative_time( string $mysql_utc ): string {
		if ( '' === $mysql_utc ) {
			return '';
		}
		$ts = strtotime( $mysql_utc . ' UTC' );
		if ( ! $ts ) {
			return '';
		}
		$diff = time() - $ts;
		if ( $diff < 60 ) {
			return 'Ahora';
		}
		if ( $diff < 3600 ) {
			return 'Hace ' . (int) floor( $diff / 60 ) . ' min';
		}
		if ( $diff < 86400 ) {
			$h = (int) floor( $diff / 3600 );
			return 'Hace ' . $h . ' h';
		}
		$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( 'America/Havana' ) );
		$months = array( 1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic' );
		return $dt->format( 'j' ) . ' ' . ( $months[ (int) $dt->format( 'n' ) ] ?? '' ) . ' · ' . $dt->format( 'g:i a' );
	}

	private static function notification_emoji( string $title ): string {
		if ( preg_match( '/^[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', trim( $title ) ) ) {
			return '';
		}
		$t = mb_strtolower( $title, 'UTF-8' );
		if ( str_contains( $t, 'pago' ) || str_contains( $t, 'retiro' ) || str_contains( $t, 'comisi' ) ) { return '💸'; }
		if ( str_contains( $t, 'entreg' ) ) { return '✅'; }
		if ( str_contains( $t, 'camino' ) || str_contains( $t, 'mensajer' ) ) { return '🛵'; }
		if ( str_contains( $t, 'cancel' ) || str_contains( $t, 'agot' ) ) { return '⚠️'; }
		if ( str_contains( $t, 'tasa' ) ) { return '💱'; }
		if ( str_contains( $t, 'producto' ) || str_contains( $t, 'catálogo' ) || str_contains( $t, 'stock' ) ) { return '🆕'; }
		return '🔔';
	}

	public static function unread_count( int $user_id ): int {
		global $wpdb;
		$personal = 0;
		if ( class_exists( 'CVD_Web_Push' ) ) {
			$personal = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM ' . CVD_Web_Push::notifications_table() . ' WHERE user_id=%d AND read_at IS NULL',
				$user_id
			) );
		}
		$anns = get_option( self::OPT_ANNOUNCEMENTS, array() );
		$read = (array) get_user_meta( $user_id, '_cvd_ann_read', true );
		$ann_unread = 0;
		if ( is_array( $anns ) ) {
			foreach ( $anns as $a ) {
				$aid = (string) ( $a['id'] ?? '' );
				if ( '' !== $aid && ! in_array( $aid, $read, true ) ) {
					$ann_unread++;
				}
			}
		}
		return $personal + $ann_unread;
	}

	public static function rest_notifications(): WP_REST_Response {
		global $wpdb;
		$uid   = get_current_user_id();
		$items = array();

		$anns = get_option( self::OPT_ANNOUNCEMENTS, array() );
		$ann_read = (array) get_user_meta( $uid, '_cvd_ann_read', true );
		if ( is_array( $anns ) ) {
			foreach ( $anns as $a ) {
				if ( ! is_array( $a ) ) { continue; }
				$aid = sanitize_key( (string) ( $a['id'] ?? '' ) );
				if ( '' === $aid ) { continue; }
				$created = (string) ( $a['created_at'] ?? '' );
				$items[] = array(
					'id'          => 'ann_' . $aid,
					'kind'        => 'announcement',
					'emoji'       => (string) ( $a['emoji'] ?? '📢' ),
					'title'       => (string) ( $a['title'] ?? 'Comunicado Casa Viva' ),
					'message'     => (string) ( $a['body'] ?? '' ),
					'action_url'  => (string) ( $a['action_url'] ?? home_url( '/area-gestoras/#inicio' ) ),
					'created_at'  => $created,
					'created_rel' => self::relative_time( $created ),
					'read'        => in_array( $aid, $ann_read, true ),
					'ts'          => $created ? (int) strtotime( $created . ' UTC' ) : 0,
				);
			}
		}

		if ( class_exists( 'CVD_Web_Push' ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				'SELECT id, order_id, title, message, action_url, created_at, read_at FROM ' . CVD_Web_Push::notifications_table() . ' WHERE user_id=%d ORDER BY id DESC LIMIT 35',
				$uid
			), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$title   = (string) ( $r['title'] ?? '' );
				$created = (string) ( $r['created_at'] ?? '' );
				$items[] = array(
					'id'          => (string) ( $r['id'] ?? '' ),
					'kind'        => 'personal',
					'order_id'    => (int) ( $r['order_id'] ?? 0 ),
					'emoji'       => self::notification_emoji( $title ),
					'title'       => $title,
					'message'     => (string) ( $r['message'] ?? '' ),
					'action_url'  => (string) ( $r['action_url'] ?? home_url( '/area-gestoras/#inicio' ) ),
					'created_at'  => $created,
					'created_rel' => self::relative_time( $created ),
					'read'        => ! empty( $r['read_at'] ),
					'ts'          => $created ? (int) strtotime( $created . ' UTC' ) : 0,
				);
			}
		}

		usort( $items, static fn( array $a, array $b ): int => $b['ts'] <=> $a['ts'] );
		$items = array_slice( $items, 0, 40 );
		$unread = 0;
		foreach ( $items as $it ) {
			if ( ! $it['read'] ) { $unread++; }
		}

		return rest_ensure_response( array(
			'notifications' => $items,
			'unread_count'  => $unread,
		) );
	}

	public static function rest_notifications_read( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$uid = get_current_user_id();
		$raw_id = sanitize_text_field( (string) $request->get_param( 'id' ) );

		if ( '' === $raw_id || 'all' === $raw_id ) {
			if ( class_exists( 'CVD_Web_Push' ) ) {
				$wpdb->query( $wpdb->prepare(
					'UPDATE ' . CVD_Web_Push::notifications_table() . ' SET read_at=%s WHERE user_id=%d AND read_at IS NULL',
					current_time( 'mysql', true ),
					$uid
				) );
			}
			$anns = get_option( self::OPT_ANNOUNCEMENTS, array() );
			$ids  = array();
			if ( is_array( $anns ) ) {
				foreach ( $anns as $a ) {
					$aid = sanitize_key( (string) ( $a['id'] ?? '' ) );
					if ( '' !== $aid ) { $ids[] = $aid; }
				}
			}
			update_user_meta( $uid, '_cvd_ann_read', array_values( array_unique( $ids ) ) );
		} elseif ( str_starts_with( $raw_id, 'ann_' ) ) {
			$aid  = sanitize_key( substr( $raw_id, 4 ) );
			$read = (array) get_user_meta( $uid, '_cvd_ann_read', true );
			if ( '' !== $aid && ! in_array( $aid, $read, true ) ) {
				$read[] = $aid;
				update_user_meta( $uid, '_cvd_ann_read', array_values( array_unique( $read ) ) );
			}
		} else {
			$num_id = absint( $raw_id );
			if ( $num_id > 0 && class_exists( 'CVD_Web_Push' ) ) {
				$wpdb->update(
					CVD_Web_Push::notifications_table(),
					array( 'read_at' => current_time( 'mysql', true ) ),
					array( 'id' => $num_id, 'user_id' => $uid ),
					array( '%s' ),
					array( '%d', '%d' )
				);
			}
		}

		return rest_ensure_response( array(
			'ok'           => true,
			'unread_count' => self::unread_count( $uid ),
		) );
	}

	/* =========================================================================
	 * 3. CATÁLOGO EN VIVO + STOCK REAL + DETECCIÓN DE VÍDEO
	 * ========================================================================= */

	public static function product_video_url( WC_Product $product ): string {
		$pid = $product->get_id();
		foreach ( array( '_cvd_video_url', '_product_video_url', 'video_url', '_cvd_product_video' ) as $mk ) {
			$v = trim( (string) get_post_meta( $pid, $mk, true ) );
			if ( '' !== $v && ( str_starts_with( $v, 'http://' ) || str_starts_with( $v, 'https://' ) ) ) {
				return esc_url_raw( $v );
			}
		}
		$vids = get_attached_media( 'video', $pid );
		if ( ! empty( $vids ) ) {
			$first = reset( $vids );
			$url   = wp_get_attachment_url( $first->ID );
			if ( $url ) {
				return esc_url_raw( (string) $url );
			}
		}
		$html = (string) $product->get_description() . ' ' . (string) $product->get_short_description();
		if ( preg_match( '~https?://[^\s"\x27<>]+\.(?:mp4|webm|mov)(?:\?[^\s"\x27<>]*)?~i', $html, $m ) ) {
			return esc_url_raw( $m[0] );
		}
		return '';
	}

	public static function format_catalog_item( WC_Product $product, string $code, int $user_id ): array {
		$pid   = $product->get_id();
		$base  = (float) $product->get_price();
		$price = class_exists( 'CVD_Gestora_Pricing' ) ? CVD_Gestora_Pricing::effective_price( $product, $user_id ) : $base;
		$extra = max( 0.0, round( $price - $base, 2 ) );

		$imgs = array();
		$main_id = $product->get_image_id();
		if ( $main_id ) {
			$u = wp_get_attachment_image_url( $main_id, 'large' );
			if ( $u ) { $imgs[] = $u; }
		}
		foreach ( $product->get_gallery_image_ids() as $gid ) {
			$u = wp_get_attachment_image_url( $gid, 'large' );
			if ( $u && ! in_array( $u, $imgs, true ) ) { $imgs[] = $u; }
		}
		if ( ! $imgs ) {
			$imgs[] = wc_placeholder_img_src( 'large' );
		}

		$stock_status = (string) $product->get_stock_status();
		$qty          = $product->managing_stock() ? $product->get_stock_quantity() : null;
		$is_out       = 'outofstock' === $stock_status || ( null !== $qty && (int) $qty <= 0 );
		$is_low       = ! $is_out && null !== $qty && (int) $qty > 0 && (int) $qty <= 3;

		if ( $is_out ) {
			$stock_badge = 'Agotado';
			$stock_kind  = 'out';
		} elseif ( $is_low ) {
			$stock_badge = 'Quedan ' . (int) $qty;
			$stock_kind  = 'low';
		} else {
			$stock_badge = 'Disponible';
			$stock_kind  = 'ok';
		}

		$share_url = add_query_arg( 'ref', $code, (string) get_permalink( $pid ) );
		$cats = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
		$cat  = ( is_array( $cats ) && ! empty( $cats ) ) ? (string) $cats[0] : '';

		return array(
			'id'          => $pid,
			'name'        => $product->get_name(),
			'sku'         => (string) $product->get_sku(),
			'cat'         => $cat,
			'price'       => $price,
			'base'        => $base,
			'extra'       => $extra,
			'in_stock'    => ! $is_out,
			'stock_qty'   => null === $qty ? null : (int) $qty,
			'stock_badge' => $stock_badge,
			'stock_kind'  => $stock_kind,
			'image'       => $imgs[0],
			'thumb'       => $imgs[0],
			'images'      => array_slice( $imgs, 0, 8 ),
			'avail'       => $stock_badge,
			'comm'        => round( $base * 0.05, 2 ),
			'url'         => $share_url,
			'short'       => wp_strip_all_tags( (string) $product->get_short_description() ),
			'video_url'   => self::product_video_url( $product ),
		);
	}

	public static function rest_catalog( WP_REST_Request $request ): WP_REST_Response {
		$user   = wp_get_current_user();
		$code   = class_exists( 'CVD_Affiliates' ) ? CVD_Affiliates::ensure_user_code( $user->ID ) : '';
		$q      = trim( sanitize_text_field( (string) $request->get_param( 'q' ) ) );
		$filter = sanitize_key( (string) ( $request->get_param( 'filter' ) ?: 'novedades' ) );
		$page   = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per    = min( 30, max( 8, absint( $request->get_param( 'per_page' ) ?: 16 ) ) );

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $per,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
		);

		if ( '' !== $q ) {
			$args['s'] = $q;
		}

		if ( 'available' === $filter ) {
			$args['meta_query'] = array(
				array( 'key' => '_stock_status', 'value' => 'instock', 'compare' => '=' ),
			);
		} elseif ( 'out' === $filter ) {
			$args['meta_query'] = array(
				array( 'key' => '_stock_status', 'value' => 'outofstock', 'compare' => '=' ),
			);
		} elseif ( 'low' === $filter ) {
			$args['meta_query'] = array(
				'relation' => 'AND',
				array( 'key' => '_stock_status', 'value' => 'instock', 'compare' => '=' ),
				array( 'key' => '_manage_stock', 'value' => 'yes', 'compare' => '=' ),
				array( 'key' => '_stock', 'value' => array( 1, 3 ), 'type' => 'NUMERIC', 'compare' => 'BETWEEN' ),
			);
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( (array) $query->posts as $pid ) {
			$prod = wc_get_product( $pid );
			if ( $prod instanceof WC_Product ) {
				$items[] = self::format_catalog_item( $prod, $code, $user->ID );
			}
		}

		return rest_ensure_response( array(
			'items' => $items,
			'total' => (int) $query->found_posts,
			'page'  => $page,
			'pages' => max( 1, (int) $query->max_num_pages ),
		) );
	}

	/**
	 * 3.16.1: GET /cvd/v1/gestora/prices?q=&page=&per_page=
	 * Sin término: productos con precio propio de la gestora primero y después los últimos publicados.
	 * Con término: busca en todo el catálogo publicado y disponible (sin tildes) y devuelve su precio actual.
	 */
	public static function rest_prices( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$user = wp_get_current_user();
		$q    = trim( sanitize_text_field( (string) $request->get_param( 'q' ) ) );
		$page = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per  = min( 40, max( 10, absint( $request->get_param( 'per_page' ) ?: 24 ) ) );

		$available = " AND p.ID NOT IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_stock_status' AND meta_value = 'outofstock' )";
		$base_sql  = " FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish'" . $available;

		$where = '';
		if ( '' !== $q ) {
			$terms = preg_split( '/\s+/u', remove_accents( mb_strtolower( $q ) ) ) ?: array();
			foreach ( array_slice( array_filter( $terms, 'strlen' ), 0, 6 ) as $term ) {
				$like   = '%' . $wpdb->esc_like( $term ) . '%';
				$where .= $wpdb->prepare( " AND ( LOWER(p.post_title) LIKE %s OR LOWER(p.post_excerpt) LIKE %s OR p.ID IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE %s ) )", $like, $like, $like );
			}
		}

		$total = (int) $wpdb->get_var( "SELECT COUNT(*)" . $base_sql . $where ); // phpcs:ignore
		$ids   = array();
		$offset = ( $page - 1 ) * $per;

		if ( '' === $q && class_exists( 'CVD_Gestora_Store' ) ) {
			$stored = CVD_Gestora_Store::stored_prices( $user->ID );
			$custom = array();
			foreach ( (array) $stored as $pid => $price ) {
				if ( is_numeric( $price ) && (float) $price > 0 ) { $custom[] = (int) $pid; }
			}
			if ( $custom ) {
				$in     = implode( ',', array_map( 'absint', $custom ) );
				$custom = array_map( 'intval', (array) $wpdb->get_col( "SELECT p.ID" . $base_sql . " AND p.ID IN ({$in}) ORDER BY p.post_modified DESC" ) ); // phpcs:ignore
			}
			$all_custom = $custom;
			$slice      = array_slice( $custom, $offset, $per );
			$ids        = $slice;
			$need       = $per - count( $ids );
			if ( $need > 0 ) {
				$rest_offset = max( 0, $offset - count( $all_custom ) );
				$not         = $all_custom ? ' AND p.ID NOT IN (' . implode( ',', array_map( 'absint', $all_custom ) ) . ')' : '';
				$ids         = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID" . $base_sql . $not . " ORDER BY p.post_modified DESC LIMIT %d OFFSET %d", $need, $rest_offset ) ) ) ); // phpcs:ignore
			}
		} else {
			$order = '' !== $q ? ' ORDER BY ( LOWER(p.post_title) LIKE ' . $wpdb->prepare( '%s', '%' . $wpdb->esc_like( remove_accents( mb_strtolower( $q ) ) ) . '%' ) . ' ) DESC, p.post_title ASC' : ' ORDER BY p.post_modified DESC';
			$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID" . $base_sql . $where . $order . " LIMIT %d OFFSET %d", $per, $offset ) ) ); // phpcs:ignore
		}

		$items = array();
		foreach ( $ids as $pid ) {
			$prod = wc_get_product( $pid );
			if ( ! $prod instanceof WC_Product ) { continue; }
			$item = CVD_Gestora_App::price_item( $prod, $user->ID );
			if ( $item ) { $items[] = $item; }
		}
		return rest_ensure_response( array(
			'items' => $items,
			'total' => $total,
			'page'  => $page,
			'pages' => max( 1, (int) ceil( $total / $per ) ),
			'q'     => $q,
		) );
	}

	/* =========================================================================
	 * 4. SOLICITUDES BAJO PEDIDO (POR ENCARGO)
	 * ========================================================================= */

	public static function user_bajo_pedido( int $user_id ): array {
		$all = get_option( self::OPT_BAJO_PEDIDO, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		$mine = array();
		foreach ( $all as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['user_id'] ?? 0 ) !== $user_id ) {
				continue;
			}
			$row['created_rel'] = self::relative_time( (string) ( $row['created_at'] ?? '' ) );
			$mine[] = $row;
		}
		return array_slice( $mine, 0, 20 );
	}

	public static function rest_bajo_pedido_list(): WP_REST_Response {
		return rest_ensure_response( array(
			'requests' => self::user_bajo_pedido( get_current_user_id() ),
		) );
	}

	public static function rest_bajo_pedido_create( WP_REST_Request $request ) {
		$user    = wp_get_current_user();
		$product = trim( sanitize_text_field( (string) $request->get_param( 'product' ) ) );
		$details = trim( sanitize_textarea_field( (string) $request->get_param( 'details' ) ) );

		if ( mb_strlen( $product, 'UTF-8' ) < 2 ) {
			return new WP_Error( 'cvd_bp_empty', 'Escribe qué producto busca tu cliente.', array( 'status' => 422 ) );
		}

		$code  = class_exists( 'CVD_Affiliates' ) ? CVD_Affiliates::ensure_user_code( $user->ID ) : '';
		$entry = array(
			'id'           => 'bp_' . gmdate( 'YmdHis' ) . '_' . wp_rand( 100, 999 ),
			'user_id'      => $user->ID,
			'gestora_name' => $user->display_name,
			'gestora_code' => $code,
			'product'      => mb_substr( $product, 0, 160, 'UTF-8' ),
			'details'      => mb_substr( $details, 0, 600, 'UTF-8' ),
			'status'       => 'en_consulta',
			'reply'        => '',
			'created_at'   => current_time( 'mysql', true ),
		);

		$all = get_option( self::OPT_BAJO_PEDIDO, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		array_unshift( $all, $entry );
		$all = array_slice( $all, 0, 200 );
		update_option( self::OPT_BAJO_PEDIDO, $all, false );

		if ( class_exists( 'CVD_Web_Push' ) ) {
			$staff = get_users( array( 'role__in' => array( 'administrator', 'shop_manager', 'cvd_operator' ), 'fields' => array( 'ID' ) ) );
			foreach ( $staff as $st ) {
				CVD_Web_Push::notify_user(
					(int) $st->ID,
					0,
					'bajo_pedido_inquiry',
					'📦 Consulta por encargo · ' . $user->display_name,
					$entry['product'] . ( '' !== $entry['details'] ? ' — ' . mb_substr( $entry['details'], 0, 90, 'UTF-8' ) : '' ),
					home_url( '/ventas/' ),
					false,
					false
				);
			}
		}

		do_action( 'cvd_bajo_pedido_inquiry_created', $entry );

		$entry['created_rel'] = 'Ahora';
		return rest_ensure_response( array(
			'ok'       => true,
			'request'  => $entry,
			'requests' => self::user_bajo_pedido( $user->ID ),
		) );
	}

	/* =========================================================================
	 * 5. RASTREO EN VIVO PA'LLÁ PARA TARJETAS DE PEDIDOS
	 * ========================================================================= */

	public static function palla_live_for_order( WC_Order $order ): array {
		$pickup = 'pickup' === (string) $order->get_meta( '_cvd_fulfillment_type', true );
		if ( $pickup ) {
			return array(
				'show'      => false,
				'messenger' => '',
				'step'      => '',
				'eta'       => '',
				'live'      => false,
			);
		}

		$wc_status  = $order->get_status();
		$del_status = class_exists( 'CVD_Delivery' ) ? sanitize_key( (string) CVD_Delivery::status( $order ) ) : sanitize_key( (string) $order->get_meta( '_cvd_delivery_status', true ) );
		$cancelled  = in_array( $wc_status, array( 'cancelled', 'refunded', 'failed' ), true );
		$delivered  = 'completed' === $wc_status || in_array( $del_status, array( 'delivered', 'cash_returned', 'closed' ), true );

		$mid = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		$messenger = '';
		if ( $mid > 0 ) {
			$mu = get_userdata( $mid );
			$messenger = $mu ? $mu->display_name : '';
		}

		$paso_raw = (string) $order->get_meta( '_cvd_palla_paso', true );
		$paso_key = '';
		if ( '' !== $paso_raw ) {
			$dec = json_decode( $paso_raw, true );
			if ( is_array( $dec ) ) {
				$paso_key = sanitize_key( (string) ( $dec['paso'] ?? $dec['key'] ?? $dec['step'] ?? $dec['k'] ?? '' ) );
			} else {
				$paso_key = sanitize_key( $paso_raw );
			}
		}

		$en_tienda = '' !== (string) $order->get_meta( '_cvd_en_tienda_at', true );
		$llegue    = '' !== (string) $order->get_meta( '_cvd_palla_arrived_at', true );

		$map = array(
			'buscando'    => 'Buscando mensajero',
			'libre'       => 'Buscando mensajero',
			'aceptado'    => 'Mensajero asignado',
			'accepted'    => 'Mensajero asignado',
			'asignado'    => 'Mensajero asignado',
			'en_tienda'   => 'En tienda recogiendo',
			'recogiendo'  => 'En tienda recogiendo',
			'pickup'      => 'En tienda recogiendo',
			'recogio'     => 'En camino al cliente',
			'recogi'      => 'En camino al cliente',
			'en_camino'   => 'En camino al cliente',
			'route'       => 'En camino al cliente',
			'on_the_way'  => 'En camino al cliente',
			'picked_up'   => 'En camino al cliente',
			'handed_over' => 'En camino al cliente',
			'llegue'      => 'Llegó al cliente',
			'llegado'     => 'Llegó al cliente',
			'arrived'     => 'Llegó al cliente',
			'entregado'   => 'Entregado',
			'delivered'   => 'Entregado',
		);

		$step = '';
		if ( $delivered ) {
			$step = 'Entregado';
		} elseif ( '' !== $paso_key && isset( $map[ $paso_key ] ) ) {
			$step = $map[ $paso_key ];
		} elseif ( $llegue ) {
			$step = 'Llegó al cliente';
		} elseif ( in_array( $del_status, array( 'picked_up', 'handed_over', 'on_the_way' ), true ) ) {
			$step = 'En camino al cliente';
		} elseif ( $en_tienda ) {
			$step = 'En tienda recogiendo';
		} elseif ( $mid > 0 || 'accepted' === $del_status ) {
			$step = 'Mensajero asignado';
		} elseif ( ! $cancelled ) {
			$step = 'Buscando mensajero';
		}

		// ETA en hora de Cuba (America/Havana)
		$eta_raw = trim( (string) $order->get_meta( '_cvd_palla_eta_at', true ) );
		$eta_lbl = '';
		if ( '' !== $eta_raw && ! $delivered && ! $cancelled ) {
			$eta_ts = ctype_digit( $eta_raw ) ? (int) $eta_raw : strtotime( $eta_raw . ( str_contains( $eta_raw, 'Z' ) || str_contains( $eta_raw, '+' ) ? '' : ' UTC' ) );
			if ( $eta_ts && $eta_ts > time() - 3600 ) {
				$dt = ( new DateTimeImmutable( '@' . $eta_ts ) )->setTimezone( new DateTimeZone( 'America/Havana' ) );
				$eta_lbl = 'ETA ' . $dt->format( 'g:i' ) . ( (int) $dt->format( 'G' ) < 12 ? ' a. m.' : ' p. m.' );
			}
		}

		// Indicador «En vivo»
		$vivo_raw = $order->get_meta( '_cvd_palla_vivo', true );
		$live     = false;
		if ( ! $delivered && ! $cancelled && ! empty( $vivo_raw ) ) {
			if ( is_string( $vivo_raw ) && str_starts_with( trim( $vivo_raw ), '{' ) ) {
				$vdec = json_decode( $vivo_raw, true );
				$vt   = absint( $vdec['t'] ?? $vdec['updated_at'] ?? 0 );
				$live = $vt > 0 ? ( time() - $vt < 900 ) : true;
			} else {
				$live = '0' !== (string) $vivo_raw && 'false' !== strtolower( (string) $vivo_raw );
			}
		}

		return array(
			'show'      => ! $cancelled && ! $delivered && '' !== $step,
			'messenger' => $messenger,
			'step'      => $step,
			'eta'       => $eta_lbl,
			'live'      => $live,
		);
	}

	public static function rest_orders_live(): WP_REST_Response {
		$uid    = get_current_user_id();
		$orders = class_exists( 'CVD_Affiliates' ) ? CVD_Affiliates::orders_for_user( $uid, 30 ) : array();
		$out    = array();

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$wc_status  = $order->get_status();
			$op_status  = sanitize_key( (string) $order->get_meta( '_cvd_operation_status', true ) );
			$del_status = class_exists( 'CVD_Delivery' ) ? sanitize_key( (string) CVD_Delivery::status( $order ) ) : sanitize_key( (string) $order->get_meta( '_cvd_delivery_status', true ) );
			$pickup     = 'pickup' === (string) $order->get_meta( '_cvd_fulfillment_type', true );
			$cancelled  = in_array( $wc_status, array( 'cancelled', 'refunded', 'failed' ), true );
			$delivered  = 'completed' === $wc_status || in_array( $del_status, array( 'delivered', 'cash_returned', 'closed' ), true );
			$in_transit = ! $delivered && ( in_array( $del_status, array( 'picked_up', 'handed_over', 'on_the_way' ), true ) || ( $pickup && 'ready' === $op_status ) );
			$preparing  = ! $delivered && ! $in_transit && in_array( $op_status, array( 'preparing', 'packing', 'ready' ), true );

			$step_index   = 0;
			$status_label = 'Recibido';
			$pill_class   = '';
			if ( $cancelled ) {
				$status_label = 'Cancelado';
				$pill_class   = 'cv2-pill-err';
			} elseif ( $delivered ) {
				$step_index   = 3;
				$status_label = 'Entregado';
				$pill_class   = 'cv2-pill-ok';
			} elseif ( $in_transit ) {
				$step_index   = 2;
				$status_label = $pickup ? 'Listo para recoger' : 'En camino';
				$pill_class   = 'cv2-pill-accent';
			} elseif ( $preparing ) {
				$step_index   = 1;
				$status_label = 'Preparándose';
				$pill_class   = 'cv2-pill-warn';
			}

			$palla = self::palla_live_for_order( $order );
			$out[ (string) $order->get_id() ] = array(
				'status_label' => $status_label,
				'pill_class'   => $pill_class,
				'step_index'   => $step_index,
				'active'       => ! $delivered && ! $cancelled,
				'palla'        => $palla,
			);
		}

		$now_cu = ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/Havana' ) ) )->format( 'g:i a' );
		return rest_ensure_response( array(
			'orders'     => $out,
			'updated_at' => $now_cu,
		) );
	}
}
