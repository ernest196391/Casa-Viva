<?php
/**
 * Pedido #13702: producto $0.00 + mensajería CUP. Un 0 explícito no es «cifra desconocida».
 * php wordpress/casa-viva-dropship-core/tests/palla-cobro-cero.test.php
 */
define( 'ABSPATH', __DIR__ );

$fails = 0;
function ok( $c, $m ) {
	global $fails;
	echo ( $c ? 'ok   ' : 'FAIL ' ), $m, "\n";
	if ( ! $c ) {
		$fails++;
	}
}

function absint( $value ): int { return abs( (int) $value ); }
function sanitize_key( $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }

class WC_Order {
	public array $meta = array();
	public float $total = 0.0;
	public function get_total() { return $this->total; }
	public function get_meta( $key, $single = true ) { return $this->meta[ $key ] ?? ''; }
}

require_once __DIR__ . '/../includes/class-cvd-cuban-checkout.php';
require_once __DIR__ . '/../includes/class-cvd-messenger-delivered-link.php';
require_once __DIR__ . '/../includes/class-cvd-tarjeta-carrera.php';

ok( 0.0 === CVD_Cuban_Checkout::payment_amount( 0.0, 1.0, 'USD' ), 'payment_amount: $0 USD explícito → 0.0, no null' );
ok( 0.0 === CVD_Cuban_Checkout::payment_amount( 0.0, 0.0, 'CUP' ), 'payment_amount: $0 CUP no pide tasa' );
ok( null === CVD_Cuban_Checkout::payment_amount( 36.0, 0.0, 'CUP' ), 'payment_amount: 36 USD sin tasa sigue null' );
ok( 28260.0 === CVD_Cuban_Checkout::payment_amount( 36.0, 785.0, 'CUP' ), 'payment_amount: COD CUP normal no cambia' );

$cash0 = array( 'kind' => 'cash_usd', 'label' => 'Efectivo USD', 'currency' => 'USD', 'amount' => 0.0, 'prepaid' => false );
$a = CVD_Messenger_Delivered_Link::default_amounts( $cash0, 0.0 );
ok( 0.0 === $a['usd'] && ! empty( $a['known'] ) && empty( $a['prepaid'] ), 'default_amounts: efectivo $0 es known' );

$cup_missing = array( 'kind' => 'cash_cup', 'label' => 'Efectivo CUP', 'currency' => 'CUP', 'amount' => null, 'prepaid' => false );
$a = CVD_Messenger_Delivered_Link::default_amounts( $cup_missing, 36.0 );
ok( 0.0 === $a['cup'] && empty( $a['known'] ), 'default_amounts: CUP sin tasa sigue unknown' );

$cup0 = array( 'kind' => 'cash_cup', 'label' => 'Efectivo CUP', 'currency' => 'CUP', 'amount' => 0.0, 'prepaid' => false );
$a = CVD_Messenger_Delivered_Link::default_amounts( $cup0, 0.0 );
ok( ! empty( $a['known'] ), 'default_amounts: CUP 0 explícito es known' );

$zelle = array( 'kind' => 'zelle', 'label' => 'Zelle', 'currency' => 'USD', 'amount' => 37.44, 'prepaid' => true );
$a = CVD_Messenger_Delivered_Link::default_amounts( $zelle, 36.0 );
ok( ! empty( $a['prepaid'] ) && ! empty( $a['known'] ), 'default_amounts: Zelle prepaid known' );

$cod = array( 'kind' => 'cash_usd', 'label' => 'Efectivo USD', 'currency' => 'USD', 'amount' => 95.0, 'prepaid' => false );
$a = CVD_Messenger_Delivered_Link::default_amounts( $cod, 95.0 );
ok( 95.0 === $a['usd'] && ! empty( $a['known'] ), 'default_amounts: COD 95 USD igual' );

class CVD_Cuban_Checkout_Stub {
	public static function order_payment( $order ): ?array {
		$p = $order->get_meta( '_cvt_payment', true );
		return is_array( $p ) ? $p : null;
	}
	public static function order_assembly( $order ): ?array { return null; }
}
// money_plan llama CVD_Cuban_Checkout::order_payment. El checkout real lee metas; preparamos el pedido como producción.
function pedido_cero( array $payment, float $total, $fee ): WC_Order {
	$o = new WC_Order();
	$o->total = $total;
	$o->meta['_cvd_payment_kind'] = $payment['kind'];
	$o->meta['_cvd_payment_amount'] = null === $payment['amount'] ? '' : (string) $payment['amount'];
	$o->meta['_cvd_payment_usd'] = $total;
	$o->meta['_cvd_payment_factor'] = ( null === $payment['amount'] ) ? 0 : ( 'CUP' === ( $payment['currency'] ?? '' ) ? 785 : 1 );
	if ( null !== $fee && '' !== (string) $fee ) { $o->meta['_cvd_shipping_fee_cup'] = $fee; }
	return $o;
}

$o = pedido_cero( $cash0, 0.0, 8000 );
$plan = CVD_Tarjeta_Carrera::money_plan( $o );
ok( empty( $plan['unknown'] ) && ! empty( $plan['zero'] ) && empty( $plan['prepaid'] ), '#13702: unknown=false, zero=true' );
ok( 'Solo mensajería: 8.000 CUP' === CVD_Tarjeta_Carrera::door_short( $plan ), '#13702: chargeShort cobra solo mensajería' );
ok( false !== strpos( CVD_Tarjeta_Carrera::door_charge( $plan ), 'Producto pagado ($0)' ) && false !== strpos( CVD_Tarjeta_Carrera::door_charge( $plan ), '8.000 CUP' ), '#13702: frase de producto pagado + mensajería' );
ok( false === strpos( CVD_Tarjeta_Carrera::door_short( $plan ), 'Pregunta' ), '#13702: nunca Pregunta' );
ok( 'Solo mensajería · 8.000 CUP' === CVD_Tarjeta_Carrera::offer_collect( $plan ), '#13702: oferta Solo mensajería' );

$o = pedido_cero( $cash0, 0.0, 0 );
$plan = CVD_Tarjeta_Carrera::money_plan( $o );
ok( empty( $plan['unknown'] ) && ! empty( $plan['zero'] ), 'todo $0: zero, no unknown' );
ok( 'Sin cobro en puerta' === CVD_Tarjeta_Carrera::door_short( $plan ), 'todo $0: Sin cobro en puerta' );
ok( false !== strpos( CVD_Tarjeta_Carrera::door_charge( $plan ), 'Ya pagado ($0)' ), 'todo $0: Ya pagado ($0)' );
ok( 'Ya pagado ($0)' === CVD_Tarjeta_Carrera::offer_collect( $plan ), 'todo $0: oferta Ya pagado ($0)' );

$o = pedido_cero( $cash0, 0.0, '' );
$plan = CVD_Tarjeta_Carrera::money_plan( $o );
ok( ! empty( $plan['zero'] ) && empty( $plan['fee_known'] ), '$0 con mensajería sin tarifa: fee no confirmada' );
ok( 'Mensajería por confirmar' === CVD_Tarjeta_Carrera::door_short( $plan ), '$0 sin tarifa: no dice Sin cobro en puerta' );
ok( false !== strpos( CVD_Tarjeta_Carrera::door_charge( $plan ), 'Mensajería por confirmar' ), '$0 sin tarifa: pide confirmar la mensajería' );

$o = pedido_cero( $cod, 95.0, 1800 );
$plan = CVD_Tarjeta_Carrera::money_plan( $o );
ok( empty( $plan['unknown'] ) && empty( $plan['zero'] ), 'COD 95 USD: ni unknown ni zero' );
ok( '95 USD' === CVD_Tarjeta_Carrera::door_short( $plan ), 'COD 95 USD: chargeShort 95 USD' );

$o = pedido_cero( $cup_missing, 36.0, 1800 );
$plan = CVD_Tarjeta_Carrera::money_plan( $o );
ok( ! empty( $plan['unknown'] ) && empty( $plan['zero'] ), 'CUP sin tasa: unknown se mantiene' );
ok( 'Pregunta' === CVD_Tarjeta_Carrera::door_short( $plan ), 'CUP sin tasa: Pregunta' );

$o = pedido_cero( $zelle, 36.0, 1800 );
$plan = CVD_Tarjeta_Carrera::money_plan( $o );
ok( ! empty( $plan['prepaid'] ) && empty( $plan['unknown'] ) && empty( $plan['zero'] ), 'Zelle: prepaid, no zero' );
ok( 'Nada' === CVD_Tarjeta_Carrera::door_short( $plan ), 'Zelle: Nada' );

$o = new WC_Order();
$o->total = 0.0;
$o->meta['_cvd_payment_kind'] = 'cash_usd';
$o->meta['_cvd_payment_amount'] = '0.00';
$o->meta['_cvd_payment_usd'] = 0.0;
$pay = CVD_Cuban_Checkout::order_payment( $o );
ok( is_array( $pay ) && 0.0 === (float) $pay['amount'], 'order_payment serializa amount 0.00 como 0, no null ni vacío' );

$api = file_get_contents( __DIR__ . '/../includes/class-cvd-palla-api.php' );
ok( str_contains( $api, "'zero'        => (bool) \$plan['zero']" ), 'API manda zero explícito' );
ok( str_contains( $api, "'productUsd'  => \$product_usd" ), 'API manda productUsd numérico' );
ok( str_contains( $api, "'amountDue'   => \$plan['unknown'] ? null" ), 'API: amountDue null solo si unknown' );

$js = file_get_contents( __DIR__ . '/../assets/palla/app.js' );
ok( str_contains( $js, 'function cifraFalta' ), 'app.js distingue cifra faltante de $0' );
ok( ! str_contains( $js, 'mm.unknown && !mm.prepaid' ), 'app.js ya no bloquea Entregado solo por unknown+!prepaid' );

$core = file_get_contents( __DIR__ . '/../casa-viva-dropship-core.php' );
ok( str_contains( $core, "CVD_VERSION', '3.17.4'" ), 'Core 3.17.4' );

exit( $fails ? 1 : 0 );
