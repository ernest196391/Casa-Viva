<?php

defined( 'ABSPATH' ) || exit;

/**
 * Reseña del cliente desde /seguimiento/ (resenas-seguimiento-1612; Ernesto aprobó el 16-dic-2026 a las 23:14 hora de Cuba).
 *
 * El cliente abre su enlace de seguimiento (/seguimiento/?pedido=ID&clave=CLAVE). Cuando el pedido está entregado,
 * el bloque de reseñas (la interfaz espera el diseño que apruebe Ernesto) manda aquí:
 *   POST /wp-json/casa-viva/v1/seguimiento/{id}/resena
 *        { key, estrellas_producto?, comentario_producto?, permiso_publicar?, estrellas_mensajero?, comentario_mensajero?, trustpilot_clic? }
 *   GET  /wp-json/casa-viva/v1/seguimiento/{id}/resena?key=…   → si ya opinó y si puede opinar (para pintar el bloque)
 *
 * - Ligado al token del enlace: «key» tiene que ser la clave del pedido (order_key), igual que el seguimiento en vivo.
 * - UN envío por pedido: la marca _cvd_resena_cliente se pone con add_post_meta(…, unique=true); el segundo envío recibe 409.
 * - Solo con el pedido entregado (delivered, cash_returned o closed) y como mucho 30 días después.
 * - Nace APAGADO: opción cvd_resena_seguimiento = 'si' lo enciende. Apagado, POST responde 404 y no guarda nada.
 * - Se guarda en el pedido (_cvd_resena_cliente). WordPress no tiene llave de Supabase, así que VivaBot lo copia a
 *   crm_resenas_cliente (Supabase) con las rutas del bot:
 *   GET  /bot/resenas/seguimiento/pendientes      reseñas de la página aún no copiadas
 *   POST /bot/resenas/seguimiento/{id}/copiada    marca la copia (crm_id)
 * - La reseña del producto solo se publica en la web si el cliente dio permiso y escribió un comentario.
 */
final class CVD_Resena_Seguimiento {
	private const NS = 'casa-viva/v1';
	public const META = '_cvd_resena_cliente';
	public const COPIED = '_cvd_resena_cliente_copiada';
	public const OPTION = 'cvd_resena_seguimiento';
	private const MAX_DAYS = 30;
	private const DELIVERED = array( 'delivered', 'cash_returned', 'closed' );

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function on(): bool {
		return 'si' === sanitize_key( (string) get_option( self::OPTION, 'no' ) );
	}

	public static function routes(): void {
		register_rest_route( self::NS, '/seguimiento/(?P<id>\d+)/resena', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'state' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save' ), 'permission_callback' => '__return_true' ),
		) );
		$auth = array( 'CVD_Bot_Bridge', 'authorized' );
		register_rest_route( self::NS, '/seguimiento/(?P<id>\d+)/resena/trustpilot', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'trustpilot_click' ), 'permission_callback' => '__return_true' ),
		) );
		register_rest_route( self::NS, '/bot/resenas/seguimiento/pendientes', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'pending' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/bot/resenas/seguimiento/(?P<id>\d+)/copiada', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'copied' ), 'permission_callback' => $auth ) );
	}

	// ------------------------------------------------------------ reglas puras (tests/resena-seguimiento.test.php)

	/** Estrellas 1–5 o null si no vienen o no valen. */
	public static function stars( $v ): ?int {
		if ( null === $v || '' === $v || false === $v ) { return null; }
		if ( ! is_numeric( $v ) ) { return null; }
		$n = (int) $v;
		return ( $n >= 1 && $n <= 5 && (float) $v === (float) $n ) ? $n : null;
	}

	public static function text( $v, int $max ): string {
		$s = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $v ) : trim( strip_tags( (string) $v ) );
		return mb_substr( $s, 0, $max );
	}

	/** 'si' | 'no' | 'no_claro' | 'no_preguntado'. */
	public static function permission( $v ): string {
		if ( null === $v || '' === $v ) { return 'no_preguntado'; }
		if ( true === $v ) { return 'si'; }
		if ( false === $v ) { return 'no'; }
		$s = mb_strtolower( trim( (string) $v ) );
		if ( in_array( $s, array( '1', 'si', 'sí', 'true' ), true ) ) { return 'si'; }
		if ( in_array( $s, array( '0', 'no', 'false' ), true ) ) { return 'no'; }
		return 'no_claro';
	}

	/** Limpia lo que mandó la página. Devuelve array o el motivo del error ('vacio', 'estrellas'). */
	public static function clean( array $in ) {
		foreach ( array( 'estrellas_producto', 'estrellas_mensajero' ) as $k ) {
			if ( isset( $in[ $k ] ) && '' !== $in[ $k ] && null === self::stars( $in[ $k ] ) ) { return 'estrellas'; }
		}
		$out = array(
			'estrellas_producto'   => self::stars( $in['estrellas_producto'] ?? null ),
			'comentario_producto'  => self::text( $in['comentario_producto'] ?? '', 600 ),
			'permiso_publicar'     => self::permission( $in['permiso_publicar'] ?? null ),
			'estrellas_mensajero'  => self::stars( $in['estrellas_mensajero'] ?? null ),
			'comentario_mensajero' => self::text( $in['comentario_mensajero'] ?? '', 400 ),
			'trustpilot_clic'      => in_array( $in['trustpilot_clic'] ?? false, array( true, 1, '1', 'true', 'si' ), true ),
		);
		if ( null === $out['estrellas_producto'] && null === $out['estrellas_mensajero'] && '' === $out['comentario_producto'] && '' === $out['comentario_mensajero'] ) { return 'vacio'; }
		$out['queja'] = self::es_baja( $out['estrellas_producto'], $out['estrellas_mensajero'] );
		return $out;
	}


	public const TRUSTPILOT = 'https://www.trustpilot.com/evaluate/casaviva.company';

	/** R3 si cualquiera de las dos notas es de 1 a 3; si no, R2 (Ernesto, 16-dic 23:28). */
	public static function es_baja( ?int $producto, ?int $mensajero ): bool {
		return ( null !== $producto && $producto <= 3 ) || ( null !== $mensajero && $mensajero <= 3 );
	}

	public static function pantalla( array $r ): string {
		$p = isset( $r['estrellas_producto'] ) && null !== $r['estrellas_producto'] ? (int) $r['estrellas_producto'] : null;
		$m = isset( $r['estrellas_mensajero'] ) && null !== $r['estrellas_mensajero'] ? (int) $r['estrellas_mensajero'] : null;
		return self::es_baja( $p, $m ) ? 'r3' : 'r2';
	}

	private static function mensajero_corto( WC_Order $order ): string {
		$id = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		$u = $id ? get_userdata( $id ) : null;
		$n = $u ? (string) $u->display_name : '';
		return '' !== $n && class_exists( 'CVD_Live_Tracking' ) ? CVD_Live_Tracking::short_name( $n ) : '';
	}

	private static function producto_principal( WC_Order $order ): array {
		foreach ( $order->get_items() as $item ) {
			$nombre = wp_strip_all_tags( (string) $item->get_name() );
			$nombre = trim( (string) preg_split( '/\s[—–]\s/u', $nombre )[0] );
			return array( 'id' => (int) $item->get_product_id(), 'nombre' => $nombre );
		}
		return array( 'id' => 0, 'nombre' => '' );
	}

	private static function tienda_wa( WC_Order $order ): string {
		return preg_replace( '/\D+/', '', (string) get_option( 'cvd_central_whatsapp', '' ) );
	}

	public static function assets(): void {
		if ( ! self::on() || ! is_page( 'seguimiento' ) ) { return; }
		$rev = CVD_VERSION . ( class_exists( 'CVD_Palla' ) ? '.' . CVD_Palla::REV : '' );
		wp_enqueue_style( 'cvd-resena-seguimiento', CVD_URL . 'assets/resena-seguimiento.css', array(), $rev );
		wp_enqueue_script( 'cvd-resena-seguimiento', CVD_URL . 'assets/resena-seguimiento.js', array(), $rev, true );
	}

	private static function estrellas( string $campo, string $etiqueta ): string {
		$h = '<div class="cvdr-estrellas" role="radiogroup" aria-label="' . esc_attr( $etiqueta ) . '" data-cvdr-estrellas="' . esc_attr( $campo ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$h .= '<button type="button" class="cvdr-estrella" role="radio" aria-checked="false" data-valor="' . $i . '" aria-label="' . $i . ' de 5">'
				. '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.6l2.9 5.9 6.5.95-4.7 4.6 1.1 6.45L12 17.45 6.2 20.5l1.1-6.45-4.7-4.6 6.5-.95z"/></svg></button>';
		}
		return $h . '</div><input type="hidden" name="' . esc_attr( $campo ) . '" value="">';
	}

	private static function gracias( WC_Order $order, array $r ): string {
		$baja = 'r3' === self::pantalla( $r );
		$wa = self::tienda_wa( $order );
		$texto = 'Hola, sobre mi pedido #' . $order->get_order_number() . ': ';
		$h = '<div class="cvdr cvdr-gracias" data-cvdr-gracias="' . ( $baja ? 'r3' : 'r2' ) . '">';
		$h .= '<div class="cvdr-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>';
		if ( $baja ) {
			$h .= '<h2 class="cvdr-titulo">Gracias por contárnoslo.</h2><p class="cvdr-sub">Sentimos que no saliera como esperabas. Queremos arreglarlo contigo.</p>';
			$h .= '<div class="cvdr-acciones">';
			if ( $wa ) { $h .= '<a class="cvdr-btn cvdr-btn-principal" data-cvdr-que-paso href="https://wa.me/' . esc_attr( $wa ) . '?text=' . rawurlencode( $texto ) . '" target="_blank" rel="noopener">Cuéntanos qué pasó</a>'; }
			$h .= '<p class="cvdr-nota">Y si quieres, también puedes contarlo en Trustpilot.</p>';
			$h .= '<a class="cvdr-btn cvdr-btn-contorno" data-cvdr-trustpilot href="' . esc_url( self::TRUSTPILOT ) . '" target="_blank" rel="noopener">Opinar en Trustpilot</a></div>';
		} else {
			$h .= '<h2 class="cvdr-titulo">¡Gracias por comprar<br>con Casa Viva!</h2><p class="cvdr-sub">Si tienes un minuto, cuéntalo también en Trustpilot.</p>';
			$h .= '<div class="cvdr-acciones"><a class="cvdr-btn cvdr-btn-principal" data-cvdr-trustpilot href="' . esc_url( self::TRUSTPILOT ) . '" target="_blank" rel="noopener">Opinar en Trustpilot</a></div>';
		}
		return $h . '</div>';
	}

	/**
	 * Bloque de /seguimiento/ (diseño aprobado por Ernesto el 16-dic-2026 a las 23:28). '' si no toca (apagado, sin entregar, antiguo).
	 * - Sin confirmar: sustituye el formulario «Confirma tu entrega» (las estrellas del mensajero ocupan el lugar de «Evaluación»).
	 * - Confirmado antes sin reseña: «Entrega confirmada» + R1.
	 * - Con reseña: R2 o R3.
	 */
	public static function bloque( WC_Order $order ): string {
		if ( ! self::on() ) { return ''; }
		$saved = $order->get_meta( self::META, true );
		$datos = ' data-cvdr-pedido="' . esc_attr( (string) $order->get_id() ) . '" data-cvdr-clave="' . esc_attr( $order->get_order_key() ) . '"'
			. ' data-cvdr-base="' . esc_url( rest_url( 'casa-viva/v1/seguimiento/' ) ) . '"';
		if ( is_array( $saved ) ) { return '<div class="cvdr-caja" data-cvdr' . $datos . '>' . self::gracias( $order, $saved ) . '</div>'; }
		if ( '' !== self::why_not( $order ) ) { return ''; }
		$confirmado = (bool) $order->get_meta( '_cvd_customer_confirmed_at', true );
		$mensajero = self::mensajero_corto( $order );
		$producto = self::producto_principal( $order );
		$ya = absint( $order->get_meta( '_cvd_customer_rating', true ) );
		$h = '<div class="cvdr-caja" data-cvdr' . $datos . '><form class="cvdr cvdr-r1" data-cvdr-form data-cvdr-confirmar="' . ( $confirmado ? '0' : '1' ) . '" novalidate>';
		if ( $confirmado ) {
			$h .= '<div class="cvdr-confirmada"><span class="cvdr-mini-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>Entrega confirmada</div>';
		} else {
			$h .= '<h2 class="cvdr-titulo cvdr-confirma">Confirma tu entrega</h2>';
		}
		if ( $confirmado && $ya ) {
			$h .= '<input type="hidden" name="estrellas_mensajero" value="' . $ya . '">';
		} else {
			$h .= '<section class="cvdr-seccion"><h3 class="cvdr-pregunta">' . ( $mensajero ? '¿Qué tal te trató ' . esc_html( $mensajero ) . '?' : '¿Qué tal te trató tu mensajero?' ) . '</h3>';
			$h .= self::estrellas( 'estrellas_mensajero', 'Nota al mensajero' );
			$h .= '<p class="cvdr-ayuda">Tu nota solo la ve la tienda y nos ayuda a mejorar.</p><p class="cvdr-falta" data-cvdr-falta hidden>Toca las estrellas para poner tu nota.</p></section>';
		}
		$h .= '<section class="cvdr-seccion"><h3 class="cvdr-pregunta">¿Qué tal tu producto?</h3>';
		if ( $producto['nombre'] ) { $h .= '<p class="cvdr-producto">' . esc_html( $producto['nombre'] ) . '</p>'; }
		$h .= self::estrellas( 'estrellas_producto', 'Nota al producto' );
		$h .= '<p class="cvdr-falta" data-cvdr-falta hidden>Toca las estrellas para poner tu nota.</p>';
		$h .= '<label class="cvdr-comentario"><span class="screen-reader-text">Comentario</span><textarea name="comentario_producto" maxlength="400" rows="1" placeholder="Cuéntalo con tus palabras (opcional)"></textarea></label>';
		$h .= '<label class="cvdr-permiso"><input type="checkbox" name="permiso_publicar" value="si"><span class="cvdr-casilla" aria-hidden="true"></span><span>Pueden publicar mi opinión en la web, con mi nombre e inicial</span></label>';
		$h .= '<p class="cvdr-ayuda">Tu opinión sincera ayuda a otras familias a elegir.</p></section>';
		$h .= '<div class="cvdr-acciones"><button type="submit" class="cvdr-btn cvdr-btn-principal">' . ( $confirmado ? 'Enviar' : 'Confirmar entrega' ) . '</button><p class="cvdr-estado" data-cvdr-estado role="status"></p></div>';
		return $h . '</form></div>';
	}

	/** Apunta que el cliente tocó «Opinar en Trustpilot» (para el CRM). */
	public static function trustpilot_click( WP_REST_Request $request ) {
		$order = self::authorized_order( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		$r = $order->get_meta( self::META, true );
		if ( is_array( $r ) && empty( $r['trustpilot_clic'] ) ) {
			$r['trustpilot_clic'] = true;
			$order->update_meta_data( self::META, $r );
			$order->delete_meta_data( self::COPIED );
			$order->save();
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/** Publica el comentario del producto en su ficha, como «Nombre I.», solo con permiso, comentario y nota de 4–5. */
	private static function publicar( WC_Order $order, array $row ): int {
		if ( 'si' !== $row['permiso_publicar'] || '' === $row['comentario_producto'] || null === $row['estrellas_producto'] || $row['estrellas_producto'] < 4 ) { return 0; }
		$producto = self::producto_principal( $order );
		if ( ! $producto['id'] ) { return 0; }
		$nombre = class_exists( 'CVD_Resenas_Bot' ) ? CVD_Resenas_Bot::display_name( (string) $order->get_billing_first_name(), (string) $order->get_billing_last_name() ) : '';
		if ( '' === $nombre ) { return 0; }
		$ya = get_comments( array( 'post_id' => $producto['id'], 'type' => 'review', 'status' => 'all', 'number' => 1, 'fields' => 'ids',
			'meta_query' => array( array( 'key' => '_cvd_resena_pedido', 'value' => (string) $order->get_id() ) ) ) );
		if ( $ya ) { return (int) $ya[0]; }
		$comment = wp_insert_comment( array( 'comment_post_ID' => $producto['id'], 'comment_author' => $nombre, 'comment_content' => $row['comentario_producto'],
			'comment_type' => 'review', 'comment_approved' => 1, 'comment_author_email' => '' ) );
		if ( ! $comment ) { return 0; }
		update_comment_meta( $comment, 'rating', (int) $row['estrellas_producto'] );
		update_comment_meta( $comment, 'verified', 1 );
		update_comment_meta( $comment, '_cvd_resena_origen', 'seguimiento' );
		update_comment_meta( $comment, '_cvd_resena_pedido', (string) $order->get_id() );
		if ( class_exists( 'WC_Comments' ) ) { WC_Comments::clear_transients( $producto['id'] ); }
		return (int) $comment;
	}

	/** Si la entrega aún no estaba confirmada, la confirma con la nota del mensajero (igual que el antiguo «Confirma tu entrega»). */
	private static function confirmar( WC_Order $order, ?int $mensajero ): void {
		if ( $order->get_meta( '_cvd_customer_confirmed_at', true ) || null === $mensajero ) { return; }
		$order->update_meta_data( '_cvd_customer_confirmed_at', current_time( 'mysql', true ) );
		$order->update_meta_data( '_cvd_customer_rating', $mensajero );
		$order->update_meta_data( '_cvd_messenger_rating_counted', 'yes' );
		$order->update_meta_data( '_cvd_customer_confirmation_fingerprint', hash_hmac( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ), wp_salt( 'nonce' ) ) );
		$order->add_order_note( 'Cliente confirmó la entrega y evaluó el servicio con ' . $mensajero . '/5.' );
		$user_id = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		if ( $user_id ) {
			$count = absint( get_user_meta( $user_id, '_cvd_rating_count', true ) );
			$total = (float) get_user_meta( $user_id, '_cvd_rating_total', true );
			update_user_meta( $user_id, '_cvd_rating_count', $count + 1 );
			update_user_meta( $user_id, '_cvd_rating_total', $total + $mensajero );
			update_user_meta( $user_id, '_cvd_rating_average', round( ( $total + $mensajero ) / ( $count + 1 ), 2 ) );
		}
	}

	// ------------------------------------------------------------ acceso por el enlace de seguimiento

	private static function authorized_order( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		$key = sanitize_text_field( (string) $request->get_param( 'key' ) );
		if ( ! $order instanceof WC_Order || ! $key || ! hash_equals( $order->get_order_key(), $key ) ) {
			return new WP_Error( 'cvd_tracking_forbidden', 'Enlace de seguimiento no válido.', array( 'status' => 403 ) );
		}
		return $order;
	}

	/** '' si puede opinar; si no, el motivo. */
	private static function why_not( WC_Order $order ): string {
		if ( '' !== (string) $order->get_meta( self::META, true ) ) { return 'ya_enviada'; }
		$status = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : '';
		$done = in_array( $status, self::DELIVERED, true ) || in_array( $order->get_status(), array( 'completed' ), true );
		if ( ! $done ) { return 'no_entregado'; }
		$at = strtotime( (string) ( $order->get_meta( '_cvd_delivered_at', true ) ?: '' ) );
		if ( $at && time() - $at > self::MAX_DAYS * DAY_IN_SECONDS ) { return 'antiguo'; }
		return '';
	}

	public static function state( WP_REST_Request $request ) {
		$order = self::authorized_order( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		$why = self::why_not( $order );
		$saved = $order->get_meta( self::META, true );
		$saved = is_array( $saved ) ? $saved : null;
		return rest_ensure_response( array(
			'activo'    => self::on(),
			'puede'     => self::on() && '' === $why,
			'motivo'    => self::on() ? $why : 'apagado',
			'yaEnviada' => null !== $saved,
			'resena'    => $saved ? array_intersect_key( $saved, array_flip( array( 'estrellas_producto', 'estrellas_mensajero' ) ) ) : null,
			'productos' => array_values( array_map( static fn( $i ) => array( 'id' => $i->get_product_id(), 'nombre' => $i->get_name() ), $order->get_items() ) ),
			'trustpilot'=> 'https://www.trustpilot.com/evaluate/casaviva.company', // Ernesto 16-dic 23:14: el botón para todos
		) );
	}

	public static function save( WP_REST_Request $request ) {
		if ( ! self::on() ) { return new WP_Error( 'cvd_resena_apagada', 'No disponible.', array( 'status' => 404 ) ); }
		$order = self::authorized_order( $request );
		if ( is_wp_error( $order ) ) { return $order; }
		// Candado por pedido: dos envíos a la vez no pueden guardar dos veces (vale también con HPOS).
		if ( ! self::lock( $order->get_id() ) ) { return new WP_Error( 'cvd_resena_rapido', 'Espera unos segundos.', array( 'status' => 429 ) ); }
		$order = wc_get_order( $order->get_id() ); // releer dentro del candado

		$why = self::why_not( $order );
		if ( 'ya_enviada' === $why ) { return new WP_Error( 'cvd_resena_ya', 'Ya recibimos tu opinión de este pedido. ¡Gracias!', array( 'status' => 409 ) ); }
		if ( '' !== $why ) { return new WP_Error( 'cvd_resena_' . $why, 'Todavía no se puede opinar de este pedido.', array( 'status' => 409 ) ); }

		$clean = self::clean( (array) $request->get_json_params() + $request->get_params() );
		if ( 'estrellas' === $clean ) { return new WP_Error( 'cvd_resena_estrellas', 'Las estrellas van del 1 al 5.', array( 'status' => 422 ) ); }
		if ( 'vacio' === $clean ) { return new WP_Error( 'cvd_resena_vacio', 'Pon al menos una nota o un comentario.', array( 'status' => 422 ) ); }

		if ( null === $clean['estrellas_producto'] || null === $clean['estrellas_mensajero'] ) {
			self::unlock( $order->get_id() );
			return new WP_Error( 'cvd_resena_faltan', 'Toca las estrellas para poner tu nota.', array( 'status' => 422 ) );
		}
		$clean['comentario_producto'] = mb_substr( $clean['comentario_producto'], 0, 400 );
		$product_ids = array_values( array_unique( array_filter( array( self::producto_principal( $order )['id'] ) ) ) ); // solo el producto principal
		$row = $clean + array(
			'origen'       => 'pagina',
			'productos'    => $product_ids,
			'mensajero_id' => absint( $order->get_meta( '_cvd_messenger_user_id', true ) ),
			'gestora_id'   => absint( $order->get_meta( '_cvd_owner_user_id', true ) ),
			'at'           => gmdate( 'Y-m-d H:i:s' ),
		);
		// Un solo envío por pedido (ya releído dentro del candado).
		if ( '' !== (string) $order->get_meta( self::META, true ) ) {
			self::unlock( $order->get_id() );
			return new WP_Error( 'cvd_resena_ya', 'Ya recibimos tu opinión de este pedido. ¡Gracias!', array( 'status' => 409 ) );
		}
		self::confirmar( $order, $clean['estrellas_mensajero'] );
		$row['publicada'] = self::publicar( $order, $row );
		$order->update_meta_data( self::META, $row );
		$order->add_order_note( sprintf( 'El cliente opinó desde el seguimiento: producto %s, mensajero %s%s.',
			null === $row['estrellas_producto'] ? '—' : $row['estrellas_producto'] . '/5',
			null === $row['estrellas_mensajero'] ? '—' : $row['estrellas_mensajero'] . '/5',
			$row['queja'] ? ' (nota baja: conviene atenderle)' : '' ) );
		$order->save();
		self::unlock( $order->get_id() );
		return rest_ensure_response( array( 'ok' => true, 'pantalla' => self::pantalla( $row ), 'html' => self::gracias( $order, $row ), 'trustpilot' => self::TRUSTPILOT ) );
	}

	/** Candado con add_option (único por nombre en la tabla de opciones). Un candado de más de 30 s se considera abandonado. */
	private static function lock( int $order_id ): bool {
		$name = 'cvd_resena_lock_' . $order_id;
		if ( add_option( $name, (string) time(), '', 'no' ) ) { return true; }
		$t = (int) get_option( $name, 0 );
		if ( $t && time() - $t > 30 ) { delete_option( $name ); return (bool) add_option( $name, (string) time(), '', 'no' ); }
		return false;
	}

	private static function unlock( int $order_id ): void { delete_option( 'cvd_resena_lock_' . $order_id ); }

	// ------------------------------------------------------------ copia a Supabase por VivaBot

	public static function pending( WP_REST_Request $request ) {
		$orders = wc_get_orders( array( 'limit' => 100, 'meta_query' => array(
			array( 'key' => self::META, 'compare' => 'EXISTS' ),
			array( 'key' => self::COPIED, 'compare' => 'NOT EXISTS' ),
		) ) );
		$out = array();
		foreach ( $orders as $order ) {
			$r = $order->get_meta( self::META, true );
			if ( ! is_array( $r ) ) { continue; }
			$phone = preg_replace( '/\D/', '', (string) $order->get_billing_phone() );
			$out[] = array(
				'order_id' => $order->get_id(), 'order_number' => (string) $order->get_order_number(), 'phone8' => substr( $phone, -8 ),
				'gestora_id' => $r['gestora_id'] ?? 0, 'mensajero_id' => $r['mensajero_id'] ?? 0, 'producto_ids' => $r['productos'] ?? array(),
				'estrellas_producto' => $r['estrellas_producto'], 'comentario_producto' => $r['comentario_producto'], 'permiso_publicar' => $r['permiso_publicar'],
				'estrellas_mensajero' => $r['estrellas_mensajero'], 'comentario_mensajero' => $r['comentario_mensajero'],
				'origen' => 'pagina', 'trustpilot_clic' => (bool) $r['trustpilot_clic'], 'queja' => (bool) $r['queja'], 'at' => $r['at'],
			);
		}
		return rest_ensure_response( array( 'pendientes' => $out ) );
	}

	public static function copied( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		if ( ! $order instanceof WC_Order || '' === (string) $order->get_meta( self::META, true ) ) { return new WP_Error( 'cvd_order_not_found', 'Pedido sin reseña.', array( 'status' => 404 ) ); }
		$order->update_meta_data( self::COPIED, (string) ( absint( $request->get_param( 'crm_id' ) ) ?: gmdate( 'c' ) ) );
		$order->save();
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
