<?php
/**
 * Inventario móvil de tienda para Zayri (y administradores).
 * Vista dedicada ?cvd_inventario=1 conectada en vivo a WooCommerce y wp_cvd_inventory_movements.
 * Nunca modifica precios USD.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Inventory_Zayri {
	public const CAP          = 'cvd_edit_catalog_content';
	public const QUERY_VAR    = 'cvd_inventario';
	public const REST_NS      = 'casa-viva/v1';
	public const REST_BASE    = '/inventario-zayri';
	public const DAILY_GOAL   = 30;

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'page' ), -10 );
	}

	public static function allowed(): bool {
		return is_user_logged_in() && ( current_user_can( self::CAP ) || current_user_can( 'manage_woocommerce' ) );
	}

	public static function url(): string {
		return add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
	}

	public static function gestora_url(): string {
		$page = get_page_by_path( 'area-gestoras' );
		return $page ? get_permalink( $page->ID ) : home_url( '/area-gestoras/' );
	}

	private static function cuba_now(): DateTimeImmutable {
		return new DateTimeImmutable( 'now', new DateTimeZone( 'America/Havana' ) );
	}

	private static function cuba_today(): string {
		return self::cuba_now()->format( 'Y-m-d' );
	}

	public static function routes(): void {
		register_rest_route(
			self::REST_NS,
			self::REST_BASE . '/list',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_list' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_BASE . '/lookup',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_lookup' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_BASE . '/stock',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_quick_stock' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_BASE . '/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
			)
		);
	}

	/**
	 * Devuelve los productos de tienda propia (o búsqueda global si $include_all es true).
	 * Excluye proveedores / bajo pedido (SKU MK-*, _cvd_market_item_id, categoría bajo-pedido).
	 */
	public static function query_own_products(): array {
		global $wpdb;

		$today       = self::cuba_today();
		$market_term = get_term_by( 'slug', 'bajo-pedido', 'product_cat' );
		$market_ttid = $market_term && ! is_wp_error( $market_term ) ? (int) $market_term->term_taxonomy_id : 0;

		$exclude_cat_sql = '';
		if ( $market_ttid > 0 ) {
			$exclude_cat_sql = $wpdb->prepare(
				" AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr
					WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d
				)",
				$market_ttid
			);
		}

		// Publicados de tienda propia + borradores que ya fueron tocados desde este inventario
		// (así al desactivar "Visible y disponible" el producto no desaparece de la lista).
		$sql = "
			SELECT
				p.ID,
				p.post_title,
				p.post_status,
				MAX(CASE WHEN pm.meta_key = '_sku' THEN pm.meta_value END) AS sku,
				MAX(CASE WHEN pm.meta_key = '_stock' THEN pm.meta_value END) AS stock,
				MAX(CASE WHEN pm.meta_key = '_manage_stock' THEN pm.meta_value END) AS manage_stock,
				MAX(CASE WHEN pm.meta_key = '_stock_status' THEN pm.meta_value END) AS stock_status,
				MAX(CASE WHEN pm.meta_key = '_thumbnail_id' THEN pm.meta_value END) AS thumb_id,
				MAX(CASE WHEN pm.meta_key = '_length' THEN pm.meta_value END) AS length_cm,
				MAX(CASE WHEN pm.meta_key = '_width' THEN pm.meta_value END) AS width_cm,
				MAX(CASE WHEN pm.meta_key = '_height' THEN pm.meta_value END) AS height_cm,
				MAX(CASE WHEN pm.meta_key = '_weight' THEN pm.meta_value END) AS weight_kg,
				MAX(CASE WHEN pm.meta_key = '_cvd_shipping_size' THEN pm.meta_value END) AS shipping_size,
				MAX(CASE WHEN pm.meta_key = '_cvd_inventory_note' THEN pm.meta_value END) AS inventory_note,
				MAX(CASE WHEN pm.meta_key = '_cvd_inventory_checked_at' THEN pm.meta_value END) AS checked_at,
				MAX(CASE WHEN pm.meta_key = '_cvd_inventory_code' THEN pm.meta_value END) AS inventory_code,
				MAX(CASE WHEN pm.meta_key = 'total_sales' THEN pm.meta_value END) AS total_sales
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} pm
				ON pm.post_id = p.ID
				AND pm.meta_key IN (
					'_sku','_stock','_manage_stock','_stock_status','_thumbnail_id',
					'_length','_width','_height','_weight','_cvd_shipping_size',
					'_cvd_inventory_note','_cvd_inventory_checked_at','_cvd_inventory_code','total_sales'
				)
			WHERE p.post_type = 'product'
				AND (
					p.post_status = 'publish'
					OR (
						p.post_status = 'draft'
						AND EXISTS (
							SELECT 1 FROM {$wpdb->postmeta} mc
							WHERE mc.post_id = p.ID AND mc.meta_key = '_cvd_inventory_checked_at' AND mc.meta_value != ''
						)
					)
				)
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} ms
					WHERE ms.post_id = p.ID AND ms.meta_key = '_sku' AND ms.meta_value LIKE 'MK-%'
				)
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} mm
					WHERE mm.post_id = p.ID AND mm.meta_key = '_cvd_market_item_id' AND mm.meta_value != ''
				)
				{$exclude_cat_sql}
			GROUP BY p.ID
			ORDER BY CAST(COALESCE(MAX(CASE WHEN pm.meta_key = 'total_sales' THEN pm.meta_value END), 0) AS UNSIGNED) DESC, p.ID DESC
		";

		$rows  = $wpdb->get_results( $sql, ARRAY_A );
		$items = array();

		foreach ( $rows as $r ) {
			$items[] = self::format_row( $r, $today );
		}

		return $items;
	}

	private static function format_row( array $r, string $today ): array {
		$id            = (int) $r['ID'];
		$thumb_id      = (int) ( $r['thumb_id'] ?? 0 );
		$img           = $thumb_id ? (string) wp_get_attachment_image_url( $thumb_id, 'woocommerce_thumbnail' ) : '';
		if ( '' === $img && $thumb_id ) {
			$img = (string) wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
		}
		$manage_stock  = 'yes' === (string) ( $r['manage_stock'] ?? '' );
		$stock_raw     = $r['stock'] ?? null;
		$stock         = ( null !== $stock_raw && '' !== $stock_raw ) ? (int) round( (float) $stock_raw ) : null;
		$stock_status  = (string) ( $r['stock_status'] ?? 'instock' );
		$post_status   = (string) ( $r['post_status'] ?? 'publish' );
		$visible       = ( 'publish' === $post_status && 'outofstock' !== $stock_status );
		$length        = trim( (string) ( $r['length_cm'] ?? '' ) );
		$width         = trim( (string) ( $r['width_cm'] ?? '' ) );
		$height        = trim( (string) ( $r['height_cm'] ?? '' ) );
		$weight        = trim( (string) ( $r['weight_kg'] ?? '' ) );
		$has_dims      = ( '' !== $length && (float) $length > 0 && '' !== $width && (float) $width > 0 && '' !== $height && (float) $height > 0 );
		$shipping_size = (string) ( $r['shipping_size'] ?? '' );
		if ( ! in_array( $shipping_size, array( 'estandar', 'grande', 'muy_grande' ), true ) ) {
			$shipping_size = 'estandar';
		}
		$checked_at    = trim( (string) ( $r['checked_at'] ?? '' ) );
		$checked_today = ( '' !== $checked_at && 0 === strpos( $checked_at, $today ) );
		$out_of_stock  = ( 'outofstock' === $stock_status ) || ( $manage_stock && null !== $stock && $stock <= 0 );
		$sku           = trim( (string) ( $r['sku'] ?? '' ) );

		return array(
			'id'             => $id,
			'name'           => html_entity_decode( (string) $r['post_title'], ENT_QUOTES, 'UTF-8' ),
			'sku'            => $sku,
			'inventory_code' => trim( (string) ( $r['inventory_code'] ?? '' ) ),
			'image'          => $img,
			'stock'          => $stock,
			'manage_stock'   => $manage_stock,
			'stock_status'   => $stock_status,
			'status'         => $post_status,
			'visible'        => $visible,
			'out_of_stock'   => $out_of_stock,
			'shipping_size'  => $shipping_size,
			'length'         => $length,
			'width'          => $width,
			'height'         => $height,
			'weight'         => $weight,
			'has_dims'       => $has_dims,
			'note'           => (string) ( $r['inventory_note'] ?? '' ),
			'checked_at'     => $checked_at,
			'checked_today'  => $checked_today,
			'total_sales'    => (int) ( $r['total_sales'] ?? 0 ),
			'is_own'         => true,
		);
	}

	private static function format_product( WC_Product $product ): array {
		$id            = $product->get_id();
		$today         = self::cuba_today();
		$thumb_id      = (int) $product->get_image_id();
		$img           = $thumb_id ? (string) wp_get_attachment_image_url( $thumb_id, 'woocommerce_thumbnail' ) : '';
		if ( '' === $img && $thumb_id ) {
			$img = (string) wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
		}
		$manage_stock  = $product->get_manage_stock();
		$stock_qty     = $product->get_stock_quantity();
		$stock         = null !== $stock_qty ? (int) round( (float) $stock_qty ) : null;
		$stock_status  = (string) $product->get_stock_status();
		$post_status   = (string) $product->get_status();
		$visible       = ( 'publish' === $post_status && 'outofstock' !== $stock_status );
		$length        = trim( (string) $product->get_length( 'edit' ) );
		$width         = trim( (string) $product->get_width( 'edit' ) );
		$height        = trim( (string) $product->get_height( 'edit' ) );
		$weight        = trim( (string) $product->get_weight( 'edit' ) );
		$has_dims      = ( '' !== $length && (float) $length > 0 && '' !== $width && (float) $width > 0 && '' !== $height && (float) $height > 0 );
		$shipping_size = (string) get_post_meta( $id, '_cvd_shipping_size', true );
		if ( ! in_array( $shipping_size, array( 'estandar', 'grande', 'muy_grande' ), true ) ) {
			$shipping_size = 'estandar';
		}
		$checked_at    = trim( (string) get_post_meta( $id, '_cvd_inventory_checked_at', true ) );
		$checked_today = ( '' !== $checked_at && 0 === strpos( $checked_at, $today ) );
		$out_of_stock  = ( 'outofstock' === $stock_status ) || ( $manage_stock && null !== $stock && $stock <= 0 );
		$sku           = trim( (string) $product->get_sku( 'edit' ) );
		$is_own        = ( 0 !== stripos( $sku, 'MK-' ) && '' === (string) get_post_meta( $id, '_cvd_market_item_id', true ) );

		return array(
			'id'             => $id,
			'name'           => html_entity_decode( (string) $product->get_name(), ENT_QUOTES, 'UTF-8' ),
			'sku'            => $sku,
			'inventory_code' => trim( (string) get_post_meta( $id, '_cvd_inventory_code', true ) ),
			'image'          => $img,
			'stock'          => $stock,
			'manage_stock'   => $manage_stock,
			'stock_status'   => $stock_status,
			'status'         => $post_status,
			'visible'        => $visible,
			'out_of_stock'   => $out_of_stock,
			'shipping_size'  => $shipping_size,
			'length'         => $length,
			'width'          => $width,
			'height'         => $height,
			'weight'         => $weight,
			'has_dims'       => $has_dims,
			'note'           => (string) get_post_meta( $id, '_cvd_inventory_note', true ),
			'checked_at'     => $checked_at,
			'checked_today'  => $checked_today,
			'total_sales'    => (int) $product->get_total_sales(),
			'is_own'         => $is_own,
		);
	}

	private static function record_movement( int $product_id, float $before, float $after, string $reason, array $meta = array() ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'cvd_inventory_movements';
		$wpdb->insert(
			$table,
			array(
				'movement_uuid'  => 'zayri-' . wp_generate_uuid4(),
				'product_id'     => $product_id,
				'variation_id'   => 0,
				'movement_type'  => 'count',
				'quantity_delta' => $after - $before,
				'stock_before'   => $before,
				'stock_after'    => $after,
				'reason'         => mb_substr( $reason, 0, 250 ),
				'reference_type' => 'zayri_inventory',
				'reference_id'   => 0,
				'actor_user_id'  => get_current_user_id(),
				'created_at'     => self::cuba_now()->format( 'Y-m-d H:i:s' ),
				'metadata'       => wp_json_encode( array_merge( array( 'source' => 'inventario_zayri' ), $meta ) ),
			),
			array( '%s', '%d', '%d', '%s', '%f', '%f', '%f', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
	}

	public static function rest_list( WP_REST_Request $request ) {
		$items = self::query_own_products();
		$q     = trim( (string) $request->get_param( 'q' ) );

		$checked_today = 0;
		$no_dims       = 0;
		$out_of_stock  = 0;
		$top_count     = 0;

		foreach ( $items as $it ) {
			if ( $it['checked_today'] ) {
				++$checked_today;
			}
			if ( ! $it['has_dims'] ) {
				++$no_dims;
			}
			if ( $it['out_of_stock'] ) {
				++$out_of_stock;
			}
			if ( $it['total_sales'] > 0 ) {
				++$top_count;
			}
		}

		$total_own  = count( $items );
		$daily_goal = min( self::DAILY_GOAL, max( 1, $total_own ) );
		if ( $checked_today > $daily_goal ) {
			$daily_goal = $total_own;
		}

		if ( '' !== $q ) {
			$ql    = mb_strtolower( $q );
			$items = array_values(
				array_filter(
					$items,
					static function ( array $it ) use ( $ql ): bool {
						return false !== mb_stripos( $it['name'], $ql )
							|| false !== mb_stripos( $it['sku'], $ql )
							|| false !== mb_stripos( $it['inventory_code'], $ql )
							|| (string) $it['id'] === $ql;
					}
				)
			);
		}

		$user = wp_get_current_user();
		return rest_ensure_response(
			array(
				'items'      => $items,
				'counts'     => array(
					'own'           => $total_own,
					'top'           => min( 40, max( $top_count, min( 25, $total_own ) ) ),
					'no_dims'       => $no_dims,
					'out_of_stock'  => $out_of_stock,
					'checked_today' => $checked_today,
					'daily_goal'    => $daily_goal,
				),
				'today_cuba' => self::cuba_today(),
				'user'       => array(
					'id'   => (int) $user->ID,
					'name' => $user->display_name ?: $user->user_login,
				),
			)
		);
	}

	public static function rest_lookup( WP_REST_Request $request ) {
		global $wpdb;
		$raw = trim( (string) $request->get_param( 'code' ) );
		if ( '' === $raw ) {
			return new WP_Error( 'empty_code', 'Escanea o escribe un código SKU o ID.', array( 'status' => 422 ) );
		}

		// Acepta URLs con ?qr=123 o ID:123 o CV-123 o SKU directo.
		$code = $raw;
		if ( preg_match( '/[?&](?:qr|product_id|id)=(d+)/i', $raw, $m ) ) {
			$code = $m[1];
		} elseif ( preg_match( '/^ID[:#-]?(d+)$/i', $raw, $m ) ) {
			$code = $m[1];
		}

		$product_id = 0;
		if ( ctype_digit( $code ) ) {
			$p = wc_get_product( (int) $code );
			if ( $p && ! $p->is_type( 'variation' ) ) {
				$product_id = $p->get_id();
			}
		}

		if ( ! $product_id ) {
			$product_id = (int) wc_get_product_id_by_sku( $code );
		}

		if ( ! $product_id ) {
			$product_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta}
					 WHERE meta_key IN ('_sku','_cvd_inventory_code')
					   AND LOWER(meta_value) = LOWER(%s)
					 LIMIT 1",
					$code
				)
			);
		}

		if ( ! $product_id ) {
			$like       = '%' . $wpdb->esc_like( $code ) . '%';
			$product_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p
					 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ('_sku','_cvd_inventory_code')
					 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft')
					   AND (m.meta_value LIKE %s OR p.post_title LIKE %s)
					 ORDER BY (m.meta_value LIKE %s) DESC, p.ID DESC
					 LIMIT 1",
					$like,
					$like,
					$like
				)
			);
		}

		if ( ! $product_id ) {
			return new WP_Error( 'not_found', 'No encontramos ningún producto con «' . $raw . '».', array( 'status' => 404 ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'not_found', 'Producto no disponible.', array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'product' => self::format_product( $product ) ) );
	}

	public static function rest_quick_stock( WP_REST_Request $request ) {
		global $wpdb;
		$product_id = absint( $request->get_param( 'id' ) );
		$new_stock  = $request->get_param( 'stock' );
		if ( ! $product_id || null === $new_stock || ! is_numeric( $new_stock ) ) {
			return new WP_Error( 'bad_params', 'Producto o stock inválido.', array( 'status' => 422 ) );
		}
		$new_stock = max( 0, (int) round( (float) $new_stock ) );

		$lock_name = 'cvd-stock-' . $product_id;
		$locked    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
		if ( 1 !== $locked ) {
			return new WP_Error( 'busy', 'Producto en actualización, intenta de nuevo.', array( 'status' => 409 ) );
		}

		try {
			$product = wc_get_product( $product_id );
			if ( ! $product || 'product' !== get_post_type( $product_id ) ) {
				return new WP_Error( 'not_found', 'Producto no encontrado.', array( 'status' => 404 ) );
			}

			$before = (float) ( $product->get_stock_quantity() ?? 0 );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $new_stock );
			$product->set_stock_status( $new_stock > 0 ? 'instock' : 'outofstock' );
			$product->save();

			$now = self::cuba_now()->format( 'Y-m-d H:i:s' );
			update_post_meta( $product_id, '_cvd_inventory_checked_at', $now );
			update_post_meta( $product_id, '_cvd_inventory_checked_by', get_current_user_id() );

			self::record_movement(
				$product_id,
				$before,
				(float) $new_stock,
				'Conteo rápido desde Inventario de tienda',
				array( 'mode' => 'quick_stepper' )
			);

			wc_delete_product_transients( $product_id );
			$fresh = wc_get_product( $product_id );

			return rest_ensure_response(
				array(
					'ok'      => true,
					'product' => self::format_product( $fresh ),
				)
			);
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	public static function rest_save( WP_REST_Request $request ) {
		global $wpdb;
		$product_id = absint( $request->get_param( 'id' ) );
		if ( ! $product_id ) {
			return new WP_Error( 'bad_id', 'Falta el ID del producto.', array( 'status' => 422 ) );
		}

		$lock_name = 'cvd-stock-' . $product_id;
		$locked    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
		if ( 1 !== $locked ) {
			return new WP_Error( 'busy', 'Producto en actualización, intenta de nuevo.', array( 'status' => 409 ) );
		}

		try {
			$product = wc_get_product( $product_id );
			if ( ! $product || 'product' !== get_post_type( $product_id ) ) {
				return new WP_Error( 'not_found', 'Producto no encontrado.', array( 'status' => 404 ) );
			}

			$before        = (float) ( $product->get_stock_quantity() ?? 0 );
			$stock_param   = $request->get_param( 'stock' );
			$has_new_stock = ( null !== $stock_param && '' !== (string) $stock_param && is_numeric( $stock_param ) );
			$new_stock     = $has_new_stock ? max( 0, (int) round( (float) $stock_param ) ) : (int) round( $before );

			if ( $has_new_stock ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( $new_stock );
			}

			$visible = $request->get_param( 'visible' );
			if ( null !== $visible ) {
				$is_visible = rest_sanitize_boolean( $visible );
				$product->set_status( $is_visible ? 'publish' : 'draft' );
				$product->set_stock_status( ( $is_visible && $new_stock > 0 ) ? 'instock' : 'outofstock' );
			} elseif ( $has_new_stock ) {
				$product->set_stock_status( $new_stock > 0 ? 'instock' : 'outofstock' );
			}

			// Medidas y peso (nunca tocar precios USD).
			$clean_num = static function ( $val ): string {
				if ( null === $val ) {
					return '';
				}
				$s = trim( str_replace( ',', '.', (string) $val ) );
				if ( '' === $s || ! is_numeric( $s ) || (float) $s <= 0 ) {
					return '';
				}
				return rtrim( rtrim( number_format( (float) $s, 2, '.', '' ), '0' ), '.' );
			};

			if ( $request->has_param( 'length' ) ) {
				$product->set_length( $clean_num( $request->get_param( 'length' ) ) );
			}
			if ( $request->has_param( 'width' ) ) {
				$product->set_width( $clean_num( $request->get_param( 'width' ) ) );
			}
			if ( $request->has_param( 'height' ) ) {
				$product->set_height( $clean_num( $request->get_param( 'height' ) ) );
			}
			if ( $request->has_param( 'weight' ) ) {
				$product->set_weight( $clean_num( $request->get_param( 'weight' ) ) );
			}

			$product->save();

			$shipping_size = sanitize_key( (string) $request->get_param( 'shipping_size' ) );
			if ( in_array( $shipping_size, array( 'estandar', 'grande', 'muy_grande' ), true ) ) {
				update_post_meta( $product_id, '_cvd_shipping_size', $shipping_size );
			}

			$note = '';
			if ( $request->has_param( 'note' ) ) {
				$note = sanitize_text_field( mb_substr( (string) $request->get_param( 'note' ), 0, 240 ) );
				if ( '' !== $note ) {
					update_post_meta( $product_id, '_cvd_inventory_note', $note );
				} else {
					delete_post_meta( $product_id, '_cvd_inventory_note' );
				}
			}

			$now = self::cuba_now()->format( 'Y-m-d H:i:s' );
			update_post_meta( $product_id, '_cvd_inventory_checked_at', $now );
			update_post_meta( $product_id, '_cvd_inventory_checked_by', get_current_user_id() );

			if ( $has_new_stock ) {
				$reason = 'Conteo físico en tienda' . ( '' !== $note ? ' · ' . $note : '' );
				self::record_movement(
					$product_id,
					$before,
					(float) $new_stock,
					$reason,
					array(
						'mode'          => 'ficha',
						'shipping_size' => $shipping_size,
						'visible'       => $product->get_status(),
					)
				);
			}

			wc_delete_product_transients( $product_id );
			$fresh = wc_get_product( $product_id );

			return rest_ensure_response(
				array(
					'ok'      => true,
					'product' => self::format_product( $fresh ),
				)
			);
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	public static function page(): void {
		if ( '1' !== (string) ( $_GET[ self::QUERY_VAR ] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! self::allowed() ) {
			wp_die( 'Tu cuenta no tiene acceso al inventario de tienda.', 'Casa Viva', array( 'response' => 403 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		$user        = wp_get_current_user();
		$first_name  = trim( explode( ' ', (string) ( $user->display_name ?: $user->user_login ) )[0] );
		$logo_url    = CVD_URL . 'assets/logo-casa-viva-oscuro.svg';
		$css_file    = CVD_DIR . 'assets/inventario-zayri.css';
		$js_file     = CVD_DIR . 'assets/inventario-zayri.js';
		$css_ver     = file_exists( $css_file ) ? (string) filemtime( $css_file ) : '1';
		$js_ver      = file_exists( $js_file ) ? (string) filemtime( $js_file ) : '1';
		$gestora_url = self::gestora_url();

		$config = array(
			'apiBase'    => esc_url_raw( rest_url( self::REST_NS . self::REST_BASE ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'userName'   => $first_name,
			'gestoraUrl' => $gestora_url,
			'logoUrl'    => $logo_url,
			'dailyGoal'  => self::DAILY_GOAL,
		);
		?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#FFFFFF">
<title>Inventario · Casa Viva</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( CVD_URL . 'assets/inventario-zayri.css?ver=' . $css_ver ); ?>">
</head>
<body class="cvz-body">
<div class="cvz-app" id="cvz-app">

	<!-- ==================== PANTALLA 1: LISTA ==================== -->
	<section class="cvz-screen is-active" id="cvz-screen-list" aria-label="Inventario de tienda">
		<header class="cvz-header">
			<div class="cvz-header-left">
				<div class="cvz-title-row">
					<a class="cvz-back-chip" href="<?php echo esc_url( $gestora_url ); ?>" aria-label="Volver al Área de Gestoras" title="Área de Gestoras">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
					</a>
					<h1 class="cvz-h1">Inventario</h1>
				</div>
				<p class="cvz-subtitle"><?php echo esc_html( $first_name ); ?> · Tienda Casa Viva</p>
			</div>
			<img class="cvz-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="Casa Viva">
		</header>

		<div class="cvz-toolbar">
			<label class="cvz-search-wrap" aria-label="Buscar producto">
				<svg class="cvz-search-ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
				<input id="cvz-search" class="cvz-search-input" type="search" placeholder="Buscar" autocomplete="off" enterkeyhint="search">
				<button type="button" id="cvz-search-clear" class="cvz-search-clear" hidden aria-label="Limpiar búsqueda">×</button>
			</label>
			<button type="button" id="cvz-btn-scan" class="cvz-btn-petrol">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><path d="M8 12h8"/></svg>
				<span>Escanear QR</span>
			</button>
		</div>

		<div class="cvz-filters" role="tablist" aria-label="Filtros de inventario">
			<div class="cvz-filter-row">
				<button type="button" class="cvz-chip is-active" data-filter="own">Tienda propia <span id="cvz-count-own"></span></button>
				<button type="button" class="cvz-chip" data-filter="top">Top rotación</button>
			</div>
			<div class="cvz-filter-row">
				<button type="button" class="cvz-chip" data-filter="no_dims">Sin dimensiones</button>
				<button type="button" class="cvz-chip" data-filter="out_of_stock">Agotados</button>
			</div>
		</div>

		<div class="cvz-progress-wrap">
			<div class="cvz-progress-meta">
				<span><b id="cvz-prog-done">0 de 30</b> <span class="cvz-muted">revisados hoy</span></span>
				<span class="cvz-muted" id="cvz-prog-left">Quedan 30</span>
			</div>
			<div class="cvz-progress-track">
				<div class="cvz-progress-bar" id="cvz-prog-bar" style="width:0%"></div>
			</div>
		</div>

		<div class="cvz-list" id="cvz-list" aria-live="polite">
			<div class="cvz-loading">Cargando productos de tienda…</div>
		</div>
	</section>

	<!-- ==================== PANTALLA 2: FICHA RÁPIDA ==================== -->
	<section class="cvz-screen" id="cvz-screen-detail" aria-label="Ficha de producto" hidden>
		<header class="cvz-detail-topbar">
			<button type="button" class="cvz-back-btn" id="cvz-detail-back">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
				<span>Ficha</span>
			</button>
			<div class="cvz-detail-top-right">
				<span class="cvz-detail-prog" id="cvz-detail-prog">0 de 30 hoy</span>
				<img class="cvz-logo-sm" src="<?php echo esc_url( $logo_url ); ?>" alt="Casa Viva">
			</div>
		</header>

		<div class="cvz-detail-body">
			<div class="cvz-hero-prod">
				<div class="cvz-hero-thumb" id="cvz-f-thumb"></div>
				<div class="cvz-hero-info">
					<div class="cvz-hero-sku" id="cvz-f-sku">Sin SKU · Tienda propia</div>
					<h2 class="cvz-hero-title" id="cvz-f-title">Producto</h2>
					<div class="cvz-hero-sub" id="cvz-f-sub">Sin medidas aún</div>
				</div>
			</div>

			<div class="cvz-card">
				<div class="cvz-card-head">
					<span class="cvz-card-label">Stock físico</span>
					<span class="cvz-card-hint">Contado en tienda</span>
				</div>
				<div class="cvz-big-stepper">
					<button type="button" class="cvz-round-btn" id="cvz-f-minus" aria-label="Restar 1">−</button>
					<input type="number" inputmode="numeric" min="0" step="1" class="cvz-big-num" id="cvz-f-stock" aria-label="Cantidad en stock">
					<button type="button" class="cvz-round-btn" id="cvz-f-plus" aria-label="Sumar 1">+</button>
				</div>
			</div>

			<div class="cvz-card cvz-switch-card">
				<div>
					<div class="cvz-card-label">Visible y disponible</div>
					<div class="cvz-card-hint">Web · CORE · Pa'llá</div>
				</div>
				<label class="cvz-switch" aria-label="Visible y disponible">
					<input type="checkbox" id="cvz-f-visible">
					<span class="cvz-slider"></span>
				</label>
			</div>

			<div class="cvz-card">
				<div class="cvz-card-label" style="margin-bottom:10px">Tamaño para mensajería</div>
				<div class="cvz-segmented" id="cvz-f-size" role="radiogroup" aria-label="Tamaño para mensajería">
					<button type="button" class="cvz-seg-btn is-active" data-size="estandar">Estándar</button>
					<button type="button" class="cvz-seg-btn" data-size="grande">Grande</button>
					<button type="button" class="cvz-seg-btn" data-size="muy_grande">Muy grande</button>
				</div>

				<div class="cvz-dims-grid">
					<label class="cvz-dim-field">
						<span>Largo cm</span>
						<input type="number" inputmode="decimal" step="0.1" min="0" id="cvz-f-length" placeholder="—">
					</label>
					<label class="cvz-dim-field">
						<span>Ancho cm</span>
						<input type="number" inputmode="decimal" step="0.1" min="0" id="cvz-f-width" placeholder="—">
					</label>
					<label class="cvz-dim-field">
						<span>Alto cm</span>
						<input type="number" inputmode="decimal" step="0.1" min="0" id="cvz-f-height" placeholder="—">
					</label>
					<label class="cvz-dim-field">
						<span>Peso kg</span>
						<input type="number" inputmode="decimal" step="0.01" min="0" id="cvz-f-weight" placeholder="—">
					</label>
				</div>

				<input type="text" class="cvz-note-input" id="cvz-f-note" maxlength="240" placeholder="Nota corta (opcional)">
			</div>
		</div>

		<footer class="cvz-detail-footer">
			<button type="button" class="cvz-btn-soft" id="cvz-f-print">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
				<span>Imprimir etiqueta QR</span>
			</button>
			<button type="button" class="cvz-btn-petrol cvz-btn-save" id="cvz-f-save">Guardar y siguiente</button>
		</footer>
	</section>

</div>

<!-- ==================== MODAL ESCANEAR QR ==================== -->
<div class="cvz-modal" id="cvz-scan-modal" hidden role="dialog" aria-modal="true" aria-label="Escanear código QR">
	<div class="cvz-modal-sheet">
		<div class="cvz-modal-head">
			<h2 class="cvz-modal-title">Escanear QR</h2>
			<button type="button" class="cvz-modal-close" id="cvz-scan-close" aria-label="Cerrar">×</button>
		</div>
		<div class="cvz-cam-box" id="cvz-cam-box">
			<video id="cvz-cam-video" playsinline muted autoplay></video>
			<div class="cvz-cam-frame"></div>
		</div>
		<p class="cvz-cam-status" id="cvz-cam-status">Apunta la cámara del móvil al código QR de la etiqueta.</p>
		<form class="cvz-manual-form" id="cvz-manual-form">
			<input type="text" id="cvz-manual-code" class="cvz-note-input" placeholder="O escribe SKU o ID (ej. nx-239)" autocomplete="off">
			<button type="submit" class="cvz-btn-petrol">Buscar</button>
		</form>
	</div>
</div>

<!-- ==================== MODAL ETIQUETA QR IMPRIMIBLE ==================== -->
<div class="cvz-modal" id="cvz-qr-modal" hidden role="dialog" aria-modal="true" aria-label="Etiqueta QR">
	<div class="cvz-modal-sheet">
		<div class="cvz-modal-head no-print">
			<h2 class="cvz-modal-title">Etiqueta QR</h2>
			<button type="button" class="cvz-modal-close" id="cvz-qr-close" aria-label="Cerrar">×</button>
		</div>
		<div class="cvz-label-card" id="cvz-label-print">
			<div class="cvz-label-brand">CASA VIVA · TIENDA</div>
			<div class="cvz-label-qr" id="cvz-qr-svg"></div>
			<div class="cvz-label-sku" id="cvz-qr-sku"></div>
			<div class="cvz-label-name" id="cvz-qr-name"></div>
			<div class="cvz-label-meta" id="cvz-qr-meta"></div>
		</div>
		<div class="cvz-modal-actions no-print">
			<button type="button" class="cvz-btn-petrol cvz-btn-full" id="cvz-qr-do-print">Imprimir etiqueta</button>
		</div>
	</div>
</div>

<div class="cvz-toast" id="cvz-toast" hidden role="status" aria-live="polite"></div>

<script>window.cvzConfig = <?php echo wp_json_encode( $config ); ?>;</script>
<script src="<?php echo esc_url( CVD_URL . 'assets/inventario-zayri.js?ver=' . $js_ver ); ?>"></script>
</body>
</html>
<?php
		exit;
	}
}
