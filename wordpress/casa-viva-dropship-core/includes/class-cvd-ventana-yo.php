<?php

defined( 'ABSPATH' ) || exit;

/**
 * Ventana de 10 s (Ernesto t95u, 9-dic-2026). Quien decide es Core (una sola fuente, sin doble asignación como #6991):
 * el bot y Pa'llá solo apuntan candidatos; al cerrar la ventana Core asigna al ganador con la transición atómica de
 * siempre (CVD_Bot_Bridge::claim_by_messenger con skip_window) y guarda el orden para la reserva.
 * Interruptor: wp option update cvd_ventana_yo 0  (0 = como antes: el primero gana al instante). Por defecto 10 s.
 */
final class CVD_Ventana_Yo {
	public const META = '_cvd_ventana';
	public const BOT_META = '_cvd_ventana_bot'; // '1' = resuelta y el bot aún no terminó (vale, ✅, reserva)

	public static function seconds(): int {
		$v = get_option( 'cvd_ventana_yo', '10' );
		return max( 0, min( 60, (int) $v ) );
	}

	public static function enabled(): bool { return self::seconds() > 0; }

	/** [inicio, fin] en segundos UTC. Empieza cuando el grupo la tiene (mismo instante que Pa'llá por la puerta de 3.14.191). */
	public static function bounds( WC_Order $order ): array {
		$offered = (string) $order->get_meta( '_cvd_delivery_offered_at', true );
		$announced = (string) $order->get_meta( '_cvd_bot_announced_at', true );
		$off = $offered ? (float) strtotime( $offered . ' UTC' ) : microtime( true );
		$start = ( '' !== $announced && $announced >= $offered ) ? (float) strtotime( $announced . ' UTC' ) : $off + 180;
		return array( $start, $start + self::seconds() );
	}

	private static function state( WC_Order $order ): array {
		$offered = (string) $order->get_meta( '_cvd_delivery_offered_at', true );
		$s = $order->get_meta( self::META, true );
		return ( is_array( $s ) && ( $s['offered'] ?? null ) === $offered ) ? $s : CVD_Ventana_Yo_Rules::fresh( $offered );
	}

	private static function lock( int $id ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,8)', 'cvd_ventana_' . $id ) );
	}

	private static function unlock( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'cvd_ventana_' . $id ) );
	}

	private static function phone_of( WP_User $u ): string {
		return preg_replace( '/\D+/', '', (string) get_user_meta( $u->ID, '_cvd_whatsapp', true ) );
	}

	/**
	 * Lo llama claim_by_messenger con $ctx['window'] (grupo y Pa'llá). null = sigue lo de siempre.
	 * → pending (apuntado) | null (ventana cerrada: ya resuelta o sin candidatos).
	 */
	public static function handle( WC_Order $order, WP_User $messenger, string $source, array $ctx ): ?array {
		if ( ! self::enabled() ) { return null; }
		$id = $order->get_id();
		if ( ! self::lock( $id ) ) { return array( 'result' => 'pending', 'closesIn' => 2 ); }
		try {
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order || absint( $order->get_meta( '_cvd_messenger_user_id', true ) ) || 'offered' !== CVD_Delivery::status( $order ) ) { return null; }
			list( $start, $end ) = self::bounds( $order );
			$now = microtime( true );
			$state = self::state( $order );
			$phase = CVD_Ventana_Yo_Rules::phase( $state, $now, $end );
			if ( 'open' === $phase ) {
				$at = 'palla' === $source ? $now : CVD_Ventana_Yo_Rules::group_time( isset( $ctx['at'] ) ? (float) $ctx['at'] : null, $now, $start );
				$state = CVD_Ventana_Yo_Rules::register( $state, array(
					'user' => $messenger->ID, 'name' => $messenger->display_name, 'source' => $source, 'at' => $at,
					'phone' => preg_replace( '/\D+/', '', (string) ( $ctx['phone'] ?? '' ) ) ?: self::phone_of( $messenger ),
					'msg' => (string) ( $ctx['msg'] ?? '' ), 'participant' => (string) ( $ctx['participant'] ?? '' ),
					'via_phone' => preg_replace( '/\D+/', '', (string) ( $ctx['via_phone'] ?? '' ) ), 'via_name' => (string) ( $ctx['via_name'] ?? '' ),
				) );
				$order->update_meta_data( self::META, $state );
				$order->save();
				return array( 'result' => 'pending', 'closesIn' => max( 1, (int) ceil( $end - $now ) ) );
			}
			if ( 'resolve' === $phase ) { self::resolve_locked( $order, $state ); }
			return null;
		} finally { self::unlock( $id ); }
	}

	/** Cierra la ventana si ya toca (lo llaman el bot, /bot/dispatch y la lista de Pa'llá). → estado público. */
	public static function maybe_resolve( WC_Order $order ): array {
		$id = $order->get_id();
		list( , $end ) = self::bounds( $order );
		$state = self::state( $order );
		$phase = CVD_Ventana_Yo_Rules::phase( $state, microtime( true ), $end );
		if ( 'resolve' === $phase && self::lock( $id ) ) {
			try {
				$fresh = wc_get_order( $id );
				$st = self::state( $fresh );
				if ( 'resolve' === CVD_Ventana_Yo_Rules::phase( $st, microtime( true ), $end ) ) { self::resolve_locked( $fresh, $st ); }
				$order = wc_get_order( $id );
				$state = self::state( $order );
				$phase = CVD_Ventana_Yo_Rules::phase( $state, microtime( true ), $end );
			} finally { self::unlock( $id ); }
		}
		$out = array( 'state' => $phase, 'closesIn' => max( 0, (int) ceil( $end - microtime( true ) ) ) );
		if ( ! empty( $state['result'] ) ) { $out += $state['result']; }
		return $out;
	}

	/** Cumplimiento de los últimos 14 días (10 min en caché): entregadas, soltadas y canceladas estando con él. */
	public static function reliability( int $user_id ): float {
		$key = 'cvd_ventana_rel_' . $user_id;
		$hit = get_transient( $key );
		if ( false !== $hit ) { return (float) $hit; }
		$since = time() - 14 * DAY_IN_SECONDS;
		$delivered = 0; $failed = 0; $released = 0;
		try {
			$mine = wc_get_orders( array( 'limit' => 200, 'type' => 'shop_order', 'date_created' => '>' . $since, 'meta_key' => '_cvd_messenger_user_id', 'meta_value' => $user_id ) );
			foreach ( $mine as $o ) {
				$st = CVD_Delivery::status( $o );
				if ( 'delivered' === $st || 'completed' === $o->get_status() ) { $delivered++; }
				elseif ( 'incident' === $st ) { $failed++; }
			}
			$rej = wc_get_orders( array( 'limit' => 200, 'type' => 'shop_order', 'date_created' => '>' . $since, 'meta_query' => array( array( 'key' => '_cvd_delivery_rejected_by', 'value' => 'i:' . $user_id . ';', 'compare' => 'LIKE' ) ) ) );
			$released = count( $rej );
		} catch ( Throwable $e ) { return 0.5; }
		$r = CVD_Ventana_Yo_Rules::reliability( $delivered, $released, $failed );
		set_transient( $key, $r, 10 * MINUTE_IN_SECONDS );
		return $r;
	}

	private static function resolve_locked( WC_Order $order, array $state ): void {
		$rel = array();
		foreach ( $state['cands'] as $c ) { $rel[ $c['user'] ] = self::reliability( (int) $c['user'] ); }
		$ranked = CVD_Ventana_Yo_Rules::rank( $state['cands'], $rel );
		$winner = null;
		foreach ( $ranked as $c ) {
			$u = get_userdata( (int) $c['user'] );
			if ( ! $u ) { continue; }
			$r = CVD_Bot_Bridge::claim_by_messenger( wc_get_order( $order->get_id() ), $u, (string) $c['source'], array( 'skip_window' => true ) );
			if ( in_array( $r['result'] ?? '', array( 'won', 'yours' ), true ) ) { $winner = $c; break; }
		}
		$fresh = wc_get_order( $order->get_id() );
		if ( ! $winner ) { // nadie pudo (deuda, ya no está, etc.): se borra la ventana y sigue como antes (el primero que la pida)
			$fresh->delete_meta_data( self::META );
			$fresh->update_meta_data( self::BOT_META, '' );
			$fresh->add_order_note( 'Ventana de ' . self::seconds() . ' s: ' . count( $ranked ) . ' candidato(s), ninguno pudo quedársela. Sigue en oferta.' );
			$fresh->save();
			return;
		}
		$state['result'] = array(
			'winner' => $winner,
			'ranked' => array_values( array_map( static fn( $c ) => array_intersect_key( $c, array_flip( array( 'user', 'name', 'source', 'phone', 'msg', 'participant', 'via_phone', 'via_name', 'score', 'speed', 'rel', 'at' ) ) ), $ranked ) ),
			'at' => current_time( 'mysql', true ),
		);
		$fresh->update_meta_data( self::META, $state );
		$fresh->update_meta_data( self::BOT_META, $winner ? '1' : '' );
		$fresh->add_order_note( 'Ventana de ' . self::seconds() . ' s: ' . count( $ranked ) . ' candidato(s). ' . ( $winner ? 'Gana ' . $winner['name'] . ' (' . ( 'palla' === $winner['source'] ? 'Pa\'llá' : 'grupo' ) . ', puntuación ' . $winner['score'] . ').' : 'Nadie pudo quedársela.' ) );
		$fresh->save();
	}

	/** Resueltas que el bot aún no terminó (vale/✅/reserva). */
	public static function pending_for_bot(): array {
		$orders = wc_get_orders( array( 'limit' => 20, 'type' => 'shop_order', 'meta_key' => self::BOT_META, 'meta_value' => '1' ) );
		$out = array();
		foreach ( $orders as $o ) {
			$s = $o->get_meta( self::META, true );
			if ( is_array( $s ) && ! empty( $s['result']['winner'] ) ) { $out[] = array( 'id' => $o->get_id() ) + $s['result']; }
		}
		return $out;
	}

	public static function done( WC_Order $order ): void {
		$order->update_meta_data( self::BOT_META, '' );
		$order->save();
	}
}
