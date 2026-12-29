<?php
/**
 * palla-perfil-1712 + palla-pantallas-perfil-1712: pestaña «Perfil» y subpantallas del mensajero en Pa'llá.
 *  - GET  /palla/perfil                       → nombre, iniciales, foto, vehículo, carné, reputación y cuenta.
 *  - POST /palla/perfil/foto                  → sube o cambia la foto de perfil (JPG/PNG/WebP, máx. 5 MB).
 *  - POST /palla/perfil/foto/quitar           → quita la foto (vuelven las iniciales).
 *  - GET  /palla/perfil/reputacion            → desglose 5★–1★, % a tiempo, % aceptadas, % canceladas, comentarios reales y carreras por semana/mes.
 *  - POST /palla/seguridad/clave              → cambia o establece la contraseña (compatible con REV kit1712entrada).
 *  - POST /palla/seguridad/correo             → actualiza el correo electrónico del mensajero.
 *  - POST /palla/seguridad/google/desvincular → desvincula la cuenta de Google.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Perfil {
	private const NS        = 'casa-viva/v1';
	public const META_FOTO  = '_cvd_palla_foto';      // array( 'url' => …, 'file' => nombre, 'at' => unix )
	public const DIR        = 'palla-perfil';
	public const MAX        = 5 * 1024 * 1024;
	public const LADO       = 512;
	public const MIN_BASE   = 5;
	public const DIAS       = 90;
	private const CACHE     = 'cvd_palla_perfil_m_';
	private const CACHE_REP = 'cvd_palla_perfil_r_';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'olvidar_pedido' ), 70 );
	}

	public static function routes(): void {
		$auth = array( 'CVD_Palla_Api', 'permission' );
		register_rest_route( self::NS, '/palla/perfil', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'perfil' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/perfil/foto', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'subir' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/perfil/foto/quitar', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'quitar' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/perfil/reputacion', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'reputacion_detalle' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/seguridad/clave', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'cambiar_clave' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/seguridad/correo', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'cambiar_correo' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/seguridad/google/desvincular', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'desvincular_google' ), 'permission_callback' => $auth ) );
	}

	public static function olvidar_pedido( $order_id ): void {
		$o = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$u = $o ? absint( $o->get_meta( '_cvd_messenger_user_id', true ) ) : 0;
		if ( $u ) {
			delete_transient( self::CACHE . $u );
			delete_transient( self::CACHE_REP . $u );
		}
	}

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá: perfil privado del mensajero' );
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	// ------------------------------------------------------------------ cuentas puras (se prueban sin WordPress)

	/** «Carlos Manuel Pérez» → «CP»; «Yoel» → «YO». */
	public static function iniciales( string $nombre ): string {
		$p = array_values( array_filter( preg_split( '/\s+/u', trim( $nombre ) ) ?: array(), static fn( $x ) => '' !== $x ) );
		if ( ! $p ) { return '?'; }
		$a = mb_strtoupper( mb_substr( $p[0], 0, 1 ) );
		$b = count( $p ) > 1 ? mb_strtoupper( mb_substr( $p[ count( $p ) > 2 ? 2 : 1 ], 0, 1 ) ) : mb_strtoupper( mb_substr( $p[0], 1, 1 ) );
		return $a . $b;
	}

	/** 'Y-m-d H:i:s' en UTC (como guarda WooCommerce las marcas) → unix, o 0. */
	public static function utc( string $s ): int {
		$s = trim( $s );
		if ( '' === $s ) { return 0; }
		if ( ctype_digit( $s ) ) { return (int) $s; }
		$t = strtotime( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s ) ? $s . ' UTC' : $s );
		return $t ?: 0;
	}

	/** Fin del plazo prometido en unix: día (Y-m-d, hora local) + franja. 0 si no hay día. */
	public static function plazo( string $dia, string $franja, DateTimeZone $tz ): int {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dia ) ) { return 0; }
		$hora = array( 'morning' => '13:00:00', 'afternoon' => '19:00:00' )[ $franja ] ?? '23:59:59';
		try { return ( new DateTimeImmutable( $dia . ' ' . $hora, $tz ) )->getTimestamp(); } catch ( Exception $e ) { return 0; }
	}

	/**
	 * $filas: una por pedido a su nombre: status, delivered, accepted, dia, franja, directa (bool), creado (unix),
	 *         entrego (str), rating (int 0..5), comentario (str), ratingAt (unix).
	 * $log: entradas de cvd_cadena_log (t, kind, messenger). → array con entregas, aTiempo, aceptadas, canceladas y sus bases.
	 */
	public static function calcular( array $filas, array $log, int $uid, int $now, DateTimeZone $tz ): array {
		$desde = $now - self::DIAS * 86400;
		$entregas = 0; $med = 0; $ok = 0; $acept = 0; $no = 0; $canc = 0; $total90 = 0;
		foreach ( $filas as $f ) {
			$st = (string) ( $f['status'] ?? '' );
			$cerrada = 'closed' === $st;
			if ( $cerrada ) { $entregas++; }
			$creado = (int) ( $f['creado'] ?? 0 );
			if ( $creado && $creado < $desde ) { continue; }
			$total90++;
			if ( 'cancelled' === $st ) { $canc++; }
			if ( $cerrada ) {
				$fin = self::plazo( (string) ( $f['dia'] ?? '' ), (string) ( $f['franja'] ?? '' ), $tz );
				$ent = self::utc( (string) ( $f['entrego'] ?? '' ) );
				$acc = self::utc( (string) ( $f['accepted'] ?? '' ) );
				if ( $fin && $ent && ! ( $acc && $acc > $fin ) ) { $med++; if ( $ent <= $fin ) { $ok++; } }
			}
			if ( ! empty( $f['directa'] ) && '' !== (string) ( $f['accepted'] ?? '' ) && 'cancelled' !== $st ) { $acept++; }
		}
		$sueltas = 0;
		foreach ( $log as $e ) {
			if ( (int) ( $e['messenger'] ?? 0 ) !== $uid || (int) ( $e['t'] ?? 0 ) < $desde ) { continue; }
			$kind = (string) ( $e['kind'] ?? '' );
			if ( in_array( $kind, array( 'sin_respuesta', 'suelta' ), true ) ) { $no++; }
			if ( 'suelta' === $kind ) { $sueltas++; }
		}
		$asig = $acept + $no;
		$cancBase = $total90 + $sueltas;
		$cancNum  = $canc + $sueltas;
		return array(
			'entregas'       => $entregas,
			'aTiempo'        => $med >= self::MIN_BASE ? (int) round( $ok * 100 / $med ) : null,
			'aTiempoBase'    => $med,
			'aceptadas'      => $asig >= self::MIN_BASE ? (int) round( $acept * 100 / $asig ) : null,
			'aceptadasBase'  => $asig,
			'canceladas'     => $cancBase >= self::MIN_BASE ? (int) round( $cancNum * 100 / $cancBase ) : null,
			'canceladasBase' => $cancBase,
			'canceladasNum'  => $cancNum,
		);
	}

	/** Calcula desglose 5★–1★, comentarios recientes y carreras por semana y mes (hora local). */
	public static function calcular_detalle( array $filas, array $log, int $uid, int $now, DateTimeZone $tz ): array {
		$base = self::calcular( $filas, $log, $uid, $now, $tz );
		$desglose = array( '5' => 0, '4' => 0, '3' => 0, '2' => 0, '1' => 0 );
		$suma = 0; $totalR = 0;
		$comentarios = array();

		$ahora = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		$dow = (int) $ahora->format( 'N' ); // 1=lunes..7=domingo
		$lun0 = $ahora->setTime( 0, 0, 0 )->modify( '-' . ( $dow - 1 ) . ' days' );

		$mesesCorto = array( 1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic' );
		$semanas = array();
		for ( $i = 3; $i >= 0; $i-- ) {
			$ini = $lun0->modify( '-' . ( $i * 7 ) . ' days' );
			$fin = $ini->modify( '+7 days' );
			$lbl = 0 === $i ? 'Esta sem.' : ( 1 === $i ? 'Pasada' : $ini->format( 'j' ) . ' ' . $mesesCorto[ (int) $ini->format( 'n' ) ] );
			$semanas[] = array( 'ini' => $ini->getTimestamp(), 'fin' => $fin->getTimestamp(), 'label' => $lbl, 'total' => 0 );
		}

		$mes0 = $ahora->setDate( (int) $ahora->format( 'Y' ), (int) $ahora->format( 'n' ), 1 )->setTime( 0, 0, 0 );
		$meses = array();
		for ( $i = 3; $i >= 0; $i-- ) {
			$ini = $mes0->modify( '-' . $i . ' months' );
			$fin = $ini->modify( '+1 month' );
			$lbl = $mesesCorto[ (int) $ini->format( 'n' ) ];
			$meses[] = array( 'ini' => $ini->getTimestamp(), 'fin' => $fin->getTimestamp(), 'label' => $lbl, 'total' => 0 );
		}

		foreach ( $filas as $f ) {
			$r = (int) ( $f['rating'] ?? 0 );
			if ( $r >= 1 && $r <= 5 ) {
				$desglose[ (string) $r ]++;
				$suma += $r;
				$totalR++;
			}
			$com = trim( (string) ( $f['comentario'] ?? '' ) );
			if ( '' !== $com ) {
				$ts = (int) ( $f['ratingAt'] ?? $f['creado'] ?? 0 );
				$fecha = $ts ? ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'j/m/Y' ) : '';
				$comentarios[] = array(
					'estrellas' => $r >= 1 && $r <= 5 ? $r : 5,
					'texto'     => mb_substr( $com, 0, 260 ),
					'fecha'     => $fecha,
					'ts'        => $ts,
				);
			}
			if ( 'closed' === ( $f['status'] ?? '' ) ) {
				$t = self::utc( (string) ( $f['delivered'] ?? '' ) ) ?: (int) ( $f['creado'] ?? 0 );
				if ( $t ) {
					foreach ( $semanas as &$s ) {
						if ( $t >= $s['ini'] && $t < $s['fin'] ) { $s['total']++; break; }
					}
					unset( $s );
					foreach ( $meses as &$m ) {
						if ( $t >= $m['ini'] && $t < $m['fin'] ) { $m['total']++; break; }
					}
					unset( $m );
				}
			}
		}

		usort( $comentarios, static fn( $a, $b ) => ( $b['ts'] ?? 0 ) <=> ( $a['ts'] ?? 0 ) );
		$comentarios = array_map( static fn( $c ) => array( 'estrellas' => $c['estrellas'], 'texto' => $c['texto'], 'fecha' => $c['fecha'] ), array_slice( $comentarios, 0, 10 ) );

		$semHist = array_map( static fn( $s ) => array( 'label' => $s['label'], 'total' => $s['total'] ), $semanas );
		$mesHist = array_map( static fn( $m ) => array( 'label' => $m['label'], 'total' => $m['total'] ), $meses );

		return $base + array(
			'valoracion'   => $totalR ? round( $suma / $totalR, 1 ) : null,
			'valoraciones' => $totalR,
			'desglose'     => $desglose,
			'comentarios'  => $comentarios,
			'semana'       => array(
				'actual'    => $semHist[3]['total'] ?? 0,
				'anterior'  => $semHist[2]['total'] ?? 0,
				'historial' => $semHist,
			),
			'mes'          => array(
				'actual'    => $mesHist[3]['total'] ?? 0,
				'anterior'  => $mesHist[2]['total'] ?? 0,
				'historial' => $mesHist,
			),
		);
	}

	/** Primera vez que el propio mensajero marcó la entrega (handed_over o delivered) en el historial → 'Y-m-d H:i:s' UTC o ''. */
	public static function entrego( array $hist, int $uid ): string {
		foreach ( $hist as $h ) {
			if ( is_array( $h ) && in_array( (string) ( $h['to'] ?? '' ), array( 'handed_over', 'delivered' ), true ) && (int) ( $h['actor_user_id'] ?? 0 ) === $uid ) { return (string) ( $h['at'] ?? '' ); }
		}
		return '';
	}

	// ------------------------------------------------------------------ datos reales

	private static function cargar_filas( int $uid ): array {
		$ids = wc_get_orders( array( 'limit' => 1000, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'meta_key' => '_cvd_messenger_user_id', 'meta_value' => $uid ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$filas = array();
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o ) { continue; }
			$resena = $o->get_meta( '_cvd_resena_cliente', true );
			$rating = absint( $o->get_meta( '_cvd_customer_rating', true ) );
			if ( ! $rating && is_array( $resena ) && ! empty( $resena['estrellas_mensajero'] ) ) {
				$rating = absint( $resena['estrellas_mensajero'] );
			}
			$comentario = trim( (string) $o->get_meta( '_cvd_customer_rating_comment', true ) );
			if ( '' === $comentario && is_array( $resena ) && ! empty( $resena['comentario_mensajero'] ) ) {
				$comentario = trim( (string) $resena['comentario_mensajero'] );
			}
			$ratingAt = self::utc( (string) $o->get_meta( '_cvd_customer_confirmed_at', true ) );
			if ( ! $ratingAt && is_array( $resena ) && ! empty( $resena['creado_en'] ) ) {
				$ratingAt = self::utc( (string) $resena['creado_en'] );
			}
			$filas[] = array(
				'status'     => CVD_Delivery::status( $o ),
				'delivered'  => (string) $o->get_meta( '_cvd_delivered_at', true ),
				'accepted'   => (string) $o->get_meta( '_cvd_delivery_accepted_at', true ),
				'dia'        => (string) $o->get_meta( '_cvd_delivery_date', true ),
				'franja'     => sanitize_key( (string) $o->get_meta( '_cvd_delivery_window', true ) ),
				'directa'    => (bool) absint( $o->get_meta( '_cvd_direct_assignment', true ) ),
				'entrego'    => self::entrego( (array) $o->get_meta( '_cvd_delivery_history', true ), $uid ),
				'creado'     => $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0,
				'rating'     => $rating,
				'comentario' => $comentario,
				'ratingAt'   => $ratingAt,
			);
		}
		return $filas;
	}

	public static function metricas( int $uid ): array {
		$c = get_transient( self::CACHE . $uid );
		if ( is_array( $c ) ) { return $c; }
		$filas = self::cargar_filas( $uid );
		$log = get_option( 'cvd_cadena_log', array() );
		$m = self::calcular( $filas, is_array( $log ) ? $log : array(), $uid, time(), wp_timezone() );
		$n = absint( get_user_meta( $uid, '_cvd_rating_count', true ) );
		$m['valoracion'] = $n ? round( (float) get_user_meta( $uid, '_cvd_rating_average', true ), 1 ) : null;
		$m['valoraciones'] = $n;
		set_transient( self::CACHE . $uid, $m, 10 * MINUTE_IN_SECONDS );
		return $m;
	}

	public static function reputacion_datos( int $uid ): array {
		$c = get_transient( self::CACHE_REP . $uid );
		if ( is_array( $c ) ) { return $c; }
		$filas = self::cargar_filas( $uid );
		$log = get_option( 'cvd_cadena_log', array() );
		$d = self::calcular_detalle( $filas, is_array( $log ) ? $log : array(), $uid, time(), wp_timezone() );
		// Si _cvd_rating_count tiene más valoraciones históricas que los últimos 1000 pedidos, mantenemos el promedio oficial.
		$n = absint( get_user_meta( $uid, '_cvd_rating_count', true ) );
		if ( $n > (int) $d['valoraciones'] ) {
			$d['valoracion']   = round( (float) get_user_meta( $uid, '_cvd_rating_average', true ), 1 );
			$d['valoraciones'] = $n;
		}
		set_transient( self::CACHE_REP . $uid, $d, 10 * MINUTE_IN_SECONDS );
		return $d;
	}

	public static function reputacion_detalle( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		return self::out( array( 'ok' => true ) + self::reputacion_datos( (int) $me->ID ) );
	}

	private static function vehiculo( int $uid ): array {
		$k = class_exists( 'CVD_Palla_Api' ) ? CVD_Palla_Api::vehiculo_icono( $uid ) : 'moto';
		$raw = trim( (string) get_user_meta( $uid, '_cvd_vehicle', true ) );
		$txt = array( 'moto' => 'Moto', 'bici' => 'Bicicleta', 'triciclo' => 'Triciclo', 'taxi-confort' => 'Auto confort', 'taxi-basico' => 'Auto' )[ $k ] ?? 'Moto';
		$base = array( 'k' => $k, 'texto' => '' !== $raw ? $txt : '' );
		if ( class_exists( 'CVD_Palla_Vehiculo' ) ) {
			$v = CVD_Palla_Vehiculo::datos( $uid );
			$base = array_merge( $base, $v );
			if ( '' !== $v['tipo'] ) { $base['k'] = 'auto' === $v['tipo'] ? 'taxi-basico' : $v['tipo']; }
			if ( '' !== $v['resumen'] ) { $base['texto'] = $v['resumen']; }
		}
		return $base;
	}

	private static function cuenta( int $uid ): array {
		$clave  = class_exists( 'CVD_Palla_Cuenta' ) && get_user_meta( $uid, CVD_Palla_Cuenta::META_CUENTA, true );
		$google = class_exists( 'CVD_Palla_Cuenta' ) && '' !== (string) get_user_meta( $uid, CVD_Palla_Cuenta::META_GOOGLE, true );
		$priv   = class_exists( 'CVD_Palla_Cuenta' ) && CVD_Palla_Cuenta::privilegiado( $uid );
		$g_on   = class_exists( 'CVD_Palla_Cuenta' ) && CVD_Palla_Cuenta::google_on();
		$u = get_userdata( $uid );
		$mail = $u ? (string) $u->user_email : '';
		$mail_valido = is_email( $mail ) && ! str_ends_with( $mail, '.invalid' ) ? $mail : '';
		$tel = preg_replace( '/\D+/', '', (string) get_user_meta( $uid, '_cvd_whatsapp', true ) );
		$partes = array( $clave ? 'Móvil y contraseña' : 'Móvil y código' );
		if ( $google ) { $partes[] = 'Google'; }
		return array(
			'texto'            => implode( ' · ', $partes ),
			'movil'            => strlen( $tel ) >= 4 ? '•••• ' . substr( $tel, -4 ) : '',
			'correo'           => '' !== $mail_valido ? mb_substr( $mail_valido, 0, 2 ) . '•••@' . substr( strrchr( $mail_valido, '@' ), 1 ) : '',
			'correoCompleto'   => $mail_valido,
			'clave'            => (bool) $clave,
			'google'           => $google,
			'googleDisponible' => $g_on,
			'googleUrl'        => $g_on ? rest_url( self::NS . '/palla/google/inicio' ) : '',
			'privilegiado'     => $priv,
		);
	}

	public static function datos( int $uid ): array {
		$u = get_userdata( $uid );
		$nombre = $u ? trim( (string) $u->display_name ) : '';
		$f = get_user_meta( $uid, self::META_FOTO, true );
		$carne = class_exists( 'CVD_Palla_Carne' ) && CVD_Palla_Carne::on() ? CVD_Palla_Carne::general( $uid ) : '';
		return array(
			'ok'         => true,
			'nombre'     => $nombre,
			'iniciales'  => self::iniciales( $nombre ),
			'foto'       => is_array( $f ) && ! empty( $f['url'] ) ? (string) $f['url'] : '',
			'vehiculo'   => self::vehiculo( $uid ),
			'carne'      => $carne, // falta | revision | verificado | rechazado | '' (apagado)
			'reputacion' => self::metricas( $uid ),
			'cuenta'     => self::cuenta( $uid ),
			'miTarjeta'  => class_exists( 'CVD_Palla_Transferencias' ) ? CVD_Palla_Transferencias::mi_tarjeta_usuario( $uid ) : null,
			'avisos_no_leidos' => class_exists( 'CVD_Palla_Avisos' ) ? CVD_Palla_Avisos::no_leidos( $uid ) : 0,
			'parte'      => class_exists( 'CVD_Palla_Parte' ) ? array( 'tope' => CVD_Palla_Parte::tope(), 'aviso' => CVD_Palla_Parte::aviso(), 'on' => CVD_Palla_Parte::on() ) : null,
		);
	}

	public static function perfil( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		return self::out( self::datos( (int) $me->ID ) );
	}

	// ------------------------------------------------------------------ cuenta y seguridad

	public static function cambiar_clave( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;
		if ( class_exists( 'CVD_Palla_Cuenta' ) && CVD_Palla_Cuenta::privilegiado( $uid ) ) {
			return self::fallo( 'privilegiado', 'Esta cuenta se gestiona desde la administración.', 403 );
		}
		$tiene_clave = class_exists( 'CVD_Palla_Cuenta' ) && (bool) get_user_meta( $uid, CVD_Palla_Cuenta::META_CUENTA, true );
		$actual      = (string) $request->get_param( 'claveActual' );
		$nueva       = (string) $request->get_param( 'claveNueva' );
		$confirmar   = (string) $request->get_param( 'claveConfirmar' );

		if ( strlen( $nueva ) < 8 ) {
			return self::fallo( 'corta', 'La contraseña necesita al menos 8 caracteres.', 422 );
		}
		if ( '' !== $confirmar && $nueva !== $confirmar ) {
			return self::fallo( 'distinta', 'Las dos contraseñas no coinciden.', 422 );
		}
		if ( $tiene_clave ) {
			if ( '' === $actual ) {
				return self::fallo( 'actual', 'Escribe tu contraseña actual.', 422 );
			}
			if ( ! wp_check_password( $actual, $me->user_pass, $uid ) ) {
				return self::fallo( 'mal', 'La contraseña actual no es correcta.', 400 );
			}
		} else {
			// Activa entrada con contraseña atada a su móvil (compatible con CVD_Palla_Cuenta).
			$tel = preg_replace( '/\D+/', '', (string) get_user_meta( $uid, '_cvd_whatsapp', true ) );
			if ( strlen( $tel ) === 10 && str_starts_with( $tel, '53' ) ) { $tel = substr( $tel, 2 ); }
			if ( class_exists( 'CVD_Palla_Cuenta' ) ) {
				if ( '' !== $tel ) { update_user_meta( $uid, CVD_Palla_Cuenta::META_MOVIL, $tel ); }
				update_user_meta( $uid, CVD_Palla_Cuenta::META_CUENTA, gmdate( 'c' ) );
			}
		}
		wp_set_password( $nueva, $uid );
		return self::out( array( 'ok' => true, 'message' => $tiene_clave ? 'Contraseña actualizada.' : 'Contraseña creada.', 'cuenta' => self::cuenta( $uid ) ) );
	}

	public static function cambiar_correo( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;
		if ( class_exists( 'CVD_Palla_Cuenta' ) && CVD_Palla_Cuenta::privilegiado( $uid ) ) {
			return self::fallo( 'privilegiado', 'Esta cuenta se gestiona desde la administración.', 403 );
		}
		$email = strtolower( trim( (string) $request->get_param( 'correo' ) ) );
		if ( ! is_email( $email ) || str_ends_with( $email, '.invalid' ) ) {
			return self::fallo( 'correo', 'Escribe un correo electrónico válido.', 422 );
		}
		$otro = email_exists( $email );
		if ( $otro && (int) $otro !== $uid ) {
			return self::fallo( 'ocupado', 'Ese correo ya está en uso en otra cuenta.', 409 );
		}
		$anterior = strtolower( (string) $me->user_email );
		$res = wp_update_user( array( 'ID' => $uid, 'user_email' => $email ) );
		if ( is_wp_error( $res ) ) {
			return self::fallo( 'error', 'No se pudo guardar el correo.', 500 );
		}
		if ( $anterior !== $email && class_exists( 'CVD_Palla_Cuenta' ) ) {
			delete_user_meta( $uid, CVD_Palla_Cuenta::META_GOOGLE );
		}
		return self::out( array( 'ok' => true, 'message' => 'Correo guardado.', 'cuenta' => self::cuenta( $uid ) ) );
	}

	public static function desvincular_google( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;
		if ( class_exists( 'CVD_Palla_Cuenta' ) ) {
			delete_user_meta( $uid, CVD_Palla_Cuenta::META_GOOGLE );
		}
		return self::out( array( 'ok' => true, 'message' => 'Cuenta de Google desvinculada.', 'cuenta' => self::cuenta( $uid ) ) );
	}

	// ------------------------------------------------------------------ foto

	private static function carpeta(): array {
		$up = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
		if ( ! is_file( $dir . 'index.html' ) ) { @file_put_contents( $dir . 'index.html', '' ); } // phpcs:ignore — sin listado
		return array( $dir, trailingslashit( $up['baseurl'] ) . self::DIR . '/' );
	}

	/** Valida y deja un JPEG cuadrado de 512 px (recorte al centro, sin EXIF). → nombre de archivo o WP_Error. Pura GD. */
	public static function procesar( string $tmp, int $size, string $dir, string $stem ) {
		if ( '' === $tmp || ! is_file( $tmp ) ) { return new WP_Error( 'subida', 'No llegó la foto. Inténtalo otra vez.' ); }
		if ( $size > self::MAX || filesize( $tmp ) > self::MAX ) { return new WP_Error( 'grande', 'La foto pesa más de 5 MB.' ); }
		$info = @getimagesize( $tmp ); // phpcs:ignore
		$mime = (string) ( $info['mime'] ?? '' );
		if ( function_exists( 'finfo_open' ) ) {
			$fi = finfo_open( FILEINFO_MIME_TYPE );
			$fm = $fi ? (string) finfo_file( $fi, $tmp ) : '';
			if ( $fi ) { finfo_close( $fi ); }
			if ( '' !== $fm ) { $mime = $fm; }
		}
		if ( ! $info || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) { return new WP_Error( 'tipo', 'Solo fotos JPG, PNG o WebP.' ); }
		if ( (int) $info[0] * (int) $info[1] > 60000000 || (int) $info[0] < 64 || (int) $info[1] < 64 ) { return new WP_Error( 'tipo', 'Esa foto no sirve. Prueba con otra.' ); }
		$src = match ( $mime ) {
			'image/jpeg' => @imagecreatefromjpeg( $tmp ), // phpcs:ignore
			'image/png'  => @imagecreatefrompng( $tmp ), // phpcs:ignore
			default      => function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $tmp ) : false, // phpcs:ignore
		};
		if ( ! $src ) { return new WP_Error( 'tipo', 'No se pudo leer la foto.' ); }
		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$ex = @exif_read_data( $tmp ); // phpcs:ignore
			$o  = (int) ( $ex['Orientation'] ?? 1 );
			if ( in_array( $o, array( 2, 4, 5, 7 ), true ) ) { imageflip( $src, in_array( $o, array( 2, 5 ), true ) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL ); }
			$rot = array( 3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90 )[ $o ] ?? 0;
			if ( $rot ) { $r = imagerotate( $src, $rot, 0 ); if ( $r ) { imagedestroy( $src ); $src = $r; } }
		}
		$w = imagesx( $src ); $h = imagesy( $src ); $l = min( $w, $h );
		$dst = imagecreatetruecolor( self::LADO, self::LADO );
		imagefilledrectangle( $dst, 0, 0, self::LADO, self::LADO, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopyresampled( $dst, $src, 0, 0, (int) floor( ( $w - $l ) / 2 ), (int) floor( ( $h - $l ) / 2 ), self::LADO, self::LADO, $l, $l );
		imagedestroy( $src );
		$name = $stem . '.jpg';
		$ok = imagejpeg( $dst, $dir . $name, 82 );
		imagedestroy( $dst );
		return $ok ? $name : new WP_Error( 'servidor', 'No se pudo guardar la foto.' );
	}

	private static function fallo( string $code, string $msg, int $status ): WP_REST_Response {
		return self::out( array( 'ok' => false, 'code' => $code, 'message' => $msg ), $status );
	}

	private static function borrar_vieja( int $uid ): void {
		$f = get_user_meta( $uid, self::META_FOTO, true );
		if ( is_array( $f ) && ! empty( $f['file'] ) ) {
			list( $dir ) = self::carpeta();
			$p = $dir . basename( (string) $f['file'] );
			if ( is_file( $p ) ) { wp_delete_file( $p ); }
		}
	}

	public static function subir( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;
		$files = $request->get_file_params();
		$f = $files['foto'] ?? null;
		if ( ! is_array( $f ) ) {
			$len = (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 );
			return $len > self::MAX ? self::fallo( 'grande', 'La foto pesa más de 5 MB.', 413 ) : self::fallo( 'subida', 'No llegó la foto. Inténtalo otra vez.', 400 );
		}
		if ( ! empty( $f['error'] ) && UPLOAD_ERR_OK !== (int) $f['error'] ) {
			$g = in_array( (int) $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
			return self::fallo( $g ? 'grande' : 'subida', $g ? 'La foto pesa más de 5 MB.' : 'No llegó la foto. Inténtalo otra vez.', $g ? 413 : 400 );
		}
		$tmp = (string) ( $f['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) { return self::fallo( 'subida', 'No llegó la foto.', 400 ); }
		list( $dir, $url ) = self::carpeta();
		$res = self::procesar( $tmp, (int) ( $f['size'] ?? 0 ), $dir, $uid . '-' . bin2hex( random_bytes( 10 ) ) );
		if ( is_wp_error( $res ) ) { return self::fallo( $res->get_error_code(), $res->get_error_message(), 'grande' === $res->get_error_code() ? 413 : 422 ); }
		self::borrar_vieja( $uid );
		update_user_meta( $uid, self::META_FOTO, array( 'url' => $url . $res, 'file' => $res, 'at' => time() ) );
		return self::out( array( 'ok' => true, 'foto' => $url . $res ) );
	}

	public static function quitar( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		self::borrar_vieja( (int) $me->ID );
		delete_user_meta( (int) $me->ID, self::META_FOTO );
		return self::out( array( 'ok' => true, 'foto' => '' ) );
	}
}
