<?php
define( 'CVD_VENTANA_TEST', 1 );
require_once __DIR__ . '/../includes/class-cvd-ventana-yo-rules.php';
$fails = 0;
function ok( $c, $m ) { global $fails; echo ( $c ? 'ok   ' : 'FAIL ' ), $m, "\n"; if ( ! $c ) { $fails++; } }
$R = 'CVD_Ventana_Yo_Rules';
$s = $R::fresh( '2026-12-09 18:00:00' );
// solo grupo
$s1 = $R::register( $s, array( 'user' => 1, 'source' => 'whatsapp_group', 'at' => 100.5 ) );
$s1 = $R::register( $s1, array( 'user' => 2, 'source' => 'whatsapp_group', 'at' => 101.5 ) );
$s1 = $R::register( $s1, array( 'user' => 1, 'source' => 'whatsapp_group', 'at' => 103 ) );
ok( count( $s1['cands'] ) === 2, 'grupo: el «Yo» repetido no se apunta dos veces' );
ok( 'open' === $R::phase( $s1, 105, 110 ), 'grupo: dentro de la ventana = open' );
ok( 'resolve' === $R::phase( $s1, 110.1, 110 ), 'grupo: al cerrar con candidatos = resolve' );
$r = $R::rank( $s1['cands'], array() );
ok( 1 === $r[0]['user'], 'grupo: sin historial gana el primero' );
// solo app
$s2 = $R::register( $s, array( 'user' => 7, 'source' => 'palla', 'at' => 100.2 ) );
$r = $R::rank( $s2['cands'], array( 7 => 0.1 ) );
ok( 7 === $r[0]['user'] && 1 === count( $r ), 'app: un solo candidato gana aunque tenga poco cumplimiento' );
// mixto: app primero pero poco fiable, grupo segundo muy fiable
$s3 = $R::register( $s, array( 'user' => 7, 'source' => 'palla', 'at' => 100.2 ) );
$s3 = $R::register( $s3, array( 'user' => 1, 'source' => 'whatsapp_group', 'at' => 101.5 ) );
$r = $R::rank( $s3['cands'], array( 7 => 0.2, 1 => 0.95 ) );
ok( 1 === $r[0]['user'] && 7 === $r[1]['user'], 'mixto: 50 % rapidez + 50 % cumplimiento; el otro queda de reserva' );
// simultáneos: misma hora, mismo cumplimiento → el que se apuntó antes (seq)
$s4 = $R::register( $s, array( 'user' => 3, 'source' => 'palla', 'at' => 100.5 ) );
$s4 = $R::register( $s4, array( 'user' => 4, 'source' => 'whatsapp_group', 'at' => 100.5 ) );
$r = $R::rank( $s4['cands'], array( 3 => 0.5, 4 => 0.5 ) );
ok( 3 === $r[0]['user'], 'simultáneos: empate → el que llegó primero' );
// sin candidatos: lo de siempre
ok( 'none' === $R::phase( $s, 120, 110 ), 'sin candidatos al cerrar = none (primero gana al instante)' );
// hora del grupo
ok( abs( $R::group_time( 100.0, 105.0, 99.0 ) - 100.5 ) < 1e-9, 'hora grupo = WhatsApp + 0,5 s' );
ok( 105.0 === $R::group_time( 200.0, 105.0, 99.0 ), 'hora grupo nunca en el futuro' );
ok( abs( $R::reliability( 0, 0 ) - 0.5 ) < 1e-9, 'nuevo = neutral 0,5' );
ok( $R::reliability( 10, 0 ) > $R::reliability( 10, 5 ), 'soltar baja el cumplimiento' );
// reserva: orden completo
$s5 = $s; foreach ( array( 1 => 100.1, 2 => 100.2, 3 => 100.3 ) as $u => $t ) { $s5 = $R::register( $s5, array( 'user' => $u, 'source' => 'whatsapp_group', 'at' => $t ) ); }
$r = $R::rank( $s5['cands'], array() );
ok( array( 1, 2, 3 ) === array_column( $r, 'user' ), 'reserva en orden: si el ganador suelta, pasa al 2.º' );
exit( $fails ? 1 : 0 );
