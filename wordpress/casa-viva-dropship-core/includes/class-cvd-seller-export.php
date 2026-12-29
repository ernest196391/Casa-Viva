<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Exportador 1-clic a Revolico, CSV compatible con Excel (BOM UTF-8),
 * Kit de Redes Sociales y Open Graph 100 % marca blanca (cero menciones a la plataforma).
 */
final class CVD_Seller_Export {

	/** Genera título y descripción limpios para Revolico (sin URLs ni números prohibidos en el cuerpo). */
	public static function revolico_payload( WP_Post $item, WP_User $seller, float $rate ): array {
		$title = CVD_Seller_Storefront::clean( $item->post_title );
		$price = round( (float) get_post_meta( $item->ID, '_cvd_si_price', true ), 2 );
		$cup   = $rate > 0 ? (int) round( $price * $rate ) : 0;
		$desc  = trim( wp_strip_all_tags( (string) $item->post_content ) );
		// Limpiar URLs y números de 8+ dígitos para evitar bloqueos de Revolico.
		$desc = preg_replace( '#https?://\S+|www\.\S+#i', '', $desc );
		$desc = preg_replace( '/\+?\d[\d\s\-]{6,}\d/', '', $desc );
		$desc = trim( preg_replace( '/\s{2,}/', ' ', (string) $desc ) );

		$vars = CVD_Seller_Storefront::variants_of( $item->ID );
		$vtxt = '';
		if ( $vars && ! empty( $vars['options'] ) ) {
			$labels = array();
			foreach ( $vars['options'] as $o ) {
				if ( (int) ( $o['stock'] ?? 0 ) > 0 ) {
					$labels[] = $o['label'];
				}
			}
			if ( $labels ) {
				$vtxt = "\nOpciones disponibles (" . $vars['label'] . '): ' . implode( ', ', $labels ) . '.';
			}
		}

		$tiers = get_post_meta( $item->ID, '_cvd_si_wholesale', true );
		$wtxt  = '';
		if ( is_array( $tiers ) && $tiers ) {
			$parts = array();
			foreach ( $tiers as $t ) {
				$min = (int) ( $t['min_qty'] ?? 0 );
				$val = (float) ( $t['value'] ?? 0 );
				if ( $min >= 2 && $val > 0 ) {
					$parts[] = ( 'price' === ( $t['type'] ?? 'percent' ) )
						? $min . '+ uds a ' . number_format( $val, 2 ) . ' USD'
						: $min . '+ uds (' . (int) round( $val ) . ' % dto)';
				}
			}
			if ( $parts ) {
				$wtxt = "\nPrecio mayorista: " . implode( ' · ', $parts ) . '.';
			}
		}

		$rev_title = mb_substr( $title . ' - ' . number_format( $price, 2 ) . ' USD', 0, 70 );
		$lines = array(
			$title,
			'Precio: ' . number_format( $price, 2 ) . ' USD' . ( $cup > 0 ? ' (' . number_format( $cup, 0, ',', '.' ) . ' CUP)' : '' ),
		);
		if ( '' !== $desc ) { $lines[] = $desc; }
		if ( '' !== $vtxt ) { $lines[] = trim( $vtxt ); }
		if ( '' !== $wtxt ) { $lines[] = trim( $wtxt ); }
		$lines[] = 'Entrega a domicilio o recogida. Pago en efectivo o transferencia.';
		$rev_body = mb_substr( implode( "\n\n", $lines ), 0, 950 );

		$photos = array();
		foreach ( (array) get_post_meta( $item->ID, '_cvd_si_photos', true ) as $pid ) {
			$u = wp_get_attachment_image_url( (int) $pid, 'large' );
			if ( $u ) { $photos[] = $u; }
		}

		return array(
			'id'     => (int) $item->ID,
			'title'  => $rev_title,
			'body'   => $rev_body,
			'price'  => $price,
			'cup'    => $cup,
			'photos' => $photos,
		);
	}

	/** Meta tags Open Graph + Twitter 100 % marca blanca. */
	public static function og_tags( array $brand, string $url, ?array $item = null ): string {
		$title = $item ? ( $item['title'] . ' · ' . $brand['name'] ) : ( $brand['name'] . ( $brand['slogan'] ? ' · ' . $brand['slogan'] : '' ) );
		$desc  = $item
			? ( 'USD ' . number_format( (float) $item['price'], 2 ) . ( ! empty( $item['desc'] ) ? ' — ' . mb_substr( $item['desc'], 0, 140 ) : '' ) )
			: ( $brand['slogan'] ?: 'Catálogo online de ' . $brand['name'] );
		$img   = $item && ! empty( $item['imgLg'] ) ? $item['imgLg'] : ( $brand['logo'] ?: $brand['icon'] );

		$out  = '<meta property="og:type" content="' . ( $item ? 'product' : 'website' ) . '">' . "\n";
		$out .= '<meta property="og:site_name" content="' . esc_attr( $brand['name'] ) . '">' . "\n";
		$out .= '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
		$out .= '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		$out .= '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
		if ( $img ) {
			$out .= '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
		}
		$out .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
		$out .= '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
		$out .= '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n";
		return $out;
	}

	/** Descarga CSV compatible con Excel (UTF-8 BOM). Nunca exporta internal_note. */
	public static function stream_csv( string $filename, array $headers, array $rows ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		echo "\xEF\xBB\xBF";
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $headers );
		foreach ( $rows as $r ) {
			fputcsv( $out, $r );
		}
		fclose( $out );
		exit;
	}
}
