<?php
/**
 * 10-dic-2026 (Ernesto, t109u): menos fricción en /vales/ y /mensajeria/.
 *
 * - Botones de 1 toque (tel: y wa.me) junto al cliente, la gestora y el mensajero: sin copiar y pegar números.
 * - Desglose de dinero a la vista: Cobra al cliente · Ganancia del mensajero · Entrega en tienda (neto).
 * - «Copiar vale»: el vale en texto plano para pegarlo donde haga falta (y enviarlo por WhatsApp).
 * Las cuentas son las mismas que usa VivaBot en el vale de WhatsApp (src/vale-telefonos-rules.js: moneyParts).
 * Las funciones puras (digits, tel, wa, money, breakdown_calc) no usan WordPress: se prueban con
 * `php tests/vales-contacto.test.php`.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Vales_Contacto {
	private static bool $style_done = false;

	// ---------- cuentas puras ----------
	/** Número para llamar (con 53 delante si son 8 dígitos); '' si no parece un teléfono. */
	public static function digits( string $phone ): string {
		$d = preg_replace( '/\D+/', '', $phone );
		if ( strlen( $d ) < 8 || strlen( $d ) > 15 ) { return ''; }
		return 8 === strlen( $d ) ? '53' . $d : $d;
	}

	public static function tel( string $phone ): string { $d = self::digits( $phone ); return '' !== $d ? 'tel:+' . $d : ''; }

	public static function wa( string $phone, string $text = '' ): string {
		$d = self::digits( $phone );
		if ( '' === $d ) { return ''; }
		return 'https://wa.me/' . $d . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
	}

	/** «+53 5387 0260» para leer en pantalla. */
	public static function label( string $phone ): string {
		$d = self::digits( $phone );
		if ( '' === $d ) { return ''; }
		return 10 === strlen( $d ) && str_starts_with( $d, '53' ) ? '+53 ' . substr( $d, 2, 4 ) . ' ' . substr( $d, 6 ) : '+' . $d;
	}

	/** Dinero a la cubana: CUP entero con puntos; USD/EUR con coma si hace falta («36 USD», «41,40 USD»). */
	public static function money( float $n, string $currency ): string {
		if ( 'CUP' === $currency ) { return number_format( round( $n ), 0, ',', '.' ) . ' CUP'; }
		$s = number_format( $n, 2, ',', '.' );
		if ( ',00' === substr( $s, -3 ) ) { $s = substr( $s, 0, -3 ); }
		return $s . ' ' . $currency;
	}

	/**
	 * Cobra / ganancia / tienda (misma regla que el vale de VivaBot).
	 * in: kind (forma de pago o ''), currency, amount (?float: lo que paga el cliente en su moneda), usd (productos),
	 *     prepaid (bool), fee (CUP), provisional (CUP), earning (CUP que gana el mensajero, 0 = la mensajería).
	 * out: cobra, ganancia, tienda, collects (cobras productos en mano).
	 */
	public static function breakdown_calc( array $in ): array {
		$usd = (float) ( $in['usd'] ?? 0 );
		$fee = (int) ( $in['fee'] ?? 0 );
		$prov = (int) ( $in['provisional'] ?? 0 );
		$kind = (string) ( $in['kind'] ?? '' );
		$currency = (string) ( $in['currency'] ?? 'USD' );
		$amount = isset( $in['amount'] ) && null !== $in['amount'] ? (float) $in['amount'] : null;
		$fee_known = $fee > 0 || $prov > 0;
		$fee_label = $fee > 0 ? self::money( (float) $fee, 'CUP' ) : ( $prov > 0 ? '≈ ' . self::money( (float) $prov, 'CUP' ) . ' (provisional)' : 'por confirmar con la tienda' );
		$products = '';
		if ( '' === $kind ) { $products = self::money( $usd, 'USD' ); } // pedido sin forma de pago: se cobra en dólares, como dice el vale
		elseif ( empty( $in['prepaid'] ) && ! in_array( $kind, array( 'transfer_cup', 'clasica' ), true ) ) {
			$products = null !== $amount ? self::money( $amount, $currency ) : self::money( $usd, 'USD' ) . ' en ' . $currency . ' a la tasa de hoy';
		}
		$earning = (float) ( $in['earning'] ?? 0 );
		$mine = $earning > 0 ? self::money( $earning, 'CUP' ) . ( ! $fee && $prov ? ' (provisional)' : '' ) : $fee_label;
		return array(
			'cobra'    => '' !== $products ? $products . ' + ' . ( $fee_known ? $fee_label : 'mensajería por confirmar' ) : 'solo mensajería (' . $fee_label . ')',
			'ganancia' => $mine,
			'tienda'   => '' !== $products ? $products : 'nada de productos',
			'collects' => '' !== $products,
		);
	}

	// ---------- datos del pedido ----------
	public static function user_phone( int $user_id ): string {
		if ( ! $user_id ) { return ''; }
		if ( class_exists( 'CVD_Sales' ) ) { return CVD_Sales::user_phone( $user_id ); }
		return preg_replace( '/\D+/', '', (string) ( get_user_meta( $user_id, '_cvd_whatsapp', true ) ?: get_user_meta( $user_id, 'billing_phone', true ) ) );
	}

	/** Cliente, gestora y mensajero del pedido: [ [ icon, role, name, phone ], … ] (solo los que existen). */
	public static function people( WC_Order $o ): array {
		$out = array();
		$client_phone = (string) ( $o->get_meta( '_cvd_whatsapp_verified', true ) ?: ( $o->get_shipping_phone() ?: $o->get_billing_phone() ) );
		$client = trim( $o->get_formatted_billing_full_name() );
		if ( '' !== $client || '' !== $client_phone ) { $out[] = array( '👤', 'Cliente', '' !== $client ? $client : 'Cliente', $client_phone ); }
		if ( 'gestora' === sanitize_key( (string) $o->get_meta( '_cvd_owner_type', true ) ) ) {
			$gid = absint( $o->get_meta( '_cvd_owner_user_id', true ) );
			$out[] = array( '🧑‍💼', 'Gestor/a', (string) $o->get_meta( '_cvd_owner_display_name', true ), self::user_phone( $gid ) );
		}
		if ( 'pickup' !== $o->get_meta( '_cvd_fulfillment_type', true ) ) {
			$mid = absint( $o->get_meta( '_cvd_messenger_user_id', true ) );
			$u = $mid ? get_userdata( $mid ) : null;
			if ( $u ) { $out[] = array( '🛵', 'Mensajero', (string) $u->display_name, self::user_phone( $mid ) ); }
		}
		return $out;
	}

	/** Cuentas de dinero del pedido, o null si es recogida en tienda. */
	public static function breakdown( WC_Order $o ): ?array {
		if ( 'pickup' === $o->get_meta( '_cvd_fulfillment_type', true ) ) { return null; }
		$p = class_exists( 'CVD_Cuban_Checkout' ) ? CVD_Cuban_Checkout::order_payment( $o ) : null;
		$fee = (int) ( class_exists( 'CVD_Shipping_Rates' ) ? CVD_Shipping_Rates::order_fee( $o ) : absint( $o->get_meta( '_cvd_shipping_fee_cup', true ) ) );
		$prov = ! $fee && class_exists( 'CVD_Shipping_Rates' ) && method_exists( 'CVD_Shipping_Rates', 'provisional_fee' ) ? (int) CVD_Shipping_Rates::provisional_fee( $o ) : 0;
		return self::breakdown_calc( array(
			'kind' => $p ? (string) $p['kind'] : '', 'currency' => $p ? (string) $p['currency'] : 'USD', 'amount' => $p ? $p['amount'] : null,
			'usd' => round( (float) $o->get_total(), 2 ), 'prepaid' => $p ? ! empty( $p['prepaid'] ) : false,
			'fee' => $fee, 'provisional' => $prov, 'earning' => class_exists( 'CVD_Delivery' ) ? CVD_Delivery::courier_amount( $o ) : 0,
		) );
	}

	// ---------- piezas de pantalla ----------
	private static function buttons( string $phone, string $who = '' ): string {
		$tel = self::tel( $phone );
		if ( '' === $tel ) { return '<span class="v-muted">sin teléfono</span>'; }
		return '<a class="v-b" href="' . esc_url( $tel, array( 'tel' ) ) . '" aria-label="Llamar a ' . esc_attr( $who ) . '">📞 Llamar</a><a class="v-b wa" href="' . esc_url( self::wa( $phone ) ) . '" target="_blank" rel="noopener" aria-label="WhatsApp de ' . esc_attr( $who ) . '">💬 WhatsApp</a>';
	}

	/** Bloque de contactos para el detalle: una fila por persona, con teléfono legible y botones de 1 toque. */
	public static function contacts_html( WC_Order $o ): string {
		$h = '';
		foreach ( self::people( $o ) as $p ) {
			[ $icon, $role, $name, $phone ] = $p;
			$h .= '<div class="v-person"><div><small>' . esc_html( $icon . ' ' . $role ) . '</small><b>' . esc_html( '' !== $name ? $name : '—' ) . '</b>' . ( '' !== self::label( $phone ) ? '<span class="v-muted"> · ' . esc_html( self::label( $phone ) ) . '</span>' : '' ) . '</div><div class="v-acts">' . self::buttons( $phone, $name ) . '</div></div>';
		}
		return '' !== $h ? '<div class="v-contacts">' . $h . '</div>' : '';
	}

	/** Botones compactos para la lista (fuera del enlace de la fila): 📞 y 💬 por persona con teléfono. */
	public static function quick_html( WC_Order $o ): string {
		$h = '';
		foreach ( self::people( $o ) as $p ) {
			[ $icon, $role, $name, $phone ] = $p;
			$tel = self::tel( $phone );
			if ( '' === $tel ) { continue; }
			$h .= '<span class="v-q"><a class="v-b" href="' . esc_url( $tel, array( 'tel' ) ) . '" aria-label="Llamar a ' . esc_attr( $role . ' ' . $name ) . '">' . esc_html( $icon ) . '📞</a><a class="v-b wa" href="' . esc_url( self::wa( $phone ) ) . '" target="_blank" rel="noopener" aria-label="WhatsApp ' . esc_attr( $role . ' ' . $name ) . '">💬</a></span>';
		}
		return '' !== $h ? '<div class="v-quick">' . $h . '</div>' : '';
	}

	public static function money_html( WC_Order $o, bool $compact = false ): string {
		$b = self::breakdown( $o );
		if ( ! $b ) { return ''; }
		if ( $compact ) { return '<div class="v-money-line">💰 Cobra <b>' . esc_html( $b['cobra'] ) . '</b> · Gana <b>' . esc_html( $b['ganancia'] ) . '</b> · Tienda <b>' . esc_html( $b['tienda'] ) . '</b></div>'; }
		return '<div class="v-money"><div><small>💵 Cobra al cliente</small><b>' . esc_html( $b['cobra'] ) . '</b></div><div><small>🛵 Ganancia mensajero</small><b>' . esc_html( $b['ganancia'] ) . '</b></div><div><small>🏪 Entrega en tienda (neto)</small><b>' . esc_html( $b['tienda'] ) . '</b></div></div>';
	}

	/** El vale en texto plano para copiar/pegar. */
	public static function copy_text( WC_Order $o ): string {
		$lines = array( '📋 VALE · Pedido #' . $o->get_order_number() );
		$when = trim( (string) $o->get_meta( '_cvd_delivery_date', true ) . ' ' . (string) $o->get_meta( '_cvd_delivery_window', true ) );
		if ( '' !== $when ) { $lines[] = '📅 Entrega: ' . $when; }
		foreach ( self::people( $o ) as $p ) {
			[ $icon, $role, $name, $phone ] = $p;
			$lines[] = $icon . ' ' . $role . ': ' . ( '' !== $name ? $name : '—' ) . ( '' !== self::label( $phone ) ? ' · 📞 ' . self::label( $phone ) : '' );
		}
		$address = $o->get_shipping_address_1() ?: $o->get_billing_address_1();
		$place = trim( $address . ' · ' . (string) $o->get_meta( '_cvd_locality', true ), ' ·' );
		if ( '' !== $place ) { $lines[] = '📍 ' . $place; }
		foreach ( $o->get_items() as $item ) { $lines[] = '• ' . $item->get_quantity() . '× ' . $item->get_name(); }
		$b = self::breakdown( $o );
		if ( $b ) { $lines[] = '💰 Cobra al cliente: ' . $b['cobra'] . ' · Ganancia mensajero: ' . $b['ganancia'] . ' · Entrega en tienda: ' . $b['tienda']; }
		$note = wp_strip_all_tags( (string) $o->get_customer_note() );
		if ( '' !== $note ) { $lines[] = '📝 ' . $note; }
		return implode( "\n", $lines );
	}

	public static function copy_button( WC_Order $o ): string {
		$text = self::copy_text( $o );
		return '<div class="v-acts"><button type="button" class="v-b v-copy" data-copy="' . esc_attr( $text ) . '">📋 Copiar vale</button><a class="v-b wa" href="' . esc_url( 'https://wa.me/?text=' . rawurlencode( $text ) ) . '" target="_blank" rel="noopener">💬 Enviar por WhatsApp</a></div>';
	}

	/** Bloque para /mensajeria/ (tarjeta de cada pedido): contactos + dinero. */
	public static function mensajeria_block( WC_Order $o ): string {
		$h = '';
		if ( ! self::$style_done ) { self::$style_done = true; $h .= '<style>' . self::css() . '</style>'; }
		return $h . '<div class="cvd-vc">' . self::contacts_html( $o ) . self::money_html( $o ) . '</div>';
	}

	public static function css(): string {
		return '.v-contacts{margin:8px 0}.v-person{display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:space-between;padding:6px 0;border-top:1px solid #eadfca}.v-person small{display:block;color:#7d7064}.v-acts{display:flex;gap:6px;flex-wrap:wrap}.v-b{display:inline-block;padding:9px 12px;border-radius:10px;border:1px solid #d9cbb5;background:#fff;color:#2b2118!important;font-size:15px;text-decoration:none;cursor:pointer;min-height:20px}.v-b.wa{background:#e7f6e7;border-color:#b9deb9}.v-copy{font-family:inherit}.v-quick{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}.v-q{display:inline-flex;gap:2px}.v-q .v-b{padding:7px 9px}.v-money{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin:8px 0}.v-money>div{background:#f4ecda;border-radius:10px;padding:8px}.v-money small{display:block;color:#7d7064;font-size:12px}.v-money b{font-size:15px}.v-money-line{font-size:14px;margin-top:2px}@media(max-width:480px){.v-money{grid-template-columns:1fr}}';
	}

	/** JS mínimo del botón «Copiar vale» (con respaldo sin Clipboard API); el enlace de WhatsApp funciona sin JS. */
	public static function script(): string {
		return '<script>document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".v-copy");if(!b)return;e.preventDefault();var t=b.getAttribute("data-copy")||"";function done(){var o=b.getAttribute("data-label")||b.textContent;b.setAttribute("data-label",o);b.textContent="✅ Copiado";setTimeout(function(){b.textContent=o},1600)}function fb(){var a=document.createElement("textarea");a.value=t;a.style.cssText="position:fixed;opacity:0";document.body.appendChild(a);a.select();try{document.execCommand("copy");done()}catch(x){}document.body.removeChild(a)}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done,fb)}else{fb()}});</script>';
	}
}
