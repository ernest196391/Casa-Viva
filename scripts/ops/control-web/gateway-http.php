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
