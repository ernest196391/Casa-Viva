<?php
/** Cron y formularios con métodos reales y dependencias simuladas. Nunca carga WordPress. */
$file = $argv[1] ?? __DIR__ . '/../../wordpress/casa-viva-dropship-core/includes/class-cvd-programa.php';
$source = file_get_contents( $file );
function method_source( string $source, string $name ): string {
	$start = strpos( $source, 'public static function ' . $name . '(' );
	if ( false === $start ) { throw new RuntimeException( 'Método ausente' ); }
	$end = strpos( $source, "\n\t}\n", $start );
	if ( false === $end ) { throw new RuntimeException( 'Frontera ausente' ); }
	return substr( $source, $start, $end + 4 - $start );
}
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function wp_date( $format, $time = null ) { return ( new DateTimeImmutable( $time ? '@' . $time : $GLOBALS['date'], new DateTimeZone( 'America/Havana' ) ) )->format( $format ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_html( $v ) { return esc_attr( $v ); }
function esc_url( $v ) { return esc_attr( $v ); }
function esc_js( $v ) { return addslashes( $v ); }
function sanitize_key( $v ) { return $v; }
function admin_url( $v ) { return 'https://synthetic.invalid/' . $v; }
function wp_nonce_field( ...$v ) { return '<input name="_wpnonce" value="synthetic">'; }
function selected( $a, $b, $echo = false ) { return $a === $b ? ' selected' : ''; }
function current_user_can( $cap ) { return $GLOBALS['authorized']; }
class CVD_Programa_Calc {
	const DEFAULTS = array( 'red1_pct' => .01, 'red2_pct' => .005 );
	static function pct( $v ) { return (string) $v; }
}
class FakeNightlyDb {
	public function prepare( $sql, ...$args ) { return $sql; }
	public function get_var( $sql ) { return $GLOBALS['done']; }
}
eval( 'class ProgrammeHarness {
 const WAIT_OPTION="wait";
 static function t($kind){return "synthetic_".$kind;}
 static $calls=[];
 static function mode(){return $GLOBALS["mode"];}
 static function run(...$a){self::$calls[]=["run",...$a];return 1;}
 static function monthly_run($p){self::$calls[]=["monthly",$p];return $GLOBALS["closed"] ? ["id"=>1] : null;}
 static function close_when_reviewed($p){self::$calls[]=["close",$p];return 0;}
 static function point_adjustments($p){return [];}
 static function maybe_upgrade(){}
 static function report(){return ["mode"=>"sombra","people"=>[],"viewers"=>"","run"=>null];}
 ' . method_source( $source, 'nightly' ) . method_source( $source, 'page' ) . '}' );
$GLOBALS['wpdb'] = new FakeNightlyDb();
$passed = 0;
function check( bool $ok, string $label ): void {
	global $passed;
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	$passed++;
}
function cron_case( string $date, string $mode, bool $done, bool $closed, string $wait, array $expected ): void {
	$GLOBALS['date']=$date; $GLOBALS['mode']=$mode; $GLOBALS['done']=$done; $GLOBALS['closed']=$closed; $GLOBALS['options']=array( 'wait'=>$wait );
	ProgrammeHarness::$calls=[];
	ob_start();
	try { ProgrammeHarness::nightly(); $output=ob_get_contents(); } finally { ob_end_clean(); }
	check( '' === $output, 'El cron no debe producir HTML' );
	check( $expected === ProgrammeHarness::$calls, 'Secuencia diaria/mensual incorrecta' );
}
try {
	cron_case( '2026-11-29 03:30:00', 'no', true, false, '', array() );
	cron_case( '2026-11-29 03:30:00', 'sombra', true, false, '', array() );
	cron_case( '2026-11-29 03:30:00', 'si', false, false, '', array( array( 'run','2026-11','diario',0 ) ) );
	cron_case( '2026-12-02 03:30:00', 'si', true, false, '', array( array( 'monthly','2026-11' ), array( 'close','2026-11' ) ) );
	cron_case( '2026-12-02 03:30:00', 'si', true, true, '', array( array( 'monthly','2026-11' ) ) );
	cron_case( '2026-12-09 03:30:00', 'si', true, false, '2026-11', array( array( 'monthly','2026-11' ), array( 'close','2026-11' ) ) );
	$GLOBALS['authorized']=false; ob_start(); ProgrammeHarness::page(); $html=ob_get_clean();
	check( '' === $html, 'Permiso administrativo obligatorio' );
	$GLOBALS['authorized']=true; ob_start(); ProgrammeHarness::page(); $html=ob_get_clean();
	check( 1 === substr_count( $html, 'Ajustes de puntos' ), 'Ajustes visibles solo una vez en administración' );
	check( false !== strpos( $html, 'value="ajuste_puntos"' ) && false !== strpos( $html, 'name="_wpnonce"' ), 'Formulario reutiliza acción y nonce existentes' );
	echo json_encode( array( 'passed'=>$passed,'failed'=>0 ) ) . "\n";
} catch ( Throwable $e ) {
	echo json_encode( array( 'passed'=>$passed,'failed'=>1,'reason'=>$e->getMessage() ) ) . "\n";
	exit(1);
}
