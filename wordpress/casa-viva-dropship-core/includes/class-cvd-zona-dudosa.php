<?php

defined( 'ABSPATH' ) || exit;

/**
 * 11-dic-2026 (Pedri, #7411): «zona dudosa». Compara el texto de la dirección con el reparto que se cobró y avisa, sin
 * cambiar nunca la tarifa ni el pedido (solo lectura). Caso real: dirección «Miraflores nuevos» con reparto cobrado
 * «Miraflores Viejos» (2.800 CUP) y el vale no decía nada; el mensajero cobró menos de lo que le correspondía.
 *
 * Dos reglas, a propósito conservadoras (en 30 días el pedido tipo real fue 1 de 224; un aviso falso solo cuesta una mirada):
 *  - variante:      la dirección dice «<primera palabra del reparto cobrado> nuevo/viejo/norte/sur…» y esa variante no es la cobrada.
 *  - otro_reparto:  la dirección nombra OTRO reparto del mismo municipio con tarifa MAYOR (≥ 100 CUP) y no nombra el cobrado.
 *                   No cuenta si el nombre va detrás de «calle/entre/e/y/esquina…» (es una calle) ni el nombre del propio municipio.
 * Interruptor: opción cvd_zona_dudosa = no (apaga el aviso en el panel de vales y en el vale del bot).
 *
 * 11-dic-2026 (Ernesto): además
 *  - «Zona mal puesta»: botón en la tarjeta de carrera del mensajero → queda un reporte en el pedido (_cvd_zona_reporte), nota
 *    en el pedido y escalación URGENTE para Operaciones (la recoge un cron del VPS con GET /bot/zona-reportes y la pone en
 *    /root/supervisor/alertas-niveles.json). NUNCA cambia tarifa ni pago: Operaciones lo revisa y decide.
 *  - Regla de pago (cvd_zona_pago_regla): el mensajero cobra SIEMPRE la zona real; Casa Viva cubre la primera vez de la gestora
 *    y a la gestora se le descuenta si repite (ventana de 90 días). La regla solo orienta a Operaciones; no mueve dinero.
 *  - Registro de ajustes (cvd_ajustes_mensajeros): anotación de «+N CUP a X por #Y», sin asiento en el libro de pagos.
 *  - Resumen diario: GET /bot/zonas-dudosas?days=N (lo lee el cron de las 8:20; no manda WhatsApp).
 */
final class CVD_Zona_Dudosa {
	public const OPTION = 'cvd_zona_dudosa';
	public const MIN_DELTA = 100;
	private const QUALIFIERS = array( 'nuevo', 'nuevos', 'nueva', 'nuevas', 'viejo', 'viejos', 'vieja', 'viejas', 'norte', 'sur', 'este', 'oeste', 'alto', 'alta', 'bajo', 'baja' );
	private const STREET_WORDS = array( 'calle', 'ave', 'avenida', 'calzada', 'entre', 'e', 'y', 'esquina', 'esq', 'con', 'no', 'num', 'numero', 'camino', 'carretera', 'final' );

	public static function enabled(): bool {
		return 'no' !== get_option( self::OPTION, 'si' );
	}

	/** Minúsculas, sin acentos ni signos, espacios simples. */
	public static function fold( string $value ): string {
		$value = function_exists( 'remove_accents' ) ? remove_accents( $value ) : strtr( $value, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n' ) );
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $value ) ) ) );
	}

	/**
	 * @param array $in  municipality, zone (reparto cobrado), address (dirección + entre calles), fee (CUP cobrados)
	 * @param array $rates  filas de CVD_Shipping_Rates::rates() (municipality, zone, fee, active)
	 * @return array  lista de avisos: array( code, mentioned, charged, charged_fee, mentioned_fee, delta, text )
	 */
	public static function check( array $in, array $rates ): array {
		$municipality = self::fold( (string) ( $in['municipality'] ?? '' ) );
		$charged = self::fold( (string) ( $in['zone'] ?? '' ) );
		$address = ' ' . self::fold( (string) ( $in['address'] ?? '' ) ) . ' ';
		if ( '' === $municipality || '' === $charged || '  ' === $address ) { return array(); }
		$charged_label = (string) $in['zone'];
		$charged_fee = (int) ( $in['fee'] ?? 0 );
		$zones = array();
		foreach ( $rates as $row ) {
			if ( empty( $row['active'] ) || '' === trim( (string) ( $row['zone'] ?? '' ) ) || self::fold( (string) $row['municipality'] ) !== $municipality ) { continue; }
			$zones[ self::fold( (string) $row['zone'] ) ] = array( 'label' => (string) $row['zone'], 'fee' => (int) $row['fee'] );
		}
		if ( ! $zones ) { return array(); }
		if ( isset( $zones[ $charged ] ) ) { $charged_label = $zones[ $charged ]['label']; if ( ! $charged_fee ) { $charged_fee = $zones[ $charged ]['fee']; } }
		$out = array();

		// 1) Variante: «Miraflores nuevos» frente a «Miraflores Viejos».
		$tokens = explode( ' ', $charged );
		$family = $tokens[0];
		if ( strlen( $family ) >= 5 ) {
			$own = array_intersect( $tokens, self::QUALIFIERS );
			if ( preg_match_all( '/ ' . preg_quote( $family, '/' ) . ' (' . implode( '|', self::QUALIFIERS ) . ') /', $address, $found ) ) {
				foreach ( $found[1] as $qualifier ) {
					if ( in_array( $qualifier, $own, true ) ) { continue; }
					$mentioned = ucfirst( $family ) . ' ' . $qualifier;
					$out[] = array(
						'code' => 'variante', 'mentioned' => $mentioned, 'charged' => $charged_label, 'charged_fee' => $charged_fee, 'mentioned_fee' => 0, 'delta' => 0,
						'text' => sprintf( 'La dirección dice «%s» pero se cobró «%s»%s', $mentioned, $charged_label, $charged_fee ? ' (' . number_format( $charged_fee, 0, ',', '.' ) . ' CUP)' : '' ),
					);
					break;
				}
			}
		}

		// 2) Otro reparto del mismo municipio con tarifa mayor, nombrado en la dirección y sin nombrar el cobrado.
		if ( ! $out && false === strpos( $address, ' ' . $charged . ' ' ) ) {
			$best = null;
			foreach ( $zones as $key => $zone ) {
				if ( $key === $charged || $key === $municipality || false !== strpos( $municipality, $key ) || strlen( $key ) < 5 || $zone['fee'] - $charged_fee < self::MIN_DELTA ) { continue; }
				if ( false !== strpos( ' ' . $charged . ' ', ' ' . $key . ' ' ) || false !== strpos( ' ' . $key . ' ', ' ' . $charged . ' ' ) ) { continue; } // «El Náutico» vs «Náutico», «Nuevo Santiago» vs «Santiago»: mismo sitio
				if ( ! preg_match( '/ (\S+ )?' . preg_quote( $key, '/' ) . ' /', $address, $m, PREG_OFFSET_CAPTURE ) ) { continue; }
				$before = trim( (string) ( $m[1][0] ?? '' ) );
				if ( '' !== $before && in_array( $before, self::STREET_WORDS, true ) ) { continue; }
				// «e/ Parque y Nueva, Sevillano»: sin la palabra de antes no se puede saber; con ella como calle sí se descarta arriba.
				if ( ! $best || $zone['fee'] > $best['fee'] ) { $best = $zone; }
			}
			if ( $best ) {
				$out[] = array(
					'code' => 'otro_reparto', 'mentioned' => $best['label'], 'charged' => $charged_label, 'charged_fee' => $charged_fee, 'mentioned_fee' => $best['fee'], 'delta' => $best['fee'] - $charged_fee,
					'text' => sprintf( 'La dirección nombra «%s» (%s CUP) pero se cobró «%s»%s', $best['label'], number_format( $best['fee'], 0, ',', '.' ), $charged_label, $charged_fee ? ' (' . number_format( $charged_fee, 0, ',', '.' ) . ' CUP)' : '' ),
				);
			}
		}
		return $out;
	}

	/** Avisos de un pedido de WooCommerce (vacío si es recogida, si está apagado o si no hay nada dudoso). */
	public static function for_order( $order ): array {
		if ( ! self::enabled() || ! $order instanceof WC_Order || 'delivery' !== $order->get_meta( '_cvd_fulfillment_type', true ) ) { return array(); }
		$zone = (string) $order->get_meta( '_cvd_locality', true );
		if ( '' === trim( $zone ) || ! class_exists( 'CVD_Shipping_Rates' ) ) { return array(); }
		$address = trim( implode( ' ', array_filter( array( $order->get_shipping_address_1() ?: $order->get_billing_address_1(), $order->get_shipping_address_2() ?: $order->get_billing_address_2() ) ) ) );
		return self::check( array( 'municipality' => $order->get_billing_city(), 'zone' => $zone, 'address' => $address, 'fee' => absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) ) ), CVD_Shipping_Rates::rates() );
	}

	/** Una línea para el vale / panel («⚠️» lo pone quien la enseña). '' si no hay aviso. */
	public static function line( $order ): string {
		$warnings = self::for_order( $order );
		return $warnings ? $warnings[0]['text'] . '. Confirma el reparto con la gestora o la tienda antes de salir.' : '';
	}

	// ------------------------------------------------------------------ 11-dic: reporte del mensajero, regla de pago y registro

	public const REPORT_META = '_cvd_zona_reporte';           // lista de reportes del pedido
	public const REPORT_FLAG = '_cvd_zona_reporte_abierto';   // '1' mientras haya uno abierto (para buscar)
	public const CONFIRMED_META = '_cvd_zona_mal_confirmada'; // '1' si Operaciones confirmó que la zona estaba mal (cuenta para «repite»)
	public const RULE_OPTION = 'cvd_zona_pago_regla';
	public const ADJUST_OPTION = 'cvd_ajustes_mensajeros';
	private const NS = 'casa-viva/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$auth = array( 'CVD_Bot_Bridge', 'authorized' );
		register_rest_route( self::NS, '/bot/zona-reportes', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'pending_request' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/bot/zona-reportes/(?P<id>\d+)/done', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'done_request' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/bot/zona-reportes/(?P<id>\d+)/revisado', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'review_request' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/bot/zonas-dudosas', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'daily_request' ), 'permission_callback' => $auth ) );
	}

	/** Regla de pago acordada por Ernesto el 11-dic-2026. Configurable con la opción cvd_zona_pago_regla. */
	public static function rule(): array {
		$default = array(
			'mensajero_cobra'       => 'zona_real',  // el mensajero cobra siempre la zona real
			'casa_viva_cubre'       => 'primera_vez', // Casa Viva cubre la diferencia la primera vez de esa gestora
			'gestora_repite'        => 'descontar',   // si la gestora repite, se le descuenta de su comisión (lo decide Operaciones al revisar)
			'ventana_dias'          => 90,
			'mueve_dinero_solo'     => 'no',          // esta clase nunca mueve dinero: solo avisa y registra
		);
		$custom = get_option( self::RULE_OPTION, array() );
		return is_array( $custom ) ? array_merge( $default, $custom ) : $default;
	}

	/** Cuántas veces ya se confirmó una zona mal puesta de la misma gestora en la ventana (sin contar $exclude). */
	public static function previous_confirmed( WC_Order $order ): int {
		$owner = absint( $order->get_meta( '_cvd_owner_user_id', true ) );
		if ( ! $owner || 'gestora' !== sanitize_key( (string) $order->get_meta( '_cvd_owner_type', true ) ) ) { return 0; }
		$days = max( 1, absint( self::rule()['ventana_dias'] ?? 90 ) );
		$ids = wc_get_orders( array( 'limit' => 50, 'return' => 'ids', 'type' => 'shop_order', 'exclude' => array( $order->get_id() ), 'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ),
			'meta_query' => array( 'relation' => 'AND', array( 'key' => '_cvd_owner_user_id', 'value' => (string) $owner ), array( 'key' => self::CONFIRMED_META, 'value' => '1' ) ) ) );
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/** Texto de la regla aplicada a este caso (para Operaciones; no mueve dinero). */
	public static function rule_text( int $previous ): string {
		$r = self::rule();
		if ( 'primera_vez' === $r['casa_viva_cubre'] && 0 === $previous ) { return 'Regla: el mensajero cobra la zona real; primera vez de esta gestora → Casa Viva cubre la diferencia.'; }
		if ( 'descontar' === $r['gestora_repite'] ) { return 'Regla: el mensajero cobra la zona real; la gestora ya repite (' . $previous . ' antes en ' . (int) $r['ventana_dias'] . ' días) → se le descuenta la diferencia de su comisión.'; }
		return 'Regla: el mensajero cobra la zona real; Casa Viva cubre la diferencia.';
	}

	/**
	 * El mensajero toca «Zona mal puesta» en su tarjeta. Solo anota (nunca cambia tarifa ni pago).
	 * → 'ok' | 'already' | 'empty' | 'test'
	 */
	public static function report( WC_Order $order, $messenger, string $real_zone, string $note = '' ): string {
		$real_zone = trim( sanitize_text_field( $real_zone ) ); $note = trim( sanitize_textarea_field( $note ) );
		if ( strlen( $real_zone ) < 3 ) { return 'empty'; }
		$reports = $order->get_meta( self::REPORT_META, true ); $reports = is_array( $reports ) ? $reports : array();
		foreach ( $reports as $r ) { if ( 'abierto' === ( $r['status'] ?? '' ) ) { return 'already'; } }
		$id = count( $reports ) + 1;
		$reports[] = array( 'id' => $id, 'at' => gmdate( 'c' ), 'messenger_id' => (int) $messenger->ID, 'messenger' => (string) $messenger->display_name, 'real_zone' => function_exists( 'mb_substr' ) ? mb_substr( $real_zone, 0, 80 ) : substr( $real_zone, 0, 80 ),
			'note' => function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 300 ) : substr( $note, 0, 300 ), 'charged_zone' => (string) $order->get_meta( '_cvd_locality', true ), 'charged_fee' => absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) ),
			'status' => 'abierto', 'notified' => 0 );
		$order->update_meta_data( self::REPORT_META, $reports );
		$order->update_meta_data( self::REPORT_FLAG, '1' );
		$order->add_order_note( '📍 ' . $messenger->display_name . ' avisó «zona mal puesta» desde su tarjeta de carrera: la zona real es «' . $real_zone . '» (se cobró «' . (string) $order->get_meta( '_cvd_locality', true ) . '»)' . ( '' !== $note ? ' — «' . $note . '»' : '' ) . '. Operaciones lo revisa; no se cambió ninguna tarifa.' );
		$order->save();
		return 'ok';
	}

	/** Operaciones revisó el reporte abierto. $confirmed = true: la zona sí estaba mal (cuenta para «repite»). */
	public static function close_report( WC_Order $order, string $by, bool $confirmed, string $note = '' ): bool {
		$reports = $order->get_meta( self::REPORT_META, true ); if ( ! is_array( $reports ) ) { return false; }
		$done = false;
		foreach ( $reports as &$r ) {
			if ( 'abierto' !== ( $r['status'] ?? '' ) ) { continue; }
			$r['status'] = $confirmed ? 'confirmado' : 'descartado'; $r['reviewed_at'] = gmdate( 'c' ); $r['reviewed_by'] = sanitize_text_field( $by ); $r['review_note'] = sanitize_text_field( $note ); $done = true;
		}
		unset( $r );
		if ( ! $done ) { return false; }
		$order->update_meta_data( self::REPORT_META, $reports );
		$order->delete_meta_data( self::REPORT_FLAG );
		if ( $confirmed ) { $order->update_meta_data( self::CONFIRMED_META, '1' ); }
		$order->add_order_note( '📍 Zona mal puesta revisada por ' . sanitize_text_field( $by ) . ': ' . ( $confirmed ? 'CONFIRMADA' : 'descartada' ) . ( '' !== $note ? ' — ' . sanitize_text_field( $note ) : '' ) . '.' );
		$order->save();
		return true;
	}

	/** Reporte abierto del pedido, o null. */
	public static function open_report( WC_Order $order ): ?array {
		$reports = $order->get_meta( self::REPORT_META, true );
		foreach ( is_array( $reports ) ? $reports : array() as $r ) { if ( 'abierto' === ( $r['status'] ?? '' ) ) { return $r; } }
		return null;
	}

	/**
	 * Registro de un ajuste a un mensajero (solo anotación): NO crea asiento en cvd_messenger_ledger ni cambia la ganancia del pedido.
	 * Quien pague (Operaciones) lo hace aparte y lo marca aquí con 'pagado'.
	 */
	public static function log_adjustment( int $order_id, int $messenger_id, int $amount_cup, string $reason, string $by, string $status = 'registrado' ): array {
		$log = get_option( self::ADJUST_OPTION, array() ); $log = is_array( $log ) ? $log : array();
		$entry = array( 'id' => count( $log ) + 1, 'at' => gmdate( 'c' ), 'order_id' => $order_id, 'messenger_id' => $messenger_id, 'amount_cup' => $amount_cup, 'reason' => sanitize_text_field( $reason ), 'by' => sanitize_text_field( $by ), 'status' => $status, 'moves_money' => false );
		$log[] = $entry;
		update_option( self::ADJUST_OPTION, array_slice( $log, -500 ), false );
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$meta = $order->get_meta( '_cvd_ajustes_mensajero', true ); $meta = is_array( $meta ) ? $meta : array(); $meta[] = $entry;
			$order->update_meta_data( '_cvd_ajustes_mensajero', $meta );
			$order->add_order_note( sprintf( '🧾 Ajuste anotado para el mensajero (solo registro, sin mover dinero): %s%s CUP — %s.', $amount_cup >= 0 ? '+' : '', number_format( $amount_cup, 0, ',', '.' ), sanitize_text_field( $reason ) ) );
			$order->save();
		}
		return $entry;
	}

	private static function real_fee( string $municipality, string $zone, ?WC_Order $order = null ): int {
		if ( ! class_exists( 'CVD_Shipping_Rates' ) ) { return 0; }
		$q = CVD_Shipping_Rates::quote( $municipality, $zone, $order ? CVD_Shipping_Rates::order_size_counts( $order ) : null ); // nb305
		return 'zone' === ( $q['status'] ?? '' ) ? absint( $q['fee'] ?? 0 ) : 0;
	}

	/** GET /bot/zona-reportes → reportes abiertos aún sin escalar (sin teléfonos ni datos del cliente). */
	public static function pending_request(): WP_REST_Response {
		$ids = wc_get_orders( array( 'limit' => 50, 'return' => 'ids', 'type' => 'shop_order', 'meta_key' => self::REPORT_FLAG, 'meta_value' => '1' ) );
		$out = array();
		foreach ( (array) $ids as $oid ) {
			$order = wc_get_order( $oid ); if ( ! $order instanceof WC_Order ) { continue; }
			$reports = $order->get_meta( self::REPORT_META, true );
			foreach ( is_array( $reports ) ? $reports : array() as $r ) {
				if ( 'abierto' !== ( $r['status'] ?? '' ) || ! empty( $r['notified'] ) ) { continue; }
				$prev = self::previous_confirmed( $order ); $real_fee = self::real_fee( $order->get_billing_city(), (string) $r['real_zone'], $order ); $charged = (int) ( $r['charged_fee'] ?? 0 );
				$out[] = array( 'order' => $oid, 'report' => (int) $r['id'], 'at' => $r['at'], 'messenger' => (string) $r['messenger'], 'municipality' => $order->get_billing_city(), 'real_zone' => (string) $r['real_zone'], 'note' => (string) ( $r['note'] ?? '' ),
					'charged_zone' => (string) $r['charged_zone'], 'charged_fee' => $charged, 'real_fee' => $real_fee, 'delta' => $real_fee ? $real_fee - $charged : null, 'previous_confirmed' => $prev, 'rule' => self::rule_text( $prev ) );
			}
		}
		return new WP_REST_Response( array( 'reports' => $out ) );
	}

	/** POST /bot/zona-reportes/{pedido}/done → el cron ya creó la escalación (no se repite). */
	public static function done_request( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) ); if ( ! $order instanceof WC_Order ) { return new WP_Error( 'cvd_no_order', 'Pedido no encontrado', array( 'status' => 404 ) ); }
		$reports = $order->get_meta( self::REPORT_META, true ); $reports = is_array( $reports ) ? $reports : array();
		foreach ( $reports as &$r ) { if ( 'abierto' === ( $r['status'] ?? '' ) ) { $r['notified'] = 1; } }
		unset( $r ); $order->update_meta_data( self::REPORT_META, $reports ); $order->save();
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/** POST /bot/zona-reportes/{pedido}/revisado {confirmada: bool, nota, por} → cierra el reporte (no toca tarifa ni pago). */
	public static function review_request( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) ); if ( ! $order instanceof WC_Order ) { return new WP_Error( 'cvd_no_order', 'Pedido no encontrado', array( 'status' => 404 ) ); }
		$ok = self::close_report( $order, (string) ( $request['por'] ?: 'operaciones' ), (bool) $request['confirmada'], (string) $request['nota'] );
		return new WP_REST_Response( array( 'ok' => $ok ) );
	}

	/** GET /bot/zonas-dudosas?days=1 → pedidos de entrega creados en los últimos N días con aviso, más reportes abiertos. Sin datos del cliente. */
	public static function daily_request( WP_REST_Request $request ): WP_REST_Response {
		$days = min( 30, max( 1, absint( $request['days'] ?: 1 ) ) );
		$ids = wc_get_orders( array( 'limit' => 300, 'return' => 'ids', 'type' => 'shop_order', 'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ), 'status' => array( 'processing', 'on-hold', 'completed', 'pending' ) ) );
		$out = array();
		foreach ( (array) $ids as $oid ) {
			$order = wc_get_order( $oid ); if ( ! $order instanceof WC_Order ) { continue; }
			foreach ( self::for_order( $order ) as $w ) { $out[] = array( 'order' => $oid, 'status' => $order->get_status(), 'code' => $w['code'], 'text' => $w['text'], 'delta' => (int) $w['delta'], 'charged_zone' => $w['charged'], 'mentioned' => $w['mentioned'] ); }
		}
		$open = array();
		$flagged = wc_get_orders( array( 'limit' => 50, 'return' => 'ids', 'type' => 'shop_order', 'meta_key' => self::REPORT_FLAG, 'meta_value' => '1' ) );
		foreach ( (array) $flagged as $oid ) { $o = wc_get_order( $oid ); $r = $o instanceof WC_Order ? self::open_report( $o ) : null; if ( $r ) { $open[] = array( 'order' => $oid, 'real_zone' => $r['real_zone'], 'charged_zone' => $r['charged_zone'], 'at' => $r['at'] ); } }
		return new WP_REST_Response( array( 'days' => $days, 'orders_checked' => count( (array) $ids ), 'warnings' => $out, 'open_reports' => $open ) );
	}
}
