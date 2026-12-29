<?php
/**
 * palla-pantallas-perfil-1712: «Mi vehículo» del mensajero en Pa'llá + aprobación en administración + tarjeta al cliente.
 *  - GET  casa-viva/v1/palla/vehiculo  → estado, tipo, marca/modelo, color, chapa, foto y motivo de rechazo.
 *  - POST casa-viva/v1/palla/vehiculo  → guarda/actualiza datos y foto (multipart «foto» opcional si ya tiene una;
 *                                        JPG/PNG/WebP, máx. 8 MB, lado máx. 1200 px, JPEG sin EXIF). Siempre pasa a «pendiente».
 *  - wp-admin: Casa Viva → Vehículos de mensajeros (con pestaña rápida a Carnés de mensajeros) → Aprobar o Rechazar con motivo.
 *  - Vista al cliente (/seguimiento/): CVD_Palla_Vehiculo::publico( $uid ) devuelve datos SOLO si estado === 'aprobado'.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Vehiculo {
	private const NS      = 'casa-viva/v1';
	public const META     = '_cvd_palla_vehiculo';
	public const DIR      = 'palla-vehiculos';
	public const MAX      = 8 * 1024 * 1024;
	public const LADO_MAX = 1200;
	public const PAGE     = 'cvd-palla-vehiculos';
	public const TIPOS    = array(
		'moto' => 'Moto',
		'bici' => 'Bicicleta',
		'auto' => 'Auto',
	);
	public const ESTADOS  = array(
		'sin_registrar' => 'Sin registrar',
		'pendiente'     => 'Pendiente de revisión',
		'aprobado'      => 'Aprobado',
		'rechazado'     => 'Rechazado',
	);

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_cvd_palla_vehiculo_revisar', array( __CLASS__, 'admin_revisar' ) );
	}

	public static function routes(): void {
		$auth = array( 'CVD_Palla_Api', 'permission' );
		register_rest_route( self::NS, '/palla/vehiculo', array(
			array( 'methods' => 'GET',  'callback' => array( __CLASS__, 'estado' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'guardar' ), 'permission_callback' => $auth ),
		) );
	}

	private static function out( array $d, int $status = 200 ): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá: vehículo del mensajero' );
		$r = new WP_REST_Response( $d, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function fallo( string $code, string $msg, int $status ): WP_REST_Response {
		return self::out( array( 'ok' => false, 'code' => $code, 'message' => $msg ), $status );
	}

	// ------------------------------------------------------------------ reglas puras (probables sin WordPress)

	public static function normalizar_tipo( string $tipo ): string {
		$t = strtolower( trim( $tipo ) );
		if ( in_array( $t, array( 'bici', 'bicicleta', 'bike' ), true ) ) { return 'bici'; }
		if ( in_array( $t, array( 'auto', 'carro', 'coche', 'taxi', 'taxi-basico', 'taxi-confort' ), true ) ) { return 'auto'; }
		if ( in_array( $t, array( 'moto', 'motorina', 'scooter', 'motocicleta' ), true ) ) { return 'moto'; }
		return '';
	}

	public static function limpiar_texto( string $s, int $max ): string {
		$s = preg_replace( '/\s+/u', ' ', trim( wp_strip_all_tags_safe( $s ) ) );
		return mb_substr( (string) $s, 0, $max );
	}

	public static function limpiar_chapa( string $s ): string {
		$s = strtoupper( preg_replace( '/[^A-Z0-9\-\s]/i', '', trim( $s ) ) );
		$s = preg_replace( '/\s+/', ' ', (string) $s );
		return mb_substr( trim( (string) $s ), 0, 20 );
	}

	/** Valida los campos del vehículo. Devuelve '' si todo está bien o el mensaje para el mensajero. */
	public static function validar( string $tipo, string $marca, string $color, string $chapa, bool $tiene_foto ): string {
		if ( ! isset( self::TIPOS[ $tipo ] ) ) { return 'Elige el tipo de vehículo: Moto, Bicicleta o Auto.'; }
		if ( mb_strlen( $marca ) < 2 ) { return 'Escribe la marca y el modelo de tu vehículo.'; }
		if ( mb_strlen( $color ) < 2 ) { return 'Escribe el color de tu vehículo.'; }
		if ( 'bici' !== $tipo && mb_strlen( $chapa ) < 3 ) { return 'Escribe la chapa de tu vehículo.'; }
		if ( ! $tiene_foto ) { return 'Sube una foto real de tu vehículo.'; }
		return '';
	}

	/** Convierte un registro crudo de usermeta en la forma limpia para la app. */
	public static function formatear( $raw, string $fallback_tipo = '' ): array {
		$d = is_array( $raw ) ? $raw : array();
		$estado = (string) ( $d['estado'] ?? 'sin_registrar' );
		if ( ! isset( self::ESTADOS[ $estado ] ) ) { $estado = 'sin_registrar'; }
		$tipo = self::normalizar_tipo( (string) ( $d['tipo'] ?? '' ) );
		if ( '' === $tipo && '' !== $fallback_tipo ) { $tipo = self::normalizar_tipo( $fallback_tipo ); }
		$marca = (string) ( $d['marca'] ?? '' );
		$color = (string) ( $d['color'] ?? '' );
		$chapa = (string) ( $d['chapa'] ?? '' );
		$foto  = (string) ( $d['foto'] ?? '' );
		$resumen = self::TIPOS[ $tipo ] ?? '';
		if ( '' !== $marca ) { $resumen = $marca . ( '' !== $color ? ' · ' . $color : '' ); }
		return array(
			'estado'      => $estado,
			'estadoTexto' => self::ESTADOS[ $estado ],
			'tipo'        => $tipo ?: 'moto',
			'tipoTexto'   => self::TIPOS[ $tipo ] ?? '',
			'marca'       => $marca,
			'color'       => $color,
			'chapa'       => $chapa,
			'foto'        => $foto,
			'motivo'      => 'rechazado' === $estado ? (string) ( $d['motivo'] ?? '' ) : '',
			'subido'      => (int) ( $d['subido'] ?? 0 ),
			'revisado'    => (int) ( $d['revisado'] ?? 0 ),
			'resumen'     => $resumen,
		);
	}

	/** Datos públicos del vehículo para el seguimiento del cliente: SOLO si está aprobado. */
	public static function publico_desde( $raw ): ?array {
		$v = self::formatear( $raw );
		if ( 'aprobado' !== $v['estado'] ) { return null; }
		if ( '' === $v['marca'] && '' === $v['foto'] ) { return null; }
		return array(
			'tipo'      => $v['tipo'],
			'tipoTexto' => $v['tipoTexto'],
			'marca'     => $v['marca'],
			'color'     => $v['color'],
			'chapa'     => $v['chapa'],
			'foto'      => $v['foto'],
		);
	}

	// ------------------------------------------------------------------ lectura / escritura en WordPress

	public static function datos( int $uid ): array {
		$raw = get_user_meta( $uid, self::META, true );
		$fb  = (string) get_user_meta( $uid, '_cvd_vehicle', true );
		return self::formatear( $raw, $fb );
	}

	public static function publico( int $uid ): ?array {
		if ( ! $uid ) { return null; }
		return self::publico_desde( get_user_meta( $uid, self::META, true ) );
	}

	public static function estado( WP_REST_Request $request ): WP_REST_Response {
		$me = CVD_Palla::request_user( $request );
		return self::out( array( 'ok' => true ) + self::datos( (int) $me->ID ) );
	}

	// ------------------------------------------------------------------ foto segura (sin EXIF, JPEG <= 1200 px)

	private static function carpeta(): array {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
		if ( ! is_file( $dir . 'index.html' ) ) { @file_put_contents( $dir . 'index.html', '' ); } // phpcs:ignore
		return array( $dir, trailingslashit( $up['baseurl'] ) . self::DIR . '/' );
	}

	/** Valida y reescribe en JPEG limpio (máx. 1200 px de lado, sin EXIF). Devuelve nombre de archivo o WP_Error. */
	public static function procesar_foto( string $tmp, int $size, string $dir, string $stem ) {
		if ( '' === $tmp || ! is_file( $tmp ) ) { return new WP_Error( 'subida', 'No llegó la foto. Inténtalo otra vez.' ); }
		if ( $size > self::MAX || filesize( $tmp ) > self::MAX ) { return new WP_Error( 'grande', 'La foto pesa más de 8 MB.' ); }
		$info = @getimagesize( $tmp ); // phpcs:ignore
		$mime = (string) ( $info['mime'] ?? '' );
		if ( function_exists( 'finfo_open' ) ) {
			$fi = finfo_open( FILEINFO_MIME_TYPE );
			$fm = $fi ? (string) finfo_file( $fi, $tmp ) : '';
			if ( $fi ) { finfo_close( $fi ); }
			if ( '' !== $fm ) { $mime = $fm; }
		}
		if ( ! $info || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) { return new WP_Error( 'tipo', 'Solo fotos JPG, PNG o WebP.' ); }
		if ( (int) $info[0] * (int) $info[1] > 60000000 || (int) $info[0] < 100 || (int) $info[1] < 100 ) { return new WP_Error( 'tipo', 'Esa foto no sirve. Prueba con otra más clara.' ); }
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
		$w = imagesx( $src ); $h = imagesy( $src );
		$scale = min( 1.0, self::LADO_MAX / max( $w, $h ) );
		$nw = max( 1, (int) round( $w * $scale ) );
		$nh = max( 1, (int) round( $h * $scale ) );
		$dst = imagecreatetruecolor( $nw, $nh );
		imagefilledrectangle( $dst, 0, 0, $nw, $nh, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopyresampled( $dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h );
		imagedestroy( $src );
		$name = $stem . '.jpg';
		$ok = imagejpeg( $dst, $dir . $name, 84 );
		imagedestroy( $dst );
		return $ok ? $name : new WP_Error( 'servidor', 'No se pudo guardar la foto.' );
	}

	private static function borrar_archivo( array $raw ): void {
		if ( ! empty( $raw['file'] ) ) {
			list( $dir ) = self::carpeta();
			$p = $dir . basename( (string) $raw['file'] );
			if ( is_file( $p ) ) { wp_delete_file( $p ); }
		}
	}

	public static function guardar( WP_REST_Request $request ): WP_REST_Response {
		$me  = CVD_Palla::request_user( $request );
		$uid = (int) $me->ID;
		$prev = get_user_meta( $uid, self::META, true );
		if ( ! is_array( $prev ) ) { $prev = array(); }

		$tipo  = self::normalizar_tipo( (string) $request->get_param( 'tipo' ) );
		$marca = self::limpiar_texto( (string) $request->get_param( 'marca' ), 60 );
		$color = self::limpiar_texto( (string) $request->get_param( 'color' ), 32 );
		$chapa = self::limpiar_chapa( (string) $request->get_param( 'chapa' ) );

		$files = $request->get_file_params();
		$f = $files['foto'] ?? null;
		$nueva_foto = is_array( $f ) && isset( $f['tmp_name'] ) && '' !== (string) $f['tmp_name'];
		if ( is_array( $f ) && ! empty( $f['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $f['error'] ) {
			$g = in_array( (int) $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
			return self::fallo( $g ? 'grande' : 'subida', $g ? 'La foto pesa más de 8 MB.' : 'No llegó la foto. Inténtalo otra vez.', $g ? 413 : 400 );
		}

		$tiene_foto = $nueva_foto || ! empty( $prev['foto'] );
		$err = self::validar( $tipo, $marca, $color, $chapa, $tiene_foto );
		if ( '' !== $err ) { return self::fallo( 'datos', $err, 422 ); }

		$foto_url  = (string) ( $prev['foto'] ?? '' );
		$foto_file = (string) ( $prev['file'] ?? '' );

		if ( $nueva_foto ) {
			$tmp = (string) $f['tmp_name'];
			if ( ! is_uploaded_file( $tmp ) ) { return self::fallo( 'subida', 'No llegó la foto.', 400 ); }
			list( $dir, $url ) = self::carpeta();
			$res = self::procesar_foto( $tmp, (int) ( $f['size'] ?? 0 ), $dir, $uid . '-' . bin2hex( random_bytes( 10 ) ) );
			if ( is_wp_error( $res ) ) {
				return self::fallo( $res->get_error_code(), $res->get_error_message(), 'grande' === $res->get_error_code() ? 413 : 422 );
			}
			self::borrar_archivo( $prev );
			$foto_file = $res;
			$foto_url  = $url . $res;
		}

		$nuevo = array(
			'tipo'     => $tipo,
			'marca'    => $marca,
			'color'    => $color,
			'chapa'    => $chapa,
			'foto'     => $foto_url,
			'file'     => $foto_file,
			'estado'   => 'pendiente',
			'motivo'   => '',
			'subido'   => time(),
			'revisado' => 0,
			'por'      => 0,
		);
		update_user_meta( $uid, self::META, $nuevo );
		delete_transient( 'cvd_palla_perfil_m_' . $uid );
		return self::out( array( 'ok' => true, 'message' => 'Vehículo enviado a revisión.' ) + self::formatear( $nuevo ) );
	}

	// ------------------------------------------------------------------ wp-admin: Casa Viva → Vehículos de mensajeros

	private static function can(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	public static function admin_menu(): void {
		$n = 0;
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'meta_key' => self::META, 'fields' => 'ID' ) ) as $id ) { // phpcs:ignore
			$v = self::datos( (int) $id );
			if ( 'pendiente' === $v['estado'] ) { $n++; }
		}
		add_submenu_page(
			'cvd-gestoras',
			'Vehículos de mensajeros',
			'Vehículos de mensajeros' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'admin_page' )
		);
	}

	private static function back( string $flag ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'vehiculo' => $flag ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function admin_revisar(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_palla_vehiculo_revisar' );
		$uid = absint( $_POST['mensajero'] ?? 0 );
		$dec = sanitize_key( (string) ( $_POST['decision'] ?? '' ) );
		$mot = mb_substr( sanitize_text_field( (string) ( $_POST['motivo'] ?? '' ) ), 0, 160 );
		$u   = $uid ? get_userdata( $uid ) : null;
		if ( ! $u || ! in_array( 'cvd_messenger', (array) $u->roles, true ) || ! in_array( $dec, array( 'aprobado', 'rechazado' ), true ) ) {
			self::back( 'error' );
		}
		$raw = get_user_meta( $uid, self::META, true );
		if ( ! is_array( $raw ) || empty( $raw['marca'] ) ) { self::back( 'error' ); }

		$raw['estado']   = $dec;
		$raw['motivo']   = 'rechazado' === $dec ? $mot : '';
		$raw['revisado'] = time();
		$raw['por']      = get_current_user_id();
		update_user_meta( $uid, self::META, $raw );
		if ( class_exists( 'CVD_Palla_Avisos' ) ) { CVD_Palla_Avisos::notificar_vehiculo( $uid, 'aprobado' === $dec, $mot ); } // palla-avisos-1712

		// Al aprobar, sincroniza el tipo de vehículo en _cvd_vehicle para los iconos del mapa y la app.
		if ( 'aprobado' === $dec ) {
			$map = array( 'moto' => 'moto', 'bici' => 'bici', 'auto' => 'auto' );
			if ( isset( $map[ $raw['tipo'] ] ) ) {
				update_user_meta( $uid, '_cvd_vehicle', $map[ $raw['tipo'] ] );
			}
		}
		delete_transient( 'cvd_palla_perfil_m_' . $uid );
		self::back( $dec );
	}

	public static function admin_page(): void {
		if ( ! self::can() ) { wp_die( 'No tienes permiso.', 403 ); }
		$flag = sanitize_key( (string) ( $_GET['vehiculo'] ?? '' ) ); // phpcs:ignore
		$msgs = array(
			'aprobado'  => 'Vehículo aprobado. Ya aparece al cliente en el seguimiento de sus carreras.',
			'rechazado' => 'Vehículo rechazado. El mensajero verá el motivo y podrá actualizarlo.',
			'error'     => 'No se guardó: revisa el mensajero seleccionado.',
		);
		echo '<div class="wrap"><h1>Vehículos de mensajeros</h1>';
		echo '<h2 class="nav-tab-wrapper" style="margin-bottom:16px">';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '" class="nav-tab nav-tab-active">Vehículos</a>';
		if ( class_exists( 'CVD_Palla_Carne' ) && CVD_Palla_Carne::on() ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=cvd-palla-carnes' ) ) . '" class="nav-tab">Carnés de identidad</a>';
		}
		echo '</h2>';
		if ( isset( $msgs[ $flag ] ) ) {
			echo '<div class="notice notice-' . ( 'error' === $flag ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $msgs[ $flag ] ) . '</p></div>';
		}
		echo '<p>Cuando apruebas un vehículo, su foto, marca/modelo, color y chapa se muestran automáticamente al cliente en el seguimiento en vivo de la carrera.</p>';

		$rows = array();
		foreach ( get_users( array( 'role' => 'cvd_messenger', 'orderby' => 'display_name' ) ) as $m ) {
			$rows[] = array( 'u' => $m, 'v' => self::datos( (int) $m->ID ) );
		}
		$orden = array( 'pendiente' => 0, 'rechazado' => 1, 'aprobado' => 2, 'sin_registrar' => 3 );
		usort( $rows, static fn( $a, $b ) => ( $orden[ $a['v']['estado'] ] ?? 9 ) <=> ( $orden[ $b['v']['estado'] ] ?? 9 ) );

		echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>Mensajero</th><th>Foto</th><th>Vehículo</th><th>Chapa</th><th>Estado</th><th>Acción</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$u = $r['u']; $v = $r['v']; $e = $v['estado'];
			$col = array( 'pendiente' => '#b26b00', 'aprobado' => '#1e6f3d', 'rechazado' => '#b32d2e', 'sin_registrar' => '#666' )[ $e ] ?? '#666';
			echo '<tr>';
			echo '<td><strong>' . esc_html( $u->display_name ) . '</strong></td>';
			echo '<td>';
			if ( '' !== $v['foto'] ) {
				echo '<a href="' . esc_url( $v['foto'] ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $v['foto'] ) . '" alt="" style="width:96px;height:64px;object-fit:cover;border-radius:8px;border:1px solid #ddd"></a>';
			} else {
				echo '<span style="color:#888">Sin foto</span>';
			}
			echo '</td>';
			echo '<td>';
			if ( 'sin_registrar' === $e ) {
				echo '<span style="color:#888">—</span>';
			} else {
				echo '<strong>' . esc_html( $v['tipoTexto'] ) . '</strong><br>' . esc_html( $v['marca'] ) . ( '' !== $v['color'] ? ' · ' . esc_html( $v['color'] ) : '' );
			}
			echo '</td>';
			echo '<td>' . ( '' !== $v['chapa'] ? '<code>' . esc_html( $v['chapa'] ) . '</code>' : '—' ) . '</td>';
			echo '<td><strong style="color:' . esc_attr( $col ) . '">' . esc_html( $v['estadoTexto'] ) . '</strong>';
			if ( $v['subido'] ) { echo '<br><small>Enviado: ' . esc_html( wp_date( 'd/m/Y H:i', $v['subido'] ) ) . '</small>'; }
			if ( 'rechazado' === $e && '' !== $v['motivo'] ) { echo '<br><small style="color:#b32d2e">Motivo: ' . esc_html( $v['motivo'] ) . '</small>'; }
			echo '</td>';
			echo '<td>';
			if ( 'sin_registrar' !== $e ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">';
				echo '<input type="hidden" name="action" value="cvd_palla_vehiculo_revisar">';
				echo '<input type="hidden" name="mensajero" value="' . esc_attr( (string) $u->ID ) . '">';
				echo wp_nonce_field( 'cvd_palla_vehiculo_revisar', '_wpnonce', true, false ); // phpcs:ignore
				if ( 'aprobado' !== $e ) {
					echo '<button class="button button-primary" name="decision" value="aprobado">Aprobar</button>';
				}
				echo '<input type="text" name="motivo" maxlength="160" placeholder="Motivo (si se rechaza)" style="min-width:170px">';
				echo '<button class="button" name="decision" value="rechazado">Rechazar</button>';
				echo '</form>';
			} else {
				echo '—';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
}

if ( ! function_exists( 'wp_strip_all_tags_safe' ) ) {
	function wp_strip_all_tags_safe( string $s ): string {
		return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $s ) : strip_tags( $s );
	}
}
