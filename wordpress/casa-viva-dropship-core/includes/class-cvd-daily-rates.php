<?php

defined( 'ABSPATH' ) || exit;

/**
 * Tasa del día (3.13.51): cuánto se cobra por cada 1 USD del precio en cada forma de pago.
 * La tienda la publica cada mañana en el grupo General ("FORMAS DE PAGO Y SUS CAMBIOS"):
 * VivaBot la lee y la manda aquí (POST /bot/rates) y la dueña la puede corregir desde su panel
 * (POST /panel/daily-rates). Una sola opción `cvd_daily_rates`; la usan la calculadora de la app
 * de gestoras y el "· 5.460 CUP" que ven las gestoras aprobadas junto a cada precio.
 *
 * Todos los valores se leen igual: lo que paga el cliente por cada 1 USD del precio.
 *   cup 780  → 7 USD = 5.460 CUP        eur 1    → 7 USD = 7 EUR (1:1)
 *   clasica 1.15 → 7 USD = 8,05 USD     zelle 1.04 → 7 USD = 7,28 USD     paypal_pct 4 → +4 %
 * Si falta un valor se queda el anterior. Los precios de la tienda no cambian: es solo información.
 */
final class CVD_Daily_Rates {
	private const OPTION = 'cvd_daily_rates';
	private const LOG = 'cvd_daily_rates_log';
	public const STALE_HOURS = 36;
	/**
	 * 3.14.43 (regla de Ernesto, 20-oct): `cup` es la tasa de la tienda y el precio en EFECTIVO CUP (el toque de
	 * elToque + 10). La TRANSFERENCIA CUP cuesta `cup` × 1,20 (redondeado a entero). El factor se puede cambiar con la
	 * opción `cvd_cup_transfer_factor` (entre 1 y 2); si no existe o no es válida, 1,20.
	 */
	public const TRANSFER_FACTOR_OPTION = 'cvd_cup_transfer_factor';
	public const DEFAULT_TRANSFER_FACTOR = 1.2;
	/**
	 * 3.14.156 (Lennys 9-nov, orden de Ernesto): la comisión de la gestora en CUP se PAGA al tipo elToque, sin los +10.
	 * `pago_cup` = elToque del día (lo manda el bot junto a `cup`). Si no llega con `cup`, se borra y vale `cup` − margen.
	 * Margen: opción `cvd_pago_cup_margen` (0 a 100; por defecto 10; 0 = pagar como antes). Las ventas cuya tasa es de
	 * antes del 20-oct (cuando entró el +10, D86) se pagan con su tasa tal cual.
	 */
	public const PAY_MARGIN_OPTION = 'cvd_pago_cup_margen';
	public const DEFAULT_PAY_MARGIN = 10.0;
	public const PAY_MARGIN_SINCE = '2026-10-20T04:00:00+00:00'; // 20-oct 00:00 en Cuba
	// pago_cup nunca más alto que cup ni más de esto por debajo (un número mal leído no baja el pago de nadie).
	private const PAY_MAX_GAP = 100;
	// Campo => [mínimo, máximo]: fuera de rango se ignora (un número mal leído no pisa la tasa buena).
	private const FIELDS = array(
		'cup'        => array( 50, 5000 ),
		'eur'        => array( 0.5, 2 ),
		'clasica'    => array( 0.8, 2 ),
		'zelle'      => array( 0.8, 2 ),
		'paypal_pct' => array( 0, 30 ),
		'pago_cup'   => array( 50, 5000 ), // 3.14.156
	);

	/**
	 * 3.13.64 (12-oct, regla de Ernesto): la comisión de la gestora es en USD; si la cobra en CUP se convierte
	 * con la tasa del DÍA DE LA VENTA. Por eso cada pedido guarda al crearse la tasa CUP de ese momento
	 * (_cvd_cup_rate) y de cuándo es esa tasa (_cvd_cup_rate_at). Nunca se pisa; los pedidos viejos no la tienen.
	 * Caminos de creación: checkout clásico y vales (woocommerce_checkout_order_created) y Store API.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'remember_order_rate' ), 6 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'remember_order_rate' ), 6 );
		// 27-dic-2026 (Ernesto): también pedidos manuales, de ajuste de comisión y cualquier otro creado fuera del checkout.
		add_action( 'woocommerce_new_order', array( __CLASS__, 'remember_new_order_rate' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'remember_new_order_rate' ), 20, 1 );
	}

	/**
	 * 27-dic-2026: guarda la tasa del día en pedidos que no pasan por el checkout (venta manual, ajuste de comisión…).
	 * Solo si aún no la tiene (remember_order_rate nunca pisa) y solo si el pedido se creó hace menos de 48 h,
	 * para no ponerle la tasa de hoy a un pedido viejo. No toca importes.
	 */
	public static function remember_new_order_rate( $order_id, $order = null ): void {
		if ( ! $order instanceof WC_Order ) { $order = wc_get_order( $order_id ); }
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) { return; }
		if ( '' !== (string) $order->get_meta( '_cvd_cup_rate', true ) ) { return; }
		$created = $order->get_date_created();
		if ( $created && time() - $created->getTimestamp() > 2 * DAY_IN_SECONDS ) { return; }
		self::remember_order_rate( $order );
	}

	public static function remember_order_rate( $order ): void {
		if ( ! $order instanceof WC_Order || '' !== (string) $order->get_meta( '_cvd_cup_rate', true ) ) { return; }
		$rates = self::get();
		if ( ! $rates['cup'] || $rates['cup'] <= 0 ) { return; }
		$order->update_meta_data( '_cvd_cup_rate', (float) $rates['cup'] );
		$order->update_meta_data( '_cvd_cup_rate_at', gmdate( 'c', $rates['updated_at'] ?: time() ) );
		$pay = self::pay_rate( $rates ); // 3.14.156: y la de PAGAR la comisión (elToque, sin los +10)
		if ( $pay ) { $order->update_meta_data( '_cvd_pago_cup_rate', $pay ); }
		$order->save();
	}

	/** Tasa CUP guardada en el pedido el día de la venta (3.13.64), o null (pedidos viejos: solo USD). */
	public static function order_rate( WC_Order $order ): ?float {
		$rate = (float) $order->get_meta( '_cvd_cup_rate', true );
		return $rate > 0 ? $rate : null;
	}

	/** 3.14.156: margen que NO va a la gestora (los +10). Opción cvd_pago_cup_margen (0–100) o 10. */
	public static function pay_margin(): float {
		$raw = get_option( self::PAY_MARGIN_OPTION, '' );
		return is_numeric( $raw ) && (float) $raw >= 0 && (float) $raw <= 100 ? (float) $raw : self::DEFAULT_PAY_MARGIN;
	}

	/** 3.14.156: momento desde el que la tasa de venta lleva los +10 (20-oct, D86). */
	public static function pay_margin_since(): int {
		return (int) strtotime( self::PAY_MARGIN_SINCE );
	}

	/**
	 * 3.14.156: tasa de HOY para pagar comisiones en CUP = elToque: `pago_cup` si el bot lo mandó con la `cup` de hoy y
	 * es válido; si no, `cup` − margen. null si no hay tasa.
	 */
	public static function pay_rate( ?array $rates = null ): ?float {
		$rates = $rates ?? self::get();
		$cup = (float) ( $rates['cup'] ?? 0 );
		if ( $cup <= 0 ) { return null; }
		if ( ! class_exists( 'CVD_Payout_Math' ) ) { require_once __DIR__ . '/class-cvd-payout-math.php'; }
		$margin = self::pay_margin(); // 0 = pagar como antes (con la tasa de venta)
		$saved = $margin > 0 && isset( $rates['pago_cup'] ) && is_numeric( $rates['pago_cup'] ) ? (float) $rates['pago_cup'] : null;
		$pay = CVD_Payout_Math::pay_rate( $cup, $saved, time(), 0, $margin );
		return $pay > 0 ? $pay : null;
	}

	/**
	 * 3.14.156: tasa para PAGAR la comisión de este pedido en CUP (elToque del día de la venta), o null si el pedido no
	 * guardó tasa. La del pedido si la guardó; si no, la de venta − 10 cuando es del 20-oct o después; si no, la de venta.
	 */
	public static function order_pay_rate( WC_Order $order ): ?float {
		$sale = self::order_rate( $order );
		if ( null === $sale ) { return null; }
		if ( ! class_exists( 'CVD_Payout_Math' ) ) { require_once __DIR__ . '/class-cvd-payout-math.php'; }
		$margin = self::pay_margin(); // 0 = pagar como antes (con la tasa de venta)
		$saved = $margin > 0 ? (float) $order->get_meta( '_cvd_pago_cup_rate', true ) : 0.0;
		$ts = (int) strtotime( (string) $order->get_meta( '_cvd_cup_rate_at', true ) );
		if ( ! $ts ) { $created = $order->get_date_created(); $ts = $created ? $created->getTimestamp() : time(); }
		$pay = CVD_Payout_Math::pay_rate( $sale, $saved > 0 ? $saved : null, $ts, self::pay_margin_since(), $margin );
		return $pay > 0 ? $pay : null;
	}

	/** "12-oct": día (hora de Cuba) de la tasa guardada en el pedido, o '' si no la tiene. */
	public static function order_rate_day( WC_Order $order ): string {
		$ts = strtotime( (string) $order->get_meta( '_cvd_cup_rate_at', true ) );
		$month = $ts ? (int) wp_date( 'n', $ts ) : 0;
		$names = array( 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		return $month ? wp_date( 'j', $ts ) . '-' . $names[ $month - 1 ] : '';
	}

	/** 780 → "780"; 780.5 → "780,5". */
	public static function format_rate( float $rate ): string {
		return floor( $rate ) === $rate ? number_format( $rate, 0, ',', '.' ) : rtrim( rtrim( number_format( $rate, 2, ',', '.' ), '0' ), ',' );
	}

	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$rates = array();
		foreach ( array_keys( self::FIELDS ) as $field ) { $rates[ $field ] = isset( $stored[ $field ] ) && is_numeric( $stored[ $field ] ) ? (float) $stored[ $field ] : null; }
		$rates['updated_at'] = absint( $stored['updated_at'] ?? 0 );
		$rates['source'] = sanitize_key( (string) ( $stored['source'] ?? '' ) );
		$rates['bot_sent_at'] = absint( $stored['bot_sent_at'] ?? 0 );
		return $rates;
	}

	public static function is_stale( ?array $rates = null ): bool {
		$rates = $rates ?? self::get();
		return ! $rates['updated_at'] || time() - $rates['updated_at'] > self::STALE_HOURS * HOUR_IN_SECONDS;
	}

	/** Lo que necesita el navegador (calculadora) y lo que devuelven las puertas del panel y del bot. */
	public static function public_data(): array {
		$r = self::get();
		return array(
			'cup'        => $r['cup'],
			'eur'        => $r['eur'],
			'clasica'    => $r['clasica'],
			'zelle'      => $r['zelle'],
			'paypalPct'  => $r['paypal_pct'],
			'cupTransfer'       => self::cup_transfer( $r['cup'] ),
			'cupTransferFactor' => self::transfer_factor(),
			'pagoCup'    => self::pay_rate( $r ), // 3.14.156: tasa para pagar comisiones en CUP (elToque, sin los +10)
			'pagoCupSent' => $r['pago_cup'], // la que mandó el bot (null = se usa cup − margen)
			'updatedAt'  => $r['updated_at'] ? gmdate( 'c', $r['updated_at'] ) : null,
			'updatedTs'  => $r['updated_at'],
			'source'     => $r['source'],
			'stale'      => self::is_stale( $r ),
			'staleHours' => self::STALE_HOURS,
		);
	}

	/**
	 * Guarda los valores válidos que lleguen (cup, eur, clasica, zelle, paypal_pct o paypalPct) y deja los demás.
	 * $sent_at (solo el bot): hora del mensaje de WhatsApp; si no es más nueva que la última aplicada, no se toca
	 * nada (el bot puede reenviar el mismo mensaje al reiniciarse sin pisar una corrección hecha en el panel).
	 */
	public static function save( array $input, string $source, string $sent_at = '' ) {
		if ( isset( $input['paypalPct'] ) && ! isset( $input['paypal_pct'] ) ) { $input['paypal_pct'] = $input['paypalPct']; }
		if ( isset( $input['pagoCup'] ) && ! isset( $input['pago_cup'] ) ) { $input['pago_cup'] = $input['pagoCup']; } // 3.14.156
		$current = self::get();
		$sent_ts = '' !== $sent_at ? (int) strtotime( $sent_at ) : 0;
		if ( 'bot' === $source && $sent_ts && $sent_ts <= $current['bot_sent_at'] ) {
			return array( 'applied' => false, 'replayed' => true, 'rates' => self::public_data() );
		}
		$given = array_filter( array_intersect_key( $input, self::FIELDS ), static fn( $v ): bool => null !== $v && '' !== $v );
		if ( ! $given ) { return new WP_Error( 'cvd_rates_empty', 'No llegó ninguna tasa (cup, eur, clasica, zelle, paypal_pct).', array( 'status' => 422 ) ); }
		$changed = array(); $ignored = array();
		$next = $current;
		foreach ( $given as $field => $raw ) {
			$value = self::number( $raw );
			$range = self::FIELDS[ $field ];
			if ( null === $value || $value < $range[0] || $value > $range[1] ) { $ignored[] = $field; continue; }
			$value = round( $value, 4 );
			if ( $value !== $current[ $field ] ) { $changed[ $field ] = array( $current[ $field ], $value ); }
			$next[ $field ] = $value;
		}
		// 3.14.156: pago_cup (elToque) va con la cup de ese momento. Llega una cup nueva sin pago_cup → se borra (se paga
		// cup − margen). pago_cup más alta que cup o más de PAY_MAX_GAP por debajo → se ignora.
		if ( isset( $given['cup'] ) && ! isset( $given['pago_cup'] ) && null !== $current['pago_cup'] && ! in_array( 'cup', $ignored, true ) ) {
			$changed['pago_cup'] = array( $current['pago_cup'], null );
			$next['pago_cup'] = null;
		}
		if ( isset( $given['pago_cup'] ) && ! in_array( 'pago_cup', $ignored, true ) ) {
			$pay = (float) $next['pago_cup']; $cup = (float) ( $next['cup'] ?? 0 );
			if ( $cup <= 0 || $pay > $cup || $pay < $cup - self::PAY_MAX_GAP ) {
				$ignored[] = 'pago_cup';
				unset( $changed['pago_cup'] );
				$next['pago_cup'] = isset( $given['cup'] ) ? null : $current['pago_cup'];
				if ( null === $next['pago_cup'] && null !== $current['pago_cup'] ) { $changed['pago_cup'] = array( $current['pago_cup'], null ); }
			}
		}
		if ( count( $ignored ) === count( $given ) ) { return new WP_Error( 'cvd_rates_invalid', 'Ninguna tasa es válida: ' . implode( ', ', $ignored ) . '.', array( 'status' => 422 ) ); }
		$next['updated_at'] = time();
		$next['source'] = sanitize_key( $source );
		if ( 'bot' === $source && $sent_ts ) { $next['bot_sent_at'] = $sent_ts; }
		update_option( self::OPTION, $next, false );
		$log = get_option( self::LOG, array() );
		$log = array_slice( array_merge( is_array( $log ) ? $log : array(), array( array( 'at' => gmdate( 'c' ), 'by' => $next['source'], 'sentAt' => $sent_ts ? gmdate( 'c', $sent_ts ) : null, 'changed' => $changed, 'ignored' => $ignored ) ) ), -60 );
		update_option( self::LOG, $log, false );
		return array( 'applied' => true, 'replayed' => false, 'changed' => array_keys( $changed ), 'ignored' => $ignored, 'rates' => self::public_data() );
	}

	public static function recent( int $limit = 10 ): array {
		$log = get_option( self::LOG, array() );
		return array_reverse( array_slice( is_array( $log ) ? $log : array(), -$limit ) );
	}

	/** "780", "1,15", "1.15", "4%" → número. Nada más (ni letras ni miles raros). */
	private static function number( $raw ): ?float {
		if ( is_int( $raw ) || is_float( $raw ) ) { return (float) $raw; }
		$s = str_replace( array( ' ', '%' ), '', (string) $raw );
		$s = str_replace( ',', '.', $s );
		return preg_match( '/^\d+(\.\d+)?$/', $s ) ? (float) $s : null;
	}

	/** 3.14.43: cuánto más cuesta pagar en transferencia CUP que en efectivo CUP (1,20 si no se cambió). */
	public static function transfer_factor(): float {
		$raw = get_option( self::TRANSFER_FACTOR_OPTION, '' );
		$value = is_numeric( $raw ) ? (float) $raw : 0.0;
		return $value >= 1 && $value <= 2 ? round( $value, 4 ) : self::DEFAULT_TRANSFER_FACTOR;
	}

	/** 3.14.43: CUP por cada 1 USD pagando por TRANSFERENCIA = efectivo × factor, entero (815 → 978). null sin tasa. */
	public static function cup_transfer( ?float $cup = null ): ?float {
		$cup = null === $cup ? self::get()['cup'] : $cup;
		return $cup && $cup > 0 ? (float) round( $cup * self::transfer_factor() ) : null;
	}

	/** CUP de un precio en USD con la tasa del día (entero), o null si aún no hay tasa. */
	public static function cup_for( float $usd ): ?int {
		$cup = self::get()['cup'];
		return $cup && $usd > 0 ? (int) round( $usd * $cup ) : null;
	}

	public static function format_cup( int $cup ): string {
		return number_format( $cup, 0, ',', '.' ) . ' CUP';
	}
}
