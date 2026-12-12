<?php

defined( 'ABSPATH' ) || exit;

/**
 * CV-SEO-TEC (11-dic-2026): arreglos SEO técnicos de la auditoría de CV-02 (bot Catálogo y SEO).
 * No hay plugin de SEO (ni Yoast ni Rank Math): todo sale de aquí, de CVD_Site_Privacy, CVD_SEO_Auto y CVD_Fichas.
 * Solo presentación: no cambia productos, precios, stock, pedidos ni permisos.
 *
 * 1. Canonical a sí misma en /tienda/, /tienda/page/N/, categorías y etiquetas (sin ?orderby, ?filter…).
 * 2. H1 de la ficha = _cvd_seo_h1 si existe (si no, el nombre). Un solo H1.
 * 3. /llms.txt (data/llms.txt o la opción cvd_llms_txt) y robots.txt con bots de IA y rutas privadas.
 * 4. Sitemap sin páginas privadas (+ noindex), lastmod en categorías y /sitemap-imagenes.xml.
 * 5. Product: brand/model/mpn/gtin desde _cvd_schema_extra; sin AggregateRating si no hay reseñas.
 * 6. Portada: Organization + Store + WebSite con buscador. Datos del negocio: opción cvd_seo_negocio (los rellena Ernesto).
 * 7. Categorías: texto largo (_cvd_texto_largo) bajo los productos, CollectionPage/ItemList, título descriptivo,
 *    categorías vacías fuera de menús/widgets y con noindex (no se borran).
 * 8. Blog: un solo H1, meta description y Article.
 * 9. Migas visibles en ficha y categorías (la ficha ya tenía BreadcrumbList y productos relacionados).
 */
final class CVD_SEO_Tecnico {
	public const OPTION_NEGOCIO = 'cvd_seo_negocio';
	public const OPTION_LLMS    = 'cvd_llms_txt';
	public const IMAGE_SITEMAP  = 'sitemap-imagenes.xml';
	private const CACHE_IMAGES  = 'cvd_seo_sitemap_imagenes';

	public static function register(): void {
		add_action( 'parse_request', array( __CLASS__, 'serve_files' ), 0 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 99, 2 );
		add_action( 'wp_head', array( __CLASS__, 'canonical' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'meta_description' ), 2 );
		add_action( 'wp_head', array( __CLASS__, 'json_ld' ), 32 );
		add_action( 'wp_head', array( __CLASS__, 'styles' ), 40 );
		add_action( 'wp', array( __CLASS__, 'swap_product_title' ), 20 );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'product_schema' ), 40, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_exclude' ), 11, 2 );
		add_filter( 'wp_sitemaps_taxonomies_entry', array( __CLASS__, 'term_lastmod' ), 10, 3 );
		add_filter( 'wp_robots', array( __CLASS__, 'noindex' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'category_title' ), 20 );
		add_action( 'woocommerce_after_shop_loop', array( __CLASS__, 'category_long_text' ), 40 );
		add_action( 'woocommerce_no_products_found', array( __CLASS__, 'category_long_text' ), 40 );
		add_action( 'woocommerce_archive_description', array( __CLASS__, 'archive_breadcrumbs' ), 5 );
		add_action( 'woocommerce_before_single_product', array( __CLASS__, 'product_breadcrumbs' ), 5 );
		add_filter( 'woocommerce_product_subcategories_hide_empty', '__return_true' );
		add_filter( 'woocommerce_product_categories_widget_args', array( __CLASS__, 'hide_empty_args' ) );
		add_filter( 'woocommerce_product_categories_widget_dropdown_args', array( __CLASS__, 'hide_empty_args' ) );
		add_filter( 'wp_get_nav_menu_items', array( __CLASS__, 'hide_empty_menu_items' ), 20 );
		add_filter( 'the_content', array( __CLASS__, 'blog_single_h1' ), 99 );
		add_action( 'save_post_product', array( __CLASS__, 'flush_image_sitemap' ) );
	}

	/* ------------------------------------------------------------ 3. archivos */

	public static function serve_files( $wp ): void {
		$req = trim( (string) ( $wp->request ?? '' ), '/' );
		if ( 'llms.txt' === $req ) {
			$text = trim( (string) get_option( self::OPTION_LLMS, '' ) );
			if ( '' === $text && is_readable( CVD_DIR . 'data/llms.txt' ) ) { $text = (string) file_get_contents( CVD_DIR . 'data/llms.txt' ); }
			if ( '' === trim( $text ) ) { return; }
			self::send( 'text/plain; charset=utf-8', $text );
		}
		if ( self::IMAGE_SITEMAP === $req && get_option( 'blog_public' ) ) {
			self::send( 'application/xml; charset=utf-8', self::image_sitemap_xml() );
		}
	}

	private static function send( string $type, string $body ): void {
		status_header( 200 );
		header( 'Content-Type: ' . $type );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- texto plano/XML ya escapado.
		exit;
	}

	public static function robots_txt( $output, $public ): string {
		return CVD_SEO_Tecnico_Math::robots( (string) $output, (bool) $public, array( home_url( '/wp-sitemap.xml' ), home_url( '/' . self::IMAGE_SITEMAP ) ) );
	}

	/* ------------------------------------------------------------ 1. canonical */

	public static function canonical(): void {
		if ( is_admin() || is_search() || ! function_exists( 'is_shop' ) ) { return; }
		$base = '';
		if ( is_shop() ) { $base = (string) get_permalink( wc_get_page_id( 'shop' ) ); }
		elseif ( is_product_category() || is_product_tag() ) { $link = get_term_link( get_queried_object() ); $base = is_wp_error( $link ) ? '' : (string) $link; }
		if ( '' === $base || is_front_page() ) { return; } // la portada ya la pone CVD_Launch_Polish
		$url = CVD_SEO_Tecnico_Math::canonical( $base, max( 1, (int) get_query_var( 'paged' ) ) );
		echo '<link rel="canonical" href="' . esc_url( $url ) . '" data-cvd-seo="canonical">' . "\n";
	}

	/* ------------------------------------------------------------ 2. H1 */

	public static function swap_product_title(): void {
		if ( function_exists( 'is_product' ) && is_product() && false !== has_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title' ) ) {
			$prio = has_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title' );
			remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title', $prio );
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_title' ), $prio );
		}
	}

	public static function product_title(): void {
		$id = get_the_ID();
		$h1 = CVD_SEO_Tecnico_Math::h1( (string) get_post_meta( $id, '_cvd_seo_h1', true ), get_the_title( $id ) );
		echo '<h1 class="product_title entry-title">' . esc_html( wp_strip_all_tags( html_entity_decode( $h1, ENT_QUOTES, 'UTF-8' ) ) ) . '</h1>';
	}

	/* ------------------------------------------------------------ 4. sitemap y noindex */

	private static function private_ids(): array {
		static $ids = null;
		if ( null !== $ids ) { return $ids; }
		$ids = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $wc ) { $id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $wc ) : 0; if ( $id > 0 ) { $ids[] = $id; } }
		foreach ( CVD_SEO_Tecnico_Math::PRIVATE_SLUGS as $slug ) { $page = get_page_by_path( $slug ); if ( $page ) { $ids[] = (int) $page->ID; } }
		return $ids = array_values( array_unique( $ids ) );
	}

	public static function sitemap_exclude( array $args, string $post_type ): array {
		if ( 'page' === $post_type ) { $args['post__not_in'] = array_values( array_unique( array_merge( $args['post__not_in'] ?? array(), self::private_ids() ) ) ); }
		return $args;
	}

	public static function term_lastmod( array $entry, $term, string $taxonomy ): array {
		if ( 'product_cat' !== $taxonomy || ! empty( $entry['lastmod'] ) ) { return $entry; }
		$term_id = is_object( $term ) ? (int) $term->term_id : (int) $term;
		$last = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => 'ids', 'no_found_rows' => true, 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'terms' => $term_id ) ) ) );
		if ( $last ) { $entry['lastmod'] = (string) get_post_modified_time( DATE_W3C, true, $last[0] ); }
		return $entry;
	}

	public static function noindex( array $robots ): array {
		if ( is_page() && in_array( (int) get_queried_object_id(), self::private_ids(), true ) ) { $robots['noindex'] = true; $robots['follow'] = true; }
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term && 0 === (int) $term->count ) { $robots['noindex'] = true; $robots['follow'] = true; }
		}
		return $robots;
	}

	public static function flush_image_sitemap(): void {
		delete_transient( self::CACHE_IMAGES );
	}

	private static function image_sitemap_xml(): string {
		$cached = get_transient( self::CACHE_IMAGES );
		if ( is_string( $cached ) && '' !== $cached ) { return $cached; }
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 5000, 'fields' => 'ids', 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true, 'has_password' => false ) );
		update_meta_cache( 'post', $ids );
		$entries = array();
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, '_cvd_duplicado_de', true ) ) { continue; }
			$att = array_filter( array_merge( array( (int) get_post_meta( $id, '_thumbnail_id', true ) ), array_map( 'intval', explode( ',', (string) get_post_meta( $id, '_product_image_gallery', true ) ) ) ) );
			$images = array();
			foreach ( array_slice( array_unique( $att ), 0, 5 ) as $a ) { $u = wp_get_attachment_url( $a ); if ( $u ) { $images[] = array( 'loc' => $u ); } }
			$entries[] = array( 'loc' => get_permalink( $id ), 'lastmod' => (string) get_post_modified_time( DATE_W3C, true, $id ), 'images' => $images );
		}
		$xml = CVD_SEO_Tecnico_Math::image_sitemap( $entries );
		set_transient( self::CACHE_IMAGES, $xml, 6 * HOUR_IN_SECONDS );
		return $xml;
	}

	/* ------------------------------------------------------------ 5. Product */

	public static function product_schema( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $product instanceof WC_Product ) { return $markup; }
		$extra = json_decode( (string) $product->get_meta( '_cvd_schema_extra' ), true );
		$gtin = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
		$reviews = (int) $product->get_review_count();
		return CVD_SEO_Tecnico_Math::product_schema( $markup, $extra, $gtin, $reviews );
	}

	/* ------------------------------------------------------------ 6 y 7. JSON-LD */

	/** Datos del negocio (Ernesto): opción cvd_seo_negocio (array o JSON). Todo vacío por defecto: nada se inventa. */
	public static function business(): array {
		$defaults = array( 'nombre' => '', 'telefono' => '', 'email' => '', 'horario' => array(), 'redes' => array(), 'logo' => '', 'zona' => array( 'La Habana' ), 'precios' => '' );
		$raw = get_option( self::OPTION_NEGOCIO, array() );
		if ( is_string( $raw ) ) { $raw = json_decode( $raw, true ); }
		return (array) apply_filters( 'cvd_seo_negocio', array_merge( $defaults, is_array( $raw ) ? $raw : array() ) );
	}

	public static function json_ld(): void {
		$data = null;
		if ( is_front_page() ) {
			$geo = array_map( 'floatval', array_slice( explode( ',', (string) get_option( 'cvd_palla_tienda_geo', '23.1143,-82.39774' ) ), 0, 2 ) );
			$data = CVD_SEO_Tecnico_Math::home_graph( self::business(), array(
				'url' => home_url( '/' ), 'name' => 'Casa Viva', 'logo' => (string) get_site_icon_url( 512 ),
				'description' => 'Tienda de artículos para el hogar en La Habana: recogida en Nuevo Vedado y mensajería a toda la ciudad.',
				'address' => CVD_Site_Privacy::ADDRESS,
				'geo' => 2 === count( $geo ) && $geo[0] && $geo[1] ? array( '@type' => 'GeoCoordinates', 'latitude' => $geo[0], 'longitude' => $geo[1] ) : null,
				'currencies' => 'USD, CUP', 'search' => home_url( '/?s={search_term_string}&post_type=product' ),
			) );
		} elseif ( function_exists( 'is_product_category' ) && ( is_product_category() || is_shop() ) && ! is_search() ) {
			global $wp_query;
			$urls = array();
			foreach ( (array) ( $wp_query->posts ?? array() ) as $p ) { $urls[] = get_permalink( $p ); }
			$paged = max( 1, (int) get_query_var( 'paged' ) );
			if ( is_shop() ) {
				$data = CVD_SEO_Tecnico_Math::collection_page( 'Tienda', CVD_SEO_Tecnico_Math::canonical( (string) get_permalink( wc_get_page_id( 'shop' ) ), $paged ), '', self::archive_trail(), $urls );
			} else {
				$term = get_queried_object();
				$link = get_term_link( $term );
				$desc = trim( (string) get_term_meta( $term->term_id, '_cvd_meta_categoria', true ) ) ?: wp_strip_all_tags( (string) $term->description );
				$data = CVD_SEO_Tecnico_Math::collection_page( wp_strip_all_tags( $term->name ), is_wp_error( $link ) ? '' : CVD_SEO_Tecnico_Math::canonical( $link, $paged ), $desc, self::archive_trail(), $urls );
			}
		} elseif ( is_singular( 'post' ) ) {
			$id = get_queried_object_id();
			$data = CVD_SEO_Tecnico_Math::article( array(
				'title' => wp_strip_all_tags( get_the_title( $id ) ), 'description' => self::post_description( $id ), 'image' => (string) get_the_post_thumbnail_url( $id, 'large' ),
				'published' => (string) get_post_time( DATE_W3C, true, $id ), 'modified' => (string) get_post_modified_time( DATE_W3C, true, $id ),
				'author' => 'Casa Viva', 'home' => home_url( '/' ), 'url' => get_permalink( $id ),
			) );
		}
		if ( $data ) { echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n"; }
	}

	/* ------------------------------------------------------------ 7. categorías */

	public static function category_title( array $parts ): array {
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term ) { $parts['title'] = CVD_SEO_Tecnico_Math::category_title( (string) get_term_meta( $term->term_id, '_cvd_seo_title_categoria', true ), wp_strip_all_tags( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) ) ); }
		}
		return $parts;
	}

	/** Texto largo de la categoría (term meta _cvd_texto_largo, lo escribe CV-02) debajo de los productos, solo en la página 1. */
	public static function category_long_text(): void {
		static $done = false;
		if ( $done || ! function_exists( 'is_product_category' ) || ! is_product_category() || (int) get_query_var( 'paged' ) > 1 ) { return; }
		$term = get_queried_object();
		$html = $term ? trim( (string) get_term_meta( $term->term_id, '_cvd_texto_largo', true ) ) : '';
		if ( '' === $html ) { return; }
		$done = true;
		echo '<section class="cvd-categoria-texto">' . wp_kses_post( wpautop( CVD_SEO_Tecnico_Math::demote_h1( $html ) ) ) . '</section>';
	}

	public static function hide_empty_args( array $args ): array {
		$args['hide_empty'] = 1;
		return $args;
	}

	public static function hide_empty_menu_items( $items ) {
		if ( is_admin() || ! is_array( $items ) ) { return $items; }
		return array_values( array_filter( $items, static function ( $item ) {
			if ( 'taxonomy' !== ( $item->type ?? '' ) || 'product_cat' !== ( $item->object ?? '' ) ) { return true; }
			$term = get_term( (int) $item->object_id, 'product_cat' );
			return $term && ! is_wp_error( $term ) && (int) $term->count > 0;
		} ) );
	}

	/* ------------------------------------------------------------ 8. blog */

	private static function is_blog_page(): bool {
		$posts_page = (int) get_option( 'page_for_posts' );
		return ( is_home() && ! is_front_page() ) || ( is_page() && ( ( $posts_page && is_page( $posts_page ) ) || is_page( 'blog' ) ) );
	}

	public static function blog_single_h1( $content ) {
		if ( ! is_string( $content ) || ! in_the_loop() || ! is_main_query() || ! ( self::is_blog_page() || is_singular( 'post' ) ) ) { return $content; }
		return CVD_SEO_Tecnico_Math::demote_h1( $content );
	}

	private static function post_description( int $id ): string {
		$own = trim( (string) get_post_meta( $id, '_cvd_meta_description', true ) );
		if ( '' !== $own ) { return $own; }
		$post = get_post( $id );
		return $post ? CVD_SEO_Tecnico_Math::meta_text( '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content ) : '';
	}

	/** Meta description del blog y sus entradas (productos, tienda, categorías y portada ya la tienen en otras clases). */
	public static function meta_description(): void {
		$text = '';
		if ( is_singular( 'post' ) ) { $text = self::post_description( get_queried_object_id() ); }
		elseif ( self::is_blog_page() ) {
			$id = is_home() ? (int) get_option( 'page_for_posts' ) : get_queried_object_id();
			$text = $id ? trim( (string) get_post_meta( $id, '_cvd_meta_description', true ) ) : '';
			if ( '' === $text ) { $text = 'Guías y consejos prácticos de Casa Viva para equipar y cuidar tu hogar en La Habana.'; }
		}
		if ( '' !== $text ) { echo '<meta name="description" content="' . esc_attr( CVD_SEO_Tecnico_Math::meta_text( $text ) ) . '" data-cvd-seo="description">' . "\n"; }
	}

	/* ------------------------------------------------------------ 9. migas */

	private static function archive_trail(): array {
		$items = array( array( 'Inicio', home_url( '/' ) ) );
		$shop = (string) get_permalink( wc_get_page_id( 'shop' ) );
		if ( is_shop() ) { $items[] = array( 'Tienda', $shop ); return $items; }
		$items[] = array( 'Tienda', $shop );
		$term = get_queried_object();
		if ( $term && ! empty( $term->term_id ) ) {
			foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc ) {
				$t = get_term( $anc, $term->taxonomy ); $l = $t && ! is_wp_error( $t ) ? get_term_link( $t ) : '';
				if ( $l && ! is_wp_error( $l ) ) { $items[] = array( $t->name, $l ); }
			}
			$l = get_term_link( $term );
			$items[] = array( $term->name, is_wp_error( $l ) ? '' : $l );
		}
		return $items;
	}

	public static function archive_breadcrumbs(): void {
		static $done = false;
		if ( $done || ! function_exists( 'is_product_category' ) || ! is_product_category() ) { return; }
		$done = true;
		echo CVD_SEO_Tecnico_Math::breadcrumb_html( self::archive_trail() ); // phpcs:ignore -- escapado en breadcrumb_html.
	}

	public static function product_breadcrumbs(): void {
		static $done = false;
		if ( $done || ! function_exists( 'is_product' ) || ! is_product() ) { return; }
		$done = true;
		echo CVD_SEO_Tecnico_Math::breadcrumb_html( CVD_Site_Privacy::product_trail( get_queried_object_id() ) ); // phpcs:ignore
	}

	public static function styles(): void {
		if ( ! function_exists( 'is_product' ) || ! ( is_product() || is_product_category() ) ) { return; }
		echo '<style id="cvd-seo-tecnico">.cvd-migas{font-size:.85rem;margin:0 0 .75rem;color:#6b6257}.cvd-migas a{color:inherit;text-decoration:underline}.cvd-categoria-texto{margin:2rem 0;line-height:1.6;max-width:72ch}</style>' . "\n";
	}
}
