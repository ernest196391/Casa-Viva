<?php
/**
 * Plantilla del área de gestoras v2: sin cabecera ni pie de la tienda.
 * La elige CVD_Gestora_App::template() para gestoras aprobadas y login limpio.
 */
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<script>
window.__cvdInstallPrompt = null;
window.addEventListener('beforeinstallprompt', function(e) {
	e.preventDefault();
	window.__cvdInstallPrompt = e;
	window.dispatchEvent(new CustomEvent('cvd:installready'));
});
if ('serviceWorker' in navigator) {
	window.addEventListener('load', function() {
		navigator.serviceWorker.register('/service-worker.js', { scope: '/' }).catch(function(){});
	});
}
</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php echo CVD_Gestora_App::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado dentro. ?>
<?php wp_footer(); ?>
</body>
</html>
