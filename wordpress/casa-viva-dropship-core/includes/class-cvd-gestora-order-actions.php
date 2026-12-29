<?php

defined( 'ABSPATH' ) || exit;

/**
 * 27-dic-2026 (Ernesto, t776u): la gestora EDITA o CANCELA sus pedidos activos desde la tarjeta de Pedidos
 * del Área de Gestoras (casaviva.company/area-gestoras/).
 *
 *   GET  /wp-json/casa-viva/v1/gestora/pedido/{id}/datos     datos actuales para el formulario «Editar pedido».
 *   POST /wp-json/casa-viva/v1/gestora/pedido/{id}/editar    nombre, móvil, dirección, municipio y nota.
 *   POST /wp-json/casa-viva/v1/gestora/pedido/{id}/anular    cancela con motivo opcional.
 *
 * Seguridad: sesión + nonce wp_rest (X-WP-Nonce). Anónimo → 401. Cuenta que no es gestora aprobada ni
 * administración → 403. Pedido de otra gestora → 403. Pedido ya entregado, completado, cancelado o con el
 * mensajero en camino → 409.
 * Nunca toca productos, precios, mensajería ni comisiones: si cambiar el municipio cambiaría la tarifa de
 * mensajería, ese cambio lo hace la tienda. Cancelar pasa por CVD_Order_Edit::cancel (existencias, comisión y avisos de siempre).
 */
final class CVD_Gestora_Order_Actions {
	private const NS   = 'casa-viva/v1';
	private const OPEN = array( 'pending', 'processing', 'on-hold' );
	private const COURIER_STAGES = array( 'picked_up', 'handed_over', 'on_the_way', 'incident' );
	private const FINAL_STAGES   = array( 'delivered', 'cash_returned', 'closed', 'failed', 'returned', 'cancelled' );

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$perm = array( __CLASS__, 'permission' );
		register_rest_route( self::NS, '/gestora/pedido/(?P<id>\d+)/datos', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'data_request' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/gestora/pedido/(?P<id>\d+)/editar', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'edit_request' ), 'permission_callback' => $perm ) );
		register_rest_route( self::NS, '/gestora/pedido/(?P<id>\d+)/anular', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'cancel_request' ), 'permission_callback' => $perm ) );
	}

	private static function is_admin( WP_User $user ): bool {
		return $user->exists() && ( user_can( $user, 'manage_options' ) || user_can( $user, 'manage_woocommerce' ) );
	}

	/** Sesión + nonce. Sin sesión válida → 401; con sesión pero sin ser gestora aprobada ni administración → 403. */
	public static function permission( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		if ( '' === $nonce ) { $nonce = (string) $request->get_param( '_wpnonce' ); }
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'cvd_goa_login', 'Entra en tu cuenta para cambiar pedidos.', array( 'status' => 401 ) );
		}
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'cvd_goa_nonce', 'Tu sesión caducó. Actualiza la página y vuelve a probar.', array( 'status' => 401 ) );
		}
		$user = wp_get_current_user();
		if ( self::is_admin( $user ) ) { return true; }
		if ( class_exists( 'CVD_Gestora_App' ) && CVD_Gestora_App::enabled_for( $user ) ) { return true; }
		return new WP_Error( 'cvd_goa_forbidden', 'Tu cuenta no puede cambiar pedidos.', array( 'status' => 403 ) );
	}

	/** Pedido suyo (o cualquiera si es administración); si no, WP_Error 403/404. */
	private static function own_order( int $order_id, int $user_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'cvd_goa_not_found', 'No encontramos ese pedido.', array( 'status' => 404 ) );
		}
		$user = get_userdata( $user_id );
		if ( $user instanceof WP_User && self::is_admin( $user ) ) { return $order; }
		if ( $user_id > 0 && absint( $order->get_meta( '_cvd_owner_user_id', true ) ) === $user_id ) { return $order; }
		return new WP_Error( 'cvd_goa_not_yours', 'Ese pedido no está entre los tuyos.', array( 'status' => 403 ) );
	}

	/** '' = se puede editar y cancelar; si no, el motivo. */
	public static function block_reason( WC_Order $order ): string {
		$status = (string) $order->get_status();
		if ( in_array( $status, array( 'cancelled', 'refunded', 'failed' ), true ) ) { return 'Este pedido ya está cancelado.'; }
		$op    = sanitize_key( (string) $order->get_meta( '_cvd_operation_status', true ) );
		$stage = sanitize_key( (string) $order->get_meta( '_cvd_delivery_status', true ) ) ?: 'unassigned';
		if ( class_exists( 'CVD_Delivery' ) && method_exists( 'CVD_Delivery', 'status' ) ) {
			$stage = sanitize_key( (string) CVD_Delivery::status( $order ) ) ?: $stage;
		}
		if ( 'completed' === $status || in_array( $op, array( 'delivered', 'cancelled' ), true ) || in_array( $stage, self::FINAL_STAGES, true ) || 'verified' === sanitize_key( (string) $order->get_meta( '_cvd_cash_status', true ) ) ) {
			return 'Este pedido ya se entregó o está cerrado: no se puede cambiar.';
		}
		if ( ! in_array( $status, self::OPEN, true ) ) { return 'Este pedido ya no está abierto: no se puede cambiar.'; }
		$pickup = 'pickup' === sanitize_key( (string) $order->get_meta( '_cvd_fulfillment_type', true ) );
		if ( ! $pickup && ( in_array( $stage, self::COURIER_STAGES, true ) || 'with_courier' === $op ) ) {
			return 'El mensajero ya va con el pedido: para cambiarlo o cancelarlo, escribe a la tienda.';
		}
		return '';
	}

	/** Para pintar los botones en la tarjeta. */
	public static function can_change( WC_Order $order, int $user_id ): bool {
		$own = self::own_order( $order->get_id(), $user_id );
		return $own instanceof WC_Order && '' === self::block_reason( $order );
	}

	private static function is_pickup( WC_Order $order ): bool {
		return 'pickup' === sanitize_key( (string) $order->get_meta( '_cvd_fulfillment_type', true ) );
	}

	private static function client_name( WC_Order $order ): string {
		return trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	}

	private static function payload( WC_Order $order ): array {
		$pickup = self::is_pickup( $order );
		return array(
			'id'           => $order->get_id(),
			'number'       => (string) $order->get_order_number(),
			'pickup'       => $pickup,
			'modality'     => $pickup ? 'Recogida en tienda' : 'Envío a domicilio',
			'name'         => self::client_name( $order ),
			'phone'        => (string) $order->get_billing_phone(),
			'address'      => (string) ( $order->get_shipping_address_1() ?: $order->get_billing_address_1() ),
			'municipality' => (string) ( $order->get_shipping_city() ?: $order->get_billing_city() ),
			'note'         => (string) $order->get_customer_note(),
			'canChange'    => '' === self::block_reason( $order ),
			'blockReason'  => self::block_reason( $order ),
		);
	}

	private static function guard( WP_REST_Request $request ) {
		$order = self::own_order( absint( $request['id'] ), get_current_user_id() );
		if ( is_wp_error( $order ) ) { return $order; }
		$why = self::block_reason( $order );
		if ( '' !== $why ) { return new WP_Error( 'cvd_goa_blocked', $why, array( 'status' => 409 ) ); }
		return $order;
	}

	public static function data_request( WP_REST_Request $request ) {
		$order = self::own_order( absint( $request['id'] ), get_current_user_id() );
		if ( is_wp_error( $order ) ) { return $order; }
		return self::no_cache( self::payload( $order ) );
	}

	public static function edit_request( WP_REST_Request $request ) {
		$order = self::guard( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		$in  = (array) $request->get_json_params();
		$uid = get_current_user_id();
		$txt = static fn( $k ) => array_key_exists( $k, $in ) && is_scalar( $in[ $k ] ) ? trim( (string) preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $in[ $k ] ) ) ) : null;

		$name  = $txt( 'name' );
		$phone = $txt( 'phone' );
		$addr  = $txt( 'address' );
		$muni  = $txt( 'municipality' );
		$note  = array_key_exists( 'note', $in ) && is_scalar( $in['note'] ) ? trim( sanitize_textarea_field( (string) $in['note'] ) ) : null;
		$pickup = self::is_pickup( $order );

		if ( null !== $name && '' === $name ) { return new WP_Error( 'cvd_goa_name', 'El nombre del cliente no puede quedar vacío.', array( 'status' => 422 ) ); }
		if ( null !== $name && mb_strlen( $name ) > 120 ) { $name = mb_substr( $name, 0, 120 ); }
		if ( null !== $phone ) {
			$phone = trim( (string) preg_replace( '/[^0-9+ ]/', '', $phone ) );
			if ( '' === preg_replace( '/\D/', '', $phone ) && $pickup ) { $phone = null; }
			elseif ( strlen( (string) preg_replace( '/\D/', '', $phone ) ) < 8 ) { return new WP_Error( 'cvd_goa_phone', 'El móvil necesita al menos 8 números.', array( 'status' => 422 ) ); }
		}
		if ( $pickup ) { $addr = null; $muni = null; }

		// Municipio: solo si la tarifa de mensajería no cambia (nunca se tocan precios).
		if ( null !== $muni && '' !== $muni && $muni !== (string) ( $order->get_shipping_city() ?: $order->get_billing_city() ) ) {
			if ( class_exists( 'CVD_Shipping_Rates' ) ) {
				$zone = (string) $order->get_meta( '_cvd_locality', true );
				$old_q = CVD_Shipping_Rates::quote_for_order( $order );
				$new_q = CVD_Shipping_Rates::quote( $muni, $zone, CVD_Shipping_Rates::order_size_counts( $order ) );
				$same = 'zone' === ( $new_q['status'] ?? '' ) && (int) ( $new_q['fee'] ?? -1 ) === (int) ( $old_q['fee'] ?? -2 );
				if ( ! $same && (float) $order->get_shipping_total() > 0 ) {
					return new WP_Error( 'cvd_goa_muni', 'Cambiar a ese municipio cambia la tarifa de mensajería: pídeselo a la tienda.', array( 'status' => 422 ) );
				}
				if ( ! $same && 'zone' !== ( $new_q['status'] ?? '' ) ) {
					return new WP_Error( 'cvd_goa_muni', 'No reconocemos ese municipio. Escríbelo como aparece en la lista o pídeselo a la tienda.', array( 'status' => 422 ) );
				}
			}
		} elseif ( '' === (string) $muni ) {
			$muni = null;
		}

		$before_total = (float) $order->get_total();
		$before_comm  = (string) $order->get_meta( '_cvd_commission_amount', true );
		$changes = array();

		if ( null !== $name && $name !== self::client_name( $order ) ) {
			$changes[] = 'Nombre: ' . ( self::client_name( $order ) ?: '—' ) . ' → ' . $name;
			$order->set_billing_first_name( $name );
			$order->set_billing_last_name( '' );
			if ( '' !== $order->get_shipping_first_name() || '' !== $order->get_shipping_last_name() ) {
				$order->set_shipping_first_name( $name );
				$order->set_shipping_last_name( '' );
			}
		}
		if ( null !== $phone && $phone !== (string) $order->get_billing_phone() ) {
			$changes[] = 'Móvil: ' . ( $order->get_billing_phone() ?: '—' ) . ' → ' . $phone;
			$order->set_billing_phone( $phone );
		}
		if ( null !== $addr && '' !== $addr && $addr !== (string) ( $order->get_shipping_address_1() ?: $order->get_billing_address_1() ) ) {
			$changes[] = 'Dirección: ' . ( ( $order->get_shipping_address_1() ?: $order->get_billing_address_1() ) ?: '—' ) . ' → ' . $addr;
			$order->set_billing_address_1( $addr );
			$order->set_shipping_address_1( $addr );
		}
		if ( null !== $muni && $muni !== (string) ( $order->get_shipping_city() ?: $order->get_billing_city() ) ) {
			$changes[] = 'Municipio: ' . ( ( $order->get_shipping_city() ?: $order->get_billing_city() ) ?: '—' ) . ' → ' . $muni;
			$order->set_billing_city( $muni );
			$order->set_shipping_city( $muni );
		}
		if ( null !== $note && $note !== (string) $order->get_customer_note() ) {
			$changes[] = 'Nota: ' . ( $order->get_customer_note() ?: '—' ) . ' → ' . ( $note ?: '—' );
			$order->set_customer_note( $note );
		}

		if ( $changes ) {
			$user = get_userdata( $uid );
			$who  = $user ? $user->display_name : ( 'usuario #' . $uid );
			$role = ( $user && self::is_admin( $user ) ) ? 'administración' : 'gestora';
			$order->add_order_note( 'Editado por ' . $role . ' ' . $who . ' desde el Área de Gestoras. ' . implode( '. ', $changes ) . '. Precios y comisión sin cambios.', false, true );
			$order->save();
		}
		$fresh = wc_get_order( $order->get_id() );
		// Cinturón: esta edición jamás cambia importes.
		if ( $fresh && ( abs( (float) $fresh->get_total() - $before_total ) > 0.001 || (string) $fresh->get_meta( '_cvd_commission_amount', true ) !== $before_comm ) ) {
			$fresh->add_order_note( 'Aviso: revisar importes tras edición desde el Área de Gestoras.' );
		}
		$out = self::payload( $fresh ?: $order );
		$out['ok'] = true;
		$out['changed'] = count( $changes );
		$out['message'] = $changes ? 'Listo: el pedido #' . $out['number'] . ' quedó actualizado.' : 'No había nada que cambiar.';
		$out['client'] = self::client_name( $fresh ?: $order ) ?: 'Cliente';
		return self::no_cache( $out );
	}

	public static function cancel_request( WP_REST_Request $request ) {
		$order = self::guard( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		$uid = get_current_user_id();
		$in  = (array) $request->get_json_params();
		$reason = trim( (string) preg_replace( '/\s+/', ' ', sanitize_text_field( (string) ( $in['reason'] ?? '' ) ) ) );
		if ( mb_strlen( $reason ) < 3 ) { $reason = 'Cancelado por la gestora desde su área'; }
		$reason = mb_substr( $reason, 0, 200 );
		$oid = $order->get_id();

		$stock_before = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$p = $item->get_product();
			if ( $p instanceof WC_Product && $p->managing_stock() ) { $stock_before[ $p->get_id() ] = (int) $p->get_stock_quantity(); }
		}
		$reduced_before = 'yes' === (string) $order->get_meta( '_order_stock_reduced', true );

		$lock = 'cvd_gp_lock_' . $oid;
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( time() - (int) get_option( $lock ) < 60 ) { return new WP_Error( 'cvd_goa_busy', 'Ese pedido se está cambiando ahora mismo. Espera un momento.', array( 'status' => 409 ) ); }
			update_option( $lock, time(), false );
		}
		try {
			$user = get_userdata( $uid );
			$run = static function () use ( $oid, $reason, $uid ) { return CVD_Order_Edit::cancel( $oid, $reason, $uid, 'gestora' ); };
			$result = ( $user && ! self::is_admin( $user ) ) ? CVD_Order_Edit::as_gestora( $uid, $run ) : $run();
		} finally {
			delete_option( $lock );
		}
		if ( is_wp_error( $result ) ) {
			$data = (array) $result->get_error_data();
			$status = (int) ( $data['status'] ?? 409 );
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => $status >= 400 ? $status : 409 ) );
		}
		$fresh = wc_get_order( $oid );
		if ( ! $fresh || ! $fresh->has_status( 'cancelled' ) ) {
			return new WP_Error( 'cvd_goa_cancel_failed', 'No se pudo cancelar el pedido. No cambió nada.', array( 'status' => 409 ) );
		}
		// Si WooCommerce no devolvió las existencias y estaban descontadas, se devuelven ahora.
		$reduced_after = 'yes' === (string) $fresh->get_meta( '_order_stock_reduced', true );
		if ( $reduced_before && $reduced_after && function_exists( 'wc_maybe_increase_stock_levels' ) ) {
			wc_maybe_increase_stock_levels( $oid );
			$fresh = wc_get_order( $oid );
		}
		$stock_after = array();
		foreach ( $stock_before as $pid => $qty ) {
			$p = wc_get_product( $pid );
			$stock_after[ $pid ] = $p ? (int) $p->get_stock_quantity() : null;
		}
		$user = get_userdata( $uid );
		$fresh->add_order_note( 'Cancelado por ' . ( $user && self::is_admin( $user ) ? 'administración ' : 'gestora ' ) . ( $user ? $user->display_name : '#' . $uid ) . ' desde el Área de Gestoras. Motivo: ' . $reason . '.' );
		$fresh->save();
		return self::no_cache( array(
			'ok' => true,
			'id' => $oid,
			'number' => (string) $fresh->get_order_number(),
			'status' => $fresh->get_status(),
			'stockReducedBefore' => $reduced_before,
			'stockBefore' => $stock_before,
			'stockAfter' => $stock_after,
			'message' => 'Listo: el pedido #' . $fresh->get_order_number() . ' quedó cancelado y el producto volvió al stock.',
		) );
	}

	private static function no_cache( array $data ): WP_REST_Response {
		$response = rest_ensure_response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
