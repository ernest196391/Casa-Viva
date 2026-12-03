<?php
/**
 * Pa'llá «entrar con móvil + código» (3-dic-2026): prueba sin red. Correr: wp eval-file palla-entrar.php
 * Móvil desconocido · código mal/bien · móvil del bot → «pide al administrador» · SMS apagado/encendido · panel (código + QR) · enlace por tipo.
 */
if ( ! defined( 'CVD_PV_SIN_RED' ) ) { define( 'CVD_PV_SIN_RED', true ); }
$n = 0;
$ok = function ( $c, $q ) use ( &$n ) { if ( ! $c ) { fwrite( STDERR, "FALLA: {$q}\n" ); exit( 1 ); } $n++; };
global $wpdb;
$wpdb->query( 'DELETE FROM ' . CVD_Triciclub_Db::t( 'codigos' ) );
delete_option( 'cvd_pv_sms_visto' );
$post = function ( $path, $body ) { $r = new WP_REST_Request( 'POST', '/casa-viva/v1/' . $path ); $r->set_header( 'content-type', 'application/json' ); $r->set_body( wp_json_encode( $body ) ); $x = rest_do_request( $r ); return array( $x->get_status(), $x->get_data() ); };

$c = CVD_Triciclub_Alta::cuenta( '55577001', 'Chofer Prueba' );
$uid = (int) ( get_user_by( 'login', 'tc53' . '55577001' )->ID ?? 0 );
$ok( $uid > 0, 'cuenta de chofer creada' );

list( $s, $d ) = $post( 'palla/entrar/codigo', array( 'telefono' => '55500000' ) );
$ok( 404 === $s && 'nuevo' === $d['code'], 'móvil desconocido = 404' );

list( $s, $d ) = $post( 'palla/entrar/codigo', array( 'telefono' => '55577001' ) );
$ok( 200 === $s && false === $d['sms'], 'WhatsApp: código en cola; sms=false sin pasarela' );
list( $s, $d ) = $post( 'palla/entrar/codigo', array( 'telefono' => '55577001', 'canal' => 'sms' ) );
$ok( 409 === $s && 'sin_sms' === $d['code'], 'SMS sin pasarela = «pide al administrador»' );

$cod = $wpdb->get_var( 'SELECT codigo FROM ' . CVD_Triciclub_Db::t( 'codigos' ) . " WHERE canal='whatsapp' ORDER BY id DESC LIMIT 1" );
list( $s, $d ) = $post( 'palla/entrar', array( 'telefono' => '55577001', 'codigo' => '0000' === $cod ? '1111' : '0000' ) );
$ok( 400 === $s && 'wrong' === $d['code'], 'código mal' );
list( $s, $d ) = $post( 'palla/entrar', array( 'telefono' => '55577001', 'codigo' => $cod ) );
$ok( 200 === $s && ! empty( $d['token'] ) && false !== strpos( $d['enlace'], '/palla/chofer/#k=' ), 'código bien: token y enlace de chofer' );
$ok( CVD_Palla::verify( $d['token'] ) === $uid, 'el token vale para ese usuario' );

// Móvil del bot
$bot = CVD_Triciclub::telefono( substr( preg_replace( '/\D+/', '', (string) get_option( 'cvd_tc_telefono', CVD_Triciclub::TELEFONO ) ), -8 ) );
$ok( CVD_Palla::es_movil_del_bot( $bot ), 'detecta el móvil del bot' );
$ok( ! CVD_Palla::es_movil_del_bot( '55577001' ), 'otro móvil no es del bot' );
$buid = wp_insert_user( array( 'user_login' => 'tc' . $bot, 'user_pass' => wp_generate_password(), 'role' => CVD_Triciclub_Alta::ROL ) );
if ( is_wp_error( $buid ) ) { $buid = (int) get_user_by( 'login', 'tc' . $bot )->ID; }
update_user_meta( $buid, 'cvd_tc_telefono', $bot );
$antes = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . CVD_Triciclub_Db::t( 'codigos' ) );
list( $s, $d ) = $post( 'palla/entrar/codigo', array( 'telefono' => substr( $bot, -8 ) ) );
$ok( 409 === $s && 'admin' === $d['code'] && false !== stripos( $d['message'], 'administrador' ), 'móvil del bot sin SMS = pide al administrador' );
$ok( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . CVD_Triciclub_Db::t( 'codigos' ) ) === $antes, 'no se encola nada para el bot' );

// Con pasarela de SMS viva
update_option( 'cvd_pv_sms_visto', time(), false );
list( $s, $d ) = $post( 'palla/entrar/codigo', array( 'telefono' => substr( $bot, -8 ) ) );
$ok( 200 === $s && 'sms' === $d['canal'] && true === $d['sms'], 'móvil del bot con pasarela = por SMS' );
delete_option( 'cvd_pv_sms_visto' );

// Panel: código + enlace
wp_set_current_user( 0 );
$ok( ! CVD_Triciclub_Alta::puede_panel(), 'el panel exige administrador' );
$r = CVD_Palla_Entrar::dar_acceso( $buid );
$ok( ! empty( $r['codigo'] ) && 4 === strlen( $r['codigo'] ) && false !== strpos( $r['enlace'], '#k=' ), 'panel da código y enlace' );
list( $s, $d ) = $post( 'palla/entrar', array( 'telefono' => $bot, 'codigo' => $r['codigo'] ) );
$ok( 200 === $s && ! empty( $d['token'] ), 'el código del panel entra (aunque sea el móvil del bot)' );
$ok( 0 === count( $wpdb->get_results( 'SELECT id FROM ' . CVD_Triciclub_Db::t( 'codigos' ) . " WHERE canal='panel' AND enviado_at IS NULL" ) ), 'panel: nada por mandar' );
$ok( count( CVD_Palla_Entrar::gente( 'Chofer Prueba' ) ) >= 1, 'el panel lista al chofer' );
echo "OK Pa'llá entrar: {$n} comprobaciones\n";
