<?php
/**
 * palla-historial-1712: Historial detallado de carreras entregadas del mensajero.
 * - Integrado en GET /wp-json/casa-viva/v1/palla/historial?periodo=hoy|semana|mes|todas&page=1&limit=20
 * - Misma lógica de carreras entregadas reales que Billetera y CVD_Palla_Parte (excluye is_test).
 * - Reglas puras probables sin WordPress (filtrar_y_paginar).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CVD_Palla_Historial {
	public const PERIODOS = array( 'hoy', 'semana', 'mes', 'todas' );

	public static function normalizar_periodo( string $p ): string {
		$p = strtolower( trim( $p ) );
		return in_array( $p, self::PERIODOS, true ) ? $p : 'mes';
	}

	public static function cup( int $n ): string {
		return number_format( $n, 0, ',', '.' ) . ' CUP';
	}

	/**
	 * Devuelve el inicio (YYYY-MM-DD en hora de Cuba UTC-4) del periodo solicitado, o '' para 'todas'.
	 */
	public static function inicio_periodo( string $periodo, DateTimeImmutable $now_cuba ): string {
		$p = self::normalizar_periodo( $periodo );
		if ( 'hoy' === $p ) {
			return $now_cuba->format( 'Y-m-d' );
		}
		if ( 'semana' === $p ) {
			$dow = (int) $now_cuba->format( 'N' ); // 1=Lun .. 7=Dom
			return $now_cuba->setTime( 0, 0 )->modify( '-' . ( $dow - 1 ) . ' days' )->format( 'Y-m-d' );
		}
		if ( 'mes' === $p ) {
			return $now_cuba->format( 'Y-m-01' );
		}
		return '';
	}

	public static function fecha_cuba_texto( int $ts, DateTimeImmutable $now_cuba ): string {
		$tz = $now_cuba->getTimezone();
		$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
		$today = $now_cuba->format( 'Y-m-d' );
		$ayer  = $now_cuba->modify( '-1 day' )->format( 'Y-m-d' );
		$day   = $dt->format( 'Y-m-d' );
		$hora  = $dt->format( 'H:i' );
		if ( $day === $today ) { return 'Hoy · ' . $hora; }
		if ( $day === $ayer )  { return 'Ayer · ' . $hora; }
		$meses = array( 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		return $dt->format( 'j' ) . ' ' . $meses[ (int) $dt->format( 'n' ) - 1 ] . ' · ' . $hora;
	}

	/**
	 * Lógica pura de filtrado, ordenamiento (más reciente primero), totales y paginación.
	 * Cada fila de $rows debe traer: id, number, ts (int UTC), day (YYYY-MM-DD Cuba), zona,
	 * ganancia_cup, tienda_texto, parte_app_cup, calificacion (?int), is_test (bool).
	 */
	public static function filtrar_y_paginar( array $rows, string $periodo, int $page, int $limit, DateTimeImmutable $now_cuba ): array {
		$periodo = self::normalizar_periodo( $periodo );
		$page    = max( 1, $page );
		$limit   = min( 50, max( 1, $limit ) );
		$inicio  = self::inicio_periodo( $periodo, $now_cuba );

		$filtradas = array();
		foreach ( $rows as $r ) {
			if ( ! empty( $r['is_test'] ) ) { continue; }
			$day = (string) ( $r['day'] ?? '' );
			if ( '' !== $inicio && $day < $inicio ) { continue; }
			$filtradas[] = $r;
		}

		// Ordenar de la más reciente a la más antigua
		usort( $filtradas, static function ( array $a, array $b ): int {
			$cmp = ( (int) ( $b['ts'] ?? 0 ) ) <=> ( (int) ( $a['ts'] ?? 0 ) );
			return 0 !== $cmp ? $cmp : ( ( (int) ( $b['id'] ?? 0 ) ) <=> ( (int) ( $a['id'] ?? 0 ) ) );
		} );

		$total_items = count( $filtradas );
		$sum_gan     = 0;
		$sum_parte   = 0;
		foreach ( $filtradas as $r ) {
			$sum_gan   += (int) ( $r['ganancia_cup'] ?? 0 );
			$sum_parte += (int) ( $r['parte_app_cup'] ?? 0 );
		}

		$offset = ( $page - 1 ) * $limit;
		$slice  = array_slice( $filtradas, $offset, $limit );
		$items  = array();
		foreach ( $slice as $r ) {
			$gan   = (int) ( $r['ganancia_cup'] ?? 0 );
			$parte = (int) ( $r['parte_app_cup'] ?? 0 );
			$cal   = isset( $r['calificacion'] ) && null !== $r['calificacion'] ? (int) $r['calificacion'] : null;
			if ( null !== $cal && ( $cal < 1 || $cal > 5 ) ) { $cal = null; }
			$tienda = trim( (string) ( $r['tienda_texto'] ?? '' ) );
			$items[] = array(
				'id'              => (int) ( $r['id'] ?? 0 ),
				'ref'             => '#' . (string) ( $r['number'] ?? ( $r['id'] ?? '' ) ),
				'fecha'           => self::fecha_cuba_texto( (int) ( $r['ts'] ?? 0 ), $now_cuba ),
				'zona'            => (string) ( $r['zona'] ?? '' ),
				'ganancia_cup'    => $gan,
				'ganancia_texto'  => self::cup( $gan ),
				'tienda_texto'    => '' !== $tienda ? $tienda : 'Sin cobro',
				'parte_app_cup'   => $parte,
				'parte_app_texto' => self::cup( $parte ),
				'calificacion'    => $cal,
			);
		}

		return array(
			'ok'          => true,
			'periodo'     => $periodo,
			'page'        => $page,
			'limit'       => $limit,
			'total_items' => $total_items,
			'has_more'    => ( $offset + count( $items ) ) < $total_items,
			'totales'     => array(
				'carreras'        => $total_items,
				'ganancia_cup'    => $sum_gan,
				'ganancia_texto'  => self::cup( $sum_gan ),
				'parte_app_cup'   => $sum_parte,
				'parte_app_texto' => self::cup( $sum_parte ),
			),
			'items'       => $items,
		);
	}

	/** Consulta real en WooCommerce para el mensajero autenticado. */
	public static function consultar( int $uid, string $periodo = 'mes', int $page = 1, int $limit = 20, int $id = 0 ): array {
		if ( $uid <= 0 ) { return array( 'ok' => false ); }
		$tz       = new DateTimeZone( 'America/Havana' );
		$now_cuba = new DateTimeImmutable( 'now', $tz );
		$periodo  = self::normalizar_periodo( $periodo );

		$args = array(
			'limit'      => 500,
			'type'       => 'shop_order',
			'orderby'    => 'date',
			'order'      => 'DESC',
			'meta_key'   => '_cvd_messenger_user_id',
			'meta_value' => $uid,
		);
		// Para periodos acotados, estrechamos la consulta en WooCommerce con margen de seguridad.
		if ( 'hoy' === $periodo ) {
			$args['date_created'] = '>=' . ( $now_cuba->getTimestamp() - 10 * DAY_IN_SECONDS );
		} elseif ( 'semana' === $periodo ) {
			$args['date_created'] = '>=' . ( $now_cuba->getTimestamp() - 21 * DAY_IN_SECONDS );
		} elseif ( 'mes' === $periodo ) {
			$args['date_created'] = '>=' . ( $now_cuba->getTimestamp() - 45 * DAY_IN_SECONDS );
		}

		$orders = $id ? array( wc_get_order( $id ) ) : wc_get_orders( $args );
		$rows   = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund
				|| $uid !== absint( $order->get_meta( '_cvd_messenger_user_id', true ) ) ) { continue; }
			if ( class_exists( 'CVD_Tarjeta_Carrera' ) && CVD_Tarjeta_Carrera::is_test( $order ) ) { continue; }
			$at = (string) $order->get_meta( '_cvd_delivered_at', true );
			if ( '' === $at ) { continue; }
			if ( class_exists( 'CVD_Tarjeta_Carrera' ) && ! in_array( CVD_Tarjeta_Carrera::stage( $order, $uid ), array( 'delivered', 'closed' ), true ) ) {
				continue;
			}
			$ts = strtotime( $at . ' UTC' );
			if ( ! $ts ) { continue; }
			$dt_cuba = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );

			// Ganancia del mensajero (misma fuente que Billetera: _cvd_shipping_fee_cup)
			$fee = absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
			if ( ! $fee && class_exists( 'CVD_Delivery' ) && method_exists( 'CVD_Delivery', 'shipping_fee_cup' ) ) {
				$fee = absint( CVD_Delivery::shipping_fee_cup( $order ) );
			}

			// Dinero de la tienda (misma fuente que Billetera)
			$tienda_txt = '';
			if ( class_exists( 'CVD_Tarjeta_Carrera' ) ) {
				$bring = CVD_Tarjeta_Carrera::bring_after( $order )['bring'] ?? array();
				$tienda_txt = CVD_Tarjeta_Carrera::money_text( $bring );
			}

			// Parte de Pa'llá (consistente con CVD_Palla_Parte)
			$parte = 0;
			if ( class_exists( 'CVD_Palla_Parte' ) ) {
				$parte = CVD_Palla_Parte::cuenta( $order ) ? CVD_Palla_Parte::cut_of( $order ) : 0;
			} else {
				$stored = $order->get_meta( '_cvd_palla_cut_cup', true );
				$parte  = '' !== (string) $stored ? min( $fee, absint( $stored ) ) : 0;
			}

			// Calificación del cliente si existe
			$cal = null;
			$r1 = absint( $order->get_meta( '_cvd_customer_rating', true ) );
			$r2 = absint( $order->get_meta( '_cvd_delivery_rating', true ) );
			$resena = $order->get_meta( '_cvd_resena_cliente', true );
			$r3 = is_array( $resena ) ? absint( $resena['estrellas'] ?? 0 ) : 0;
			foreach ( array( $r1, $r2, $r3 ) as $cand ) {
				if ( $cand >= 1 && $cand <= 5 ) { $cal = $cand; break; }
			}

			$rows[] = array(
				'id'            => $order->get_id(),
				'number'        => (string) $order->get_order_number(),
				'ts'            => $ts,
				'day'           => $dt_cuba->format( 'Y-m-d' ),
				'zona'          => class_exists( 'CVD_Delivery' ) ? CVD_Delivery::destination_zone( $order ) : '',
				'ganancia_cup'  => $fee,
				'tienda_texto'  => $tienda_txt,
				'parte_app_cup' => $parte,
				'calificacion'  => $cal,
				'is_test'       => false,
			);
		}

		$result = self::filtrar_y_paginar( $rows, $id ? 'todas' : $periodo, $id ? 1 : $page, $limit, $now_cuba );
		foreach ( $result['items'] as &$item ) {
			$order = wc_get_order( $item['id'] );
			if ( ! $order instanceof WC_Order || $uid !== absint( $order->get_meta( '_cvd_messenger_user_id', true ) ) ) {
				$item = null;
				continue;
			}
			$customer = CVD_Palla_Api::customer( $order );
			$item += array(
				'cliente'   => $customer['name'],
				'direccion' => $customer['address'],
				'referencia'=> $customer['reference'],
				'telefono'  => $customer['phone'],
				'productos' => CVD_Order_Lines::texts( $order ),
				'cobro'     => $item['tienda_texto'],
				'estado'    => 'closed' === CVD_Tarjeta_Carrera::stage( $order, $uid ) ? 'Cerrada' : 'Entregada',
			);
		}
		unset( $item );
		$result['items'] = array_values( array_filter( $result['items'] ) );
		return $id ? ( $result['items'] ? array( 'ok' => true, 'vale' => $result['items'][0] ) : array( 'ok' => false ) ) : $result;
	}
}
