/* Pa'llá · pantallas del kit 16-dic-2026. Solo pinta. La lógica sigue en app.js. */
(function (w) {
	'use strict';
	var T = function () { return w.PALLA_TEXTOS || {}; };
	function tx(k, vars) { var t = T(); var s = t[k] != null ? t[k] : k; return t.rellenar ? t.rellenar(s, vars) : s; }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	var PATH = {
		atras: '<path d="M19 12H5M12 19l-7-7 7-7"/>',
		bici: '<circle cx="6" cy="17" r="3"/><circle cx="17" cy="17" r="3"/><path d="M6 17l4-7h3l2 3h3M11 10l1 4M9 7h3"/>',
		billetera: '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><circle cx="16" cy="14" r="1"/>',
		lista: '<path d="M7 3h10v18H7z"/><path d="M10 8h4M10 12h4M10 16h3"/>',
		ayuda: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.2 2.4c-.6.3-.7.8-.7 1.4V14"/><path d="M12 17h.01"/>',
		pin: '<path d="M12 21s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10z"/><circle cx="12" cy="11" r="1.6"/>',
		caja: '<path d="M3 8l9-4 9 4-9 4-9-4z"/><path d="M3 8v8l9 4 9-4V8M12 12v8"/>',
		billete: '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.2"/>',
		reloj: '<circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/>',
		pedido: '<path d="M7 3h10v18H7z"/><path d="M10 8h4M10 12h4M10 16h3"/>',
		navegar: '<path d="M4 12l16-7-7 16-2-7-7-2z"/>',
		campana: '<path d="M6 9a6 6 0 0 1 12 0c0 7 2 7 2 7H4s2 0 2-7"/><path d="M10 18a2 2 0 0 0 4 0"/>',
		gente: '<circle cx="9" cy="8" r="2.4"/><circle cx="16" cy="9" r="2"/><path d="M4.5 19c.4-2.6 2.2-4 4.5-4s4.1 1.4 4.5 4M14 15.2c1.3-.4 2.6 0 3.5 1.2.5.8.7 1.6.7 2.6"/>',
		monedas: '<ellipse cx="9" cy="7" rx="4.5" ry="2"/><path d="M4.5 7v3.5c0 1.1 2 2 4.5 2s4.5-.9 4.5-2V7"/><ellipse cx="15" cy="12" rx="4.5" ry="2"/><path d="M10.5 12.4c.4 1 2.2 1.8 4.5 1.8s4.1-.8 4.5-1.8V16c0 1.1-2 2-4.5 2s-4.5-.9-4.5-2v-3.6"/>',
		play: '<circle cx="12" cy="12" r="8"/><path d="M10.5 9.5l5 2.5-5 2.5z"/>',
		power: '<path d="M12 3v7"/><path d="M7.2 6.2a7 7 0 1 0 9.6 0"/>',
		chat: '<path d="M5 6h14a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H9l-4 3V7a1 1 0 0 1 1-1z"/>',
		lupa: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.2-4.2"/>',
		x: '<path d="M7 7l10 10M17 7L7 17"/>',
		check: '<path d="M5 12.5l4.2 4.2L19 7"/>',
		wifi: '<path d="M2 9a14 14 0 0 1 20 0"/><path d="M6 13a8 8 0 0 1 12 0"/><path d="M10 17a3 3 0 0 1 4 0"/><path d="M3 3l18 18"/>',
		flecha: '<path d="M5 12h14M13 6l6 6-6 6"/>',
		borrar: '<path d="M9 6h10a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H9l-5-6 5-6z"/><path d="M12 10l4 4M16 10l-4 4"/>',
		aviso: '<path d="M12 4l8 15H4L12 4z"/><path d="M12 10v4M12 16.5h.01"/>',
		mano: '<path d="M8 11V6.5a1.5 1.5 0 0 1 3 0V11"/><path d="M11 10V5.5a1.5 1.5 0 0 1 3 0V11"/><path d="M14 10.5V7.5a1.5 1.5 0 0 1 3 0V14c0 3-2 5-5 5h-1c-2.5 0-4-1.2-5-3l-2-3.2a1.4 1.4 0 0 1 2.2-1.6L8 13"/>',
		persona: '<circle cx="12" cy="8" r="3"/><path d="M6 19c.8-3 3-4.5 6-4.5s5.2 1.5 6 4.5"/>',
		centrar: '<circle cx="12" cy="12" r="6.5"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3"/>',
		circulo: '<circle cx="12" cy="12" r="5"/>',
		telefono: '<path d="M8 3h3l1 4-2 1a12 12 0 0 0 6 6l1-2 4 1v3a2 2 0 0 1-2 2A16 16 0 0 1 6 5a2 2 0 0 1 2-2z"/>',
		pasar: '<circle cx="8" cy="8" r="2.3"/><path d="M4.5 18c.5-2.4 1.8-3.6 3.5-3.6S11 15.6 11.5 18"/><path d="M14 8h6M17 5l3 3-3 3"/>'
	};
	function ico(n) { return '<svg class="cvx-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (PATH[n] || '') + '</svg>'; }
	var MARCA = '<svg viewBox="0 0 1000 1000" aria-hidden="true"><rect width="1000" height="1000" rx="220" fill="#FFC21A"/><path fill="#1A1714" fill-rule="evenodd" d="M600 240A160 160 0 0 1 760 400A160 160 0 0 1 600 560L390 560L390 732A28 28 0 0 1 362 760L268 760A28 28 0 0 1 240 732L240 268A28 28 0 0 1 268 240Z M615.67 386.42A14 14 0 0 1 615.67 413.58L407.4 465.65A14 14 0 0 1 390 452.07L390 347.93A14 14 0 0 1 407.4 334.35Z"/></svg>';
	var MAPA = '<svg class="cvx-mapa-dibujo" viewBox="0 0 342 240" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="342" height="240" fill="#e6dfd3"/><path fill="#b9ced8" d="M0 0h342v72H0z"/><path fill="#e7e0d4" d="M0 58c36 16 78-10 128 4s86 22 128-2 86 10 86 10v170H0z"/><g fill="none" stroke="#d3cbbd" stroke-width="2.4"><path d="M0 96h342M0 124h342M0 152h342M0 180h342M0 208h342M36 70v170M84 70v170M132 70v170M180 70v170M228 70v170M276 70v170M324 70v170"/></g><rect x="196" y="132" width="46" height="32" rx="3" fill="#d7e0d0"/><path d="M40 48c30 8 50 2 80 12" fill="none" stroke="#c5d6df" stroke-width="7"/></svg>';
	function marca() { return '<span class="cvx-marca">' + MARCA + '</span>'; }
	function insignia() { return '<span class="cvx-insignia">' + MARCA + '</span>'; }

	function ocultarTel(tel) {
		var d = String(tel || '').replace(/\D/g, '');
		if (d.indexOf('53') === 0 && d.length > 8) { d = d.slice(2); }
		d = d.slice(-8);
		if (d.length < 3) { return d; }
		return d.charAt(0) + '••• ••' + d.slice(-2);
	}
	function bandas(m) {
		var h = '';
		if (m.offline) {
			var oferta = !!(m.vistaOferta || (m.offers && m.offers.length && (m.view === 'carreras' || m.view === 'oferta') && !m.verInicio && !m.pending));
			h += '<div class="cvx-band cvx-band--off" role="status">' + ico('wifi') + '<span>' + esc(oferta ? tx('sinSenalCojo') : tx('sinSenal')) + '</span></div>';
		}
		if (m.practica) { h += '<div class="cvx-band cvx-band--prac" role="region"><span>' + esc(tx('practica')) + '</span><button type="button" data-act="p-salir">' + esc(tx('salir')) + '</button></div>'; }
		return h;
	}
	function top(izq) {
		// kit1612sinp (Ernesto): sin logo «P» en ninguna pantalla. Barra solo con el logo → fuera la barra entera.
		return izq ? '<header class="cvx-top"><div class="cvx-top__izq">' + izq + '</div></header>' : '';
	}
	function atras(hash) {
		var href = hash ? ' href="' + esc(hash) + '"' : '';
		return '<a class="cvx-back" data-act="atras"' + href + ' aria-label="' + esc(tx('atras')) + '">' + ico('atras') + '</a>';
	}
	function btn(label, act, extra) {
		extra = extra || {};
		var dis = extra.disabled ? ' disabled' : '';
		var cls = 'cvx-btn' + (extra.borde ? ' cvx-btn--borde' : '');
		var id = extra.id ? ' data-id="' + esc(extra.id) + '"' : '';
		var icoHtml = extra.icono ? ico(extra.icono) : '';
		if (extra.href) { return '<a class="' + cls + '" href="' + esc(extra.href) + '"' + id + '>' + icoHtml + esc(label) + '</a>'; }
		return '<button type="button" class="' + cls + '" data-act="' + esc(act) + '"' + id + dis + '>' + icoHtml + esc(label) + '</button>';
	}
	function textBtn(label, act, extra) {
		extra = extra || {};
		return '<button type="button" class="cvx-text" data-act="' + esc(act) + '"' + (extra.id ? ' data-id="' + esc(extra.id) + '"' : '') + '>' + esc(label) + '</button>';
	}
	function acciones(html) { return '<div class="cvx-acciones">' + html + '</div>'; }
	function tabs(actual) {
		var item = function (hash, ic, label, key) {
			return '<a class="cvx-tab" href="' + hash + '"' + (actual === key ? ' aria-current="page"' : '') + '>' + ico(ic) + '<span>' + esc(label) + '</span></a>';
		};
		return '<nav class="cvx-tabs" aria-label="' + esc(tx('tabCarreras')) + '">'
			+ item('#carreras', 'bici', tx('tabCarreras'), 'carreras')
			+ item('#dinero', 'billetera', tx('tabDinero'), 'dinero')
			+ item('#tarifas', 'lista', tx('tabTarifas'), 'tarifas')
			+ item('#ayuda', 'ayuda', tx('tabAyuda'), 'ayuda') + '</nav>';
	}
	function shell(m, cuerpo, pie, tab) {
		return '<div class="cvx">' + bandas(m) + cuerpo + (pie || '') + (tab ? tabs(tab) : '') + (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + dialogo(m) + '</div>';
	}
	function dialogo(m) {
		if (!m.confirmarSalir) { return ''; }
		return '<div class="cvx-dialog" role="dialog" aria-modal="true" aria-labelledby="cvx-salir-t"><div><h2 class="cvx-h" id="cvx-salir-t">' + esc(tx('cerrarPregunta')) + '</h2>'
			+ btn(tx('cerrarSesion'), 'sesion-si') + textBtn(tx('ahoraNo'), 'sesion-no') + '</div></div>';
	}
	function pasos(n) {
		var items = [['1', tx('pasoRecoger')], ['2', tx('pasoEntregar')], ['3', tx('pasoCobrar')]];
		return '<div class="cvx-steps">' + items.map(function (it, i) {
			var cls = i + 1 < n ? 'is-done' : (i + 1 === n ? 'is-on' : '');
			return '<span class="' + cls + '"><i></i><em>' + esc(it[1]) + '</em></span>';
		}).join('') + '</div>';
	}
	function tiendaMonto(mny) {
		if (!mny) { return ''; }
		if (mny.prepaid) { return ''; }
		if (mny.productsText) { return mny.productsText; }
		if (mny.chargeShort && mny.chargeShort !== 'Nada' && mny.chargeShort !== 'Pregunta') { return mny.chargeShort; }
		return '';
	}
	function feeDe(o) { return (o && (o.feeText || (o.money && o.money.feeText))) || ''; }
	function articulos(items, cuando) {
		var n = (items && items.length) || 0;
		var k = n === 1 ? 'unArticulo' : 'articulos';
		return tx(k, { n: n || '0', cuando: cuando || '' });
	}
	function calleTienda(c, C) {
		var place = (c.pickup && c.pickup.place) || '';
		var sin = place.replace(/^Casa Viva\s*·\s*/i, '');
		return sin || (C && C.tiendaDireccion) || place;
	}
	function horarioTxt(c, C) {
		var h = (c && c.pickup && c.pickup.hours) || (C && C.horario) || 'de 10:00 a. m. a 5:00 p. m.';
		if (h && h.indexOf('de ') !== 0 && h.indexOf('Abierta') !== 0) { h = 'de ' + h; }
		var dias = (C && C.horarioDias) || '';
		if (dias && h.indexOf(dias) === -1) { h = h.replace(/\s+$/, '') + ' ' + dias; }
		return tx('abierta', { horario: h });
	}
	function esEfectivo(mny, como) {
		if (!mny || mny.prepaid) { return false; }
		if (como === 'transferencia') { return false; }
		if (como === 'efectivo') { return true; }
		return !mny.transfer;
	}

	function cargaBase() {
		var link = document.querySelector('link[href*="palla/redesign.css"], link[href*="palla/tokens.css"], link[href*="redesign.css"]');
		return link ? link.href.replace(/[^/]*(\?.*)?$/, 'carga/') : '';
	}
	function pantallaCarga() {
		var b = cargaBase();
		var img = function (c, f) { return b ? '<img class="cv-luz-' + c + '" src="' + b + f + '" alt="" draggable="false">' : ''; };
		return '<main class="cvx-carga" role="status" aria-label="' + esc(tx('marca')) + '"><div class="cv-luz"><div class="cv-luz-esc">'
			+ img('fondo', 'fondo.webp') + img('halo', 'halo.webp') 
			+ '<p class="cvx-luz-nombre">' + esc(tx('marca')) + '</p></div></div></main>';
	}
	function pantallaEntrar(m) {
		return '<main class="cvx-entrar"><section class="cvx-hoja">'
			+ '<label class="cvx-h" for="pl-tel" style="font:500 22px/28px var(--cv-fuente);color:var(--cv-gris)">' + esc(tx('tuMovil')) + '</label>'
			+ '<div class="cvx-tel"><span>' + esc(tx('prefijo')) + '</span><input id="pl-tel" type="tel" inputmode="numeric" autocomplete="tel" maxlength="12" placeholder="5123 4567" value="' + esc(m.entrarTel || '') + '" aria-label="' + esc(tx('tuMovil')) + '"></div>'
			+ btn(tx('mandarmeCodigo'), 'codigo')
			+ '<p class="cvx-pie-link"><a data-act="pedir-enlace" href="' + esc(m.enlaceTienda || '#') + '">' + esc(tx('pideEnlace')) + '</a></p>'
			+ '</section></main>';
	}
	function pantallaCodigo(m) {
		var digs = String(m.codigo || '').replace(/\D/g, '').slice(0, 4);
		var mal = !!m.codigoMal;
		var puntos = '';
		for (var i = 0; i < 4; i++) {
			var cls = mal ? 'is-mal' : (i === digs.length ? 'is-cursor' : '');
			puntos += '<i class="' + cls + '">' + esc(digs[i] || '') + '</i>';
		}
		var teclas = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'b'];
		var keys = teclas.map(function (k) {
			if (!k) { return '<span></span>'; }
			if (k === 'b') { return '<button type="button" class="cvx-tecla" data-act="tecla" data-n="b" aria-label="' + esc(tx('borrar')) + '">' + ico('borrar') + '</button>'; }
			return '<button type="button" class="cvx-tecla" data-act="tecla" data-n="' + k + '">' + k + '</button>';
		}).join('');
		return '<div class="cvx">' + bandas(m) + top(atras(''))
			+ '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('escribeCodigo')) + '</h1>'
			+ '<p class="cvx-sub">' + esc(tx('loMandamos', { numero: ocultarTel(m.entrarTel) })) + '</p>'
			+ '<div class="cvx-puntos" aria-hidden="true">' + puntos + '</div>'
			+ '<input id="pl-cod" class="cvx-sr" inputmode="none" autocomplete="one-time-code" value="' + esc(digs) + '" aria-label="' + esc(tx('escribeCodigo')) + '">'
			+ (mal ? '<p class="cvx-err" role="alert">' + esc(tx('codigoMal')) + '</p>' : '')
			+ '<p class="cvx-sub" style="margin-top:20px">' + esc(tx('noTeLlega')) + ' <button type="button" class="cvx-enlace" data-act="codigo-sms">' + esc(tx('mandameloSms')) + '</button></p>'
			+ '</main>'
			+ acciones(btn(tx('entrar'), 'entrar'))
			+ '<div class="cvx-teclas">' + keys + '</div></div>';
	}
	function pantallaPermisos(m) {
		var fila = function (k, ic, label, on) {
			return '<div class="cvx-linea"><span class="cvx-linea__izq">' + ico(ic) + esc(label) + '</span><button type="button" class="cvx-switch" data-act="permiso" data-k="' + k + '" role="switch" aria-checked="' + (on ? 'true' : 'false') + '" aria-pressed="' + (on ? 'true' : 'false') + '" aria-label="' + esc(label) + '"><i></i></button></div>';
		};
		var p = m.permisos || {};
		return shell(m, top(atras('')) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('preparaTelefono')) + '</h1>'
			+ fila('sonido', 'campana', tx('sonido'), p.sonido !== false)
			+ fila('ubicacion', 'pin', tx('ubicacion'), p.ubicacion !== false)
			+ fila('despierto', 'reloj', tx('noSeDuerma'), p.despierto !== false)
			+ '</main>', acciones(btn(tx('seguir'), 'permisos-seguir') + textBtn(tx('ahoraNo'), 'permisos-no')));
	}
	function pantallaInicio(m) {
		var disp = m.disp || {};
		var ganado = (m.dinero && (m.dinero.earnedText || '0')) || '0';
		var n = (m.carreras && m.carreras.length) || 0;
		var curso = n === 1 ? tx('carreraEnCurso', { n: 1 }) : (n > 1 ? tx('carrerasEnCurso', { n: n }) : '');
		// carreras-mapa-1712 (Ernesto 16-dic): sin la «P» arriba; el mapa ocupa todo el alto libre.
		return shell(m, '<main class="cvx-main cvx-main--carreras">'
			+ '<div class="cvx-linea"><span class="cvx-disp"><i class="cvx-punto-mini' + (disp.on ? ' is-on' : '') + '"></i>' + esc(disp.on ? tx('disponible') : tx('desconectado')) + '</span>'
			+ '<button type="button" class="cvx-switch" data-act="' + (disp.on ? 'disp-off' : 'disp-on') + '" role="switch" aria-pressed="' + (disp.on ? 'true' : 'false') + '" aria-label="' + esc(tx('disponible')) + '"><i></i></button></div>'
			+ '<div class="cvx-linea"><span class="cvx-label">' + esc(tx('hoy')) + '</span><b>' + esc(ganado) + ' ' + esc(tx('cup')) + '</b></div>'
			+ '<div class="cvx-mapa">' + MAPA + '<div data-mapa-inicio></div></div>'
			+ (curso ? '<a class="cvx-row" href="#lista"><span class="cvx-row__txt">' + esc(curso) + '</span><span>›</span></a>' : '')

			+ '</main>', '', 'carreras');
	}
	// seguimiento-vivo-1712 · S7 «Carrera nueva»: mapa con la ruta tienda → cliente, la mensajería en CUP y «No» / «Sí».
	function pantallaOferta(m) {
		var o = (m.offers && m.offers[0]) || {};
		var off = !!m.offline;
		m.vistaOferta = true;
		var panel = '<p class="pv-precio"><b>' + esc(feeDe(o) || '') + '</b><span>' + esc(tx('tuMensajeria')) + '</span></p>'
			+ '<p class="pv-ruta">' + ico('circulo') + '<span>' + esc(o.from || tx('casaVivaTienda')) + '</span>' + ico('flecha') + ico('pin') + '<span>' + esc(o.zone || '') + '</span></p>'
			+ '<div class="pv-dos"><button type="button" class="pv-btn pv-btn--borde" data-act="rechazar" data-id="' + esc(o.id) + '">' + esc(tx('rechazar')) + '</button>'
			+ '<button type="button" class="pv-btn" data-act="cojo" data-id="' + esc(o.id) + '"' + (off || m.busy ? ' disabled' : '') + '>' + esc(tx('laCojo')) + '</button></div>';
		return escena(m, tx('carreraNueva'), '', panel, '', 'oferta');
	}
	// El marco común del seguimiento: bandas arriba, mapa a sangre (data-pv-app-mapa, lo monta app.js), pastilla y logo, panel crema.
	function escena(m, pill, pillHref, panel, extra, tipo) {
		return '<div class="cvx pv pv-app" data-pv-tipo="' + esc(tipo) + '">' + bandas(m) + '<div class="pv-escena"><div class="pv-mapa" data-pv-app-mapa></div>'
			+ '<header class="pv-top">' + (pillHref ? '<a class="pv-pill" href="' + esc(pillHref) + '">' + esc(pill) + '</a>' : '<span class="pv-pill">' + esc(pill) + '</span>') + '' + '</header>'
			+ (extra || '') + (tipo === 'oferta'
				? '<details class="pv-osm pv-osm--i"><summary aria-label="© OpenStreetMap">ⓘ</summary><a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap</a></details>'
				: '<a class="pv-osm" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap</a>')
			+ '<section class="pv-panel" data-pv-panel><span class="pv-asa" aria-hidden="true"></span>' + panel + '</section></div>'
			+ (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + dialogo(m) + '</div>';
	}
	function corto(n) { var p = String(n || '').trim().split(/\s+/); return p[0] ? p[0] + (p[1] && /^\p{L}/u.test(p[1]) ? ' ' + p[1].charAt(0).toUpperCase() + '.' : '') : ''; }
	// seguimiento-vivo-1712 · S1–S6: la carrera con el mapa. Las cifras (min, km, %) las pone app.js sin repintar la pantalla.
	function pantallaVivo(m) {
		var c = m.carrera || {}, cu = c.customer || {}, v = (m.vivo && m.vivo[c.id]) || {};
		var etapa = c.stage === 'route' ? (c.arrived ? 'llegaste' : 'cliente') : (c.enTienda ? 'entienda' : 'tienda');
		var busy = function (a) { return m.busy === a + '-' + c.id ? ' pv-btn--busy' : ''; };
		var pct = etapa === 'llegaste' || etapa === 'entienda' ? 100 : (v.pct || 0);
		var barra = '<div class="pv-barra"><span class="pv-barra__pct" data-pv-pct>' + pct + ' %</span><div class="pv-barra__riel"><i data-pv-riel style="transform:scaleX(' + (pct / 100) + ')"></i></div></div>';
		var feeC = feeDe(c), feeTag = feeC ? '<span class="pv-fee" title="' + esc(tx('tuMensajeria')) + '">' + esc(feeC) + '</span>' : ''; // qa-1712: la tarifa también durante la carrera
		var cifras = '<p class="pv-cifras"><span class="pv-min" data-pv-min>' + esc(v.min || tx('calculando')) + '</span><span class="pv-km" data-pv-km>' + esc(v.km || '') + '</span>' + feeTag + '</p>';
		var tel = cu.phone ? 'tel:+' + String(cu.phone).replace(/\D/g, '') : '';
		var panel, extra = '';
		var centrar = '<button type="button" class="pv-redondo pv-centrar" data-act="pv-centrar" aria-label="' + esc(tx('centrarMapa')) + '">' + ico('centrar') + '</button>';
		if (etapa === 'tienda') {
			panel = '<p class="pv-etiqueta">' + esc(tx('haciaTienda')) + '</p>' + cifras + barra
				+ '<button type="button" class="pv-btn' + busy('en_tienda') + '" data-act="en-tienda" data-id="' + esc(c.id) + '">' + esc(tx('llegueTienda')) + '</button>';
			extra = centrar;
		} else if (etapa === 'entienda') {
			panel = '<p class="pv-etiqueta pv-etiqueta--fee"><span>' + esc(tx('enLaTienda')) + '</span>' + feeTag + '</p><p class="pv-titulo">Casa Viva' + (c.pickup && c.pickup.zone ? ' · ' + esc(c.pickup.zone) : '') + '</p>'
				+ '<p class="pv-sub">' + esc(calleTienda(c, m.C)) + '</p>'
				+ '<button type="button" class="pv-btn' + busy('recogi') + '" data-act="recogi" data-id="' + esc(c.id) + '">' + esc(tx('recogiPedido')) + '</button>'
				+ '<div class="pv-enlaces"><a href="#pedido/' + esc(c.id) + '">' + esc(tx('verPedido')) + '</a><button type="button" data-act="ir-algo" data-id="' + esc(c.id) + '">' + esc(tx('algoPasa')) + '</button></div>';
		} else if (etapa === 'cliente') {
			panel = '<p class="pv-etiqueta">' + esc(tx('haciaCliente')) + (cu.name ? ' · ' + esc(corto(cu.name)) : '') + '</p>' + cifras + barra
				+ '<button type="button" class="pv-btn' + busy('llegue') + '" data-act="llegue" data-id="' + esc(c.id) + '">' + esc(tx('llegueCliente')) + '</button>';
			extra = (tel ? '<a class="pv-redondo pv-llamar" href="' + esc(tel) + '" aria-label="' + esc(tx('llamarCliente')) + '">' + ico('telefono') + '</a>' : '') + centrar;
		} else {
			panel = '<p class="pv-titulo pv-etiqueta--fee"><span>' + esc(tx('llegaste')) + (cu.name ? ' · ' + esc(corto(cu.name)) : '') + '</span>' + feeTag + '</p>'
				+ '<p class="pv-sub">' + esc([cu.address, cu.zone].filter(Boolean).join(', ')) + '</p>' + barra
				+ '<a class="pv-btn" href="#cobrar/' + esc(c.id) + '">' + esc(tx('entregadoBtn')) + '</a>';
		}
		return escena(m, '#' + (c.number || ''), '#pedido/' + c.id, panel, extra, etapa);
	}
	function rutaCorta(desde, hasta) {
		return '<div class="cvx-ruta"><div class="cvx-ruta__marcas"><i></i><b></b>' + ico('pin') + '</div><div class="cvx-ruta__txt"><p>' + esc(desde || '') + '</p><p>' + esc(hasta || '') + '</p></div></div>';
	}
	function pantallaAnotado(m) {
		var o = (m.pending && m.pending.offer) || (m.offers && m.offers[0]) || {};
		return shell(m, top('') + '<main class="cvx-main">'
			+ '<h1 class="cvx-h cvx-h--ico"><span class="cvx-circulo">' + ico('check') + '</span>' + esc(tx('anotado')) + '</h1>'

			+ '<p class="cvx-cifra">' + esc(feeDe(o)) + '</p>'
			+ rutaCorta(o.from || 'Casa Viva', o.zone || '')
			+ '</main>');
	}
	function pantallaResultado(m) {
		var f = m.fase || {};
		var tuya = f.tipo === 'tuya';
		var marcaRes = tuya
			? '<div class="cvx-bola">' + ico('check') + '</div>'
			: '<div class="cvx-circulo cvx-circulo--lg">' + ico('persona') + '</div>';
		return shell(m, top('') + '<main class="cvx-main">'
			+ marcaRes
			+ '<h1 class="cvx-h">' + esc(tuya ? tx('esTuya') : tx('laCogioOtro')) + '</h1>'
			+ '<p class="cvx-sub">' + esc(tuya ? ((f.fee || '') + (f.zona ? ' · ' + f.zona : '')) : tx('quedasReserva')) + '</p>'
			+ (tuya ? '' : '<div class="cvx-barra10 cvx-barra10--vuelta"><i style="width:42%"></i></div><p class="cvx-sub">' + esc(tx('volviendo')) + '</p>')
			+ '</main>', tuya ? acciones(btn(tx('irARecoger'), 'ir-recoger', { id: f.id })) : '');
	}
	function pantallaRecoger(m) {
		var c = m.carrera || {};
		var zona = (c.pickup && c.pickup.zone) || '';
		return shell(m, top('<span class="cvx-num">#' + esc(c.number || '') + '</span>')
			+ '<main class="cvx-main">' + pasos(1)
			+ '<h1 class="cvx-h">Casa Viva' + (zona ? ' · ' + esc(zona) : '') + '</h1>'
			+ '<p class="cvx-sub">' + esc(calleTienda(c, m.C)) + '</p>'
			+ '<div class="cvx-row">' + ico('reloj') + '<span class="cvx-row__txt">' + esc(horarioTxt(c, m.C)) + '</span></div>'
			+ '<a class="cvx-row" href="#pedido/' + esc(c.id) + '">' + ico('pedido') + '<span class="cvx-row__txt">' + esc(tx('verPedido')) + '</span><span>›</span></a>'
			+ '</main>', acciones(btn(tx('yaLoRecogi'), 'recogi', { id: c.id }) + textBtn(tx('algoPasa'), 'ir-algo', { id: c.id })));
	}
	function pantallaDetalle(m) {
		var c = m.carrera || {};
		var cu = c.customer || {};
		var mny = c.money || {};
		var items = (function (list) {
			if (!list || !list.length) { return ''; }
			var same = list.every(function (x) { return x === list[0]; });
			var texto = same && list.length > 1 ? (list.length + ' × ' + list[0]) : '';
			if (texto) { return '<div class="cvx-row">' + ico('caja') + '<span class="cvx-row__txt">' + esc(texto) + '</span></div>'; }
			return list.map(function (it) { return '<div class="cvx-row">' + ico('caja') + '<span class="cvx-row__txt">' + esc(it) + '</span></div>'; }).join('');
		})(c.items || []);
		var tel = cu.phone ? ('tel:+' + String(cu.phone).replace(/\D/g, '')) : '';
		return shell(m, top(atras('#carrera/' + c.id))
			+ '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('pedido', { pedido: c.number || '' })) + '</h1>'
			+ '<div class="cvx-row">' + ico('persona') + '<span class="cvx-row__txt">' + esc(cu.name || '') + '</span></div>'
			+ '<div class="cvx-row">' + ico('pin') + '<span class="cvx-row__txt">' + esc([cu.address, cu.zone].filter(Boolean).join(', ')) + '</span></div>'
			+ items
			+ '<div class="cvx-linea"><span>' + esc(tx('paraLaTienda')) + '</span><b>' + esc(tiendaMonto(mny)) + '</b></div>'
			+ '<div class="cvx-linea"><span>' + esc(tx('tuMensajeria')) + '</span><b>' + esc(mny.feeText || '') + '</b></div>'
			+ '</main>', acciones(btn(tx('llamar'), '', { href: tel || '#', icono: 'telefono' }) + '<a class="cvx-pie-link" href="' + esc(m.llegar || '#') + '">' + esc(tx('comoLlegar')) + '</a>'
				+ (c.stage === 'pickup' || c.stage === 'route' ? textBtn(tx('algoPasa'), 'ir-algo', { id: c.id }) : '')));
	}
	function pantallaEntregar(m) {
		var c = m.carrera || {};
		var cu = c.customer || {};
		var mny = c.money || {};
		return shell(m, top('<span class="cvx-num">#' + esc(c.number || '') + '</span>')
			+ '<main class="cvx-main">' + pasos(2)
			+ '<h1 class="cvx-h">' + esc(cu.zone || '') + '</h1>'
			+ '<p class="cvx-sub">' + esc(cu.address || '') + '</p>'
			+ '<a class="cvx-row" href="' + esc(m.llegar || '#') + '">' + ico('navegar') + '<span class="cvx-row__txt">' + esc(tx('comoLlegar')) + '</span><span>›</span></a>'
			+ '<div class="cvx-row">' + ico('billete') + '<span class="cvx-row__txt">' + esc(tx('paraLaTiendaLinea', { monto: tiendaMonto(mny) })) + '</span></div>'
			+ '</main>', acciones(
				'<div class="cvx-swipe" data-swipe data-id="' + esc(c.id) + '"><span class="cvx-swipe__bola" aria-hidden="true">' + ico('flecha') + '</span><b>' + esc(tx('desliza')) + '</b></div>'
				+ textBtn(tx('algoPasa'), 'ir-algo', { id: c.id })));
	}
	function pantallaCobrar(m) {
		var c = m.carrera || {};
		var mny = c.money || {};
		var prepaid = !!mny.prepaid;
		var como = (m.form && m.form.como) || (mny.transfer ? 'transferencia' : 'efectivo');
		var cuerpo = top('<span class="cvx-num">#' + esc(c.number || '') + '</span>') + '<main class="cvx-main">' + pasos(3);
		if (prepaid) {
			cuerpo += '<h1 class="cvx-h">' + esc(tx('cobrar')) + '</h1><p class="cvx-sub">' + esc(tx('yaPagado')) + '</p>';
			if (mny.feeText) { cuerpo += '<div class="cvx-linea"><span>' + esc(tx('tuMensajeria')) + '</span><b>' + esc(mny.feeText) + '</b></div>'; }
			cuerpo += '</main>';
			return shell(m, cuerpo, acciones(btn(tx('seguir'), 'confirmar-cobro', { id: c.id })));
		}
		cuerpo += '<h1 class="cvx-h">' + esc(tx('cobrar')) + '</h1>'
			+ '<div class="cvx-linea"><span>' + esc(tx('paraLaTienda')) + '</span><b>' + esc(tiendaMonto(mny)) + '</b></div>'
			+ '<div class="cvx-linea"><span>' + esc(tx('tuMensajeria')) + '</span><b>' + esc(mny.feeText || '') + '</b></div>'
			+ '<p class="cvx-label" style="margin-top:24px">' + esc(tx('comoPago')) + '</p>'
			+ '<div class="cvx-seg cvx-seg--mini" role="radiogroup" aria-label="' + esc(tx('comoPago')) + '">'
			+ '<button type="button" data-act="cobrar-metodo" data-v="efectivo" aria-selected="' + (como !== 'transferencia') + '">' + esc(tx('efectivo')) + '</button>'
			+ '<button type="button" data-act="cobrar-metodo" data-v="transferencia" aria-selected="' + (como === 'transferencia') + '">' + esc(tx('transferencia')) + '</button>'
			+ '</div></main>';
		return shell(m, cuerpo, acciones(btn(tx('confirmarCobro'), 'confirmar-cobro', { id: c.id, disabled: m.busy === 'entregado-' + c.id })));
	}
	function pantallaHecho(m) {
		var c = m.carrera || {};
		var mny = c.money || {};
		var fee = (m.cobro && m.cobro.fee) || mny.feeText || '';
		var efectivo = m.cobro ? m.cobro.efectivo : esEfectivo(mny, m.form && m.form.como);
		var hora = (m.C && m.C.efectivoHora) || '';
		var extra = '';
		if (efectivo && hora) {
			var hm = /(\d{1,2}):(\d{2})\s*([ap])/i.exec(hora), tope = hm ? (+hm[1] % 12 + (/p/i.test(hm[3]) ? 12 : 0)) * 60 + (+hm[2]) : 0, ahora = new Date();
			var manana = tope && ahora.getHours() * 60 + ahora.getMinutes() >= tope; // qa-1712: a las 9 p. m. no puede decir «hoy, hasta las 4:00 p. m.»
			extra = '<p>' + esc(tx(manana ? 'llevaEfectivoManana' : 'llevaEfectivo')) + '</p><p class="cvx-sub cvx-hora-limite">' + ico('reloj') + esc(tx(manana ? 'antesDeLas' : 'hastaLas', { hora: hora })) + '</p>';
		}
		return shell(m, top('') + '<main class="cvx-main">'
			+ '<div class="cvx-bola">' + ico('check') + '</div>'
			+ '<h1 class="cvx-h">' + esc(tx('entregado')) + '</h1>'
			+ '<p>' + esc(tx('graciasGanaste', { monto: fee })) + '</p>' + extra + '</main>',
			acciones(btn(tx('seguir'), 'hecho-seguir')));
	}
	function pantallaAlgo(m) {
		var c = m.carrera || {};
		var fila = function (ic, label, act) {
			return '<button type="button" class="cvx-row" data-act="' + act + '" data-id="' + esc(c.id) + '">' + ico(ic) + '<span class="cvx-row__txt">' + esc(label) + '</span><span class="cvx-chev" aria-hidden="true">›</span></button>';
		};
		return shell(m, top(atras('#carrera/' + c.id)) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('quePasa')) + '</h1>'
			+ fila('aviso', tx('problemaEntrega'), 'algo-problema')
			+ fila('mano', tx('noPuedo'), 'algo-no')
			+ fila('pasar', tx('pasarla'), 'algo-pasar')
			+ '</main>');
	}
	function pantallaProblema(m) {
		var c = m.carrera || {};
		var f = m.form || {};
		var motivos = [['no_estaba', tx('motivoNoEstaba')], ['vale_mal', tx('motivoVale')], ['otro', tx('motivoOtro')]];
		var rows = motivos.map(function (o) {
			var on = f.motivo === o[0];
			return '<button type="button" class="cvx-row" data-act="motivo-fila" data-v="' + o[0] + '" aria-pressed="' + on + '"><span class="cvx-row__txt">' + esc(o[1]) + '</span>' + (on ? ico('check') : '') + '</button>';
		}).join('');
		return shell(m, top(atras('#algo/' + c.id)) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('motivosTitulo')) + '</h1>' + rows
			+ '<label class="cvx-label" for="pl-texto">' + esc(tx('detalleOpcional')) + '</label><textarea id="pl-texto" data-f="texto" maxlength="400" rows="3" style="width:100%;border:1px solid var(--cv-separador);border-radius:12px;padding:12px;font:var(--cv-fila);background:#fff">' + esc(f.texto || '') + '</textarea>'
			+ (f.err ? '<p class="cvx-err" role="alert">' + esc(f.err) + '</p>' : '') + '</main>',
			acciones(btn(tx('avisarTienda'), 'problema', { id: c.id })));
	}
	// iconos-1712: icono del vehículo del compañero (32 px) en las listas.
	function vehLista(p) {
		var v = String((p && p.vehiculo) || 'moto'); if (!/^(moto|bici|triciclo|taxi-basico|taxi-confort)$/.test(v)) { v = 'moto'; }
		var ss = document.querySelectorAll('script[src*="/palla/ui.js"]'), src = ss.length ? ss[ss.length - 1].src : '';
		return '<span class="cvx-veh" aria-hidden="true"><img src="' + src.replace(/ui\.js.*$/, 'vehiculos/') + v + '.svg" alt="" width="32" height="32"></span>';
	}
	function pantallaPasar(m) {
		var c = m.carrera || {};
		var q = (m.buscaCompa || '').toLowerCase();
		var list = (m.companeros || []).filter(function (p) { return !p.pausado && (!q || String(p.name).toLowerCase().indexOf(q) !== -1); }); // relevo-1712: sin los que están al tope
		var ids = m.recientes || [];
		var rec = list.filter(function (p) { return ids.indexOf(String(p.id)) !== -1; });
		if (!rec.length) { rec = list.slice(0, 3); }
		var resto = list.filter(function (p) { return rec.indexOf(p) === -1; });
		var elegido = m.form && m.form.to;
		var filaP = function (p) {
			var on = String(elegido) === String(p.id);
			return '<button type="button" class="cvx-row" data-act="pasar-a" data-v="' + esc(p.id) + '" aria-pressed="' + on + '">' + vehLista(p) + '<span class="cvx-row__txt">' + esc(p.name) + '</span><span class="cvx-radio' + (on ? ' is-on' : '') + '"></span></button>';
		};
		var rows = (rec.length ? '<p class="cvx-label">' + esc(tx('recientes')) + '</p>' + rec.map(filaP).join('') : '')
			+ (resto.length ? '<p class="cvx-label">' + esc(tx('todos')) + '</p>' + resto.map(filaP).join('') : '');
		if (!rows) { rows = '<p class="cvx-sub">' + esc(tx('sinCompaneros')) + '</p>'; }
		return shell(m, top(atras('#algo/' + c.id)) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('aQuien')) + '</h1>'
			+ '<div class="cvx-buscar"><span aria-hidden="true">' + ico('lupa') + '</span><input id="pl-busca-compa" type="search" placeholder="' + esc(tx('buscarCompanero')) + '" value="' + esc(m.buscaCompa || '') + '" data-act="busca-compa" aria-label="' + esc(tx('buscarCompanero')) + '"></div>'
			+ rows + (m.form && m.form.err ? '<p class="cvx-err">' + esc(m.form.err) + '</p>' : '') + '</main>',
			acciones(btn(tx('pasarsela'), 'pasar', { id: c.id, disabled: !elegido })));
	}
	function pantallaEsperando(m) {
		var c = m.carrera || {};
		var nombre = (c.pase && c.pase.toName) || '';
		var min = (m.C && m.C.paseMin) || 5;
		var zona = (c.customer && c.customer.zone) || '';
		return shell(m, top('') + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('esperando', { nombre: nombre })) + '</h1>'
			+ '<p class="cvx-sub">#' + esc(c.number || '') + (zona ? ' · ' + esc(zona) : '') + '</p>'
			+ '<p class="cvx-sub" style="margin-top:16px">' + esc(tx('siNoAcepta', { min: min })) + '</p></main>',
			acciones(btn(tx('cancelarPase'), 'pase-cancelar', { id: c.id, borde: true })));
	}
	function pantallaLista(m) {
		var carreras = m.carreras || [];
		var enCurso = carreras.filter(function (c) { return c.stage !== 'delivered'; });
		var prog = m.programadas || [];
		var paso = function (c) {
			var n = c.stage === 'route' ? 2 : (c.stage === 'delivered' ? 3 : 1);
			var nombre = n === 2 ? tx('pasoEntregar') : (n === 3 ? tx('pasoCobrar') : tx('pasoRecoger'));
			return tx('pasoN', { n: n, paso: nombre.replace(/^\d\s/, '') });
		};
		var bloque = function (titulo, rows, vacio) {
			var body = rows.length ? rows.map(function (c) {
				var zona = (c.customer && c.customer.zone) || c.zone || '';
				return '<a class="cvx-row" href="#carrera/' + esc(c.id) + '"><span class="cvx-row__txt">' + esc('#' + c.number + ' · ' + zona) + '<small>' + esc(paso(c)) + '</small></span><span>›</span></a>';
			}).join('') : '<p class="cvx-sub">' + esc(vacio) + '</p>';
			return '<h2 class="cvx-label" style="margin-top:16px">' + esc(titulo) + '</h2>' + body;
		};
		var progRows = prog.map(function (c) {
			return '<div class="cvx-row"><span class="cvx-row__txt">' + esc('#' + c.number + ' · ' + (c.zone || '')) + '<small>' + esc(c.when || '') + '</small></span>'
				+ '<button type="button" class="cvx-enlace" data-act="cuando" data-id="' + esc(c.id) + '" style="border:0;background:none">' + esc(tx('cuandoLlegas')) + '</button></div>';
		});
		return shell(m, top(atras('#carreras')) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('misCarreras')) + '</h1>'
			+ bloque(tx('enCurso'), enCurso, tx('vacioCarreras'))
			+ (progRows.length ? '<h2 class="cvx-label" style="margin-top:16px">' + esc(tx('programadas')) + '</h2>' + progRows.join('') : '')
			+ '</main>');
	}
	function pantallaDinero(m) {
		var tab = m.dineroTab || 'hoy';
		var d = m.dinero || {};
		var hora = (m.C && m.C.efectivoHora) || '';
		var seg = '<div class="cvx-seg" role="tablist">'
			+ ['hoy', 'semana', 'mes'].map(function (k) {
				return '<button type="button" role="tab" data-act="dtab" data-tab="' + k + '" aria-selected="' + (tab === k) + '">' + esc(tx(k === 'hoy' ? 'hoy' : k)) + '</button>';
			}).join('') + '</div>';
		var tienda = d.pendingText || ('0 ' + tx('usd'));
		var muestraHora = !!d.pendingText && hora;
		var rows = '';
		if (tab === 'hoy') {
			rows = (d.rows || []).map(function (r) {
				return '<div class="cvx-row"><span class="cvx-row__txt">' + esc(r.zone || '') + '</span><span class="cvx-row__der">' + esc(r.feeText || '') + '</span></div>';
			}).join('');
		} else {
			var days = (m.hist && m.hist.days) || [];
			rows = days.map(function (day) {
				return '<p class="cvx-label" style="margin-top:12px">' + esc(day.label) + '</p>' + (day.rows || []).map(function (r) {
					return '<div class="cvx-row"><span class="cvx-row__txt">' + esc(r.zone || ('#' + r.number)) + '<small>' + esc(day.label) + '</small></span><span class="cvx-row__der">' + esc(r.feeText || '') + '</span></div>';
				}).join('');
			}).join('');
			var tot = m.hist && m.hist[tab];
			if (tot) { rows = '<p class="cvx-cifra" style="font-size:28px">' + esc(tot.earnedText || '') + '</p>' + rows; }
		}
		var hoyBloque = tab !== 'hoy' ? '' : (
			'<p class="cvx-label">' + esc(tx('paraLaTienda')) + '</p><p class="cvx-cifra">' + esc(tienda) + '</p>'
			+ (muestraHora ? '<p class="cvx-nota">' + esc(tx('efectivoLlevar', { hora: hora })) + '</p>' : '')
			+ '<p class="cvx-label">' + esc(tx('tuMensajeria')) + '</p><p class="cvx-cifra">' + esc((d.earnedText || '0') + ' ' + tx('cup')) + '</p>'
			+ '<p class="cvx-nota">' + esc(tx('ganasteHoy')) + '</p>');
		return shell(m, top('') + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('tabDinero')) + '</h1>' + seg
			+ hoyBloque + rows + parteHtml(m) + '</main>', acciones(btn(tx('comoLlegarTienda'), '', { href: (m.C && m.C.storeMap) || '#' })), 'dinero');
	}
	// parte-app-1612: línea discreta con la parte de la app (acumulado y pagado), aviso suave y, si pasó del tope, la pausa.
	function parteHtml(m) {
		var p = (m.hoy && m.hoy.parteApp) || m.parteApp;
		if (!p || !p.linea) { return ''; }
		var h = '<div class="cvx-parte"><p class="cvx-parte__l">' + esc(p.linea) + '</p>';
		if (p.pausado) { h += '<p class="cvx-parte__l cvx-parte__p">' + esc(p.pausaTexto || '') + '</p>' + (p.formas ? '<p class="cvx-parte__l">' + esc(p.formas) + '</p>' : ''); }
		else if (p.aviso) { h += '<p class="cvx-parte__l">' + esc(p.aviso) + '</p>'; }
		return h + '</div>';
	}
	function tarifaFilas(rows) { return rows || []; }
	// qa-1712: «Cotorro» daba 3.600 CUP (Alberro, la 1.ª fila del municipio). Ahora gana el barrio que se llama así.
	function sinAcento(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim(); }
	function tarifaHit(rows, q) {
		var ql = sinAcento(q);
		if (!ql) { return null; }
		var best = null, bestP = 99;
		(rows || []).forEach(function (r) {
			if (!r || !r.z) { return; }
			var z = sinAcento(r.z), mu = sinAcento(r.m), p = 99;
			if (z === ql) { p = 0; } else if (z.indexOf(ql) === 0) { p = 1; } else if (mu === ql && z === mu) { p = 0; } else if (mu.indexOf(ql) === 0 && z === mu) { p = 2; }
			else if (z.indexOf(ql) !== -1) { p = 3; } else if (mu.indexOf(ql) !== -1) { p = 4; }
			if (p < bestP) { bestP = p; best = r; }
		});
		return best;
	}
	function enmascarada(row, lista) {
		if (!row) { return true; }
		if (row.c) { return true; }
		if (!row.fee) { return true; }
		var nombre = row.m || '';
		return (lista || []).some(function (x) { return String(x).toLowerCase() === String(nombre).toLowerCase(); });
	}
	function feeTxt(row, lista) {
		if (enmascarada(row, lista)) { return tx('porConfirmar'); }
		var n = String(row.fee).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
		return n + ' ' + tx('cup');
	}
	function pantallaTarifas(m) {
		var q = m.tarifaQ || '';
		var lista = (m.C && m.C.porConfirmar) || [];
		var rows = tarifaFilas(m.tarifas).filter(function (r) { return r.z; });
		var hit = q ? tarifaHit(rows, q) : null;
		var recientes = m.tarifaRecientes || [];
		var recHtml = recientes.map(function (r) {
			return '<div class="cvx-row"><span class="cvx-row__txt">' + esc(r.z) + '<small>' + esc(r.m) + '</small></span><span class="cvx-row__der">' + esc(feeTxt(r, lista)) + '</span></div>';
		}).join('');
		var resultado = '';
		if (hit) {
			resultado = '<p class="cvx-label">' + esc(hit.z && hit.z !== hit.m ? hit.z + ' · ' + hit.m : hit.m) + '</p><p class="cvx-cifra">' + esc(feeTxt(hit, lista)) + '</p>';
		}
		// tarifas-1612b (Ernesto): sin la «P» arriba en la pestaña Tarifas.
		return shell(m, '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('tarifas')) + '</h1>'
			+ '<div class="cvx-buscar"><span aria-hidden="true">' + ico('lupa') + '</span><input id="pl-tarifa" type="search" value="' + esc(q) + '" data-act="busca-tarifa" aria-label="' + esc(tx('buscaReparto')) + '" placeholder="' + esc(tx('buscaReparto')) + '">'
			+ (q ? '<button type="button" class="cvx-iconbtn" data-act="tarifa-borrar" aria-label="' + esc(tx('borrar')) + '">' + ico('x') + '</button>' : '') + '</div>'
			+ resultado

			+ (recHtml ? '<p class="cvx-label">' + esc(tx('recientes')) + '</p>' + recHtml : '')
			+ '<p style="text-align:center;margin-top:16px"><a class="cvx-enlace" href="#tarifas/todos">' + esc(tx('verTodos')) + ' ›</a></p>'
			+ '</main>', '', 'tarifas');
	}
	function pantallaTodos(m) {
		var q = (m.tarifaQ || '').toLowerCase();
		var lista = (m.C && m.C.porConfirmar) || [];
		var abierto = m.muniAbierto || '';
		var grupos = {};
		tarifaFilas(m.tarifas).forEach(function (r) {
			if (!r.z) { return; }
			if (q && String(r.z).toLowerCase().indexOf(q) === -1 && String(r.m).toLowerCase().indexOf(q) === -1) { return; }
			(grupos[r.m] = grupos[r.m] || []).push(r);
		});
		var html = Object.keys(grupos).sort().map(function (muni) {
			var open = abierto === muni || !!q;
			var subs = open ? grupos[muni].map(function (r) {
				return '<div class="cvx-subfila"><span>' + esc(r.z) + '</span><b>' + esc(feeTxt(r, lista)) + '</b></div>';
			}).join('') + '<div class="cvx-subfila"><span>' + esc(tx('otroReparto')) + '</span></div>' : '';
			return '<section class="cvx-muni"><button type="button" data-act="muni" data-v="' + esc(muni) + '" aria-expanded="' + open + '"><span>' + esc(muni) + '</span><span>' + (open ? '˅' : '›') + '</span></button>' + subs + '</section>';
		}).join('');
		return shell(m, top(atras('#tarifas')) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('todasLasTarifas')) + '</h1>'
			+ '<div class="cvx-buscar"><span aria-hidden="true">' + ico('lupa') + '</span><input id="pl-tarifa" type="search" value="' + esc(m.tarifaQ || '') + '" data-act="busca-tarifa" aria-label="' + esc(tx('buscaReparto')) + '" placeholder="' + esc(tx('buscaReparto')) + '"></div>'
			+ '<p class="cvx-label">' + esc(tx('enCup')) + '</p>' + html + '</main>');
	}
	function pantallaAyuda(m) {
		var avisos = !!m.avisosOn;
		var fila = function (ic, label, href, act) {
			if (href) { return '<a class="cvx-row" href="' + href + '">' + ico(ic) + '<span class="cvx-row__txt">' + esc(label) + '</span><span>›</span></a>'; }
			return '<button type="button" class="cvx-row" data-act="' + act + '">' + ico(ic) + '<span class="cvx-row__txt">' + esc(label) + '</span><span>›</span></button>';
		};
		return shell(m, top('') + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('ayuda')) + '</h1>'
			+ '<div class="cvx-row">' + ico('campana') + '<span class="cvx-row__txt">' + esc(avisos ? tx('avisosActivados') : tx('avisosApagados')) + '</span>'
			+ '<button type="button" class="cvx-enlace" data-act="' + (avisos ? 'push-off' : 'push-on') + '" style="border:0;background:none">' + esc(avisos ? tx('apagar') : tx('activar')) + '</button></div>'
			+ fila('pin', tx('misZonas'), '#ajustes')
			+ fila('gente', tx('buscarCompanero'), '#companeros')
			+ fila('monedas', tx('tuMensajeriaAyuda'), '#mensajeria')
			+ fila('play', tx('probarCarrera'), '', 'probar')
			+ fila('power', tx('desconectarme'), '', 'disp-off')
			+ '<button type="button" class="cvx-row" data-act="sesion-preguntar">' + ico('power') + '<span class="cvx-row__txt">' + esc(tx('cerrarSesion')) + '</span></button>'
			+ '</main>', acciones(btn(tx('escribirTienda'), '', { href: m.escribir || '#', icono: 'chat' }) ), 'ayuda');
	}
	function pantallaZonas(m) {
		var elegidas = m.zonas || [];
		var todas = m.todasZonas || [];
		var chips = todas.map(function (z) {
			var on = elegidas.indexOf(z) !== -1;
			return '<button type="button" class="cvx-chip" data-act="chip" data-zona="' + esc(z) + '" aria-pressed="' + on + '">' + (on ? ico('check') : '') + esc(z) + '</button>';
		}).join('');
		return shell(m, top(atras('#ayuda')) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('zonasTitulo')) + '</h1>'
			+ '<div class="cvx-chips">' + chips + '</div>'
			+ '<div class="cvx-linea"><span>' + esc(tx('soloMisZonas')) + '</span><button type="button" class="cvx-switch" id="pl-solo" data-act="solo" role="switch" aria-pressed="' + (m.solo ? 'true' : 'false') + '" aria-label="' + esc(tx('soloMisZonas')) + '"><i></i></button></div>'
			+ '<div class="cvx-linea"><span>' + esc(tx('meDesconecto')) + '</span><input id="pl-hasta" class="cvx-hora" type="time" value="' + esc(m.hasta || '') + '" aria-label="' + esc(tx('meDesconecto')) + '"></div>'
			+ '</main>', acciones(btn(tx('guardar'), 'ajustes-guardar')));
	}
	function pantallaCompaneros(m) {
		var rows = (m.companeros || []).map(function (p) {
			return '<div class="cvx-row">' + vehLista(p) + '<span class="cvx-row__txt">' + esc(p.name) + '</span></div>';
		}).join('') || '<p class="cvx-sub">' + esc(tx('sinCompaneros')) + '</p>';
		return shell(m, top(atras('#ayuda')) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('buscarCompanero')) + '</h1>'
			+ '<div class="cvx-buscar"><span>' + ico('lupa') + '</span><input id="pl-busca-compa" type="search" data-act="busca-compa" value="' + esc(m.buscaCompa || '') + '" aria-label="' + esc(tx('buscarCompanero')) + '"></div>' + rows + '</main>');
	}
	function pantallaMensajeria(m) {
		return shell(m, top(atras('#ayuda')) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('tuMensajeria')) + '</h1>'
			+ '<p style="margin-top:16px"><a class="cvx-enlace" href="#tarifas">' + esc(tx('verTodos')) + '</a></p></main>');
	}
	function pantallaSuelto(m) {
		var c = m.carrera || {};
		return shell(m, top(atras('#algo/' + c.id)) + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('sueltaPregunta')) + '</h1><p class="cvx-sub">#' + esc(c.number || '') + '</p></main>',
			acciones(btn(tx('sueltaSi'), 'suelto', { id: c.id }) + textBtn(tx('sigoConElla'), 'ir-algo', { id: c.id })));
	}
	function pantallaVacio(m) {
		return shell(m, '<main class="cvx-main cvx-centro"><h1 class="cvx-h">' + esc(tx('marca')) + '</h1><p>' + esc(tx('primeraVez')) + '</p>'
			+ btn(tx('probarOtra'), 'retry') + '</main>');
	}

	function elegir(m) {
		if (m.capturaNombre === '01-carga' || (m.loading && !m.hoy && !m.blocked)) { return pantallaCarga(); }
		if (m.blocked && (m.blocked.code === 'palla_nolink' || m.blocked.code === 'palla_token')) {
			return m.entrarPaso === 'codigo' ? pantallaCodigo(m) : pantallaEntrar(m);
		}
		if (m.blocked) { return pantallaVacio(m); }
		if (!m.hoy) { return m.loading ? pantallaCarga() : pantallaVacio(m); }
		if (!m.permisosOk && !m.practica) { return pantallaPermisos(m); }
		var v = m.view || 'carreras';
		if (m.fase && (m.fase.tipo === 'tuya' || m.fase.tipo === 'otro')) { return pantallaResultado(m); }
		if (m.pending && (v === 'carreras' || v === 'anotado')) { return pantallaAnotado(m); }
		if (v === 'pedido') { return pantallaDetalle(m); }
		if (v === 'cobrar') { return pantallaCobrar(m); }
		if (v === 'hecho') { return pantallaHecho(m); }
		if (v === 'algo') { return pantallaAlgo(m); }
		if (v === 'problema') { return pantallaProblema(m); }
		if (v === 'suelto') { return pantallaSuelto(m); }
		if (v === 'pasar') { return pantallaPasar(m); }
		if (v === 'esperando') { return pantallaEsperando(m); }
		if (v === 'lista') { return pantallaLista(m); }
		if (v === 'dinero') { return pantallaDinero(m); }
		if (v === 'tarifas' && m.id === 'todos') { return pantallaTodos(m); }
		if (v === 'tarifas') { return pantallaTarifas(m); }
		if (v === 'ayuda') { return pantallaAyuda(m); }
		if (v === 'ajustes') { return pantallaZonas(m); }
		if (v === 'companeros') { return pantallaCompaneros(m); }
		if (v === 'mensajeria') { return pantallaMensajeria(m); }
		if (v === 'carrera' && m.carrera) {
			if (m.carrera.pase && m.carrera.pase.toName) { return pantallaEsperando(m); }
			// seguimiento-vivo-1712: «en camino» es S4/S5 (pantallaVivo); pantallaEntregar queda para la captura del kit
			if (m.carrera.stage === 'incident') { return pantallaAlgo(m); }
			if (m.carrera.stage === 'pickup' || m.carrera.stage === 'route') { return pantallaVivo(m); } // seguimiento-vivo-1712
			return pantallaRecoger(m);
		}
		if (m.offers && m.offers.length && v === 'carreras' && !m.verInicio) { return pantallaOferta(m); }
		return pantallaInicio(m);
	}

	function pintar(m) { return elegir(m || {}); }

	function demoCarrera(opts) {
		opts = opts || {};
		return {
			id: 4521, number: '4521', stage: opts.stage || 'pickup', when: 'hoy por la tarde',
			customer: { name: 'Cliente de ejemplo', address: 'Dirección de ejemplo', zone: 'Siboney, Playa', phone: '5350000000' },
			items: ['Cojín decorativo', 'Cojín decorativo', 'Cojín decorativo', 'Cojín decorativo'],
			pickup: { place: 'Casa Viva · Conill A esq. 45 #864', zone: 'Nuevo Vedado', hours: 'de 10:00 a. m. a 5:00 p. m.' },
			money: { prepaid: !!opts.prepaid, transfer: !!opts.transfer, productsText: opts.prepaid ? '' : '44 USD', feeText: '2.800 CUP', products: { USD: 44 } },
			pase: opts.pase || null, map: 'https://www.google.com/maps/search/?api=1&query=Siboney'
		};
	}
	function demoOferta() {
		return { id: 4521, number: '4521', from: 'Casa Viva · Nuevo Vedado', zone: 'Siboney, Playa', when: 'hoy por la tarde', items: [1, 2, 3, 4], feeText: '2.800 CUP', collect: '44 USD' };
	}

	function captura(id) {
		var C = w.PALLA || {};
		var base = { view: 'carreras', C: C, permisosOk: true, hoy: { dinero: { earnedText: '8.100', pendingText: '88 USD', rows: [{ zone: 'Siboney, Playa', feeText: '2.800 CUP' }, { zone: 'Arimao, La Lisa', feeText: '2.900 CUP' }, { zone: 'Cubanacán, Playa', feeText: '2.400 CUP' }] } }, disp: { on: true }, carreras: [], ofertas: [], tarifas: C.tarifas || w.PALLA_TARIFAS || [], capturaNombre: id };
		var c = demoCarrera();
		var map = {
			'01-carga': { loading: true, hoy: null, permisosOk: false },
			'02-entrar': { hoy: null, blocked: { code: 'palla_nolink' }, entrarTel: '5123 4567' },
			'03-codigo': { hoy: null, blocked: { code: 'palla_nolink' }, entrarPaso: 'codigo', entrarTel: '5123 4567', codigo: '471' },
			'03-codigo-error': { hoy: null, blocked: { code: 'palla_nolink' }, entrarPaso: 'codigo', entrarTel: '5123 4567', codigo: '4719', codigoMal: true },
			'04-permisos': { permisosOk: false, permisos: { sonido: true, ubicacion: true, despierto: false } },
			'05-inicio': { verInicio: true },
			'06-carrera-nueva': { offers: [demoOferta()], ofertaLeft: 10 },
			'06-carrera-nueva-anotado': { pending: { offer: demoOferta(), id: 4521 }, offers: [demoOferta()] },
			'07-resultado-es-tuya': { fase: { tipo: 'tuya', id: 4521, fee: '2.800 CUP', zona: 'Siboney, Playa' } },
			'07-resultado-la-cogio-otro': { fase: { tipo: 'otro' } },
			'08-recoger': { view: 'carrera', carrera: c },
			'09-detalle': { view: 'pedido', carrera: c },
			'10-entregar': { view: 'carrera', carrera: demoCarrera({ stage: 'route' }) },
			'11-cobrar': { view: 'cobrar', carrera: demoCarrera({ stage: 'route' }), form: { como: 'efectivo' } },
			'11-cobrar-ya-pagado': { view: 'cobrar', carrera: demoCarrera({ stage: 'route', prepaid: true }) },
			'12-entregado': { view: 'hecho', carrera: demoCarrera({ stage: 'delivered' }), cobro: { efectivo: true, fee: '2.800 CUP' } },
			'12-entregado-transferencia': { view: 'hecho', carrera: demoCarrera({ stage: 'delivered', transfer: true }), cobro: { efectivo: false, fee: '2.800 CUP' } },
			'13-algo-pasa': { view: 'algo', carrera: c },
			'14-pasar': { view: 'pasar', carrera: c, companeros: [{ id: 1, name: 'Yoel M.' }, { id: 2, name: 'Dayan F.' }, { id: 3, name: 'Andrés L.' }, { id: 4, name: 'Lisandra V.' }], form: { to: 1 } },
			'14-pasar-esperando': { view: 'esperando', carrera: demoCarrera({ pase: { toName: 'Yoel M.' } }) },
			'15-mis-carreras': { view: 'lista', carreras: [demoCarrera({ stage: 'route' })], programadas: [{ id: 4520, number: '4520', zone: 'Colón, Centro Habana', when: 'Mañana · por la mañana' }] },
			'16-mi-dinero': { view: 'dinero', dineroTab: 'hoy' },
			'17-tarifas': { view: 'tarifas', tarifaQ: 'Siboney' },
			'18-tarifas-todos': { view: 'tarifas', id: 'todos', muniAbierto: 'Playa' },
			'19-ayuda': { view: 'ayuda', avisosOn: true },
			'20-zonas-horario': { view: 'ajustes', todasZonas: ['Playa', 'Plaza', 'Centro Habana', 'Cerro', 'Diez de Octubre'], zonas: ['Playa', 'Plaza'], solo: true, hasta: '18:00' },
			'21-sin-senal': { verInicio: true, offline: true },
			'22-practica': { practica: true, offers: [demoOferta()], ofertaLeft: 10 }
		};
		var extra = map[id] || map['05-inicio'];
		var model = {};
		Object.keys(base).forEach(function (k) { model[k] = base[k]; });
		Object.keys(extra).forEach(function (k) { model[k] = extra[k]; });
		if (extra.hoy === null) { model.hoy = null; }
		model.dinero = (model.hoy && model.hoy.dinero) || base.hoy.dinero;
		model.C = Object.assign({ horario: 'de 10:00 a. m. a 5:00 p. m.', horarioDias: 'todos los días', efectivoHora: '4:00 p. m.', paseMin: 5, porConfirmar: ['San Miguel del Padrón'], storeMap: '#' }, C);
		return pintar(model);
	}

	w.PallaUI = { pintar: pintar, captura: captura, tx: tx, tarifaHit: tarifaHit };
})(window);
