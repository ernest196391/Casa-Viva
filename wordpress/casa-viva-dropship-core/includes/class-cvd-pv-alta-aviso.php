<?php
/**
 * 3.14.181 (Ernesto 3-dic, noche): los choferes nuevos los aprueba Ernesto con UN toque.
 * - Al mandar el alta (y si el bot la deja «para que decidas tú») le llega un WhatsApp (cola del bot, la misma de los
 *   avisos de pagos) con un enlace firmado: /palla/admin/aprobar/?u=…&e=…&s=…  (vale 7 días, no hace falta entrar).
 * - La página enseña nombre, vehículo y lo que vio el bot, y dos botones: «✅ Aprobar» y «↩ Pedir que corrija».
 *   Abrir el enlace NO cambia nada (WhatsApp abre los enlaces para la vista previa): solo el botón (POST).
 * - cvd_pv_alta_manual = si (por defecto): aunque el bot diga «aprobado», queda «revision» hasta el toque de Ernesto.
 * - Teléfonos: opción cvd_pv_alta_admin_phones; si no hay, los de pagos (cvd_payout_admin_phones).
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Pv_Alta_Aviso {
	public const MANUAL = 'cvd_pv_alta_manual';
	public const PHONES = 'cvd_pv_alta_admin_phones';
	private const NONCE_KEY = '|cvd-pv-alta-aprobar';

	public static function register(): void {
		add_action( 'parse_request', array( __CLASS__, 'ruta' ), 0 );
	}

	public static function manual(): bool { return 'no' !== get_option( self::MANUAL, 'si' ); }

	/** @return string[] 53XXXXXXXX */
	public static function phones(): array {
		$p = CVD_Payout_Avisos::phones( self::PHONES, array() );
		return $p ?: CVD_Payout_Avisos::phones( 'cvd_payout_admin_phones', array( '5356885368' ) );
	}

	private static function firma( int $uid, int $exp ): string {
		return substr( hash_hmac( 'sha256', 'aprobar|' . $uid . '|' . $exp, wp_salt( 'auth' ) . self::NONCE_KEY ), 0, 32 );
	}

	public static function url( int $uid, ?int $now = null ): string {
		$exp = ( $now ?? time() ) + 7 * DAY_IN_SECONDS;
		return add_query_arg( array( 'u' => $uid, 'e' => $exp, 's' => self::firma( $uid, $exp ) ), home_url( '/palla/admin/aprobar/' ) );
	}

	public static function valida( int $uid, int $exp, string $s, ?int $now = null ): bool {
		return $uid > 0 && $exp >= ( $now ?? time() ) && hash_equals( self::firma( $uid, $exp ), $s );
	}

	private static function tipo_txt( object $ch ): string {
		$t = (string) $ch->tipo;
		return isset( CVD_Triciclub_Alta::TIPOS[ $t ]['nombre'] ) ? (string) CVD_Triciclub_Alta::TIPOS[ $t ]['nombre'] : ( '' !== $t ? $t : 'sin tipo' );
	}

	/** WhatsApp a Ernesto. $por = 'alta' (lo acaba de mandar) | 'duda' (el bot no lo tiene claro). Una vez por envío. */
	public static function avisar( int $uid, string $por = 'alta' ): int {
		$ch = CVD_Triciclub::chofer_de( $uid );
		$u = get_userdata( $uid );
		if ( ! $ch || ! $u || 'aprobado' === $ch->estado || 'suspendido' === $ch->estado ) { return 0; }
		$tel = (string) get_user_meta( $uid, 'cvd_tc_telefono', true );
		$test = '1' === (string) get_user_meta( $uid, '_cvd_test_account', true );
		$body = ( 'duda' === $por ? "👀 Pa'llá: el bot no lo tiene claro, decide tú.\n" : "🆕 Pa'llá: chofer nuevo para aprobar.\n" )
			. $u->display_name . ' · ' . self::tipo_txt( $ch ) . ( '' !== $tel ? ' · +' . $tel : '' ) . "\n"
			. ( '' !== (string) $ch->motivo ? 'Nota del bot: ' . $ch->motivo . "\n" : '' )
			. 'Aprobar con un toque: ' . self::url( $uid );
		$n = 0;
		foreach ( self::phones() as $phone ) {
			if ( CVD_Payout_Avisos::queue( 900000000 + $uid, 'pv_alta_' . $por . '_' . substr( md5( (string) $ch->enviado_at ), 0, 8 ), 'admin', $phone, 'Ernesto', $body, $test ) ) { $n++; }
		}
		return $n;
	}

	/** Aprobar (desde el enlace o el panel). */
	public static function aprobar( int $uid ): bool {
		$ch = CVD_Triciclub::chofer_de( $uid );
		if ( ! $ch || 'suspendido' === $ch->estado ) { return false; }
		CVD_Triciclub_Alta::aprobar_ya( $uid );
		return 'aprobado' === CVD_Triciclub::chofer_de( $uid )->estado;
	}

	public static function corregir( int $uid, string $motivo ): bool {
		global $wpdb;
		$motivo = mb_substr( trim( sanitize_text_field( $motivo ) ), 0, 200 );
		if ( '' === $motivo || ! CVD_Triciclub::chofer_de( $uid ) ) { return false; }
		return false !== $wpdb->update( CVD_Triciclub_Db::t( 'choferes' ), array( 'estado' => 'pendiente', 'motivo' => $motivo, 'updated_at' => CVD_Triciclub_Db::now() ), array( 'user_id' => $uid ) );
	}

	public static function ruta(): void {
		$path = rtrim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
		if ( '/palla/admin/aprobar' !== $path ) { return; }
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		do_action( 'litespeed_control_set_nocache', 'Pa\'llá aprobar chofer' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$src = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? $_POST : $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- la firma HMAC hace de nonce.
		$uid = absint( $src['u'] ?? 0 );
		$exp = absint( $src['e'] ?? 0 );
		$s = sanitize_text_field( wp_unslash( (string) ( $src['s'] ?? '' ) ) );
		$admin = current_user_can( 'manage_options' );
		if ( ! $admin && ! self::valida( $uid, $exp, $s ) ) { status_header( 403 ); echo self::pagina( '<p>Este enlace ya no vale. Abre el panel de choferes.</p>' ); exit; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$hecho = '';
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$acc = sanitize_key( (string) ( $_POST['acc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( 'aprobar' === $acc ) { $hecho = self::aprobar( $uid ) ? '✅ Aprobado. Ya le sale «Conectarme».' : 'No se pudo aprobar (¿está parado?).'; }
			if ( 'corregir' === $acc ) { $hecho = self::corregir( $uid, wp_unslash( (string) ( $_POST['motivo'] ?? '' ) ) ) ? '↩ Le pedimos que corrija. Lo verá en su app.' : 'Escribe qué tiene que corregir.'; } // phpcs:ignore WordPress.Security.NonceVerification
		}
		echo self::pagina( self::ficha( $uid, $exp, $s, $hecho ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado con esc_*.
		exit;
	}

	private static function ficha( int $uid, int $exp, string $s, string $hecho ): string {
		$ch = CVD_Triciclub::chofer_de( $uid );
		$u = get_userdata( $uid );
		if ( ! $ch || ! $u ) { return '<p>Ese chofer no existe.</p>'; }
		$v = json_decode( (string) $ch->verif, true ) ?: array();
		$est = array( 'aprobado' => '✅ Aprobado', 'pendiente' => 'Rellenando sus datos', 'verificando' => '⏳ El bot lo está mirando', 'revision' => '👀 Esperando tu toque', 'suspendido' => '⛔ Parado' )[ $ch->estado ] ?? $ch->estado;
		$h = ( '' !== $hecho ? '<p class="ok">' . esc_html( $hecho ) . '</p>' : '' )
			. '<div class="c"><h1>' . esc_html( $u->display_name ) . '</h1><p>' . esc_html( self::tipo_txt( $ch ) ) . ' · +' . esc_html( (string) get_user_meta( $uid, 'cvd_tc_telefono', true ) ) . '</p><p><b>' . esc_html( $est ) . '</b>'
			. ( '' !== (string) $ch->motivo ? '<br><small>Nota: ' . esc_html( $ch->motivo ) . '</small>' : '' ) . '</p>';
		foreach ( (array) ( $v['checks'] ?? array() ) as $c ) { $h .= '<p class="k">' . ( ! empty( $c['ok'] ) ? '✓ ' : '✗ ' ) . esc_html( (string) ( $c['que'] ?? '' ) ) . ( ! empty( $c['nota'] ) ? ' — ' . esc_html( (string) $c['nota'] ) : '' ) . '</p>'; }
		$h .= '</div>';
		if ( 'aprobado' !== $ch->estado && 'suspendido' !== $ch->estado ) {
			$f = '<input type="hidden" name="u" value="' . (int) $uid . '"><input type="hidden" name="e" value="' . (int) $exp . '"><input type="hidden" name="s" value="' . esc_attr( $s ) . '">';
			$h .= '<form method="post">' . $f . '<input type="hidden" name="acc" value="aprobar"><button class="si">✅ Aprobar</button></form>'
				. '<form method="post" class="c">' . $f . '<input type="hidden" name="acc" value="corregir"><input name="motivo" maxlength="200" placeholder="Qué tiene que corregir (lo verá él)" required><button class="no">↩ Pedir que corrija</button></form>';
		}
		return $h;
	}

	private static function pagina( string $body ): string {
		return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pa\'llá · aprobar chofer</title><style>'
			. 'body{margin:0;background:#0e0e10;color:#f4f4f5;font:16px/1.45 system-ui,sans-serif}main{max-width:480px;margin:0 auto;padding:20px}h1{font-size:22px;margin:0 0 4px}.c{background:#1a1a1e;border-radius:16px;padding:16px;margin:12px 0}'
			. '.k{margin:4px 0;color:#c4c4c8;font-size:14px}button{width:100%;min-height:56px;border:0;border-radius:14px;font:700 18px system-ui;margin-top:10px}.si{background:#ffc21a;color:#111}.no{background:#2a2a30;color:#fff}'
			. 'input[name=motivo]{width:100%;box-sizing:border-box;min-height:48px;border-radius:12px;border:1px solid #3a3a40;background:#111;color:#fff;padding:0 12px;font:inherit}.ok{background:#173d24;padding:12px 14px;border-radius:12px}small{color:#a1a1aa}</style></head><body><main>'
			. '<p style="color:#ffc21a;font-weight:800;letter-spacing:.02em">Pa\'llá · chofer nuevo</p>' . $body . '</main></body></html>';
	}
}
