<?php

defined( 'ABSPATH' ) || exit;

/**
 * Módulo genérico de encuestas con identidad (Casa Viva, 9-dic-2026, pedido de Ernesto: los mensajeros ponen las reglas de Pa'llá).
 *
 * Una encuesta = un «slug» + una definición (ver CVD_Survey_Mensajeros_Def): título, textos, lista de personas que pueden
 * contestar (roster) y secciones con preguntas (single | multi | text). Otro comercio añade la suya con el filtro
 * `cvd_survey_definitions` sin tocar este archivo.
 *
 * - Página pública: casaviva.company/<ruta>/ (ruta configurable; por defecto la de la definición, p. ej. encuesta-mensajeros).
 * - UNA respuesta por persona: la fila se identifica por (encuesta, id de usuario, prueba) con índice ÚNICO; volver a enviar
 *   la ACTUALIZA (editable mientras la encuesta esté abierta). Nunca hay dos filas de la misma persona.
 * - Quién es: enlace personal (?k=…, firmado con HMAC) o nombre de la lista + últimas 4 cifras de SU móvil (se compara en el
 *   servidor; la página nunca muestra ni envía teléfonos). Tras entrar, el servidor da un token firmado de 14 días.
 * - Seguridad: sin cookies ni sesión de WordPress (credentials omit), token HMAC (equivale al nonce de una página pública
 *   anónima), campo trampa, límites por IP (hash con sal del día; no se guarda la IP) y bloqueo tras 5 fallos por persona.
 * - Resultados: wp-admin → Casa Viva → «Encuesta mensajeros» (solo manage_options): avance (contestaron / total aprobados),
 *   quién falta, conteo y % por pregunta, textos sin nombre, CSV sin nombres. Abrir/cerrar, excluir gente y cambiar la ruta.
 * - Modo anónimo (definición con 'anonymous' => true; el de mensajeros desde el 9-dic, pedido de Ernesto t97u): cualquiera abre el
 *   enlace y contesta, sin lista de nombres, sin cifras, sin enlaces personales. Cada envío es una fila NUEVA (respondent_id 0). El navegador
 *   guarda una clave al azar (solo su hash va a la base) para poder «cambiar mi respuesta» o «enviar otra». Antispam: campo trampa + límite
 *   holgado por IP (la operadora cubana comparte IP entre mucha gente: nunca 1 por IP).
 * - Nace CERRADA. Con ?prueba=<clave> se puede contestar aunque esté cerrada: la fila queda prueba=1 y no cuenta.
 */
final class CVD_Survey {
	private const OPT_DB = 'cvd_survey_db';
	private const DB_VERSION = '2';
	public const TOKEN_DAYS = 14;
	/** Envíos por IP y hora en modo anónimo. Holgado a propósito: ETECSA comparte IP entre muchísima gente. */
	public const ANON_POR_HORA = 60;
	public const MAX_TEXT = 600;
	public const MAX_OTRA = 120;
	private const FALLOS_MAX = 5;

	/** @var array<string,array>|null */
	private static $defs = null;

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 6 );
		add_action( 'parse_request', array( __CLASS__, 'route' ), 0 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 23 );
		add_action( 'admin_post_cvd_survey_admin', array( __CLASS__, 'admin_action' ) );
		add_action( 'admin_post_cvd_survey_csv', array( __CLASS__, 'csv' ) );
	}

	public static function table(): string { global $wpdb; return $wpdb->prefix . 'cvd_survey_resp'; }

	public static function maybe_install(): void {
		if ( get_option( self::OPT_DB ) === self::DB_VERSION ) { return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		// v1 → v2: el índice único (encuesta, persona, prueba) bloqueaba las filas anónimas (persona 0). Pasa a incluir edit_key.
		$old = $wpdb->get_var( "SHOW INDEX FROM " . self::table() . " WHERE Key_name = 'uniq_resp'" ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $old ) { $wpdb->query( 'ALTER TABLE ' . self::table() . ' DROP INDEX uniq_resp' ); } // phpcs:ignore WordPress.DB.PreparedSQL
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			survey varchar(40) NOT NULL,
			respondent_id bigint(20) unsigned NOT NULL,
			edit_key varchar(64) NOT NULL DEFAULT '',
			prueba tinyint(1) NOT NULL DEFAULT 0,
			version varchar(16) NOT NULL DEFAULT '',
			answers longtext NULL,
			edits int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_resp2 (survey,respondent_id,prueba,edit_key),
			KEY survey (survey)
		) {$wpdb->get_charset_collate()};" );
		update_option( self::OPT_DB, self::DB_VERSION, false );
	}

	/* ================================================================ definiciones y ajustes */

	/** @return array<string,array> slug => definición */
	public static function definitions(): array {
		if ( null === self::$defs ) {
			$d = apply_filters( 'cvd_survey_definitions', array() );
			self::$defs = is_array( $d ) ? $d : array();
		}
		return self::$defs;
	}

	public static function def( string $slug ): ?array { return self::definitions()[ $slug ] ?? null; }

	private static function opt( string $slug, string $k ): string { return 'cvd_survey_' . $slug . '_' . $k; }

	public static function is_open( string $slug ): bool { return 'abierta' === get_option( self::opt( $slug, 'estado' ), 'cerrada' ); }

	public static function path( string $slug ): string {
		$def = self::def( $slug );
		$p = sanitize_title( (string) get_option( self::opt( $slug, 'ruta' ), '' ) );
		return '' !== $p ? $p : sanitize_title( (string) ( $def['path'] ?? $slug ) );
	}

	public static function url( string $slug, array $args = array() ): string {
		$u = home_url( '/' . self::path( $slug ) . '/' );
		return $args ? add_query_arg( $args, $u ) : $u;
	}

	public static function test_key( string $slug ): string {
		$k = (string) get_option( self::opt( $slug, 'clave_prueba' ), '' );
		if ( '' === $k ) {
			$k = strtolower( wp_generate_password( 16, false, false ) );
			update_option( self::opt( $slug, 'clave_prueba' ), $k, false );
		}
		return $k;
	}

	/**
	 * Gente que puede contestar: roster de la definición menos los excluidos.
	 * @return array<int,array{name:string,tel_ok:bool,excl:bool}> id => datos (en orden alfabético)
	 */
	public static function roster( string $slug, bool $with_excluded = false ): array {
		$def = self::def( $slug );
		if ( ! $def || ! is_callable( $def['roster'] ?? null ) ) { return array(); }
		$all = (array) call_user_func( $def['roster'] );
		$saved = get_option( self::opt( $slug, 'excluidos' ), null );
		$out = array();
		foreach ( $all as $id => $p ) {
			$id = (int) $id;
			$excl = is_array( $saved ) ? in_array( $id, array_map( 'intval', $saved ), true ) : ! empty( $p['excl_default'] );
			if ( $excl && ! $with_excluded ) { continue; }
			$out[ $id ] = array( 'name' => (string) $p['name'], 'tel_ok' => ! empty( $p['tel_ok'] ), 'excl' => $excl );
		}
		uasort( $out, static fn( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] ) );
		return $out;
	}

	/** Nombres para mostrar: si dos personas se llaman igual, la segunda lleva « (2)». */
	public static function display_names( array $roster ): array {
		$seen = array();
		$out = array();
		foreach ( $roster as $id => $p ) {
			$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $p['name'] ) : strtolower( $p['name'] );
			$seen[ $k ] = ( $seen[ $k ] ?? 0 ) + 1;
			$out[ $id ] = $p['name'] . ( $seen[ $k ] > 1 ? ' (' . $seen[ $k ] . ')' : '' );
		}
		return $out;
	}

	/* ================================================================ firmas (token y enlace personal) */

	private static function sig( string $msg ): string { return hash_hmac( 'sha256', $msg, wp_salt( 'auth' ) . '|cvd-survey' ); }

	public static function link_key( string $slug, int $uid ): string { return $uid . '-' . substr( self::sig( 'k|' . $slug . '|' . $uid ), 0, 20 ); }

	/** @return int id de usuario si la clave del enlace personal es buena, 0 si no */
	public static function check_link_key( string $slug, string $k ): int {
		if ( ! preg_match( '/^(\d{1,10})-([a-f0-9]{20})$/', $k, $m ) ) { return 0; }
		return hash_equals( self::link_key( $slug, (int) $m[1] ), $k ) ? (int) $m[1] : 0;
	}

	public static function make_token( string $slug, int $uid, ?int $now = null ): string {
		$exp = ( $now ?? time() ) + self::TOKEN_DAYS * 86400;
		return $uid . '.' . $exp . '.' . substr( self::sig( 't|' . $slug . '|' . $uid . '|' . $exp ), 0, 32 );
	}

	/** @return int id de usuario si el token es bueno y no ha vencido, 0 si no */
	public static function check_token( string $slug, string $t, ?int $now = null ): int {
		if ( ! preg_match( '/^(\d{1,10})\.(\d{9,11})\.([a-f0-9]{32})$/', $t, $m ) ) { return 0; }
		if ( (int) $m[2] < ( $now ?? time() ) ) { return 0; }
		return hash_equals( substr( self::sig( 't|' . $slug . '|' . $m[1] . '|' . $m[2] ), 0, 32 ), $m[3] ) ? (int) $m[1] : 0;
	}

	/* ================================================================ límites */

	private static function client_ip(): string {
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$fwd = (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' );
		if ( '' !== $fwd ) { $ip = trim( explode( ',', $fwd )[0] ) . '|' . $ip; }
		return $ip;
	}

	/** Cuenta una acción por IP (hash con sal del día, no se guarda la IP). Muchos móviles comparten IP de la operadora: el límite es holgado. */
	public static function ip_ok( string $bucket, int $max, int $ttl = 600 ): bool {
		$ip = self::client_ip();
		if ( '' === $ip ) { return true; }
		$day = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$key = 'cvd_sv_' . substr( hash_hmac( 'sha256', $ip . '|' . $bucket, wp_salt( 'nonce' ) . '|survey|' . $day ), 0, 24 ) . '_' . (int) floor( time() / $ttl );
		$n = (int) get_transient( $key );
		if ( $n >= $max ) { return false; }
		set_transient( $key, $n + 1, $ttl * 2 );
		return true;
	}

	private static function fail_key( string $slug, int $uid ): string { return 'cvd_sv_f_' . $slug . '_' . $uid; }
	private static function locked( string $slug, int $uid ): bool { return (int) get_transient( self::fail_key( $slug, $uid ) ) >= self::FALLOS_MAX; }
	private static function add_fail( string $slug, int $uid ): void { set_transient( self::fail_key( $slug, $uid ), (int) get_transient( self::fail_key( $slug, $uid ) ) + 1, 15 * MINUTE_IN_SECONDS ); }

	/* ================================================================ limpieza y estadísticas (sin WordPress) */

	public static function clean_text( $v, int $max ): string {
		if ( ! is_string( $v ) ) { return ''; }
		$v = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v );
		$v = trim( preg_replace( '/\s+/u', ' ', strip_tags( (string) $v ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/** @return array<string,array> id de pregunta => pregunta (con 'section' y 'section_title') */
	public static function questions( array $def ): array {
		$out = array();
		foreach ( (array) ( $def['sections'] ?? array() ) as $s ) {
			foreach ( (array) ( $s['questions'] ?? array() ) as $q ) { $q['section'] = $s['id']; $q['section_title'] = $s['title']; $out[ $q['id'] ] = $q; }
		}
		return $out;
	}

	/** Deja solo respuestas válidas (opciones que existen, máximo permitido, textos cortos). Devuelve [respuestas, ids de obligatorias que faltan]. */
	public static function sanitize( array $def, array $r ): array {
		$ans = array();
		$missing = array();
		foreach ( self::questions( $def ) as $id => $q ) {
			$raw = $r[ $id ] ?? null;
			$keys = array_map( static fn( $o ) => (string) $o['key'], $q['options'] ?? array() );
			$val = null;
			if ( 'single' === $q['type'] ) {
				if ( is_string( $raw ) && in_array( $raw, $keys, true ) ) { $val = $raw; }
			} elseif ( 'multi' === $q['type'] ) {
				if ( is_array( $raw ) ) {
					$pick = array();
					foreach ( $raw as $x ) { if ( is_string( $x ) && in_array( $x, $keys, true ) && ! in_array( $x, $pick, true ) ) { $pick[] = $x; } }
					if ( ! empty( $q['max'] ) ) { $pick = array_slice( $pick, 0, (int) $q['max'] ); }
					if ( $pick ) { $val = $pick; }
				}
			} elseif ( 'text' === $q['type'] ) {
				$t = self::clean_text( $raw, self::MAX_TEXT );
				if ( '' !== $t ) { $val = $t; }
			}
			if ( null === $val ) {
				if ( ! empty( $q['required'] ) ) { $missing[] = $id; }
				continue;
			}
			$ans[ $id ] = $val;
			foreach ( $q['options'] ?? array() as $o ) { // «Otra: escribe cuál»
				if ( empty( $o['text'] ) ) { continue; }
				$chosen = is_array( $val ) ? in_array( (string) $o['key'], $val, true ) : $val === (string) $o['key'];
				$t = $chosen ? self::clean_text( $r[ $id . '_txt' ] ?? '', self::MAX_OTRA ) : '';
				if ( '' !== $t ) { $ans[ $id . '_txt' ] = $t; }
			}
		}
		return array( $ans, $missing );
	}

	/**
	 * Estadísticas por pregunta. $rows: lista de arrays de respuestas (una por persona).
	 * @return array<string,array>
	 */
	public static function stats( array $def, array $rows ): array {
		$out = array();
		foreach ( self::questions( $def ) as $id => $q ) {
			$n = 0;
			$count = array();
			foreach ( $q['options'] ?? array() as $o ) { $count[ (string) $o['key'] ] = 0; }
			$texts = array();
			$otras = array();
			foreach ( $rows as $a ) {
				if ( ! isset( $a[ $id ] ) ) { continue; }
				$n++;
				if ( 'text' === $q['type'] ) { $texts[] = (string) $a[ $id ]; continue; }
				foreach ( (array) $a[ $id ] as $k ) { if ( isset( $count[ $k ] ) ) { $count[ $k ]++; } }
				if ( isset( $a[ $id . '_txt' ] ) ) { $otras[] = (string) $a[ $id . '_txt' ]; }
			}
			$st = array( 'id' => $id, 'label' => $q['label'], 'type' => $q['type'], 'section' => $q['section'], 'section_title' => $q['section_title'], 'n' => $n );
			if ( 'text' === $q['type'] ) {
				usort( $texts, 'strcasecmp' ); // alfabético: no revela el orden de llegada
				$st['textos'] = $texts;
			} else {
				$st['opciones'] = array();
				foreach ( $q['options'] as $o ) {
					$c = $count[ (string) $o['key'] ];
					$st['opciones'][] = array( 'key' => (string) $o['key'], 'label' => $o['label'], 'count' => $c, 'pct' => $n > 0 ? round( 100 * $c / $n, 1 ) : 0.0 );
				}
				usort( $otras, 'strcasecmp' );
				$st['otras'] = $otras;
			}
			$out[ $id ] = $st;
		}
		return $out;
	}

	public static function answer_label( array $q, $v ): string {
		if ( 'text' === $q['type'] ) { return (string) $v; }
		$map = array();
		foreach ( $q['options'] ?? array() as $o ) { $map[ (string) $o['key'] ] = $o['label']; }
		$l = array();
		foreach ( (array) $v as $k ) { $l[] = $map[ $k ] ?? (string) $k; }
		return implode( ' | ', $l );
	}

	/** Evita que Excel ejecute fórmulas escritas en un texto libre. */
	public static function csv_safe( string $s ): string { return preg_match( '/^[=+\-@\t\r]/', $s ) ? "'" . $s : $s; }

	/* ================================================================ datos */

	/** @return array<int,array{id:int,uid:int,answers:array,edits:int,created_at:string,updated_at:string}> */
	public static function rows( string $slug, bool $pruebas = false ): array {
		global $wpdb;
		if ( get_option( self::OPT_DB ) !== self::DB_VERSION ) { return array(); }
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, respondent_id, answers, edits, created_at, updated_at FROM ' . self::table() . ' WHERE survey=%s AND prueba=%d ORDER BY id', $slug, $pruebas ? 1 : 0 ), ARRAY_A );
		$out = array();
		foreach ( $rows as $r ) {
			$d = json_decode( (string) $r['answers'], true );
			$out[] = array( 'id' => (int) $r['id'], 'uid' => (int) $r['respondent_id'], 'answers' => is_array( $d ) ? $d : array(), 'edits' => (int) $r['edits'], 'created_at' => (string) $r['created_at'], 'updated_at' => (string) $r['updated_at'] );
		}
		return $out;
	}

	public static function existing( string $slug, int $uid, bool $prueba, string $ek = '' ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT answers, updated_at FROM ' . self::table() . ' WHERE survey=%s AND respondent_id=%d AND prueba=%d AND edit_key=%s', $slug, $uid, $prueba ? 1 : 0, $ek ), ARRAY_A );
		if ( ! $r ) { return null; }
		$d = json_decode( (string) $r['answers'], true );
		return array( 'answers' => is_array( $d ) ? $d : array(), 'updated_at' => (string) $r['updated_at'] );
	}

	/** Hash de la clave que el navegador guarda para poder editar su respuesta anónima (la clave en claro nunca se guarda). '' si no es válida. */
	public static function ek_hash( string $ek ): string {
		return preg_match( '/^[a-f0-9]{32}$/', $ek ) ? self::sig( 'ek|' . $ek ) : '';
	}

	/**
	 * Guarda o actualiza una respuesta. Con persona (uid>0, $ek vacío): una fila por persona. Anónima (uid 0): una fila por clave del navegador.
	 * @return string 'nueva' | 'editada' | 'error'
	 */
	public static function upsert( string $slug, int $uid, array $answers, bool $prueba, string $version, string $ek = '' ): string {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$json = wp_json_encode( (object) $answers, JSON_UNESCAPED_UNICODE );
		$prev = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE survey=%s AND respondent_id=%d AND prueba=%d AND edit_key=%s', $slug, $uid, $prueba ? 1 : 0, $ek ) );
		if ( $prev ) {
			$ok = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET answers=%s, version=%s, edits=edits+1, updated_at=%s WHERE id=%d', $json, $version, $now, (int) $prev ) );
			return false === $ok ? 'error' : 'editada';
		}
		$ok = $wpdb->insert( self::table(), array( 'survey' => $slug, 'respondent_id' => $uid, 'edit_key' => $ek, 'prueba' => $prueba ? 1 : 0, 'version' => $version, 'answers' => $json, 'edits' => 0, 'created_at' => $now, 'updated_at' => $now ), array( '%s', '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s' ) );
		if ( ! $ok ) { // carrera: otra petición la creó entre el SELECT y el INSERT → el índice único lo impide; se actualiza esa
			$ok = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET answers=%s, version=%s, edits=edits+1, updated_at=%s WHERE survey=%s AND respondent_id=%d AND prueba=%d AND edit_key=%s', $json, $version, $now, $slug, $uid, $prueba ? 1 : 0, $ek ) );
			return $ok ? 'editada' : 'error';
		}
		return 'nueva';
	}

	public static function delete_tests( string $slug ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE survey=%s AND prueba=1', $slug ) );
	}

	/* ================================================================ página pública */

	public static function route( $wp ): void {
		if ( ! is_object( $wp ) ) { return; }
		$req = trim( (string) $wp->request, '/' );
		if ( '' === $req || false !== strpos( $req, '/' ) ) { return; }
		$slug = '';
		foreach ( array_keys( self::definitions() ) as $s ) { if ( self::path( (string) $s ) === $req ) { $slug = (string) $s; break; } }
		if ( '' === $slug ) { return; }
		$def = self::def( $slug );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		do_action( 'litespeed_control_set_nocache', 'Casa Viva: encuesta con identidad' );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' ); // el enlace personal lleva una clave: que no salga en ningún Referer
		header( 'X-Content-Type-Options: nosniff' );
		status_header( 200 );
		$given = sanitize_text_field( wp_unslash( (string) ( $_REQUEST['prueba'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$prueba = '' !== $given && hash_equals( self::test_key( $slug ), $given );
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$res = self::handle_post( $slug, $def, wp_unslash( $_POST ), $prueba ); // phpcs:ignore WordPress.Security.NonceVerification -- página pública sin sesión: el token firmado hace de nonce.
			wp_send_json( $res, $res['ok'] ? 200 : (int) ( $res['code'] ?? 400 ) );
		}
		$open = self::is_open( $slug ) || $prueba;
		$k = sanitize_text_field( wp_unslash( (string) ( $_GET['k'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		self::shell( $def, $open ? self::form( $slug, $def, $k, $prueba ? $given : '' ) : '<div class="card"><h1>Todavía no está abierta</h1><p>' . esc_html( (string) ( $def['closed_text'] ?? 'La encuesta aún no ha empezado. Vuelve a abrir este enlace cuando te avisemos.' ) ) . '</p></div>', $prueba );
	}

	/** @return array<string,mixed> */
	private static function handle_post( string $slug, array $def, array $post, bool $prueba ): array {
		if ( '' !== trim( (string) ( $post['web'] ?? '' ) ) ) { return array( 'ok' => true ); } // campo trampa
		$act = sanitize_key( (string) ( $post['act'] ?? '' ) );
		if ( ! empty( $def['anonymous'] ) ) { return self::handle_anon( $slug, $def, $post, $prueba, $act ); }
		$msg_busy = 'Hay mucha gente entrando. Espera un minuto y toca otra vez.';
		if ( 'ident' === $act ) {
			if ( ! self::ip_ok( 'ident', 120 ) ) { return array( 'ok' => false, 'msg' => $msg_busy, 'code' => 429 ); }
			$roster = self::roster( $slug );
			$uid = 0;
			$token = sanitize_text_field( (string) ( $post['t'] ?? '' ) );
			if ( '' !== $token ) { $uid = self::check_token( $slug, $token ); }
			if ( ! $uid && '' !== (string) ( $post['k'] ?? '' ) ) { $uid = self::check_link_key( $slug, sanitize_text_field( (string) $post['k'] ) ); }
			if ( ! $uid ) {
				$uid = absint( $post['uid'] ?? 0 );
				if ( ! $uid || ! isset( $roster[ $uid ] ) ) { return array( 'ok' => false, 'msg' => 'Elige tu nombre de la lista.', 'code' => 400 ); }
				if ( self::locked( $slug, $uid ) ) { return array( 'ok' => false, 'msg' => 'Demasiados intentos con ese nombre. Espera 15 minutos o pídele a Ernesto tu enlace personal.', 'code' => 429 ); }
				$pin = preg_replace( '/\D/', '', (string) ( $post['pin'] ?? '' ) );
				if ( 4 !== strlen( $pin ) ) { return array( 'ok' => false, 'msg' => 'Escribe las 4 últimas cifras de tu móvil.', 'code' => 400 ); }
				$v = is_callable( $def['verify'] ?? null ) ? (int) call_user_func( $def['verify'], $uid, $pin ) : 0;
				if ( -1 === $v ) { return array( 'ok' => false, 'msg' => 'No tenemos tu móvil guardado. Pídele a Ernesto tu enlace personal.', 'code' => 403 ); }
				if ( 1 !== $v ) {
					self::add_fail( $slug, $uid );
					return array( 'ok' => false, 'msg' => 'Esas cifras no coinciden con el móvil de ese nombre. Revisa y prueba otra vez.', 'code' => 403 );
				}
			}
			if ( ! isset( $roster[ $uid ] ) ) { return array( 'ok' => false, 'msg' => 'Ese enlace ya no es válido. Entra con tu nombre.', 'code' => 403 ); }
			$names = self::display_names( $roster );
			$ex = self::existing( $slug, $uid, $prueba );
			return array(
				'ok' => true,
				'name' => $names[ $uid ],
				'token' => self::make_token( $slug, $uid ),
				'answers' => $ex ? $ex['answers'] : new stdClass(),
				'answered' => $ex ? true : false,
				'when' => $ex ? ( function_exists( 'wp_date' ) ? wp_date( 'j/n/Y', strtotime( $ex['updated_at'] . ' UTC' ) ) : substr( $ex['updated_at'], 0, 10 ) ) : '',
				'open' => self::is_open( $slug ) || $prueba,
			);
		}
		if ( 'save' === $act ) {
			if ( ! self::is_open( $slug ) && ! $prueba ) { return array( 'ok' => false, 'msg' => 'La encuesta ya está cerrada.', 'code' => 403 ); }
			$uid = self::check_token( $slug, sanitize_text_field( (string) ( $post['t'] ?? '' ) ) );
			$roster = self::roster( $slug );
			if ( ! $uid || ! isset( $roster[ $uid ] ) ) { return array( 'ok' => false, 'msg' => 'Tu entrada venció. Vuelve a poner tu nombre; tus respuestas no se pierden.', 'code' => 401, 'relogin' => true ); }
			if ( ! self::ip_ok( 'save', 60 ) ) { return array( 'ok' => false, 'msg' => $msg_busy, 'code' => 429 ); }
			[ $ans, $missing ] = self::sanitize( $def, is_array( $post['r'] ?? null ) ? $post['r'] : array() );
			if ( $missing ) { return array( 'ok' => false, 'msg' => 'Falta contestar una pregunta marcada con *.', 'code' => 400, 'missing' => $missing ); }
			if ( ! $ans ) { return array( 'ok' => false, 'msg' => 'No marcaste ninguna respuesta.', 'code' => 400 ); }
			$res = self::upsert( $slug, $uid, $ans, $prueba, (string) ( $def['version'] ?? '1' ) );
			if ( 'error' === $res ) { return array( 'ok' => false, 'msg' => 'No se pudo guardar. Prueba otra vez en un momento.', 'code' => 500 ); }
			return array( 'ok' => true, 'estado' => $res, 'msg' => (string) ( $def['thanks'] ?? 'Gracias.' ) );
		}
		return array( 'ok' => false, 'msg' => 'Pedido no válido.', 'code' => 400 );
	}

	/** Modo anónimo: sin identidad. 'load' devuelve la respuesta de esa clave del navegador (para cambiarla); 'save' inserta fila nueva o actualiza la de la clave. */
	private static function handle_anon( string $slug, array $def, array $post, bool $prueba, string $act ): array {
		$ek = self::ek_hash( sanitize_text_field( (string) ( $post['ek'] ?? '' ) ) );
		if ( 'load' === $act ) {
			if ( '' === $ek ) { return array( 'ok' => true, 'answered' => false, 'answers' => new stdClass(), 'open' => self::is_open( $slug ) || $prueba ); }
			$ex = self::existing( $slug, 0, $prueba, $ek );
			return array( 'ok' => true, 'answered' => (bool) $ex, 'answers' => $ex ? $ex['answers'] : new stdClass(), 'open' => self::is_open( $slug ) || $prueba );
		}
		if ( 'save' !== $act ) { return array( 'ok' => false, 'msg' => 'Pedido no válido.', 'code' => 400 ); }
		if ( ! self::is_open( $slug ) && ! $prueba ) { return array( 'ok' => false, 'msg' => 'La encuesta ya está cerrada.', 'code' => 403 ); }
		if ( '' === $ek ) { return array( 'ok' => false, 'msg' => 'Recarga la página y vuelve a intentarlo.', 'code' => 400 ); }
		if ( ! self::ip_ok( 'save', self::ANON_POR_HORA, 3600 ) ) { return array( 'ok' => false, 'msg' => 'Hay mucha gente enviando desde tu conexión. Espera unos minutos y toca otra vez; tus respuestas siguen guardadas en el teléfono.', 'code' => 429 ); }
		[ $ans, $missing ] = self::sanitize( $def, is_array( $post['r'] ?? null ) ? $post['r'] : array() );
		if ( $missing ) { return array( 'ok' => false, 'msg' => 'Falta contestar una pregunta marcada con *.', 'code' => 400, 'missing' => $missing ); }
		if ( count( array_diff_key( $ans, array_flip( (array) ( $def['optional_ids'] ?? array() ) ) ) ) < 1 ) { return array( 'ok' => false, 'msg' => 'No marcaste ninguna respuesta.', 'code' => 400 ); }
		$res = self::upsert( $slug, 0, $ans, $prueba, (string) ( $def['version'] ?? '1' ), $ek );
		if ( 'error' === $res ) { return array( 'ok' => false, 'msg' => 'No se pudo guardar. Prueba otra vez en un momento.', 'code' => 500 ); }
		return array( 'ok' => true, 'estado' => $res, 'msg' => (string) ( $def['thanks'] ?? 'Gracias.' ) );
	}

	private static function opt_html( string $type, string $name, string $value, string $label, bool $text, string $id ): string {
		$h = '<label class="opt"><input type="' . $type . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"><span>' . esc_html( $label ) . '</span></label>';
		if ( $text ) { $h .= '<input class="otra" type="text" name="r[' . esc_attr( $id ) . '_txt]" maxlength="' . self::MAX_OTRA . '" placeholder="Escribe cuál" aria-label="' . esc_attr( $label ) . '">'; }
		return $h;
	}

	private static function question_html( array $q ): string {
		$id = $q['id'];
		$h = '<fieldset class="q" data-q="' . esc_attr( $id ) . '" data-type="' . esc_attr( $q['type'] ) . '"' . ( ! empty( $q['required'] ) ? ' data-req="1"' : '' ) . ( ! empty( $q['max'] ) ? ' data-max="' . (int) $q['max'] . '"' : '' ) . '><legend>' . esc_html( $q['label'] ) . ( ! empty( $q['required'] ) ? ' <b>*</b>' : '' ) . '</legend>';
		$hint = (string) ( $q['hint'] ?? '' );
		if ( 'multi' === $q['type'] ) { $hint = ! empty( $q['max'] ) ? 'Marca hasta ' . (int) $q['max'] . '.' : 'Puedes marcar varias.'; }
		if ( '' !== $hint ) { $h .= '<p class="hint">' . esc_html( $hint ) . '</p>'; }
		if ( 'text' === $q['type'] && ! empty( $q['short'] ) ) {
			$h .= '<input type="text" name="r[' . esc_attr( $id ) . ']" maxlength="' . self::MAX_OTRA . '" placeholder="' . esc_attr( (string) ( $q['placeholder'] ?? '' ) ) . '" autocomplete="off">';
		} elseif ( 'text' === $q['type'] ) {
			$h .= '<textarea name="r[' . esc_attr( $id ) . ']" rows="3" maxlength="' . self::MAX_TEXT . '" placeholder="' . esc_attr( (string) ( $q['placeholder'] ?? 'Escribe aquí (si quieres)' ) ) . '"></textarea>';
		} else {
			$h .= '<div class="opts">';
			foreach ( $q['options'] as $o ) {
				$h .= self::opt_html( 'single' === $q['type'] ? 'radio' : 'checkbox', 'single' === $q['type'] ? 'r[' . $id . ']' : 'r[' . $id . '][]', (string) $o['key'], $o['label'], ! empty( $o['text'] ), $id );
			}
			$h .= '</div>';
		}
		return $h . '</fieldset>';
	}

	private static function form( string $slug, array $def, string $k, string $prueba_key ): string {
		$names = self::display_names( self::roster( $slug ) );
		$sel = '<option value="">— Toca y elige tu nombre —</option>';
		foreach ( $names as $id => $n ) { $sel .= '<option value="' . (int) $id . '">' . esc_html( $n ) . '</option>'; }
		$secs = (array) $def['sections'];
		$total = count( $secs );
		$anon = ! empty( $def['anonymous'] );
		$h = '<form id="f" novalidate autocomplete="off"><input type="text" name="web" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;opacity:0">';
		if ( $anon ) {
			$h .= '<section class="sec" data-i="0"><h1>' . esc_html( $def['title'] ) . '</h1><p class="lead">' . esc_html( (string) ( $def['intro'] ?? '' ) ) . '</p>'
				. '<div class="card"><p><b>Es anónima y abierta.</b> No hace falta registrarte, ni código, ni poner tu nombre. Solo toca «Empezar», marca y envía.</p>'
				. '<div id="again" hidden><p id="ag1"></p><button type="button" class="btn" id="edit">Cambiar mi respuesta</button><button type="button" class="btn ghost" id="new">Enviar otra respuesta nueva</button></div>'
				. '<button type="button" class="btn" id="start">Empezar →</button></div></section>';
		} else {
		$h .= '<section class="sec" data-i="0" data-ident="1"><h1>' . esc_html( $def['title'] ) . '</h1><p class="lead">' . esc_html( (string) ( $def['intro'] ?? '' ) ) . '</p>'
			. '<div class="card" id="idc"><label class="lb" for="uid">¿Quién eres?</label><select id="uid" name="uid">' . $sel . '</select>'
			. '<label class="lb" for="pin">Las 4 últimas cifras de tu móvil</label><input id="pin" name="pin" type="tel" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" placeholder="0000">'
			. '<p class="hint">Solo sirve para saber que eres tú y que cuentes una sola vez. No mostramos ni guardamos tu número aquí.</p>'
			. '<button type="button" class="btn" id="go">Entrar</button><p class="err" id="e0" role="alert"></p></div>'
			. '<div class="card" id="hi" hidden><p id="hi1"></p><button type="button" class="btn" id="go2">Seguir →</button></div></section>';
		}
		foreach ( $secs as $i => $s ) {
			$h .= '<section class="sec" data-i="' . ( $i + 1 ) . '" hidden><h2>' . esc_html( $s['title'] ) . '</h2>';
			if ( ! empty( $s['intro'] ) ) { $h .= '<p class="lead">' . esc_html( $s['intro'] ) . '</p>'; }
			foreach ( $s['questions'] as $q ) { $h .= self::question_html( $q ); }
			$h .= '<p class="err" role="alert"></p><div class="nav"><button type="button" class="btn ghost back">← Atrás</button>';
			$h .= ( $i + 1 === $total ) ? '<button type="button" class="btn send">Enviar mis respuestas</button>' : '<button type="button" class="btn next">Seguir →</button>';
			$h .= '</div></section>';
		}
		$h .= '<section class="sec" data-i="' . ( $total + 1 ) . '" hidden><div class="card done"><h1>¡Recibido!</h1><p id="ty">' . esc_html( (string) ( $def['thanks'] ?? 'Gracias.' ) ) . '</p><p class="hint">' . ( $anon ? 'Si quieres cambiar algo, vuelve a abrir este mismo enlace desde este teléfono mientras la encuesta siga abierta.' : 'Si quieres cambiar algo, vuelve a abrir este mismo enlace mientras la encuesta siga abierta.' ) . '</p></div></section></form>';
		$cfg = array( 'anon' => $anon, 'slug' => $slug, 'total' => $total, 'k' => $k, 'prueba' => $prueba_key, 'ls' => 'cvsv_' . $slug );
		return $h . '<script>var CVSV=' . wp_json_encode( $cfg ) . ';</script>'; // phpcs:ignore
	}

	private static function shell( array $def, string $body, bool $prueba ): void {
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0f3d3a">'
			. '<title>' . esc_html( $def['title'] ) . ' · Casa Viva</title><style>' . self::css() . '</style></head><body>' // phpcs:ignore
			. '<header class="top"><b>Casa Viva</b><div class="prog"><i id="bar"></i></div><span id="count"></span></header><main>'
			. ( $prueba ? '<div class="test">MODO PRUEBA: estas respuestas se marcan como prueba y no cuentan.</div>' : '' )
			. $body // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado y escapado arriba.
			. '</main><script>' . self::js() . '</script></body></html>'; // phpcs:ignore
		exit;
	}

	private static function css(): string {
		return '*{box-sizing:border-box}body{margin:0;font:18px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f5efe4;color:#16211f}'
			. '.top{position:sticky;top:0;z-index:5;background:#0f3d3a;color:#f5efe4;display:flex;align-items:center;gap:10px;padding:10px 14px}.top b{font-size:16px}.prog{flex:1;height:8px;background:#ffffff33;border-radius:8px;overflow:hidden}.prog i{display:block;height:100%;width:0;background:#e9c46a;transition:width .3s}#count{font-size:14px;min-width:42px;text-align:right}'
			. 'main{max-width:640px;margin:0 auto;padding:14px 14px 90px}h1{font-size:26px;line-height:1.2;margin:.4em 0}h2{font-size:23px;margin:.3em 0}.lead{color:#3b4a47}.hint{font-size:15px;color:#566562;margin:.3em 0 .6em}'
			. '.card{background:#fff;border-radius:14px;padding:16px;margin:14px 0;box-shadow:0 1px 3px #0002}.lb{display:block;font-weight:700;margin:.8em 0 .3em}'
			. 'select,input[type=tel],input[type=text],textarea{width:100%;font:inherit;padding:14px;border:2px solid #b9c3bf;border-radius:12px;background:#fff;color:inherit}input[type=tel]{letter-spacing:6px;font-size:24px;text-align:center}'
			. 'fieldset.q{border:0;background:#fff;border-radius:14px;padding:14px;margin:14px 0;box-shadow:0 1px 3px #0002}legend{font-weight:700;padding:0 0 6px;font-size:19px}legend b{color:#b3261e}fieldset.bad{outline:3px solid #b3261e}'
			. '.opt{display:flex;align-items:center;gap:12px;min-height:54px;padding:10px 12px;margin:8px 0;border:2px solid #cfd8d4;border-radius:12px;cursor:pointer}.opt input{width:26px;height:26px;flex:none;accent-color:#0f3d3a}.opt:has(input:checked){border-color:#0f3d3a;background:#e6f2ee}'
			. '.otra{margin:-2px 0 8px}textarea{resize:vertical}'
			. '.btn{display:block;width:100%;min-height:56px;border:0;border-radius:14px;background:#0f3d3a;color:#fff;font:700 19px system-ui,sans-serif;padding:14px;margin-top:14px;cursor:pointer}.btn.ghost{background:#fff;color:#0f3d3a;border:2px solid #0f3d3a}.btn[disabled]{opacity:.5}'
			. '.nav{display:flex;gap:10px}.nav .btn{margin-top:6px}.nav .ghost{flex:0 0 38%}.err{color:#b3261e;font-weight:700;min-height:1.2em;margin:.5em 0}.test{background:#ffe08a;padding:8px 12px;border-radius:10px;font-weight:700}.done h1{color:#0f3d3a}[hidden]{display:none!important}';
	}

	private static function js(): string {
		return <<<'JS'
(function(){
var C=window.CVSV,F=document.getElementById('f');if(!F)return;
var S=[].slice.call(F.querySelectorAll('.sec')),cur=0,T='',LS=C.ls,store=window.localStorage;
function g(k){try{return store.getItem(LS+k)||''}catch(e){return ''}}function p(k,v){try{store.setItem(LS+k,v)}catch(e){}}
function show(i){cur=i;for(var j=0;j<S.length;j++)S[j].hidden=(j!==i);var n=S.length-2;document.getElementById('bar').style.width=(i<=0?0:Math.min(100,100*i/(n+1)))+'%';document.getElementById('count').textContent=(i>0&&i<=n)?i+'/'+n:'';window.scrollTo(0,0)}
function post(d,cb){var x=new XMLHttpRequest();x.open('POST',location.pathname+(C.prueba?'?prueba='+encodeURIComponent(C.prueba):''));x.setRequestHeader('Content-Type','application/x-www-form-urlencoded');x.timeout=30000;
x.onload=function(){var r;try{r=JSON.parse(x.responseText)}catch(e){r={ok:false,msg:'Respuesta rara del servidor. Prueba otra vez.'}}cb(r)};x.onerror=x.ontimeout=function(){cb({ok:false,msg:'Sin conexión. Tus respuestas están guardadas en el teléfono; toca otra vez cuando tengas datos.'})};x.send(d)}
function enc(o){var a=[];for(var k in o){if(o[k]!==undefined)a.push(encodeURIComponent(k)+'='+encodeURIComponent(o[k]))}return a.join('&')}
function collect(){var o={},els=F.elements;for(var i=0;i<els.length;i++){var e=els[i];if(!e.name||e.name.indexOf('r[')!==0)continue;if((e.type==='radio'||e.type==='checkbox')&&!e.checked)continue;if(e.value==='')continue;(o[e.name]=o[e.name]||[]).push(e.value)}return o}
function draft(){p('d',JSON.stringify(collect()))}
function fill(o){var els=F.elements;for(var i=0;i<els.length;i++){var e=els[i];if(!e.name||e.name.indexOf('r[')!==0)continue;var v=o[e.name];if(!v)continue;if(e.type==='radio'||e.type==='checkbox')e.checked=v.indexOf(e.value)>-1;else e.value=v[0]}}
function flat(a){var o={};for(var k in a){var v=a[k];if(Object.prototype.toString.call(v)==='[object Array]'){o['r['+k+'][]']=v}else o['r['+k+']']=[String(v)]}return o}
function body(extra){var o=collect(),a=[];for(var k in o){for(var i=0;i<o[k].length;i++)a.push(encodeURIComponent(k)+'='+encodeURIComponent(o[k][i]))}for(var k2 in extra)a.push(encodeURIComponent(k2)+'='+encodeURIComponent(extra[k2]));a.push('web='+encodeURIComponent(F.elements.web.value));return a.join('&')}
function err(el,m){if(el)el.textContent=m||''}
function who(r,fromSaved){T=r.token;p('t',T);document.getElementById('idc').hidden=true;var h=document.getElementById('hi');h.hidden=false;
 var m='Hola, '+r.name+'. ';if(r.answered){m+='Ya contestaste'+(r.when?' ('+r.when+')':'')+'. Puedes cambiar lo que quieras y volver a enviar.';var ans=r.answers||{};fill(flat(ans))}else{m+='Son unas preguntas cortas, más o menos 5 minutos. Marca lo que tú piensas.'}
 if(!r.open){m='Hola, '+r.name+'. La encuesta ya está cerrada.';document.getElementById('go2').hidden=true}
 document.getElementById('hi1').textContent=m;if(!r.answered){try{var d=JSON.parse(g('d')||'{}');fill(d)}catch(e){}}
 if(C.k){try{history.replaceState(null,'',location.pathname+(C.prueba?'?prueba='+encodeURIComponent(C.prueba):''))}catch(e){}}}
function ident(extra,e0,btn){if(btn)btn.disabled=true;err(e0,'');post(enc(extra),function(r){if(btn)btn.disabled=false;if(r.ok){who(r)}else{if(extra.t){p('t','')}else{err(e0,r.msg)}}})}
function identInit(){document.getElementById('go').onclick=function(){var u=document.getElementById('uid').value,pin=document.getElementById('pin').value.replace(/\D/g,''),e=document.getElementById('e0');if(!u){err(e,'Elige tu nombre de la lista.');return}if(pin.length!==4){err(e,'Escribe las 4 últimas cifras de tu móvil.');return}ident({act:'ident',uid:u,pin:pin,web:F.elements.web.value},e,this)};
document.getElementById('go2').onclick=function(){show(1)};
if(C.k){ident({act:'ident',k:C.k,web:''},document.getElementById('e0'))}else if(g('t')){ident({act:'ident',t:g('t'),web:''},document.getElementById('e0'))}}
var EK=g('ek');function rnd(){var a='',h='0123456789abcdef',v;try{v=new Uint8Array(16);(window.crypto||window.msCrypto).getRandomValues(v);for(var i=0;i<16;i++)a+=('0'+v[i].toString(16)).slice(-2)}catch(e){a='';for(var j=0;j<32;j++)a+=h.charAt(Math.floor(Math.random()*16))}return a}
function anonInit(){var st=document.getElementById('start'),ag=document.getElementById('again');
 st.onclick=function(){try{fill(JSON.parse(g('d')||'{}'))}catch(e){}show(1)};
 if(EK&&g('done')){st.hidden=true;ag.hidden=false;document.getElementById('ag1').textContent='Ya enviaste tu respuesta ('+g('done')+'). Puedes cambiarla o mandar otra.'}
 document.getElementById('edit').onclick=function(){var b=this;b.disabled=true;post(enc({act:'load',ek:EK,web:''}),function(r){b.disabled=false;if(r.ok&&r.answered){fill(flat(r.answers||{}))}show(1)})};
 document.getElementById('new').onclick=function(){EK='';p('ek','');p('done','');p('d','');F.reset();show(1)}}
if(C.anon){anonInit()}else{identInit()}
F.addEventListener('change',draft);F.addEventListener('input',function(e){if(e.target.tagName==='TEXTAREA'||e.target.type==='text')draft()});
function okSec(s){var bad=null,qs=s.querySelectorAll('fieldset.q');for(var i=0;i<qs.length;i++){var q=qs[i];q.className='q';var t=q.getAttribute('data-type'),has=false;if(t==='text'){has=(q.querySelector('textarea')||q.querySelector('input')).value.replace(/\s/g,'')!==''}else{has=!!q.querySelector('input:checked')}
 var mx=+q.getAttribute('data-max');if(mx&&q.querySelectorAll('input:checked').length>mx){q.className='q bad';bad=bad||q;s.querySelector('.err').textContent='Marca máximo '+mx+' en la pregunta señalada.';continue}
 if(q.getAttribute('data-req')&&!has){q.className='q bad';bad=bad||q}}
 if(bad){if(!s.querySelector('.err').textContent||s.querySelector('.err').textContent.indexOf('máximo')<0)s.querySelector('.err').textContent='Falta contestar la pregunta marcada con *.';bad.scrollIntoView();return false}s.querySelector('.err').textContent='';return true}
F.addEventListener('click',function(e){var t=e.target,s=t.closest?t.closest('.sec'):null;if(!s)return;
 if(t.className.indexOf('next')>-1){if(okSec(s))show(cur+1)}
 else if(t.className.indexOf('back')>-1){show(cur-1)}
 else if(t.className.indexOf('send')>-1){if(!okSec(s))return;t.disabled=true;var er=s.querySelector('.err');er.textContent='Enviando…';
  if(C.anon&&!EK){EK=rnd()}
  post(body(C.anon?{act:'save',ek:EK}:{act:'save',t:T}),function(r){t.disabled=false;if(r.ok){er.textContent='';p('d','');if(C.anon){p('ek',EK);var dt=new Date();p('done',dt.getDate()+'/'+(dt.getMonth()+1)+'/'+dt.getFullYear())}if(r.msg)document.getElementById('ty').textContent=r.msg;show(S.length-1)}else{er.textContent=r.msg||'No se pudo enviar.';if(r.relogin&&!C.anon){p('t','');T='';document.getElementById('idc').hidden=false;document.getElementById('hi').hidden=true;show(0)}}})}});
show(0);
})();
JS;
	}

	/* ================================================================ admin */

	public static function menu(): void {
		add_submenu_page( 'cvd-gestoras', 'Encuesta mensajeros', 'Encuesta mensajeros', 'manage_options', 'cvd-survey', array( __CLASS__, 'page' ) );
	}

	public static function admin_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_survey_admin' );
		$slug = sanitize_key( (string) ( $_POST['survey'] ?? '' ) );
		if ( ! self::def( $slug ) ) { wp_die( 'Encuesta desconocida.', 400 ); }
		$do = sanitize_key( (string) ( $_POST['do'] ?? '' ) );
		$msg = '';
		if ( 'abrir' === $do ) { update_option( self::opt( $slug, 'estado' ), 'abierta', false ); $msg = 'abierta'; }
		elseif ( 'cerrar' === $do ) { update_option( self::opt( $slug, 'estado' ), 'cerrada', false ); $msg = 'cerrada'; }
		elseif ( 'borrar_pruebas' === $do ) { $msg = 'borradas-' . self::delete_tests( $slug ); }
		elseif ( 'ruta' === $do ) {
			$r = sanitize_title( (string) wp_unslash( $_POST['ruta'] ?? '' ) );
			if ( '' !== $r && ! get_page_by_path( $r ) ) { update_option( self::opt( $slug, 'ruta' ), $r, false ); $msg = 'ruta'; } else { $msg = 'ruta-no'; }
		} elseif ( 'excluir' === $do ) {
			$ids = array_map( 'absint', (array) ( $_POST['excl'] ?? array() ) );
			update_option( self::opt( $slug, 'excluidos' ), array_values( array_unique( array_filter( $ids ) ) ), false );
			$msg = 'excluidos';
		}
		do_action( 'litespeed_purge_all' );
		wp_safe_redirect( add_query_arg( array( 'page' => 'cvd-survey', 's' => $slug, 'msg' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function csv(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No tienes permiso.', 403 ); }
		check_admin_referer( 'cvd_survey_csv' );
		$slug = sanitize_key( (string) ( $_GET['s'] ?? '' ) );
		$def = self::def( $slug );
		if ( ! $def ) { wp_die( 'Encuesta desconocida.', 400 ); }
		$pruebas = ! empty( $_GET['pruebas'] );
		$qs = self::questions( $def );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="encuesta-' . $slug . '-' . ( $pruebas ? 'PRUEBAS-' : '' ) . wp_date( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$head = array( 'n', 'actualizada' );
		foreach ( $qs as $q ) { $head[] = $q['id'] . ' ' . $q['label']; foreach ( $q['options'] ?? array() as $o ) { if ( ! empty( $o['text'] ) ) { $head[] = $q['id'] . ' (' . $o['label'] . ': texto)'; } } }
		fputcsv( $out, $head );
		foreach ( self::rows( $slug, $pruebas ) as $i => $r ) { // sin nombre ni id de usuario: los resultados son del grupo
			$line = array( $i + 1, substr( $r['updated_at'], 0, 10 ) );
			foreach ( $qs as $q ) {
				$line[] = isset( $r['answers'][ $q['id'] ] ) ? self::csv_safe( self::answer_label( $q, $r['answers'][ $q['id'] ] ) ) : '';
				foreach ( $q['options'] ?? array() as $o ) { if ( ! empty( $o['text'] ) ) { $line[] = self::csv_safe( (string) ( $r['answers'][ $q['id'] . '_txt' ] ?? '' ) ); } }
			}
			fputcsv( $out, $line );
		}
		fclose( $out );
		exit;
	}

	private static function bar( float $pct, string $label, int $count ): string {
		return '<div class="cs-row"><div class="cs-l">' . esc_html( $label ) . '</div><div class="cs-b"><i style="width:' . esc_attr( (string) max( 0, min( 100, $pct ) ) ) . '%"></i></div><div class="cs-n"><b>' . esc_html( number_format_i18n( $pct, 1 ) ) . ' %</b> · ' . (int) $count . '</div></div>';
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No tienes permiso.', 403 ); }
		$defs = self::definitions();
		if ( ! $defs ) { echo '<div class="wrap"><h1>Encuestas</h1><p>No hay encuestas definidas.</p></div>'; return; }
		$slug = sanitize_key( (string) ( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $defs[ $slug ] ) ) { $slug = (string) array_key_first( $defs ); }
		$def = $defs[ $slug ];
		$roster = self::roster( $slug );
		$all = self::roster( $slug, true );
		$names = self::display_names( $all );
		$rows = self::rows( $slug );
		$anon = ! empty( $def['anonymous'] );
		$valid = $anon ? $rows : array_values( array_filter( $rows, static fn( array $r ): bool => isset( $roster[ $r['uid'] ] ) ) );
		$total = count( $roster );
		$done = count( $valid );
		$pct = $total > 0 ? round( 100 * $done / $total, 1 ) : 0.0;
		$open = self::is_open( $slug );
		$nonce = wp_nonce_field( 'cvd_survey_admin', '_wpnonce', true, false );
		$st = self::stats( $def, array_map( static fn( array $r ): array => $r['answers'], $valid ) );
		$msg = sanitize_text_field( (string) ( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<style>.cs{max-width:980px}.cs-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 18px;margin:14px 0}.cs-row{display:grid;grid-template-columns:minmax(150px,42%) 1fr 110px;gap:8px;align-items:center;margin:5px 0}.cs-b{background:#eee;border-radius:6px;height:14px;overflow:hidden}.cs-b i{display:block;height:100%;background:#0f3d3a}.cs-n{font-size:12px;text-align:right}.cs-l{font-size:13px}.cs-sec{margin:22px 0 4px;padding-top:6px;border-top:2px solid #0f3d3a}.cs-t li{margin:2px 0}.cs-big{font-size:28px;font-weight:700}</style>';
		echo '<div class="wrap cs"><h1>' . esc_html( $def['title'] ) . ' · resultados</h1>';
		if ( '' !== $msg ) { echo '<div class="notice notice-success"><p>' . esc_html( 0 === strpos( $msg, 'borradas-' ) ? 'Respuestas de prueba borradas: ' . substr( $msg, 9 ) : ( 'ruta-no' === $msg ? 'Esa ruta no es válida o ya la usa otra página.' : 'Hecho: ' . $msg ) ) . '</p></div>'; }
		echo '<div class="cs-card"><p>Estado: <b>' . ( $open ? 'ABIERTA' : 'CERRADA' ) . '</b> · Enlace para los mensajeros: <code>' . esc_html( self::url( $slug ) ) . '</code></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . $nonce . '<input type="hidden" name="action" value="cvd_survey_admin"><input type="hidden" name="survey" value="' . esc_attr( $slug ) . '"><input type="hidden" name="do" value="' . ( $open ? 'cerrar' : 'abrir' ) . '"><button class="button button-primary">' . ( $open ? 'Cerrar la encuesta' : 'Abrir la encuesta' ) . '</button></form> '; // phpcs:ignore
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cvd_survey_csv&s=' . rawurlencode( $slug ) ), 'cvd_survey_csv' ) ) . '">Descargar CSV' . ( $anon ? '' : ' (sin nombres)' ) . '</a></div>'; // phpcs:ignore
		if ( $anon ) {
			$hoy = array();
			foreach ( $rows as $r ) { $d = substr( $r['created_at'], 0, 10 ); $hoy[ $d ] = ( $hoy[ $d ] ?? 0 ) + 1; }
			ksort( $hoy );
			echo '<div class="cs-card"><h2>Avance</h2><p class="cs-big">' . (int) $done . ' respuestas</p><p class="description">Encuesta abierta y anónima: no se sabe quién contestó. Referencia: hay ' . (int) $total . ' mensajeros aprobados (no es un tope: cualquiera puede contestar, y alguien puede mandar más de una).</p>';
			if ( $hoy ) { echo '<p>Por día: '; $p = array(); foreach ( $hoy as $d => $n ) { $p[] = esc_html( $d ) . ': <b>' . (int) $n . '</b>'; } echo implode( ' · ', $p ) . '</p>'; } // phpcs:ignore
			echo '</div>';
		} else {
		echo '<div class="cs-card"><h2>Avance</h2><p class="cs-big">' . (int) $done . ' de ' . (int) $total . ' mensajeros aprobados (' . esc_html( number_format_i18n( $pct, 1 ) ) . ' %)</p>' . self::bar( (float) $pct, 'Han contestado', $done ); // phpcs:ignore
		$resp_ids = array_map( static fn( array $r ): int => $r['uid'], $valid );
		$falta = array();
		foreach ( $roster as $id => $p ) { if ( ! in_array( $id, $resp_ids, true ) ) { $falta[] = $names[ $id ] . ( $p['tel_ok'] ? '' : ' (sin móvil: necesita enlace personal)' ); } }
		echo '<details><summary>Faltan por contestar (' . count( $falta ) . ')</summary><p>' . esc_html( $falta ? implode( ' · ', $falta ) : 'Nadie: ya contestaron todos.' ) . '</p></details>';
		echo '<p class="description">Una respuesta por mensajero: si alguien vuelve a enviar, se actualiza la suya. Las respuestas salen juntas, sin nombre.</p></div>';
		echo '<div class="cs-card"><h2>Quién cuenta como mensajero</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $nonce . '<input type="hidden" name="action" value="cvd_survey_admin"><input type="hidden" name="survey" value="' . esc_attr( $slug ) . '"><input type="hidden" name="do" value="excluir"><p class="description">Marca a quien NO debe contar (pruebas, tienda, gente que ya no reparte). Solo hay mensajeros aprobados en la lista.</p><div style="columns:2">'; // phpcs:ignore
		foreach ( $all as $id => $p ) { echo '<label style="display:block"><input type="checkbox" name="excl[]" value="' . (int) $id . '"' . ( $p['excl'] ? ' checked' : '' ) . '> ' . esc_html( $names[ $id ] ) . '</label>'; }
		echo '</div><p><button class="button">Guardar lista</button></p></form></div>';
		echo '<div class="cs-card"><details><summary>Enlaces personales (entran sin pedir las 4 cifras; dalos solo a cada persona)</summary><ul>';
		foreach ( $roster as $id => $p ) { echo '<li>' . esc_html( $names[ $id ] ) . ': <code>' . esc_html( self::url( $slug, array( 'k' => self::link_key( $slug, $id ) ) ) ) . '</code></li>'; }
		echo '</ul></details></div>';
		}
		echo '<div class="cs-card"><h2>Enlace público</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $nonce . '<input type="hidden" name="action" value="cvd_survey_admin"><input type="hidden" name="survey" value="' . esc_attr( $slug ) . '"><input type="hidden" name="do" value="ruta"><p>Ruta pública: ' . esc_html( home_url( '/' ) ) . '<input type="text" name="ruta" value="' . esc_attr( self::path( $slug ) ) . '" class="regular-text"> <button class="button">Cambiar ruta</button></p></form><p class="description">Prueba: abre el enlace con <code>?prueba=…</code> (clave en la opción cvd_survey_' . esc_html( $slug ) . '_clave_prueba). Esas respuestas no cuentan.</p></div>'; // phpcs:ignore

		$cur = '';
		foreach ( $st as $q ) {
			if ( $q['section'] !== $cur ) { $cur = $q['section']; echo '<h2 class="cs-sec">' . esc_html( $q['section_title'] ) . '</h2>'; }
			echo '<div class="cs-card"><h3>' . esc_html( $q['label'] ) . ' <small>(' . (int) $q['n'] . ' de ' . (int) $done . ' contestaron)</small></h3>';
			if ( isset( $q['opciones'] ) ) {
				foreach ( $q['opciones'] as $o ) { echo self::bar( (float) $o['pct'], $o['label'], (int) $o['count'] ); } // phpcs:ignore
				if ( $q['otras'] ) { echo '<p><b>«Otra» escrita:</b></p><ul class="cs-t">'; foreach ( $q['otras'] as $t ) { echo '<li>' . esc_html( $t ) . '</li>'; } echo '</ul>'; }
			} else {
				echo $q['textos'] ? '<ul class="cs-t">' : '<p><em>Sin respuestas todavía.</em></p>';
				foreach ( $q['textos'] as $t ) { echo '<li>' . esc_html( $t ) . '</li>'; }
				echo $q['textos'] ? '</ul>' : '';
			}
			echo '</div>';
		}
		echo '<p class="description">Los textos van en orden alfabético, no de llegada, para que no se sepa quién escribió qué.</p></div>';
	}
}
