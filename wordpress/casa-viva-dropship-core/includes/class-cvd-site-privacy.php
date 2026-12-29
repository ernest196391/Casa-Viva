<?php

defined( 'ABSPATH' ) || exit;

/**
 * Ajustes de lanzamiento (3.13.40, revisión de la web 2026-10-11):
 * - La lista de usuarios (/wp-json/wp/v2/users) y su sitemap no se publican a visitantes.
 * - Las páginas internas (operación, caja, contabilidad, ayuda interna) no se indexan ni salen en el sitemap.
 * - En el checkout se aclara que la mensajería se paga en CUP al mensajero.
 */
final class CVD_Site_Privacy {
	/** Dirección de la tienda (schema Store); la usa también CVD_SEO_Tecnico en la portada. */
	public const ADDRESS = array( '@type' => 'PostalAddress', 'streetAddress' => 'Calle Conill A esquina 45 #864', 'addressLocality' => 'Nuevo Vedado, La Habana', 'addressRegion' => 'La Habana', 'addressCountry' => 'CU' );
	private const INTERNAL = array( 'centro-operaciones', 'inventario', 'ventas', 'contabilidad', 'mensajeria', 'contabilidad-mensajeros', 'interpretar-vale', 'ruta-cv', 'casa-viva-app', 'ayuda' );

	public static function register(): void {
		add_filter( 'rest_endpoints', array( __CLASS__, 'hide_users' ) );
		add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_exclude' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'noindex' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'cup_note' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'meta_description' ), 2 );
		add_action( 'wp', array( __CLASS__, 'swap_social_meta' ), 20 );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'structured_data' ), 20, 2 );
		add_action( 'wp_head', array( __CLASS__, 'schema_extra' ), 30 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'duplicate_canonical' ), 20, 2 );
	}

	/**
	 * 3.14.98 (auditoría del catálogo, D125): datos para Google que el cliente no ve.
	 * - Portada, «Cómo llegar» y «Cómo comprar»: la tienda (Store) con su dirección y el punto exacto del mapa
	 *   (la misma opción cvd_palla_tienda_geo que usa Pa'llá). Sin horario por días ni teléfono: no están confirmados.
	 * - Ficha de producto: migas (BreadcrumbList) Inicio › categoría › producto, para que Google las enseñe.
	 */
	public static function schema_extra(): void {
		$data = null;
		if ( is_front_page() && class_exists( 'CVD_SEO_Tecnico' ) ) {
			return; // CV-SEO-TEC: la portada lleva Organization + Store + WebSite desde CVD_SEO_Tecnico::json_ld().
		}
		if ( is_front_page() || is_page( array( 'como-llegar', 'como-comprar' ) ) ) {
			$geo = array_map( 'floatval', array_slice( explode( ',', (string) get_option( 'cvd_palla_tienda_geo', '23.1143,-82.39774' ) ), 0, 2 ) );
			$data = array(
				'@context' => 'https://schema.org', '@type' => 'Store', 'name' => 'Casa Viva', 'url' => home_url( '/' ),
				'description' => 'Tienda de artículos para el hogar en La Habana: recogida en Nuevo Vedado y mensajería a toda la ciudad.',
				'address' => self::ADDRESS,
				'currenciesAccepted' => 'USD, CUP',
			);
			if ( 2 === count( $geo ) && $geo[0] && $geo[1] ) { $data['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => $geo[0], 'longitude' => $geo[1] ); }
			$logo = get_site_icon_url( 512 );
			if ( $logo ) { $data['image'] = $logo; }
		} elseif ( function_exists( 'is_product' ) && is_product() ) {
			$items = self::product_trail( get_queried_object_id() );
			$list = array();
			foreach ( $items as $n => $it ) { $list[] = array( '@type' => 'ListItem', 'position' => $n + 1, 'name' => wp_strip_all_tags( html_entity_decode( $it[0], ENT_QUOTES, 'UTF-8' ) ), 'item' => $it[1] ); }
			$data = array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list );
		}
		if ( $data ) { echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n"; }
	}

	/** Migas de la ficha: Inicio › categoría principal › producto (JSON-LD aquí y visibles en CVD_SEO_Tecnico). */
	public static function product_trail( int $id ): array {
		$items = array( array( 'Inicio', home_url( '/' ) ) );
		foreach ( wp_get_post_terms( $id, 'product_cat' ) as $term ) {
			if ( 'bajo-pedido' === $term->slug || 'sin-categorizar' === $term->slug ) { continue; }
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) { $items[] = array( $term->name, $link ); break; }
		}
		$items[] = array( get_the_title( $id ), get_permalink( $id ) );
		return $items;
	}

	/** 3.14.98: el producto repetido (oculto, _cvd_duplicado_de) le dice a Google que el bueno es el otro. */
	public static function duplicate_canonical( $url, $post ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
			$keep = absint( get_post_meta( $post->ID, '_cvd_duplicado_de', true ) );
			if ( $keep && 'publish' === get_post_status( $keep ) ) { return get_permalink( $keep ); }
		}
		return $url;
	}

	/**
	 * 3.14.83 (auditoría del catálogo, 29-oct): texto del producto para Google (meta description), la vista previa de
	 * WhatsApp (og:description) y el schema. El aviso de bajo pedido de la descripción corta no describe nada: 688
	 * productos tenían la MISMA meta. Orden: _cvd_meta_description → descripción corta si no es un aviso → la larga →
	 * el nombre. Si queda corto, se completa con cómo se compra.
	 */
	public static function product_text( WC_Product $p ): string {
		if ( class_exists( 'CVD_SEO_Auto' ) ) { $tpl = CVD_SEO_Auto::render( $p, '_cvd_seo_meta_desc' ); if ( '' !== $tpl ) { return $tpl; } } // 3.14.191: plantilla con precio del día
		$own = trim( (string) $p->get_meta( '_cvd_meta_description' ) );
		if ( '' !== $own ) { return $own; }
		$short = self::plain( $p->get_short_description() );
		$text = self::is_notice( $short ) ? self::plain( $p->get_description() ) : $short;
		if ( '' === $text ) { $text = $p->get_name(); }
		elseif ( mb_strlen( $text ) < 40 && false === mb_stripos( $text, $p->get_name() ) ) { $text = $p->get_name() . '. ' . $text; }
		if ( mb_strlen( $text ) <= 100 ) {
			$market = class_exists( 'CVD_Market_Bridge' ) && CVD_Market_Bridge::is_market_sku( (string) $p->get_sku() );
			$text = preg_replace( '/[\s.…]+$/u', '', $text ) . '. ' . ( $market ? 'Encargo 24 h en Casa Viva: lo pedimos para ti, te confirmamos en el horario del proveedor y lo tienes en 24 h. Entrega en La Habana.' : 'En Casa Viva, La Habana: entrega a domicilio o recogida en Nuevo Vedado.' );
		}
		return $text;
	}

	/** Avisos genéricos que no dicen qué es el producto (bajo pedido y «consulta disponibilidad…»). */
	private static function is_notice( string $text ): bool {
		return '' === $text || (bool) preg_match( '/^(producto )?(bajo pedido|encargo 24 h)\b|^consulta disponibilidad, variantes/iu', $text );
	}

	private static function plain( $html ): string {
		// Sin emojis: los textos de proveedor los traen y en Google y WhatsApp quedan como cuadritos o ruido.
		$text = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', wp_strip_all_tags( strip_shortcodes( (string) $html ) ) );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/** El tema (cv_storefront_product_social_meta) usa la descripción corta: en la ficha se cambia por la nuestra. */
	public static function swap_social_meta(): void {
		if ( function_exists( 'is_product' ) && is_product() && false !== has_action( 'wp_head', 'cv_storefront_product_social_meta' ) ) {
			remove_action( 'wp_head', 'cv_storefront_product_social_meta', 5 );
			add_action( 'wp_head', array( __CLASS__, 'social_meta' ), 5 );
		}
	}

	/** Igual que el tema (mismas etiquetas y foto «large»), con el texto de product_text(). */
	public static function social_meta(): void {
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product ) { return; }
		$image = wp_get_attachment_image_url( $product->get_image_id(), 'large' );
		$og_desc = class_exists( 'CVD_SEO_Auto' ) ? CVD_SEO_Auto::render( $product, '_cvd_og_desc' ) : ''; // 3.14.191
		$description = '' !== $og_desc ? $og_desc : wp_html_excerpt( self::product_text( $product ), 200, '…' );
		$og_title = trim( (string) $product->get_meta( '_cvd_og_title' ) );
		echo '<meta property="og:type" content="product">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( '' !== $og_title ? $og_title : $product->get_name() ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( get_permalink( $product->get_id() ) ) . '">' . "\n";
		if ( $description ) { echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n"; }
		if ( $image ) { echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n"; $alt = (string) get_post_meta( $product->get_image_id(), '_wp_attachment_image_alt', true ); if ( '' !== $alt ) { echo '<meta property="og:image:alt" content="' . esc_attr( $alt ) . '">' . "\n"; } }
		$amount = (float) ( $product->is_type( 'variable' ) ? $product->get_variation_price( 'min' ) : $product->get_price() ); // 3.14.191: precio en la vista previa
		if ( $amount > 0 ) { echo '<meta property="product:price:amount" content="' . esc_attr( wc_format_decimal( $amount, 2 ) ) . '">' . "\n" . '<meta property="product:price:currency" content="USD">' . "\n"; }
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	}

	/** schema.org Product: descripción de verdad (no el aviso) y hasta 5 fotos en vez de 1. */
	public static function structured_data( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $product instanceof WC_Product ) { return $markup; }
		$short = self::plain( $product->get_short_description() );
		if ( self::is_notice( $short ) ) {
			$long = self::plain( $product->get_description() );
			$markup['description'] = '' !== $long ? $long : self::product_text( $product );
		}
		$ids = array_slice( array_values( array_filter( array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) ) ) ), 0, 5 );
		$images = array_values( array_filter( array_map( static fn( $id ) => wp_get_attachment_image_url( $id, 'large' ), $ids ) ) );
		if ( count( $images ) > 1 ) { $markup['image'] = $images; }
		return $markup;
	}

	/** Descripción para Google en productos, tienda y categorías (la portada ya trae la suya). */
	public static function meta_description(): void {
		$text = '';
		if ( function_exists( 'is_product' ) && is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			if ( $p ) { $text = self::product_text( $p ); }
		} elseif ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			$own = $term ? trim( (string) get_term_meta( $term->term_id, '_cvd_meta_categoria', true ) ) : ''; // 3.14.86: meta propia de la categoría (D125)
			$text = '' !== $own ? $own : ( $term && $term->description ? wp_strip_all_tags( $term->description ) : ( $term ? $term->name . ' para tu hogar en Casa Viva, La Habana. Entrega a domicilio o recogida en tienda.' : '' ) );
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$text = 'Tienda online de Casa Viva: artículos para el hogar, baño, cocina y decoración en La Habana. Entrega a domicilio o recogida en tienda.';
		}
		if ( '' !== $text ) { echo '<meta name="description" content="' . esc_attr( wp_html_excerpt( $text, 158, '…' ) ) . '">' . "\n"; }
	}

	public static function hide_users( array $endpoints ): array {
		if ( is_user_logged_in() ) { return $endpoints; }
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( $route, '/wp/v2/users' ) ) { unset( $endpoints[ $route ] ); }
		}
		return $endpoints;
	}

	private static function internal_ids(): array {
		$ids = array();
		foreach ( self::INTERNAL as $slug ) { $page = get_page_by_path( $slug ); if ( $page ) { $ids[] = $page->ID; } }
		return $ids;
	}

	public static function sitemap_exclude( array $args, string $post_type ): array {
		if ( 'page' === $post_type ) { $args['post__not_in'] = array_merge( $args['post__not_in'] ?? array(), self::internal_ids() ); }
		return $args;
	}

	public static function noindex( array $robots ): array {
		if ( is_page( self::INTERNAL ) ) { $robots['noindex'] = true; $robots['nofollow'] = true; }
		// 3.14.98: el repetido oculto no se indexa (sigue abriendo por su enlace de WhatsApp).
		if ( function_exists( 'is_product' ) && is_product() && get_post_meta( get_queried_object_id(), '_cvd_duplicado_de', true ) ) { $robots['noindex'] = true; }
		return $robots;
	}

	public static function cup_note(): void {
		echo '<tr class="cvd-shipping-note"><td colspan="2"><small>Los productos se pagan en USD. La mensajería se paga aparte, en CUP, al mensajero cuando te entrega.</small></td></tr>';
	}
}
