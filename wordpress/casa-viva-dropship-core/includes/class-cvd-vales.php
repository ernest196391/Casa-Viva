<?php
/**
 * 9-dic-2026 (Ernesto, t100u): panel /vales/ — un solo sitio para ver, buscar, corregir, reasignar y cancelar vales.
 *
 * - Administración (manage_woocommerce: la cuenta admin de Ernesto y la de Lennys): todos los pedidos; corrige
 *   mensajería, forma de pago, vuelto, dirección, reparto y nota; cambia de mensajero y cancela con motivo.
 * - Gestoras (rol cvd_gestora): solo SUS pedidos (_cvd_owner_user_id); corrigen o cancelan únicamente ANTES de la
 *   recogida. La mensajería solo la cambia la administración (o sale sola de la tabla al corregir el reparto).
 * - Todo cambio queda en el registro del pedido (_cvd_vales_audit) y como nota privada: quién, qué, cuándo.
 * Sin JavaScript obligatorio, HTML ligero (Android y datos lentos). Página: /vales/ con [casa_viva_vales].
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-cvd-vales-contacto.php'; // 10-dic-2026 (Ernesto, t109u): botones 📞/💬, desglose de dinero y «Copiar vale»
require_once __DIR__ . '/class-cvd-vales-atascados.php'; // 9-dic-2026 (t101s1108): pestaña «Atascados» (solo admin)

final class CVD_Vales {
	public const AUDIT = '_cvd_vales_audit';
	public const SLUG = 'vales';
	private const BEFORE_PICKUP = array( 'unassigned', 'offered', 'assigned', 'accepted', 'to_store' );
	private const ACTIVE = array( 'pending', 'on-hold', 'processing' );

	public static function register(): void {
		add_shortcode( 'casa_viva_vales', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_cvd_vales', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_cvd_vales', array( __CLASS__, 'guest' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ) );
		add_action( 'template_redirect', array( __CLASS__, 'guest_to_login' ), 3 ); // 9-dic-2026 (Ernesto, t102u): sin sesión → login y volver a /vales/
	}

	/** Sin sesión, /vales/ manda al login con redirect_to=/vales/ para volver aquí al entrar. */
	public static function guest_to_login(): void {
		if ( ! is_page( self::SLUG ) || is_user_logged_in() || is_preview() ) { return; }
		if ( 'GET' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) { return; }
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'vales: login' );
		$args = array();
		foreach ( array( 'f', 'm', 'q', 'pedido' ) as $k ) { // conserva la pestaña pedida (p. ej. ?f=atascados)
			if ( isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ) { $args[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); }
		}
		wp_safe_redirect( wp_login_url( self::url( $args ) ) );
		exit;
	}

	public static function url( array $args = array() ): string { return add_query_arg( $args, home_url( '/' . self::SLUG . '/' ) ); }

	public static function no_cache(): void {
		if ( ! is_page( self::SLUG ) ) { return; }
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'vales: datos privados' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
	}

	public static function guest(): void { wp_safe_redirect( wp_login_url( self::url() ) ); exit; }

	// ---------- permisos (siempre en el servidor) ----------
	public static function is_admin_user(): bool { return current_user_can( 'manage_woocommerce' ); }

	public static function is_gestora( ?WP_User $user = null ): bool {
		$user = $user ?: wp_get_current_user();
		return $user instanceof WP_User && $user->ID && in_array( 'cvd_gestora', (array) $user->roles, true );
	}

	public static function owner_id( WC_Order $order ): int { return absint( $order->get_meta( '_cvd_owner_user_id', true ) ); }

	public static function can_view( WC_Order $order ): bool {
		if ( self::is_admin_user() ) { return true; }
		$uid = get_current_user_id();
		return $uid && self::is_gestora() && self::owner_id( $order ) === $uid;
	}

	public static function before_pickup( WC_Order $order ): bool {
		$state = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : 'unassigned';
		$pickup = 'pickup' === $order->get_meta( '_cvd_fulfillment_type', true );
		return in_array( $order->get_status(), self::ACTIVE, true ) && ( $pickup || in_array( $state, self::BEFORE_PICKUP, true ) );
	}

	/** Puede corregir/cancelar: admin mientras el pedido siga abierto; gestora solo lo suyo y antes de la recogida. */
	public static function can_edit( WC_Order $order ): bool {
		if ( self::is_admin_user() ) { return in_array( $order->get_status(), self::ACTIVE, true ); }
		return self::can_view( $order ) && self::before_pickup( $order );
	}

	// ---------- datos ----------
	private static function gestora_name( WC_Order $order ): string {
		return 'gestora' === sanitize_key( (string) $order->get_meta( '_cvd_owner_type', true ) ) ? (string) $order->get_meta( '_cvd_owner_display_name', true ) : '';
	}

	private static function messenger_name( WC_Order $order ): string {
		$u = get_userdata( absint( $order->get_meta( '_cvd_messenger_user_id', true ) ) );
		return $u ? (string) $u->display_name : '';
	}

	private static function fee( WC_Order $order ): int { return absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) ); }

	/** Problemas que hay que mirar: sin tarifa (provisional), reparto desconocido, sin forma de pago, incidencia. */
	public static function problems( WC_Order $order ): array {
		$out = array();
		$delivery = 'delivery' === $order->get_meta( '_cvd_fulfillment_type', true );
		if ( $delivery && ! self::fee( $order ) && ! absint( $order->get_meta( '_cvd_joined_with', true ) ) ) {
			$prov = method_exists( 'CVD_Shipping_Rates', 'provisional_fee' ) ? CVD_Shipping_Rates::provisional_fee( $order ) : 0;
			$out[] = $prov ? 'Mensajería provisional ≈ ' . number_format_i18n( $prov ) . ' CUP' : 'Mensajería por confirmar';
		}
		if ( $delivery && 'unknown' === $order->get_meta( '_cvd_locality_check', true ) ) { $out[] = 'Reparto fuera de la lista'; }
		if ( $delivery && class_exists( 'CVD_Zona_Dudosa' ) ) { $dudosa = CVD_Zona_Dudosa::for_order( $order ); if ( $dudosa ) { $out[] = 'Zona dudosa: ' . $dudosa[0]['text']; } } // 11-dic (Pedri, #7411)
		if ( $delivery && class_exists( 'CVD_Zona_Dudosa' ) ) { $rep = CVD_Zona_Dudosa::open_report( $order ); if ( $rep ) { $out[] = 'Zona reportada por el mensajero: dice «' . $rep['real_zone'] . '» (cobrado «' . $rep['charged_zone'] . '»)'; } } // 11-dic: botón «Zona mal puesta»
		if ( '' === (string) $order->get_meta( '_cvd_payment_kind', true ) && in_array( $order->get_status(), self::ACTIVE, true ) ) { $out[] = 'Sin forma de pago'; }
		if ( class_exists( 'CVD_Delivery' ) && in_array( CVD_Delivery::status( $order ), array( 'incident', 'failed', 'returned' ), true ) ) { $out[] = 'Incidencia'; }
		return $out;
	}

	private static function havana( $date, string $format = 'd/m H:i' ): string {
		if ( ! $date ) { return ''; }
		try {
			$dt = $date instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface( $date ) : new DateTimeImmutable( (string) $date, new DateTimeZone( 'UTC' ) );
			return $dt->setTimezone( new DateTimeZone( 'America/Havana' ) )->format( $format );
		} catch ( Throwable $e ) { return ''; }
	}

	private static function today_havana(): string { return ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/Havana' ) ) )->format( 'Y-m-d' ); }

	/** Pedidos visibles para quien mira, con búsqueda y filtro. */
	public static function find( string $q, string $filter ): array {
		$args = array( 'limit' => 250, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order', 'status' => array( 'pending', 'on-hold', 'processing', 'completed', 'cancelled' ), 'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ) );
		if ( ! self::is_admin_user() ) { $args['meta_query'] = array( array( 'key' => '_cvd_owner_user_id', 'value' => (string) get_current_user_id() ) ); }
		$q = trim( $q );
		$number = ltrim( $q, '#' );
		if ( '' !== $number && ctype_digit( $number ) ) {
			$one = wc_get_order( absint( $number ) );
			return $one instanceof WC_Order && ! $one instanceof WC_Order_Refund && self::can_view( $one ) ? array( $one ) : array();
		}
		$orders = wc_get_orders( $args );
		$today = self::today_havana();
		$needle = self::fold( $q );
		$out = array();
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order || $o instanceof WC_Order_Refund || ! self::can_view( $o ) ) { continue; }
			if ( 'hoy' === $filter && self::havana( $o->get_date_created(), 'Y-m-d' ) !== $today && (string) $o->get_meta( '_cvd_delivery_date', true ) !== $today ) { continue; }
			if ( 'problema' === $filter && ( ! self::problems( $o ) || ! in_array( $o->get_status(), self::ACTIVE, true ) ) ) { continue; }
			if ( 'pendientes' === $filter && ( ! in_array( $o->get_status(), self::ACTIVE, true ) || in_array( CVD_Delivery::status( $o ), array( 'delivered', 'cash_returned', 'closed', 'cancelled' ), true ) ) ) { continue; }
			if ( '' !== $needle ) {
				$hay = self::fold( implode( ' ', array( $o->get_formatted_billing_full_name(), self::gestora_name( $o ), self::messenger_name( $o ), (string) $o->get_meta( '_cvd_locality', true ) ) ) );
				if ( false === strpos( $hay, $needle ) ) { continue; }
			}
			$out[] = $o;
			if ( count( $out ) >= 80 ) { break; }
		}
		return $out;
	}

	private static function fold( string $s ): string { return strtolower( trim( remove_accents( $s ) ) ); }

	// ---------- pantalla ----------
	public static function render(): string {
		if ( ! is_user_logged_in() ) {
			return self::wrap( '<section class="v-card"><h1>Vales</h1><p>Entra con tu cuenta de Casa Viva para ver tus vales.</p><p><a class="v-btn" href="' . esc_url( wp_login_url( self::url() ) ) . '">Iniciar sesión</a></p><p class="v-muted">Gestoras: si no tienes contraseña, escribe <b>mi acceso</b> al WhatsApp de Casa Viva y entra con el enlace.</p></section>' );
		}
		if ( ! self::is_admin_user() && ! self::is_gestora() ) {
			return self::wrap( '<section class="v-card"><h1>Acceso restringido</h1><p>Esta cuenta no tiene vales.</p></section>' );
		}
		$id = absint( $_GET['pedido'] ?? 0 );
		$msg = self::flash();
		if ( $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || ! self::can_view( $order ) ) {
				return self::wrap( $msg . '<section class="v-card"><p>Ese pedido no existe o no es tuyo.</p><p><a href="' . esc_url( self::url() ) . '">← Volver</a></p></section>' );
			}
			return self::wrap( $msg . self::detail( $order ) );
		}
		$q = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
		$filter = sanitize_key( $_GET['f'] ?? 'hoy' );
		if ( ! in_array( $filter, array( 'hoy', 'problema', 'pendientes', 'todos', 'atascados' ), true ) || ( 'atascados' === $filter && ! self::is_admin_user() ) ) { $filter = 'hoy'; }
		$orders = 'atascados' === $filter ? array() : self::find( $q, $filter );
		$html = '<header class="v-head"><h1>Vales</h1><span>' . ( self::is_admin_user() ? 'Administración · todos los pedidos' : 'Tus pedidos' ) . '</span></header>';
		$html .= '<form class="v-search" method="get" action="' . esc_url( self::url() ) . '"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Nº de pedido, cliente, gestora o mensajero" inputmode="search"><input type="hidden" name="f" value="' . esc_attr( $filter ) . '"><button type="submit">Buscar</button></form>';
		$html .= '<nav class="v-tabs">';
		$tabs = array( 'hoy' => 'Hoy', 'problema' => '⚠️ Con problema', 'pendientes' => 'Pendientes', 'todos' => 'Todos (30 días)' );
		if ( self::is_admin_user() ) { $tabs = array( 'atascados' => '🚨 Atascados' ) + $tabs; }
		foreach ( $tabs as $k => $label ) {
			$badge = 'atascados' === $k ? '<span class="v-badge">' . (int) CVD_Vales_Atascados::counts()['total'] . '</span>' : '';
			$html .= '<a class="' . ( $k === $filter ? 'on' : '' ) . '" href="' . esc_url( self::url( array_filter( array( 'f' => $k, 'q' => 'atascados' === $k ? '' : $q ) ) ) ) . '">' . esc_html( $label ) . $badge . '</a>';
		}
		$html .= '</nav>';
		if ( 'atascados' === $filter ) { return self::wrap( $msg . $html . CVD_Vales_Atascados::tab( sanitize_key( $_GET['m'] ?? '' ) ) ); }
		if ( ! $orders ) { $html .= '<p class="v-muted">No hay vales con ese filtro.</p>'; }
		foreach ( $orders as $o ) { $html .= self::row( $o ); }
		return self::wrap( $msg . $html );
	}

	private static function flash(): string {
		if ( ! empty( $_GET['ok'] ) ) { return '<p class="v-ok">✅ Guardado. Queda en el registro del pedido.</p>'; }
		$err = sanitize_key( $_GET['err'] ?? '' );
		$text = array( 'permiso' => 'No tienes permiso para cambiar este pedido (o ya se recogió).', 'motivo' => 'Escribe el motivo de la cancelación.', 'mensajero' => 'No se pudo cambiar el mensajero (¿ya recogió?).', 'cancelar' => 'No se pudo cancelar el pedido.', 'nada' => 'No había nada que cambiar.', 'atascado' => 'No se pudo hacer esa acción (el pedido cambió de estado o falta un dato). Revísalo a mano.' )[ $err ] ?? '';
		return '' !== $text ? '<p class="v-err">⚠️ ' . esc_html( $text ) . '</p>' : '';
	}

	private static function money_line( WC_Order $o ): string {
		$fee = self::fee( $o );
		$usd = wc_format_decimal( $o->get_total(), 2 ) . ' USD';
		if ( 'pickup' === $o->get_meta( '_cvd_fulfillment_type', true ) ) { return $usd . ' · recogida en tienda'; }
		if ( $fee ) { return $usd . ' + ' . number_format_i18n( $fee ) . ' CUP'; }
		$prov = method_exists( 'CVD_Shipping_Rates', 'provisional_fee' ) ? CVD_Shipping_Rates::provisional_fee( $o ) : 0;
		return $usd . ' + ' . ( $prov ? '≈ ' . number_format_i18n( $prov ) . ' CUP provisional' : 'mensajería por confirmar' );
	}

	private static function row( WC_Order $o ): string { return self::row_html( $o ); }

	/** Fila de la lista; $extra = chips de «Atascados». */
	public static function row_html( WC_Order $o, string $extra = '' ): string {
		$state = CVD_Delivery::status( $o );
		$problems = in_array( $o->get_status(), self::ACTIVE, true ) ? self::problems( $o ) : array();
		$g = self::gestora_name( $o ); $m = self::messenger_name( $o );
		$label = 'cancelled' === $o->get_status() ? 'Cancelado' : ( 'pickup' === $o->get_meta( '_cvd_fulfillment_type', true ) ? 'Recogida' : CVD_Delivery::label( $state ) );
		// 10-dic-2026 (t109u): la fila ya no es un solo enlace: así caben los botones 📞/💬 sin anidar enlaces.
		$html = '<div class="v-row' . ( $problems ? ' warn' : '' ) . '"><a class="v-open" href="' . esc_url( self::url( array( 'pedido' => $o->get_id() ) ) ) . '">';
		$html .= '<div class="v-top"><b>#' . esc_html( $o->get_order_number() ) . '</b><span class="v-pill">' . esc_html( $label ) . '</span><small>' . esc_html( self::havana( $o->get_date_created() ) ) . '</small></div>';
		$html .= '<div>' . esc_html( trim( $o->get_billing_first_name() ) ?: 'Cliente' ) . ' · ' . esc_html( (string) $o->get_meta( '_cvd_locality', true ) ?: '—' ) . '</div>';
		$html .= '<div class="v-muted">👩‍💼 ' . esc_html( $g ?: '—' ) . ' · 🛵 ' . esc_html( $m ?: 'sin mensajero' ) . '</div>';
		$html .= '<div>💵 ' . esc_html( self::money_line( $o ) ) . '</div>';
		$html .= CVD_Vales_Contacto::money_html( $o, true );
		if ( $problems ) { $html .= '<div class="v-warn">⚠️ ' . esc_html( implode( ' · ', $problems ) ) . '</div>'; }
		return $html . $extra . '</a>' . CVD_Vales_Contacto::quick_html( $o ) . '</div>';
	}

	private static function field( string $label, string $input ): string { return '<label class="v-f"><span>' . esc_html( $label ) . '</span>' . $input . '</label>'; }

	private static function form_open( WC_Order $o, string $op ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cvd_vales"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="order_id" value="' . esc_attr( (string) $o->get_id() ) . '">' . wp_nonce_field( 'cvd_vales_' . $op . '_' . $o->get_id(), '_cvdv', true, false );
	}

	private static function detail( WC_Order $o ): string {
		$state = CVD_Delivery::status( $o );
		$g = self::gestora_name( $o ); $m = self::messenger_name( $o );
		$payment = class_exists( 'CVD_Cuban_Checkout' ) ? CVD_Cuban_Checkout::order_payment( $o ) : null;
		$change = $o->get_meta( '_cvd_change_required', true );
		$change_line = is_array( $change ) && $change ? ( $change[0]['amount'] ?? '' ) . ' ' . ( $change[0]['currency'] ?? '' ) : '';
		$address = $o->get_shipping_address_1() ?: $o->get_billing_address_1();
		$phone = preg_replace( '/\D+/', '', (string) $o->get_billing_phone() );
		$html = '<p><a href="' . esc_url( self::url() ) . '">← Todos los vales</a></p>';
		$html .= '<section class="v-card"><div class="v-top"><h1>Vale #' . esc_html( $o->get_order_number() ) . '</h1><span class="v-pill">' . esc_html( 'cancelled' === $o->get_status() ? 'Cancelado' : CVD_Delivery::label( $state ) ) . '</span></div>';
		$problems = in_array( $o->get_status(), self::ACTIVE, true ) ? self::problems( $o ) : array();
		if ( $problems ) { $html .= '<p class="v-warn">⚠️ ' . esc_html( implode( ' · ', $problems ) ) . '</p>'; }
		$lines = array(
			'👩‍💼 Gestora' => $g ?: '—',
			'🛵 Mensajero' => $m ?: 'sin mensajero',
			'📅 Entrega' => trim( (string) $o->get_meta( '_cvd_delivery_date', true ) . ' ' . (string) $o->get_meta( '_cvd_delivery_window', true ) ) ?: 'lo antes posible',
			'👤 Cliente' => trim( $o->get_formatted_billing_full_name() ),
			'📍 Dirección' => trim( $address . ' · ' . (string) $o->get_meta( '_cvd_locality', true ) . ', ' . $o->get_billing_city(), ' ·,' ),
			'💵 Cobrar' => self::money_line( $o ),
			'💳 Pago' => $payment ? $payment['text'] : 'por confirmar',
			'💱 Vuelto' => '' !== trim( $change_line ) ? $change_line : '—',
			'📝 Nota' => wp_strip_all_tags( (string) $o->get_customer_note() ) ?: '—',
		);
		$html .= '<dl class="v-dl">';
		foreach ( $lines as $k => $v ) { $html .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>'; }
		if ( '' !== $phone ) { $html .= '<dt>📞 Teléfono</dt><dd><a href="tel:+' . esc_attr( 8 === strlen( $phone ) ? '53' . $phone : $phone ) . '">llamar al cliente</a></dd>'; }
		$html .= '</dl>' . CVD_Vales_Contacto::contacts_html( $o ) . CVD_Vales_Contacto::money_html( $o ) . '<ul class="v-items">';
		foreach ( $o->get_items() as $item ) { $html .= '<li>' . esc_html( $item->get_quantity() . '× ' . $item->get_name() . ' — ' . wc_format_decimal( $item->get_total(), 2 ) . ' USD' ) . '</li>'; }
		$html .= '</ul>' . CVD_Vales_Contacto::copy_button( $o ) . '</section>';
		$html .= CVD_Vales_Atascados::detail_card( $o );

		if ( self::can_edit( $o ) ) {
			$kinds = class_exists( 'CVD_Cuban_Checkout' ) ? CVD_Cuban_Checkout::PAYMENT_KINDS : array();
			$cur_kind = (string) $o->get_meta( '_cvd_payment_kind', true );
			$opts = '<option value="">Por confirmar</option>';
			foreach ( $kinds as $k => $def ) { $opts .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur_kind, $k, false ) . '>' . esc_html( $def['label'] ) . '</option>'; }
			$cc = is_array( $change ) && $change ? strtoupper( (string) ( $change[0]['currency'] ?? 'USD' ) ) : 'USD';
			$html .= '<details class="v-card" id="corregir" open><summary>✏️ Corregir el vale</summary>' . self::form_open( $o, 'save' );
			if ( self::is_admin_user() ) { $html .= self::field( 'Mensajería (CUP)', '<input name="fee" type="number" inputmode="numeric" min="0" step="50" value="' . esc_attr( (string) self::fee( $o ) ) . '">' ); }
			$html .= self::field( 'Forma de pago', '<select name="payment_kind">' . $opts . '</select>' );
			$html .= self::field( 'Vuelto que lleva el mensajero', '<span class="v-two"><input name="change_amount" type="number" inputmode="decimal" min="0" step="0.01" value="' . esc_attr( is_array( $change ) && $change ? (string) ( $change[0]['amount'] ?? '' ) : '' ) . '" placeholder="0"><select name="change_currency"><option' . selected( $cc, 'USD', false ) . '>USD</option><option' . selected( $cc, 'CUP', false ) . '>CUP</option><option' . selected( $cc, 'EUR', false ) . '>EUR</option></select></span>' );
			$html .= self::field( 'Dirección', '<input name="address" maxlength="200" value="' . esc_attr( $address ) . '">' );
			$html .= self::field( 'Reparto', '<input name="locality" maxlength="80" value="' . esc_attr( (string) $o->get_meta( '_cvd_locality', true ) ) . '">' );
			$html .= self::field( 'Nota para el mensajero', '<textarea name="note" rows="2" maxlength="400">' . esc_textarea( wp_strip_all_tags( (string) $o->get_customer_note() ) ) . '</textarea>' );
			$html .= '<p class="v-muted">Si el vale ya lo tiene un mensajero, avísale del cambio.' . ( self::is_admin_user() ? '' : ' La mensajería la pone la tabla del reparto o la tienda.' ) . '</p><button class="v-btn" type="submit">Guardar cambios</button></form></details>';
			if ( self::is_admin_user() && 'delivery' === $o->get_meta( '_cvd_fulfillment_type', true ) && self::before_pickup( $o ) ) {
				$sel = '<select name="messenger_id" required><option value="">Elige mensajero…</option>';
				foreach ( CVD_Delivery::approved_messengers() as $u ) { $sel .= '<option value="' . esc_attr( (string) $u->ID ) . '"' . selected( absint( $o->get_meta( '_cvd_messenger_user_id', true ) ), $u->ID, false ) . '>' . esc_html( $u->display_name ) . '</option>'; }
				$html .= '<details class="v-card"><summary>🔁 Cambiar mensajero</summary>' . self::form_open( $o, 'reassign' ) . self::field( 'Nuevo mensajero', $sel . '</select>' ) . '<p class="v-muted">Le llega el vale por privado (no sale al grupo). Al anterior avísale tú.</p><button class="v-btn" type="submit">Cambiar</button></form></details>';
			}
			$html .= '<details class="v-card" id="cancelar"><summary>🛑 Cancelar el pedido</summary>' . self::form_open( $o, 'cancel' ) . self::field( 'Motivo (obligatorio)', '<input name="reason" required minlength="3" maxlength="200">' ) . '<button class="v-btn danger" type="submit">Cancelar pedido</button></form></details>';
		} elseif ( ! self::is_admin_user() ) {
			$html .= '<p class="v-muted">Este vale ya no se puede cambiar desde aquí (ya se recogió o está cerrado). Escríbele a la tienda.</p>';
		}

		$audit = $o->get_meta( self::AUDIT, true );
		$html .= '<details class="v-card"><summary>🧾 Registro de cambios</summary>';
		if ( ! is_array( $audit ) || ! $audit ) { $html .= '<p class="v-muted">Sin cambios desde /vales/.</p>'; }
		foreach ( array_reverse( is_array( $audit ) ? $audit : array() ) as $a ) {
			$what = array();
			foreach ( (array) ( $a['changes'] ?? array() ) as $f => $pair ) { $what[] = $f . ': «' . ( $pair[0] ?? '' ) . '» → «' . ( $pair[1] ?? '' ) . '»'; }
			$html .= '<p><b>' . esc_html( self::havana( $a['at'] ?? '' ) ) . '</b> · ' . esc_html( (string) ( $a['user'] ?? '' ) ) . ' (' . esc_html( (string) ( $a['role'] ?? '' ) ) . ') · ' . esc_html( (string) ( $a['action'] ?? '' ) ) . ( $what ? '<br>' . esc_html( implode( ' · ', $what ) ) : '' ) . ( ! empty( $a['reason'] ) ? '<br>Motivo: ' . esc_html( (string) $a['reason'] ) : '' ) . '</p>';
		}
		return $html . '</details>';
	}

	// ---------- acciones ----------
	public static function handle(): void {
		$id = absint( $_POST['order_id'] ?? 0 );
		$op = sanitize_key( $_POST['op'] ?? '' );
		if ( ! is_user_logged_in() ) { self::guest(); }
		check_admin_referer( 'cvd_vales_' . $op . '_' . $id, '_cvdv' );
		$order = wc_get_order( $id );
		$back = static function ( array $args ) use ( $id ): void { wp_safe_redirect( self::url( array( 'pedido' => $id ) + $args ) ); exit; };
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || ! self::can_edit( $order ) ) { $back( array( 'err' => 'permiso' ) ); }
		$stuck = CVD_Vales_Atascados::handle( $order, $op, wp_unslash( $_POST ) );
		if ( null !== $stuck ) {
			if ( ! $stuck[0] ) { $back( array( 'err' => 'permiso' === $stuck[1] ? 'permiso' : 'atascado' ) ); }
			self::audit( wc_get_order( $id ), $stuck[1], $stuck[2], $stuck[3] );
			$back( array( 'ok' => 1 ) );
		}
		if ( 'reassign' === $op ) {
			if ( ! self::is_admin_user() ) { $back( array( 'err' => 'permiso' ) ); }
			$before = self::messenger_name( $order );
			$mid = absint( $_POST['messenger_id'] ?? 0 );
			if ( ! $mid || ! CVD_Delivery::reassign_from_vales( $order, $mid ) ) { $back( array( 'err' => 'mensajero' ) ); }
			$after = get_userdata( $mid );
			self::audit( wc_get_order( $id ), 'cambiar mensajero', array( 'mensajero' => array( $before, $after ? $after->display_name : '' ) ) );
			$back( array( 'ok' => 1 ) );
		}
		if ( 'cancel' === $op ) {
			$reason = sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) );
			if ( mb_strlen( $reason ) < 3 ) { $back( array( 'err' => 'motivo' ) ); }
			$prev = $order->get_status();
			try { $order->update_status( 'cancelled', 'Cancelado desde /vales/ por ' . wp_get_current_user()->display_name . ': ' . $reason ); } catch ( Throwable $e ) { $back( array( 'err' => 'cancelar' ) ); }
			$fresh = wc_get_order( $id );
			if ( ! $fresh || 'cancelled' !== $fresh->get_status() ) { $back( array( 'err' => 'cancelar' ) ); }
			self::audit( $fresh, 'cancelar', array( 'estado' => array( $prev, 'cancelled' ) ), $reason );
			$back( array( 'ok' => 1 ) );
		}
		if ( 'save' !== $op ) { $back( array( 'err' => 'nada' ) ); }
		$changes = self::apply_edits( $order, wp_unslash( $_POST ), self::is_admin_user() );
		if ( ! $changes ) { $back( array( 'err' => 'nada' ) ); }
		$order->save();
		self::audit( wc_get_order( $id ), 'corregir', $changes );
		$back( array( 'ok' => 1 ) );
	}

	/** Aplica los campos del formulario (sin guardar) y devuelve los cambios [campo => [antes, después]]. */
	public static function apply_edits( WC_Order $order, array $in, bool $admin ): array {
		$changes = array();
		$set = static function ( string $label, $old, $new, callable $write ) use ( &$changes ): void {
			if ( (string) $old === (string) $new ) { return; }
			$write( $new );
			$changes[ $label ] = array( (string) $old, (string) $new );
		};
		$fee_given = false;
		if ( $admin && isset( $in['fee'] ) && '' !== trim( (string) $in['fee'] ) ) {
			$fee = absint( $in['fee'] );
			$old = absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
			if ( $fee !== $old ) {
				$fee_given = true;
				$set( 'mensajería', $old, $fee, static function ( $v ) use ( $order ): void { self::write_fee( $order, (int) $v, 'manual' ); } );
			}
		}
		if ( isset( $in['payment_kind'] ) ) {
			$kind = sanitize_key( (string) $in['payment_kind'] );
			$kinds = class_exists( 'CVD_Cuban_Checkout' ) ? CVD_Cuban_Checkout::PAYMENT_KINDS : array();
			if ( '' === $kind || isset( $kinds[ $kind ] ) ) {
				$set( 'forma de pago', (string) $order->get_meta( '_cvd_payment_kind', true ), $kind, static function ( $v ) use ( $order, $kinds ): void {
					$order->update_meta_data( '_cvd_payment_kind', $v );
					$order->update_meta_data( '_billing_cvd_payment_kind', $v );
					$order->delete_meta_data( '_cvd_payment_amount' );
					$order->delete_meta_data( '_cvd_payment_usd' );
					if ( '' !== $v ) {
						$order->update_meta_data( '_cvd_payment_currency', $kinds[ $v ]['currency'] );
						if ( 'USD' === $kinds[ $v ]['currency'] && '' === $kinds[ $v ]['rate'] ) { $order->update_meta_data( '_cvd_payment_factor', 1 ); }
						elseif ( 'cash_cup' === $v && (float) $order->get_meta( '_cvd_cup_rate', true ) > 0 ) { $order->update_meta_data( '_cvd_payment_factor', (float) $order->get_meta( '_cvd_cup_rate', true ) ); }
					}
				} );
			}
		}
		if ( isset( $in['change_amount'] ) ) {
			$amount = round( max( 0, (float) str_replace( ',', '.', (string) $in['change_amount'] ) ), 2 );
			$currency = in_array( strtoupper( (string) ( $in['change_currency'] ?? 'USD' ) ), array( 'USD', 'CUP', 'EUR' ), true ) ? strtoupper( (string) $in['change_currency'] ) : 'USD';
			$cur = $order->get_meta( '_cvd_change_required', true );
			$old = is_array( $cur ) && $cur ? trim( ( $cur[0]['amount'] ?? '' ) . ' ' . ( $cur[0]['currency'] ?? '' ) ) : '';
			$new = $amount > 0 ? trim( wc_format_decimal( $amount, 2, true ) . ' ' . $currency ) : '';
			$set( 'vuelto', $old, $new, static function () use ( $order, $amount, $currency ): void { $order->update_meta_data( '_cvd_change_required', $amount > 0 ? array( array( 'amount' => $amount, 'currency' => $currency ) ) : array() ); } );
		}
		if ( isset( $in['address'] ) ) {
			$addr = sanitize_text_field( (string) $in['address'] );
			$old = $order->get_shipping_address_1() ?: $order->get_billing_address_1();
			if ( '' !== $addr ) {
				$set( 'dirección', $old, $addr, static function ( $v ) use ( $order ): void { $order->set_billing_address_1( $v ); if ( $order->get_shipping_address_1() ) { $order->set_shipping_address_1( $v ); } } );
			}
		}
		if ( isset( $in['locality'] ) ) {
			$loc = sanitize_text_field( (string) $in['locality'] );
			$old = (string) $order->get_meta( '_cvd_locality', true );
			if ( '' !== $loc && $loc !== $old ) {
				$quote = class_exists( 'CVD_Shipping_Rates' ) ? CVD_Shipping_Rates::quote( $order->get_billing_city(), $loc, CVD_Shipping_Rates::order_size_counts( $order ) ) : array(); // nb305: con tamaños
				$official = 'zone' === ( $quote['status'] ?? '' ) ? (string) $quote['label'] : $loc;
				$set( 'reparto', $old, $official, static function ( $v ) use ( $order, $quote ): void {
					$order->update_meta_data( '_cvd_locality', $v );
					$order->update_meta_data( '_billing_cvd_locality', $v );
					$order->update_meta_data( '_cvd_locality_check', 'zone' === ( $quote['status'] ?? '' ) ? 'fixed' : 'unknown' );
					if ( class_exists( 'CVD_Zona_Dudosa' ) ) { CVD_Zona_Dudosa::close_report( $order, 'panel /vales/', true, 'se corrigió el reparto' ); } // 11-dic: corregir el reparto cierra el reporte del mensajero como confirmado
				} );
				// La tarifa sale sola de la tabla del reparto corregido (si la administración no puso una a mano).
				if ( ! $fee_given && 'zone' === ( $quote['status'] ?? '' ) && absint( $quote['fee'] ?? 0 ) && 'delivery' === $order->get_meta( '_cvd_fulfillment_type', true ) ) {
					$old_fee = absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
					$set( 'mensajería', $old_fee, absint( $quote['fee'] ), static function ( $v ) use ( $order, $quote ): void { self::write_fee( $order, (int) $v, 'zone' ); self::write_breakdown( $order, $quote ); } );
				}
			}
		}
		if ( isset( $in['note'] ) ) {
			$note = sanitize_textarea_field( (string) $in['note'] );
			$set( 'nota', wp_strip_all_tags( (string) $order->get_customer_note() ), $note, static function ( $v ) use ( $order ): void { $order->set_customer_note( $v ); } );
		}
		return $changes;
	}

	/** nb305: desglose de la tarifa dinámica tras corregir el reparto. */
	private static function write_breakdown( WC_Order $order, array $quote ): void {
		$fee = absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
		$order->update_meta_data( '_cvd_shipping_base_fee_cup', absint( $quote['base_fee'] ?? $fee ) );
		$order->update_meta_data( '_cvd_shipping_surcharge_cup', absint( $quote['surcharge'] ?? 0 ) );
		$order->update_meta_data( '_cvd_shipping_breakdown', sanitize_text_field( (string) ( $quote['breakdown'] ?? '' ) ) );
		if ( isset( $quote['counts'] ) ) { $order->update_meta_data( '_cvd_shipping_counts', wp_json_encode( $quote['counts'] ) ); }
		$order->update_meta_data( '_cvd_shipping_rate_version', CVD_Shipping_Rates::VERSION );
	}

	private static function write_fee( WC_Order $order, int $fee, string $status ): void {
		$order->update_meta_data( '_cvd_shipping_fee_cup', $fee );
		$order->update_meta_data( '_cvd_shipping_courier_amount_cup', number_format( max( 0, $fee - (float) $order->get_meta( '_cvd_shipping_platform_amount_cup', true ) ), 2, '.', '' ) );
		if ( class_exists( 'CVD_Delivery' ) ) { CVD_Delivery::apply_palla_cut( $order, (float) $fee ); } // tarifas-1612
		$order->update_meta_data( '_cvd_shipping_rate_status', $fee ? $status : 'pending' );
	}

	/** Registro: quién, qué y cuándo (meta del pedido, últimas 100) + nota privada en WooCommerce. */
	public static function audit( $order, string $action, array $changes, string $reason = '' ): void {
		if ( ! $order instanceof WC_Order ) { return; }
		$user = wp_get_current_user();
		$log = $order->get_meta( self::AUDIT, true );
		$log = is_array( $log ) ? $log : array();
		$log[] = array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'user_id' => $user->ID, 'user' => $user->display_name, 'role' => self::is_admin_user() ? 'admin' : 'gestora', 'action' => $action, 'changes' => $changes, 'reason' => $reason );
		$order->update_meta_data( self::AUDIT, array_slice( $log, -100 ) );
		$what = array();
		foreach ( $changes as $f => $pair ) { $what[] = $f . ': «' . $pair[0] . '» → «' . $pair[1] . '»'; }
		$order->add_order_note( '/vales/ · ' . $user->display_name . ' · ' . $action . ( $what ? ': ' . implode( '; ', $what ) : '' ) . ( '' !== $reason ? ' · motivo: ' . $reason : '' ) );
		$order->save();
	}

	private static function wrap( string $inner ): string {
		$css = '.cvd-vales{max-width:640px;margin:0 auto;padding:8px;font:16px/1.4 system-ui,sans-serif;color:#2b2118}.cvd-vales a{color:#7a4b12}.v-head h1{margin:0;font-size:24px}.v-head span,.v-muted{color:#7d7064;font-size:14px}.v-search{display:flex;gap:6px;margin:10px 0}.v-search input{flex:1;min-width:0;padding:10px;font-size:16px;border:1px solid #d9cbb5;border-radius:10px}.v-search button,.v-btn{padding:10px 14px;border:0;border-radius:10px;background:#7a4b12;color:#fff;font-size:16px;text-decoration:none;display:inline-block}.v-btn.danger{background:#a32020}.v-tabs{display:flex;gap:6px;overflow-x:auto;margin:6px 0 10px}.v-tabs a{white-space:nowrap;padding:6px 10px;border-radius:999px;border:1px solid #d9cbb5;text-decoration:none;font-size:14px}.v-tabs a.on{background:#7a4b12;color:#fff;border-color:#7a4b12}.v-row,.v-card{display:block;background:#fbf7ef;border:1px solid #e3d8c4;border-radius:12px;padding:10px 12px;margin:0 0 8px;text-decoration:none;color:inherit}.v-row.warn{border-left:5px solid #d08a00}.v-top{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.v-top h1{font-size:20px;margin:0}.v-top small{margin-left:auto;color:#7d7064}.v-pill{font-size:12px;background:#efe3cf;border-radius:999px;padding:2px 8px}.v-warn{color:#8a5a00;font-weight:600}.v-ok{background:#e7f6e7;padding:8px;border-radius:8px}.v-err{background:#fdeaea;padding:8px;border-radius:8px}.v-dl{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;margin:8px 0}.v-dl dt{color:#7d7064}.v-dl dd{margin:0}.v-items{padding-left:18px;margin:4px 0}.v-f{display:block;margin:8px 0}.v-f span{display:block;font-size:14px;color:#7d7064}.v-f input,.v-f select,.v-f textarea{width:100%;box-sizing:border-box;padding:10px;font-size:16px;border:1px solid #d9cbb5;border-radius:10px;background:#fff}.v-two{display:flex;gap:6px}.v-two input{flex:2}.v-two select{flex:1}summary{font-weight:600;cursor:pointer;padding:4px 0}';
		$css .= '.v-row{padding:0}.v-row .v-open{display:block;padding:10px 12px 6px;color:inherit;text-decoration:none}.v-row .v-quick{padding:0 12px 10px;margin-top:0}' . CVD_Vales_Contacto::css();
		$css .= CVD_Vales_Atascados::css();
		return '<style>' . $css . '</style><div class="cvd-vales">' . $inner . '</div>' . CVD_Vales_Contacto::script();
	}
}
