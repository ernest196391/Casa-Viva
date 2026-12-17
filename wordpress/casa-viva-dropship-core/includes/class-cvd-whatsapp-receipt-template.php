<?php

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp Receipt Template.
 *
 * Flujo único: data() obtiene y normaliza datos permitidos; build_message()
 * construye texto plano línea por línea; el gateway codifica el resultado.
 */
final class CVD_WhatsApp_Receipt_Template {
	public const VERSION = '3.2.0';

	public static function render( WC_Order $order ): string {
		return self::build_message( self::data( $order ), $order );
	}

	/**
	 * Plantilla editable única del vale. No aplicar codificación URL aquí.
	 */
	public static function build_message( array $data, ?WC_Order $order = null ): string {
		// Formato Colo Shop: resumen arriba, secciones en mayúsculas y cierre con la referencia.
		$number    = $data['order']['number'];
		$is_pickup = 'pickup' === $data['delivery']['type'];
		$address   = $data['delivery']['address_lines'];
		$units     = array_sum( array_map( static fn( array $item ): int => (int) $item['quantity'], $data['items'] ) );
		$products  = count( $data['items'] );
		// 3.14.66 (Ana, #5445, 24-oct): «pendiente de confirmación / disponibilidad» asustaba aunque el producto ya estaba
		// separado. Todo de la tienda y existencia ya descontada → «apartado»; con algo de proveedor → bajo pedido.
		$dam       = $order && class_exists( 'CVD_Datos_A_Mano' );
		$reserved  = $dam && CVD_Datos_A_Mano::order_reserved( $order );
		$market    = $dam && CVD_Datos_A_Mano::order_has_bajo_pedido( $order );

		$lines = array(
			'🛍️ *PEDIDO CASA VIVA*',
			'*Pedido #' . $number . '*',
			$reserved ? '✅ *APARTADO PARA TI* · ya está separado en la tienda' : ( $market ? '🟠 *PENDIENTE DE CONFIRMACIÓN* · 📦 ' . CVD_Datos_A_Mano::BAJO_PEDIDO : '🟠 *PENDIENTE DE CONFIRMACIÓN*' ),
			'',
			'*TOTAL · ' . implode( ' + ', $data['totals']['total_lines'] ) . '*',
			$products . ( 1 === $products ? ' producto' : ' productos' ) . ' · ' . $units . ( 1 === $units ? ' unidad' : ' unidades' ),
			$is_pickup ? '🏬 ' . ( $order && class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::pickup_label( $order ) : 'Recogida en tienda' ) : '🚚 A domicilio' . ( isset( $address[1] ) ? ' · ' . str_replace( ', ', ' · ', $address[1] ) : '' ),
		);
		// 3.13.70 (Ernesto, 13-oct): armado por el mensajero, bien visible arriba. Se cobra aparte: no está en el total.
		$assembly = $order && ! $is_pickup && class_exists( 'CVD_Cuban_Checkout' ) ? CVD_Cuban_Checkout::order_assembly( $order ) : null;
		if ( $assembly ) {
			$lines[] = $assembly['notice'];
		}

		$items = array();
		foreach ( $data['items'] as $index => $item ) {
			// 3.14.7 (Nana): con varias unidades, el precio de cada una y el subtotal («15.00 USD c/u = 30.00 USD»).
			$items[] = ( $index + 1 ) . '. *' . $item['name'] . '* ×' . $item['quantity'] . ' — ' . ( $item['quantity'] > 1 && '' !== ( $item['unit_price'] ?? '' ) ? $item['unit_price'] . ' c/u = ' : '' ) . $item['price'];
			if ( $item['variations'] ) {
				$items[] = '   _' . implode( ' · ', $item['variations'] ) . '_';
			}
			// Mensajero y dependienta ven la foto para no confundir productos parecidos.
			if ( ! empty( $item['action_url'] ) ) {
				$items[] = '   📷 ' . $item['action_url'];
			}
		}
		self::section( $lines, 'PRODUCTOS', $items );

		$amounts = array();
		foreach ( $data['totals']['rows'] as $row ) {
			if ( '' === $row['formatted'] ) {
				continue;
			}
			$amounts[] = ( 'shipping' === $row['key'] && $is_pickup ) ? 'Recogida: Sin costo' : $row['label'] . ': ' . $row['formatted'];
		}
		if ( $assembly ) {
			$amounts[] = 'Armado (aparte, al mensajero): ' . CVD_Cuban_Checkout::money( (float) $assembly['usd'], 'USD' );
		}
		self::section( $lines, 'IMPORTES', $amounts );

		$change = $order && class_exists( 'CVD_Bot_Bridge' ) ? CVD_Bot_Bridge::change_label( $order ) : '';
		// 3.13.67: cómo paga el cliente y cuánto en su moneda con la tasa del día de la compra.
		// 3.13.74 (Dany): también en la recogida en tienda.
		$how = $order && class_exists( 'CVD_Cuban_Checkout' ) ? CVD_Cuban_Checkout::order_payment( $order ) : null;
		self::section(
			$lines,
			'PAGO',
			array(
				$how ? 'Cómo paga: ' . $how['text'] : '',
				$how && $how['prepaid'] ? CVD_Cuban_Checkout::PREPAID_NOTICE . ' No hay devolución.' : '',
				$how && ! $assembly && ! $is_pickup ? 'La mensajería se paga aparte, en CUP, al mensajero.' : '',
				$how && $is_pickup && ! $how['prepaid'] ? 'Se paga en la tienda al recogerlo.' : '',
				$assembly ? 'La mensajería (en CUP) y el armado (' . CVD_Cuban_Checkout::money( (float) $assembly['usd'], 'USD' ) . ') se pagan aparte, al mensajero.' : '',
				// 3.14.63 (maratón 24-oct): la forma de pago es opcional al reservar.
				! $how && $order && '' !== (string) $order->get_meta( '_cvd_fulfillment_type', true ) ? 'Cómo paga: por confirmar con el cliente' : '',
				! $how && $data['payment']['label'] && ( ! $order || '' === (string) $order->get_meta( '_cvd_fulfillment_type', true ) ) ? 'Forma de pago: ' . $data['payment']['label'] : '', // la pasarela de WooCommerce, solo en pedidos de antes
				$change ? 'Vuelto: ' . $change : '',
			)
		);

		if ( $is_pickup ) {
			self::section( $lines, 'RECOGIDA', array( $address ? '📍 ' . $address[0] : '', 'Te confirmaremos por este chat cuándo estará listo.' ) );
		} else {
			$street = isset( $address[1] ) ? $address[0] : '';
			$place  = isset( $address[1] ) ? $address[1] : ( $address[0] ?? '' );
			self::section(
				$lines,
				'ENTREGA',
				array(
					// Día de entrega (3.13.51): "📅 Entrega: mañana sáb 12/10 · por la tarde" o "lo antes posible".
					$order && class_exists( 'CVD_Delivery_When' ) ? '📅 Entrega: ' . CVD_Delivery_When::order_label( $order ) : '',
					$place ? '📍 ' . $place : '',
					$street ? 'Dirección: ' . $street : '',
					$data['delivery']['reference'] ? 'Referencia: ' . $data['delivery']['reference'] : '',
					$data['delivery']['action_url'] ? 'Ubicación: ' . $data['delivery']['action_url'] : '',
				)
			);
		}

		self::section(
			$lines,
			'CLIENTE',
			array(
				$data['customer']['name'] ? '👤 ' . $data['customer']['name'] : '',
				$data['customer']['phone'] ? '📞 ' . $data['customer']['phone'] : '',
			)
		);

		if ( ! empty( $data['extras']['tracking_url'] ) ) {
			// resenas-seguimiento-1612 (Ernesto, 16-dic 23:14): el cliente sabe dónde opinar sin que nadie le escriba después.
			self::section( $lines, 'SEGUIMIENTO', array( $data['extras']['tracking_url'], 'Cuando lo recibas, en el enlace de seguimiento puedes contarnos cómo te fue 💛' ) );
		}

		if ( $reserved ) {
			// 3.14.66: ya está separado; solo queda coordinar (y la forma de pago, si no la dieron).
			$how_pays = $order && class_exists( 'CVD_Cuban_Checkout' ) && CVD_Cuban_Checkout::order_payment( $order );
			self::section(
				$lines,
				'PRÓXIMO PASO',
				array_values( array_filter( array(
					$is_pickup ? '' : 'El mensajero te llama para coordinar la hora de entrega.', // la recogida ya lo dice en RECOGIDA
					$how_pays ? '' : 'Dinos cómo vas a pagar (efectivo USD o CUP, transferencia, Zelle…).',
				) ) )
			);
		} else {
			self::section(
				$lines,
				'PARA CONFIRMAR EL PEDIDO',
				array(
					$market ? '1. Disponibilidad en el otro almacén (encargo 24 h)' : '1. Disponibilidad de los productos',
					'2. Total final y forma de pago',
					'3. Horario estimado de ' . ( $is_pickup ? 'recogida' : 'entrega' ),
				)
			);
		}
		$lines[] = '';
		$lines[] = '_Pedido registrado en Casa Viva. Conserva la referencia #' . $number . '._';

		$message = implode( "\n", $lines );
		return (string) apply_filters( 'cvd_whatsapp_receipt_text', $message, $order, $data );
	}

	/**
	 * Añade «*TÍTULO*» y sus líneas no vacías, separado por una línea en blanco.
	 */
	private static function section( array &$lines, string $title, array $rows ): void {
		$rows = array_values( array_filter( $rows, static fn( $row ): bool => '' !== (string) $row ) );
		if ( ! $rows ) {
			return;
		}
		$lines[] = '';
		$lines[] = '*' . $title . '*';
		foreach ( $rows as $row ) {
			$lines[] = $row;
		}
	}

	/**
	 * Fuente de verdad normalizada para WhatsApp, paneles, email, PDF e impresión.
	 */
	public static function data( WC_Order $order ): array {
		$fulfillment = 'pickup' === $order->get_meta( '_cvd_fulfillment_type', true ) ? 'pickup' : 'delivery';
		$owner_id = absint( $order->get_meta( '_cvd_owner_user_id', true ) );
		$owner_name = self::clean( $order->get_meta( '_cvd_owner_display_name', true ) );
		if ( ! $owner_name && $owner_id ) {
			$owner_name = self::clean( get_the_author_meta( 'display_name', $owner_id ) );
		}

		$data = array(
			'schema_version' => self::VERSION,
			'locale'         => determine_locale(),
			'brand'          => 'Casa Viva',
			'order'          => array(
				'id'         => $order->get_id(),
				'number'     => self::clean( $order->get_order_number() ),
				'status'     => sanitize_key( $order->get_status() ),
				'created_at' => $order->get_date_created() ? $order->get_date_created()->date( DATE_ATOM ) : '',
			),
			'customer'       => array(
				'name'  => self::clean( $order->get_formatted_billing_full_name() ),
				'phone' => self::phone( $order->get_billing_phone() ),
				'email' => sanitize_email( $order->get_billing_email() ),
			),
			'managers'       => array(
				array(
					'id'   => $owner_id,
					'type' => sanitize_key( $order->get_meta( '_cvd_owner_type', true ) ) ?: 'organic',
					'name' => $owner_name ?: 'Casa Viva · Venta directa',
					'code' => self::clean( $order->get_meta( '_cvd_referral_code', true ) ),
				),
			),
			'delivery'       => self::delivery_data( $order, $fulfillment ),
			'items'          => self::items_data( $order ),
			'totals'         => self::totals_data( $order, $fulfillment ),
			'payment'        => array(
				'id'    => sanitize_key( $order->get_payment_method() ),
				'label' => self::payment_label( $order ),
			),
			'extras'         => array(
				'customer_note' => self::clean( $order->get_customer_note() ),
				'tracking'      => self::clean( $order->get_meta( '_cvd_tracking_number', true ) ),
				'tracking_url'  => 'pickup' === $fulfillment || ! class_exists( 'CVD_Delivery' ) ? '' : CVD_Delivery::tracking_url( $order ),
			),
		);

		return (array) apply_filters( 'cvd_order_receipt_data', $data, $order );
	}

	private static function delivery_data( WC_Order $order, string $fulfillment ): array {
		$is_pickup = 'pickup' === $fulfillment;
		$address_lines = array();

		if ( $is_pickup ) {
			// 3.14.9 (D67): pedido de una gestora: sin la dirección de la tienda («Thalia te dice dónde y cuándo recogerlo»).
			$address_lines[] = self::clean( class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::pickup_place( $order ) : get_option( 'cvd_pickup_address', 'Nuevo Vedado, La Habana' ) );
		} else {
			$street = self::join_unique( array( $order->get_billing_address_1(), $order->get_billing_address_2() ) );
			$location = self::join_unique(
				array(
					$order->get_meta( '_cvd_locality', true ),
					$order->get_billing_city(),
					$order->get_meta( '_cvd_province_name', true ),
				)
			);
			$address_lines = array_values( array_filter( array( $street, $location ) ) );
		}

		$map_url = $is_pickup ? '' : esc_url_raw( (string) CVD_Shipping_Rates::order_map_url( $order ) );
		return array(
			'type'          => $fulfillment,
			'label'         => $is_pickup ? ( class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::pickup_label( $order ) : 'Recogida en tienda' ) : 'Entrega a domicilio',
			'address_lines' => $address_lines,
			'reference'     => $is_pickup ? '' : self::clean( $order->get_meta( '_cvd_reference', true ) ),
			'map_url'       => $map_url,
			'action_url'    => $map_url && class_exists( 'CVD_Receipt_Links' ) ? CVD_Receipt_Links::url( $order, 'map' ) : '',
		);
	}

	/**
	 * Lista blanca: solo nombre, variaciones visibles, cantidad, precio y URL.
	 */
	private static function items_data( WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$product = $item->get_product();
			$items[] = array(
				'name'       => self::clean( $item->get_name() ),
				'quantity'   => max( 1, (int) $item->get_quantity() ),
				'variations' => self::visible_variations( $product, $item ),
				'price'      => self::money( $order, $item->get_total() ),
				'unit_price' => self::money( $order, (float) $item->get_total() / max( 1, (int) $item->get_quantity() ) ),
				'action_url' => $product && class_exists( 'CVD_Receipt_Links' ) ? CVD_Receipt_Links::url( $order, 'product', (int) $item_id ) : '',
			);
		}
		return $items;
	}

	/**
	 * «Color: Verde» de cada línea. 3.14.74 (Lennys 28-oct: estampados parecidos): si el diseño admite «cualquier»
	 * valor, o la variación ya no existe, el valor elegido se lee de la línea del pedido (WooCommerce lo guarda ahí).
	 */
	private static function visible_variations( $product, ?WC_Order_Item_Product $item = null ): array {
		$attributes = $product instanceof WC_Product_Variation ? $product->get_variation_attributes() : array();
		if ( ! $attributes && $item && $item->get_variation_id() ) {
			foreach ( $item->get_meta_data() as $meta ) {
				$key = (string) $meta->key;
				if ( '' !== $key && '_' !== $key[0] && is_scalar( $meta->value ) && ( 0 === strpos( $key, 'pa_' ) || taxonomy_exists( wc_attribute_taxonomy_name( $key ) ) ) ) {
					$attributes[ 'attribute_' . $key ] = (string) $meta->value;
				}
			}
		}

		$visible = array();
		foreach ( $attributes as $attribute => $value ) {
			$attribute = str_replace( 'attribute_', '', (string) $attribute );
			if ( '' === (string) $value && $item ) {
				$value = (string) $item->get_meta( $attribute, true );
			}
			$label = self::clean( wc_attribute_label( $attribute, $product instanceof WC_Product ? $product : '' ) );
			$value = self::variation_value( $attribute, $value );
			if ( $label && $value ) {
				$visible[] = self::nice( $label ) . ': ' . self::nice( $value ); // «color: gris» → «Color: Gris»
			}
		}
		return $visible;
	}

	/** 3.14.74: valores guardados como «azul-claro» o en minúscula se leen como en la ficha: «Azul claro». */
	private static function nice( string $text ): string {
		if ( preg_match( '/^[a-z0-9áéíóúñü]+(?:-[a-z0-9áéíóúñü]+)*$/u', $text ) ) { $text = str_replace( '-', ' ', $text ); }
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	private static function variation_value( string $attribute, $value ): string {
		$value = self::clean( $value );
		if ( $value && taxonomy_exists( $attribute ) ) {
			$term = get_term_by( 'slug', $value, $attribute );
			if ( $term && ! is_wp_error( $term ) ) {
				return self::clean( $term->name );
			}
		}
		return $value;
	}

	private static function totals_data( WC_Order $order, string $fulfillment ): array {
		$shipping_cup = class_exists( 'CVD_Shipping_Rates' )
			? CVD_Shipping_Rates::order_fee( $order )
			: absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
		$rows = array(
			array( 'key' => 'products', 'label' => 'Productos', 'formatted' => self::money( $order, $order->get_subtotal() ) ),
		);
		if ( (float) $order->get_discount_total() > 0 ) {
			$rows[] = array( 'key' => 'discount', 'label' => 'Descuentos', 'formatted' => '-' . self::money( $order, $order->get_discount_total() ) );
		}
		if ( $order->get_coupon_codes() ) {
			$rows[] = array( 'key' => 'coupons', 'label' => 'Cupones', 'formatted' => self::clean( implode( ', ', $order->get_coupon_codes() ) ) );
		}
		if ( (float) $order->get_total_tax() > 0 ) {
			$rows[] = array( 'key' => 'tax', 'label' => 'Impuestos', 'formatted' => self::money( $order, $order->get_total_tax() ) );
		}

		$shipping_label = 'pickup' === $fulfillment ? 'No aplica' : ( $shipping_cup ? self::cup( $shipping_cup ) : 'Por confirmar' );
		$rows[] = array( 'key' => 'shipping', 'label' => 'Mensajería', 'formatted' => $shipping_label );
		$total_lines = array( self::money( $order, $order->get_total() ) );
		if ( 'pickup' !== $fulfillment && $shipping_cup ) {
			$total_lines[] = self::cup( $shipping_cup );
		}

		return array( 'rows' => $rows, 'total_lines' => $total_lines );
	}

	private static function payment_label( WC_Order $order ): string {
		$label = self::clean( $order->get_payment_method_title() );
		if ( 'cvd_whatsapp' === $order->get_payment_method() || ! $label ) {
			return 'A coordinar por WhatsApp';
		}
		return $label;
	}

	private static function money( WC_Order $order, $amount ): string {
		return number_format( (float) $amount, 2, '.', ',' ) . ' ' . self::clean( $order->get_currency() );
	}

	private static function cup( $amount ): string {
		return number_format( (float) $amount, 0, ',', '.' ) . ' CUP';
	}

	private static function phone( $phone ): string {
		$raw = self::clean( $phone );
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( 8 === strlen( $digits ) ) {
			return '+53 ' . $digits;
		}
		if ( 10 === strlen( $digits ) && str_starts_with( $digits, '53' ) ) {
			return '+53 ' . substr( $digits, 2 );
		}
		return $raw;
	}

	private static function join_unique( array $values ): string {
		$clean = array();
		$seen = array();
		foreach ( $values as $value ) {
			$value = self::clean( $value );
			$key = strtolower( remove_accents( $value ) );
			if ( $value && ! isset( $seen[ $key ] ) ) {
				$clean[] = $value;
				$seen[ $key ] = true;
			}
		}
		return implode( ', ', $clean );
	}

	private static function clean( $value ): string {
		$value = wp_strip_all_tags( (string) $value );
		$value = preg_replace( '/[\r\n\t]+/u', ' ', $value );
		return trim( preg_replace( '/\s{2,}/u', ' ', $value ) );
	}
}
