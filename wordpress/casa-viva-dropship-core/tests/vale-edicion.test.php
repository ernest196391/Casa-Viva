<?php
// Pruebas de «editar el vale con el pedido ya con el mensajero» (fases, permisos por rol, lista blanca de la gestora, texto de solicitudes).
// WordPress simulado. Se corre con: php tests/vale-edicion.test.php (código 1 si algo falla).
define( 'ABSPATH', __DIR__ . '/' );
$fails = 0; $n = 0;
function check( string $name, $got, $want ): void {
	global $fails, $n; $n++;
	if ( $got !== $want ) { $fails++; echo "FALLA: {$name}\n  obtuve: " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  quería: " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}
if ( ! function_exists( 'mb_strtolower' ) ) { function mb_strtolower( $s ) { return strtr( strtolower( $s ), array( 'Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú' ) ); } }
function absint( $v ) { return abs( (int) $v ); }
class WP_Error { function __construct( public $code = '', public $message = '', public $d = array() ) {} }
require_once __DIR__ . '/../includes/class-cvd-vale-edicion.php';
require_once __DIR__ . '/../includes/class-cvd-gestora-pedidos.php';

// ---- fases
$P = 'CVD_Vale_Edicion::phase';
check( 'tienda: sin asignar', CVD_Vale_Edicion::phase( 'processing', '', 'unassigned', false ), 'store' );
check( 'tienda: aceptado', CVD_Vale_Edicion::phase( 'processing', 'preparing', 'accepted', false ), 'store' );
check( 'mensajero: picked_up', CVD_Vale_Edicion::phase( 'processing', 'with_courier', 'picked_up', false ), 'courier' );
check( 'mensajero: en camino', CVD_Vale_Edicion::phase( 'processing', '', 'handed_over', false ), 'courier' );
check( 'mensajero: incidencia', CVD_Vale_Edicion::phase( 'processing', '', 'incident', false ), 'courier' );
check( 'mensajero: operación con_mensajero', CVD_Vale_Edicion::phase( 'on-hold', 'with_courier', 'assigned', false ), 'courier' );
check( 'cerrado: entregado', CVD_Vale_Edicion::phase( 'processing', '', 'delivered', false ), 'final' );
check( 'cerrado: completado', CVD_Vale_Edicion::phase( 'completed', '', 'closed', false ), 'final' );
check( 'cerrado: cancelado WC', CVD_Vale_Edicion::phase( 'cancelled', '', 'unassigned', false ), 'final' );
check( 'cerrado: operación entregada', CVD_Vale_Edicion::phase( 'processing', 'delivered', 'picked_up', false ), 'final' );
check( 'recogida abierta = tienda', CVD_Vale_Edicion::phase( 'processing', '', 'unassigned', true ), 'store' );
check( 'recogida completada = cerrado', CVD_Vale_Edicion::phase( 'completed', '', 'unassigned', true ), 'final' );
check( 'fallido = cerrado', CVD_Vale_Edicion::phase( 'processing', '', 'failed', false ), 'final' );

// ---- alcance por rol
check( 'gestora/courier', CVD_Vale_Edicion::scope( 'courier', 'gestora' ), array( 'contact' => true, 'money' => true, 'items' => false, 'request' => true ) );
check( 'gestora/store', CVD_Vale_Edicion::scope( 'store', 'gestora' ), array( 'contact' => true, 'money' => true, 'items' => true, 'request' => false ) );
check( 'staff/courier directo', CVD_Vale_Edicion::scope( 'courier', 'staff' ), array( 'contact' => true, 'money' => true, 'items' => true, 'request' => false ) );
check( 'admin/courier directo', CVD_Vale_Edicion::scope( 'courier', 'admin' )['items'], true );
check( 'staff/final cerrado', CVD_Vale_Edicion::scope( 'final', 'staff' )['contact'], false );
check( 'gestora/final cerrado', CVD_Vale_Edicion::scope( 'final', 'gestora' )['contact'], false );
check( 'admin/final solo contacto', CVD_Vale_Edicion::scope( 'final', 'admin' ), array( 'contact' => true, 'money' => false, 'items' => false, 'request' => false ) );
check( 'admin/cancelado cerrado', CVD_Vale_Edicion::scope( 'final', 'admin', true )['contact'], false );

// ---- resumen y texto
check( 'resumen 1', CVD_Vale_Edicion::summary( array( 'Dirección' ) ), 'dirección' );
check( 'resumen 3', CVD_Vale_Edicion::summary( array( 'Dirección', 'Productos', 'Total a cobrar' ) ), 'dirección, productos y total a cobrar' );
check( 'resumen vacío', CVD_Vale_Edicion::summary( array() ), '' );
check( 'solicitud texto', CVD_Vale_Edicion::request_text( array( array( 'name' => 'Bata', 'from' => 1, 'to' => 3 ), array( 'name' => 'Toalla', 'from' => 2, 'to' => 0 ) ), array( array( 'name' => 'Cojín', 'qty' => 2 ) ), 'otra bata' ), 'Bata: 1 → 3; Quitar Toalla; Añadir 2× Cojín; Pide: otra bata' );

// ---- gestora: bloqueos
$base = array( 'mine' => true, 'status' => 'processing', 'operation' => 'with_courier', 'stage' => 'picked_up', 'pickup' => false, 'payment_kind' => 'cash_usd', 'reserva' => false, 'commission_status' => 'pending', 'payout' => false, 'ledger_settled' => false );
$G = 'CVD_Gestora_Pedidos::block_reason';
check( 'gestora cambia con mensajero', CVD_Gestora_Pedidos::block_reason( 'cambiar', $base ), '' );
check( 'gestora cambia en camino', CVD_Gestora_Pedidos::block_reason( 'cambiar', array( 'stage' => 'handed_over' ) + $base ), '' );
check( 'gestora cambia contacto aunque sea Zelle', CVD_Gestora_Pedidos::block_reason( 'cambiar', array( 'payment_kind' => 'zelle' ) + $base ), '' );
check( 'gestora cambia contacto con comisión pagada', CVD_Gestora_Pedidos::block_reason( 'cambiar', array( 'commission_status' => 'paid' ) + $base ), '' );
check( 'gestora entregado: cerrado', CVD_Gestora_Pedidos::block_reason( 'cambiar', array( 'stage' => 'delivered', 'operation' => '' ) + $base ) !== '', true );
check( 'gestora cancelado: cerrado', CVD_Gestora_Pedidos::block_reason( 'cambiar', array( 'status' => 'cancelled' ) + $base ), 'Este pedido ya está cancelado.' );
check( 'gestora ajeno', CVD_Gestora_Pedidos::block_reason( 'cambiar', array( 'mine' => false ) + $base ), 'Ese pedido no está entre los tuyos.' );
check( 'gestora NO cancela con mensajero', strpos( CVD_Gestora_Pedidos::block_reason( 'cancelar', $base ), 'mensajero ya recogió' ) !== false, true );
check( 'gestora cancela en tienda', CVD_Gestora_Pedidos::block_reason( 'cancelar', array( 'stage' => 'assigned', 'operation' => 'preparing' ) + $base ), '' );
check( 'gestora cancela: prepago frena', CVD_Gestora_Pedidos::block_reason( 'cancelar', array( 'stage' => 'assigned', 'operation' => '', 'payment_kind' => 'zelle' ) + $base ) !== '', true );

// ---- gestora: lista blanca
$lines = array( 11 => 2, 12 => 1 );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'address' => 'Calle 1', 'note' => 'x', 'lines' => array( array( 'itemId' => 11, 'qty' => 2 ), array( 'itemId' => 12, 'qty' => 1 ) ) ), false, $base );
check( 'courier: contacto directo', $w['data'], array( 'address' => 'Calle 1', 'note' => 'x' ) );
check( 'courier: sin solicitud si no cambia productos', $w['solicitud'], null );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'lines' => array( array( 'itemId' => 11, 'qty' => 4 ), array( 'itemId' => 12, 'qty' => 0 ) ), 'requestText' => 'otra bata', 'add' => array( array( 'wooId' => 9, 'qty' => 2 ) ) ), false, $base );
check( 'courier: productos → solicitud', $w['solicitud'], array( 'lines' => array( 11 => 4, 12 => 0 ), 'adds' => array( array( 'wooId' => 9, 'qty' => 2 ) ), 'text' => 'otra bata' ) );
check( 'courier: productos NO directos', $w['data'], array() );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'paymentKind' => 'cash_cup', 'changeRequired' => array( array( 'amount' => 5, 'currency' => 'USD' ) ) ), false, $base );
check( 'courier: pago y vuelto directos', $w['data'], array( 'changeRequired' => array( array( 'amount' => 5, 'currency' => 'USD' ) ), 'paymentKind' => 'cash_cup' ) );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'paymentKind' => 'cash_cup' ), false, array( 'payment_kind' => 'zelle' ) + $base );
check( 'courier: pago frenado con Zelle', $w['error'] !== '', true );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'locality' => 'Playa' ), false, $base );
check( 'zona/municipio sigue siendo de la tienda', $w['error'] !== '', true );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'lines' => array( array( 'itemId' => 99, 'qty' => 1 ) ) ), false, $base );
check( 'línea ajena', $w['error'] !== '', true );
// tienda: como siempre
$store = array( 'stage' => 'assigned', 'operation' => 'preparing' ) + $base;
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'lines' => array( array( 'itemId' => 11, 'qty' => 1 ) ) ), false, $store );
check( 'tienda: bajar directo', $w['data'], array( 'lines' => array( array( 'itemId' => 11, 'qty' => 1 ) ) ) );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'lines' => array( array( 'itemId' => 11, 'qty' => 5 ) ) ), false, $store );
check( 'tienda: subir no', $w['error'] !== '', true );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'add' => array( array( 'wooId' => 9 ) ) ), false, $store );
check( 'tienda: añadir no', $w['error'] !== '', true );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'lines' => array( array( 'itemId' => 11, 'qty' => 1 ) ) ), false, array( 'payment_kind' => 'zelle' ) + $store );
check( 'tienda: prepago frena productos', $w['error'] !== '', true );
$w = CVD_Gestora_Pedidos::whitelist( $lines, array( 'lines' => array( array( 'itemId' => 11, 'qty' => 0 ), array( 'itemId' => 12, 'qty' => 0 ) ) ), false, $store );
check( 'tienda: no queda vacío', $w['error'] !== '', true );

echo $fails ? "\n{$fails} de {$n} pruebas fallaron.\n" : "OK: {$n} pruebas.\n";
exit( $fails ? 1 : 0 );
