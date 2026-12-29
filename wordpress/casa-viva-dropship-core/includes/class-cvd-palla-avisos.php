<?php
/**
 * palla-avisos-1712: Buzón de avisos (campanita) del mensajero.
 * - Almacena los últimos 50 avisos en user_meta (_cvd_palla_avisos).
 * - Se alimenta automáticamente desde wp-admin: Vehículo, Carné, Transferencias y Pagos manuales de Parte.
 * - REST (sesión de mensajero, 401 sin token):
 *   GET  /wp-json/casa-viva/v1/palla/avisos
 *   POST /wp-json/casa-viva/v1/palla/avisos/leer
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CVD_Palla_Avisos {
	private const NS      = 'casa-viva/v1';
	public const META     = '_cvd_palla_avisos';
	public const MAX_ITEMS = 50;

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$auth = array( 'CVD_Palla_Api', 'permission' );
		register_rest_route( self::NS, '/palla/avisos', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'api_get' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/palla/avisos/leer', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'api_leer' ), 'permission_callback' => $auth ),
		) );
	}

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá: avisos' );
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	// ------------------------------------------------------------------ reglas puras (probables sin WordPress)

	public static function limpiar( string $s, int $max ): string {
		$s = preg_replace( '/<[^>]*>/', '', $s );
		$s = preg_replace( '/\s+/u', ' ', trim( (string) $s ) );
		return mb_substr( (string) $s, 0, $max );
	}

	public static function cup( int $n ): string {
		return number_format( $n, 0, ',', '.' ) . ' CUP';
	}

	public static function agregar_en_lista( array $lista, string $tipo, string $titulo, string $detalle, string $destino, int $ts = 0 ): array {
		$tipo = in_array( $tipo, array( 'ok', 'mal', 'info' ), true ) ? $tipo : 'info';
		$ts   = $ts > 0 ? $ts : time();
		$item = array(
			'id'      => 'av_' . substr( md5( $ts . '_' . $titulo . '_' . uniqid( '', true ) ), 0, 10 ),
			'tipo'    => $tipo,
			'titulo'  => self::limpiar( $titulo, 100 ),
			'detalle' => self::limpiar( $detalle, 240 ),
			'destino' => self::limpiar( $destino, 40 ),
			'leido'   => false,
			'ts'      => $ts,
		);
		array_unshift( $lista, $item );
		if ( count( $lista ) > self::MAX_ITEMS ) {
			$lista = array_slice( $lista, 0, self::MAX_ITEMS );
		}
		return array_values( $lista );
	}

	public static function marcar_leido_en_lista( array $lista, string $id = '', bool $todos = false ): array {
		foreach ( $lista as $i => $a ) {
			if ( $todos || ( '' !== $id && (string) ( $a['id'] ?? '' ) === $id ) ) {
				$lista[ $i ]['leido'] = true;
			}
		}
		return array_values( $lista );
	}

	public static function contar_no_leidos( array $lista ): int {
		$n = 0;
		foreach ( $lista as $a ) {
			if ( empty( $a['leido'] ) ) { $n++; }
		}
		return $n;
	}

	public static function fecha_cuba_texto( int $ts, ?DateTimeImmutable $now_cuba = null ): string {
		if ( $ts <= 0 ) { return ''; }
		$tz = new DateTimeZone( 'Etc/GMT+4' );
		$now = $now_cuba ?: new DateTimeImmutable( 'now', $tz );
		$diff = $now->getTimestamp() - $ts;
		if ( $diff >= 0 && $diff < 60 ) { return 'Ahora mismo'; }
		if ( $diff >= 60 && $diff < 3600 ) { return 'Hace ' . (int) floor( $diff / 60 ) . ' min'; }
		$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
		$day = $dt->format( 'Y-m-d' );
		$hora = $dt->format( 'H:i' );
		if ( $day === $now->format( 'Y-m-d' ) ) { return 'Hoy · ' . $hora; }
		if ( $day === $now->modify( '-1 day' )->format( 'Y-m-d' ) ) { return 'Ayer · ' . $hora; }
		$meses = array( 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		return $dt->format( 'j' ) . ' ' . $meses[ (int) $dt->format( 'n' ) - 1 ] . ' · ' . $hora;
	}

	public static function formatear_lista( array $lista, ?DateTimeImmutable $now_cuba = null ): array {
		$out = array();
		foreach ( $lista as $a ) {
			if ( ! is_array( $a ) || empty( $a['id'] ) ) { continue; }
			$ts = (int) ( $a['ts'] ?? 0 );
			$out[] = array(
				'id'      => (string) $a['id'],
				'tipo'    => (string) ( $a['tipo'] ?? 'info' ),
				'titulo'  => (string) ( $a['titulo'] ?? '' ),
				'detalle' => (string) ( $a['detalle'] ?? '' ),
				'destino' => (string) ( $a['destino'] ?? '' ),
				'leido'   => ! empty( $a['leido'] ),
				'ts'      => $ts,
				'fecha'   => self::fecha_cuba_texto( $ts, $now_cuba ),
			);
		}
		return $out;
	}

	// Constructores de eventos reales (puros)

	public static function aviso_vehiculo( bool $aprobado, string $motivo = '' ): array {
		if ( $aprobado ) {
			return array(
				'tipo'    => 'ok',
				'titulo'  => 'Vehículo aprobado',
				'detalle' => 'Tu vehículo ya se muestra a los clientes en el seguimiento de tus carreras.',
				'destino' => '#vehiculo',
			);
		}
		return array(
			'tipo'    => 'mal',
			'titulo'  => 'Vehículo rechazado',
			'detalle' => '' !== trim( $motivo ) ? 'Motivo: ' . trim( $motivo ) : 'Revisa los datos o la foto y vuelve a enviarlo.',
			'destino' => '#vehiculo',
		);
	}

	public static function aviso_carne( bool $aprobado, string $lado = '', string $motivo = '' ): array {
		$cara = 'frente' === $lado ? ' (frente)' : ( 'reverso' === $lado ? ' (reverso)' : '' );
		if ( $aprobado ) {
			return array(
				'tipo'    => 'ok',
				'titulo'  => 'Carné verificado' . $cara,
				'detalle' => 'Tu documento fue aprobado por administración.',
				'destino' => '#carne',
			);
		}
		return array(
			'tipo'    => 'mal',
			'titulo'  => 'Carné rechazado' . $cara,
			'detalle' => '' !== trim( $motivo ) ? 'Motivo: ' . trim( $motivo ) : 'Sube una foto más clara de tu carné.',
			'destino' => '#carne',
		);
	}

	public static function aviso_transferencia( bool $confirmado, int $monto = 0, bool $reactivado = false, string $motivo = '' ): array {
		if ( $confirmado ) {
			$det = 'Se descontaron ' . self::cup( $monto ) . ' de tu saldo pendiente.';
			if ( $reactivado ) { $det .= ' Ya puedes volver a coger carreras nuevas.'; }
			return array(
				'tipo'    => 'ok',
				'titulo'  => 'Transferencia confirmada',
				'detalle' => $det,
				'destino' => '#transferencias',
			);
		}
		return array(
			'tipo'    => 'mal',
			'titulo'  => 'Transferencia rechazada',
			'detalle' => '' !== trim( $motivo ) ? 'Motivo: ' . trim( $motivo ) : 'Revisa el comprobante y vuelve a enviarlo.',
			'destino' => '#transferencias',
		);
	}

	public static function aviso_pago_manual( int $monto, string $metodo_label = '' ): array {
		$via = '' !== trim( $metodo_label ) ? ' (' . trim( $metodo_label ) . ')' : '';
		return array(
			'tipo'    => 'info',
			'titulo'  => 'Pago anotado: ' . self::cup( $monto ),
			'detalle' => 'La tienda anotó tu pago' . $via . ' en tu cuenta de Pa\'llá.',
			'destino' => '#mi-cuenta',
		);
	}

	// ------------------------------------------------------------------ almacenamiento y helpers WP

	public static function lista( int $uid ): array {
		if ( $uid <= 0 ) { return array(); }
		$raw = get_user_meta( $uid, self::META, true );
		return is_array( $raw ) ? array_values( $raw ) : array();
	}

	public static function no_leidos( int $uid ): int {
		return self::contar_no_leidos( self::lista( $uid ) );
	}

	public static function emitir( int $uid, string $tipo, string $titulo, string $detalle, string $destino ): void {
		if ( $uid <= 0 ) { return; }
		$lista = self::agregar_en_lista( self::lista( $uid ), $tipo, $titulo, $detalle, $destino );
		update_user_meta( $uid, self::META, $lista );
		delete_transient( 'cvd_palla_perfil_m_' . $uid );
	}

	public static function notificar_vehiculo( int $uid, bool $aprobado, string $motivo = '' ): void {
		$a = self::aviso_vehiculo( $aprobado, $motivo );
		self::emitir( $uid, $a['tipo'], $a['titulo'], $a['detalle'], $a['destino'] );
	}

	public static function notificar_carne( int $uid, bool $aprobado, string $lado = '', string $motivo = '' ): void {
		$a = self::aviso_carne( $aprobado, $lado, $motivo );
		self::emitir( $uid, $a['tipo'], $a['titulo'], $a['detalle'], $a['destino'] );
	}

	public static function notificar_transferencia( int $uid, bool $confirmado, int $monto = 0, bool $reactivado = false, string $motivo = '' ): void {
		$a = self::aviso_transferencia( $confirmado, $monto, $reactivado, $motivo );
		self::emitir( $uid, $a['tipo'], $a['titulo'], $a['detalle'], $a['destino'] );
	}

	public static function notificar_pago_manual( int $uid, int $monto, string $metodo_label = '' ): void {
		$a = self::aviso_pago_manual( $monto, $metodo_label );
		self::emitir( $uid, $a['tipo'], $a['titulo'], $a['detalle'], $a['destino'] );
	}

	// ------------------------------------------------------------------ REST API

	public static function api_get( WP_REST_Request $request ): WP_REST_Response {
		$me    = CVD_Palla::request_user( $request );
		$lista = self::lista( (int) $me->ID );
		return self::out( array(
			'ok'        => true,
			'no_leidos' => self::contar_no_leidos( $lista ),
			'items'     => self::formatear_lista( $lista ),
		) );
	}

	public static function api_leer( WP_REST_Request $request ): WP_REST_Response {
		$me    = CVD_Palla::request_user( $request );
		$uid   = (int) $me->ID;
		$id    = sanitize_key( (string) $request->get_param( 'id' ) );
		$todos = ! empty( $request->get_param( 'todos' ) );
		$lista = self::marcar_leido_en_lista( self::lista( $uid ), $id, $todos );
		update_user_meta( $uid, self::META, $lista );
		delete_transient( 'cvd_palla_perfil_m_' . $uid );
		return self::out( array(
			'ok'        => true,
			'no_leidos' => self::contar_no_leidos( $lista ),
			'items'     => self::formatear_lista( $lista ),
		) );
	}
}
