<?php
declare(strict_types=1);
// Pure read-only policy. No queue, shell, network or credential access.
function cv_gateway_status(array $snapshot, int $now): array {
    $at = $snapshot['at'] ?? null;
    $ts = is_string($at) ? strtotime($at) : false;
    if ($ts === false || $ts > $now || $now - $ts > 180) {
        return ['ok'=>false,'reason'=>'snapshot_stale'];
    }
    $infra = $snapshot['infrastructure'] ?? [];
    $it = is_array($infra) && is_string($infra['at'] ?? null) ? strtotime($infra['at']) : false;
    $fresh = $it !== false && $it <= $now && $now - $it <= 180;
    $services = [];
    foreach (['vivabot','receiver','bridge'] as $name) {
        $v = $fresh ? ($infra[$name]['status'] ?? null) : null;
        $services[$name] = in_array($v,['online','stopped','active','inactive','failed'],true) ? $v : 'unknown';
    }
    return ['ok'=>true,'snapshot_at'=>gmdate('c',$ts),'infrastructure_fresh'=>$fresh,'services'=>$services];
}
function cv_gateway_read(bool $enabled, bool $authorized, string $method, string $operation, array $snapshot, int $now): array {
    if (!$enabled) return [404,['ok'=>false,'reason'=>'disabled']];
    if (!$authorized) return [403,['ok'=>false,'reason'=>'forbidden']];
    if ($method !== 'GET') return [405,['ok'=>false,'reason'=>'method']];
    if ($operation !== 'status') return [400,['ok'=>false,'reason'=>'operation']];
    $result = cv_gateway_status($snapshot,$now);
    return [$result['ok'] ? 200 : 503,$result];
}
