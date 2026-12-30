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
		origen: '<circle cx="12" cy="12" r="7.5"/>', // mi-cuenta-1712: «Recoger» en Carrera nueva
		tramo: '<circle cx="6" cy="17" r="2"/><circle cx="18" cy="7" r="2"/><path d="M7.6 15.6C10 13 9 11 12 10.5s4.4-1.1 4.6-2.1"/>', // mi-cuenta-1712: «Distancia»
		telefono: '<path d="M8 3h3l1 4-2 1a12 12 0 0 0 6 6l1-2 4 1v3a2 2 0 0 1-2 2A16 16 0 0 1 6 5a2 2 0 0 1 2-2z"/>',
		camara: '<path d="M4 8h3l1.6-2h6.8L17 8h3v11H4z"/><circle cx="12" cy="13" r="3.4"/>', // palla-perfil-1712
		estrella: '<path d="M12 3.6l2.5 5.3 5.8.7-4.3 4 1.1 5.7L12 16.5l-5.1 2.8 1.1-5.7-4.3-4 5.8-.7z"/>',
		carne: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="11" r="2"/><path d="M5.5 16c.5-1.6 1.6-2.4 3-2.4s2.5.8 3 2.4M14 10h4M14 13h4"/>',
		candado: '<rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5M12 14.5v2"/>',
		moto: '<circle cx="6" cy="16.5" r="2.8"/><circle cx="18" cy="16.5" r="2.8"/><path d="M6 16.5h6l3-5.5h-4M15 11l3 5.5M13 7h3l1 4"/>',
		auto: '<path d="M4 14l2-5h12l2 5v4h-2v-1H6v1H4z"/><circle cx="7.5" cy="14.5" r="1.2"/><circle cx="16.5" cy="14.5" r="1.2"/>',
		pasar: '<circle cx="8" cy="8" r="2.3"/><path d="M4.5 18c.5-2.4 1.8-3.6 3.5-3.6S11 15.6 11.5 18"/><path d="M14 8h6M17 5l3 3-3 3"/>',
		tarjeta: '<rect x="2.5" y="5.5" width="19" height="13" rx="2.2"/><path d="M2.5 10h19M6.5 14.5h4"/>',
		copiar: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>'
	};
	function ico(n) { return '<svg class="cvx-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (PATH[n] || '') + '</svg>'; }
	function cifraSinCup(t) {
		if (t === '—' || t == null || t === '') { return t === '—' ? '—' : '0'; }
		return String(t).replace(/\s*CUP\s*$/i, '').trim() || '0';
	}
	var MARCA = '<svg viewBox="0 0 1000 1000" aria-hidden="true"><rect width="1000" height="1000" rx="220" fill="#FFC21A"/><path fill="#1A1714" fill-rule="evenodd" d="M600 240A160 160 0 0 1 760 400A160 160 0 0 1 600 560L390 560L390 732A28 28 0 0 1 362 760L268 760A28 28 0 0 1 240 732L240 268A28 28 0 0 1 268 240Z M615.67 386.42A14 14 0 0 1 615.67 413.58L407.4 465.65A14 14 0 0 1 390 452.07L390 347.93A14 14 0 0 1 407.4 334.35Z"/></svg>';
	var MAPA = '<svg class="cvx-mapa-dibujo" viewBox="0 0 342 240" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="342" height="240" fill="#e6dfd3"/><path fill="#b9ced8" d="M0 0h342v72H0z"/><path fill="#e7e0d4" d="M0 58c36 16 78-10 128 4s86 22 128-2 86 10 86 10v170H0z"/><g fill="none" stroke="#d3cbbd" stroke-width="2.4"><path d="M0 96h342M0 124h342M0 152h342M0 180h342M0 208h342M36 70v170M84 70v170M132 70v170M180 70v170M228 70v170M276 70v170M324 70v170"/></g><rect x="196" y="132" width="46" height="32" rx="3" fill="#d7e0d0"/><path d="M40 48c30 8 50 2 80 12" fill="none" stroke="#c5d6df" stroke-width="7"/></svg>';
	var PIN_CASA = '<span class="bici-dest" aria-hidden="true"><svg width="38" height="48" viewBox="0 0 38 48"><path d="M19 46.5S3 29.6 3 18a16 16 0 1 1 32 0c0 11.6-16 28.5-16 28.5z" fill="#FFC21A" stroke="#1A1714" stroke-width="2"/><path d="M19 9.6l9.4 8.2h-2.6v9.4a1 1 0 0 1-1 1h-3.6v-6h-4.4v6h-3.6a1 1 0 0 1-1-1v-9.4H9.6z" fill="#1A1714"/><circle cx="19" cy="18.6" r="1.3" fill="#FFC21A"/></svg></span>';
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
			h += '<div class="cvx-band cvx-band--off bx-off" role="status">' + ico('wifi') + '<span>Sin señal · Quedó guardado y se envía al volver</span></div>';
		}
		if (m.practica) { h += '<div class="cvx-band cvx-band--prac" role="region"><span>' + esc(tx('practica')) + '</span><button type="button" data-act="p-salir">' + esc(tx('salir')) + '</button></div>'; }
		return h;
	}
	function top(izq) {
		// kit1612sinp (Ernesto): sin logo «P» en ninguna pantalla. Barra solo con el logo → fuera la barra entera.
		return izq ? '<header class="cvx-top"><div class="cvx-top__izq">' + izq + '</div></header>' : '';
	}
	function atras(hash) {
		var label = ' aria-label="' + esc(tx('atras')) + '">';
		if (hash) { return '<a class="cvx-back" data-act="atras" href="' + esc(hash) + '"' + label + ico('atras') + '</a>'; }
		return '<button type="button" class="cvx-back" data-act="permisos-no"' + label + ico('atras') + '</button>';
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
			+ item('#dinero', 'billetera', 'Mi dinero', 'dinero')
			+ item('#tarifas', 'lista', tx('tabTarifas'), 'tarifas')
			+ item('#ayuda', 'ayuda', tx('tabAyuda'), 'ayuda') + '</nav>';
	}
	// palla-oferta-vivo-1812 (Pedri 18-dic): si hay una carrera libre y el mensajero está en otra pantalla (Perfil, Tarifas,
	// Historial…), arriba sale un aviso para abrirla de un toque. No sale en la propia oferta, en el inicio de Carreras
	// (ahí ya se abre sola), en medio de una entrega ni en pantallas de cobro o problemas.
	function avisoOferta(m) {
		if (!m || !m.offers || !m.offers.length || m.pending || m.vistaOferta) { return ''; }
		var v = m.view || 'carreras';
		if (v === 'carreras' && !m.verInicio) { return ''; }
		if (['oferta', 'carrera', 'pedido', 'cobrar', 'hecho', 'algo', 'problema', 'suelto', 'pasar', 'esperando', 'anotado'].indexOf(v) !== -1) { return ''; }
		if (m.disp && m.disp.on === false) { return ''; }
		var o = m.offers[0], fee = feeDe(o);
		var mas = m.offers.length > 1 ? ' (y ' + (m.offers.length - 1) + ' más)' : '';
		var link = '<button type="button" class="cvx-oferta-aviso" data-act="ver-oferta"><b>' + esc(tx('carreraNueva')) + '</b>' + (fee ? ' · ' + esc(fee) : '') + esc(mas) + ' · Tocar para ver</button>';
		return v === 'carreras' && !m.offline ? '<div class="pl-oferta-acciones">' + link + '<button type="button" data-act="cojo" data-id="' + esc(o.id) + '"' + (m.busy ? ' disabled' : '') + '>Aceptar</button></div>' : link;
	}
	function contactLinks(phone, order, mapUrl) {
		var digits = String(phone || '').replace(/\D/g, '');
		var btns = [];
		if (/^53[0-9]{8}$/.test(digits)) {
			var message = 'Hola, soy el mensajero de Casa Viva. Te escribo por el pedido #' + String(order || '').replace(/^#/, '') + '.';
			btns.push('<a class="pv-qa-btn" href="https://wa.me/' + digits + '?text=' + encodeURIComponent(message) + '" target="_blank" rel="noopener noreferrer">' + ico('chat') + '<span>WhatsApp cliente</span></a>');
		}
		if (mapUrl) {
			btns.push('<a class="pv-qa-btn" href="' + esc(mapUrl) + '" target="_blank" rel="noopener noreferrer">' + ico('pin') + '<span>Mapa</span></a>');
		}
		return btns.length ? '<div class="pv-quick-actions">' + btns.join('') + '</div>' : '';
	}

	function hormoziPermsCard(m) {
		var p = m.nativePerms;
		if (!p || p.allGranted) { return ''; }
		var pill = function (ok, label) {
			return '<span class="pl-hp-pill' + (ok ? ' is-ok' : '') + '">' + esc(label) + '</span>';
		};
		return '<article class="pl-hormozi-perms" role="region" aria-label="Permisos de Pa\u2019ll\u00e1">'
			+ '<div class="pl-hp-head"><strong>Activa Pa’llá en 1 toque</strong>'
			+ '<small>Para que las carreras suenen fuerte y salten a primer plano aunque estés en otra app.</small></div>'
			+ '<div class="pl-hp-pills">'
			+ pill(!!p.notifications, 'Notificaciones')
			+ pill(!!p.location, 'GPS')
			+ pill(!!p.battery, 'Segundo plano')
			+ pill(!!p.overlay, 'Primer plano')
			+ '</div>'
			+ '<button type="button" class="pl-hp-btn" data-act="permisos-todos">Permitir todos los accesos</button>'
			+ '</article>';
	}

	// 27-dic (Pedri, iPhone): el banner de la APK salía en iOS, donde el .apk no se puede instalar, y no tenía cómo cerrarse.
	// Ahora: nunca en iPhone/iPad, nunca si ya está instalada (pantalla de inicio), y se cierra con × para siempre.
	function esIOS() {
		var ua = navigator.userAgent || '';
		return /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	}
	function yaInstalada() {
		try { return window.navigator.standalone === true || !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches); } catch (e) { return false; }
	}
	function instalacionDescartada() {
		try { return localStorage.getItem('palla_install_dismissed_v1') === '1'; } catch (e) { return false; }
	}
	function chromeApkBanner(m) {
		if (m.nativo || m.practica || esIOS() || yaInstalada() || instalacionDescartada()) { return ''; }
		return '<article class="pl-chrome-apk" role="region" aria-label="Descargar app Pa\u2019ll\u00e1">'
			+ '<div class="pl-ca-txt"><strong>📲 Instala la app Pa’llá (v2.2)</strong>'
			+ '<small>En Chrome no suena ni salta a primer plano cuando entra una carrera.</small></div>'
			+ '<a class="pl-ca-btn" href="https://casaviva.company/descargas/Palla.apk">Descargar app</a>'
			+ '<button type="button" class="pl-ca-x" data-act="instalar-cerrar" aria-label="Cerrar aviso de instalar">×</button>'
			+ '</article>';
	}

	function carrerasExtras(m) {
		if (['carreras', 'anotado'].indexOf(m.view) === -1 || m.offline) { return ''; }
		var html = hormoziPermsCard(m) + chromeApkBanner(m);
		html += (m.pases || []).map(function (p) {
			var disabled = m.busy ? ' disabled' : '';
			return '<article class="pl-carreras-mini"><strong>🔁 ' + esc(p.from) + ' te pasa #' + esc(p.number) + '</strong>'
				+ '<small>' + esc([p.zone, p.when, p.feeText].filter(Boolean).join(' · ')) + '</small>'
				+ '<div class="pl-vale-contacto"><button type="button" data-act="pase-si" data-id="' + esc(p.id) + '"' + disabled + '>La acepto</button>'
				+ '<button type="button" data-act="pase-no" data-id="' + esc(p.id) + '"' + disabled + '>No puedo</button></div></article>';
		}).join('');
		if (m.disp && m.disp.on && m.activarAvisos) {
			html += '<article class="pl-carreras-mini">'
				+ '<button type="button" data-act="push-on"' + (m.busy ? ' disabled' : '') + '>🔔 Activar avisos con sonido</button>'
				+ '</article>';
		}
		return html ? '<section class="pl-carreras-extras" aria-label="Pases y avisos">' + html + '</section>' : '';
	}

	function shell(m, cuerpo, pie, tab) {
		return '<div class="cvx">' + bandas(m) + avisoOferta(m) + carrerasExtras(m) + cuerpo + (pie || '') + (tab ? tabs(tab) : '') + (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + dialogo(m) + '</div>';
	}
	function dialogo(m) {
		if (m.confirmarDeposito) {
			var dep = m.confirmarDeposito;
			var monto = dep.amount || 'el dinero';
			return '<div class="cvx-dialog cvx-dialog--deposit" role="dialog" aria-modal="true" aria-labelledby="cvx-dep-t">'
				+ '<div class="cvx-dialog__card">'
				+ '<h2 class="cvx-dialog__title" id="cvx-dep-t">¿Seguro que depositaste el dinero?</h2>'
				+ '<p class="cvx-dialog__sub">Confirma que entregaste ' + esc(monto) + ' en la tienda Casa Viva. El pedido quedará cerrado.</p>'
				+ '<div class="cvx-dialog__actions">'
				+ '<button type="button" class="cvx-dialog__cancel" data-act="depositar-no">Cancelar</button>'
				+ '<button type="button" class="cvx-dialog__confirm" data-act="depositar-si">Sí, ya lo deposité</button>'
				+ '</div></div></div>';
		}
		if (!m.confirmarSalir) { return ''; }
		return '<div class="cvx-dialog" role="dialog" aria-modal="true" aria-labelledby="cvx-salir-t"><div><h2 class="cvx-h" id="cvx-salir-t">' + esc(tx('cerrarPregunta')) + '</h2>'
			+ btn(tx('cerrarSesion'), 'sesion-si') + textBtn(tx('ahoraNo'), 'sesion-no') + '</div></div>';
	}
	function pasos4(c) {
		var cur = 1;
		if (c.stage === 'delivered') { cur = 4; }
		else if (c.stage === 'route') { cur = 3; }
		else if (c.deliveryStatus === 'to_store' || c.enTienda) { cur = 2; }
		var items = ['En camino', 'Recogí', 'Entregué', 'Deposité $'];
		return '<ol class="pv-steps4" aria-label="Progreso de la carrera">' + items.map(function (lbl, idx) {
			var k = idx + 1;
			var cls = k < cur ? 'is-done' : (k === cur ? 'is-now' : '');
			return '<li class="' + cls + '"><span>' + esc(lbl) + '</span></li>';
		}).join('') + '</ol>';
	}
	function pasos(n) {
		var items = [['1', tx('pasoRecoger')], ['2', tx('pasoEntregar')], ['3', tx('pasoCobrar')]];
		return '<div class="cvx-steps">' + items.map(function (it, i) {
			var cls = i + 1 < n ? 'is-done' : (i + 1 === n ? 'is-on' : '');
			return '<span class="' + cls + '"><i></i><em>' + esc(it[1]) + '</em></span>';
		}).join('') + '</div>';
	}
	function cifraFalta(mny) {
		if (!mny || mny.prepaid || mny.zero) { return false; }
		if (mny.productUsd === 0 || mny.productUsd === '0' || mny.productUsd === '0.00' || mny.amountDue === 0) { return false; }
		return !!mny.unknown;
	}
	function cobroCero(mny) {
		if (!mny || mny.prepaid) { return ''; }
		if (!(mny.zero || mny.productUsd === 0 || mny.productUsd === '0' || mny.productUsd === '0.00')) { return ''; }
		if (mny.charge) { return mny.charge; }
		if (+mny.fee > 0) { return 'Producto pagado ($0). Cobrar solo mensajería · ' + (mny.feeText || ''); }
		if (mny.feeKnown === false || (mny.feeText && String(mny.feeText).indexOf('por confirmar') !== -1)) { return 'Producto pagado ($0). Mensajería por confirmar con la tienda.'; }
		return 'Ya pagado ($0). Sin cobro en puerta.';
	}
	function tiendaMonto(mny) {
		if (!mny) { return ''; }
		if (mny.prepaid || mny.zero) { return ''; }
		if (mny.productsText) { return mny.productsText; }
		if (mny.chargeShort && mny.chargeShort !== 'Nada' && mny.chargeShort !== 'Pregunta' && mny.chargeShort.indexOf('Solo mensajería') !== 0 && mny.chargeShort !== 'Sin cobro en puerta') { return mny.chargeShort; }
		return '';
	}
	function feeDe(o) { return (o && (o.feeText || (o.money && o.money.feeText))) || ''; }
	function paraTi(o) {
		if (!o) { return '0 CUP'; }
		if (o.gana != null && o.gana !== '') { return miles(o.gana) + ' CUP'; }
		if (o.money && o.money.gana != null) { return miles(o.money.gana) + ' CUP'; }
		var fee = +(o.fee || (o.money && o.money.fee) || 0);
		var cut = +(o.pallaCut || (o.money && o.money.pallaCut) || 0);
		if (fee) { return miles(Math.max(0, fee - cut)) + ' CUP'; }
		return feeDe(o) || '0 CUP';
	}
	function biciSnap() { return (w.PallaBici && w.PallaBici.snapshot) ? w.PallaBici.snapshot() : { kmText: '0,0', km: 0, speed: 0, avg: 0, kcal: 0, min: 0, pts: [] }; }
	function pasos3(n) {
		var items = ['1 Recoger', '2 Entregar', '3 Cobrar'];
		return '<div class="bici-steps">' + items.map(function (lbl, i) {
			var cls = i + 1 < n ? 'is-done' : (i + 1 === n ? 'is-on' : '');
			return '<span class="' + cls + '">' + lbl + '</span>';
		}).join('') + '</div>';
	}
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
	// palla-entrada-1712 (Ernesto 17-dic): «entrar», «entrar-email» y «crear-cuenta», fieles a los diseños aprobados.
	// La entrada por móvil + código sigue igual: mismos ids y data-act (pl-tel, codigo, pl-cod, tecla, entrar, codigo-sms).
	var G_ICO = '<svg class="cve-g" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M21.6 12.23c0-.71-.06-1.4-.18-2.05H12v3.88h5.39a4.6 4.6 0 0 1-2 3.02v2.5h3.23c1.9-1.75 2.98-4.32 2.98-7.35z"/><path fill="currentColor" d="M12 22c2.7 0 4.96-.9 6.62-2.42l-3.23-2.5c-.9.6-2.04.95-3.39.95-2.6 0-4.81-1.76-5.6-4.12H3.07v2.58A10 10 0 0 0 12 22z"/><path fill="currentColor" d="M6.4 13.91A6 6 0 0 1 6.08 12c0-.66.11-1.3.32-1.91V7.51H3.07A10 10 0 0 0 2 12c0 1.61.39 3.14 1.07 4.49l3.33-2.58z"/><path fill="currentColor" d="M12 5.98c1.47 0 2.79.5 3.83 1.5l2.87-2.87C16.95 2.99 14.7 2 12 2A10 10 0 0 0 3.07 7.51l3.33 2.58C7.19 7.74 9.4 5.98 12 5.98z"/></svg>';
	var ATRAS_ICO = '<svg class="cve-atras-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4.5"/><path d="M10.5 5.5L4 12l6.5 6.5"/></svg>';
	var OJO_ICO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></svg>';
	function entTop(volver) {
		return '<header class="cve-top' + (volver ? ' cve-top--centro' : '') + '">'
			+ (volver ? '<a class="cve-atras" href="' + esc(volver) + '" aria-label="' + esc(tx('atras')) + '">' + ATRAS_ICO + '</a>' : '')
			+ '<span class="cve-marca">' + esc(tx('marca')) + '</span></header>';
	}
	function entGoogle(m) {
		var C = m.C || {};
		if (!C.google || m.nativo) { return ''; }
		return '<div class="cve-o" aria-hidden="true"><span>' + esc(tx('o')) + '</span></div>'
			+ '<a class="cve-google" href="' + esc(C.google) + '" rel="nofollow">' + G_ICO + '<span>' + esc(tx('conGoogle')) + '</span></a>';
	}
	function entCampo(id, label, input, extra) {
		return '<label class="cve-lab" for="' + id + '">' + esc(label) + '</label><div class="cve-campo' + (extra || '') + '">' + input + '</div>';
	}
	function entClave(m, id, auto) {
		var v = (m.ent || {}).clave || '';
		return entCampo(id, tx('contrasena'), '<input id="' + id + '" type="password" autocomplete="' + auto + '" autocapitalize="none" spellcheck="false" placeholder="' + (auto === 'new-password' ? esc(tx('phClave')) : '') + '" value="' + esc(v) + '">'
			+ '<button type="button" class="cve-ojo" data-act="ver-clave" data-for="' + id + '" aria-label="' + esc(tx('verClave')) + '" aria-pressed="false">' + OJO_ICO + '</button>', ' cve-campo--clave');
	}
	function entErr(m) { return m.entErr ? '<p class="cve-err" role="alert">' + esc(m.entErr) + '</p>' : ''; }
	function pantallaEntrar(m) {
		var C = m.C || {};
		return '<div class="cvx bx"><main class="bx-main bx-center"><span class="bx-logo">' + MARCA + '</span><h1>Pa\'llá</h1><p class="bici-kicker">Coges, llevas, cobras. Sin enredos.</p>'
			+ entErr(m)
			+ '<section class="bx-card"><label class="bx-lab">Tu número de móvil<input id="pl-tel" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="12" placeholder="+53 5 123 4567" value="' + esc(m.entrarTel || '') + '"></label>'
			+ '<p class="bici-kicker">Te enviamos un código rápido para entrar.</p></section>'
			+ '<section class="bx-card bx-g"><span>' + ico('carne') + '</span><div><b>¿Eres mensajero nuevo?</b><p>Después solo subes una foto de tu carné para activar tu cuenta.</p></div></section>'
			+ '<button type="button" class="cvx-btn" data-act="codigo">Recibir código</button>'
			+ entGoogle(m)
			+ (C.clave ? '<a class="cve-link cve-link--email" href="#entrar-email">' + esc(tx('conEmail')) + '</a>' : '')
			+ (C.clave ? '<p><a class="cve-link" href="#crear-cuenta">' + esc(tx('nuevoCrea')) + '</a></p>' : '')
			+ '</main>' + (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + '</div>';
	}
	function pantallaEmail(m) {
		var e = m.ent || {};
		return '<div class="cvx cve">' + bandas(m) + entTop('#entrar')
			+ '<main class="cve-main cve-main--form cve-main--email">'
			+ entErr(m)
			+ entCampo('pl-usuario', tx('emailUsuario'), '<input id="pl-usuario" type="text" inputmode="email" autocomplete="username" autocapitalize="none" spellcheck="false" value="' + esc(e.usuario || '') + '">')
			+ entClave(m, 'pl-clave', 'current-password')
			+ '<p class="cve-olvido"><button type="button" class="cve-link" data-act="olvide-clave">' + esc(tx('olvidaste')) + '</button></p>'
			+ '<button type="button" class="cvx-btn cve-btn" data-act="entrar-clave"' + (m.busy === 'entrar' ? ' disabled' : '') + '>' + esc(tx('entrar')) + '</button>'
			+ '</main>' + (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + '</div>';
	}
	function pantallaCrear(m) {
		var e = m.ent || {};
		return '<div class="cvx cve">' + bandas(m) + entTop('#entrar')
			+ '<main class="cve-main cve-main--form cve-main--crear"><h1 class="cve-h">' + esc(tx('creaTuCuenta')) + '</h1>'
			+ entErr(m)
			+ entCampo('pl-nombre', tx('nombre'), '<input id="pl-nombre" type="text" autocomplete="name" autocapitalize="words" placeholder="' + esc(tx('phNombre')) + '" value="' + esc(e.nombre || '') + '">')
			+ entCampo('pl-movil', tx('movil'), '<span class="cve-pref cve-pref--suave">' + esc(tx('prefijo')) + '</span><input id="pl-movil" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="12" placeholder="' + esc(tx('phMovil')) + '" value="' + esc(e.movil || '') + '">', ' cve-campo--tel cve-campo--sinraya')
			+ entCampo('pl-email', tx('email'), '<input id="pl-email" type="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" placeholder="' + esc(tx('phEmail')) + '" value="' + esc(e.email || '') + '">')
			+ entClave(m, 'pl-clave', 'new-password')
			+ '<button type="button" class="cvx-btn cve-btn cve-btn--crear" data-act="crear-cuenta"' + (m.busy === 'crear' ? ' disabled' : '') + '>' + esc(tx('crearCuenta')) + '</button>'
			+ entGoogle(m)
			+ '</main>' + (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + '</div>';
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
		return '<div class="cvx">' + bandas(m) + top(atras(m.registro ? '#crear-cuenta' : '#entrar'))
			+ '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('escribeCodigo')) + '</h1>'
			+ '<p class="cvx-sub">' + esc(tx('loMandamos', { numero: ocultarTel(m.entrarTel) })) + '</p>'
			+ '<div class="cvx-puntos" aria-hidden="true">' + puntos + '</div>'
			+ '<input id="pl-cod" class="cvx-sr" inputmode="none" autocomplete="one-time-code" value="' + esc(digs) + '" aria-label="' + esc(tx('escribeCodigo')) + '">'
			+ (mal ? '<p class="cvx-err" role="alert">' + esc(tx('codigoMal')) + '</p>' : '')
			+ (m.entrarAdmin ? '<p class="cvx-sub" role="alert" style="margin-top:14px">' + esc(m.entrarAdmin) + '</p>' : '')
			+ '<p class="cvx-sub" style="margin-top:20px">' + esc(tx('noLlega')) + ' '
			+ (m.entrarSms ? '<button type="button" class="cvx-enlace" data-act="codigo-sms">' + esc(tx('mandameloSms')) + '</button> · ' : '') // palla-codigo-correo-1712: SMS solo si hay pasarela
			+ (false !== m.entrarEmail ? '<button type="button" class="cvx-enlace" data-act="codigo-email">' + esc(tx('mandameloCorreo')) + '</button> · ' : '')
			+ esc(tx('oPideseloTienda')) + '</p>'
			+ '</main>'
			+ acciones(btn(tx('entrar'), 'entrar'))
			+ '<div class="cvx-teclas">' + keys + '</div>'
			+ (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + '</div>';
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
		var snap = biciSnap();
		var activas = (m.carreras || []).filter(function (c) { return c && c.stage !== 'delivered'; });
		var n = activas.length;
		var cursoHref = n === 1 ? ('#carrera/' + activas[0].id) : (n > 1 ? '#lista' : '');
		var cursoTxt = n === 1 ? '1 carrera en curso ›' : (n + ' carreras en curso ›');
		var linea = disp.on ? ('En línea · ' + snap.kmText + ' km hoy') : 'Estás desconectado';
		var cta = disp.on ? '' : '<button type="button" class="cvx-btn bici-offline-cta" data-act="disp-on">Ponerme disponible</button>';
		return shell(m, '<main class="bici-home">'
			+ '<div class="bici-mapfill cvx-mapa">' + MAPA + '<div data-mapa-inicio></div></div>'
			+ '<div class="bici-pills">'
			+ '<button type="button" class="bici-pill" data-act="' + (disp.on ? 'disp-off' : 'disp-on') + '"><i class="bici-dot' + (disp.on ? ' is-on' : '') + '"></i>' + (disp.on ? 'Disponible' : 'Desconectado') + '</button>'
			+ '<a class="bici-pill" href="#dinero">' + esc(ganado) + ' CUP ›</a>'
			+ (n ? '<a class="bici-pill bici-curso-pill" href="' + esc(cursoHref) + '">' + esc(cursoTxt) + '</a>' : '')
			+ '</div>'
			+ '<button type="button" class="bici-gps" data-act="centrar-inicio" aria-label="Centrar en mí">' + ico('centrar') + '</button>'
			+ '<section class="bici-card"><div class="bici-card__top"><span class="bici-mark">' + MARCA + '</span><div><b>' + esc(linea) + '</b>'
			+ (n ? '<a class="bici-curso" href="' + esc(cursoHref) + '">' + esc(cursoTxt) + '</a>' : '')
			+ '</div></div>' + cta
			+ '<div class="bici-card__links"><a href="#radar">Radar</a><a href="#ajustes">Mis zonas</a>'
			+ ((m.hoy && m.hoy.tester) || m.practica ? '<button type="button" data-act="probar">Probar carrera ›</button>' : '<a href="#ayuda">Ayuda ›</a>')
			+ '</div></section></main>', '', 'carreras');
	}
	function miles(n) { return String(Math.round(+n || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
	function cupFila(v) {
		var raw = String(v == null ? '' : v).trim();
		if (!raw || raw === '—') { return raw; }
		var num = raw.replace(/\s*CUP\s*/ig, '').replace(/\./g, '').trim();
		if (!/^\d+$/.test(num)) { return raw; }
		return miles(+num) + ' CUP';
	}
	// mi-cuenta-1712 (Ernesto 17-dic, opción 1 de la tarjeta): «Carrera nueva» a pantalla crema, sin mapa. La cifra, debajo la
	// parte de Pa'llá y lo que queda para el mensajero (solo si el pedido la lleva), recoger, entregar, la distancia por carretera
	// (solo si OSRM la dio; si no, la fila no sale) y «No» / «Sí».
	function pantallaOferta(m) {
		var o = (m.offers && m.offers[0]) || {};
		var off = !!m.offline;
		m.vistaOferta = true;
		var cut = +o.pallaCut || 0;
		var parte = cut > 0 && +o.fee > 0 ? '<p class="cvx-of__parte">' + esc(tx('parteLinea', { parte: miles(cut), ti: miles(o.gana) })) + '</p>' : '';
		if (o.shippingBreakdown) parte += '<p class="cvx-of__parte" style="opacity:.82;font-size:.82rem;margin-top:2px">' + esc(o.shippingBreakdown) + '</p>';
		var muni = o.muni && sinAcento(o.muni) !== sinAcento(o.zone) && sinAcento(o.zone).indexOf(sinAcento(o.muni)) === -1 ? o.muni : '';
		var entrega = [o.zone || '', muni].filter(function (x) { return x; }).join(', ');
		var km = (m.ofKm && m.ofKm[o.id]) || (m.practica ? '4,2 km' : '');
		var fila = function (ic, label, val, attrs, valAttr) {
			return '<div class="cvx-row cvx-of__fila"' + (attrs || '') + '>' + ico(ic) + '<span class="cvx-row__txt">' + esc(label) + '<b' + (valAttr || '') + '>' + esc(val) + '</b></span></div>';
		};
		var zona = (o.zone || '').split(',')[0] || 'Zona';
		var min = (m.ofMin && m.ofMin[o.id]) || (m.practica ? '18 min' : '');
		return shell(m, '<main class="bici-oferta" data-of-oferta="' + esc(o.id) + '">'
			+ '<div class="bici-oferta__map cvx-mapa">' + MAPA + '<div data-mapa-inicio></div></div>'
			+ '<section class="bici-sheet"><div class="bici-asa" aria-hidden="true"></div>'
			+ '<p class="bici-kicker">Carrera nueva · Bici</p>'
			+ '<p class="bici-kicker">Para ti</p>'
			+ '<p class="bici-hero">' + esc(paraTi(o).replace(' CUP', '')) + '<small>CUP</small></p>'
			+ '<div class="bici-metrics"><div><b data-of-km>' + esc(km || '—') + '</b><span>Distancia</span></div>'
			+ '<div><b>' + esc(min || '—') + '</b><span>Tiempo</span></div>'
			+ '<div><b>' + esc(zona) + '</b><span>Zona</span></div></div>'
			+ '<div class="bici-ruta"><i></i><p>Casa Viva<small>Recoger</small></p><i class="is-end"></i><p>' + esc(zona) + '<small>' + esc(o.collect || '') + '</small></p></div>'
			+ '<div class="bici-actions"><button type="button" class="bici-ghost" data-act="rechazar" data-id="' + esc(o.id) + '">Pasar</button>'
			+ '<button type="button" class="cvx-btn" data-act="cojo" data-id="' + esc(o.id) + '"' + (off || m.busy ? ' disabled' : '') + '>La cojo</button></div>'
			+ '</section></main>');
	}
	// El marco común del seguimiento: bandas arriba, mapa a sangre (data-pv-app-mapa, lo monta app.js), pastilla y logo, panel crema.
	function escena(m, pill, pillHref, panel, extra, tipo) {
		return '<div class="cvx pv pv-app" data-pv-tipo="' + esc(tipo) + '">' + bandas(m) + '<div class="pv-escena"><div class="pv-mapa" data-pv-app-mapa></div>'
			+ '<header class="pv-top">' + (tipo !== 'oferta' ? '<a class="pv-atras" data-act="atras" role="button" aria-label="' + esc(tx('atras')) + '">' + ico('atras') + '</a>' : '') + (pillHref ? '<a class="pv-pill" href="' + esc(pillHref) + '">' + esc(pill) + '</a>' : '<span class="pv-pill">' + esc(pill) + '</span>') + '' + '</header>'
			+ (extra || '') + '<details class="pv-osm pv-osm--i"><summary aria-label="© OpenStreetMap">ⓘ</summary><a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap</a></details>' // mapa-1712b: solo la ⓘ en todas las vistas con mapa
			+ '<section class="pv-panel" data-pv-panel><span class="pv-asa" aria-hidden="true"></span>' + panel + '</section></div>'
			+ (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + dialogo(m) + '</div>';
	}
	function corto(n) { var p = String(n || '').trim().split(/\s+/); return p[0] ? p[0] + (p[1] && /^\p{L}/u.test(p[1]) ? ' ' + p[1].charAt(0).toUpperCase() + '.' : '') : ''; }
	// seguimiento-vivo-1712 · S1–S6: la carrera con el mapa. Las cifras (min, km, %) las pone app.js sin repintar la pantalla.
	function pantallaVivo(m) {
		var c = m.carrera || {}, cu = c.customer || {}, v = (m.vivo && m.vivo[c.id]) || {};
		var snap = biciSnap();
		var pickup = c.stage === 'pickup';
		var arrived = !pickup && !!c.arrived;
		var km = v.km || (m.ofKm && m.ofKm[c.id]) || (m.practica ? '4,2 km' : '');
		var kmVista = km || '—';
		var bannerTitulo = km || 'En camino';
		var min = v.min || (m.practica ? '18 min' : '—');
		var wa = cu.phone ? ('https://wa.me/' + String(cu.phone).replace(/\D/g, '')) : '';
		var tel = cu.phone ? ('tel:+' + String(cu.phone).replace(/\D/g, '')) : '';
		var llegar = pickup ? ((m.C && m.C.storeMap) || '#') : (m.llegar || c.map || '#');
		var pago = (c.money && c.money.prepaid) ? 'Pagado por Zelle · No cobrar efectivo' : ((c.money && c.money.transfer) ? 'Transferencia · No cobrar efectivo' : (cobroCero(c.money) || (cifraFalta(c.money) ? 'Pregunta a la tienda' : ('Cobrar ' + (tiendaMonto(c.money) || 'lo del vale')))));
		var panel = '';
		if (pickup) {
			panel = pasos3(1)
				+ '<div class="bici-hud"><div><b>' + esc(paraTi(c).replace(' CUP', '')) + '</b><span>Para ti</span></div><div><b>' + esc(kmVista) + '</b><span>Distancia</span></div><div><b>' + esc(min) + '</b><span>Tiempo</span></div></div>'
				+ '<p class="bici-kicker">Casa Viva · #' + esc(c.number || '') + '</p>'
				+ '<div class="bici-actbar"><a href="' + esc(llegar) + '" target="_blank" rel="noopener">' + ico('pin') + 'Cómo llegar</a>'
				+ '<a href="#pedido/' + esc(c.id) + '">Vale ›</a></div>'
				+ '<button type="button" class="cvx-btn" data-act="recogi" data-id="' + esc(c.id) + '">Recogí</button>';
		} else if (!arrived) {
			panel = pasos3(2)
				+ '<div class="bici-hud"><div><b>' + esc(min) + '</b><span>Tiempo</span></div><div><b>' + esc(kmVista) + '</b><span>Distancia</span></div><div><b>En ruta</b><span>Llegada</span></div></div>'
				+ '<a class="bici-rowlink" href="#pedido/' + esc(c.id) + '"><span>' + esc((cu.first || cu.name || 'Cliente') + ' · ' + (cu.address || cu.zone || '')) + '</span><span>›</span></a>'
				+ '<div class="bici-icons">' + (tel ? '<a href="' + esc(tel) + '">' + ico('telefono') + 'Llamar</a>' : '') + (wa ? '<a href="' + esc(wa) + '" target="_blank" rel="noopener">' + ico('chat') + 'WhatsApp</a>' : '') + '</div>'
				+ '<button type="button" class="cvx-btn" data-act="llegue" data-id="' + esc(c.id) + '">Llegué</button>';
		} else {
			panel = pasos3(2)
				+ '<p class="bici-kicker">Llegaste al destino · #' + esc(c.number || '') + '</p>'
				+ '<div class="bici-client"><h2>' + esc(cu.name || 'Cliente') + '</h2><p>' + esc([cu.address, cu.zone].filter(Boolean).join(', ')) + '</p>'
				+ '<p class="bici-pay">' + esc(pago) + '</p>'
				+ '<div class="bici-icons">' + (tel ? '<a href="' + esc(tel) + '">' + ico('telefono') + 'Llamar</a>' : '') + (wa ? '<a href="' + esc(wa) + '" target="_blank" rel="noopener">' + ico('chat') + 'WhatsApp</a>' : '') + '<a href="#pedido/' + esc(c.id) + '">Vale ›</a></div></div>'
				+ '<div class="cvx-swipe bici-slide" data-swipe data-id="' + esc(c.id) + '" role="button" aria-label="Desliza para entregar"><span class="cvx-swipe__bola" aria-hidden="true">' + ico('flecha') + '</span><b>Desliza para entregar</b></div>';
		}
		var nav = !pickup && !arrived;
		return '<div class="cvx"><div class="bici-vivo' + (nav ? ' is-nav' : '') + '" data-pv-tipo="carrera">' + bandas(m)
			+ '<div class="bici-vivo__map">' + MAPA + (!pickup ? PIN_CASA : '') + '<div data-mapa-inicio></div><div class="pv-mapa" data-pv-app-mapa></div></div>'
			+ '<a class="bici-pill" data-act="atras" href="#carreras" style="position:absolute;z-index:6;top:calc(12px + env(safe-area-inset-top));left:16px;width:44px;padding:0;justify-content:center" aria-label="Atrás">' + ico('atras') + '</a>'
			+ (nav ? '<div class="bici-banner"><span>' + ico('navegar') + '</span><div><b>' + esc(bannerTitulo) + '</b><span>Hacia ' + esc(cu.address || cu.zone || 'el destino') + '</span></div></div>'
				+ '<div class="bici-speed">' + esc(String(snap.speed || 0)) + ' <small>km/h</small></div>' : '')
			+ '<button type="button" class="bici-gps" data-act="pv-centrar" aria-label="Centrar en mí">' + ico('centrar') + '</button>'
			+ '<section class="bici-panel">' + panel + '</section>'
			+ (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '')
			+ '</div></div>';
	}
	function valeItemsText(list) {
		if (!list || !list.length) { return ''; }
		var same = list.every(function (x) { return x === list[0]; });
		if (same && list.length > 1) { return list.length + ' × ' + list[0]; }
		return list.join(' · ');
	}
	function valeSuppliersText(pickup) {
		var sups = (pickup && pickup.suppliers) || [];
		if (!sups.length) { return ''; }
		return sups.map(function (s) {
			return [s.name || s.title || '', s.address || s.place || '', s.phone || ''].filter(Boolean).join(' · ');
		}).filter(Boolean).join(' / ');
	}
	function valeCompacto(c, openDefault) {
		var cu = c.customer || {}, mny = c.money || {}, pk = c.pickup || {};
		var row = function (lbl, val) {
			if (!val) { return ''; }
			return '<div class="pv-vale-row"><span>' + esc(lbl) + '</span><b>' + esc(val) + '</b></div>';
		};
		var dir = [cu.address, cu.zone].filter(Boolean).join(', ');
		var cliente = [cu.name, cu.phoneLabel || (cu.phone ? '+' + cu.phone : ''), cu.altLabel ? ('Alt: ' + cu.altLabel) : ''].filter(Boolean).join(' · ');
		var recogida = valeSuppliersText(pk) || [pk.place || 'Casa Viva', pk.zone || ''].filter(Boolean).join(' · ');
		var cobrar = cobroCero(mny) || mny.charge || tiendaMonto(mny) || (mny.prepaid ? 'Ya pagado' : (cifraFalta(mny) ? 'Pregunta' : ''));
		var body = row('Productos', valeItemsText(c.items || []))
			+ row('Recoger en', recogida)
			+ row('Cliente', cliente)
			+ row('Dirección', dir)
			+ row('Referencia', cu.reference || '')
			+ row('Cobrar', cobrar)
			+ row('Mensajería', mny.feeText || '')
			+ (c.assembly ? row('Armado', c.assembly) : '')
			+ row('Horario', [c.when, c.eta].filter(Boolean).join(' · '))
			+ row('Notas', cu.note || '');
		if (!body) { return ''; }
		return '<details class="pv-vale"' + (openDefault ? ' open' : '') + '><summary>Vale #' + esc(c.number || '') + ' · ver datos</summary><div class="pv-vale-body">' + body + '</div></details>';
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
			+ '<h1 class="cvx-h">' + esc(tuya ? tx('esTuya') : (f.messenger ? 'Ya la cogió ' + f.messenger : tx('laCogioOtro'))) + '</h1>'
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
		var pk = c.pickup || {};
		var items = (function (list) {
			if (!list || !list.length) { return ''; }
			var same = list.every(function (x) { return x === list[0]; });
			var texto = same && list.length > 1 ? (list.length + ' × ' + list[0]) : '';
			if (texto) { return '<div class="cvx-row">' + ico('caja') + '<span class="cvx-row__txt">' + esc(texto) + '</span></div>'; }
			return list.map(function (it) { return '<div class="cvx-row">' + ico('caja') + '<span class="cvx-row__txt">' + esc(it) + '</span></div>'; }).join('');
		})(c.items || []);
		var supTxt = valeSuppliersText(pk);
		var recogida = supTxt || [pk.place || 'Casa Viva', pk.zone || '', pk.hours || ''].filter(Boolean).join(' · ');
		var cliente = [cu.name || '', cu.phoneLabel || (cu.phone ? '+' + cu.phone : ''), cu.altLabel ? ('Alt: ' + cu.altLabel) : ''].filter(Boolean).join(' · ');
		var cobrarTxt = cobroCero(mny) || mny.charge || tiendaMonto(mny) || (mny.prepaid ? 'Ya pagado' : (cifraFalta(mny) ? 'Pregunta' : 'Nada'));
		var cambiosHtml = (c.cambios && c.cambios.length)
			? '<div class="cvx-linea"><span>Cambios recientes</span><b>' + esc(c.cambios.join(' · ')) + '</b></div>'
			: '';
		return shell(m, top(atras('#carrera/' + c.id))
			+ '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('pedido', { pedido: c.number || '' })) + '</h1>'
			+ '<div class="cvx-row">' + ico('persona') + '<span class="cvx-row__txt">' + esc(cliente) + '</span></div>'
			+ '<div class="cvx-row">' + ico('pin') + '<span class="cvx-row__txt">' + esc([cu.address, cu.zone].filter(Boolean).join(', ')) + (cu.reference ? '<br><small>Ref: ' + esc(cu.reference) + '</small>' : '') + '</span></div>'
			+ items
			+ (recogida ? '<div class="cvx-linea"><span>Recoger en</span><b>' + esc(recogida) + '</b></div>' : '')
			+ '<div class="cvx-linea"><span>Cobrar al cliente</span><b>' + esc(cobrarTxt) + '</b></div>'
			+ (mny.bring && mny.bring !== 'Nada' ? '<div class="cvx-linea"><span>Traer a tienda</span><b>' + esc(mny.bring + (mny.bringDetail ? ' (' + mny.bringDetail + ')' : '')) + '</b></div>' : '')
			+ '<div class="cvx-linea"><span>' + esc(tx('tuMensajeria')) + '</span><b>' + esc(mny.feeText || '') + '</b></div>'
			+ (c.assembly ? '<div class="cvx-linea"><span>Armado (tuyo)</span><b>' + esc(c.assembly) + '</b></div>' : '')
			+ ((c.when || c.eta) ? '<div class="cvx-linea"><span>Horario</span><b>' + esc([c.when, c.eta].filter(Boolean).join(' · ')) + '</b></div>' : '')
			+ (cu.note ? '<div class="cvx-linea"><span>Notas</span><b>' + esc(cu.note) + '</b></div>' : '')
			+ cambiosHtml
			+ '</main>', acciones(contactLinks(cu.phone, c.number) + '<a class="cvx-pie-link" href="' + esc(m.llegar || '#') + '">' + esc(tx('comoLlegar')) + '</a>'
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
			+ '<div class="cvx-row">' + ico('billete') + '<span class="cvx-row__txt">' + esc(cobroCero(mny) || tx('paraLaTiendaLinea', { monto: tiendaMonto(mny) })) + '</span></div>'
			+ '</main>', acciones(
				'<div class="cvx-swipe" data-swipe data-id="' + esc(c.id) + '"><span class="cvx-swipe__bola" aria-hidden="true">' + ico('flecha') + '</span><b>' + esc(tx('desliza')) + '</b></div>'
				+ textBtn(tx('algoPasa'), 'ir-algo', { id: c.id })));
	}
	function pantallaCobrar(m) {
		var c = m.carrera || {};
		var mny = c.money || {};
		var prepaid = !!mny.prepaid;
		var cero = !prepaid && !cifraFalta(mny) && !!(mny.zero || cobroCero(mny));
		var como = (m.form && m.form.como) || (mny.transfer ? 'transferencia' : 'efectivo');
		var cuerpo = top('<span class="cvx-num">#' + esc(c.number || '') + '</span>') + '<main class="cvx-main">' + pasos(3);
		if (prepaid || cero) {
			cuerpo += '<h1 class="cvx-h">' + esc(tx('cobrar')) + '</h1><p class="cvx-sub">' + esc(cero ? cobroCero(mny) : tx('yaPagado')) + '</p>';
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
		var snap = biciSnap();
		var cash = mny.prepaid ? 'Pagado por Zelle · Nada que llevar a la tienda' : (mny.bring && mny.bring !== 'Nada' ? ('Para la tienda · ' + mny.bring) : 'Nada que llevar a la tienda');
		var d = (m.hoy && m.hoy.dinero) || {};
		return '<div class="cvx bici-done">' + bandas(m)
			+ '<div class="bici-done__head"><div class="bici-check">' + ico('check') + '</div><div>'
			+ '<h1>Entrega completada</h1>'
			+ '<p class="bici-kicker">#' + esc(c.number || '') + ' · Casa Viva → ' + esc((c.customer && (c.customer.zone || '')).split(',')[0] || '') + '</p>'
			+ '</div></div>'
			+ '<p class="bici-kicker" style="text-align:center;margin-top:24px">Tu mensajería</p>'
			+ '<p class="bici-plus">+' + esc(paraTi(c).replace(' CUP', '')) + ' CUP</p>'
			+ '<p class="bici-kicker" style="text-align:center">' + esc(cash) + '</p>'
			+ '<section class="bici-trip"><div class="bici-trip__map" aria-hidden="true">' + MAPA
			+ '<svg class="bici-trip__route" viewBox="0 0 280 80" aria-hidden="true"><path d="M18 58 C70 58 78 22 140 28 S210 62 262 22" fill="none" stroke="#FFC21A" stroke-width="4" stroke-linecap="round"/><circle class="bici-trip__start" cx="18" cy="58" r="6" fill="#1A1714"/><circle cx="262" cy="22" r="7" fill="#FFC21A" stroke="#1A1714" stroke-width="2"/></svg></div>'
			+ '<div class="bici-trip__kpis"><div><b>' + esc(snap.kmText) + ' km</b><span>Distancia</span></div><div><b>' + esc(String(snap.min || '—')) + ' min</b><span>Tiempo</span></div><div><b>' + esc(String(snap.avg || '—')) + ' km/h</b><span>Media</span></div><div><b>~' + esc(String(snap.kcal || 0)) + ' cal</b><span>Aprox.</span></div></div>'
			+ '<p class="bici-kicker" style="text-align:center;margin-top:10px">Hoy acumulas ' + esc(snap.kmText) + ' km · ' + esc(String(d.delivered || 0)) + ' entregas</p></section>'
			+ '<button type="button" class="cvx-btn" data-act="hecho-seguir">Seguir disponible</button>'
			+ (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '')
			+ '</div>';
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
		var min = (m.C && m.C.paseMin) || 15;
		var zona = (c.customer && c.customer.zone) || '';
		return shell(m, top('') + '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('esperando', { nombre: nombre })) + '</h1>'
			+ '<p class="cvx-sub">#' + esc(c.number || '') + (zona ? ' · ' + esc(zona) : '') + '</p>'
			+ '<p class="cvx-sub" style="margin-top:16px">' + esc(tx('siNoAcepta', { min: min })) + '</p></main>',
			acciones(btn(tx('cancelarPase'), 'pase-cancelar', { id: c.id, borde: true })));
	}
	function pantallaLista(m) {
		var carreras = m.carreras || [];
		var enCurso = carreras.filter(function (c) { return c.stage !== 'delivered'; });
		var porDepositar = carreras.filter(function (c) { return c.stage === 'delivered' && c.needsDeposit; });
		var prog = m.programadas || [];
		var paso = function (c) {
			if (c.stage === 'delivered') { return 'Paso 4 · Depositar ' + (c.depositAmountText || (c.money && c.money.bring) || 'dinero'); }
			if (c.stage === 'route') { return 'Paso 3 · Entregar al cliente'; }
			if (c.deliveryStatus === 'to_store' || c.enTienda) { return 'Paso 2 · Recoger en tienda'; }
			return 'Paso 1 · Ir a la tienda';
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
			+ (porDepositar.length ? bloque('Dinero por depositar en tienda', porDepositar, '') : '')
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
				return '<div class="cvx-row"><span class="cvx-row__txt">' + esc(r.zone || '') + '</span><span class="cvx-row__der">' + esc(cupFila(r.feeText || '')) + '</span></div>';
			}).join('');
		} else {
			var days = (m.hist && m.hist.days) || [];
			rows = days.map(function (day) {
				return '<p class="cvx-label" style="margin-top:12px">' + esc(day.label) + '</p>' + (day.rows || []).map(function (r) {
					return '<div class="cvx-row"><span class="cvx-row__txt">' + esc(r.zone || ('#' + r.number)) + '<small>' + esc(day.label) + '</small></span><span class="cvx-row__der">' + esc(cupFila(r.feeText || '')) + '</span></div>';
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
		// palla-perfil-1712: es el «Ver detalle» de la Billetera de Perfil (flecha atrás a Perfil). «Mi cuenta» siempre a mano.
		var parte = parteHtml(m);
		if (!parte && m.perfil && m.perfil.parte && m.perfil.parte.on) { parte = '<div class="cvx-parte"><a class="cvx-parte__ir" href="#cuenta"><span class="cvx-parte__l">' + esc(tx('miCuenta')) + '</span><span class="cvx-chev" aria-hidden="true">›</span></a></div>'; }
		var tot = (m.hist && m.hist[tab]) || null;
		var earnedShow = cifraSinCup(tot ? (tot.earnedText || '0') : (tab === 'hoy' ? (d.earnedText || '0') : '—'));
		var deliveredN = tot ? +(tot.count || 0) : (tab === 'hoy' ? +(d.delivered || 0) : null);
		var deliveredShow = deliveredN == null ? '—' : (deliveredN + (deliveredN === 1 ? ' entrega' : ' entregas'));
		var p = (m.hoy && m.hoy.parteApp) || null;
		var tope = p && p.tope != null ? +p.tope : 0;
		var avisoN = p && (p.avisoN != null || p.aviso != null) ? +(p.avisoN != null ? p.avisoN : p.aviso) : null;
		var pend = p ? Math.max(0, +(p.pendiente || 0)) : 0;
		var pct = tope > 0 ? Math.min(100, Math.round(pend * 1000 / tope) / 10) : 0;
		var parteBar = (p && tope > 0)
			? ('<p class="bici-kicker" style="margin-top:14px">Parte de Pa\'llá · ' + esc(miles(pend)) + ' / ' + esc(miles(tope)) + ' CUP'
				+ (avisoN != null ? (' · Aviso a los ' + esc(miles(avisoN))) : '') + '</p>'
				+ '<div class="bici-bar" role="img" aria-label="Parte de Pa\'llá ' + esc(miles(pend)) + ' de ' + esc(miles(tope)) + ' CUP"><i style="width:' + pct + '%"></i></div>')
			: '';
		var snap = biciSnap();
		var bars = (w.PallaBici && w.PallaBici.weekBars) ? w.PallaBici.weekBars() : [];
		var maxKm = Math.max(0.4, Math.max.apply(null, bars.map(function (b) { return b.km || 0; }).concat([0.4])));
		var dias = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
		var week = '<div class="bici-week">' + dias.map(function (lb, i) {
			var h = Math.max(24, Math.round(((bars[i] && bars[i].km) || 0) * 64 / maxKm));
			return '<div class="' + (bars[i] && bars[i].today ? 'is-on' : '') + '"><i style="height:' + h + 'px"></i><span>' + lb + '</span></div>';
		}).join('') + '</div>';
		var cupkm = snap.km > 0.2 ? Math.round((+(d.earned || String(d.earnedText || '0').replace(/\./g, '')) || 0) / snap.km) : 0;
		var tiendaCta = d.pendingText
			? '<a class="cvx-btn" href="#cobrar">Entregar efectivo en tienda</a><a class="bici-ghost-row" href="' + esc((m.C && m.C.storeMap) || '#') + '" target="_blank" rel="noopener">Cómo llegar a la tienda ›</a>'
			: '';
		return shell(m, '<main class="bici-money"><h1>Mi dinero</h1>'
			+ '<div class="bici-seg" role="tablist">'
			+ [['hoy', 'Hoy'], ['semana', 'Semana'], ['mes', 'Mes']].map(function (it) {
				return '<button type="button" role="tab" data-act="dtab" data-tab="' + it[0] + '" aria-selected="' + (tab === it[0]) + '">' + it[1] + '</button>';
			}).join('') + '</div>'
			+ '<p class="bici-earn">' + esc(earnedShow) + (earnedShow === '—' ? '' : ' <small>CUP</small>') + '</p>'
			+ '<p class="bici-kicker">Tu mensajería · ' + esc(deliveredShow) + '</p>'
			+ '<div class="bici-store"><div><b>Para la tienda</b><div class="bici-kicker">' + (d.pendingText ? 'Efectivo pendiente' : 'Sin efectivo pendiente') + '</div></div><b>' + esc(d.pendingText || '0 USD') + '</b></div>'
			+ tiendaCta
			+ parteBar
			+ '<section class="bici-day"><b>Mi día en bici</b>'
			+ '<div class="bici-hud" style="margin-top:10px"><div><b>' + esc(snap.kmText) + ' km</b><span>Distancia</span></div><div><b>' + esc(String(snap.avg || 0).replace('.', ',')) + ' km/h</b><span>Promedio</span></div><div><b>~' + esc(String(snap.kcal || 0)) + ' cal</b><span>Calorías</span></div></div>'
			+ (cupkm ? '<p class="bici-kicker">' + esc(miles(cupkm)) + ' CUP/km</p>' : '')
			+ week
			+ '</section>'
			+ '<div class="bici-links">'
			+ '<a class="bici-garmin" href="#libreta"><span>Mi libreta</span><span>›</span></a>'
			+ '<a class="bici-garmin" href="#mantenimiento"><span>Mi vehículo</span><span>›</span></a>'
			+ '<a class="bici-garmin" href="#garmin"><span>Mi Garmin y sensores</span><span>›</span></a>'
			+ '<a class="bici-garmin" href="#parte"><span>Parte de Pa\'llá</span><span>›</span></a>'
			+ '<a class="bici-garmin" href="#perfil"><span>Perfil</span><span>›</span></a>'
			+ '<a class="bici-garmin" href="#historial"><span>Historial</span><span>›</span></a>'
			+ '</div>' + rows + '</main>', '', 'dinero');
	}
	// parte-app-1612: línea discreta con la parte de la app (acumulado y pagado), aviso suave y, si pasó del tope, la pausa.
	function parteHtml(m) {
		var p = (m.hoy && m.hoy.parteApp) || m.parteApp;
		if (!p || !p.linea) { return ''; }
		var h = '<div class="cvx-parte"><a class="cvx-parte__ir" href="#cuenta"><span class="cvx-parte__l">' + esc(p.linea) + '</span><span class="cvx-chev" aria-hidden="true">›</span></a>'; // mi-cuenta-1712: abre «Mi cuenta»
		if (p.pausado) { h += '<p class="cvx-parte__l cvx-parte__p">' + esc(p.pausaTexto || '') + '</p>' + (p.formas ? '<p class="cvx-parte__l">' + esc(p.formas) + '</p>' : ''); }
		else if (p.aviso) { h += '<p class="cvx-parte__l">' + esc(p.aviso) + '</p>'; }
		return h + '</div>';
	}
	// mi-cuenta-1712 (Ernesto 17-dic, opción 1): «Mi cuenta» = la parte de Pa'llá del libro de cuentas (GET /palla/cuenta).
	// Pendiente, barra hasta el tope con la marca del aviso, carreras (zona, fecha, tarifa, parte) y pagos anotados.
	function pantallaCuenta(m) {
		var c = m.cuenta || {};
		var tope = c.tope != null ? +c.tope : 0, aviso = c.aviso != null ? +c.aviso : null, pend = Math.max(0, +c.pendiente || 0);
		var pct = tope > 0 ? Math.min(100, Math.round(pend * 1000 / tope) / 10) : 0, marca = (tope > 0 && aviso != null) ? Math.min(100, Math.round(aviso * 1000 / tope) / 10) : 0;
		var car = (c.carreras || []).map(function (r) {
			return '<div class="cvx-row cvx-cu__fila"><span class="cvx-row__txt">' + esc(r.zona) + '<small>' + esc(r.fecha) + '</small></span>'
				+ '<span class="cvx-row__der">' + esc(r.tarifa) + '</span><span class="cvx-cu__parte">' + esc(r.parte) + '</span></div>';
		}).join('');
		var pag = (c.pagos || []).map(function (p) {
			return '<div class="cvx-row cvx-cu__fila"><span class="cvx-row__txt">' + esc(p.metodo) + '<small>' + esc(p.fecha) + '</small></span>'
				+ '<span class="cvx-row__der">' + esc(p.importe) + '</span></div>';
		}).join('');
		var cuerpo = '<main class="cvx-main cvx-cu"><div class="cvx-cu__top">' + atras('#dinero') + '</div>'
			+ '<h1 class="cvx-h">' + esc(tx('miCuenta')) + '</h1>'
			+ '<p class="cvx-label">' + esc(tx('pendientePalla')) + '</p>'
			+ '<p class="cvx-cifra cvx-cu__cifra">' + esc(m.cuenta && !c.error ? (c.pendienteText || (miles(pend) + ' ' + tx('cup'))) : '—') + '</p>'
			+ (tope > 0 ? ('<div class="cvx-cu__barra" role="img" aria-label="' + esc(miles(pend) + ' / ' + miles(tope)) + '"><i style="width:' + pct + '%"></i>' + (aviso != null ? '<b style="left:' + marca + '%"></b>' : '') + '</div>'
			+ '<div class="cvx-cu__escala" aria-hidden="true">' + (aviso != null ? '<span style="left:' + marca + '%">' + esc(miles(aviso)) + '</span>' : '') + '<span class="cvx-cu__fin">' + esc(miles(tope)) + '</span></div>') : '')
			+ (c.pausado ? '<p class="cvx-cu__nota">' + esc(c.pausaTexto || '') + (c.formas ? ' ' + esc(c.formas) : '') + '</p>' : '')
			+ '<a class="cvx-btn-slim cvx-cu__pagar" href="#transferir">' + ico('tarjeta') + '<span>' + esc(tx('pagarPorTransferencia')) + '</span></a>'
			+ (car ? '<p class="cvx-label cvx-cu__sec">' + esc(tx('cuentaCarreras')) + '</p>' + car : '')
			+ (pag ? '<p class="cvx-label cvx-cu__sec">' + esc(tx('cuentaPagos')) + '</p>' + pag : '')
			+ (c.error ? '<p class="cvx-cu__nota">' + esc(tx('sinSenal')) + '</p>' : '')
			+ '</main>';
		return shell(m, cuerpo, '', 'perfil'); // palla-perfil-1712
	}
	function pantallaTransferir(m) {
		var tr = m.transf || {};
		var sal = tr.saldo || {};
		var c = m.cuenta || {};
		var pend = sal.pendiente != null ? Math.max(0, +sal.pendiente || 0) : Math.max(0, +c.pendiente || 0);
		var pendTxt = sal.pendienteText || c.pendienteText || (miles(pend) + ' ' + tx('cup'));
		var tarjetas = Array.isArray(tr.tarjetas) ? tr.tarjetas : [];
		var reportes = Array.isArray(tr.reportes) ? tr.reportes : [];
		var f = m.transfForm || {};
		var copiadoKey = m.transfCopiado || '';
		var selId = f.tarjeta_id || (tarjetas[0] ? tarjetas[0].id : '');
		var montoVal = f.monto != null ? String(f.monto) : (pend > 0 ? String(pend) : '');
		var refVal = f.referencia != null ? String(f.referencia) : '';

		var saldoCard = '<section class="cvx-tr-saldo" aria-label="' + esc(tx('pendientePalla')) + '">'
			+ '<p class="cvx-tr-saldo__l">' + esc(tx('pendientePalla')) + '</p>'
			+ '<p class="cvx-tr-saldo__v">' + esc(m.transfLoading && !m.transf ? '—' : pendTxt) + '</p>'
			+ (sal.pausado ? '<p class="cvx-tr-saldo__p">' + esc(sal.pausaTexto || '') + '</p>' : '')
			+ '</section>';

		var copyBtn = function (valor, key, aria) {
			var isOk = copiadoKey === key;
			return '<button type="button" class="cvx-tr-copy' + (isOk ? ' is-ok' : '') + '" data-act="tr-copiar" data-copy="' + esc(valor) + '" data-k="' + esc(key) + '" aria-label="' + esc(aria) + '">'
				+ ico(isOk ? 'check' : 'copiar') + '<span>' + esc(isOk ? tx('copiado') : tx('copiar')) + '</span></button>';
		};

		var tarjetasHtml = '';
		if (m.transfLoading && !m.transf) {
			tarjetasHtml = '<div class="cvx-card-b"><p class="cvx-subp__nota" style="margin:0">Cargando tarjetas…</p></div>';
		} else if (!tarjetas.length) {
			tarjetasHtml = '<div class="cvx-card-b"><p class="cvx-subp__nota" style="margin:0">' + esc(tx('sinTarjetasTransf')) + '</p></div>';
		} else {
			tarjetasHtml = tarjetas.map(function (t) {
				var badge = [t.banco, t.moneda].filter(Boolean).join(' · ');
				return '<div class="cvx-card-b cvx-tr-card">'
					+ '<div class="cvx-tr-card__hd"><b>' + esc(t.alias || 'Tarjeta') + '</b>' + (badge ? '<span class="cvx-tr-tag">' + esc(badge) + '</span>' : '') + '</div>'
					+ '<div class="cvx-tr-dato"><div><span>' + esc(tx('numeroTarjeta')) + '</span><strong class="cvx-tr-num">' + esc(t.numero) + '</strong></div>' + copyBtn(t.numeroCopiar || t.numero, 'num-' + t.id, 'Copiar número de tarjeta') + '</div>'
					+ (t.movil ? '<div class="cvx-tr-dato"><div><span>' + esc(tx('movilConfirmar')) + '</span><strong class="cvx-tr-num">' + esc(t.movil) + '</strong></div>' + copyBtn(t.movilCopiar || t.movil, 'mov-' + t.id, 'Copiar móvil a confirmar') + '</div>' : '')
					+ (t.titular ? '<p class="cvx-tr-meta"><span>' + esc(tx('titular')) + ':</span> ' + esc(t.titular) + '</p>' : '')
					+ (t.nota ? '<p class="cvx-tr-nota">' + esc(t.nota) + '</p>' : '')
					+ '</div>';
			}).join('');
		}

		var formHtml = '';
		if (tarjetas.length) {
			var selTarj = tarjetas.length > 1
				? '<div class="cvx-campo"><label>Tarjeta usada</label><div class="cvx-tr-sel">'
					+ tarjetas.map(function (t) {
						var on = String(t.id) === String(selId);
						return '<button type="button" class="cvx-tr-sel__b' + (on ? ' is-on' : '') + '" data-act="tr-tarjeta" data-v="' + esc(t.id) + '" aria-pressed="' + on + '">' + esc(t.alias) + '</button>';
					}).join('') + '</div></div>'
				: '';
			var prevUrl = m.transfPreview || '';
			var fotoHtml = '<div class="cvx-campo"><label>' + esc(tx('capturaComprobante')) + '</label>'
				+ '<div class="cvx-tr-foto' + (prevUrl ? ' has-img' : '') + '">'
				+ (prevUrl ? '<img src="' + esc(prevUrl) + '" alt="Captura del comprobante">' : '')
				+ '<button type="button" class="cvx-tr-foto__btn" data-act="tr-foto-btn">' + ico('camara') + '<span>' + esc(prevUrl ? tx('cambiarComprobante') : tx('subirComprobante')) + '</span></button>'
				+ '<input id="pl-tr-foto" type="file" accept="image/jpeg,image/png,image/webp" hidden></div></div>';
			var aviso = m.transfErr ? '<p class="cvx-alerta-mal" role="alert">' + esc(m.transfErr) + '</p>'
				: (m.transfOk ? '<p class="cvx-alerta-ok" role="status">' + esc(m.transfOk) + '</p>' : '');
			formHtml = '<div class="cvx-card-b">'
				+ '<div class="cvx-card-b__hd"><b>' + esc(tx('reportarTransf')) + '</b></div>'
				+ selTarj
				+ '<div class="cvx-campo"><label for="pl-tr-monto">' + esc(tx('montoEnviadoCup')) + '</label><input id="pl-tr-monto" data-tr="monto" type="number" inputmode="numeric" min="1" step="1" placeholder="Ej. 1500" value="' + esc(montoVal) + '"></div>'
				+ '<div class="cvx-campo"><label for="pl-tr-ref">' + esc(tx('referenciaOpcional')) + '</label><input id="pl-tr-ref" data-tr="referencia" type="text" maxlength="80" placeholder="Ej. TM982314" value="' + esc(refVal) + '"></div>'
				+ fotoHtml
				+ aviso
				+ '<button type="button" class="cvx-btn-slim" data-act="tr-enviar"' + (m.transfSubiendo ? ' disabled' : '') + '>' + esc(m.transfSubiendo ? 'Enviando…' : tx('enviarComprobante')) + '</button>'
				+ '</div>';
		}

		var pillCls = { pendiente: 'cvx-pill--pend', confirmado: 'cvx-pill--ok', rechazado: 'cvx-pill--mal' };
		var histHtml = '';
		if (reportes.length) {
			histHtml = '<div class="cvx-card-b">'
				+ '<div class="cvx-card-b__hd"><b>' + esc(tx('tusTransferencias')) + '</b></div>'
				+ '<div class="cvx-tr-hist">'
				+ reportes.map(function (r) {
					var cls = pillCls[r.estado] || 'cvx-pill--pend';
					return '<div class="cvx-tr-item">'
						+ '<div class="cvx-tr-item__top"><strong>' + esc(r.montoText || (miles(r.monto) + ' ' + tx('cup'))) + '</strong><span class="cvx-pill ' + cls + '">' + esc(r.estadoTexto || r.estado) + '</span></div>'
						+ '<p class="cvx-tr-item__sub">' + esc([r.tarjetaAlias, r.fecha].filter(Boolean).join(' · ')) + (r.referencia ? ' · Ref: ' + esc(r.referencia) : '') + '</p>'
						+ (r.estado === 'rechazado' && r.motivo ? '<p class="cvx-tr-item__mot">Motivo: ' + esc(r.motivo) + '</p>' : '')
						+ '</div>';
				}).join('')
				+ '</div></div>';
		}

		var cuerpo = '<main class="cvx-main cvx-subp">'
			+ '<div class="cvx-subp__top">' + atras('#cuenta') + '</div>'
			+ '<h1 class="cvx-subp__h">' + esc(tx('pagarPorTransferencia')) + '</h1>'
			+ saldoCard
			+ tarjetasHtml
			+ formHtml
			+ histHtml
			+ '</main>';
		return shell(m, cuerpo, '', 'perfil');
	}
	function pantallaMiTarjeta(m) {
		var pf = m.perfil || {}, yo = (m.hoy && m.hoy.yo) || {};
		var t = m.miTarjeta || pf.miTarjeta || {};
		var f = m.mtForm || {};
		var guardada = !!t.guardada;
		var numVal = f.numero != null ? String(f.numero) : (t.numero || '');
		var movVal = f.movil != null ? String(f.movil) : (t.movil || '');
		var titVal = f.titular != null ? String(f.titular) : (t.titular || pf.nombre || yo.name || '');
		var bancoVal = f.banco || t.banco || 'Transfermóvil';
		var monVal = f.moneda || t.moneda || 'CUP';

		var dig = numVal.replace(/\D/g, '').slice(0, 16);
		var previewNum = dig ? dig.replace(/(.{4})/g, '$1 ').trim() : '•••• •••• •••• ••••';
		var isCopiado = m.mtCopiado === 'num';

		var cardPrev = '<section class="cvx-mt-card" aria-label="' + esc(tx('miTarjetaCobro')) + '">'
			+ '<div class="cvx-mt-card__top"><span class="cvx-mt-card__bank">' + esc(bancoVal) + '</span><span class="cvx-mt-card__mon">' + esc(monVal) + '</span></div>'
			+ '<p class="cvx-mt-card__num">' + esc(previewNum) + '</p>'
			+ '<div class="cvx-mt-card__bot"><div><span class="cvx-mt-card__lbl">' + esc(tx('titular')) + '</span><b class="cvx-mt-card__tit">' + esc(titVal || '—') + '</b>'
			+ (movVal ? '<span class="cvx-mt-card__mov">' + esc(tx('movilConfirmar')) + ': ' + esc(movVal) + '</span>' : '')
			+ '</div>'
			+ (guardada && t.numeroCopiar ? '<button type="button" class="cvx-mt-copy' + (isCopiado ? ' is-ok' : '') + '" data-act="mt-copiar" data-copy="' + esc(t.numeroCopiar) + '" aria-label="Copiar número de tarjeta">' + ico(isCopiado ? 'check' : 'copiar') + '<span>' + esc(isCopiado ? tx('copiado') : tx('copiar')) + '</span></button>' : '')
			+ '</div></section>';

		var bancos = ['Transfermóvil', 'EnZona', 'Clásica', 'Otro'];
		var monedas = ['CUP', 'USD', 'MLC'];
		var bancoPills = '<div class="cvx-tr-sel">' + bancos.map(function (b) {
			var on = b === bancoVal;
			return '<button type="button" class="cvx-tr-sel__b' + (on ? ' is-on' : '') + '" data-act="mt-banco" data-v="' + esc(b) + '" aria-pressed="' + on + '">' + esc(b) + '</button>';
		}).join('') + '</div>';
		var monPills = '<div class="cvx-tr-sel">' + monedas.map(function (mo) {
			var on = mo === monVal;
			return '<button type="button" class="cvx-tr-sel__b' + (on ? ' is-on' : '') + '" data-act="mt-moneda" data-v="' + esc(mo) + '" aria-pressed="' + on + '">' + esc(mo) + '</button>';
		}).join('') + '</div>';

		var aviso = m.mtErr ? '<p class="cvx-alerta-mal" role="alert">' + esc(m.mtErr) + '</p>'
			: (m.mtOk ? '<p class="cvx-alerta-ok" role="status">' + esc(m.mtOk) + '</p>' : '');

		var borrarHtml = '';
		if (guardada) {
			if (m.mtConfirmBorrar) {
				borrarHtml = '<div class="cvx-mt-confirm"><p>¿Borrar tu tarjeta guardada?</p><div class="cvx-mt-confirm__btns">'
					+ '<button type="button" class="cvx-mt-del-si" data-act="mt-borrar-si"' + (m.mtGuardando ? ' disabled' : '') + '>Sí, borrar</button>'
					+ '<button type="button" class="cvx-mt-del-no" data-act="mt-borrar-no">Cancelar</button></div></div>';
			} else {
				borrarHtml = '<p class="cvx-mt-del-wrap"><button type="button" class="cvx-text" data-act="mt-borrar-pedir">' + esc(tx('borrarTarjeta')) + '</button></p>';
			}
		}

		var formHtml = '<div class="cvx-card-b">'
			+ '<div class="cvx-campo"><label for="pl-mt-num">' + esc(tx('numeroTarjeta')) + '</label><input id="pl-mt-num" data-mt="numero" type="text" inputmode="numeric" maxlength="23" placeholder="9225 9598 0000 0000" value="' + esc(numVal) + '"></div>'
			+ '<div class="cvx-campo"><label for="pl-mt-movil">' + esc(tx('movilConfirmar')) + '</label><input id="pl-mt-movil" data-mt="movil" type="text" inputmode="tel" maxlength="16" placeholder="5123 4567" value="' + esc(movVal) + '"></div>'
			+ '<div class="cvx-campo"><label for="pl-mt-titular">' + esc(tx('titular')) + '</label><input id="pl-mt-titular" data-mt="titular" type="text" maxlength="80" placeholder="Nombre del titular" value="' + esc(titVal) + '"></div>'
			+ '<div class="cvx-campo"><label>' + esc(tx('bancoVia')) + '</label>' + bancoPills + '</div>'
			+ '<div class="cvx-campo"><label>' + esc(tx('moneda')) + '</label>' + monPills + '</div>'
			+ aviso
			+ '<button type="button" class="cvx-btn-slim" data-act="mt-guardar"' + (m.mtGuardando ? ' disabled' : '') + '>' + esc(m.mtGuardando ? 'Guardando…' : (guardada ? tx('actualizarTarjeta') : tx('guardarTarjeta'))) + '</button>'
			+ borrarHtml
			+ '</div>';

		var cuerpo = '<main class="cvx-main cvx-subp">'
			+ '<div class="cvx-subp__top">' + atras('#perfil') + '</div>'
			+ '<h1 class="cvx-subp__h">' + esc(tx('miTarjetaCobro')) + '</h1>'
			+ '<p class="cvx-subp__nota">' + esc(tx('miTarjetaNota')) + '</p>'
			+ cardPrev
			+ formHtml
			+ '</main>';
		return shell(m, cuerpo, '', 'perfil');
	}
	function pantallaValeHistorial(m) {
		var record = m.histVale || {}, vale = record.vale;
		var body = '<div class="cvx-subp__top">' + atras('#historial') + '</div>';
		if (!vale) {
			body += '<p role="status">' + esc(record.loading || !m.histVale ? 'Cargando vale…' : (record.error || 'No encuentro ese vale.')) + '</p>';
		} else {
			body += '<h1 class="cvx-subp__h">Vale ' + esc(vale.ref) + '</h1>'
				+ '<p>' + esc([vale.estado, vale.fecha].filter(Boolean).join(' · ')) + '</p>'
				+ '<strong>' + esc(vale.cliente) + '</strong>'
				+ '<p>' + esc([vale.direccion, vale.zona, vale.referencia].filter(Boolean).join(' · ')) + '</p>'
				+ contactLinks(vale.telefono, vale.ref)
				+ '<ul>' + (vale.productos || []).map(function (product) { return '<li>' + esc(product) + '</li>'; }).join('') + '</ul>'
				+ '<p>Tienda: <b>' + esc(vale.cobro) + '</b> · Ganancia: <b>' + esc(vale.ganancia_texto) + '</b></p>';
		}
		return shell(m, '<main class="cvx-main cvx-subp">' + body + '</main>', '', 'perfil');
	}

	function pantallaHistorial(m) {
		if (m.id) { return pantallaValeHistorial(m); }
		var hd = m.histDet || {};
		var periodo = m.histPeriodo || hd.periodo || 'mes';
		var tot = hd.totales || {};
		var items = Array.isArray(hd.items) ? hd.items : [];
		var loading = !!m.histDetLoading;

		var pills = '<div class="cvx-hs-pills" role="tablist" aria-label="Período">'
			+ [['hoy', tx('hoy')], ['semana', tx('semana')], ['mes', tx('mes')], ['todas', tx('todas')]].map(function (it) {
				var on = periodo === it[0];
				return '<button type="button" role="tab" class="cvx-hs-pill' + (on ? ' is-on' : '') + '" data-act="hs-periodo" data-v="' + it[0] + '" aria-selected="' + on + '">' + esc(it[1]) + '</button>';
			}).join('') + '</div>';

		var resumen = '<section class="cvx-hs-res" aria-label="Resumen del período">'
			+ '<div class="cvx-hs-res__c"><span>Carreras</span><b>' + esc(loading && !m.histDet ? '—' : miles(tot.carreras || 0)) + '</b></div>'
			+ '<div class="cvx-hs-res__c"><span>Ganaste</span><b>' + esc(loading && !m.histDet ? '—' : (tot.ganancia_texto || '0 CUP')) + '</b></div>'
			+ '<div class="cvx-hs-res__c"><span>Parte de Pa\'llá</span><b>' + esc(loading && !m.histDet ? '—' : (tot.parte_app_texto || '0 CUP')) + '</b></div>'
			+ '</section>';

		var listaHtml = '';
		if (loading && !items.length) {
			listaHtml = '<div class="bici-skel" aria-hidden="true"></div><div class="bici-skel" aria-hidden="true"></div><p class="bici-kicker">Cargando carreras…</p><button type="button" class="cvx-btn" data-act="hist-retry">Reintentar</button>';
		} else if (!items.length) {
			listaHtml = '<div class="cvx-card-b"><p class="cvx-subp__nota" style="margin:0">' + esc(tx('sinEntregasPeriodo')) + '</p></div>';
		} else {
			listaHtml = '<div class="cvx-hs-list">' + items.map(function (it) {
				var star = it.calificacion ? '<span class="cvx-hs-star" aria-label="Calificación ' + esc(it.calificacion) + ' de 5">★ ' + esc(it.calificacion) + '</span>' : '';
				return '<article class="cvx-hs-card">'
					+ '<a class="cvx-hs-card__top pl-vale-abrir" href="#historial/' + esc(it.id) + '">'
					+ '<div class="cvx-hs-card__tit"><b>' + esc(it.zona || 'Entrega') + '</b><span class="cvx-hs-ref">' + esc(it.ref || '') + '</span></div>'
					+ '<strong class="cvx-hs-gan">' + esc(it.ganancia_texto || (miles(it.ganancia_cup || 0) + ' CUP')) + '</strong>'
					+ '</a>'
					+ '<div class="cvx-hs-card__mid"><span>' + esc(it.fecha || '') + '</span>' + star + '</div>'
					+ '<div class="cvx-hs-card__bot">'
					+ '<span class="cvx-hs-chip">Tienda: <b>' + esc(it.tienda_texto || 'Sin cobro') + '</b></span>'
					+ '<span class="cvx-hs-chip">Pa\'llá: <b>' + esc(it.parte_app_texto || '0 CUP') + '</b></span>'
					+ '</div>' + contactLinks(it.telefono, it.ref) + '</article>';
			}).join('') + '</div>';
		}

		var verMas = hd.has_more
			? '<button type="button" class="cvx-btn-slim cvx-hs-mas" data-act="hs-mas"' + (m.histDetMas ? ' disabled' : '') + '>' + esc(m.histDetMas ? 'Cargando…' : tx('verMas')) + '</button>'
			: '';

		var cuerpo = '<main class="cvx-main cvx-subp">'
			+ '<div class="cvx-subp__top">' + atras('#dinero') + '</div>'
			+ '<h1 class="cvx-subp__h">' + esc(tx('historialCarreras')) + '</h1>'
			+ pills
			+ resumen
			+ listaHtml
			+ verMas
			+ '</main>';
		return shell(m, cuerpo, '', 'perfil');
	}
	function pantallaAvisos(m) {
		var av = m.avisos || {};
		var items = Array.isArray(av.items) ? av.items : [];
		var noLeidos = av.no_leidos != null ? +av.no_leidos : items.filter(function (x) { return !x.leido; }).length;
		var loading = !!m.avisosLoading;

		var topBar = '<div class="cvx-subp__top cvx-av-top">' + atras('#perfil')
			+ (noLeidos > 0 ? '<button type="button" class="cvx-av-all" data-act="av-todos">' + esc(tx('marcarTodoLeido')) + '</button>' : '')
			+ '</div>';

		var listaHtml = '';
		if (loading && !m.avisos) {
			listaHtml = '<div class="bici-skel" aria-hidden="true"></div><div class="bici-skel" aria-hidden="true"></div><p class="bici-kicker">Cargando avisos…</p><button type="button" class="cvx-btn" data-act="av-retry">Reintentar</button>';
		} else if (!items.length) {
			listaHtml = '<div class="cvx-card-b cvx-av-empty"><span class="cvx-av-empty__ic">' + ico('campana') + '</span><p class="cvx-subp__nota" style="margin:0">' + esc(tx('sinAvisos')) + '</p></div>';
		} else {
			listaHtml = '<div class="cvx-av-list">' + items.map(function (a) {
				var tipo = a.tipo === 'ok' ? 'ok' : (a.tipo === 'mal' ? 'mal' : 'info');
				var icName = tipo === 'ok' ? 'check' : (tipo === 'mal' ? 'aviso' : 'campana');
				var unread = !a.leido;
				return '<button type="button" class="cvx-av-item' + (unread ? ' is-unread' : '') + '" data-act="av-abrir" data-id="' + esc(a.id) + '" data-dest="' + esc(a.destino || '') + '">'
					+ '<span class="cvx-av-ic cvx-av-ic--' + tipo + '">' + ico(icName) + '</span>'
					+ '<span class="cvx-av-body">'
					+ '<span class="cvx-av-hd"><b>' + esc(a.titulo || '') + '</b>' + (unread ? '<i class="cvx-av-dot" aria-label="Sin leer"></i>' : '') + '</span>'
					+ (a.detalle ? '<span class="cvx-av-det">' + esc(a.detalle) + '</span>' : '')
					+ (a.fecha ? '<span class="cvx-av-f">' + esc(a.fecha) + '</span>' : '')
					+ '</span>'
					+ (a.destino ? '<span class="cvx-chev" aria-hidden="true">›</span>' : '')
					+ '</button>';
			}).join('') + '</div>';
		}

		var cuerpo = '<main class="cvx-main cvx-subp">'
			+ topBar
			+ '<h1 class="cvx-subp__h">' + esc(tx('buzonAvisos')) + '</h1>'
			+ listaHtml
			+ '</main>';
		return shell(m, cuerpo, '', 'perfil');
	}
	// palla-perfil-1712 (Ernesto 17-dic, opción 2 de Higgsfield): Perfil = cabecera con foto, Billetera oscura y tarjetas.
	function miles(n) { return String(Math.round(+n || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
	function iniciales(nombre) {
		var p = String(nombre || '').trim().split(/\s+/).filter(Boolean);
		if (!p.length) { return '?'; }
		return (p[0].charAt(0) + (p.length > 1 ? p[p.length > 2 ? 2 : 1].charAt(0) : p[0].charAt(1))).toUpperCase();
	}
	var VEH = { moto: 'Moto', bici: 'Bicicleta', triciclo: 'Triciclo', 'taxi-basico': 'Auto', 'taxi-confort': 'Auto confort' };
	var CARNE = { verificado: 'carneAlDia', revision: 'carneRevision', falta: 'carnePendiente', rechazado: 'carneRechazado' };
	function pct(v, k) { return (v == null ? '—' : v + ' %') + ' ' + tx(k); }
	function tarjeta(ic, titulo, sub, href, extra) {
		var dentro = '<span class="cvx-pf__ic">' + ico(ic) + '</span><span class="cvx-pf__t"><b>' + esc(titulo) + '</b>' + sub + '</span>' + (href ? '<span class="cvx-chev" aria-hidden="true">›</span>' : '');
		return href ? '<a class="cvx-pf__card" href="' + esc(href) + '"' + (extra || '') + '>' + dentro + '</a>' : '<div class="cvx-pf__card"' + (extra || '') + '>' + dentro + '</div>';
	}
	function pantallaPerfil(m) {
		var pf = m.perfil || {}, yo = (m.hoy && m.hoy.yo) || {}, d = m.dinero || {}, rep = pf.reputacion || {};
		var nombre = pf.nombre || yo.name || '';
		var vk = (pf.vehiculo && pf.vehiculo.k) || yo.vehiculo || 'moto';
		var vtxt = (pf.vehiculo && pf.vehiculo.texto) || VEH[vk] || '';
		var foto = m.perfilFoto || pf.foto || '';
		var av = '<div class="cvx-pf__av' + (m.perfilSubiendo ? ' is-sub' : '') + '">' + (foto ? '<img src="' + esc(foto) + '" alt="" width="112" height="112">' : '<span>' + esc(pf.iniciales || iniciales(nombre)) + '</span>')
			+ '<button type="button" class="cvx-pf__cam" data-act="perfil-foto" aria-label="' + esc(foto ? tx('cambiarFoto') : tx('subirFoto')) + '">' + ico('camara') + '</button>'
			+ '<input id="pl-perfil-foto" type="file" accept="image/jpeg,image/png,image/webp" hidden></div>';
		var ce = pf.carne || '';
		var insig = ce === 'verificado' ? ico('check') + '<span>' + esc(tx('verificado')) + (vtxt ? ' · ' + esc(vtxt) : '') + '</span>'
			: '<span>' + esc(vtxt || '') + '</span>';
		var cab = '<header class="cvx-pf__cab">' + av + '<h2 class="cvx-pf__n">' + esc(nombre) + '</h2>' + (vtxt || ce === 'verificado' ? '<p class="cvx-pf__in' + (ce === 'verificado' ? ' is-ok' : '') + '">' + insig + '</p>' : '') + '</header>';
		// Billetera (tarjeta oscura)
		var p = (m.hoy && m.hoy.parteApp) || null;
		var verParte = !!p || !!(pf.parte && pf.parte.on);
		var tope = +((p && p.tope) || (pf.parte && pf.parte.tope) || 0), aviso = (p && p.avisoN != null) ? +p.avisoN : ((pf.parte && pf.parte.aviso != null) ? +pf.parte.aviso : null);
		var pend = Math.max(0, +((p && p.pendiente) || 0));
		var w = tope > 0 ? Math.min(100, Math.round(pend * 1000 / tope) / 10) : 0, mk = (tope > 0 && aviso != null) ? Math.min(100, Math.round(aviso * 1000 / tope) / 10) : 0;
		var hora = (m.C && m.C.efectivoHora) || '';
		// 27-dic v2 (propuesta aprobada en estilo): «Ganado hoy: 8,000 CUP» en una línea, como la tarjeta de la propuesta.
		var bil = '<section class="cvx-pf__bil" aria-label="' + esc(tx('billetera')) + '"><p class="cvx-pf__bl">' + esc(tx('billetera')) + '</p>'
			+ '<p class="cvx-pf__big"><span class="cvx-pf__gk">' + esc(tx('ganadoHoy')) + ':</span> ' + esc((d.earnedText || '0') + ' ' + tx('cup')) + '</p>'
			+ '<div class="cvx-pf__cols"><div><p class="cvx-pf__bl">' + esc(tx('paraLaTienda')) + '</p><p class="cvx-pf__mid">' + esc(d.pendingText || ('0 ' + tx('usd'))) + '</p>'
			+ (d.pendingText && hora ? '<p class="cvx-pf__bs">' + esc(tx('antesDe', { hora: hora })) + '</p>' : '') + '</div>'
			+ (verParte ? '<div><p class="cvx-pf__bl">' + esc(tx('partePalla')) + '</p><p class="cvx-pf__mid">' + esc(miles(pend) + ' ' + tx('cup')) + '</p></div>' : '') + '</div>'
			+ (verParte && tope > 0 ? '<div class="cvx-pf__barra" role="img" aria-label="' + esc(miles(pend) + ' / ' + miles(tope) + ' ' + tx('cup')) + '"><i style="width:' + w + '%"></i>' + (aviso != null ? '<b style="left:' + mk + '%"></b>' : '') + '</div>'
				+ '<div class="cvx-pf__esc" aria-hidden="true">' + (aviso != null ? '<span style="left:' + mk + '%">' + esc(miles(aviso)) + '</span>' : '') + '<span class="cvx-pf__fin">' + esc(miles(tope)) + '</span></div>'
				+ (p && p.pausado ? '<p class="cvx-pf__pausa">' + esc(p.pausaTexto || '') + '</p>' : '') : '')
			+ '<div class="cvx-pf__links"><a class="cvx-pf__ver" href="#historial">' + esc(tx('historialCorto')) + ' ›</a><a class="cvx-pf__ver" href="#dinero">' + esc(tx('verDetalle')) + ' ›</a></div></section>';
		// Tarjetas
		var estrellas = rep.valoracion == null ? '—' : String(rep.valoracion).replace('.', ',');
		var entregas = rep.entregas == null ? '—' : miles(rep.entregas);
		var repSub = '<small>' + esc(estrellas + ' ★ · ' + entregas + ' ' + tx('entregas')) + '</small><small>' + esc(pct(rep.aTiempo, 'aTiempo') + ' · ' + pct(rep.aceptadas, 'aceptadas')) + '</small>';
		var ve = (pf.vehiculo && pf.vehiculo.estado) || 'sin_registrar';
		var vEstTxt = { sin_registrar: tx('vehSinRegistrar'), pendiente: tx('vehPendiente'), aprobado: tx('vehAprobado'), rechazado: tx('vehRechazado') }[ve] || '';
		var vSub = (vtxt ? '<small>' + esc(vtxt) + '</small>' : '') + (vEstTxt ? '<small class="cvx-pf__e cvx-pf__e--' + esc(ve) + '">' + esc(vEstTxt) + '</small>' : '');
		var vIco = vk === 'bici' ? 'bici' : ((vk === 'auto' || vk === 'taxi-basico' || vk === 'taxi-confort') ? 'auto' : 'moto');
		var cards = tarjeta('estrella', tx('reputacion'), repSub, '#reputacion')
			+ (ce ? tarjeta('carne', tx('carneId'), '<small class="cvx-pf__e cvx-pf__e--' + esc(ce) + '">' + esc(tx(CARNE[ce] || 'carnePendiente')) + '</small>', '#carne') : '')
			+ tarjeta(vIco, tx('vehiculo'), vSub || '<small>—</small>', '#vehiculo')
			+ (function () { var mt = m.miTarjeta || pf.miTarjeta || {}; var sub = mt.guardada && mt.resumen ? mt.resumen : tx('miTarjetaSubVacio'); return tarjeta('tarjeta', tx('miTarjetaCobro'), '<small>' + esc(sub) + '</small>', '#mi-tarjeta'); })()
			+ tarjeta('candado', tx('cuentaSeguridad'), '<small>' + esc((pf.cuenta && pf.cuenta.texto) || tx('movilYCodigo')) + '</small>', '#seguridad')
			+ (function () { var u = (m.C && m.C.storeMap) || ''; return u && u !== '#' ? '<a class="cvx-pf__card" href="' + esc(u) + '" target="_blank" rel="noopener noreferrer"><span class="cvx-pf__ic">' + ico('pin') + '</span><span class="cvx-pf__t"><b>' + esc(tx('comoLlegarTienda')) + '</b></span><span class="cvx-chev" aria-hidden="true">›</span></a>' : ''; })(); // 27-dic v2: fila «Cómo llegar a la tienda» (propuesta de Perfil)
		var avN = m.avisosNoLeidos != null ? +m.avisosNoLeidos : +(pf.avisos_no_leidos || 0);
		var bell = '<a class="cvx-pf__bell" href="#avisos" aria-label="' + esc(tx('buzonAvisos') + (avN > 0 ? ' (' + avN + ' sin leer)' : '')) + '">' + ico('campana') + (avN > 0 ? '<span class="cvx-pf__badge">' + esc(avN > 9 ? '9+' : String(avN)) + '</span>' : '') + '</a>';
		return shell(m, '<main class="cvx-main cvx-pf"><div class="cvx-pf__top"><h1 class="cvx-h">' + esc(tx('perfil')) + '</h1>' + bell + '</div>' + cab + bil + '<div class="cvx-pf__lista">' + cards + '</div>'
			+ '<p class="cvx-pf__salir">' + textBtn(tx('cerrarSesion'), 'sesion-preguntar') + '</p></main>', '', 'perfil');
	}
	function pantallaVehiculo(m) {
		var v = m.vehiculo || (m.perfil && m.perfil.vehiculo) || {};
		var f = m.vehForm || {};
		var tipo = f.tipo || v.tipo || 'moto';
		var marca = f.marca != null ? f.marca : (v.marca || '');
		var color = f.color != null ? f.color : (v.color || '');
		var chapa = f.chapa != null ? f.chapa : (v.chapa || '');
		var foto = m.vehPreview || v.foto || '';
		var est = v.estado || 'sin_registrar';
		var pillMap = {
			sin_registrar: { cls: 'cvx-pill--gris', t: 'Sin registrar', sub: 'Sube los datos y una foto real para que el cliente reconozca tu vehículo.' },
			pendiente:     { cls: 'cvx-pill--ambar', t: 'Pendiente de revisión', sub: 'La administración está revisando tu vehículo.' },
			aprobado:      { cls: 'cvx-pill--verde', t: 'Aprobado', sub: 'Los clientes ven tu vehículo en el seguimiento de cada carrera.' },
			rechazado:     { cls: 'cvx-pill--rojo', t: 'Rechazado', sub: 'Corrige los datos o la foto y vuelve a enviarlo.' }
		};
		var pm = pillMap[est] || pillMap.sin_registrar;
		var tipoBtn = function (k, ic, lbl) {
			return '<button type="button" class="cvx-veh-tipo' + (tipo === k ? ' is-on' : '') + '" data-act="veh-tipo" data-v="' + k + '">' + ico(ic) + '<span>' + esc(lbl) + '</span></button>';
		};
		var fotoHtml = '<button type="button" class="cvx-veh-foto' + (foto ? ' has-img' : '') + '" data-act="veh-foto-btn">'
			+ (foto ? '<img src="' + esc(foto) + '" alt="Foto del vehículo"><span class="cvx-veh-foto__tag">Cambiar foto</span>'
				: ico('camara') + '<span>Subir foto real del vehículo</span>')
			+ '</button><input id="pl-veh-foto" type="file" accept="image/jpeg,image/png,image/webp" hidden>';
		var aviso = m.vehErr ? '<p class="cvx-alerta-mal" role="alert">' + esc(m.vehErr) + '</p>'
			: (m.vehOk ? '<p class="cvx-alerta-ok" role="status">' + esc(m.vehOk) + '</p>' : '');
		return shell(m, '<main class="cvx-main cvx-subp">'
			+ '<div class="cvx-subp__top">' + atras('#perfil') + '</div>'
			+ '<h1 class="cvx-subp__h">Mi vehículo</h1>'
			+ '<span class="cvx-pill ' + pm.cls + '">' + esc(pm.t) + '</span>'
			+ '<p class="cvx-subp__nota">' + esc(pm.sub) + '</p>'
			+ (est === 'rechazado' && v.motivo ? '<p class="cvx-alerta-mal">Motivo: ' + esc(v.motivo) + '</p>' : '')
			+ '<div class="cvx-card-b">' + fotoHtml
			+ '<div class="cvx-veh-tipos">' + tipoBtn('moto', 'moto', 'Moto') + tipoBtn('bici', 'bici', 'Bicicleta') + tipoBtn('auto', 'auto', 'Auto') + '</div>'
			+ '<div class="cvx-campo"><label for="pl-veh-marca">Marca y modelo</label><input id="pl-veh-marca" data-veh="marca" type="text" maxlength="60" placeholder="Ej. Suzuki GN 125" value="' + esc(marca) + '"></div>'
			+ '<div class="cvx-campo"><label for="pl-veh-color">Color</label><input id="pl-veh-color" data-veh="color" type="text" maxlength="32" placeholder="Ej. Negro" value="' + esc(color) + '"></div>'
			+ '<div class="cvx-campo"><label for="pl-veh-chapa">' + (tipo === 'bici' ? 'Chapa (opcional)' : 'Chapa') + '</label><input id="pl-veh-chapa" data-veh="chapa" type="text" maxlength="20" placeholder="Ej. M 123456" value="' + esc(chapa) + '"></div>'
			+ (est === 'aprobado' || est === 'pendiente' ? '<p class="cvx-subp__nota">Al actualizar datos o foto pasará de nuevo a revisión.</p>' : '')
			+ aviso
			+ '<button type="button" class="cvx-btn-slim" data-act="veh-guardar"' + (m.vehSubiendo ? ' disabled' : '') + '>' + esc(m.vehSubiendo ? 'Guardando…' : (est === 'sin_registrar' ? 'Enviar a revisión' : 'Actualizar vehículo')) + '</button>'
			+ '</div></main>', '');
	}
	function pantallaReputacion(m) {
		var r = m.reputacion || (m.perfil && m.perfil.reputacion) || {};
		var val = r.valoracion == null ? '—' : String(r.valoracion).replace('.', ',');
		var vals = +(r.valoraciones || 0);
		var ent = r.entregas == null ? '—' : miles(r.entregas);
		var desg = r.desglose || { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 };
		var maxB = Math.max(1, vals);
		var barras = [5, 4, 3, 2, 1].map(function (n) {
			var c = +(desg[String(n)] || 0);
			var pctW = vals ? Math.round((c * 100) / maxB) : 0;
			return '<div class="cvx-rep-bar"><span>' + n + '★</span><div class="cvx-rep-bar__trk"><i style="width:' + pctW + '%"></i></div><em>' + c + '</em></div>';
		}).join('');
		var fmtPct = function (v) { return v == null ? '—' : (v + ' %'); };
		var kpi = function (titulo, desc, valor) {
			return '<div class="cvx-rep-kpi"><div class="cvx-rep-kpi__t"><b>' + esc(titulo) + '</b><p>' + esc(desc) + '</p></div><span class="cvx-rep-kpi__v">' + esc(valor) + '</span></div>';
		};
		var sem = r.semana || { actual: 0, anterior: 0, historial: [] };
		var mes = r.mes || { actual: 0, anterior: 0, historial: [] };
		var miniGraf = function (titulo, lista) {
			var items = lista && lista.length ? lista : [{ label: '—', total: 0 }, { label: '—', total: 0 }, { label: '—', total: 0 }, { label: 'Actual', total: 0 }];
			var mx = Math.max(1, Math.max.apply(null, items.map(function (x) { return +x.total || 0; })));
			return '<div class="cvx-card-b"><div class="cvx-card-b__hd"><b>' + esc(titulo) + '</b></div><div class="cvx-mini-bars">'
				+ items.map(function (x, i) {
					var h = Math.max(8, Math.round(((+x.total || 0) / mx) * 46));
					return '<div class="cvx-mini-bar"><b>' + esc(miles(x.total || 0)) + '</b><div class="cvx-mini-bar__col' + (i === items.length - 1 ? ' is-now' : '') + '" style="height:' + h + 'px"></div><span>' + esc(x.label) + '</span></div>';
				}).join('') + '</div></div>';
		};
		var coms = r.comentarios || [];
		var comHtml = coms.length
			? '<div class="cvx-com-list">' + coms.map(function (c) {
				var st = ''; for (var i = 0; i < Math.min(5, Math.max(1, +c.estrellas || 5)); i++) { st += '★'; }
				return '<article class="cvx-com"><div class="cvx-com__hd"><span class="cvx-com__st">' + st + '</span><span class="cvx-com__f">' + esc(c.fecha || '') + '</span></div><p>' + esc(c.texto) + '</p></article>';
			}).join('') + '</div>'
			: '<div class="cvx-card-b"><p class="cvx-subp__nota">Todavía no tienes comentarios escritos de clientes. Aparecerán aquí en cuanto valoren tus entregas.</p></div>';
		return shell(m, '<main class="cvx-main cvx-subp">'
			+ '<div class="cvx-subp__top">' + atras('#perfil') + '</div>'
			+ '<h1 class="cvx-subp__h">Reputación</h1>'
			+ '<section class="cvx-rep-hero"><div class="cvx-rep-score"><b>' + esc(val) + '<i>★</i></b><span>' + esc(vals ? (vals + ' ' + (vals === 1 ? 'valoración' : 'valoraciones')) : 'Sin valoraciones') + '</span><span>' + esc(ent + ' entregas') + '</span></div><div class="cvx-rep-bars">' + barras + '</div></section>'
			+ '<div class="cvx-rep-kpis">'
			+ kpi('A tiempo', 'Entregas dentro del horario prometido.', fmtPct(r.aTiempo))
			+ kpi('Aceptadas', 'Carreras que aceptaste a tiempo.', fmtPct(r.aceptadas))
			+ kpi('Canceladas', 'Carreras soltadas o canceladas.', fmtPct(r.canceladas))
			+ '</div>'
			+ '<div class="cvx-rep-stats">'
			+ '<div class="cvx-rep-stat"><span>Esta semana</span><b>' + esc(miles(sem.actual || 0)) + ' entregas</b><small>Anterior: ' + esc(miles(sem.anterior || 0)) + ' entregas</small></div>'
			+ '<div class="cvx-rep-stat"><span>Este mes</span><b>' + esc(miles(mes.actual || 0)) + ' entregas</b><small>Anterior: ' + esc(miles(mes.anterior || 0)) + ' entregas</small></div>'
			+ '</div>'
			+ miniGraf('Carreras por semana', sem.historial)
			+ miniGraf('Carreras por mes', mes.historial)
			+ '<div class="cvx-card-b__hd" style="margin-top:4px"><b>Comentarios de clientes</b></div>'
			+ comHtml + '</main>', '');
	}
	function pantallaSeguridad(m) {
		var c = (m.perfil && m.perfil.cuenta) || {};
		var sf = m.segForm || {};
		var msg = m.segErr ? '<p class="cvx-alerta-mal" role="alert">' + esc(m.segErr) + '</p>'
			: (m.segOk ? '<p class="cvx-alerta-ok" role="status">' + esc(m.segOk) + '</p>' : '');
		var claveCard = c.privilegiado
			? '<div class="cvx-card-b"><div class="cvx-card-b__hd"><b>Contraseña</b><span class="cvx-pill cvx-pill--gris">Administración</span></div><p class="cvx-subp__nota">Esta cuenta se gestiona desde el panel de administración.</p></div>'
			: '<div class="cvx-card-b"><div class="cvx-card-b__hd"><b>Contraseña</b><span class="cvx-pill ' + (c.clave ? 'cvx-pill--verde' : 'cvx-pill--gris') + '">' + esc(c.clave ? 'Activa' : 'Sin crear') + '</span></div>'
				+ (c.clave ? '<div class="cvx-campo"><label for="pl-seg-act">Contraseña actual</label><input id="pl-seg-act" data-seg="claveActual" type="password" autocomplete="current-password" value="' + esc(sf.claveActual || '') + '"></div>' : '<p class="cvx-subp__nota">Crea una contraseña para entrar también sin esperar código por WhatsApp.</p>')
				+ '<div class="cvx-campo"><label for="pl-seg-nva">Nueva contraseña (mín. 8 caracteres)</label><input id="pl-seg-nva" data-seg="claveNueva" type="password" autocomplete="new-password" value="' + esc(sf.claveNueva || '') + '"></div>'
				+ '<div class="cvx-campo"><label for="pl-seg-rep">Repetir nueva contraseña</label><input id="pl-seg-rep" data-seg="claveConfirmar" type="password" autocomplete="new-password" value="' + esc(sf.claveConfirmar || '') + '"></div>'
				+ '<button type="button" class="cvx-btn-slim" data-act="seg-clave"' + (m.segGuardando ? ' disabled' : '') + '>' + esc(m.segGuardando ? 'Guardando…' : (c.clave ? 'Cambiar contraseña' : 'Crear contraseña')) + '</button></div>';
		var correoVal = sf.correo != null ? sf.correo : (c.correoCompleto || '');
		var correoCard = '<div class="cvx-card-b"><div class="cvx-card-b__hd"><b>Correo electrónico</b><span class="cvx-pill ' + (c.correo ? 'cvx-pill--verde' : 'cvx-pill--gris') + '">' + esc(c.correo ? 'Guardado' : 'Sin correo') + '</span></div>'
			+ '<div class="cvx-campo"><label for="pl-seg-mail">Correo para acceder a tu cuenta</label><input id="pl-seg-mail" data-seg="correo" type="email" autocomplete="email" placeholder="nombre@correo.com" value="' + esc(correoVal) + '"' + (c.privilegiado ? ' disabled' : '') + '></div>'
			+ (c.privilegiado ? '' : '<button type="button" class="cvx-btn-slim cvx-btn-slim--sec" data-act="seg-correo"' + (m.segGuardando ? ' disabled' : '') + '>Guardar correo</button>') + '</div>';
		var googleCard = '<div class="cvx-card-b"><div class="cvx-card-b__hd"><b>Cuenta de Google</b><span class="cvx-pill ' + (c.google ? 'cvx-pill--verde' : 'cvx-pill--gris') + '">' + esc(c.google ? 'Vinculada' : 'No vinculada') + '</span></div>'
			+ (c.google
				? '<p class="cvx-subp__nota">Puedes entrar en Pa\'llá con un toque usando tu cuenta de Google.</p><button type="button" class="cvx-btn-slim cvx-btn-slim--peligro" data-act="seg-google-off"' + (m.segGuardando ? ' disabled' : '') + '>Desvincular Google</button>'
				: (c.googleDisponible && c.googleUrl
					? '<p class="cvx-subp__nota">Vincula el mismo correo de Google que guardaste arriba para entrar más rápido.</p><a class="cvx-btn-slim cvx-btn-slim--sec" href="' + esc(c.googleUrl) + '">Vincular con Google</a>'
					: '<p class="cvx-subp__nota">El acceso con Google está pendiente de activarse en el servidor.</p>'))
			+ '</div>';
		return shell(m, '<main class="cvx-main cvx-subp">'
			+ '<div class="cvx-subp__top">' + atras('#perfil') + '</div>'
			+ '<h1 class="cvx-subp__h">Cuenta y seguridad</h1>'
			+ msg
			+ '<div class="cvx-card-b"><div class="cvx-card-b__hd"><b>Tu móvil</b><span class="cvx-pill cvx-pill--verde">Verificado</span></div>'
			+ '<p style="margin:0;font:600 18px/24px var(--cv-fuente)">' + esc(c.movil || '—') + '</p>'
			+ '<p class="cvx-subp__nota">Tu cuenta está ligada a este móvil. Si cambiaste de número, avisa a la tienda para actualizarlo.</p>'
			+ (m.escribir ? '<a class="cvx-btn-slim cvx-btn-slim--sec" href="' + esc(m.escribir) + '" target="_blank" rel="noopener">Avisar cambio de móvil</a>' : '')
			+ '</div>'
			+ claveCard + correoCard + googleCard + '</main>', '');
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
		var grupos = {};
		rows.forEach(function (r) {
			if (q && String(r.z).toLowerCase().indexOf(q.toLowerCase()) === -1 && String(r.m).toLowerCase().indexOf(q.toLowerCase()) === -1) { return; }
			(grupos[r.m] = grupos[r.m] || []).push(r);
		});
		var abierto = m.muniAbierto || '';
		var acordeon = Object.keys(grupos).sort().map(function (muni) {
			var open = abierto === muni || !!q;
			var subs = open ? grupos[muni].map(function (r) {
				return '<div class="cvx-subfila"><span>' + esc(r.z) + '</span><b>' + esc(feeTxt(r, lista)) + '</b></div>';
			}).join('') : '';
			return '<section class="cvx-muni"><button type="button" data-act="muni" data-v="' + esc(muni) + '" aria-expanded="' + open + '"><span>' + esc(muni) + '</span><span>' + (open ? '˅' : '›') + '</span></button>' + subs + '</section>';
		}).join('');
		return shell(m, '<main class="cvx-main"><h1 class="cvx-h">' + esc(tx('tarifas')) + '</h1>'
			+ '<div class="cvx-buscar"><span aria-hidden="true">' + ico('lupa') + '</span><input id="pl-tarifa" type="search" value="' + esc(q) + '" data-act="busca-tarifa" aria-label="' + esc(tx('buscaReparto')) + '" placeholder="' + esc(tx('buscaReparto')) + '">'
			+ (q ? '<button type="button" class="cvx-iconbtn" data-act="tarifa-borrar" aria-label="' + esc(tx('borrar')) + '">' + ico('x') + '</button>' : '') + '</div>'
			+ resultado
			+ '<div class="cvx-muni-caja">' + (acordeon || '<p class="bici-kicker">No hay tarifas para esa búsqueda.</p>') + '</div>'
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
		var on = !!(m.disp && m.disp.on);
		return shell(m, '<main class="bici-page"><h1>Ayuda</h1>'
			+ '<a class="cvx-btn" href="' + esc(m.escribir || '#') + '" target="_blank" rel="noopener">Escribir a la tienda</a>'
			+ '<button type="button" class="bici-garmin" data-act="probar"><span>Probar una carrera</span><span>›</span></button>'
			+ ((m.hoy && m.hoy.tester) || m.practica ? '<button type="button" class="bici-garmin" data-act="palla-demo-update"><span>Ver aviso de actualización</span><span>›</span></button>' : '')
			+ '<a class="bici-garmin" href="#perfil"><span>Perfil</span><span>›</span></a>'
			+ '<a class="bici-garmin" href="#ajustes"><span>Mis zonas y horario</span><span>›</span></a>'
			+ (on ? '<button type="button" class="bici-garmin" data-act="disp-off"><span>Desconectarme</span><span>›</span></button>' : '')
			+ '<div class="bici-faq"><b>¿Cuándo cobro?</b><p>Si el vale dice Zelle o transferencia, no cobres efectivo.</p></div>'
			+ '<div class="bici-faq"><b>¿Qué es Parte de Pa\'llá?</b><p>Es la parte de la app. El aviso llega a los 2.000 CUP.</p></div>'
			+ '<div class="bici-faq"><b>¿Cómo pruebo una carrera?</b><p>Toca Probar una carrera. Nada de eso es real.</p></div>'
			+ '</main>', '', 'ayuda');
	}
	function pantallaZonas(m) {
		var elegidas = m.zonas || [];
		var todas = m.todasZonas || [];
		var chips = todas.map(function (z) {
			var on = elegidas.indexOf(z) !== -1;
			return '<button type="button" class="cvx-chip" data-act="chip" data-zona="' + esc(z) + '" aria-pressed="' + on + '">' + (on ? ico('check') : '') + esc(z) + '</button>';
		}).join('');
		return shell(m, top(atras('#ayuda')) + '<main class="cvx-main"><h1 class="cvx-h">Mis zonas y horario</h1>'
			+ '<div class="cvx-chips">' + chips + '</div>'
			+ '<div class="cvx-linea"><span>' + esc(tx('soloMisZonas')) + '</span><button type="button" class="cvx-switch" id="pl-solo" data-act="solo" role="switch" aria-pressed="' + (m.solo ? 'true' : 'false') + '" aria-label="' + esc(tx('soloMisZonas')) + '"><i></i></button></div>'
			+ '<p class="bici-kicker">Activado: solo suenan las carreras de tus zonas. Apagado: suenan todas, con prioridad en las tuyas.</p>'
			+ '<div class="cvx-linea"><span>' + esc(tx('meDesconecto')) + '</span><input id="pl-hasta" class="cvx-hora" type="time" value="' + esc(m.hasta || '') + '" aria-label="' + esc(tx('meDesconecto')) + '"></div>'
			+ '</main>', acciones(btn('Guardar', 'ajustes-guardar')));
	}
	function pantallaCompaneros(m) {
		var seen = {}, q = String(m.buscaCompa || '').toLowerCase();
		var list = (m.companeros || []).filter(function (p) {
			var n = String(p.name || '').trim().toLowerCase();
			if (!n || seen[n]) { return false; }
			seen[n] = 1;
			return !q || n.indexOf(q) !== -1;
		});
		var rows = list.map(function (p) {
			return '<a class="cvx-row" href="#pasar-a/' + esc(p.id) + '">' + vehLista(p) + '<span class="cvx-row__txt">' + esc(p.name) + '</span><span>›</span></a>';
		}).join('') || '<p class="cvx-sub">Nadie coincide con esa búsqueda.</p>';
		return shell(m, top(atras('#ayuda')) + '<main class="cvx-main"><h1 class="cvx-h">Buscar compañero</h1>'
			+ '<p class="bici-kicker">Toca un compañero para pasarle una carrera en curso.</p>'
			+ '<div class="cvx-buscar"><span>' + ico('lupa') + '</span><input id="pl-busca-compa" type="search" data-act="busca-compa" value="' + esc(m.buscaCompa || '') + '" placeholder="Busca por nombre" aria-label="Busca por nombre"></div>' + rows + '</main>');
	}
	function pantallaMensajeria(m) {
		return pantallaDinero(m);
	}
	function pantallaGarmin() {
		return '<div class="cvx"><main class="bici-page"><a class="cvx-back" data-act="atras" href="#dinero" aria-label="Atrás">' + ico('atras') + '</a>'
			+ '<h1>Mi Garmin y sensores</h1>'
			+ '<p>Pa\'llá ya mide tu día con el GPS del teléfono: kilómetros, tiempo, velocidad y calorías aproximadas.</p>'
			+ '<p class="bici-kicker">La conexión con Garmin, Strava y sensores Bluetooth todavía no está activa. Cuando Operaciones la abra, aparecerá aquí. No hay datos de ejemplo.</p>'
			+ '<a class="cvx-btn" href="#dinero">Volver a Mi dinero</a></main></div>';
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
			if (m.entrarPaso === 'codigo') { return pantallaCodigo(m); }
			if (m.view === 'entrar-email') { return pantallaEmail(m); } // palla-entrada-1712
			if (m.view === 'crear-cuenta') { return pantallaCrear(m); }
			return pantallaEntrar(m);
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
		if (v === 'cuenta') { return pantallaCuenta(m); } // mi-cuenta-1712
		if (v === 'transferir') { return pantallaTransferir(m); } // palla-transferencias-1712
		if (v === 'mi-tarjeta') { return pantallaMiTarjeta(m); } // palla-tarjeta-mensajero-1712
		if (v === 'historial') { return pantallaHistorial(m); } // palla-historial-1712
		if (v === 'avisos') { return pantallaAvisos(m); } // palla-avisos-1712
		if (v === 'transferencias') { return pantallaTransferir(m); }
		if (v === 'mi-cuenta') { return pantallaCuenta(m); }
		if (v === 'dinero') { return pantallaDinero(m); }
		if (v === 'perfil') { return pantallaPerfil(m); } // palla-perfil-1712
		if (v === 'vehiculo') { return pantallaVehiculo(m); }
		if (v === 'reputacion') { return pantallaReputacion(m); }
		if (v === 'seguridad') { return pantallaSeguridad(m); }
		if (v === 'tarifas' && m.id === 'todos') { return pantallaTodos(m); }
		if (v === 'tarifas') { return pantallaTarifas(m); }
		if (v === 'ayuda') { return pantallaAyuda(m); }
		if (v === 'ajustes') { return pantallaZonas(m); }
		if (v === 'companeros') { return pantallaCompaneros(m); }
		if (v === 'mensajeria') { return pantallaDinero(m); }
		if (v === 'garmin') { return pantallaGarmin(); }
		if (v === 'dinero') { return pantallaDinero(m); }
		if (v === 'carrera' && m.carrera) {
			if (m.carrera.pase && m.carrera.pase.toName) { return pantallaEsperando(m); }
			// seguimiento-vivo-1712: «en camino» es S4/S5 (pantallaVivo); pantallaEntregar queda para la captura del kit
			if (m.carrera.stage === 'incident') { return pantallaAlgo(m); }
			if (m.carrera.stage === 'pickup' || m.carrera.stage === 'route') { return pantallaVivo(m); }
			if (m.carrera.stage === 'delivered') { return pantallaHecho(m); }
			return pantallaRecoger(m);
		}
		if (m.offers && m.offers.length && v === 'carreras' && !m.verInicio && (!m.disp || m.disp.on)) { return pantallaOferta(m); }
		return pantallaInicio(m);
	}

	// 27-dic v2: el aviso «Pa'llá no ve tu ubicación…» (toast negro de 6 s) pasa a ser una píldora blanca compacta
	// que solo sale en la pestaña Carreras (mapa) y se cierra con × durante la sesión. Los demás avisos siguen igual.
	var ubicAviso = '';
	var PIN_SVG = '<svg class="pl-ubic-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + PATH.pin + '</svg>';
	function esAvisoUbicacion(t) {
		t = String(t || '');
		return t.indexOf('no ve tu ubicaci') !== -1 || t.indexOf('no hay señal de GPS') !== -1;
	}
	function ubicacionCerrada() {
		try { return sessionStorage.getItem('palla_ubic_aviso_cerrado') === '1'; } catch (e) { return false; }
	}
	function pintar(m) {
		m = m || {};
		if (m.toast && esAvisoUbicacion(m.toast)) {
			if (!ubicAviso) { ubicAviso = String(m.toast); }
			m = Object.assign({}, m, { toast: '' });
		}
		var html = elegir(m);
		var v = m.view || 'carreras';
		if (ubicAviso && !ubicacionCerrada() && !m.blocked && (v === 'carreras' || v === 'anotado') && html.indexOf('cvx-tabs') !== -1) {
			var corto = ubicAviso.indexOf('no ve tu ubicaci') !== -1;
			html += '<div class="pl-ubic-pill" role="status" title="' + esc(ubicAviso) + '">' + PIN_SVG
				+ '<span class="pl-ubic-txt">' + (corto ? 'Ubicación desactivada' : 'Sin señal de GPS') + '</span>'
				+ '<button type="button" class="pl-ubic-x" data-ubic-cerrar aria-label="Cerrar aviso de ubicación">×</button></div>';
		}
		return html;
	}
	document.addEventListener('click', function (e) {
		var b = e.target && e.target.closest ? e.target.closest('[data-ubic-cerrar]') : null;
		if (!b) { return; }
		e.preventDefault();
		try { sessionStorage.setItem('palla_ubic_aviso_cerrado', '1'); } catch (er) {}
		var p = b.closest('.pl-ubic-pill');
		if (p) { p.remove(); }
	}, true);

	function demoPerfil(conFoto) {
		return { ok: true, nombre: 'Carlos Manuel Pérez', iniciales: 'CP', foto: conFoto ? (w.PALLA_DEMO_FOTO || '') : '', vehiculo: { k: 'moto', texto: 'Moto' }, carne: 'verificado',
			reputacion: { valoracion: 4.9, valoraciones: 31, entregas: 128, aTiempo: 96, aTiempoBase: 80, aceptadas: 92, aceptadasBase: 53 },
			cuenta: { texto: 'Móvil y contraseña', movil: '•••• 4821', correo: 'ca•••@gmail.com', clave: true, google: false }, parte: { tope: 3500, aviso: 2000, on: true } };
	}
	function demoCarrera(opts) {
		opts = opts || {};
		var foto = opts.foto || ('data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 56 56"><rect width="56" height="56" rx="10" fill="#E8D7B8"/><rect x="10" y="14" width="36" height="28" rx="8" fill="#C9B08A"/><rect x="14" y="18" width="28" height="20" rx="6" fill="#F3E6C4"/></svg>'));
		return {
			id: 4521, number: '4521', stage: opts.stage || 'pickup', when: 'hoy por la tarde',
			customer: { name: 'Cliente de ejemplo', address: 'Dirección de ejemplo', zone: 'Siboney, Playa', phone: '5350000000' },
			items: ['4× Cojín decorativo — 11 USD c/u = 44 USD'],
			structured_items: opts.multi
				? [{ name: 'Juego de sábanas', variation: 'Blanco · Queen', quantity: 1, unit_price: 25, line_total: 25, image_url: '' }, { name: 'Funda de almohada', variation: 'Blanco', quantity: 2, unit_price: 5, line_total: 10, image_url: '' }]
				: [{ name: 'Cojín decorativo', variation: 'Beige · 45×45 cm', quantity: 4, unit_price: 11, line_total: 44, image_url: foto }],
			qr_url: 'CV-PEDIDO-4521', mensajero_nombre: 'Carlos Manuel Pérez', comercio_nombre: 'Casa Viva',
			pickup: { place: 'Casa Viva · Conill A esq. 45 #864', zone: 'Nuevo Vedado', hours: 'de 10:00 a. m. a 5:00 p. m.' },
			money: { prepaid: !!opts.prepaid, transfer: !!opts.transfer, productsText: opts.prepaid ? '' : (opts.multi ? '35 USD' : '44 USD'), feeText: '2.800 CUP', products: { USD: opts.multi ? 35 : 44 }, gana: 2520 },
			pase: opts.pase || null, map: 'https://www.google.com/maps/search/?api=1&query=Siboney'
		};
	}
	function demoOferta() {
		return { id: 4521, number: '4521', from: 'Casa Viva · Nuevo Vedado', zone: 'Siboney, Playa', when: 'hoy por la tarde', items: [1, 2, 3, 4], feeText: '2.800 CUP', collect: '44 USD' };
	}

	function captura(id) {
		var C = w.PALLA || {};
		var base = { view: 'carreras', C: C, permisosOk: true, hoy: { yo: { name: 'Carlos Manuel Pérez', vehiculo: 'moto' }, parteApp: { pendiente: 350, tope: 3500, avisoN: 2000, linea: 'Parte de Pa\'llá: 350 CUP · Pagado: 0 CUP' }, dinero: { earnedText: '7.450', pendingText: '112 USD', rows: [{ zone: 'Siboney, Playa', feeText: '2.800 CUP' }, { zone: 'Arimao, La Lisa', feeText: '2.900 CUP' }, { zone: 'Cubanacán, Playa', feeText: '2.400 CUP' }] } }, disp: { on: true }, carreras: [], ofertas: [], tarifas: C.tarifas || w.PALLA_TARIFAS || [], capturaNombre: id };
		var c = demoCarrera();
		var map = {
			'01-carga': { loading: true, hoy: null, permisosOk: false },
			'02-entrar': { hoy: null, blocked: { code: 'palla_nolink' }, entrarTel: '' },
			'02-entrar-email': { hoy: null, blocked: { code: 'palla_nolink' }, view: 'entrar-email' },
			'02-crear-cuenta': { hoy: null, blocked: { code: 'palla_nolink' }, view: 'crear-cuenta' },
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
			'09-detalle-multi': { view: 'pedido', carrera: demoCarrera({ multi: true }) },
			'09-vale-qr': { view: 'vale-qr', carrera: c },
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
			'16-perfil': { view: 'perfil', perfil: demoPerfil(true) }, // palla-perfil-1712
			'16-perfil-sin-foto': { view: 'perfil', perfil: demoPerfil(false) },
			'16-billetera-detalle': { view: 'dinero', dineroTab: 'hoy', perfil: demoPerfil(true) },
			'16-seguridad': { view: 'seguridad', perfil: demoPerfil(true) },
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
		model.C = Object.assign({ horario: 'de 10:00 a. m. a 5:00 p. m.', horarioDias: 'todos los días', efectivoHora: '4:00 p. m.', paseMin: 5, porConfirmar: [], storeMap: '#' }, C);
		return (w.PallaUI && w.PallaUI.pintar ? w.PallaUI.pintar(model) : pintar(model));
	}

	w.PallaUI = { pintar: pintar, captura: captura, tx: tx, tarifaHit: tarifaHit };
})(window);
