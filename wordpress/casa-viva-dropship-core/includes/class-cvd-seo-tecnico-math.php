<?php

defined( 'ABSPATH' ) || exit;

/**
 * CV-SEO-TEC (11-dic-2026, auditoría SEO de CV-02): cuentas puras del SEO técnico, sin WordPress,
 * para poder probarlas con: php tests/seo-tecnico.test.php
 * Las usa CVD_SEO_Tecnico (class-cvd-seo-tecnico.php), que es quien engancha todo a WordPress.
 */
final class CVD_SEO_Tecnico_Math {
	/** Bots de IA que pueden leer la tienda (robots.txt). */
	public const AI_BOTS = array( 'GPTBot', 'OAI-SearchBot', 'PerplexityBot', 'Google-Extended' );

	/** Rutas que ningún buscador debe rastrear (robots.txt). */
	public const ROBOTS_DISALLOW = array( '/carrito/', '/finalizar-compra/', '/mi-cuenta/', '/*?s=', '/*?orderby=' );

	/** Páginas privadas o de trabajo: fuera del sitemap y con noindex. */
	public const PRIVATE_SLUGS = array( 'carrito', 'finalizar-compra', 'mi-cuenta', 'area-gestoras', 'registro-gestora', 'registro-mensajero', 'area-mensajeros', 'seguimiento', 'vales' );

	public const ROBOTS_MARK = '# CVD-SEO-TEC';

	/** Canonical a sí misma: sin ?orderby, ?filter ni ningún parámetro; /page/N/ solo desde la página 2. */
	public static function canonical( string $base, int $paged = 1 ): string {
		$base = (string) preg_replace( '/[?#].*$/s', '', trim( $base ) );
		if ( '' === $base ) { return ''; }
		$base = (string) preg_replace( '#/page/\d+/?$#', '/', $base );
		$base = rtrim( $base, '/' ) . '/';
		return $paged > 1 ? $base . 'page/' . $paged . '/' : $base;
	}

	/** H1 de la ficha: el título SEO (_cvd_seo_h1) si existe; si no, el nombre del producto. */
	public static function h1( string $seo_h1, string $title ): string {
		$seo_h1 = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( $seo_h1 ) ) );
		return '' !== $seo_h1 ? $seo_h1 : $title;
	}

	/** robots.txt: añade las rutas privadas al grupo «*», los grupos de bots de IA y los sitemaps. Idempotente. */
	public static function robots( string $current, bool $public, array $sitemaps ): string {
		if ( ! $public || str_contains( $current, self::ROBOTS_MARK ) ) { return $current; }
		$lines = preg_split( '/\r?\n/', trim( $current ) ) ?: array();
		$maps = array(); $body = array();
		foreach ( $lines as $line ) {
			if ( 0 === stripos( ltrim( $line ), 'sitemap:' ) ) { $maps[] = trim( substr( ltrim( $line ), 8 ) ); continue; }
			$body[] = rtrim( $line );
		}
		while ( $body && '' === end( $body ) ) { array_pop( $body ); }
		// Grupo «*»: dónde empieza y dónde acaba.
		$start = null;
		foreach ( $body as $i => $line ) { if ( preg_match( '/^user-agent:\s*\*\s*$/i', trim( $line ) ) ) { $start = $i; break; } }
		if ( null === $start ) { $body = array_merge( array( 'User-agent: *' ), $body ? array_merge( array( '' ), $body ) : array() ); $start = 0; }
		$end = count( $body ); $seen_rule = false;
		for ( $i = $start + 1; $i < count( $body ); $i++ ) {
			$t = trim( $body[ $i ] );
			if ( preg_match( '/^user-agent:/i', $t ) && $seen_rule ) { $end = $i; break; }
			if ( '' !== $t && ! preg_match( '/^user-agent:/i', $t ) ) { $seen_rule = true; }
		}
		while ( $end > $start + 1 && '' === trim( $body[ $end - 1 ] ) ) { $end--; }
		$rules = array();
		for ( $i = $start + 1; $i < $end; $i++ ) { if ( preg_match( '/^(dis)?allow:/i', trim( $body[ $i ] ) ) ) { $rules[] = trim( $body[ $i ] ); } }
		$lower = array_map( 'strtolower', $rules );
		$add = array();
		foreach ( self::ROBOTS_DISALLOW as $path ) {
			if ( ! in_array( strtolower( 'Disallow: ' . $path ), $lower, true ) ) { $add[] = 'Disallow: ' . $path; }
		}
		$rules = array_merge( $rules, $add );
		array_splice( $body, $end, 0, $add );
		$out = implode( "\n", $body ) . "\n\n" . self::ROBOTS_MARK . ': buscadores de IA (ChatGPT, Perplexity, Google IA) pueden leer la tienda, no las páginas privadas.' . "\n";
		foreach ( self::AI_BOTS as $bot ) {
			$out .= 'User-agent: ' . $bot . "\nAllow: /\n" . implode( "\n", array_values( array_filter( $rules, static fn( $r ) => 0 !== stripos( $r, 'allow: /' ) || strlen( $r ) > 8 ) ) ) . "\n\n";
		}
		$all = array();
		foreach ( array_merge( $maps, $sitemaps ) as $m ) { $m = trim( (string) $m ); if ( '' !== $m && ! in_array( $m, $all, true ) ) { $all[] = $m; } }
		foreach ( $all as $m ) { $out .= 'Sitemap: ' . $m . "\n"; }
		return $out;
	}

	/** GTIN válido: 8, 12, 13 o 14 cifras. Si no, vacío (nunca se inventa). */
	public static function gtin( $value ): string {
		$digits = preg_replace( '/[\s-]/', '', (string) ( is_scalar( $value ) ? $value : '' ) );
		return preg_match( '/^(\d{8}|\d{12}|\d{13}|\d{14})$/', (string) $digits ) ? (string) $digits : '';
	}

	/**
	 * schema.org Product: marca como Brand, model/mpn/gtin desde _cvd_schema_extra (ya mezclado por CVD_SEO_Auto),
	 * acepta claves en español (marca, modelo), y sin AggregateRating/Review si no hay reseñas reales.
	 */
	public static function product_schema( array $markup, $extra, string $global_gtin, int $reviews ): array {
		$extra = is_array( $extra ) ? $extra : array();
		$map = array( 'marca' => 'brand', 'modelo' => 'model' );
		foreach ( $map as $es => $en ) {
			$v = $markup[ $es ] ?? $extra[ $es ] ?? null;
			unset( $markup[ $es ] );
			if ( empty( $markup[ $en ] ) && null !== $v && '' !== $v ) { $markup[ $en ] = $v; }
		}
		foreach ( array( 'brand', 'model', 'mpn' ) as $k ) {
			if ( empty( $markup[ $k ] ) && isset( $extra[ $k ] ) && '' !== $extra[ $k ] ) { $markup[ $k ] = $extra[ $k ]; }
		}
		if ( isset( $markup['brand'] ) ) {
			if ( is_string( $markup['brand'] ) ) {
				$b = trim( $markup['brand'] );
				if ( '' === $b ) { unset( $markup['brand'] ); } else { $markup['brand'] = array( '@type' => 'Brand', 'name' => $b ); }
			} elseif ( is_array( $markup['brand'] ) ) {
				if ( empty( $markup['brand']['name'] ) ) { unset( $markup['brand'] ); } elseif ( empty( $markup['brand']['@type'] ) ) { $markup['brand'] = array( '@type' => 'Brand' ) + $markup['brand']; }
			}
		}
		foreach ( array( 'model', 'mpn' ) as $k ) {
			if ( isset( $markup[ $k ] ) && is_string( $markup[ $k ] ) ) { $markup[ $k ] = trim( $markup[ $k ] ); if ( '' === $markup[ $k ] ) { unset( $markup[ $k ] ); } }
		}
		$gtin = '';
		foreach ( array( 'gtin', 'gtin14', 'gtin13', 'gtin12', 'gtin8', 'ean', 'upc' ) as $k ) {
			foreach ( array( $markup[ $k ] ?? null, $extra[ $k ] ?? null ) as $cand ) { if ( '' === $gtin && null !== $cand ) { $gtin = self::gtin( $cand ); } }
			unset( $markup[ $k ] );
		}
		if ( '' === $gtin ) { $gtin = self::gtin( $global_gtin ); }
		if ( '' !== $gtin ) { $markup['gtin'] = $gtin; }
		if ( $reviews < 1 ) { unset( $markup['aggregateRating'], $markup['review'] ); }
		return $markup;
	}

	/** Quita valores vacíos (null, '', array()) de forma recursiva. */
	public static function prune( array $data ): array {
		foreach ( $data as $k => $v ) {
			if ( is_array( $v ) ) { $v = self::prune( $v ); $data[ $k ] = $v; }
			if ( null === $v || '' === $v || array() === $v ) { unset( $data[ $k ] ); }
		}
		return array_is_list( $data ) ? array_values( $data ) : $data;
	}

	/** Lista de textos/URL desde array, JSON o texto separado por comas/saltos de línea. */
	public static function list_of( $value ): array {
		if ( is_string( $value ) ) {
			$json = json_decode( $value, true );
			$value = is_array( $json ) ? $json : preg_split( '/[\r\n,]+/', $value );
		}
		return is_array( $value ) ? array_values( array_filter( array_map( static fn( $v ) => is_scalar( $v ) ? trim( (string) $v ) : '', $value ), 'strlen' ) ) : array();
	}

	/**
	 * Portada: Organization + Store (LocalBusiness) + WebSite con buscador. $biz = datos que rellena Ernesto
	 * (opción cvd_seo_negocio); todo lo vacío se omite. $site = datos ya existentes de la web (url, dirección, geo, logo).
	 */
	public static function home_graph( array $biz, array $site ): array {
		$url = (string) ( $site['url'] ?? '' );
		$name = trim( (string) ( $biz['nombre'] ?? '' ) ) ?: (string) ( $site['name'] ?? 'Casa Viva' );
		$logo = trim( (string) ( $biz['logo'] ?? '' ) ) ?: (string) ( $site['logo'] ?? '' );
		$phone = trim( (string) ( $biz['telefono'] ?? '' ) );
		$email = trim( (string) ( $biz['email'] ?? '' ) );
		$same = array_values( array_filter( self::list_of( $biz['redes'] ?? array() ), static fn( $u ) => (bool) preg_match( '#^https://#i', $u ) ) );
		$hours = self::list_of( $biz['horario'] ?? array() );
		$area = self::list_of( $biz['zona'] ?? array() ) ?: array( 'La Habana' );
		$org = array(
			'@type' => 'Organization', '@id' => $url . '#organizacion', 'name' => $name, 'url' => $url,
			'logo' => $logo, 'email' => $email, 'sameAs' => $same,
			'contactPoint' => '' !== $phone ? array( '@type' => 'ContactPoint', 'telephone' => $phone, 'contactType' => 'customer service', 'areaServed' => 'CU', 'availableLanguage' => 'es' ) : null,
		);
		$store = array(
			'@type' => 'Store', '@id' => $url . '#tienda', 'name' => $name, 'url' => $url,
			'description' => (string) ( $site['description'] ?? '' ), 'image' => $logo, 'telephone' => $phone, 'email' => $email,
			'address' => $site['address'] ?? null, 'geo' => $site['geo'] ?? null,
			'areaServed' => array_map( static fn( $a ) => array( '@type' => 'City', 'name' => $a ), $area ),
			'openingHours' => $hours, 'priceRange' => trim( (string) ( $biz['precios'] ?? '' ) ),
			'currenciesAccepted' => (string) ( $site['currencies'] ?? '' ), 'sameAs' => $same,
			'parentOrganization' => array( '@id' => $url . '#organizacion' ),
		);
		$web = array(
			'@type' => 'WebSite', '@id' => $url . '#web', 'name' => $name, 'url' => $url, 'inLanguage' => 'es',
			'publisher' => array( '@id' => $url . '#organizacion' ),
			'potentialAction' => '' !== (string) ( $site['search'] ?? '' ) ? array( '@type' => 'SearchAction', 'target' => array( '@type' => 'EntryPoint', 'urlTemplate' => (string) $site['search'] ), 'query-input' => 'required name=search_term_string' ) : null,
		);
		return array( '@context' => 'https://schema.org', '@graph' => array( self::prune( $org ), self::prune( $store ), self::prune( $web ) ) );
	}

	/** BreadcrumbList desde [[nombre, url], …]. */
	public static function breadcrumb_list( array $items ): array {
		$list = array();
		foreach ( array_values( $items ) as $n => $it ) {
			$list[] = array( '@type' => 'ListItem', 'position' => $n + 1, 'name' => trim( html_entity_decode( strip_tags( (string) $it[0] ), ENT_QUOTES, 'UTF-8' ) ), 'item' => (string) $it[1] );
		}
		return array( '@type' => 'BreadcrumbList', 'itemListElement' => $list );
	}

	/** Migas visibles (el último eslabón sin enlace). */
	public static function breadcrumb_html( array $items ): string {
		$parts = array(); $last = count( $items ) - 1;
		foreach ( array_values( $items ) as $n => $it ) {
			$name = htmlspecialchars( trim( html_entity_decode( strip_tags( (string) $it[0] ), ENT_QUOTES, 'UTF-8' ) ), ENT_QUOTES, 'UTF-8' );
			$parts[] = $n === $last ? '<span aria-current="page">' . $name . '</span>' : '<a href="' . htmlspecialchars( (string) $it[1], ENT_QUOTES, 'UTF-8' ) . '">' . $name . '</a>';
		}
		return $parts ? '<nav class="cvd-migas" aria-label="Migas de pan">' . implode( ' <span aria-hidden="true">›</span> ', $parts ) . '</nav>' : '';
	}

	/** Categoría/tienda: CollectionPage con migas e ItemList de los productos de la página. */
	public static function collection_page( string $name, string $url, string $description, array $crumbs, array $product_urls ): array {
		$items = array();
		foreach ( array_values( $product_urls ) as $n => $u ) { $items[] = array( '@type' => 'ListItem', 'position' => $n + 1, 'url' => (string) $u ); }
		return self::prune( array(
			'@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $name, 'url' => $url, 'description' => $description, 'inLanguage' => 'es',
			'breadcrumb' => $crumbs ? self::breadcrumb_list( $crumbs ) : null,
			'mainEntity' => $items ? array( '@type' => 'ItemList', 'numberOfItems' => count( $items ), 'itemListElement' => $items ) : null,
		) );
	}

	/** Título de la categoría: el propio (_cvd_seo_title_categoria) o uno descriptivo. */
	public static function category_title( string $own, string $name ): string {
		$own = trim( $own );
		return '' !== $own ? $own : trim( $name ) . ' en La Habana: precios y entrega a domicilio';
	}

	/** El tema ya pinta el H1 de la página: los H1 del contenido pasan a H2 (blog «Blog» repetido). */
	public static function demote_h1( string $html ): string {
		return (string) preg_replace( array( '#<h1(\s[^>]*)?>#i', '#</h1>#i' ), array( '<h2$1>', '</h2>' ), $html );
	}

	/** Texto plano corto para meta description. */
	public static function meta_text( string $html, int $max = 158 ): string {
		$t = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( (string) preg_replace( '/\[[^\]]+\]/', '', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( mb_strlen( $t ) <= $max ) { return $t; }
		$cut = mb_substr( $t, 0, $max - 1 );
		$word = preg_match( '/^(.*)\s/su', $cut, $m ) && mb_strlen( $m[1] ) > $max * 0.6 ? $m[1] : $cut; // corta en la última palabra entera
		return rtrim( $word, " ,.;:" ) . '…';
	}

	/** Article para entradas del blog. */
	public static function article( array $a ): array {
		return self::prune( array(
			'@context' => 'https://schema.org', '@type' => 'Article', 'headline' => mb_substr( (string) ( $a['title'] ?? '' ), 0, 110 ),
			'description' => (string) ( $a['description'] ?? '' ), 'image' => (string) ( $a['image'] ?? '' ),
			'datePublished' => (string) ( $a['published'] ?? '' ), 'dateModified' => (string) ( $a['modified'] ?? '' ),
			'author' => array( '@type' => 'Organization', 'name' => (string) ( $a['author'] ?? 'Casa Viva' ), 'url' => (string) ( $a['home'] ?? '' ) ),
			'publisher' => '' !== (string) ( $a['home'] ?? '' ) ? array( '@id' => $a['home'] . '#organizacion' ) : null,
			'mainEntityOfPage' => (string) ( $a['url'] ?? '' ), 'inLanguage' => 'es',
		) );
	}

	/** Sitemap de imágenes: $entries = [ [ 'loc' => url, 'images' => [ [ 'loc' => url, 'title' => texto ], … ] ], … ]. */
	public static function image_sitemap( array $entries ): string {
		$x = static fn( $s ) => htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		foreach ( $entries as $e ) {
			$imgs = array_values( array_filter( (array) ( $e['images'] ?? array() ), static fn( $i ) => ! empty( $i['loc'] ) ) );
			if ( empty( $e['loc'] ) || ! $imgs ) { continue; }
			$out .= '<url><loc>' . $x( $e['loc'] ) . '</loc>' . ( ! empty( $e['lastmod'] ) ? '<lastmod>' . $x( $e['lastmod'] ) . '</lastmod>' : '' );
			foreach ( array_slice( $imgs, 0, 10 ) as $i ) { $out .= '<image:image><image:loc>' . $x( $i['loc'] ) . '</image:loc></image:image>'; }
			$out .= "</url>\n";
		}
		return $out . '</urlset>' . "\n";
	}
}
