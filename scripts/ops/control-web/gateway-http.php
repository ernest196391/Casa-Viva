<?php
declare(strict_types=1);
require_once __DIR__.'/gateway-mcp.php';
// Unwired adapter. The caller must supply a trusted RFC7662 introspector
// over authenticated TLS, a current owner capability check and audit sink.
function cv_gateway_http(array $request, array $config, callable $introspect, callable $owner, callable $snapshot, callable $audit, int $now): array {
    $headers=['Cache-Control'=>'no-store','Content-Type'=>'application/json','X-Content-Type-Options'=>'nosniff'];
    $out=static fn(int $status,$body=null,array $extra=[])=>[$status,$headers+$extra,$body];
    if (($config['enabled']??false)!==true || ($request['https']??false)!==true) return $out(404);
    $resource=$config['resource']??''; $issuer=$config['issuer']??''; $metadata=$config['metadata']??'';
    foreach ([$resource,$issuer,$metadata] as $url) {
        if (!is_string($url)||!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||preg_match('/[\x00-\x20"\\\\]/',$url)) return $out(503);
    }
    $scope='cv.status.read';
    if (($request['route']??'')==='metadata' && ($request['method']??'')==='GET') return $out(200,['resource'=>$resource,'authorization_servers'=>[$issuer],'scopes_supported'=>[$scope]]);
    if (($request['route']??'')!=='mcp') return $out(404);
    $challenge=['WWW-Authenticate'=>'Bearer resource_metadata="'.$metadata.'", scope="'.$scope.'"'];
    $origin=$request['origin']??null;
    if ($origin!==null && (!is_string($origin) || !in_array($origin,$config['allowed_origins']??[],true))) return $out(403);
    $actor=null;
    try {
        $auth=$request['authorization']??'';
        if (!is_string($auth)||strlen($auth)>8192||!preg_match('/^Bearer ([A-Za-z0-9._~+\\/=-]+)$/D',$auth,$m)) { $audit(null,401); return $out(401,null,$challenge); }
        $t=$introspect($m[1]);
        if (!is_array($t)||($t['active']??false)!==true||($t['iss']??null)!==$issuer||($t['aud']??null)!==$resource||!is_int($t['exp']??null)||$t['exp']<=$now||(isset($t['nbf'])&&(!is_int($t['nbf'])||$t['nbf']>$now))||!is_string($t['scope']??null)||!in_array($scope,explode(' ',$t['scope']),true)||!is_string($t['sub']??null)||$t['sub']===''||!$owner($t['sub'])) { $audit(null,401); return $out(401,null,$challenge); }
        $actor=$t['sub'];
        if (($request['method']??'')!=='POST') { $audit($actor,405); return $out(405,null,['Allow'=>'POST']); }
        $raw=$request['body']??null;
        if (!is_string($raw)||strlen($raw)>16384||!is_array($q=json_decode($raw,true))||array_is_list($q)) { $audit($actor,400); return $out(400); }
        $isRead=($q['method']??null)==='tools/call' && ($q['params']['name']??null)==='cv_status' && ($q['params']['arguments']??[])===[] && array_key_exists('id',$q);
        $data=$isRead ? $snapshot() : [];
        $result=cv_gateway_mcp($q,true,true,is_array($data)?$data:[],$now);
        $status=$result===null?202:200;
        $audit($actor,$status);
        return $out($status,$result);
    } catch (Throwable $e) { return $out(503); }
}

/** Strict RS256 subset; unsupported Supabase signing algorithms fail closed.
 * JWKS and live session verifier must come from trusted configured services.
 */
function cv_gateway_jwt(string $jwt, array $jwks, array $config, callable $live, int $now): array {
    $deny=['active'=>false];
    if (strlen($jwt)>8192) return $deny;
    $parts=explode('.',$jwt);
    if(count($parts)!==3) return $deny;
    $decode=static function(string $v) {
        if(!preg_match('/^[A-Za-z0-9_-]+$/D',$v)) return false;
        return base64_decode(strtr($v,'-_','+/'),true);
    };
    [$h,$p,$sig]=array_map($decode,$parts);
    if($h===false||$p===false||$sig===false) return $deny;
    $header=json_decode($h,true); $claims=json_decode($p,true);
    if(!is_array($header)||!is_array($claims)||($header['alg']??null)!=='RS256'||!is_string($header['kid']??null)||isset($header['crit'])||isset($header['jku'])||isset($header['jwk'])||isset($header['x5u'])) return $deny;
    $keys=array_values(array_filter($jwks['keys']??[],static fn($k)=>is_array($k)&&($k['kid']??null)===$header['kid']));
    if(count($keys)!==1) return $deny;
    $k=$keys[0];
    if(($k['kty']??null)!=='RSA'||($k['alg']??'RS256')!=='RS256'||($k['use']??'sig')!=='sig'||!is_string($k['n']??null)||!is_string($k['e']??null)) return $deny;
    $n=$decode($k['n']); $e=$decode($k['e']);
    if($n===false||$e===false||strlen($n)<256||strlen($n)>512||strlen($e)>4||$e==='') return $deny;
    $der=static function(int $tag,string $v):string {
        $l=strlen($v); $len=$l<128?chr($l):($l<256?"\x81".chr($l):"\x82".pack('n',$l));
        return chr($tag).$len.$v;
    };
    $integer=static function(string $v)use($der):string {
        $v=ltrim($v,"\0"); if($v==='')$v="\0";
        return $der(2,(ord($v[0])&128?"\0":"").$v);
    };
    $rsa=$der(48,$integer($n).$integer($e));
    $spki=$der(48,hex2bin('300d06092a864886f70d0101010500').$der(3,"\0".$rsa));
    $pem="-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki),64,"\n")."-----END PUBLIC KEY-----\n";
    if(openssl_verify($parts[0].'.'.$parts[1],$sig,$pem,OPENSSL_ALGO_SHA256)!==1) return $deny;
    foreach(['issuer','resource','client_id'] as $field) if(!is_string($config[$field]??null)||$config[$field]==='')return $deny;
    if(($claims['iss']??null)!==$config['issuer']||($claims['aud']??null)!==$config['resource']||($claims['client_id']??null)!==$config['client_id']||!is_int($claims['exp']??null)||$claims['exp']<=$now||!is_string($claims['sub']??null)||!is_string($claims['session_id']??null)||!is_string($claims['scope']??null)||!in_array('cv.status.read',explode(' ',$claims['scope']),true))return $deny;
    if(isset($claims['nbf'])&&(!is_int($claims['nbf'])||$claims['nbf']>$now))return $deny;
    $owners=$config['owners']??[];
    if(!is_array($owners)||!isset($owners[$claims['sub']])||!is_int($owners[$claims['sub']])||$owners[$claims['sub']]<=0)return $deny;
    if($live($claims['sub'],$claims['session_id'],$config['client_id'],$owners[$claims['sub']])!==true)return $deny;
    return array_merge($claims,['active'=>true]);
}

/** Public JWKS only: no token, no redirects, bounded response. */
function cv_gateway_jwks(array $config): array {
    $issuer=$config['issuer']??'';
    if(!is_string($issuer)||!preg_match('~^https://[a-z0-9]{20}\\.supabase\\.co/auth/v1$~D',$issuer)) return [];
    $ctx=stream_context_create(['http'=>['method'=>'GET','timeout'=>4,'follow_location'=>0,'max_redirects'=>0,'ignore_errors'=>false,'header'=>"Accept: application/json\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
    $body=@file_get_contents($issuer.'/.well-known/jwks.json',false,$ctx,0,65537);
    if(!is_string($body)||strlen($body)>65536)return [];
    $data=json_decode($body,true);
    return is_array($data)&&is_array($data['keys']??null)&&count($data['keys'])<=32?$data:[];
}
/** No public route: requires explicit live session authority, never JWT-only. */
function cv_gateway_supabase_http(array $request,array $config,callable $live,callable $owner,callable $snapshot,callable $audit,int $now,?callable $keys=null):array {
    $keys=$keys??'cv_gateway_jwks';
    return cv_gateway_http($request,$config,static function(string $jwt)use($config,$live,$now,$keys){
        return cv_gateway_jwt($jwt,$keys($config),$config,$live,$now);
    },$owner,$snapshot,$audit,$now);
}
