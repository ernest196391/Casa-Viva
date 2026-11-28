<?php
declare(strict_types=1);
require __DIR__.'/../control-web/gateway-policy.php';
function check($ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS $name\n";
}
$n=1700000000;
$s=['at'=>gmdate('c',$n-10),'secret'=>'never-return','tasks'=>[['customer'=>'private']], 'infrastructure'=>['at'=>gmdate('c',$n-5),'bridge'=>['status'=>'active','token'=>'secret'],'vivabot'=>['status'=>'online'],'receiver'=>['status'=>'stopped']]];
$f=fn($e=true,$a=true,$m='GET',$o='status',$v=null)=>cv_gateway_read($e,$a,$m,$o,$v??$s,$n);
check($f(false)[0]===404,'default disabled / revocation');
check($f(true,false)[0]===403,'unauthorized');
check($f(true,true,'POST')[0]===405,'write rejected');
check($f(true,true,'GET','shell')[0]===400,'unknown operation');
$r=$f();
check($r[0]===200 && $r[1]['services']['bridge']==='active','valid snapshot');
check(!str_contains(json_encode($r),'secret')&&!str_contains(json_encode($r),'private'),'redaction');
check($f()===$r,'repeat idempotent');
check($f(true,true,'GET','status',['at'=>gmdate('c',$n-181)])[0]===503,'stale snapshot');
check($f(true,true,'GET','status',['at'=>gmdate('c',$n+1)])[0]===503,'future snapshot');
$s2=$s; $s2['infrastructure']['at']=gmdate('c',$n-181);
check($f(true,true,'GET','status',$s2)[1]['services']['bridge']==='unknown','stale infrastructure');
$s2=$s; $s2['infrastructure']['bridge']['status']='injected';
check($f(true,true,'GET','status',$s2)[1]['services']['bridge']==='unknown','status allowlist');
