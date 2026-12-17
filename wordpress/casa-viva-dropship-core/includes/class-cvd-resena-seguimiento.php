<?php

defined( 'ABSPATH' ) || exit;

/**
 * Reseña del cliente desde /seguimiento/ (resenas-seguimiento-1612; Ernesto aprobó el 16-dic-2026 a las 23:14 hora de Cuba).
 *
 * El cliente abre su enlace de seguimiento (/seguimiento/?pedido=ID&clave=CLAVE). Cuando el pedido está entregado,
 * el bloque de reseñas (la interfaz espera el diseño que apruebe Ernesto) manda aquí:
 *   POST /wp-json/casa-viva/v1/seguimiento/{id}/resena
 *        { key, estrellas_producto?, comentario_producto?, permiso_publicar?, estrellas_mensajero?, comentario_mensajero?, trustpilot_clic? }
 *   GET  /wp-json/casa-viva/v1/seguimiento/{id}/resena?key=…   → si ya opinó y si puede opinar (para pintar el bloque)
 *
 * - Ligado al token del enlace: «key» tiene que ser la clave del pedido (order_key), igual que el seguimiento en vivo.
 * - UN envío por pedido: la marca _cvd_resena_cliente se pone con add_post_meta(…, unique=true); el segundo envío recibe 409.
 * - Solo con el pedido entregado (delivered, cash_returned o closed) y como mucho 30 días después.
 * - Nace APAGADO: opción cvd_resena_seguimiento = 'si' lo enciende. Apagado, POST responde 404 y no guarda nada.
 * - Se guarda en el pedido (_cvd_resena_cliente). WordPress no tiene llave de Supabase, así que VivaBot lo copia a
 *   crm_resenas_cliente (Supabase) con las rutas del bot:
 *   GET  /bot/resenas/seguimiento/pendientes      reseñas de la página aún no copiadas
 *   POST /bot/resenas/seguimiento/{id}/copiada    marca la copia (crm_id)
 * - La reseña del producto solo se publica en la web si el cliente dio permiso y escribió un comentario.
 */
final class CVD_Resena_Seguimiento {
	private const NS = 'casa-viva/v1';
	public const META = '_cvd_resena_cliente';
	public const COPIED = '_cvd_resena_cliente_copiada';
	public const OPTION = 'cvd_resena_seguimiento';
	private const MAX_DAYS = 30;
	private const DELIVERED = array( 'delivered', 'cash_returned', 'closed' );

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function on(): bool {
		return 'si' === sanitize_key( (string) get_option( self::OPTION, 'no' ) );
	}

	public static function routes(): void {
		register_rest_route( self::NS, '/seguimiento/(?P<id>\d+)/resena', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'state' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => '__return_true' ),
		) );
		$auth = array( 'CVD_Bot_Bridge', 'authorized' );
		register_rest_route( self::NS, '/bot/resenas/seguimiento/pendientes', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'pending' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/bot/resenas/seguimiento/(?P<id>\d+)/copiada', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'copied' ), 'permission_callback' => $auth ) );
	}

	// ------------------------------------------------------------ reglas puras (tests/resena-seguimiento.test.php)

	/** Estrellas 1–5 o null si no vienen o no valen. */
	public static function stars( $v ): ?int {
		if ( null === $v || '' === $v || false === $v ) { return null; }
		if ( ! is_numeric( $v ) ) { return null; }
		$n = (int) $v;
		return ( $n >= 1 && $n <= 5 && (float) $v === (float) $n ) ? $n : null;
	}

	public static function text( $v, int $max ): string {
		$s = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $v ) : trim( strip_tags( (string) $v ) );
		return mb_substr( $s, 0, $max );
	}

	/** 'si' | 'no' | 'no_claro' | 'no_preguntado'. */
	public static function permission( $v ): string {
		if ( null === $v || '' === $v ) { return 'no_preguntado'; }
		if ( true === $v ) { return 'si'; }
		if ( false === $v ) { return 'no'; }
		$s = mb_strtolower( trim( (string) $v ) );
		if ( in_array( $s, array( '1', 'si', 'sí', 'true' ), true ) ) { return 'si'; }
		if ( in_array( $s, array( '0', 'no', 'false' ), true ) ) { return 'no'; }
		return 'no_claro';
	}

	/** Limpia lo que mandó la página. Devuelve array o el motivo del error ('vacio', 'estrellas'). */
	public static function clean( array $in ) {
		foreach ( array( 'estrellas_producto', 'estrellas_mensajero' ) as $k ) {
			if ( isset( $in[ $k ] ) && '' !== $in[ $k ] && null === self::stars( $in[ $k ] ) ) { return 'estrellas'; }
		}
		$out = array(
			'estrellas_producto'   => self::stars( $in['estrellas_producto'] ?? null ),
			'comentario_producto'  => self::text( $in['comentario_producto'] ?? '', 600 ),
			'permiso_publicar'     => self::permission( $in['permiso_publicar'] ?? null ),
			'estrellas_mensajero'  => self::stars( $in['estrellas_mensajero'] ?? null ),
			'comentario_mensajero' => self::text( $in['comentario_mensajero'] ?? '', 400 ),
			'trustpilot_clic'      => in_array( $in['trustpilot_clic'] ?? false, array( true, 1, '1', 'true', 'si' ), true ),
		);
		if ( null === $out['estrellas_producto'] && null === $out['estrellas_mensajero'] && '' === $out['comentario_producto'] && '' === $out['comentario_mensajero'] ) { return 'vacio'; }
		$out['queja'] = ( null !== $out['estrellas_producto'] && $out['estrellas_producto'] <= 2 ) || ( null !== $out['estrellas_mensajero'] && $out['estrellas_mensajero'] <= 2 );
		return $out;
	}

	// ------------------------------------------------------------ acceso por el enlace de seguimiento

	private static function authorized_order( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		$key = sanitize_text_field( (string) $request->get_param( 'key' ) );
		if ( ! $order instanceof WC_Order || ! $key || ! hash_equals( $order->get_order_key(), $key ) ) {
			return new WP_Error( 'cvd_tracking_forbidden', 'Enlace de seguimiento no válido.', array( 'status' => 403 ) );
		}
		return $order;
	}

	/** '' si puede opinar; si no, el motivo. */
	private static function why_not( WC_Order $order ): string {
		if ( '' !== (string) $order->get_meta( self::META, true ) ) { return 'ya_enviada'; }
		$status = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : '';
		$done = in_array( $status, self::DELIVERED, true ) || in_array( $order->get_status(), array( 'completed' ), true );
		if ( ! $done ) { return 'no_entregado'; }
		$at = strtotime( (string) ( $order->get_meta( '_cvd_delivered_at', true ) ?: '' ) );
		if ( $at && time() - $at > self::MAX_DAYS * DAY_IN_SECONDS ) { return 'antiguo'; }
		return '';
	}

	public static function state( WP_REST_Request $request ) {
		$order = self::authorized_order( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		$why = self::why_not( $order );
		$saved = $order->get_meta( self::META, true );
		$saved = is_array( $saved ) ? $saved : null;
		return rest_ensure_response( array(
			'activo'    => self::on(),
			'puede'     => self::on() && '' === $why,
			'motivo'    => self::on() ? $why : 'apagado',
			'yaEnviada' => null !== $saved,
			'resena'    => $saved ? array_intersect_key( $saved, array_flip( array( 'estrellas_producto', 'estrellas_mensajero' ) ) ) : null,
			'productos' => array_values( array_map( static fn( $i ) => array( 'id' => $i->get_product_id(), 'nombre' => $i->get_name() ), $order->get_items() ) ),
			'trustpilot'=> 'https://www.trustpilot.com/evaluate/casaviva.company', // Ernesto 16-dic 23:14: el botón para todos
		) );
	}

	public static function save( WP_REST_Request $request ) {
		if ( ! self::on() ) { return new WP_Error( 'cvd_resena_apagada', 'No disponible.', array( 'status' => 404 ) ); }
		$order = self::authorized_order( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		// Candado por pedido: dos envíos a la vez no pueden guardar dos veces (vale también con HPOS).
		if ( ! self::lock( $order->get_id() ) ) { return new WP_Error( 'cvd_resena_rapido', 'Espera unos segundos.', array( 'status' => 429 ) ); }
		$order = wc_get_order( $order->get_id() ); // releer dentro del candado

		$why = self::why_not( $order );
		if ( 'ya_enviada' === $why ) { return new WP_Error( 'cvd_resena_ya', 'Ya recibimos tu opinión de este pedido. ¡Gracias!', array( 'status' => 409 ) ); }
		if ( '' !== $why ) { return new WP_Error( 'cvd_resena_' . $why, 'Todavía no se puede opinar de este pedido.', array( 'status' => 409 ) ); }

		$clean = self::clean( (array) $request->get_json_params() + $request->get_params() );
		if ( 'estrellas' === $clean ) { return new WP_Error( 'cvd_resena_estrellas', 'Las estrellas van del 1 al 5.', array( 'status' => 422 ) ); }
		if ( 'vacio' === $clean ) { return new WP_Error( 'cvd_resena_vacio', 'Pon al menos una nota o un comentario.', array( 'status' => 422 ) ); }

		$product_ids = array_values( array_unique( array_map( static fn( $i ) => (int) $i->get_product_id(), $order->get_items() ) ) );
		$row = $clean + array(
			'origen'       => 'pagina',
			'productos'    => $product_ids,
			'mensajero_id' => absint( $order->get_meta( '_cvd_messenger_user_id', true ) ),
			'gestora_id'   => absint( $order->get_meta( '_cvd_owner_user_id', true ) ),
			'at'           => gmdate( 'Y-m-d H:i:s' ),
		);
		// Un solo envío por pedido (ya releído dentro del candado).
		if ( '' !== (string) $order->get_meta( self::META, true ) ) {
			self::unlock( $order->get_id() );
			return new WP_Error( 'cvd_resena_ya', 'Ya recibimos tu opinión de este pedido. ¡Gracias!', array( 'status' => 409 ) );
		}
		$order->update_meta_data( self::META, $row );
		$order->add_order_note( sprintf( 'El cliente opinó desde el seguimiento: producto %s, mensajero %s%s.',
			null === $row['estrellas_producto'] ? '—' : $row['estrellas_producto'] . '/5',
			null === $row['estrellas_mensajero'] ? '—' : $row['estrellas_mensajero'] . '/5',
			$row['queja'] ? ' (nota baja: conviene atenderle)' : '' ) );
		$order->save();
		self::unlock( $order->get_id() );
		return rest_ensure_response( array( 'ok' => true, 'mensaje' => '¡Gracias por comprar en Casa Viva!', 'trustpilot' => 'https://www.trustpilot.com/evaluate/casaviva.company' ) );
	}

	/** Candado con add_option (único por nombre en la tabla de opciones). Un candado de más de 30 s se considera abandonado. */
	private static function lock( int $order_id ): bool {
		$name = 'cvd_resena_lock_' . $order_id;
		if ( add_option( $name, (string) time(), '', 'no' ) ) { return true; }
		$t = (int) get_option( $name, 0 );
		if ( $t && time() - $t > 30 ) { delete_option( $name ); return (bool) add_option( $name, (string) time(), '', 'no' ); }
		return false;
	}

	private static function unlock( int $order_id ): void { delete_option( 'cvd_resena_lock_' . $order_id ); }

	// ------------------------------------------------------------ copia a Supabase por VivaBot

	public static function pending( WP_REST_Request $request ) {
		$orders = wc_get_orders( array( 'limit' => 100, 'meta_query' => array(
			array( 'key' => self::META, 'compare' => 'EXISTS' ),
			array( 'key' => self::COPIED, 'compare' => 'NOT EXISTS' ),
		) ) );
		$out = array();
		foreach ( $orders as $order ) {
			$r = $order->get_meta( self::META, true );
			if ( ! is_array( $r ) ) { continue; }
			$phone = preg_replace( '/\D/', '', (string) $order->get_billing_phone() );
			$out[] = array(
				'order_id' => $order->get_id(), 'order_number' => (string) $order->get_order_number(), 'phone8' => substr( $phone, -8 ),
				'gestora_id' => $r['gestora_id'] ?? 0, 'mensajero_id' => $r['mensajero_id'] ?? 0, 'producto_ids' => $r['productos'] ?? array(),
				'estrellas_producto' => $r['estrellas_producto'], 'comentario_producto' => $r['comentario_producto'], 'permiso_publicar' => $r['permiso_publicar'],
				'estrellas_mensajero' => $r['estrellas_mensajero'], 'comentario_mensajero' => $r['comentario_mensajero'],
				'origen' => 'pagina', 'trustpilot_clic' => (bool) $r['trustpilot_clic'], 'queja' => (bool) $r['queja'], 'at' => $r['at'],
			);
		}
		return rest_ensure_response( array( 'pendientes' => $out ) );
	}

	public static function copied( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		if ( ! $order instanceof WC_Order || '' === (string) $order->get_meta( self::META, true ) ) { return new WP_Error( 'cvd_order_not_found', 'Pedido sin reseña.', array( 'status' => 404 ) ); }
		$order->update_meta_data( self::COPIED, (string) ( absint( $request->get_param( 'crm_id' ) ) ?: gmdate( 'c' ) ) );
		$order->save();
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
