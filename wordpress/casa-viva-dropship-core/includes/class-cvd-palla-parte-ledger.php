<?php
/**
 * parte-ledger-1712 (Ernesto 17-dic-2026): libro de cuentas de la parte de Pa'llá por mensajero.
 * Solo backend: el mensajero sigue viendo lo mismo (CVD_Palla_Parte::view calcula al vuelo). El libro deja
 * fija cada carrera y cada pago para la cuenta histórica y para avisar a quien no usa Pa'llá.
 * - Una fila por pedido (ref «o:ID», tipo carrera): mensajero, tarifa, nivel, parte, vía (Pa'llá/grupo/asignada) y estado
 *   (asignada → entregada; anulada si se cancela, se queda sin mensajero o la parte pasa a 0). Se mantiene en cada guardado
 *   del pedido (woocommerce_after_order_object_save: asignar desde Pa'llá, grupo o tienda, pase, entregar, cancelar,
 *   cambio de tarifa desde el vale) y con una pasada cada hora como red de seguridad.
 * - Una fila por pago (ref «p:ID», tipo pago) espejo de cvd_palla_parte_pagos (pantalla «Dinero por entregar»).
 * - Saldo = carreras no anuladas − pagos anotados. Apagar los enganches: opción cvd_palla_parte_ledger_on = no.
 */
final class CVD_Palla_Parte_Ledger {
	public const DB_VERSION = '2';
	public const CASH_METHOD = 'efectivo_tienda';
	public const CRON = 'cvd_palla_parte_ledger_tick';
	private const ENTREGADA = array( 'delivered', 'closed', 'handed_over', 'cash_returned' );

	public static function table(): string { global $wpdb; return $wpdb->prefix . 'cvd_palla_parte_ledger'; }
	public static function on(): bool { return 'no' !== get_option( 'cvd_palla_parte_ledger_on', 'yes' ); }

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 5 );
		add_action( 'woocommerce_after_order_object_save', array( __CLASS__, 'on_save' ), 99, 1 );
		add_action( self::CRON, array( __CLASS__, 'backfill' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	public static function maybe_install(): void {
		if ( self::DB_VERSION === get_option( 'cvd_palla_parte_ledger_db', '' ) ) { return; }
		self::install();
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$t = self::table();
		dbDelta( "CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ref varchar(40) NOT NULL,
  tipo varchar(10) NOT NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  messenger_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  fee_cup int(11) NOT NULL DEFAULT 0,
  nivel varchar(10) NOT NULL DEFAULT '',
  cup int(11) NOT NULL DEFAULT 0,
  via varchar(12) NOT NULL DEFAULT '',
  estado varchar(12) NOT NULL DEFAULT '',
  metodo varchar(20) NOT NULL DEFAULT '',
  nota varchar(190) NOT NULL DEFAULT '',
  by_user bigint(20) unsigned NOT NULL DEFAULT 0,
  received_by bigint(20) unsigned NOT NULL DEFAULT 0,
  received_at datetime DEFAULT NULL,
  cash_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  cash_cup int(11) NOT NULL DEFAULT 0,
  cash_legacy_cup int(11) NOT NULL DEFAULT 0,
  cash_revision int(10) unsigned NOT NULL DEFAULT 0,
  cash_audit longtext,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY ref (ref),
  KEY messenger (messenger_user_id,tipo,estado),
  KEY order_id (order_id),
  KEY cash_messenger (cash_user_id,cash_cup)
) {$charset};" );
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$t}" );
		if ( is_array( $columns ) && ! array_diff( array( 'received_by', 'received_at', 'cash_user_id', 'cash_cup', 'cash_legacy_cup', 'cash_revision', 'cash_audit' ), $columns ) ) {
			update_option( 'cvd_palla_parte_ledger_db', self::DB_VERSION, false );
		}
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 300, 'hourly', self::CRON ); }
	}

	public static function on_save( $order ): void {
		if ( ! self::on() || ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) { return; }
		try { self::sync_order( $order ); } catch ( \Throwable $e ) { error_log( 'parte-ledger: ' . $e->getMessage() ); } // nunca romper el guardado del pedido
	}

	private static function now(): string { return current_time( 'mysql', true ); }

	private static function ride_version( array $row ): array {
		$where = array( 'id' => (int) $row['id'] );
		if ( isset( $row['cash_revision'] ) ) { $where['cash_revision'] = (int) $row['cash_revision']; }
		return $where;
	}

	public static function cash_ready(): bool {
		return self::DB_VERSION === get_option( 'cvd_palla_parte_ledger_db', '' );
	}

	/** Los cobros por carrera se suman a los abonos globales sin escribir la opción que usan SMS y transferencias. */
	public static function cash_totals( int $user_id = 0 ): array {
		global $wpdb;
		if ( ! self::cash_ready() ) { return array(); }
		$t = self::table();
		$filter = $user_id ? $wpdb->prepare( ' AND cash_user_id=%d', $user_id ) : '';
		$rows = $wpdb->get_results( "SELECT cash_user_id, SUM(cash_cup) AS cup FROM {$t} WHERE tipo='carrera' AND cash_cup>0{$filter} GROUP BY cash_user_id", ARRAY_A );
		return array_map( 'intval', array_column( (array) $rows, 'cup', 'cash_user_id' ) );
	}

	/** Aplica los abonos sin pedido a las carreras entregadas más antiguas, sin modificar esos abonos. */
	private static function allocate_cash_due( array $rides, array $payments ): array {
		$credit = array();
		foreach ( $payments as $payment ) {
			$user_id = (int) $payment['user'];
			$credit[ $user_id ] = ( $credit[ $user_id ] ?? 0 ) + max( 0, (int) $payment['amount'] );
		}
		foreach ( $rides as &$ride ) {
			$ride['legacyShort'] = 0;
			if ( (int) $ride['cash_cup'] > 0 ) {
				$user_id = (int) $ride['cash_user_id'];
				$remaining = ( $credit[ $user_id ] ?? 0 ) - (int) $ride['cash_legacy_cup'];
				$ride['legacyShort'] = max( 0, -$remaining );
				$credit[ $user_id ] = max( 0, $remaining );
			}
		}
		unset( $ride );
		foreach ( $rides as &$ride ) {
			$user_id = (int) $ride['messenger_user_id'];
			$part = (int) $ride['cup'];
			$ride['due'] = 0;
			if ( 'entregada' === $ride['estado'] && ! (int) $ride['cash_cup'] ) {
				$covered = min( $part, $credit[ $user_id ] ?? 0 );
				$credit[ $user_id ] = ( $credit[ $user_id ] ?? 0 ) - $covered;
				$ride['due'] = $part - $covered;
			}
		}
		unset( $ride );
		return $rides;
	}

	private static function cash_rides( int $user_id = 0 ) {
		global $wpdb;
		$t = self::table();
		$filter = $user_id ? $wpdb->prepare( ' AND (messenger_user_id=%d OR cash_user_id=%d)', $user_id, $user_id ) : '';
		$rows = $wpdb->get_results( "SELECT id, order_id, messenger_user_id, cup, estado, created_at, received_by, received_at, cash_user_id, cash_cup, cash_legacy_cup, cash_revision FROM {$t} WHERE tipo='carrera' AND (cash_cup>0 OR (estado='entregada' AND cup>0)){$filter} ORDER BY created_at, id", ARRAY_A );
		if ( $wpdb->last_error ) { return new WP_Error( 'palla_cash_read', 'No se pudo leer el libro de cuentas.', array( 'status' => 503 ) ); }
		// El ledger histórico también contabiliza «en camino», pero la tienda solo cobra carreras entregadas.
		$rows = array_filter( $rows, static function ( array $row ): bool {
			if ( (int) $row['cash_cup'] > 0 ) { return true; }
			$order = wc_get_order( (int) $row['order_id'] );
			if ( ! $order instanceof WC_Order || ! CVD_Palla_Parte::cuenta( $order ) ) { return false; }
			$status = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : '';
			return 'handed_over' !== $status && ( in_array( $status, self::ENTREGADA, true ) || 'completed' === $order->get_status() );
		} );
		return self::allocate_cash_due( $rows, CVD_Palla_Parte::pagos( $user_id ) );
	}

	public static function cash_rows( bool $admin ) {
		if ( ! self::cash_ready() ) { return new WP_Error( 'palla_cash_schema', 'El libro de cuentas está actualizándose.', array( 'status' => 503 ) ); }
		$rows = self::cash_rides();
		if ( is_wp_error( $rows ) ) { return $rows; }
		$enabled = self::on() && CVD_Palla_Parte::on();
		$result = array();
		foreach ( $rows as $row ) {
			$paid = (int) $row['cash_cup'] > 0;
			if ( ! $admin && ( ! $enabled || $paid || ! $row['due'] ) ) { continue; }
			$uid = (int) $row['messenger_user_id'];
			$user = get_userdata( $paid ? (int) $row['cash_user_id'] : $uid );
			$receiver = $admin && $paid ? get_userdata( (int) $row['received_by'] ) : false;
			$order = wc_get_order( (int) $row['order_id'] );
			$result[] = array(
				'id' => (int) $row['id'],
				'number' => $order ? (string) $order->get_order_number() : (string) $row['order_id'],
				'user' => $paid ? (int) $row['cash_user_id'] : $uid,
				'name' => $user ? $user->display_name : 'Mensajero #' . ( $paid ? (int) $row['cash_user_id'] : $uid ),
				'date' => wp_date( 'd/m/Y H:i', strtotime( $row['created_at'] . ' UTC' ) ),
				'part' => (int) $row['cup'],
				'due' => $row['due'],
				'cash' => (int) $row['cash_cup'],
				'receivedBy' => $receiver ? $receiver->display_name : '',
				'receivedAt' => $paid ? wp_date( 'd/m/Y H:i:s', strtotime( $row['received_at'] . ' UTC' ) ) : '',
				'revision' => (int) $row['cash_revision'],
				'canReceive' => $enabled && ! $paid && $row['due'] > 0,
				'status' => $paid ? ( 'pagada' === $row['estado'] && ! $row['legacyShort'] ? 'Pagada' : 'Pago por revisar' ) : ( $row['due'] ? 'Pendiente' : 'Cubierta por abonos previos' ),
			);
		}
		return array( 'ok' => true, 'rows' => $result );
	}

	/** Altera únicamente la fila de la carrera. La revisión evita repetir una acción tras un deshacer. */
	public static function change_cash( int $id, int $revision, int $user_id, int $due, bool $undo ) {
		global $wpdb;
		if ( ! self::cash_ready() || ( ! $undo && ( ! self::on() || ! CVD_Palla_Parte::on() ) ) ) {
			return new WP_Error( 'palla_cash_disabled', 'El cobro por carrera no está disponible.', array( 'status' => 503 ) );
		}
		$actor = get_current_user_id();
		if ( ! $actor ) { return new WP_Error( 'palla_cash_user', 'Inicia sesión para registrar el cobro.', array( 'status' => 401 ) ); }
		$t = self::table();
		$lock = 'cvd_palla_cash_' . md5( $t );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'palla_cash_busy', 'Caja está ocupada. Inténtalo de nuevo.', array( 'status' => 503 ) );
		}
		try {
			return self::write_cash( $id, $revision, $user_id, $due, $undo, $actor );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function write_cash( int $id, int $revision, int $user_id, int $due, bool $undo, int $actor ) {
		global $wpdb;
		$t = self::table();
		$sql = $wpdb->prepare( "SELECT * FROM {$t} WHERE id=%d AND tipo='carrera'", $id );
		$row = $wpdb->get_row( $sql, ARRAY_A );
		$conflict = new WP_Error( 'palla_cash_changed', 'La carrera o su saldo cambió. Actualiza la lista y revisa el importe.', array( 'status' => 409 ) );
		if ( ! $row ) { return new WP_Error( 'palla_cash_missing', 'Carrera no encontrada.', array( 'status' => 404 ) ); }
		$active = (int) $row['cash_cup'] > 0;
		if ( $revision + 1 === (int) $row['cash_revision'] && $active !== $undo ) {
			if ( $undo || ( $user_id === (int) $row['cash_user_id'] && $due === (int) $row['cash_cup'] ) ) {
				return array( 'ok' => true, 'message' => $undo ? 'El cobro ya estaba revertido.' : 'La carrera ya estaba pagada.' );
			}
		}
		if ( $revision !== (int) $row['cash_revision'] || $active !== $undo ) { return $conflict; }
		if ( ! $undo ) {
			$order = wc_get_order( (int) $row['order_id'] );
			if ( ! $order instanceof WC_Order || 'antes' === self::sync_order( $order ) ) { return $conflict; }
			$row = $wpdb->get_row( $sql, ARRAY_A );
			if ( ! $row || 'entregada' !== $row['estado'] || $user_id !== (int) $row['messenger_user_id'] ) { return $conflict; }
			$rides = self::cash_rides( $user_id );
			if ( is_wp_error( $rides ) ) { return $rides; }
			$amounts = array_column( $rides, 'due', 'id' );
			if ( $due <= 0 || $due !== ( $amounts[ $id ] ?? 0 ) ) { return $conflict; }
		}
		$now = self::now();
		$audit = json_decode( (string) $row['cash_audit'], true );
		$audit = is_array( $audit ) ? $audit : array();
		$audit[] = array(
			'action' => $undo ? 'revertido' : 'recibido', 'by' => $actor, 'at' => $now,
			'user' => $undo ? (int) $row['cash_user_id'] : $user_id,
			'cup' => $undo ? (int) $row['cash_cup'] : $due, 'method' => self::CASH_METHOD,
		);
		$change = array( 'cash_revision' => $revision + 1, 'cash_audit' => wp_json_encode( $audit ), 'updated_at' => $now );
		if ( $undo ) {
			$change += array( 'estado' => 'pagada' === $row['estado'] ? 'entregada' : $row['estado'], 'cash_cup' => 0, 'cash_legacy_cup' => 0 );
		} else {
			$change += array(
				'estado' => 'pagada', 'metodo' => self::CASH_METHOD, 'received_by' => $actor, 'received_at' => $now,
				'cash_user_id' => $user_id, 'cash_cup' => $due, 'cash_legacy_cup' => (int) $row['cup'] - $due,
			);
		}
		$updated = $wpdb->update( $t, $change, self::ride_version( $row ) + array(
			'estado' => $row['estado'], 'messenger_user_id' => (int) $row['messenger_user_id'], 'cup' => (int) $row['cup'],
		) );
		if ( false === $updated ) { return new WP_Error( 'palla_cash_write', 'No se pudo guardar el cobro.', array( 'status' => 503 ) ); }
		if ( 1 !== $updated ) { return $conflict; }
		return array( 'ok' => true, 'message' => $undo ? 'Cobro revertido.' : 'Pago en efectivo registrado.' );
	}

	/** Deja la fila del pedido igual que el cálculo al vuelo (CVD_Palla_Parte::cut_of + cuenta). Idempotente. */
	public static function sync_order( WC_Order $order ): string {
		global $wpdb;
		if ( ! class_exists( 'CVD_Palla_Parte' ) ) { return 'sin-parte'; }
		$desde = CVD_Palla_Parte::desde();
		$created = $order->get_date_created();
		if ( ! $desde || ! $created || $created->getTimestamp() < $desde ) { return 'antes'; }
		if ( self::DB_VERSION !== get_option( 'cvd_palla_parte_ledger_db', '' ) ) { self::install(); }
		$t = self::table();
		$ref = 'o:' . $order->get_id();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE ref=%s", $ref ), ARRAY_A );
		$uid = absint( $order->get_meta( '_cvd_messenger_user_id', true ) );
		$cut = CVD_Palla_Parte::cut_of( $order );
		$test = class_exists( 'CVD_Tarjeta_Carrera' ) && CVD_Tarjeta_Carrera::is_test( $order );
		if ( ! $uid || $cut <= 0 || $test ) {
			if ( $row && 'anulada' !== $row['estado'] ) {
				$wpdb->update( $t, array( 'estado' => 'anulada', 'updated_at' => self::now() ), self::ride_version( $row ) );
				return 'anulada';
			}
			return 'nada';
		}
		$ds = class_exists( 'CVD_Delivery' ) ? CVD_Delivery::status( $order ) : '';
		$estado = ! CVD_Palla_Parte::cuenta( $order ) ? 'anulada' : ( ( in_array( $ds, self::ENTREGADA, true ) || 'completed' === $order->get_status() ) ? 'entregada' : 'asignada' );
		if ( 'entregada' === $estado && ! empty( $row['cash_cup'] ) && $uid === (int) $row['cash_user_id'] && $cut === (int) $row['cash_cup'] + (int) $row['cash_legacy_cup'] ) {
			$estado = 'pagada';
		}
		$fee = absint( $order->get_meta( '_cvd_shipping_fee_cup', true ) );
		$data = array(
			'messenger_user_id' => $uid,
			'fee_cup' => $fee,
			'nivel' => class_exists( 'CVD_Delivery' ) ? CVD_Delivery::palla_nivel( (float) $fee ) : '',
			'cup' => $cut,
			'via' => '' !== (string) $order->get_meta( '_cvd_palla_claimed_at', true ) ? 'palla' : ( absint( $order->get_meta( '_cvd_direct_assignment', true ) ) ? 'asignada' : 'grupo' ),
			'estado' => $estado,
		);
		if ( ! $row ) {
			$wpdb->insert( $t, $data + array( 'ref' => $ref, 'tipo' => 'carrera', 'order_id' => $order->get_id(), 'created_at' => gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ), 'updated_at' => self::now() ) );
			return 'nueva';
		}
		$cambio = false;
		foreach ( $data as $k => $v ) { if ( (string) $row[ $k ] !== (string) $v ) { $cambio = true; break; } }
		if ( $cambio ) { $wpdb->update( $t, $data + array( 'updated_at' => self::now() ), self::ride_version( $row ) ); return 'cambiada'; }
		return 'igual';
	}

	/** Espejo de los pagos de la pantalla «Dinero por entregar» (opción cvd_palla_parte_pagos). */
	public static function sync_pagos(): array {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( 'cvd_palla_parte_ledger_db', '' ) ) { self::install(); }
		$t = self::table();
		$vivos = array();
		$n = array( 'nuevos' => 0, 'quitados' => 0 );
		foreach ( CVD_Palla_Parte::pagos() as $p ) {
			$id = sanitize_key( (string) ( $p['id'] ?? '' ) );
			if ( '' === $id ) { continue; }
			$ref = 'p:' . $id;
			$vivos[] = $ref;
			$exists = $wpdb->get_row( $wpdb->prepare( "SELECT id, estado FROM {$t} WHERE ref=%s", $ref ), ARRAY_A );
			if ( $exists ) {
				if ( 'anotado' !== $exists['estado'] ) { $wpdb->update( $t, array( 'estado' => 'anotado', 'updated_at' => self::now() ), array( 'id' => $exists['id'] ) ); }
				continue;
			}
			$wpdb->insert( $t, array(
				'ref' => $ref, 'tipo' => 'pago', 'messenger_user_id' => (int) ( $p['user'] ?? 0 ), 'cup' => (int) ( $p['amount'] ?? 0 ),
				'estado' => 'anotado', 'metodo' => sanitize_key( (string) ( $p['metodo'] ?? '' ) ), 'nota' => mb_substr( (string) ( $p['nota'] ?? '' ), 0, 190 ),
				'by_user' => (int) ( $p['by'] ?? 0 ), 'created_at' => gmdate( 'Y-m-d H:i:s', (int) ( $p['at'] ?? time() ) ), 'updated_at' => self::now(),
			) );
			$n['nuevos']++;
		}
		foreach ( $wpdb->get_col( "SELECT ref FROM {$t} WHERE tipo='pago' AND estado='anotado'" ) as $ref ) {
			if ( ! in_array( $ref, $vivos, true ) ) { $wpdb->update( $t, array( 'estado' => 'quitado', 'updated_at' => self::now() ), array( 'ref' => $ref ) ); $n['quitados']++; }
		}
		return $n;
	}

	/** Pasada completa desde cvd_palla_cut_desde (backfill y red de seguridad horaria). */
	public static function backfill(): array {
		$out = array();
		if ( ! self::on() || ! class_exists( 'CVD_Palla_Parte' ) || ! CVD_Palla_Parte::desde() ) { return $out; }
		$orders = wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'date_created' => '>=' . CVD_Palla_Parte::desde(), 'status' => array_keys( wc_get_order_statuses() ) ) );
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order ) { continue; }
			$r = self::sync_order( $o );
			$out[ $r ] = ( $out[ $r ] ?? 0 ) + 1;
		}
		$out['pagos'] = self::sync_pagos();
		update_option( 'cvd_palla_parte_ledger_last', time(), false );
		return $out;
	}

	public static function saldo( int $user_id ): array {
		global $wpdb;
		$t = self::table();
		$acum = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(cup),0) FROM {$t} WHERE messenger_user_id=%d AND tipo='carrera' AND estado<>'anulada'", $user_id ) );
		$pag = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(cup),0) FROM {$t} WHERE messenger_user_id=%d AND tipo='pago' AND estado='anotado'", $user_id ) );
		$pag += self::cash_totals( $user_id )[ $user_id ] ?? 0;
		return array( 'acumulado' => $acum, 'pagado' => $pag, 'pendiente' => $acum - $pag );
	}

	private static function fecha( string $utc ): string {
		$ts = strtotime( $utc . ' UTC' );
		$m = array( 1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		return $ts ? wp_date( 'j', $ts ) . ' ' . $m[ (int) wp_date( 'n', $ts ) ] : '';
	}

	private static function miles( int $n ): string { return number_format( $n, 0, ',', '.' ); }

	/**
	 * mi-cuenta-1712: lo que enseña «Mi cuenta» en Pa'llá (GET /palla/cuenta). Del libro: pendiente, tope y aviso,
	 * carreras no anuladas (zona, fecha, tarifa, parte; las 60 últimas) y pagos anotados.
	 */
	public static function cuenta( int $user_id ): array {
		global $wpdb;
		$t = self::table();
		$s = self::saldo( $user_id );
		$tope = CVD_Palla_Parte::tope();
		$pend = max( 0, $s['pendiente'] );
		$car = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT order_id, fee_cup, cup, created_at FROM {$t} WHERE messenger_user_id=%d AND tipo='carrera' AND estado<>'anulada' ORDER BY created_at DESC, id DESC LIMIT 60", $user_id ), ARRAY_A ) as $r ) {
			$o = wc_get_order( (int) $r['order_id'] );
			$car[] = array(
				'zona' => $o instanceof WC_Order && class_exists( 'CVD_Delivery' ) ? CVD_Delivery::destination_zone( $o ) : '#' . (int) $r['order_id'],
				'fecha' => self::fecha( (string) $r['created_at'] ),
				'tarifa' => self::miles( (int) $r['fee_cup'] ) . ' CUP',
				'parte' => self::miles( (int) $r['cup'] ),
			);
		}
		$pag = array();
		$payments = $wpdb->prepare( "SELECT cup, metodo, created_at, id FROM {$t} WHERE messenger_user_id=%d AND tipo='pago' AND estado='anotado'", $user_id );
		if ( self::cash_ready() ) {
			$payments .= $wpdb->prepare( " UNION ALL SELECT cash_cup AS cup, metodo, received_at AS created_at, id FROM {$t} WHERE cash_user_id=%d AND tipo='carrera' AND cash_cup>0", $user_id );
		}
		foreach ( (array) $wpdb->get_results( $payments . ' ORDER BY created_at DESC, id DESC LIMIT 60', ARRAY_A ) as $r ) {
			$pag[] = array(
				'metodo' => self::CASH_METHOD === $r['metodo'] ? 'Efectivo en tienda' : ( CVD_Palla_Parte::METODOS[ (string) $r['metodo'] ] ?? 'Pago' ),
				'fecha' => self::fecha( (string) $r['created_at'] ),
				'importe' => '−' . self::miles( (int) $r['cup'] ) . ' CUP',
			);
		}
		$pausado = CVD_Palla_Parte::pausa_on() && $s['pendiente'] > $tope;
		return array(
			'ok' => true,
			'pendiente' => $pend, 'pendienteText' => self::miles( $pend ) . ' CUP',
			'acumulado' => $s['acumulado'], 'pagado' => $s['pagado'],
			'tope' => $tope, 'aviso' => CVD_Palla_Parte::aviso(),
			'pausado' => $pausado,
			'pausaTexto' => $pausado ? CVD_Palla_Parte::PAUSA_TEXTO : '',
			'formas' => $pausado ? CVD_Palla_Parte::FORMAS : '',
			'carreras' => $car, 'pagos' => $pag,
		);
	}

	/** Mensajeros con algo en el libro o en el cálculo al vuelo, y si coinciden. */
	public static function comparar(): array {
		global $wpdb;
		$ids = array_map( 'absint', $wpdb->get_col( 'SELECT DISTINCT messenger_user_id FROM ' . self::table() ) );
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'fields' => 'ID' ) ) as $id ) {
			$s = CVD_Palla_Parte::saldo( (int) $id );
			if ( $s['acumulado'] || $s['pagado'] ) { $ids[] = (int) $id; }
		}
		$rows = array();
		foreach ( array_unique( $ids ) as $id ) {
			if ( ! $id ) { continue; }
			$v = CVD_Palla_Parte::saldo( $id );
			$l = self::saldo( $id );
			$rows[ $id ] = array( 'vuelo' => $v['pendiente'], 'libro' => $l['pendiente'], 'ok' => $v['pendiente'] === $l['pendiente'] && $v['acumulado'] === $l['acumulado'] && $v['pagado'] === $l['pagado'] );
		}
		return $rows;
	}

	/** Línea en «Dinero por entregar» (solo administración). */
	public static function admin_linea(): void {
		if ( ! self::on() ) { return; }
		$mal = array_filter( self::comparar(), static fn( $r ) => ! $r['ok'] );
		$last = (int) get_option( 'cvd_palla_parte_ledger_last', 0 );
		echo '<p class="description">Libro de cuentas: ' . ( $mal ? '<strong style="color:#a32020">no coincide en ' . count( $mal ) . ' mensajero(s)</strong> (se corrige solo en la próxima pasada horaria)' : 'coincide con lo que ve cada mensajero' ) . ( $last ? ' · última pasada ' . esc_html( wp_date( 'd-m H:i', $last ) ) : '' ) . '.</p>';
	}
}
