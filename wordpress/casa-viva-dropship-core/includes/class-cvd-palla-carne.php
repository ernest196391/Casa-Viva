<?php
/**
 * carne-1712 (Ernesto, 16/17-dic-2026): carné de identidad del mensajero de Pa'llá, por delante y por detrás.
 * Nace APAGADO: opción cvd_palla_carne_on = no. Apagado no registra rutas ni la vista de la tienda.
 * - El mensajero sube cada cara con su X-Palla-Token: POST casa-viva/v1/palla/carne (multipart: lado=delante|detras, foto=<archivo>)
 *   y consulta su estado: GET casa-viva/v1/palla/carne. Su propia miniatura: GET casa-viva/v1/palla/carne/mia?lado=…
 * - Solo JPG, PNG o WebP (se mira el contenido, no el nombre), 8 MB como máximo, lado mayor 1600 px, reescrita en JPEG sin EXIF ni GPS.
 * - Guardado privado en uploads/cvd-palla-carne-privado/<usuario>/ (cerrado con .htaccess, como cvd-tc-privado), nombres al azar.
 *   La tienda las ve en wp-admin con un enlace firmado que caduca (GET casa-viva/v1/palla/carne/foto), solo si tiene sesión de la tienda.
 * - Estado por cara: falta · revision (En revisión) · verificado · rechazado (con motivo). Estado general del mensajero igual.
 * - Tienda: Casa Viva → Carnés de mensajeros (ver las fotos, Verificar o Rechazar). Nunca se mandan por WhatsApp.
 */

defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Carne {
	public const OPT      = 'cvd_palla_carne_on';
	public const META     = '_cvd_palla_carne';
	public const DIR      = 'cvd-palla-carne-privado';
	public const MAX      = 8 * 1024 * 1024;
	public const LADO_MAX = 1600;
	public const LADOS    = array( 'delante' => 'Por delante', 'detras' => 'Por detrás' );
	public const ESTADOS  = array( 'falta' => 'Falta', 'revision' => 'En revisión', 'verificado' => 'Verificado', 'rechazado' => 'Rechazado' );
	private const NS      = 'casa-viva/v1';
	private const PAGE    = 'cvd-palla-carnes';

	public static function register(): void {
		if ( ! self::on() ) { return; } // apagado: nada visible ni llamable
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_cvd_palla_carne_revisar', array( __CLASS__, 'admin_revisar' ) );
	}

	public static function on(): bool { return 'si' === get_option( self::OPT, 'no' ); }

	public static function routes(): void {
		$auth = array( 'CVD_Palla_API', 'permission' );
		register_rest_route( self::NS, '/palla/carne', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'estado' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'subir' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/palla/carne/mia', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'mia' ), 'permission_callback' => $auth ) );
		register_rest_route( self::NS, '/palla/carne/foto', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'foto_admin' ), 'permission_callback' => '__return_true' ) );
	}

	// ------------------------------------------------------------------ Estado

	private static function datos( int $uid ): array {
		$d = get_user_meta( $uid, self::META, true );
		return is_array( $d ) ? $d : array();
	}

	private static function lado_estado( array $d, string $lado ): string {
		$e = (string) ( $d[ $lado ]['estado'] ?? '' );
		return isset( self::ESTADOS[ $e ] ) && 'falta' !== $e && ! empty( $d[ $lado ]['file'] ) ? $e : 'falta';
	}

	/** Estado general: rechazado si alguna cara lo está; falta si falta alguna; verificado si las dos lo están; si no, revision. */
	public static function general( int $uid ): string {
		$d = self::datos( $uid );
		$e = array_map( static fn( $l ) => self::lado_estado( $d, $l ), array_keys( self::LADOS ) );
		if ( in_array( 'rechazado', $e, true ) ) { return 'rechazado'; }
		if ( in_array( 'falta', $e, true ) ) { return 'falta'; }
		return in_array( 'revision', $e, true ) ? 'revision' : 'verificado';
	}

	private static function resumen( int $uid ): array {
		$d   = self::datos( $uid );
		$out = array( 'ok' => true, 'estado' => self::general( $uid ), 'lados' => array() );
		$out['estadoTexto'] = self::ESTADOS[ $out['estado'] ];
		foreach ( array_keys( self::LADOS ) as $lado ) {
			$e = self::lado_estado( $d, $lado );
			$out['lados'][ $lado ] = array(
				'estado'      => $e,
				'estadoTexto' => self::ESTADOS[ $e ],
				'motivo'      => 'rechazado' === $e ? (string) ( $d[ $lado ]['motivo'] ?? '' ) : '',
				'subido'      => 'falta' !== $e ? (int) ( $d[ $lado ]['subido'] ?? 0 ) : 0,
				'mini'        => 'falta' !== $e ? add_query_arg( array( 'lado' => $lado, 'v' => substr( md5( (string) $d[ $lado ]['file'] ), 0, 8 ) ), rest_url( self::NS . '/palla/carne/mia' ) ) : '',
			);
		}
		return $out;
	}

	private static function out( $data, int $status = 200 ): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá: carné privado' );
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store, private' );
		return $r;
	}

	private static function fail( string $code, string $msg, int $status ): WP_REST_Response {
		return self::out( array( 'ok' => false, 'code' => $code, 'message' => $msg ), $status );
	}

	/** GET /palla/carne */
	public static function estado( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		return self::out( self::resumen( (int) $me->ID ) );
	}

	// ------------------------------------------------------------------ Archivos

	private static function base_dir(): string {
		$up = wp_upload_dir( null, false );
		return trailingslashit( (string) $up['basedir'] ) . self::DIR . '/';
	}

	/** Cierra una carpeta: .htaccess que lo niega todo (Apache y LiteSpeed) e index.php vacío. */
	private static function cerrar( string $dir ): void {
		$ht = $dir . '.htaccess';
		if ( ! is_file( $ht ) ) {
			file_put_contents( $ht, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore
		}
		if ( ! is_file( $dir . 'index.php' ) ) { file_put_contents( $dir . 'index.php', "<?php // Silencio.\n" ); } // phpcs:ignore
	}

	private static function carpeta( int $uid ): string {
		$base = self::base_dir();
		if ( ! is_dir( $base ) ) { wp_mkdir_p( $base ); }
		self::cerrar( $base );
		$dir = $base . $uid . '/';
		if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
		self::cerrar( $dir );
		return $dir;
	}

	private static function borrar_archivos( int $uid, array $lado ): void {
		$dir = self::base_dir() . $uid . '/';
		foreach ( array( 'file', 'mini' ) as $k ) {
			$f = basename( (string) ( $lado[ $k ] ?? '' ) );
			if ( '' !== $f && is_file( $dir . $f ) ) { wp_delete_file( $dir . $f ); }
		}
	}

	/** Lee la foto subida, la endereza según el EXIF, la reduce a 1600 px y la guarda como JPEG nuevo (sin EXIF). → array o WP_Error. */
	private static function guardar( int $uid, string $lado, array $f ) {
		if ( ! empty( $f['error'] ) && UPLOAD_ERR_OK !== (int) $f['error'] ) {
			$grande = in_array( (int) $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
			return new WP_Error( $grande ? 'grande' : 'subida', $grande ? 'La foto pesa más de 8 MB.' : 'No llegó la foto. Inténtalo otra vez.' );
		}
		$tmp  = (string) ( $f['tmp_name'] ?? '' );
		$test = defined( 'CVD_CARNE_TEST' ) && CVD_CARNE_TEST;
		if ( '' === $tmp || ! is_file( $tmp ) || ( ! is_uploaded_file( $tmp ) && ! $test ) ) { return new WP_Error( 'subida', 'No llegó la foto.' ); }
		if ( (int) ( $f['size'] ?? 0 ) > self::MAX || filesize( $tmp ) > self::MAX ) { return new WP_Error( 'grande', 'La foto pesa más de 8 MB.' ); }
		$info = @getimagesize( $tmp ); // phpcs:ignore
		$mime = (string) ( $info['mime'] ?? '' );
		if ( function_exists( 'finfo_open' ) ) {
			$fi = finfo_open( FILEINFO_MIME_TYPE );
			$fm = $fi ? (string) finfo_file( $fi, $tmp ) : '';
			if ( $fi ) { finfo_close( $fi ); }
			if ( '' !== $fm ) { $mime = $fm; }
		}
		if ( ! $info || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) { return new WP_Error( 'tipo', 'Solo fotos JPG, PNG o WebP.' ); }
		if ( (int) $info[0] * (int) $info[1] > 60000000 ) { return new WP_Error( 'tipo', 'La foto es demasiado grande.' ); }
		if ( ! function_exists( 'imagecreatetruecolor' ) ) { return new WP_Error( 'servidor', 'No se pudo procesar la foto.' ); }

		$src = match ( $mime ) {
			'image/jpeg' => @imagecreatefromjpeg( $tmp ), // phpcs:ignore
			'image/png'  => @imagecreatefrompng( $tmp ), // phpcs:ignore
			default      => function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $tmp ) : false, // phpcs:ignore
		};
		if ( ! $src ) { return new WP_Error( 'tipo', 'No se pudo leer la foto.' ); }

		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$ex  = @exif_read_data( $tmp ); // phpcs:ignore
			$o   = (int) ( $ex['Orientation'] ?? 1 );
			if ( in_array( $o, array( 2, 4, 5, 7 ), true ) ) { imageflip( $src, in_array( $o, array( 2, 5 ), true ) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL ); }
			$rot = array( 3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90 )[ $o ] ?? 0;
			if ( $rot ) { $r = imagerotate( $src, $rot, 0 ); if ( $r ) { imagedestroy( $src ); $src = $r; } }
		}

		$dir  = self::carpeta( $uid );
		$stem = $lado . '-' . bin2hex( random_bytes( 12 ) );
		$out  = array();
		foreach ( array( 'file' => array( self::LADO_MAX, 84, '' ), 'mini' => array( 480, 76, '-m' ) ) as $k => $cfg ) {
			$w  = imagesx( $src ); $h = imagesy( $src );
			$s  = min( 1, $cfg[0] / max( $w, $h ) );
			$nw = max( 1, (int) round( $w * $s ) ); $nh = max( 1, (int) round( $h * $s ) );
			$dst = imagecreatetruecolor( $nw, $nh );
			imagefilledrectangle( $dst, 0, 0, $nw, $nh, imagecolorallocate( $dst, 255, 255, 255 ) ); // PNG transparente → fondo blanco
			imagecopyresampled( $dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h );
			$name = $stem . $cfg[2] . '.jpg';
			$ok   = imagejpeg( $dst, $dir . $name, $cfg[1] ); // imagen nueva: no lleva EXIF
			imagedestroy( $dst );
			if ( ! $ok ) { imagedestroy( $src ); return new WP_Error( 'servidor', 'No se pudo guardar la foto.' ); }
			@chmod( $dir . $name, 0640 ); // phpcs:ignore
			$out[ $k ] = $name;
			if ( 'file' === $k ) { $out['w'] = $nw; $out['h'] = $nh; }
		}
		imagedestroy( $src );
		return $out;
	}

	/** POST /palla/carne  (multipart: lado, foto) */
	public static function subir( WP_REST_Request $request ): WP_REST_Response {
		$me   = CVD_Palla::request_user( $request );
		$uid  = (int) $me->ID;
		// Si el envío pasa del límite de PHP (upload_max_filesize / post_max_size), $_POST y $_FILES llegan vacíos.
		$len   = (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 );
		$files = $request->get_file_params();
		$ferr  = (int) ( $files['foto']['error'] ?? UPLOAD_ERR_OK );
		if ( $len > self::MAX || in_array( $ferr, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) { return self::fail( 'grande', 'La foto pesa más de 8 MB.', 413 ); }
		$lado = sanitize_key( (string) $request->get_param( 'lado' ) );
		if ( ! isset( self::LADOS[ $lado ] ) ) { return self::fail( 'lado', 'Di si es por delante o por detrás.', 400 ); }
		if ( empty( $files['foto'] ) || ! is_array( $files['foto'] ) ) { return self::fail( 'subida', 'Falta la foto.', 400 ); }
		$d = self::datos( $uid );
		if ( 'verificado' === self::lado_estado( $d, $lado ) ) { return self::fail( 'verificado', 'Esta cara ya está verificada.', 409 ); }
		$g = self::guardar( $uid, $lado, $files['foto'] );
		if ( is_wp_error( $g ) ) {
			$st = array( 'grande' => 413, 'servidor' => 500 )[ $g->get_error_code() ] ?? 415;
			return self::fail( $g->get_error_code(), $g->get_error_message(), $st );
		}
		if ( ! empty( $d[ $lado ] ) ) { self::borrar_archivos( $uid, (array) $d[ $lado ] ); }
		$hist   = (array) ( $d['historial'] ?? array() );
		$hist[] = array( 'at' => time(), 'que' => 'subio', 'lado' => $lado );
		$d[ $lado ]     = array( 'file' => $g['file'], 'mini' => $g['mini'], 'w' => $g['w'], 'h' => $g['h'], 'estado' => 'revision', 'subido' => time(), 'motivo' => '' );
		$d['historial'] = array_slice( $hist, -40 );
		update_user_meta( $uid, self::META, $d );
		return self::out( self::resumen( $uid ) );
	}

	// ------------------------------------------------------------------ Servir fotos

	private static function servir( string $file ): void {
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá: carné privado' );
		nocache_headers();
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'Cache-Control: no-store, private' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="carne.jpg"' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		readfile( $file ); // phpcs:ignore
		exit;
	}

	private static function archivo( int $uid, string $lado, bool $mini ): string {
		$d = self::datos( $uid );
		$f = basename( (string) ( $d[ $lado ][ $mini ? 'mini' : 'file' ] ?? '' ) );
		if ( '' === $f ) { return ''; }
		$p = self::base_dir() . $uid . '/' . $f;
		return is_readable( $p ) ? $p : '';
	}

	/** GET /palla/carne/mia?lado=delante — la miniatura del propio mensajero (con su X-Palla-Token). */
	public static function mia( WP_REST_Request $request ) {
		$me   = CVD_Palla::request_user( $request );
		$lado = sanitize_key( (string) $request->get_param( 'lado' ) );
		$p    = isset( self::LADOS[ $lado ] ) ? self::archivo( (int) $me->ID, $lado, true ) : '';
		if ( '' === $p ) { return self::fail( 'foto', 'No existe.', 404 ); }
		self::servir( $p );
	}

	private static function firma( int $uid, string $lado, string $file, int $exp, bool $mini ): string {
		return hash_hmac( 'sha256', $uid . '|' . $lado . '|' . $file . '|' . $exp . '|' . ( $mini ? 'm' : 'g' ), wp_salt( 'auth' ) . '|cvd-palla-carne' );
	}

	private static function enlace_admin( int $uid, string $lado, bool $mini ): string {
		$d = self::datos( $uid );
		$f = basename( (string) ( $d[ $lado ]['file'] ?? '' ) );
		if ( '' === $f ) { return ''; }
		$exp = time() + 15 * MINUTE_IN_SECONDS;
		$q   = array( 'u' => $uid, 'lado' => $lado, 'e' => $exp, 's' => self::firma( $uid, $lado, $f, $exp, $mini ) );
		if ( $mini ) { $q['m'] = 1; }
		return add_query_arg( $q, rest_url( self::NS . '/palla/carne/foto' ) );
	}

	/** GET /palla/carne/foto?u&lado&e&s[&m] — solo con sesión de la tienda Y firma buena sin caducar. */
	public static function foto_admin( WP_REST_Request $request ) {
		// Las etiquetas <img> no mandan el nonce de la API REST: se lee la cookie de sesión directamente.
		$uid_admin = get_current_user_id() ?: (int) wp_validate_auth_cookie( '', 'logged_in' );
		if ( ! $uid_admin || ! ( user_can( $uid_admin, 'manage_woocommerce' ) || user_can( $uid_admin, 'manage_options' ) ) ) { return self::fail( 'foto', 'No existe.', 404 ); }
		$uid  = absint( $request->get_param( 'u' ) );
		$lado = sanitize_key( (string) $request->get_param( 'lado' ) );
		$exp  = absint( $request->get_param( 'e' ) );
		$mini = (bool) $request->get_param( 'm' );
		$d    = self::datos( $uid );
		$f    = isset( self::LADOS[ $lado ] ) ? basename( (string) ( $d[ $lado ]['file'] ?? '' ) ) : '';
		if ( '' === $f || $exp < time() || ! hash_equals( self::firma( $uid, $lado, $f, $exp, $mini ), (string) $request->get_param( 's' ) ) ) { return self::fail( 'foto', 'No existe.', 404 ); }
		$p = self::archivo( $uid, $lado, $mini );
		if ( '' === $p ) { return self::fail( 'foto', 'No existe.', 404 ); }
		self::servir( $p );
	}

	// ------------------------------------------------------------------ wp-admin: Casa Viva → Carnés de mensajeros

	private static function can(): bool { return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ); }

	public static function admin_menu(): void {
		$n = 0;
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'meta_key' => self::META, 'fields' => 'ID' ) ) as $id ) { // phpcs:ignore
			$d = self::datos( (int) $id );
			foreach ( array_keys( self::LADOS ) as $l ) { if ( 'revision' === self::lado_estado( $d, $l ) ) { $n++; break; } }
		}
		add_submenu_page( 'cvd-gestoras', 'Carnés de mensajeros', 'Carnés de mensajeros' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'admin_page' ) );
	}

	private static function back( string $flag ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'carne' => $flag ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function admin_revisar(): void {
		if ( ! self::can() || ! self::on() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_carne_revisar' );
		$uid  = absint( $_POST['mensajero'] ?? 0 );
		$lado = sanitize_key( (string) ( $_POST['lado'] ?? '' ) );
		$dec  = sanitize_key( (string) ( $_POST['decision'] ?? '' ) );
		$mot  = mb_substr( sanitize_text_field( (string) ( $_POST['motivo'] ?? '' ) ), 0, 160 );
		$u    = $uid ? get_userdata( $uid ) : null;
		if ( ! $u || ! in_array( 'cvd_messenger', (array) $u->roles, true ) || ! isset( self::LADOS[ $lado ] ) || ! in_array( $dec, array( 'verificado', 'rechazado' ), true ) ) { self::back( 'error' ); }
		$d = self::datos( $uid );
		if ( 'falta' === self::lado_estado( $d, $lado ) ) { self::back( 'error' ); }
		$d[ $lado ]['estado']   = $dec;
		$d[ $lado ]['motivo']   = 'rechazado' === $dec ? $mot : '';
		$d[ $lado ]['revisado'] = time();
		$d[ $lado ]['por']      = get_current_user_id();
		$hist   = (array) ( $d['historial'] ?? array() );
		$hist[] = array( 'at' => time(), 'que' => $dec, 'lado' => $lado, 'por' => get_current_user_id(), 'motivo' => $mot );
		$d['historial'] = array_slice( $hist, -40 );
		update_user_meta( $uid, self::META, $d );
		if ( class_exists( 'CVD_Palla_Avisos' ) ) { CVD_Palla_Avisos::notificar_carne( $uid, 'verificado' === $dec, $lado, $mot ); } // palla-avisos-1712
		self::back( $dec );
	}

	public static function admin_page(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		$flag = sanitize_key( (string) ( $_GET['carne'] ?? '' ) ); // phpcs:ignore
		$msgs = array( 'verificado' => 'Carné marcado como verificado.', 'rechazado' => 'Carné marcado como rechazado. El mensajero podrá subir otra foto.', 'error' => 'No se guardó: revisa el mensajero y la cara.' );
		$ver  = absint( $_GET['m'] ?? 0 ); // phpcs:ignore
		echo '<div class="wrap"><h1>Carnés de mensajeros</h1>';
		echo '<h2 class="nav-tab-wrapper" style="margin-bottom:16px"><a href="' . esc_url( admin_url( 'admin.php?page=cvd-palla-vehiculos' ) ) . '" class="nav-tab">Vehículos</a><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '" class="nav-tab nav-tab-active">Carnés de identidad</a></h2>';
		if ( isset( $msgs[ $flag ] ) ) { echo '<div class="notice notice-' . ( 'error' === $flag ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $msgs[ $flag ] ) . '</p></div>'; }
		echo '<p>Fotos del carné de identidad que sube cada mensajero desde Pa\'llá, por delante y por detrás. Son datos personales: no se mandan por WhatsApp.</p>';
		if ( $ver ) { self::admin_ficha( $ver ); echo '</div>'; return; }

		$rows = array();
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'orderby' => 'display_name' ) ) as $m ) {
			$rows[] = array( 'u' => $m, 'd' => self::datos( $m->ID ), 'g' => self::general( $m->ID ) );
		}
		$orden = array( 'revision' => 0, 'rechazado' => 1, 'falta' => 2, 'verificado' => 3 );
		usort( $rows, static fn( $a, $b ) => ( $orden[ $a['g'] ] <=> $orden[ $b['g'] ] ) ?: strcasecmp( $a['u']->display_name, $b['u']->display_name ) );
		echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Mensajero</th><th>Por delante</th><th>Por detrás</th><th>Estado</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r['u']->display_name ) . '</td>';
			foreach ( array_keys( self::LADOS ) as $l ) {
				$e    = self::lado_estado( $r['d'], $l );
				$mini = 'falta' !== $e ? self::enlace_admin( $r['u']->ID, $l, true ) : '';
				echo '<td>' . ( $mini ? '<img src="' . esc_url( $mini ) . '" alt="" style="height:48px;border:1px solid #ddd;vertical-align:middle;margin-right:6px">' : '' ) . esc_html( self::ESTADOS[ $e ] ) . '</td>';
			}
			echo '<td><strong>' . esc_html( self::ESTADOS[ $r['g'] ] ) . '</strong></td><td><a class="button" href="' . esc_url( add_query_arg( array( 'page' => self::PAGE, 'm' => $r['u']->ID ), admin_url( 'admin.php' ) ) ) . '">Ver</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function admin_ficha( int $uid ): void {
		$u = get_userdata( $uid );
		if ( ! $u ) { echo '<p>No existe.</p>'; return; }
		$d = self::datos( $uid );
		echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => self::PAGE ), admin_url( 'admin.php' ) ) ) . '">‹ Todos los mensajeros</a></p>';
		echo '<h2>' . esc_html( $u->display_name ) . ' · ' . esc_html( self::ESTADOS[ self::general( $uid ) ] ) . '</h2><div style="display:flex;gap:24px;flex-wrap:wrap">';
		foreach ( self::LADOS as $l => $label ) {
			$e = self::lado_estado( $d, $l );
			echo '<div style="background:#fff;border:1px solid #ddd;padding:12px;width:420px;max-width:100%"><h3 style="margin-top:0">' . esc_html( $label ) . ' · ' . esc_html( self::ESTADOS[ $e ] ) . '</h3>';
			if ( 'falta' === $e ) { echo '<p>Todavía no la ha subido.</p></div>'; continue; }
			echo '<a href="' . esc_url( self::enlace_admin( $uid, $l, false ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( self::enlace_admin( $uid, $l, false ) ) . '" alt="' . esc_attr( $label ) . '" style="width:100%;height:auto;border:1px solid #eee"></a>';
			echo '<p>Subida: ' . esc_html( wp_date( 'd/m/Y H:i', (int) ( $d[ $l ]['subido'] ?? 0 ) ) ) . '</p>';
			if ( 'rechazado' === $e && '' !== (string) ( $d[ $l ]['motivo'] ?? '' ) ) { echo '<p>Motivo: ' . esc_html( (string) $d[ $l ]['motivo'] ) . '</p>'; }
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">';
			echo '<input type="hidden" name="action" value="cvd_palla_carne_revisar"><input type="hidden" name="mensajero" value="' . esc_attr( (string) $uid ) . '"><input type="hidden" name="lado" value="' . esc_attr( $l ) . '">' . wp_nonce_field( 'cvd_palla_carne_revisar', '_wpnonce', true, false ); // phpcs:ignore
			if ( 'verificado' !== $e ) { echo '<button class="button button-primary" name="decision" value="verificado">Verificar</button>'; }
			echo '<input type="text" name="motivo" maxlength="160" placeholder="Motivo (si se rechaza)" style="flex:1;min-width:160px"><button class="button" name="decision" value="rechazado">Rechazar</button></form></div>';
		}
		echo '</div>';
	}
}
