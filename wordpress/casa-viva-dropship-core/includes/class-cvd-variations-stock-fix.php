<?php
/**
 * Desplegables de variaciones sin opciones rotas.
 *
 * 10-dic-2026 (Ernesto t106u, caso Daime / edredón King #5677): con «Ocultar productos agotados»
 * activo, WooCommerce saca del selector interno las variaciones agotadas, pero el desplegable de
 * la ficha seguía listando los valores del atributo del padre (incluidos los agotados) y al tocarlos
 * rebotaba con «no hay productos que igualen tu selección». Además, un valor disponible que faltaba
 * en el atributo del padre (p. ej. «Gris y naranja») no se podía elegir.
 *
 * Este filtro deja en el desplegable SOLO los valores que tienen al menos una variación comprable
 * y en stock, e incluye los valores disponibles que falten en el atributo del padre.
 * Si ninguna variación está disponible no toca nada (WooCommerce muestra «Agotado»).
 * Solo actúa cuando woocommerce_hide_out_of_stock_items === 'yes'. No escribe datos.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'CVD_Variations_Stock_Fix' ) ) {
class CVD_Variations_Stock_Fix {

	public static function register() {
		add_filter( 'woocommerce_dropdown_variation_attribute_options_args', array( __CLASS__, 'filter_args' ), 20 );
	}

	/** Normaliza un valor de atributo para comparar (mayúsculas, tildes y espacios no importan). */
	private static function norm( $v ) {
		return sanitize_title( (string) $v );
	}

	/**
	 * Valores realmente disponibles por atributo: array( 'attribute_xxx' => array( norm => valor_crudo ) ).
	 * Un valor vacío en la variación significa «cualquiera» → se marca con '*'.
	 */
	public static function available_values( $product ) {
		$out = array();
		foreach ( $product->get_children() as $child_id ) {
			$v = wc_get_product( $child_id );
			if ( ! $v || ! $v->is_type( 'variation' ) || ! $v->is_purchasable() || ! $v->is_in_stock() ) { continue; }
			foreach ( $v->get_variation_attributes( false ) as $key => $val ) { // claves «attribute_xxx»
				$key = 'attribute_' === substr( $key, 0, 10 ) ? $key : 'attribute_' . $key;
				if ( '' === (string) $val ) { $out[ $key ]['*'] = '*'; continue; }
				$out[ $key ][ self::norm( $val ) ] = (string) $val;
			}
		}
		return $out;
	}

	public static function filter_args( $args ) {
		if ( 'yes' !== get_option( 'woocommerce_hide_out_of_stock_items' ) ) { return $args; }
		$product   = isset( $args['product'] ) ? $args['product'] : null;
		$attribute = isset( $args['attribute'] ) ? (string) $args['attribute'] : '';
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) || '' === $attribute ) { return $args; }

		$avail = self::available_values( $product );
		if ( ! $avail ) { return $args; } // todo agotado: WooCommerce muestra «Agotado», sin desplegable roto.

		$key = 'attribute_' . sanitize_title( $attribute );
		if ( empty( $avail[ $key ] ) ) { return $args; } // atributo no usado para variar
		if ( isset( $avail[ $key ]['*'] ) ) { return $args; } // alguna variación acepta «cualquiera»

		$options = ! empty( $args['options'] ) ? (array) $args['options'] : array();
		if ( ! $options ) {
			$va      = $product->get_variation_attributes();
			$options = isset( $va[ $attribute ] ) ? (array) $va[ $attribute ] : array();
		}

		$is_tax = taxonomy_exists( $attribute );
		$keep   = array();
		$seen   = array();
		foreach ( $options as $opt ) {
			$n = self::norm( $opt );
			if ( isset( $avail[ $key ][ $n ] ) ) { $keep[] = $opt; $seen[ $n ] = true; }
		}
		if ( ! $is_tax ) { // atributos personalizados: añadir los disponibles que falten en el padre
			foreach ( $avail[ $key ] as $n => $raw ) {
				if ( ! isset( $seen[ $n ] ) ) { $keep[] = $raw; }
			}
		}
		if ( $keep ) { $args['options'] = array_values( $keep ); }
		return $args;
	}
}
CVD_Variations_Stock_Fix::register();
}
