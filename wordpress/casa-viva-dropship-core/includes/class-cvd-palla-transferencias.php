<?php
/**
 * palla-transferencias-1712: Tarjetas receptoras de Casa Viva y pagos por transferencia de la parte de Pa'llá.
 * - wp-admin: Casa Viva → Transferencias Pa'llá (tarjetas activas/inactivas + cola de comprobantes).
 * - Al confirmar un comprobante: anota el pago en CVD_Palla_Parte (método 'transferencia', idempotente)
 *   y sincroniza CVD_Palla_Parte_Ledger::sync_pagos(), bajando el saldo pendiente y reactivando si estaba al tope.
 * - REST (sesión de mensajero, 401 sin token):
 *   GET  /wp-json/casa-viva/v1/palla/transferencias
 *   POST /wp-json/casa-viva/v1/palla/transferencias
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CVD_Palla_Transferencias {
	private const NS          = 'casa-viva/v1';
	public const OPT_TARJETAS = 'cvd_palla_tarjetas_pago';
	public const OPT_REPORTES = 'cvd_palla_transferencias';
	public const DIR          = 'palla-transferencias';
	public const MAX          = 8 * 1024 * 1024;
	public const LADO_MAX     = 1200;
	public const PAGE         = 'cvd-palla-transferencias';
	public const META_MI_TARJETA   = '_cvd_palla_mi_tarjeta';
	public const BANCOS_MENSAJERO  = array( 'Transfermóvil', 'EnZona', 'Clásica', 'Otro' );
	public const MONEDAS_MENSAJERO = array( 'CUP', 'USD', 'MLC' );

	public const ESTADOS = array(
		'pendiente'  => 'En revisión',
		'confirmado' => 'Confirmado',
		'rechazado'  => 'Rechazado',
	);

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 66 );
		add_action( 'admin_post_cvd_palla_tarjeta_guardar', array( __CLASS__, 'admin_tarjeta_guardar' ) );
		add_action( 'admin_post_cvd_palla_tarjeta_toggle', array( __CLASS__, 'admin_tarjeta_toggle' ) );
		add_action( 'admin_post_cvd_palla_tarjeta_borrar', array( __CLASS__, 'admin_tarjeta_borrar' ) );
		add_action( 'admin_post_cvd_palla_transf_revisar', array( __CLASS__, 'admin_transf_revisar' ) );
	}

	public static function routes(): void {
		$auth = array( 'CVD_Palla_Api', 'permission' );
		register_rest_route( self::NS, '/palla/transferencias', array(
			array( 'methods' => 'GET',  'callback' => array( __CLASS__, 'api_get' ),  'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'api_post' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/palla/mi-tarjeta', array(
			array( 'methods' => 'GET',  'callback' => array( __CLASS__, 'api_mi_tarjeta_get' ),  'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'api_mi_tarjeta_post' ), 'permission_callback' => $auth ),
		) );
	}

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá: transferencias' );
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function fallo( string $code, string $msg, int $status ): WP_REST_Response {
		return self::out( array( 'ok' => false, 'code' => $code, 'message' => $msg ), $status );
	}

	// ------------------------------------------------------------------ reglas puras (probables sin WordPress)

	public static function limpiar_texto( string $s, int $max ): string {
		$s = preg_replace( '/<[^>]*>/', '', $s );
		$s = preg_replace( '/\s+/u', ' ', trim( (string) $s ) );
		return mb_substr( (string) $s, 0, $max );
	}

	public static function formatear_numero( string $raw ): array {
		$clean = trim( $raw );
		$digits = preg_replace( '/\D+/', '', $clean );
		// Si es tarjeta numérica (12-20 dígitos), agrupa de 4 en 4 y copia sin espacios.
		if ( '' !== $digits && strlen( $digits ) >= 12 && preg_match( '/^[\d\s\-]+$/', $clean ) ) {
			$digits = substr( $digits, 0, 20 );
			$fmt = trim( chunk_split( $digits, 4, ' ' ) );
			return array( 'display' => $fmt, 'copy' => $digits );
		}
		// Otra vía (p. ej. correo Zelle o identificador): limpia espacios sobrantes.
		$txt = self::limpiar_texto( $clean, 64 );
		return array( 'display' => $txt, 'copy' => preg_replace( '/\s+/', '', $txt ) );
	}

	public static function formatear_movil( string $raw ): array {
		$clean = trim( $raw );
		$digits = preg_replace( '/\D+/', '', $clean );
		if ( '' === $digits ) { return array( 'display' => '', 'copy' => '' ); }
		$digits = substr( $digits, 0, 15 );
		// Móvil Cuba: 8 dígitos (5xxx xxxx) o con prefijo 53 (+53 5xxx xxxx)
		if ( strlen( $digits ) === 8 ) {
			return array( 'display' => substr( $digits, 0, 4 ) . ' ' . substr( $digits, 4 ), 'copy' => $digits );
		}
		if ( strlen( $digits ) === 10 && str_starts_with( $digits, '53' ) ) {
			$local = substr( $digits, 2 );
			return array( 'display' => '+53 ' . substr( $local, 0, 4 ) . ' ' . substr( $local, 4 ), 'copy' => $local );
		}
		return array( 'display' => $digits, 'copy' => $digits );
	}

	public static function cup( int $n ): string {
		return number_format( $n, 0, ',', '.' ) . ' CUP';
	}

	public static function normalizar_tarjeta( array $in, string $existing_id = '' ): array {
		$num = self::formatear_numero( (string) ( $in['numero'] ?? '' ) );
		$mov = self::formatear_movil( (string) ( $in['movil'] ?? '' ) );
		$moneda = strtoupper( preg_replace( '/[^A-Z0-9]/i', '', (string) ( $in['moneda'] ?? 'CUP' ) ) );
		if ( '' === $moneda ) { $moneda = 'CUP'; }
		$moneda = substr( $moneda, 0, 10 );
		$now = time();
		return array(
			'id'           => '' !== $existing_id ? $existing_id : ( 't_' . substr( md5( uniqid( '', true ) ), 0, 8 ) ),
			'alias'        => self::limpiar_texto( (string) ( $in['alias'] ?? '' ), 60 ),
			'numero'       => $num['display'],
			'numeroCopiar' => $num['copy'],
			'movil'        => $mov['display'],
			'movilCopiar'  => $mov['copy'],
			'titular'      => self::limpiar_texto( (string) ( $in['titular'] ?? '' ), 80 ),
			'banco'        => self::limpiar_texto( (string) ( $in['banco'] ?? '' ), 40 ),
			'moneda'       => $moneda,
			'nota'         => self::limpiar_texto( (string) ( $in['nota'] ?? '' ), 160 ),
			'activa'       => ! empty( $in['activa'] ),
			'creada'       => (int) ( $in['creada'] ?? $now ),
			'actualizada'  => $now,
		);
	}

	public static function validar_tarjeta( array $t ): string {
		if ( '' === (string) ( $t['alias'] ?? '' ) ) { return 'Escribe un alias para la tarjeta.'; }
		if ( '' === (string) ( $t['numeroCopiar'] ?? '' ) || strlen( (string) $t['numeroCopiar'] ) < 6 ) { return 'Escribe un número de tarjeta válido.'; }
		if ( '' === (string) ( $t['titular'] ?? '' ) ) { return 'Escribe el nombre del titular.'; }
		return '';
	}

	public static function formatear_tarjeta_publica( array $t ): array {
		$num = self::formatear_numero( (string) ( $t['numeroCopiar'] ?? $t['numero'] ?? '' ) );
		$mov = self::formatear_movil( (string) ( $t['movilCopiar'] ?? $t['movil'] ?? '' ) );
		return array(
			'id'           => (string) ( $t['id'] ?? '' ),
			'alias'        => (string) ( $t['alias'] ?? '' ),
			'numero'       => $num['display'],
			'numeroCopiar' => $num['copy'],
			'movil'        => $mov['display'],
			'movilCopiar'  => $mov['copy'],
			'titular'      => (string) ( $t['titular'] ?? '' ),
			'banco'        => (string) ( $t['banco'] ?? '' ),
			'moneda'       => (string) ( $t['moneda'] ?? 'CUP' ),
			'nota'         => (string) ( $t['nota'] ?? '' ),
		);
	}

	public static function formatear_reporte_publico( array $r ): array {
		$est = (string) ( $r['estado'] ?? 'pendiente' );
		if ( ! isset( self::ESTADOS[ $est ] ) ) { $est = 'pendiente'; }
		$at = (int) ( $r['creado'] ?? 0 );
		$fecha = $at ? ( function_exists( 'wp_date' ) ? wp_date( 'd/m H:i', $at ) : gmdate( 'd/m H:i', $at ) ) : '';
		$monto = (int) ( $r['monto'] ?? 0 );
		return array(
			'id'            => (string) ( $r['id'] ?? '' ),
			'monto'         => $monto,
			'montoText'     => self::cup( $monto ),
			'tarjetaId'     => (string) ( $r['tarjeta_id'] ?? '' ),
			'tarjetaAlias'  => (string) ( $r['tarjeta_alias'] ?? '' ),
			'tarjetaBanco'  => (string) ( $r['tarjeta_banco'] ?? '' ),
			'tarjetaMoneda' => (string) ( $r['tarjeta_moneda'] ?? 'CUP' ),
			'referencia'    => (string) ( $r['referencia'] ?? '' ),
			'foto'          => (string) ( $r['foto'] ?? '' ),
			'estado'        => $est,
			'estadoTexto'   => self::ESTADOS[ $est ],
			'motivo'        => 'rechazado' === $est ? (string) ( $r['motivo'] ?? '' ) : '',
			'fecha'         => $fecha,
			'creado'        => $at,
		);
	}

	/**
	 * Lógica pura de confirmación idempotente sobre arrays en memoria (usable en pruebas unitarias y en wp-admin).
	 * Devuelve ['ok' => bool, 'ya_confirmado' => bool, 'error' => string, 'pago' => ?array].
	 */
	public static function aplicar_confirmacion( array &$reportes, array &$pagos, string $id, int $admin_id, string $admin_name ): array {
		$idx = -1;
		foreach ( $reportes as $i => $r ) {
			if ( (string) ( $r['id'] ?? '' ) === $id ) { $idx = $i; break; }
		}
		if ( $idx < 0 ) { return array( 'ok' => false, 'ya_confirmado' => false, 'error' => 'No se encontró el comprobante.', 'pago' => null ); }

		$rep = $reportes[ $idx ];
		if ( 'confirmado' === (string) ( $rep['estado'] ?? '' ) || '' !== (string) ( $rep['pago_id'] ?? '' ) ) {
			return array( 'ok' => true, 'ya_confirmado' => true, 'error' => '', 'pago' => null );
		}
		if ( 'rechazado' === (string) ( $rep['estado'] ?? '' ) ) {
			return array( 'ok' => false, 'ya_confirmado' => false, 'error' => 'Ese comprobante ya fue rechazado.', 'pago' => null );
		}

		// Idempotencia adicional por transferencia_id en el libro de pagos
		foreach ( $pagos as $p ) {
			if ( (string) ( $p['transferencia_id'] ?? '' ) === $id ) {
				$reportes[ $idx ]['estado']   = 'confirmado';
				$reportes[ $idx ]['pago_id']  = (string) ( $p['id'] ?? '' );
				$reportes[ $idx ]['revisado'] = (int) ( $reportes[ $idx ]['revisado'] ?: time() );
				return array( 'ok' => true, 'ya_confirmado' => true, 'error' => '', 'pago' => null );
			}
		}

		$uid   = (int) ( $rep['user'] ?? 0 );
		$monto = (int) ( $rep['monto'] ?? 0 );
		if ( $uid <= 0 || $monto <= 0 ) {
			return array( 'ok' => false, 'ya_confirmado' => false, 'error' => 'Datos de comprobante incompletos.', 'pago' => null );
		}

		$partes_nota = array( 'Transferencia' );
		if ( '' !== (string) ( $rep['tarjeta_alias'] ?? '' ) ) { $partes_nota[] = (string) $rep['tarjeta_alias']; }
		if ( '' !== (string) ( $rep['referencia'] ?? '' ) ) { $partes_nota[] = 'Ref: ' . (string) $rep['referencia']; }
		$nota = self::limpiar_texto( implode( ' · ', $partes_nota ), 160 );

		$pago_id = substr( md5( 'tr_' . $id . '_' . uniqid( '', true ) ), 0, 10 );
		$now     = time();
		$pago    = array(
			'id'               => $pago_id,
			'user'             => $uid,
			'amount'           => $monto,
			'metodo'           => 'transferencia',
			'nota'             => $nota,
			'at'               => $now,
			'by'               => $admin_id,
			'byName'           => $admin_name,
			'transferencia_id' => $id,
		);
		$pagos[] = $pago;

		$reportes[ $idx ]['estado']     = 'confirmado';
		$reportes[ $idx ]['motivo']     = '';
		$reportes[ $idx ]['pago_id']    = $pago_id;
		$reportes[ $idx ]['revisado']   = $now;
		$reportes[ $idx ]['por']        = $admin_id;
		$reportes[ $idx ]['por_nombre'] = $admin_name;

		return array( 'ok' => true, 'ya_confirmado' => false, 'error' => '', 'pago' => $pago );
	}

	/** Lógica pura de rechazo con motivo opcional. */
	public static function aplicar_rechazo( array &$reportes, string $id, string $motivo, int $admin_id, string $admin_name ): array {
		$idx = -1;
		foreach ( $reportes as $i => $r ) {
			if ( (string) ( $r['id'] ?? '' ) === $id ) { $idx = $i; break; }
		}
		if ( $idx < 0 ) { return array( 'ok' => false, 'error' => 'No se encontró el comprobante.' ); }
		if ( 'confirmado' === (string) ( $reportes[ $idx ]['estado'] ?? '' ) ) {
			return array( 'ok' => false, 'error' => 'No se puede rechazar un comprobante ya confirmado.' );
		}
		$reportes[ $idx ]['estado']     = 'rechazado';
		$reportes[ $idx ]['motivo']     = self::limpiar_texto( $motivo, 160 );
		$reportes[ $idx ]['revisado']   = time();
		$reportes[ $idx ]['por']        = $admin_id;
		$reportes[ $idx ]['por_nombre'] = $admin_name;
		return array( 'ok' => true, 'error' => '' );
	}

	// ------------------------------------------------------------------ almacenamiento

	public static function tarjetas( bool $solo_activas = false ): array {
		$all = get_option( self::OPT_TARJETAS, array() );
		$all = is_array( $all ) ? array_values( $all ) : array();
		if ( $solo_activas ) {
			$all = array_values( array_filter( $all, static fn( $t ) => ! empty( $t['activa'] ) ) );
		}
		return $all;
	}

	public static function reportes( int $user_id = 0 ): array {
		$all = get_option( self::OPT_REPORTES, array() );
		$all = is_array( $all ) ? array_values( $all ) : array();
		if ( $user_id > 0 ) {
			$all = array_values( array_filter( $all, static fn( $r ) => (int) ( $r['user'] ?? 0 ) === $user_id ) );
		}
		return $all;
	}

	public static function pendientes_count(): int {
		$n = 0;
		foreach ( self::reportes() as $r ) {
			if ( 'pendiente' === (string) ( $r['estado'] ?? '' ) ) { $n++; }
		}
		return $n;
	}

	// ------------------------------------------------------------------ foto segura (sin EXIF/GPS, JPEG <= 1200 px)

	private static function carpeta(): array {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
		if ( ! is_file( $dir . 'index.html' ) ) { @file_put_contents( $dir . 'index.html', '' ); } // phpcs:ignore
		if ( ! is_file( $dir . '.htaccess' ) ) {
			@file_put_contents( $dir . '.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phar)$\">\nDeny from all\n</FilesMatch>\n" ); // phpcs:ignore
		}
		return array( $dir, trailingslashit( $up['baseurl'] ) . self::DIR . '/' );
	}

	public static function procesar_foto( string $tmp, int $size, string $dir, string $stem ) {
		if ( '' === $tmp || ! is_file( $tmp ) ) { return new WP_Error( 'subida', 'Sube la captura del comprobante.' ); }
		if ( $size > self::MAX || filesize( $tmp ) > self::MAX ) { return new WP_Error( 'grande', 'La captura pesa más de 8 MB.' ); }
		$info = @getimagesize( $tmp ); // phpcs:ignore
		$mime = (string) ( $info['mime'] ?? '' );
		if ( function_exists( 'finfo_open' ) ) {
			$fi = finfo_open( FILEINFO_MIME_TYPE );
			$fm = $fi ? (string) finfo_file( $fi, $tmp ) : '';
			if ( $fi ) { finfo_close( $fi ); }
			if ( '' !== $fm ) { $mime = $fm; }
		}
		if ( ! $info || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return new WP_Error( 'tipo', 'Solo se aceptan capturas JPG, PNG o WebP.' );
		}
		if ( (int) $info[0] * (int) $info[1] > 60000000 || (int) $info[0] < 100 || (int) $info[1] < 100 ) {
			return new WP_Error( 'tipo', 'Esa imagen no sirve. Sube una captura clara del comprobante.' );
		}
		$src = match ( $mime ) {
			'image/jpeg' => @imagecreatefromjpeg( $tmp ), // phpcs:ignore
			'image/png'  => @imagecreatefrompng( $tmp ), // phpcs:ignore
			default      => function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $tmp ) : false, // phpcs:ignore
		};
		if ( ! $src ) { return new WP_Error( 'tipo', 'No se pudo leer la captura.' ); }
		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$ex = @exif_read_data( $tmp ); // phpcs:ignore
			$o  = (int) ( $ex['Orientation'] ?? 1 );
			if ( in_array( $o, array( 2, 4, 5, 7 ), true ) ) {
				imageflip( $src, in_array( $o, array( 2, 5 ), true ) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL );
			}
			$rot = array( 3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90 )[ $o ] ?? 0;
			if ( $rot ) { $r = imagerotate( $src, $rot, 0 ); if ( $r ) { imagedestroy( $src ); $src = $r; } }
		}
		$w = imagesx( $src ); $h = imagesy( $src );
		$scale = min( 1.0, self::LADO_MAX / max( $w, $h ) );
		$nw = max( 1, (int) round( $w * $scale ) );
		$nh = max( 1, (int) round( $h * $scale ) );
		$dst = imagecreatetruecolor( $nw, $nh );
		imagefilledrectangle( $dst, 0, 0, $nw, $nh, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopyresampled( $dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h );
		imagedestroy( $src );
		$name = $stem . '.jpg';
		$ok   = imagejpeg( $dst, $dir . $name, 84 );
		imagedestroy( $dst );
		return $ok ? $name : new WP_Error( 'servidor', 'No se pudo guardar la captura.' );
	}

	// ------------------------------------------------------------------ REST API

	private static function payload_usuario( int $uid ): array {
		$saldo = array(
			'pendiente' => 0, 'pendienteText' => '0 CUP', 'acumulado' => 0, 'pagado' => 0,
			'tope' => 3500, 'aviso' => 2000, 'pausado' => false, 'pausaTexto' => '',
		);
		if ( class_exists( 'CVD_Palla_Parte' ) ) {
			$s = CVD_Palla_Parte::saldo( $uid );
			$pend = max( 0, (int) $s['pendiente'] );
			$pausado = CVD_Palla_Parte::pausa_on() && ! empty( $s['alTope'] );
			$saldo = array(
				'pendiente'     => $pend,
				'pendienteText' => self::cup( $pend ),
				'acumulado'     => (int) $s['acumulado'],
				'pagado'        => (int) $s['pagado'],
				'tope'          => (int) $s['tope'],
				'aviso'         => (int) $s['aviso'],
				'pausado'       => $pausado,
				'pausaTexto'    => $pausado ? CVD_Palla_Parte::PAUSA_TEXTO : '',
			);
		}
		$tarjetas = array_map( array( __CLASS__, 'formatear_tarjeta_publica' ), self::tarjetas( true ) );
		$mios = array_reverse( self::reportes( $uid ) );
		$mios = array_slice( $mios, 0, 20 );
		$reportes = array_map( array( __CLASS__, 'formatear_reporte_publico' ), $mios );
		return array(
			'ok'       => true,
			'saldo'    => $saldo,
			'tarjetas' => $tarjetas,
			'reportes' => $reportes,
		);
	}

	public static function api_get( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		return self::out( self::payload_usuario( (int) $me->ID ) );
	}

	public static function api_post( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;

		$activas = self::tarjetas( true );
		if ( empty( $activas ) ) {
			return self::fallo( 'sin_tarjetas', 'Todavía no hay tarjetas activas para recibir transferencias.', 400 );
		}

		$tarjeta_id = sanitize_key( (string) $request->get_param( 'tarjeta_id' ) );
		$tarjeta = null;
		foreach ( $activas as $t ) {
			if ( (string) ( $t['id'] ?? '' ) === $tarjeta_id ) { $tarjeta = $t; break; }
		}
		if ( ! $tarjeta && 1 === count( $activas ) ) { $tarjeta = $activas[0]; }
		if ( ! $tarjeta ) {
			return self::fallo( 'tarjeta', 'Elige la tarjeta a la que hiciste la transferencia.', 400 );
		}

		$monto_raw = preg_replace( '/[^\d]/', '', (string) $request->get_param( 'monto' ) );
		$monto     = absint( $monto_raw );
		if ( $monto <= 0 || $monto > 10000000 ) {
			return self::fallo( 'monto', 'Escribe el monto enviado en CUP.', 400 );
		}

		$referencia = self::limpiar_texto( (string) $request->get_param( 'referencia' ), 80 );

		$files = $request->get_file_params();
		$file  = $files['comprobante'] ?? ( $files['foto'] ?? null );
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) ) {
			return self::fallo( 'foto', 'Sube la captura del comprobante.', 400 );
		}

		list( $dir, $url_base ) = self::carpeta();
		$stem = 'tr-' . $uid . '-' . time() . '-' . wp_generate_password( 6, false, false );
		$res  = self::procesar_foto( (string) $file['tmp_name'], (int) ( $file['size'] ?? 0 ), $dir, $stem );
		if ( is_wp_error( $res ) ) {
			return self::fallo( $res->get_error_code(), $res->get_error_message(), 400 );
		}

		$num_copy = (string) ( $tarjeta['numeroCopiar'] ?? '' );
		$ult4     = strlen( $num_copy ) >= 4 ? substr( $num_copy, -4 ) : $num_copy;
		$rep_id   = 'tr_' . substr( md5( $uid . '_' . uniqid( '', true ) ), 0, 10 );

		$nuevo = array(
			'id'             => $rep_id,
			'user'           => $uid,
			'user_name'      => (string) $me->display_name,
			'tarjeta_id'     => (string) $tarjeta['id'],
			'tarjeta_alias'  => (string) $tarjeta['alias'],
			'tarjeta_ult4'   => $ult4,
			'tarjeta_banco'  => (string) ( $tarjeta['banco'] ?? '' ),
			'tarjeta_moneda' => (string) ( $tarjeta['moneda'] ?? 'CUP' ),
			'monto'          => $monto,
			'referencia'     => $referencia,
			'foto'           => $url_base . $res,
			'file'           => $res,
			'estado'         => 'pendiente',
			'motivo'         => '',
			'pago_id'        => '',
			'creado'         => time(),
			'revisado'       => 0,
			'por'            => 0,
			'por_nombre'     => '',
		);

		$all   = self::reportes();
		$all[] = $nuevo;
		// Conserva hasta 500 reportes más recientes en la opción
		if ( count( $all ) > 500 ) { $all = array_slice( $all, -500 ); }
		update_option( self::OPT_REPORTES, $all, false );

		$payload = self::payload_usuario( $uid );
		$payload['message'] = 'Comprobante enviado. Queda en revisión.';
		$payload['reporte'] = self::formatear_reporte_publico( $nuevo );
		return self::out( $payload, 200 );
	}

	// ------------------------------------------------------------------ Tarjeta del mensajero (para cobrar)

	public static function normalizar_mi_tarjeta( array $in, string $fallback_titular = '' ): array {
		$digits = preg_replace( '/\D+/', '', (string) ( $in['numero'] ?? '' ) );
		$digits = substr( (string) $digits, 0, 16 );
		$display = '' !== $digits ? trim( chunk_split( $digits, 4, ' ' ) ) : '';
		$mov = self::formatear_movil( (string) ( $in['movil'] ?? '' ) );
		$titular = self::limpiar_texto( (string) ( $in['titular'] ?? '' ), 80 );
		if ( '' === $titular && '' !== $fallback_titular ) {
			$titular = self::limpiar_texto( $fallback_titular, 80 );
		}
		$banco_in = self::limpiar_texto( (string) ( $in['banco'] ?? '' ), 40 );
		$banco = 'Transfermóvil';
		foreach ( self::BANCOS_MENSAJERO as $b ) {
			if ( mb_strtolower( $b ) === mb_strtolower( $banco_in ) ) { $banco = $b; break; }
		}
		$mon_in = strtoupper( preg_replace( '/[^A-Z]/i', '', (string) ( $in['moneda'] ?? 'CUP' ) ) );
		$moneda = in_array( $mon_in, self::MONEDAS_MENSAJERO, true ) ? $mon_in : 'CUP';
		return array(
			'numero'       => $display,
			'numeroCopiar' => $digits,
			'ult4'         => strlen( $digits ) >= 4 ? substr( $digits, -4 ) : $digits,
			'movil'        => $mov['display'],
			'movilCopiar'  => $mov['copy'],
			'titular'      => $titular,
			'banco'        => $banco,
			'moneda'       => $moneda,
			'actualizada'  => time(),
		);
	}

	public static function validar_mi_tarjeta( array $t ): string {
		$digits = (string) ( $t['numeroCopiar'] ?? '' );
		if ( ! preg_match( '/^\d{16}$/', $digits ) ) {
			return 'Escribe los 16 dígitos de tu tarjeta.';
		}
		$mov = (string) ( $t['movilCopiar'] ?? '' );
		if ( '' !== $mov && strlen( $mov ) < 8 ) {
			return 'Escribe un móvil válido (8 dígitos).';
		}
		if ( mb_strlen( (string) ( $t['titular'] ?? '' ) ) < 2 ) {
			return 'Escribe el nombre del titular de la tarjeta.';
		}
		return '';
	}

	public static function formatear_mi_tarjeta( $raw, string $fallback_titular = '' ): array {
		if ( ! is_array( $raw ) || empty( $raw['numeroCopiar'] ) ) {
			return array(
				'guardada'     => false,
				'numero'       => '',
				'numeroCopiar' => '',
				'ult4'         => '',
				'movil'        => '',
				'movilCopiar'  => '',
				'titular'      => self::limpiar_texto( $fallback_titular, 80 ),
				'banco'        => 'Transfermóvil',
				'moneda'       => 'CUP',
				'actualizada'  => 0,
				'resumen'      => '',
			);
		}
		$num = self::formatear_numero( (string) ( $raw['numeroCopiar'] ?? $raw['numero'] ?? '' ) );
		$mov = self::formatear_movil( (string) ( $raw['movilCopiar'] ?? $raw['movil'] ?? '' ) );
		$ult4 = strlen( $num['copy'] ) >= 4 ? substr( $num['copy'], -4 ) : $num['copy'];
		$mon = (string) ( $raw['moneda'] ?? 'CUP' );
		return array(
			'guardada'     => true,
			'numero'       => $num['display'],
			'numeroCopiar' => $num['copy'],
			'ult4'         => $ult4,
			'movil'        => $mov['display'],
			'movilCopiar'  => $mov['copy'],
			'titular'      => (string) ( $raw['titular'] ?? $fallback_titular ),
			'banco'        => (string) ( $raw['banco'] ?? 'Transfermóvil' ),
			'moneda'       => $mon,
			'actualizada'  => (int) ( $raw['actualizada'] ?? 0 ),
			'resumen'      => ( '' !== $ult4 ? '•••• ' . $ult4 : '' ) . ( '' !== $mon ? ' · ' . $mon : '' ),
		);
	}

	public static function mi_tarjeta_usuario( int $uid ): array {
		$u = $uid ? get_userdata( $uid ) : null;
		$nombre = $u ? trim( (string) $u->display_name ) : '';
		$raw = $uid ? get_user_meta( $uid, self::META_MI_TARJETA, true ) : null;
		return self::formatear_mi_tarjeta( $raw, $nombre );
	}

	public static function api_mi_tarjeta_get( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		return self::out( array( 'ok' => true, 'tarjeta' => self::mi_tarjeta_usuario( (int) $me->ID ) ) );
	}

	public static function api_mi_tarjeta_post( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;
		$accion = sanitize_key( (string) $request->get_param( 'accion' ) );
		if ( 'borrar' === $accion || ! empty( $request->get_param( 'borrar' ) ) ) {
			delete_user_meta( $uid, self::META_MI_TARJETA );
			delete_transient( 'cvd_palla_perfil_m_' . $uid );
			return self::out( array(
				'ok'      => true,
				'message' => 'Tarjeta borrada.',
				'tarjeta' => self::mi_tarjeta_usuario( $uid ),
			) );
		}
		$nombre = trim( (string) $me->display_name );
		$datos = self::normalizar_mi_tarjeta( array(
			'numero'  => (string) $request->get_param( 'numero' ),
			'movil'   => (string) $request->get_param( 'movil' ),
			'titular' => (string) $request->get_param( 'titular' ),
			'banco'   => (string) $request->get_param( 'banco' ),
			'moneda'  => (string) $request->get_param( 'moneda' ),
		), $nombre );
		$err = self::validar_mi_tarjeta( $datos );
		if ( '' !== $err ) {
			return self::fallo( 'validacion', $err, 400 );
		}
		update_user_meta( $uid, self::META_MI_TARJETA, $datos );
		delete_transient( 'cvd_palla_perfil_m_' . $uid );
		return self::out( array(
			'ok'      => true,
			'message' => 'Tarjeta guardada.',
			'tarjeta' => self::formatear_mi_tarjeta( $datos, $nombre ),
		) );
	}

	// ------------------------------------------------------------------ wp-admin: Casa Viva → Transferencias Pa'llá

	private static function can(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	public static function admin_menu(): void {
		$n = self::pendientes_count();
		add_submenu_page(
			'cvd-gestoras',
			'Transferencias Pa\'llá',
			'Transferencias Pa\'llá' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'admin_page' )
		);
	}

	private static function back( string $flag, string $tab = 'comprobantes' ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'tab' => $tab, 'msg' => $flag ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function admin_tarjeta_guardar(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_tarjeta_guardar' );
		$edit_id = sanitize_key( (string) ( $_POST['id'] ?? '' ) );
		$all = self::tarjetas();
		$prev = null;
		$idx = -1;
		foreach ( $all as $i => $t ) {
			if ( '' !== $edit_id && (string) ( $t['id'] ?? '' ) === $edit_id ) { $prev = $t; $idx = $i; break; }
		}
		$datos = self::normalizar_tarjeta( array(
			'alias'   => (string) ( $_POST['alias'] ?? '' ),
			'numero'  => (string) ( $_POST['numero'] ?? '' ),
			'movil'   => (string) ( $_POST['movil'] ?? '' ),
			'titular' => (string) ( $_POST['titular'] ?? '' ),
			'banco'   => (string) ( $_POST['banco'] ?? '' ),
			'moneda'  => (string) ( $_POST['moneda'] ?? 'CUP' ),
			'nota'    => (string) ( $_POST['nota'] ?? '' ),
			'activa'  => ! empty( $_POST['activa'] ),
			'creada'  => $prev ? (int) ( $prev['creada'] ?? time() ) : time(),
		), $prev ? (string) $prev['id'] : '' );

		if ( '' !== self::validar_tarjeta( $datos ) ) {
			self::back( 'tarjeta_error', 'tarjetas' );
		}
		if ( $idx >= 0 ) { $all[ $idx ] = $datos; } else { $all[] = $datos; }
		update_option( self::OPT_TARJETAS, array_values( $all ), false );
		self::back( $idx >= 0 ? 'tarjeta_editada' : 'tarjeta_creada', 'tarjetas' );
	}

	public static function admin_tarjeta_toggle(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_tarjeta_toggle' );
		$id = sanitize_key( (string) ( $_POST['id'] ?? '' ) );
		$all = self::tarjetas();
		foreach ( $all as $i => $t ) {
			if ( (string) ( $t['id'] ?? '' ) === $id ) {
				$all[ $i ]['activa']      = empty( $t['activa'] );
				$all[ $i ]['actualizada'] = time();
				break;
			}
		}
		update_option( self::OPT_TARJETAS, array_values( $all ), false );
		self::back( 'tarjeta_estado', 'tarjetas' );
	}

	public static function admin_tarjeta_borrar(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_tarjeta_borrar' );
		$id = sanitize_key( (string) ( $_POST['id'] ?? '' ) );
		$all = array_values( array_filter( self::tarjetas(), static fn( $t ) => (string) ( $t['id'] ?? '' ) !== $id ) );
		update_option( self::OPT_TARJETAS, $all, false );
		self::back( 'tarjeta_borrada', 'tarjetas' );
	}

	public static function admin_transf_revisar(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_transf_revisar' );
		$id       = sanitize_key( (string) ( $_POST['id'] ?? '' ) );
		$decision = sanitize_key( (string) ( $_POST['decision'] ?? '' ) );
		$motivo   = (string) ( $_POST['motivo'] ?? '' );
		$admin    = wp_get_current_user();
		$admin_id = (int) $admin->ID;
		$admin_nm = (string) ( $admin->display_name ?: 'Admin' );

		$reportes = self::reportes();
		if ( 'confirmar' === $decision ) {
			$pagos = class_exists( 'CVD_Palla_Parte' ) ? CVD_Palla_Parte::pagos() : get_option( 'cvd_palla_parte_pagos', array() );
			if ( ! is_array( $pagos ) ) { $pagos = array(); }
			$res = self::aplicar_confirmacion( $reportes, $pagos, $id, $admin_id, $admin_nm );
			if ( ! $res['ok'] ) { self::back( 'error', 'comprobantes' ); }
			update_option( self::OPT_REPORTES, $reportes, false );
			if ( ! $res['ya_confirmado'] ) {
				$uid_p = ! empty( $res['pago']['user'] ) ? (int) $res['pago']['user'] : 0;
				$estaba_pausado = $uid_p && class_exists( 'CVD_Palla_Parte' ) ? CVD_Palla_Parte::paused( $uid_p ) : false;
				$opt_pagos = class_exists( 'CVD_Palla_Parte' ) ? CVD_Palla_Parte::PAGOS : 'cvd_palla_parte_pagos';
				update_option( $opt_pagos, $pagos, false );
				if ( class_exists( 'CVD_Palla_Parte_Ledger' ) ) { CVD_Palla_Parte_Ledger::sync_pagos(); }
				if ( $uid_p ) {
					delete_transient( 'cvd_palla_perfil_m_' . $uid_p );
					$reactivado = $estaba_pausado && class_exists( 'CVD_Palla_Parte' ) && ! CVD_Palla_Parte::paused( $uid_p );
					if ( class_exists( 'CVD_Palla_Avisos' ) ) {
						CVD_Palla_Avisos::notificar_transferencia( $uid_p, true, (int) ( $res['pago']['amount'] ?? 0 ), $reactivado );
					}
				}
			}
			self::back( $res['ya_confirmado'] ? 'ya_confirmado' : 'confirmado', 'comprobantes' );
		}
		if ( 'rechazar' === $decision ) {
			$rep_target = null;
			foreach ( $reportes as $rr ) { if ( (string) ( $rr['id'] ?? '' ) === $id ) { $rep_target = $rr; break; } }
			$res = self::aplicar_rechazo( $reportes, $id, $motivo, $admin_id, $admin_nm );
			if ( ! $res['ok'] ) { self::back( 'error', 'comprobantes' ); }
			update_option( self::OPT_REPORTES, $reportes, false );
			if ( $rep_target && ! empty( $rep_target['user'] ) && class_exists( 'CVD_Palla_Avisos' ) ) {
				CVD_Palla_Avisos::notificar_transferencia( (int) $rep_target['user'], false, (int) ( $rep_target['monto'] ?? 0 ), false, $motivo );
			}
			self::back( 'rechazado', 'comprobantes' );
		}
		self::back( 'error', 'comprobantes' );
	}

	/** Enlace rápido desde Casa Viva → Dinero por entregar (#parte-app). */
	public static function admin_enlace_parte(): void {
		$pend = self::pendientes_count();
		$act  = count( self::tarjetas( true ) );
		$url  = admin_url( 'admin.php?page=' . self::PAGE );
		$url_t = add_query_arg( array( 'page' => self::PAGE, 'tab' => 'tarjetas' ), admin_url( 'admin.php' ) );
		echo '<p style="margin:10px 0 16px;padding:10px 14px;background:#fff;border:1px solid #dcdcde;border-left:4px solid #f0b429;max-width:872px">'
			. '<strong>Pagos por transferencia:</strong> '
			. esc_html( $act . ( 1 === $act ? ' tarjeta activa' : ' tarjetas activas' ) ) . ' · '
			. ( $pend ? '<strong style="color:#a32020">' . esc_html( $pend . ( 1 === $pend ? ' comprobante pendiente' : ' comprobantes pendientes' ) ) . '</strong>' : '0 comprobantes pendientes' )
			. ' &nbsp; <a class="button button-small button-primary" href="' . esc_url( $url ) . '">Revisar comprobantes</a> '
			. '<a class="button button-small" href="' . esc_url( $url_t ) . '">Gestionar tarjetas</a></p>';
	}

	public static function admin_page(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		$tab  = sanitize_key( (string) ( $_GET['tab'] ?? 'comprobantes' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'comprobantes', 'tarjetas', 'mensajeros' ), true ) ) { $tab = 'comprobantes'; }
		$flag = sanitize_key( (string) ( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_id = sanitize_key( (string) ( $_GET['edit'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$msgs = array(
			'confirmado'      => 'Pago confirmado y descontado del saldo pendiente del mensajero.',
			'ya_confirmado'   => 'Ese comprobante ya estaba confirmado.',
			'rechazado'       => 'Comprobante marcado como rechazado.',
			'tarjeta_creada'  => 'Tarjeta agregada.',
			'tarjeta_editada' => 'Tarjeta actualizada.',
			'tarjeta_estado'  => 'Estado de la tarjeta actualizado.',
			'tarjeta_borrada' => 'Tarjeta eliminada.',
			'tarjeta_error'   => 'Revisa alias, número de tarjeta y titular.',
			'error'           => 'No se pudo completar la acción.',
		);

		$pend_n = self::pendientes_count();
		$tarjetas = self::tarjetas();
		$activas_n = count( array_filter( $tarjetas, static fn( $t ) => ! empty( $t['activa'] ) ) );

		echo '<div class="wrap"><h1>Transferencias Pa\'llá</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=cvd-dinero-mensajeros#parte-app' ) ) . '">← Volver a Parte de la app (Dinero por entregar)</a></p>';
		if ( isset( $msgs[ $flag ] ) ) {
			$cls = in_array( $flag, array( 'error', 'tarjeta_error' ), true ) ? 'error' : 'success';
			echo '<div class="notice notice-' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( $msgs[ $flag ] ) . '</p></div>';
		}

		$u_comp = add_query_arg( array( 'page' => self::PAGE, 'tab' => 'comprobantes' ), admin_url( 'admin.php' ) );
		$u_tarj = add_query_arg( array( 'page' => self::PAGE, 'tab' => 'tarjetas' ), admin_url( 'admin.php' ) );
		echo '<h2 class="nav-tab-wrapper">';
		echo '<a class="nav-tab' . ( 'comprobantes' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $u_comp ) . '">Comprobantes de transferencia' . ( $pend_n ? ' (' . (int) $pend_n . ' pendientes)' : '' ) . '</a>';
		echo '<a class="nav-tab' . ( 'tarjetas' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $u_tarj ) . '">Tarjetas para recibir pagos (' . (int) $activas_n . ' activas)</a>';
		$u_mens = add_query_arg( array( 'page' => self::PAGE, 'tab' => 'mensajeros' ), admin_url( 'admin.php' ) );
		$mens_con_t = count( get_users( array( 'role' => 'cvd_messenger', 'meta_key' => self::META_MI_TARJETA, 'fields' => 'ID' ) ) );
		echo '<a class="nav-tab' . ( 'mensajeros' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $u_mens ) . '">Tarjetas de mensajeros (' . (int) $mens_con_t . ')</a>';
		echo '</h2>';

		if ( 'tarjetas' === $tab ) {
			self::render_admin_tarjetas( $tarjetas, $edit_id );
		} elseif ( 'mensajeros' === $tab ) {
			self::render_admin_mensajeros();
		} else {
			self::render_admin_comprobantes();
		}
		echo '</div>';
	}

	private static function render_admin_tarjetas( array $tarjetas, string $edit_id ): void {
		$edit = null;
		foreach ( $tarjetas as $t ) {
			if ( '' !== $edit_id && (string) ( $t['id'] ?? '' ) === $edit_id ) { $edit = $t; break; }
		}
		echo '<div style="margin-top:16px;background:#fff;border:1px solid #dcdcde;padding:16px;max-width:820px">';
		echo '<h2 style="margin-top:0">' . ( $edit ? 'Editar tarjeta' : 'Agregar tarjeta para recibir pagos' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cvd_palla_tarjeta_guardar">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $edit ? (string) $edit['id'] : '' ) . '">';
		echo wp_nonce_field( 'cvd_palla_tarjeta_guardar', '_wpnonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th><label for="cvd-t-alias">Alias / etiqueta</label></th><td><input id="cvd-t-alias" name="alias" type="text" class="regular-text" maxlength="60" required placeholder="Ej. Tarjeta CUP principal" value="' . esc_attr( $edit ? (string) $edit['alias'] : '' ) . '"></td></tr>';
		echo '<tr><th><label for="cvd-t-num">Número de tarjeta</label></th><td><input id="cvd-t-num" name="numero" type="text" class="regular-text" maxlength="64" required placeholder="9225 9598 0000 0000" value="' . esc_attr( $edit ? (string) $edit['numero'] : '' ) . '"><p class="description">Se formatea en grupos de 4 dígitos y el mensajero la copia limpia en 1 toque.</p></td></tr>';
		echo '<tr><th><label for="cvd-t-mov">Móvil a confirmar</label></th><td><input id="cvd-t-mov" name="movil" type="text" class="regular-text" maxlength="20" placeholder="5123 4567" value="' . esc_attr( $edit ? (string) $edit['movil'] : '' ) . '"></td></tr>';
		echo '<tr><th><label for="cvd-t-tit">Titular</label></th><td><input id="cvd-t-tit" name="titular" type="text" class="regular-text" maxlength="80" required placeholder="Nombre del titular" value="' . esc_attr( $edit ? (string) $edit['titular'] : '' ) . '"></td></tr>';
		echo '<tr><th><label for="cvd-t-ban">Banco / vía</label></th><td><input id="cvd-t-ban" name="banco" type="text" class="regular-text" maxlength="40" placeholder="Transfermóvil, EnZona, BPA, BANDEC, Metropolitano, Clásica…" value="' . esc_attr( $edit ? (string) $edit['banco'] : '' ) . '"></td></tr>';
		echo '<tr><th><label for="cvd-t-mon">Moneda</label></th><td><select id="cvd-t-mon" name="moneda">';
		$cur_m = $edit ? (string) ( $edit['moneda'] ?? 'CUP' ) : 'CUP';
		foreach ( array( 'CUP', 'USD', 'MLC' ) as $mon ) {
			echo '<option value="' . esc_attr( $mon ) . '"' . selected( $cur_m, $mon, false ) . '>' . esc_html( $mon ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="cvd-t-nota">Nota opcional</label></th><td><input id="cvd-t-nota" name="nota" type="text" class="regular-text" maxlength="160" placeholder="Ej. Confirmar al móvil al transferir" value="' . esc_attr( $edit ? (string) $edit['nota'] : '' ) . '"></td></tr>';
		echo '<tr><th>Activa</th><td><label><input type="checkbox" name="activa" value="1" ' . checked( $edit ? ! empty( $edit['activa'] ) : true, true, false ) . '> Mostrar esta tarjeta a los mensajeros en Pa\'llá</label></td></tr>';
		echo '</tbody></table>';
		echo '<p><button class="button button-primary">' . ( $edit ? 'Guardar cambios' : 'Agregar tarjeta' ) . '</button>';
		if ( $edit ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( array( 'page' => self::PAGE, 'tab' => 'tarjetas' ), admin_url( 'admin.php' ) ) ) . '">Cancelar</a>';
		}
		echo '</p></form></div>';

		echo '<h2 style="margin-top:24px">Tarjetas configuradas</h2>';
		echo '<table class="widefat striped" style="max-width:1050px"><thead><tr><th>Estado</th><th>Alias</th><th>Tarjeta</th><th>Móvil a confirmar</th><th>Titular</th><th>Banco / Moneda</th><th>Acciones</th></tr></thead><tbody>';
		if ( empty( $tarjetas ) ) {
			echo '<tr><td colspan="7">Todavía no has cargado ninguna tarjeta. Agrega la primera arriba para que los mensajeros puedan pagar por transferencia.</td></tr>';
		}
		foreach ( $tarjetas as $t ) {
			$act = ! empty( $t['activa'] );
			$u_ed = add_query_arg( array( 'page' => self::PAGE, 'tab' => 'tarjetas', 'edit' => $t['id'] ), admin_url( 'admin.php' ) );
			echo '<tr>';
			echo '<td>' . ( $act ? '<strong style="color:#1E6F3D">Activa</strong>' : '<span style="color:#777">Inactiva</span>' ) . '</td>';
			echo '<td><strong>' . esc_html( (string) $t['alias'] ) . '</strong>' . ( ! empty( $t['nota'] ) ? '<br><small>' . esc_html( (string) $t['nota'] ) . '</small>' : '' ) . '</td>';
			echo '<td><code>' . esc_html( (string) $t['numero'] ) . '</code></td>';
			echo '<td>' . esc_html( (string) ( $t['movil'] ?: '—' ) ) . '</td>';
			echo '<td>' . esc_html( (string) $t['titular'] ) . '</td>';
			echo '<td>' . esc_html( trim( (string) ( $t['banco'] ?? '' ) . ' · ' . (string) ( $t['moneda'] ?? 'CUP' ), ' ·' ) ) . '</td>';
			echo '<td style="white-space:nowrap">'
				. '<a class="button button-small" href="' . esc_url( $u_ed ) . '">Editar</a> '
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">'
				. '<input type="hidden" name="action" value="cvd_palla_tarjeta_toggle"><input type="hidden" name="id" value="' . esc_attr( (string) $t['id'] ) . '">'
				. wp_nonce_field( 'cvd_palla_tarjeta_toggle', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
				. '<button class="button button-small">' . ( $act ? 'Desactivar' : 'Activar' ) . '</button></form> '
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline" onsubmit="return confirm(\'¿Eliminar esta tarjeta?\')">'
				. '<input type="hidden" name="action" value="cvd_palla_tarjeta_borrar"><input type="hidden" name="id" value="' . esc_attr( (string) $t['id'] ) . '">'
				. wp_nonce_field( 'cvd_palla_tarjeta_borrar', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
				. '<button class="button-link-delete" style="margin-left:4px">Eliminar</button></form>'
				. '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_admin_comprobantes(): void {
		$all = array_reverse( self::reportes() );
		$pendientes = array_values( array_filter( $all, static fn( $r ) => 'pendiente' === (string) ( $r['estado'] ?? '' ) ) );
		$historial  = array_values( array_filter( $all, static fn( $r ) => 'pendiente' !== (string) ( $r['estado'] ?? '' ) ) );

		echo '<h2 style="margin-top:16px">Pendientes de revisión (' . count( $pendientes ) . ')</h2>';
		echo '<table class="widefat striped" style="max-width:1180px"><thead><tr><th>Fecha</th><th>Mensajero</th><th>Tarjeta</th><th>Monto</th><th>Referencia</th><th>Comprobante</th><th>Decisión</th></tr></thead><tbody>';
		if ( empty( $pendientes ) ) {
			echo '<tr><td colspan="7">No hay comprobantes pendientes por revisar.</td></tr>';
		}
		foreach ( $pendientes as $r ) {
			$u = get_userdata( (int) $r['user'] );
			$nombre = $u ? $u->display_name : ( (string) ( $r['user_name'] ?: '#' . $r['user'] ) );
			$saldo_txt = '';
			if ( class_exists( 'CVD_Palla_Parte' ) ) {
				$s = CVD_Palla_Parte::saldo( (int) $r['user'] );
				$saldo_txt = '<br><small>Saldo pendiente: ' . esc_html( self::cup( max( 0, (int) $s['pendiente'] ) ) ) . ( ! empty( $s['alTope'] ) ? ' · <strong style="color:#a32020">al tope</strong>' : '' ) . '</small>';
			}
			echo '<tr>';
			echo '<td>' . esc_html( wp_date( 'd/m H:i', (int) $r['creado'] ) ) . '</td>';
			echo '<td><strong>' . esc_html( $nombre ) . '</strong>' . $saldo_txt . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td>' . esc_html( (string) $r['tarjeta_alias'] ) . ( ! empty( $r['tarjeta_ult4'] ) ? '<br><small>•••• ' . esc_html( (string) $r['tarjeta_ult4'] ) . '</small>' : '' ) . '</td>';
			echo '<td><strong>' . esc_html( self::cup( (int) $r['monto'] ) ) . '</strong></td>';
			echo '<td>' . esc_html( (string) ( $r['referencia'] ?: '—' ) ) . '</td>';
			echo '<td>' . ( ! empty( $r['foto'] ) ? '<a href="' . esc_url( (string) $r['foto'] ) . '" target="_blank" rel="noopener"><img src="' . esc_url( (string) $r['foto'] ) . '" alt="Comprobante" style="width:76px;height:76px;object-fit:cover;border-radius:8px;border:1px solid #dcdcde"></a><br><a href="' . esc_url( (string) $r['foto'] ) . '" target="_blank" rel="noopener"><small>Ampliar</small></a>' : '—' ) . '</td>';
			echo '<td>'
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-bottom:6px">'
				. '<input type="hidden" name="action" value="cvd_palla_transf_revisar"><input type="hidden" name="id" value="' . esc_attr( (string) $r['id'] ) . '"><input type="hidden" name="decision" value="confirmar">'
				. wp_nonce_field( 'cvd_palla_transf_revisar', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
				. '<button class="button button-primary">Confirmar pago</button></form>'
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:4px;align-items:center">'
				. '<input type="hidden" name="action" value="cvd_palla_transf_revisar"><input type="hidden" name="id" value="' . esc_attr( (string) $r['id'] ) . '"><input type="hidden" name="decision" value="rechazar">'
				. wp_nonce_field( 'cvd_palla_transf_revisar', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
				. '<input type="text" name="motivo" maxlength="160" placeholder="Motivo (opcional)" style="width:140px">'
				. '<button class="button">Rechazar</button></form>'
				. '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2 style="margin-top:24px">Historial reciente</h2>';
		echo '<table class="widefat striped" style="max-width:1180px"><thead><tr><th>Fecha</th><th>Mensajero</th><th>Tarjeta</th><th>Monto</th><th>Referencia</th><th>Comprobante</th><th>Estado</th></tr></thead><tbody>';
		if ( empty( $historial ) ) {
			echo '<tr><td colspan="7">Todavía no hay comprobantes revisados.</td></tr>';
		}
		foreach ( array_slice( $historial, 0, 50 ) as $r ) {
			$u = get_userdata( (int) $r['user'] );
			$nombre = $u ? $u->display_name : ( (string) ( $r['user_name'] ?: '#' . $r['user'] ) );
			$est = (string) ( $r['estado'] ?? '' );
			$badge = 'confirmado' === $est
				? '<strong style="color:#1E6F3D">Confirmado</strong>'
				: '<strong style="color:#A32020">Rechazado</strong>' . ( ! empty( $r['motivo'] ) ? '<br><small>' . esc_html( (string) $r['motivo'] ) . '</small>' : '' );
			$rev_info = ! empty( $r['revisado'] ) ? '<br><small>' . esc_html( wp_date( 'd/m H:i', (int) $r['revisado'] ) . ( ! empty( $r['por_nombre'] ) ? ' · ' . $r['por_nombre'] : '' ) ) . '</small>' : '';
			echo '<tr>';
			echo '<td>' . esc_html( wp_date( 'd/m H:i', (int) $r['creado'] ) ) . '</td>';
			echo '<td>' . esc_html( $nombre ) . '</td>';
			echo '<td>' . esc_html( (string) $r['tarjeta_alias'] ) . '</td>';
			echo '<td>' . esc_html( self::cup( (int) $r['monto'] ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $r['referencia'] ?: '—' ) ) . '</td>';
			echo '<td>' . ( ! empty( $r['foto'] ) ? '<a href="' . esc_url( (string) $r['foto'] ) . '" target="_blank" rel="noopener">Ver captura</a>' : '—' ) . '</td>';
			echo '<td>' . $badge . $rev_info . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_admin_mensajeros(): void {
		$users = get_users( array( 'role' => 'cvd_messenger', 'meta_key' => self::META_MI_TARJETA, 'orderby' => 'display_name' ) );
		echo '<h2 style="margin-top:16px">Tarjetas guardadas por mensajeros</h2>';
		echo '<p>Para transferir bonos o carreras pagadas por transferencia. Pulsa <strong>Copiar</strong> para pegar directo en Transfermóvil o EnZona.</p>';
		echo '<table class="widefat striped" style="max-width:1120px"><thead><tr><th>Mensajero</th><th>Número de tarjeta</th><th>Móvil a confirmar</th><th>Titular</th><th>Banco / Moneda</th><th>Actualizada</th></tr></thead><tbody>';
		$any = false;
		foreach ( $users as $u ) {
			$t = self::mi_tarjeta_usuario( (int) $u->ID );
			if ( empty( $t['guardada'] ) ) { continue; }
			$any = true;
			echo '<tr>';
			echo '<td><strong>' . esc_html( (string) $u->display_name ) . '</strong></td>';
			echo '<td><code>' . esc_html( (string) $t['numero'] ) . '</code> '
				. '<button type="button" class="button button-small cvd-copy-btn" data-copy="' . esc_attr( (string) $t['numeroCopiar'] ) . '">Copiar</button></td>';
			echo '<td>' . ( '' !== $t['movil']
				? esc_html( (string) $t['movil'] ) . ' <button type="button" class="button button-small cvd-copy-btn" data-copy="' . esc_attr( (string) $t['movilCopiar'] ) . '">Copiar</button>'
				: '—' ) . '</td>';
			echo '<td>' . esc_html( (string) $t['titular'] ) . '</td>';
			echo '<td>' . esc_html( (string) $t['banco'] . ' · ' . (string) $t['moneda'] ) . '</td>';
			echo '<td>' . ( ! empty( $t['actualizada'] ) ? esc_html( wp_date( 'd/m H:i', (int) $t['actualizada'] ) ) : '—' ) . '</td>';
			echo '</tr>';
		}
		if ( ! $any ) {
			echo '<tr><td colspan="6">Todavía ningún mensajero ha guardado su tarjeta para cobrar.</td></tr>';
		}
		echo '</tbody></table>';
		echo '<script>(function(){document.addEventListener("click",function(e){var b=e.target.closest(".cvd-copy-btn");if(!b)return;var v=b.getAttribute("data-copy")||"";if(!v)return;var ok=function(){var prev=b.textContent;b.textContent="Copiado";b.disabled=true;setTimeout(function(){b.textContent=prev;b.disabled=false;},1500);};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(v).then(ok,function(){});}else{var ta=document.createElement("textarea");ta.value=v;ta.style.position="fixed";ta.style.opacity="0";document.body.appendChild(ta);ta.select();try{document.execCommand("copy");ok();}catch(err){}document.body.removeChild(ta);}});})();<\/script>';
	}
}
