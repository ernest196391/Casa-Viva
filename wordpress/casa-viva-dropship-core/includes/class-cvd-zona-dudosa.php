<?php

defined( 'ABSPATH' ) || exit;

/**
 * 11-dic-2026 (Pedri, #7411): «zona dudosa». Compara el texto de la dirección con el reparto que se cobró y avisa, sin
 * cambiar nunca la tarifa ni el pedido (solo lectura). Caso real: dirección «Miraflores nuevos» con reparto cobrado
 * «Miraflores Viejos» (2.800 CUP) y el vale no decía nada; el mensajero cobró menos de lo que le correspondía.
 *
 * Dos reglas, a propósito conservadoras (en 30 días el pedido tipo real fue 1 de 224; un aviso falso solo cuesta una mirada):
 *  - variante:      la dirección dice «<primera palabra del reparto cobrado> nuevo/viejo/norte/sur…» y esa variante no es la cobrada.
 *  - otro_reparto:  la dirección nombra OTRO reparto del mismo municipio con tarifa MAYOR (≥ 100 CUP) y no nombra el cobrado.
 *                   No cuenta si el nombre va detrás de «calle/entre/e/y/esquina…» (es una calle) ni el nombre del propio municipio.
 * Interruptor: opción cvd_zona_dudosa = no (apaga el aviso en el panel de vales y en el vale del bot).
 */
final class CVD_Zona_Dudosa {
	public const OPTION = 'cvd_zona_dudosa';
	public const MIN_DELTA = 100;
	private const QUALIFIERS = array( 'nuevo', 'nuevos', 'nueva', 'nuevas', 'viejo', 'viejos', 'vieja', 'viejas', 'norte', 'sur', 'este', 'oeste', 'alto', 'alta', 'bajo', 'baja' );
	private const STREET_WORDS = array( 'calle', 'ave', 'avenida', 'calzada', 'entre', 'e', 'y', 'esquina', 'esq', 'con', 'no', 'num', 'numero', 'camino', 'carretera', 'final' );

	public static function enabled(): bool {
		return 'no' !== get_option( self::OPTION, 'si' );
	}

	/** Minúsculas, sin acentos ni signos, espacios simples. */
	public static function fold( string $value ): string {
		$value = function_exists( 'remove_accents' ) ? remove_accents( $value ) : strtr( $value, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n' ) );
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $value ) ) ) );
	}

	/**
	 * @param array $in  municipality, zone (reparto cobrado), address (dirección + entre calles), fee (CUP cobrados)
	 * @param array $rates  filas de CVD_Shipping_Rates::rates() (municipality, zone, fee, active)
	 * @return array  lista de avisos: array( code, mentioned, charged, charged_fee, mentioned_fee, delta, text )
	 */
	public static function check( array $in, array $rates ): array {
		$municipality = self::fold( (string) ( $in['municipality'] ?? '' ) );
		$charged = self::fold( (string) ( $in['zone'] ?? '' ) );
		$address = ' ' . self::fold( (string) ( $in['address'] ?? '' ) ) . ' ';
		if ( '' === $municipality || '' === $charged || '  ' === $address ) { return array(); }
		$charged_label = (string) $in['zone'];
		$charged_fee = (int) ( $in['fee'] ?? 0 );
		$zones = array();
		foreach ( $rates as $row ) {
			if ( empty( $row['active'] ) || '' === trim( (string) ( $row['zone'] ?? '' ) ) || self::fold( (string) $row['municipality'] ) !== $municipality ) { continue; }
			$zones[ self::fold( (string) $row['zone'] ) ] = array( 'label' => (string) $row['zone'], 'fee' => (int) $row['fee'] );
		}
		if ( ! $zones ) { return array(); }
		if ( isset( $zones[ $charged ] ) ) { $charged_label = $zones[ $charged ]['label']; if ( ! $charged_fee ) { $charged_fee = $zones[ $charged ]['fee']; } }
		$out = array();

		// 1) Variante: «Miraflores nuevos» frente a «Miraflores Viejos».
		$tokens = explode( ' ', $charged );
		$family = $tokens[0];
		if ( strlen( $family ) >= 5 ) {
			$own = array_intersect( $tokens, self::QUALIFIERS );
			if ( preg_match_all( '/ ' . preg_quote( $family, '/' ) . ' (' . implode( '|', self::QUALIFIERS ) . ') /', $address, $found ) ) {
				foreach ( $found[1] as $qualifier ) {
					if ( in_array( $qualifier, $own, true ) ) { continue; }
					$mentioned = ucfirst( $family ) . ' ' . $qualifier;
					$out[] = array(
						'code' => 'variante', 'mentioned' => $mentioned, 'charged' => $charged_label, 'charged_fee' => $charged_fee, 'mentioned_fee' => 0, 'delta' => 0,
						'text' => sprintf( 'La dirección dice «%s» pero se cobró «%s»%s', $mentioned, $charged_label, $charged_fee ? ' (' . number_format( $charged_fee, 0, ',', '.' ) . ' CUP)' : '' ),
					);
					break;
				}
			}
		}

		// 2) Otro reparto del mismo municipio con tarifa mayor, nombrado en la dirección y sin nombrar el cobrado.
		if ( ! $out && false === strpos( $address, ' ' . $charged . ' ' ) ) {
			$best = null;
			foreach ( $zones as $key => $zone ) {
				if ( $key === $charged || $key === $municipality || false !== strpos( $municipality, $key ) || strlen( $key ) < 5 || $zone['fee'] - $charged_fee < self::MIN_DELTA ) { continue; }
				if ( false !== strpos( ' ' . $charged . ' ', ' ' . $key . ' ' ) || false !== strpos( ' ' . $key . ' ', ' ' . $charged . ' ' ) ) { continue; } // «El Náutico» vs «Náutico», «Nuevo Santiago» vs «Santiago»: mismo sitio
				if ( ! preg_match( '/ (\S+ )?' . preg_quote( $key, '/' ) . ' /', $address, $m, PREG_OFFSET_CAPTURE ) ) { continue; }
				$before = trim( (string) ( $m[1][0] ?? '' ) );
				if ( '' !== $before && in_array( $before, self::STREET_WORDS, true ) ) { continue; }
				// «e/ Parque y Nueva, Sevillano»: sin la palabra de antes no se puede saber; con ella como calle sí se descarta arriba.
				if ( ! $best || $zone['fee'] > $best['fee'] ) { $best = $zone; }
			}
			if ( $best ) {
				$out[] = array(
					'code' => 'otro_reparto', 'mentioned' => $best['label'], 'charged' => $charged_label, 'charged_fee' => $charged_fee, 'mentioned_fee' => $best['fee'], 'delta' => $best['fee'] - $charged_fee,
					'text' => sprintf( 'La dirección nombra «%s» (%s CUP) pero se cobró «%s»%s', $best['label'], number_format( $best['fee'], 0, ',', '.' ), $charged_label, $charged_fee ? ' (' . number_format( $charged_fee, 0, ',', '.' ) . ' CUP)' : '' ),
				);
			}
		}
		return $out;
	}

	/** Avisos de un pedido de WooCommerce (vacío si es recogida, si está apagado o si no hay nada dudoso). */
	public static function for_order( $order ): array {
		if ( ! self::enabled() || ! $order instanceof WC_Order || 'delivery' !== $order->get_meta( '_cvd_fulfillment_type', true ) ) { return array(); }
		$zone = (string) $order->get_meta( '_cvd_locality', true );
		if ( '' === trim( $zone ) || ! class_exists( 'CVD_Shipping_Rates' ) ) { return array(); }
		$address = trim( implode( ' ', array_filter( array( $order->get_shipping_address_1() ?: $order->get_billing_address_1(), $order->get_shipping_address_2() ?: $order->get_billing_address_2() ) ) ) );
		return self::check( array( 'municipality' => $order->get_billing_city(), 'zone' => $zone, 'address' => $address, 'fee' => absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) ) ), CVD_Shipping_Rates::rates() );
	}

	/** Una línea para el vale / panel («⚠️» lo pone quien la enseña). '' si no hay aviso. */
	public static function line( $order ): string {
		$warnings = self::for_order( $order );
		return $warnings ? $warnings[0]['text'] . '. Confirma el reparto con la gestora o la tienda antes de salir.' : '';
	}
}
