<?php
declare(strict_types=1);
// CV-MOBILE-001: manifest, iconos y frontera pública de la PWA sin arrancar WordPress.
$source = file_get_contents(__DIR__ . '/../control-web/index.php');
$start = strpos($source, '// CV-PWA:BEGIN');
$end = strpos($source, '// CV-PWA:END');
$login = strpos($source, 'if (!is_user_logged_in())');
if ($start === false || $end === false || $login === false) { throw new RuntimeException('PWA block missing'); }
if (!($start < $end && $end < $login)) { throw new RuntimeException('PWA resources must be answered before the login guard'); }
$block = substr($source, $start, $end - $start);
foreach (['$store', 'snapshot', 'wp_get_current_user', 'get_current_user_id', 'current_user_can', 'wp_create_nonce', 'control-private', 'requests.jsonl', 'decisions.jsonl', 'file_get_contents'] as $forbidden) {
    if (strpos($block, $forbidden) !== false) { throw new RuntimeException("Public PWA block must not touch private data: $forbidden"); }
}
// Ejecuta solo las definiciones (sin el despacho final) con stubs mínimos.
$defs = substr($block, 0, strpos($block, "if (in_array(\$action, ['pwa-manifest'"));
function status_header($status) { throw new RuntimeException('status', $status); }
eval($defs);
$checks = 0;
$m = cv_control_pwa_manifest();
$expect = ['name' => 'Control OS Casa Viva', 'short_name' => 'Control OS', 'display' => 'standalone', 'start_url' => './', 'scope' => './', 'lang' => 'es'];
foreach ($expect as $k => $v) { if (($m[$k] ?? null) !== $v) { throw new RuntimeException("manifest.$k"); } $checks++; }
foreach (['theme_color', 'background_color'] as $k) { if (!preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($m[$k] ?? ''))) { throw new RuntimeException("manifest.$k"); } $checks++; }
$icons = cv_control_pwa_icons();
$seen = [];
foreach ($m['icons'] as $icon) {
    if (!preg_match('/^\.\/\?action=pwa-icon&size=([a-z0-9-]+)$/', $icon['src'], $mm) || !isset($icons[$mm[1]])) { throw new RuntimeException('icon src ' . $icon['src']); }
    $png = base64_decode($icons[$mm[1]], true);
    $info = getimagesizefromstring($png);
    [$w, $h] = array_map('intval', explode('x', $icon['sizes']));
    if (!$info || $info[0] !== $w || $info[1] !== $h || $info['mime'] !== 'image/png' || $icon['type'] !== 'image/png') { throw new RuntimeException('icon dims ' . $icon['src']); }
    $seen[$icon['sizes'] . ' ' . $icon['purpose']] = true; $checks++;
}
foreach (['192x192 any', '512x512 any', '512x512 maskable'] as $need) { if (empty($seen[$need])) { throw new RuntimeException("missing icon $need"); } $checks++; }
// Respuestas servidas.
ob_start(); cv_control_pwa_serve('pwa-manifest', '', __DIR__ . '/../control-web'); $json = ob_get_clean();
if (json_decode($json, true) !== json_decode(json_encode($m), true)) { throw new RuntimeException('served manifest'); } $checks++;
ob_start(); cv_control_pwa_serve('pwa-sw', '', __DIR__ . '/../control-web'); $sw = ob_get_clean();
if (!preg_match("/const VERSION='[a-f0-9]{12}';/", $sw) || strpos($sw, '__CV_SHELL_VERSION__') !== false) { throw new RuntimeException('sw version'); } $checks++;
if (strpos(cv_control_pwa_sw_source("zz';evil()//"), "evil") !== false) { throw new RuntimeException('sw version not sanitised'); } $checks++;
ob_start(); cv_control_pwa_serve('pwa-icon', '192', __DIR__); $png = ob_get_clean();
if (substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n") { throw new RuntimeException('served icon'); } $checks++;
try { cv_control_pwa_serve('pwa-icon', '../../wp-config', __DIR__); throw new RuntimeException('unknown icon accepted'); }
catch (RuntimeException $e) { if ($e->getCode() !== 404) { throw $e; } } $checks++;
// Cabeceras de la página autenticada y del login.
foreach (['rel="manifest" href="./?action=pwa-manifest" crossorigin="use-credentials"', 'name="theme-color"', 'rel="apple-touch-icon"'] as $needle) {
    if (substr_count($source, $needle) < 2) { throw new RuntimeException("head tag on login and app: $needle"); } $checks++;
}
echo "Control OS PWA: $checks manifest/icon/boundary checks passed\n";
