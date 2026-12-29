<?php

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-cvd-gestora-order-actions.php'; // 27-dic-2026: Editar / Cancelar pedido desde la tarjeta

/**
 * Área de Gestoras v2 · Sistema de Diseño Casa Viva v2 (estilo Grok / ChatGPT).
 * 9 vistas reales con datos reales + Login limpio + PWA + Web Push.
 * 100% encapsulado bajo body.cvga-body (no afecta la web pública casaviva.company).
 */
final class CVD_Gestora_App {
	private const OPTION    = 'cvd_gestora_app';
	private const TOP_CACHE = 'cvd_gestora_top_products';

	public static function register(): void {
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 40 );
		add_filter( 'document_title_parts', array( __CLASS__, 'title' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_ajax_cvd_save_gestora_bulk_margin', array( __CLASS__, 'ajax_bulk_margin' ) );
		// 3.16.1: login fallido desde /area-gestoras/ vuelve a la tarjeta de Casa Viva con el aviso.
		add_action( 'wp_login_failed', array( __CLASS__, 'login_failed_redirect' ), 20, 2 );
		add_filter( 'login_redirect', array( __CLASS__, 'empty_login_redirect' ), 5, 3 );
		add_action( 'woocommerce_order_status_changed', static function (): void { delete_transient( self::TOP_CACHE ); } );
		if ( class_exists( 'CVD_Gestora_Order_Actions' ) ) { CVD_Gestora_Order_Actions::register(); } // 27-dic-2026 (Ernesto): Editar / Cancelar pedido
	}

	public static function enabled_for( WP_User $user ): bool {
		if ( $user->exists() && user_can( $user, 'manage_options' ) ) {
			return true;
		}
		if ( ! $user->exists() || 'gestora' !== CVD_Registration::program_type( $user ) || ! CVD_Registration::is_approved_gestora( $user ) ) {
			return false;
		}
		return 'all' === get_option( self::OPTION, 'test' ) || '1' === (string) get_user_meta( $user->ID, '_cvd_test_account', true );
	}

	private static function is_login_screen(): bool {
		return is_page( 'area-gestoras' ) && ! is_user_logged_in();
	}

	private static function active(): bool {
		return is_page( 'area-gestoras' ) && is_user_logged_in() && self::enabled_for( wp_get_current_user() );
	}

	public static function template( string $template ): string {
		if ( ! self::active() && ! self::is_login_screen() ) {
			return $template;
		}
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'Casa Viva: Area de Gestoras' );
		return CVD_DIR . 'templates/gestora-app.php';
	}

	public static function title( array $parts ): array {
		if ( self::active() || self::is_login_screen() ) {
			$parts['title'] = 'Área de Gestoras · Casa Viva';
		}
		return $parts;
	}

	public static function body_class( array $classes ): array {
		if ( self::active() || self::is_login_screen() ) {
			$classes[] = 'cvga-body';
		}
		return $classes;
	}

	public static function assets(): void {
		if ( ! self::active() && ! self::is_login_screen() ) {
			return;
		}
		$css_v   = CVD_VERSION . '.' . (int) @filemtime( CVD_DIR . 'assets/gestora-app-v2.css' );
		$js_v    = CVD_VERSION . '.' . (int) @filemtime( CVD_DIR . 'assets/gestora-app-v2.js' );
		$js_deps = array();
		if ( self::active() ) {
			wp_enqueue_script( 'cvd-qr-code', CVD_URL . 'assets/qr-code.js', array(), CVD_VERSION, true );
			$js_deps[] = 'cvd-qr-code';
		}
		wp_enqueue_style( 'cvd-gestora-app-v2', CVD_URL . 'assets/gestora-app-v2.css', array(), $css_v );
		wp_enqueue_script( 'cvd-gestora-app-v2', CVD_URL . 'assets/gestora-app-v2.js', $js_deps, $js_v, true );

		if ( self::active() ) {
			wp_enqueue_script( 'cvd-gestora-confianza', CVD_URL . 'assets/gestora-confianza.js', array( 'cvd-gestora-app-v2' ), CVD_VERSION, true );
			if ( class_exists( 'CVD_Gestora_Pedidos' ) ) {
				wp_add_inline_script( 'cvd-gestora-app-v2', 'window.cvgaPedidos=' . wp_json_encode( array(
					'base'  => esc_url_raw( rest_url( 'casa-viva/v1/gestora/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				) ) . ';', 'before' );
			}
			if ( class_exists( 'CVD_Gestora_Inventario' ) && CVD_Gestora_Inventario::can_access() ) {
				$inv_css_v = CVD_VERSION . '.' . (int) @filemtime( CVD_DIR . 'assets/gestora-inventario.css' );
				$inv_js_v  = CVD_VERSION . '.' . (int) @filemtime( CVD_DIR . 'assets/gestora-inventario.js' );
				wp_enqueue_style( 'cvd-gestora-inventario', CVD_URL . 'assets/gestora-inventario.css', array( 'cvd-gestora-app-v2' ), $inv_css_v );
				wp_enqueue_script( 'cvd-gestora-inventario', CVD_URL . 'assets/gestora-inventario.js', array( 'cvd-gestora-app-v2' ), $inv_js_v, true );
				wp_add_inline_script( 'cvd-gestora-inventario', 'window.cvgaInventario=' . wp_json_encode( array(
					'base'  => esc_url_raw( rest_url( 'casa-viva/v1/inventario/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				) ) . ';', 'before' );
			}
		}
	}

	/** AJAX: aplicar margen general (+$0, +$2, +$5, +$10) a los productos de catálogo de la gestora. */
	public static function ajax_bulk_margin(): void {
		check_ajax_referer( 'cvd_portal_price', 'nonce' );
		$user = wp_get_current_user();
		if ( ! $user->exists() || ! CVD_Registration::is_approved_gestora( $user ) ) {
			wp_send_json_error( array( 'message' => 'Sin permiso o sesión vencida.' ), 403 );
		}
		$delta = max( 0.0, min( 500.0, (float) ( $_POST['delta'] ?? 0 ) ) );
		$ids = wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 80, 'return' => 'ids' ) );
		$posted = array();
		foreach ( $ids as $pid ) {
			$prod = wc_get_product( $pid );
			if ( ! $prod instanceof WC_Product ) { continue; }
			$base = (float) ( $prod->get_sale_price( 'edit' ) ?: $prod->get_regular_price( 'edit' ) ?: $prod->get_price( 'edit' ) );
			if ( $base <= 0 ) { continue; }
			$posted[ $pid ] = $delta <= 0 ? '' : number_format( $base + $delta, 2, '.', '' );
		}
		if ( class_exists( 'CVD_Gestora_Store' ) && $posted ) {
			CVD_Gestora_Store::save_prices( $user->ID, $posted );
		}
		wp_send_json_success( array(
			'message' => $delta <= 0 ? 'Precios restaurados al precio base.' : 'Margen de +$' . number_format( $delta, 2, ',', '.' ) . ' USD aplicado.',
		) );
	}

	// =========================================================================
	// Render principal
	// =========================================================================
	public static function render(): string {
		if ( ! is_user_logged_in() ) {
			return self::render_login( self::login_error_from_query() );
		}
		$user = wp_get_current_user();
		if ( ! self::enabled_for( $user ) ) {
			return self::render_login( 'Tu cuenta no tiene acceso al Área de Gestoras.' );
		}

		// Procesar acciones de retiros antes de leer cifras
		$payout_html = class_exists( 'CVD_Payouts' ) ? CVD_Payouts::render_gestora( $user ) : '';

		$orders = wc_get_orders( array(
			'limit'      => 150,
			'type'       => 'shop_order',
			'orderby'    => 'date',
			'order'      => 'DESC',
			'meta_key'   => '_cvd_owner_user_id',
			'meta_value' => $user->ID,
		) );

		$rate = class_exists( 'CVD_Payouts' ) ? CVD_Payouts::today_rate() : 0.0;
		$avail_lines = class_exists( 'CVD_Payouts' ) ? CVD_Payouts::available_lines( $user->ID ) : array();
		$avail_usd   = round( array_sum( array_column( $avail_lines, 'usd' ) ), 2 );
		// 27-dic-2026 (Ernesto): suma de cada pedido con la tasa de pago de SU día de venta (no USD × tasa de hoy) + tasa media ponderada.
		$avail_cup   = round( array_sum( array_column( $avail_lines, 'cup' ) ), 2 );
		$avail_avg   = ( $avail_usd > 0 && $avail_cup > 0 ) ? (int) round( $avail_cup / $avail_usd ) : 0;

		// Por entregar (pending) y Cobrado este mes (paid)
		$pending_usd = 0.0;
		$paid_month_usd = 0.0;
		$month_start = strtotime( wp_date( 'Y-m-01 00:00:00' ) );
		$clean_orders = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) { continue; }
			if ( in_array( $order->get_status(), array( 'trash', 'auto-draft' ), true ) ) { continue; }
			if ( class_exists( 'CVD_Delivery' ) && CVD_Delivery::is_test_order( $order ) ) { continue; }
			$clean_orders[] = $order;
			if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) { continue; }
			$c_status = sanitize_key( (string) $order->get_meta( '_cvd_commission_status', true ) ) ?: 'pending';
			$c_amt    = (float) $order->get_meta( '_cvd_commission_amount', true );
			if ( 'pending' === $c_status ) {
				$pending_usd += $c_amt;
			} elseif ( 'paid' === $c_status ) {
				$created = $order->get_date_created();
				if ( $created && $created->getTimestamp() >= $month_start ) {
					$paid_month_usd += $c_amt;
				}
			}
		}

		// Bajo pedido · Proveedores (separado de comisiones de tienda)
		$supplier_data = self::supplier_summary( $user->ID );

		$code  = self::referral_code( $user );
		$link  = add_query_arg( 'ref', $code, wc_get_page_permalink( 'shop' ) );
		$first = strtok( (string) $user->display_name, ' ' ) ?: $user->display_name;
		$zone  = (string) get_user_meta( $user->ID, '_cvd_zone', true );
		$wa_support = 'https://wa.me/5354056173?text=' . rawurlencode( 'Hola, soy ' . $user->display_name . ', gestor/a de Casa Viva (código ' . $code . ').' );
		$logout_url = wp_logout_url( home_url( '/area-gestoras/' ) );
		$logo_dark  = CVD_URL . 'assets/logo-casa-viva-oscuro.svg';
		$logo_cream     = CVD_URL . 'assets/logo-casa-viva-crema.svg';
		$can_inventario = class_exists( 'CVD_Gestora_Inventario' ) && CVD_Gestora_Inventario::can_access( $user );
		$has_taller     = class_exists( 'CVD_Gestora_Taller' ) && CVD_Gestora_Taller::enabled_for( $user );
		$has_estudio      = class_exists( 'CVD_Gestora_Estudio' ) && CVD_Gestora_Estudio::enabled_for( $user );
		$has_contabilidad = class_exists( 'CVD_Gestora_Contabilidad' ) && class_exists( 'CVD_Estudio_Ledger' );
		$has_preguntas    = class_exists( 'CVD_Ficha_Contesta' ) && 'si' === CVD_Ficha_Contesta::mode();
		$is_seller        = class_exists( 'CVD_Seller_Store' ) && CVD_Seller_Store::is_seller( $user );
		$has_articulos    = class_exists( 'CVD_Seller_Store' ) && CVD_Seller_Store::has_offered();
		$is_owner_prov    = class_exists( 'CVD_Supplier_Split' ) && CVD_Supplier_Split::owner_gestor_user() === (int) $user->ID;
		$is_dual_msg      = class_exists( 'CVD_Registration' ) && CVD_Registration::is_dual( $user ) && CVD_Registration::is_approved_messenger( $user );
		$learn_progress   = class_exists( 'CVD_Aprende' ) ? CVD_Aprende::progress( $user->ID, 'gestora' ) : null;
		$available_messengers = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::available_messengers() : array();
		$dispatchable_orders  = class_exists( 'CVD_Delivery' ) ? array_values( array_filter( $clean_orders, static fn( $ord ) => 'pickup' !== $ord->get_meta( '_cvd_fulfillment_type', true ) && 'ready' === sanitize_key( (string) $ord->get_meta( '_cvd_operation_status', true ) ) && 'unassigned' === CVD_Delivery::status( $ord ) ) ) : array();
		$top_sales            = self::top_products( 5 );
		$fotos_data     = class_exists( 'CVD_Gestora_Fotos' ) ? CVD_Gestora_Fotos::for_gestora( $user, $code ) : array( 'items' => array(), 'cats' => array() );
		$calc_rates     = class_exists( 'CVD_Daily_Rates' ) ? CVD_Daily_Rates::public_data() : array( 'cup' => $rate > 0 ? $rate : null, 'updatedTs' => 0, 'stale' => true );
		$calc_raw       = class_exists( 'CVD_Daily_Rates' ) ? CVD_Daily_Rates::get() : array();

		// Productos para Novedades y Mis precios
		$catalog = self::catalog_products( $user->ID, $code, 36 );
		$news_js = array_slice( $catalog, 0, 24 );

		// Datos operativos Ronda 5 (Hub)
		$pay_info      = class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::payment_info() : array();
		$pickup_info   = class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::pickup_info() : array( 'address' => '', 'hours' => '10:00 AM a 5:00 PM', 'copy_text' => '' );
		$unread_notifs = class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::unread_count( $user->ID ) : 0;
		$bp_requests   = class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::user_bajo_pedido( $user->ID ) : array();

		// Datos para JS
		$push_count = class_exists( 'CVD_Web_Push' ) ? CVD_Web_Push::subscription_count( $user->ID ) : 0;
		$js_cfg = array(
			'notificationsUrl'     => esc_url_raw( rest_url( 'cvd/v1/gestora/notifications' ) ),
			'notificationsReadUrl' => esc_url_raw( rest_url( 'cvd/v1/gestora/notifications/read' ) ),
			'catalogUrl'           => esc_url_raw( rest_url( 'cvd/v1/gestora/catalog' ) ),
			'pricesUrl'            => esc_url_raw( rest_url( 'cvd/v1/gestora/prices' ) ),
			'bajoPedidoUrl'        => esc_url_raw( rest_url( 'cvd/v1/gestora/bajo-pedido' ) ),
			'ordersLiveUrl'        => esc_url_raw( rest_url( 'cvd/v1/gestora/orders-live' ) ),
			'rate'             => $rate,
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'priceNonce'       => wp_create_nonce( 'cvd_portal_price' ),
			'restNonce'        => wp_create_nonce( 'wp_rest' ),
			'pushPublicKey'    => class_exists( 'CVD_Web_Push' ) ? CVD_Web_Push::public_key() : '',
			'pushSubscribeUrl' => esc_url_raw( rest_url( 'cvd/v1/push/subscribe' ) ),
			'pushTestUrl'      => esc_url_raw( rest_url( 'cvd/v1/push/test' ) ),
			'swUrl'            => esc_url_raw( home_url( '/service-worker.js' ) ),
			'pushCount'        => $push_count,
			'news'             => $news_js,
		);

		$initials = self::initials( $user->display_name );
		$clients_list  = self::clients_from_orders( $clean_orders );
		$clients_db    = class_exists( 'CVD_Clients' ) ? CVD_Clients::list( $user->ID, '', 5000 ) : array();
		$clients_count = $clients_db ? count( $clients_db ) : count( $clients_list );

		// PDF de precios de mensajería si existe
		$uploads  = wp_get_upload_dir();
		$pdf_path = trailingslashit( $uploads['basedir'] ) . 'casa-viva/precios-mensajeria.pdf';
		$pdf_url  = is_readable( $pdf_path ) ? add_query_arg( 'v', (string) filemtime( $pdf_path ), trailingslashit( $uploads['baseurl'] ) . 'casa-viva/precios-mensajeria.pdf' ) : '';

		ob_start();
		?>
		<script>window.cvgaV2=<?php echo wp_json_encode( $js_cfg ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;</script>
		<div id="cv2-app" class="cv2-app">

			<!-- ==================== 1. INICIO ==================== -->
			<section class="cv2-view is-active" data-view="inicio">
				<header class="cv2-topbar">
					<img class="cv2-logo-main" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
					<div style="display:flex;align-items:center;gap:8px">
						<button type="button" class="cv2-bell-btn" data-go="avisos" aria-label="Bandeja de avisos">
							<?php echo self::ic( 'bell', 18 ); // phpcs:ignore ?>
							<span id="cv2-bell-badge" class="cv2-bell-badge"<?php echo $unread_notifs > 0 ? '' : ' hidden'; ?>><?php echo esc_html( $unread_notifs > 9 ? '9+' : (string) $unread_notifs ); ?></span>
						</button>
						<?php if ( $can_inventario ) : ?>
						<button type="button" class="cv2-pill-link" data-go="inventario" style="background:#0D3B45;color:#FFFFFF;border:0;cursor:pointer">
							<?php echo self::ic( 'package', 15 ); // phpcs:ignore ?> Inventario
						</button>
						<?php endif; ?>
						<a class="cv2-pill-link" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener">
							Mi tienda <?php echo self::ic( 'arrow-up-right', 15 ); // phpcs:ignore ?>
						</a>
					</div>
				</header>

				<h1 class="cv2-greeting">Hola, <?php echo esc_html( $first ); ?></h1>

				<div class="cv2-card-hero">
					<span class="cv2-label">Disponible para cobrar</span>
					<div class="cv2-hero-num"><?php echo esc_html( self::fmt_usd( $avail_usd ) ); ?></div>
					<p class="cv2-hero-sub">
						<?php if ( $avail_cup > 0 ) : ?>
							≈ <?php echo esc_html( self::fmt_cup( $avail_cup ) ); ?><?php echo ! empty( $avail_avg ) ? ' · tasa media ' . esc_html( number_format( $avail_avg, 0, ',', '.' ) ) : ''; ?> · Comisiones de tienda
						<?php else : ?>
							Comisiones de tienda listas para retirar
						<?php endif; ?>
					</p>

					<div class="cv2-stat-row">
						<div class="cv2-stat-box">
							<span>Por entregar</span>
							<strong><?php echo esc_html( self::fmt_usd( $pending_usd ) ); ?></strong>
						</div>
						<div class="cv2-stat-box">
							<span>Cobrado este mes</span>
							<strong><?php echo esc_html( self::fmt_usd( $paid_month_usd ) ); ?></strong>
						</div>
					</div>

					<button type="button" class="cv2-btn cv2-btn-full" data-go="cobrar">Solicitar retiro</button>

					<div class="cv2-chips">
						<button type="button" class="cv2-chip" data-go="cobrar" data-pay-method="cash_usd">Efectivo USD</button>
						<button type="button" class="cv2-chip" data-go="cobrar" data-pay-method="cash_cup">Efectivo CUP</button>
						<button type="button" class="cv2-chip" data-go="cobrar" data-pay-method="transfer">Transferencia</button>
					</div>
				</div>

				<?php if ( $supplier_data['show'] ) : ?>
				<div class="cv2-sec-head">
					<span class="cv2-sec-title">Bajo pedido · Proveedores</span>
					<span class="cv2-pill">Aparte de tienda</span>
				</div>
				<div class="cv2-card">
					<div class="cv2-stat-row" style="margin-bottom:<?php echo $supplier_data['rows'] ? '12px' : '0'; ?>">
						<div class="cv2-stat-box">
							<span>Listo / Cobrado</span>
							<strong style="color:var(--cv-success)"><?php echo esc_html( self::fmt_usd( $supplier_data['ready_usd'] ) ); ?></strong>
						</div>
						<div class="cv2-stat-box">
							<span>Pendiente</span>
							<strong style="color:var(--cv-warning)"><?php echo esc_html( self::fmt_usd( $supplier_data['pending_usd'] ) ); ?></strong>
						</div>
					</div>
					<?php if ( $supplier_data['rows'] ) : ?>
						<?php foreach ( array_slice( $supplier_data['rows'], 0, 4 ) as $sr ) : ?>
						<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-top:1px solid var(--cv-sep);font-size:13.5px">
							<div style="min-width:0;padding-right:8px">
								<div style="font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo esc_html( $sr['label'] ); ?></div>
								<div class="cv2-micro"><?php echo esc_html( $sr['meta'] ); ?></div>
							</div>
							<div style="text-align:right;flex:none">
								<div style="font-weight:500"><?php echo esc_html( self::fmt_usd( $sr['usd'] ) ); ?></div>
								<span class="cv2-pill <?php echo $sr['paid'] ? 'cv2-pill-ok' : 'cv2-pill-warn'; ?>" style="height:20px;font-size:11px"><?php echo $sr['paid'] ? 'Cobrado' : 'Pendiente'; ?></span>
							</div>
						</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<?php endif; ?>

				<button type="button" class="cv2-quick-row" data-go="datos-cobrar">
					<span class="cv2-list-ic"><?php echo self::ic( 'credit-card', 17 ); // phpcs:ignore ?></span>
					<span class="cv2-list-text">Datos para cobrar<span class="cv2-list-sub">Tasa <?php echo esc_html( number_format( $rate, 0, ',', '.' ) ); ?> CUP · Tarjetas · Zelle · PayPal</span></span>
					<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
				</button>

				<div class="cv2-sec-head">
					<span class="cv2-sec-title">Tu enlace de tienda</span>
					<button type="button" class="cv2-sec-action" data-go="tienda">Ver QR</button>
				</div>
				<div class="cv2-card">
					<p class="cv2-muted">Quien compre con este enlace queda vinculado a tu cuenta.</p>
					<div class="cv2-link-row">
						<input id="cv2-store-link-home" readonly value="<?php echo esc_attr( $link ); ?>" aria-label="Enlace de tu tienda">
						<button type="button" class="cv2-btn cv2-btn-xs" data-copy="#cv2-store-link-home" data-copy-label="Enlace copiado">Copiar</button>
					</div>
					<div class="cv2-btn-row">
						<a class="cv2-btn cv2-btn-white cv2-btn-sm" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( 'Mira mi tienda Casa Viva: ' . $link ) ); ?>" target="_blank" rel="noopener">Compartir WhatsApp</a>
						<button type="button" class="cv2-btn cv2-btn-white cv2-btn-sm" data-go="novedades">Promocionar</button>
					</div>
				</div>

				<?php
				$todo_items = array();
				if ( $dispatchable_orders ) {
					$n_disp = count( $dispatchable_orders );
					$todo_items[] = array(
						'title'  => $n_disp . ( 1 === $n_disp ? ' pedido listo para mandar al mensajero' : ' pedidos listos para mandar al mensajero' ),
						'sub'    => count( $available_messengers ) ? count( $available_messengers ) . ' mensajero(s) disponibles ahora' : 'Casa Viva coordina la salida',
						'go'     => 'pedidos',
						'action' => 'Enviar',
					);
				}
				if ( $learn_progress && $learn_progress['done'] < $learn_progress['total'] ) {
					$left_learn = $learn_progress['total'] - $learn_progress['done'];
					$todo_items[] = array(
						'title'  => 'Aprende: te faltan ' . $left_learn . ' de ' . $learn_progress['total'] . ' guías',
						'sub'    => 'Videos cortos para vender más rápido',
						'go'     => 'aprende',
						'action' => 'Ver',
					);
				}
				if ( $avail_usd > 0 ) {
					$todo_items[] = array(
						'title'  => 'Tienes ' . self::fmt_usd( $avail_usd ) . ' listos para cobrar',
						'sub'    => 'Solicita tu retiro en efectivo o transferencia',
						'go'     => 'cobrar',
						'action' => 'Cobrar',
					);
				}
				?>
				<?php if ( $todo_items ) : ?>
				<div class="cv2-sec-head">
					<span class="cv2-sec-title">Para hoy</span>
				</div>
				<div class="cv2-todo-list">
					<?php foreach ( $todo_items as $td ) : ?>
					<div class="cv2-todo-item">
						<div class="cv2-todo-text">
							<b><?php echo esc_html( $td['title'] ); ?></b>
							<small><?php echo esc_html( $td['sub'] ); ?></small>
						</div>
						<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-go="<?php echo esc_attr( $td['go'] ); ?>"><?php echo esc_html( $td['action'] ); ?></button>
					</div>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>

				<?php if ( ! empty( $top_sales['items'] ) ) : ?>
				<div class="cv2-sec-head">
					<span class="cv2-sec-title">Lo que más se vende</span>
					<span class="cv2-muted" style="font-size:12px"><?php echo esc_html( $top_sales['label'] ); ?></span>
				</div>
				<div class="cv2-card cv2-top-card">
					<ol class="cv2-top-list">
						<?php foreach ( $top_sales['items'] as $tp_raw ) :
							$tp = self::top_for_gestora( $tp_raw, $user->ID, $code );
							$tp_cup = class_exists( 'CVD_Daily_Rates' ) ? CVD_Daily_Rates::cup_for( (float) $tp['price_for_her'] ) : null;
							$tp_cup_txt = $tp_cup ? CVD_Daily_Rates::format_cup( (int) $tp_cup ) : '';
							$tp_wa = 'Hola, te recomiendo ' . $tp['name'] . ' a ' . self::fmt_usd( (float) $tp['price_for_her'] ) . ( $tp_cup_txt ? ' (' . $tp_cup_txt . ')' : '' ) . '. Míralo aquí: ' . $tp['link'];
						?>
						<li class="cv2-top-item">
							<?php if ( $tp['image'] ) : ?>
								<img class="cv2-top-thumb" src="<?php echo esc_url( $tp['image'] ); ?>" alt="" width="48" height="48" loading="lazy">
							<?php else : ?>
								<span class="cv2-top-thumb cv2-top-thumb-empty" aria-hidden="true"></span>
							<?php endif; ?>
							<div class="cv2-top-info">
								<div class="cv2-top-name"><?php echo esc_html( $tp['name'] ); ?></div>
								<div class="cv2-top-meta">
									<?php echo self::avail_tag_v2( (int) $tp['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::fmt_usd( (float) $tp['price_for_her'] ) ); ?><?php echo $tp_cup_txt ? esc_html( ' · ' . $tp_cup_txt ) : ''; ?></span>
								</div>
								<div class="cv2-top-earn">Ganas <?php echo esc_html( self::fmt_usd( (float) $tp['earn'] ) ); ?> c/u<?php echo $tp['qty'] ? esc_html( ' · ' . $tp['qty'] . ' vendidos' ) : ''; ?></div>
							</div>
							<a class="cv2-btn cv2-btn-white cv2-btn-xs" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( $tp_wa ) ); ?>" target="_blank" rel="noopener">Compartir</a>
						</li>
						<?php endforeach; ?>
					</ol>
				</div>
				<?php endif; ?>
			</section>

			<!-- ==================== 2. PEDIDOS ==================== -->
			<section class="cv2-view" data-view="pedidos">
				<header class="cv2-topbar">
					<h1 class="cv2-h1">Pedidos</h1>
					<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
				</header>

				<?php if ( isset( $_GET['mensajeria'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="cv2-notice" role="status"><?php echo esc_html( 'offered' === sanitize_key( wp_unslash( $_GET['mensajeria'] ) ) ? 'Pedido enviado a los mensajeros disponibles.' : 'No se pudo enviar. Puede que otro ya lo enviara o que no haya mensajeros disponibles.' ); ?></div>
				<?php endif; ?>
				<?php if ( class_exists( 'CVD_Direct_Dispatch' ) ) : $dd_notice = CVD_Direct_Dispatch::gestora_notice(); if ( $dd_notice ) : ?>
				<div class="cv2-notice-wrap"><?php echo $dd_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<?php endif; endif; ?>

				<?php if ( $dispatchable_orders ) : ?>
				<div class="cv2-card cv2-dispatch-card" id="cv2-mensajeria-box">
					<div class="cv2-dispatch-head">
						<div>
							<h2 class="cv2-h2">Mandar al mensajero</h2>
							<p class="cv2-muted" style="margin:2px 0 0"><?php echo esc_html( count( $available_messengers ) ); ?> disponible(s) ahora · el cliente paga la mensajería en CUP.</p>
						</div>
						<span class="cv2-pill <?php echo $available_messengers ? 'cv2-pill-ok' : 'cv2-pill-warn'; ?>"><?php echo esc_html( count( $dispatchable_orders ) ); ?> listo(s)</span>
					</div>
					<?php if ( $available_messengers ) : ?>
					<div class="cv2-dispatch-messengers">
						<?php foreach ( array_slice( $available_messengers, 0, 8 ) as $msg_u ) : ?>
						<span class="cv2-msg-pill"><i aria-hidden="true"></i><?php echo esc_html( $msg_u->display_name ); ?></span>
						<?php endforeach; ?>
					</div>
					<?php endif; ?>
					<div class="cv2-dispatch-list">
						<?php foreach ( array_slice( $dispatchable_orders, 0, 10 ) as $disp_ord ) : ?>
						<form class="cv2-dispatch-row" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="cvd_gestora_publish_delivery">
							<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $disp_ord->get_id() ); ?>">
							<?php wp_nonce_field( 'cvd_gestora_publish_delivery_' . $disp_ord->get_id() ); ?>
							<div class="cv2-dispatch-info">
								<b>#<?php echo esc_html( $disp_ord->get_order_number() ); ?></b>
								<small><?php echo esc_html( CVD_Delivery::destination_zone( $disp_ord ) ); ?></small>
							</div>
							<button class="cv2-btn cv2-btn-xs" type="submit" <?php disabled( ! $available_messengers ); ?>>Mandar al mensajero</button>
						</form>
						<?php endforeach; ?>
					</div>
				</div>
				<?php endif; ?>

				<div class="cv2-seg" role="tablist">
					<button type="button" class="is-on" data-order-filter="active">Activos</button>
					<button type="button" data-order-filter="pickup">Recogida</button>
					<button type="button" data-order-filter="delivered">Entregados</button>
					<button type="button" data-order-filter="all">Todos</button>
				</div>

				<div id="cv2-pickup-banner" class="cv2-card" hidden style="margin-bottom:12px">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px">
						<span style="font-size:14px;font-weight:500">Recogida en tienda</span>
						<span class="cv2-pill"><?php echo esc_html( $pickup_info['hours'] ); ?></span>
					</div>
					<?php if ( ! empty( $pickup_info['address'] ) ) : ?>
						<p class="cv2-muted" style="margin-bottom:10px"><?php echo esc_html( $pickup_info['address'] ); ?></p>
					<?php endif; ?>
					<button type="button" class="cv2-btn cv2-btn-white cv2-btn-sm cv2-btn-full" data-copy="<?php echo esc_attr( $pickup_info['copy_text'] ); ?>" data-copy-label="Dirección y horario copiados">
						<?php echo self::ic( 'copy', 15 ); // phpcs:ignore ?> Copiar dirección y horario
					</button>
				</div>

				<?php
				$active_count = 0;
				foreach ( $clean_orders as $order ) :
					$o = self::order_view_model( $order, $rate );
					if ( 'active' === $o['group'] ) { $active_count++; }
					?>
					<article class="cv2-order-card" data-order-id="<?php echo esc_attr( (string) $o['id'] ); ?>" data-order-group="<?php echo esc_attr( $o['group'] ); ?>" data-pickup="<?php echo ! empty( $o['pickup'] ) ? '1' : '0'; ?>"<?php echo 'active' !== $o['group'] ? ' hidden' : ''; ?>>
						<div class="cv2-order-top">
							<img class="cv2-thumb" src="<?php echo esc_url( $o['thumb'] ); ?>" alt="" loading="lazy">
							<div class="cv2-order-meta">
								<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
									<div class="cv2-order-title"><?php echo esc_html( $o['title'] ); ?></div>
									<span class="cv2-pill <?php echo esc_attr( $o['pill_class'] ); ?>"><?php echo esc_html( $o['status_label'] ); ?></span>
								</div>
								<div class="cv2-order-sub">#<?php echo esc_html( $o['number'] ); ?> · <?php echo esc_html( $o['date'] ); ?> · <?php echo esc_html( $o['client'] ); ?></div>
							</div>
						</div>

						<?php if ( ! empty( $o['palla']['show'] ) ) : ?>
						<div class="cv2-palla-strip" data-palla-box>
							<div class="cv2-palla-main">
								<span class="cv2-palla-step" data-palla-step><?php echo esc_html( $o['palla']['step'] ); ?></span>
								<span class="cv2-live-badge" data-palla-live<?php echo ! empty( $o['palla']['live'] ) ? '' : ' hidden'; ?>><i class="cv2-live-dot"></i>En vivo</span>
							</div>
							<div class="cv2-palla-meta">
								<span data-palla-messenger><?php echo $o['palla']['messenger'] ? 'Mensajero: ' . esc_html( $o['palla']['messenger'] ) : 'Asignando mensajero en Pa\'llá'; ?></span>
								<span data-palla-eta<?php echo ! empty( $o['palla']['eta'] ) ? '' : ' hidden'; ?>><?php echo esc_html( $o['palla']['eta'] ); ?></span>
							</div>
						</div>
						<?php endif; ?>

						<?php if ( ! $o['cancelled'] ) : ?>
						<div class="cv2-track" aria-label="Seguimiento del pedido">
							<?php foreach ( $o['steps'] as $idx => $lbl ) :
								$cls = $idx < $o['step_index'] ? 'is-done' : ( $idx === $o['step_index'] ? 'is-now' : '' );
								?>
								<div class="cv2-track-step <?php echo esc_attr( $cls ); ?>">
									<div class="cv2-track-bar"></div>
									<span class="cv2-track-lbl"><?php echo esc_html( $lbl ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>

						<div class="cv2-breakdown">
							<div class="cv2-b-row"><span>Precio Casa Viva</span><strong><?php echo esc_html( self::fmt_usd( $o['base_total'] ) ); ?></strong></div>
							<?php if ( $o['markup'] > 0.009 ) : ?>
								<div class="cv2-b-row"><span>Tu sobreprecio</span><strong>+<?php echo esc_html( self::fmt_usd( $o['markup'] ) ); ?></strong></div>
							<?php endif; ?>
							<div class="cv2-b-row is-total">
								<span>Total cliente</span>
								<strong><?php echo esc_html( self::fmt_usd( $o['client_total'] ) ); ?><?php if ( $rate > 0 ) : ?> <span class="cv2-micro">≈ <?php echo esc_html( self::fmt_cup( $o['client_total'] * $rate ) ); ?></span><?php endif; ?></strong>
							</div>
							<?php if ( $o['gain'] > 0 ) : ?>
								<div class="cv2-b-gain"><span>Tu ganancia total</span><strong><?php echo esc_html( self::fmt_usd( $o['gain'] ) ); ?></strong></div>
								<?php $cvd_cup_text = class_exists( 'CVD_Commissions' ) ? CVD_Commissions::commission_cup_text( $order ) : ''; // 27-dic-2026: CUP con la tasa de pago del día de esta venta ?>
								<?php if ( '' !== $cvd_cup_text ) : ?>
									<?php
									// 27-dic-2026 (Ernesto): fila respirada en 1 línea → «Comisión en CUP» · «970 CUP · 25 dic».
									$cvd_cup_n   = class_exists( 'CVD_Commissions' ) && method_exists( 'CVD_Commissions', 'commission_cup' ) ? CVD_Commissions::commission_cup( $order ) : null;
									$cvd_cup_day = class_exists( 'CVD_Daily_Rates' ) ? str_replace( '-', ' ', (string) CVD_Daily_Rates::order_rate_day( $order ) ) : '';
									$cvd_cup_short = $cvd_cup_n ? CVD_Daily_Rates::format_cup( (int) $cvd_cup_n ) . ( '' !== $cvd_cup_day ? ' · ' . $cvd_cup_day : '' ) : $cvd_cup_text;
									?>
									<div class="cv2-b-row cv2-b-cup" title="<?php echo esc_attr( $cvd_cup_text ); ?>"><span>Comisión en CUP</span><strong><?php echo esc_html( $cvd_cup_short ); ?></strong></div>
								<?php endif; ?>
							<?php endif; ?>
						</div>

						<?php if ( ! empty( $o['pickup'] ) && ! $o['cancelled'] ) : ?>
						<div class="cv2-btn-row cv2-order-actions" style="margin-bottom:8px">
							<button type="button" class="cv2-btn cv2-btn-white cv2-btn-sm cv2-order-copy" data-copy="<?php echo esc_attr( $pickup_info['copy_text'] ); ?>" data-copy-label="Dirección y horario copiados" aria-label="Copiar dirección y horario de recogida">
								<?php echo self::ic( 'copy', 15 ); // phpcs:ignore ?> <span>Copiar dirección</span>
							</button>
							<?php if ( ! empty( $o['vale']['client_phone'] ) ) : ?>
							<a class="cv2-btn cv2-btn-sec cv2-btn-sm" href="<?php echo esc_url( 'https://wa.me/' . $o['vale']['client_phone'] . '?text=' . rawurlencode( $pickup_info['copy_text'] ) ); ?>" target="_blank" rel="noopener">Enviar al cliente</a>
							<?php endif; ?>
						</div>
						<?php endif; ?>
						<button type="button" class="cv2-btn cv2-btn-full cv2-btn-sm" data-open-vale="<?php echo esc_attr( (string) wp_json_encode( $o['vale'] ) ); ?>">
							<?php echo self::ic( 'receipt', 16 ); // phpcs:ignore ?> Ver vale del cliente
						</button>
						<?php
						// Fase 2: Mandar al mensajero (pedido listo y sin asignar), Mensajero directo y Recuperar pedido.
						$cvd_is_dispatchable = class_exists( 'CVD_Delivery' )
							&& empty( $o['pickup'] )
							&& ! $o['cancelled']
							&& 'ready' === sanitize_key( (string) $order->get_meta( '_cvd_operation_status', true ) )
							&& 'unassigned' === CVD_Delivery::status( $order );
						$cvd_direct_html = '';
						if ( empty( $o['pickup'] ) && ! $o['cancelled'] && class_exists( 'CVD_Direct_Dispatch' ) ) {
							$cvd_cadena_on = class_exists( 'CVD_Cadena_Mensajeros' ) && CVD_Cadena_Mensajeros::on();
							if ( $cvd_cadena_on || CVD_Direct_Dispatch::can_choose( $order ) || CVD_Direct_Dispatch::is_direct( $order ) ) {
								$cvd_direct_html = CVD_Direct_Dispatch::gestora_cell( $order );
							}
						}
						$cvd_can_recover = false;
						if ( $o['cancelled'] && class_exists( 'CVD_Gestora_Pedidos' ) ) {
							$cvd_gp_ab = CVD_Gestora_Pedidos::abilities( $order, (int) $user->ID );
							$cvd_can_recover = ! empty( $cvd_gp_ab['canRecover'] );
						}
						?>
						<?php if ( $cvd_is_dispatchable ) : ?>
						<form class="cv2-order-dispatch-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="cvd_gestora_publish_delivery">
							<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $o['id'] ); ?>">
							<?php wp_nonce_field( 'cvd_gestora_publish_delivery_' . $o['id'] ); ?>
							<button type="submit" class="cv2-btn cv2-btn-full cv2-btn-sm" <?php disabled( ! $available_messengers ); ?>>
								<?php echo self::ic( 'truck', 15 ); // phpcs:ignore ?> Mandar al mensajero<?php echo $available_messengers ? esc_html( ' (' . count( $available_messengers ) . ' disp.)' ) : ' (sin disponibles)'; ?>
							</button>
						</form>
						<?php endif; ?>
						<?php if ( $cvd_direct_html ) : ?>
						<div class="cv2-direct-dispatch">
							<?php echo $cvd_direct_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
						<?php endif; ?>
						<?php if ( $cvd_can_recover ) : ?>
						<div class="cv2-order-recover">
							<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-full cv2-btn-sm" data-cv2-recover-order="<?php echo esc_attr( (string) $o['id'] ); ?>" data-number="<?php echo esc_attr( $o['number'] ); ?>">Recuperar pedido</button>
						</div>
						<?php endif; ?>
						<?php
						// 27-dic-2026 (Ernesto): Editar / Cancelar solo en SUS pedidos activos aún no entregados ni en camino con el mensajero.
						$cvd_can_change = class_exists( 'CVD_Gestora_Order_Actions' ) && CVD_Gestora_Order_Actions::can_change( $order, (int) $user->ID );
						?>
						<?php if ( $cvd_can_change ) : ?>
						<div class="cv2-order-manage" data-order-manage>
							<button type="button" class="cv2-order-link" data-cv2-edit-order="<?php echo esc_attr( (string) $o['id'] ); ?>"><?php echo self::ic( 'edit', 15 ); // phpcs:ignore ?> Editar pedido</button>
							<span class="cv2-order-manage-sep" aria-hidden="true"></span>
							<button type="button" class="cv2-order-link is-danger" data-cv2-cancel-order="<?php echo esc_attr( (string) $o['id'] ); ?>" data-number="<?php echo esc_attr( $o['number'] ); ?>">Cancelar pedido</button>
						</div>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>

				<div id="cv2-orders-empty" class="cv2-empty"<?php echo $active_count > 0 ? ' hidden' : ''; ?>>
					No hay pedidos en esta vista. Toca <strong>Entregados</strong> o <strong>Todos</strong> para ver tu historial.
				</div>
			</section>

			<!-- ==================== 3. NOVEDADES ==================== -->
			<section class="cv2-view" data-view="novedades">
				<header class="cv2-topbar">
					<h1 class="cv2-h1">Novedades</h1>
					<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
				</header>

				<div class="cv2-card">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px">
						<h2 class="cv2-h2">Avisos en tu móvil</h2>
						<span class="cv2-pill <?php echo $push_count > 0 ? 'cv2-pill-ok' : 'cv2-pill-warn'; ?>" data-push-status><?php echo $push_count > 0 ? 'Activados' : 'Sin activar'; ?></span>
					</div>
					<p class="cv2-muted" style="margin-bottom:13px">Entérate al instante cuando llegan productos, avanza un pedido o te pagamos.</p>
					<div class="cv2-btn-row">
						<button type="button" class="cv2-btn cv2-btn-sm" data-cv2-enable-push><?php echo self::ic( 'bell', 16 ); // phpcs:ignore ?> Activar avisos</button>
						<button type="button" class="cv2-btn cv2-btn-white cv2-btn-sm" data-cv2-install-pwa><?php echo self::ic( 'download', 16 ); // phpcs:ignore ?> Instalar app</button>
						<span class="cv2-pill cv2-pill-ok" data-cv2-installed-badge hidden style="height:36px;padding:0 12px;font-size:12.5px">✓ App instalada</span>
					</div>
					<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-full" style="margin-top:8px" data-cv2-test-push data-hide-when-off<?php echo $push_count > 0 ? '' : ' hidden'; ?>>Probar aviso ahora</button>
				</div>

				<div class="cv2-cat-controls">
					<div class="cv2-search-wrap">
						<?php echo self::ic( 'search', 16 ); // phpcs:ignore ?>
						<input type="search" id="cv2-cat-search" class="cv2-search-input" placeholder="Buscar en todo el catálogo (nombre, SKU...)" autocomplete="off">
					</div>
					<div class="cv2-seg" role="tablist" style="margin-bottom:12px">
						<button type="button" class="is-on" data-cat-filter="novedades">Novedades</button>
						<button type="button" data-cat-filter="available">Disponibles</button>
						<button type="button" data-cat-filter="low">Últimas</button>
						<button type="button" data-cat-filter="out">Agotados</button>
					</div>
				</div>

				<div class="cv2-sec-head">
					<span class="cv2-sec-title" id="cv2-cat-heading">Listos para publicar hoy</span>
					<span class="cv2-micro" id="cv2-cat-count"><?php echo esc_html( (string) count( $news_js ) ); ?> productos</span>
				</div>

				<div id="cv2-cat-list">
				<?php foreach ( $news_js as $p ) :
					$cup_p = $rate > 0 ? '≈ ' . self::fmt_cup( $p['price'] * $rate ) : '';
					$gain_p = max( 0.0, ( $p['price'] - $p['base'] ) + $p['comm'] );
					$quick_copy = '✨ ' . $p['name'] . "
💵 " . self::fmt_usd( $p['price'] ) . ( $cup_p ? ' (' . $cup_p . ')' : '' ) . "
" . $p['avail'] . "
Pídelo aquí 👇
" . $p['url'];
					?>
					<article class="cv2-news-card">
						<div class="cv2-news-top" data-open-promo="<?php echo esc_attr( (string) $p['id'] ); ?>">
							<img class="cv2-news-img" src="<?php echo esc_url( $p['image'] ); ?>" alt="<?php echo esc_attr( $p['name'] ); ?>" loading="lazy">
							<div class="cv2-news-info">
								<span class="cv2-pill" style="height:21px;font-size:11px"><?php echo esc_html( $p['avail'] ); ?></span>
								<div class="cv2-news-title"><?php echo esc_html( $p['name'] ); ?></div>
								<div>
									<span class="cv2-news-price"><?php echo esc_html( self::fmt_usd( $p['price'] ) ); ?></span>
									<?php if ( $cup_p ) : ?><span class="cv2-news-cup"><?php echo esc_html( $cup_p ); ?></span><?php endif; ?>
								</div>
								<?php if ( $gain_p > 0 ) : ?>
									<div style="margin-top:4px"><span class="cv2-pill cv2-pill-ok" style="height:21px;font-size:11.5px">Ganas <?php echo esc_html( self::fmt_usd( $gain_p ) ); ?></span></div>
								<?php endif; ?>
							</div>
						</div>
						<div class="cv2-news-actions">
							<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-copy="<?php echo esc_attr( $quick_copy ); ?>" data-copy-label="Texto copiado">Copiar texto</button>
							<button type="button" class="cv2-btn cv2-btn-xs" data-open-promo="<?php echo esc_attr( (string) $p['id'] ); ?>">Fotos y publicar</button>
						</div>
					</article>
				<?php endforeach; ?>
				</div>
				<button type="button" id="cv2-cat-more" class="cv2-btn cv2-btn-white cv2-btn-full" hidden style="margin-top:6px">Ver más productos</button>
			</section>

			<!-- ==================== 3B. LISTO PARA PROMOCIONAR (#promo-<id>) ==================== -->
			<section class="cv2-view" data-view="promo">
				<header class="cv2-topbar">
					<div class="cv2-topbar-left">
						<button type="button" class="cv2-back" data-go="novedades" aria-label="Volver"><?php echo self::ic( 'arrow-left', 19 ); // phpcs:ignore ?></button>
						<h1 class="cv2-h1" style="font-size:18px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Listo para promocionar</h1>
					</div>
				</header>

				<div class="cv2-gallery">
					<div id="cv2-promo-track" class="cv2-gallery-track"></div>
					<span id="cv2-promo-count" class="cv2-gallery-count">1 / 1</span>
				</div>

				<div class="cv2-btn-row" style="margin-bottom:10px">
					<button type="button" id="cv2-promo-dl-one" class="cv2-btn cv2-btn-sec cv2-btn-sm"><?php echo self::ic( 'download', 16 ); // phpcs:ignore ?> Descargar foto</button>
					<button type="button" id="cv2-promo-dl-all" class="cv2-btn cv2-btn-sec cv2-btn-sm">Descargar todas</button>
				</div>
				<a id="cv2-promo-video-btn" class="cv2-btn cv2-btn-white cv2-btn-full cv2-btn-sm" href="#" target="_blank" rel="noopener" download hidden style="margin-bottom:14px">
					<?php echo self::ic( 'download', 16 ); // phpcs:ignore ?> Ver / Descargar vídeo
				</a>

				<div class="cv2-card" style="margin-bottom:14px">
					<div id="cv2-promo-title" style="font-size:16px;font-weight:500;margin-bottom:6px"></div>
					<div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap">
						<div>
							<strong id="cv2-promo-price-usd" style="font-size:20px;font-weight:600"></strong>
							<span id="cv2-promo-price-cup" class="cv2-muted" style="margin-left:6px"></span>
						</div>
						<button type="button" id="cv2-promo-toggle-price" class="cv2-sec-action">Ajustar mi precio</button>
					</div>
					<div id="cv2-promo-gain" class="cv2-pill cv2-pill-ok" style="margin-top:8px"></div>
					<div id="cv2-promo-price-edit" class="cv2-price-edit" hidden>
						<input id="cv2-promo-price-input" class="cv2-input" type="number" step="0.01" inputmode="decimal" placeholder="Tu precio USD">
						<button type="button" id="cv2-promo-save-price" class="cv2-btn cv2-btn-sm">Guardar</button>
					</div>
				</div>

				<div class="cv2-seg">
					<button type="button" class="is-on" data-promo-channel="estados">Estados</button>
					<button type="button" data-promo-channel="revolico">Revolico</button>
					<button type="button" data-promo-channel="facebook">Facebook</button>
					<button type="button" data-promo-channel="instagram">Instagram</button>
				</div>

				<div id="cv2-promo-copy-text" class="cv2-copy-box"></div>

				<button type="button" id="cv2-promo-share-btn" class="cv2-btn cv2-btn-full" style="margin-bottom:8px">
					Compartir en WhatsApp (foto + texto)
				</button>
				<button type="button" id="cv2-promo-copy-btn" class="cv2-btn cv2-btn-sec cv2-btn-full">
					<?php echo self::ic( 'copy', 16 ); // phpcs:ignore ?> Copiar texto y enlace
				</button>
			</section>

			<!-- ==================== 4. COBRAR ==================== -->
			<section class="cv2-view" data-view="cobrar">
				<header class="cv2-topbar">
					<h1 class="cv2-h1">Cobrar</h1>
					<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
				</header>
				<div class="cv2-legacy-host">
					<?php echo $payout_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>

			<!-- ==================== 5. MIS PRECIOS ==================== -->
			<section class="cv2-view" data-view="precios">
				<header class="cv2-topbar">
					<div class="cv2-topbar-left">
						<button type="button" class="cv2-back" data-go="mas" aria-label="Volver"><?php echo self::ic( 'arrow-left', 19 ); // phpcs:ignore ?></button>
						<h1 class="cv2-h1">Mis precios</h1>
					</div>
					<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
				</header>

				<div class="cv2-card">
					<div class="cv2-label" style="margin-bottom:4px">Margen general en 1 toque</div>
					<p class="cv2-micro" style="margin-bottom:10px">Sube un monto fijo a toda tu tienda al instante.</p>
					<div class="cv2-chips" style="margin-top:0">
						<button type="button" class="cv2-chip" data-bulk-margin="0">Precio base</button>
						<button type="button" class="cv2-chip" data-bulk-margin="2">+$2 USD</button>
						<button type="button" class="cv2-chip" data-bulk-margin="5">+$5 USD</button>
						<button type="button" class="cv2-chip" data-bulk-margin="10">+$10 USD</button>
					</div>
				</div>

				<div class="cv2-search-wrap">
					<?php echo self::ic( 'search', 17 ); // phpcs:ignore ?>
					<input id="cv2-price-search" class="cv2-search" type="search" placeholder="Buscar producto...">
				</div>

				<?php
				// 3.16.1: primero los productos con precio propio de la gestora; el buscador consulta todo el catálogo en el servidor.
				$catalog = self::prices_initial( $user->ID, $catalog );
				?>
				<div class="cv2-price-status" id="cv2-price-status" role="status" aria-live="polite">Tus productos con precio propio primero. Escribe para buscar en todo el catálogo.</div>
				<div id="cv2-price-list">
				<?php foreach ( $catalog as $p ) :
					$extra = max( 0.0, $p['price'] - $p['base'] );
					?>
					<article class="cv2-price-card" data-product-id="<?php echo esc_attr( (string) $p['id'] ); ?>" data-base="<?php echo esc_attr( (string) $p['base'] ); ?>" data-search="<?php echo esc_attr( strtolower( $p['name'] ) ); ?>">
						<div class="cv2-price-top">
							<img class="cv2-thumb" src="<?php echo esc_url( $p['image'] ); ?>" alt="" loading="lazy">
							<div class="cv2-price-meta">
								<div class="cv2-order-title"><?php echo esc_html( $p['name'] ); ?></div>
								<div class="cv2-price-nums">
									<span>Base: <b><?php echo esc_html( self::fmt_usd( $p['base'] ) ); ?></b></span>
									<span>Tu precio: <b data-price-current><?php echo esc_html( self::fmt_usd( $p['price'] ) ); ?></b></span>
									<span class="is-gain" data-price-extra><?php echo $extra > 0.009 ? '+' . esc_html( self::fmt_usd( $extra ) ) . ' extra' : 'Precio base'; ?></span>
								</div>
							</div>
							<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-price-edit-toggle>Editar</button>
						</div>
						<div class="cv2-price-edit" hidden>
							<input class="cv2-input cv2-price-input" type="number" step="0.01" min="<?php echo esc_attr( number_format( $p['base'], 2, '.', '' ) ); ?>" value="<?php echo esc_attr( $extra > 0.009 ? number_format( $p['price'], 2, '.', '' ) : '' ); ?>" placeholder="Mín. <?php echo esc_attr( number_format( $p['base'], 2, '.', '' ) ); ?> USD">
							<button type="button" class="cv2-btn cv2-btn-sm" data-price-save>Guardar</button>
						</div>
					</article>
				<?php endforeach; ?>
				</div>
				<div class="cv2-empty" id="cv2-price-empty" hidden>No encontramos productos con ese nombre en el catálogo.</div>
				<button type="button" class="cv2-btn cv2-btn-white cv2-btn-full" id="cv2-price-more" hidden style="margin-top:10px">Cargar más</button>
			</section>

			<!-- ==================== 6. MÁS (HERRAMIENTAS Y CUENTA) ==================== -->
			<section class="cv2-view" data-view="mas">
				<header class="cv2-topbar">
					<h1 class="cv2-h1">Más</h1>
					<img class="cv2-logo-subtle" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
				</header>

				<div class="cv2-profile-card">
					<div class="cv2-avatar"><?php echo esc_html( $initials ); ?></div>
					<div style="flex:1;min-width:0">
						<div style="font-size:16px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo esc_html( $user->display_name ); ?></div>
						<div class="cv2-muted"><?php echo esc_html( $code ); ?><?php echo $zone ? ' · ' . esc_html( $zone ) : ''; ?></div>
					</div>
					<span class="cv2-pill cv2-pill-ok">Activa</span>
				</div>

				<?php if ( $can_inventario ) : ?>
				<div class="cv2-sec-head" style="margin-top:4px"><span class="cv2-sec-title">Tienda</span></div>
				<div class="cv2-list-group" style="margin-bottom:14px">
					<button type="button" class="cv2-list-row" data-go="inventario">
						<span class="cv2-list-ic" style="color:#0D3B45"><?php echo self::ic( 'package', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Inventario<span class="cv2-list-sub">Stock físico, medidas y etiquetas QR</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
				</div>
				<?php endif; ?>

				<?php // 27-dic (Zayri: «¿Por qué me salen dos inventarios?»): se quitó el acceso antiguo «Inventario de tienda» (CVD_Inventory_Zayri). Queda solo «Inventario» (?cvd_tab=inventario). ?>

				<div class="cv2-sec-head" style="margin-top:4px"><span class="cv2-sec-title">Mi negocio</span></div>
				<div class="cv2-list-group">
					<button type="button" class="cv2-list-row" data-go="precios">
						<span class="cv2-list-ic"><?php echo self::ic( 'tag', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mis precios<span class="cv2-list-sub">Sube tu ganancia en toda la tienda o por producto</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="tienda">
						<span class="cv2-list-ic"><?php echo self::ic( 'store', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mi tienda<span class="cv2-list-sub">Enlace personal, filtros y QR</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="clientes">
						<span class="cv2-list-ic"><?php echo self::ic( 'users', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mis clientes<span class="cv2-list-sub"><?php echo esc_html( (string) $clients_count ); ?> registrados en tu lista</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="datos-cobrar">
						<span class="cv2-list-ic"><?php echo self::ic( 'credit-card', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Datos para cobrar<span class="cv2-list-sub">Tasa del día, tarjetas CUP, Zelle y PayPal</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="fotos">
						<span class="cv2-list-ic"><?php echo self::ic( 'image', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Fotos para publicar<span class="cv2-list-sub">Catálogo completo con fotos y textos</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="proveedores">
						<span class="cv2-list-ic"><?php echo self::ic( 'briefcase', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Por encargo<span class="cv2-list-sub">Consultar disponibilidad y ventas bajo pedido</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php if ( $has_contabilidad ) : ?>
					<button type="button" class="cv2-list-row" data-go="contabilidad">
						<span class="cv2-list-ic"><?php echo self::ic( 'receipt', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mi contabilidad<span class="cv2-list-sub">Ganancias y unidades vendidas por producto y mes</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<?php if ( $has_preguntas ) : ?>
					<button type="button" class="cv2-list-row" data-go="preguntas">
						<span class="cv2-list-ic"><?php echo self::ic( 'message', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Preguntas a la tienda<span class="cv2-list-sub">Respuestas de la tienda en las fichas de producto</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<?php if ( $is_seller ) : ?>
					<button type="button" class="cv2-list-row" data-go="vendedor">
						<span class="cv2-list-ic"><?php echo self::ic( 'store', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mis artículos<span class="cv2-list-sub">Tu catálogo propio de vendedor</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<?php if ( $has_articulos ) : ?>
					<button type="button" class="cv2-list-row" data-go="articulos">
						<span class="cv2-list-ic"><?php echo self::ic( 'package', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Artículos de vendedores<span class="cv2-list-sub">Piezas ofrecidas por otros vendedores</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<?php if ( $is_owner_prov ) : ?>
					<button type="button" class="cv2-list-row" data-go="proveedor">
						<span class="cv2-list-ic"><?php echo self::ic( 'truck', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mis ventas de proveedor<span class="cv2-list-sub">Reparto y margen mensual de productos de proveedor</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
				</div>

				<?php if ( $is_dual_msg ) : ?>
				<div class="cv2-sec-head"><span class="cv2-sec-title">Mensajería</span></div>
				<div class="cv2-list-group">
					<a class="cv2-list-row" href="<?php echo esc_url( home_url( '/area-mensajeros/' ) ); ?>">
						<span class="cv2-list-ic"><?php echo self::ic( 'truck', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mis entregas<span class="cv2-list-sub">Ir a tu área de mensajero aprobado</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'arrow-up-right', 17 ); // phpcs:ignore ?></span>
					</a>
				</div>
				<?php endif; ?>

				<div class="cv2-sec-head"><span class="cv2-sec-title">Herramientas</span></div>
				<div class="cv2-list-group">
					<?php if ( $has_taller ) : ?>
					<button type="button" class="cv2-list-row" data-go="taller">
						<span class="cv2-list-ic"><?php echo self::ic( 'camera', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Taller de fotos<span class="cv2-list-sub">Recorta tu foto y genera el texto en segundos</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<?php if ( $has_estudio ) : ?>
					<button type="button" class="cv2-list-row" data-go="estudio">
						<span class="cv2-list-ic"><?php echo self::ic( 'sparkles', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mi estudio de fotos<span class="cv2-list-sub">Crea fotos de producto con Gemini y guárdalas</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<button type="button" class="cv2-list-row" data-go="novedades" data-focus-search="1">
						<span class="cv2-list-ic"><?php echo self::ic( 'search', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">NEXO Busca<span class="cv2-list-sub">Todo el catálogo con stock en vivo</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="calculadora">
						<span class="cv2-list-ic"><?php echo self::ic( 'calculator', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Calculadora de cobro<span class="cv2-list-sub">Convierte USD a CUP al cambio de hoy</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="entrega">
						<span class="cv2-list-ic"><?php echo self::ic( 'truck', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Precio de entrega<span class="cv2-list-sub">Tarifas de mensajería por municipio</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="confianza">
						<span class="cv2-list-ic"><?php echo self::ic( 'shield', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">¿Es de confianza?<span class="cv2-list-sub">Verifica un móvil antes de enviar</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="curru">
						<span class="cv2-list-ic"><?php echo self::ic( 'message', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Preguntar a Casa Viva<span class="cv2-list-sub">Resuelve dudas de productos al momento</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="aprende">
						<span class="cv2-list-ic"><?php echo self::ic( 'book', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Aprende<span class="cv2-list-sub">Guías cortas para vender más</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php if ( class_exists( 'CVD_Programa' ) && CVD_Programa::visible_for( $user ) ) : // 3.16.1: vuelven Mi equipo y Mi piedra. ?>
					<button type="button" class="cv2-list-row" data-go="equipo">
						<span class="cv2-list-ic"><?php echo self::ic( 'users', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mi equipo<span class="cv2-list-sub">Las gestoras que invitaste y lo que te dejan</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="piedra">
						<span class="cv2-list-ic"><?php echo self::ic( 'sparkles', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Mi piedra<span class="cv2-list-sub">Tu nivel, tus puntos y tu bono del mes</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<?php endif; ?>
					<button type="button" class="cv2-list-row" data-go="invitar">
						<span class="cv2-list-ic"><?php echo self::ic( 'user-plus', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Invitar gestoras<span class="cv2-list-sub">Comparte tu enlace de invitación</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
				</div>

				<div class="cv2-sec-head"><span class="cv2-sec-title">Mi cuenta</span></div>
				<div class="cv2-list-group">
					<button type="button" class="cv2-list-row" data-go="app-movil">
						<span class="cv2-list-ic"><?php echo self::ic( 'bell', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Avisos y app móvil<span class="cv2-list-sub">Notificaciones push e instalación</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<button type="button" class="cv2-list-row" data-go="perfil">
						<span class="cv2-list-ic"><?php echo self::ic( 'user', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Datos y contraseña<span class="cv2-list-sub">Tu perfil y acceso a la cuenta</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</button>
					<a class="cv2-list-row" href="<?php echo esc_url( $wa_support ); ?>" target="_blank" rel="noopener">
						<span class="cv2-list-ic"><?php echo self::ic( 'help', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Soporte Casa Viva<span class="cv2-list-sub">Escríbenos directo por WhatsApp</span></span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 17 ); // phpcs:ignore ?></span>
					</a>
					<a class="cv2-list-row is-danger" href="<?php echo esc_url( $logout_url ); ?>">
						<span class="cv2-list-ic"><?php echo self::ic( 'log-out', 17 ); // phpcs:ignore ?></span>
						<span class="cv2-list-text">Cerrar sesión</span>
					</a>
				</div>
			</section>

			<!-- ==================== SUB-VISTAS DE MÁS ==================== -->

			<!-- Mi tienda -->
			<section class="cv2-view" data-view="tienda">
				<?php echo self::sub_header( 'Mi tienda', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-card">
					<div class="cv2-label">Tu enlace personal</div>
					<div class="cv2-link-row">
						<input id="cv2-store-link-sub" readonly value="<?php echo esc_attr( $link ); ?>">
						<button type="button" class="cv2-btn cv2-btn-xs" data-copy="#cv2-store-link-sub" data-copy-label="Enlace copiado">Copiar</button>
					</div>
					<div class="cv2-btn-row">
						<a class="cv2-btn cv2-btn-sm" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( 'Mira mi tienda Casa Viva: ' . $link ) ); ?>" target="_blank" rel="noopener">WhatsApp</a>
						<a class="cv2-btn cv2-btn-white cv2-btn-sm" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener">Abrir tienda</a>
					</div>
				</div>
				<div class="cv2-card cv2-qr-card">
					<div class="cv2-qr-box"><canvas data-qr="<?php echo esc_attr( $link ); ?>" data-qr-name="mi-tienda-casa-viva.png" aria-label="QR de tu tienda"></canvas></div>
					<div class="cv2-qr-info">
						<h2 class="cv2-h2" style="margin-bottom:4px">Tu QR de tienda</h2>
						<p class="cv2-muted" style="margin-bottom:12px">Ponlo en tu estado o imprímelo. Al escanearlo se abre tu tienda.</p>
						<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-sm" data-cv2-save-qr>Guardar imagen</button>
					</div>
				</div>
				<?php if ( class_exists( 'CVD_Departments' ) ) :
					$u_tienda = add_query_arg( CVD_Departments::AVAIL_PARAM, 'tienda', $link );
					$u_pedido = add_query_arg( CVD_Departments::AVAIL_PARAM, 'pedido', $link );
					?>
				<div class="cv2-card">
					<h2 class="cv2-h2" style="margin-bottom:10px">Enlaces filtrados</h2>
					<div style="margin-bottom:12px">
						<div class="cv2-label">Solo en tienda (listo para hoy)</div>
						<div class="cv2-link-row">
							<input id="cv2-link-hoy" readonly value="<?php echo esc_attr( $u_tienda ); ?>">
							<button type="button" class="cv2-btn cv2-btn-xs" data-copy="#cv2-link-hoy" data-copy-label="Enlace copiado">Copiar</button>
						</div>
					</div>
					<div>
						<div class="cv2-label">Solo encargos 24 h</div>
						<div class="cv2-link-row">
							<input id="cv2-link-24h" readonly value="<?php echo esc_attr( $u_pedido ); ?>">
							<button type="button" class="cv2-btn cv2-btn-xs" data-copy="#cv2-link-24h" data-copy-label="Enlace copiado">Copiar</button>
						</div>
					</div>
				</div>
				<?php endif; ?>
			</section>

			<!-- Mis clientes -->
			<section class="cv2-view" data-view="clientes">
				<?php echo self::sub_header( 'Mis clientes', 'mas' ); // phpcs:ignore ?>
				<?php
				$cl_flag  = sanitize_key( wp_unslash( $_GET['cliente'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$cl_notes = array(
					'ok'    => 'Cliente guardado en tu lista.',
					'taken' => 'Ese cliente ya lo trajo otra persona que vende con Casa Viva: no se puede pasar a tu lista.',
					'error' => 'Escribe un móvil válido (8 cifras).',
				);
				$cl_with_orders = 0;
				if ( $clients_db ) {
					foreach ( $clients_db as $cdb_row ) {
						if ( (int) $cdb_row->orders > 0 ) { $cl_with_orders++; }
					}
				} else {
					$cl_with_orders = count( $clients_list );
				}
				?>
				<?php if ( isset( $cl_notes[ $cl_flag ] ) ) : ?>
					<div class="cv2-notice" role="status"><?php echo esc_html( $cl_notes[ $cl_flag ] ); ?></div>
				<?php endif; ?>

				<div class="cv2-stat-row cv2-client-stats">
					<div class="cv2-stat-box">
						<span>Total</span>
						<strong><?php echo esc_html( (string) $clients_count ); ?></strong>
					</div>
					<div class="cv2-stat-box">
						<span>Con compras</span>
						<strong><?php echo esc_html( (string) $cl_with_orders ); ?></strong>
					</div>
					<div class="cv2-stat-box">
						<span>Sin compras</span>
						<strong><?php echo esc_html( (string) max( 0, $clients_count - $cl_with_orders ) ); ?></strong>
					</div>
				</div>

				<details class="cv2-card cv2-client-add">
					<summary class="cv2-client-add-sum">
						<span><?php echo self::ic( 'user-plus', 16 ); // phpcs:ignore ?> Añadir cliente</span>
						<span class="cv2-list-chev"><?php echo self::ic( 'chevron-right', 16 ); // phpcs:ignore ?></span>
					</summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv2-client-form">
						<input type="hidden" name="action" value="cvd_gestora_add_client">
						<?php wp_nonce_field( 'cvd_gestora_add_client' ); ?>
						<div class="cv2-field">
							<label for="cv2-cl-name">Nombre</label>
							<input id="cv2-cl-name" class="cv2-input" name="name" required placeholder="Ej. María Pérez">
						</div>
						<div class="cv2-field">
							<label for="cv2-cl-phone">Móvil (WhatsApp)</label>
							<input id="cv2-cl-phone" class="cv2-input" name="phone" required inputmode="tel" placeholder="5xxxxxxx">
						</div>
						<div class="cv2-field">
							<label for="cv2-cl-note">Nota (qué le gusta)</label>
							<input id="cv2-cl-note" class="cv2-input" name="note" maxlength="255" placeholder="Ej. busca toallas grandes">
						</div>
						<button class="cv2-btn cv2-btn-full" type="submit">Guardar cliente</button>
					</form>
				</details>

				<?php if ( $clients_db || $clients_list ) : ?>
					<div class="cv2-search-wrap" style="margin-bottom:10px">
						<?php echo self::ic( 'search', 16 ); // phpcs:ignore ?>
						<input type="search" class="cv2-search" data-cv2-client-search placeholder="Buscar por nombre, móvil o nota…">
					</div>
					<div class="cv2-list-group" data-cv2-client-list>
						<?php if ( $clients_db ) : ?>
							<?php foreach ( $clients_db as $c ) :
								$c_name = $c->name ?: 'Sin nombre';
								$c_note = ( ! empty( $c->note ) && 'gestora' === (string) $c->source ) ? (string) $c->note : '';
								$c_search = strtolower( remove_accents( $c_name . ' ' . $c->phone . ' ' . $c_note ) );
								$c_hello  = 'Hola' . ( $c->name ? ' ' . strtok( $c->name, ' ' ) : '' ) . ', soy ' . $user->display_name . ' de Casa Viva. Te comparto lo nuevo: ' . $link;
								$c_wa     = class_exists( 'CVD_Clients' ) ? CVD_Clients::wa( (string) $c->phone ) : ( 'https://wa.me/' . self::wa_phone( (string) $c->phone ) );
							?>
								<div class="cv2-list-row cv2-client-row" data-cv2-client="<?php echo esc_attr( $c_search ); ?>" style="cursor:default">
									<span class="cv2-list-ic"><?php echo self::ic( 'user', 16 ); // phpcs:ignore ?></span>
									<span class="cv2-list-text">
										<?php echo esc_html( $c_name ); ?>
										<span class="cv2-list-sub"><?php echo esc_html( $c->phone ); ?> · <?php echo esc_html( $c->orders ? $c->orders . ' compra' . ( 1 === (int) $c->orders ? '' : 's' ) : 'sin compras aún' ); ?><?php echo $c->last_order_at ? ' · última ' . esc_html( date_i18n( 'j M', strtotime( $c->last_order_at ) ) ) : ''; ?></span>
										<?php if ( $c_note ) : ?><span class="cv2-list-sub cv2-client-note"><?php echo esc_html( $c_note ); ?></span><?php endif; ?>
									</span>
									<?php if ( empty( $c->opt_out ) && ! empty( $c->phone ) ) : ?>
										<a class="cv2-btn cv2-btn-white cv2-btn-xs" href="<?php echo esc_url( $c_wa . '?text=' . rawurlencode( $c_hello ) ); ?>" target="_blank" rel="noopener">WhatsApp</a>
									<?php elseif ( ! empty( $c->opt_out ) ) : ?>
										<span class="cv2-muted" style="font-size:12px">No mensajes</span>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						<?php else : ?>
							<?php foreach ( $clients_list as $cl ) :
								$c_search = strtolower( remove_accents( $cl['name'] . ' ' . $cl['phone'] ) );
							?>
								<div class="cv2-list-row cv2-client-row" data-cv2-client="<?php echo esc_attr( $c_search ); ?>" style="cursor:default">
									<span class="cv2-list-ic"><?php echo self::ic( 'user', 16 ); // phpcs:ignore ?></span>
									<span class="cv2-list-text"><?php echo esc_html( $cl['name'] ); ?><span class="cv2-list-sub"><?php echo esc_html( $cl['orders'] ); ?> pedido(s) · Último <?php echo esc_html( $cl['last'] ); ?></span></span>
									<?php if ( $cl['phone'] ) : ?>
										<a class="cv2-btn cv2-btn-white cv2-btn-xs" href="<?php echo esc_url( 'https://wa.me/' . self::wa_phone( (string) $cl['phone'] ) ); ?>" target="_blank" rel="noopener">WhatsApp</a>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
					<div class="cv2-empty" data-cv2-client-empty hidden>Ningún cliente coincide con esa búsqueda.</div>
				<?php else : ?>
					<div class="cv2-empty">Todavía no tienes clientes registrados. Comparte tu enlace de tienda o añade el primero.</div>
				<?php endif; ?>
			</section>

			<!-- Fotos para publicar -->
			<section class="cv2-view" data-view="fotos" data-cv2-fotos>
				<?php echo self::sub_header( 'Fotos para publicar', 'mas' ); // phpcs:ignore ?>
				<?php $fotos_total = count( $fotos_data['items'] ); ?>
				<div class="cv2-search-wrap" style="margin-bottom:10px">
					<?php echo self::ic( 'search', 17 ); // phpcs:ignore ?>
					<input type="search" class="cv2-search-input" data-cvgf-q placeholder="Buscar producto en todo el catálogo..." autocomplete="off">
				</div>
				<div class="cv2-fotos-bar">
					<div class="cv2-chips" role="group" aria-label="Disponibilidad" data-cvgf-chips>
						<button type="button" class="cv2-chip is-on" data-av="">Todo</button>
						<button type="button" class="cv2-chip" data-av="tienda">En tienda</button>
						<button type="button" class="cv2-chip" data-av="pedido">Encargo 24 h</button>
					</div>
					<span class="cv2-micro" data-cvgf-count><?php echo esc_html( $fotos_total . ' productos' ); ?></span>
				</div>
				<div class="cv2-fotos-grid" data-cvgf-results hidden></div>
				<div class="cv2-fotos-cats" data-cvgf-cats>
					<?php foreach ( $fotos_data['cats'] as $fcat ) : ?>
					<details class="cv2-card cv2-fotos-cat" data-cat="<?php echo esc_attr( (string) $fcat['id'] ); ?>">
						<summary class="cv2-fotos-cat-head">
							<span class="cv2-fotos-cat-name"><?php echo esc_html( $fcat['n'] ); ?></span>
							<span class="cv2-pill"><?php echo esc_html( (string) $fcat['k'] ); ?></span>
						</summary>
						<div class="cv2-fotos-cat-actions">
							<a class="cv2-btn cv2-btn-sec cv2-btn-xs" href="<?php echo esc_url( $fcat['z'] ); ?>" data-cvgf-zip><?php echo self::ic( 'download', 15 ); // phpcs:ignore ?> Descargar todas (ZIP)</a>
							<span class="cv2-micro" data-cvgf-zip-note><?php echo esc_html( 'Una foto por producto' . ( ! empty( $fcat['zs'] ) ? ' · ' . $fcat['zs'] : '' ) ); ?></span>
						</div>
						<div class="cv2-fotos-grid" data-cvgf-grid></div>
					</details>
					<?php endforeach; ?>
				</div>
				<?php if ( ! $fotos_total ) : ?>
					<div class="cv2-empty">Ahora mismo no hay productos con foto en existencia.</div>
				<?php endif; ?>
				<script type="application/json" data-cvgf-data><?php echo wp_json_encode( $fotos_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
			</section>

			<?php if ( $has_taller ) : ?>
			<!-- Taller de fotos -->
			<section class="cv2-view" data-view="taller">
				<?php echo self::sub_header( 'Taller de fotos', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Gestora_Taller::render( $user, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $has_estudio ) : ?>
			<!-- Mi estudio de fotos -->
			<section class="cv2-view" data-view="estudio">
				<?php echo self::sub_header( 'Mi estudio de fotos', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Gestora_Estudio::render( $user, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<!-- Por encargo (consultas bajo pedido + ventas de proveedor) -->
			<section class="cv2-view" data-view="proveedores">
				<?php echo self::sub_header( 'Por encargo', 'mas' ); // phpcs:ignore ?>

				<div class="cv2-card">
					<h2 class="cv2-h2" style="margin-bottom:4px">Consultar disponibilidad</h2>
					<p class="cv2-muted" style="margin-bottom:12px">Pide cotización o stock bajo pedido directo a Operaciones sin usar grupos.</p>
					<form id="cv2-bp-form">
						<div class="cv2-field">
							<label for="cv2-bp-product">¿Qué producto busca tu cliente?</label>
							<input id="cv2-bp-product" class="cv2-input" style="background:#FFFFFF" type="text" required maxlength="160" placeholder="Ej. Split 1 tonelada inverter, nevera 11 pies...">
						</div>
						<div class="cv2-field">
							<label for="cv2-bp-details">Enlace, foto o nota breve (opcional)</label>
							<textarea id="cv2-bp-details" class="cv2-input" style="background:#FFFFFF;min-height:66px;padding-top:10px;resize:vertical" maxlength="600" placeholder="Color, presupuesto aproximado o enlace de referencia"></textarea>
						</div>
						<button type="submit" id="cv2-bp-submit" class="cv2-btn cv2-btn-full">Enviar consulta</button>
					</form>
				</div>

				<div class="cv2-sec-head">
					<span class="cv2-sec-title">Tus consultas recientes</span>
					<span class="cv2-micro" id="cv2-bp-count"><?php echo esc_html( (string) count( $bp_requests ) ); ?></span>
				</div>
				<div id="cv2-bp-list" style="margin-bottom:16px">
					<?php if ( empty( $bp_requests ) ) : ?>
						<div class="cv2-empty" style="padding:20px">Aún no has enviado consultas bajo pedido.</div>
					<?php else : ?>
						<?php foreach ( $bp_requests as $bpr ) :
							$st = sanitize_key( (string) ( $bpr['status'] ?? 'en_consulta' ) );
							$st_lbl = 'confirmado' === $st ? 'Confirmado' : ( 'cotizado' === $st ? 'Cotizado' : 'En consulta' );
							$st_cls = 'confirmado' === $st ? 'cv2-pill-ok' : ( 'cotizado' === $st ? 'cv2-pill-accent' : 'cv2-pill-warn' );
							?>
							<div class="cv2-card" style="padding:13px 14px;margin-bottom:8px">
								<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
									<div style="font-size:14.5px;font-weight:500"><?php echo esc_html( (string) ( $bpr['product'] ?? '' ) ); ?></div>
									<span class="cv2-pill <?php echo esc_attr( $st_cls ); ?>"><?php echo esc_html( $st_lbl ); ?></span>
								</div>
								<?php if ( ! empty( $bpr['details'] ) ) : ?>
									<div class="cv2-muted" style="margin-top:4px"><?php echo esc_html( (string) $bpr['details'] ); ?></div>
								<?php endif; ?>
								<?php if ( ! empty( $bpr['reply'] ) ) : ?>
									<div style="margin-top:6px;padding:8px 10px;background:#FFFFFF;border-radius:10px;font-size:13px"><?php echo esc_html( (string) $bpr['reply'] ); ?></div>
								<?php endif; ?>
								<div class="cv2-micro" style="margin-top:6px"><?php echo esc_html( (string) ( $bpr['created_rel'] ?? '' ) ); ?></div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<?php if ( $supplier_data['show'] ) : ?>
				<div class="cv2-sec-head"><span class="cv2-sec-title">Resumen bajo pedido</span></div>
				<div class="cv2-card">
					<div class="cv2-stat-row" style="margin-bottom:0">
						<div class="cv2-stat-box"><span>Listo / Cobrado</span><strong style="color:var(--cv-success)"><?php echo esc_html( self::fmt_usd( $supplier_data['ready_usd'] ) ); ?></strong></div>
						<div class="cv2-stat-box"><span>Pendiente</span><strong style="color:var(--cv-warning)"><?php echo esc_html( self::fmt_usd( $supplier_data['pending_usd'] ) ); ?></strong></div>
					</div>
				</div>
				<?php if ( $has_contabilidad ) : ?>
				<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-full" style="margin-top:10px" data-go="contabilidad">Abrir Mi contabilidad</button>
				<?php endif; ?>
				<?php endif; ?>
			</section>

			<!-- Datos para cobrar (tasa, tarjetas CUP, Zelle, PayPal, recogida) -->
			<section class="cv2-view" data-view="datos-cobrar">
				<?php echo self::sub_header( 'Datos para cobrar', 'inicio' ); // phpcs:ignore ?>

				<div class="cv2-card">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
						<div>
							<span class="cv2-label" style="margin-bottom:2px">Tasa del día</span>
							<div style="font-size:20px;font-weight:500">1 USD = <?php echo esc_html( number_format( $rate, 0, ',', '.' ) ); ?> CUP</div>
						</div>
						<button type="button" class="cv2-btn cv2-btn-white cv2-btn-sm" data-copy="<?php echo esc_attr( 'Tasa del día Casa Viva: 1 USD = ' . number_format( $rate, 0, ',', '.' ) . ' CUP' ); ?>" data-copy-label="Tasa copiada">Copiar</button>
					</div>
				</div>

				<div class="cv2-sec-head"><span class="cv2-sec-title">Tarjetas CUP · Transfermóvil / EnZona</span></div>
				<div class="cv2-card" style="padding:4px 16px">
					<?php foreach ( (array) ( $pay_info['cup_cards'] ?? array() ) as $ci => $card ) :
						$raw_num = preg_replace( '/\D+/', '', (string) ( $card['number'] ?? '' ) );
						$fmt_num = class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::format_card( $raw_num ) : $raw_num;
						?>
						<div class="cv2-pay-row"<?php echo $ci > 0 ? ' style="border-top:1px solid var(--cv-sep)"' : ''; ?>>
							<div style="min-width:0">
								<div style="font-size:14px;font-weight:500"><?php echo esc_html( (string) ( $card['label'] ?? '' ) ); ?></div>
								<div class="cv2-card-num"><?php echo esc_html( $fmt_num ); ?></div>
								<div class="cv2-micro"><?php echo esc_html( (string) ( $card['bank'] ?? '' ) ); ?></div>
							</div>
							<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-copy="<?php echo esc_attr( $raw_num ); ?>" data-copy-label="Tarjeta copiada">Copiar</button>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( ! empty( $pay_info['other_cards'] ) ) : ?>
				<div class="cv2-sec-head"><span class="cv2-sec-title">Clásica y MLC</span></div>
				<div class="cv2-card" style="padding:4px 16px">
					<?php foreach ( (array) $pay_info['other_cards'] as $oi => $ocard ) :
						$raw_num = preg_replace( '/\D+/', '', (string) ( $ocard['number'] ?? '' ) );
						$fmt_num = class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::format_card( $raw_num ) : $raw_num;
						?>
						<div class="cv2-pay-row"<?php echo $oi > 0 ? ' style="border-top:1px solid var(--cv-sep)"' : ''; ?>>
							<div style="min-width:0">
								<div style="font-size:14px;font-weight:500"><?php echo esc_html( (string) ( $ocard['label'] ?? '' ) ); ?></div>
								<div class="cv2-card-num"><?php echo esc_html( $fmt_num ); ?></div>
								<div class="cv2-micro"><?php echo esc_html( (string) ( $ocard['bank'] ?? '' ) ); ?></div>
							</div>
							<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-copy="<?php echo esc_attr( $raw_num ); ?>" data-copy-label="Tarjeta copiada">Copiar</button>
						</div>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>

				<div class="cv2-sec-head"><span class="cv2-sec-title">Pagos desde el exterior</span></div>
				<div class="cv2-card" style="padding:4px 16px">
					<?php
					$zelle_phone  = (string) ( $pay_info['zelle']['phone'] ?? '+1 (737) 529-0122' );
					$zelle_holder = (string) ( $pay_info['zelle']['holder'] ?? 'Marlon Goydes Piloto' );
					$zelle_copy   = "Zelle Casa Viva\n" . $zelle_phone . "\nTitular: " . $zelle_holder;
					$pp_email     = (string) ( $pay_info['paypal']['email'] ?? 'williammanuelmr@gmail.com' );
					$pp_holder    = (string) ( $pay_info['paypal']['holder'] ?? 'Willian Meriño Rondón' );
					$pp_copy      = "PayPal Casa Viva\n" . $pp_email . "\nTitular: " . $pp_holder;
					?>
					<div class="cv2-pay-row">
						<div style="min-width:0">
							<div style="font-size:14px;font-weight:500">Zelle</div>
							<div class="cv2-card-num"><?php echo esc_html( $zelle_phone ); ?></div>
							<div class="cv2-micro"><?php echo esc_html( $zelle_holder ); ?></div>
						</div>
						<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-copy="<?php echo esc_attr( $zelle_copy ); ?>" data-copy-label="Zelle copiado">Copiar</button>
					</div>
					<div class="cv2-pay-row" style="border-top:1px solid var(--cv-sep)">
						<div style="min-width:0">
							<div style="font-size:14px;font-weight:500">PayPal</div>
							<div class="cv2-card-num" style="font-size:13.5px;word-break:break-all"><?php echo esc_html( $pp_email ); ?></div>
							<div class="cv2-micro"><?php echo esc_html( $pp_holder ); ?></div>
						</div>
						<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-copy="<?php echo esc_attr( $pp_copy ); ?>" data-copy-label="PayPal copiado">Copiar</button>
					</div>
				</div>

				<div class="cv2-sec-head"><span class="cv2-sec-title">Recogida en tienda</span></div>
				<div class="cv2-card">
					<div style="font-size:14px;font-weight:500;margin-bottom:4px">Horario: <?php echo esc_html( $pickup_info['hours'] ); ?></div>
					<?php if ( ! empty( $pickup_info['address'] ) ) : ?>
						<p class="cv2-muted" style="margin-bottom:12px"><?php echo esc_html( $pickup_info['address'] ); ?></p>
					<?php endif; ?>
					<button type="button" class="cv2-btn cv2-btn-white cv2-btn-full cv2-btn-sm" data-copy="<?php echo esc_attr( $pickup_info['copy_text'] ); ?>" data-copy-label="Dirección y horario copiados">
						<?php echo self::ic( 'copy', 15 ); // phpcs:ignore ?> Copiar dirección y horario
					</button>
				</div>
			</section>

			<!-- Bandeja de avisos y comunicados -->
			<section class="cv2-view" data-view="avisos">
				<header class="cv2-topbar">
					<div class="cv2-topbar-left">
						<button type="button" class="cv2-back" data-go="inicio" aria-label="Volver"><?php echo self::ic( 'arrow-left', 19 ); // phpcs:ignore ?></button>
						<h1 class="cv2-h1">Avisos</h1>
					</div>
					<button type="button" id="cv2-mark-all-read" class="cv2-sec-action">Marcar leídos</button>
				</header>
				<div id="cv2-notifs-list">
					<div class="cv2-empty">Cargando avisos...</div>
				</div>
				<div style="margin-top:14px">
					<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-full cv2-btn-sm" data-go="app-movil">Configurar avisos y app móvil</button>
				</div>
			</section>

			<!-- Buscar un producto -->
			<section class="cv2-view" data-view="buscar" id="cvga-buscar">
				<?php echo self::sub_header( 'NEXO Busca', 'mas' ); // phpcs:ignore ?>
				<?php
				$busca_rem = class_exists( 'CVD_Gestora_Busca' ) ? CVD_Gestora_Busca::remaining( $user->ID ) : 0;
				$busca_cfg = array(
					'base'    => esc_url_raw( rest_url( 'casa-viva/v1/gestora/busca' ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'rates'   => $calc_rates,
					'zone'    => ( $zone && ! is_email( $zone ) ) ? $zone : 'La Habana',
					'estudio' => $has_estudio,
					'pedidos' => class_exists( 'CVD_Nexo_Busca' ) ? CVD_Nexo_Busca::list_for( $user->ID ) : array(),
				);
				?>
				<div class="cv2-sub-wrap cv2-embedded-module">
					<header class="cvnb-hero">
						<img class="cvnb-logo" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva" width="120" height="25">
						<h1>NEXO Busca</h1>
						<p>¿Tu cliente pide algo que no tenemos? Sube una foto o descríbelo y buscamos quién lo vende.</p>
					</header>
					<form class="cv2-card cvga-busca-form" data-cvga-busca autocomplete="off">
						<script type="application/json" data-busca-config><?php echo wp_json_encode( $busca_cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
						<label class="cvnb-drop" for="cvga-busca-img">
							<img class="cvga-busca-preview" alt="" hidden>
							<span class="cvnb-drop-text"><b>Subir foto o captura</b><small>La que te mandó el cliente, o una de Facebook o Revolico</small></span>
							<input id="cvga-busca-img" name="image" type="file" accept="image/jpeg,image/png,image/webp">
						</label>
						<div class="cv2-field">
							<label for="cvga-busca-ctx">O escribe qué buscas <span class="cv2-muted">(opcional si subiste foto)</span></label>
							<input id="cvga-busca-ctx" class="cv2-input" name="context" type="text" maxlength="300" placeholder="Ej. cortina de baño con recubrimiento de teflón">
						</div>
						<div class="cv2-field">
							<label for="cvga-busca-zone">Zona del cliente</label>
							<input id="cvga-busca-zone" class="cv2-input" name="zone" type="text" maxlength="100" value="<?php echo esc_attr( $busca_cfg['zone'] ); ?>">
						</div>
						<div class="cvga-actions" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
							<button class="cv2-btn cvnb-go" type="submit">Buscar quién lo vende</button>
							<small class="cv2-muted" data-busca-left>Te quedan <?php echo esc_html( (string) $busca_rem ); ?> búsquedas hoy.</small>
						</div>
						<p class="cvga-busca-status cv2-muted" data-busca-status role="status" hidden></p>
					</form>
					<div class="cvga-busca-results" data-busca-results></div>
					<div class="cvnb-use" data-busca-use hidden></div>
					<section class="cv2-card cvnb-mine" data-busca-mine<?php echo $busca_cfg['pedidos'] ? '' : ' hidden'; ?>>
						<h2 class="cv2-h2" style="margin-bottom:4px">Mis solicitudes a Casa Viva</h2>
						<p class="cv2-muted" style="margin-bottom:8px">Lo que pediste vender por Casa Viva. Te avisamos por WhatsApp cuando lo comprobemos con el proveedor.</p>
						<ul class="cvnb-list" data-busca-mine-list></ul>
					</section>
				</div>
			</section>

			<!-- Calculadora de cobro -->
			<section class="cv2-view" data-view="calculadora">
				<?php echo self::sub_header( 'Calculadora de cobro', 'mas' ); // phpcs:ignore ?>
				<form class="cv2-card" data-cv2-calc data-rates="<?php echo esc_attr( wp_json_encode( $calc_rates ) ); ?>" autocomplete="off">
					<div class="cv2-calc-grid">
						<div class="cv2-field" style="margin-bottom:0">
							<label for="cv2-calc-usd">Precio en USD</label>
							<input id="cv2-calc-usd" name="usd" class="cv2-input" type="text" inputmode="decimal" placeholder="Ej. 50" enterkeyhint="done">
						</div>
						<div class="cv2-field" style="margin-bottom:0">
							<label for="cv2-calc-cup">CUP efectivo</label>
							<input id="cv2-calc-cup" name="cup" class="cv2-input" type="text" inputmode="numeric" placeholder="Ej. 49000" enterkeyhint="done">
						</div>
					</div>
					<div class="cv2-field" style="margin-top:12px;margin-bottom:10px">
						<label for="cv2-calc-ship">Mensajería en CUP <span class="cv2-muted">(opcional)</span></label>
						<input id="cv2-calc-ship" name="ship" class="cv2-input" type="text" inputmode="numeric" placeholder="Ej. 1500" enterkeyhint="done">
					</div>
					<div class="cv2-calc-meta">
						<a class="cv2-calc-link" href="<?php echo esc_url( home_url( '/cotizar-mensajeria/' ) ); ?>" target="_blank" rel="noopener">¿Cuánto es la mensajería? Cotizar aquí <?php echo self::ic( 'arrow-up-right', 14 ); // phpcs:ignore ?></a>
						<span class="cv2-micro"><?php echo ! empty( $calc_rates['updatedTs'] ) ? esc_html( 'Tasa del día · actualizada ' . self::rate_when( (int) $calc_rates['updatedTs'] ) ) : 'Aún no hay tasa del día.'; ?></span>
					</div>
					<?php if ( ! empty( $calc_rates['updatedTs'] ) && ! empty( $calc_rates['stale'] ) ) : ?>
						<p class="cv2-calc-warn">Esta tasa tiene más de <?php echo esc_html( (string) ( class_exists( 'CVD_Daily_Rates' ) ? CVD_Daily_Rates::STALE_HOURS : 36 ) ); ?> horas. Confírmala antes de cobrar.</p>
					<?php endif; ?>
				</form>

				<div class="cv2-card" aria-live="polite">
					<ul class="cv2-calc-out" id="cv2-calc-out">
						<li class="cv2-calc-empty">Escribe un precio en USD o CUP para ver todas las formas de pago.</li>
					</ul>
					<button type="button" class="cv2-btn cv2-btn-full cv2-btn-sm" id="cv2-calc-copy" hidden style="margin-top:12px"><?php echo self::ic( 'copy', 15 ); // phpcs:ignore ?> Copiar para el cliente</button>
				</div>

				<?php if ( ! empty( $calc_raw['cup'] ) ) : ?>
				<div class="cv2-card">
					<h2 class="cv2-h2" style="margin-bottom:4px">Tasas de hoy</h2>
					<p class="cv2-muted" style="margin-bottom:10px">Lo que paga el cliente por cada 1 USD del precio.</p>
					<ul class="cv2-rate-list">
						<li><span>CUP efectivo</span><strong><?php echo esc_html( CVD_Daily_Rates::format_cup( (int) round( (float) $calc_raw['cup'] ) ) ); ?></strong></li>
						<li><span>CUP transferencia</span><strong><?php echo esc_html( CVD_Daily_Rates::format_cup( (int) CVD_Daily_Rates::cup_transfer( (float) $calc_raw['cup'] ) ) ); ?></strong></li>
						<?php foreach ( self::rate_bits( $calc_raw ) as $r_label => $r_val ) : ?>
						<li><span><?php echo esc_html( $r_label ); ?></span><strong><?php echo esc_html( $r_val ); ?></strong></li>
						<?php endforeach; ?>
						<li><span>USDT</span><strong>Consultar</strong></li>
					</ul>
				</div>
				<?php endif; ?>
			</section>

			<!-- Precio de entrega -->
			<section class="cv2-view" data-view="entrega">
				<?php echo self::sub_header( 'Precio de entrega', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-card">
					<h2 class="cv2-h2" style="margin-bottom:6px">Tarifas de mensajería</h2>
					<p class="cv2-muted" style="margin-bottom:14px">Consulta el costo exacto por municipio para responder al cliente en segundos.</p>
					<?php if ( $pdf_url ) : ?>
						<a class="cv2-btn cv2-btn-full" href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" rel="noopener">Abrir tabla de precios (PDF)</a>
					<?php else : ?>
						<a class="cv2-btn cv2-btn-full" href="<?php echo esc_url( home_url( '/tienda/' ) ); ?>" target="_blank" rel="noopener">Consultar en la tienda</a>
					<?php endif; ?>
				</div>
			</section>

			<!-- ¿Es de confianza? -->
			<section class="cv2-view" data-view="confianza">
				<?php echo self::sub_header( '¿Es de confianza?', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo class_exists( 'CVD_Gestora_Confianza' ) ? CVD_Gestora_Confianza::render( $user, true ) : '<div class="cv2-empty">Verificador de móviles no disponible.</div>'; // phpcs:ignore ?>
				</div>
			</section>

			<!-- Preguntar a Casa Viva -->
			<section class="cv2-view" data-view="curru">
				<?php echo self::sub_header( 'Preguntar a Casa Viva', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-card">
					<h2 class="cv2-h2" style="margin-bottom:6px">Resuelve dudas al momento</h2>
					<p class="cv2-muted" style="margin-bottom:14px">Pregunta disponibilidad, colores, medidas o tiempos de entrega.</p>
					<a class="cv2-btn cv2-btn-full" href="<?php echo esc_url( $wa_support ); ?>" target="_blank" rel="noopener">Escribir por WhatsApp</a>
				</div>
			</section>

			<!-- Aprende -->
			<section class="cv2-view" data-view="aprende">
				<?php echo self::sub_header( 'Aprende', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo class_exists( 'CVD_Aprende' ) ? CVD_Aprende::render( $user, 'gestora', true ) : '<div class="cv2-empty">Guías de entrenamiento próximamente.</div>'; // phpcs:ignore ?>
				</div>
			</section>

<?php if ( $has_contabilidad ) : ?>
			<!-- Mi contabilidad -->
			<section class="cv2-view" data-view="contabilidad">
				<?php echo self::sub_header( 'Mi contabilidad', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Gestora_Contabilidad::render( $user, $clean_orders, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $has_preguntas ) : ?>
			<!-- Preguntas a la tienda -->
			<section class="cv2-view" data-view="preguntas">
				<?php echo self::sub_header( 'Preguntas a la tienda', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Ficha_Contesta::render_app_section( $user, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $is_seller ) : ?>
			<!-- Mis artículos (vendedor) -->
			<section class="cv2-view" data-view="vendedor">
				<?php echo self::sub_header( 'Mis artículos', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Seller_Store::render_seller_view( $user, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $has_articulos ) : ?>
			<!-- Artículos de vendedores -->
			<section class="cv2-view" data-view="articulos">
				<?php echo self::sub_header( 'Artículos de vendedores', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Seller_Store::render_gestora_section( $user, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $is_owner_prov ) : ?>
			<!-- Mis ventas de proveedor -->
			<section class="cv2-view" data-view="proveedor">
				<?php echo self::sub_header( 'Mis ventas de proveedor', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-sub-wrap">
					<?php echo CVD_Supplier_Split::render_owner_sales( $user, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
			<?php endif; ?>

			<!-- Invitar gestoras -->
			<?php if ( class_exists( 'CVD_Programa' ) && CVD_Programa::visible_for( $user ) ) : ?>
			<!-- Mi equipo (3.16.1) -->
			<section class="cv2-view" data-view="equipo">
				<?php echo self::sub_header( 'Mi equipo', 'mas' ); // phpcs:ignore ?>
				<?php echo CVD_Programa::render_equipo_v2( $user ); // phpcs:ignore -- escapado dentro. ?>
			</section>

			<!-- Mi piedra (3.16.1) -->
			<section class="cv2-view" data-view="piedra">
				<?php echo self::sub_header( 'Mi piedra', 'mas' ); // phpcs:ignore ?>
				<?php echo CVD_Programa::render_piedra_v2( $user ); // phpcs:ignore -- escapado dentro. ?>
			</section>
			<?php endif; ?>

			<section class="cv2-view" data-view="invitar">
				<?php echo self::sub_header( 'Invitar gestoras', 'mas' ); // phpcs:ignore ?>
				<?php $inv_url = add_query_arg( 'inv', $code, home_url( '/registro-gestora/' ) ); ?>
				<div class="cv2-card">
					<h2 class="cv2-h2" style="margin-bottom:6px">Invita a más gestoras</h2>
					<p class="cv2-muted">Comparte tu enlace para que se registren con tu recomendación.</p>
					<div class="cv2-link-row">
						<input id="cv2-inv-link" readonly value="<?php echo esc_attr( $inv_url ); ?>">
						<button type="button" class="cv2-btn cv2-btn-xs" data-copy="#cv2-inv-link" data-copy-label="Enlace copiado">Copiar</button>
					</div>
					<a class="cv2-btn cv2-btn-full" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( 'Únete como gestora en Casa Viva y gana por cada venta: ' . $inv_url ) ); ?>" target="_blank" rel="noopener">Invitar por WhatsApp</a>
				</div>
				<div class="cv2-card cv2-qr-card">
					<div class="cv2-qr-box"><canvas data-qr="<?php echo esc_attr( $inv_url ); ?>" data-qr-name="invitar-gestoras-casa-viva.png" aria-label="QR de invitación"></canvas></div>
					<div class="cv2-qr-info">
						<h2 class="cv2-h2" style="margin-bottom:4px">QR de invitación</h2>
						<p class="cv2-muted" style="margin-bottom:12px">Compártelo para que nuevas gestoras se registren con tu código.</p>
						<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-sm" data-cv2-save-qr>Guardar imagen</button>
					</div>
				</div>
			</section>

			<!-- Avisos y app móvil -->
			<section class="cv2-view" data-view="app-movil">
				<?php echo self::sub_header( 'Avisos y app móvil', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-card">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
						<h2 class="cv2-h2">Notificaciones push</h2>
						<span class="cv2-pill <?php echo $push_count > 0 ? 'cv2-pill-ok' : 'cv2-pill-warn'; ?>" data-push-status><?php echo $push_count > 0 ? 'Activados' : 'Sin activar'; ?></span>
					</div>
					<p class="cv2-muted" style="margin-bottom:14px">Pedidos, pagos y tu equipo al instante. Novedades del catálogo agrupadas y nunca de noche.</p>
					<button type="button" class="cv2-btn cv2-btn-white cv2-btn-full" style="margin-bottom:8px" data-go="avisos">Ver bandeja de avisos</button>
					<button type="button" class="cv2-btn cv2-btn-full" style="margin-bottom:8px" data-cv2-enable-push>Activar avisos en este móvil</button>
					<div class="cv2-push-denied" id="cv2-push-denied" role="status" hidden>
						<div class="cv2-push-denied-title">Los avisos están bloqueados en este navegador</div>
						<p class="cv2-muted" style="margin:4px 0 8px">Para activarlos:</p>
						<ol class="cv2-push-steps">
							<li>Toca el icono a la izquierda de la dirección (🔒 o ⚙️) › <b>Permisos</b> › <b>Notificaciones</b> › <b>Permitir</b>.</li>
							<li>Si sigue bloqueado: <b>Ajustes del móvil</b> › <b>Aplicaciones</b> › <b>Chrome</b> (o <b>Casa Viva</b> si ya está instalada) › <b>Notificaciones</b> › activar.</li>
							<li>Recarga la página y vuelve a tocar <b>Activar avisos</b>.</li>
						</ol>
					</div>
					<button type="button" class="cv2-btn cv2-btn-sec cv2-btn-full" style="margin-bottom:8px" data-cv2-test-push>Probar aviso ahora</button>
					<button type="button" class="cv2-btn cv2-btn-white cv2-btn-full" data-cv2-install-pwa>Instalar app en pantalla de inicio</button>
					<div data-cv2-installed-badge hidden style="text-align:center;padding-top:4px"><span class="cv2-pill cv2-pill-ok">✓ App instalada</span></div>
				</div>
			</section>

			<!-- Datos y contraseña (Perfil) -->
			<section class="cv2-view" data-view="perfil">
				<?php echo self::sub_header( 'Datos y contraseña', 'mas' ); // phpcs:ignore ?>
				<div class="cv2-card">
					<div style="display:flex;align-items:center;gap:12px;margin-bottom:14px">
						<div class="cv2-avatar"><?php echo esc_html( $initials ); ?></div>
						<div>
							<div style="font-size:16px;font-weight:500"><?php echo esc_html( $user->display_name ); ?></div>
							<div class="cv2-muted">Código: <?php echo esc_html( $code ); ?></div>
						</div>
					</div>
					<div class="cv2-b-row" style="padding:8px 0;border-top:1px solid var(--cv-sep)"><span>WhatsApp</span><strong><?php echo esc_html( (string) get_user_meta( $user->ID, '_cvd_whatsapp', true ) ?: '—' ); ?></strong></div>
					<div class="cv2-b-row" style="padding:8px 0;border-top:1px solid var(--cv-sep)"><span>Zona</span><strong><?php echo esc_html( $zone ?: '—' ); ?></strong></div>
					<?php if ( ! str_ends_with( strtolower( $user->user_email ), '@gestoras.casaviva.company' ) ) : ?>
					<div class="cv2-b-row" style="padding:8px 0;border-top:1px solid var(--cv-sep)"><span>Correo</span><strong><?php echo esc_html( $user->user_email ); ?></strong></div>
					<?php endif; ?>
				</div>
				<?php
				$pw_flag = sanitize_key( wp_unslash( $_GET['clave'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$pw_notes = array(
					'ok'       => 'Contraseña actualizada.',
					'short'    => 'Usa al menos 8 caracteres.',
					'mismatch' => 'Las contraseñas no coinciden.',
				);
				?>
				<div class="cv2-card" id="cvd-clave">
					<h2 class="cv2-h2" style="margin-bottom:12px">Cambiar contraseña</h2>
					<?php if ( isset( $pw_notes[ $pw_flag ] ) ) : ?>
						<div class="cv2-pill <?php echo 'ok' === $pw_flag ? 'cv2-pill-ok' : 'cv2-pill-warn'; ?>" style="margin-bottom:12px" role="status"><?php echo esc_html( $pw_notes[ $pw_flag ] ); ?></div>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="cvd_program_password">
						<?php wp_nonce_field( 'cvd_program_password' ); ?>
						<div class="cv2-field">
							<label for="cv2-pw1">Contraseña nueva</label>
							<input id="cv2-pw1" class="cv2-input" style="background:#FFFFFF" name="cvd_pass" type="password" minlength="8" autocomplete="new-password" required placeholder="Mínimo 8 caracteres">
						</div>
						<div class="cv2-field">
							<label for="cv2-pw2">Repítela</label>
							<input id="cv2-pw2" class="cv2-input" style="background:#FFFFFF" name="cvd_pass2" type="password" minlength="8" autocomplete="new-password" required placeholder="••••••••">
						</div>
						<button type="submit" class="cv2-btn cv2-btn-full">Guardar contraseña</button>
					</form>
				</div>
				<a class="cv2-btn cv2-btn-white cv2-btn-full" href="<?php echo esc_url( $wa_support ); ?>" target="_blank" rel="noopener">Solicitar cambio de datos por WhatsApp</a>
			</section>

			<?php if ( $can_inventario ) { echo CVD_Gestora_Inventario::render_view( $user, $logo_dark ); } // phpcs:ignore ?>

			<!-- ==================== BARRA INFERIOR FIJA ==================== -->
			<nav class="cv2-nav" aria-label="Navegación principal">
				<a href="#inicio" data-go="inicio" class="is-on"><?php echo self::ic( 'home', 22 ); // phpcs:ignore ?><span>Inicio</span></a>
				<a href="#pedidos" data-go="pedidos"><?php echo self::ic( 'package', 22 ); // phpcs:ignore ?><span>Pedidos</span></a>
				<a href="#novedades" data-go="novedades"><?php echo self::ic( 'sparkles', 22 ); // phpcs:ignore ?><span>Novedades</span></a>
				<a href="#cobrar" data-go="cobrar"><?php echo self::ic( 'wallet', 22 ); // phpcs:ignore ?><span>Cobrar</span></a>
				<a href="#mas" data-go="mas"><?php echo self::ic( 'menu', 22 ); // phpcs:ignore ?><span>Más</span></a>
			</nav>
		</div>

		<!-- ==================== MODAL VALE DEL CLIENTE (08) ==================== -->
		<div id="cv2-vale-modal" class="cv2-modal-bg" hidden>
			<div class="cv2-modal" role="dialog" aria-modal="true" aria-labelledby="cv2-vale-num">
				<div class="cv2-vale-head">
					<div>
						<img src="<?php echo esc_url( $logo_cream ); ?>" alt="Casa Viva">
						<div id="cv2-vale-num" style="font-size:13px;opacity:.85;margin-top:4px">Vale #</div>
					</div>
					<button type="button" class="cv2-vale-close" data-close-modal aria-label="Cerrar"><?php echo self::ic( 'x', 18 ); // phpcs:ignore ?></button>
				</div>
				<div class="cv2-vale-body">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
						<span class="cv2-pill cv2-pill-ok">✓ Confirmado</span>
						<span id="cv2-vale-date" class="cv2-micro"></span>
					</div>
					<div style="margin-bottom:14px">
						<div class="cv2-micro">Cliente</div>
						<div id="cv2-vale-client" style="font-size:15px;font-weight:500;margin-bottom:6px"></div>
						<div class="cv2-micro">Entrega</div>
						<div id="cv2-vale-addr" style="font-size:13.5px;color:var(--cv-text-2)"></div>
					</div>
					<div id="cv2-vale-items" style="border-top:1px solid var(--cv-sep)"></div>
					<div class="cv2-vale-total">
						<span>Total a pagar</span>
						<span id="cv2-vale-total-usd"></span>
					</div>
					<div id="cv2-vale-total-cup" class="cv2-micro" style="text-align:right;margin-bottom:16px"></div>
					<div class="cv2-btn-row">
						<a id="cv2-vale-wa" class="cv2-btn cv2-btn-sm" href="#" target="_blank" rel="noopener">Enviar WhatsApp</a>
						<button type="button" id="cv2-vale-save" class="cv2-btn cv2-btn-sec cv2-btn-sm">Guardar imagen</button>
					</div>
				</div>
			</div>
		</div>

		<!-- ==================== MODAL INSTALAR APP (iOS / guía 2 pasos) ==================== -->
		<div id="cv2-install-modal" class="cv2-modal-bg" hidden>
			<div class="cv2-modal" role="dialog" aria-modal="true">
				<div class="cv2-vale-body">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
						<h2 class="cv2-h2">Instalar Casa Viva</h2>
						<button type="button" class="cv2-back" data-close-modal aria-label="Cerrar"><?php echo self::ic( 'x', 18 ); // phpcs:ignore ?></button>
					</div>
					<p class="cv2-muted" style="margin-bottom:12px">Agrégala a tu pantalla de inicio en 2 pasos:</p>
					<div class="cv2-card" style="margin-bottom:14px">
						<p style="margin-bottom:8px"><strong>1.</strong> Toca el botón <strong>Compartir</strong> (o el menú ⋮ del navegador).</p>
						<p><strong>2.</strong> Elige <strong>«Añadir a pantalla de inicio»</strong> o <strong>«Instalar aplicación»</strong>.</p>
					</div>
					<button type="button" class="cv2-btn cv2-btn-full cv2-btn-sm" data-close-modal>Entendido</button>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	// =========================================================================
	// Login Screen (04-login)
	// =========================================================================
	private static function render_login( string $error = '' ): string {
		$logo_dark = CVD_URL . 'assets/logo-casa-viva-oscuro.svg';
		$login_err = $error;
		if ( ! $login_err && isset( $_GET['login'] ) && 'failed' === sanitize_key( (string) $_GET['login'] ) ) {
			$login_err = 'Usuario o contraseña incorrectos. Intenta de nuevo.';
		}
		ob_start();
		?>
		<main class="cv2-login-wrap">
			<img class="cv2-login-logo" src="<?php echo esc_url( $logo_dark ); ?>" alt="Casa Viva">
			<h1 class="cv2-login-title" style="margin-bottom:22px">Área de Gestoras</h1>

			<?php if ( $login_err ) : ?>
				<div class="cv2-login-err" role="alert"><?php echo esc_html( $login_err ); ?></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( wp_login_url() ); ?>">
				<div class="cv2-field">
					<label for="cv2-user">Usuario, correo o móvil de WhatsApp</label>
					<input id="cv2-user" class="cv2-input" type="text" name="log" autocomplete="username" autocapitalize="none" required placeholder="tu.usuario o 54056173">
				</div>
				<div class="cv2-field">
					<label for="cv2-pass">Contraseña</label>
					<div class="cv2-input-wrap">
						<input id="cv2-pass" class="cv2-input" style="padding-right:48px" type="password" name="pwd" autocomplete="current-password" required placeholder="••••••••">
						<button type="button" class="cv2-eye" data-cv2-eye aria-label="Mostrar contraseña"><?php echo self::ic( 'eye', 18 ); // phpcs:ignore ?></button>
					</div>
				</div>
				<input type="hidden" name="rememberme" value="forever">
				<?php $redir_tab = sanitize_key( (string) ( $_GET['cvd_tab'] ?? $_GET['tab'] ?? '' ) ); $redir_url = $redir_tab ? add_query_arg( 'cvd_tab', $redir_tab, home_url( '/area-gestoras/' ) ) : home_url( '/area-gestoras/' ); ?>
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redir_url ); ?>">
				<input type="hidden" name="cvd_access_role" value="gestoras">
				<button type="submit" class="cv2-btn cv2-btn-full" style="margin-top:6px">Entrar</button>
			</form>

			<div style="text-align:center;margin-top:20px;display:flex;flex-direction:column;gap:10px">
				<a class="cv2-muted" href="<?php echo esc_url( wp_lostpassword_url( home_url( '/area-gestoras/' ) ) ); ?>">¿Olvidaste tu contraseña?</a>
				<a class="cv2-sec-action" href="<?php echo esc_url( home_url( '/registro-gestora/' ) ); ?>">Solicitar acceso</a>
			</div>
		</main>
		<?php
		return (string) ob_get_clean();
	}

	// =========================================================================
	// Data Helpers
	// =========================================================================
	private static function sub_header( string $title, string $back_view ): string {
		$logo_dark = CVD_URL . 'assets/logo-casa-viva-oscuro.svg';
		return '<header class="cv2-topbar"><div class="cv2-topbar-left">'
			. '<button type="button" class="cv2-back" data-go="' . esc_attr( $back_view ) . '" aria-label="Volver">' . self::ic( 'arrow-left', 19 ) . '</button>'
			. '<h1 class="cv2-h1">' . esc_html( $title ) . '</h1></div>'
			. '<img class="cv2-logo-subtle" src="' . esc_url( $logo_dark ) . '" alt="Casa Viva"></header>';
	}

	private static function order_view_model( WC_Order $order, float $rate ): array {
		$wc_status = $order->get_status();
		$op_status = sanitize_key( (string) $order->get_meta( '_cvd_operation_status', true ) );
		$del_status = class_exists( 'CVD_Delivery' ) ? sanitize_key( (string) CVD_Delivery::status( $order ) ) : sanitize_key( (string) $order->get_meta( '_cvd_delivery_status', true ) );
		$pickup = 'pickup' === (string) $order->get_meta( '_cvd_fulfillment_type', true );
		$cancelled = in_array( $wc_status, array( 'cancelled', 'refunded', 'failed' ), true );

		$delivered = 'completed' === $wc_status || in_array( $del_status, array( 'delivered', 'cash_returned', 'closed' ), true );
		$in_transit = ! $delivered && ( in_array( $del_status, array( 'picked_up', 'handed_over', 'on_the_way' ), true ) || ( $pickup && 'ready' === $op_status ) );
		$preparing = ! $delivered && ! $in_transit && in_array( $op_status, array( 'preparing', 'packing', 'ready' ), true );

		$step_index = 0;
		$status_label = 'Recibido';
		$pill_class = '';
		if ( $cancelled ) {
			$status_label = 'Cancelado';
			$pill_class = 'cv2-pill-err';
		} elseif ( $delivered ) {
			$step_index = 3;
			$status_label = 'Entregado';
			$pill_class = 'cv2-pill-ok';
		} elseif ( $in_transit ) {
			$step_index = 2;
			$status_label = $pickup ? 'Listo para recoger' : 'En camino';
			$pill_class = 'cv2-pill-accent';
		} elseif ( $preparing ) {
			$step_index = 1;
			$status_label = 'Preparándose';
			$pill_class = 'cv2-pill-warn';
		}

		$steps = $pickup
			? array( 'Recibido', 'Preparando', 'Listo tienda', 'Entregado' )
			: array( 'Recibido', 'Preparando', 'En camino', 'Entregado' );

		$items_vale = array();
		$thumb = wc_placeholder_img_src( 'thumbnail' );
		$first_title = 'Pedido #' . $order->get_order_number();
		$markup_total = 0.0;
		$idx = 0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) { continue; }
			$qty = max( 1, (int) $item->get_quantity() );
			$line_total = (float) $item->get_total();
			$snap = $item->get_meta( '_cvd_commission_snapshot', true );
			if ( is_array( $snap ) && isset( $snap['markup'] ) ) {
				$markup_total += max( 0.0, (float) $snap['markup'] );
			}
			if ( 0 === $idx ) {
				$first_title = wp_strip_all_tags( (string) $item->get_name() );
				$prod = $item->get_product();
				if ( $prod instanceof WC_Product && $prod->get_image_id() ) {
					$img = wp_get_attachment_image_url( $prod->get_image_id(), 'thumbnail' );
					if ( $img ) { $thumb = $img; }
				}
			}
			$items_vale[] = array(
				'name'         => wp_strip_all_tags( (string) $item->get_name() ),
				'qty'          => $qty,
				'client_total' => round( $line_total, 2 ),
			);
			$idx++;
		}
		if ( $idx > 1 ) {
			$first_title .= ' (+' . ( $idx - 1 ) . ')';
		}

		$client_total = round( (float) $order->get_total(), 2 );
		$base_total   = round( max( 0.0, $client_total - $markup_total ), 2 );
		$gain         = round( (float) $order->get_meta( '_cvd_commission_amount', true ), 2 );

		$messenger_name = '';
		$mid = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		if ( $mid ) {
			$mu = get_userdata( $mid );
			if ( $mu instanceof WP_User ) { $messenger_name = $mu->display_name; }
		}

		$client = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ?: 'Cliente';
		$addr   = trim( implode( ', ', array_filter( array( $order->get_shipping_address_1() ?: $order->get_billing_address_1(), $order->get_shipping_city() ?: $order->get_billing_city() ) ) ) );
		$created = $order->get_date_created();
		$date_str = $created ? self::short_date( $created->getTimestamp() ) : '';

		return array(
			'id'           => $order->get_id(),
			'number'       => (string) $order->get_order_number(),
			'date'         => $date_str,
			'client'       => $client,
			'thumb'        => $thumb,
			'title'        => $first_title,
			'group'        => $delivered ? 'delivered' : ( $cancelled ? 'all' : 'active' ),
			'cancelled'    => $cancelled,
			'status_label' => $status_label,
			'pill_class'   => $pill_class,
			'steps'        => $steps,
			'step_index'   => $step_index,
			'pickup'       => $pickup,
			'palla'        => class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::palla_live_for_order( $order ) : array( 'show' => false ),
			'messenger'    => $messenger_name,
			'base_total'   => $base_total,
			'markup'       => round( $markup_total, 2 ),
			'client_total' => $client_total,
			'gain'         => $gain,
			'vale'         => array(
				'number'       => (string) $order->get_order_number(),
				'date'         => $date_str,
				'client'       => $client,
				'address'      => $addr,
				'pickup'       => $pickup,
				'items'        => $items_vale,
				'client_total' => $client_total,
				'rate'         => $rate,
				'client_phone' => self::wa_phone( self::client_phone_raw( $order ) ),
			),
		);
	}

	private static function supplier_summary( int $user_id ): array {
		$out = array( 'show' => false, 'ready_usd' => 0.0, 'pending_usd' => 0.0, 'rows' => array() );
		if ( class_exists( 'CVD_Supplier_Split' ) && method_exists( 'CVD_Supplier_Split', 'owner_commissions' ) ) {
			$oc = CVD_Supplier_Split::owner_commissions( $user_id );
			if ( ! empty( $oc ) ) {
				$out['show']        = true;
				$out['ready_usd']   = (float) ( $oc['ready']['usd'] ?? 0 );
				$out['pending_usd'] = (float) ( $oc['pending']['usd'] ?? 0 );
			}
		}
		if ( class_exists( 'CVD_Bajo_Pedido_Owner' ) && CVD_Bajo_Pedido_Owner::owner_id() === $user_id ) {
			$out['show'] = true;
			$bp_orders = wc_get_orders( array(
				'limit'      => 20,
				'type'       => 'shop_order',
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_key'   => CVD_Bajo_Pedido_Owner::META_AMOUNT,
			) );
			foreach ( $bp_orders as $bo ) {
				if ( ! $bo instanceof WC_Order ) { continue; }
				$amt = (float) $bo->get_meta( CVD_Bajo_Pedido_Owner::META_AMOUNT, true );
				$st  = sanitize_key( (string) $bo->get_meta( CVD_Bajo_Pedido_Owner::META_STATUS, true ) );
				if ( $amt <= 0 || 'cancelled' === $st ) { continue; }
				$is_paid = 'approved' === $st || (bool) $bo->get_meta( CVD_Bajo_Pedido_Owner::META_PAYOUT, true );
				if ( $is_paid ) { $out['ready_usd'] += $amt; } else { $out['pending_usd'] += $amt; }
				$created  = $bo->get_date_created();
				$sup_name = '';
				if ( class_exists( 'CVD_Supplier_Split' ) ) {
					$sp = CVD_Supplier_Split::compute( $bo );
					$sup_name = trim( (string) ( $sp['supplier'] ?? '' ) );
				}
				if ( '' === $sup_name ) {
					$sup_name = trim( (string) $bo->get_meta( '_cvd_supplier_name', true ) );
				}
				$date_lbl = $created ? self::short_date( $created->getTimestamp() ) : '';
				$meta_lbl = $sup_name ? ( $date_lbl ? $date_lbl . ' · ' . $sup_name : $sup_name ) : ( $date_lbl ? $date_lbl . ' · Bajo pedido' : 'Bajo pedido' );
				$out['rows'][] = array(
					'label' => 'Pedido #' . $bo->get_order_number(),
					'meta'  => $meta_lbl,
					'usd'   => $amt,
					'paid'  => $is_paid,
				);
			}
		}
		return $out;
	}

	/** 3.16.1: aviso de login fallido a partir de ?login_error= */
	private static function login_error_from_query(): string {
		$code = isset( $_GET['login_error'] ) ? sanitize_key( wp_unslash( $_GET['login_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $code ) {
			return '';
		}
		$map = array(
			'incorrect_password' => 'Contraseña incorrecta. Revísala e inténtalo de nuevo, o toca «¿Olvidaste tu contraseña?».',
			'invalid_username'   => 'No encontramos ese usuario, correo o móvil. Revisa lo que escribiste o toca «¿Olvidaste tu contraseña?».',
			'invalid_email'      => 'No encontramos ese usuario, correo o móvil. Revisa lo que escribiste o toca «¿Olvidaste tu contraseña?».',
			'empty_username'     => 'Escribe tu usuario, correo o móvil de WhatsApp y tu contraseña.',
			'empty_password'     => 'Escribe tu contraseña.',
			'cvd_wrong_portal'   => 'Esta cuenta no pertenece al Área de Gestoras.',
		);
		return $map[ $code ] ?? 'No pudimos entrar. Revisa tus datos e inténtalo de nuevo.';
	}

	private static function login_from_gestoras(): bool {
		return isset( $_POST['cvd_access_role'] ) && 'gestoras' === sanitize_key( wp_unslash( $_POST['cvd_access_role'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/** 3.16.1: tras un fallo en el login de /area-gestoras/, volver allí con el código del error. */
	public static function login_failed_redirect( $username, $error = null ): void {
		if ( ! self::login_from_gestoras() ) {
			return;
		}
		$code = 'failed';
		if ( $error instanceof WP_Error ) {
			$codes = $error->get_error_codes();
			$code  = $codes ? sanitize_key( (string) $codes[0] ) : 'failed';
		}
		wp_safe_redirect( add_query_arg( 'login_error', $code, home_url( '/area-gestoras/' ) ) );
		exit;
	}

	/** 3.16.1: campos vacíos no disparan wp_login_failed; WordPress redirige con login=empty. */
	public static function empty_login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_Error && self::login_from_gestoras() ) {
			$codes = $user->get_error_codes();
			$code  = $codes ? sanitize_key( (string) $codes[0] ) : 'failed';
			return add_query_arg( 'login_error', $code, home_url( '/area-gestoras/' ) );
		}
		return $redirect_to;
	}

	/**
	 * 3.16.1: Mis precios empieza por los productos con precio propio de la gestora y sigue con los últimos.
	 *
	 * @param array $catalog Lista inicial (últimos productos).
	 */
	private static function prices_initial( int $user_id, array $catalog ): array {
		$stored = class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::stored_prices( $user_id ) : array();
		$custom = array();
		foreach ( (array) $stored as $pid => $price ) {
			if ( ! is_numeric( $price ) || (float) $price <= 0 ) { continue; }
			$prod = wc_get_product( (int) $pid );
			if ( ! $prod instanceof WC_Product || 'publish' !== get_post_status( $prod->get_id() ) ) { continue; }
			$item = self::price_item( $prod, $user_id );
			if ( $item ) { $custom[] = $item; }
		}
		$ids  = array_column( $custom, 'id' );
		$rest = array_values( array_filter( $catalog, static fn( $p ) => ! in_array( (int) $p['id'], $ids, true ) ) );
		return array_merge( $custom, $rest );
	}

	/** 3.16.1: datos de un producto para Mis precios (misma forma que catalog_products). */
	public static function price_item( WC_Product $prod, int $user_id ): ?array {
		$pid  = $prod->get_id();
		$base = (float) ( $prod->get_sale_price( 'edit' ) ?: $prod->get_regular_price( 'edit' ) ?: $prod->get_price( 'edit' ) );
		if ( $base <= 0 && $prod->is_type( 'variable' ) ) {
			$base = (float) $prod->get_variation_price( 'min', true );
		}
		if ( $base <= 0 ) { return null; }
		$stored = class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::stored_prices( $user_id ) : array();
		$custom = isset( $stored[ $pid ] ) && is_numeric( $stored[ $pid ] ) ? (float) $stored[ $pid ] : 0.0;
		$price  = $custom >= $base ? $custom : $base;
		$img    = $prod->get_image_id() ? wp_get_attachment_image_url( $prod->get_image_id(), 'woocommerce_thumbnail' ) : '';
		return array(
			'id'     => $pid,
			'name'   => wp_strip_all_tags( $prod->get_name() ),
			'base'   => round( $base, 2 ),
			'price'  => round( $price, 2 ),
			'custom' => $custom >= $base && $custom > 0,
			'image'  => $img ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ),
		);
	}

	private static function catalog_products( int $user_id, string $code, int $limit = 36 ): array {
		$stored = class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::stored_prices( $user_id ) : array();
		$products = wc_get_products( array(
			'status'       => 'publish',
			'stock_status' => 'instock',
			'orderby'      => 'modified',
			'order'        => 'DESC',
			'limit'        => $limit,
		) );
		$out = array();
		$placeholder = wc_placeholder_img_src( 'woocommerce_single' );
		foreach ( $products as $prod ) {
			if ( ! $prod instanceof WC_Product ) { continue; }
			$pid  = $prod->get_id();
			$base = (float) ( $prod->get_sale_price( 'edit' ) ?: $prod->get_regular_price( 'edit' ) ?: $prod->get_price( 'edit' ) );
			if ( $base <= 0 ) { continue; }
			$custom = isset( $stored[ $pid ] ) && is_numeric( $stored[ $pid ] ) ? (float) $stored[ $pid ] : 0.0;
			$price  = $custom >= $base ? $custom : $base;

			// Imágenes reales (principal + galería)
			$imgs = array();
			if ( $prod->get_image_id() ) {
				$main = wp_get_attachment_image_url( $prod->get_image_id(), 'large' );
				if ( $main ) { $imgs[] = $main; }
			}
			foreach ( $prod->get_gallery_image_ids() as $gid ) {
				$gu = wp_get_attachment_image_url( $gid, 'large' );
				if ( $gu && ! in_array( $gu, $imgs, true ) ) { $imgs[] = $gu; }
			}
			if ( ! $imgs ) { $imgs[] = $placeholder; }

			$is_bp = class_exists( 'CVD_Costs' ) && method_exists( 'CVD_Costs', 'is_bajo_pedido' ) && CVD_Costs::is_bajo_pedido( $prod );
			$avail = $is_bp ? 'Encargo 24 h' : 'En tienda · Hoy';
			$comm  = round( $base * 0.05, 2 ); // estimación conservadora de comisión base tienda

			$out[] = array(
				'id'     => $pid,
				'name'   => wp_strip_all_tags( $prod->get_name() ),
				'base'   => round( $base, 2 ),
				'price'  => round( $price, 2 ),
				'comm'   => $comm,
				'image'  => $imgs[0],
				'images' => array_slice( $imgs, 0, 8 ),
				'avail'  => $avail,
				'url'       => add_query_arg( 'ref', $code, get_permalink( $pid ) ),
				'video_url' => class_exists( 'CVD_Gestora_Hub' ) ? CVD_Gestora_Hub::product_video_url( $prod ) : '',
			);
		}
		return $out;
	}

	private static function clients_from_orders( array $orders ): array {
		$map = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) { continue; }
			if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) { continue; }
			$phone = self::wa_phone( self::client_phone_raw( $order ) );
			$name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ?: 'Cliente';
			$key   = $phone ?: strtolower( $name );
			$created = $order->get_date_created();
			$date = $created ? self::short_date( $created->getTimestamp() ) : '';
			if ( ! isset( $map[ $key ] ) ) {
				$map[ $key ] = array( 'name' => $name, 'phone' => $phone, 'orders' => 0, 'last' => $date );
			}
			$map[ $key ]['orders']++;
		}
		return array_values( $map );
	}

	/** Móvil en formato internacional para wa.me (sin +, espacios ni guiones). '' si no hay número usable. */
	public static function wa_phone( string $raw ): string {
		$d = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $d ) || '' === $d ) { return ''; }
		if ( str_starts_with( $d, '00' ) ) { $d = substr( $d, 2 ); }
		if ( str_starts_with( $d, '053' ) ) { $d = substr( $d, 1 ); }
		if ( 8 === strlen( $d ) && in_array( $d[0], array( '5', '6' ), true ) ) { $d = '53' . $d; }
		return strlen( $d ) >= 10 ? $d : '';
	}

	private static function client_phone_raw( WC_Order $order ): string {
		foreach ( array( (string) $order->get_meta( '_cvd_whatsapp_verified', true ), (string) $order->get_billing_phone(), (string) $order->get_shipping_phone() ) as $p ) {
			if ( '' !== self::wa_phone( $p ) ) { return $p; }
		}
		return '';
	}

	private static function fmt_usd( float $amount ): string {
		return '$' . number_format( $amount, 2, ',', '.' ) . ' USD';
	}

	private static function fmt_cup( float $amount ): string {
		return number_format( round( $amount ), 0, ',', '.' ) . ' CUP';
	}

	private static function short_date( int $ts ): string {
		$meses = array( 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		$m = (int) wp_date( 'n', $ts );
		return wp_date( 'j', $ts ) . ' ' . ( $meses[ $m - 1 ] ?? '' );
	}

	private static function initials( string $name ): string {
		$parts = preg_split( '/\s+/u', trim( $name ) ) ?: array();
		$a = mb_strtoupper( mb_substr( (string) ( $parts[0] ?? 'C' ), 0, 1 ) );
		$b = mb_strtoupper( mb_substr( (string) ( $parts[1] ?? '' ), 0, 1 ) );
		return $a . $b;
	}

	private static function referral_code( WP_User $user ): string {
		$code = (string) get_user_meta( $user->ID, '_cvd_referral_code', true );
		return $code ?: 'CV' . $user->ID . strtoupper( substr( preg_replace( '/[^A-Z0-9]/i', '', $user->user_login ), 0, 8 ) );
	}

	/** Iconos vectoriales limpios estilo Lucide (trazo 1.5px) */
	private static function rate_bits( array $r ): array {
		$n    = static fn( float $v ): string => rtrim( rtrim( number_format( $v, 2, ',', '.' ), '0' ), ',' );
		$bits = array();
		if ( ! empty( $r['eur'] ) ) { $bits['Euro'] = 1.0 === (float) $r['eur'] ? '1:1' : '×' . $n( (float) $r['eur'] ); }
		if ( ! empty( $r['clasica'] ) ) { $bits['Tarjeta clásica'] = '×' . $n( (float) $r['clasica'] ); }
		if ( ! empty( $r['zelle'] ) ) { $bits['Zelle'] = 1.0 === (float) $r['zelle'] ? '1:1' : '×' . $n( (float) $r['zelle'] ); }
		if ( isset( $r['paypal_pct'] ) && null !== $r['paypal_pct'] ) { $bits['PayPal'] = '+' . $n( (float) $r['paypal_pct'] ) . '%'; }
		return $bits;
	}

	private static function rate_when( int $ts ): string {
		$tz = wp_timezone();
		return wp_date( 'j M · g:i a', $ts, $tz );
	}

	private static function ic( string $name, int $size = 20 ): string {
		$paths = array(
			'home'           => '<path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/><path d="M9 21v-6a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v6"/>',
			'package'        => '<path d="M12 2L3 7v10l9 5 9-5V7l-9-5z"/><path d="M3 7l9 5 9-5"/><path d="M12 12v10"/>',
			'sparkles'       => '<path d="M12 3l1.8 4.8L19 9.5l-5.2 1.7L12 16l-1.8-4.8L5 9.5l5.2-1.7L12 3z"/><path d="M5 3v4M3 5h4M19 17v4M17 19h4"/>',
			'wallet'         => '<rect x="2" y="5" width="20" height="14" rx="3"/><path d="M16 12h4"/>',
			'menu'           => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
			'arrow-up-right' => '<path d="M7 17L17 7"/><path d="M7 7h10v10"/>',
			'arrow-left'     => '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
			'chevron-right'  => '<path d="M9 18l6-6-6-6"/>',
			'receipt'        => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1-2-1z"/><path d="M8 7h8M8 11h8M8 15h5"/>',
			'bell'           => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
			'download'       => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
			'copy'           => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'edit'           => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
			'search'         => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
			'tag'            => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1"/>',
			'store'          => '<path d="M3 9l1.5-5h15L21 9"/><path d="M3 9v11h18V9"/><path d="M9 20v-6h6v6"/>',
			'users'          => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'image'          => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
			'briefcase'      => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>',
			'calculator'     => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 6h8M8 10h2M12 10h2M16 10h0M8 14h2M12 14h2M16 14h0M8 18h2M12 18h4"/>',
			'truck'          => '<rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
			'shield'         => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
			'message'        => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
			'book'           => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'user-plus'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/>',
			'user'           => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			'help'           => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><circle cx="12" cy="17" r=".5"/>',
			'log-out'        => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
			'eye'            => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
			'x'              => '<path d="M18 6L6 18M6 6l12 12"/>',
			'camera'         => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
			'credit-card'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
		);
		$p = $paths[ $name ] ?? '';
		return '<svg class="cv2-ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg>';
	}

	/** Lo más vendido en toda la tienda (30 días); si aún no hay ventas, favoritos en stock. */
	public static function top_products( int $limit = 5 ): array {
		$cached = get_transient( self::TOP_CACHE );
		if ( is_array( $cached ) ) { return $cached; }
		$qty = array();
		$orders = wc_get_orders( array( 'limit' => 400, 'type' => 'shop_order', 'status' => array( 'processing', 'completed', 'on-hold' ), 'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ) ) );
		foreach ( $orders as $order ) {
			foreach ( $order->get_items( 'line_item' ) as $item ) {
				$pid = (int) $item->get_product_id();
				if ( $pid ) { $qty[ $pid ] = ( $qty[ $pid ] ?? 0 ) + max( 1, (int) $item->get_quantity() ); }
			}
		}
		arsort( $qty );
		$items = array();
		foreach ( array_keys( $qty ) as $pid ) {
			$row = self::product_row( (int) $pid, (int) $qty[ $pid ] );
			if ( $row ) { $items[] = $row; }
			if ( count( $items ) >= $limit ) { break; }
		}
		$label = 'Últimos 30 días';
		if ( count( $items ) < 3 ) {
			$label = 'Favoritos';
			$items = array();
			$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => $limit * 3, 'fields' => 'ids', 'meta_key' => 'total_sales', 'orderby' => 'meta_value_num', 'order' => 'DESC', 'no_found_rows' => true ) );
			foreach ( $ids as $pid ) {
				$product = wc_get_product( $pid );
				if ( ! $product || ! $product->is_in_stock() ) { continue; }
				$row = self::product_row( (int) $pid, 0 );
				if ( $row ) { $items[] = $row; }
				if ( count( $items ) >= $limit ) { break; }
			}
		}
		$result = array( 'label' => $label, 'items' => $items );
		set_transient( self::TOP_CACHE, $result, 30 * MINUTE_IN_SECONDS );
		return $result;
	}

	private static function product_row( int $pid, int $qty ): ?array {
		$product = wc_get_product( $pid );
		if ( ! $product || 'publish' !== $product->get_status() ) { return null; }
		return array(
			'id'    => $pid,
			'name'  => $product->get_name(),
			'qty'   => $qty,
			'price' => (float) $product->get_price(),
			'image' => (string) get_the_post_thumbnail_url( $pid, 'thumbnail' ),
			'url'   => (string) get_permalink( $pid ),
		);
	}

	private static function top_for_gestora( array $p, int $user_id, string $code ): array {
		$product = wc_get_product( $p['id'] );
		$base = (float) $p['price'];
		$stored = class_exists( 'CVD_Gestora_Store' ) ? CVD_Gestora_Store::stored_prices( $user_id ) : array();
		$markup = (float) get_user_meta( $user_id, '_cvd_global_markup_percent', true );
		$hers = isset( $stored[ $p['id'] ] ) && '' !== $stored[ $p['id'] ] ? (float) $stored[ $p['id'] ] : $base * ( 1 + $markup / 100 );
		$type = $product ? sanitize_key( (string) $product->get_meta( '_cvd_commission_type', true ) ) : '';
		$value = $product ? $product->get_meta( '_cvd_commission_value', true ) : '';
		if ( '' === $type && '' === $value ) {
			$user_rate = get_user_meta( $user_id, '_cvd_commission_rate', true );
			$rate = '' !== $user_rate ? (float) $user_rate : (float) get_option( 'cvd_default_commission_rate', 13 );
			$commission = $base * $rate / 100;
		} else {
			$commission = 'fixed' === $type ? (float) $value : $base * (float) $value / 100;
		}
		$p['price_for_her'] = round( $hers, 2 );
		$p['earn'] = round( $commission + max( 0, $hers - $base ), 2 );
		$p['link'] = add_query_arg( 'ref', $code, $p['url'] );
		return $p;
	}

	private static function avail_tag_v2( int $pid ): string {
		if ( ! class_exists( 'CVD_Departments' ) ) { return ''; }
		return CVD_Departments::is_bajo_pedido_id( $pid )
			? '<span class="cv2-avail-tag is-24h">Encargo 24 h</span>'
			: '<span class="cv2-avail-tag">En tienda</span>';
	}
}
