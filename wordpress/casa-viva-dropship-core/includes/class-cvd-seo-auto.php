<?php

defined( 'ABSPATH' ) || exit;

/**
 * 3.14.191 (11-dic-2026, SEO automático con el bot Catálogo y SEO): salida de los campos que escribe
 * /workspace/casa-viva-bots/catalogo-seo/sistema/aplicar.py. Si un producto no tiene esos metas, todo sigue igual.
 *   _cvd_seo_meta_desc / _cvd_og_desc / _cvd_texto_whatsapp: plantillas con {PRECIO_USD} {PRECIO_CUP} {ENLACE}
 *     (se rellenan con el precio y la tasa del día: CVD_Daily_Rates cup), así nunca quedan precios viejos.
 *   _cvd_og_title, _cvd_schema_extra (props extra de schema.org Product), _cvd_faq (FAQPage).
 *   Encargo 24 h (SKU MK- o _cvd_market_item_id): schema.org availability = BackOrder, no InStock.
 */
final class CVD_SEO_Auto {
	public static function register(): void {
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'structured_data' ), 30, 2 );
		add_action( 'wp_head', array( __CLASS__, 'faq_schema' ), 31 );
	}

	public static function is_market( WC_Product $p ): bool {
		$sku = (string) $p->get_sku();
		return 0 === stripos( $sku, 'MK-' ) || '' !== (string) $p->get_meta( '_cvd_market_item_id' ) || ( class_exists( 'CVD_Market_Bridge' ) && CVD_Market_Bridge::is_market_sku( $sku ) );
	}

	public static function price_usd( float $price ): string {
		return ( floor( $price ) === $price ? number_format( $price, 0, ',', '.' ) : number_format( $price, 2, ',', '.' ) ) . ' USD';
	}

	public static function price_cup( float $price ): string {
		$rate = class_exists( 'CVD_Daily_Rates' ) ? (float) ( CVD_Daily_Rates::get()['cup'] ?? 0 ) : 0;
		return $rate > 0 && $price > 0 ? number_format( (int) round( $price * $rate ), 0, ',', '.' ) . ' CUP' : '';
	}

	/** Rellena una plantilla del producto. $price/$link permiten el precio y el enlace de cada gestora. */
	public static function render( WC_Product $p, string $meta, ?float $price = null, string $link = '' ): string {
		$tpl = trim( (string) $p->get_meta( $meta ) );
		if ( '' === $tpl ) { return ''; }
		if ( null === $price ) { $price = (float) ( $p->is_type( 'variable' ) ? $p->get_variation_price( 'min' ) : $p->get_price() ); }
		$cup = self::price_cup( $price );
		$out = strtr( $tpl, array( '{PRECIO_USD}' => self::price_usd( $price ), '{PRECIO_CUP}' => $cup, '{ENLACE}' => '' !== $link ? $link : get_permalink( $p->get_id() ) ) );
		if ( '' === $cup ) { $out = preg_replace( '/\s*[·(\/,-]\s*(\)\s*)?(?=[\s.]|$)/u', '', $out ); }
		return trim( (string) $out );
	}

	public static function structured_data( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $product instanceof WC_Product ) { return $markup; }
		if ( self::is_market( $product ) && ! empty( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
			foreach ( $markup['offers'] as $i => $offer ) {
				if ( is_array( $offer ) && isset( $offer['availability'] ) && 'https://schema.org/OutOfStock' !== $offer['availability'] && 'http://schema.org/OutOfStock' !== $offer['availability'] ) {
					$markup['offers'][ $i ]['availability'] = 'https://schema.org/BackOrder';
				}
			}
		}
		$extra = json_decode( (string) $product->get_meta( '_cvd_schema_extra' ), true );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $k => $v ) {
				if ( in_array( $k, array( '@context', '@type', '@id', 'offers', 'aggregateRating', 'review', 'name', 'url', 'sku', 'image', 'price' ), true ) ) { continue; }
				$markup[ $k ] = $v;
			}
		}
		$desc = self::render( $product, '_cvd_seo_meta_desc' );
		if ( '' !== $desc && empty( $markup['description'] ) ) { $markup['description'] = $desc; }
		return $markup;
	}

	public static function faq_schema(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) { return; }
		$faq = json_decode( (string) get_post_meta( get_queried_object_id(), '_cvd_faq', true ), true );
		if ( ! is_array( $faq ) || ! $faq ) { return; }
		$items = array();
		foreach ( $faq as $q ) {
			if ( empty( $q['pregunta'] ) || empty( $q['respuesta'] ) ) { continue; }
			$items[] = array( '@type' => 'Question', 'name' => wp_strip_all_tags( (string) $q['pregunta'] ), 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_strip_all_tags( (string) $q['respuesta'] ) ) );
		}
		if ( $items ) { echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n"; }
	}
}
