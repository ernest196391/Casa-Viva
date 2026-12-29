<?php

defined( 'ABSPATH' ) || exit;

/**
 * Módulo de Inventario para Zayri (y administradores) dentro del Área de Gestoras v2.
 * Acceso restringido a usuarios con cvd_edit_catalog_content o manage_options.
 * Conectado en tiempo real a WooCommerce y wp_cvd_inventory_movements.
 * Precios: Zayri (usuaria 207) y los administradores pueden poner y modificar el precio USD
 * directamente (27-dic-2026, pedido de Ernesto). Sin precio, el producto sigue en borrador.
 */
final class CVD_Gestora_Inventario {
	public const DAILY_GOAL = 30;

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function can_access( ?WP_User $user = null ): bool {
		$u = $user ?: wp_get_current_user();
		if ( ! $u || ! $u->exists() ) {
			return false;
		}
		return user_can( $u, 'cvd_edit_catalog_content' ) || user_can( $u, 'manage_options' );
	}

	public static function can_access_rest(): bool {
		return is_user_logged_in() && self::can_access();
	}

	/** Usuaria de Zayri (zayri, editora de catálogo). */
	public const PRICE_EDITOR_USER_ID = 207;

	/**
	 * Quién puede poner o modificar precios desde Inventario: solo Zayri y los administradores.
	 * El resto de gestoras no entra a Inventario y, aunque entrara, no podría tocar precios.
	 */
	public static function can_manage_prices( ?WP_User $user = null ): bool {
		$u = $user ?: wp_get_current_user();
		if ( ! $u || ! $u->exists() || ! self::can_access( $u ) ) {
			return false;
		}
		return self::PRICE_EDITOR_USER_ID === (int) $u->ID || user_can( $u, 'manage_options' );
	}

	/** Permiso REST para cambiar fotos: mismo criterio que precios (Zayri 207 o administradores). */
	public static function can_manage_prices_rest(): bool {
		return is_user_logged_in() && self::can_manage_prices();
	}

	/**
	 * Normaliza un precio escrito a mano. Devuelve null si no vino, '' si vino vacío,
	 * el precio formateado, o WP_Error si no es válido.
	 *
	 * @return string|null|WP_Error
	 */
	private static function normalize_price_input( $raw ) {
		if ( null === $raw ) {
			return null;
		}
		$s = trim( (string) $raw );
		if ( '' === $s ) {
			return '';
		}
		$s = str_ireplace( array( 'usd', 'us$', '$', ' ' ), '', $s );
		if ( 1 === substr_count( $s, ',' ) && 0 === substr_count( $s, '.' ) ) {
			$s = str_replace( ',', '.', $s );
		} else {
			$s = str_replace( ',', '', $s );
		}
		if ( ! is_numeric( $s ) || (float) $s <= 0 || (float) $s > 100000 ) {
			return new WP_Error( 'cvd_inv_price_bad', 'Escribe un precio válido en USD (mayor que 0).', array( 'status' => 400 ) );
		}
		return wc_format_decimal( (float) $s, wc_get_price_decimals() );
	}

	private static function set_regular_price_on( WC_Product $product, string $price ): void {
		$product->set_regular_price( $price );
		$sale = trim( (string) $product->get_sale_price( 'edit' ) );
		if ( '' !== $sale && (float) $sale >= (float) $price ) {
			// Si la oferta quedaría igual o por encima del nuevo precio, se quita para que valga el precio puesto.
			$product->set_sale_price( '' );
		}
		$product->save();
	}

	/** Pone el precio regular (en todas las variaciones si es variable). */
	private static function apply_price_to_product( int $product_id, string $price ): void {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $cid ) {
				$v = wc_get_product( $cid );
				if ( $v instanceof WC_Product_Variation ) {
					self::set_regular_price_on( $v, $price );
				}
			}
			WC_Product_Variable::sync( $product_id );
			return;
		}
		self::set_regular_price_on( $product, $price );
	}

	/**
	 * Pone precios por variación. Devuelve WP_Error si algún precio no es válido.
	 *
	 * @return true|WP_Error
	 */
	private static function apply_variation_prices( int $product_id, array $items ) {
		$pending = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$vid = absint( $item['id'] ?? 0 );
			if ( $vid <= 0 || ! array_key_exists( 'price', $item ) ) {
				continue;
			}
			$parsed = self::normalize_price_input( $item['price'] );
			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}
			if ( null === $parsed || '' === $parsed ) {
				continue;
			}
			$v = wc_get_product( $vid );
			if ( ! $v instanceof WC_Product_Variation || (int) $v->get_parent_id() !== $product_id ) {
				continue;
			}
			$pending[ $vid ] = $parsed;
		}
		foreach ( $pending as $vid => $price ) {
			self::set_regular_price_on( wc_get_product( $vid ), $price );
		}
		if ( $pending ) {
			WC_Product_Variable::sync( $product_id );
		}
		return true;
	}

	public static function routes(): void {
		register_rest_route(
			'casa-viva/v1',
			'/inventario/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_products' ),
				'permission_callback' => array( __CLASS__, 'can_access_rest' ),
			)
		);

		register_rest_route(
			'casa-viva/v1',
			'/inventario/quick-stock',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_quick_stock' ),
				'permission_callback' => array( __CLASS__, 'can_access_rest' ),
			)
		);

		register_rest_route(
			'casa-viva/v1',
			'/inventario/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save' ),
				'permission_callback' => array( __CLASS__, 'can_access_rest' ),
			)
		);

		register_rest_route(
			'casa-viva/v1',
			'/inventario/lookup',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_lookup' ),
				'permission_callback' => array( __CLASS__, 'can_access_rest' ),
			)
		);

		register_rest_route(
			'casa-viva/v1',
			'/inventario/create',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_create' ),
				'permission_callback' => array( __CLASS__, 'can_access_rest' ),
			)
		);

		// 27-dic (Zayri: «Necesito poder cambiar la foto a todos los productos»): cambiar la foto principal desde la ficha.
		register_rest_route(
			'casa-viva/v1',
			'/inventario/photo',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_photo' ),
				'permission_callback' => array( __CLASS__, 'can_manage_prices_rest' ),
			)
		);

		register_rest_route(
			'casa-viva/v1',
			'/inventario/add-variation',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_add_variation' ),
				'permission_callback' => array( __CLASS__, 'can_access_rest' ),
			)
		);
	}

	private static function havana_tz(): DateTimeZone {
		return new DateTimeZone( 'America/Havana' );
	}

	private static function today_havana(): string {
		return ( new DateTimeImmutable( 'now', self::havana_tz() ) )->format( 'Y-m-d' );
	}

	private static function today_utc_start(): string {
		$start = new DateTimeImmutable( self::today_havana() . ' 00:00:00', self::havana_tz() );
		return $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	private static function is_bajo_pedido( int $product_id, string $sku = '' ): bool {
		if ( class_exists( 'CVD_Departments' ) && method_exists( 'CVD_Departments', 'is_bajo_pedido_id' ) ) {
			return (bool) CVD_Departments::is_bajo_pedido_id( $product_id );
		}
		if ( '' !== $sku && 0 === stripos( $sku, 'MK-' ) ) {
			return true;
		}
		return '' !== (string) get_post_meta( $product_id, '_cvd_market_item_id', true );
	}

	private static function sanitize_shipping_size( string $size ): string {
		$size = sanitize_key( $size );
		if ( in_array( $size, array( 'pequeno', 'mediano', 'standard' ), true ) ) {
			return 'estandar';
		}
		return in_array( $size, array( 'estandar', 'grande', 'muy_grande' ), true ) ? $size : 'estandar';
	}

	/**
	 * Comprueba si un producto tiene precio configurado (sin exponer el valor).
	 */
	private static function product_has_price( WC_Product $product ): bool {
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $cid ) {
				$v = wc_get_product( $cid );
				if ( $v instanceof WC_Product_Variation ) {
					$rp = trim( (string) $v->get_regular_price( 'edit' ) );
					$sp = trim( (string) $v->get_sale_price( 'edit' ) );
					if ( ( '' !== $rp && (float) $rp > 0 ) || ( '' !== $sp && (float) $sp > 0 ) ) {
						return true;
					}
				}
			}
			return false;
		}
		$rp = trim( (string) $product->get_regular_price( 'edit' ) );
		$sp = trim( (string) $product->get_sale_price( 'edit' ) );
		return ( '' !== $rp && (float) $rp > 0 ) || ( '' !== $sp && (float) $sp > 0 );
	}

	/**
	 * Obtiene mapa de unidades reservadas en pedidos activos abiertos (HPOS).
	 * Distingue entre pedidos que ya descontaron _stock (order_stock_reduced = 1, ej. wc-on-hold/wc-processing)
	 * y pedidos pendientes que aún no descontaron (order_stock_reduced = 0, ej. wc-pending).
	 *
	 * @return array{by_product: array<int, array>, by_variation: array<int, array>}
	 */
	private static function get_active_reservations_map(): array {
		global $wpdb;

		$orders_table = $wpdb->prefix . 'wc_orders';
		$op_table     = $wpdb->prefix . 'wc_order_operational_data';
		$items_table  = $wpdb->prefix . 'woocommerce_order_items';
		$imeta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';

		$by_product   = array();
		$by_variation = array();

		$sql = "
			SELECT
				o.id AS order_id,
				o.status AS order_status,
				COALESCE(op.order_stock_reduced, 0) AS stock_reduced,
				CAST(COALESCE(im_pid.meta_value, '0') AS UNSIGNED) AS product_id,
				CAST(COALESCE(im_vid.meta_value, '0') AS UNSIGNED) AS variation_id,
				CAST(COALESCE(im_qty.meta_value, '0') AS SIGNED) AS qty
			FROM {$orders_table} o
			LEFT JOIN {$op_table} op ON op.order_id = o.id
			INNER JOIN {$items_table} oi ON oi.order_id = o.id AND oi.order_item_type = 'line_item'
			LEFT JOIN {$imeta_table} im_pid ON im_pid.order_item_id = oi.order_item_id AND im_pid.meta_key = '_product_id'
			LEFT JOIN {$imeta_table} im_vid ON im_vid.order_item_id = oi.order_item_id AND im_vid.meta_key = '_variation_id'
			LEFT JOIN {$imeta_table} im_qty ON im_qty.order_item_id = oi.order_item_id AND im_qty.meta_key = '_qty'
			WHERE o.type = 'shop_order'
			  AND o.status NOT IN ('wc-completed','wc-cancelled','wc-refunded','wc-failed','trash','wc-checkout-draft','auto-draft')
			ORDER BY o.id DESC
		";

		$rows = $wpdb->get_results( $sql );
		if ( ! is_array( $rows ) ) {
			return array( 'by_product' => $by_product, 'by_variation' => $by_variation );
		}

		$add_entry = static function ( array &$bucket, int $key, int $order_id, int $qty, bool $reduced, string $status ): void {
			if ( ! isset( $bucket[ $key ] ) ) {
				$bucket[ $key ] = array(
					'reduced_qty' => 0,
					'pending_qty' => 0,
					'total_qty'   => 0,
					'orders'      => array(),
				);
			}
			if ( $reduced ) {
				$bucket[ $key ]['reduced_qty'] += $qty;
			} else {
				$bucket[ $key ]['pending_qty'] += $qty;
			}
			$bucket[ $key ]['total_qty'] += $qty;
			if ( ! isset( $bucket[ $key ]['orders'][ $order_id ] ) ) {
				$bucket[ $key ]['orders'][ $order_id ] = array(
					'id'      => $order_id,
					'qty'     => $qty,
					'status'  => $status,
					'reduced' => $reduced,
				);
			} else {
				$bucket[ $key ]['orders'][ $order_id ]['qty'] += $qty;
			}
		};

		foreach ( $rows as $row ) {
			$pid = (int) $row->product_id;
			$vid = (int) $row->variation_id;
			$qty = max( 0, (int) $row->qty );
			$oid = (int) $row->order_id;
			if ( $pid <= 0 || $qty <= 0 ) {
				continue;
			}
			$reduced = ( (int) $row->stock_reduced ) === 1;
			$status  = (string) $row->order_status;

			$add_entry( $by_product, $pid, $oid, $qty, $reduced, $status );
			if ( $vid > 0 ) {
				$add_entry( $by_variation, $vid, $oid, $qty, $reduced, $status );
			}
		}

		foreach ( $by_product as $k => $v ) {
			$by_product[ $k ]['orders'] = array_values( $v['orders'] );
		}
		foreach ( $by_variation as $k => $v ) {
			$by_variation[ $k ]['orders'] = array_values( $v['orders'] );
		}

		return array(
			'by_product'   => $by_product,
			'by_variation' => $by_variation,
		);
	}

	private static function empty_res(): array {
		return array(
			'reduced_qty' => 0,
			'pending_qty' => 0,
			'total_qty'   => 0,
			'orders'      => array(),
		);
	}

	/**
	 * Extrae medidas y peso reconocibles desde la descripción/resumen de WooCommerce.
	 */
	private static function extract_dims_from_text( string $text ): ?array {
		$plain = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$plain = preg_replace( '/\s+/u', ' ', trim( $plain ) );
		if ( '' === $plain ) {
			return null;
		}

		$length  = '';
		$width   = '';
		$height  = '';
		$weight  = '';
		$snippet = array();

		$to_cm = static function ( string $val, string $unit ): string {
			$n = (float) str_replace( ',', '.', $val );
			if ( $n <= 0 ) { return ''; }
			$u = strtolower( trim( $unit ) );
			if ( 'mm' === $u ) {
				$n = $n / 10.0;
			} elseif ( 'm' === $u || 'mt' === $u || 'mts' === $u ) {
				$n = $n * 100.0;
			} elseif ( in_array( $u, array( 'in', 'pulg', 'pulgadas', '"' ), true ) ) {
				$n = $n * 2.54;
			}
			if ( $n > 500 ) { return ''; }
			return rtrim( rtrim( number_format( $n, 2, '.', '' ), '0' ), '.' );
		};

		// 1. Formato 3D: 30 x 20 x 10 cm (o mm / m)
		if ( preg_match( '/(\d+(?:[.,]\d+)?)\s*(?:cm|mm|m)?\s*[x×\*]\s*(\d+(?:[.,]\d+)?)\s*(?:cm|mm|m)?\s*[x×\*]\s*(\d+(?:[.,]\d+)?)\s*(cm|mm|m|mts|in|pulg)\b/iu', $plain, $m ) ) {
			$unit   = $m[4];
			$length = $to_cm( $m[1], $unit );
			$width  = $to_cm( $m[2], $unit );
			$height = $to_cm( $m[3], $unit );
			if ( '' !== $length && '' !== $width && '' !== $height ) {
				$snippet[] = trim( $m[0] );
			}
		}

		// 2. Medidas nombradas individuales si faltan
		if ( '' === $length && preg_match( '/(?:largo|longitud|profundidad|fondo)\s*[:\-]?\s*(\d+(?:[.,]\d+)?)\s*(cm|mm|m|in|pulg)\b/iu', $plain, $m ) ) {
			$length = $to_cm( $m[1], $m[2] );
			if ( '' !== $length ) { $snippet[] = trim( $m[0] ); }
		}
		if ( '' === $width && preg_match( '/(?:ancho|anchura|di[aá]metro)\s*[:\-]?\s*(\d+(?:[.,]\d+)?)\s*(cm|mm|m|in|pulg)\b/iu', $plain, $m ) ) {
			$width = $to_cm( $m[1], $m[2] );
			if ( '' !== $width ) { $snippet[] = trim( $m[0] ); }
		}
		if ( '' === $height && preg_match( '/(?:alto|altura)\s*[:\-]?\s*(\d+(?:[.,]\d+)?)\s*(cm|mm|m|in|pulg)\b/iu', $plain, $m ) ) {
			$height = $to_cm( $m[1], $m[2] );
			if ( '' !== $height ) { $snippet[] = trim( $m[0] ); }
		}

		// 3. Peso: 1.5 kg / 500 g / 2 lb
		if ( preg_match( '/(?:peso\s*[:\-]?\s*)?(\d+(?:[.,]\d+)?)\s*(kg|kilos?|g|gr|gramos?|lb|lbs|libras?)\b/iu', $plain, $m ) ) {
			$n = (float) str_replace( ',', '.', $m[1] );
			$u = strtolower( $m[2] );
			if ( $n > 0 ) {
				if ( in_array( $u, array( 'g', 'gr', 'gramo', 'gramos' ), true ) ) {
					$n = $n / 1000.0;
				} elseif ( in_array( $u, array( 'lb', 'lbs', 'libra', 'libras' ), true ) ) {
					$n = $n * 0.453592;
				}
				if ( $n > 0 && $n <= 300 ) {
					$weight    = rtrim( rtrim( number_format( $n, 2, '.', '' ), '0' ), '.' );
					$snippet[] = trim( $m[0] );
				}
			}
		}

		if ( '' === $length && '' === $width && '' === $height && '' === $weight ) {
			return null;
		}

		return array(
			'length'  => $length,
			'width'   => $width,
			'height'  => $height,
			'weight'  => $weight,
			'snippet' => implode( ' · ', array_unique( $snippet ) ),
		);
	}

	/**
	 * Lee sugerencia externa en _cvd_suggested_dims (JSON o array).
	 */
	private static function get_suggested_dims( int $product_id ): ?array {
		$raw = get_post_meta( $product_id, '_cvd_suggested_dims', true );
		if ( empty( $raw ) ) {
			return null;
		}
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				return null;
			}
			$raw = $decoded;
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$length = self::clean_decimal_meta( $raw['length'] ?? '' );
		$width  = self::clean_decimal_meta( $raw['width'] ?? '' );
		$height = self::clean_decimal_meta( $raw['height'] ?? '' );
		$weight = self::clean_decimal_meta( $raw['weight'] ?? '' );
		$size   = isset( $raw['size'] ) && '' !== (string) $raw['size']
			? self::sanitize_shipping_size( (string) $raw['size'] )
			: '';
		$source = mb_substr( sanitize_text_field( (string) ( $raw['source'] ?? '' ) ), 0, 120 );

		if ( '' === $length && '' === $width && '' === $height && '' === $weight && '' === $size ) {
			return null;
		}

		return array(
			'length' => $length,
			'width'  => $width,
			'height' => $height,
			'weight' => $weight,
			'size'   => $size,
			'source' => $source,
		);
	}

	private static function get_categories(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}
		$exclude = array( 'encargo-24-h', 'pruebas', 'uncategorized', 'sin-categorizar' );
		$out     = array();
		foreach ( $terms as $t ) {
			if ( in_array( $t->slug, $exclude, true ) ) {
				continue;
			}
			$out[] = array(
				'id'   => (int) $t->term_id,
				'name' => html_entity_decode( (string) $t->name, ENT_QUOTES, 'UTF-8' ),
			);
		}
		return $out;
	}

	private static function verified_ids_today(): array {
		global $wpdb;
		$table     = $wpdb->prefix . 'cvd_inventory_movements';
		$utc_start = self::today_utc_start();
		$rows      = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT product_id FROM {$table} WHERE movement_type = 'count' AND created_at >= %s",
				$utc_start
			)
		);
		$map = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $pid ) {
				$map[ (int) $pid ] = true;
			}
		}
		return $map;
	}

	private static function format_product(
		WC_Product $product,
		array $verified_map,
		string $today_havana,
		?array $res_map = null
	): array {
		if ( null === $res_map ) {
			$res_map = self::get_active_reservations_map();
		}

		$id     = $product->get_id();
		$sku    = trim( (string) $product->get_sku( 'edit' ) );
		$code   = trim( (string) get_post_meta( $id, '_cvd_inventory_code', true ) );
		$status = (string) get_post_status( $id );
		$is_var = $product->is_type( 'variable' );

		$p_res          = $res_map['by_product'][ $id ] ?? self::empty_res();
		$variations     = array();
		$manage         = (bool) $product->get_manage_stock();
		$stock_qty      = $product->get_stock_quantity();
		$web_stock_num  = null !== $stock_qty ? (int) round( (float) $stock_qty ) : null;
		$phys_stock_num = null !== $web_stock_num ? ( $web_stock_num + (int) $p_res['reduced_qty'] ) : null;

		$primary_attr_label = '';
		if ( $is_var ) {
			foreach ( $product->get_attributes() as $attr ) {
				if ( $attr instanceof WC_Product_Attribute && $attr->get_variation() ) {
					$primary_attr_label = wc_attribute_label( $attr->get_name(), $product );
					break;
				}
			}

			$child_ids     = $product->get_children();
			$var_web_sum   = 0;
			$var_phys_sum  = 0;
			$has_var_stock = false;
			foreach ( $child_ids as $cid ) {
				$v = wc_get_product( $cid );
				if ( ! $v instanceof WC_Product_Variation ) {
					continue;
				}
				$attrs = array();
				foreach ( $v->get_attributes() as $k => $val ) {
					if ( '' !== (string) $val ) {
						$attrs[] = wc_attribute_label( $k, $product ) . ': ' . $val;
					}
				}
				$v_res  = $res_map['by_variation'][ $v->get_id() ] ?? self::empty_res();
				$v_qty  = $v->get_stock_quantity();
				$v_web  = null !== $v_qty ? (int) round( (float) $v_qty ) : 0;
				$v_phys = $v_web + (int) $v_res['reduced_qty'];
				if ( $v->get_manage_stock() ) {
					$has_var_stock = true;
					$var_web_sum  += $v_web;
					$var_phys_sum += $v_phys;
				}
				$v_img_id  = (int) $v->get_image_id();
				$v_img_url = $v_img_id ? (string) wp_get_attachment_image_url( $v_img_id, 'woocommerce_thumbnail' ) : '';

				$variations[] = array(
					'id'               => $v->get_id(),
					'label'            => $attrs ? implode( ' · ', $attrs ) : ( '#' . $v->get_id() ),
					'sku'              => trim( (string) $v->get_sku( 'edit' ) ),
					'image'            => $v_img_url,
					'stock'            => $v_phys,
					'physical_stock'   => $v_phys,
					'web_stock'        => $v_web,
					'reserved_reduced' => (int) $v_res['reduced_qty'],
					'reserved_pending' => (int) $v_res['pending_qty'],
					'reserved_total'   => (int) $v_res['total_qty'],
					'reserved_orders'  => $v_res['orders'],
					'manage_stock'     => (bool) $v->get_manage_stock(),
					'stock_status'     => (string) $v->get_stock_status(),
				);
				if ( self::can_manage_prices() ) {
					$variations[ count( $variations ) - 1 ]['regular_price'] = trim( (string) $v->get_regular_price( 'edit' ) );
					$variations[ count( $variations ) - 1 ]['sale_price']    = trim( (string) $v->get_sale_price( 'edit' ) );
				}
			}
			if ( ! $manage && $has_var_stock ) {
				$web_stock_num  = $var_web_sum;
				$phys_stock_num = $var_phys_sum;
			}
		}

		$stock_status = (string) $product->get_stock_status();
		$length       = trim( (string) get_post_meta( $id, '_length', true ) );
		$width        = trim( (string) get_post_meta( $id, '_width', true ) );
		$height       = trim( (string) get_post_meta( $id, '_height', true ) );
		$weight       = trim( (string) get_post_meta( $id, '_weight', true ) );
		$ship_size    = self::sanitize_shipping_size( (string) get_post_meta( $id, '_cvd_shipping_size', true ) );
		$note         = trim( (string) get_post_meta( $id, '_cvd_inventory_note', true ) );
		$verified_at  = trim( (string) get_post_meta( $id, '_cvd_inventory_verified_at', true ) );
		$verified     = isset( $verified_map[ $id ] ) || ( '' !== $verified_at && 0 === strpos( $verified_at, $today_havana ) );
		$has_dims     = ( '' !== $length && (float) $length > 0 && '' !== $width && (float) $width > 0 && '' !== $height && (float) $height > 0 );
		$has_any_dims = $has_dims || ( '' !== $weight && (float) $weight > 0 ) || ( '' !== $length && (float) $length > 0 );
		$total_sales  = (int) get_post_meta( $id, 'total_sales', true );
		$has_price    = self::product_has_price( $product );

		$detected_dims  = null;
		$suggested_dims = self::get_suggested_dims( $id );
		if ( ! $has_dims ) {
			$desc_text     = (string) $product->get_short_description() . ' ' . (string) $product->get_description();
			$detected_dims = self::extract_dims_from_text( $desc_text );
		}

		$img_id  = (int) $product->get_image_id();
		$img_url = $img_id ? (string) wp_get_attachment_image_url( $img_id, 'woocommerce_thumbnail' ) : '';
		if ( ! $img_url && function_exists( 'wc_placeholder_img_src' ) ) {
			$img_url = (string) wc_placeholder_img_src( 'woocommerce_thumbnail' );
		}

		$is_oos = ( 'outofstock' === $stock_status ) || ( null !== $web_stock_num && $web_stock_num <= 0 );

		$row = array(
			'id'                  => $id,
			'name'                => html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ),
			'sku'                 => $sku,
			'inventory_code'      => '' !== $code ? $code : ( '' !== $sku ? $sku : 'CV-' . $id ),
			'image'               => $img_url,
			'status'              => $status,
			'has_price'           => $has_price,
			'visible'             => $has_price && ( ( 'publish' === $status && 'outofstock' !== $stock_status ) || ( 'publish' === $status && null !== $web_stock_num && $web_stock_num > 0 ) ),
			'is_published'        => 'publish' === $status,
			'stock'               => $phys_stock_num,
			'physical_stock'      => $phys_stock_num,
			'web_stock'           => $web_stock_num,
			'reserved_reduced'    => (int) $p_res['reduced_qty'],
			'reserved_pending'    => (int) $p_res['pending_qty'],
			'reserved_total'      => (int) $p_res['total_qty'],
			'reserved_orders'     => $p_res['orders'],
			'manage_stock'        => $manage,
			'stock_status'        => $stock_status,
			'is_oos'              => $is_oos,
			'is_variable'         => $is_var,
			'primary_attr_label'  => $primary_attr_label,
			'variations'          => $variations,
			'shipping_size'       => $ship_size,
			'length'              => $length,
			'width'               => $width,
			'height'              => $height,
			'weight'              => $weight,
			'note'                => $note,
			'has_dimensions'      => $has_dims,
			'has_any_dimensions'  => $has_any_dims,
			'detected_dims'       => $detected_dims,
			'suggested_dims'      => $suggested_dims,
			'verified_today'      => $verified,
			'verified_at'         => $verified_at,
			'total_sales'         => $total_sales,
		);
		if ( self::can_manage_prices() ) {
			$row['can_manage_prices'] = true;
			$row['regular_price']     = trim( (string) $product->get_regular_price( 'edit' ) );
			$row['sale_price']        = trim( (string) $product->get_sale_price( 'edit' ) );
			if ( $is_var && '' === $row['regular_price'] ) {
				foreach ( $variations as $vv ) {
					if ( '' !== (string) ( $vv['regular_price'] ?? '' ) ) {
						$row['regular_price'] = (string) $vv['regular_price'];
						break;
					}
				}
			}
		}
		return $row;
	}

	private static function compute_stats( array $products ): array {
		$own_count = count( $products );
		$verified  = 0;
		$no_dims   = 0;
		$oos       = 0;
		foreach ( $products as $item ) {
			if ( ! empty( $item['verified_today'] ) ) { $verified++; }
			if ( empty( $item['has_dimensions'] ) ) { $no_dims++; }
			if ( ! empty( $item['is_oos'] ) ) { $oos++; }
		}
		$goal      = min( self::DAILY_GOAL, max( 1, $own_count ) );
		$remaining = max( 0, $goal - $verified );
		$u         = wp_get_current_user();
		$first     = strtok( (string) $u->display_name, ' ' ) ?: (string) $u->display_name;

		return array(
			'own_count'      => $own_count,
			'verified_today' => $verified,
			'daily_goal'     => $goal,
			'remaining'      => $remaining,
			'no_dims_count'  => $no_dims,
			'oos_count'      => $oos,
			'operator_name'  => $first,
			'today'          => self::today_havana(),
		);
	}

	public static function rest_products( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$today        = self::today_havana();
		$verified_map = self::verified_ids_today();
		$res_map      = self::get_active_reservations_map();

		$ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_type = 'product'
			   AND post_status IN ('publish', 'draft')
			 ORDER BY menu_order ASC, ID DESC"
		);

		$products = array();
		if ( is_array( $ids ) ) {
			foreach ( $ids as $raw_id ) {
				$pid = (int) $raw_id;
				$sku = (string) get_post_meta( $pid, '_sku', true );
				if ( self::is_bajo_pedido( $pid, $sku ) ) {
					continue;
				}
				$p = wc_get_product( $pid );
				if ( ! $p instanceof WC_Product ) {
					continue;
				}
				$products[] = self::format_product( $p, $verified_map, $today, $res_map );
			}
		}

		// Orden por defecto: pendientes primero (por rotación), verificados hoy al final.
		usort(
			$products,
			static function ( array $a, array $b ): int {
				if ( $a['verified_today'] !== $b['verified_today'] ) {
					return $a['verified_today'] ? 1 : -1;
				}
				if ( $a['total_sales'] !== $b['total_sales'] ) {
					return $b['total_sales'] <=> $a['total_sales'];
				}
				return $b['id'] <=> $a['id'];
			}
		);

		return rest_ensure_response(
			array(
				'ok'         => true,
				'stats'      => self::compute_stats( $products ),
				'categories'        => self::get_categories(),
				'can_manage_prices' => self::can_manage_prices(),
				'products'          => $products,
			)
		);
	}

	private static function record_movement(
		int $product_id,
		int $variation_id,
		float $before,
		float $after,
		string $reason,
		array $extra_meta = array()
	): void {
		global $wpdb;
		$table = $wpdb->prefix . 'cvd_inventory_movements';
		$uuid  = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'cvdinv-', true );
		$meta  = array_merge( array( 'source' => 'gestora-inventario' ), $extra_meta );

		$wpdb->insert(
			$table,
			array(
				'movement_uuid'  => $uuid,
				'product_id'     => $product_id,
				'variation_id'   => $variation_id,
				'movement_type'  => 'count',
				'quantity_delta' => $after - $before,
				'stock_before'   => $before,
				'stock_after'    => $after,
				'reason'         => mb_substr( sanitize_text_field( $reason ), 0, 250 ),
				'reference_type' => 'gestora_inventario',
				'reference_id'   => 0,
				'actor_user_id'  => get_current_user_id(),
				'created_at'     => current_time( 'mysql', true ),
				'metadata'       => wp_json_encode( $meta ),
			),
			array( '%s', '%d', '%d', '%s', '%f', '%f', '%f', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
	}

	private static function mark_verified( int $product_id ): void {
		$now_havana = ( new DateTimeImmutable( 'now', self::havana_tz() ) )->format( 'Y-m-d H:i:s' );
		update_post_meta( $product_id, '_cvd_inventory_verified_at', $now_havana );
		update_post_meta( $product_id, '_cvd_inventory_verified_by', get_current_user_id() );
	}

	/**
	 * Sube una imagen segura desde $_FILES[$field] o base64 data URI, validando MIME real.
	 *
	 * @return int|WP_Error Attachment ID o 0 si no se envió foto.
	 */
	private static function handle_photo_upload( WP_REST_Request $request, string $file_field = 'photo', string $b64_field = 'photo_base64', int $parent_post_id = 0 ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$allowed_mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'gif'          => 'image/gif',
		);
		$max_bytes = 8 * 1024 * 1024; // 8 MB

		// 1. Multipart file upload
		$files = $request->get_file_params();
		if ( ! empty( $files[ $file_field ] ) && is_array( $files[ $file_field ] ) && ! empty( $files[ $file_field ]['tmp_name'] ) ) {
			$file = $files[ $file_field ];
			if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
				return new WP_Error( 'cvd_inv_upload_err', 'Error al subir la foto.', array( 'status' => 400 ) );
			}
			if ( (int) ( $file['size'] ?? 0 ) > $max_bytes ) {
				return new WP_Error( 'cvd_inv_photo_big', 'La foto supera el límite de 8 MB.', array( 'status' => 400 ) );
			}
			$img_info = @getimagesize( $file['tmp_name'] );
			if ( ! is_array( $img_info ) || ! in_array( $img_info['mime'] ?? '', array_values( $allowed_mimes ), true ) ) {
				return new WP_Error( 'cvd_inv_photo_mime', 'El archivo no es una imagen válida (JPG, PNG o WebP).', array( 'status' => 400 ) );
			}
			$uploaded = wp_handle_upload(
				$file,
				array(
					'test_form' => false,
					'mimes'     => $allowed_mimes,
				)
			);
			if ( isset( $uploaded['error'] ) ) {
				return new WP_Error( 'cvd_inv_upload_fail', $uploaded['error'], array( 'status' => 400 ) );
			}
			return self::insert_attachment_from_upload( $uploaded, $parent_post_id );
		}

		// 2. Base64 fallback (JSON)
		$b64 = trim( (string) $request->get_param( $b64_field ) );
		if ( '' === $b64 ) {
			return 0;
		}
		if ( ! preg_match( '/^data:(image\/(?:jpeg|jpg|png|webp|gif));base64,(.+)$/is', $b64, $m ) ) {
			return new WP_Error( 'cvd_inv_photo_b64', 'Formato de imagen inválido.', array( 'status' => 400 ) );
		}
		$mime = strtolower( $m[1] );
		if ( 'image/jpg' === $mime ) { $mime = 'image/jpeg'; }
		$raw = base64_decode( $m[2], true );
		if ( false === $raw || strlen( $raw ) === 0 ) {
			return new WP_Error( 'cvd_inv_photo_decode', 'No se pudo leer la foto.', array( 'status' => 400 ) );
		}
		if ( strlen( $raw ) > $max_bytes ) {
			return new WP_Error( 'cvd_inv_photo_big', 'La foto supera el límite de 8 MB.', array( 'status' => 400 ) );
		}
		$ext_map = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/gif'  => 'gif',
		);
		$ext = $ext_map[ $mime ] ?? 'jpg';
		$tmp = wp_tempnam( 'cvd-inv-' . time() . '.' . $ext );
		if ( ! $tmp || false === file_put_contents( $tmp, $raw ) ) {
			return new WP_Error( 'cvd_inv_photo_tmp', 'Error temporal guardando foto.', array( 'status' => 500 ) );
		}
		$img_info = @getimagesize( $tmp );
		if ( ! is_array( $img_info ) || ! in_array( $img_info['mime'] ?? '', array_values( $allowed_mimes ), true ) ) {
			@unlink( $tmp );
			return new WP_Error( 'cvd_inv_photo_mime', 'El archivo no es una imagen válida.', array( 'status' => 400 ) );
		}
		$file_arr = array(
			'name'     => 'inventario-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 4, false, false ) . '.' . $ext,
			'type'     => $img_info['mime'],
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => strlen( $raw ),
		);
		$uploaded = wp_handle_sideload(
			$file_arr,
			array(
				'test_form' => false,
				'mimes'     => $allowed_mimes,
			)
		);
		if ( isset( $uploaded['error'] ) ) {
			@unlink( $tmp );
			return new WP_Error( 'cvd_inv_upload_fail', $uploaded['error'], array( 'status' => 400 ) );
		}
		return self::insert_attachment_from_upload( $uploaded, $parent_post_id );
	}

	private static function insert_attachment_from_upload( array $uploaded, int $parent_post_id ) {
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $uploaded['type'],
				'post_title'     => sanitize_file_name( pathinfo( $uploaded['file'], PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$uploaded['file'],
			$parent_post_id
		);
		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return new WP_Error( 'cvd_inv_attach_fail', 'No se pudo registrar la foto en la biblioteca.', array( 'status' => 500 ) );
		}
		$meta = wp_generate_attachment_metadata( $attachment_id, $uploaded['file'] );
		if ( is_array( $meta ) ) {
			wp_update_attachment_metadata( $attachment_id, $meta );
		}
		return (int) $attachment_id;
	}

	/**
	 * 27-dic: cambia la foto principal de un producto (o de una variación si viene variation_id) desde Inventario.
	 * Solo Zayri (207) y administradores (can_manage_prices). Sube a la biblioteca de medios y pone set_image_id().
	 */
	public static function rest_photo( WP_REST_Request $request ) {
		if ( ! self::can_manage_prices() ) {
			return new WP_Error( 'cvd_inv_photo_forbidden', 'No tienes permiso para cambiar fotos.', array( 'status' => 403 ) );
		}
		$product_id = absint( $request->get_param( 'product_id' ) ?: $request->get_param( 'id' ) );
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'cvd_inv_photo_product', 'Producto no encontrado.', array( 'status' => 404 ) );
		}
		$variation_id = absint( $request->get_param( 'variation_id' ) );
		$target       = $product;
		if ( $variation_id ) {
			$variation = wc_get_product( $variation_id );
			$parent_ok = $variation instanceof WC_Product && ( (int) $variation->get_parent_id() === $product_id || (int) $variation->get_id() === $product_id );
			if ( ! $parent_ok ) {
				return new WP_Error( 'cvd_inv_photo_variation', 'Esa variación no es de este producto.', array( 'status' => 400 ) );
			}
			$target = $variation;
		}
		$parent_post = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
		$photo_id    = self::handle_photo_upload( $request, 'photo', 'photo_base64', $parent_post );
		if ( is_wp_error( $photo_id ) ) {
			return $photo_id;
		}
		if ( $photo_id <= 0 ) {
			return new WP_Error( 'cvd_inv_photo_missing', 'Elige una foto.', array( 'status' => 400 ) );
		}
		$before = (int) $target->get_image_id();
		$target->set_image_id( $photo_id );
		$target->save();
		if ( ! $target->is_type( 'variation' ) ) {
			set_post_thumbnail( $target->get_id(), $photo_id );
		}
		wc_delete_product_transients( $parent_post );
		clean_post_cache( $parent_post );
		$url = (string) wp_get_attachment_image_url( $photo_id, 'woocommerce_thumbnail' );
		if ( '' === $url ) {
			$url = (string) wp_get_attachment_url( $photo_id );
		}
		return new WP_REST_Response(
			array(
				'ok'            => true,
				'product_id'    => $product_id,
				'variation_id'  => $variation_id,
				'attachment_id' => (int) $photo_id,
				'previous_id'   => $before,
				'image'         => $url,
				'message'       => 'Foto actualizada.',
			),
			200
		);
	}

	private static function generate_unique_sku( string $prefix = 'CV-' ): string {
		for ( $i = 0; $i < 12; $i++ ) {
			$cand = $prefix . strtoupper( wp_generate_password( 6, false, false ) );
			if ( ! wc_get_product_id_by_sku( $cand ) ) {
				return $cand;
			}
		}
		return $prefix . gmdate( 'ymdHis' );
	}

	public static function rest_quick_stock( WP_REST_Request $request ) {
		$data         = (array) $request->get_json_params();
		$product_id   = absint( $data['product_id'] ?? 0 );
		$variation_id = absint( $data['variation_id'] ?? 0 );
		$raw_stock    = $data['physical_stock'] ?? ( $data['stock'] ?? null );
		$phys_stock   = null !== $raw_stock ? max( 0, (int) round( (float) $raw_stock ) ) : -1;

		if ( $product_id <= 0 || $phys_stock < 0 ) {
			return new WP_Error( 'cvd_inv_bad_input', 'Datos de stock inválidos.', array( 'status' => 400 ) );
		}

		$target_id = $variation_id > 0 ? $variation_id : $product_id;
		$target    = wc_get_product( $target_id );
		if ( ! $target instanceof WC_Product ) {
			return new WP_Error( 'cvd_inv_not_found', 'Producto no encontrado.', array( 'status' => 404 ) );
		}

		$res_map   = self::get_active_reservations_map();
		$parent_id = $target->get_parent_id() ?: $target->get_id();
		$res_info  = $target->get_parent_id()
			? ( $res_map['by_variation'][ $target->get_id() ] ?? self::empty_res() )
			: ( $res_map['by_product'][ $parent_id ] ?? self::empty_res() );

		$reserved_reduced = (int) $res_info['reduced_qty'];
		$web_stock        = max( 0, $phys_stock - $reserved_reduced );
		$before           = (float) ( $target->get_stock_quantity() ?? 0 );

		if ( ! $target->get_manage_stock() ) {
			$target->set_manage_stock( true );
		}
		$target->set_stock_quantity( $web_stock );
		$target->set_stock_status( $web_stock > 0 ? 'instock' : 'outofstock' );
		$target->save();

		self::record_movement(
			$parent_id,
			$target->get_parent_id() ? $target->get_id() : 0,
			$before,
			(float) $web_stock,
			'Ajuste rápido inventario',
			array(
				'physical_stock'   => $phys_stock,
				'reserved_reduced' => $reserved_reduced,
				'web_stock'        => $web_stock,
			)
		);
		self::mark_verified( $parent_id );
		wc_delete_product_transients( $parent_id );

		$parent = wc_get_product( $parent_id );
		$today  = self::today_havana();
		$vmap   = self::verified_ids_today();

		return rest_ensure_response(
			array(
				'ok'      => true,
				'product' => self::format_product( $parent, $vmap, $today, $res_map ),
			)
		);
	}

	private static function clean_decimal_meta( $raw ): string {
		$s = trim( str_replace( ',', '.', (string) $raw ) );
		if ( '' === $s ) {
			return '';
		}
		if ( ! is_numeric( $s ) ) {
			return '';
		}
		$val = (float) $s;
		if ( $val < 0 ) {
			return '';
		}
		return rtrim( rtrim( number_format( $val, 2, '.', '' ), '0' ), '.' );
	}

	public static function rest_save( WP_REST_Request $request ) {
		$data       = (array) $request->get_json_params();
		$product_id = absint( $data['product_id'] ?? 0 );
		if ( $product_id <= 0 ) {
			return new WP_Error( 'cvd_inv_bad_id', 'Producto inválido.', array( 'status' => 400 ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'cvd_inv_not_found', 'Producto no encontrado.', array( 'status' => 404 ) );
		}

		$price_changed = false;
		if ( self::can_manage_prices() ) {
			// Validar el precio antes de cambiar cualquier cosa.
			$price_in = self::normalize_price_input( array_key_exists( 'price', $data ) ? $data['price'] : null );
			if ( is_wp_error( $price_in ) ) {
				return $price_in;
			}
			$new_name = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
			if ( '' !== $new_name && $new_name !== html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ) ) {
				$product->set_name( $new_name );
				$product->save();
			}
			if ( is_string( $price_in ) && '' !== $price_in ) {
				self::apply_price_to_product( $product_id, $price_in );
				$price_changed = true;
			} elseif ( $product->is_type( 'variable' ) && ! empty( $data['variation_prices'] ) && is_array( $data['variation_prices'] ) ) {
				$vr = self::apply_variation_prices( $product_id, $data['variation_prices'] );
				if ( is_wp_error( $vr ) ) {
					return $vr;
				}
				$price_changed = true;
			}
			if ( $price_changed ) {
				wc_delete_product_transients( $product_id );
				$product = wc_get_product( $product_id );
				if ( self::product_has_price( $product ) ) {
					delete_post_meta( $product_id, '_cvd_pending_price' );
				}
				self::record_movement( $product_id, 0, 0.0, 0.0, 'Precio actualizado desde inventario', array( 'price_changed' => true, 'by' => get_current_user_id() ) );
			}
		}

		$has_price = self::product_has_price( $product );
		$visible   = $has_price && ! empty( $data['visible'] );
		$ship_size = self::sanitize_shipping_size( (string) ( $data['shipping_size'] ?? 'estandar' ) );
		$length    = self::clean_decimal_meta( $data['length'] ?? '' );
		$width     = self::clean_decimal_meta( $data['width'] ?? '' );
		$height    = self::clean_decimal_meta( $data['height'] ?? '' );
		$weight    = self::clean_decimal_meta( $data['weight'] ?? '' );
		$note      = mb_substr( sanitize_text_field( (string) ( $data['note'] ?? '' ) ), 0, 240 );

		$res_map = self::get_active_reservations_map();

		// 1. Stock físico -> disponible web (descontando reservados ya reducidos en WC para no duplicar ni falsear).
		$logged_movement = false;
		if ( $product->is_type( 'variable' ) && ! empty( $data['variations'] ) && is_array( $data['variations'] ) ) {
			$total_web = 0;
			foreach ( $data['variations'] as $v_item ) {
				$vid = absint( $v_item['id'] ?? 0 );
				if ( $vid <= 0 ) { continue; }
				$v = wc_get_product( $vid );
				if ( ! $v instanceof WC_Product_Variation || (int) $v->get_parent_id() !== $product_id ) {
					continue;
				}
				$v_res     = $res_map['by_variation'][ $vid ] ?? self::empty_res();
				$v_reduced = (int) $v_res['reduced_qty'];
				$v_before  = (float) ( $v->get_stock_quantity() ?? 0 );
				$v_phys    = max( 0, (int) round( (float) ( $v_item['physical_stock'] ?? ( $v_item['stock'] ?? 0 ) ) ) );
				$v_web     = max( 0, $v_phys - $v_reduced );
				$v->set_manage_stock( true );
				$v->set_stock_quantity( $v_web );
				$v->set_stock_status( $v_web > 0 ? 'instock' : 'outofstock' );
				$v->save();
				$total_web += $v_web;
				if ( $v_before !== (float) $v_web || ! $logged_movement ) {
					self::record_movement(
						$product_id,
						$vid,
						$v_before,
						(float) $v_web,
						'Revisión de ficha inventario',
						array(
							'shipping_size'    => $ship_size,
							'visible'          => $visible,
							'physical_stock'   => $v_phys,
							'reserved_reduced' => $v_reduced,
							'web_stock'        => $v_web,
						)
					);
					$logged_movement = true;
				}
			}
			$product->set_stock_status( ( $visible && $total_web > 0 ) ? 'instock' : 'outofstock' );
		} elseif ( isset( $data['physical_stock'] ) || ( isset( $data['stock'] ) && '' !== (string) $data['stock'] ) ) {
			$p_res      = $res_map['by_product'][ $product_id ] ?? self::empty_res();
			$p_reduced  = (int) $p_res['reduced_qty'];
			$before     = (float) ( $product->get_stock_quantity() ?? 0 );
			$phys_stock = max( 0, (int) round( (float) ( $data['physical_stock'] ?? $data['stock'] ) ) );
			$web_stock  = max( 0, $phys_stock - $p_reduced );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $web_stock );
			$product->set_stock_status( ( $visible && $web_stock > 0 ) ? 'instock' : 'outofstock' );
			self::record_movement(
				$product_id,
				0,
				$before,
				(float) $web_stock,
				'Revisión de ficha inventario',
				array(
					'shipping_size'    => $ship_size,
					'visible'          => $visible,
					'physical_stock'   => $phys_stock,
					'reserved_reduced' => $p_reduced,
					'web_stock'        => $web_stock,
				)
			);
			$logged_movement = true;
		} else {
			$product->set_stock_status( $visible ? 'instock' : 'outofstock' );
			$cur = (float) ( $product->get_stock_quantity() ?? 0 );
			self::record_movement(
				$product_id,
				0,
				$cur,
				$cur,
				'Revisión de ficha inventario',
				array( 'shipping_size' => $ship_size, 'visible' => $visible )
			);
			$logged_movement = true;
		}

		// 2. Dimensiones, peso, tamaño mensajería y nota (nunca tocamos precios; sin precio siempre borrador).
		$product->set_length( $length );
		$product->set_width( $width );
		$product->set_height( $height );
		$product->set_weight( $weight );
		$product->set_status( $visible ? 'publish' : 'draft' );
		$product->save();

		update_post_meta( $product_id, '_cvd_shipping_size', $ship_size );
		if ( '' !== $note ) {
			update_post_meta( $product_id, '_cvd_inventory_note', $note );
		} else {
			delete_post_meta( $product_id, '_cvd_inventory_note' );
		}
		self::mark_verified( $product_id );
		wc_delete_product_transients( $product_id );

		$fresh = wc_get_product( $product_id );
		$today = self::today_havana();
		$vmap  = self::verified_ids_today();

		return rest_ensure_response(
			array(
				'ok'      => true,
				'product' => self::format_product( $fresh, $vmap, $today, $res_map ),
			)
		);
	}

	/**
	 * Crea un producto nuevo en WooCommerce en estado borrador (pendiente de precio).
	 */
	public static function rest_create( WP_REST_Request $request ) {
		$name = trim( sanitize_text_field( (string) $request->get_param( 'name' ) ) );
		if ( '' === $name ) {
			return new WP_Error( 'cvd_inv_name_req', 'Escribe el nombre del producto.', array( 'status' => 400 ) );
		}

		$type      = sanitize_key( (string) ( $request->get_param( 'type' ) ?: 'simple' ) );
		$is_var    = ( 'variable' === $type );
		$cat_id    = absint( $request->get_param( 'category_id' ) );
		$sku       = trim( sanitize_text_field( (string) $request->get_param( 'sku' ) ) );
		$ship_size = self::sanitize_shipping_size( (string) ( $request->get_param( 'shipping_size' ) ?: 'estandar' ) );
		$length    = self::clean_decimal_meta( $request->get_param( 'length' ) ?? '' );
		$width     = self::clean_decimal_meta( $request->get_param( 'width' ) ?? '' );
		$height    = self::clean_decimal_meta( $request->get_param( 'height' ) ?? '' );
		$weight    = self::clean_decimal_meta( $request->get_param( 'weight' ) ?? '' );
		$note      = mb_substr( sanitize_text_field( (string) ( $request->get_param( 'note' ) ?? '' ) ), 0, 240 );

		if ( '' !== $sku && wc_get_product_id_by_sku( $sku ) ) {
			return new WP_Error( 'cvd_inv_sku_dup', 'Ese SKU ya existe en otro producto.', array( 'status' => 400 ) );
		}
		if ( '' === $sku ) {
			$sku = self::generate_unique_sku( 'CV-' );
		}

		// Validar variaciones si es variable
		$raw_vars  = $request->get_param( 'variations' );
		if ( is_string( $raw_vars ) && '' !== $raw_vars ) {
			$decoded  = json_decode( $raw_vars, true );
			$raw_vars = is_array( $decoded ) ? $decoded : array();
		}
		$clean_vars = array();
		if ( $is_var ) {
			if ( is_array( $raw_vars ) ) {
				$seen = array();
				foreach ( $raw_vars as $item ) {
					$opt = trim( sanitize_text_field( (string) ( $item['option'] ?? ( $item['label'] ?? '' ) ) ) );
					if ( '' === $opt ) { continue; }
					$lk = mb_strtolower( $opt );
					if ( isset( $seen[ $lk ] ) ) { continue; }
					$seen[ $lk ]  = true;
					$clean_vars[] = array(
						'option' => $opt,
						'stock'  => max( 0, (int) round( (float) ( $item['stock'] ?? 0 ) ) ),
					);
				}
			}
			if ( empty( $clean_vars ) ) {
				return new WP_Error( 'cvd_inv_vars_req', 'Añade al menos una opción de variación.', array( 'status' => 400 ) );
			}
		}

		$new_price = '';
		if ( self::can_manage_prices() ) {
			$parsed_price = self::normalize_price_input( $request->get_param( 'price' ) );
			if ( is_wp_error( $parsed_price ) ) {
				return $parsed_price;
			}
			$new_price = is_string( $parsed_price ) ? $parsed_price : '';
		}

		// Subir foto antes de crear si viene
		$photo_id = self::handle_photo_upload( $request, 'photo', 'photo_base64', 0 );
		if ( is_wp_error( $photo_id ) ) {
			return $photo_id;
		}

		$product = $is_var ? new WC_Product_Variable() : new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'draft' ); // Borrador hasta que tenga precio
		$product->set_sku( $sku );
		$product->set_length( $length );
		$product->set_width( $width );
		$product->set_height( $height );
		$product->set_weight( $weight );
		if ( $cat_id > 0 ) {
			$product->set_category_ids( array( $cat_id ) );
		}
		if ( $photo_id > 0 ) {
			$product->set_image_id( $photo_id );
		}

		$simple_stock = max( 0, (int) round( (float) ( $request->get_param( 'stock' ) ?? 0 ) ) );
		if ( ! $is_var ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $simple_stock );
			$product->set_stock_status( $simple_stock > 0 ? 'instock' : 'outofstock' );
		} else {
			$attr_name = trim( sanitize_text_field( (string) ( $request->get_param( 'attribute_name' ) ?: 'Color' ) ) );
			if ( '' === $attr_name ) { $attr_name = 'Color'; }
			$attr_opts = array_map( static function ( $v ) { return $v['option']; }, $clean_vars );

			$attr = new WC_Product_Attribute();
			$attr->set_id( 0 );
			$attr->set_name( $attr_name );
			$attr->set_options( $attr_opts );
			$attr->set_position( 0 );
			$attr->set_visible( true );
			$attr->set_variation( true );
			$product->set_attributes( array( $attr ) );
			$product->set_manage_stock( false );
		}

		$product_id = (int) $product->save();
		if ( $product_id <= 0 ) {
			return new WP_Error( 'cvd_inv_create_fail', 'No se pudo crear el producto.', array( 'status' => 500 ) );
		}

		if ( $photo_id > 0 ) {
			wp_update_post( array( 'ID' => $photo_id, 'post_parent' => $product_id ) );
			set_post_thumbnail( $product_id, $photo_id );
		}

		update_post_meta( $product_id, '_cvd_shipping_size', $ship_size );
		if ( '' === $new_price ) {
			update_post_meta( $product_id, '_cvd_pending_price', '1' );
		}
		update_post_meta( $product_id, '_cvd_inventory_code', $sku );
		if ( '' !== $note ) {
			update_post_meta( $product_id, '_cvd_inventory_note', $note );
		}

		if ( $is_var ) {
			$attr_key   = sanitize_title( $attr_name );
			$total_var  = 0;
			foreach ( $clean_vars as $cv ) {
				$var = new WC_Product_Variation();
				$var->set_parent_id( $product_id );
				$var->set_status( 'publish' );
				$var->set_attributes( array( $attr_key => $cv['option'] ) );
				$var->set_manage_stock( true );
				$var->set_stock_quantity( $cv['stock'] );
				$var->set_stock_status( $cv['stock'] > 0 ? 'instock' : 'outofstock' );
				$vid = (int) $var->save();
				$total_var += $cv['stock'];
				if ( $vid > 0 ) {
					self::record_movement(
						$product_id,
						$vid,
						0,
						(float) $cv['stock'],
						'Producto nuevo desde inventario (' . $cv['option'] . ')',
						array( 'created' => true, 'option' => $cv['option'] )
					);
				}
			}
			WC_Product_Variable::sync( $product_id );
			update_post_meta( $product_id, '_stock_status', $total_var > 0 ? 'instock' : 'outofstock' );
		} else {
			self::record_movement(
				$product_id,
				0,
				0,
				(float) $simple_stock,
				'Producto nuevo desde inventario',
				array( 'created' => true )
			);
		}

		if ( '' !== $new_price ) {
			self::apply_price_to_product( $product_id, $new_price );
			$created = wc_get_product( $product_id );
			if ( $created instanceof WC_Product ) {
				$created->set_status( 'publish' );
				$created->save();
			}
		}

		self::mark_verified( $product_id );
		wc_delete_product_transients( $product_id );

		$fresh = wc_get_product( $product_id );
		return rest_ensure_response(
			array(
				'ok'      => true,
				'product' => self::format_product( $fresh, self::verified_ids_today(), self::today_havana() ),
			)
		);
	}

	/**
	 * Añade una variación a un producto existente (variable o convirtiendo simple -> variable sin perder precio).
	 */
	public static function rest_add_variation( WP_REST_Request $request ) {
		$product_id = absint( $request->get_param( 'product_id' ) );
		$option     = trim( sanitize_text_field( (string) $request->get_param( 'option' ) ) );
		$stock      = max( 0, (int) round( (float) ( $request->get_param( 'stock' ) ?? 0 ) ) );

		if ( $product_id <= 0 || '' === $option ) {
			return new WP_Error( 'cvd_inv_var_bad', 'Indica el nombre de la nueva variación.', array( 'status' => 400 ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'cvd_inv_not_found', 'Producto no encontrado.', array( 'status' => 404 ) );
		}

		// Foto opcional para la nueva variación
		$var_photo_id = self::handle_photo_upload( $request, 'photo', 'photo_base64', $product_id );
		if ( is_wp_error( $var_photo_id ) ) {
			return $var_photo_id;
		}

		$reg_price  = '';
		$sale_price = '';

		if ( $product->is_type( 'variable' ) ) {
			// Heredar precio de la primera variación con precio o del padre
			foreach ( $product->get_children() as $cid ) {
				$cv = wc_get_product( $cid );
				if ( $cv instanceof WC_Product_Variation ) {
					$rp = trim( (string) $cv->get_regular_price( 'edit' ) );
					if ( '' !== $rp ) {
						$reg_price  = $rp;
						$sale_price = trim( (string) $cv->get_sale_price( 'edit' ) );
						break;
					}
				}
			}
			if ( '' === $reg_price ) {
				$reg_price  = trim( (string) get_post_meta( $product_id, '_regular_price', true ) );
				$sale_price = trim( (string) get_post_meta( $product_id, '_sale_price', true ) );
			}

			$attrs       = $product->get_attributes();
			$target_attr = null;
			$target_key  = '';
			foreach ( $attrs as $k => $a ) {
				if ( $a instanceof WC_Product_Attribute && $a->get_variation() ) {
					$target_attr = $a;
					$target_key  = $k;
					break;
				}
			}

			if ( ! $target_attr ) {
				$attr_name = trim( sanitize_text_field( (string) ( $request->get_param( 'attribute_name' ) ?: 'Color' ) ) );
				if ( '' === $attr_name ) { $attr_name = 'Color'; }
				$target_attr = new WC_Product_Attribute();
				$target_attr->set_id( 0 );
				$target_attr->set_name( $attr_name );
				$target_attr->set_options( array( $option ) );
				$target_attr->set_position( count( $attrs ) );
				$target_attr->set_visible( true );
				$target_attr->set_variation( true );
				$target_key           = sanitize_title( $attr_name );
				$attrs[ $target_key ] = $target_attr;
				$var_attr_val         = $option;
			} elseif ( $target_attr->is_taxonomy() ) {
				$tax  = $target_attr->get_name();
				$term = get_term_by( 'name', $option, $tax );
				if ( ! $term ) {
					$inserted = wp_insert_term( $option, $tax );
					if ( is_wp_error( $inserted ) ) {
						return new WP_Error( 'cvd_inv_term_err', 'No se pudo añadir la opción al atributo.', array( 'status' => 500 ) );
					}
					$term = get_term( (int) $inserted['term_id'], $tax );
				}
				$opts = $target_attr->get_options();
				if ( ! in_array( (int) $term->term_id, array_map( 'intval', $opts ), true ) ) {
					$opts[] = (int) $term->term_id;
					$target_attr->set_options( $opts );
					$attrs[ $target_key ] = $target_attr;
				}
				$var_attr_val = $term->slug;
				$target_key   = $tax;
			} else {
				$opts  = $target_attr->get_options();
				$lower = array_map( 'mb_strtolower', $opts );
				if ( ! in_array( mb_strtolower( $option ), $lower, true ) ) {
					$opts[] = $option;
					$target_attr->set_options( $opts );
					$attrs[ $target_key ] = $target_attr;
				}
				$var_attr_val = $option;
				$target_key   = sanitize_title( $target_attr->get_name() );
			}

			$product->set_attributes( $attrs );
			$product->save();

			$new_var = new WC_Product_Variation();
			$new_var->set_parent_id( $product_id );
			$new_var->set_status( 'publish' );
			$new_var->set_attributes( array( $target_key => $var_attr_val ) );
			if ( '' !== $reg_price ) {
				$new_var->set_regular_price( $reg_price );
			}
			if ( '' !== $sale_price ) {
				$new_var->set_sale_price( $sale_price );
			}
			$new_var->set_manage_stock( true );
			$new_var->set_stock_quantity( $stock );
			$new_var->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );
			if ( $var_photo_id > 0 ) {
				$new_var->set_image_id( $var_photo_id );
			}
			$new_vid = (int) $new_var->save();

			self::record_movement(
				$product_id,
				$new_vid,
				0,
				(float) $stock,
				'Nueva variación añadida (' . $option . ')',
				array( 'added_variation' => true, 'option' => $option )
			);
		} else {
			// Convertir producto SIMPLE -> VARIABLE sin perder precio ni stock actual
			$attr_name = trim( sanitize_text_field( (string) ( $request->get_param( 'attribute_name' ) ?: 'Color' ) ) );
			if ( '' === $attr_name ) { $attr_name = 'Color'; }
			$cur_opt = trim( sanitize_text_field( (string) ( $request->get_param( 'current_option' ) ?: 'Estándar' ) ) );
			if ( '' === $cur_opt ) { $cur_opt = 'Estándar'; }
			if ( mb_strtolower( $cur_opt ) === mb_strtolower( $option ) ) {
				return new WP_Error( 'cvd_inv_var_same', 'La nueva opción debe tener un nombre distinto a la opción actual.', array( 'status' => 400 ) );
			}

			$reg_price     = trim( (string) $product->get_regular_price( 'edit' ) );
			$sale_price    = trim( (string) $product->get_sale_price( 'edit' ) );
			$cur_web_stock = max( 0, (int) round( (float) ( $product->get_stock_quantity() ?? 0 ) ) );
			$parent_img_id = (int) $product->get_image_id();

			wp_set_object_terms( $product_id, 'variable', 'product_type' );
			wc_delete_product_transients( $product_id );
			$var_product = new WC_Product_Variable( $product_id );

			$attr = new WC_Product_Attribute();
			$attr->set_id( 0 );
			$attr->set_name( $attr_name );
			$attr->set_options( array( $cur_opt, $option ) );
			$attr->set_position( 0 );
			$attr->set_visible( true );
			$attr->set_variation( true );

			$existing_attrs               = $var_product->get_attributes();
			$attr_key                     = sanitize_title( $attr_name );
			$existing_attrs[ $attr_key ]  = $attr;
			$var_product->set_attributes( $existing_attrs );
			$var_product->set_manage_stock( false );
			$var_product->save();

			// Variación 1: conserva el stock y precio original del producto simple
			$v1 = new WC_Product_Variation();
			$v1->set_parent_id( $product_id );
			$v1->set_status( 'publish' );
			$v1->set_attributes( array( $attr_key => $cur_opt ) );
			if ( '' !== $reg_price ) { $v1->set_regular_price( $reg_price ); }
			if ( '' !== $sale_price ) { $v1->set_sale_price( $sale_price ); }
			$v1->set_manage_stock( true );
			$v1->set_stock_quantity( $cur_web_stock );
			$v1->set_stock_status( $cur_web_stock > 0 ? 'instock' : 'outofstock' );
			if ( $parent_img_id > 0 ) { $v1->set_image_id( $parent_img_id ); }
			$v1_id = (int) $v1->save();

			// Variación 2: la nueva opción añadida
			$v2 = new WC_Product_Variation();
			$v2->set_parent_id( $product_id );
			$v2->set_status( 'publish' );
			$v2->set_attributes( array( $attr_key => $option ) );
			if ( '' !== $reg_price ) { $v2->set_regular_price( $reg_price ); }
			if ( '' !== $sale_price ) { $v2->set_sale_price( $sale_price ); }
			$v2->set_manage_stock( true );
			$v2->set_stock_quantity( $stock );
			$v2->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );
			if ( $var_photo_id > 0 ) {
				$v2->set_image_id( $var_photo_id );
			}
			$v2_id = (int) $v2->save();

			self::record_movement(
				$product_id,
				$v2_id,
				0,
				(float) $stock,
				'Producto convertido a variable + nueva variación (' . $option . ')',
				array(
					'converted_from_simple' => true,
					'first_variation_id'    => $v1_id,
					'current_option'        => $cur_opt,
					'new_option'            => $option,
				)
			);
		}

		WC_Product_Variable::sync( $product_id );
		self::mark_verified( $product_id );
		wc_delete_product_transients( $product_id );

		$fresh = wc_get_product( $product_id );
		return rest_ensure_response(
			array(
				'ok'      => true,
				'product' => self::format_product( $fresh, self::verified_ids_today(), self::today_havana() ),
			)
		);
	}

	public static function rest_lookup( WP_REST_Request $request ) {
		global $wpdb;
		$raw = trim( (string) $request->get_param( 'code' ) );
		if ( '' === $raw ) {
			return new WP_Error( 'cvd_inv_empty', 'Código vacío.', array( 'status' => 400 ) );
		}

		$pid = 0;
		// 1. Si es URL con ?p=123 o prefijo CV-123 / ID 123
		if ( preg_match( '/[?&]p=(\d+)/', $raw, $m ) ) {
			$pid = absint( $m[1] );
		} elseif ( preg_match( '/^(?:CV|CVD|ID)[-:\s#]*(\d+)$/i', $raw, $m ) ) {
			$pid = absint( $m[1] );
		} elseif ( ctype_digit( $raw ) ) {
			$cand = absint( $raw );
			if ( 'product' === get_post_type( $cand ) ) {
				$pid = $cand;
			}
		}

		// 2. Buscar por SKU exacto
		if ( $pid <= 0 && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$by_sku = (int) wc_get_product_id_by_sku( $raw );
			if ( $by_sku > 0 ) {
				$p   = wc_get_product( $by_sku );
				$pid = ( $p && $p->get_parent_id() ) ? $p->get_parent_id() : $by_sku;
			}
		}

		// 3. Buscar por _cvd_inventory_code
		if ( $pid <= 0 ) {
			$found = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_cvd_inventory_code' AND meta_value = %s LIMIT 1",
					$raw
				)
			);
			if ( $found > 0 ) {
				$pid = $found;
			}
		}

		if ( $pid <= 0 ) {
			return new WP_Error( 'cvd_inv_not_found', 'No se encontró ningún producto con ese código.', array( 'status' => 404 ) );
		}

		$product = wc_get_product( $pid );
		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'cvd_inv_not_found', 'Producto no encontrado.', array( 'status' => 404 ) );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'product' => self::format_product( $product, self::verified_ids_today(), self::today_havana() ),
			)
		);
	}

	public static function render_view( WP_User $user, string $logo_dark ): string {
		$first = strtok( (string) $user->display_name, ' ' ) ?: (string) $user->display_name;
		ob_start();
		?>
		<section class="cv2-view" data-view="inventario" id="cv2-inv-section">
			<!-- PANTALLA 1: LISTA -->
			<div id="cv2-inv-list-screen">
				<header class="cv2-topbar cv2-inv-head">
					<div class="cv2-inv-head-left">
						<h1 class="cv2-h1">Inventario</h1>
						<div class="cv2-inv-sub"><?php echo esc_html( $first ); ?> · Tienda Casa Viva</div>
					</div>
					<div class="cv2-inv-head-right">
						<button type="button" id="cv2-inv-new-btn" class="cv2-inv-new-btn">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
							<span>Nuevo</span>
						</button>
					</div>
				</header>

				<div class="cv2-inv-search-row">
					<div class="cv2-inv-search-wrap">
						<svg class="cv2-inv-search-ic" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
						<input type="search" id="cv2-inv-search" class="cv2-inv-search" placeholder="Buscar" autocomplete="off" aria-label="Buscar producto o SKU">
					</div>
					<button type="button" id="cv2-inv-scan-btn" class="cv2-inv-scan-btn">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/></svg>
						<span>Escanear QR</span>
					</button>
				</div>

				<div class="cv2-inv-filters" role="group" aria-label="Filtros de inventario">
					<div class="cv2-inv-filter-row">
						<button type="button" class="cv2-inv-chip is-on" data-inv-filter="own">Tienda propia <span id="cv2-inv-cnt-own"></span></button>
						<button type="button" class="cv2-inv-chip" data-inv-filter="top">Top rotación</button>
					</div>
					<div class="cv2-inv-filter-row">
						<button type="button" class="cv2-inv-chip" data-inv-filter="no_dims">Sin dimensiones</button>
						<button type="button" class="cv2-inv-chip" data-inv-filter="oos">Agotados</button>
					</div>
				</div>

				<div class="cv2-inv-progress">
					<div class="cv2-inv-progress-row">
						<span><strong id="cv2-inv-prog-done">0 de 30</strong> revisados hoy</span>
						<span id="cv2-inv-prog-rem" class="cv2-inv-prog-rem">Quedan 30</span>
					</div>
					<div class="cv2-inv-bar"><div id="cv2-inv-bar-fill" class="cv2-inv-bar-fill" style="width:0%"></div></div>
				</div>

				<div id="cv2-inv-list" class="cv2-inv-list" aria-live="polite">
					<div class="cv2-inv-loading">Cargando productos de la tienda…</div>
				</div>
			</div>

			<!-- PANTALLA 2: FICHA RÁPIDA -->
			<div id="cv2-inv-detail-screen" class="cv2-inv-detail" hidden>
				<header class="cv2-topbar cv2-inv-detail-head">
					<button type="button" id="cv2-inv-back" class="cv2-inv-back-btn" aria-label="Volver a la lista">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
						<span>Ficha</span>
					</button>
					<div class="cv2-inv-detail-meta">
						<span id="cv2-inv-detail-prog" class="cv2-inv-detail-prog">0 de 30 hoy</span>
						<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
					</div>
				</header>

				<div class="cv2-inv-prod-hero">
					<div class="cv2-inv-prod-thumb"><img id="cv2-inv-d-img" src="" alt=""></div>
					<div class="cv2-inv-prod-info">
						<div id="cv2-inv-d-sku" class="cv2-inv-d-sku"></div>
						<h2 id="cv2-inv-d-name" class="cv2-inv-d-name"></h2>
						<div id="cv2-inv-d-sub" class="cv2-inv-d-sub"></div>
					</div>
				</div>

				<?php if ( self::can_manage_prices( $user ) ) : ?>
				<div class="cv2-inv-photo-change" id="cv2-inv-photo-change">
					<label class="cv2-inv-btn-soft cv2-inv-file-label cv2-inv-photo-change-btn">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>
						<span>Cambiar foto</span>
						<input type="file" id="cv2-inv-d-photo" accept="image/*" hidden>
					</label>
					<span id="cv2-inv-d-photo-status" class="cv2-inv-photo-change-status" aria-live="polite"></span>
				</div>
				<?php endif; ?>

				<div class="cv2-inv-card">
					<div class="cv2-inv-card-top">
						<span class="cv2-inv-card-title">Stock físico en tienda</span>
						<span class="cv2-inv-card-hint">Cuenta todo (incl. apartado)</span>
					</div>
					<div id="cv2-inv-simple-stock" class="cv2-inv-big-stepper">
						<button type="button" id="cv2-inv-d-minus" class="cv2-inv-round-btn" aria-label="Restar 1">−</button>
						<input type="number" id="cv2-inv-d-stock" class="cv2-inv-big-num" min="0" step="1" inputmode="numeric" aria-label="Stock físico">
						<button type="button" id="cv2-inv-d-plus" class="cv2-inv-round-btn" aria-label="Sumar 1">+</button>
					</div>
					<div id="cv2-inv-var-list" class="cv2-inv-var-list" hidden></div>

					<div id="cv2-inv-res-box" class="cv2-inv-res-box" hidden></div>

					<button type="button" id="cv2-inv-add-var-btn" class="cv2-inv-addvar-trigger">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
						<span>Añadir variación</span>
					</button>
				</div>

				<?php if ( self::can_manage_prices( $user ) ) : ?>
				<div class="cv2-inv-card" id="cv2-inv-price-card">
					<div class="cv2-inv-card-top" style="margin-bottom:10px">
						<span class="cv2-inv-card-title">Precio y nombre</span>
						<span class="cv2-inv-card-hint">USD</span>
					</div>
					<label class="cv2-inv-field">
						<span>Nombre del producto</span>
						<input type="text" id="cv2-inv-d-name-input" class="cv2-inv-note" maxlength="200">
					</label>
					<label class="cv2-inv-field">
						<span>Precio de venta (USD)</span>
						<input type="text" id="cv2-inv-d-price" class="cv2-inv-note" inputmode="decimal" placeholder="Ej. 18" autocomplete="off">
					</label>
					<div id="cv2-inv-var-prices" class="cv2-inv-var-prices" hidden></div>
					<div id="cv2-inv-price-hint" class="cv2-inv-card-hint">Puedes poner o cambiar el precio directamente.</div>
				</div>
				<?php endif; ?>

				<div class="cv2-inv-card cv2-inv-switch-card" id="cv2-inv-visible-card">
					<div>
						<div class="cv2-inv-card-title" id="cv2-inv-visible-title">Visible y disponible</div>
						<div class="cv2-inv-card-hint" id="cv2-inv-visible-hint">Web · CORE · Pa'llá</div>
					</div>
					<label class="cv2-inv-switch">
						<input type="checkbox" id="cv2-inv-d-visible">
						<span class="cv2-inv-slider"></span>
					</label>
				</div>

				<div class="cv2-inv-card" id="cv2-inv-dims-card">
					<div class="cv2-inv-card-top" style="margin-bottom:10px">
						<span class="cv2-inv-card-title">Tamaño y medidas</span>
						<div id="cv2-inv-dims-status-wrap" class="cv2-inv-dims-status-wrap" hidden>
							<span class="cv2-inv-pill cv2-inv-pill-ok">Medidas listas ✓</span>
							<button type="button" id="cv2-inv-dims-edit-btn" class="cv2-inv-link-btn">Editar</button>
						</div>
					</div>

					<div id="cv2-inv-dims-summary" class="cv2-inv-dims-summary" hidden></div>

					<!-- Tarjeta de sugerencia externa (_cvd_suggested_dims) -->
					<div id="cv2-inv-suggest-box" class="cv2-inv-suggest-box" hidden>
						<div class="cv2-inv-suggest-head">
							<span class="cv2-inv-suggest-badge">Sugerencia encontrada</span>
							<span id="cv2-inv-suggest-src" class="cv2-inv-suggest-src"></span>
						</div>
						<div id="cv2-inv-suggest-vals" class="cv2-inv-suggest-vals"></div>
						<button type="button" id="cv2-inv-apply-suggest" class="cv2-inv-btn-soft">Aplicar sugerencia</button>
					</div>

					<!-- Tarjeta de medidas detectadas en la descripción web -->
					<div id="cv2-inv-detect-box" class="cv2-inv-suggest-box" hidden>
						<div class="cv2-inv-suggest-head">
							<span class="cv2-inv-suggest-badge">Detectado en la web</span>
						</div>
						<div id="cv2-inv-detect-vals" class="cv2-inv-suggest-vals"></div>
						<button type="button" id="cv2-inv-apply-detect" class="cv2-inv-btn-soft">Usar estas medidas</button>
					</div>

					<div id="cv2-inv-dims-editor">
						<div class="cv2-inv-seg" role="radiogroup" aria-label="Tamaño para mensajería">
							<button type="button" class="cv2-inv-seg-btn is-on" data-ship-size="estandar">Estándar</button>
							<button type="button" class="cv2-inv-seg-btn" data-ship-size="grande">Grande</button>
							<button type="button" class="cv2-inv-seg-btn" data-ship-size="muy_grande">Muy grande</button>
						</div>

						<div class="cv2-inv-dims-grid">
							<label class="cv2-inv-dim-field">
								<span>Largo cm</span>
								<input type="text" id="cv2-inv-d-length" inputmode="decimal" placeholder="—">
							</label>
							<label class="cv2-inv-dim-field">
								<span>Ancho cm</span>
								<input type="text" id="cv2-inv-d-width" inputmode="decimal" placeholder="—">
							</label>
							<label class="cv2-inv-dim-field">
								<span>Alto cm</span>
								<input type="text" id="cv2-inv-d-height" inputmode="decimal" placeholder="—">
							</label>
							<label class="cv2-inv-dim-field">
								<span>Peso kg</span>
								<input type="text" id="cv2-inv-d-weight" inputmode="decimal" placeholder="—">
							</label>
						</div>
					</div>

					<input type="text" id="cv2-inv-d-note" class="cv2-inv-note" maxlength="240" placeholder="Nota corta (opcional)">
				</div>

				<div class="cv2-inv-detail-actions">
					<button type="button" id="cv2-inv-print-btn" class="cv2-inv-btn-sec">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/></svg>
						<span>Etiqueta QR</span>
					</button>
					<button type="button" id="cv2-inv-save-next" class="cv2-inv-btn-pri">Guardar y siguiente</button>
				</div>
			</div>

			<!-- PANTALLA 3: NUEVO PRODUCTO -->
			<div id="cv2-inv-create-screen" class="cv2-inv-detail" hidden>
				<header class="cv2-topbar cv2-inv-detail-head">
					<button type="button" id="cv2-inv-create-back" class="cv2-inv-back-btn" aria-label="Volver a la lista">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
						<span>Nuevo producto</span>
					</button>
					<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
				</header>

				<form id="cv2-inv-create-form" novalidate>
					<div class="cv2-inv-card">
						<div class="cv2-inv-photo-picker">
							<div id="cv2-inv-c-preview" class="cv2-inv-photo-preview">
								<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>
							</div>
							<div class="cv2-inv-photo-btns">
								<div class="cv2-inv-card-title">Foto del producto</div>
								<div class="cv2-inv-photo-actions">
									<label class="cv2-inv-btn-soft cv2-inv-file-label">
										<span>Tomar foto</span>
										<input type="file" id="cv2-inv-c-cam" accept="image/*" capture="environment" hidden>
									</label>
									<label class="cv2-inv-btn-soft cv2-inv-file-label">
										<span>Galería</span>
										<input type="file" id="cv2-inv-c-gal" accept="image/*" hidden>
									</label>
								</div>
							</div>
						</div>
					</div>

					<div class="cv2-inv-card">
						<label class="cv2-inv-field">
							<span>Nombre del producto *</span>
							<input type="text" id="cv2-inv-c-name" class="cv2-inv-note" required placeholder="Ej. Lámpara recargable LED">
						</label>
						<div class="cv2-inv-field-row">
							<label class="cv2-inv-field">
								<span>Categoría</span>
								<select id="cv2-inv-c-cat" class="cv2-inv-note"></select>
							</label>
							<label class="cv2-inv-field">
								<span>SKU (opcional)</span>
								<input type="text" id="cv2-inv-c-sku" class="cv2-inv-note" placeholder="Automático CV-...">
							</label>
						</div>
					</div>

					<div class="cv2-inv-card">
						<div class="cv2-inv-card-title" style="margin-bottom:10px">Tipo de producto</div>
						<div class="cv2-inv-seg cv2-inv-seg-2" role="radiogroup" aria-label="Tipo de producto">
							<button type="button" class="cv2-inv-seg-btn is-on" data-create-type="simple">Producto simple</button>
							<button type="button" class="cv2-inv-seg-btn" data-create-type="variable">Con variaciones</button>
						</div>

						<div id="cv2-inv-c-simple-box">
							<div class="cv2-inv-card-hint" style="text-align:center;margin-bottom:8px">Stock físico en tienda</div>
							<div class="cv2-inv-big-stepper">
								<button type="button" id="cv2-inv-c-minus" class="cv2-inv-round-btn" aria-label="Restar 1">−</button>
								<input type="number" id="cv2-inv-c-stock" class="cv2-inv-big-num" min="0" step="1" value="1" inputmode="numeric">
								<button type="button" id="cv2-inv-c-plus" class="cv2-inv-round-btn" aria-label="Sumar 1">+</button>
							</div>
						</div>

						<div id="cv2-inv-c-var-box" hidden>
							<label class="cv2-inv-field" style="margin-bottom:10px">
								<span>Tipo de variante</span>
								<input type="text" id="cv2-inv-c-attr" class="cv2-inv-note" value="Color" placeholder="Color, Modelo, Talla…">
							</label>
							<div id="cv2-inv-c-var-rows" class="cv2-inv-c-var-rows"></div>
							<button type="button" id="cv2-inv-c-add-opt" class="cv2-inv-addvar-trigger" style="margin-top:8px">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
								<span>Añadir opción</span>
							</button>
						</div>
					</div>

					<div class="cv2-inv-card">
						<div class="cv2-inv-card-title" style="margin-bottom:10px">Tamaño y medidas (opcional)</div>
						<div class="cv2-inv-seg" role="radiogroup" aria-label="Tamaño para mensajería">
							<button type="button" class="cv2-inv-seg-btn is-on" data-c-ship-size="estandar">Estándar</button>
							<button type="button" class="cv2-inv-seg-btn" data-c-ship-size="grande">Grande</button>
							<button type="button" class="cv2-inv-seg-btn" data-c-ship-size="muy_grande">Muy grande</button>
						</div>
						<div class="cv2-inv-dims-grid">
							<label class="cv2-inv-dim-field"><span>Largo cm</span><input type="text" id="cv2-inv-c-length" inputmode="decimal" placeholder="—"></label>
							<label class="cv2-inv-dim-field"><span>Ancho cm</span><input type="text" id="cv2-inv-c-width" inputmode="decimal" placeholder="—"></label>
							<label class="cv2-inv-dim-field"><span>Alto cm</span><input type="text" id="cv2-inv-c-height" inputmode="decimal" placeholder="—"></label>
							<label class="cv2-inv-dim-field"><span>Peso kg</span><input type="text" id="cv2-inv-c-weight" inputmode="decimal" placeholder="—"></label>
						</div>
						<input type="text" id="cv2-inv-c-note" class="cv2-inv-note" maxlength="240" placeholder="Nota corta (opcional)">
					</div>

					<?php if ( self::can_manage_prices( $user ) ) : ?>
					<div class="cv2-inv-card" id="cv2-inv-create-price-card">
						<label class="cv2-inv-field">
							<span>Precio de venta (USD)</span>
							<input type="text" id="cv2-inv-c-price" class="cv2-inv-note" inputmode="decimal" placeholder="Ej. 18" autocomplete="off">
						</label>
						<div class="cv2-inv-card-hint">Con precio, el producto queda publicado. Si lo dejas vacío, se guarda como borrador pendiente de precio.</div>
					</div>
					<?php else : ?>
					<div class="cv2-inv-draft-notice">Se guardará como borrador («Pendiente de precio») hasta que se le ponga precio.</div>
					<?php endif; ?>

					<button type="submit" id="cv2-inv-create-submit" class="cv2-inv-btn-pri" style="width:100%;margin-top:12px">Crear producto</button>
				</form>
			</div>

			<!-- MODAL AÑADIR VARIACIÓN -->
			<div id="cv2-inv-addvar-modal" class="cv2-inv-modal-bg" hidden>
				<div class="cv2-inv-modal" role="dialog" aria-modal="true" aria-label="Añadir variación">
					<div class="cv2-inv-modal-head">
						<h3>Añadir variación</h3>
						<button type="button" id="cv2-inv-addvar-close" class="cv2-inv-modal-close" aria-label="Cerrar">✕</button>
					</div>
					<form id="cv2-inv-addvar-form" novalidate>
						<div id="cv2-inv-av-simple-fields" hidden>
							<label class="cv2-inv-field">
								<span>Tipo de variante</span>
								<input type="text" id="cv2-inv-av-attr" class="cv2-inv-note cv2-inv-input-gray" value="Color" placeholder="Color, Modelo, Talla">
							</label>
							<label class="cv2-inv-field">
								<span>Nombre para el stock actual <small id="cv2-inv-av-cur-hint"></small></span>
								<input type="text" id="cv2-inv-av-cur-opt" class="cv2-inv-note cv2-inv-input-gray" value="Estándar" placeholder="Ej. Blanco">
							</label>
						</div>
						<div id="cv2-inv-av-var-hint" class="cv2-inv-scan-msg" style="text-align:left;margin-bottom:10px" hidden></div>
						<label class="cv2-inv-field">
							<span>Nueva opción *</span>
							<input type="text" id="cv2-inv-av-option" class="cv2-inv-note cv2-inv-input-gray" required placeholder="Ej. Negro, Azul, Grande…">
						</label>
						<label class="cv2-inv-field">
							<span>Stock físico inicial</span>
							<input type="number" id="cv2-inv-av-stock" class="cv2-inv-note cv2-inv-input-gray" min="0" step="1" value="1" inputmode="numeric">
						</label>
						<label class="cv2-inv-field">
							<span>Foto de esta variación (opcional)</span>
							<input type="file" id="cv2-inv-av-photo" accept="image/*" class="cv2-inv-file-plain">
						</label>
						<div class="cv2-inv-draft-notice" style="margin-bottom:12px">Hereda automáticamente el precio actual del producto.</div>
						<button type="submit" id="cv2-inv-addvar-submit" class="cv2-inv-btn-pri" style="width:100%">Guardar variación</button>
					</form>
				</div>
			</div>

			<!-- MODAL ESCÁNER QR -->
			<div id="cv2-inv-scan-modal" class="cv2-inv-modal-bg" hidden>
				<div class="cv2-inv-modal" role="dialog" aria-modal="true" aria-label="Escanear QR">
					<div class="cv2-inv-modal-head">
						<h3>Escanear QR</h3>
						<button type="button" id="cv2-inv-scan-close" class="cv2-inv-modal-close" aria-label="Cerrar">✕</button>
					</div>
					<div id="cv2-inv-cam-box" class="cv2-inv-cam-box">
						<video id="cv2-inv-video" playsinline muted autoplay></video>
						<div class="cv2-inv-cam-frame" aria-hidden="true"></div>
					</div>
					<div id="cv2-inv-scan-msg" class="cv2-inv-scan-msg">Apunta la cámara de tu móvil al código QR del producto.</div>
					<form id="cv2-inv-manual-form" class="cv2-inv-manual-form">
						<input type="text" id="cv2-inv-manual-code" class="cv2-inv-note" placeholder="O escribe SKU / ID (ej. nx-239)" autocomplete="off">
						<button type="submit" class="cv2-inv-btn-pri" style="width:100%;margin-top:8px">Buscar producto</button>
					</form>
				</div>
			</div>

			<!-- MODAL ETIQUETA QR IMPRIMIBLE -->
			<div id="cv2-inv-qr-modal" class="cv2-inv-modal-bg" hidden>
				<div class="cv2-inv-modal" role="dialog" aria-modal="true" aria-label="Etiqueta QR">
					<div class="cv2-inv-modal-head">
						<h3>Etiqueta QR</h3>
						<button type="button" id="cv2-inv-qr-close" class="cv2-inv-modal-close" aria-label="Cerrar">✕</button>
					</div>
					<div id="cv2-inv-qr-sheet" class="cv2-inv-qr-sheet">
						<div id="cv2-inv-qr-svg" class="cv2-inv-qr-svg"></div>
						<div id="cv2-inv-qr-sku" class="cv2-inv-qr-sku"></div>
						<div id="cv2-inv-qr-name" class="cv2-inv-qr-name"></div>
						<div class="cv2-inv-qr-brand">CASA VIVA · TIENDA</div>
					</div>
					<button type="button" id="cv2-inv-qr-do-print" class="cv2-inv-btn-pri" style="width:100%;margin-top:12px">Imprimir etiqueta</button>
				</div>
			</div>

			<div id="cv2-inv-toast" class="cv2-inv-toast" hidden role="status"></div>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}
