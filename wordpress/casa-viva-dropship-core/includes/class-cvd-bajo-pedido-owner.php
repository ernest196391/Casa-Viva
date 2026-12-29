<?php

defined( 'ABSPATH' ) || exit;

/**
 * NB-295 (Ernesto, 26-dic-2026): regla de comisiones de pedidos «bajo pedido» (proveedor externo).
 *
 * - Venta por el link de Ernesto (cuenta de gestor del dueño, opción cvd_owner_gestor_user = 137): en cada línea bajo
 *   pedido su comisión es precio cliente − costo proveedor (lo aplica CVD_Commissions::calculate con line_margin()).
 *   Las líneas de tienda del mismo pedido mantienen su comisión normal de gestora.
 * - Venta de otra gestora: ella cobra su comisión normal. La diferencia (margen − su comisión, nunca menos de 0) se
 *   apunta aparte para Ernesto en el pedido (_cvd_bp_owner_margin_*), sin tocar la comisión de la gestora.
 *   Estado: aprobado si el pedido está completado o la comisión de la gestora está aprobada/pagada; cancelado si el
 *   pedido o su comisión están cancelados; si no, pendiente.
 * - Desde el 12-dic-2026 (arranque) el reparto viejo «gestor especial» (specialCup) ya no suma a la comisión de Ernesto,
 *   para no duplicar (CVD_Supplier_Split::owner_commissions).
 */
final class CVD_Bajo_Pedido_Owner {
	public const META_AMOUNT  = '_cvd_bp_owner_margin_usd';
	public const META_STATUS  = '_cvd_bp_owner_margin_status';
	public const META_DETAIL  = '_cvd_bp_owner_margin_detail';
	public const META_PAYOUT  = '_cvd_bp_owner_margin_payout_id';
	public const SINCE        = '2026-12-12 00:00:00';

	public static function register(): void {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 80, 1 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'sync_order' ), 60, 1 );
		add_action( 'cvd_order_transition_observed', array( __CLASS__, 'on_transition' ), 80, 3 );
	}

	public static function owner_id(): int {
		return class_exists( 'CVD_Supplier_Split' ) ? CVD_Supplier_Split::owner_gestor_user() : 0;
	}

	/** Margen de una línea bajo pedido: total de la línea − costo por unidad × cantidad. null si no hay costo. */
	public static function line_margin( WC_Order_Item_Product $item, ?WC_Product $product ): ?float {
		$qty  = max( 1, (int) $item->get_quantity() );
		$unit = $item->get_meta( '_cvd_line_cost_usd', true );
		if ( '' === (string) $unit || ! is_numeric( $unit ) || (float) $unit <= 0 ) {
			$unit = class_exists( 'CVD_Commissions' ) ? CVD_Commissions::unit_cost( $product ) : null;
		}
		if ( null === $unit || '' === (string) $unit ) { return null; }
		return round( max( 0.0, (float) $item->get_total() - (float) $unit * $qty ), 4 );
	}

	public static function is_bajo_pedido_item( WC_Order_Item_Product $item ): bool {
		if ( 'bajo_pedido' === (string) $item->get_meta( '_cvd_line_kind', true ) ) { return true; }
		$product = $item->get_product();
		return $product instanceof WC_Product && class_exists( 'CVD_Costs' ) && CVD_Costs::is_bajo_pedido( $product );
	}

	/** Desde cuándo rige la regla nueva (hora de la tienda). */
	public static function since_ts(): int {
		return ( new DateTimeImmutable( self::SINCE, wp_timezone() ) )->getTimestamp();
	}

	public static function in_scope( WC_Order $order ): bool {
		$created = $order->get_date_created();
		return $created && $created->getTimestamp() >= self::since_ts();
	}

	/**
	 * Diferencia para Ernesto en un pedido de OTRA gestora. null si no aplica (pedido de Ernesto, sin gestora,
	 * sin líneas bajo pedido o anterior al arranque).
	 * → [ 'amount' => float, 'status' => pending|approved|cancelled, 'lines' => [...] ]
	 */
	public static function compute_other( WC_Order $order ): ?array {
		$owner_id = self::owner_id();
		$seller   = absint( $order->get_meta( '_cvd_owner_user_id', true ) );
		$type     = sanitize_key( (string) $order->get_meta( '_cvd_owner_type', true ) );
		if ( ! $owner_id || ! $seller || $seller === $owner_id || 'gestora' !== $type || ! self::in_scope( $order ) ) { return null; }
		$amount = 0.0;
		$lines  = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product || ! self::is_bajo_pedido_item( $item ) ) { continue; }
			$margin = self::line_margin( $item, $item->get_product() );
			if ( null === $margin ) { continue; }
			$snap = $item->get_meta( '_cvd_commission_snapshot', true );
			$gestora = is_array( $snap ) ? (float) ( $snap['base_commission'] ?? 0 ) + (float) ( $snap['markup'] ?? 0 ) : 0.0;
			$diff = round( max( 0.0, $margin - $gestora ), 4 );
			$amount += $diff;
			$lines[] = array( 'item' => $item->get_name(), 'venta' => round( (float) $item->get_total(), 2 ), 'margen' => $margin, 'gestora' => round( $gestora, 2 ), 'ernesto' => $diff );
		}
		if ( ! $lines ) { return null; }
		$cst = sanitize_key( (string) $order->get_meta( '_cvd_commission_status', true ) );
		if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) || 'cancelled' === $cst ) {
			$status = 'cancelled';
		} elseif ( 'completed' === $order->get_status() || in_array( $cst, array( 'approved', 'paid' ), true ) ) {
			$status = 'approved';
		} else {
			$status = 'pending';
		}
		return array( 'amount' => round( $amount, 2 ), 'status' => $status, 'lines' => $lines );
	}

	/** Guarda la diferencia en el pedido si cambió. No toca la comisión de la gestora. */
	public static function sync( WC_Order $order ): void {
		$c = self::compute_other( $order );
		if ( null === $c ) { return; }
		if ( absint( $order->get_meta( self::META_PAYOUT, true ) ) ) { return; } // ya pedido/pagado: no se toca
		$prev_amount = (string) $order->get_meta( self::META_AMOUNT, true );
		$prev_status = (string) $order->get_meta( self::META_STATUS, true );
		$new_amount  = wc_format_decimal( $c['amount'], 4 );
		if ( $prev_amount === $new_amount && $prev_status === $c['status'] ) { return; }
		$order->update_meta_data( self::META_AMOUNT, $new_amount );
		$order->update_meta_data( self::META_STATUS, $c['status'] );
		$order->update_meta_data( self::META_DETAIL, wp_json_encode( array( 'lines' => $c['lines'], 'seller' => absint( $order->get_meta( '_cvd_owner_user_id', true ) ), 'at' => gmdate( 'c' ), 'regla' => 'nb295' ) ) );
		$order->save_meta_data();
	}

	public static function sync_order( $order ): void {
		try {
			$order = $order instanceof WC_Order ? $order : wc_get_order( absint( $order ) );
			if ( $order instanceof WC_Order ) { self::sync( $order ); }
		} catch ( Throwable $e ) {
			error_log( 'CVD_Bajo_Pedido_Owner::sync ' . $e->getMessage() );
		}
	}

	public static function on_status_changed( $order_id ): void {
		self::sync_order( $order_id );
	}

	public static function on_transition( $order_id, $domain = '', $from = '' ): void {
		if ( 'commission' === (string) $domain ) { self::sync_order( $order_id ); }
	}

	/** Diferencias guardadas para Ernesto en pedidos de otras gestoras desde el arranque. */
	public static function credits(): array {
		$orders = wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'status' => 'any', 'meta_query' => array( array( 'key' => self::META_AMOUNT, 'compare' => 'EXISTS' ) ) ) );
		$out = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) { continue; }
			$out[] = array(
				'id' => $order->get_id(),
				'amount' => round( (float) $order->get_meta( self::META_AMOUNT, true ), 2 ),
				'status' => sanitize_key( (string) $order->get_meta( self::META_STATUS, true ) ) ?: 'pending',
				'payout' => absint( $order->get_meta( self::META_PAYOUT, true ) ),
				'seller' => (string) $order->get_meta( '_cvd_owner_display_name', true ),
				'month' => $order->get_date_created() ? wp_date( 'Y-m', $order->get_date_created()->getTimestamp() ) : '',
			);
		}
		// NB-296 (Ernesto, 26-dic-2026): créditos manuales aparte para Ernesto sin pedido de WooCommerce
		// (p. ej. margen de los candados vendidos en tienda). Opción cvd_bp_owner_manual_credits: lista de
		// [ 'id' => texto, 'amount' => USD, 'status' => approved|pending|paid|cancelled, 'payout' => 0, 'month' => 'Y-m', 'note' => texto ].
		$manual = get_option( 'cvd_bp_owner_manual_credits', array() );
		if ( is_array( $manual ) ) {
			foreach ( $manual as $m ) {
				if ( ! is_array( $m ) || empty( $m['id'] ) ) { continue; }
				$out[] = array(
					'id' => (string) $m['id'],
					'amount' => round( (float) ( $m['amount'] ?? 0 ), 2 ),
					'status' => sanitize_key( (string) ( $m['status'] ?? 'pending' ) ),
					'payout' => absint( $m['payout'] ?? 0 ),
					'seller' => (string) ( $m['seller'] ?? 'Tienda' ),
					'month' => (string) ( $m['month'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/** Totales para «Tus comisiones» de Ernesto: pending / ready (aprobado sin pedir) / requested / paid. */
	public static function totals_for_owner( int $user_id ): array {
		$owner_id = self::owner_id();
		if ( ! $owner_id || $owner_id !== $user_id ) { return array(); }
		$out = array( 'pending' => array( 'usd' => 0.0, 'count' => 0 ), 'ready' => array( 'usd' => 0.0, 'count' => 0 ), 'requested' => array( 'usd' => 0.0, 'count' => 0 ), 'paid' => array( 'usd' => 0.0, 'count' => 0 ), 'month_usd' => 0.0, 'month_count' => 0 );
		$month = wp_date( 'Y-m' );
		foreach ( self::credits() as $c ) {
			if ( 'cancelled' === $c['status'] || $c['amount'] <= 0 ) { continue; }
			$key = 'approved' === $c['status'] ? ( $c['payout'] ? 'requested' : 'ready' ) : ( 'paid' === $c['status'] ? 'paid' : 'pending' );
			$out[ $key ]['usd'] = round( $out[ $key ]['usd'] + $c['amount'], 2 );
			$out[ $key ]['count']++;
			if ( $month === $c['month'] ) { $out['month_usd'] = round( $out['month_usd'] + $c['amount'], 2 ); $out['month_count']++; }
		}
		return $out;
	}
}
