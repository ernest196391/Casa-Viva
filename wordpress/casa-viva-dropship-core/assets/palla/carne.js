/* carne-1712: pantalla «Carné de identidad» (diseño A aprobado por Ernesto, 17-dic-2026).
 * Se carga solo si cvd_palla_carne_on = si. No toca app.js: observa #app y, cuando la ruta es #carne, pinta su pantalla;
 * en «Mi dinero» añade la fila de entrada. El carné NO es obligatorio: no bloquea carreras.
 * Subida: POST palla/carne (multipart lado + foto) con X-Palla-Token. La foto se reduce en el móvil a 1600 px (JPEG) antes de enviarla. */
(function (w, d) {
	'use strict';
	var C = w.PALLA || {};
	if (!C.carne) { return; }
	var API = C.api || '/wp-json/casa-viva/v1/palla/';
	var app = d.getElementById('app');
	if (!app) { return; }
	var LADOS = [['delante', 'Por delante'], ['detras', 'Por detrás']];
	var S = { datos: null, cargando: false, subiendo: '', aviso: '', desde: '#dinero', minis: {}, pintando: false, volver: '#dinero' };

	function token() { try { return localStorage.getItem('palla.k') || ''; } catch (e) { return ''; } }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function vista() { return (location.hash || '').replace(/^#/, '').split('/')[0] || 'carreras'; }
	function svg(inner, vb) { return '<svg viewBox="' + (vb || '0 0 24 24') + '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + inner + '</svg>'; }
	var I = {
		atras: svg('<path d="M19 12H5M12 19l-7-7 7-7"/>'),
		carne: svg('<rect x="2.5" y="4.5" width="19" height="15" rx="2.2"/><circle cx="8.3" cy="10.6" r="2.1"/><path d="M5 16.2c.5-1.8 1.8-2.7 3.3-2.7s2.8.9 3.3 2.7"/><path d="M14.5 9.5h4.5M14.5 12.5h4.5M14.5 15.5h3"/>', '0 0 24 24'),
		camara: svg('<path d="M4 8.5A1.5 1.5 0 0 1 5.5 7h2.2l1.2-2h6.2l1.2 2h2.2A1.5 1.5 0 0 1 20 8.5v9A1.5 1.5 0 0 1 18.5 19h-13A1.5 1.5 0 0 1 4 17.5z"/><circle cx="12" cy="13" r="3.2"/>'),
		reloj: svg('<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>'),
		check: svg('<circle cx="12" cy="12" r="8.5"/><path d="M8.3 12.3l2.6 2.6 4.9-5.2"/>'),
		mal: svg('<circle cx="12" cy="12" r="8.5"/><path d="M12 7.8v5M12 16h.01"/>')
	};

	function pedir(method, body) {
		var h = { 'Accept': 'application/json', 'X-Palla-Token': token() };
		return fetch(API + 'carne', { method: method, headers: h, body: body, cache: 'no-store', credentials: 'omit' })
			.then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { j._status = r.status; return j; }); });
	}
	function cargar() {
		if (S.cargando) { return; }
		S.cargando = true;
		pedir('GET').then(function (j) {
			S.cargando = false;
			if (j && j.ok) { S.datos = j; S.aviso = ''; } else if (j && j._status === 401) { S.aviso = 'Entra otra vez en Pa\'llá.'; }
			pintar(); entrada();
		}).catch(function () { S.cargando = false; S.aviso = 'Sin conexión. Inténtalo otra vez.'; pintar(); });
	}
	function mini(lado, url) {
		var key = lado + '|' + url;
		if (S.minis[key]) { return Promise.resolve(S.minis[key]); }
		return fetch(url, { headers: { 'X-Palla-Token': token() }, cache: 'no-store', credentials: 'omit' }).then(function (r) {
			if (!r.ok) { throw new Error('mini'); }
			return r.blob();
		}).then(function (b) { var u = URL.createObjectURL(b); S.minis[key] = u; return u; });
	}

	// Reduce la foto en el móvil: lado mayor 1600 px, JPEG. Si no se puede, se manda tal cual (el servidor la reduce igual).
	function reducir(file) {
		return new Promise(function (resolve) {
			if (!w.createImageBitmap && !w.FileReader) { resolve(file); return; }
			var img = new Image(), url = URL.createObjectURL(file);
			img.onload = function () {
				try {
					var s = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
					var c = d.createElement('canvas');
					c.width = Math.max(1, Math.round(img.naturalWidth * s)); c.height = Math.max(1, Math.round(img.naturalHeight * s));
					var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
					c.toBlob(function (b) { URL.revokeObjectURL(url); resolve(b && b.size < file.size ? new File([b], 'carne.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.86);
				} catch (e) { URL.revokeObjectURL(url); resolve(file); }
			};
			img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
			img.src = url;
		});
	}

	function estadoDe(lado) { return (S.datos && S.datos.lados && S.datos.lados[lado] && S.datos.lados[lado].estado) || 'falta'; }
	/** La cara que sube el botón: la primera que falta o fue rechazada (delante antes que detrás). '' si no queda ninguna. */
	function siguiente() {
		for (var i = 0; i < LADOS.length; i++) { var e = estadoDe(LADOS[i][0]); if (e === 'falta' || e === 'rechazado') { return LADOS[i][0]; } }
		return '';
	}
	function abrirSelector(lado) {
		if (!lado || S.subiendo) { return; }
		var inp = d.getElementById('pcn-file');
		if (!inp) { return; }
		inp.value = '';
		inp.setAttribute('data-lado', lado);
		inp.click();
	}
	function enviar(lado, file) {
		if (!file) { return; }
		if (!/image\/(jpeg|png|webp)/.test(file.type || '') && file.type) { S.aviso = 'Solo fotos JPG, PNG o WebP.'; pintar(); return; }
		S.subiendo = lado; S.aviso = ''; pintar();
		reducir(file).then(function (f) {
			if (f.size > 8 * 1024 * 1024) { throw { msg: 'La foto pesa más de 8 MB.' }; }
			var fd = new FormData(); fd.append('lado', lado); fd.append('foto', f, f.name || 'carne.jpg');
			return pedir('POST', fd);
		}).then(function (j) {
			S.subiendo = '';
			if (j && j.ok) { S.datos = j; } else { S.aviso = (j && j.message) || 'No se pudo subir la foto.'; }
			pintar();
		}).catch(function (e) { S.subiendo = ''; S.aviso = (e && e.msg) || 'No se pudo subir la foto. Revisa la conexión.'; pintar(); });
	}

	function estadoHtml(lado) {
		var l = S.datos && S.datos.lados && S.datos.lados[lado];
		var e = estadoDe(lado);
		if (e === 'falta') { return ''; }
		var txt = { revision: 'En revisión', verificado: 'Verificado', rechazado: 'Rechazado' }[e] || '';
		var ic = { revision: I.reloj, verificado: I.check, rechazado: I.mal }[e] || '';
		var cls = e === 'verificado' ? ' pcn-est--ok' : (e === 'rechazado' ? ' pcn-est--mal' : '');
		var label = lado === 'delante' ? 'Por delante' : 'Por detrás';
		var h = '<div class="pcn-estado"><span class="pcn-lbl">' + label + '</span><span class="pcn-est' + cls + '">' + ic + esc(txt) + '</span></div>';
		if (e === 'rechazado' && l && l.motivo) { h += '<p class="pcn-motivo">' + esc(l.motivo) + '</p>'; }
		return h;
	}
	function slotHtml(lado, label) {
		var e = estadoDe(lado);
		var puede = e !== 'verificado' && !S.subiendo;
		var dentro;
		if (e === 'falta') { dentro = I.carne + '<span class="pcn-lbl">' + label + '</span>'; }
		else { dentro = '<img alt="' + label + '" data-mini="' + lado + '">'; }
		return '<button type="button" class="pcn-slot" data-lado="' + lado + '"' + (puede ? '' : ' disabled') + ' aria-label="' + label + '">'
			+ '<span class="pcn-caja' + (e === 'falta' ? '' : ' pcn-caja--foto') + '">' + dentro + '</span></button>'
			+ estadoHtml(lado);
	}
	function html() {
		var sig = siguiente();
		var h = '<div class="pcn"><header class="pcn-top"><a class="pcn-back" href="' + esc(S.volver) + '" aria-label="Volver">' + I.atras + '</a></header>'
			+ '<main class="pcn-main"><h1 class="pcn-h">Carné de identidad</h1>';
		LADOS.forEach(function (l) { h += slotHtml(l[0], l[1]); });
		if (S.aviso) { h += '<p class="pcn-aviso" role="alert">' + esc(S.aviso) + '</p>'; }
		h += '</main>';
		if (sig || S.subiendo) {
			h += '<footer class="pcn-pie"><button type="button" class="pcn-btn" data-subir="1"' + (S.subiendo ? ' disabled' : '') + '>' + I.camara + (S.subiendo ? 'Subiendo…' : 'Subir foto') + '</button></footer>';
		}
		h += '<input type="file" id="pcn-file" class="pcn-file" accept="image/jpeg,image/png,image/webp"></div>';
		return h;
	}
	function pintar() {
		if (vista() !== 'carne') { return; }
		S.pintando = true;
		app.innerHTML = html();
		S.pintando = false;
		Array.prototype.forEach.call(app.querySelectorAll('img[data-mini]'), function (img) {
			var lado = img.getAttribute('data-mini'), l = S.datos && S.datos.lados[lado];
			if (l && l.mini) { mini(lado, l.mini).then(function (u) { img.src = u; }).catch(function () {}); }
		});
	}

	// Fila de entrada en «Mi dinero».
	function entrada() {
		if (vista() !== 'dinero') { return; }
		var main = app.querySelector('.cvx-main');
		if (!main || main.querySelector('.pcn-entrada')) { return; }
		var e = (S.datos && S.datos.estado) || '';
		var txt = { falta: '', revision: 'En revisión', verificado: 'Verificado', rechazado: 'Rechazado' }[e] || '';
		var a = d.createElement('a');
		a.className = 'pcn-entrada'; a.href = '#carne';
		a.innerHTML = '<span class="pcn-entrada__i" style="display:inline-flex">' + I.carne + '</span><span class="pcn-entrada__t">Carné de identidad</span>'
			+ (txt ? '<span class="pcn-entrada__e' + (e === 'verificado' ? ' pcn-entrada__e--ok' : '') + '">' + txt + '</span>' : '')
			+ '<span class="pcn-entrada__f" aria-hidden="true">›</span>';
		var parte = main.querySelector('.cvx-parte');
		if (parte && parte.nextSibling) { main.insertBefore(a, parte.nextSibling); } else { main.appendChild(a); }
	}

	app.addEventListener('click', function (ev) {
		var t = ev.target.closest ? ev.target.closest('.pcn-slot, .pcn-btn') : null;
		if (!t || vista() !== 'carne') { return; }
		ev.preventDefault();
		if (t.classList.contains('pcn-btn')) { abrirSelector(siguiente()); return; }
		var lado = t.getAttribute('data-lado');
		if (estadoDe(lado) !== 'verificado') { abrirSelector(lado); }
	});
	app.addEventListener('change', function (ev) {
		if (ev.target && ev.target.id === 'pcn-file') { enviar(ev.target.getAttribute('data-lado'), ev.target.files && ev.target.files[0]); }
	});
	// Entrada desde ajustes: #ajustes no tiene fila propia; si se llega desde otra pantalla, «atrás» vuelve a ella.
	w.addEventListener('hashchange', function () {
		if (vista() === 'carne') { S.volver = S.desde || '#dinero'; if (!S.datos) { cargar(); } pintar(); }
		else { S.desde = location.hash || '#carreras'; if (vista() === 'dinero') { entrada(); if (!S.datos) { cargar(); } } }
	});
	d.addEventListener('visibilitychange', function () { if (!d.hidden && vista() === 'carne') { cargar(); } });
	new MutationObserver(function () {
		if (S.pintando) { return; }
		if (vista() === 'carne') { if (!app.querySelector('.pcn')) { pintar(); } }
		else if (vista() === 'dinero') { entrada(); }
	}).observe(app, { childList: true, subtree: true });

	if (vista() === 'carne') { cargar(); pintar(); }
	else if (vista() === 'dinero') { cargar(); entrada(); }
})(window, document);
