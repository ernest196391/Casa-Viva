<?php

defined( 'ABSPATH' ) || exit;

/**
 * aviso-pago-mensajero-2712 (Ernesto 27-dic-2026): cuando CORE 2.0 (o la contabilidad de mensajeros) registra una
 * liquidación o un pago de un mensajero, el mensajero recibe el aviso en Pa'llá:
 *   - en la campanita (buzón CVD_Palla_Avisos, GET /palla/avisos), y
 *   - en el teléfono (web push + ntfy de la app Android, CVD_Palla_Push::avisar), si tiene avisos dados de alta.
 *
 * CORE 2.0 lo dispara con la misma llave del panel (cabecera X-Nexo-Panel-Key):
 *   POST /wp-json/casa-viva/v1/panel/messenger-settlement-notice
 *   GET  /wp-json/casa-viva/v1/panel/messenger-settlement-notice?courier_id=ID   (solo lee el registro, no avisa)
 *
 * Idempotente: la misma liquidación (courier_id + referencia, o idempotency_key) no avisa dos veces.
 * dry_run=true devuelve el texto que saldría sin guardar nada ni enviar nada.
 * Automático en WordPress: al marcar «pagada» una liquidación en /contabilidad-mensajeros/ (CVD_Messenger_Accounting).
 * Los pagos de la «parte» de Pa'llá (el mensajero paga a la tienda) ya dejan su aviso en la campanita y no se tocan aquí.
 */
final class CVD_Palla_Pago_Aviso {
	private const NS   = 'casa-viva/v1';
	public const LOG   = '_cvd_palla_pago_avisos';
	private const MAX_LOG = 60;
	private const KINDS = array( 'liquidacion', 'pago' );

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'cvd_messenger_settlement_paid', array( __CLASS__, 'on_settlement_paid' ), 10, 2 );
	}

	public static function routes(): void {
		$auth = array( 'CVD_Panel_Bridge', 'authorized' );
		register_rest_route( self::NS, '/panel/messenger-settlement-notice', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_notice' ), 'permission_callback' => $auth ),
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_log' ), 'permission_callback' => $auth ),
		) );
	}

	private static function out( $data, int $status = 200 ): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'Casa Viva: aviso de pago al mensajero' );
		$r = rest_ensure_response( $data );
		$r->set_status( $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	// ------------------------------------------------------------------ reglas puras

	public static function money( float $amount, string $currency ): string {
		$currency = strtoupper( $currency );
		if ( 'CUP' === $currency ) { return number_format( $amount, 0, ',', '.' ) . ' CUP'; }
		$dec = ( floor( $amount ) === $amount ) ? 0 : 2;
		return number_format( $amount, $dec, ',', '.' ) . ' ' . $currency;
	}

	/** Fecha legible en hora de Cuba: «27 dic, 2:40 PM». Acepta ISO, «Y-m-d H:i:s» (UTC) o timestamp. */
	public static function fecha_texto( $date ): string {
		$ts = 0;
		if ( is_numeric( $date ) && (int) $date > 1000000000 ) { $ts = (int) $date; }
		elseif ( is_string( $date ) && '' !== trim( $date ) ) {
			$s = trim( $date );
			try {
				$dt = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s ) ? new DateTimeImmutable( $s . ' 12:00:00', new DateTimeZone( 'Etc/GMT+4' ) )
					: new DateTimeImmutable( $s, preg_match( '/(Z|[+-]\d{2}:?\d{2})$/', $s ) ? null : new DateTimeZone( 'UTC' ) );
				$ts = $dt->getTimestamp();
			} catch ( Throwable $e ) { $ts = 0; }
		}
		if ( $ts <= 0 ) { $ts = time(); }
		$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( 'Etc/GMT+4' ) );
		$meses = array( 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		$h = (int) $dt->format( 'G' );
		return $dt->format( 'j' ) . ' ' . $meses[ (int) $dt->format( 'n' ) - 1 ] . ', ' . ( $h % 12 ?: 12 ) . ':' . $dt->format( 'i' ) . ' ' . ( $h < 12 ? 'AM' : 'PM' );
	}

	/** @return string[] números de pedido limpios, sin repetir */
	public static function orders_list( $orders ): array {
		if ( is_string( $orders ) ) { $orders = preg_split( '/[\s,;]+/', $orders ); }
		$out = array();
		foreach ( (array) $orders as $o ) {
			if ( is_array( $o ) ) { $o = $o['number'] ?? ( $o['order'] ?? ( $o['id'] ?? '' ) ); }
			if ( ! is_scalar( $o ) ) { continue; }
			$o = ltrim( preg_replace( '/[^0-9A-Za-z\-]/', '', (string) $o ), '#' );
			if ( '' !== $o ) { $out[ $o ] = '#' . $o; }
		}
		return array_values( $out );
	}

	/** Texto exacto del aviso. @return array{tipo:string,titulo:string,detalle:string,destino:string} */
	public static function texto( string $kind, float $amount, string $currency, string $reference, $date, array $orders, string $method = '' ): array {
		$monto = self::money( $amount, $currency );
		$titulo = ( 'pago' === $kind ? '💸 Te pagaron ' : '💸 Liquidación registrada: ' ) . $monto;
		$partes = array( self::fecha_texto( $date ) );
		if ( '' !== trim( $method ) ) { $partes[] = trim( $method ); }
		if ( '' !== trim( $reference ) ) { $partes[] = 'Ref. ' . trim( $reference ); }
		if ( $orders ) {
			$show = array_slice( $orders, 0, 6 );
			$partes[] = ( 1 === count( $orders ) ? 'Pedido ' : 'Pedidos ' ) . implode( ', ', $show ) . ( count( $orders ) > 6 ? ' y ' . ( count( $orders ) - 6 ) . ' más' : '' );
		}
		$partes[] = 'Toca para ver tu cuenta.';
		return array( 'tipo' => 'ok', 'titulo' => $titulo, 'detalle' => implode( ' · ', $partes ), 'destino' => '#mi-cuenta' );
	}

	public static function dedupe_key( int $courier_id, string $kind, string $reference, string $idem, float $amount, string $currency, $date, array $orders ): string {
		if ( '' !== $idem ) { return 'idem:' . $courier_id . ':' . substr( hash( 'sha256', $idem ), 0, 24 ); }
		if ( '' !== $reference ) { return 'ref:' . $courier_id . ':' . $kind . ':' . substr( hash( 'sha256', mb_strtolower( trim( $reference ) ) ), 0, 24 ); }
		return 'auto:' . $courier_id . ':' . substr( hash( 'sha256', $kind . '|' . $amount . '|' . $currency . '|' . ( is_scalar( $date ) ? (string) $date : '' ) . '|' . implode( ',', $orders ) ), 0, 24 );
	}

	// ------------------------------------------------------------------ núcleo

	private static function log( int $uid ): array {
		$raw = get_user_meta( $uid, self::LOG, true );
		return is_array( $raw ) ? array_values( $raw ) : array();
	}

	/**
	 * Registra el aviso en la campanita y lo manda al teléfono.
	 * $a: courier_id, amount, currency, reference, date, orders, kind, method, idempotency_key, dry_run, push, source.
	 * @return array|WP_Error
	 */
	public static function notify( array $a ) {
		$uid = absint( $a['courier_id'] ?? 0 );
		$user = $uid ? get_userdata( $uid ) : false;
		if ( ! $user instanceof WP_User ) { return new WP_Error( 'cvd_courier_not_found', 'Mensajero no encontrado.', array( 'status' => 404 ) ); }
		$is_messenger = in_array( 'cvd_messenger', (array) $user->roles, true )
			|| ( class_exists( 'CVD_Registration' ) && method_exists( 'CVD_Registration', 'is_approved_messenger' ) && CVD_Registration::is_approved_messenger( $user ) )
			|| ( class_exists( 'CVD_Registration' ) && method_exists( 'CVD_Registration', 'has_program_account' ) && CVD_Registration::has_program_account( $user, 'mensajero' ) );
		if ( ! $is_messenger ) { return new WP_Error( 'cvd_not_courier', 'Esa cuenta no es de mensajero.', array( 'status' => 422 ) ); }

		$amount = (float) str_replace( ',', '.', preg_replace( '/[^\d.,]/', '', (string) ( $a['amount'] ?? '' ) ) );
		if ( ! ( $amount > 0 ) ) { return new WP_Error( 'cvd_bad_amount', 'El monto debe ser mayor que 0.', array( 'status' => 422 ) ); }
		$currency = strtoupper( sanitize_key( (string) ( $a['currency'] ?? 'CUP' ) ) );
		if ( ! in_array( $currency, array( 'CUP', 'USD', 'EUR', 'MLC' ), true ) ) { return new WP_Error( 'cvd_bad_currency', 'Moneda no válida (CUP, USD, EUR o MLC).', array( 'status' => 422 ) ); }
		$kind = sanitize_key( (string) ( $a['kind'] ?? 'liquidacion' ) );
		if ( ! in_array( $kind, self::KINDS, true ) ) { $kind = 'liquidacion'; }
		$reference = class_exists( 'CVD_Palla_Avisos' ) ? CVD_Palla_Avisos::limpiar( sanitize_text_field( (string) ( $a['reference'] ?? '' ) ), 60 ) : sanitize_text_field( (string) ( $a['reference'] ?? '' ) );
		$method    = sanitize_text_field( (string) ( $a['method'] ?? '' ) );
		$method    = mb_substr( $method, 0, 40 );
		$date      = $a['date'] ?? '';
		$orders    = self::orders_list( $a['orders'] ?? array() );
		$idem      = mb_substr( sanitize_text_field( (string) ( $a['idempotency_key'] ?? '' ) ), 0, 120 );
		$dry       = ! empty( $a['dry_run'] );
		$push      = ! isset( $a['push'] ) || ! empty( $a['push'] );
		$source    = mb_substr( sanitize_text_field( (string) ( $a['source'] ?? 'core2' ) ), 0, 40 );

		$text = self::texto( $kind, $amount, $currency, $reference, $date, $orders, $method );
		$key  = self::dedupe_key( $uid, $kind, $reference, $idem, $amount, $currency, $date, $orders );

		$log = self::log( $uid );
		foreach ( $log as $row ) {
			if ( (string) ( $row['key'] ?? '' ) === $key ) {
				return array( 'ok' => true, 'already' => true, 'courier_id' => $uid, 'dedupe_key' => $key, 'aviso' => $text, 'previous' => $row );
			}
		}
		if ( $dry ) {
			return array( 'ok' => true, 'dry_run' => true, 'already' => false, 'courier_id' => $uid, 'dedupe_key' => $key, 'aviso' => $text, 'would_push' => $push );
		}

		// Candado corto para que dos llamadas simultáneas no dupliquen el aviso.
		global $wpdb;
		$lock = 'cvd_palla_pago_' . substr( md5( $key ), 0, 20 );
		$got = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
		try {
			$log = self::log( $uid );
			foreach ( $log as $row ) {
				if ( (string) ( $row['key'] ?? '' ) === $key ) {
					return array( 'ok' => true, 'already' => true, 'courier_id' => $uid, 'dedupe_key' => $key, 'aviso' => $text, 'previous' => $row );
				}
			}
			$inbox = false;
			if ( class_exists( 'CVD_Palla_Avisos' ) ) {
				CVD_Palla_Avisos::emitir( $uid, $text['tipo'], $text['titulo'], $text['detalle'], $text['destino'] );
				$inbox = true;
			}
			$pushed = false;
			if ( $push && class_exists( 'CVD_Palla_Push' ) && method_exists( 'CVD_Palla_Push', 'avisar' ) ) {
				try {
					CVD_Palla_Push::avisar( $uid, 'pago', $text['titulo'], $text['detalle'], home_url( '/palla/#avisos' ), array( 'pago' ) );
					$pushed = true;
				} catch ( Throwable $e ) { $pushed = false; }
			}
			$entry = array(
				'key' => $key, 'kind' => $kind, 'amount' => $amount, 'currency' => $currency, 'reference' => $reference,
				'orders' => $orders, 'titulo' => $text['titulo'], 'detalle' => $text['detalle'], 'inbox' => $inbox,
				'push' => $push ? ( $pushed ? 'enviado' : 'fallo' ) : 'omitido', 'source' => $source, 'at' => time(),
			);
			array_unshift( $log, $entry );
			update_user_meta( $uid, self::LOG, array_slice( $log, 0, self::MAX_LOG ) );
			return array( 'ok' => true, 'already' => false, 'courier_id' => $uid, 'dedupe_key' => $key, 'aviso' => $text, 'inbox' => $inbox, 'push' => $entry['push'] );
		} finally {
			if ( $got ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		}
	}

	// ------------------------------------------------------------------ REST

	public static function rest_notice( WP_REST_Request $request ) {
		$p = (array) $request->get_json_params();
		if ( ! $p ) { $p = (array) $request->get_params(); }
		$courier = $p['courier_id'] ?? ( $p['messenger_id'] ?? ( $p['user_id'] ?? 0 ) );
		$res = self::notify( array(
			'courier_id'      => $courier,
			'amount'          => $p['amount'] ?? ( $p['amount_cup'] ?? 0 ),
			'currency'        => $p['currency'] ?? 'CUP',
			'reference'       => $p['reference'] ?? '',
			'date'            => $p['date'] ?? ( $p['paid_at'] ?? '' ),
			'orders'          => $p['orders'] ?? array(),
			'kind'            => $p['kind'] ?? 'liquidacion',
			'method'          => $p['method'] ?? '',
			'idempotency_key' => $p['idempotency_key'] ?? '',
			'dry_run'         => ! empty( $p['dry_run'] ),
			'push'            => ! isset( $p['push'] ) || ! empty( $p['push'] ),
			'source'          => $p['source'] ?? ( 'core2' . ( ! empty( $p['by'] ) ? ':' . sanitize_text_field( (string) $p['by'] ) : '' ) ),
		) );
		if ( is_wp_error( $res ) ) { return $res; }
		return self::out( $res );
	}

	public static function rest_log( WP_REST_Request $request ) {
		$uid = absint( $request->get_param( 'courier_id' ) );
		if ( ! $uid || ! get_userdata( $uid ) ) { return new WP_Error( 'cvd_courier_not_found', 'Mensajero no encontrado.', array( 'status' => 404 ) ); }
		return self::out( array( 'ok' => true, 'courier_id' => $uid, 'items' => self::log( $uid ) ) );
	}

	/** Liquidación marcada «pagada» en /contabilidad-mensajeros/ (CVD_Messenger_Accounting::admin_action). */
	public static function on_settlement_paid( $settlement_id, $reference = '' ): void {
		global $wpdb;
		$id = absint( $settlement_id );
		if ( ! $id ) { return; }
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}cvd_messenger_settlements WHERE id=%d", $id ), ARRAY_A );
		if ( ! $row || 'paid' !== (string) $row['status'] ) { return; }
		$orders = $wpdb->get_col( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}cvd_messenger_settlement_items WHERE settlement_id=%d ORDER BY order_id", $id ) );
		$numbers = array();
		foreach ( (array) $orders as $oid ) {
			$o = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $oid ) : null;
			$numbers[] = $o ? $o->get_order_number() : (string) $oid;
		}
		try {
			self::notify( array(
				'courier_id' => (int) $row['messenger_user_id'],
				'amount'     => (float) $row['amount'],
				'currency'   => (string) ( $row['currency'] ?: 'CUP' ),
				'reference'  => (string) ( $reference ?: ( $row['reference'] ?? '' ) ) ?: ( 'LIQ-' . $id ),
				'date'       => (string) ( $row['paid_at'] ?? '' ),
				'orders'     => $numbers,
				'kind'       => 'pago',
				'source'     => 'wp-contabilidad-mensajeros',
			) );
		} catch ( Throwable $e ) { error_log( 'Pa\'llá aviso de pago: ' . $e->getMessage() ); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
