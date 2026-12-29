<?php

defined( 'ABSPATH' ) || exit;

/**
 * Área de Gestoras v2: PWA manifest, endpoints Web Push (/wp-json/cvd/v1/push/*)
 * y los 7 disparadores automáticos con emojis y deep-links reales.
 */
final class CVD_Gestora_Push {

	/** @var array<int, bool> */
	private static array $payout_push_sent = array();

	/** @var array<string, bool> */
	private static array $order_push_sent = array();

	/** Devuelve true si la gestora tiene al menos una suscripción Web Push activa. */
	public static function has_active_push( int $user_id ): bool {
		return $user_id > 0 && class_exists( 'CVD_Web_Push' ) && CVD_Web_Push::subscription_count( $user_id ) > 0;
	}

	/** Indica si el push de retiro pagado se envió con éxito (sent > 0) en esta petición. */
	public static function payout_push_sent( int $payout_id ): bool {
		return ! empty( self::$payout_push_sent[ $payout_id ] );
	}

	/** Indica si un push de pedido se envió con éxito (sent > 0) en esta petición. */
	public static function order_push_sent( int $order_id, string $key ): bool {
		return ! empty( self::$order_push_sent[ $order_id . ':' . sanitize_key( $key ) ] );
	}

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );

		// 1. 🛍️ Nuevo pedido asignado a gestora
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'on_new_order' ), 90, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 90, 4 );

		// 2, 3, 4, 5. 📦 Preparándose · 🛵 En camino / 🏪 Listo para recoger · ✅ Entregado · ⚠️ Demora/Incidencia
		add_action( 'cvd_order_transition_observed', array( __CLASS__, 'on_order_transition' ), 90, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_order_meta_updated' ), 90, 4 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_order_meta_updated' ), 90, 4 );
		add_action( 'cvd_order_delay_alert', array( __CLASS__, 'on_delay_alert' ), 90, 2 );

		// 6. 💸 Retiro marcado pagado
		add_action( 'cvd_payout_transitioned', array( __CLASS__, 'on_payout_transitioned' ), 5, 2 );

		// 7. ✨ Producto publicado (agrupado en cola anti-fatiga)
		add_action( 'transition_post_status', array( __CLASS__, 'on_product_transition' ), 90, 3 );

		// Ronda 3: catálogo agrupado (agotado, restock, últimas unidades, precio)
		add_filter( 'update_post_metadata', array( __CLASS__, 'watch_stock_status' ), 10, 5 );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_stock_quantity' ), 90, 1 );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_stock_quantity' ), 90, 1 );
		add_action( 'woocommerce_before_product_object_save', array( __CLASS__, 'remember_price_before' ), 90, 1 );
		add_action( 'woocommerce_after_product_object_save', array( __CLASS__, 'on_price_after_save' ), 90, 1 );

		// 🤝 Nuevo gestor en tu equipo (meta _cvd_invited_by; se avisa al aprobarse)
		add_action( 'added_user_meta', array( __CLASS__, 'on_invited_by_meta' ), 90, 4 );
		add_action( 'updated_user_meta', array( __CLASS__, 'on_account_status_meta' ), 90, 4 );
		add_action( 'added_user_meta', array( __CLASS__, 'on_account_status_meta' ), 90, 4 );

		// 💰 Saldo listo para cobrar
		add_action( 'updated_post_meta', array( __CLASS__, 'on_commission_meta' ), 90, 4 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_commission_meta' ), 90, 4 );

		// 💵 Cambio de tasa USD/CUP
		add_action( 'update_option_cvd_daily_rates', array( __CLASS__, 'on_rate_updated' ), 90, 2 );

		// Colas y tareas programadas
		add_action( 'init', array( __CLASS__, 'schedule_jobs' ), 30 );
		add_action( self::FLUSH_HOOK, array( __CLASS__, 'flush_catalog_queue' ) );
		add_action( 'cvd_gestora_push_rate', array( __CLASS__, 'flush_rate' ) );
		add_action( self::PICKUP_HOOK, array( __CLASS__, 'scan_pickup_reminders' ) );
		add_action( self::TEAM_HOOK, array( __CLASS__, 'scan_team_bonus' ) );
		add_action( self::WEEKLY_HOOK, array( __CLASS__, 'send_weekly_summary' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
	}

	public static function routes(): void {
		register_rest_route( 'cvd/v1', '/gestora/manifest', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'manifest' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'cvd/v1', '/push/subscribe', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'subscribe' ),
			'permission_callback' => array( 'CVD_Web_Push', 'can_subscribe' ),
		) );

		register_rest_route( 'cvd/v1', '/push/unsubscribe', array(
			'methods'             => array( 'POST', 'DELETE' ),
			'callback'            => array( __CLASS__, 'unsubscribe' ),
			'permission_callback' => array( 'CVD_Web_Push', 'can_subscribe' ),
		) );

		register_rest_route( 'cvd/v1', '/push/test', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'test_push' ),
			'permission_callback' => array( 'CVD_Web_Push', 'can_subscribe' ),
		) );

		register_rest_route( 'cvd/v1', '/gestora/notifications', array(
			'methods'             => 'GET',
			'callback'            => class_exists( 'CVD_Gestora_Hub' ) ? array( 'CVD_Gestora_Hub', 'rest_notifications' ) : array( 'CVD_Web_Push', 'notifications' ),
			'permission_callback' => array( 'CVD_Web_Push', 'can_subscribe' ),
		) );
	}

	public static function manifest(): WP_REST_Response {
		$icon192  = class_exists( 'CVD_PWA' ) ? CVD_PWA::icon_url( 'cv-icon-192.png' ) : CVD_URL . 'assets/pwa/cv-icon-192.png';
		$icon512  = class_exists( 'CVD_PWA' ) ? CVD_PWA::icon_url( 'cv-icon-512.png' ) : CVD_URL . 'assets/pwa/cv-icon-512.png';
		$maskable = class_exists( 'CVD_PWA' ) ? CVD_PWA::icon_url( 'cv-icon-maskable-512.png' ) : CVD_URL . 'assets/pwa/cv-icon-maskable-512.png';
		$data = array(
			'id'               => '/area-gestoras/',
			'name'             => 'Casa Viva Gestoras',
			'short_name'       => 'Casa Viva',
			'description'      => 'Área de Gestoras de Casa Viva: pedidos, ganancias y catálogo listo para publicar.',
			'lang'             => 'es',
			'start_url'        => '/area-gestoras/',
			'scope'            => '/',
			'display'          => 'standalone',
			'background_color' => '#FFFFFF',
			'theme_color'      => '#0D3B45',
			'icons'            => array(
				array( 'src' => $icon192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
				array( 'src' => $icon512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
				array( 'src' => $maskable, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
			),
			'shortcuts'        => array(
				array( 'name' => 'Pedidos', 'url' => '/area-gestoras/#pedidos', 'icons' => array( array( 'src' => $icon192, 'sizes' => '192x192' ) ) ),
				array( 'name' => 'Novedades', 'url' => '/area-gestoras/#novedades', 'icons' => array( array( 'src' => $icon192, 'sizes' => '192x192' ) ) ),
				array( 'name' => 'Cobrar', 'url' => '/area-gestoras/#cobrar', 'icons' => array( array( 'src' => $icon192, 'sizes' => '192x192' ) ) ),
			),
		);
		$response = new WP_REST_Response( $data );
		$response->header( 'Content-Type', 'application/manifest+json; charset=UTF-8' );
		$response->header( 'Cache-Control', 'public, max-age=3600' );
		return $response;
	}

	public static function subscribe( WP_REST_Request $request ) {
		CVD_Web_Push::ensure_keys();
		$res = CVD_Web_Push::subscribe( $request );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( array(
			'subscribed' => true,
			'count'      => CVD_Web_Push::subscription_count( get_current_user_id() ),
		) );
	}

	public static function unsubscribe( WP_REST_Request $request ): WP_REST_Response {
		return CVD_Web_Push::unsubscribe( $request );
	}

	public static function test_push( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		CVD_Web_Push::ensure_keys();
		$uid  = get_current_user_id();
		$sent = CVD_Web_Push::notify_gestora(
			$uid,
			0,
			'gestora_test',
			'✨ Avisos activados en Casa Viva',
			'Te avisaremos aquí cuando entren pedidos, cambien de estado, paguemos tu retiro o lleguen novedades.',
			home_url( '/area-gestoras/#novedades' ),
			true
		);
		return rest_ensure_response( array(
			'ok'                 => true,
			'sent'               => $sent,
			'public_key_present' => '' !== CVD_Web_Push::public_key(),
			'subscriptions'      => CVD_Web_Push::subscription_count( $uid ),
		) );
	}

	// ------------------------------------------------------------------ Helpers

	private static function gestora_owner_id( WC_Order $order ): int {
		$uid = absint( $order->get_meta( '_cvd_owner_user_id', true ) );
		if ( ! $uid ) { return 0; }
		if ( class_exists( 'CVD_Delivery' ) && CVD_Delivery::is_test_order( $order ) ) { return 0; }
		$type = sanitize_key( (string) $order->get_meta( '_cvd_owner_type', true ) );
		if ( $type && 'gestora' !== $type ) { return 0; }
		return $uid;
	}

	private static function once( WC_Order $order, string $key ): bool {
		$meta = '_cvd_gpush_' . sanitize_key( $key );
		if ( $order->get_meta( $meta, true ) ) {
			return false;
		}
		$order->update_meta_data( $meta, current_time( 'mysql', true ) );
		$order->save_meta_data();
		return true;
	}

	private static function first_product_label( WC_Order $order ): string {
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product ) {
				return wp_strip_all_tags( (string) $item->get_name() );
			}
		}
		return 'Pedido #' . $order->get_order_number();
	}

	// ------------------------------------------------------------------ 7 Disparadores

	/** 1. 🛍️ Nuevo pedido asignado a gestora */
	public static function on_new_order( $order ): void {
		if ( ! $order instanceof WC_Order ) { $order = wc_get_order( absint( $order ) ); }
		if ( ! $order instanceof WC_Order ) { return; }
		$uid = self::gestora_owner_id( $order );
		if ( ! $uid || ! self::once( $order, 'new_order' ) ) { return; }
		$prod = self::first_product_label( $order );
		$num  = $order->get_order_number();
		CVD_Web_Push::notify_gestora(
			$uid,
			$order->get_id(),
			'gestora_new_order',
			'🛍️ Nuevo pedido #' . $num,
			$prod . ' · Total $' . number_format( (float) $order->get_total(), 2, ',', '.' ) . ' USD.',
			home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
		);
	}

	/** 1, 4, 5. Cambios de estado WooCommerce (processing, completed, cancelled, failed) */
	public static function on_order_status_changed( $order_id, $from = '', $to = '', $order = null ): void {
		$order_id = absint( $order_id );
		$to = sanitize_key( (string) $to );
		unset( $from );
		if ( ! $order instanceof WC_Order ) { $order = wc_get_order( $order_id ); }
		if ( ! $order instanceof WC_Order ) { return; }
		$uid = self::gestora_owner_id( $order );
		if ( ! $uid ) { return; }
		$num = $order->get_order_number();

		if ( in_array( $to, array( 'processing', 'on-hold' ), true ) ) {
			self::on_new_order( $order );
		} elseif ( 'completed' === $to && self::once( $order, 'completed' ) ) {
			$comm = (float) $order->get_meta( '_cvd_commission_amount', true );
			$msg  = $comm > 0
				? 'Entregado con éxito. Tu ganancia de $' . number_format( $comm, 2, ',', '.' ) . ' USD ya suma a tu saldo.'
				: 'El pedido fue entregado con éxito.';
			CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_delivered',
				'✅ Pedido #' . $num . ' entregado',
				$msg,
				home_url( '/area-gestoras/#inicio' )
			);
		} elseif ( in_array( $to, array( 'cancelled', 'failed' ), true ) && self::once( $order, 'issue_' . $to ) ) {
			$sent = CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_warning',
				'⚠️ Revisar pedido #' . $num,
				'El pedido pasó a ' . ( 'cancelled' === $to ? 'cancelado' : 'fallido' ) . '. Toca para ver los detalles.',
				home_url( '/area-gestoras/#pedidos-' . $order->get_id() ),
				self::has_active_push( $uid )
			);
			self::$order_push_sent[ $order->get_id() . ':issue_' . $to ] = ( $sent > 0 );
		}
	}

	/** 2, 3, 4, 5. Transiciones operativas y de mensajería (firma real: $order_id, $domain, $from, $to) */
	public static function on_order_transition( $order_or_id, $domain_or_event = '', $from = '', $to = '' ): void {
		unset( $from );
		$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( absint( $order_or_id ) );
		if ( ! $order instanceof WC_Order ) { return; }
		$domain = is_scalar( $domain_or_event ) ? sanitize_key( (string) $domain_or_event ) : '';
		if ( in_array( $domain, array( 'commission', 'payment' ), true ) ) {
			return;
		}
		$stage = '';
		if ( in_array( $domain, array( 'operation', 'delivery' ), true ) ) {
			$stage = is_scalar( $to ) ? sanitize_key( (string) $to ) : '';
		} else {
			$stage = is_scalar( $to ) && '' !== (string) $to ? sanitize_key( (string) $to ) : $domain;
		}
		if ( '' === $stage ) { return; }
		self::dispatch_for_stage( $order, $stage );
	}

	public static function on_order_meta_updated( $meta_id, $object_id, $meta_key = '', $meta_value = '' ): void {
		$object_id = absint( $object_id );
		$meta_key  = (string) $meta_key;
		unset( $meta_id );
		if ( ! in_array( $meta_key, array( '_cvd_operation_status', '_cvd_delivery_status' ), true ) ) {
			return;
		}
		$order = wc_get_order( $object_id );
		if ( ! $order instanceof WC_Order ) { return; }
		self::dispatch_for_stage( $order, sanitize_key( (string) $meta_value ) );
	}

	private static function dispatch_for_stage( WC_Order $order, string $stage ): void {
		$uid = self::gestora_owner_id( $order );
		if ( ! $uid ) { return; }
		$num    = $order->get_order_number();
		$pickup = 'pickup' === (string) $order->get_meta( '_cvd_fulfillment_type', true );

		// 2. 📦 Preparándose
		if ( in_array( $stage, array( 'preparing', 'packing' ), true ) && self::once( $order, 'preparing' ) ) {
			CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_preparing',
				'📦 Preparando pedido #' . $num,
				'La tienda ya está alistando ' . self::first_product_label( $order ) . '.',
				home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
			);
			return;
		}

		// 3a. 🏪 Listo para recoger en tienda
		if ( $pickup && 'ready' === $stage && self::once( $order, 'ready_pickup' ) ) {
			CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_pickup_ready',
				'🏪 Pedido #' . $num . ' listo para recoger',
				'Ya puede pasar el cliente a recogerlo en tienda.',
				home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
			);
			return;
		}

		// 3b. 🛵 En camino
		if ( ! $pickup && in_array( $stage, array( 'handed_over', 'picked_up', 'on_the_way' ), true ) && self::once( $order, 'en_camino' ) ) {
			CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_en_camino',
				'🛵 Pedido #' . $num . ' en camino',
				'El mensajero ya salió hacia la dirección del cliente.',
				home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
			);
			return;
		}

		// 4. ✅ Entregado
		if ( 'delivered' === $stage && self::once( $order, 'delivered' ) ) {
			CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_delivered',
				'✅ Pedido #' . $num . ' entregado',
				'El cliente ya recibió su pedido.',
				home_url( '/area-gestoras/#inicio' )
			);
			return;
		}

		// 5. ⚠️ Incidencia / Fallo
		if ( in_array( $stage, array( 'incident', 'failed', 'returned' ), true ) && self::once( $order, 'warn_' . $stage ) ) {
			CVD_Web_Push::notify_gestora(
				$uid,
				$order->get_id(),
				'gestora_warning',
				'⚠️ Aviso en pedido #' . $num,
				'Hay una novedad o demora con la entrega. Abre el pedido para revisarlo.',
				home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
			);
		}
	}

	/** 5b. ⚠️ Aviso explícito de demora (12h/16h/24h) */
	public static function on_delay_alert( $order_or_id, $hours = '' ): void {
		$hours = is_scalar( $hours ) ? (string) $hours : '';
		$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( absint( $order_or_id ) );
		if ( ! $order instanceof WC_Order ) { return; }
		$uid = self::gestora_owner_id( $order );
		if ( ! $uid || ! self::once( $order, 'delay_' . sanitize_key( $hours ?: 'alert' ) ) ) { return; }
		$num = $order->get_order_number();
		CVD_Web_Push::notify_gestora(
			$uid,
			$order->get_id(),
			'gestora_warning',
			'⚠️ Demora en pedido #' . $num,
			'Este pedido requiere seguimiento' . ( $hours ? ' (' . $hours . ')' : '' ) . '. Toca para revisarlo.',
			home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
		);
	}

	/** 6. 💸 Retiro marcado pagado */
	public static function on_payout_transitioned( $payout_id, $next = '' ): void {
		$payout_id = absint( $payout_id );
		$next      = is_scalar( $next ) ? sanitize_key( (string) $next ) : '';
		if ( ! $payout_id || 'paid' !== $next || ! class_exists( 'CVD_Payouts' ) ) { return; }
		$payout = CVD_Payouts::get( $payout_id );
		if ( ! $payout || empty( $payout['owner_user_id'] ) ) { return; }
		$uid  = absint( $payout['owner_user_id'] );
		$view = CVD_Payouts::view( $payout );
		$amt  = isset( $view['pay_text'] ) ? (string) $view['pay_text'] : ( '$' . number_format( (float) ( $payout['commission_usd'] ?? 0 ), 2, ',', '.' ) . ' USD' );
		$sent = CVD_Web_Push::notify_gestora(
			$uid,
			0,
			'gestora_payout_paid',
			'💸 ¡Tu retiro fue pagado!',
			'Liquidación completada por ' . $amt . '. Toca para ver tu historial.',
			home_url( '/area-gestoras/#cobrar' ),
			self::has_active_push( $uid )
		);
		self::$payout_push_sent[ $payout_id ] = ( $sent > 0 );
	}

	/** 7. ✨ Producto publicado o actualizado (con throttle/dedupe para no spammear en ediciones masivas) */
	public static function on_product_transition( string $new_status, string $old_status, WP_Post $post ): void {
		if ( 'product' !== $post->post_type || 'publish' !== $new_status ) { return; }
		if ( 'publish' === $old_status ) { return; } // lo cubre on_product_updated si hubo cambio real
		self::broadcast_product_news( (int) $post->ID, true );
	}

	/** Compatibilidad: las actualizaciones de producto ya no avisan por sí solas (solo cambios reales de precio, stock o estado). */
	public static function on_product_updated( int $product_id ): void {
		unset( $product_id );
	}

	public static function broadcast_product_news( int $product_id, bool $is_new = false ): void {
		if ( $is_new ) {
			self::enqueue_catalog( 'new', $product_id );
		}
	}

	/** @deprecated Ronda 3: el aviso inmediato se sustituyó por la cola agrupada. */
	private static function legacy_broadcast_product_news( int $product_id, bool $is_new = false ): void {
		// Dedupe por producto (15 min) + throttle global (30 min) para nunca spammear en cargas masivas
		if ( get_transient( 'cvd_gpush_prod_' . $product_id ) || get_transient( 'cvd_gpush_prod_global' ) ) {
			return;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product || ! $product->is_in_stock() ) { return; }
		$price = (float) $product->get_price();
		if ( $price <= 0 ) { return; }

		set_transient( 'cvd_gpush_prod_' . $product_id, 1, 15 * MINUTE_IN_SECONDS );
		set_transient( 'cvd_gpush_prod_global', 1, 30 * MINUTE_IN_SECONDS );

		// Solo avisar a gestoras con suscripción push activa (no recorre usuarios sin dispositivo)
		global $wpdb;
		$table = CVD_Web_Push::subscriptions_table();
		$user_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$table} WHERE failure_count < 5 AND user_agent NOT LIKE %s",
				$wpdb->esc_like( CVD_Web_Push::PALLA_DEVICE ) . '%'
			)
		);
		if ( ! $user_ids ) { return; }

		$title = $is_new
			? '✨ Nuevo producto: ' . wp_strip_all_tags( $product->get_name() )
			: '✨ Producto actualizado: ' . wp_strip_all_tags( $product->get_name() );
		$msg = 'Desde $' . number_format( $price, 2, ',', '.' ) . ' USD · Toca para bajar fotos y copiar el texto listo para publicar.';
		$url = home_url( '/area-gestoras/#promo-' . $product_id );

		foreach ( $user_ids as $uid ) {
			$u = get_userdata( (int) $uid );
			if ( $u instanceof WP_User && CVD_Registration::is_approved_gestora( $u ) ) {
				CVD_Web_Push::notify_gestora( (int) $uid, 0, 'gestora_product_news', $title, $msg, $url, false );
			}
		}
	}

	// =====================================================================
	// Ronda 3: cola agrupada, horario silencioso y avisos nuevos
	// =====================================================================

	public const FLUSH_HOOK  = 'cvd_gestora_push_flush';
	public const PICKUP_HOOK = 'cvd_gestora_push_pickup';
	public const TEAM_HOOK   = 'cvd_gestora_push_team';
	public const WEEKLY_HOOK = 'cvd_gestora_push_weekly';
	private const QUEUE_OPTION = 'cvd_gpush_catalog_queue';
	private const BATCH_DELAY  = 240; // 4 minutos

	/** Modo seco para pruebas: no envía ningún push, solo registra lo que enviaría. */
	public static bool $dry_run = false;
	/** @var array<int, array<string, mixed>> */
	public static array $dry_log = array();
	/** @var array<int, array<string, string>> */
	private static array $price_before = array();

	public static function cron_schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) { $schedules = array(); }
		if ( ! isset( $schedules['cvd_weekly'] ) ) {
			$schedules['cvd_weekly'] = array( 'interval' => WEEK_IN_SECONDS, 'display' => 'Semanal (Casa Viva)' );
		}
		if ( ! isset( $schedules['cvd_half_hour'] ) ) {
			$schedules['cvd_half_hour'] = array( 'interval' => 30 * MINUTE_IN_SECONDS, 'display' => 'Cada 30 minutos (Casa Viva)' );
		}
		return $schedules;
	}

	public static function schedule_jobs(): void {
		if ( ! wp_next_scheduled( self::PICKUP_HOOK ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'cvd_half_hour', self::PICKUP_HOOK );
		}
		if ( ! wp_next_scheduled( self::TEAM_HOOK ) ) {
			wp_schedule_event( time() + 15 * MINUTE_IN_SECONDS, 'hourly', self::TEAM_HOOK );
		}
		if ( ! wp_next_scheduled( self::WEEKLY_HOOK ) ) {
			wp_schedule_event( self::next_weekly_ts(), 'cvd_weekly', self::WEEKLY_HOOK );
		}
	}

	private static function havana(): DateTimeZone {
		return new DateTimeZone( 'America/Havana' );
	}

	/** 21:00–08:00 hora Cuba. */
	public static function is_quiet_hours( ?int $ts = null ): bool {
		$d = ( new DateTimeImmutable( '@' . ( $ts ?? time() ) ) )->setTimezone( self::havana() );
		$h = (int) $d->format( 'G' );
		return $h >= 21 || $h < 8;
	}

	/** Próximas 08:00 Cuba (hoy si aún no son las 08:00, si no mañana). */
	public static function next_morning_ts( ?int $ts = null ): int {
		$d = ( new DateTimeImmutable( '@' . ( $ts ?? time() ) ) )->setTimezone( self::havana() );
		$target = $d->setTime( 8, 0, 0 );
		if ( $d >= $target ) { $target = $target->modify( '+1 day' ); }
		return $target->getTimestamp();
	}

	public static function next_weekly_ts( ?int $ts = null ): int {
		$d = ( new DateTimeImmutable( '@' . ( $ts ?? time() ) ) )->setTimezone( self::havana() );
		$target = $d->setTime( 8, 30, 0 );
		if ( '1' !== $d->format( 'N' ) || $d >= $target ) {
			$target = $d->modify( 'next monday' )->setTime( 8, 30, 0 );
		}
		return $target->getTimestamp();
	}

	private static function send_push( int $uid, int $order_id, string $type, string $title, string $msg, string $url ): int {
		if ( self::$dry_run ) {
			self::$dry_log[] = array( 'uid' => $uid, 'type' => $type, 'title' => $title, 'msg' => $msg, 'url' => $url );
			return 1;
		}
		if ( ! class_exists( 'CVD_Web_Push' ) ) { return 0; }
		return (int) CVD_Web_Push::notify_gestora( $uid, $order_id, $type, $title, $msg, $url, false );
	}

	/** @return int[] gestoras aprobadas con Push activo */
	private static function push_gestoras(): array {
		if ( ! class_exists( 'CVD_Web_Push' ) ) { return array(); }
		global $wpdb;
		$table = CVD_Web_Push::subscriptions_table();
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$table} WHERE failure_count < 5 AND user_agent NOT LIKE %s",
				$wpdb->esc_like( CVD_Web_Push::PALLA_DEVICE ) . '%'
			)
		);
		$out = array();
		foreach ( (array) $ids as $uid ) {
			$u = get_userdata( (int) $uid );
			if ( $u instanceof WP_User && class_exists( 'CVD_Registration' ) && CVD_Registration::is_approved_gestora( $u ) ) {
				$out[] = (int) $uid;
			}
		}
		return $out;
	}

	private static function catalog_product( int $product_id ): ?WC_Product {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) { return null; }
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
		}
		if ( ! $product instanceof WC_Product || 'publish' !== $product->get_status() ) { return null; }
		return $product;
	}

	// ---------------------------------------------------------- Cola agrupada

	public static function enqueue_catalog( string $kind, int $product_id, array $extra = array() ): void {
		if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) { return; }
		$product = self::catalog_product( $product_id );
		if ( ! $product ) { return; }
		$kind = sanitize_key( $kind );
		if ( ! in_array( $kind, array( 'new', 'out', 'restock', 'low', 'price' ), true ) ) { return; }
		$pid = $product->get_id();
		if ( 'new' === $kind && ( ! $product->is_in_stock() || (float) $product->get_price() <= 0 ) ) { return; }

		$queue = get_option( self::QUEUE_OPTION, array() );
		if ( ! is_array( $queue ) ) { $queue = array(); }
		$queue[ $kind ] = isset( $queue[ $kind ] ) && is_array( $queue[ $kind ] ) ? $queue[ $kind ] : array();
		$queue[ $kind ][ $pid ] = array_merge(
			array( 'name' => wp_strip_all_tags( $product->get_name() ), 'price' => (float) $product->get_price() ),
			$extra
		);
		// Un producto que se agota ya no cuenta como novedad/restock pendiente, y al revés.
		if ( 'out' === $kind ) {
			unset( $queue['restock'][ $pid ], $queue['low'][ $pid ], $queue['new'][ $pid ] );
		} elseif ( 'restock' === $kind ) {
			unset( $queue['out'][ $pid ] );
		}
		update_option( self::QUEUE_OPTION, $queue, false );
		self::schedule_flush();
	}

	private static function schedule_flush(): void {
		$when = self::is_quiet_hours() ? self::next_morning_ts() : time() + self::BATCH_DELAY;
		$next = wp_next_scheduled( self::FLUSH_HOOK );
		if ( $next && $next <= $when ) { return; }
		if ( $next ) { wp_unschedule_event( $next, self::FLUSH_HOOK ); }
		wp_schedule_single_event( $when, self::FLUSH_HOOK );
	}

	/** Construye los mensajes agrupados de la cola (1 producto = nombre + enlace directo; 2+ = 1 solo aviso). */
	public static function build_catalog_messages( array $queue ): array {
		$defs = array(
			'new'     => array( '✨', 'Nuevo producto: %s', '✨ %d productos nuevos listos para promocionar', home_url( '/area-gestoras/#novedades' ) ),
			'out'     => array( '🚫', '🚫 Producto agotado: %s', '🚫 %d productos se agotaron — toca para ver cuáles', home_url( '/area-gestoras/#novedades' ) ),
			'restock' => array( '🔄', '🔄 Volvió a entrar stock: %s', '🔄 %d productos volvieron a tener stock', home_url( '/area-gestoras/#novedades' ) ),
			'low'     => array( '🔥', '🔥 Últimas unidades: %s', '🔥 %d productos con últimas unidades', home_url( '/area-gestoras/#novedades' ) ),
			'price'   => array( '🏷️', '🏷️ Cambió el precio: %s', '🏷️ Cambió el precio de %d productos', home_url( '/area-gestoras/#novedades' ) ),
		);
		$messages = array();
		foreach ( $defs as $kind => $def ) {
			$items = isset( $queue[ $kind ] ) && is_array( $queue[ $kind ] ) ? $queue[ $kind ] : array();
			$n = count( $items );
			if ( 0 === $n ) { continue; }
			if ( 1 === $n ) {
				$pid  = (int) array_key_first( $items );
				$item = reset( $items );
				$name = (string) ( $item['name'] ?? ( 'Producto #' . $pid ) );
				$title = sprintf( $def[1], $name );
				if ( 'price' === $kind && isset( $item['old'], $item['new'] ) ) {
					$body = 'Antes $' . number_format( (float) $item['old'], 2, ',', '.' ) . ' · Ahora $' . number_format( (float) $item['new'], 2, ',', '.' ) . ' USD.';
				} elseif ( 'low' === $kind && isset( $item['qty'] ) ) {
					$body = 'Quedan ' . (int) $item['qty'] . '. Toca para bajar fotos y copiar el texto.';
				} elseif ( 'out' === $kind ) {
					$body = 'Ya no está disponible. Revisa tu catálogo antes de ofrecerlo.';
				} else {
					$body = 'Desde $' . number_format( (float) ( $item['price'] ?? 0 ), 2, ',', '.' ) . ' USD · Toca para bajar fotos y copiar el texto.';
				}
				$url = in_array( $kind, array( 'out' ), true ) ? $def[3] : home_url( '/area-gestoras/#promo-' . $pid );
			} else {
				$title = sprintf( $def[2], $n );
				$names = array_slice( array_map( static fn( $i ) => (string) ( $i['name'] ?? '' ), array_values( $items ) ), 0, 3 );
				$body  = implode( ' · ', array_filter( $names ) ) . ( $n > 3 ? '…' : '' );
				$url   = $def[3];
			}
			$messages[] = array( 'kind' => $kind, 'count' => $n, 'title' => $title, 'body' => $body, 'url' => $url );
		}
		return $messages;
	}

	public static function flush_catalog_queue(): void {
		$queue = get_option( self::QUEUE_OPTION, array() );
		if ( ! is_array( $queue ) || ! $queue ) { return; }
		if ( self::is_quiet_hours() ) {
			$next = wp_next_scheduled( self::FLUSH_HOOK );
			if ( ! $next || $next < time() + 60 ) {
				wp_schedule_single_event( self::next_morning_ts(), self::FLUSH_HOOK );
			}
			return;
		}
		delete_option( self::QUEUE_OPTION );
		$messages = self::build_catalog_messages( $queue );
		if ( ! $messages ) { return; }
		foreach ( self::push_gestoras() as $uid ) {
			foreach ( $messages as $m ) {
				self::send_push( $uid, 0, 'gestora_catalog_' . $m['kind'], $m['title'], $m['body'], $m['url'] );
			}
		}
	}

	// ---------------------------------------------------------- Stock

	/** Antes de guardar _stock_status: detecta agotado y vuelta de stock. */
	public static function watch_stock_status( $check, $object_id, $meta_key, $meta_value, $prev_value = '' ) {
		unset( $prev_value );
		if ( '_stock_status' !== $meta_key || null !== $check ) { return $check; }
		$object_id = absint( $object_id );
		$post_type = get_post_type( $object_id );
		if ( ! in_array( $post_type, array( 'product', 'product_variation' ), true ) ) { return $check; }
		$old = (string) get_post_meta( $object_id, '_stock_status', true );
		$new = sanitize_key( (string) $meta_value );
		if ( $old === $new || '' === $old ) { return $check; }
		if ( 'outofstock' === $new && 'outofstock' !== $old ) {
			self::enqueue_catalog( 'out', $object_id );
		} elseif ( 'instock' === $new && 'outofstock' === $old ) {
			self::enqueue_catalog( 'restock', $object_id );
			delete_post_meta( $object_id, '_cvd_gpush_low_notified' );
		}
		return $check;
	}

	/** 🔥 Últimas unidades (1, 2 o 3), una sola vez mientras siga en ese rango. */
	public static function on_stock_quantity( $product ): void {
		if ( ! $product instanceof WC_Product || ! $product->managing_stock() ) { return; }
		$qty = $product->get_stock_quantity();
		if ( null === $qty ) { return; }
		$qty = (int) $qty;
		$id  = $product->get_id();
		if ( $qty > 3 || $qty <= 0 ) {
			if ( $qty > 3 ) { delete_post_meta( $id, '_cvd_gpush_low_notified' ); }
			return;
		}
		if ( ! $product->is_in_stock() ) { return; }
		if ( get_post_meta( $id, '_cvd_gpush_low_notified', true ) ) { return; }
		update_post_meta( $id, '_cvd_gpush_low_notified', (string) $qty );
		self::enqueue_catalog( 'low', $id, array( 'qty' => $qty ) );
	}

	// ---------------------------------------------------------- Precio

	public static function remember_price_before( $product ): void {
		if ( ! $product instanceof WC_Product || ! $product->get_id() ) { return; }
		$id = $product->get_id();
		self::$price_before[ $id ] = array(
			'regular' => (string) get_post_meta( $id, '_regular_price', true ),
			'sale'    => (string) get_post_meta( $id, '_sale_price', true ),
		);
	}

	public static function on_price_after_save( $product ): void {
		if ( ! $product instanceof WC_Product ) { return; }
		$id = $product->get_id();
		if ( ! isset( self::$price_before[ $id ] ) ) { return; }
		$before = self::$price_before[ $id ];
		unset( self::$price_before[ $id ] );
		$old_eff = '' !== $before['sale'] && is_numeric( $before['sale'] ) ? (float) $before['sale'] : (float) $before['regular'];
		$new_sale = (string) $product->get_sale_price( 'edit' );
		$new_eff  = '' !== $new_sale && is_numeric( $new_sale ) ? (float) $new_sale : (float) $product->get_regular_price( 'edit' );
		if ( $old_eff <= 0 || $new_eff <= 0 ) { return; }
		$diff = abs( $new_eff - $old_eff );
		if ( $diff < 0.50 && $diff / $old_eff < 0.02 ) { return; } // ruido de guardados sin cambio real
		if ( ! $product->is_in_stock() ) { return; }
		self::enqueue_catalog( 'price', $id, array( 'old' => $old_eff, 'new' => $new_eff, 'price' => $new_eff ) );
	}

	// ---------------------------------------------------------- Equipo

	public static function on_invited_by_meta( $meta_id, $user_id, $meta_key, $meta_value ): void {
		unset( $meta_id );
		if ( '_cvd_invited_by' !== $meta_key ) { return; }
		self::maybe_notify_inviter( absint( $user_id ) );
	}

	public static function on_account_status_meta( $meta_id, $user_id, $meta_key, $meta_value ): void {
		unset( $meta_id );
		if ( '_cvd_account_status' !== $meta_key || 'approved' !== sanitize_key( (string) $meta_value ) ) { return; }
		self::maybe_notify_inviter( absint( $user_id ) );
	}

	private static function maybe_notify_inviter( int $new_id ): void {
		if ( ! $new_id ) { return; }
		$inviter = absint( get_user_meta( $new_id, '_cvd_invited_by', true ) );
		if ( ! $inviter || $inviter === $new_id ) { return; }
		$new = get_userdata( $new_id );
		if ( ! $new instanceof WP_User || ! class_exists( 'CVD_Registration' ) || ! CVD_Registration::is_approved_gestora( $new ) ) { return; }
		if ( get_user_meta( $new_id, '_cvd_gpush_inviter_notified', true ) ) { return; }
		update_user_meta( $new_id, '_cvd_gpush_inviter_notified', current_time( 'mysql', true ) );
		$code = (string) get_user_meta( $new_id, '_cvd_referral_code', true );
		self::send_push(
			$inviter,
			0,
			'gestora_team_new',
			'🤝 Nuevo gestor en tu equipo',
			trim( $new->display_name . ( $code ? ' · ' . $code : '' ) ) . ' se unió con tu invitación.',
			home_url( '/area-gestoras/#invitar' )
		);
	}

	// ---------------------------------------------------------- Saldo listo

	public static function on_commission_meta( $meta_id, $object_id, $meta_key, $meta_value ): void {
		unset( $meta_id );
		if ( '_cvd_commission_status' !== $meta_key || 'approved' !== sanitize_key( (string) $meta_value ) ) { return; }
		$order = wc_get_order( absint( $object_id ) );
		if ( ! $order instanceof WC_Order ) { return; }
		$uid = self::gestora_owner_id( $order );
		if ( $uid ) { self::maybe_notify_balance_ready( $uid ); }
		self::maybe_notify_first_team_sale( $order );
	}

	public static function maybe_notify_balance_ready( int $uid ): void {
		if ( ! class_exists( 'CVD_Payouts' ) || ! self::has_active_push( $uid ) ) { return; }
		$lines = CVD_Payouts::available_lines( $uid );
		$usd   = round( array_sum( array_column( (array) $lines, 'usd' ) ), 2 );
		if ( $usd <= 0 ) { return; } // no hay mínimo de retiro configurado: saldo disponible > 0
		$last = (int) get_user_meta( $uid, '_cvd_gpush_balance_ready_at', true );
		if ( $last && time() - $last < 12 * HOUR_IN_SECONDS ) { return; }
		update_user_meta( $uid, '_cvd_gpush_balance_ready_at', time() );
		self::send_push(
			$uid,
			0,
			'gestora_balance_ready',
			'💰 Saldo listo para cobrar',
			'Tienes $' . number_format( $usd, 2, ',', '.' ) . ' USD disponibles para retirar.',
			home_url( '/area-gestoras/?tab=cobrar' )
		);
	}

	/** 🏆 Primera venta aprobada de un gestor que ella invitó. */
	private static function maybe_notify_first_team_sale( WC_Order $order ): void {
		$seller = absint( $order->get_meta( '_cvd_owner_user_id', true ) );
		if ( ! $seller ) { return; }
		$inviter = absint( get_user_meta( $seller, '_cvd_invited_by', true ) );
		if ( ! $inviter || $inviter === $seller ) { return; }
		if ( get_user_meta( $seller, '_cvd_gpush_first_sale_notified', true ) ) { return; }
		update_user_meta( $seller, '_cvd_gpush_first_sale_notified', $order->get_id() );
		$seller_user = get_userdata( $seller );
		self::send_push(
			$inviter,
			0,
			'gestora_team_bonus',
			'🏆 Primera venta de tu equipo',
			( $seller_user ? $seller_user->display_name : 'Un gestor de tu equipo' ) . ' hizo su primera venta. Tu bono de equipo se calcula en el cierre del programa.',
			home_url( '/area-gestoras/#invitar' )
		);
	}

	/** 🏆 Bono/red del programa de gestoras cuando se guarda un cálculo con importe para la líder. */
	public static function scan_team_bonus(): void {
		global $wpdb;
		$runs = $wpdb->prefix . 'cvd_programa_runs';
		$people = $wpdb->prefix . 'cvd_programa_people';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $runs ) ) !== $runs ) { return; }
		$run = $wpdb->get_row( "SELECT id, period, kind, status FROM {$runs} WHERE kind IN ('diario','mensual') ORDER BY id DESC LIMIT 1", ARRAY_A );
		if ( ! $run ) { return; }
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, red_usd, bonus_cup, pay_red_usd, pay_bonus_cup FROM {$people} WHERE run_id = %d", (int) $run['id'] ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$uid = absint( $row['user_id'] );
			$usd = max( (float) $row['red_usd'], (float) $row['pay_red_usd'] );
			$cup = max( (float) $row['bonus_cup'], (float) $row['pay_bonus_cup'] );
			if ( ! $uid || ( $usd <= 0 && $cup <= 0 ) ) { continue; }
			$key = '_cvd_gpush_team_bonus_' . sanitize_key( (string) $run['period'] );
			$prev = (string) get_user_meta( $uid, $key, true );
			$sig  = number_format( $usd, 2, '.', '' ) . '|' . number_format( $cup, 0, '.', '' );
			if ( $prev === $sig || ! self::has_active_push( $uid ) ) { continue; }
			update_user_meta( $uid, $key, $sig );
			$parts = array();
			if ( $usd > 0 ) { $parts[] = '$' . number_format( $usd, 2, ',', '.' ) . ' USD de red'; }
			if ( $cup > 0 ) { $parts[] = number_format( $cup, 0, ',', '.' ) . ' CUP de bono'; }
			self::send_push( $uid, 0, 'gestora_team_bonus', '🏆 Bono por venta de tu equipo', 'Llevas ' . implode( ' y ', $parts ) . ' este mes.', home_url( '/area-gestoras/?tab=cobrar' ) );
		}
	}

	// ---------------------------------------------------------- Tasa

	public static function on_rate_updated( $old_value, $value ): void {
		$old = is_array( $old_value ) ? (float) ( $old_value['cup'] ?? 0 ) : 0.0;
		$new = is_array( $value ) ? (float) ( $value['cup'] ?? 0 ) : 0.0;
		if ( $new <= 0 || abs( $new - $old ) < 0.5 ) { return; }
		$queue = get_option( self::QUEUE_OPTION, array() );
		if ( ! is_array( $queue ) ) { $queue = array(); }
		$queue['rate'] = $new;
		update_option( self::QUEUE_OPTION, $queue, false );
		// La tasa va con la cola de catálogo para respetar el horario silencioso; se despacha en flush_rate.
		$when = self::is_quiet_hours() ? self::next_morning_ts() : time() + 60;
		if ( ! wp_next_scheduled( 'cvd_gestora_push_rate' ) ) {
			wp_schedule_single_event( $when, 'cvd_gestora_push_rate' );
		}
	}

	public static function flush_rate(): void {
		$queue = get_option( self::QUEUE_OPTION, array() );
		if ( ! is_array( $queue ) || empty( $queue['rate'] ) ) { return; }
		if ( self::is_quiet_hours() ) {
			if ( ! wp_next_scheduled( 'cvd_gestora_push_rate' ) ) {
				wp_schedule_single_event( self::next_morning_ts(), 'cvd_gestora_push_rate' );
			}
			return;
		}
		$rate = (float) $queue['rate'];
		unset( $queue['rate'] );
		update_option( self::QUEUE_OPTION, $queue, false );
		foreach ( self::push_gestoras() as $uid ) {
			self::send_push( $uid, 0, 'gestora_rate', '💵 Nueva tasa: 1 USD = ' . number_format( $rate, 0, ',', '.' ) . ' CUP', 'Ya se aplica en tus precios y en la calculadora de cobro.', home_url( '/area-gestoras/#novedades' ) );
		}
	}

	// ---------------------------------------------------------- Recogida 12 h / 16 h

	/** Aviso directo (también usable desde fuera): ⏰ Pedido #XXXX sin recoger (12 h / 16 h). */
	public static function notify_pickup_reminder( $order_id, $hours = 12 ): bool {
		$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( absint( $order_id ) );
		if ( ! $order instanceof WC_Order ) { return false; }
		$hours = (int) $hours;
		$uid = self::gestora_owner_id( $order );
		if ( ! $uid || ! self::once( $order, 'pickup_' . $hours . 'h' ) ) { return false; }
		$num = $order->get_order_number();
		self::send_push(
			$uid,
			$order->get_id(),
			'gestora_pickup_reminder',
			'⏰ Pedido #' . $num . ' sin recoger (' . $hours . ' h)',
			16 === $hours ? 'Quedan 8 h antes de las 24 h: avisa al cliente.' : 'Avisa al cliente antes de las 24 h.',
			home_url( '/area-gestoras/#pedidos-' . $order->get_id() )
		);
		return true;
	}

	public static function scan_pickup_reminders(): void {
		global $wpdb;
		$orders = wc_get_orders( array(
			'limit'      => 100,
			'type'       => 'shop_order',
			'status'     => array( 'processing', 'on-hold' ),
			'meta_query' => array(
				array( 'key' => '_cvd_fulfillment_type', 'value' => 'pickup' ),
				array( 'key' => '_cvd_operation_status', 'value' => 'ready' ),
			),
		) );
		if ( ! $orders ) { return; }
		$ids = array_map( static fn( $o ) => $o->get_id(), $orders );
		$table = $wpdb->prefix . 'cvd_order_events';
		$in = implode( ',', array_map( 'absint', $ids ) );
		$rows = $wpdb->get_results( "SELECT order_id, MAX(occurred_at) AS at FROM {$table} WHERE order_id IN ({$in}) AND domain = 'operation' AND to_state = 'ready' GROUP BY order_id", ARRAY_A );
		$ready = array();
		foreach ( (array) $rows as $r ) { $ready[ (int) $r['order_id'] ] = strtotime( (string) $r['at'] . ' UTC' ); }
		foreach ( $orders as $order ) {
			$since = $ready[ $order->get_id() ] ?? 0;
			if ( ! $since ) { continue; }
			$h = ( time() - $since ) / HOUR_IN_SECONDS;
			if ( $h >= 24 ) { continue; }
			if ( $h >= 16 ) {
				self::notify_pickup_reminder( $order, 16 );
			} elseif ( $h >= 12 ) {
				self::notify_pickup_reminder( $order, 12 );
			}
		}
	}

	// ---------------------------------------------------------- Resumen semanal

	public static function send_weekly_summary(): void {
		if ( self::is_quiet_hours() ) {
			wp_schedule_single_event( self::next_morning_ts(), self::WEEKLY_HOOK );
			return;
		}
		$since = time() - 7 * DAY_IN_SECONDS;
		$rate  = class_exists( 'CVD_Payouts' ) ? (float) CVD_Payouts::today_rate() : 0.0;
		foreach ( self::push_gestoras() as $uid ) {
			$orders = wc_get_orders( array(
				'limit'        => 200,
				'type'         => 'shop_order',
				'status'       => array( 'processing', 'on-hold', 'completed' ),
				'date_created' => '>' . $since,
				'meta_key'     => '_cvd_owner_user_id',
				'meta_value'   => $uid,
			) );
			$count = 0;
			$usd = 0.0;
			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order ) { continue; }
				if ( class_exists( 'CVD_Delivery' ) && CVD_Delivery::is_test_order( $order ) ) { continue; }
				$count++;
				$usd += (float) $order->get_meta( '_cvd_commission_amount', true );
			}
			if ( 0 === $count ) { continue; }
			$usd = round( $usd, 2 );
			$cup = $rate > 0 ? ' (≈ ' . number_format( round( $usd * $rate ), 0, ',', '.' ) . ' CUP)' : '';
			self::send_push(
				$uid,
				0,
				'gestora_weekly',
				'📊 Tu semana: ' . $count . ( 1 === $count ? ' venta' : ' ventas' ),
				'Ganaste $' . number_format( $usd, 2, ',', '.' ) . ' USD' . $cup . ' en los últimos 7 días.',
				home_url( '/area-gestoras/?tab=inicio' )
			);
		}
	}
}
