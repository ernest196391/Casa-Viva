<?php

defined( 'ABSPATH' ) || exit;

/**
 * CV-ALT-CURRU (12-dic-2026): un alt de foto que ya tiene texto no se pisa desde la API REST de WooCommerce.
 *
 * Causa encontrada: el retoque posterior a la publicación de Kevin (VPS /root/kevin-agotados-1212/retoque.mjs,
 * 12-dic 01:00 hora de Cuba) hizo PUT /wc/v3/products/<id> con images[].alt = nombre / «nombre – foto N» y
 * WooCommerce (set_product_images) sobrescribió los alts descriptivos que CV-02 había puesto a las 00:53.
 *
 * Regla: en una petición REST, si la foto ya tiene un alt no vacío y llega otro distinto, se conserva el que había.
 * Si el alt está vacío, se rellena como siempre. Fuera de la API REST (wp-admin, scripts wp eval de CV-02,
 * restaurar versiones) no cambia nada.
 */
final class CVD_Alt_Protegido {
	public static function register(): void {
		add_filter( 'update_post_metadata', array( __CLASS__, 'keep' ), 10, 4 );
	}

	/** ¿Hay que conservar el alt actual? Puro, para las pruebas. */
	public static function should_keep( bool $rest, string $current, string $incoming ): bool {
		return $rest && '' !== trim( $current ) && trim( $incoming ) !== trim( $current );
	}

	public static function keep( $check, $object_id, $meta_key, $meta_value ) {
		if ( null !== $check || '_wp_attachment_image_alt' !== $meta_key || ! is_scalar( $meta_value ) ) { return $check; }
		$rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
		if ( ! $rest ) { return $check; }
		$current = (string) get_post_meta( (int) $object_id, '_wp_attachment_image_alt', true );
		// true = «ya hecho»: WordPress no cambia el valor y WooCommerce sigue normal.
		return self::should_keep( true, $current, (string) $meta_value ) ? true : $check;
	}
}
