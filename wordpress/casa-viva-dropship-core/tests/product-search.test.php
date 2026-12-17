<?php
// Pruebas del buscador de la tienda (CV-02 busqueda-1612, 16-dic-2026). Se corre con: php tests/product-search.test.php
// Usa una copia pública del catálogo (Store API, 16-dic-2026) y simula lo mínimo de WordPress/WooCommerce.
// Para comparar con la versión anterior: php tests/product-search.test.php /ruta/class-cvd-product-search-anterior.php
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['cvd_transient'] = array();
function get_transient( $k ) { return $GLOBALS['cvd_transient'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['cvd_transient'][ $k ] = $v; return true; }
function apply_filters( $tag, $value ) { return $value; }
function wp_strip_all_tags( $s ) { return trim( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', strip_tags( (string) $s ) ) ); }
function wp_trim_words( $text, $num_words = 55, $more = null ) {
	$text = wp_strip_all_tags( $text );
	$words = preg_split( "/[\n\r\t ]+/", $text, $num_words + 1, PREG_SPLIT_NO_EMPTY );
	if ( count( $words ) > $num_words ) { array_pop( $words ); }
	return implode( ' ', $words );
}
function remove_accents( $s ) {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		foreach ( array( 'a' => 'àáâãäåā', 'e' => 'èéêëē', 'i' => 'ìíîïī', 'o' => 'òóôõöō', 'u' => 'ùúûüū', 'n' => 'ñ', 'c' => 'ç', 'A' => 'ÀÁÂÃÄÅ', 'E' => 'ÈÉÊË', 'I' => 'ÌÍÎÏ', 'O' => 'ÒÓÔÕÖ', 'U' => 'ÙÚÛÜ', 'N' => 'Ñ' ) as $plain => $acc ) {
			foreach ( preg_split( '//u', $acc, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) { $map[ $ch ] = $plain; }
		}
	}
	return strtr( $s, $map );
}
function is_wp_error( $x ) { return false; }
function wp_get_post_terms( $id, $tax, $args = array() ) { $p = $GLOBALS['cvd_products'][ $id ]; return 'product_tag' === $tax ? $p['tags'] : $p['cats']; }
function wc_get_product_terms( $id, $tax, $args = array() ) {
	foreach ( $GLOBALS['cvd_products'][ $id ]['attrs'] as $a ) { if ( $a['taxonomy'] === $tax ) { return $a['options']; } }
	return array();
}
function wc_attribute_label( $name, $product = null ) { return preg_replace( '/^pa_/', '', (string) $name ); }

// Simulación de la página de resultados de la tienda (pre_get_posts).
class WP_Query {
	private $v;
	public function __construct( array $v ) { $this->v = $v; }
	public function is_main_query() { return true; }
	public function is_search() { return true; }
	public function get( $k ) { return $this->v[ $k ] ?? ''; }
	public function set( $k, $val ) { $this->v[ $k ] = $val; }
}
function is_admin() { return false; }
$GLOBALS['cvd_filters'] = array();
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['cvd_filters'][] = $tag; return true; }

function wc_get_products( $args ) { return array_values( $GLOBALS['cvd_objects'] ); }

class WP_Error {}
class CVD_Test_Attribute {
	private $a;
	public function __construct( array $a ) { $this->a = $a; }
	public function is_taxonomy() { return '' !== $this->a['taxonomy']; }
	public function get_name() { return '' !== $this->a['taxonomy'] ? $this->a['taxonomy'] : $this->a['name']; }
	public function get_options() { return $this->a['options']; }
}
class WC_Product {
	private $d;
	public function __construct( array $d ) { $this->d = $d; }
	public function get_id() { return $this->d['id']; }
	public function get_name() { return $this->d['name']; }
	public function get_sku() { return $this->d['sku']; }
	public function get_short_description() { return $this->d['short']; }
	public function get_description() { return $this->d['desc']; }
	public function get_catalog_visibility() { return 'visible'; }
	public function is_in_stock() { return $this->d['stock']; }
	public function get_attributes() { return array_map( static fn( $a ) => new CVD_Test_Attribute( $a ), $this->d['attrs'] ); }
}

$rows = json_decode( gzdecode( file_get_contents( __DIR__ . '/fixtures/product-search-catalogo-2026-12-16.json.gz' ) ), true );
foreach ( $rows as $r ) { $GLOBALS['cvd_products'][ $r['id'] ] = $r; $GLOBALS['cvd_objects'][ $r['id'] ] = new WC_Product( $r ); }

$class_file = $argv[1] ?? __DIR__ . '/../includes/class-cvd-product-search.php';
require_once $class_file;
$baseline = isset( $argv[1] );

$fails = 0; $n = 0;
function check( string $name, bool $ok, string $detail = '' ): void {
	global $fails, $n; $n++;
	if ( ! $ok ) { $fails++; }
	echo ( $ok ? 'OK    ' : 'FALLA ' ) . $name . ( $detail ? "  [{$detail}]" : '' ) . "\n";
}
function buscar( string $q, int $limit = 12 ): array { return CVD_Product_Search::search( $q, $limit ); }
function txt( array $ids ): string { return implode( ',', $ids ); }

echo 'Catálogo de prueba: ' . count( $rows ) . " productos. Clase: {$class_file}\n";

// Problema 1: el orden de las palabras y las palabras de enlace no deben cambiar el resultado (motor tolerante).
$a = buscar( 'cafetera keurig' ); $b = buscar( 'keurig cafetera' );
check( '«cafetera keurig» encuentra las 3 Keurig', ! array_diff( array( 8357, 8256, 8231 ), $a ), txt( $a ) );
check( '«keurig cafetera» da lo mismo que «cafetera keurig»', $a === $b, txt( $b ) );
foreach ( array( 'olla presion', 'olla presión' ) as $q ) {
	$r = buscar( $q );
	check( "«{$q}» encuentra ollas de presión", count( $r ) >= 5 && in_array( 11465, $r, true ), txt( $r ) );
}
$r = buscar( 'audífonos de diadema' );
check( '«audífonos de diadema» encuentra audífonos de diadema', count( $r ) >= 10 && in_array( 11229, $r, true ), count( $r ) . ' ' . txt( $r ) );
check( '«audífonos de diadema» = «diadema audifonos» (sin tilde, otro orden)', $r === buscar( 'diadema audifonos' ), txt( buscar( 'diadema audifonos' ) ) );

// Problema 3a: la FAQ no debe hacer coincidir.
$r = buscar( 'cafetera eléctrica' );
check( '«cafetera eléctrica» trae las 3 Keurig', ! array_diff( array( 8357, 8256, 8231 ), $r ), txt( $r ) );
check( '«cafetera eléctrica» NO trae la cafetera cubana 8364 (su FAQ dice «¿Sirve en cocina eléctrica? La ficha no lo indica»)', ! in_array( 8364, $r, true ), txt( $r ) );
$r = buscar( 'cafetera electrica' );
check( '«cafetera electrica» sin tilde tampoco trae 8364', ! in_array( 8364, $r, true ), txt( $r ) );
if ( method_exists( 'CVD_Product_Search', 'without_faq' ) ) {
	$faq = '<p>Intro</p><h3>Preguntas frecuentes</h3><div class="cvd-seo-faq"><h4>¿Sirve en cocina eléctrica?</h4><p>La ficha no lo indica.</p></div><h3>Medidas</h3><p>20 cm</p>';
	$c = CVD_Product_Search::without_faq( $faq );
	check( 'without_faq quita la FAQ y conserva lo de después', false === strpos( $c, 'eléctrica' ) && false !== strpos( $c, '20 cm' ) && false !== strpos( $c, 'Intro' ), $c );
}

// Problema 2: etiquetas y atributos.
$tag_only = null;
foreach ( $rows as $p ) {
	foreach ( $p['tags'] as $t ) {
		$tw = CVD_Product_Search::terms( $t );
		if ( ! $tw ) { continue; }
		$nw = array_map( array( 'CVD_Product_Search', 'stem' ), explode( ' ', CVD_Product_Search::normalize( $p['name'] . ' ' . implode( ' ', $p['cats'] ) . ' ' . $p['short'] ) ) );
		if ( array_diff( $tw, $nw ) ) { $tag_only = array( $p['id'], $t ); break 2; }
	}
}
if ( $tag_only ) {
	$r = buscar( $tag_only[1], 200 );
	check( "la etiqueta «{$tag_only[1]}» encuentra el producto {$tag_only[0]} aunque no esté en su nombre", $baseline || in_array( $tag_only[0], $r, true ), txt( array_slice( $r, 0, 12 ) ) );
}
// Etiqueta sintética: se añade una etiqueta a un producto y debe encontrarse por ella.
$GLOBALS['cvd_transient'] = array();
$pid = 8364;
$GLOBALS['cvd_products'][ $pid ]['tags'][] = 'greca italiana zorblax';
$GLOBALS['cvd_objects'][ $pid ] = new WC_Product( $GLOBALS['cvd_products'][ $pid ] );
$r = buscar( 'zorblax' );
check( 'etiqueta sintética «zorblax» en 8364: se encuentra por la etiqueta', $baseline || in_array( $pid, $r, true ), txt( $r ) );
$GLOBALS['cvd_products'][ $pid ]['tags'] = array_slice( $GLOBALS['cvd_products'][ $pid ]['tags'], 0, -1 );
$GLOBALS['cvd_products'][11465]['attrs'][] = array( 'name' => 'Material', 'taxonomy' => '', 'options' => array( 'Aluminio qwxz') );
$GLOBALS['cvd_objects'][11465] = new WC_Product( $GLOBALS['cvd_products'][11465] );
$GLOBALS['cvd_transient'] = array();
$r = buscar( 'qwxz' );
check( 'atributo propio sintético «qwxz» en 11465: se encuentra por el atributo', $baseline || in_array( 11465, $r, true ), txt( $r ) );
$GLOBALS['cvd_products'][11465]['attrs'][] = array( 'name' => 'pa_acabado', 'taxonomy' => 'pa_acabado', 'options' => array( 'Cepillado vbnmk' ) );
$GLOBALS['cvd_objects'][11465] = new WC_Product( $GLOBALS['cvd_products'][11465] );
$GLOBALS['cvd_transient'] = array();
$r = buscar( 'vbnmk' );
check( 'atributo global pa_* sintético «vbnmk» en 11465: se encuentra por el atributo', $baseline || in_array( 11465, $r, true ), txt( $r ) );
$GLOBALS['cvd_transient'] = array();

// Problema 3b: sin coincidencia completa, nada sin relación.
foreach ( array( 'bicicleta submarina espacial', 'refrigerador portatil solar', 'telefono de juguete azul' ) as $q ) {
	$r = buscar( $q, 200 );
	$main = CVD_Product_Search::terms( $q )[0];
	$bad = array();
	foreach ( $r as $id ) {
		$p = $GLOBALS['cvd_products'][ $id ];
		$hay = CVD_Product_Search::normalize( $p['name'] . ' ' . implode( ' ', $p['cats'] ) . ' ' . implode( ' ', $p['tags'] ) . ' ' . $p['short'] . ' ' . $p['desc'] );
		$ok = false;
		foreach ( explode( ' ', $hay ) as $w ) { if ( 0 === strpos( CVD_Product_Search::stem( $w ), substr( $main, 0, 4 ) ) ) { $ok = true; break; } }
		if ( ! $ok && 'telefono' === $main && preg_match( '/celular|movil/', $hay ) ) { $ok = true; }
		if ( ! $ok && 'refrigerador' === $main && preg_match( '/nevera/', $hay ) ) { $ok = true; }
		if ( ! $ok ) { $bad[] = $id; }
	}
	check( "«{$q}»: ningún resultado parcial sin la palabra principal «{$main}»", $baseline || ! $bad, count( $r ) . ' resultados; sin relación: ' . txt( $bad ) );
}
$r = buscar( 'cafetera voladora', 200 );
check( '«cafetera voladora»: siguen saliendo cafeteras (parcial relacionado)', count( $r ) > 0 && in_array( 8364, $r, true ), txt( $r ) );
$r = buscar( 'xqzwvkj plumbus' );
check( '«xqzwvkj plumbus»: vacío', array() === $r, txt( $r ) );


// Página de resultados de la tienda: sin coincidencias debe quedar vacía (WooCommerce enseña «No encontramos productos…»).
function pagina( string $q ): array {
	$GLOBALS['cvd_filters'] = array();
	$query = new WP_Query( array( 's' => $q, 'post_type' => 'product' ) );
	CVD_Product_Search::tolerant_shop_search( $query );
	return array( $query->get( 'post__in' ), in_array( 'posts_search', $GLOBALS['cvd_filters'], true ) );
}
foreach ( array( 'xqzwvkj plumbus', 'nevera voladora de chocolate xyzabc' ) as $q ) {
	list( $in, $dropped ) = pagina( $q );
	if ( ! buscar( $q, 200 ) ) {
		check( "tienda «{$q}»: sin resultados, la lista queda vacía y no vuelve la búsqueda de WordPress", $baseline || ( array( 0 ) === $in && $dropped ), 'post__in=' . json_encode( $in ) );
	} else {
		echo "NOTA  «{$q}» tiene resultados parciales: " . txt( buscar( $q, 200 ) ) . "
";
	}
}
list( $in, $dropped ) = pagina( 'olla presion' );
check( 'tienda «olla presion»: pasa los IDs del motor', is_array( $in ) && in_array( 11465, $in, true ) && $dropped, 'post__in=' . count( (array) $in ) );

// Tildes y mayúsculas siguen igual.
check( '«CAFETERA ELÉCTRICA» = «cafetera electrica»', buscar( 'CAFETERA ELÉCTRICA' ) === buscar( 'cafetera electrica' ) );
check( '«Sartén» encuentra sartenes', count( buscar( 'Sartén' ) ) > 0 );

// Rendimiento: construir el índice y buscar.
$GLOBALS['cvd_transient'] = array();
$t0 = microtime( true ); buscar( 'olla presion' ); $t1 = microtime( true );
for ( $i = 0; $i < 20; $i++ ) { buscar( 'audífonos de diadema' ); }
$t2 = microtime( true );
printf( "Tiempo: índice + búsqueda %.0f ms; búsqueda con índice en caché %.1f ms\n", ( $t1 - $t0 ) * 1000, ( $t2 - $t1 ) * 50 );

echo ( $fails ? "FALLAN {$fails} de {$n}\n" : "OK {$n}/{$n}\n" );
exit( $fails && ! $baseline ? 1 : 0 );
