<?php

defined( 'ABSPATH' ) || exit;

/**
 * 25-dic-2026: Landing comercial /crear-tienda/, asistente autoservicio en 3 pasos y
 * comprobación de enlace /crear-tienda/disponible?slug=.
 * Estética Shopify Horizon × Revolut Pro (pantalla aprobada 01-landing-crear-tienda.png).
 * Crea usuarios con rol cvd_store_owner, marca blanca 100 % y plan free sin afectar a Nana ni Daykel.
 */
final class CVD_Seller_Signup {

	private const NONCE_ACTION = 'cvd_store_signup_v1';
	private const RESERVED = array(
		'crear-tienda', 'admin', 'wp-admin', 'wp-login', 'wp-content', 'wp-includes', 'wp-json',
		'panel', 'vendedor', 'tienda', 'tiendas', 'shop', 'cart', 'carrito', 'checkout', 'mi-cuenta',
		'gestora', 'gestoras', 'mensajero', 'mensajeros', 'palla', 'vales', 'tablero', 'ventas',
		'api', 'feed', 'sitemap', 'robots', 'login', 'logout', 'registro', 'cuenta', 'ayuda',
		'soporte', 'contacto', 'terminos', 'privacidad', 'blog', 'categoria', 'producto', 'productos',
		'pedidos', 'buscar', 'search', 'embed', 'xmlrpc', 'casaviva', 'casa-viva', 'nexo', 'nexofirma',
		'llave-en-mano',
	);

	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), -1 );
	}

	private static function request_path(): string {
		$path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home && '/' !== $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return trim( rawurldecode( $path ), '/' );
	}

	public static function route(): void {
		$path = self::request_path();
		if ( 'crear-tienda' !== $path && 0 !== strpos( $path, 'crear-tienda/' ) ) {
			return;
		}
		$parts = explode( '/', $path );
		$sub   = isset( $parts[1] ) ? strtolower( $parts[1] ) : '';

		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		do_action( 'litespeed_control_set_nocache', 'crear-tienda: autoservicio interactivo' );
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) { $wp_query->is_404 = false; }

		if ( 'disponible' === $sub ) {
			$slug = isset( $_GET['slug'] ) ? (string) wp_unslash( $_GET['slug'] ) : ''; // phpcs:ignore
			$chk  = self::check_slug( $slug );
			self::json( $chk, 200 );
		}

		if ( 'crear' === $sub && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			self::handle_create();
		}

		if ( 'entrar' === $sub && 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			self::handle_lookup();
		}

		if ( '' === $sub || 'empezar' === $sub ) {
			status_header( 200 );
			header( 'Content-Type: text/html; charset=utf-8' );
			if ( 'empezar' === $sub ) {
				header( 'X-Robots-Tag: noindex, nofollow' );
			}
			self::render_page( 'empezar' === $sub );
			exit;
		}
	}

	private static function json( array $data, int $status = 200 ): void {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $data );
		exit;
	}

	public static function check_slug( string $raw ): array {
		$slug = sanitize_title( $raw );
		$slug = preg_replace( '/[^a-z0-9\-]/', '', strtolower( $slug ) );
		$slug = trim( (string) preg_replace( '/\-{2,}/', '-', (string) $slug ), '-' );

		if ( strlen( $slug ) < 3 ) {
			return array( 'ok' => true, 'available' => false, 'slug' => $slug, 'reason' => 'Usa al menos 3 letras o números.' );
		}
		if ( strlen( $slug ) > 40 ) {
			return array( 'ok' => true, 'available' => false, 'slug' => $slug, 'reason' => 'Máximo 40 caracteres.' );
		}
		if ( in_array( $slug, self::RESERVED, true ) ) {
			return array( 'ok' => true, 'available' => false, 'slug' => $slug, 'reason' => 'Ese enlace está reservado, prueba otro.' );
		}
		$u1 = get_users( array( 'number' => 1, 'fields' => 'ids', 'meta_key' => '_cvd_seller_brand_slug', 'meta_value' => $slug ) );
		if ( $u1 ) {
			return array( 'ok' => true, 'available' => false, 'slug' => $slug, 'reason' => 'Ese enlace ya está en uso, prueba otro.' );
		}
		$u2 = get_users( array( 'number' => 1, 'fields' => 'ids', 'meta_key' => '_cvd_seller_slug', 'meta_value' => $slug ) );
		if ( $u2 ) {
			return array( 'ok' => true, 'available' => false, 'slug' => $slug, 'reason' => 'Ese enlace ya está en uso, prueba otro.' );
		}
		if ( get_page_by_path( $slug, OBJECT, array( 'page', 'post', 'product' ) ) ) {
			return array( 'ok' => true, 'available' => false, 'slug' => $slug, 'reason' => 'Ese enlace ya está en uso, prueba otro.' );
		}
		return array( 'ok' => true, 'available' => true, 'slug' => $slug, 'reason' => '' );
	}

	private static function handle_lookup(): void {
		$raw  = sanitize_title( (string) wp_unslash( $_POST['slug'] ?? '' ) ); // phpcs:ignore
		if ( '' === $raw ) {
			self::json( array( 'ok' => false, 'error' => 'Escribe el enlace de tu tienda.' ), 422 );
		}
		$ids = get_users( array( 'number' => 1, 'fields' => 'ids', 'meta_key' => '_cvd_seller_brand_slug', 'meta_value' => $raw ) );
		if ( ! $ids ) {
			self::json( array( 'ok' => false, 'error' => 'No encontramos ninguna tienda con ese enlace.' ), 404 );
		}
		self::json( array( 'ok' => true, 'panelUrl' => home_url( '/' . $raw . '/panel/' ) ) );
	}

	private static function handle_create(): void {
		// Antiabuso 1: honeypot
		if ( '' !== trim( (string) ( $_POST['website_url'] ?? '' ) ) ) { // phpcs:ignore
			self::json( array( 'ok' => false, 'error' => 'No se pudo procesar tu solicitud.' ), 400 );
		}
		// Antiabuso 2: nonce
		$nonce = sanitize_text_field( (string) wp_unslash( $_POST['_nonce'] ?? '' ) ); // phpcs:ignore
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			self::json( array( 'ok' => false, 'error' => 'La página caducó. Recárgala e inténtalo de nuevo.' ), 403 );
		}
		// Antiabuso 3: límite por IP (5 tiendas / hora)
		$ip   = (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
		$rkey = 'cvd_signup_ip_' . md5( $ip );
		$hits = (int) get_transient( $rkey );
		if ( $hits >= 5 && ! current_user_can( 'manage_options' ) ) {
			self::json( array( 'ok' => false, 'error' => 'Demasiados intentos desde esta conexión. Espera un rato y vuelve a probar.' ), 429 );
		}

		$name   = trim( sanitize_text_field( (string) wp_unslash( $_POST['name'] ?? '' ) ) ); // phpcs:ignore
		$slogan = trim( sanitize_text_field( (string) wp_unslash( $_POST['slogan'] ?? '' ) ) ); // phpcs:ignore
		$slug_i = trim( (string) wp_unslash( $_POST['slug'] ?? '' ) ); // phpcs:ignore
		$phone  = preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['phone'] ?? '' ) ); // phpcs:ignore
		$color  = trim( (string) wp_unslash( $_POST['color'] ?? '#14453D' ) ); // phpcs:ignore
		$accent = trim( (string) wp_unslash( $_POST['accent'] ?? '#C97A2B' ) ); // phpcs:ignore
		$pin    = trim( (string) wp_unslash( $_POST['pin'] ?? '' ) ); // phpcs:ignore
		$pin2   = trim( (string) wp_unslash( $_POST['pin2'] ?? '' ) ); // phpcs:ignore

		if ( mb_strlen( $name ) < 2 || mb_strlen( $name ) > 60 ) {
			self::json( array( 'ok' => false, 'error' => 'Escribe un nombre de tienda entre 2 y 60 caracteres.' ), 422 );
		}
		if ( 10 === strlen( $phone ) && 0 === strpos( $phone, '53' ) ) {
			$phone = substr( $phone, 2 );
		}
		if ( 8 !== strlen( $phone ) || '5' !== $phone[0] ) {
			self::json( array( 'ok' => false, 'error' => 'Revisa el número de WhatsApp: 8 dígitos tras +53 (empieza por 5).' ), 422 );
		}
		$full_phone = '53' . $phone;

		$chk = self::check_slug( $slug_i ?: $name );
		if ( empty( $chk['available'] ) ) {
			self::json( array( 'ok' => false, 'error' => (string) ( $chk['reason'] ?: 'Ese enlace no está disponible.' ) ), 422 );
		}
		$slug = $chk['slug'];

		if ( ! preg_match( '/^\d{4,6}$/', $pin ) ) {
			self::json( array( 'ok' => false, 'error' => 'El PIN debe tener entre 4 y 6 números.' ), 422 );
		}
		if ( $pin !== $pin2 ) {
			self::json( array( 'ok' => false, 'error' => 'Los PIN no coinciden.' ), 422 );
		}
		if ( in_array( $pin, array( '0000', '1111', '1234', '4321', '000000', '123456', '111111' ), true ) ) {
			self::json( array( 'ok' => false, 'error' => 'Elige un PIN más seguro (evita 0000 o 1234).' ), 422 );
		}

		$color  = preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ? strtoupper( $color ) : '#14453D';
		$accent = preg_match( '/^#[0-9a-fA-F]{6}$/', $accent ) ? strtoupper( $accent ) : '#C97A2B';

		// Asegurar rol cvd_store_owner
		if ( class_exists( 'CVD_Seller_Plans' ) ) {
			CVD_Seller_Plans::ensure_role_and_schema();
		}

		$login = 'tienda_' . substr( str_replace( '-', '_', $slug ), 0, 32 );
		$base_login = $login;
		$n = 1;
		while ( username_exists( $login ) ) {
			$login = $base_login . '_' . ( ++$n );
		}
		$email = $login . '@tiendas.local';
		while ( email_exists( $email ) ) {
			$email = $login . '_' . wp_rand( 100, 999 ) . '@tiendas.local';
		}

		$uid = wp_insert_user( array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password( 24, true, true ),
			'user_email'   => $email,
			'display_name' => $name,
			'role'         => 'cvd_store_owner',
		) );
		if ( is_wp_error( $uid ) || ! $uid ) {
			self::json( array( 'ok' => false, 'error' => 'No se pudo crear tu tienda ahora. Inténtalo de nuevo.' ), 500 );
		}
		$uid = (int) $uid;

		update_user_meta( $uid, '_cvd_seller_enabled', 'yes' );
		update_user_meta( $uid, '_cvd_seller_selfserve', 'yes' );
		update_user_meta( $uid, '_cvd_store_plan', 'free' );
		update_user_meta( $uid, '_cvd_seller_plan', 'free' );
		update_user_meta( $uid, '_cvd_store_whitelabel', '1' );
		update_user_meta( $uid, '_cvd_seller_brand_slug', $slug );
		update_user_meta( $uid, '_cvd_seller_slug', $slug );
		update_user_meta( $uid, '_cvd_seller_name', $name );
		update_user_meta( $uid, '_cvd_seller_brand_slogan', mb_substr( $slogan, 0, 90 ) );
		update_user_meta( $uid, '_cvd_seller_brand_color', $color );
		update_user_meta( $uid, '_cvd_seller_brand_accent', $accent );
		update_user_meta( $uid, '_cvd_store_owner_phone', $full_phone );
		update_user_meta( $uid, '_cvd_seller_whatsapp', $full_phone );
		update_user_meta( $uid, '_cvd_seller_phone', $full_phone );
		update_user_meta( $uid, '_cvd_seller_show_cup', 'yes' );
		update_user_meta( $uid, '_cvd_seller_panel_pin_hash', wp_hash_password( $pin ) );
		update_user_meta( $uid, '_cvd_store_created_at', current_time( 'mysql' ) );

		// Logo opcional subido en paso 2
		if ( ! empty( $_FILES['logo']['tmp_name'] ) && UPLOAD_ERR_OK === (int) ( $_FILES['logo']['error'] ?? 1 ) ) { // phpcs:ignore
			$size = (int) ( $_FILES['logo']['size'] ?? 0 );
			if ( $size > 0 && $size <= 5 * 1024 * 1024 ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$aid = media_handle_upload( 'logo', 0 );
				if ( ! is_wp_error( $aid ) && $aid > 0 ) {
					update_user_meta( $uid, '_cvd_seller_brand_avatar', (int) $aid );
					update_user_meta( $uid, '_cvd_seller_brand_logo', (int) $aid );
					update_user_meta( $uid, '_cvd_seller_brand_icon', (int) $aid );
				}
			}
		}

		set_transient( $rkey, $hits + 1, HOUR_IN_SECONDS );

		// Emitir cookie HttpOnly de Panel 2 para entrada inmediata sin volver a pedir PIN.
		if ( ! class_exists( 'CVD_Seller_Panel' ) && is_readable( __DIR__ . '/class-cvd-seller-panel.php' ) ) {
			require_once __DIR__ . '/class-cvd-seller-panel.php';
		}
		if ( class_exists( 'CVD_Seller_Panel' ) && method_exists( 'CVD_Seller_Panel', 'issue_session_cookie' ) ) {
			CVD_Seller_Panel::issue_session_cookie( $uid );
		}

		self::json( array(
			'ok'       => true,
			'slug'     => $slug,
			'name'     => $name,
			'storeUrl' => home_url( '/' . $slug . '/' ),
			'panelUrl' => home_url( '/' . $slug . '/panel/' ),
		), 201 );
	}

	/** Obtiene 2 productos reales de Nana Esencia para el móvil flotante de la landing (si existen). */
	private static function demo_products(): array {
		$items = array();
		$nana_posts = get_posts( array(
			'post_type'      => CVD_Seller_Store::ITEM,
			'post_status'    => 'publish',
			'author'         => 63,
			'posts_per_page' => 8,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		foreach ( $nana_posts as $p ) {
			$photos = (array) get_post_meta( $p->ID, '_cvd_si_photos', true );
			$img = ! empty( $photos[0] ) ? (string) wp_get_attachment_image_url( (int) $photos[0], 'medium' ) : '';
			if ( '' === $img ) { continue; }
			$items[] = array(
				'title' => mb_substr( wp_strip_all_tags( $p->post_title ), 0, 26 ),
				'price' => number_format( (float) get_post_meta( $p->ID, '_cvd_si_price', true ), 2 ),
				'img'   => $img,
			);
			if ( count( $items ) >= 2 ) { break; }
		}
		if ( count( $items ) < 2 ) {
			$items = array(
				array( 'title' => 'Sérum Facial', 'price' => '12.00', 'img' => '' ),
				array( 'title' => 'Crema Hidratante', 'price' => '15.00', 'img' => '' ),
			);
		}
		return $items;
	}

	private static function render_page( bool $open_wizard = false ): void {
		$nonce    = wp_create_nonce( self::NONCE_ACTION );
		$base_url = home_url( '/crear-tienda/' );
		$host_lbl = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$demo     = self::demo_products();
		$demo_url = home_url( '/nana-esencia/' );
		$rate     = CVD_Seller_Store::day_rate();
		?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#071A16">
<title>Tiendas · Tu tienda online profesional. Gratis de por vida.</title>
<meta name="description" content="Crea tu tienda online marca blanca 100 % gratis de por vida. Pagos cubanos y USD, variantes, inventario, Mini-POS, analíticas y gestoras al 0 %.">
<style>
:root{
  --bg:#FFFFFF;--surf:#F7F8FA;--line:#E5E7EB;--ink:#0F172A;--muted:#64748B;
  --brand:#0F4C3A;--brand2:#14453D;--brand-soft:#EBF5F0;--accent:#C97A2B;
  --ok:#15803D;--err:#B91C1C;--dark:#071815;--dark2:#0C231F;
}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;background:var(--surf);color:var(--ink);font:15px/1.45 -apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;overflow-x:hidden}
a{color:inherit}
button,input{font:inherit}
button{cursor:pointer}
[hidden]{display:none!important}

/* Header */
.hdr{position:sticky;top:0;z-index:40;background:rgba(255,255,255,.94);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.hdr-in{max-width:960px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;padding:12px 16px}
.logo{display:flex;align-items:center;gap:10px;text-decoration:none;font-weight:700;font-size:17px;letter-spacing:-.02em}
.logo-mark{width:30px;height:30px;border-radius:8px;background:var(--brand-soft);color:var(--brand);display:flex;align-items:center;justify-content:center}
.logo-sep{width:1px;height:18px;background:#D1D5DB}
.hdr-login{background:transparent;border:0;color:var(--ink);font-weight:600;font-size:14px;text-decoration:underline;text-underline-offset:4px;padding:8px 4px;min-height:40px}

/* Hero oscuro editorial */
.hero{background:radial-gradient(ellipse at 75% 80%,rgba(20,108,82,.42),transparent 58%),linear-gradient(160deg,#081513 0%,#0B1F1B 55%,#071512 100%);color:#fff;padding:28px 16px 32px;overflow:hidden}
.hero-in{max-width:960px;margin:0 auto;display:grid;grid-template-columns:1fr;gap:22px;align-items:center}
@media(min-width:720px){.hero-in{grid-template-columns:1.1fr .9fr;padding:16px 0}}
.hero h1{margin:0;font-size:31px;line-height:1.1;font-weight:800;letter-spacing:-.03em}
.hero p{margin:12px 0 20px;font-size:15px;line-height:1.5;color:#CBD5E1;max-width:440px}
.btn-primary{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--brand);color:#fff;border:0;border-radius:999px;padding:0 24px;min-height:48px;font-weight:700;font-size:15px;text-decoration:none;transition:transform .12s,background .15s;box-shadow:0 8px 20px rgba(15,76,58,.35)}
.btn-primary:hover{background:#125E48}
.btn-primary:active{transform:scale(.98)}
.hero-cta-wrap{display:flex;flex-direction:column;align-items:flex-start;gap:12px}
.hero-sublink{background:transparent;border:0;padding:4px 0;color:#CBD5E1;font-size:13.5px;text-decoration:underline;text-underline-offset:4px}

/* Móvil flotante demo Nana */
.phone-stage{position:relative;display:flex;justify-content:center;padding:6px 0 12px}
.phone{width:248px;background:#fff;color:var(--ink);border-radius:30px;border:6px solid #1E293B;box-shadow:0 24px 50px rgba(0,0,0,.55);overflow:hidden;text-decoration:none;display:block;transform:rotate(1.5deg);transition:transform .2s}
.phone:hover{transform:rotate(0deg) translateY(-2px)}
.phone-notch{height:22px;background:#fff;display:flex;align-items:center;justify-content:center}
.phone-notch span{width:56px;height:10px;border-radius:99px;background:#0F172A}
.phone-body{padding:8px 12px 14px;text-align:center}
.p-mono{width:42px;height:42px;margin:2px auto 6px;border-radius:50%;border:1.5px solid #C9A96E;display:flex;align-items:center;justify-content:center;font-family:Georgia,serif;font-size:15px;color:#14453D;background:#FAF8F3}
.phone .p-title{font-weight:800;font-size:15px;margin:0;color:#0F172A;max-width:none}
.phone .p-sub{font-size:10.5px;color:#64748B;font-style:italic;margin:2px 0 8px;max-width:none}
.p-cur{display:inline-flex;background:#F1F5F9;border-radius:99px;padding:2px;margin-bottom:10px}
.p-cur b{font-size:10px;padding:3px 10px;border-radius:99px;background:#14453D;color:#fff}
.p-cur s{font-size:10px;padding:3px 10px;text-decoration:none;color:var(--muted)}
.p-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;text-align:left}
.p-card{background:#F8FAFC;border:1px solid #ECEEF0;border-radius:10px;overflow:hidden}
.p-img{width:100%;aspect-ratio:1/1;object-fit:cover;background:#EEF2F0;display:block}
.p-ph{width:100%;aspect-ratio:1/1;background:linear-gradient(135deg,#EBF5F0,#F8F4EC);display:flex;align-items:center;justify-content:center;font-weight:700;color:#14453D;font-size:18px}
.p-meta{padding:6px}
.p-meta b{display:block;font-size:10.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.p-meta span{font-size:10.5px;font-weight:700;color:#14453D}
.live-pill{position:absolute;bottom:2px;right:calc(50% - 134px);background:#EBF8F1;color:#0F4C3A;border:1px solid #BBF7D0;border-radius:999px;padding:6px 12px;font-size:11.5px;font-weight:700;display:inline-flex;align-items:center;gap:6px;box-shadow:0 6px 16px rgba(0,0,0,.22)}
.live-dot{width:7px;height:7px;border-radius:50%;background:#16A34A}

/* Sections */
.wrap{max-width:960px;margin:0 auto;padding:18px 14px 96px}
.card{background:var(--bg);border:1px solid var(--line);border-radius:16px;padding:18px 14px;margin-bottom:16px;box-shadow:0 1px 2px rgba(15,23,42,.03)}
.sec-title{margin:0 0 12px;font-size:20px;font-weight:800;letter-spacing:-.02em}

/* Comparison table */
.tbl-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 -4px;padding:0 4px}
table.cmp{width:100%;border-collapse:separate;border-spacing:0;font-size:12.5px;min-width:330px}
table.cmp th,table.cmp td{padding:10px 7px;border-bottom:1px solid #EEF0F3;text-align:left;vertical-align:middle}
table.cmp thead th{background:#F8FAFC;font-weight:700;color:#334155;font-size:12px}
table.cmp thead th:first-child{border-radius:10px 0 0 0}
table.cmp thead th:last-child{border-radius:0 10px 0 0}
table.cmp .col-us{background:var(--brand-soft);color:var(--brand);font-weight:700;text-align:center}
table.cmp thead .col-us{background:#DCF0E6;color:var(--brand)}
table.cmp td:first-child{font-weight:700;color:var(--ink)}
.chk{display:inline-flex;width:20px;height:20px;border-radius:50%;background:var(--brand);color:#fff;align-items:center;justify-content:center;font-size:11px;font-weight:800}
.foot-note{margin:10px 0 0;font-size:11.5px;color:var(--muted)}

/* Feature grid */
.fgrid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
@media(min-width:720px){.fgrid{grid-template-columns:repeat(3,1fr)}}
.fcard{background:var(--surf);border:1px solid var(--line);border-radius:12px;padding:12px}
.fcard b{display:block;font-size:13.5px;margin:6px 0 3px}
.fcard p{margin:0;font-size:12px;color:var(--muted);line-height:1.4}
.ficon{width:30px;height:30px;border-radius:8px;background:#fff;border:1px solid var(--line);display:flex;align-items:center;justify-content:center;color:var(--brand)}

/* Steps */
.steps{display:grid;grid-template-columns:1fr;gap:10px}
@media(min-width:720px){.steps{grid-template-columns:repeat(3,1fr)}}
.step{display:flex;gap:12px;align-items:flex-start;padding:12px;border:1px solid var(--line);border-radius:12px;background:#fff}
.step-n{width:28px;height:28px;border-radius:50%;background:var(--brand);color:#fff;font-weight:800;font-size:13px;display:flex;align-items:center;justify-content:center;flex:none}
.step b{display:block;font-size:14px;margin-bottom:2px}
.step p{margin:0;font-size:12.5px;color:var(--muted)}

/* Offer 2 banner */
.o2{background:linear-gradient(135deg,#0B241E,#14453D);color:#fff;border-radius:16px;padding:18px 16px;margin-bottom:16px}
.o2 h3{margin:0 0 6px;font-size:17px}
.o2 p{margin:0 0 12px;font-size:13px;color:#CBD5E1}
.btn-light{display:inline-flex;align-items:center;justify-content:center;background:#fff;color:var(--brand);border:0;border-radius:999px;padding:0 18px;min-height:42px;font-weight:700;font-size:13.5px;text-decoration:none}

/* FAQ */
details.faq{border-bottom:1px solid var(--line);padding:12px 0}
details.faq:last-child{border-bottom:0}
details.faq summary{font-weight:700;font-size:14px;cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:8px}
details.faq summary::-webkit-details-marker{display:none}
details.faq p{margin:8px 0 0;font-size:13px;color:var(--muted);line-height:1.5}

/* Sticky bottom CTA */
.sticky-cta{position:fixed;left:0;right:0;bottom:0;z-index:35;background:rgba(255,255,255,.95);backdrop-filter:blur(8px);border-top:1px solid var(--line);padding:10px 14px calc(10px + env(safe-area-inset-bottom))}
.sticky-cta .btn-primary{width:100%;max-width:560px;margin:0 auto;display:flex}

/* Wizard */
.wiz-wrap{max-width:540px;margin:0 auto;padding:14px 14px 40px}
.wiz-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
.wiz-back{background:#fff;border:1px solid var(--line);border-radius:999px;padding:0 14px;min-height:38px;font-size:13px;font-weight:600;color:var(--ink)}
.wiz-dots{display:flex;gap:6px}
.wiz-dots span{height:6px;width:24px;border-radius:99px;background:#E2E8F0}
.wiz-dots span.on{background:var(--brand)}

.live-preview{border-radius:18px;border:1px solid var(--line);background:#fff;overflow:hidden;margin-bottom:14px;box-shadow:0 8px 24px rgba(15,23,42,.06)}
.lp-bar{padding:14px 16px;color:#fff;display:flex;align-items:center;gap:12px;transition:background .2s}
.lp-av{width:44px;height:44px;border-radius:50%;background:rgba(255,255,255,.95);color:var(--brand);font-weight:800;font-size:16px;display:flex;align-items:center;justify-content:center;overflow:hidden;flex:none}
.lp-av img{width:100%;height:100%;object-fit:cover}
.lp-info{min-width:0;flex:1}
.lp-info b{display:block;font-size:16px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lp-info span{display:block;font-size:11.5px;opacity:.88;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lp-badge{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:700;padding:3px 9px;border-radius:999px;background:rgba(255,255,255,.16);margin-top:4px}
.lp-url{padding:8px 14px;background:#F8FAFC;border-top:1px solid var(--line);font-size:12px;color:var(--muted);display:flex;justify-content:space-between;align-items:center}
.lp-url code{font-family:ui-monospace,SFMono-Regular,monospace;color:var(--ink);font-weight:600}

.field{margin-bottom:14px}
.field label{display:block;font-size:13px;font-weight:700;margin-bottom:5px;color:#1E293B}
.inp{width:100%;min-height:46px;padding:0 13px;border:1px solid #CBD5E1;border-radius:12px;background:#fff;font-size:15px;color:var(--ink);outline:none}
.inp:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(15,76,58,.12)}
.inp-group{display:flex;align-items:center;border:1px solid #CBD5E1;border-radius:12px;background:#fff;overflow:hidden}
.inp-group:focus-within{border-color:var(--brand);box-shadow:0 0 0 3px rgba(15,76,58,.12)}
.inp-pre{padding:0 11px;background:#F8FAFC;border-right:1px solid #E2E8F0;min-height:46px;display:flex;align-items:center;font-size:13.5px;font-weight:700;color:#475569;white-space:nowrap}
.inp-group input{border:0;outline:none;padding:0 12px;min-height:46px;flex:1;min-width:0;font-size:15px}
.hint{font-size:12px;margin-top:5px;color:var(--muted)}
.hint.ok{color:var(--ok);font-weight:600}
.hint.err{color:var(--err);font-weight:600}

.palettes{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px}
.pal{width:40px;height:40px;border-radius:50%;border:2px solid transparent;padding:2px;background:#fff;display:flex;align-items:center;justify-content:center}
.pal.on{border-color:var(--accent);box-shadow:0 0 0 2px rgba(201,122,43,.25)}
.pal span{width:100%;height:100%;border-radius:50%;display:block}

.btn-full{width:100%;min-height:48px;border-radius:999px;border:0;background:var(--brand);color:#fff;font-weight:700;font-size:15px}
.btn-full:disabled{opacity:.55;cursor:not-allowed}
.btn-outline{width:100%;min-height:44px;border-radius:12px;border:1px solid #CBD5E1;background:#fff;color:var(--ink);font-weight:700;font-size:14px;display:inline-flex;align-items:center;justify-content:center;gap:8px;text-decoration:none}

/* Modal / Sheet */
.backdrop{position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:60;display:flex;align-items:flex-end;justify-content:center}
.sheet{background:#fff;width:100%;max-width:480px;border-radius:20px 20px 0 0;padding:20px 16px calc(20px + env(safe-area-inset-bottom));box-shadow:0 -12px 40px rgba(0,0,0,.2)}
.sheet h3{margin:0 0 8px;font-size:18px}
.sheet p{margin:0 0 14px;font-size:13.5px;color:var(--muted)}
.toast{position:fixed;left:50%;bottom:80px;transform:translateX(-50%);background:#0F172A;color:#fff;padding:10px 16px;border-radius:999px;font-size:13px;font-weight:600;z-index:80;box-shadow:0 8px 24px rgba(0,0,0,.25)}
</style>
</head>
<body>

<header class="hdr">
  <div class="hdr-in">
    <a class="logo" href="<?php echo esc_url( $base_url ); ?>" id="btnHome">
      <span class="logo-mark" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/><path d="M10 20v-5h4v5"/></svg>
      </span>
      <span class="logo-sep"></span>
      <span>Tiendas</span>
    </a>
    <button type="button" class="hdr-login" id="btnOpenLogin">Entrar</button>
  </div>
</header>

<!-- LANDING -->
<div id="viewLanding"<?php echo $open_wizard ? ' hidden' : ''; ?>>
  <section class="hero">
    <div class="hero-in">
      <div>
        <h1>Tu tienda online profesional.<br>Gratis de por vida.</h1>
        <p>Marca blanca 100 %, pagos cubanos y USD, variantes, inventario y analíticas. Sin prueba de 7 días ni comisiones.</p>
        <div class="hero-cta-wrap">
          <button type="button" class="btn-primary js-start">Crear mi tienda gratis</button>
          <a class="hero-sublink" id="btnOffer2Hero" href="<?php echo esc_url( home_url( '/llave-en-mano/' ) ); ?>">¿Sin tiempo para montar tu catálogo? Te la entregamos llave en mano en 48 h →</a>
        </div>
      </div>
      <div class="phone-stage">
        <a class="phone" href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener">
          <div class="phone-notch"><span></span></div>
          <div class="phone-body">
            <div class="p-mono">NE</div>
            <p class="p-title">Nana Esencia</p>
            <p class="p-sub">Belleza real, directa a tu casa.</p>
            <div class="p-cur"><b>USD</b><s>CUP</s></div>
            <div class="p-grid">
              <?php foreach ( $demo as $it ) : ?>
              <div class="p-card">
                <?php if ( $it['img'] ) : ?>
                  <img class="p-img" src="<?php echo esc_url( $it['img'] ); ?>" alt="<?php echo esc_attr( $it['title'] ); ?>" loading="lazy">
                <?php else : ?>
                  <div class="p-ph">NE</div>
                <?php endif; ?>
                <div class="p-meta">
                  <b><?php echo esc_html( $it['title'] ); ?></b>
                  <span>USD <?php echo esc_html( $it['price'] ); ?></span>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
        </a>
        <a class="live-pill" href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener"><span class="live-dot"></span> Vista previa en vivo</a>
      </div>
    </div>
  </section>

  <main class="wrap">
    <section class="card">
      <h2 class="sec-title">Gratis aquí vs. lo que otros cobran</h2>
      <div class="tbl-scroll">
        <table class="cmp">
          <thead>
            <tr>
              <th>Función</th>
              <th class="col-us">Aquí</th>
              <th>BizneCubano</th>
              <th>El Yerro</th>
              <th>Revolico</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>Mensualidad</td>
              <td class="col-us">0 $/mes</td>
              <td>Desde 2,50 USD</td>
              <td>Desde 1.500 CUP</td>
              <td>Destacar desde 8 USD</td>
            </tr>
            <tr>
              <td>Comisión</td>
              <td class="col-us">0 %</td>
              <td>3 % a 6 %</td>
              <td>—</td>
              <td>—</td>
            </tr>
            <tr>
              <td>Marca blanca</td>
              <td class="col-us"><span class="chk">✓</span></td>
              <td>Desde 8 USD</td>
              <td>No</td>
              <td>—</td>
            </tr>
            <tr>
              <td>Variantes</td>
              <td class="col-us"><span class="chk">✓</span></td>
              <td>Desde 4 USD</td>
              <td>—</td>
              <td>—</td>
            </tr>
            <tr>
              <td>Analíticas</td>
              <td class="col-us"><span class="chk">✓</span></td>
              <td>Plugin aparte</td>
              <td>—</td>
              <td>De pago</td>
            </tr>
            <tr>
              <td>Inventario y POS</td>
              <td class="col-us"><span class="chk">✓</span></td>
              <td>De pago</td>
              <td>4.500 CUP/mes</td>
              <td>Sin pausar</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="foot-note">Auditoría de precios verificada en diciembre de 2026. Tasa de referencia hoy: 1 USD = <?php echo esc_html( number_format( $rate, 0, ',', '.' ) ); ?> CUP.</p>
    </section>

    <section class="card">
      <h2 class="sec-title">Todo incluido gratis desde el día 1</h2>
      <div class="fgrid">
        <div class="fcard">
          <div class="ficon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/></svg></div>
          <b>Catálogo y variantes</b>
          <p>Hasta 2.000 productos, 12 fotos por artículo, tallas/tonos con precio propio y precio mayorista.</p>
        </div>
        <div class="fcard">
          <div class="ficon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg></div>
          <b>Pagos cubanos y USD</b>
          <p>Transfermóvil, EnZona, Zelle, TropiPay, QvaPay, efectivo, subida de captura y tasa ElToque en vivo.</p>
        </div>
        <div class="fcard">
          <div class="ficon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></div>
          <b>Inventario y Mini-POS</b>
          <p>Stock atómico que no se vende doble, alertas de stock bajo, Pausar sin perder el enlace y venta rápida.</p>
        </div>
        <div class="fcard">
          <div class="ficon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div>
          <b>Analíticas en vivo</b>
          <p>Visitas, pedidos activos, conversión y exportación directa a CSV para Excel.</p>
        </div>
        <div class="fcard">
          <div class="ficon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
          <b>Tus gestoras al 0 %</b>
          <p>Enlaces ?ref=, cupones y Ledger de comisiones gratis, sin comisión de plataforma.</p>
        </div>
        <div class="fcard">
          <div class="ficon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></div>
          <b>IA con tu propio Gemini</b>
          <p>Conecta tu clave gratis de Google AI Studio y mejora fotos a fondo blanco sin VPN + Exportador Revolico.</p>
        </div>
      </div>
    </section>

    <section class="card">
      <h2 class="sec-title">En línea en 3 minutos</h2>
      <div class="steps">
        <div class="step"><div class="step-n">1</div><div><b>Tu marca y WhatsApp</b><p>Elige tu nombre, tu enlace propio y tu número +53.</p></div></div>
        <div class="step"><div class="step-n">2</div><div><b>Tu estilo visual</b><p>Selecciona tu paleta de colores y sube tu logo o usa un monograma elegante.</p></div></div>
        <div class="step"><div class="step-n">3</div><div><b>Publica y vende</b><p>Entra a tu panel desde el móvil, sube tus productos y comparte tu enlace.</p></div></div>
      </div>
    </section>

    <section class="o2">
      <h3>¿Sin tiempo para montar el catálogo?</h3>
      <p>Te diseñamos la marca, el logo, las fotos de estudio con IA y te entregamos tu tienda llave en mano en 48 h.</p>
      <a class="btn-light" id="btnOffer2Card" style="display:inline-flex;align-items:center;text-decoration:none" href="<?php echo esc_url( home_url( '/llave-en-mano/' ) ); ?>">¿Prefieres que la montemos nosotros? Ver llave en mano →</a>
    </section>

    <section class="card">
      <h2 class="sec-title">Preguntas frecuentes</h2>
      <details class="faq"><summary>¿De verdad es gratis de por vida? <span>+</span></summary><p>Sí. No es una prueba de 7 días ni pedimos tarjeta. Puedes vender con tu propia marca sin mensualidad ni comisión por venta.</p></details>
      <details class="faq"><summary>¿Aparece otra marca en mi tienda? <span>+</span></summary><p>No. Tu tienda pública y tu panel son 100 % marca blanca con tu nombre, tu logo y tus colores.</p></details>
      <details class="faq"><summary>¿Cómo cobro mis ventas? <span>+</span></summary><p>Directamente a tus cuentas: Transfermóvil, EnZona, Zelle, TropiPay, QvaPay, tarjeta Clásica o efectivo. Nosotros no retenemos tu dinero.</p></details>
      <details class="faq"><summary>¿Puedo exportar mis productos a Revolico? <span>+</span></summary><p>Sí. Desde cada producto tienes el botón «Exportar 1-clic a Revolico» con el texto limpio y tus fotos listas para publicar.</p></details>
    </section>
  </main>

  <div class="sticky-cta">
    <button type="button" class="btn-primary js-start">Crear mi tienda gratis</button>
  </div>
</div>

<!-- WIZARD 3 PASOS -->
<div id="viewWizard" class="wiz-wrap"<?php echo $open_wizard ? '' : ' hidden'; ?>>
  <div class="wiz-top">
    <button type="button" class="wiz-back" id="btnWizBack">← Volver</button>
    <div class="wiz-dots" id="wizDots"><span class="on"></span><span></span><span></span></div>
    <span style="font-size:12px;font-weight:700;color:var(--muted)" id="wizStepLbl">Paso 1 de 3</span>
  </div>

  <div class="live-preview">
    <div class="lp-bar" id="lpBar" style="background:#14453D">
      <div class="lp-av" id="lpAv">MT</div>
      <div class="lp-info">
        <b id="lpName">Mi Tienda</b>
        <span id="lpSlogan">Tu catálogo online en marca blanca</span>
        <div class="lp-badge">✓ Marca blanca 100 % activa</div>
      </div>
    </div>
    <div class="lp-url">
      <span>Tu enlace:</span>
      <code id="lpUrl"><?php echo esc_html( $host_lbl ); ?>/mi-tienda/</code>
    </div>
  </div>

  <form id="wizForm" class="card" novalidate>
    <input type="text" name="website_url" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0" aria-hidden="true">

    <!-- Paso 1 -->
    <div id="step1">
      <h2 class="sec-title" style="font-size:18px">1 · Tu marca y contacto</h2>
      <div class="field">
        <label for="fName">Nombre de tu tienda</label>
        <input class="inp" id="fName" name="name" maxlength="60" placeholder="Ej. Boutique Luna" required>
        <div class="hint" id="errName"></div>
      </div>
      <div class="field">
        <label for="fPhone">WhatsApp para pedidos</label>
        <div class="inp-group">
          <span class="inp-pre">+53</span>
          <input id="fPhone" name="phone" type="tel" inputmode="numeric" maxlength="8" placeholder="51234567" required>
        </div>
        <div class="hint" id="errPhone">8 dígitos de móvil en Cuba (empieza por 5).</div>
      </div>
      <div class="field">
        <label for="fSlug">Enlace propio de tu tienda</label>
        <div class="inp-group">
          <span class="inp-pre">/</span>
          <input id="fSlug" name="slug" maxlength="40" placeholder="boutique-luna" autocomplete="off" required>
          <span class="inp-pre">/</span>
        </div>
        <div class="hint" id="slugStatus">Se genera automático con el nombre, pero puedes cambiarlo.</div>
      </div>
      <button type="button" class="btn-full" id="btnNext1">Continuar →</button>
    </div>

    <!-- Paso 2 -->
    <div id="step2" hidden>
      <h2 class="sec-title" style="font-size:18px">2 · Tu estilo</h2>
      <div class="field">
        <label>Elige tu paleta de colores</label>
        <div class="palettes" id="palList">
          <button type="button" class="pal on" data-c="#14453D" data-a="#C97A2B" aria-label="Botánica"><span style="background:#14453D"></span></button>
          <button type="button" class="pal" data-c="#9A5818" data-a="#1F2937" aria-label="Miel"><span style="background:#C97A2B"></span></button>
          <button type="button" class="pal" data-c="#9D3B4F" data-a="#E8A2B0" aria-label="Rubor"><span style="background:#E091A3"></span></button>
          <button type="button" class="pal" data-c="#1E3A5F" data-a="#3B82F6" aria-label="Marino"><span style="background:#1E3A5F"></span></button>
          <button type="button" class="pal" data-c="#5B21B6" data-a="#A855F7" aria-label="Violeta"><span style="background:#6D28D9"></span></button>
        </div>
        <input type="hidden" name="color" id="fColor" value="#14453D">
        <input type="hidden" name="accent" id="fAccent" value="#C97A2B">
      </div>
      <div class="field">
        <label for="fSlogan">Eslogan corto (opcional)</label>
        <input class="inp" id="fSlogan" name="slogan" maxlength="90" placeholder="Ej. Entregas hoy mismo en La Habana.">
      </div>
      <div class="field">
        <label for="fLogo">Logo (opcional — si no subes, usamos tu monograma)</label>
        <input class="inp" style="padding:10px" id="fLogo" name="logo" type="file" accept="image/png,image/jpeg,image/webp">
        <div class="hint">PNG, JPG o WebP hasta 5 MB.</div>
      </div>
      <button type="button" class="btn-full" id="btnNext2">Continuar →</button>
    </div>

    <!-- Paso 3 -->
    <div id="step3" hidden>
      <h2 class="sec-title" style="font-size:18px">3 · Tu PIN de acceso</h2>
      <div class="field">
        <label for="fPin">Elige un PIN para entrar a tu panel (4 a 6 números)</label>
        <input class="inp" id="fPin" name="pin" type="password" inputmode="numeric" maxlength="6" placeholder="••••" required>
      </div>
      <div class="field">
        <label for="fPin2">Repite tu PIN</label>
        <input class="inp" id="fPin2" name="pin2" type="password" inputmode="numeric" maxlength="6" placeholder="••••" required>
        <div class="hint" id="errPin"></div>
      </div>
      <div class="field" style="display:flex;gap:8px;align-items:flex-start">
        <input type="checkbox" id="fTerms" checked style="margin-top:3px;width:18px;height:18px">
        <label for="fTerms" style="font-weight:500;font-size:12.5px;color:var(--muted);margin:0">Confirmo que soy responsable de los productos, precios y entregas de mi tienda.</label>
      </div>
      <div class="hint err" id="errSubmit" style="margin-bottom:10px"></div>
      <button type="submit" class="btn-full" id="btnPublish">Publicar mi tienda</button>
    </div>
  </form>
</div>

<!-- ÉXITO -->
<div id="viewSuccess" class="wiz-wrap" hidden>
  <div class="card" style="text-align:center;padding:24px 16px">
    <div style="width:54px;height:54px;margin:0 auto 12px;border-radius:50%;background:var(--brand-soft);color:var(--brand);display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:800">✓</div>
    <h2 class="sec-title" style="margin-bottom:6px">¡Tu tienda está publicada!</h2>
    <p style="margin:0 0 14px;font-size:13.5px;color:var(--muted)">Ya tienes tu enlace marca blanca listo para compartir y tu panel activado.</p>
    <div style="background:var(--surf);border:1px solid var(--line);border-radius:12px;padding:12px;margin-bottom:14px;word-break:break-all;font-family:ui-monospace,monospace;font-size:13px;font-weight:700" id="okUrl"></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:12px">
      <button type="button" class="btn-outline" id="btnCopyUrl">Copiar enlace</button>
      <button type="button" class="btn-outline" id="btnShareUrl">Compartir</button>
    </div>
    <a class="btn-primary" style="width:100%" id="btnGoPanel" href="#">Entrar a mi panel →</a>
    <div style="margin-top:10px"><a id="btnGoStore" href="#" target="_blank" rel="noopener" style="font-size:13px;color:var(--brand);font-weight:600">Ver mi tienda pública</a></div>
  </div>
</div>

<!-- MODAL ENTRAR -->
<div class="backdrop" id="modalLogin" hidden>
  <div class="sheet">
    <h3>Entrar a mi panel</h3>
    <p>Escribe el enlace de tu tienda (por ejemplo <b>mi-tienda</b>) para abrir tu acceso con PIN.</p>
    <div class="field">
      <div class="inp-group">
        <span class="inp-pre">/</span>
        <input id="loginSlug" placeholder="tu-tienda" autocomplete="off">
        <span class="inp-pre">/panel/</span>
      </div>
      <div class="hint err" id="loginErr"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
      <button type="button" class="btn-outline" id="btnCloseLogin">Cancelar</button>
      <button type="button" class="btn-full" id="btnDoLogin" style="min-height:44px">Ir al panel</button>
    </div>
  </div>
</div>

<!-- MODAL OFERTA 2 -->
<div class="backdrop" id="modalOffer2" hidden>
  <div class="sheet">
    <h3>Servicio Llave en Mano (24–48 h)</h3>
    <p>Creamos tu identidad visual, logo, fotos de estudio con fondo blanco IA, cargamos tu catálogo y te entregamos tu tienda lista para vender desde el móvil.</p>
    <div style="display:grid;gap:8px">
      <a class="btn-primary" style="width:100%" href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener">Ver demo real (Nana Esencia)</a>
      <button type="button" class="btn-outline" id="btnCloseOffer2">Cerrar</button>
    </div>
  </div>
</div>

<div class="toast" id="toast" hidden></div>

<script>
(function(){
  var BASE = <?php echo wp_json_encode( $base_url ); ?>;
  var HOST = <?php echo wp_json_encode( $host_lbl ); ?>;
  var NONCE = <?php echo wp_json_encode( $nonce ); ?>;
  var step = 1, slugOk = false, slugTouched = false, timer = null, createdStoreUrl = '';

  var $ = function(id){ return document.getElementById(id); };
  function toast(msg){ var t=$('toast'); t.textContent=msg; t.hidden=false; clearTimeout(t._t); t._t=setTimeout(function(){ t.hidden=true; }, 2400); }
  function slugify(s){ return (s||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,40); }
  function initials(s){ var p=(s||'MT').trim().split(/\s+/).filter(Boolean); return ((p[0]||'M')[0]+((p[1]&&p[1][0])||(p[0]&&p[0][1])||'T')).toUpperCase(); }

  function openWizard(){
    $('viewLanding').hidden = true;
    $('viewSuccess').hidden = true;
    $('viewWizard').hidden = false;
    setStep(1);
    window.scrollTo({top:0,behavior:'smooth'});
  }
  function setStep(n){
    step = n;
    $('step1').hidden = n !== 1;
    $('step2').hidden = n !== 2;
    $('step3').hidden = n !== 3;
    $('wizStepLbl').textContent = 'Paso ' + n + ' de 3';
    var dots = $('wizDots').children;
    for(var i=0;i<dots.length;i++){ dots[i].className = i < n ? 'on' : ''; }
  }

  document.querySelectorAll('.js-start').forEach(function(b){ b.addEventListener('click', openWizard); });
  $('btnWizBack').addEventListener('click', function(){
    if(step > 1){ setStep(step - 1); }
    else { $('viewWizard').hidden = true; $('viewLanding').hidden = false; }
  });

  function updatePreview(){
    var nm = $('fName').value.trim() || 'Mi Tienda';
    var sl = $('fSlug').value.trim() || 'mi-tienda';
    var sg = $('fSlogan').value.trim() || 'Tu catálogo online en marca blanca';
    var col = $('fColor').value || '#14453D';
    $('lpName').textContent = nm;
    $('lpSlogan').textContent = sg;
    $('lpUrl').textContent = HOST + '/' + sl + '/';
    $('lpBar').style.background = col;
    if(!$('lpAv').querySelector('img')){ $('lpAv').textContent = initials(nm); $('lpAv').style.color = col; }
  }

  function checkSlug(val){
    var s = slugify(val);
    if(s.length < 3){ slugOk = false; $('slugStatus').className='hint err'; $('slugStatus').textContent='Usa al menos 3 letras o números.'; return; }
    $('slugStatus').className='hint'; $('slugStatus').textContent='Comprobando disponibilidad…';
    fetch(BASE + 'disponible?slug=' + encodeURIComponent(s))
      .then(function(r){ return r.json(); })
      .then(function(d){
        slugOk = !!d.available;
        if(d.available){ $('slugStatus').className='hint ok'; $('slugStatus').textContent='✓ Disponible: /' + d.slug + '/'; }
        else { $('slugStatus').className='hint err'; $('slugStatus').textContent=d.reason || 'Ese enlace ya está en uso.'; }
      })
      .catch(function(){ slugOk = false; });
  }

  $('fName').addEventListener('input', function(){
    if(!slugTouched){ $('fSlug').value = slugify(this.value); }
    updatePreview();
    clearTimeout(timer);
    if($('fSlug').value.length >= 3){ timer = setTimeout(function(){ checkSlug($('fSlug').value); }, 400); }
  });
  $('fSlug').addEventListener('input', function(){
    slugTouched = true;
    this.value = slugify(this.value);
    updatePreview();
    clearTimeout(timer);
    timer = setTimeout(function(){ checkSlug($('fSlug').value); }, 400);
  });
  $('fSlogan').addEventListener('input', updatePreview);

  $('palList').addEventListener('click', function(e){
    var btn = e.target.closest('.pal'); if(!btn) return;
    $('palList').querySelectorAll('.pal').forEach(function(p){ p.classList.remove('on'); });
    btn.classList.add('on');
    $('fColor').value = btn.getAttribute('data-c');
    $('fAccent').value = btn.getAttribute('data-a');
    updatePreview();
  });

  $('fLogo').addEventListener('change', function(){
    var f = this.files && this.files[0];
    if(!f){ $('lpAv').innerHTML = initials($('fName').value); return; }
    if(f.size > 5*1024*1024){ toast('La imagen pesa más de 5 MB.'); this.value=''; return; }
    var u = URL.createObjectURL(f);
    $('lpAv').innerHTML = '<img src="'+u+'" alt="">';
  });

  $('btnNext1').addEventListener('click', function(){
    var nm = $('fName').value.trim();
    var ph = $('fPhone').value.replace(/\D+/g,'');
    $('errName').textContent = ''; $('errPhone').className='hint'; $('errPhone').textContent='8 dígitos de móvil en Cuba (empieza por 5).';
    if(nm.length < 2){ $('errName').className='hint err'; $('errName').textContent='Escribe el nombre de tu tienda.'; return; }
    if(ph.length !== 8 || ph[0] !== '5'){ $('errPhone').className='hint err'; $('errPhone').textContent='Revisa el número de WhatsApp (8 dígitos, empieza por 5).'; return; }
    if($('fSlug').value.length < 3){ checkSlug($('fSlug').value); return; }
    if(!slugOk){ checkSlug($('fSlug').value); return; }
    setStep(2);
  });
  $('btnNext2').addEventListener('click', function(){ setStep(3); });

  $('wizForm').addEventListener('submit', function(e){
    e.preventDefault();
    var p1 = $('fPin').value.trim(), p2 = $('fPin2').value.trim();
    $('errPin').textContent = ''; $('errSubmit').textContent = '';
    if(!/^\d{4,6}$/.test(p1)){ $('errPin').className='hint err'; $('errPin').textContent='El PIN debe tener entre 4 y 6 números.'; return; }
    if(p1 !== p2){ $('errPin').className='hint err'; $('errPin').textContent='Los PIN no coinciden.'; return; }
    if(!$('fTerms').checked){ $('errSubmit').textContent='Acepta las condiciones para continuar.'; return; }

    var btn = $('btnPublish'); btn.disabled = true; btn.textContent = 'Creando tu tienda…';
    var fd = new FormData($('wizForm'));
    fd.append('_nonce', NONCE);
    fetch(BASE + 'crear/', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        btn.disabled = false; btn.textContent = 'Publicar mi tienda';
        if(!d.ok){ $('errSubmit').textContent = d.error || 'No se pudo crear la tienda.'; return; }
        createdStoreUrl = d.storeUrl;
        $('okUrl').textContent = d.storeUrl;
        $('btnGoPanel').href = d.panelUrl;
        $('btnGoStore').href = d.storeUrl;
        $('viewWizard').hidden = true;
        $('viewSuccess').hidden = false;
        window.scrollTo({top:0,behavior:'smooth'});
      })
      .catch(function(){
        btn.disabled = false; btn.textContent = 'Publicar mi tienda';
        $('errSubmit').textContent = 'Error de conexión. Inténtalo de nuevo.';
      });
  });

  $('btnCopyUrl').addEventListener('click', function(){
    if(navigator.clipboard){ navigator.clipboard.writeText(createdStoreUrl); toast('Enlace copiado'); }
  });
  $('btnShareUrl').addEventListener('click', function(){
    if(navigator.share){ navigator.share({ title: $('fName').value, url: createdStoreUrl }); }
    else { window.open('https://wa.me/?text=' + encodeURIComponent('Visita mi tienda online: ' + createdStoreUrl), '_blank'); }
  });

  // Login modal
  $('btnOpenLogin').addEventListener('click', function(){ $('modalLogin').hidden = false; $('loginSlug').focus(); });
  $('btnCloseLogin').addEventListener('click', function(){ $('modalLogin').hidden = true; });
  $('btnDoLogin').addEventListener('click', function(){
    var s = slugify($('loginSlug').value);
    $('loginErr').textContent = '';
    if(!s){ $('loginErr').textContent = 'Escribe el enlace de tu tienda.'; return; }
    var fd = new FormData(); fd.append('slug', s);
    fetch(BASE + 'entrar/', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(d){ if(d.ok){ location.href = d.panelUrl; } else { $('loginErr').textContent = d.error || 'No encontramos esa tienda.'; } });
  });

  // Offer 2 modal
  if (location.hash === '#entrar') { var ml = $('modalLogin'); if (ml) { ml.hidden = false; } }
  $('btnCloseOffer2').addEventListener('click', function(){ $('modalOffer2').hidden = true; });
})();
</script>
</body>
</html>
		<?php
	}
}
