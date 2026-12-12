<?php
/**
 * Prueba del módulo de encuestas con identidad (CVD_Survey) y de la encuesta de mensajeros, con WordPress simulado:
 * definición sana, token y enlace personal firmados, identificación (nombre + 4 cifras, bloqueo tras 5 fallos),
 * UNA respuesta por persona (guardar dos veces = actualizar), obligatorias, límite de opciones, texto libre,
 * encuesta cerrada / modo prueba, estadísticas, CSV seguro y que ningún teléfono sale en la respuesta ni en el HTML.
 * Uso: php artifacts/tests/test-survey.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'CVD_DIR', __DIR__ . '/../../wordpress/casa-viva-dropship-core/' );
date_default_timezone_set( 'UTC' );
$GLOBALS['opts'] = array(); $GLOBALS['transients'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_title( $v ) { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $v ) ), '-' ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_salt( $s = 'auth' ) { return 'sal-' . $s; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_url( $v ) { return (string) $v; }
function home_url( $p = '' ) { return 'https://casaviva.test' . $p; }
function add_query_arg( $a, $u ) { return $a ? $u . '?' . http_build_query( $a ) : $u; }
function wp_generate_password() { return 'claveprueba123456'; }
function add_action() {}
function apply_filters( $tag, $v ) { return $GLOBALS['defs_filter']; }

final class Fake_WPDB {
	public $prefix = 'wp_';
	public $rows = array(); // key "survey|uid|prueba" => fila
	public $id = 0;
	public function get_charset_collate() { return ''; }
	public function prepare( $q, ...$a ) { return array( $q, $a ); }
	public function get_var( $q ) { [ $s, $u, $p, $e ] = $q[1] + array( 3 => '' ); $r = $this->rows[ "$s|$u|$p|$e" ] ?? null; return $r ? $r['id'] : null; }
	public function get_row( $q, $o = null ) { [ $s, $u, $p, $e ] = $q[1] + array( 3 => '' ); return $this->rows[ "$s|$u|$p|$e" ] ?? null; }
	public function insert( $t, $d, $f = null ) {
		$k = $d['survey'] . '|' . $d['respondent_id'] . '|' . $d['prueba'] . '|' . $d['edit_key'];
		if ( isset( $this->rows[ $k ] ) ) { return false; } // índice único
		$this->rows[ $k ] = $d + array( 'id' => ++$this->id ); return 1;
	}
	public function query( $q ) {
		if ( 0 === strpos( $q[0], 'DELETE' ) ) { $n = 0; foreach ( $this->rows as $k => $r ) { if ( 1 === (int) $r['prueba'] ) { unset( $this->rows[ $k ] ); $n++; } } return $n; }
		[ $json, $ver, $now, $id ] = $q[1];
		foreach ( $this->rows as $k => $r ) { if ( $r['id'] === (int) $id ) { $this->rows[ $k ]['answers'] = $json; $this->rows[ $k ]['edits']++; $this->rows[ $k ]['updated_at'] = $now; return 1; } }
		return 0;
	}
	public function get_results( $q, $o = null ) { [ $s, $p ] = $q[1]; return array_values( array_filter( $this->rows, static fn( $r ) => $r['survey'] === $s && (int) $r['prueba'] === (int) $p ) ); }
}
$GLOBALS['wpdb'] = new Fake_WPDB();

// Usuarios simulados: móviles que NUNCA deben aparecer en salidas.
$GLOBALS['users'] = array(
	10 => array( 'name' => 'Pedri', 'tel' => '5351110001' ),
	11 => array( 'name' => 'Melany Bestard', 'tel' => '5352220002' ),
	12 => array( 'name' => 'Sin Móvil', 'tel' => '' ),
	13 => array( 'name' => 'Frank Ernesto', 'tel' => '5353330003' ),
	14 => array( 'name' => 'Frank Ernesto', 'tel' => '5354440004' ),
	15 => array( 'name' => 'Ernesto (prueba)', 'tel' => '' ),
);
require CVD_DIR . 'includes/class-cvd-survey.php';
require CVD_DIR . 'includes/class-cvd-survey-mensajeros-def.php';
function get_userdata( $id ) { $u = $GLOBALS['users'][ $id ] ?? null; return $u ? (object) array( 'ID' => $id, 'display_name' => $u['name'] ) : false; }

$def = CVD_Survey_Mensajeros_Def::definition();
$ANON = $def; // el de producción es anónimo; las pruebas de identificación usan la versión con identidad
$def['anonymous'] = false;
$def['roster'] = static function () {
	$o = array();
	foreach ( $GLOBALS['users'] as $id => $u ) { $o[ $id ] = array( 'name' => $u['name'], 'tel_ok' => '' !== $u['tel'], 'excl_default' => false !== stripos( $u['name'], '(prueba)' ) ); }
	return $o;
};
$def['verify'] = static function ( int $uid, string $l4 ): int { $t = $GLOBALS['users'][ $uid ]['tel'] ?? ''; return strlen( $t ) < 4 ? -1 : ( substr( $t, -4 ) === $l4 ? 1 : 0 ); };
$GLOBALS['defs_filter'] = array( 'mensajeros' => $def, 'anonima' => $ANON );

$fails = 0; $count = 0;
function ok( bool $c, string $w ): void { global $fails, $count; $count++; if ( ! $c ) { $fails++; echo "FALLA: $w\n"; } }
$post = new ReflectionMethod( 'CVD_Survey', 'handle_post' ); $post->setAccessible( true );
function hp( $slug, $def, $p, $prueba = false ) { global $post; return $post->invoke( null, $slug, $def, $p, $prueba ); }

/* -------- definición sana */
$qs = CVD_Survey::questions( $def );
ok( count( $qs ) >= 30, 'hay al menos 30 preguntas (' . count( $qs ) . ')' );
foreach ( $qs as $id => $q ) {
	ok( in_array( $q['type'], array( 'single', 'multi', 'text' ), true ), "$id tipo válido" );
	if ( 'text' !== $q['type'] ) { $k = array_column( $q['options'], 'key' ); ok( count( $k ) === count( array_unique( $k ) ) && count( $k ) >= 2, "$id opciones únicas" ); }
}
$secs = array_column( $def['sections'], 'id' );
ok( 9 === count( $secs ), 'nueve secciones' );
foreach ( $def['sections'] as $s ) { ok( (bool) array_filter( $s['questions'], static fn( $q ) => 'text' === $q['type'] ) || 's1' === $s['id'], $s['id'] . ' tiene un texto libre' ); }

/* -------- ruta y estado */
ok( 'encuesta-mensajeros' === CVD_Survey::path( 'mensajeros' ), 'ruta por defecto' );
update_option( 'cvd_survey_mensajeros_ruta', 'Reglas Palla!' );
ok( 'reglas-palla' === CVD_Survey::path( 'mensajeros' ), 'ruta configurable y saneada' );
update_option( 'cvd_survey_mensajeros_ruta', '' );
ok( false === CVD_Survey::is_open( 'mensajeros' ), 'nace cerrada' );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => 'x', 'r' => array() ) );
ok( ! $r['ok'] && 403 === $r['code'], 'cerrada: no guarda' );

/* -------- roster y nombres repetidos */
$ro = CVD_Survey::roster( 'mensajeros' );
ok( ! isset( $ro[15] ) && 5 === count( $ro ), 'la cuenta (prueba) no cuenta por defecto' );
$dn = CVD_Survey::display_names( $ro );
ok( 'Frank Ernesto' === $dn[13] && 'Frank Ernesto (2)' === $dn[14], 'nombres repetidos se distinguen' );
update_option( 'cvd_survey_mensajeros_excluidos', array( 12 ) );
ok( isset( CVD_Survey::roster( 'mensajeros' )[15] ) && ! isset( CVD_Survey::roster( 'mensajeros' )[12] ), 'lista de excluidos guardada manda sobre la de fábrica' );
update_option( 'cvd_survey_mensajeros_excluidos', array( 15 ) );

/* -------- token y enlace */
$t = CVD_Survey::make_token( 'mensajeros', 10, 1900000000 );
ok( 10 === CVD_Survey::check_token( 'mensajeros', $t, 1900000000 ), 'token válido' );
ok( 0 === CVD_Survey::check_token( 'mensajeros', $t, 1900000000 + 15 * 86400 ), 'token vencido' );
ok( 0 === CVD_Survey::check_token( 'mensajeros', preg_replace( '/^10\./', '11.', $t ), 1900000000 ), 'token de otro usuario no vale' );
ok( 0 === CVD_Survey::check_token( 'otra', $t, 1900000000 ), 'token de otra encuesta no vale' );
ok( 0 === CVD_Survey::check_token( 'mensajeros', 'basura', 1900000000 ), 'token basura' );
$k = CVD_Survey::link_key( 'mensajeros', 11 );
ok( 11 === CVD_Survey::check_link_key( 'mensajeros', $k ) && 0 === CVD_Survey::check_link_key( 'mensajeros', '12-' . substr( $k, 3 ) ), 'enlace personal firmado' );

/* -------- identificación */
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 10, 'pin' => '0001' ) );
ok( $r['ok'] && 'Pedri' === $r['name'] && ! $r['answered'], 'nombre + 4 cifras entra' );
$tokP = $r['token'];
ok( false === strpos( json_encode( $r ), '5351110001' ), 'respuesta sin teléfono' );
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 10, 'pin' => '9999' ) );
ok( ! $r['ok'] && 403 === $r['code'], 'cifras malas no entran' );
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 12, 'pin' => '1234' ) );
ok( ! $r['ok'] && false !== strpos( $r['msg'], 'enlace personal' ), 'sin móvil: pide enlace personal' );
for ( $i = 0; $i < 5; $i++ ) { hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 11, 'pin' => '0000' ) ); }
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 11, 'pin' => '0002' ) );
ok( ! $r['ok'] && 429 === $r['code'], 'tras 5 fallos se bloquea esa persona (aunque acierte)' );
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'k' => $k ) );
ok( $r['ok'] && 'Melany Bestard' === $r['name'], 'el enlace personal entra aunque el nombre esté bloqueado por PIN' );
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 15, 'pin' => '0000' ) );
ok( ! $r['ok'], 'persona excluida no entra' );
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'web' => 'http://spam' ) );
ok( $r['ok'] && ! isset( $r['token'] ), 'campo trampa: ok mudo' );

/* -------- guardar: una sola respuesta por persona */
update_option( 'cvd_survey_mensajeros_estado', 'abierta' );
$base = array( 'q1_1' => 'd34', 'q2_1' => 'otra', 'q2_1_txt' => 'Por <b>turnos</b> y distancia', 'q3_1' => array( 'tiempo', 'nosoltar', 'inventada', 'eta', 'cliente', 'horas', 'anios' ), 'q3_2' => 'r50', 'q4_1' => 'n2', 'q5_1' => 'preferido', 'q6_1' => 'h1', 'q8_1' => 'sem2', 'q9_1' => "  Más\n  justicia  " );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokP, 'r' => $base ) );
ok( $r['ok'] && 'nueva' === $r['estado'], 'primera respuesta se guarda' );
$row = $GLOBALS['wpdb']->rows['mensajeros|10|0|'];
$a = json_decode( $row['answers'], true );
ok( 5 === count( $a['q3_1'] ) && ! in_array( 'inventada', $a['q3_1'], true ), 'máximo 5 opciones y sin opciones inventadas' );
ok( 'Por turnos y distancia' === $a['q2_1_txt'], '«Otra» sin etiquetas HTML' );
ok( 'Más justicia' === $a['q9_1'], 'texto con espacios normalizados' );
$base['q3_2'] = 'c70';
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokP, 'r' => $base ) );
ok( $r['ok'] && 'editada' === $r['estado'] && 1 === count( $GLOBALS['wpdb']->rows ), 'segundo envío ACTUALIZA, no duplica' );
ok( 'c70' === json_decode( $GLOBALS['wpdb']->rows['mensajeros|10|0|']['answers'], true )['q3_2'] && 1 === $GLOBALS['wpdb']->rows['mensajeros|10|0|']['edits'], 'la edición quedó' );
$r = hp( 'mensajeros', $def, array( 'act' => 'ident', 'uid' => 10, 'pin' => '0001' ) );
ok( $r['answered'] && 'c70' === ( (array) $r['answers'] )['q3_2'], 'al volver ve su respuesta para editarla' );
$bad = $base; unset( $bad['q2_1'] );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokP, 'r' => $bad ) );
ok( ! $r['ok'] && in_array( 'q2_1', $r['missing'], true ), 'obligatoria que falta se rechaza' );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => 'falso', 'r' => $base ) );
ok( ! $r['ok'] && 401 === $r['code'], 'sin token válido no guarda' );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => CVD_Survey::make_token( 'mensajeros', 15 ), 'r' => $base ) );
ok( ! $r['ok'], 'token de persona excluida no guarda' );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokP, 'r' => array( 'q1_1' => 'x' ) ) );
ok( ! $r['ok'], 'respuesta vacía/ inválida se rechaza' );
// carrera: dos envíos a la vez de quien no tenía fila → el índice único impide la fila doble
$tokM = CVD_Survey::make_token( 'mensajeros', 11 );
hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokM, 'r' => $base ) );
hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokM, 'r' => $base ) );
ok( 2 === count( $GLOBALS['wpdb']->rows ), 'dos personas = dos filas, una cada una' );

/* -------- prueba */
update_option( 'cvd_survey_mensajeros_estado', 'cerrada' );
$r = hp( 'mensajeros', $def, array( 'act' => 'save', 't' => $tokP, 'r' => $base ), true );
ok( $r['ok'] && isset( $GLOBALS['wpdb']->rows['mensajeros|10|1|'] ), 'modo prueba guarda aparte con prueba=1 aunque esté cerrada' );
ok( 1 === CVD_Survey::delete_tests( 'mensajeros' ) && ! isset( $GLOBALS['wpdb']->rows['mensajeros|10|1|'] ) && isset( $GLOBALS['wpdb']->rows['mensajeros|10|0|'] ), 'borrar pruebas no toca las reales' );

/* -------- estadísticas */
update_option( 'cvd_survey_mensajeros_excluidos', array( 15 ) );
$rows = array_map( static fn( $r ) => json_decode( $r['answers'], true ), array_values( $GLOBALS['wpdb']->rows ) );
$st = CVD_Survey::stats( $def, $rows );
ok( 2 === $st['q1_1']['n'], 'n de q1_1' );
$d34 = array_values( array_filter( $st['q1_1']['opciones'], static fn( $o ) => 'd34' === $o['key'] ) )[0];
ok( 2 === $d34['count'] && 100.0 === (float) $d34['pct'], 'conteo y % de q1_1' );
ok( 0 === $st['q1_2']['n'] && 0.0 === (float) $st['q1_2']['opciones'][0]['pct'], 'pregunta sin respuestas: 0 %' );
ok( array( 'Por turnos y distancia', 'Por turnos y distancia' ) === $st['q2_1']['otras'], '«Otra» listada' );
ok( 2 === count( $st['q9_1']['textos'] ), 'textos listados' );
$tiempo = array_values( array_filter( $st['q3_1']['opciones'], static fn( $o ) => 'tiempo' === $o['key'] ) )[0];
ok( 2 === $tiempo['count'], 'multi cuenta cada marca' );
ok( 'Entregar a tiempo | No soltar carreras' === CVD_Survey::answer_label( $qs['q3_1'], array( 'tiempo', 'nosoltar' ) ), 'etiqueta CSV' );
ok( "'=1+1" === CVD_Survey::csv_safe( '=1+1' ) && 'hola' === CVD_Survey::csv_safe( 'hola' ), 'CSV a prueba de fórmulas' );

/* -------- el HTML del formulario no lleva teléfonos */
$m = new ReflectionMethod( 'CVD_Survey', 'form' ); $m->setAccessible( true );
$html = $m->invoke( null, 'mensajeros', $def, '', '' );
ok( false === strpos( $html, '535111' ) && false === strpos( $html, '0001' ), 'el HTML no contiene teléfonos' );
ok( false !== strpos( $html, 'Pedri' ) && false === strpos( $html, 'Ernesto (prueba)' ), 'la lista trae nombres y no la cuenta de prueba' );
ok( 11 === substr_count( $html, 'class="sec"' ), 'identificación + 9 secciones + gracias' );

/* -------- modo anónimo (producción desde 9-dic) */
ok( true === $ANON['anonymous'], 'la encuesta de mensajeros es anónima' );
$GLOBALS['wpdb']->rows = array(); $GLOBALS['transients'] = array();
update_option( 'cvd_survey_anonima_estado', 'cerrada' );
$A = array( 'q1_1' => 'd34', 'q2_1' => 'primero', 'q3_1' => array( 'tiempo' ), 'q3_2' => 'r50', 'q4_1' => 'n2', 'q5_1' => 'no', 'q6_1' => 'h1', 'q8_1' => 'ya' );
$ek1 = str_repeat( 'a1', 16 ); $ek2 = str_repeat( 'b2', 16 );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => $ek1, 'r' => $A ) );
ok( ! $r['ok'] && 403 === $r['code'], 'anónima cerrada: no guarda' );
update_option( 'cvd_survey_anonima_estado', 'abierta' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => $ek1, 'r' => $A ) );
ok( $r['ok'] && 'nueva' === $r['estado'], 'anónima: guarda sin token, sin nombre, sin PIN' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => $ek2, 'r' => $A ) );
ok( $r['ok'] && 'nueva' === $r['estado'] && 2 === count( $GLOBALS['wpdb']->rows ), 'otra persona (otra clave) = fila nueva; nada de «una por IP»' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => $ek1, 'r' => array( 'q3_2' => 'c70' ) + $A ) );
ok( $r['ok'] && 'editada' === $r['estado'] && 2 === count( $GLOBALS['wpdb']->rows ), 'misma clave del navegador = cambia su respuesta, no duplica' );
$r = hp( 'anonima', $ANON, array( 'act' => 'load', 'ek' => $ek1 ) );
ok( $r['ok'] && $r['answered'] && 'c70' === ( (array) $r['answers'] )['q3_2'], 'load devuelve su respuesta para editarla' );
$r = hp( 'anonima', $ANON, array( 'act' => 'load', 'ek' => str_repeat( 'c3', 16 ) ) );
ok( $r['ok'] && ! $r['answered'], 'load con clave desconocida: vacío' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => 'no-valida', 'r' => $A ) );
ok( ! $r['ok'], 'clave del navegador inválida: se rechaza' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => $ek1, 'web' => 'spam', 'r' => $A ) );
ok( $r['ok'] && ! isset( $r['estado'] ) && 2 === count( $GLOBALS['wpdb']->rows ), 'campo trampa: ok mudo y no guarda' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => str_repeat( 'd4', 16 ), 'r' => array( 'q1_0' => 'Solo nombre' ) ) );
ok( ! $r['ok'], 'solo el nombre opcional no cuenta como respuesta' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => str_repeat( 'd4', 16 ), 'r' => array_diff_key( $A, array( 'q2_1' => 1 ) ) ) );
ok( ! $r['ok'] && in_array( 'q2_1', $r['missing'], true ), 'anónima: obligatorias también' );
$r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => str_repeat( 'd4', 16 ), 'r' => $A + array( 'q1_0' => 'Pedri' ) ) );
ok( $r['ok'] && 3 === count( $GLOBALS['wpdb']->rows ), 'nombre opcional se acepta' );
foreach ( $GLOBALS['wpdb']->rows as $row ) { ok( '' !== $row['edit_key'] && false === strpos( $row['edit_key'], 'a1a1' ) && 0 === $row['respondent_id'], 'en la base solo el hash de la clave, nunca la clave ni una persona' ); }
// límite por IP: holgado (no 1 por IP) pero existe
$GLOBALS['transients'] = array(); $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$okn = 0; for ( $i = 0; $i < 70; $i++ ) { $r = hp( 'anonima', $ANON, array( 'act' => 'save', 'ek' => bin2hex( random_bytes( 16 ) ), 'r' => $A ) ); if ( $r['ok'] ) { $okn++; } }
ok( CVD_Survey::ANON_POR_HORA === $okn, 'límite por IP = ' . CVD_Survey::ANON_POR_HORA . ' por hora (pasaron ' . $okn . ')' );
$GLOBALS['wpdb']->rows = array_filter( $GLOBALS['wpdb']->rows, static fn( $r ) => false );
$GLOBALS['wpdb']->rows = array( 'x|0|0|' . $ek1 => array( 'survey' => 'anonima', 'respondent_id' => 0, 'prueba' => 0, 'answers' => json_encode( $A + array( 'q1_0' => 'Ana' ) ), 'edits' => 0, 'created_at' => '2026-12-09 20:00:00', 'updated_at' => '2026-12-09 20:00:00', 'id' => 1, 'edit_key' => $ek1 ), 'x|0|0|y' => array( 'survey' => 'anonima', 'respondent_id' => 0, 'prueba' => 0, 'answers' => json_encode( $A ), 'edits' => 0, 'created_at' => '2026-12-09 21:00:00', 'updated_at' => '2026-12-09 21:00:00', 'id' => 2, 'edit_key' => 'y' ) );
update_option( 'cvd_survey_db', '2' );
$rowsA = CVD_Survey::rows( 'anonima', false );
$stA = CVD_Survey::stats( $ANON, array_map( static fn( $r ) => $r['answers'], $rowsA ) );
ok( 2 === count( $rowsA ) && 2 === $stA['q1_1']['n'] && array( 'Ana' ) === $stA['q1_0']['textos'], 'estadísticas con filas anónimas y nombre opcional' );
$m2 = new ReflectionMethod( 'CVD_Survey', 'form' ); $m2->setAccessible( true );
$h2 = $m2->invoke( null, 'anonima', $ANON, '', '' );
ok( false !== strpos( $h2, 'id="start"' ) && false === strpos( $h2, 'id="uid"' ) && false === strpos( $h2, 'id="pin"' ), 'formulario anónimo: sin lista de nombres ni cifras' );
ok( false !== strpos( $h2, '"anon":true' ), 'config anon en el formulario' );

echo "\n$count comprobaciones, $fails fallos\n";
exit( $fails ? 1 : 0 );
