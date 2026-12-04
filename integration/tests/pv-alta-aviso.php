<?php
/**
 * 3.14.181 · Alta de chofer: Ernesto aprueba con un toque. Correr: wp eval-file pv-alta-aviso.php
 * Enlace firmado (vale / caduca / firma mala) · enviar → revision + WhatsApp a Ernesto · dudas del vehículo → revision (no rechazo)
 * · chofer/hoy da el motivo exacto · aprobar → aprobado · calle «Norte e/ 35 y 35» no se repite.
 */
if ( ! defined( 'CVD_PV_SIN_RED' ) ) { define( 'CVD_PV_SIN_RED', true ); }
$n = 0;
$ok = function ( $c, $q ) use ( &$n ) { if ( ! $c ) { fwrite( STDERR, "FALLA: {$q}\n" ); exit( 1 ); } $n++; };
global $wpdb;
$T = CVD_Triciclub_Db::t( 'choferes' );
update_option( CVD_Pv_Alta_Aviso::PHONES, '5350000001' );
delete_option( CVD_Pv_Alta_Aviso::MANUAL );

CVD_Triciclub_Alta::cuenta( '55577991', 'Chofer Aviso' );
$uid = (int) get_user_by( 'login', 'tc53' . '55577991' )->ID;
$ok( $uid > 0, 'cuenta creada' );
$wpdb->update( $T, array( 'estado' => 'pendiente', 'motivo' => '', 'enviado_at' => null ), array( 'user_id' => $uid ) );

// Enlace firmado
$u = CVD_Pv_Alta_Aviso::url( $uid );
parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q );
$ok( false !== strpos( $u, '/palla/admin/aprobar/' ), 'url del toque' );
$ok( CVD_Pv_Alta_Aviso::valida( $uid, (int) $q['e'], $q['s'] ), 'firma válida' );
$ok( ! CVD_Pv_Alta_Aviso::valida( $uid + 1, (int) $q['e'], $q['s'] ), 'otro chofer = no' );
$ok( ! CVD_Pv_Alta_Aviso::valida( $uid, (int) $q['e'], str_repeat( '0', 32 ) ), 'firma mala = no' );
$ok( ! CVD_Pv_Alta_Aviso::valida( $uid, (int) $q['e'], $q['s'], (int) $q['e'] + 1 ), 'caducado = no' );

// Solo el vehículo falla → revision
$ok( CVD_Triciclub_Alta::solo_vehiculo( array( array( 'que' => 'Carné cubano legible', 'ok' => true, 'nota' => '' ), array( 'que' => 'Foto de un vehículo de verdad', 'ok' => false, 'nota' => 'carro' ) ), 'La foto del triciclo no muestra tu triciclo' ), 'duda del vehículo = decide Ernesto' );
$ok( ! CVD_Triciclub_Alta::solo_vehiculo( array( array( 'que' => 'Carné cubano legible', 'ok' => false, 'nota' => 'no se lee' ), array( 'que' => 'Es un Eléctrico', 'ok' => false, 'nota' => 'se ve: carro' ) ), 'x' ), 'carné ilegible = sigue pidiendo corregir' );
$ok( CVD_Triciclub_Alta::solo_vehiculo( array( array( 'que' => 'Es un Eléctrico', 'ok' => false, 'nota' => 'se ve: carro' ) ), 'x' ), '«Es un …» cuenta como vehículo' );

// chofer/hoy con motivo
$wpdb->update( $T, array( 'motivo' => 'La foto del triciclo no muestra tu triciclo' ), array( 'user_id' => $uid ) );
$r = new WP_REST_Request( 'GET', '/casa-viva/v1/pv/chofer/hoy' );
$r->set_header( 'x-palla-token', CVD_Palla::token_for( $uid ) );
$d = rest_do_request( $r )->get_data();
$ok( 'pendiente' === ( $d['estado'] ?? '' ) && 'La foto del triciclo no muestra tu triciclo' === ( $d['motivo'] ?? '' ) && is_array( $d['falta'] ?? null ), 'chofer/hoy: motivo exacto y lo que falta' );

// Avisar a Ernesto (cola de WhatsApp), una vez por envío
$wpdb->update( $T, array( 'estado' => 'revision', 'enviado_at' => CVD_Triciclub_Db::now() ), array( 'user_id' => $uid ) );
$ok( 1 === CVD_Pv_Alta_Aviso::avisar( $uid, 'alta' ), 'aviso a Ernesto en cola' );
$ok( 0 === CVD_Pv_Alta_Aviso::avisar( $uid, 'alta' ), 'no se repite' );

// Corregir y aprobar
$ok( CVD_Pv_Alta_Aviso::corregir( $uid, 'Foto más clara' ) && 'pendiente' === CVD_Triciclub::chofer_de( $uid )->estado, 'pedir que corrija' );
$wpdb->update( $T, array( 'estado' => 'revision', 'motivo' => '' ), array( 'user_id' => $uid ) );
$ok( CVD_Pv_Alta_Aviso::aprobar( $uid ) && 'aprobado' === CVD_Triciclub::chofer_de( $uid )->estado, 'un toque = aprobado' );

// Limpieza
$wpdb->delete( $T, array( 'user_id' => $uid ) );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $uid );
delete_option( CVD_Pv_Alta_Aviso::PHONES );
echo "OK Pa'llá alta con un toque: {$n} comprobaciones\n";
