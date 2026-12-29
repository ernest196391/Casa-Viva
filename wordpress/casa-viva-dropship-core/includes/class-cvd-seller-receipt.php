<?php

defined( 'ABSPATH' ) || exit;

/**
 * 29-dic-2026: Pack P0 · Fuente única de datos públicos del vale/comprobante,
 * horario en vivo (America/Havana), dirección, reglas de entrega y mensajes de WhatsApp.
 * Regla de hierro: lista cerrada de campos permitidos — JAMÁS expone _cvd_ss_internal_note,
 * capturas privadas ni comisiones, y mantiene 0 menciones visibles a la plataforma.
 */
final class CVD_Seller_Receipt {

	private const MESES = array(
		1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun',
		7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
	);

	private const PAYMENT_LABELS = array(
		'efectivo'      => 'Efectivo',
		'transfermovil' => 'Transfermóvil',
		'enzona'        => 'EnZona',
		'zelle'         => 'Zelle',
		'tropipay'      => 'TropiPay',
		'qvapay'        => 'QvaPay',
		'clasica'       => 'Tarjeta Clásica',
	);

	private const STATUS_LABELS = array(
		'nuevo'      => 'Nuevo',
		'confirmado' => 'Confirmado',
		'preparando' => 'Preparando',
		'en_camino'  => 'En camino',
		'entregado'  => 'Entregado',
		'cancelado'  => 'Cancelado',
	);

	/** Formatea USD siempre como "USD 14.00". */
	public static function fmt_usd( float $amount ): string {
		return 'USD ' . number_format( $amount, 2, '.', '' );
	}

	/** Formatea CUP siempre con separador de miles punto incluso en 4 cifras: "13.720 CUP". */
	public static function fmt_cup( int $amount ): string {
		return number_format( $amount, 0, ',', '.' ) . ' CUP';
	}

	/** Limpia etiquetas redundantes como "Modelo: Modelo 1" -> "Modelo 1". */
	public static function clean_variant_label( string $raw ): string {
		$s = trim( wp_strip_all_tags( $raw ) );
		if ( '' === $s ) { return ''; }
		if ( false !== strpos( $s, ':' ) ) {
			$parts = explode( ':', $s, 2 );
			$left  = trim( $parts[0] );
			$right = trim( $parts[1] );
			if ( '' === $right ) { return $left; }
			$l_low = mb_strtolower( $left, 'UTF-8' );
			$r_low = mb_strtolower( $right, 'UTF-8' );
			if ( in_array( $l_low, array( 'modelo', 'diseño', 'diseno', 'opción', 'opcion', 'variante', 'color', 'talla', 'tamaño', 'tamano' ), true )
				|| 0 === mb_strpos( $r_low, $l_low ) ) {
				return $right;
			}
		}
		return $s;
	}

	/** Convierte un post de pedido a fecha legible en hora de Cuba (America/Havana). */
	public static function date_cuba( WP_Post $order, bool $short = false ): string {
		try {
			$tz  = new DateTimeZone( 'America/Havana' );
			$gmt = (string) $order->post_date_gmt;
			if ( '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ) {
				$dt = new DateTimeImmutable( $gmt, new DateTimeZone( 'UTC' ) );
				$dt = $dt->setTimezone( $tz );
			} else {
				$dt = new DateTimeImmutable( (string) $order->post_date, $tz );
			}
			$m = self::MESES[ (int) $dt->format( 'n' ) ] ?? $dt->format( 'M' );
			if ( $short ) {
				return $dt->format( 'j' ) . ' ' . $m . ' · ' . $dt->format( 'H:i' );
			}
			return $dt->format( 'j' ) . ' ' . $m . ' ' . $dt->format( 'Y' ) . ' · ' . $dt->format( 'H:i' ) . ' (Cuba)';
		} catch ( Exception $e ) {
			return get_post_time( 'd/m/Y H:i', false, $order );
		}
	}

	/** Dirección configurada de la tienda. */
	public static function address_of( int $seller_id ): array {
		$addr = trim( sanitize_text_field( (string) get_user_meta( $seller_id, '_cvd_store_address', true ) ) );
		$map  = trim( esc_url_raw( (string) get_user_meta( $seller_id, '_cvd_store_map_url', true ) ) );
		if ( '' === $addr && class_exists( 'CVD_Seller_Plans' ) ) {
			$sh   = CVD_Seller_Plans::shipping_of( $seller_id );
			$addr = trim( (string) ( $sh['pickup_address'] ?? '' ) );
		}
		if ( '' !== $addr && '' === $map ) {
			$map = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $addr );
		}
		return array(
			'address' => $addr,
			'mapUrl'  => $map,
		);
	}

	/** Reglas de entrega configuradas por tienda (nunca copiar las de otra tienda). */
	public static function delivery_rules_of( int $seller_id ): array {
		$saved = get_user_meta( $seller_id, '_cvd_delivery_rules', true );
		if ( ! is_array( $saved ) ) {
			return array(
				'delivery'      => array(),
				'pickup'        => array(),
				'pickupHours'   => '',
				'receiptShort'  => array(),
			);
		}
		$clean_list = static function ( $arr ): array {
			$out = array();
			foreach ( (array) $arr as $line ) {
				$t = trim( sanitize_text_field( (string) $line ) );
				if ( '' !== $t ) { $out[] = $t; }
			}
			return array_slice( $out, 0, 6 );
		};
		return array(
			'delivery'     => $clean_list( $saved['delivery'] ?? array() ),
			'pickup'       => $clean_list( $saved['pickup'] ?? array() ),
			'pickupHours'  => trim( sanitize_text_field( (string) ( $saved['pickupHours'] ?? '' ) ) ),
			'receiptShort' => $clean_list( $saved['receiptShort'] ?? array() ),
		);
	}

	/** Horario por día (1=lun .. 7=dom) configurado en _cvd_store_hours. */
	public static function hours_of( int $seller_id ): array {
		$saved = get_user_meta( $seller_id, '_cvd_store_hours', true );
		if ( ! is_array( $saved ) || empty( $saved['days'] ) || ! is_array( $saved['days'] ) ) {
			return array( 'configured' => false, 'days' => array(), 'allowClosedOrders' => true, 'closedNotice' => '' );
		}
		$days = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$row = $saved['days'][ (string) $d ] ?? ( $saved['days'][ $d ] ?? null );
			$open = is_array( $row ) && ! empty( $row['open'] );
			$from = is_array( $row ) ? preg_replace( '/[^0-9:]/', '', (string) ( $row['from'] ?? '09:00' ) ) : '09:00';
			$to   = is_array( $row ) ? preg_replace( '/[^0-9:]/', '', (string) ( $row['to'] ?? '16:00' ) ) : '16:00';
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $from ) ) { $from = '09:00'; }
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $to ) ) { $to = '16:00'; }
			$days[ (string) $d ] = array( 'open' => $open, 'from' => $from, 'to' => $to );
		}
		return array(
			'configured'        => true,
			'days'              => $days,
			'allowClosedOrders' => isset( $saved['allowClosedOrders'] ) ? (bool) $saved['allowClosedOrders'] : true,
			'closedNotice'      => trim( sanitize_text_field( (string) ( $saved['closedNotice'] ?? '' ) ) ),
			'manualClosed'      => ! empty( $saved['manualClosed'] ),
			'manualReason'      => trim( sanitize_text_field( (string) ( $saved['manualReason'] ?? '' ) ) ),
		);
	}

	/** Calcula el estado actual en America/Havana para render inicial (JS lo refresca cada minuto). */
	public static function status_now( array $hours ): array {
		if ( empty( $hours['configured'] ) || empty( $hours['days'] ) ) {
			return array( 'configured' => false, 'isOpen' => true, 'label' => '', 'detail' => '' );
		}
		if ( ! empty( $hours['manualClosed'] ) ) {
			return array(
				'configured' => true,
				'isOpen'     => false,
				'label'      => 'Cerrado',
				'detail'     => ! empty( $hours['manualReason'] ) ? $hours['manualReason'] : 'Cierre temporal',
			);
		}
		$dayNames = array( 1 => 'el lunes', 2 => 'el martes', 3 => 'el miércoles', 4 => 'el jueves', 5 => 'el viernes', 6 => 'el sábado', 7 => 'el domingo' );
		$tz   = new DateTimeZone( 'America/Havana' );
		$now  = new DateTimeImmutable( 'now', $tz );
		$dow  = (int) $now->format( 'N' );
		$mins = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$toMin = static function ( string $hhmm ): int {
			$p = explode( ':', $hhmm );
			return ( (int) ( $p[0] ?? 0 ) ) * 60 + ( (int) ( $p[1] ?? 0 ) );
		};

		$today = $hours['days'][ (string) $dow ] ?? array( 'open' => false );
		if ( ! empty( $today['open'] ) ) {
			$f = $toMin( $today['from'] );
			$t = $toMin( $today['to'] );
			if ( $mins >= $f && $mins < $t ) {
				$rem = $t - $mins;
				$h = intdiv( $rem, 60 );
				$m = $rem % 60;
				$txt = $h > 0 ? ( $h . 'h' . ( $m > 0 ? ' ' . $m . 'm' : '' ) ) : ( $m . 'm' );
				return array( 'configured' => true, 'isOpen' => true, 'label' => 'Abierto', 'detail' => 'Cierra en ' . $txt );
			}
			if ( $mins < $f ) {
				return array( 'configured' => true, 'isOpen' => false, 'label' => 'Cerrado', 'detail' => 'Abre hoy a las ' . ltrim( $today['from'], '0' ) );
			}
		}
		for ( $i = 1; $i <= 7; $i++ ) {
			$nd = ( ( $dow - 1 + $i ) % 7 ) + 1;
			$row = $hours['days'][ (string) $nd ] ?? array( 'open' => false );
			if ( ! empty( $row['open'] ) ) {
				$when = 1 === $i ? 'mañana' : ( $dayNames[ $nd ] ?? '' );
				return array(
					'configured' => true,
					'isOpen'     => false,
					'label'      => 'Cerrado',
					'detail'     => 'Abre ' . $when . ' a las ' . ltrim( $row['from'], '0' ),
				);
			}
		}
		return array( 'configured' => true, 'isOpen' => false, 'label' => 'Cerrado', 'detail' => '' );
	}

	/**
	 * Lista CERRADA de campos públicos del pedido.
	 * Alimenta: seguimiento web, confirmación de checkout, PNG descargable y ambos WhatsApp.
	 * NUNCA incluye _cvd_ss_internal_note, capturas ni comisiones.
	 */
	public static function public_order( WP_User $seller, WP_Post $order ): array {
		$brand   = CVD_Seller_Storefront::brand( $seller );
		$addrObj = self::address_of( (int) $seller->ID );
		$rules   = self::delivery_rules_of( (int) $seller->ID );
		$shipCfg = class_exists( 'CVD_Seller_Plans' ) ? CVD_Seller_Plans::shipping_of( (int) $seller->ID ) : array();

		$status  = (string) get_post_meta( $order->ID, '_cvd_ss_status', true ) ?: 'nuevo';
		if ( ! isset( self::STATUS_LABELS[ $status ] ) ) { $status = 'nuevo'; }

		$verified = '1' === (string) get_post_meta( $order->ID, '_cvd_ss_payment_verified', true );
		$payKey   = (string) get_post_meta( $order->ID, '_cvd_ss_payment_method', true ) ?: 'efectivo';
		$payLabel = self::PAYMENT_LABELS[ $payKey ] ?? ucfirst( $payKey );
		$paySeal  = 'cancelado' === $status ? 'CANCELADO' : ( $verified ? 'PAGADO' : 'PENDIENTE' );

		$raw_rate = get_post_meta( $order->ID, '_cvd_ss_rate', true );
		$rate     = is_numeric( $raw_rate ) && (float) $raw_rate > 0 ? round( (float) $raw_rate, 2 ) : 0.0;
		$rsrc     = (string) get_post_meta( $order->ID, '_cvd_ss_rate_source', true );
		if ( '' === $rsrc && $rate > 0 ) {
			$custom = (float) get_user_meta( (int) $seller->ID, '_cvd_seller_custom_rate', true );
			$rsrc   = $custom > 0 ? 'Tasa del día' : 'Tasa ElToque';
		}

		$total    = round( (float) get_post_meta( $order->ID, '_cvd_ss_total', true ), 2 );
		$subtotal = get_post_meta( $order->ID, '_cvd_ss_subtotal', true );
		$subtotal = is_numeric( $subtotal ) && (float) $subtotal > 0 ? round( (float) $subtotal, 2 ) : $total;
		$discount = round( max( 0.0, (float) get_post_meta( $order->ID, '_cvd_ss_discount', true ) ), 2 );
		$coupon   = strtoupper( trim( (string) get_post_meta( $order->ID, '_cvd_ss_coupon', true ) ) );
		$shipUsd  = round( max( 0.0, (float) get_post_meta( $order->ID, '_cvd_ss_shipping_usd', true ) ), 2 );
		$totalCup = $rate > 0 ? (int) round( $total * $rate ) : 0;

		$raw_lines = get_post_meta( $order->ID, '_cvd_ss_lines', true );
		$lines = array();
		if ( is_array( $raw_lines ) && $raw_lines ) {
			foreach ( $raw_lines as $ln ) {
				$title = CVD_Seller_Storefront::clean( (string) ( $ln['title'] ?? '' ) );
				if ( '' === $title ) { $title = CVD_Seller_Storefront::clean( $order->post_title ); }
				$vraw  = (string) ( $ln['vlabel'] ?? '' );
				if ( '' === $vraw && ! empty( $ln['variant'] ) && ! empty( $ln['item'] ) ) {
					$vd = CVD_Seller_Storefront::variants_of( (int) $ln['item'] );
					if ( $vd ) {
						$vo = CVD_Seller_Storefront::variant_find( $vd, (string) $ln['variant'] );
						if ( $vo ) { $vraw = (string) ( $vo['label'] ?? '' ); }
					}
				}
				$qty  = max( 1, (int) ( $ln['qty'] ?? 1 ) );
				$ltot = round( (float) ( $ln['total'] ?? 0 ), 2 );
				$unit = isset( $ln['unit'] ) && (float) $ln['unit'] > 0 ? round( (float) $ln['unit'], 2 ) : round( $ltot / $qty, 2 );
				$lines[] = array(
					'title'   => $title,
					'variant' => self::clean_variant_label( $vraw ),
					'qty'     => $qty,
					'unit'    => $unit,
					'total'   => $ltot,
				);
			}
		} else {
			$vraw = (string) get_post_meta( $order->ID, '_cvd_ss_variant_label', true );
			$qty  = max( 1, (int) get_post_meta( $order->ID, '_cvd_ss_qty', true ) );
			$lines[] = array(
				'title'   => CVD_Seller_Storefront::clean( $order->post_title ),
				'variant' => self::clean_variant_label( $vraw ),
				'qty'     => $qty,
				'unit'    => round( $total / $qty, 2 ),
				'total'   => $total,
			);
		}

		$dmode   = (string) get_post_meta( $order->ID, '_cvd_ss_delivery_mode', true );
		$channel = (string) get_post_meta( $order->ID, '_cvd_ss_channel', true ) ?: 'tienda';
		$muni    = trim( sanitize_text_field( (string) get_post_meta( $order->ID, '_cvd_ss_shipping_municipality', true ) ) );
		$caddr   = trim( sanitize_text_field( (string) get_post_meta( $order->ID, '_cvd_ss_address', true ) ) );

		if ( '' === $dmode ) {
			if ( 'pos' === $channel && '' === $caddr && '' === $muni ) {
				$dmode = 'mostrador';
			} elseif ( '' === $caddr && '' === $muni && $shipUsd <= 0 ) {
				$dmode = 'recogida';
			} else {
				$dmode = 'envio';
			}
		}

		$pickupHours = $rules['pickupHours'];
		if ( 'recogida' === $dmode ) {
			$deliveryLabel = 'Recogida gratis' . ( $pickupHours ? ' · ' . $pickupHours : '' );
			$deliveryWa    = 'Recogida gratis';
			$deliveryAddr  = $addrObj['address'];
		} elseif ( 'mostrador' === $dmode ) {
			$deliveryLabel = 'Venta en tienda';
			$deliveryWa    = 'Venta en tienda';
			$deliveryAddr  = $addrObj['address'];
		} else {
			$shipMode = (string) ( $shipCfg['mode'] ?? 'aparte' );
			if ( $shipUsd > 0 ) {
				$deliveryLabel = 'Domicilio · ' . self::fmt_usd( $shipUsd );
				$deliveryWa    = 'Domicilio (' . self::fmt_usd( $shipUsd ) . ')';
			} elseif ( 'aparte' === $shipMode ) {
				$deliveryLabel = 'Domicilio · Mensajería aparte';
				$deliveryWa    = 'Mensajería aparte (se coordina)';
			} else {
				$deliveryLabel = 'Domicilio · Envío gratis';
				$deliveryWa    = 'Domicilio (Envío gratis)';
			}
			$parts = array_filter( array( $caddr, $muni ) );
			$deliveryAddr = implode( ', ', $parts );
		}

		$tok = (string) get_post_meta( $order->ID, '_cvd_ss_track_token', true );
		$track_url = $tok ? home_url( '/' . $brand['slug'] . '/pedido/' . $tok . '/' ) : home_url( '/' . $brand['slug'] . '/' );

		$seller_phone = preg_replace( '/\D+/', '', (string) ( get_user_meta( $seller->ID, '_cvd_seller_whatsapp', true ) ?: get_user_meta( $seller->ID, '_cvd_store_owner_phone', true ) ) );
		if ( 8 === strlen( $seller_phone ) && '5' === $seller_phone[0] ) { $seller_phone = '53' . $seller_phone; }

		$buyer_name = CVD_Seller_Storefront::clean( (string) get_post_meta( $order->ID, '_cvd_ss_buyer', true ) ) ?: 'Cliente';
		$public_note = trim( wp_strip_all_tags( (string) get_post_meta( $order->ID, '_cvd_ss_public_note', true ) ) );

		return array(
			'id'             => (int) $order->ID,
			'folio'          => '#' . (int) $order->ID,
			'slug'           => $brand['slug'],
			'brandName'      => $brand['name'],
			'brandLogo'      => $brand['logo'] ?: $brand['avatar'],
			'brandAvatar'    => $brand['avatar'] ?: $brand['logo'],
			'brandColor'     => $brand['color'],
			'brandAccent'    => $brand['accent'],
			'storeAddress'   => $addrObj['address'],
			'storePhone'     => $seller_phone,
			'dateCuba'       => self::date_cuba( $order, false ),
			'dateShort'      => self::date_cuba( $order, true ),
			'buyer'          => $buyer_name,
			'status'         => $status,
			'statusLabel'    => self::STATUS_LABELS[ $status ],
			'paymentMethod'  => $payKey,
			'paymentLabel'   => $payLabel,
			'paymentVerified'=> $verified,
			'paymentSeal'    => $paySeal,
			'lines'          => $lines,
			'subtotal'       => $subtotal,
			'discount'       => $discount,
			'coupon'         => $coupon,
			'shippingUsd'    => $shipUsd,
			'total'          => $total,
			'totalCup'       => $totalCup,
			'rate'           => $rate,
			'rateSource'     => $rsrc,
			'deliveryMode'   => $dmode,
			'deliveryLabel'  => $deliveryLabel,
			'deliveryWa'     => $deliveryWa,
			'deliveryAddress'=> $deliveryAddr,
			'publicNote'     => $public_note,
			'rulesShort'     => $rules['receiptShort'],
			'trackUrl'       => $track_url,
		);
	}

	/** URL de los assets JS locales del comprobante y QR. */
	public static function script_tags(): string {
		$ver  = '20261229p0';
		$qr   = plugins_url( 'assets/qr-code.js', CVD_DIR . 'casa-viva-dropship-core.php' ) . '?v=' . $ver;
		$rcpt = plugins_url( 'assets/seller-receipt.js', CVD_DIR . 'casa-viva-dropship-core.php' ) . '?v=' . $ver;
		return '<script src="' . esc_url( $qr ) . '"></script>' . "
" . '<script src="' . esc_url( $rcpt ) . '"></script>';
	}

	/** Página pública /<marca>/pedido/<token>/ con Vale visual PNG+QR y seguimiento. */
	public static function render_tracking_page( WP_User $seller, WP_Post $order, string $token ): void {
		$pub   = self::public_order( $seller, $order );
		$brand = CVD_Seller_Storefront::brand( $seller );
		$st    = $pub['status'];
		$steps = array(
			'nuevo'      => 'Nuevo',
			'confirmado' => 'Confirmado',
			'preparando' => 'Preparando',
			'en_camino'  => 'En camino',
			'entregado'  => 'Entregado',
		);
		$keys = array_keys( $steps );
		$idx  = array_search( $st, $keys, true );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		$sealClass = 'PAGADO' === $pub['paymentSeal'] ? 'paid' : ( 'CANCELADO' === $pub['paymentSeal'] ? 'canc' : 'pend' );
		?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>Vale <?php echo esc_html( $pub['folio'] . ' · ' . $pub['brandName'] ); ?></title>
<?php if ( $brand['icon'] ) : ?><link rel="icon" href="<?php echo esc_url( $brand['icon'] ); ?>"><?php endif; ?>
<style>
:root{--brand:<?php echo esc_attr( $pub['brandColor'] ); ?>;--accent:<?php echo esc_attr( $pub['brandAccent'] ); ?>;--ink:#0F172A;--muted:#64748B;--line:#E2E8F0;--bg:#F8FAFC}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
body{margin:0;background:var(--bg);color:var(--ink);font:14.5px/1.45 -apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased}
.wrap{max-width:440px;margin:0 auto;padding:14px 14px 36px}
.vale{background:#fff;border:1px solid var(--line);border-radius:20px;padding:22px 18px 18px;box-shadow:0 4px 18px rgba(15,23,42,.04)}
.v-top{text-align:center}
.v-logo{width:76px;height:76px;border-radius:50%;margin:0 auto 10px;background:#F1F5F9;display:flex;align-items:center;justify-content:center;overflow:hidden;font-weight:800;font-size:22px;color:var(--brand)}
.v-logo img{width:100%;height:100%;object-fit:cover}
.v-brand{margin:0;font-size:24px;font-weight:800;letter-spacing:-.02em;color:var(--brand)}
.v-addr{margin:3px 0 0;font-size:13px;color:var(--muted)}
.v-seal{display:inline-flex;align-items:center;gap:6px;margin-top:11px;padding:6px 14px;border-radius:999px;font-size:12.5px;font-weight:800;letter-spacing:.02em}
.v-seal.paid{background:#DCFCE7;color:#15803D}
.v-seal.pend{background:#FEF3C7;color:#B45309}
.v-seal.canc{background:#FEE2E2;color:#B91C1C}
.v-hr{border:0;border-top:1px solid var(--line);margin:14px 0}
.v-dash{border:0;border-top:1px dashed #CBD5E1;margin:14px 0}
.v-folio{font-size:16px;font-weight:800;margin:0 0 2px}
.v-meta{font-size:13px;color:var(--muted);margin:2px 0}
.v-meta b{color:var(--ink)}
.v-item{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin:8px 0}
.v-item-t{font-weight:700;font-size:14.5px;line-height:1.3}
.v-item-v{font-size:13px;color:var(--muted);margin-top:2px}
.v-item-p{font-weight:700;font-size:14.5px;white-space:nowrap}
.v-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;font-size:13.5px;margin:6px 0}
.v-row span:first-child{color:var(--ink)}
.v-row span:last-child{text-align:right;color:var(--muted)}
.v-row.b span:last-child{color:var(--ink);font-weight:700}
.v-tot{display:flex;justify-content:space-between;align-items:baseline;margin-top:10px}
.v-tot-lbl{font-size:20px;font-weight:800}
.v-tot-val{font-size:22px;font-weight:800;letter-spacing:-.02em}
.v-cup{font-size:13px;color:var(--muted);margin-top:3px}
.v-note{margin-top:10px;background:#F8FAFC;border:1px solid var(--line);border-radius:10px;padding:9px 11px;font-size:12.5px}
.v-foot{display:flex;justify-content:space-between;align-items:center;gap:12px}
.v-rules{font-size:12px;color:#475569;line-height:1.5;flex:1}
.v-rules div{margin:2px 0}
.v-qr-box{text-align:center;flex:none}
.v-qr-box canvas,.v-qr-box img{width:86px;height:86px;display:block;margin:0 auto;border-radius:6px}
.v-qr-cap{font-size:11px;color:var(--muted);margin-top:3px}
.acts{display:grid;gap:10px;margin-top:14px}
.btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;border-radius:12px;border:0;background:var(--brand);color:#fff;font-weight:700;font-size:15px;cursor:pointer;text-decoration:none}
.btn-sec{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;border-radius:12px;border:1px solid #CBD5E1;background:#fff;color:var(--ink);font-weight:700;font-size:15px;cursor:pointer;text-decoration:none}
.sub-acts{display:flex;justify-content:center;gap:18px;margin-top:10px;font-size:13px}
.sub-acts button,.sub-acts a{background:none;border:0;color:var(--muted);font-weight:600;text-decoration:none;cursor:pointer;padding:4px 2px}
.track-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px 16px;margin-top:14px}
.track-title{font-size:13px;font-weight:700;color:var(--muted);margin:0 0 10px;display:flex;justify-content:space-between}
.steps{display:grid;grid-template-columns:repeat(5,1fr);gap:4px}
.st-it{text-align:center;font-size:10.5px;color:#94A3B8}
.st-dot{width:18px;height:18px;border-radius:50%;margin:0 auto 4px;border:2px solid #CBD5E1;background:#fff}
.st-it.on{color:var(--ink);font-weight:700}
.st-it.on .st-dot{border-color:var(--brand);background:var(--brand)}
.canc-box{background:#FEF2F2;border:1px solid #FECACA;color:#B91C1C;border-radius:12px;padding:10px 12px;font-size:13px;font-weight:700;text-align:center}
.toast{position:fixed;top:14px;left:50%;transform:translateX(-50%);background:#0F172A;color:#fff;padding:9px 15px;border-radius:999px;font-size:13px;font-weight:600;z-index:90}
@media print{body{background:#fff}.acts,.sub-acts,.track-card,.rev-card{display:none!important}.vale{border:0;box-shadow:none;padding:0}}
</style></head><body>
<div class="wrap">
  <article class="vale" id="valeCard">
    <div class="v-top">
      <div class="v-logo"><?php echo $pub['brandLogo'] ? '<img src="' . esc_url( $pub['brandLogo'] ) . '" alt="">' : esc_html( strtoupper( mb_substr( $pub['brandName'], 0, 2 ) ) ); ?></div>
      <h1 class="v-brand"><?php echo esc_html( $pub['brandName'] ); ?></h1>
      <?php if ( $pub['storeAddress'] ) : ?><div class="v-addr"><?php echo esc_html( $pub['storeAddress'] ); ?></div><?php endif; ?>
      <div class="v-seal <?php echo esc_attr( $sealClass ); ?>"><?php echo esc_html( $pub['paymentSeal'] . ' · ' . $pub['paymentLabel'] ); ?></div>
    </div>

    <hr class="v-hr">

    <div class="v-folio">Vale <?php echo esc_html( $pub['folio'] ); ?></div>
    <div class="v-meta"><?php echo esc_html( $pub['dateCuba'] ); ?></div>
    <div class="v-meta"><b>Cliente:</b> <?php echo esc_html( $pub['buyer'] ); ?></div>

    <hr class="v-hr">

    <?php foreach ( $pub['lines'] as $ln ) : ?>
    <div class="v-item">
      <div>
        <div class="v-item-t"><?php echo esc_html( $ln['title'] ); ?></div>
        <div class="v-item-v"><?php echo esc_html( ( '' !== $ln['variant'] ? $ln['variant'] . ' × ' : 'Cantidad: ' ) . $ln['qty'] ); ?></div>
      </div>
      <div class="v-item-p"><?php echo esc_html( self::fmt_usd( (float) $ln['total'] ) ); ?></div>
    </div>
    <?php endforeach; ?>

    <hr class="v-hr">

    <div class="v-row b"><span>Subtotal</span><span><?php echo esc_html( self::fmt_usd( (float) $pub['subtotal'] ) ); ?></span></div>
    <?php if ( $pub['discount'] > 0 ) : ?>
    <div class="v-row" style="color:#15803D"><span>Descuento<?php echo $pub['coupon'] ? ' (' . esc_html( $pub['coupon'] ) . ')' : ''; ?></span><span style="color:#15803D;font-weight:700">−<?php echo esc_html( self::fmt_usd( (float) $pub['discount'] ) ); ?></span></div>
    <?php endif; ?>
    <div class="v-row"><span>Entrega</span><span><?php echo esc_html( $pub['deliveryLabel'] ); ?></span></div>
    <?php if ( 'envio' === $pub['deliveryMode'] && $pub['deliveryAddress'] ) : ?>
    <div class="v-row"><span>Dirección</span><span><?php echo esc_html( $pub['deliveryAddress'] ); ?></span></div>
    <?php endif; ?>

    <div class="v-tot">
      <span class="v-tot-lbl">Total</span>
      <span class="v-tot-val"><?php echo esc_html( self::fmt_usd( (float) $pub['total'] ) ); ?></span>
    </div>
    <?php if ( $pub['rate'] > 0 ) : ?>
    <div class="v-cup"><?php echo esc_html( self::fmt_cup( (int) $pub['totalCup'] ) . ' · ' . $pub['rateSource'] . ' ' . number_format( (float) $pub['rate'], 0, ',', '.' ) . ' CUP' ); ?></div>
    <?php else : ?>
    <div class="v-cup">Conversión no registrada</div>
    <?php endif; ?>

    <?php if ( '' !== $pub['publicNote'] ) : ?>
    <div class="v-note"><b>Nota:</b> <?php echo esc_html( $pub['publicNote'] ); ?></div>
    <?php endif; ?>

    <hr class="v-dash">

    <div class="v-foot">
      <div class="v-rules">
        <?php if ( $pub['rulesShort'] ) : ?>
          <?php foreach ( $pub['rulesShort'] as $rl ) : ?><div><?php echo esc_html( $rl ); ?></div><?php endforeach; ?>
        <?php else : ?>
          <div>Conserva este vale como comprobante de tu pedido.</div>
        <?php endif; ?>
      </div>
      <div class="v-qr-box">
        <canvas id="valeQr" width="86" height="86" aria-label="QR de seguimiento"></canvas>
        <div class="v-qr-cap">Seguir pedido</div>
      </div>
    </div>
  </article>

  <div class="acts">
    <button type="button" class="btn" id="btnDlPng">Descargar vale PNG</button>
    <button type="button" class="btn-sec" id="btnWa">Enviar por WhatsApp</button>
  </div>

  <div class="sub-acts">
    <button type="button" id="btnCopy">Copiar enlace</button>
    <a href="<?php echo esc_url( home_url( '/' . $pub['slug'] . '/' ) ); ?>">Volver a <?php echo esc_html( $pub['brandName'] ); ?></a>
  </div>

  <section class="track-card">
    <div class="track-title"><span>Estado del pedido</span><b style="color:var(--brand)"><?php echo esc_html( $pub['statusLabel'] ); ?></b></div>
    <?php if ( 'cancelado' === $st ) : ?>
      <div class="canc-box">Pedido cancelado</div>
    <?php else : ?>
      <div class="steps">
        <?php foreach ( $steps as $sk => $sl ) : $kidx = array_search( $sk, $keys, true ); ?>
        <div class="st-it<?php echo ( false !== $idx && $kidx <= $idx ) ? ' on' : ''; ?>"><div class="st-dot"></div><?php echo esc_html( $sl ); ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php if ( 'entregado' === $st ) : ?>
  <section class="track-card rev-card">
    <h2 style="margin:0 0 8px;font-size:15px">¿Cómo fue tu experiencia?</h2>
    <form method="post" action="<?php echo esc_url( home_url( '/' . $pub['slug'] . '/resena/' ) ); ?>">
      <input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
      <input type="hidden" name="author" value="<?php echo esc_attr( $pub['buyer'] ); ?>">
      <select name="rating" style="width:100%;padding:10px;border:1px solid #CBD5E1;border-radius:10px;margin-bottom:8px">
        <option value="5">★★★★★ Excelente</option><option value="4">★★★★ Muy buena</option><option value="3">★★★ Buena</option>
      </select>
      <textarea name="comment" rows="3" maxlength="400" placeholder="Cuéntanos qué te pareció…" style="width:100%;padding:10px;border:1px solid #CBD5E1;border-radius:10px;margin-bottom:8px" required></textarea>
      <button type="submit" class="btn">Enviar reseña</button>
    </form>
  </section>
  <?php endif; ?>
</div>
<div class="toast" id="toast" hidden></div>
<?php echo self::script_tags(); ?>
<script>
(function(){
  var R = <?php echo wp_json_encode( $pub ); ?>;
  function toast(m){ var t=document.getElementById('toast'); t.textContent=m; t.hidden=false; clearTimeout(t._t); t._t=setTimeout(function(){t.hidden=true;},2200); }
  if (window.CVSellerReceipt) {
    window.CVSellerReceipt.renderQr(document.getElementById('valeQr'), R.trackUrl, 86);
  }
  document.getElementById('btnDlPng').onclick = function(){
    var b = this; b.disabled = true; b.textContent = 'Generando PNG…';
    window.CVSellerReceipt.downloadPng(R).then(function(){
      b.disabled = false; b.textContent = 'Descargar vale PNG'; toast('Vale PNG descargado');
    }).catch(function(){
      b.disabled = false; b.textContent = 'Descargar vale PNG'; toast('No se pudo generar el PNG');
    });
  };
  document.getElementById('btnWa').onclick = function(){
    window.CVSellerReceipt.openWaClient(R);
  };
  document.getElementById('btnCopy').onclick = function(){
    if (navigator.clipboard) {
      navigator.clipboard.writeText(R.trackUrl).then(function(){ toast('Enlace copiado'); }).catch(function(){ toast(R.trackUrl); });
    } else { toast(R.trackUrl); }
  };
})();
</script>
</body></html>
		<?php
	}
}
