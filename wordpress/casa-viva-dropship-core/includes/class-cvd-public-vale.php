<?php
/**
 * Vale público del cliente en https://casaviva.company/vale/<codigo> (27-dic-2026).
 * Código único no adivinable en el meta HPOS _cvd_vale_code. También alimenta
 * GET /panel/orders (fotos reales, vale_code, vale_url) para CORE 2.0.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Public_Vale {
	const META       = '_cvd_vale_code';
	const BASE_URL   = 'https://casaviva.company/vale/';
	const LOGO_SVG   = 'assets/logo-casa-viva-oscuro.svg';
	const LOGO_PNG   = 'https://casaviva.company/wp-content/uploads/2026/10/casa-viva-logo-correo-20261014.png';
	const STORE_ADDR = 'Calle Conill A esq. 45, casa #864, Nuevo Vedado';
	const STORE_TIME = '10:00 AM a 5:00 PM';

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^vale/([A-Za-z0-9_-]{12,48})/?$', 'index.php?cvd_public_vale=$matches[1]', 'top' );
	}

	/** Ruta pedida sin el prefijo de instalación. */
	private static function path(): string {
		$uri  = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( $home && '/' !== $home && 0 === strpos( $uri, $home ) ) { $uri = substr( $uri, strlen( $home ) - 1 ); }
		return '/' . ltrim( rawurldecode( $uri ), '/' );
	}

	public static function maybe_render(): void {
		static $done = false;
		if ( $done || is_admin() ) { return; }
		$path = self::path();
		if ( ! preg_match( '#^/vale(?:/(.*))?$#', $path, $m ) ) { return; }
		$rest = isset( $m[1] ) ? trim( (string) $m[1], '/' ) : '';
		// /vale/revisar y otras rutas cortas existentes no se tocan.
		if ( '' !== $rest && ! preg_match( '/^[A-Za-z0-9_-]{12,48}$/', $rest ) ) {
			if ( preg_match( '/^[0-9]+$/', $rest ) || preg_match( '/^[A-Za-z0-9_-]+$/', $rest ) && strlen( $rest ) > 48 ) {
				$done = true;
				self::render_404();
			}
			return;
		}
		if ( '' === $rest ) { return; }
		$done  = true;
		$order = self::find_by_code( $rest );
		if ( ! $order ) { self::render_404(); }
		self::render( $order );
	}

	public static function find_by_code( string $code ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{12,48}$/', $code ) || ctype_digit( $code ) ) { return null; }
		$ids = wc_get_orders( array(
			'limit'      => 2,
			'return'     => 'ids',
			'type'       => 'shop_order',
			'status'     => array_keys( wc_get_order_statuses() ),
			'meta_query' => array( array( 'key' => self::META, 'value' => $code, 'compare' => '=' ) ),
		) );
		if ( ! $ids ) { return null; }
		$order = wc_get_order( (int) $ids[0] );
		return $order && 'shop_order' === $order->get_type() ? $order : null;
	}

	private static function code_taken( string $code ): bool {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s AND meta_value = %s", self::META, $code ) );
		return $n > 0;
	}

	private static function random_code(): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		do {
			$bytes = random_bytes( 18 );
			$code  = 'CV';
			for ( $i = 0; $i < 18; $i++ ) { $code .= $alphabet[ ord( $bytes[ $i ] ) % 36 ]; }
		} while ( self::code_taken( $code ) );
		return $code;
	}

	/** Devuelve el código del vale; lo crea la primera vez. Respeta uno ya guardado. */
	public static function ensure_code( WC_Order $order ): string {
		$existing = trim( (string) $order->get_meta( self::META, true ) );
		if ( '' !== $existing && preg_match( '/^[A-Za-z0-9_-]{12,48}$/', $existing ) && ! ctype_digit( $existing ) ) { return $existing; }
		$code = self::random_code();
		$order->update_meta_data( self::META, $code );
		$order->save_meta_data();
		return $code;
	}

	public static function url_for( WC_Order $order ): string {
		return self::BASE_URL . self::ensure_code( $order );
	}

	/**
	 * Prefijo del QR de pedido. Casa Viva usa CV; otro comercio puede fijar
	 * la opción `cvd_order_qr_prefix` o el filtro `cvd_order_qr_prefix`.
	 * Solo 2–6 letras: el escáner lee `<PREFIJO>-PEDIDO-<id>`.
	 */
	public static function qr_prefix( $order = null ): string {
		$raw = 'CV';
		if ( function_exists( 'get_option' ) ) {
			$opt = strtoupper( trim( (string) get_option( 'cvd_order_qr_prefix', 'CV' ) ) );
			if ( '' !== $opt ) { $raw = $opt; }
		}
		if ( function_exists( 'apply_filters' ) ) {
			$raw = (string) apply_filters( 'cvd_order_qr_prefix', $raw, $order );
		}
		$prefix = strtoupper( preg_replace( '/[^A-Za-z]/', '', $raw ) );
		return preg_match( '/^[A-Z]{2,6}$/', $prefix ) ? $prefix : 'CV';
	}

	/** Carga útil del QR público: nunca una URL ni un token firmado. */
	public static function order_qr_payload( WC_Order $order ): string {
		return self::qr_prefix( $order ) . '-PEDIDO-' . $order->get_id();
	}

	private static function https( string $url ): string {
		return '' === $url ? '' : set_url_scheme( $url, 'https' );
	}

	/** Foto real del producto de una línea (variación sin foto → la del padre). */
	public static function item_image( $item ): string {
		$product = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;
		$img_id  = 0;
		if ( $product ) {
			$img_id = (int) $product->get_image_id();
			if ( ! $img_id && $product->is_type( 'variation' ) ) {
				$parent = wc_get_product( $product->get_parent_id() );
				if ( $parent ) { $img_id = (int) $parent->get_image_id(); }
			}
			if ( ! $img_id && $item->get_product_id() ) {
				$img_id = (int) get_post_thumbnail_id( $item->get_product_id() );
			}
		} elseif ( $item instanceof WC_Order_Item_Product && $item->get_product_id() ) {
			$img_id = (int) get_post_thumbnail_id( $item->get_variation_id() ?: $item->get_product_id() );
			if ( ! $img_id ) { $img_id = (int) get_post_thumbnail_id( $item->get_product_id() ); }
		}
		if ( ! $img_id ) { return ''; }
		foreach ( array( 'woocommerce_thumbnail', 'medium', 'large', 'full' ) as $size ) {
			$url = wp_get_attachment_image_url( $img_id, $size );
			if ( $url && false === strpos( $url, 'woocommerce-placeholder' ) ) { return self::https( $url ); }
		}
		return '';
	}

	/** Añade image a cada línea, items, primary_image, vale_code y vale_url a un pedido serializado del panel. */
	public static function enrich_panel_order( array $row ): array {
		$id    = absint( $row['id'] ?? 0 );
		$order = $id ? wc_get_order( $id ) : null;
		if ( ! $order || ! $order instanceof WC_Order ) { return $row; }
		$images = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) { $images[] = self::item_image( $item ); }
		$products = isset( $row['products'] ) && is_array( $row['products'] ) ? array_values( $row['products'] ) : array();
		$i = 0;
		foreach ( $products as &$p ) {
			if ( ! is_array( $p ) ) { continue; }
			$img = $images[ $i ] ?? '';
			if ( '' === $img && ! empty( $p['image'] ) ) { $img = self::https( (string) $p['image'] ); }
			if ( '' === $img && ! empty( $p['imageLarge'] ) ) { $img = self::https( (string) $p['imageLarge'] ); }
			$p['image'] = $img;
			$i++;
		}
		unset( $p );
		if ( ! $products ) {
			foreach ( $images as $img ) { $products[] = array( 'image' => $img ); }
		}
		$primary = '';
		foreach ( $products as $p ) { if ( is_array( $p ) && ! empty( $p['image'] ) ) { $primary = (string) $p['image']; break; } }
		if ( '' === $primary ) { foreach ( $images as $img ) { if ( '' !== $img ) { $primary = $img; break; } } }
		$row['products']      = $products;
		$row['items']         = $products;
		$row['primary_image'] = $primary;
		$code                 = self::ensure_code( $order );
		$row['vale_code']     = $code;
		$row['vale_url']      = self::BASE_URL . $code;
		return $row;
	}

	public static function enrich_panel_response( $response ) {
		if ( is_wp_error( $response ) ) { return $response; }
		$is_rest = $response instanceof WP_REST_Response;
		$data    = $is_rest ? $response->get_data() : $response;
		if ( ! is_array( $data ) ) { return $response; }
		if ( isset( $data['orders'] ) && is_array( $data['orders'] ) ) {
			foreach ( $data['orders'] as $k => $row ) { if ( is_array( $row ) ) { $data['orders'][ $k ] = self::enrich_panel_order( $row ); } }
		} elseif ( isset( $data['id'] ) ) {
			$data = self::enrich_panel_order( $data );
		}
		if ( $is_rest ) { $response->set_data( $data ); return $response; }
		return $data;
	}

	/* ---------- Datos para la página ---------- */

	private static function is_pickup( WC_Order $order ): bool {
		$type = (string) ( $order->get_meta( '_cvd_fulfillment_type' ) ?: $order->get_meta( '_billing_cvd_fulfillment_type' ) );
		if ( '' !== $type ) { return 'pickup' === $type; }
		return 'pickup' === (string) $order->get_meta( '_cvd_shipping_rate_status' );
	}

	private static function rate( WC_Order $order ): float {
		$r = (float) $order->get_meta( '_cvd_cup_rate' );
		if ( $r <= 0 && class_exists( 'CVD_Daily_Rates' ) ) { $d = CVD_Daily_Rates::public_data(); $r = (float) ( $d['cup'] ?? 0 ); }
		return $r > 0 ? $r : 0.0;
	}

	private static function cup( float $n ): string {
		return number_format( round( $n ), 0, ',', ',' );
	}

	private static function usd( float $n ): string {
		return number_format( $n, 2, '.', ',' );
	}

	/** Mensajería que paga el cliente (CUP), según el recibo guardado; si no, la tarifa del pedido. */
	private static function shipping_cup( WC_Order $order ): float {
		$rd = $order->get_meta( '_cvd_receipt_data' );
		if ( is_string( $rd ) ) { $rd = json_decode( $rd, true ); }
		if ( is_array( $rd ) && ! empty( $rd['totals']['rows'] ) ) {
			foreach ( (array) $rd['totals']['rows'] as $r ) {
				if ( 'shipping' === ( $r['key'] ?? '' ) && preg_match( '/([0-9][0-9.,]*)\s*CUP/u', (string) ( $r['formatted'] ?? '' ), $m ) ) {
					return (float) str_replace( array( '.', ',' ), '', $m[1] );
				}
			}
		}
		$fee = (float) $order->get_meta( '_cvd_shipping_fee_cup' );
		return $fee > 0 ? $fee : (float) $order->get_shipping_total();
	}

	private static function is_paid_or_closed( WC_Order $order ): bool {
		$wc = $order->get_status();
		$dl = sanitize_key( (string) $order->get_meta( '_cvd_delivery_status' ) );
		$cs = sanitize_key( (string) $order->get_meta( '_cvd_cash_status' ) );
		if ( 'completed' === $wc || in_array( $dl, array( 'cash_returned', 'closed' ), true ) || 'verified' === $cs ) { return true; }
		if ( '' !== (string) $order->get_meta( '_cvd_cash_store_received_at' ) ) { return true; }
		return false;
	}

	private static function is_delivered( WC_Order $order ): bool {
		$dl = sanitize_key( (string) $order->get_meta( '_cvd_delivery_status' ) );
		$op = sanitize_key( (string) $order->get_meta( '_cvd_operation_status' ) );
		return self::is_paid_or_closed( $order ) || 'delivered' === $dl || 'delivered' === $op;
	}

	private static function payment_label( WC_Order $order ): string {
		$map  = array(
			'cash_usd'     => 'Efectivo USD',
			'cash_cup'     => 'Efectivo CUP',
			'eur'          => 'Efectivo EUR',
			'cash_eur'     => 'Efectivo EUR',
			'transfer_cup' => 'Transferencia CUP',
			'transfer'     => 'Transferencia',
			'clasica'      => 'Tarjeta Clásica',
			'zelle'        => 'Zelle',
			'paypal'       => 'PayPal',
			'card'         => 'Tarjeta',
			'allocated'    => 'Pago registrado',
		);
		$col  = sanitize_key( (string) $order->get_meta( '_cvd_collection_method' ) );
		$kind = sanitize_key( (string) $order->get_meta( '_cvd_payment_kind' ) );
		$method = $map[ $col ] ?? ( $map[ $kind ] ?? '' );
		if ( self::is_paid_or_closed( $order ) ) {
			return '' !== $method ? 'Cobrado · ' . $method : 'Cobrado';
		}
		if ( self::is_delivered( $order ) ) {
			return '' !== $method ? 'Pagado al mensajero · ' . $method : 'Pagado al mensajero';
		}
		if ( '' !== $method ) { return $method; }
		$text = (string) $order->get_meta( '_cvd_whatsapp_receipt_text' );
		if ( preg_match( '/Cómo paga:\s*(.+)/u', $text, $m ) ) {
			$raw = trim( $m[1] );
			if ( '' !== $raw && false === mb_stripos( $raw, 'por confirmar' ) ) { return $raw; }
		}
		return 'A coordinar por WhatsApp';
	}

	private static function gestora( WC_Order $order ): string {
		$name = trim( (string) $order->get_meta( 'gestora_nombre' ) );
		return $name;
	}

	private static function messenger( WC_Order $order ): string {
		$dl = sanitize_key( (string) $order->get_meta( '_cvd_delivery_status' ) );
		if ( in_array( $dl, array( 'unassigned', 'offered', 'cancelled' ), true ) ) { return ''; }
		foreach ( array( '_cvd_messenger_user_id', '_cvd_delivery_messenger_id', '_cvd_delivery_messenger_user_id', '_cvd_assigned_messenger' ) as $k ) {
			$v = absint( $order->get_meta( $k ) );
			if ( $v ) { $u = get_userdata( $v ); if ( $u ) { return $u->display_name; } }
		}
		return '';
	}

	/** Etiqueta viva del estado real del pedido y mensajería. */
	private static function live_status_label( WC_Order $order, bool $pickup ): string {
		$wc = $order->get_status();
		$op = sanitize_key( (string) $order->get_meta( '_cvd_operation_status' ) );
		$dl = sanitize_key( (string) $order->get_meta( '_cvd_delivery_status' ) );
		if ( in_array( $wc, array( 'cancelled', 'refunded', 'failed' ), true ) || 'cancelled' === $dl ) { return 'Cancelado'; }
		if ( self::is_paid_or_closed( $order ) ) { return 'Completado / Cobrado'; }
		if ( self::is_delivered( $order ) ) { return 'Entregado'; }
		if ( $pickup ) {
			if ( in_array( $op, array( 'ready', 'ready_pickup' ), true ) ) { return 'Listo para recoger'; }
			if ( in_array( $op, array( 'preparing', 'prepared' ), true ) ) { return 'En preparación'; }
			return 'Pedido recibido';
		}
		if ( 'with_courier' === $op || in_array( $dl, array( 'picked_up', 'handed_over', 'in_transit', 'on_route' ), true ) ) { return 'En camino hacia ti (con mensajero)'; }
		if ( 'to_store' === $dl ) { return 'Mensajero en camino a tienda'; }
		if ( in_array( $op, array( 'ready', 'handed_to_courier' ), true ) || in_array( $dl, array( 'offered', 'assigned', 'accepted' ), true ) ) { return 'Listo para recoger'; }
		if ( in_array( $op, array( 'preparing', 'prepared', 'confirmed' ), true ) || in_array( $wc, array( 'processing', 'on-hold' ), true ) ) { return 'Listo para recoger'; }
		return 'Listo para recoger';
	}

	/** Paso actual (1..n). */
	private static function step( WC_Order $order, bool $pickup ): int {
		$wc  = $order->get_status();
		$op  = sanitize_key( (string) $order->get_meta( '_cvd_operation_status' ) );
		$dl  = sanitize_key( (string) $order->get_meta( '_cvd_delivery_status' ) );
		if ( $pickup ) {
			if ( 'completed' === $wc || in_array( $op, array( 'delivered', 'completed' ), true ) ) { return 4; }
			if ( in_array( $op, array( 'ready', 'ready_pickup' ), true ) ) { return 4; }
			if ( in_array( $op, array( 'preparing', 'prepared' ), true ) ) { return 3; }
			if ( 'pending' === $wc ) { return 1; }
			return 2;
		}
		if ( self::is_paid_or_closed( $order ) ) { return 5; }
		if ( self::is_delivered( $order ) ) { return 4; }
		if ( 'with_courier' === $op || in_array( $dl, array( 'picked_up', 'handed_over', 'in_transit', 'on_route' ), true ) ) { return 3; }
		if ( 'to_store' === $dl ) { return 2; }
		return 1;
	}

	private static function logo_svg(): string {
		$file = CVD_DIR . self::LOGO_SVG;
		if ( is_readable( $file ) ) {
			$svg = (string) file_get_contents( $file );
			$svg = preg_replace( '/<\?xml.*?\?>/s', '', $svg );
			$svg = str_replace( '<svg ', '<svg class="cv-logo" aria-hidden="true" focusable="false" ', $svg );
			return $svg;
		}
		return '<img class="cv-logo" src="' . esc_url( self::LOGO_PNG ) . '" alt="Casa Viva">';
	}

	private static function headers( int $status ): void {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'X-LiteSpeed-Cache-Control: no-cache', true );
		if ( ! headers_sent() ) { header_remove( 'Link' ); }
	}

	private static function css(): string {
		$base = CVD_URL . 'assets/fonts/';
		return '@font-face{font-family:Inter;font-weight:400;font-display:swap;src:url(' . esc_url( $base . 'inter-latin-400.woff2' ) . ') format("woff2")}'
		. '@font-face{font-family:Inter;font-weight:500;font-display:swap;src:url(' . esc_url( $base . 'inter-latin-500.woff2' ) . ') format("woff2")}'
		. '*{box-sizing:border-box}html,body{margin:0;background:#fff;color:#1D1D1F;font-family:Inter,-apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",system-ui,sans-serif;font-weight:400;-webkit-font-smoothing:antialiased}'
		. '.wrap{max-width:560px;margin:0 auto;padding:28px 20px 40px}'
		. '.head{display:flex;flex-direction:column;align-items:flex-start;gap:18px;margin-bottom:22px}.cv-logo{height:26px;width:auto;display:block}'
		. 'h1{font-size:24px;line-height:1.25;font-weight:500;margin:0;letter-spacing:-.01em}.sub{color:#6E6E73;font-size:15px;margin:6px 0 0}'
		. '.pill{display:inline-flex;align-items:center;height:28px;padding:0 12px;border-radius:999px;background:#F7F7F8;color:#0D3B45;font-size:13px;font-weight:500;margin-top:14px}'
		. '.pill.cancel{color:#6E6E73}'
		. '.steps{display:flex;gap:6px;margin:18px 0 26px;padding:0;list-style:none}.steps li{flex:1;min-width:0;font-size:12px;color:#6E6E73;text-align:center;line-height:1.3}'
		. '.steps li:before{content:"";display:block;height:4px;border-radius:4px;background:#E8E8ED;margin-bottom:8px}.steps li.done:before,.steps li.now:before{background:#0D3B45}.steps li.now{color:#1D1D1F;font-weight:500}'
		. '.card{background:#F7F7F8;border-radius:18px;padding:18px;margin:0 0 14px}.card h2{font-size:13px;font-weight:500;color:#6E6E73;margin:0 0 12px}'
		. '.item{display:flex;align-items:center;gap:14px;padding:10px 0}.item+.item{border-top:1px solid #ECECEE}'
		. '.thumb{width:64px;height:64px;border-radius:12px;object-fit:cover;background:#fff;flex:none}.thumb.empty{display:flex;align-items:center;justify-content:center;color:#6E6E73;font-size:13px}'
		. '.iname{flex:1;min-width:0;font-size:15px;line-height:1.35}.iprice{font-size:14px;color:#6E6E73;white-space:nowrap}'
		. '.total{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-top:12px;padding-top:14px;border-top:1px solid #ECECEE}.total .lbl{font-size:15px}.total .amt{font-size:18px;font-weight:500;text-align:right}'
		. '.line{display:flex;justify-content:space-between;gap:12px;font-size:14px;color:#6E6E73;margin-top:8px}'
		. '.row{display:flex;justify-content:space-between;gap:16px;padding:9px 0;font-size:15px}.row+.row{border-top:1px solid #ECECEE}.row .k{color:#6E6E73;flex:none}.row .v{text-align:right}'
		. '.btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;height:52px;border-radius:14px;background:#0D3B45;color:#fff;text-decoration:none;font-size:16px;font-weight:500;margin-top:22px}'
		. '.foot{text-align:center;color:#6E6E73;font-size:13px;margin-top:28px}'
		. '.qr-card{background:#F7F7F8;border-radius:18px;padding:18px 18px 16px;margin:0 0 14px;text-align:center}'
		. '.qr-hit{display:flex;flex-direction:column;align-items:center;gap:10px;width:100%;margin:0;padding:0;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer}'
		. '.qr-frame{display:flex;align-items:center;justify-content:center;width:min(72vw,240px);height:min(72vw,240px);background:#FFFFFF;border:1px solid #ECECEE;border-radius:16px;padding:12px}'
		. '.qr-frame svg{display:block;width:100%;height:100%}'
		. '.qr-code{font-size:16px;font-weight:500;letter-spacing:.02em;color:#1D1D1F}'
		. '.qr-hint{font-size:13px;color:#6E6E73}'
		. '.qr-hit:focus-visible{outline:2px solid #0D3B45;outline-offset:4px;border-radius:16px}'
		. '.qr-open{overflow:hidden}'
		. '.qr-overlay{position:fixed;inset:0;z-index:100000;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;padding:24px 20px 32px;background:#FFFFFF}'
		. '.qr-overlay[hidden]{display:none}'
		. '.qr-overlay-frame{display:flex;align-items:center;justify-content:center;width:min(86vw,420px);height:min(86vw,420px);background:#FFFFFF}'
		. '.qr-overlay-frame svg{display:block;width:100%;height:100%}'
		. '.qr-overlay .qr-code{font-size:18px}'
		. '.qr-close,.qr-back{display:flex;align-items:center;justify-content:center;min-width:160px;height:52px;padding:0 22px;border:0;border-radius:14px;background:#0D3B45;color:#FFFFFF;font:inherit;font-size:16px;font-weight:500;cursor:pointer}'
		. '.qr-back{background:#F7F7F8;color:#1D1D1F;box-shadow:inset 0 0 0 1px #D2D2D7}'
		. '.qr-actions{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;width:100%}';
	}

	private static function head_tags( string $title, string $desc, string $image, string $url ): string {
		$t = esc_attr( $title );
		return '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
			. '<title>' . esc_html( $title ) . '</title>'
			. '<link rel="canonical" href="' . esc_url( $url ) . '">'
			. '<meta property="og:type" content="website"><meta property="og:site_name" content="Casa Viva">'
			. '<meta property="og:title" content="' . $t . '"><meta property="og:description" content="' . esc_attr( $desc ) . '">'
			. '<meta property="og:image" content="' . esc_url( $image ) . '"><meta property="og:url" content="' . esc_url( $url ) . '"><meta property="og:locale" content="es_ES">'
			. '<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="' . $t . '">'
			. '<meta name="twitter:description" content="' . esc_attr( $desc ) . '"><meta name="twitter:image" content="' . esc_url( $image ) . '">'
			. '<meta name="theme-color" content="#FFFFFF"><style>' . self::css() . '</style>';
	}

	public static function render_404(): void {
		self::headers( 404 );
		$url = 'https://casaviva.company/';
		echo '<!doctype html><html lang="es"><head>' . self::head_tags( 'Vale no encontrado · Casa Viva', 'Este enlace de vale no es válido.', self::LOGO_PNG, $url ) . '</head><body><main class="wrap">';
		echo '<div class="head">' . self::logo_svg() . '<div><h1>No encontramos este vale</h1><p class="sub">Revisa el enlace que te enviamos o escríbenos.</p></div></div>';
		echo self::wa_button( 'Hola Casa Viva, no puedo abrir mi vale.' );
		echo '<p class="foot">casaviva.company · La Habana</p></main></body></html>';
		exit;
	}

	private static function wa_button( string $text ): string {
		$phone = preg_replace( '/\D+/', '', (string) get_option( 'cvd_central_whatsapp', '5354056173' ) );
		if ( '' === $phone ) { $phone = '5354056173'; }
		return '<a class="btn" href="https://wa.me/' . esc_attr( $phone ) . '?text=' . rawurlencode( $text ) . '" target="_blank" rel="noopener">Escribir por WhatsApp a Casa Viva</a>';
	}

	public static function render( WC_Order $order ): void {
		self::headers( 200 );
		$id      = $order->get_id();
		$pickup  = self::is_pickup( $order );
		$cancel  = in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true );
		$steps   = $pickup ? array( 'Recibido', 'Confirmado', 'Preparando', 'Listo' ) : array( 'Listo', 'A tienda', 'En camino', 'Entregado', 'Cobrado' );
		$current = self::step( $order, $pickup );
		$status_lbl = self::live_status_label( $order, $pickup );
		$rate    = self::rate( $order );

		$items   = array();
		$primary = '';
		$usd     = 0.0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$img = self::item_image( $item );
			if ( '' === $primary && '' !== $img ) { $primary = $img; }
			$usd += (float) $item->get_total();
			$items[] = array( 'name' => $item->get_name(), 'qty' => (int) $item->get_quantity(), 'img' => $img, 'total' => (float) $item->get_total() );
		}
		if ( $usd <= 0 ) { $usd = (float) $order->get_total(); }
		$ship = $pickup ? 0.0 : self::shipping_cup( $order );
		$code = (string) $order->get_meta( self::META );
		$url  = self::BASE_URL . $code;
		$og   = $primary ?: self::LOGO_PNG;

		echo '<!doctype html><html lang="es"><head>' . self::head_tags( 'Vale de pedido #' . $id . ' · Casa Viva', 'Resumen y estado de tu pedido en Casa Viva', $og, $url ) . '</head><body><main class="wrap">';
		echo '<div class="head">' . self::logo_svg() . '<div><h1>Vale de pedido #' . esc_html( (string) $id ) . '</h1></div></div>';

		echo '<span class="pill' . ( $cancel ? ' cancel' : '' ) . '">' . esc_html( $status_lbl ) . '</span>';
		if ( ! $cancel ) {
			echo '<ol class="steps">';
			foreach ( $steps as $n => $label ) {
				$k = $n + 1;
				$cls = $k < $current ? 'done' : ( $k === $current ? 'now' : '' );
				echo '<li class="' . $cls . '">' . esc_html( $label ) . '</li>';
			}
			echo '</ol>';
		} else {
			echo '<div style="height:22px"></div>';
		}

		echo '<section class="card"><h2>Productos</h2>';
		foreach ( $items as $it ) {
			echo '<div class="item">';
			if ( $it['img'] ) { echo '<img class="thumb" src="' . esc_url( $it['img'] ) . '" alt="" loading="lazy">'; } else { echo '<span class="thumb empty"></span>'; }
			echo '<span class="iname">' . esc_html( $it['qty'] . ' × ' . $it['name'] ) . '</span>';
			echo '<span class="iprice">$' . esc_html( self::usd( $it['total'] ) ) . '</span></div>';
		}
		$amt = '$' . self::usd( $usd ) . ' USD';
		if ( $rate > 0 ) { $amt .= ' · ' . self::cup( $usd * $rate ) . ' CUP'; }
		echo '<div class="total"><span class="lbl">Total</span><span class="amt">' . esc_html( $amt ) . '</span></div>';
		if ( ! $pickup && $ship > 0 ) { echo '<div class="line"><span>Mensajería (se paga aparte, en CUP)</span><span>' . esc_html( self::cup( $ship ) ) . ' CUP</span></div>'; }
		echo '<div class="line"><span>Pago</span><span>' . esc_html( self::payment_label( $order ) ) . '</span></div>';
		echo '</section>';

		$qr = self::order_qr_payload( $order );
		echo '<section class="qr-card">';
		echo '<button type="button" class="qr-hit" data-vale-qr-open data-vale-qr="' . esc_attr( $qr ) . '" aria-haspopup="dialog" aria-controls="cvd-vale-qr-overlay">';
		echo '<span class="qr-frame" data-vale-qr-canvas aria-hidden="true"></span>';
		echo '<strong class="qr-code">' . esc_html( $qr ) . '</strong>';
		echo '<span class="qr-hint">Toca para ampliar</span>';
		echo '</button></section>';
		echo '<div class="qr-overlay" id="cvd-vale-qr-overlay" hidden role="dialog" aria-modal="true" aria-labelledby="cvd-vale-qr-title">';
		echo '<div class="qr-overlay-frame" data-vale-qr-large aria-hidden="true"></div>';
		echo '<strong class="qr-code" id="cvd-vale-qr-title">' . esc_html( $qr ) . '</strong>';
		echo '<div class="qr-actions"><button type="button" class="qr-close" data-vale-qr-close>Cerrar</button><button type="button" class="qr-back" data-vale-qr-close>Atrás</button></div>';
		echo '</div>';

		echo '<section class="card"><h2>Datos</h2>';
		$customer = trim( $order->get_formatted_billing_full_name() );
		if ( '' !== $customer ) { echo '<div class="row"><span class="k">Cliente</span><span class="v">' . esc_html( $customer ) . '</span></div>'; }
		$gestora = self::gestora( $order );
		if ( '' !== $gestora ) { echo '<div class="row"><span class="k">Gestora</span><span class="v">' . esc_html( $gestora ) . '</span></div>'; }
		if ( $pickup ) {
			echo '<div class="row"><span class="k">Recogida en tienda</span><span class="v">' . esc_html( self::STORE_ADDR ) . '</span></div>';
			echo '<div class="row"><span class="k">Horario</span><span class="v">' . esc_html( self::STORE_TIME ) . '</span></div>';
		} else {
			$messenger = self::messenger( $order );
			if ( '' !== $messenger ) { echo '<div class="row"><span class="k">Mensajero</span><span class="v">' . esc_html( $messenger ) . '</span></div>'; }
			$use_shipping = '' !== trim( $order->get_shipping_address_1() );
			$parts = $use_shipping
				? array( $order->get_shipping_address_1(), $order->get_shipping_address_2(), $order->get_shipping_city(), $order->get_shipping_state() )
				: array( $order->get_billing_address_1(), $order->get_billing_address_2(), $order->get_billing_city(), $order->get_billing_state() );
			$clean = array();
			foreach ( $parts as $part ) {
				$part = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $part ) ), " ," );
				if ( '' === $part || in_array( strtolower( $part ), array( 'cuba', 'cu' ), true ) ) { continue; }
				$dup = false;
				foreach ( $clean as $c ) { if ( false !== mb_stripos( $c, $part ) ) { $dup = true; break; } }
				if ( ! $dup ) { $clean[] = $part; }
			}
			$addr = implode( ', ', $clean );
			if ( '' === $addr ) { $addr = trim( $order->get_shipping_address_1() ?: $order->get_billing_address_1() ); }
			if ( '' !== $addr ) { echo '<div class="row"><span class="k">Dirección de entrega</span><span class="v">' . esc_html( $addr ) . '</span></div>'; }
		}
		echo '</section>';

		echo self::wa_button( 'Hola Casa Viva, te escribo por mi pedido #' . $id . '.' );
		echo '<p class="foot">casaviva.company · La Habana</p></main>';
		$qr_ver = defined( 'CVD_VERSION' ) ? CVD_VERSION : '1';
		echo '<script src="' . esc_url( CVD_URL . 'assets/qr-code.js?v=' . rawurlencode( (string) $qr_ver ) ) . '"></script>';
		echo '<script src="' . esc_url( CVD_URL . 'assets/public-vale-qr.js?v=' . rawurlencode( (string) $qr_ver ) ) . '"></script>';
		echo '</body></html>';
		exit;
	}
}

