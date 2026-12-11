<?php

defined( 'ABSPATH' ) || exit;

/**
 * Editar el vale cuando el pedido ya está con el mensajero (Core 3.14.195, Ernesto 11-dic: «ni las gestoras ni las
 * dependientas pueden modificar nada del vale una vez que se entrega al mensajero»).
 *
 * Causa: CVD_Order_Edit::edit_block y CVD_Gestora_Pedidos::block_reason solo dejaban cambiar mientras la etapa del reparto
 * fuera de tienda (unassigned…to_store). En cuanto la dependienta marcaba «Entregado al mensajero» (picked_up) todo daba
 * «El mensajero ya recogió el paquete: ya no se cambia».
 *
 * Reglas nuevas (tres fases del pedido):
 *   store   — el paquete sigue en la tienda (o es una recogida abierta): como siempre.
 *   courier — el mensajero ya lo tiene (picked_up, handed_over, incidencia, operación «con mensajero»):
 *               · gestora: contacto (nombre, teléfono, dirección y referencia, día/franja, nota), forma de pago y vuelto, directo.
 *                          Productos/cantidades: SOLICITUD DE CAMBIO que aprueba una dependienta o administración.
 *               · dependienta/operador/admin: todo, directo (existencias y total se recalculan).
 *               · siempre: nota con quién/qué/antes→después y aviso al mensajero (Pa'llá + el aviso de WhatsApp que ya existe).
 *   final   — entregado, cerrado, devuelto, fallido, cancelado: cerrado. Solo administración corrige contacto
 *             (nombre, teléfono, dirección, nota) de un pedido ENTREGADO/completado; un cancelado no se toca (se reactiva).
 * No toca la zona ni la mensajería: la dirección que se edita es la calle, no el reparto (regla de pago y «Zona mal puesta» siguen igual).
 */
final class CVD_Vale_Edicion {
	public const OPEN_WC = array( 'pending', 'processing', 'on-hold' );
	public const FINAL_STAGES = array( 'delivered', 'cash_returned', 'closed', 'failed', 'returned', 'cancelled' );
	public const COURIER_STAGES = array( 'picked_up', 'handed_over', 'incident' );
	public const REQUESTS_META = '_cvd_vale_solicitudes';
	public const OPEN_FLAG = '_cvd_vale_solicitud_abierta';
	public const CHANGES_META = '_cvd_vale_cambios';
	/** Formas de pago que una gestora puede poner (las que se cobran al entregar; lo prepagado lo verifica la tienda). */
	public const GESTORA_PAY_KINDS = array( 'cash_usd', 'cash_cup', 'eur' );
	private const NS = 'casa-viva/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route( self::NS, '/sales/(?P<id>\d+)/solicitud', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'resolve_request' ), 'permission_callback' => array( 'CVD_Order_Edit', 'can_manage' ) ) );
		register_rest_route( self::NS, '/bot/vale-solicitudes', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'open_request' ), 'permission_callback' => array( 'CVD_Bot_Bridge', 'authorized' ) ) );
	}

	// ---------- Fases (cuenta pura: tests/vale-edicion.test.php) ----------

	/** store | courier | final. $stage = _cvd_delivery_status, $operation = _cvd_operation_status. */
	public static function phase( string $wc_status, string $operation, string $stage, bool $pickup ): string {
		if ( ! in_array( $wc_status, self::OPEN_WC, true ) ) { return 'final'; }
		if ( in_array( $operation, array( 'delivered', 'cancelled' ), true ) ) { return 'final'; }
		if ( $pickup ) { return 'store'; }
		if ( in_array( $stage, self::FINAL_STAGES, true ) ) { return 'final'; }
		if ( in_array( $stage, self::COURIER_STAGES, true ) || 'with_courier' === $operation ) { return 'courier'; }
		return 'store';
	}

	public static function phase_of( WC_Order $order ): string {
		return self::phase(
			(string) $order->get_status(),
			sanitize_key( (string) $order->get_meta( '_cvd_operation_status', true ) ),
			sanitize_key( (string) $order->get_meta( '_cvd_delivery_status', true ) ) ?: 'unassigned',
			'pickup' === sanitize_key( (string) $order->get_meta( '_cvd_fulfillment_type', true ) )
		);
	}

	/**
	 * Qué puede tocar cada quien en cada fase. $role: gestora | staff (dependienta/operador) | admin.
	 * Devuelve contact, money (forma de pago y vuelto), items (directo) y request (solicitud de cambio de productos).
	 */
	public static function scope( string $phase, string $role, bool $cancelled = false ): array {
		$none = array( 'contact' => false, 'money' => false, 'items' => false, 'request' => false );
		if ( 'final' === $phase ) { return ( 'admin' === $role && ! $cancelled ) ? array( 'contact' => true ) + $none : $none; }
		if ( 'gestora' === $role ) { return array( 'contact' => true, 'money' => true, 'items' => 'store' === $phase, 'request' => 'courier' === $phase ); }
		return array( 'contact' => true, 'money' => true, 'items' => true, 'request' => false );
	}

	/** Resumen de lo cambiado en palabras para el mensajero (sin teléfonos ni direcciones: eso lo ve en la tarjeta). */
	public static function summary( array $labels ): string {
		$labels = array_values( array_unique( array_filter( array_map( 'strval', $labels ) ) ) );
		if ( ! $labels ) { return ''; }
		$low = array_map( static fn( string $l ): string => mb_strtolower( $l ), $labels );
		$last = array_pop( $low );
		return $low ? implode( ', ', $low ) . ' y ' . $last : $last;
	}

	/** Texto de una solicitud para quien la aprueba. $lines [[name, from, to]], $adds [[name, qty]]. */
	public static function request_text( array $lines, array $adds, string $text = '' ): string {
		$out = array();
		foreach ( $lines as $l ) { $out[] = ( 0 === (int) $l['to'] ? 'Quitar ' . $l['name'] : $l['name'] . ': ' . (int) $l['from'] . ' → ' . (int) $l['to'] ); }
		foreach ( $adds as $a ) { $out[] = 'Añadir ' . (int) $a['qty'] . '× ' . $a['name']; }
		if ( '' !== trim( $text ) ) { $out[] = 'Pide: ' . trim( $text ); }
		return implode( '; ', $out );
	}

	// ---------- Solicitudes de cambio de productos ----------

	public static function requests_of( WC_Order $order ): array {
		$list = $order->get_meta( self::REQUESTS_META, true );
		return is_array( $list ) ? $list : array();
	}

	public static function pending_of( WC_Order $order ): array {
		return array_values( array_filter( self::requests_of( $order ), static fn( $r ) => is_array( $r ) && 'pendiente' === ( $r['status'] ?? '' ) ) );
	}

	/**
	 * La gestora (o quien sea) pide cambiar productos de un pedido que ya tiene el mensajero.
	 * $lines [itemId => cantidad nueva], $adds [[wooId, qty]], $text pedido libre («añade otra bata»).
	 * Devuelve el texto de la solicitud o WP_Error. No toca el pedido: solo lo apunta y deja nota.
	 */
	public static function create_request( WC_Order $order, int $user_id, array $lines, array $adds, string $text, string $request_id = '' ) {
		$current = array(); $names = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) { $current[ (int) $item_id ] = (int) $item->get_quantity(); $names[ (int) $item_id ] = $item->get_name(); }
		$diff = array(); $shown = array();
		foreach ( $lines as $id => $qty ) {
			$id = (int) $id; $qty = max( 0, min( 999, (int) $qty ) );
			if ( ! isset( $current[ $id ] ) ) { return new WP_Error( 'cvd_vale_req_line', 'Uno de esos productos no está en el pedido. Actualiza la página y vuelve a probar.', array( 'status' => 422 ) ); }
			if ( $qty === $current[ $id ] ) { continue; }
			$diff[] = array( 'itemId' => $id, 'qty' => $qty );
			$shown[] = array( 'name' => $names[ $id ], 'from' => $current[ $id ], 'to' => $qty );
		}
		$add = array(); $add_shown = array();
		foreach ( $adds as $a ) {
			$product = wc_get_product( absint( $a['wooId'] ?? 0 ) );
			if ( ! $product || 'publish' !== $product->get_status() ) { return new WP_Error( 'cvd_vale_req_add', 'Uno de los productos para añadir no está a la venta.', array( 'status' => 422 ) ); }
			$qty = max( 1, min( 999, (int) ( $a['qty'] ?? 1 ) ) );
			$add[] = array( 'wooId' => $product->get_id(), 'qty' => $qty );
			$add_shown[] = array( 'name' => $product->get_name(), 'qty' => $qty );
		}
		$text = mb_substr( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $text ) ) ), 0, 300 );
		if ( ! $diff && ! $add && '' === $text ) { return new WP_Error( 'cvd_vale_req_empty', 'No hay ningún cambio de productos que pedir.', array( 'status' => 422 ) ); }
		$remaining = $current;
		foreach ( $diff as $d ) { $remaining[ $d['itemId'] ] = $d['qty']; }
		if ( ! array_filter( $remaining ) && ! $add ) { return new WP_Error( 'cvd_vale_req_empty_order', 'El pedido no puede quedar sin productos. Si ya no lo quieren, cancélalo.', array( 'status' => 422 ) ); }
		$summary = self::request_text( $shown, $add_shown, $text );
		$list = self::requests_of( $order );
		$id = 's' . gmdate( 'ymdHis' ) . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 5 );
		$user = get_userdata( $user_id );
		$list[ $id ] = array( 'id' => $id, 'at' => current_time( 'mysql', true ), 'by' => $user_id, 'byName' => $user ? $user->display_name : '', 'status' => 'pendiente', 'lines' => $diff, 'add' => $add, 'text' => $text, 'summary' => $summary );
		$order->update_meta_data( self::REQUESTS_META, array_slice( $list, -15, null, true ) );
		$order->update_meta_data( self::OPEN_FLAG, '1' );
		$order->add_order_note( 'SOLICITUD DE CAMBIO de productos (' . ( $user ? $user->display_name : 'gestora' ) . ', con el pedido ya con el mensajero): ' . $summary . '. Una dependienta o administración la aprueba o la rechaza en Ventas.' );
		$order->save();
		return $summary;
	}

	/** Aprobar (aplica los cambios con CVD_Order_Edit::edit) o rechazar. Devuelve array o WP_Error. */
	public static function resolve( int $order_id, string $request_id, string $decision, int $user_id, string $note = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) { return new WP_Error( 'cvd_vale_req_order', 'Pedido no encontrado.', array( 'status' => 404 ) ); }
		if ( ! CVD_Order_Edit::staff_can( $user_id ) ) { return new WP_Error( 'cvd_vale_req_perm', 'Esta cuenta no puede resolver solicitudes.', array( 'status' => 403 ) ); }
		$list = self::requests_of( $order );
		$req = $list[ $request_id ] ?? null;
		if ( ! is_array( $req ) ) { return new WP_Error( 'cvd_vale_req_missing', 'Esa solicitud ya no existe.', array( 'status' => 404 ) ); }
		if ( 'pendiente' !== ( $req['status'] ?? '' ) ) { return new WP_Error( 'cvd_vale_req_done', 'Esa solicitud ya estaba resuelta (' . ( $req['status'] ?? '' ) . ').', array( 'status' => 409 ) ); }
		$who = get_userdata( $user_id ); $who_name = $who ? $who->display_name : 'la tienda';
		$note = mb_substr( trim( sanitize_text_field( $note ) ), 0, 200 );
		if ( 'rechazar' === $decision ) {
			$req['status'] = 'rechazada'; $req['by_resolved'] = $user_id; $req['resolvedAt'] = current_time( 'mysql', true ); $req['resolvedNote'] = $note;
			$list[ $request_id ] = $req;
			self::store_requests( $order, $list );
			$order->add_order_note( 'Solicitud de cambio RECHAZADA por ' . $who_name . ': ' . ( $req['summary'] ?? '' ) . ( '' !== $note ? ' — ' . $note : '' ) );
			$order->save();
			return array( 'ok' => true, 'status' => 'rechazada', 'message' => 'Solicitud rechazada. El pedido sigue igual.' );
		}
		if ( 'aprobar' !== $decision ) { return new WP_Error( 'cvd_vale_req_decision', 'Elige aprobar o rechazar.', array( 'status' => 422 ) ); }
		$data = array();
		if ( ! empty( $req['lines'] ) ) { $data['lines'] = $req['lines']; }
		if ( ! empty( $req['add'] ) ) { $data['add'] = $req['add']; }
		$result = $data ? CVD_Order_Edit::edit( $order_id, $data, $user_id, 'ventas' ) : array( 'ok' => true, 'changes' => array(), 'message' => 'Solicitud aprobada (era solo un texto: ' . ( $req['text'] ?? '' ) . ').' );
		$order = wc_get_order( $order_id );
		if ( is_wp_error( $result ) ) {
			$req['lastError'] = $result->get_error_message();
			$list[ $request_id ] = $req; self::store_requests( $order, $list ); $order->save();
			return $result;
		}
		$req['status'] = 'aprobada'; $req['by_resolved'] = $user_id; $req['resolvedAt'] = current_time( 'mysql', true ); $req['resolvedNote'] = $note; $req['changes'] = $result['changes'] ?? array();
		$list[ $request_id ] = $req;
		self::store_requests( $order, $list );
		$order->add_order_note( 'Solicitud de cambio APROBADA por ' . $who_name . ': ' . ( $req['summary'] ?? '' ) . ( '' !== $note ? ' — ' . $note : '' ) );
		$order->save();
		return array( 'ok' => true, 'status' => 'aprobada', 'message' => (string) ( $result['message'] ?? 'Solicitud aprobada.' ), 'total' => $result['total'] ?? null );
	}

	private static function store_requests( WC_Order $order, array $list ): void {
		$order->update_meta_data( self::REQUESTS_META, $list );
		$open = false;
		foreach ( $list as $r ) { if ( is_array( $r ) && 'pendiente' === ( $r['status'] ?? '' ) ) { $open = true; break; } }
		if ( $open ) { $order->update_meta_data( self::OPEN_FLAG, '1' ); } else { $order->delete_meta_data( self::OPEN_FLAG ); }
	}

	public static function resolve_request( WP_REST_Request $request ) {
		$p = (array) $request->get_json_params();
		$result = self::resolve( absint( $request['id'] ), sanitize_text_field( (string) ( $p['request'] ?? '' ) ), sanitize_key( (string) ( $p['decision'] ?? '' ) ), get_current_user_id(), (string) ( $p['note'] ?? '' ) );
		if ( is_wp_error( $result ) ) { return $result; }
		$response = rest_ensure_response( $result ); $response->header( 'Cache-Control', 'no-store' ); return $response;
	}

	/** Para Ventas: las pendientes de un pedido, listas para pintar. */
	public static function pending_for_panel( WC_Order $order ): array {
		return array_map( static fn( array $r ): array => array( 'id' => (string) $r['id'], 'by' => (string) ( $r['byName'] ?? '' ), 'at' => (string) ( $r['at'] ?? '' ), 'summary' => (string) ( $r['summary'] ?? '' ) ), self::pending_of( $order ) );
	}

	/** Para la gestora: sus solicitudes recientes con el estado. */
	public static function for_gestora( WC_Order $order ): array {
		return array_values( array_map( static fn( array $r ): array => array( 'id' => (string) $r['id'], 'status' => (string) $r['status'], 'summary' => (string) ( $r['summary'] ?? '' ), 'note' => (string) ( $r['resolvedNote'] ?? '' ) ), array_slice( array_filter( self::requests_of( $order ), 'is_array' ), -5 ) ) );
	}

	/** GET /bot/vale-solicitudes: solicitudes abiertas (para que el supervisor las suba a una alerta si nadie las atiende). */
	public static function open_request(): WP_REST_Response {
		$orders = wc_get_orders( array( 'limit' => 50, 'type' => 'shop_order', 'status' => self::OPEN_WC, 'meta_key' => self::OPEN_FLAG, 'meta_value' => '1', 'orderby' => 'modified', 'order' => 'DESC' ) );
		$out = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) { continue; }
			foreach ( self::pending_of( $order ) as $r ) {
				$at = strtotime( (string) ( $r['at'] ?? '' ) . ' UTC' );
				$out[] = array( 'orderId' => $order->get_id(), 'number' => $order->get_order_number(), 'request' => (string) $r['id'], 'by' => (string) ( $r['byName'] ?? '' ), 'at' => (string) ( $r['at'] ?? '' ), 'minutes' => $at ? (int) floor( ( time() - $at ) / 60 ) : null, 'summary' => (string) ( $r['summary'] ?? '' ) );
			}
		}
		$response = rest_ensure_response( array( 'solicitudes' => $out ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	// ---------- Aviso al mensajero ----------

	/**
	 * Un cambio en un vale que ya tiene mensajero: lo apunta para la tarjeta de Pa'llá, manda el aviso de Pa'llá (web push /
	 * ntfy del mensajero asignado) y deja nota. El WhatsApp al mensajero sale por el aviso de siempre (CVD_Order_Avisos →
	 * VivaBot, solo al mensajero ya asignado). Devuelve el resumen de lo avisado ('' si no había nada).
	 */
	public static function notify_courier( WC_Order $order, array $labels, string $by, string $phase ): string {
		$summary = self::summary( $labels );
		if ( '' === $summary ) { return ''; }
		$owner = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		$list = $order->get_meta( self::CHANGES_META, true );
		$list = is_array( $list ) ? $list : array();
		$entry = array( 'at' => current_time( 'mysql', true ), 'by' => $by, 'what' => $summary, 'phase' => $phase, 'push' => 'no' );
		$test = class_exists( 'CVD_Tarjeta_Carrera' ) && CVD_Tarjeta_Carrera::is_test( $order );
		if ( $owner && ! $test && class_exists( 'CVD_Palla_Push' ) ) {
			$entry['push'] = CVD_Palla_Push::aviso_vale( $order, $owner, 'Cambió: ' . $summary . '. Abre la carrera y revisa el vale antes de seguir.' ) ? 'enviado' : 'sin_aviso';
		} elseif ( $test ) { $entry['push'] = 'prueba'; }
		$list[] = $entry;
		$order->update_meta_data( self::CHANGES_META, array_slice( $list, -10 ) );
		$order->add_order_note( 'Aviso al mensajero del cambio en el vale (' . $summary . '): Pa\'llá ' . ( 'enviado' === $entry['push'] ? 'enviado' : ( 'prueba' === $entry['push'] ? 'no enviado (pedido de prueba)' : 'sin teléfono con avisos; le llega por WhatsApp y al abrir la tarjeta' ) ) . '; WhatsApp por VivaBot al mensajero asignado (aviso de siempre).' );
		$order->save();
		return $summary;
	}

	/** Cambios de las últimas 12 h para la tarjeta del mensajero. */
	public static function changes_for_card( WC_Order $order ): array {
		$list = $order->get_meta( self::CHANGES_META, true );
		if ( ! is_array( $list ) || ! $list ) { return array(); }
		$floor = time() - 12 * HOUR_IN_SECONDS;
		$out = array();
		foreach ( array_slice( $list, -3 ) as $c ) {
			if ( ! is_array( $c ) || strtotime( (string) ( $c['at'] ?? '' ) . ' UTC' ) < $floor ) { continue; }
			$out[] = array( 'at' => (string) $c['at'], 'what' => (string) ( $c['what'] ?? '' ), 'by' => (string) ( $c['by'] ?? '' ) );
		}
		return $out;
	}
}
