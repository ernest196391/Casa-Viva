<?php
/**
 * 9-dic-2026 (Ernesto, t101s1108): pestaña «🚨 Atascados» dentro de /vales/ (solo administración: Ernesto y Lennys).
 *
 * Por qué: el #6920 estuvo 9 días «Por verificar» porque el mensajero dijo «No quiso las almohadas» y nadie lo vio.
 * Detecta solo, sin tocar nada:
 *   - espera   : pedido «En espera» hace más de 24 h
 *   - caja     : entregado con el dinero sin confirmar en la tienda hace más de 24 h
 *   - parcial  : entrega parcial avisada por el mensajero (_cvd_partial_delivery_pending = 1), pendiente de revisar
 *   - pago     : sin forma de pago
 *   - vencida  : la fecha de entrega ya pasó y el pedido sigue abierto
 *   - verificar: comisión pendiente con la marca «teléfono/correo de la propia gestora» sin revisar (pedido de +24 h;
 *                casi todos los pedidos nuevos la llevan y si no, la pestaña sería ruido)
 * Acciones (POST con nonce, solo manage_woocommerce, confirmación en el móvil y registro en _cvd_vales_audit + nota):
 *   confirmar caja (y cerrar como «Registrar dinero recibido»), quitar «teléfono de la gestora», completar,
 *   aplicar ajuste parcial (quita las líneas detectadas; reponer stock solo si se marca), descartar alerta.
 * Cancelar usa el formulario de cancelación que ya tiene el vale.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Vales_Atascados {
	public const DISMISSED = '_cvd_stuck_dismissed';
	public const REVIEWED  = '_cvd_commission_risk_reviewed';
	public const PARTIAL_PENDING = '_cvd_partial_delivery_pending';
	public const PARTIAL = '_cvd_partial_delivery';
	public const OPS = array( 'stuck_cash', 'stuck_unflag', 'stuck_complete', 'stuck_partial', 'stuck_dismiss' );
	public const LABELS = array(
		'espera'    => '⏳ En espera +24 h',
		'caja'      => '💵 Caja sin confirmar',
		'parcial'   => '📦 Entrega parcial por revisar',
		'pago'      => '💳 Sin forma de pago',
		'vencida'   => '📅 Fecha de entrega vencida',
		'verificar' => '🔎 Teléfono de la gestora',
	);
	private const ACTIVE = array( 'pending', 'on-hold', 'processing' );
	private static ?array $cache = null;

	private static function hours_since( string $mysql_utc ): float {
		if ( '' === $mysql_utc ) { return 0.0; }
		$t = strtotime( $mysql_utc . ' UTC' );
		return $t ? ( time() - $t ) / HOUR_IN_SECONDS : 0.0;
	}

	/** Motivos (código => texto) de por qué está atascado. Vacío si no lo está o si la alerta se descartó. */
	public static function reasons( WC_Order $o ): array {
		if ( ! in_array( $o->get_status(), self::ACTIVE, true ) ) { return array(); }
		if ( class_exists( 'CVD_Delivery' ) && ( CVD_Delivery::is_test_order( $o ) ) ) { return array(); }
		$out = array();
		$created = $o->get_date_created();
		$age = $created ? ( time() - $created->getTimestamp() ) / HOUR_IN_SECONDS : 0;
		if ( 'on-hold' === $o->get_status() && $age > 24 ) { $out['espera'] = self::LABELS['espera'] . ' (' . (int) floor( $age / 24 ) . ' d)'; }
		if ( 'pending_return' === sanitize_key( (string) $o->get_meta( '_cvd_cash_status', true ) ) ) {
			$h = self::hours_since( (string) $o->get_meta( '_cvd_delivered_at', true ) );
			if ( $h > 24 ) { $out['caja'] = self::LABELS['caja'] . ' (' . (int) floor( $h / 24 ) . ' d)'; }
		}
		if ( '1' === (string) $o->get_meta( self::PARTIAL_PENDING, true ) ) { $out['parcial'] = self::LABELS['parcial']; }
		if ( '' === (string) $o->get_meta( '_cvd_payment_kind', true ) ) { $out['pago'] = self::LABELS['pago']; }
		$date = (string) $o->get_meta( '_cvd_delivery_date', true );
		$today = ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/Havana' ) ) )->format( 'Y-m-d' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && $date < $today ) { $out['vencida'] = self::LABELS['vencida'] . ' (' . $date . ')'; }
		$risk = (string) $o->get_meta( '_cvd_commission_risk', true );
		if ( $age > 24 && in_array( $risk, array( 'self_order', 'staff_owner' ), true ) && 'pending' === ( sanitize_key( (string) $o->get_meta( '_cvd_commission_status', true ) ) ?: 'pending' ) && '' === (string) $o->get_meta( self::REVIEWED, true ) ) {
			$out['verificar'] = self::LABELS['verificar'];
		}
		$dismissed = $o->get_meta( self::DISMISSED, true );
		$codes = is_array( $dismissed ) ? (array) ( $dismissed['codes'] ?? array() ) : array();
		foreach ( $codes as $c ) { if ( 'parcial' !== $c ) { unset( $out[ $c ] ); } }
		return $out;
	}

	/** Todos los atascados abiertos (sin límite de 30 días), los más viejos primero. Solo admin. */
	public static function all(): array {
		if ( null !== self::$cache ) { return self::$cache; }
		$orders = wc_get_orders( array( 'limit' => 400, 'type' => 'shop_order', 'status' => self::ACTIVE, 'orderby' => 'date', 'order' => 'ASC' ) );
		$out = array();
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order || $o instanceof WC_Order_Refund ) { continue; }
			$r = self::reasons( $o );
			if ( $r ) { $out[] = array( 'order' => $o, 'reasons' => $r ); }
		}
		return self::$cache = $out;
	}

	public static function counts(): array {
		$c = array( 'total' => 0 ) + array_fill_keys( array_keys( self::LABELS ), 0 );
		foreach ( self::all() as $row ) { $c['total']++; foreach ( array_keys( $row['reasons'] ) as $k ) { $c[ $k ]++; } }
		return $c;
	}

	public static function chips( array $reasons ): string {
		$h = '';
		foreach ( $reasons as $code => $text ) { $h .= '<span class="v-chip v-chip-' . esc_attr( $code ) . '">' . esc_html( $text ) . '</span>'; }
		return '' !== $h ? '<div class="v-chips">' . $h . '</div>' : '';
	}

	/** Lista de la pestaña con filtros rápidos por motivo (?f=atascados&m=caja). */
	public static function tab( string $motivo ): string {
		$c = self::counts();
		$h = '<nav class="v-tabs v-sub"><a class="' . ( '' === $motivo ? 'on' : '' ) . '" href="' . esc_url( CVD_Vales::url( array( 'f' => 'atascados' ) ) ) . '">Todos (' . (int) $c['total'] . ')</a>';
		foreach ( self::LABELS as $k => $label ) {
			if ( ! $c[ $k ] ) { continue; }
			$h .= '<a class="' . ( $k === $motivo ? 'on' : '' ) . '" href="' . esc_url( CVD_Vales::url( array( 'f' => 'atascados', 'm' => $k ) ) ) . '">' . esc_html( $label ) . ' (' . (int) $c[ $k ] . ')</a>';
		}
		$h .= '</nav>';
		$rows = 0;
		foreach ( self::all() as $row ) {
			if ( '' !== $motivo && ! isset( $row['reasons'][ $motivo ] ) ) { continue; }
			$h .= CVD_Vales::row_html( $row['order'], self::chips( $row['reasons'] ) );
			$rows++;
		}
		if ( ! $rows ) { $h .= '<p class="v-ok">✅ Nada atascado con ese filtro.</p>'; }
		return $h;
	}

	private static function button( WC_Order $o, string $op, string $label, string $confirm, string $extra = '', string $class = '' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="v-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"><input type="hidden" name="action" value="cvd_vales"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="order_id" value="' . esc_attr( (string) $o->get_id() ) . '">' . wp_nonce_field( 'cvd_vales_' . $op . '_' . $o->get_id(), '_cvdv', true, false ) . $extra . '<button class="v-btn ' . esc_attr( $class ) . '" type="submit">' . esc_html( $label ) . '</button></form>';
	}

	/** Tarjeta en el detalle del vale con los motivos y los botones de 1 toque. */
	public static function detail_card( WC_Order $o ): string {
		if ( ! CVD_Vales::is_admin_user() ) { return ''; }
		$r = self::reasons( $o );
		$partial = self::partial( $o );
		if ( ! $r && ! $partial ) { return ''; }
		$n = '#' . $o->get_order_number();
		$h = '<section class="v-card v-stuck"><h2>🚨 Atascado</h2>' . self::chips( $r );
		if ( $partial ) {
			$h .= '<p><b>Mensajero:</b> «' . esc_html( (string) ( $partial['text'] ?? '' ) ) . '»' . ( ! empty( $partial['at'] ) ? ' · ' . esc_html( (string) $partial['at'] ) : '' ) . '</p>';
			if ( ! empty( $partial['items'] ) ) {
				$h .= '<p>Productos que no quiso: ' . esc_html( implode( ', ', array_map( static fn( $i ) => ( $i['qty'] ?? 1 ) . '× ' . ( $i['name'] ?? '' ), (array) $partial['items'] ) ) ) . '</p>';
				if ( isset( $partial['new_total'] ) ) { $h .= '<p>Total recalculado: <b>' . esc_html( wc_format_decimal( (float) $partial['new_total'], 2 ) ) . ' USD</b> (antes ' . esc_html( wc_format_decimal( $o->get_total(), 2 ) ) . ')</p>'; }
				if ( isset( $partial['new_commission'] ) && null !== $partial['new_commission'] ) { $h .= '<p>Comisión estimada: <b>' . esc_html( wc_format_decimal( (float) $partial['new_commission'], 2 ) ) . ' USD</b>' . ( isset( $partial['old_commission'] ) && null !== $partial['old_commission'] ? ' (antes ' . esc_html( wc_format_decimal( (float) $partial['old_commission'], 2 ) ) . ')' : '' ) . '</p>'; }
			} else {
				$h .= '<p class="v-warn">No se sabe con certeza qué producto no quiso: confírmalo con el mensajero y corrige a mano.</p>';
				if ( ! empty( $partial['candidates'] ) ) { $h .= '<p>Puede ser: ' . esc_html( implode( ' · ', array_map( static fn( $c ) => (string) ( $c['name'] ?? '' ), (array) $partial['candidates'] ) ) ) . '</p>'; }
			}
		}
		$h .= '<div class="v-actions">';
		$h .= '<a class="v-btn" href="#corregir">✏️ Abrir / editar</a>';
		if ( isset( $r['caja'] ) || ( 'pending_return' === $o->get_meta( '_cvd_cash_status', true ) && 'delivered' === CVD_Delivery::status( $o ) ) ) {
			$held = class_exists( 'CVD_Messenger_Cash' ) ? CVD_Messenger_Cash::amounts_label( CVD_Messenger_Cash::held( $o ) ) : '';
			$h .= self::button( $o, 'stuck_cash', '💵 Confirmar caja' . ( $held ? ' (' . $held . ')' : '' ), '¿La tienda recibió ' . ( $held ?: 'el dinero' ) . ' del ' . $n . '? Se cierra el pedido y se aprueba la comisión.' );
		}
		if ( isset( $r['verificar'] ) ) { $h .= self::button( $o, 'stuck_unflag', '🔎 Quitar «Por verificar»', '¿Revisaste el ' . $n . '? La comisión de la gestora queda como correcta.' ); }
		if ( $partial && ! empty( $partial['items'] ) && ! empty( $partial['clear'] ) ) {
			$h .= self::button( $o, 'stuck_partial', '📦 Aplicar ajuste parcial', '¿Quitar del ' . $n . ' lo que no quiso el cliente y recalcular total y comisión?', '<label class="v-check"><input type="checkbox" name="restock" value="1"> La tienda ya tiene el producto devuelto: reponer stock</label>' );
		}
		if ( in_array( CVD_Delivery::status( $o ), array( 'delivered', 'cash_returned' ), true ) ) {
			$h .= self::button( $o, 'stuck_complete', '✅ Completar', '¿Completar el ' . $n . '? Se registra el dinero y se aprueba la comisión.' );
		} elseif ( 'pickup' === $o->get_meta( '_cvd_fulfillment_type', true ) ) {
			$h .= '<a class="v-btn" href="' . esc_url( home_url( '/ventas/?cvd_order=' . $o->get_id() ) ) . '">✅ Completar en Ventas</a>';
		}
		$h .= '<a class="v-btn danger" href="#cancelar">🛑 Cancelar…</a>';
		$h .= self::button( $o, 'stuck_dismiss', '🙈 Descartar alerta', '¿Marcar el ' . $n . ' como revisado? Deja de salir en Atascados hasta que aparezca otro motivo.', '', 'ghost' );
		return $h . '</div></section>';
	}

	public static function partial( WC_Order $o ): array {
		if ( '1' !== (string) $o->get_meta( self::PARTIAL_PENDING, true ) ) { return array(); }
		$raw = $o->get_meta( self::PARTIAL, true );
		$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : array( 'text' => (string) $raw );
	}

	/** Ejecuta una acción. Devuelve [ok(bool), acción, cambios, motivo] o null si no es suya. */
	public static function handle( WC_Order $order, string $op, array $in ): ?array {
		if ( ! in_array( $op, self::OPS, true ) ) { return null; }
		if ( ! CVD_Vales::is_admin_user() ) { return array( false, 'permiso', array(), '' ); }
		$id = $order->get_id();
		$user = wp_get_current_user();
		if ( 'stuck_cash' === $op || 'stuck_complete' === $op ) {
			$before = (string) $order->get_status();
			if ( 'pending_return' === $order->get_meta( '_cvd_cash_status', true ) && class_exists( 'CVD_Messenger_Cash' ) ) {
				$r = CVD_Messenger_Cash::mark_received( $id, $user->ID, $user->display_name );
				if ( is_wp_error( $r ) ) { return array( false, 'caja', array(), $r->get_error_message() ); }
			}
			$ok = CVD_Delivery::close_after_cash_received( wc_get_order( $id ) );
			if ( ! $ok ) { return array( false, 'caja', array(), '' ); }
			$fresh = wc_get_order( $id );
			if ( '' !== (string) $fresh->get_meta( self::REVIEWED, true ) ) { $fresh->delete_meta_data( '_cvd_commission_risk' ); $fresh->save(); }
			return array( true, 'stuck_cash' === $op ? 'confirmar caja' : 'completar', array( 'estado' => array( $before, $fresh->get_status() ), 'caja' => array( 'pendiente', (string) $fresh->get_meta( '_cvd_cash_status', true ) ) ), '' );
		}
		if ( 'stuck_unflag' === $op ) {
			$old = (string) $order->get_meta( '_cvd_commission_risk', true );
			$order->delete_meta_data( '_cvd_commission_risk' );
			$order->update_meta_data( self::REVIEWED, wp_json_encode( array( 'by' => $user->ID, 'name' => $user->display_name, 'at' => current_time( 'mysql', true ) ) ) );
			$order->save();
			return array( true, 'quitar «Por verificar»', array( 'marca' => array( $old, 'revisada' ) ), '' );
		}
		if ( 'stuck_dismiss' === $op ) {
			$codes = array_keys( self::reasons( $order ) );
			$order->update_meta_data( self::DISMISSED, array( 'codes' => $codes, 'by' => $user->ID, 'at' => current_time( 'mysql', true ) ) );
			if ( '1' === (string) $order->get_meta( self::PARTIAL_PENDING, true ) ) { $order->update_meta_data( self::PARTIAL_PENDING, '0' ); }
			$order->save();
			return array( true, 'descartar alerta', array( 'alertas' => array( implode( ', ', $codes ), 'revisadas' ) ), '' );
		}
		// stuck_partial: quita solo las líneas que dejó anotadas el bot (match claro), recalcula y recuerda el antes.
		$p = self::partial( $order );
		if ( ! $p || empty( $p['clear'] ) || empty( $p['items'] ) || ! in_array( $order->get_status(), self::ACTIVE, true ) ) { return array( false, 'parcial', array(), 'sin ajuste claro' ); }
		$before = wc_format_decimal( $order->get_total(), 2 );
		$removed = array();
		foreach ( (array) $p['items'] as $want ) {
			$item = $order->get_item( absint( $want['item_id'] ?? 0 ) );
			if ( ! $item instanceof WC_Order_Item_Product ) { return array( false, 'parcial', array(), 'la línea ya no está' ); }
			$qty = max( 1, (int) ( $want['qty'] ?? $item->get_quantity() ) );
			if ( $qty >= $item->get_quantity() ) { $order->remove_item( $item->get_id() ); }
			else { $unit = (float) $item->get_total() / max( 1, $item->get_quantity() ); $sub = (float) $item->get_subtotal() / max( 1, $item->get_quantity() ); $left = $item->get_quantity() - $qty; $item->set_quantity( $left ); $item->set_total( $unit * $left ); $item->set_subtotal( $sub * $left ); $item->save(); }
			$removed[] = $qty . '× ' . $item->get_name();
			if ( ! empty( $in['restock'] ) && ( $product = $item->get_product() ) && $product->managing_stock() ) { wc_update_product_stock( $product, $qty, 'increase' ); }
		}
		$order->calculate_totals( false );
		$total = (float) $order->get_total();
		if ( 'USD' === strtoupper( (string) $order->get_meta( '_cvd_payment_currency', true ) ?: 'USD' ) && (float) $order->get_meta( '_cvd_payment_factor', true ) <= 1 ) {
			$order->update_meta_data( '_cvd_payment_amount', $total );
			$order->update_meta_data( '_cvd_payment_usd', $total );
		}
		foreach ( array( '_cvd_collection_amount_usd', '_cvd_declared_usd' ) as $k ) { if ( (float) $order->get_meta( $k, true ) > $total ) { $order->update_meta_data( $k, wc_format_decimal( $total, 2 ) ); } }
		$order->update_meta_data( self::PARTIAL_PENDING, '0' );
		$p['applied_at'] = current_time( 'mysql', true ); $p['applied_by'] = $user->ID; $p['restock'] = ! empty( $in['restock'] );
		$order->update_meta_data( self::PARTIAL, wp_json_encode( $p, JSON_UNESCAPED_UNICODE ) );
		$order->save();
		if ( class_exists( 'CVD_Commissions' ) && 'pending' === ( sanitize_key( (string) $order->get_meta( '_cvd_commission_status', true ) ) ?: 'pending' ) ) { CVD_Commissions::mark_pending( $id ); }
		return array( true, 'ajuste parcial', array( 'quitado' => array( implode( ', ', $removed ), '' ), 'total' => array( $before, wc_format_decimal( $total, 2 ) ), 'stock' => array( '', ! empty( $in['restock'] ) ? 'repuesto' : 'sin tocar' ) ), '' );
	}

	public static function css(): string {
		return '.v-chips{display:flex;flex-wrap:wrap;gap:4px;margin:4px 0}.v-chip{font-size:12px;border-radius:999px;padding:2px 8px;background:#fdeaea;color:#8a1f1f}.v-chip-pago,.v-chip-verificar{background:#fff3d6;color:#7a5200}.v-chip-espera,.v-chip-vencida{background:#efe3cf;color:#5c4320}.v-tabs .v-badge{background:#a32020;color:#fff;border-radius:999px;padding:0 6px;margin-left:4px;font-size:12px}.v-sub a{font-size:13px}.v-stuck{border-left:5px solid #a32020}.v-stuck h2{margin:0 0 6px;font-size:18px}.v-actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.v-inline{display:inline}.v-btn.ghost{background:#efe3cf;color:#2b2118}.v-check{display:block;font-size:14px;margin:4px 0}';
	}
	// ---------- 9-dic-2026 (t101s1108, acción 4): VivaBot anota la entrega parcial que avisa el mensajero ----------
	// GET  /bot/orders/{id}/partial-delivery → líneas reales (item_id, nombre, cantidad, precio con impuestos, comisión).
	// POST /bot/orders/{id}/partial-delivery → guarda _cvd_partial_delivery_pending = 1 y _cvd_partial_delivery (JSON) para
	//      «🚨 Atascados». NO toca dinero, líneas, stock ni comisión: eso lo hace la tienda con «Aplicar ajuste parcial».
	//      Core rehace los importes con el pedido actual (no se fía de las cifras del bot). Clave: X-VivaBot-Key.
	public static function routes(): void {
		$auth = array( 'CVD_Bot_Bridge', 'authorized' );
		register_rest_route( 'casa-viva/v1', '/bot/orders/(?P<id>\d+)/partial-delivery', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_lines' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_partial' ), 'permission_callback' => $auth ),
		) );
	}

	private static function rest_order( WP_REST_Request $r ) {
		$o = wc_get_order( absint( $r['id'] ) );
		return $o instanceof WC_Order && ! $o instanceof WC_Order_Refund ? $o : new WP_Error( 'cvd_order_not_found', 'Pedido no encontrado.', array( 'status' => 404 ) );
	}

	/** Líneas de producto con precio unitario (con impuestos) y la comisión de la foto de cada línea. */
	public static function lines( WC_Order $o ): array {
		$out = array();
		foreach ( $o->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) { continue; }
			$qty = max( 1, (int) $item->get_quantity() );
			$total = (float) $item->get_total() + (float) $item->get_total_tax();
			$snap = $item->get_meta( '_cvd_commission_snapshot', true );
			$com = is_array( $snap ) && isset( $snap['base_commission'] ) ? (float) $snap['base_commission'] + (float) ( $snap['markup'] ?? 0 ) : null;
			$out[] = array( 'item_id' => $item->get_id(), 'product_id' => $item->get_product_id(), 'name' => $item->get_name(), 'qty' => $qty, 'unit' => round( $total / $qty, 4 ), 'total' => round( $total, 2 ), 'commission' => null === $com ? null : round( $com, 4 ) );
		}
		return $out;
	}

	private static function commission_of( WC_Order $o ): ?float {
		$c = (string) $o->get_meta( '_cvd_commission_amount', true );
		return '' === $c ? null : round( (float) $c, 2 );
	}

	/** ¿El teléfono es el del mensajero del pedido? Sin mensajero en Core (carrera del grupo) lo decide el bot. */
	private static function messenger_ok( WC_Order $o, string $phone ): bool {
		$uid = absint( $o->get_meta( '_cvd_messenger_user_id', true ) );
		if ( ! $uid ) { return true; }
		$d = preg_replace( '/\D+/', '', $phone );
		if ( strlen( $d ) < 8 ) { return false; }
		foreach ( array( '_cvd_whatsapp', 'billing_phone' ) as $k ) {
			$p = preg_replace( '/\D+/', '', (string) get_user_meta( $uid, $k, true ) );
			if ( strlen( $p ) >= 8 && substr( $p, -8 ) === substr( $d, -8 ) ) { return true; }
		}
		return false;
	}

	public static function rest_lines( WP_REST_Request $r ) {
		$o = self::rest_order( $r );
		if ( is_wp_error( $o ) ) { return $o; }
		$res = rest_ensure_response( array(
			'id' => $o->get_id(), 'number' => $o->get_order_number(), 'status' => $o->get_status(), 'active' => in_array( $o->get_status(), self::ACTIVE, true ),
			'currency' => $o->get_currency(), 'total' => round( (float) $o->get_total(), 2 ), 'commission' => self::commission_of( $o ),
			'commission_status' => sanitize_key( (string) $o->get_meta( '_cvd_commission_status', true ) ),
			'lines' => self::lines( $o ), 'partial' => self::partial( $o ) ?: null,
		) );
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $res;
	}

	public static function rest_partial( WP_REST_Request $r ) {
		$o = self::rest_order( $r );
		if ( is_wp_error( $o ) ) { return $o; }
		$phone = (string) $r->get_param( 'phone' );
		if ( ! self::messenger_ok( $o, $phone ) ) { return new WP_Error( 'cvd_not_messenger', 'Ese teléfono no es el mensajero del pedido.', array( 'status' => 403 ) ); }
		if ( ! in_array( $o->get_status(), self::ACTIVE, true ) ) { return new WP_Error( 'cvd_order_closed', 'El pedido ya está cerrado (' . $o->get_status() . ').', array( 'status' => 409, 'order_status' => $o->get_status() ) ); }
		$text = sanitize_textarea_field( mb_substr( (string) $r->get_param( 'text' ), 0, 500 ) );
		$lines = array();
		foreach ( self::lines( $o ) as $l ) { $lines[ (int) $l['item_id'] ] = $l; }
		$clear = (bool) $r->get_param( 'clear' );
		$items = array();
		$removed = 0.0;
		$com_minus = 0.0;
		$com_known = true;
		$why = sanitize_key( (string) $r->get_param( 'why' ) );
		foreach ( (array) $r->get_param( 'items' ) as $want ) {
			$id = absint( is_array( $want ) ? ( $want['item_id'] ?? 0 ) : 0 );
			$qty = absint( is_array( $want ) ? ( $want['qty'] ?? 0 ) : 0 );
			if ( ! isset( $lines[ $id ] ) || $qty < 1 || $qty > $lines[ $id ]['qty'] || isset( $items[ $id ] ) ) { $clear = false; $why = 'linea_invalida'; $items = array(); break; }
			$l = $lines[ $id ];
			$items[ $id ] = array( 'item_id' => $id, 'qty' => $qty, 'name' => $l['name'], 'unit' => round( $l['unit'], 2 ), 'amount' => round( $l['unit'] * $qty, 2 ) );
			$removed += $l['unit'] * $qty;
			if ( null === $l['commission'] ) { $com_known = false; } else { $com_minus += ( $l['commission'] / $l['qty'] ) * $qty; }
		}
		if ( ! $items ) { $clear = false; }
		$left = 0;
		foreach ( $lines as $id => $l ) { $left += $l['qty'] - ( $items[ $id ]['qty'] ?? 0 ); }
		if ( $clear && $left < 1 ) { $clear = false; $why = 'todo'; } // no quiso nada: es una devolución, no un ajuste
		$old_total = round( (float) $o->get_total(), 2 );
		$old_com = self::commission_of( $o );
		$candidates = array();
		foreach ( (array) $r->get_param( 'candidates' ) as $c ) {
			$cid = absint( is_array( $c ) ? ( $c['item_id'] ?? 0 ) : 0 );
			if ( isset( $lines[ $cid ] ) ) { $candidates[] = array( 'item_id' => $cid, 'name' => $lines[ $cid ]['name'] ); }
		}
		$at_in = strtotime( (string) $r->get_param( 'at' ) ) ?: time();
		$data = array(
			'text' => $text, 'at' => wp_date( 'd/m H:i', $at_in, new DateTimeZone( 'America/Havana' ) ), 'at_utc' => gmdate( 'Y-m-d H:i:s', $at_in ),
			'source' => 'vivabot', 'kind' => 'kept' === $r->get_param( 'kind' ) ? 'kept' : 'rejected', 'clear' => $clear,
			'items' => $clear ? array_values( $items ) : array(), 'candidates' => array_slice( $candidates, 0, 8 ), 'why' => $clear ? '' : ( $why ?: 'sin_match' ),
			'old_total' => $old_total, 'new_total' => $clear ? round( max( 0, $old_total - $removed ), 2 ) : null,
			'old_commission' => $old_com, 'new_commission' => $clear && $com_known && null !== $old_com ? round( max( 0, $old_com - $com_minus ), 2 ) : null,
		);
		$prev = self::partial( $o );
		if ( $prev && ( $prev['text'] ?? '' ) === $data['text'] && wp_json_encode( $prev['items'] ?? array() ) === wp_json_encode( $data['items'] ) ) {
			return rest_ensure_response( array( 'ok' => true, 'repeat' => true, 'partial' => $prev ) );
		}
		if ( $prev ) { unset( $prev['prev'] ); $data['prev'] = $prev; }
		$o->update_meta_data( self::PARTIAL_PENDING, '1' );
		$o->update_meta_data( self::PARTIAL, wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) );
		$o->save();
		$what = $clear ? 'quitar ' . implode( ', ', array_map( static fn( $i ) => $i['qty'] . '× ' . $i['name'], $data['items'] ) ) . ' → total ' . wc_format_decimal( $data['new_total'], 2 ) . ' USD (antes ' . wc_format_decimal( $old_total, 2 ) . ')' : 'producto sin identificar';
		$o->add_order_note( 'VivaBot: el mensajero avisa entrega parcial «' . $text . '» — ' . $what . '. Pendiente en /vales/ → Atascados (no se cambió el pedido).', false, false );
		return rest_ensure_response( array( 'ok' => true, 'repeat' => false, 'partial' => $data ) );
	}
}

add_action( 'rest_api_init', array( 'CVD_Vales_Atascados', 'routes' ) ); // 9-dic-2026 (t101s1108): entregas parciales desde VivaBot
