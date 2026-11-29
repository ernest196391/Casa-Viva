<?php
declare(strict_types=1);
require_once __DIR__.'/gateway-policy.php';
// Protocol core only. HTTP/OAuth adapter must validate token audience, scope,
// expiry and revocation before passing authorized=true. Never expose directly.
function cv_gateway_mcp(array $req, bool $enabled, bool $authorized, array $snapshot, int $now): ?array {
    if (!$enabled || !$authorized) return null;
    $id = $req['id'] ?? null;
    $reply = ['jsonrpc'=>'2.0','id'=>$id];
    $error = static fn(int $code,string $message)=>$reply+['error'=>['code'=>$code,'message'=>$message]];
    if (($req['jsonrpc']??null)!=='2.0' || !is_string($req['method']??null) || (array_key_exists('id',$req)&&!is_string($id)&&!is_int($id))) return $error(-32600,'Invalid request');
    if (!array_key_exists('id',$req)) return null;
    $params=$req['params']??[];
    if (!is_array($params)) return $error(-32602,'Invalid params');
    switch ($req['method']) {
        case 'initialize':
            return $reply+['result'=>['protocolVersion'=>'2025-06-18','capabilities'=>['tools'=>(object)[]],'serverInfo'=>['name'=>'cv-control-gateway','version'=>'0.1.0']]];
        case 'ping': return $reply+['result'=>(object)[]];
        case 'tools/list':
            return $reply+['result'=>['tools'=>[['name'=>'cv_status','description'=>'Read sanitized service status from existing Control OS snapshot','inputSchema'=>['type'=>'object','properties'=>(object)[],'additionalProperties'=>false],'securitySchemes'=>[['type'=>'oauth2','scopes'=>['cv.status.read']]],'_meta'=>['securitySchemes'=>[['type'=>'oauth2','scopes'=>['cv.status.read']]]],'annotations'=>['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true]]]]];
        case 'tools/call':
            if (($params['name']??null)!=='cv_status' || ($params['arguments']??[])!==[]) return $error(-32602,'Invalid tool or arguments');
            [$code,$data]=cv_gateway_read($enabled,$authorized,'GET','status',$snapshot,$now);
            return $reply+['result'=>['content'=>[['type'=>'text','text'=>json_encode($data,JSON_THROW_ON_ERROR)]],'isError'=>$code!==200]];
        default: return $error(-32601,'Method not found');
    }
}
