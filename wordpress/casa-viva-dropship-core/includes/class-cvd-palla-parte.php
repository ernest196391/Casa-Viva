<?php
/**
 * parte-app-1612 (Ernesto 16-dic-2026, noche): la parte de Pa'llá de la subida de tarifas (250 CUP cercana / 350 CUP lejana).
 * - Registro por mensajero: toda carrera con mensajero asignado y tarifa nueva (pedido creado desde cvd_palla_cut_desde),
 *   la haya cogido en Pa'llá, en el grupo de WhatsApp o se la haya asignado la tienda. Nada retroactivo.
 * - El mensajero cobra la mensajería completa; la parte solo se anota. Pagos que anota la tienda (Casa Viva → Dinero por entregar).
 * - «Mi dinero» enseña una línea discreta: acumulado para la app, pagado y lo que queda.
 * - Aviso suave desde cvd_palla_parte_aviso_cup (2.000). Al pasar el tope cvd_palla_parte_tope_cup (3.500) se pausan
 *   las carreras NUEVAS (las que ya tiene las termina); se reactiva solo cuando la tienda anota el pago.
 *   Pausa con interruptor cvd_palla_parte_pausa (yes/no). No se avisa a nadie por WhatsApp.
 */
final class CVD_Palla_Parte {
	public const PAGOS = 'cvd_palla_parte_pagos';
	public const METODOS = array( 'tienda' => 'En la tienda', 'transferencia' => 'Transferencia', 'mensajeria' => 'Dejado en una mensajería' );

	public static function register(): void {
		add_action( 'admin_post_cvd_palla_parte_pago', array( __CLASS__, 'admin_pago' ) );
		add_action( 'admin_post_cvd_palla_parte_borrar', array( __CLASS__, 'admin_borrar' ) );
		add_action( 'admin_post_cvd_palla_parte_ajustes', array( __CLASS__, 'admin_ajustes' ) );
		add_action( 'admin_footer', array( __CLASS__, 'admin_panel' ) );
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) { CVD_Palla_Parte_Ledger::register(); } // parte-ledger-1712
	}

	public static function on(): bool { return 'no' !== get_option( 'cvd_palla_parte_on', 'yes' ); }
	public static function pausa_on(): bool { return self::on() && 'no' !== get_option( 'cvd_palla_parte_pausa', 'yes' ); }
	public static function tope(): int { return max( 1, absint( get_option( 'cvd_palla_parte_tope_cup', 3500 ) ) ); }
	public static function aviso(): int { return max( 0, absint( get_option( 'cvd_palla_parte_aviso_cup', 2000 ) ) ); }
	public static function desde(): int { return absint( get_option( 'cvd_palla_cut_desde', 0 ) ); }

	private static function cup( int $n ): string { return number_format( $n, 0, ',', '.' ) . ' CUP'; }

	/** Parte de Pa'llá de un pedido (0 si es de antes de la subida, va junto con otro o no es mensajería). */
	public static function cut_of( WC_Order $order ): int {
		$desde = self::desde();
		$created = $order->get_date_created();
		if ( ! $desde || ! $created || $created->getTimestamp() < $desde ) { return 0; }
		if ( 'delivery' !== (string) $order->get_meta( '_cvd_fulfillment_type', true ) && '' !== (string) $order->get_meta( '_cvd_fulfillment_type', true ) ) { return 0; }
		if ( absint( $order->get_meta( '_cvd_joined_with', true ) ) ) { return 0; }
		$stored = $order->get_meta( '_cvd_palla_cut_cup', true );
		$fee = absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
		if ( '' !== (string) $stored && null !== $stored ) { return $fee > 0 ? min( $fee, absint( $stored ) ) : 0; }
		// Sin anotar (camino que no pasó por apply_palla_cut): se calcula con la tarifa guardada, sin escribir nada.
		return class_exists( 'CVD_Delivery' ) ? CVD_Delivery::palla_cut( (float) $fee ) : 0;
	}

	public static function cuenta( WC_Order $order ): bool { // parte-ledger-1712: pública para el libro de cuentas
		if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash', 'checkout-draft' ), true ) ) { return false; }
		$ds = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : '';
		if ( in_array( $ds, array( 'cancelled', 'failed', 'returned' ), true ) ) { return false; }
		if ( class_exists( 'CVD_Tarjeta_Carrera' ) && CVD_Tarjeta_Carrera::is_test( $order ) ) { return false; }
		return true;
	}

	/** Carreras anotadas de un mensajero desde la subida. */
	public static function rides( int $user_id ): array {
		$desde = self::desde();
		if ( ! $desde || ! $user_id ) { return array(); }
		$orders = wc_get_orders( array(
			'limit' => 500, 'type' => 'shop_order', 'orderby' => 'date', 'order' => 'ASC',
			'date_created' => '>=' . $desde,
			'meta_key' => '_cvd_messenger_user_id', 'meta_value' => $user_id,
			'status' => array_keys( wc_get_order_statuses() ),
		) );
		$rows = array();
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order || ! self::cuenta( $o ) ) { continue; }
			$cut = self::cut_of( $o );
			if ( $cut <= 0 ) { continue; }
			$rows[] = array(
				'id' => $o->get_id(), 'number' => (string) $o->get_order_number(), 'cut' => $cut,
				'fee' => absint( $o->get_meta( '_cvd_shipping_fee_cup', true ) ),
				'zone' => class_exists( 'CVD_Delivery' ) ? CVD_Delivery::destination_zone( $o ) : '',
				'status' => class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $o ) : '',
				'via' => '' !== (string) $o->get_meta( '_cvd_palla_claimed_at', true ) ? 'Pa\'llá' : ( absint( $o->get_meta( '_cvd_direct_assignment', true ) ) ? 'asignada' : 'grupo' ),
				'at' => $o->get_date_created()->getTimestamp(),
			);
		}
		return $rows;
	}

	public static function pagos( int $user_id = 0 ): array {
		$all = get_option( self::PAGOS, array() );
		$all = is_array( $all ) ? $all : array();
		if ( $user_id ) { $all = array_values( array_filter( $all, static fn( $p ) => (int) ( $p['user'] ?? 0 ) === $user_id ) ); }
		return $all;
	}

	public static function saldo( int $user_id ): array {
		$rides = self::rides( $user_id );
		$acum = array_sum( array_column( $rides, 'cut' ) );
		$pagos = self::pagos( $user_id );
		$pagado = array_sum( array_map( static fn( $p ) => (int) ( $p['amount'] ?? 0 ), $pagos ) );
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) {
			$pagado += CVD_Palla_Parte_Ledger::cash_totals( $user_id )[ $user_id ] ?? 0;
		}
		$pend = $acum - $pagado;
		$tope = self::tope();
		return array(
			'rides' => $rides, 'pagos' => $pagos, 'acumulado' => (int) $acum, 'pagado' => (int) $pagado, 'pendiente' => (int) $pend,
			'tope' => $tope, 'aviso' => self::aviso(),
			'alTope' => $pend > $tope, // «si alguien pasa del tope»
			'cerca' => $pend >= self::aviso(),
		);
	}

	/**
	 * relevo-1712: ids de los mensajeros al tope (pausados), con UNA consulta para toda la lista de compañeros
	 * (paused() por cada uno serían ~50 consultas en cada «hoy»). Mismas reglas que saldo(): cut_of, cuenta y pagos.
	 */
	public static function paused_ids(): array {
		static $memo = null;
		if ( null !== $memo ) { return $memo; }
		$memo = array();
		$desde = self::desde();
		if ( ! self::pausa_on() || ! $desde ) { return $memo; }
		$orders = wc_get_orders( array(
			'limit' => 2000, 'type' => 'shop_order', 'date_created' => '>=' . $desde,
			'meta_key' => '_cvd_messenger_user_id', 'meta_compare' => 'EXISTS',
			'status' => array_keys( wc_get_order_statuses() ),
		) );
		$acum = array();
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order || ! self::cuenta( $o ) ) { continue; }
			$uid = absint( $o->get_meta( '_cvd_messenger_user_id', true ) );
			if ( ! $uid ) { continue; }
			$acum[ $uid ] = ( $acum[ $uid ] ?? 0 ) + self::cut_of( $o );
		}
		foreach ( self::pagos() as $pago ) {
			$uid = (int) ( $pago['user'] ?? 0 );
			if ( isset( $acum[ $uid ] ) ) { $acum[ $uid ] -= (int) ( $pago['amount'] ?? 0 ); }
		}
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) {
			foreach ( CVD_Palla_Parte_Ledger::cash_totals() as $uid => $paid ) {
				if ( isset( $acum[ $uid ] ) ) { $acum[ $uid ] -= $paid; }
			}
		}
		$tope = self::tope();
		foreach ( $acum as $uid => $pend ) { if ( $pend > $tope ) { $memo[] = (int) $uid; } }
		return $memo;
	}

	public static function paused( int $user_id ): bool {
		if ( ! $user_id || ! self::pausa_on() ) { return false; }
		return self::saldo( $user_id )['alTope'];
	}

	public const PAUSA_TEXTO = 'Ponte al día con la parte de la app para seguir cogiendo carreras.';
	public const FORMAS = 'En la tienda, por transferencia o dejándolo en cada mensajería.';

	/** Para GET /palla/hoy: lo que ve el mensajero en «Mi dinero». */
	public static function view( int $user_id ): ?array {
		if ( ! self::on() ) { return null; }
		$s = self::saldo( $user_id );
		if ( $s['acumulado'] <= 0 && $s['pagado'] <= 0 ) { return null; }
		$paused = self::pausa_on() && $s['alTope'];
		return array(
			'acumulado' => $s['acumulado'], 'pagado' => $s['pagado'], 'pendiente' => max( 0, $s['pendiente'] ),
			'linea' => 'Parte de la app: ' . self::cup( $s['acumulado'] ) . ' · Pagado: ' . self::cup( $s['pagado'] ),
			'aviso' => $paused ? '' : ( $s['cerca'] ? 'Puedes ir pagando cuando quieras.' : '' ),
			'pausado' => $paused,
			'pausaTexto' => $paused ? self::PAUSA_TEXTO : '',
			'formas' => $paused ? self::FORMAS : '',
			'tope' => $s['tope'],
			'avisoN' => self::aviso(),
		);
	}

	// ------------------------------------------------------------------ wp-admin: Casa Viva → Dinero por entregar

	private static function can(): bool { return current_user_can( 'manage_woocommerce' ); }

	private static function back( string $flag ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => 'cvd-dinero-mensajeros', 'parte' => $flag ), admin_url( 'admin.php' ) ) . '#parte-app' );
		exit;
	}

	public static function admin_pago(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_parte_pago' );
		$user = absint( $_POST['mensajero'] ?? 0 );
		$amount = absint( preg_replace( '/[^\d]/', '', (string) ( $_POST['importe'] ?? '' ) ) );
		$metodo = sanitize_key( (string) ( $_POST['metodo'] ?? '' ) );
		$nota = sanitize_text_field( (string) ( $_POST['nota'] ?? '' ) );
		$u = $user ? get_userdata( $user ) : null;
		if ( ! $u || ! in_array( 'cvd_messenger', (array) $u->roles, true ) || $amount <= 0 || ! isset( self::METODOS[ $metodo ] ) ) { self::back( 'error' ); }
		$all = self::pagos();
		$all[] = array( 'id' => substr( md5( uniqid( '', true ) ), 0, 10 ), 'user' => $user, 'amount' => $amount, 'metodo' => $metodo, 'nota' => $nota, 'at' => time(), 'by' => get_current_user_id(), 'byName' => wp_get_current_user()->display_name );
		update_option( self::PAGOS, $all, false );
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) { CVD_Palla_Parte_Ledger::sync_pagos(); } // parte-ledger-1712
		if ( class_exists( 'CVD_Palla_Avisos' ) ) { CVD_Palla_Avisos::notificar_pago_manual( $user, $amount, self::METODOS[ $metodo ] ?? $metodo ); } // palla-avisos-1712
		self::back( 'ok' );
	}

	public static function admin_borrar(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_parte_borrar' );
		$id = sanitize_key( (string) ( $_POST['id'] ?? '' ) );
		$all = array_values( array_filter( self::pagos(), static fn( $p ) => (string) ( $p['id'] ?? '' ) !== $id ) );
		update_option( self::PAGOS, $all, false );
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) { CVD_Palla_Parte_Ledger::sync_pagos(); } // parte-ledger-1712
		self::back( 'borrado' );
	}

	public static function admin_ajustes(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_parte_ajustes' );
		update_option( 'cvd_palla_parte_on', empty( $_POST['on'] ) ? 'no' : 'yes', false );
		update_option( 'cvd_palla_parte_pausa', empty( $_POST['pausa'] ) ? 'no' : 'yes', false );
		update_option( 'cvd_palla_parte_tope_cup', max( 1, absint( $_POST['tope'] ?? 3500 ) ), false );
		update_option( 'cvd_palla_parte_aviso_cup', absint( $_POST['aviso'] ?? 2000 ), false );
		self::back( 'ajustes' );
	}

	public static function admin_panel(): void {
		if ( ! is_admin() || ! self::can() ) { return; }
		$screen = isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'cvd-dinero-mensajeros' !== $screen ) { return; }
		$flag = sanitize_key( (string) ( $_GET['parte'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msgs = array( 'ok' => 'Pago anotado.', 'borrado' => 'Pago quitado.', 'ajustes' => 'Ajustes guardados.', 'error' => 'No se anotó: revisa mensajero, importe y método.' );
		$messengers = get_users( array( 'role' => 'cvd_messenger', 'orderby' => 'display_name' ) );
		echo '<div class="wrap" id="parte-app" style="margin-top:24px"><hr><h1>Parte de la app (Pa\'llá)</h1>';
		if ( isset( $msgs[ $flag ] ) ) { echo '<div class="notice notice-' . ( 'error' === $flag ? 'error' : 'success' ) . '"><p>' . esc_html( $msgs[ $flag ] ) . '</p></div>'; }
		echo '<p>Parte de Pa\'llá de la subida del 16-dic (250 CUP cercana, 350 CUP lejana) por cada carrera con mensajero asignado, venga de Pa\'llá, del grupo o de la tienda. El mensajero cobra la mensajería completa. Tope ' . esc_html( self::cup( self::tope() ) ) . ' · aviso desde ' . esc_html( self::cup( self::aviso() ) ) . ' · pausa de carreras nuevas: <strong>' . ( self::pausa_on() ? 'encendida' : 'apagada' ) . '</strong>.</p>';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Mensajero</th><th>Carreras</th><th>Acumulado</th><th>Pagado</th><th>Pendiente</th><th>Estado</th></tr></thead><tbody>';
		$any = false;
		foreach ( $messengers as $m ) {
			$s = self::saldo( $m->ID );
			if ( ! $s['acumulado'] && ! $s['pagado'] ) { continue; }
			$any = true;
			$estado = $s['alTope'] ? ( self::pausa_on() ? '<strong style="color:#a32020">Al tope · carreras nuevas en pausa</strong>' : '<strong>Al tope</strong>' ) : ( $s['cerca'] ? 'Cerca del tope' : '' );
			echo '<tr><td>' . esc_html( $m->display_name ) . '</td><td>' . count( $s['rides'] ) . ' <small>(' . esc_html( implode( ', ', array_map( static fn( $r ) => '#' . $r['number'] . ' ' . $r['cut'] . ' ' . $r['via'], $s['rides'] ) ) ) . ')</small></td><td>' . esc_html( self::cup( $s['acumulado'] ) ) . '</td><td>' . esc_html( self::cup( $s['pagado'] ) ) . '</td><td><strong>' . esc_html( self::cup( $s['pendiente'] ) ) . '</strong></td><td>' . $estado . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( ! $any ) { echo '<tr><td colspan="6">Todavía no hay carreras con parte de la app.</td></tr>'; }
		echo '</tbody></table>';
		if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) { CVD_Palla_Parte_Ledger::admin_linea(); }
		if ( class_exists( 'CVD_Palla_Transferencias' ) ) { CVD_Palla_Transferencias::admin_enlace_parte(); } // palla-transferencias-1712 // parte-ledger-1712

		echo '<h2>Anotar un pago</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">';
		echo '<input type="hidden" name="action" value="cvd_palla_parte_pago">' . wp_nonce_field( 'cvd_palla_parte_pago', '_wpnonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label>Mensajero<br><select name="mensajero" required><option value="">Elige…</option>';
		foreach ( $messengers as $m ) {
			$s = self::saldo( $m->ID );
			echo '<option value="' . esc_attr( $m->ID ) . '">' . esc_html( $m->display_name . ( $s['pendiente'] > 0 ? ' · pendiente ' . self::cup( $s['pendiente'] ) : '' ) . ( $s['alTope'] ? ' · al tope' : '' ) ) . '</option>';
		}
		echo '</select></label><label>Importe (CUP)<br><input type="number" name="importe" min="1" step="1" required style="width:120px"></label>';
		echo '<label>Método<br><select name="metodo">';
		foreach ( self::METODOS as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>'; }
		echo '</select></label><label>Nota<br><input type="text" name="nota" maxlength="160" style="width:220px"></label><button class="button button-primary">Anotar pago</button></form>';

		$pagos = self::pagos();
		if ( $pagos ) {
			echo '<h2>Pagos anotados</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>Cuándo</th><th>Mensajero</th><th>Importe</th><th>Método</th><th>Nota</th><th>Anotó</th><th></th></tr></thead><tbody>';
			foreach ( array_reverse( $pagos ) as $p ) {
				$u = get_userdata( (int) $p['user'] );
				echo '<tr><td>' . esc_html( wp_date( 'd/m H:i', (int) $p['at'] ) ) . '</td><td>' . esc_html( $u ? $u->display_name : '#' . $p['user'] ) . '</td><td>' . esc_html( self::cup( (int) $p['amount'] ) ) . '</td><td>' . esc_html( self::METODOS[ $p['metodo'] ] ?? $p['metodo'] ) . '</td><td>' . esc_html( (string) $p['nota'] ) . '</td><td>' . esc_html( (string) $p['byName'] ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'¿Quitar este pago?\')"><input type="hidden" name="action" value="cvd_palla_parte_borrar"><input type="hidden" name="id" value="' . esc_attr( $p['id'] ) . '">' . wp_nonce_field( 'cvd_palla_parte_borrar', '_wpnonce', true, false ) . '<button class="button-link-delete">Quitar</button></form></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table>';
		}
		if ( current_user_can( 'manage_options' ) ) {
			echo '<h2>Ajustes</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cvd_palla_parte_ajustes">' . wp_nonce_field( 'cvd_palla_parte_ajustes', '_wpnonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<label><input type="checkbox" name="on" value="1" ' . checked( self::on(), true, false ) . '> Enseñar la parte de la app en «Mi dinero»</label><br>';
			echo '<label><input type="checkbox" name="pausa" value="1" ' . checked( 'no' !== get_option( 'cvd_palla_parte_pausa', 'yes' ), true, false ) . '> Pausar carreras nuevas al pasar del tope</label><br>';
			echo '<label>Tope (CUP) <input type="number" name="tope" value="' . esc_attr( self::tope() ) . '" style="width:100px"></label> <label>Aviso desde (CUP) <input type="number" name="aviso" value="' . esc_attr( self::aviso() ) . '" style="width:100px"></label> <button class="button">Guardar</button></form>';
		}
		echo '</div>';
	}
}
require_once __DIR__ . '/class-cvd-palla-parte-ledger.php'; // parte-ledger-1712: libro de cuentas (solo backend)
