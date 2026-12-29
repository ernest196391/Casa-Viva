<?php

defined( 'ABSPATH' ) || exit;

/**
 * Enlaces breves y firmados usados por los comprobantes.
 */
final class CVD_Receipt_Links {
	private const ROUTE = '^cv/([mp])/([0-9]+)/([0-9]+)/([a-f0-9]{12})/?$';

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ) );
	}

	public static function add_rewrite_rules(): void {
		add_rewrite_rule(
			self::ROUTE,
			'index.php?cvd_receipt_link=1&cvd_receipt_type=$matches[1]&cvd_receipt_order=$matches[2]&cvd_receipt_item=$matches[3]&cvd_receipt_signature=$matches[4]',
			'top'
		);
	}

	public static function query_vars( array $vars ): array {
		return array_merge(
			$vars,
			array( 'cvd_receipt_link', 'cvd_receipt_type', 'cvd_receipt_order', 'cvd_receipt_item', 'cvd_receipt_signature' )
		);
	}

	public static function url( WC_Order $order, string $type, int $item_id = 0 ): string {
		$type = 'map' === $type ? 'm' : 'p';
		$order_id = $order->get_id();
		$item_id = absint( $item_id );
		$signature = self::signature( $type, $order_id, $item_id );

		return home_url( sprintf( '/cv/%s/%d/%d/%s/', $type, $order_id, $item_id, $signature ) );
	}

	public static function redirect(): void {
		if ( ! get_query_var( 'cvd_receipt_link' ) ) {
			return;
		}

		$type = sanitize_key( (string) get_query_var( 'cvd_receipt_type' ) );
		$order_id = absint( get_query_var( 'cvd_receipt_order' ) );
		$item_id = absint( get_query_var( 'cvd_receipt_item' ) );
		$provided = sanitize_key( (string) get_query_var( 'cvd_receipt_signature' ) );

		if ( ! hash_equals( self::signature( $type, $order_id, $item_id ), $provided ) ) {
			self::not_found();
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			self::not_found();
		}

		// NB-262 (25-dic-2026, #12773): si la línea tiene foto propia de su variación, el enlace 📷 sirve una página
		// liviana con og:image = foto exacta de esa variación (WhatsApp ya no muestra la foto del padre, p. ej. la lila)
		// y lleva a la ficha con el atributo de la variación seleccionado.
		if ( 'p' === $type && self::variation_preview( $order, $item_id ) ) {
			exit;
		}

		$target = 'm' === $type ? self::map_target( $order ) : self::product_target( $order, $item_id );
		if ( ! $target ) {
			self::not_found();
		}

		wp_redirect( $target, 302, 'Casa Viva Receipt' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	private static function product_target( WC_Order $order, int $item_id ): string {
		$item = $order->get_item( $item_id );
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return '';
		}

		$product = $item->get_product();
		if ( ! $product ) { return ''; }
		// 3.14.53 (#48): el producto del vale se abre en la tienda de la gestora del pedido (?ref=); sin gestora, sin ref.
		$url = esc_url_raw( $product->get_permalink() );
		return class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::with_order_ref( $url, $order ) : $url;
	}

	/** Foto propia de la variación de la línea, o '' si no es variación o no tiene foto propia. */
	private static function variation_photo( WC_Order_Item_Product $item ): string {
		if ( ! (int) $item->get_variation_id() || ! class_exists( 'CVD_Order_Lines' ) ) {
			return '';
		}
		return (string) CVD_Order_Lines::photo_url( $item, 'full' );
	}

	/** Color/atributos exactos de la variación comprada: «Blanco», «beige», «Rojo · Queen»… */
	public static function variation_label( WC_Order_Item_Product $item ): string {
		$product = $item->get_product();
		$parts   = array();
		if ( $product instanceof WC_Product_Variation ) {
			foreach ( $product->get_variation_attributes() as $key => $value ) {
				$value = (string) $value;
				if ( '' === $value ) { continue; }
				$taxonomy = str_replace( 'attribute_', '', (string) $key );
				if ( taxonomy_exists( $taxonomy ) ) {
					$term = get_term_by( 'slug', $value, $taxonomy );
					if ( $term && ! is_wp_error( $term ) ) { $value = $term->name; }
				}
				$parts[] = $value;
			}
		}
		if ( ! $parts ) {
			foreach ( $item->get_meta_data() as $meta ) {
				$data = $meta->get_data();
				$key  = (string) ( $data['key'] ?? '' );
				if ( '' === $key || '_' === $key[0] || ! is_scalar( $data['value'] ?? null ) ) { continue; }
				$value = trim( wp_strip_all_tags( (string) $data['value'] ) );
				if ( '' !== $value ) { $parts[] = $value; }
			}
		}
		return implode( ' · ', array_unique( $parts ) );
	}

	/**
	 * Página liviana del enlace 📷 cuando la línea tiene foto propia de variación. true si ya la sirvió.
	 * og:image = foto exacta de la variación; título con el color; botón/redirección a la ficha con el atributo elegido.
	 */
	private static function variation_preview( WC_Order $order, int $item_id ): bool {
		$item = $order->get_item( $item_id );
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return false;
		}
		$photo = self::variation_photo( $item );
		if ( '' === $photo ) {
			return false;
		}
		$target = self::product_target( $order, $item_id );
		if ( '' === $target ) {
			return false;
		}

		$product = $item->get_product();
		$parent  = $product instanceof WC_Product_Variation ? wc_get_product( $product->get_parent_id() ) : null;
		$base    = $parent ? wp_strip_all_tags( $parent->get_name() ) : wp_strip_all_tags( $item->get_name() );
		$label   = self::variation_label( $item );
		$title   = '' !== $label ? $base . ' · ' . $label : $base;
		$photo   = esc_url_raw( $photo );
		$self    = self::url( $order, 'p', $item_id );
		$mime    = (string) get_post_mime_type( (int) attachment_url_to_postid( $photo ) );

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-CVD-Receipt-Photo: variation' );
		$e = static fn( string $v ): string => esc_attr( $v );
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="robots" content="noindex,nofollow">'
			. '<title>' . esc_html( $title ) . ' · Casa Viva</title>'
			. '<meta property="og:type" content="product">'
			. '<meta property="og:site_name" content="Casa Viva">'
			. '<meta property="og:title" content="' . $e( $title ) . '">'
			. '<meta property="og:description" content="' . $e( '' !== $label ? 'Variación: ' . $label : $base ) . '">'
			. '<meta property="og:url" content="' . $e( $self ) . '">'
			. '<meta property="og:image" content="' . $e( $photo ) . '">'
			. '<meta property="og:image:secure_url" content="' . $e( $photo ) . '">'
			. ( $mime ? '<meta property="og:image:type" content="' . $e( $mime ) . '">' : '' )
			. '<meta property="og:image:alt" content="' . $e( $title ) . '">'
			. '<meta name="twitter:card" content="summary_large_image">'
			. '<meta name="twitter:title" content="' . $e( $title ) . '">'
			. '<meta name="twitter:image" content="' . $e( $photo ) . '">'
			. '<link rel="image_src" href="' . $e( $photo ) . '">'
			. '<link rel="canonical" href="' . $e( $target ) . '">'
			. '<style>body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#faf7f2;color:#2b2b2b;text-align:center}'
			. 'main{max-width:520px;margin:0 auto;padding:16px}img{max-width:100%;height:auto;border-radius:14px;background:#fff}'
			. 'h1{font-size:18px;margin:14px 0 6px}.v{display:inline-block;padding:4px 12px;border-radius:999px;background:#efe6d8;font-weight:600}'
			. 'a.b{display:inline-block;margin-top:16px;padding:10px 18px;border-radius:999px;background:#2f6f4f;color:#fff;text-decoration:none;font-size:15px}</style>'
			. '</head><body><main>'
			. '<img src="' . esc_url( $photo ) . '" alt="' . $e( $title ) . '">'
			. '<h1>' . esc_html( $base ) . '</h1>'
			. ( '' !== $label ? '<div class="v">' . esc_html( $label ) . '</div><br>' : '' )
			. '<a class="b" href="' . esc_url( $target ) . '">Ver en la tienda</a>'
			. '</main>'
			// Redirección amigable solo para personas (los lectores de vista previa no ejecutan JS y leen og:image).
			. '<script>(function(){var ua=navigator.userAgent||"";if(/bot|crawl|spider|preview|facebookexternalhit|whatsapp|telegram|slurp|embed/i.test(ua)){return;}setTimeout(function(){location.replace(' . wp_json_encode( $target ) . ');},1200);})();</script>'
			. '</body></html>';
		return true;
	}

	private static function map_target( WC_Order $order ): string {
		$url = esc_url_raw( (string) CVD_Shipping_Rates::order_map_url( $order ) );
		if ( ! $url ) {
			return '';
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$allowed_hosts = (array) apply_filters(
			'cvd_receipt_map_hosts',
			array( 'google.com', 'www.google.com', 'maps.google.com', 'maps.app.goo.gl', 'openstreetmap.org', 'www.openstreetmap.org' ),
			$order
		);

		return in_array( $host, $allowed_hosts, true ) ? $url : '';
	}

	private static function signature( string $type, int $order_id, int $item_id ): string {
		return substr( hash_hmac( 'sha256', $type . '|' . $order_id . '|' . $item_id, wp_salt( 'auth' ) ), 0, 12 );
	}

	private static function not_found(): void {
		status_header( 404 );
		nocache_headers();
		exit;
	}
}
