<?php
/** Métodos reales con dependencias simuladas; nunca carga WordPress ni conecta una DB. */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
$source = $argv[1] ?? __DIR__ . '/../../wordpress/casa-viva-dropship-core/includes/class-cvd-payouts.php';
$math = $argv[2] ?? __DIR__ . '/../../wordpress/casa-viva-dropship-core/includes/class-cvd-payout-math.php';
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', $v ) ); }
function get_userdata( $id ) { return false; }
function current_time( ...$args ) { return '2026-11-29 12:00:00'; }
function get_current_user_id() { return 99; }
function wc_get_order( $id ) { return $GLOBALS['order']; }
function clean_post_cache( $id ) {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function do_action( ...$args ) { $GLOBALS['hooks'][] = $args; }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_attr( $v ) { return esc_html( $v ); }
function esc_url( $v ) { return esc_html( $v ); }
function get_date_from_gmt( $v, $format ) { return '29/11/2026 12:00'; }
function number_format_i18n( $v, $decimals = 0 ) { return number_format( $v, $decimals, ',', '.' ); }
function wp_nonce_field( ...$args ) { echo '<input name="cvd_payout_admin_nonce" value="synthetic">'; }
class WP_Error {
 public $code; public $message;
 function __construct( $code, $message ) { $this->code=$code; $this->message=$message; }
 function get_error_code() { return $this->code; }
 function get_error_message() { return $this->message; }
}
class CVD_Payout_Pay_Page { static function url( $id ) { return 'https://synthetic.invalid/pago/' . $id; } }
class SyntheticCashOrder {
 public $meta = array( '_cvd_payout_id'=>17, '_cvd_owner_user_id'=>23 );
 function get_meta( $key, $single = true ) { return $this->meta[$key] ?? ''; }
 function update_meta_data( $key, $value ) { $this->meta[$key]=$value; }
 function save() {}
}
class CVD_Commissions { static function mark_paid( $id ) { $GLOBALS['order']->meta['_cvd_commission_status']='paid'; } }
class SyntheticCashDb {
 public $prefix='synthetic_'; public $row; public $events=[]; public $queries=[];
 function prepare( $sql, ...$args ) { return $sql; }
 function get_var( $sql ) { $this->queries[]=$sql; return 1; }
 function query( $sql ) { $this->queries[]=$sql; return 1; }
 function get_row( $sql, $format ) { return $this->row; }
 function get_col( $sql ) { return array(777); }
 function get_results( $sql, $format ) { return array(); }
 function update( $table, $data, $where ) { $this->row=array_merge($this->row,$data); return 1; }
 function insert( $table, $data ) { $this->events[]=$data; return 1; }
}
require $math;
require $source;
$passed=0;
function check( bool $condition, string $message ) { global $passed; if(!$condition)throw new RuntimeException($message); $passed++; }
function fixture( string $kind, string $method='cash' ) {
 global $wpdb;
 $wpdb=new SyntheticCashDb(); $GLOBALS['order']=new SyntheticCashOrder(); $GLOBALS['hooks']=[];
 $wpdb->row=array('id'=>17,'owner_user_id'=>23,'status'=>'approved','pay_method'=>$kind,'method'=>$method,'amount'=>'2','currency'=>'USD','commission_usd'=>'2','commission_cup'=>'100','details'=>json_encode(array('lines'=>array(array('usd'=>2,'cup'=>100,'rate'=>50)),'debts'=>array())),'reference'=>'','proof_attachment_id'=>0,'requested_at'=>'2026-11-29 11:00:00','created_at'=>'2026-11-29 11:00:00','paid_at'=>null,'paid_by'=>0,'received_at'=>null);
 return $wpdb;
}
try {
 foreach(array('cash_cup','cash_usd','mixed','') as $kind){
  $db=fixture($kind);
  check(true === CVD_Payouts::transition(17,'pay'), 'Efectivo sin referencia: '.$kind);
  check('paid' === $db->row['status'] && 'Efectivo listo en la tienda' === $db->row['reference'], 'Estado listo y referencia documental');
  check(null === $db->row['received_at'] && 99 === $db->row['paid_by'], 'No simula recogida y conserva actor');
  check(1 === count($db->events) && 'Efectivo listo en la tienda' === json_decode($db->events[0]['metadata'],true)['reference'], 'Un evento con referencia');
  check(CVD_Payouts::transition(17,'pay') instanceof WP_Error && 1 === count($db->events), 'Reintento no duplica');
  check(in_array('COMMIT',$db->queries,true) && in_array('SELECT RELEASE_LOCK(%s)',$db->queries,true), 'Conserva commit y liberación');
 }
 foreach(array(array('transfer','cash'),array('','transfermovil'),array('','transferencia'),array('other','cash'),array('desconocido','cash')) as [$kind,$method]){
  $db=fixture($kind,$method); $r=CVD_Payouts::transition(17,'pay');
  check($r instanceof WP_Error && 'cvd_payout_action' === $r->code,'No efectivo sigue exigiendo referencia');
  check('approved' === $db->row['status'] && !$db->events && in_array('ROLLBACK',$db->queries,true),'Error sin cambio y rollback');
 }
 $db=fixture('transfer','transfermovil');
 check(true === CVD_Payouts::transition(17,'pay','REF-SYNTHETIC') && 'REF-SYNTHETIC' === $db->row['reference'],'Transferencia conserva referencia suministrada');
 $render=new ReflectionMethod(CVD_Payouts::class,'render_history');$render->setAccessible(true);
 foreach(array('cash_cup','cash_usd','mixed','') as $kind){
  $db=fixture($kind);$html=$render->invoke(null,array($db->row),true);
  check(str_contains($html,'Listo para recoger') && !str_contains($html,'cvd_payment_reference') && !str_contains($html,'cvd_payment_proof'),'Efectivo sin formulario bancario');
  check(str_contains($html,'cvd_payout_admin_nonce') && str_contains($html,'value="reject" formnovalidate'),'Nonce y rechazo sin validación bancaria');
 }
 $db=fixture('transfer','transfermovil');$html=$render->invoke(null,array($db->row),true);
 check(str_contains($html,'Referencia bancaria" required') && str_contains($html,'value="reject" formnovalidate'),'Transferencia requiere referencia y permite rechazar');
 check(!str_contains($render->invoke(null,array($db->row),false),'cvd_admin_payout_action'),'Vista gestora no muestra acciones administrativas');
 // 3.14.178: quién marcó y cuándo.
 $db=fixture('cash_usd'); CVD_Payouts::transition(17,'pay'); $meta=json_decode($db->events[0]['metadata'],true);
 check(99===$meta['marcado_por_id'] && true===$meta['sin_referencia'] && !empty($meta['marcado_en']),'Evento anota quién marcó y que fue sin referencia');
 check(99===$db->events[0]['actor_user_id'] && 99===$db->row['paid_by'] && '2026-11-29 12:00:00'===$db->row['paid_at'],'Actor y hora en la liquidación');
 $db=fixture('transfer','transfermovil'); CVD_Payouts::transition(17,'pay','REF-SYNTHETIC'); $meta=json_decode($db->events[0]['metadata'],true);
 check(false===$meta['sin_referencia'] && 99===$meta['marcado_por_id'],'Transferencia con referencia: sin_referencia falso');
 $db=fixture('cash_usd'); CVD_Payouts::transition(17,'pay'); $html=$render->invoke(null,array($db->row),true);
 check(str_contains($html,'Marcado por usuario #99') && str_contains($html,'29/11/2026 12:00'),'Historial admin muestra quién y cuándo');
 $db=fixture('cash_usd'); $db->row['paid_by']=0; $db->row['paid_at']=''; $db->row['status']='approved';
 check(!str_contains($render->invoke(null,array($db->row),true),'Marcado por'),'Sin pagar no muestra marcado');
 echo json_encode(array('passed'=>$passed,'failed'=>0))."\n";
}catch(Throwable $e){echo json_encode(array('passed'=>$passed,'failed'=>1,'reason'=>$e->getMessage()))."\n";exit(1);}
