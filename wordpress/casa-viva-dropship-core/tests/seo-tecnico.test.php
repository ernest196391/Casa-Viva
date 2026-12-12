<?php
// Pruebas del SEO técnico (CV-SEO-TEC, 11-dic-2026). Se corre con: php tests/seo-tecnico.test.php  (sale con código 1 si algo falla).
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../includes/class-cvd-seo-tecnico-math.php';

$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n  quería: " . json_encode( $want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n"; }
}
$M = 'CVD_SEO_Tecnico_Math';
$H = 'https://casaviva.company/';

// 1. Canonical.
check( 'tienda limpia', $M::canonical( $H . 'tienda/' ), $H . 'tienda/' );
check( 'tienda ?orderby', $M::canonical( $H . 'tienda/?orderby=price&filter_color=azul' ), $H . 'tienda/' );
check( 'tienda página 2', $M::canonical( $H . 'tienda/?orderby=price', 2 ), $H . 'tienda/page/2/' );
check( 'página 1 sin /page/', $M::canonical( $H . 'tienda/page/3/', 1 ), $H . 'tienda/' );
check( 'categoría sin barra y con #', $M::canonical( $H . 'categoria-producto/cocina#x', 4 ), $H . 'categoria-producto/cocina/page/4/' );
check( 'vacío', $M::canonical( '' ), '' );

// 2. H1.
check( 'H1 SEO', $M::h1( 'Ventilador recargable PATIX F18 20 000 mAh', 'Ventilador recargable F18' ), 'Ventilador recargable PATIX F18 20 000 mAh' );
check( 'H1 sin meta', $M::h1( '  ', 'Ventilador recargable F18' ), 'Ventilador recargable F18' );
check( 'H1 sin HTML', $M::h1( '<b>Sartén</b>  20 cm', 'x' ), 'Sartén 20 cm' );

// 3. robots.txt (el que genera hoy WordPress + WooCommerce).
$live = "User-agent: *\nDisallow: /wp-content/uploads/wc-logs/\nDisallow: /*?add-to-cart=\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: {$H}wp-sitemap.xml\n";
$maps = array( $H . 'wp-sitemap.xml', $H . 'sitemap-imagenes.xml' );
$r = $M::robots( $live, true, $maps );
foreach ( array( '/carrito/', '/finalizar-compra/', '/mi-cuenta/', '/*?s=', '/*?orderby=' ) as $p ) {
	check( "robots * bloquea {$p}", (bool) preg_match( '#User-agent: \*\n(?:[^\n]+\n)*Disallow: ' . preg_quote( $p, '#' ) . '\n#', $r ), true );
}
foreach ( array( 'GPTBot', 'OAI-SearchBot', 'PerplexityBot', 'Google-Extended' ) as $bot ) {
	check( "robots {$bot} permitido", (bool) preg_match( '#User-agent: ' . $bot . '\nAllow: /\n(?:[^\n]+\n)*Disallow: /mi-cuenta/\n#', $r ), true );
}
check( 'robots conserva reglas de WooCommerce', str_contains( $r, "Disallow: /*?add-to-cart=\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /carrito/" ), true );
check( 'robots un solo sitemap principal', substr_count( $r, 'Sitemap: ' . $H . 'wp-sitemap.xml' ), 1 );
check( 'robots sitemap de imágenes', str_contains( $r, 'Sitemap: ' . $H . 'sitemap-imagenes.xml' ), true );
check( 'robots idempotente', $M::robots( $r, true, $maps ), $r );
check( 'robots sitio privado no se toca', $M::robots( "User-agent: *\nDisallow: /\n", false, $maps ), "User-agent: *\nDisallow: /\n" );
check( 'robots sin grupo *', str_starts_with( $M::robots( '', true, $maps ), "User-agent: *\nDisallow: /carrito/" ), true );
check( 'robots sin «Allow: /» duplicado', substr_count( $r, "Allow: /\n" ), 4 );

// 4. Páginas privadas.
foreach ( array( 'carrito', 'finalizar-compra', 'mi-cuenta', 'area-gestoras', 'registro-gestora', 'registro-mensajero', 'area-mensajeros', 'seguimiento' ) as $slug ) {
	check( "privada {$slug}", in_array( $slug, $M::PRIVATE_SLUGS, true ), true );
}
check( 'tienda no es privada', in_array( 'tienda', $M::PRIVATE_SLUGS, true ), false );
$xml = $M::image_sitemap( array(
	array( 'loc' => $H . 'producto/a/', 'lastmod' => '2026-12-11T23:16:52+00:00', 'images' => array( array( 'loc' => $H . 'wp-content/uploads/a&b.webp' ) ) ),
	array( 'loc' => $H . 'producto/sin-foto/', 'images' => array() ),
) );
check( 'sitemap imágenes: namespace', str_contains( $xml, 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' ), true );
check( 'sitemap imágenes: escapa &', str_contains( $xml, 'a&amp;b.webp' ), true );
check( 'sitemap imágenes: lastmod', str_contains( $xml, '<lastmod>2026-12-11T23:16:52+00:00</lastmod>' ), true );
check( 'sitemap imágenes: sin foto fuera', str_contains( $xml, 'sin-foto' ), false );
if ( function_exists( 'simplexml_load_string' ) ) { check( 'sitemap imágenes: XML válido', false !== simplexml_load_string( $xml ), true ); }

// 5. Product.
$base = array( '@type' => 'Product', 'name' => 'Ventilador', 'aggregateRating' => array( 'ratingValue' => 5 ), 'review' => array( array( 'x' ) ) );
$s = $M::product_schema( $base + array( 'brand' => 'PATIX' ), array( 'model' => 'F18', 'mpn' => 'PX-F18', 'gtin13' => '7 501031 311309' ), '', 0 );
check( 'sin reseñas: sin AggregateRating', isset( $s['aggregateRating'] ), false );
check( 'sin reseñas: sin Review', isset( $s['review'] ), false );
check( 'marca texto → Brand', $s['brand'] ?? null, array( '@type' => 'Brand', 'name' => 'PATIX' ) );
check( 'model', $s['model'] ?? null, 'F18' );
check( 'mpn', $s['mpn'] ?? null, 'PX-F18' );
check( 'gtin13 → gtin', $s['gtin'] ?? null, '7501031311309' );
check( 'gtin13 no se repite', isset( $s['gtin13'] ), false );
$s = $M::product_schema( $base, array( 'marca' => 'Royal', 'modelo' => 'RA12', 'gtin' => '123' ), '', 3 );
check( 'con reseñas reales se conserva', isset( $s['aggregateRating'] ), true );
check( 'marca en español', $s['brand'] ?? null, array( '@type' => 'Brand', 'name' => 'Royal' ) );
check( 'modelo en español', $s['model'] ?? null, 'RA12' );
check( 'gtin inválido fuera', isset( $s['gtin'] ), false );
check( 'sin claves en español', isset( $s['marca'] ) || isset( $s['modelo'] ), false );
$s = $M::product_schema( array( 'brand' => array( 'name' => 'HotChef' ), 'mpn' => ' ' ), null, '0012345678905', 0 );
check( 'Brand sin @type', $s['brand'], array( '@type' => 'Brand', 'name' => 'HotChef' ) );
check( 'mpn vacío fuera', isset( $s['mpn'] ), false );
check( 'GTIN de WooCommerce', $s['gtin'] ?? null, '0012345678905' );
check( 'sin gtin no se inventa', isset( $M::product_schema( array(), array(), '', 0 )['gtin'] ), false );

// 6. Portada.
$site = array( 'url' => $H, 'name' => 'Casa Viva', 'logo' => '', 'address' => array( '@type' => 'PostalAddress', 'addressCountry' => 'CU' ), 'geo' => null, 'currencies' => 'USD, CUP', 'search' => $H . '?s={search_term_string}&post_type=product' );
$g = $M::home_graph( array( 'nombre' => '', 'telefono' => '', 'email' => '', 'horario' => array(), 'redes' => array(), 'logo' => '', 'zona' => array( 'La Habana' ) ), $site );
[ $org, $store, $web ] = $g['@graph'];
check( 'vacíos omitidos: sin teléfono', isset( $store['telephone'] ) || isset( $org['contactPoint'] ), false );
check( 'vacíos omitidos: sin horario/redes/logo/email', isset( $store['openingHours'] ) || isset( $org['sameAs'] ) || isset( $org['logo'] ) || isset( $store['email'] ), false );
check( 'Store es LocalBusiness con zona La Habana', array( $store['@type'], $store['areaServed'] ), array( 'Store', array( array( '@type' => 'City', 'name' => 'La Habana' ) ) ) );
check( 'Organization', $org['@type'] . ' ' . $org['name'], 'Organization Casa Viva' );
check( 'WebSite con buscador', $web['potentialAction']['target']['urlTemplate'] ?? null, $H . '?s={search_term_string}&post_type=product' );
check( 'sin geo nulo', array_key_exists( 'geo', $store ), false );
$g = $M::home_graph( array( 'telefono' => '+53 5 000 0000', 'horario' => 'Mo-Sa 09:00-17:00', 'redes' => "https://www.facebook.com/x\nhttp://inseguro\nnoes-url", 'logo' => $H . 'logo.png' ), $site );
check( 'teléfono rellenado', $g['@graph'][1]['telephone'] ?? null, '+53 5 000 0000' );
check( 'horario texto → lista', $g['@graph'][1]['openingHours'] ?? null, array( 'Mo-Sa 09:00-17:00' ) );
check( 'redes: solo https', $g['@graph'][0]['sameAs'] ?? null, array( 'https://www.facebook.com/x' ) );
check( 'logo', $g['@graph'][0]['logo'] ?? null, $H . 'logo.png' );

// 7. Categorías.
$c = $M::collection_page( 'Cocina', $H . 'categoria-producto/cocina/', '', array( array( 'Inicio', $H ), array( 'Cocina', $H . 'categoria-producto/cocina/' ) ), array( $H . 'producto/a/', $H . 'producto/b/' ) );
check( 'CollectionPage', $c['@type'], 'CollectionPage' );
check( 'ItemList 2', array( $c['mainEntity']['@type'], $c['mainEntity']['numberOfItems'], $c['mainEntity']['itemListElement'][1]['position'] ), array( 'ItemList', 2, 2 ) );
check( 'descripción vacía omitida', isset( $c['description'] ), false );
check( 'migas en categoría', $c['breadcrumb']['itemListElement'][1]['name'], 'Cocina' );
check( 'sin productos sin ItemList', isset( $M::collection_page( 'X', $H, '', array(), array() )['mainEntity'] ), false );
check( 'título categoría', $M::category_title( '', 'Cocina' ), 'Cocina en La Habana: precios y entrega a domicilio' );
check( 'título categoría propio', $M::category_title( 'Ollas y sartenes en La Habana', 'Cocina' ), 'Ollas y sartenes en La Habana' );

// 8. Blog.
$blog = '<section class="cv-blog-index"><header><h1>Blog</h1><p>Ideas</p></header></section>';
check( 'H1 del contenido pasa a H2', $M::demote_h1( $blog ), '<section class="cv-blog-index"><header><h2>Blog</h2><p>Ideas</p></header></section>' );
check( 'H1 con atributos', $M::demote_h1( '<H1 class="t">x</H1>' ), '<h2 class="t">x</h2>' );
check( 'meta corta', $M::meta_text( '<p>Hola [caption]x[/caption]  mundo</p>' ), 'Hola x mundo' );
check( 'meta larga ≤158', mb_strlen( $M::meta_text( str_repeat( 'palabra ', 60 ) ) ) <= 158, true );
$a = $M::article( array( 'title' => 'Cómo elegir un ventilador', 'description' => '', 'image' => '', 'published' => '2026-12-11T10:00:00+00:00', 'modified' => '', 'home' => $H, 'url' => $H . 'blog/x/' ) );
check( 'Article', array( $a['@type'], $a['headline'], $a['publisher']['@id'] ), array( 'Article', 'Cómo elegir un ventilador', $H . '#organizacion' ) );
check( 'Article sin vacíos', isset( $a['image'] ) || isset( $a['dateModified'] ) || isset( $a['description'] ), false );

// 9. Migas.
$m = $M::breadcrumb_html( array( array( 'Inicio', $H ), array( 'Apagones & energía', $H . 'c/' ), array( 'Ventilador "F18"', $H . 'p/' ) ) );
check( 'migas: último sin enlace', str_contains( $m, '<span aria-current="page">Ventilador &quot;F18&quot;</span>' ), true );
check( 'migas: escapa', str_contains( $m, 'Apagones &amp; energía</a>' ), true );
check( 'migas JSON-LD', $M::breadcrumb_list( array( array( 'Inicio', $H ) ) )['itemListElement'][0], array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => $H ) );

echo ( $fails ? "FALLAN {$fails} de {$n}\n" : "OK {$n}/{$n}\n" );
exit( $fails ? 1 : 0 );
