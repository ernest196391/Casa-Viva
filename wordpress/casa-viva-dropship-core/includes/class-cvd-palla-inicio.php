<?php
/**
 * 3.14.181 (Ernesto 3-dic, noche): UNA sola Pa'llá. Las dos apps (paquetes «company.casaviva.palla» y «….chofer»)
 * abren aquí: /palla/inicio/  →  «¿Qué quieres hacer hoy?»  Viajar o pedir · Chofer · Mensajero.
 * - La elección se guarda en el móvil (localStorage «palla.rol») y la próxima vez entra directo (sin pasar por aquí).
 * - /palla/inicio/?elegir=1 vuelve a enseñar las tres (el «Cambiar» de cada app).
 * - ?app=chofer|mensajero: 3.14.184, si no hay rol guardado entra directo a esa app (y la recuerda); con ?elegir=1 solo marca cuál sale primero.
 * - 3.14.187: las dos TWA comparten el Chrome de casaviva.company, así que palla.rol de una abría la otra. Si ?twa=…chofer → siempre /palla/chofer/; si ?twa= la app de pasajero/mensajero → nunca el de chofer. No se pisa palla.rol.
 * Página estática y ligera (sin mapa, sin API): cacheable, 0 consultas.
 */
defined( 'ABSPATH' ) || exit;

final class CVD_Palla_Inicio {
	public static function register(): void {
		add_action( 'parse_request', array( __CLASS__, 'ruta' ), 0 );
	}

	public static function url( string $app = '', bool $elegir = false ): string {
		return add_query_arg( array_filter( array( 'app' => $app, 'elegir' => $elegir ? '1' : '' ) ), home_url( '/palla/inicio/' ) );
	}

	public static function ruta(): void {
		$path = rtrim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
		if ( '/palla/inicio' !== $path ) { return; }
		if ( class_exists( 'CVD_Pv' ) && 'no' === CVD_Pv::mode() ) {
			wp_safe_redirect( home_url( '/palla/' ), 302 );
			exit;
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'Referrer-Policy: no-referrer' );
		echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado con esc_*.
		exit;
	}

	public static function html(): string {
		$a = CVD_URL . 'assets/pv/';
		$v = rawurlencode( CVD_VERSION );
		$roles = array(
			array( 'ir', home_url( '/palla/ir/' ), 'Viajar o pedir', 'Un viaje, un paquete o comida. Ves el precio antes.', 'taxi-basico-lado' ),
			array( 'chofer', home_url( '/palla/chofer/' ), 'Soy chofer', 'Bicitaxi, triciclo, moto o carro. Recibe viajes cerca.', 'tric-electrico-lado' ),
			array( 'mensajero', home_url( '/palla/' ), 'Soy mensajero', 'Repartos de tiendas y paquetes, con el mapa y la ruta.', 'mensajero-lado' ),
		);
		$li = '';
		foreach ( $roles as $r ) {
			$li .= '<a class="rol" data-rol="' . esc_attr( $r[0] ) . '" href="' . esc_url( $r[1] ) . '"><span class="t"><b>' . esc_html( $r[2] ) . '</b><span>' . esc_html( $r[3] ) . '</span></span>'
				. '<img src="' . esc_url( $a . '3d/' . $r[4] . '.webp?v=' . $v ) . '" alt="" width="120" height="80" decoding="async"></a>';
		}
		$js = 'var R={ir:' . wp_json_encode( home_url( '/palla/ir/' ) ) . ',chofer:' . wp_json_encode( home_url( '/palla/chofer/' ) ) . ',mensajero:' . wp_json_encode( home_url( '/palla/' ) ) . '};'
			. 'var q=new URLSearchParams(location.search),h=location.hash||"",ls=function(k,v){try{if(v===undefined){return localStorage.getItem(k);}localStorage.setItem(k,v);}catch(e){return null;}};'
			. 'var m=/(?:^#|&)k=([0-9A-Za-z._-]+)/.exec(h);if(m){ls("palla.k",m[1]);history.replaceState(null,"",location.pathname+location.search);h="";}'
			. 'var r=ls("palla.rol"),twa=q.get("twa")||"";'
			. 'if(twa.indexOf(".chofer")>=0){r="chofer";}' // 3.14.187: el icono de chofer abre chofer, aunque palla.rol sea ir/mensajero (mismo origen Chrome)
			. 'else{if(twa&&twa.indexOf("casaviva.palla")>=0&&r==="chofer"){r="ir";}if(!q.get("elegir")&&!(r&&R[r])&&R[q.get("app")]){r=q.get("app");ls("palla.rol",r);}}'
			. 'if(r&&R[r]&&!q.get("elegir")){location.replace(R[r]+h);}else{document.documentElement.className="ver";}'
			. 'document.addEventListener("DOMContentLoaded",function(){var app=q.get("app");var e=app&&document.querySelector(\'[data-rol="\'+app+\'"]\');if(e){e.classList.add("es");var h1=document.querySelector("h1");h1.parentNode.insertBefore(e,h1.nextSibling);}});'
			. 'document.addEventListener("click",function(ev){var a=ev.target.closest&&ev.target.closest(".rol");if(a){ls("palla.rol",a.getAttribute("data-rol"));}});';
		return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
			. '<meta name="theme-color" content="#0F0F10"><meta name="robots" content="noindex"><title>Pa\'llá</title>'
			. '<link rel="icon" href="' . esc_url( $a . 'logo/a-icono-oscuro.svg' ) . '" type="image/svg+xml">'
			// 11-dic: instalable desde Safari/Chrome como «Pa'llá» (manifest propio de inicio, para que al abrir vuelva a la elección).
			. '<link rel="manifest" href="' . esc_url( home_url( '/palla/inicio/manifest.webmanifest' ) ) . '">'
			. '<link rel="apple-touch-icon" href="' . esc_url( CVD_URL . 'assets/palla/icon-192.png?v=' . $v ) . '">'
			. '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Pa\'llá">'
			. '<link rel="preload" href="' . esc_url( $a . 'fonts/Geist-var-latin.woff2' ) . '" as="font" type="font/woff2" crossorigin>'
			. '<style>@font-face{font-family:Geist;src:url(' . esc_url( $a . 'fonts/Geist-var-latin.woff2' ) . ') format("woff2");font-weight:100 900;font-display:swap}'
			. 'html{visibility:hidden}html.ver{visibility:visible}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(120% 70% at 50% 0,#1d1d20 0,#0F0F10 60%);color:#F3F3EF;font:16px/1.4 Geist,system-ui,sans-serif;-webkit-font-smoothing:antialiased}'
			. 'main{max-width:460px;margin:0 auto;padding:calc(28px + env(safe-area-inset-top)) 20px 28px;display:flex;flex-direction:column;gap:14px;min-height:100vh}'
			. '.logo{display:flex;align-items:center;gap:10px;margin-bottom:18px}.logo img{width:40px;height:40px;border-radius:11px}.logo b{font-size:22px;letter-spacing:-.02em}'
			. 'h1{font-size:30px;line-height:1.1;letter-spacing:-.03em;margin:0 0 8px;font-weight:700}'
			. '.rol{display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:112px;padding:16px 8px 16px 18px;border-radius:22px;background:#19191b;border:1px solid #26262a;color:inherit;text-decoration:none;transition:transform .12s,border-color .12s}'
			. '.rol:active{transform:scale(.98)}.rol.es{border-color:#FFC21A;box-shadow:0 0 0 1px #FFC21A inset}'
			. '.rol .t{display:flex;flex-direction:column;gap:4px}.rol b{font-size:19px;letter-spacing:-.01em}.rol .t span{font-size:14px;color:#A6A6A0}.rol img{width:120px;height:80px;object-fit:contain;flex:none;filter:drop-shadow(0 10px 14px rgba(0,0,0,.55))}'
			. '.pie{margin-top:auto;font-size:13px;color:#7c7c78;text-align:center}</style>'
			. '<script>' . $js . '</script></head><body><main>'
			. '<div class="logo"><img src="' . esc_url( $a . 'logo/a-icono-oscuro.svg' ) . '" alt="" width="40" height="40"><b>Pa\'llá</b></div>'
			. '<h1>¿Qué quieres hacer hoy?</h1>' . $li
			. '<p class="pie">Lo puedes cambiar cuando quieras desde el menú.</p></main></body></html>';
	}
}
