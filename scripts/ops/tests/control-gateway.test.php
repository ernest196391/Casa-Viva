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

require __DIR__.'/../control-web/gateway-mcp.php';
$req=['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list'];
$call=fn($q,$enabled=true,$authorized=true)=>cv_gateway_mcp($q,$enabled,$authorized,$s,$n);
check($call($req,false)===null && $call($req,true,false)===null,'MCP denied');
check($call($req)['result']['tools'][0]['name']==='cv_status','MCP discovery');
$q=array_replace($req,['method'=>'tools/call','params'=>['name'=>'cv_status','arguments'=>[]]]);
check($call($q)['result']['isError']===false,'MCP read');
$q['params']['arguments']=['shell'=>'id'];
check($call($q)['error']['code']===-32602,'MCP rejects arguments');
$q['params']=['name'=>'deploy'];
check($call($q)['error']['code']===-32602,'MCP rejects writes');
check($call(['jsonrpc'=>'2.0','method'=>'notifications/initialized'])===null,'MCP notification');

require __DIR__.'/../control-web/gateway-http.php';
$config=['enabled'=>true,'resource'=>'https://example.test/mcp','issuer'=>'https://auth.example.test','metadata'=>'https://example.test/.well-known/oauth-protected-resource'];
$request=['https'=>true,'route'=>'mcp','method'=>'POST','authorization'=>'Bearer synthetic','body'=>json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list'])];
$token=['active'=>true,'iss'=>$config['issuer'],'aud'=>$config['resource'],'exp'=>$n+60,'scope'=>'cv.status.read','sub'=>'fixture-owner'];
$events=[]; $reads=0;
$run=function($req,$cfg,$claims,$allowed=true) use (&$events,&$reads,$s,$n) {
 return cv_gateway_http($req,$cfg,fn($value)=>$claims,fn($id)=>$allowed,function()use(&$reads,$s){$reads++;return $s;},function($actor,$status)use(&$events){$events[]=[$actor,$status];},$n);
};
check($run($request,$config,$token)[0]===200,'HTTP authenticated discovery');
check($reads===0,'discovery no snapshot read');
foreach (['active'=>false,'aud'=>'wrong','iss'=>'wrong','exp'=>$n,'scope'=>'other','nbf'=>$n+1] as $key=>$value) {
 check($run($request,$config,array_replace($token,[$key=>$value]))[0]===401,'HTTP deny '.$key);
}
check($run($request,$config,$token,false)[0]===401,'HTTP owner revoked');
check($run($request,array_replace($config,['enabled'=>false]),$token)[0]===404,'HTTP kill switch');
check($run(array_replace($request,['https'=>false]),$config,$token)[0]===404,'HTTP TLS required');
check($run(array_replace($request,['authorization'=>'']),$config,$token)[0]===401,'HTTP missing token');
check($run(array_replace($request,['method'=>'GET']),$config,$token)[0]===405,'HTTP wrong method');
check($run(array_replace($request,['route'=>'metadata','method'=>'GET']),$config,$token)[2]['resource']===$config['resource'],'HTTP discovery metadata');
check(!str_contains(json_encode($events),'synthetic'),'audit excludes token');
check($reads===0,'rejected requests never read snapshot');

check($run(array_replace($request,['origin'=>'https://evil.example']),$config,$token)[0]===403,'HTTP rejects hostile Origin');
$bad=array_replace($request,['body'=>json_encode(['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/call','params'=>['name'=>'deploy']])]);
check($run($bad,$config,$token)[0]===200 && $reads===0,'unknown tool never reads snapshot');
$good=array_replace($request,['body'=>json_encode(['jsonrpc'=>'2.0','id'=>3,'method'=>'tools/call','params'=>['name'=>'cv_status']])]);
$answer=$run($good,$config,$token);
check($answer[0]===200 && $answer[2]['result']['isError']===false && $reads===1,'HTTP authenticated status integration');
check(end($events)===['fixture-owner',200],'audit actor and status');

$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
check($key!==false,'JWT ephemeral key');
$b64=fn($v)=>rtrim(strtr(base64_encode($v),'+/','-_'),'=');
$rsa=openssl_pkey_get_details($key)['rsa'];
$jwks=['keys'=>[['kid'=>'fixture','kty'=>'RSA','alg'=>'RS256','n'=>$b64($rsa['n']),'e'=>$b64($rsa['e'])]]];
$cfg=$config+['client_id'=>'fixture-client','owners'=>['fixture-owner'=>1]];
$claims=$token+['client_id'=>'fixture-client','session_id'=>'fixture-session'];
$sign=function($c,$h=['alg'=>'RS256','kid'=>'fixture'])use($key,$b64){
 $msg=$b64(json_encode($h)).'.'.$b64(json_encode($c));
 openssl_sign($msg,$sig,$key,OPENSSL_ALGO_SHA256);
 return $msg.'.'.$b64($sig);
};
$jwt=$sign($claims);
$live=fn($sub,$session,$client,$owner)=>[$sub,$session,$client,$owner]===['fixture-owner','fixture-session','fixture-client',1];
check(cv_gateway_jwt($jwt,$jwks,$cfg,$live,$n)['active']===true,'JWT signature and binding');
check(cv_gateway_jwt($jwt,$jwks,$cfg,fn()=>false,$n)['active']===false,'JWT live revocation');
foreach(['aud'=>'wrong','client_id'=>'wrong','sub'=>'unknown','exp'=>$n,'scope'=>'other','iss'=>'wrong'] as $field=>$value){
 check(cv_gateway_jwt($sign(array_replace($claims,[$field=>$value])),$jwks,$cfg,$live,$n)['active']===false,'JWT denies '.$field);
}
check(cv_gateway_jwt($sign($claims,['alg'=>'none','kid'=>'fixture']),$jwks,$cfg,$live,$n)['active']===false,'JWT rejects algorithm');
check(cv_gateway_jwt($jwt,['keys'=>[]],$cfg,$live,$n)['active']===false,'JWT unknown key');
check(cv_gateway_jwt($jwt,$jwks,array_replace($cfg,['owners'=>[]]),$live,$n)['active']===false,'JWT owner removed');

$reqjwt=array_replace($good,['authorization'=>'Bearer '.$jwt]);
$readcount=0;
$readfn=function()use(&$readcount,$s){$readcount++;return $s;};
$noop=fn($actor,$status)=>null;
$invoke=fn($session)=>cv_gateway_supabase_http($reqjwt,$cfg,$session,fn($sub)=>$sub==='fixture-owner',$readfn,$noop,$n,fn($c)=>$jwks);
check($invoke($live)[0]===200 && $readcount===1,'signed HTTP full flow');
check($invoke(fn()=>false)[0]===401 && $readcount===1,'revoked signed HTTP no read');
check(cv_gateway_jwks(['issuer'=>'https://example.test/auth/v1'])===[],'JWKS refuses non Supabase host');
